<?php

namespace Restruct\Silverstripe\SEO\Checks;

use Composer\InstalledVersions;
use Psr\Log\LoggerInterface;
use Restruct\Silverstripe\RenderedContentExtractor\PageEligibility;
use Restruct\Silverstripe\RenderedContentExtractor\PageRenderer;
use Restruct\Silverstripe\RenderedContentExtractor\RenderResult;
use Restruct\Silverstripe\SEO\Model\SeoCheckResult;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\ORM\Queries\SQLSelect;
use SilverStripe\Security\Member;
use SilverStripe\Versioned\Versioned;
use Throwable;

/**
 * Runs the registered checks on a page and stores the outcome.
 *
 * The page is rendered once, in the draft stage, as the member passed in (the CMS user who asked), through
 * {@see PageRenderer}. The stored result is shared: it reflects the render of whoever ran the check last, and is
 * shown to every member who may edit the page (the panel is left out for anyone else, and the endpoint
 * refuses them). A page that renders differently per editor (content shown only to some groups) can therefore
 * show one editor findings from what another editor saw; only results, never the rendered HTML, are stored. The render is parsed once and shared by every check through {@see PageAnalysis}.
 *
 * Gating: a page that asks not to be indexed gets only the checks marked `runs_on_noindex` (the "is this
 * intentional?" check), and is not rendered at all. Page types the shared {@see PageEligibility} excludes
 * (redirectors, virtual pages, error pages) get no checks.
 *
 * Checks are registered in YAML, keyed by id:
 *
 * ```yaml
 * Restruct\Silverstripe\SEO\Checks\CheckRunner:
 *   checks:
 *     thin-content:
 *       enabled: false
 *     my-check:
 *       class: App\Seo\MyCheck
 * ```
 */
class CheckRunner
{
    use Configurable;
    use Injectable;

    /**
     * The id of the entry that reports a page that could not be rendered.
     */
    public const RENDER_ENTRY = 'render';

    /**
     * The version of the check logic, part of {@see configHash()}: raise it when a release changes what a check
     * finds, so every stored result is checked again.
     */
    public const CHECKS_VERSION = 1;

    /**
     * id => [class, enabled]. Set in the module's YAML; a project adds or disables entries in its own.
     */
    private static array $checks = [];

    /**
     * Where the spec of a module check is published; `%s` is the check id. Linked from the panel, so an
     * explanation can be improved without a release. Only for the module's own checks: a project's check opens
     * the CMS dialog only, with what its docsUrl() returns as a "More information" link in it.
     */
    private static string $docs_url = 'https://github.com/restruct/silverstripe-seo/blob/main/docs/checks/%s.md';

    /**
     * @var array<string, Check>|null
     */
    protected ?array $instances = null;

    /**
     * The enabled checks, instantiated, keyed by id, in registration order.
     *
     * @return array<string, Check>
     */
    public function getChecks(): array
    {
        if ($this->instances !== null) {
            return $this->instances;
        }
        $this->instances = [];
        foreach ((array) static::config()->get('checks') as $id => $definition) {
            $definition = is_array($definition) ? $definition : ['class' => $definition];
            $class = (string) ($definition['class'] ?? '');
            if (array_key_exists('enabled', $definition) && !$definition['enabled']) {
                continue;
            }
            if ($class === '' || !class_exists($class)) {
                $this->logger()->warning(sprintf('[seo] Check "%s" has no usable class (%s); skipped', $id, $class));
                continue;
            }
            $check = Injector::inst()->create($class);
            if (!$check instanceof Check) {
                $this->logger()->warning(sprintf('[seo] Check "%s" (%s) does not implement Check; skipped', $id, $class));
                continue;
            }
            $this->instances[(string) $id] = $check;
        }
        return $this->instances;
    }

    /**
     * Whether a check id is registered and enabled.
     */
    public function hasCheck(string $id): bool
    {
        return isset($this->getChecks()[$id]);
    }

    /**
     * Run the checks on the draft of a page and return the entries, keyed by check id, translated into the
     * current locale, without storing them. Ignores recorded for the page are applied (an ignored failure keeps
     * its status and is marked `ignored`).
     *
     * @param Member|null $member Who to render as; null renders as an anonymous visitor
     * @return array<string, array> See {@see entry()} for the shape, with every text a string
     */
    public function run(SiteTree $page, ?Member $member, ?SiteData $site = null): array
    {
        return $this->renderEntries($this->collect($page, $member, $site));
    }

