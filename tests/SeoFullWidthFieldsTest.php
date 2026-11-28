<?php

namespace Restruct\Silverstripe\SEO\Tests;

use Restruct\Silverstripe\SEO\Tests\Stub\SeoTestPage;
use SilverStripe\Admin\LeftAndMain;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\View\SSViewer;

/**
 * The checks panel and the structured data summary fill their sub-tab: no label column next to them and no
 * max-width of the field column (product owner's call, 2026-11-28). They render the way the admin renders a
 * GridField or a LiteralField: without the form-group holder, whose label and field columns are what take the
 * room. Rendered with the admin's own themes, as the CMS renders the edit form.
 */
class SeoFullWidthFieldsTest extends SapphireTest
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
        # The admin's themes (cms-forms first), as AdminController sets them for the edit form
        SSViewer::set_themes(LeftAndMain::config()->uninherited('admin_themes'));
    }

    private function holder(string $tab, string $field): string
    {
        $page = SeoTestPage::create(['Title' => 'About us', 'URLSegment' => 'about-us']);
        $page->write();
        $found = $page->getCMSFields()->fieldByName('Root.SEO.Sections.' . $tab)?->getChildren()->fieldByName($field);
        $this->assertNotNull($found, "$tab.$field");
        return (string) $found->FieldHolder();
    }

    private function assertFullWidth(string $html, string $what): void
    {
        $this->assertNotSame('', trim($html), "$what: control, it renders");
        # The parts of the admin's form-group holder that make the label column and cap the field column
        foreach (['form-group', 'form__field-label', 'form__field-holder', 'middleColumn', '<label'] as $part) {
            $this->assertStringNotContainsString($part, $html, "$what has no $part");
        }
    }

    public function testTheChecksPanelFillsItsSubTab(): void
    {
        $html = $this->holder('Checks', 'SeoChecks');
        $this->assertFullWidth($html, 'checks panel');
        # Still a field of the form with its own holder id, and the panel inside it
        $this->assertMatchesRegularExpression('#^<div id="[^"]*SeoChecks_Holder" class="field [^"]*seo-checks-field#', trim($html));
        $this->assertStringContainsString('data-seo-checks', $html);
    }

    public function testTheChecksPanelHolderShowsAMessage(): void
    {
        $page = SeoTestPage::create(['Title' => 'About us', 'URLSegment' => 'about-us']);
        $page->write();
        $field = $page->getCMSFields()->fieldByName('Root.SEO.Sections.Checks')->getChildren()->fieldByName('SeoChecks');
        $field->setMessage('A <message>', 'warning');
        $html = (string) $field->FieldHolder();
        $this->assertStringContainsString('A &lt;message&gt;', $html);
    }

    public function testTheStructuredDataSummaryFillsItsSubTab(): void
    {
        $html = $this->holder('StructuredData', 'SeoSchemaPreview');
        $this->assertFullWidth($html, 'structured data summary');
        $this->assertStringStartsWith('<div class="seo-schema">', trim($html));
    }
}
