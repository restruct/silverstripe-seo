<?php

namespace Restruct\Silverstripe\SEO\Tests\Checks;

use Restruct\Silverstripe\SEO\Checks\CheckRunner;
use Restruct\Silverstripe\SEO\Checks\Rules\H1MissingCheck;
use Restruct\Silverstripe\SEO\Control\SeoCheckController;
use Restruct\Silverstripe\SEO\Model\SeoCheckIgnore;
use Restruct\Silverstripe\SEO\Model\SeoCheckResult;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestBlock;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestPage;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckSpyController;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCustomTestCheck;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoDocumentedTestCheck;
use Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoExplainedTestCheck;
use SilverStripe\Control\HTTPResponse;
use SilverStripe\Core\Convert;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\i18n\i18n;
use SilverStripe\Security\Member;
use SilverStripe\Security\SecurityToken;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\SSViewer;

/**
 * The CMS endpoint behind the panel's "re-check" and "ignore" buttons: POST, CSRF-protected, editors only, and it
 * answers with results, never with the rendered page. Its "doc" action answers the "About this check" dialog
 * with the module's own spec of a registered check, rendered without any raw HTML.
 */
class SeoCheckControllerTest extends FunctionalTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoCheckTestPage::class,
        SeoCheckTestBlock::class,
    ];

    private bool $tokenWasEnabled;

    protected function setUp(): void
    {
        parent::setUp();
        # FunctionalTest::setUp() disabled the token; snapshot that, and restore what was there in tearDown
        $this->tokenWasEnabled = SecurityToken::is_enabled();
        SSViewer::config()->set('themes', ['restruct/silverstripe-seo:/tests/themes/seotest', '$default']);
        $config = SiteConfig::current_site_config();
        $config->Title = 'Example Site';
        $config->write();
    }

    protected function tearDown(): void
    {
        $this->tokenWasEnabled ? SecurityToken::enable() : SecurityToken::disable();
        parent::tearDown();
    }

    private function page(): SeoCheckTestPage
    {
        $page = SeoCheckTestPage::create([
            'Title' => 'Courses',
            'URLSegment' => 'courses',
            'HideH1' => true,
            'Content' => '<p>Short text.</p>',
        ]);
        $page->write();
        # In a block: the description fallback reads Content, and the results quote the description, so a
        # marker there would show up in the answer without the rendered page being in it
        SeoCheckTestBlock::create([
            'PageID' => $page->ID,
            'Title' => 'Block',
            'Content' => '<p>A marker sentence that only the rendered page contains.</p>',
        ])->write();
        return $page;
    }

    private function postAjax(string $action, array $data): HTTPResponse
    {
        return $this->post(
            SeoCheckController::singleton()->Link($action),
            $data,
            ['X-Requested-With' => 'XMLHttpRequest']
        );
    }

    public function testAnEditorGetsTheResults(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $response = $this->postAjax('recheck', ['ID' => $page->ID]);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertStringContainsString('application/json', (string) $response->getHeader('Content-Type'));
        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame($page->ID, $data['pageID']);
        $this->assertGreaterThanOrEqual(1, $data['counts']['warning']);
        $this->assertSame('fail', $data['results']['h1-missing']['status']);
        $this->assertStringContainsString('seo-checks', $data['panel']);
        $this->assertSame(1, SeoCheckResult::get()->filter('PageID', $page->ID)->count(), 'stored');

        # Results, never the rendered page itself
        $this->assertStringNotContainsString('A marker sentence', (string) $response->getBody());
        $this->assertStringNotContainsString('<html', (string) $response->getBody());
    }

    public function testGetIsRefused(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $response = $this->get(SeoCheckController::singleton()->Link('recheck') . '?ID=' . $page->ID);
        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame(0, SeoCheckResult::get()->filter('PageID', $page->ID)->count());
    }

    public function testAMissingCsrfTokenIsRefused(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        SecurityToken::enable();
        $response = $this->postAjax('recheck', ['ID' => $page->ID]);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(0, SeoCheckResult::get()->filter('PageID', $page->ID)->count());

        # Control: the same request with the token is accepted
        $response = $this->postAjax('recheck', [
            'ID' => $page->ID,
            SecurityToken::inst()->getName() => SecurityToken::inst()->getValue(),
        ]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    public function testACmsUserWhoCannotEditThePageGets403(): void
    {
        $page = $this->page();
        $page->CanEditType = 'OnlyTheseUsers';
        $page->write();
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertFalse($page->canEdit());

        $response = $this->postAjax('recheck', ['ID' => $page->ID]);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(0, SeoCheckResult::get()->filter('PageID', $page->ID)->count());
    }

    public function testAVisitorWithoutCmsAccessGets403(): void
    {
        $page = $this->page();
        $response = $this->postAjax('recheck', ['ID' => $page->ID]);
        $this->assertSame(403, $response->getStatusCode());

        $this->logInWithPermission('SOME_OTHER_PERMISSION');
        $response = $this->postAjax('recheck', ['ID' => $page->ID]);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(0, SeoCheckResult::get()->filter('PageID', $page->ID)->count());
    }

    public function testTheSessionLockIsReleasedOnlyAfterAuthorisation(): void
    {
        # The render can take seconds; holding the session lock that long blocks the editor's other CMS requests
        Injector::inst()->registerService(SeoCheckSpyController::create(), SeoCheckController::class);
        SeoCheckSpyController::$calls = [];
        $page = $this->page();

        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $page->CanEditType = 'OnlyTheseUsers';
        $page->write();
        $this->assertSame(403, $this->postAjax('recheck', ['ID' => $page->ID])->getStatusCode());
        $this->assertSame([], SeoCheckSpyController::$calls, 'not for a refused request');

        $this->logInWithPermission('ADMIN');
        $this->assertSame(200, $this->postAjax('recheck', ['ID' => $page->ID])->getStatusCode());
        $this->assertSame(['release'], SeoCheckSpyController::$calls);
    }

    public function testAnUnknownPageIs404(): void
    {
        $this->logInWithPermission('ADMIN');
        $this->assertSame(404, $this->postAjax('recheck', ['ID' => 987654])->getStatusCode());
        $this->assertSame(404, $this->postAjax('recheck', [])->getStatusCode());
    }

    public function testAnEditorCanIgnoreAndUnignoreACheck(): void
    {
        $page = $this->page();
        $member = $this->logInWithPermission('ADMIN');
        $response = $this->postAjax('ignore', ['ID' => $page->ID, 'Check' => 'h1-missing', 'Ignore' => 1]);
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $ignore = SeoCheckIgnore::get()->filter(['PageID' => $page->ID, 'CheckID' => 'h1-missing'])->first();
        $this->assertNotNull($ignore);
        $this->assertSame($member, (int) $ignore->MemberID);
        $data = json_decode((string) $response->getBody(), true);
        $this->assertTrue($data['results']['h1-missing']['ignored']);

        $this->postAjax('ignore', ['ID' => $page->ID, 'Check' => 'h1-missing', 'Ignore' => 0]);
        $this->assertSame(0, SeoCheckIgnore::get()->filter('PageID', $page->ID)->count());
    }

    public function testIgnoringAnUnknownCheckIsRefused(): void
    {
        $page = $this->page();
        $this->logInWithPermission('ADMIN');
        $response = $this->postAjax('ignore', ['ID' => $page->ID, 'Check' => 'no-such-check', 'Ignore' => 1]);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame(0, SeoCheckIgnore::get()->count());
    }

    public function testIgnoringNeedsEditRightsToo(): void
    {
        $page = $this->page();
        $page->CanEditType = 'OnlyTheseUsers';
        $page->write();
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $response = $this->postAjax('ignore', ['ID' => $page->ID, 'Check' => 'h1-missing', 'Ignore' => 1]);
        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame(0, SeoCheckIgnore::get()->count());
    }

    private function getDoc($check, bool $ajax = true): HTTPResponse
    {
        $query = is_array($check) ? http_build_query(['check' => $check]) : 'check=' . rawurlencode((string) $check);
        return $this->get(
            SeoCheckController::singleton()->Link('doc') . '?' . $query,
            null,
            $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : []
        );
    }

    public function testTheDocOfARegisteredCheckIsRendered(): void
    {
        $this->logInWithPermission('ADMIN');
        $response = $this->getDoc('title-width');

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertStringContainsString('application/json', (string) $response->getHeader('Content-Type'));
        $this->assertSame('nosniff', $response->getHeader('X-Content-Type-Options'));
        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('title-width', $data['check']);
        # The check's own title, as the panel names it: the spec's heading ("title-width: ...") is for developers
        $this->assertSame('Title fits in a search result', $data['title']);
        $this->assertStringContainsString('<h3>What it checks</h3>', $data['html']);
        $this->assertStringContainsString('<code>max_pixels</code>', $data['html']);
        $this->assertStringContainsString('<pre><code>', $data['html']);
        $this->assertStringContainsString(
            '<a href="https://developers.google.com/search/docs/appearance/title-link" target="_blank"',
            $data['html']
        );
    }

    public function testADocNeedsCmsAccessButNoPageRights(): void
    {
        # Not about a page: a CMS user who may edit nothing still reads what a check is for
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertSame(200, $this->getDoc('h1-missing')->getStatusCode());
    }

    public function testADocWithoutCmsAccessIs403(): void
    {
        $this->assertSame(403, $this->getDoc('h1-missing')->getStatusCode(), 'logged out');
        $this->logInWithPermission('SOME_OTHER_PERMISSION');
        $response = $this->getDoc('h1-missing');
        $this->assertSame(403, $response->getStatusCode());
        $this->assertStringNotContainsString('What it checks', (string) $response->getBody());
        # Refused before the key is looked at: an unknown key is no different from a known one
        $this->assertSame(403, $this->getDoc('no-such-check')->getStatusCode());
    }

    public function testAnUnknownKeyIs404AndNeverReadAsAPath(): void
    {
        $this->logInWithPermission('ADMIN');
        foreach ([
            'no-such-check',
            '',
            # Not a registered check, whatever file it names
            '../../README',
            '../dropped-checks',
            'h1-missing.md',
            'H1-MISSING',
            'render',
            ['h1-missing'],
        ] as $check) {
            $response = $this->getDoc($check);
            $this->assertSame(404, $response->getStatusCode(), json_encode($check));
            $this->assertStringNotContainsString('What it checks', (string) $response->getBody());
        }
        $this->assertSame(404, $this->get(SeoCheckController::singleton()->Link('doc'))->getStatusCode(), 'no key');
    }

    public function testADisabledCheckHasNoDoc(): void
    {
        # Not registered once disabled, though its spec is still in docs/checks/
        CheckRunner::config()->merge('checks', ['h1-missing' => ['enabled' => false]]);
        $this->logInWithPermission('ADMIN');
        $this->assertSame(404, $this->getDoc('h1-missing')->getStatusCode());
        $this->assertSame(200, $this->getDoc('title-width')->getStatusCode(), 'control: an enabled one does');
    }

    public function testAProjectCheckIsServedToo(): void
    {
        # Opens in the CMS dialog like a module check (product owner's call, 2026-11-28); its docsUrl() is a
        # link inside the dialog
        CheckRunner::config()->merge('checks', ['custom-documented' => ['class' => SeoDocumentedTestCheck::class]]);
        $this->logInWithPermission('ADMIN');
        $this->assertTrue(CheckRunner::singleton()->hasCheck('custom-documented'));
        $response = $this->getDoc('custom-documented');
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame('custom-documented', $data['check']);
        $this->assertSame(Convert::raw2xml('Title says "Draft"'), $data['title']);
        $this->assertStringContainsString(Convert::raw2xml('Take "Draft" out of the title.'), $data['html']);
        $this->assertStringContainsString('href="https://docs.example.test/seo/custom-documented"', $data['html']);
    }

    public function testNoRawHtmlOfTheSpecPassesThrough(): void
    {
        # The h1-missing spec mentions `<h1>` and `<main>`: they arrive as text
        $this->logInWithPermission('ADMIN');
        $data = json_decode((string) $this->getDoc('h1-missing')->getBody(), true);
        $this->assertStringContainsString('&lt;h1&gt;', $data['html']);
        $this->assertStringContainsString('&lt;main&gt;', $data['html']);
        $this->assertStringNotContainsString('<h1', $data['html']);
        $this->assertStringNotContainsString('<main', $data['html']);
    }

    private function docHtml(string $check): string
    {
        $data = json_decode((string) $this->getDoc($check)->getBody(), true);
        $this->assertIsArray($data, $check);
        return (string) $data['html'];
    }

    public function testTheDocStartsWithAnEditorSection(): void
    {
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $data = json_decode((string) $this->getDoc('h1-missing')->getBody(), true);
        $this->assertSame('Main heading (H1)', $data['title']);
        $html = $data['html'];
        $this->assertStringContainsString('<div class="seo-checks-doc__editor">', $html);
        # What it checks and why, in editor's words
        $this->assertStringContainsString('Checks that the page has a main heading (Heading 1).', $html);
        # The check's own how-to-fix advice, the one the panel shows, not a copy of it
        $this->assertStringContainsString('<h3>How to fix</h3>', $html);
        $this->assertStringContainsString(Convert::raw2xml(H1MissingCheck::create()->howToFix()), $html);
    }

    public function testTheDeveloperSpecIsOnlyForAdmins(): void
    {
        # Not hidden in the browser: left out of the answer
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $html = $this->docHtml('h1-missing');
        $this->assertStringContainsString('seo-checks-doc__editor', $html, 'control: the editor part is there');
        $this->assertStringNotContainsString('seo-checks-doc__developer', $html);
        $this->assertStringNotContainsString('For developers', $html);
        $this->assertStringNotContainsString('What it checks', $html);
        $this->assertStringNotContainsString('H1MissingCheck', $html);
        $this->assertStringNotContainsString('enabled: false', $html);

        $this->logInWithPermission('ADMIN');
        $html = $this->docHtml('h1-missing');
        # Folded away under its summary, after the editor part
        $this->assertMatchesRegularExpression(
            '#<details class="seo-checks-doc__developer">\s*<summary>For developers</summary>.*<h3>What it checks</h3>.*H1MissingCheck.*</details>#s',
            $html
        );
        $this->assertLessThan(strpos($html, 'seo-checks-doc__developer'), strpos($html, 'seo-checks-doc__editor'));
    }

    public function testTheEditorSectionIsTranslated(): void
    {
        $member = Member::get()->byID($this->logInWithPermission('ADMIN'));
        $member->Locale = 'nl_NL';
        $member->write();

        $data = json_decode((string) $this->getDoc('h1-missing')->getBody(), true);
        $this->assertSame('Hoofdkop (H1)', $data['title']);
        $this->assertStringContainsString('Controleert of de pagina een hoofdkop (Kop 1) heeft.', $data['html']);
        $this->assertStringContainsString('<h3>Oplossen</h3>', $data['html']);
        $this->assertStringContainsString(
            Convert::raw2xml(i18n::with_locale('nl_NL', fn () => H1MissingCheck::create()->howToFix())),
            $data['html']
        );
        $this->assertStringContainsString('<summary>Voor ontwikkelaars</summary>', $data['html']);
        # The spec itself is English only
        $this->assertStringContainsString('<h3>What it checks</h3>', $data['html']);
    }

    private function registerExplained(string $docsLink = ''): void
    {
        CheckRunner::config()->merge('checks', ['custom-explained' => ['class' => SeoExplainedTestCheck::class]]);
        SeoExplainedTestCheck::config()->set('docs_link', $docsLink);
    }

    public function testAProjectCheckExplainsItselfWithAMoreInformationLink(): void
    {
        $this->registerExplained('https://docs.example.test/seo/custom-explained');
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $html = $this->docHtml('custom-explained');
        $this->assertMatchesRegularExpression('#^<div class="seo-checks-doc__editor">#', $html);
        # about(), escaped, then the check's how-to-fix advice
        $this->assertStringContainsString(Convert::raw2xml('Checks that the title does not still say "Draft" & the like.'), $html);
        $this->assertStringContainsString('<h3>How to fix</h3>', $html);
        $this->assertStringContainsString(Convert::raw2xml('Take "Draft" out of the title.'), $html);
        # docsUrl() as a link in the editor section, in a new tab
        $this->assertMatchesRegularExpression(
            '#<div class="seo-checks-doc__editor">.*<a href="https://docs\.example\.test/seo/custom-explained" target="_blank" rel="noopener noreferrer">More information</a>.*</div>#s',
            $html
        );
    }

    public function testTheMoreInformationLinkIsTranslated(): void
    {
        $this->registerExplained('https://docs.example.test/seo/custom-explained');
        $member = Member::get()->byID($this->logInWithPermission('CMS_ACCESS_CMSMain'));
        $member->Locale = 'nl_NL';
        $member->write();
        $this->assertStringContainsString('>Meer informatie</a>', $this->docHtml('custom-explained'));
    }

    public function testAModuleCheckHasNoMoreInformationLink(): void
    {
        # Its spec is in the dialog already
        $this->logInWithPermission('ADMIN');
        $html = $this->docHtml('h1-missing');
        $this->assertStringContainsString('seo-checks-doc__developer', $html, 'control: the spec is there');
        $this->assertStringNotContainsString('More information', $html);
        $this->assertStringNotContainsString('github.com/restruct/silverstripe-seo', $html);
    }

    public function testACheckWithNeitherAboutNorDocsUrlShowsItsTitleAndFix(): void
    {
        CheckRunner::config()->merge('checks', ['custom-draft-title' => ['class' => SeoCustomTestCheck::class]]);
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $response = $this->getDoc('custom-draft-title');
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame(Convert::raw2xml('Title says "Draft"'), $data['title']);
        $this->assertStringContainsString('<h3>How to fix</h3>', $data['html']);
        $this->assertStringContainsString(Convert::raw2xml('Take "Draft" out of the title.'), $data['html']);
        $this->assertStringNotContainsString('More information', $data['html']);
        $this->assertStringNotContainsString('<a ', $data['html']);
    }

    public function testTheDeveloperFoldOfAProjectCheckIsBuiltFromItsConfig(): void
    {
        $this->registerExplained();
        $this->logInWithPermission('ADMIN');
        $html = $this->docHtml('custom-explained');
        $this->assertMatchesRegularExpression(
            '#<details class="seo-checks-doc__developer">\s*<summary>For developers</summary>.*</details>#s',
            $html
        );
        preg_match('#<details class="seo-checks-doc__developer">.*</details>#s', $html, $fold);
        $fold = $fold[0];
        $this->assertStringContainsString(Convert::raw2xml(SeoExplainedTestCheck::class), $fold);
        # Where it is registered, and its config: severity, priority and its own threshold
        $this->assertStringContainsString('checks.custom-explained', $fold);
        $this->assertMatchesRegularExpression('#<code>severity</code>: <code>problem</code>#', $fold);
        $this->assertMatchesRegularExpression('#<code>priority</code>: <code>high</code>#', $fold);
        $this->assertMatchesRegularExpression('#<code>max_drafts</code>: <code>3</code>#', $fold);
        $this->assertMatchesRegularExpression('#<code>needs_render</code>: <code>false</code>#', $fold);
        $this->assertLessThan(strpos($html, 'seo-checks-doc__developer'), strpos($html, 'seo-checks-doc__editor'));
    }

    public function testANonAdminGetsNoDeveloperFoldOfAProjectCheck(): void
    {
        $this->registerExplained();
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $html = $this->docHtml('custom-explained');
        $this->assertStringContainsString('seo-checks-doc__editor', $html, 'control: the editor part is there');
        $this->assertStringNotContainsString('seo-checks-doc__developer', $html);
        $this->assertStringNotContainsString('For developers', $html);
        $this->assertStringNotContainsString('SeoExplainedTestCheck', $html);
        $this->assertStringNotContainsString('max_drafts', $html);
    }

    public function testAnUnregisteredOrDisabledProjectCheckIs404(): void
    {
        $this->logInWithPermission('ADMIN');
        # Its class exists, but it is not in the registry
        $this->assertSame(404, $this->getDoc('custom-explained')->getStatusCode(), 'not registered');
        $this->registerExplained();
        $this->assertSame(200, $this->getDoc('custom-explained')->getStatusCode(), 'control: registered');
        CheckRunner::config()->merge('checks', ['custom-explained' => ['enabled' => false]]);
        $this->assertSame(404, $this->getDoc('custom-explained')->getStatusCode(), 'disabled');
        # The class name is no key either
        $this->assertSame(404, $this->getDoc(SeoExplainedTestCheck::class)->getStatusCode(), 'class name');
    }

    public function testTheMoreInformationLinkIsEscaped(): void
    {
        $this->registerExplained('https://docs.example.test/seo?a=1&b="><script>alert(1)</script>');
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $html = $this->docHtml('custom-explained');
        $this->assertStringContainsString(
            'href="https://docs.example.test/seo?a=1&amp;b=&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"',
            $html
        );
        $this->assertStringNotContainsString('<script', $html);
    }

    public function testOnlyAnHttpOrHttpsDocsUrlIsLinked(): void
    {
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        foreach ([
            'javascript:alert(1)',
            'JavaScript:alert(1)',
            ' javascript:alert(1)',
            'data:text/html,<b>x</b>',
            'vbscript:msgbox(1)',
            'ftp://docs.example.test/seo',
            '//docs.example.test/seo',
            '/admin/somewhere',
            'https:///no-host',
            'docs.example.test/seo',
        ] as $url) {
            $this->registerExplained($url);
            $html = $this->docHtml('custom-explained');
            $this->assertStringContainsString('seo-checks-doc__editor', $html, "control: $url");
            $this->assertStringNotContainsString('More information', $html, $url);
            $this->assertStringNotContainsString('<a ', $html, $url);
        }
        $this->registerExplained('http://docs.example.test/seo');
        $this->assertStringContainsString('href="http://docs.example.test/seo"', $this->docHtml('custom-explained'), 'control: http');
    }

    public function testEveryModuleCheckExplainsItselfToEditorsInEnglishAndDutch(): void
    {
        $runner = CheckRunner::singleton();
        $ids = array_filter(array_keys($runner->getChecks()), fn ($id) => $runner->docFile($id) !== null);
        $this->assertCount(23, $ids, 'control: the module checks');
        foreach ($ids as $id) {
            $en = i18n::with_locale('en_US', fn () => $runner->about($id));
            $nl = i18n::with_locale('nl_NL', fn () => $runner->about($id));
            $this->assertNotSame('', $en, "$id en");
            $this->assertNotSame('', $nl, "$id nl");
            $this->assertNotSame($en, $nl, "$id is translated");
        }
    }
}