    /**
     * The entries as stored: messages as {@see CheckMessage} arrays (key, default, parameters), so they are
     * translated when shown.
     *
     * @return array<string, array>
     */
    public function collect(SiteTree $page, ?Member $member, ?SiteData $site = null): array
    {
        $draft = $this->eligibleDraft($page);
        if (!$draft) {
            return [];
        }

        # Field values and site lookups are read in the draft stage, as the render is
        $entries = $this->inDraftStage(function () use ($draft, $member, $site) {
            # Shared by the pages of a run when the caller passes one: what it computes about other pages is kept
            $site ??= SiteData::create();
            $noindex = PageAnalysis::create($draft, null, $site)->isNoindex();
            $analysis = $noindex
                ? PageAnalysis::create($draft, null, $site)
                : $this->renderedAnalysis($draft, $member, $site);
            $render = $analysis->getRender();

            $entries = [];
            if ($render && !$analysis->isRendered()) {
                $entries[self::RENDER_ENTRY] = $this->renderEntry($render);
            }
            foreach ($this->getChecks() as $id => $check) {
                if ($noindex && !$this->runsOnNoindex($check)) {
                    continue;
                }
                $entries[$id] = $this->entry($id, $check, $this->runCheck($check, $analysis));
            }
            return $entries;
        });

        return SeoCheckResult::applyIgnores($page, $entries);
    }

    /**
     * The draft of the page rendered as $member, the way the checks render it, handed to $use inside the draft
     * stage; null when the page is not eligible ({@see PageEligibility}) or has no draft. Unlike the checks, a
     * page that asks not to be indexed is rendered as well. For other features that read the rendered page (the
     * AI suggestions for the meta title and description), so there is one render path.
     *
     * @template T
     * @param callable(PageAnalysis): T $use
     * @return T|null
     */
    public function withRenderedDraft(SiteTree $page, ?Member $member, callable $use): mixed
    {
        $draft = $this->eligibleDraft($page);
        if (!$draft) {
            return null;
        }
        return $this->inDraftStage(fn () => $use($this->renderedAnalysis($draft, $member, SiteData::create())));
    }

    /**
     * The page as it is in the draft stage, or null when the checks leave its type alone or it has no draft.
     */
    protected function eligibleDraft(SiteTree $page): ?SiteTree
    {
        if (!PageEligibility::singleton()->isEligible($page, 'seo')) {
            return null;
        }
        $draft = Versioned::get_by_stage(SiteTree::class, Versioned::DRAFT)->byID($page->ID);
        return $draft instanceof SiteTree ? $draft : null;
    }

    /**
     * Run $callback with the reading mode set to the draft stage, restored afterwards.
     */
    protected function inDraftStage(callable $callback): mixed
    {
        return Versioned::withVersionedMode(function () use ($callback) {
            Versioned::set_stage(Versioned::DRAFT);
            return $callback();
        });
    }

    /**
     * The draft rendered in-process as $member (null: an anonymous visitor), parsed for the checks.
     */
    protected function renderedAnalysis(SiteTree $draft, ?Member $member, SiteData $site): PageAnalysis
    {
        $render = PageRenderer::singleton()->render($draft, Versioned::DRAFT, $member);
        return PageAnalysis::create($draft, $render, $site);
    }

    /**
     * Run the checks and store the outcome as the page's draft result.
     */
    public function checkPage(SiteTree $page, ?Member $member, ?SiteData $site = null): SeoCheckResult
    {
        $startedAt = DBDatetime::now()->getValue();
        $before = $this->draftLastEdited($page);
        $entries = $this->collect($page, $member, $site);
        # Saved while the check ran (another tab, a block): the result describes an older draft, so store it as
        # out of date and let the panel ask again
        $changed = $this->draftLastEdited($page) !== $before;
        return SeoCheckResult::store($page, Versioned::DRAFT, $entries, $changed, $startedAt);
    }

    protected function draftLastEdited(SiteTree $page): string
    {
        # Straight from the draft table: the page object in memory does not see a save made by another request
        return (string) SQLSelect::create('"LastEdited"', '"SiteTree"', ['"ID"' => (int) $page->ID])->execute()->value();
    }

