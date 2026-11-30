<?php

namespace Restruct\Silverstripe\SEO\Control;

use Psr\Log\LoggerInterface;
use Psr\SimpleCache\CacheInterface;
use Restruct\AI\Exception\AIBudgetExceededException;
use Restruct\AI\Exception\AIConfigurationException;
use Restruct\AI\Exception\AIDisabledException;
use Restruct\AI\Exception\AIException;
use Restruct\AI\Exception\AIResponseException;
use Restruct\Silverstripe\SEO\AI\MetaSuggester;
use Restruct\Silverstripe\SEO\Checks\CheckRunner;
use Restruct\Silverstripe\SEO\Forms\SeoChecksField;
use Restruct\Silverstripe\SEO\Model\SeoCheckIgnore;
use Restruct\Silverstripe\SEO\Model\SeoCheckResult;
use Restruct\Silverstripe\SEO\Text\DocMarkdown;
use SilverStripe\Admin\AdminController;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\FieldType\DBField;
use SilverStripe\Security\Permission;
use SilverStripe\Security\Security;
use SilverStripe\Security\SecurityToken;
use SilverStripe\Versioned\Versioned;

/**
 * The CMS endpoint behind the SEO panel: `admin/seo-checks/recheck` runs the checks on a page's draft and stores
 * the outcome, `admin/seo-checks/ignore` ignores or un-ignores one check for a page.
 *
 * Both are POST only (405 otherwise) and need the CMS's CSRF token (400 without it). The CMS access check is
 * AdminController's (CMS_ACCESS_CMSMain); on top of that the member must be able to edit the page (403). The page
 * ID comes from the edit form's own ID field, posted by the panel; nothing else of the request is used to pick
 * what is rendered. The checks render the draft as the member asking, and the answer holds the results and the
 * panel's own markup, never the rendered page.
 *
 * `admin/seo-checks/doc?check=<id>` answers the panel's "About this check" dialog for any registered, enabled
 * check, the module's and a project's. It only reads, so it takes any method and no token; it needs CMS access
 * (403), no rights on a page. The answer starts with the check's explanation (about()) and how-to-fix advice for
 * editors (translated), and its own docsUrl() as a "More information" link (http and https only). The part
 * for developers is added for ADMIN members only: a module check's spec, rendered from docs/checks/<id>.md
 * without any raw HTML ({@see DocMarkdown}), or for a check without a spec its class and config
 * ({@see CheckRunner::developerInfo()}). The id must be a registered, enabled check, anything else is a 404; it
 * is only compared with the registered ids, never used as a path.
 *
 * `admin/seo-checks/suggest` asks the AI module (restruct/silverstripe-ai, optional) for meta title and description
 * suggestions for a page ({@see MetaSuggester}). The same guards as recheck (POST, token, CMS access, canEdit),
 * then a limit per member (`suggest_rate_limit` requests per `suggest_rate_window` seconds, 429). The page is
 * rendered as the member asking, and its text is sent to the AI provider; the answer holds only the suggestions,
 * `{titles: [...], descriptions: [...]}`, or `{error, message}` with a translated message: 404 without the AI
 * module, 422 for a page without text, 503 when AI is off, not set up or over its monthly budget, 502 when the
 * provider fails or answers with something unusable. An answer without usable suggestions is a 200 with empty
 * lists and a message.
 */
class SeoCheckController extends AdminController
{
    private static ?string $url_segment = 'seo-checks';

    private static string|array $required_permission_codes = [
        'CMS_ACCESS_CMSMain',
    ];

    private static $allowed_actions = [
        'recheck',
        'ignore',
        'doc',
        'suggest',
    ];

    /**
     * AI suggestion requests a member may make per `suggest_rate_window` seconds; 0 switches the limit off.
     */
    private static int $suggest_rate_limit = 5;

    private static int $suggest_rate_window = 60;

    public function recheck(HTTPRequest $request): HTTPResponse
    {
        $page = $this->editablePage($request);
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        return $this->answer($page);
    }

    public function ignore(HTTPRequest $request): HTTPResponse
    {
        $page = $this->editablePage($request);
        $check = (string) $request->postVar('Check');
        if (!CheckRunner::singleton()->hasCheck($check)) {
            $this->jsonError(400, _t(__CLASS__ . '.UnknownCheck', 'Unknown check.'));
        }
        if ($request->postVar('Ignore')) {
            SeoCheckIgnore::ignore($page, $check, Security::getCurrentUser());
        } else {
            SeoCheckIgnore::unignore($page, $check);
        }
        # The panel shows results; when there are none stored yet, check now so the ignore is visible in them
        if (!SeoCheckResult::forPage($page)) {
            CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        }
        return $this->answer($page);
    }

