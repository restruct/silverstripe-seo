<?php

namespace Restruct\Silverstripe\SEO\Tests;

use Restruct\Silverstripe\SEO\Tests\Stub\SeoTestPage;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\Tab;
use SilverStripe\Forms\TabSet;
use SilverStripe\i18n\i18n;
use SilverStripe\SiteConfig\SiteConfig;
use Restruct\Silverstripe\SEO\Forms\CanonicalLinkFormField;
use Restruct\Silverstripe\SEO\AI\MetaSuggester;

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
            # The AI suggestions under the description, with the optional restruct/silverstripe-ai (phase 7, product
            # owner's approval, 2026-11-30); an admin gets it even with AI off (disabled, with the reason)
            ...(class_exists(MetaSuggester::class) ? ['SeoMetaSuggest'] : []),
            'SeoRobots',
            # One canonical field with restruct/silverstripe-namedlinkfield, else two (product owner's call,
            # 2026-11-28)
            ...(class_exists(CanonicalLinkFormField::class) ? ['Canonical'] : ['CanonicalPageID', 'CanonicalURL']),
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

    public function testTheSubTabIdsArePrefixedWithTheSeoTab(): void
    {
        # The ids are the tabs' anchors (#Root_SEO_Sections_Checks): a tab set or tab of the same name elsewhere on
        # the form must not get the same id. The paths stay Root.SEO.Sections.<section>
        $fields = $this->savedPage()->getCMSFields();
        $this->assertSame('Root_SEO_Sections', $fields->fieldByName('Root.SEO.Sections')->ID());
        $this->assertSame('Root_SEO_Sections_Checks', $fields->fieldByName('Root.SEO.Sections.Checks')->ID());
        $this->assertSame('Root_SEO_Sections_Search', $fields->fieldByName('Root.SEO.Sections.Search')->ID());
        $this->assertSame('Root_SEO_Sections_StructuredData', $fields->fieldByName('Root.SEO.Sections.StructuredData')->ID());
        # As rendered: the tab panes and the links to them (in a form, which some of the fields need to render)
        Form::create(null, 'Form', $fields, FieldList::create());
        $html = (string) $fields->fieldByName('Root.SEO.Sections')->FieldHolder();
        foreach (['Checks', 'Search', 'StructuredData'] as $section) {
            $this->assertStringContainsString('id="Root_SEO_Sections_' . $section . '"', $html, $section);
            $this->assertStringContainsString('href="#Root_SEO_Sections_' . $section . '"', $html, $section);
        }
    }

    public function testTheSubTabIdsFollowSeoTab(): void
    {
        SeoTestPage::config()->set('seo_tab', 'Root.Search');
        $fields = $this->savedPage()->getCMSFields();
        $this->assertSame('Root_Search_Sections_Checks', $fields->fieldByName('Root.Search.Sections.Checks')->ID());
        $this->assertSame('Root_Search_Sections_Search', $fields->fieldByName('Root.Search.Sections.Search')->ID());
    }

    public function testAProjectTabSetOfTheSameNameGetsOtherIds(): void
    {
        $fields = $this->savedPage()->getCMSFields();
        # A project's own tab set "Sections" with a tab "Checks", on Main, and a top-level tab "Checks"
        $fields->addFieldToTab('Root.Main', TabSet::create('Sections', Tab::create('Checks')));
        $fields->findOrMakeTab('Root.Checks');
        $ids = array_map(fn ($path) => $fields->fieldByName($path)->ID(), [
            'Root.Main.Sections', 'Root.Main.Sections.Checks', 'Root.Checks', 'Root.SEO.Sections', 'Root.SEO.Sections.Checks',
        ]);
        $this->assertSame($ids, array_unique($ids), implode(', ', $ids));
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

    public function testTheSubTabSetCarriesTheClassItsHashScriptMatches(): void
    {
        # The admin opens a hash's tab, but not the tab around a nested tab set (Root_SEO for
        # #Root_SEO_Sections_StructuredData); seo-tabs.js does, for the tab set with this class
        $fields = $this->savedPage()->getCMSFields();
        Form::create(null, 'Form', $fields, FieldList::create());
        $html = (string) $fields->fieldByName('Root.SEO.Sections')->FieldHolder();
        # The class list of the tab set's own element: both the admin's tab set class and the script's
        $this->assertMatchesRegularExpression('/<div[^>]*\\bid="Root_SEO_Sections"[^>]*\\bclass="([^"]*\\s)?ss-tabset\\s[^"]*\\bseo-sections\\b/', $html);
        # Only that one: the outer tab set is the admin's own
        $outer = (string) $fields->fieldByName('Root')->FieldHolder();
        $this->assertSame(1, substr_count($outer, 'seo-sections'));
    }

    public function testTheHashScriptIsLoadedInTheCms(): void
    {
        $scripts = array_keys((array) LeftAndMain::config()->get('extra_requirements_javascript'));
        $this->assertContains('restruct/silverstripe-seo:client/dist/js/seo-tabs.js', $scripts);
        $this->assertFileExists(dirname(__DIR__) . '/client/dist/js/seo-tabs.js');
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