    /**
     * The docs link of a check: its own docsUrl() if it has one, else the module's spec for a module check.
     */
    protected function docsFor(Check $check, string $id): string
    {
        $own = method_exists($check, 'docsUrl') ? (string) $check->docsUrl() : '';
        if ($own !== '') {
            return $own;
        }
        $moduleNamespace = 'Restruct\\Silverstripe\\SEO\\Checks\\Rules\\';
        return str_starts_with(get_class($check), $moduleNamespace)
            ? sprintf((string) static::config()->get('docs_url'), rawurlencode($id))
            : '';
    }

    /**
     * The editor's explanation of a registered check ({@see AbstractCheck::about()}), in the current locale; empty
     * for an unknown id or a check without one.
     */
    public function about(string $id): string
    {
        $check = $this->getChecks()[$id] ?? null;
        return $check && method_exists($check, 'about') ? (string) $check->about() : '';
    }

    /**
     * The module's own spec of a registered, enabled module check (docs/checks/<id>.md), for the panel's "About
     * this check" dialog; null for anything else: an unknown or disabled id, the render entry, a project's
     * check (its docsUrl() points elsewhere) or a module check that brings its own docsUrl().
     *
     * The id is only ever compared with the registered ids; the path is built from a registered one, never from
     * what was asked for.
     */
    public function docFile(string $id): ?string
    {
        $check = $this->getChecks()[$id] ?? null;
        if (!$check instanceof Check || !preg_match('/^[a-z0-9-]+$/', $id)) {
            return null;
        }
        if ($this->docsFor($check, $id) !== sprintf((string) static::config()->get('docs_url'), rawurlencode($id))) {
            return null;
        }
        $file = dirname(__DIR__, 2) . '/docs/checks/' . $id . '.md';
        return is_file($file) ? $file : null;
    }

    /**
     * The check's own docsUrl(), for the "More information" link in the "About this check" dialog; '' for an
     * unknown id, a check without one, or a link that is not http(s) ({@see safeUrl()}). The module's published
     * spec is not returned: the dialog shows that spec itself.
     */
    public function moreInfoUrl(string $id): string
    {
        $check = $this->getChecks()[$id] ?? null;
        if (!$check instanceof Check || !method_exists($check, 'docsUrl')) {
            return '';
        }
        return static::safeUrl((string) $check->docsUrl());
    }

    /**
     * What the "For developers" fold of the dialog shows for a registered check without a spec of its own (a
     * project's check): its class, the key it is registered under, and its config (severity, priority,
     * thresholds), each value as text. Null for an unknown id.
     *
     * @return array{class: string, key: string, config: array<string, string>}|null
     */
    public function developerInfo(string $id): ?array
    {
        $check = $this->getChecks()[$id] ?? null;
        if (!$check instanceof Check) {
            return null;
        }
        $class = get_class($check);
        # A check that implements Check directly has no config: the interface's own answers then
        $values = method_exists($check, 'config')
            ? (array) Config::inst()->get($class)
            : ['group' => $check->group(), 'severity' => $check->severity(), 'priority' => $check->priority()];
        # Extensions are not settings of the check
        unset($values['extensions']);
        $config = [];
        foreach ($values as $name => $value) {
            if (is_object($value)) {
                continue;
            }
            $config[(string) $name] = match (true) {
                is_bool($value) => $value ? 'true' : 'false',
                $value === null => 'null',
                is_array($value) => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                default => (string) $value,
            };
        }
        return [
            'class' => $class,
            'key' => 'checks.' . $id,
            'config' => $config,
        ];
    }

