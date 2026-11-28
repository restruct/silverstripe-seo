<?php

namespace Restruct\Silverstripe\SEO\Tests;

use Restruct\Silverstripe\SEO\Tests\Stub\SeoTestPage;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\Tab;
use SilverStripe\Forms\TabSet;
use SilverStripe\i18n\i18n;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * The SEO tab holds sub-tabs (product owner's call, 2026-11-28; as the old liveseo module had them): "Checks"
 * with the checks panel, first and open by default; "Search and sharing" with the search result preview and
 * every field; "Structured data" with the editor summary and the developers' fold. A sub-tab with nothing in it
 * (no checks on an unsaved page) is left out. Their paths follow `seo_tab`.
 */
class SeoSubTabsTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoTestPage::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $config = SiteConfig::current_site_config();
        $config->Title = 'Example Site';
        $config->write();
        $this->logInWithPermission('ADMIN');
    }

    private function savedPage(): SeoTestPage
    {
        $page = SeoTestPage::create(['Title' => 'About us', 'URLSegment' => 'about-us']);
        $page->write();
        return $page;
    }

    /**
     * @return string[] The names of a tab's own children, in order
     */
    private function names(Tab $tab): array
    {
        return array_values(array_map(fn ($f) => $f->getName(), $tab->getChildren()->toArray()));
    }

    public function testTheSeoTabHoldsThreeSubTabsInOrder(): void
    {
        $fields = $this->savedPage()->getCMSFields();
        $set = $fields->fieldByName('Root.SEO.Sections');
        $this->assertInstanceOf(TabSet::class, $set);
        $this->assertSame(['Checks', 'Search', 'StructuredData'], array_map(fn ($t) => $t->getName(), $set->Tabs()->toArray()));
        $this->assertSame(['Sections'], $this->names($fields->fieldByName('Root.SEO')), 'nothing else on the SEO tab itself');

        $this->assertSame('Checks', $fields->fieldByName('Root.SEO.Sections.Checks')->Title());
        $this->assertSame('Search and sharing', $fields->fieldByName('Root.SEO.Sections.Search')->Title());
        $this->assertSame('Structured data', $fields->fieldByName('Root.SEO.Sections.StructuredData')->Title());
    }

    public function testEachSubTabHoldsItsPart(): void
    {
        $fields = $this->savedPage()->getCMSFields();
        $this->assertSame(['SeoChecks'], $this->names($fields->fieldByName('Root.SEO.Sections.Checks')));
        $this->assertSame([
            'SeoSnippetPreview',
            'MetaTitle',
            'MetaDescription',
            'SeoRobots',
            'CanonicalPageID',
            'CanonicalURL',
            'SeoSharingHeader',
            'SEOFBdescription',
            'OGImage',
            'ExtraMeta',
        ], $this->names($fields->fieldByName('Root.SEO.Sections.Search')));
        $this->assertSame(['SeoSchemaPreview'], $this->names($fields->fieldByName('Root.SEO.Sections.StructuredData')));
    }

    public function testTheTitlesAreTranslated(): void
    {
        $page = $this->savedPage();
        $fields = i18n::with_locale('nl_NL', fn () => $page->getCMSFields());
        $this->assertSame('SEO-controles', $fields->fieldByName('Root.SEO.Sections.Checks')->Title());
        $this->assertSame('Zoekmachines en delen', $fields->fieldByName('Root.SEO.Sections.Search')->Title());
        $this->assertSame('Gestructureerde gegevens', $fields->fieldByName('Root.SEO.Sections.StructuredData')->Title());
    }

    public function testAnUnsavedPageHasOnlyTheSearchSubTab(): void
    {
        $fields = SeoTestPage::create(['Title' => 'New'])->getCMSFields();
        $set = $fields->fieldByName('Root.SEO.Sections');
        $this->assertSame(['Search'], array_map(fn ($t) => $t->getName(), $set->Tabs()->toArray()));
    }

    public function testThePathsFollowSeoTab(): void
    {
        SeoTestPage::config()->set('seo_tab', 'Root.Search');
        $fields = $this->savedPage()->getCMSFields();
        $this->assertNull($fields->fieldByName('Root.SEO'));
        $this->assertNotNull($fields->fieldByName('Root.Search.Sections.Checks')?->getChildren()->fieldByName('SeoChecks'));
        $this->assertNotNull($fields->fieldByName('Root.Search.Sections.Search')?->getChildren()->dataFieldByName('MetaTitle'));
    }

    public function testAStructuredDataActionNamesTheSubTab(): void
    {
        # The WebPage's description is core's MetaDescription (labelled "Meta Description"), now on "Search and sharing"
        $field = $this->savedPage()->getCMSFields()->fieldByName('Root.SEO.Sections.StructuredData')->getChildren()->fieldByName('SeoSchemaPreview');
        $this->assertStringContainsString(
            "Web page: fill in the &#039;Meta Description&#039; field under SEO &gt; Search and sharing on this page.",
            (string) $field->getContent()
        );
    }

    public function testThePanelScriptMeasuresNoLayout(): void
    {
        # The panel and the preview can sit in a sub-tab that is hidden when the form loads. Entwine's onmatch
        # fires on hidden elements too, so the script must not measure anything there (a hidden element
        # measures 0): the preview's title width comes from a character table, not from the layout
        $js = (string) file_get_contents(dirname(__DIR__) . '/client/dist/js/seo-checks.js');
        foreach (['offsetWidth', 'clientWidth', 'getBoundingClientRect', '.width()', '.height()', ':visible'] as $layout) {
            $this->assertStringNotContainsString($layout, $js, $layout);
        }
        $this->assertStringContainsString('titleWidth', $js, 'control: the width is computed');
    }
}
