<?php

namespace Restruct\Silverstripe\SEO\Tests\Checks;

use Restruct\Silverstripe\SEO\Checks\CheckRunner;
use Restruct\Silverstripe\SEO\Checks\Rules\DescriptionLengthCheck;
use Restruct\Silverstripe\SEO\Checks\Rules\TitleWidthCheck;
use Restruct\Silverstripe\SEO\Forms\SeoChecksField;
use Restruct\Silverstripe\SEO\Forms\SeoSnippetPreviewField;
use Restruct\Silverstripe\SEO\Model\SeoCheckIgnore;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\CMS\Model\RedirectorPage;
use SilverStripe\Core\Convert;
use SilverStripe\Security\Security;

/**
 * The panel in the page's SEO section, as the server renders it (so it works without JavaScript), and the
 * thresholds it hands to the live field layer.
 */
class SeoChecksPanelTest extends ChecksTestCase
{
    private function panel($page): SeoChecksField
    {
        $field = $page->getCMSFields()->dataFieldByName('SeoChecks')
            ?? $page->getCMSFields()->fieldByName('Root.SEO.Sections.Checks')?->getChildren()->fieldByName('SeoChecks');
        $this->assertInstanceOf(SeoChecksField::class, $field);
        return $field;
    }

    public function testThePanelAndThePreviewOpenTheSeoTab(): void
    {
        $page = $this->page();
        # In sub-tabs (product owner's call, 2026-11-28): the checks on the first, the search result preview at
        # the top of "Search and sharing", before the fields
        $fields = $page->getCMSFields();
        $checks = $fields->fieldByName('Root.SEO.Sections.Checks');
        $search = $fields->fieldByName('Root.SEO.Sections.Search');
        $this->assertInstanceOf(SeoChecksField::class, $checks->getChildren()->fieldByName('SeoChecks'));
        $this->assertInstanceOf(SeoSnippetPreviewField::class, $search->getChildren()->fieldByName('SeoSnippetPreview'));
        $names = array_map(fn ($f) => $f->getName(), $search->getChildren()->toArray());
        $this->assertSame(['SeoSnippetPreview'], array_slice($names, 0, 1));
        # Not a data field: nothing is saved from it
        $this->assertFalse($checks->getChildren()->fieldByName('SeoChecks')->hasData());
    }

    public function testNoPanelOnARedirectorOrAnUnsavedPage(): void
    {
        $this->assertNull(RedirectorPage::create()->getCMSFields()->fieldByName('Root.SEO'));
        $unsaved = \Restruct\Silverstripe\SEO\Tests\Stub\Checks\SeoCheckTestPage::create();
        $tab = $unsaved->getCMSFields()->fieldByName('Root.SEO');
        $this->assertNull($tab->getChildren()->fieldByName('SeoChecks'));
    }

    public function testNoPanelOnAPageTheMemberCannotEdit(): void
    {
        # Results stored from an editor's render; a member who may only view the page must not see them
        $page = $this->page(['HideH1' => true]);
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        $page->CanEditType = 'OnlyTheseUsers';
        $page->write();
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertFalse($page->canEdit());
        $this->assertTrue($page->canView());

        $tab = $page->getCMSFields()->fieldByName('Root.SEO');
        $this->assertNull($tab->getChildren()->fieldByName('SeoChecks'));
    }

    public function testThePanelRendersStoredResultsGroupedWithCountsAndNoScore(): void
    {
        $page = $this->page(['HideH1' => true, 'ShowInMenus' => false, 'Content' => static::GOOD_TEXT . '<p>TODO</p>']);
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());