    /**
     * $url when it is an absolute http or https URL with a host, else ''. For a link that comes from a check's
     * docsUrl(): never a javascript:, data: or other scheme, a protocol-relative or a relative link.
     */
    public static function safeUrl(string $url): string
    {
        if ($url !== trim($url) || preg_match('/[\x00-\x20\x7f]/', $url)) {
            return '';
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return '';
        }
        return in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) ? $url : '';
    }

    /**
     * Stored entries in the current locale: message, details and how-to-fix translated; the title and general
     * advice of a registered check taken from the check itself. Entries of the earlier format (plain text) are
     * shown as they are.
     *
     * @param array<string, array> $entries
     * @return array<string, array>
     */
    public function renderEntries(array $entries): array
    {
        $checks = $this->getChecks();
        foreach ($entries as $id => $entry) {
            $check = $checks[$id] ?? null;
            # The heading follows the outcome ("Title is not unique" for a failure); the goal stays available
            $entry['goalTitle'] = $this->displayTitle((string) $id, '', $entry['title'] ?? '');
            $entry['title'] = $this->displayTitle((string) $id, (string) ($entry['status'] ?? ''), $entry['title'] ?? '');
            $entry['message'] = CheckMessage::text($entry['message'] ?? '');
            # The panel shows the details as HTML, escaped, with file references linked to the Files admin
            $entry['detailsHtml'] = array_map([CheckMessage::class, 'html'], (array) ($entry['details'] ?? []));
            $entry['details'] = array_map([CheckMessage::class, 'text'], (array) ($entry['details'] ?? []));
            $howToFix = CheckMessage::text($entry['howToFix'] ?? '');
            if (($entry['status'] ?? '') === CheckResult::FAIL && $howToFix === '' && $check) {
                $howToFix = $check->howToFix();
            }
            $entry['howToFix'] = ($entry['status'] ?? '') === CheckResult::FAIL ? $howToFix : '';
            $entries[$id] = $entry;
        }
        return $entries;
    }

    /**
     * The heading of an entry in the current locale, for its outcome: the check's fail title for a failure, its
     * pass title for a pass, its goal title otherwise (skipped, or '' to ask for the goal). Computed when shown,
     * so stored rows of any age get it. A check that is no longer registered shows the goal title stored with it.
     *
     * @param string|array $storedTitle The title stored with the entry, plain or a {@see CheckMessage}
     */
    public function displayTitle(string $id, string $status, string|array $storedTitle = ''): string
    {
        if ($id === self::RENDER_ENTRY) {
            # Not a check: the entry only exists when the page did not render
            return $status === CheckResult::FAIL
                ? _t(__CLASS__ . '.RenderFailTitle', 'The page does not render')
                : _t(__CLASS__ . '.RenderTitle', 'The page renders');
        }
        $check = $this->getChecks()[$id] ?? null;
        if (!$check) {
            return CheckMessage::text($storedTitle);
        }
        $method = match ($status) {
            CheckResult::FAIL => 'failTitle',
            CheckResult::PASS => 'passTitle',
            default => null,
        };
        $title = $method && method_exists($check, $method) ? (string) $check->$method() : '';
        return $title !== '' ? $title : $check->title();
    }

    protected function runCheck(Check $check, PageAnalysis $analysis): CheckResult
    {
        if ($check->needsRender() && !$analysis->isRendered()) {
            return CheckResult::skipped(CheckMessage::_t(__CLASS__ . '.SkippedNoRender', 'Not checked: the page could not be rendered.'));
        }
        try {
            return $check->run($analysis);
        } catch (Throwable $e) {
            # One faulty check (a project's own, say) costs that check, never the panel
            $this->logger()->warning(sprintf('[seo] Check "%s" failed: %s', $check->id(), $e->getMessage()), [
                'exception' => $e,
            ]);
            return CheckResult::skipped(CheckMessage::_t(__CLASS__ . '.SkippedError', 'Not checked: the check failed ({message}).', [
                'message' => $e->getMessage(),
            ]));
        }
    }

    /**
     * The stored and transported form of one result.
     *
     * @return array{id:string, group:string, severity:string, priority:string, title:string, status:string,
     *               message:string|array, details:array, howToFix:string|array, docs:string, ignored:bool,
     *               ignoredBy:?array}
     */
    protected function entry(string $id, Check $check, CheckResult $result): array
    {
        return [
            'id' => $id,
            'group' => $check->group(),
            'severity' => $check->severity(),
            'priority' => $check->priority(),
            # Shown from the check itself in the reader's language; kept for a check that is later removed
            'title' => $check->title(),
            'status' => $result->getStatus(),
            'message' => $result->getMessage(),
            'details' => $result->getDetails(),
            # Only advice specific to this result is stored; the check's general advice is added when shown
            'howToFix' => $result->isFail() ? $result->getHowToFix() : '',
            'docs' => $this->docsFor($check, $id),
            # Depends on other pages too: the stored result goes stale when any page changes
            'crossPage' => $this->isCrossPage($check),
            'ignored' => false,
            'ignoredBy' => null,
        ];
    }

    protected function isCrossPage(Check $check): bool
    {
        return method_exists($check, 'isCrossPage') && $check->isCrossPage();
    }

    /**
     * The installed version of this module (Composer's pretty version, '' when Composer does not know it). Part
     * of {@see configHash()}, so every result is checked again after an update, without a release having to
     * remember to raise CHECKS_VERSION.
     */
    public function moduleVersion(): string
    {
        if (!class_exists(InstalledVersions::class) || !InstalledVersions::isInstalled('restruct/silverstripe-seo')) {
            return '';
        }
        return (string) InstalledVersions::getPrettyVersion('restruct/silverstripe-seo');
    }

    /**
     * A fingerprint of what the checks are: the enabled check ids, their classes and each class's config
     * (thresholds, severity, priority), the stored format, {@see CHECKS_VERSION} and the module version. Stored with every result; a
     * result checked under another fingerprint is stale. Read from config each time (not from the instances
     * kept by getChecks()), so a change made in this process counts too.
     */
    public function configHash(): string
    {
        $parts = [
            'version' => static::CHECKS_VERSION,
            'module' => $this->moduleVersion(),
            'format' => SeoCheckResult::FORMAT,
            'checks' => [],
        ];
        foreach ((array) static::config()->get('checks') as $id => $definition) {
            $definition = is_array($definition) ? $definition : ['class' => $definition];
            if (array_key_exists('enabled', $definition) && !$definition['enabled']) {
                continue;
            }
            $class = (string) ($definition['class'] ?? '');
            $parts['checks'][(string) $id] = [
                'class' => $class,
                'config' => $class !== '' && class_exists($class) ? Config::inst()->get($class) : null,
            ];
        }
        ksort($parts['checks']);
        return sha1((string) json_encode($parts, JSON_PARTIAL_OUTPUT_ON_ERROR));
    }

    protected function renderEntry(RenderResult $render): array
    {
        $status = $render->getStatusCode();
        $redirect = $status >= 300 && $status < 400;
        $toItself = $redirect && $this->redirectsToItself($render);
        $message = match (true) {
            $toItself => CheckMessage::_t(__CLASS__ . '.RenderRedirectedToItself', 'The page did not render: it redirected to its own address (status {status}), so the check never got to see it. The checks that read the rendered page were skipped.', ['status' => $status]),
            $redirect => CheckMessage::_t(__CLASS__ . '.RenderRedirected', 'The page did not render: it redirected (status {status}). The checks that read the rendered page were skipped.', ['status' => $status]),
            default => CheckMessage::_t(__CLASS__ . '.RenderFailed', 'The page did not render (status {status}). The checks that read the rendered page were skipped.', ['status' => $status]),
        };
        # Sending a page to its own address is a loop the preview does not show: the generic advice does not help
        $howToFix = $toItself
            ? CheckMessage::_t(__CLASS__ . '.RenderToItselfHowToFix', 'Open the page in a browser. If it shows normally, the redirect only happens when the page is checked: ask a developer to look at the code that sends this page to its own address. If the browser keeps reloading, the page redirects to itself for visitors too: fix that first.')
            : CheckMessage::_t(__CLASS__ . '.RenderHowToFix', 'Preview the draft. If it shows an error or sends you elsewhere, fix that first, then re-check.');
        return [
            'id' => self::RENDER_ENTRY,
            'group' => Check::GROUP_INDEXING,
            'severity' => Check::PROBLEM,
            'priority' => Check::HIGH,
            'title' => CheckMessage::_t(__CLASS__ . '.RenderTitle', 'The page renders'),
            'status' => CheckResult::FAIL,
            'message' => $message,
            'details' => array_values(array_filter([(string) $render->getError()])),
            'howToFix' => $howToFix,
            'docs' => '',
            'crossPage' => false,
            'ignored' => false,
            'ignoredBy' => null,
        ];
    }

    /**
     * Whether a redirect's Location is the rendered page's own URL (path compared without slashes at either end,
     * the query string ignored; an absolute URL on another host is never the page itself).
     */
    protected function redirectsToItself(RenderResult $render): bool
    {
        $location = trim((string) $render->getHeader('Location'));
        if ($location === '') {
            return false;
        }
        $host = parse_url($location, PHP_URL_HOST);
        if (is_string($host) && strcasecmp($host, (string) parse_url(Director::absoluteBaseURL(), PHP_URL_HOST)) !== 0) {
            return false;
        }
        $path = static fn (string $url): string => trim((string) parse_url(Director::makeRelative($url), PHP_URL_PATH), '/');
        return $path($location) === $path((string) $render->getPage()->Link());
    }

        protected function runsOnNoindex(Check $check): bool
    {
        return $check instanceof AbstractCheck && (bool) $check::config()->get('runs_on_noindex');
    }

    protected function logger(): LoggerInterface
    {
        return Injector::inst()->get(LoggerInterface::class);
    }
}
