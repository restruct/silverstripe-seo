<?php

namespace Restruct\Silverstripe\SEO\Tests\Checks;

use Restruct\Silverstripe\SEO\Forms\CanonicalLinkFormField;
use SilverStripe\i18n\i18n;

/**
 * The canonical check with a picked canonical page: a published page is judged like any canonical that points
 * elsewhere; one that is not published (any more) or is gone is reported, since the page then quietly points to
 * itself instead.
 */
class CanonicalPageCheckTest extends ChecksTestCase
{
    public function testAPublishedPickedPageIsACanonicalElsewhere(): void
    {
        $original = $this->page(['URLSegment' => 'the-original'], [], true);
        $page = $this->page(['CanonicalPageID' => $original->ID]);
        $this->assertCheckFails($page, 'canonical', 'the-original');
    }

    public function testAnUnpublishedPickedPageIsReported(): void
    {
        $draftOnly = $this->page(['Title' => 'Draft original']);
        $page = $this->page(['CanonicalPageID' => $draftOnly->ID]);
        $entry = $this->assertCheckFails($page, 'canonical');
        $this->assertStringContainsString('not published', $entry['message']);
        $this->assertStringContainsString('Draft original', implode("\n", $entry['details']));
    }

    public function testADeletedPickedPageIsReported(): void
    {
        $original = $this->page(['Title' => 'Gone original'], [], true);
        $page = $this->page(['CanonicalPageID' => $original->ID]);
        $original->doArchive();
        $entry = $this->assertCheckFails($page, 'canonical');
        $this->assertStringContainsString('no longer exists', $entry['message']);
    }

    /**
     * The label of the canonical field the editor sees: the one field (restruct/silverstripe-namedlinkfield
     * installed) or the page picker of the two.
     */
    private function canonicalFieldLabel(): string
    {
        $page = $this->page();
        return class_exists(CanonicalLinkFormField::class)
            ? (string) $page->fieldLabel('CanonicalURL')
            : (string) $page->fieldLabel('CanonicalPage');
    }

    public function testTheFixNamesTheFieldTheEditorSees(): void
    {
        $label = $this->canonicalFieldLabel();
        $draftOnly = $this->page();
        $page = $this->page(['CanonicalPageID' => $draftOnly->ID]);
        $this->assertStringContainsString('under ' . $label, $this->assertCheckFails($page, 'canonical')['howToFix']);

        $original = $this->page([], [], true);
        $other = $this->page(['CanonicalPageID' => $original->ID]);
        $original->doArchive();
        $this->assertStringContainsString('under ' . $label, $this->assertCheckFails($other, 'canonical')['howToFix']);
    }

    public function testTheFixNamesTheFieldInTheEditorsLanguage(): void
    {
        $draftOnly = $this->page();
        $page = $this->page(['CanonicalPageID' => $draftOnly->ID]);
        $label = i18n::with_locale('nl_NL', fn () => $this->canonicalFieldLabel());
        $entry = i18n::with_locale('nl_NL', fn () => $this->entry($page, 'canonical'));
        $this->assertStringContainsString('bij ' . $label, $entry['howToFix']);
    }

    public function testTheMessageIsTranslated(): void
    {
        $draftOnly = $this->page();
        $page = $this->page(['CanonicalPageID' => $draftOnly->ID]);
        $entry = i18n::with_locale('nl_NL', fn () => $this->entry($page, 'canonical'));
        $this->assertStringContainsString('niet gepubliceerd', $entry['message']);
    }
}