        $html = (string) $this->panel($page)->FieldHolder();
        $this->assertStringContainsString('1 problem', $html);
        $this->assertStringContainsString('2 warnings', $html);
        # Grouped, with message, priority and how to fix, as plain server-side HTML
        $this->assertMatchesRegularExpression('#<h\d[^>]*>\s*Content\s*</h\d>#', $html);
        $this->assertStringContainsString('data-check="placeholder-text"', $html);
        $this->assertStringContainsString('data-check="h1-missing"', $html);
        $this->assertStringContainsString('High priority', $html);
        $this->assertStringContainsString('How to fix', $html);
        $this->assertStringContainsString('TODO', $html);
        $this->assertDoesNotMatchRegularExpression('#score#i', $html);
        $this->assertStringNotContainsString('data-check="url-segment"', $html, 'passed checks are not listed');
    }

    public function testThePanelEscapesCheckOutput(): void
    {
        $page = $this->page(['Content' => static::GOOD_TEXT . '<p><img src="/x.jpg?a=<b>" ></p>']);
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        $html = (string) $this->panel($page)->FieldHolder();
        $this->assertStringNotContainsString('<b>', $html);
        # Absence alone would also pass if the detail were dropped: the escaped form must be there
        $this->assertStringContainsString('/x.jpg?a=&lt;b&gt;', $html);

        # A message parameter (the title, in a translated message) is escaped as well
        $titled = $this->page(['MetaTitle' => 'Courses <i>new</i>', 'HideH1' => true]);
        $this->page(['MetaTitle' => 'Courses <i>new</i>'], [], true);
        CheckRunner::singleton()->checkPage($titled, Security::getCurrentUser());
        $html = (string) $this->panel($titled)->FieldHolder();
        $this->assertStringNotContainsString('<i>', $html);
        $this->assertStringContainsString('Courses &lt;i&gt;new&lt;/i&gt;', $html);
    }

    public function testAnIgnoredCheckIsListedSeparately(): void
    {
        $page = $this->page(['HideH1' => true]);
        SeoCheckIgnore::ignore($page, 'h1-missing', Security::getCurrentUser());
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        $html = (string) $this->panel($page)->FieldHolder();
        # Separate from the failures, in the folded list of passed checks (product owner's call, 2026-11-28)
        $this->assertMatchesRegularExpression('#seo-checks__passed.*seo-checks__item--ignored[^>]*data-check="h1-missing"#s', $html);
        $this->assertStringContainsString('Ignored by', $html);
    }

    public function testGroupHeadingsAreH2WithTheAdminsH2Styling(): void
    {
        # Review finding after 0.8.1: h2, not h4, for the group subheadings ("Content", "Not checked")
        $page = $this->page(['HideH1' => true, 'Content' => static::GOOD_TEXT . '<p>TODO</p>']);
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        $html = (string) $this->panel($page)->FieldHolder();
        $this->assertMatchesRegularExpression('#<h2 class="seo-checks__group-title">\s*Content\s*</h2>#', $html);
        $this->assertStringNotContainsString('<h4 class="seo-checks__group-title"', $html);

        # The admin's h2 is large: the panel sets its own size and margins
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/client/dist/css/seo-checks.css');
        $this->assertSame(1, preg_match('#h2\.seo-checks__group-title\s*\{([^}]*)\}#', $css, $rule));
        # Product owner's decision, 2026-11-30: the group titles take the admin's own h2 size and weight (at 1rem
        # and 600 they still looked like the old h4); the panel keeps only their spacing
        // $this->assertMatchesRegularExpression('#font-size:\s*1rem#', $rule[1]);
        $this->assertDoesNotMatchRegularExpression('#font-(size|weight):#', $rule[1]);
        $this->assertMatchesRegularExpression('#margin:#', $rule[1]);
    }

    public function testTheFoldHasAStableKeySoItCanBeReopenedAfterARecheck(): void
    {
        $page = $this->page();
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        $html = (string) $this->panel($page)->FieldHolder();
        $this->assertMatchesRegularExpression('#<details class="seo-checks__passed" data-seo-fold="passed">#', $html);
    }

    public function testWithoutStoredResultsThePanelAsksForACheck(): void
    {
        $html = (string) $this->panel($this->page())->FieldHolder();
        $this->assertStringContainsString('data-seo-stale="1"', $html);
        $this->assertStringContainsString('Not checked yet', $html);
        $this->assertStringContainsString('data-recheck-url="' . Convert::raw2att('admin/seo-checks/recheck'), $html);
    }

    public function testAStaleResultIsMarkedSo(): void
    {
        $page = $this->page();
        CheckRunner::singleton()->checkPage($page, Security::getCurrentUser());
        $this->assertStringContainsString('data-seo-stale="0"', (string) $this->panel($page)->FieldHolder());
        $page->Title = 'Changed';
        $page->write();
        $html = (string) $this->panel($page)->FieldHolder();
        $this->assertStringContainsString('data-seo-stale="1"', $html);
        $this->assertStringContainsString('changed since', $html);
    }

    public function testTheSnippetPreviewIsRenderedServerSide(): void
    {
        $page = $this->page(['MetaTitle' => 'Pottery for beginners', 'URLSegment' => 'pottery']);
        $html = (string) $page->getCMSFields()->fieldByName('Root.SEO.Sections.Search')->getChildren()
            ->fieldByName('SeoSnippetPreview')->FieldHolder();
        $this->assertStringContainsString('Pottery for beginners | Example Site', $html);
        $this->assertStringContainsString('pottery', $html);
        $this->assertStringContainsString(static::GOOD_DESCRIPTION, $html);
    }

    public function testThresholdsAreExportedFromTheCheckConfig(): void
    {
        TitleWidthCheck::config()->set('max_pixels', 555);
        DescriptionLengthCheck::config()->set('min_length', 33);
        DescriptionLengthCheck::config()->set('max_length', 144);
        $page = $this->page();
        $field = $page->getCMSFields()->fieldByName('Root.SEO.Sections.Search')->getChildren()->fieldByName('SeoSnippetPreview');
        $config = $field->getClientConfig();

        $this->assertSame(555, $config['title']['maxPixels']);
        $this->assertSame(33, $config['description']['min']);
        $this->assertSame(144, $config['description']['max']);
        $this->assertSame(' | ', $config['title']['separator']);
        $this->assertSame('Example Site', $config['title']['suffix']);
        $this->assertArrayHasKey('W', $config['title']['widths']);
        # The same numbers reach the browser, as JSON in an attribute
        $html = (string) $field->FieldHolder();
        $this->assertStringContainsString('data-seo-config="' . Convert::raw2att(json_encode($config)) . '"', $html);
    }

    public function testTheClientFilesAreLoadedInTheCms(): void
    {
        $js = (array) LeftAndMain::config()->get('extra_requirements_javascript');
        $css = (array) LeftAndMain::config()->get('extra_requirements_css');
        $this->assertArrayHasKey('restruct/silverstripe-seo:client/dist/js/seo-checks.js', $js);
        $this->assertArrayHasKey('restruct/silverstripe-seo:client/dist/css/seo-checks.css', $css);
        $base = dirname(__DIR__, 2) . '/client/dist';
        $this->assertFileExists("$base/js/seo-checks.js");
        $this->assertFileExists("$base/css/seo-checks.css");
    }
}
