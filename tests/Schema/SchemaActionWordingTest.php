<?php

namespace Restruct\Silverstripe\SEO\Tests\Schema;

use Restruct\Silverstripe\SEO\Tests\Stub\Schema\SchemaTestJobPage;
use Restruct\Silverstripe\SEO\Tests\Stub\SeoTestPage;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\i18n\i18n;
use SilverStripe\ORM\DataObject;
use SilverStripe\SiteConfig\SiteConfig;
use SilverStripe\SiteConfig\SiteConfigLeftAndMain;

/**
 * How the structured data actions are worded (product owner, after the 0.8.0 browser review): a field is named
 * as a field, quoted ("the 'Logo' field", "het veld 'Logo'"), not as a capitalised word mid-sentence, and the
 * parts of one thing (an address) are one noun with its fields in parentheses, so the Dutch "vul ... in" stays
 * together.
 */
class SchemaActionWordingTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoTestPage::class,
        SchemaTestJobPage::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $config = SiteConfig::current_site_config();
        $config->Title = 'Example Site';
        $config->write();
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
    }

    protected function tearDown(): void
    {
        i18n::set_locale(i18n::config()->get('default_locale'));
        parent::tearDown();
    }

    private function preview(SeoTestPage $page, string $locale = 'en_US'): string
    {
        # Core caches field labels per class, not per locale
        DataObject::reset();
        return i18n::with_locale($locale, function () use ($page) {
            $field = $page->getCMSFields()->fieldByName('Root.SEO.Sections.StructuredData')?->getChildren()->fieldByName('SeoSchemaPreview');
            $this->assertNotNull($field);
            return (string) $field->getContent();
        });
    }

    private function aboutPage(): SeoTestPage
    {
        $page = SeoTestPage::create(['Title' => 'About us', 'URLSegment' => 'about-us']);
        $page->write();
        return $page;
    }

    private function settings(string $locale): string
    {
        return i18n::with_locale($locale, fn () => SiteConfigLeftAndMain::menu_title());
    }

    public function testASingleFieldIsNamedAsAQuotedField(): void
    {
        $page = $this->aboutPage();
        $settings = $this->settings('en_US');
        $this->assertStringContainsString(
            "Organisation: fill in the &#039;Logo&#039; field under $settings &gt; SEO.",
            $this->preview($page)
        );
        $settings = $this->settings('nl_NL');
        $this->assertStringContainsString(
            "Organisatie: vul bij $settings &gt; SEO het veld &#039;Logo&#039; in.",
            $this->preview($page, 'nl_NL')
        );
    }

    public function testTheAddressIsOneNounWithItsFieldsInParentheses(): void
    {
        $page = $this->aboutPage();
        $settings = $this->settings('en_US');
        $this->assertStringContainsString(
            "Organisation: fill in the address under $settings &gt; SEO (Street and number, Postcode, Place, Province or region, Country).",
            $this->preview($page)
        );
        $settings = $this->settings('nl_NL');
        $this->assertStringContainsString(
            "Organisatie: vul het adres in onder $settings &gt; SEO (Straat en huisnummer, Postcode, Plaats, Provincie of regio, Land).",
            $this->preview($page, 'nl_NL')
        );
    }

    public function testFieldsOnThePageAreQuotedToo(): void
    {
        $page = SchemaTestJobPage::create([
            'Title' => 'Welder',
            'URLSegment' => 'welder',
            'Content' => '<p>Join us.</p>',
            'DatePosted' => '2026-11-01',
            'City' => 'Utrecht',
        ]);
        $page->write();
        $this->assertMatchesRegularExpression(
            "#Job posting: fill in the &\\#039;Valid through&\\#039; field under [^<]+ on this page\\.#",
            $this->preview($page)
        );
        $this->assertMatchesRegularExpression(
            "#Vacature: vul bij [^<]+ op deze pagina het veld &\\#039;[^<]+&\\#039; in\\.#",
            $this->preview($page, 'nl_NL')
        );
    }

    public function testNoCapitalisedLabelMidSentence(): void
    {
        $html = $this->preview($this->aboutPage(), 'nl_NL');
        $this->assertStringNotContainsString('vul Logo in', $html);
        $this->assertStringNotContainsString('vul Telefoonnummer in', $html);
    }
}