    public function doc(HTTPRequest $request): HTTPResponse
    {
        # As in editablePage(): init() lets an ajax request of a member without CMS access run
        if (!$this->canView()) {
            $this->jsonError(403);
        }
        $check = $request->getVar('check');
        $runner = CheckRunner::singleton();
        # Only ever compared with the registered, enabled ids; never used as a path
        if (!is_string($check) || !$runner->hasCheck($check)) {
            $this->jsonError(404, _t(__CLASS__ . '.UnknownCheck', 'Unknown check.'));
        }
        $this->releaseSessionLock();
        $instance = $runner->getChecks()[$check];
        # The module's spec of a module check; null for a project's check, whose fold is built from its config
        $file = $runner->docFile($check);
        # The developer part (class names, config, thresholds): only admins get it, the others not at all
        $admin = Permission::check('ADMIN');
        $spec = $admin && $file !== null
            ? DocMarkdown::create()->render((string) file_get_contents($file))
            : null;
        $developer = $admin && $file === null ? $runner->developerInfo($check) : null;
        $html = ArrayData::create([
            # Plain strings, escaped by the template
            'About' => $runner->about($check),
            # The check's own general advice, the one the panel shows under "How to fix"
            'HowToFix' => $instance->howToFix(),
            # The check's own docsUrl(), http(s) only; escaped for the attribute by the template
            'MoreInfoURL' => $runner->moreInfoUrl($check),
            # Escaped by the renderer, with only its own tags
            'Spec' => $spec ? DBField::create_field('HTMLFragment', $spec['html']) : null,
            # Plain strings, escaped by the template
            'Developer' => $developer ? ArrayData::create([
                'CheckClass' => $developer['class'],
                'Key' => $developer['key'],
                'Settings' => ArrayList::create(array_map(
                    fn ($name, $value) => ArrayData::create(['Name' => $name, 'Value' => $value]),
                    array_keys($developer['config']),
                    array_values($developer['config'])
                )),
            ]) : null,
        ])->renderWith('Restruct\\Silverstripe\\SEO\\Control\\SeoCheckDoc');
        $this->getResponse()->addHeader('X-Content-Type-Options', 'nosniff');
        return $this->jsonSuccess(200, [
            'check' => $check,
            # The check's own title in the reader's language, escaped: the script sets it as markup
            'title' => Convert::raw2xml($instance->title()),
            'html' => trim((string) $html),
        ]);
    }

    public function suggest(HTTPRequest $request): HTTPResponse
    {
        $page = $this->editablePage($request);
        # Without the optional AI module the class does not load (see the guard at the top of its file)
        if (!class_exists(MetaSuggester::class)) {
            return $this->suggestError(404, 'unavailable', _t(__CLASS__ . '.SuggestUnavailable', 'AI suggestions are not available on this site.'));
        }
        $member = Security::getCurrentUser();
        $retryAfter = $this->suggestRateLimited((int) $member?->ID);
        if ($retryAfter !== null) {
            $this->getResponse()->addHeader('Retry-After', (string) $retryAfter);
            return $this->suggestError(429, 'rate_limited', _t(__CLASS__ . '.SuggestRateLimited', 'Too many requests for suggestions. Wait a minute and try again.'));
        }
        $suggester = MetaSuggester::singleton();
        $input = $suggester->inputFor($page, $member);
        if ($input === null) {
            return $this->suggestError(422, 'no_content', _t(__CLASS__ . '.SuggestNoContent', 'The page has no text to base suggestions on. Add content and save first.'));
        }
        try {
            $suggestions = $suggester->suggest($input);
        } catch (AIException $e) {
            # The AI module logged the failure; the editor gets what to do about it, not the provider's message
            [$status, $code, $message] = $this->aiFailure($e);
            return $this->suggestError($status, $code, $message);
        } catch (\Throwable $e) {
            Injector::inst()->get(LoggerInterface::class)->error('SEO meta suggestions failed: ' . $e->getMessage(), ['exception' => $e]);
            return $this->suggestError(500, 'failed', _t(__CLASS__ . '.SuggestFailed', 'The suggestions could not be made. Try again later.'));
        }
        $data = $suggestions;
        if (!$suggestions['titles'] && !$suggestions['descriptions']) {
            # A truncated or unusable answer: nothing to offer this time, which is not an error of the request
            $data['message'] = _t(__CLASS__ . '.SuggestNone', 'No suggestions this time. Try again.');
        }
        $this->getResponse()->addHeader('X-Content-Type-Options', 'nosniff');
        return $this->jsonSuccess(200, $data);
    }

    /**
     * Status, error code and translated message for a failed AI call. Matched by class, most specific first; any
     * other AIException is a provider failure.
     *
     * @return array{int, string, string}
     */
    protected function aiFailure(AIException $e): array
    {
        return match (true) {
            $e instanceof AIBudgetExceededException => [503, 'budget', _t(__CLASS__ . '.SuggestBudget', 'The monthly budget for AI suggestions has been reached. Ask an administrator, or try again next month.')],
            $e instanceof AIDisabledException => [503, 'disabled', _t(__CLASS__ . '.SuggestDisabled', 'AI suggestions are switched off on this site.')],
            $e instanceof AIConfigurationException => [503, 'configuration', _t(__CLASS__ . '.SuggestConfiguration', 'AI suggestions are not set up correctly on this site. Ask an administrator.')],
            $e instanceof AIResponseException => [502, 'response', _t(__CLASS__ . '.SuggestResponse', 'The AI service gave an answer that could not be used. Try again.')],
            default => [502, 'provider', _t(__CLASS__ . '.SuggestProvider', 'The AI service could not be reached or reported an error. Try again later.')],
        };
    }

    /**
     * Seconds to wait when the member has used up the requests of the current window, else null and the request
     * counted. Per member, in a cache shared by the site's processes.
     */
    protected function suggestRateLimited(int $memberID): ?int
    {
        $limit = (int) static::config()->get('suggest_rate_limit');
        $window = max(1, (int) static::config()->get('suggest_rate_window'));
        if ($limit <= 0) {
            return null;
        }
        $cache = Injector::inst()->get(CacheInterface::class . '.SeoMetaSuggestLimit');
        $key = 'member' . $memberID;
        $now = DBDatetime::now()->getTimestamp();
        # The times of the member's requests within the window
        $times = array_values(array_filter((array) $cache->get($key, []), fn ($t) => is_int($t) && $t > $now - $window));
        if (count($times) >= $limit) {
            return max(1, min($times) + $window - $now);
        }
        $times[] = $now;
        $cache->set($key, $times, $window);
        return null;
    }

    protected function suggestError(int $status, string $code, string $message): HTTPResponse
    {
        return $this->getResponse()
            ->addHeader('Content-Type', 'application/json')
            ->addHeader('X-Content-Type-Options', 'nosniff')
            ->setStatusCode($status)
            ->setBody((string) json_encode(['error' => $code, 'message' => $message], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * The page the request is about, after every guard: POST, CSRF token, CMS access, the page exists, and the
     * member may edit it. Each failure ends the request with its own status code. Once all pass, the session
     * lock is released.
     */
    protected function editablePage(HTTPRequest $request): SiteTree
    {
        if (!$request->isPOST()) {
            $this->jsonError(405, _t(__CLASS__ . '.PostOnly', 'Only POST requests are accepted.'));
        }
        if (!SecurityToken::inst()->checkRequest($request)) {
            $this->jsonError(400, _t(__CLASS__ . '.BadToken', 'The security token is missing or has expired. Reload the page and try again.'));
        }
        # AdminController::init() refuses members without CMS access, but for an ajax request it only sets a 403
        # on the response and lets the action run; refuse here as well
        if (!$this->canView()) {
            $this->jsonError(403);
        }
        $id = (int) $request->postVar('ID');
        $page = $id ? Versioned::get_by_stage(SiteTree::class, Versioned::DRAFT)->byID($id) : null;
        if (!$page instanceof SiteTree) {
            $this->jsonError(404, _t(__CLASS__ . '.NoPage', 'The page does not exist.'));
        }
        if (!$page->canEdit()) {
            $this->jsonError(403);
        }
        $this->releaseSessionLock();
        return $page;
    }

    /**
     * Let go of the PHP session lock once the request is authorised: a render can take seconds, and with the
     * file session handler every other request of the editor (the CMS polls) waits for the lock meanwhile.
     *
     * Nothing this endpoint does needs the session afterwards (the render runs with a fresh session of its
     * own, see PageRenderer). Note for anyone extending this endpoint: a session change made after this point
     * is lost. Core's Session::save() at the end of the request only restarts a session it thinks was never
     * started (isStarted() is a flag that stays true), so it applies the change to $_SESSION of a closed
     * session.
     */
    protected function releaseSessionLock(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    protected function answer(SiteTree $page): HTTPResponse
    {
        $result = SeoCheckResult::forPage($page);
        $entries = $result ? CheckRunner::singleton()->renderEntries($result->getEntries()) : [];
        $this->getResponse()->addHeader('X-Content-Type-Options', 'nosniff');
        return $this->jsonSuccess(200, [
            'pageID' => (int) $page->ID,
            'checkedAt' => $result?->CheckedAt,
            'counts' => SeoCheckResult::countEntries($entries),
            'results' => $entries,
            # The panel's own markup (escaped results), so the browser does not rebuild it
            # Marked as the endpoint's answer, so the script does not re-check it again on its own
            'panel' => (string) SeoChecksField::create('SeoChecks', '', $page)->setFromEndpoint()->Field(),
        ]);
    }
}
