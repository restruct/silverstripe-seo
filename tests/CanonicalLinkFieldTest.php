<?php

namespace Restruct\Silverstripe\SEO\Tests;

use Restruct\Silverstripe\SEO\Forms\CanonicalLinkFormField;
use Restruct\Silverstripe\SEO\Tests\Stub\SeoTestPage;
use Restruct\SilverStripe\Forms\NamedLinkModeField;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\CMS\Model\VirtualPage;
use SilverStripe\Control\Director;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\TreeDropdownField;

/**
 * The canonical target as ONE field, a page of this site or a URL on another site (product owner's call,
 * 2026-11-28), when restruct/silverstripe-namedlinkfield (3.1 or later) is installed. The data stays in the two
 * columns it always had, CanonicalPageID and CanonicalURL: the field is only the UI, loaded from and saved into
 * them. Without that module the two separate fields stay (see testWithoutNamedLinkFieldTheTwoFieldsStay).
 */
class CanonicalLinkFieldTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        SeoTestPage::class,
    ];

    private static function namedLinkFieldInstalled(): bool
    {
        # 3.1 is the first version that can limit the link types (NamedLinkModeField came with it)
        return class_exists(NamedLinkModeField::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (!static::namedLinkFieldInstalled() && $this->name() !== 'testWithoutNamedLinkFieldTheTwoFieldsStay') {
            $this->markTestSkipped('restruct/silverstripe-namedlinkfield ^3.1 is not installed');
        }
    }

    private function page(array $data = [], bool $publish = false): SeoTestPage
    {
        static $n = 0;
        $n++;
        $page = SeoTestPage::create(array_merge(['Title' => 'Page ' . $n, 'URLSegment' => 'link-page-' . $n], $data));
        $page->write();
        if ($publish) {
            $page->publishSingle();
        }
        return $page;
    }

    private function canonicalField(FieldList $fields): ?CanonicalLinkFormField
    {
        $found = null;
        $walk = function (FieldList $list) use (&$walk, &$found) {
            foreach ($list as $field) {
                if ($field instanceof CanonicalLinkFormField) {
                    $found = $field;
                    return;
                }
                if ($field->isComposite()) {
                    $walk($field->getChildren());
                }
            }
        };
        $walk($fields);
        return $found;
    }

    /** The edit form of a page, loaded from the record, as the CMS builds it. */
    private function editForm(SiteTree $page): Form
    {
        $form = Form::create(null, 'Form', $page->getCMSFields(), FieldList::create());
        $form->loadDataFrom($page);
        return $form;
    }

    /** Load submitted values the way FormRequestHandler does: saveable fields only, missing ones cleared. */
    private function submit(Form $form, array $vars): void
    {
        $form->loadDataFrom($vars, Form::MERGE_CLEAR_MISSING, array_keys($form->Fields()->saveableFields()));
    }

    private function saveAndReload(Form $form, SeoTestPage $page): SeoTestPage
    {
        $form->saveInto($page);
        $page->write();
        return SeoTestPage::get()->byID($page->ID);
    }

    public function testWithoutNamedLinkFieldTheTwoFieldsStay(): void
    {
        if (static::namedLinkFieldInstalled()) {
            $this->markTestSkipped('only without restruct/silverstripe-namedlinkfield');
        }
        $fields = $this->page()->getCMSFields();
        $this->assertInstanceOf(TreeDropdownField::class, $fields->dataFieldByName('CanonicalPageID'));
        $this->assertInstanceOf(TextField::class, $fields->dataFieldByName('CanonicalURL'));
    }

    public function testOneFieldOffersAPageOrAUrl(): void
    {
        $fields = $this->page()->getCMSFields();
        $field = $this->canonicalField($fields->fieldByName('Root.SEO')->getChildren());
        $this->assertNotNull($field, 'on the SEO tab');
        $this->assertSame(['Page', 'URL'], $field->getAllowedLinkTypes());
        # Bound to the existing columns
        $this->assertInstanceOf(TreeDropdownField::class, $fields->dataFieldByName('CanonicalPageID'));
        $this->assertInstanceOf(TextField::class, $fields->dataFieldByName('CanonicalURL'));
        # Nothing of the link field that has no column here: no title, file, anchor or shortcode
        foreach (['CanonicalTitle', 'CanonicalFileID', 'CanonicalPageAnchor', 'CanonicalShortcode'] as $name) {
            $this->assertNull($fields->dataFieldByName($name), $name);
        }
    }

    public function testTheTypeFollowsWhatIsStored(): void
    {
        $original = $this->page([], true);
        $this->assertSame('Page', $this->canonicalField($this->editForm($this->page(['CanonicalPageID' => $original->ID]))->Fields())->getLinkmodeField()->getValue());
        $this->assertSame('URL', $this->canonicalField($this->editForm($this->page(['CanonicalURL' => 'https://other.example.org/x']))->Fields())->getLinkmodeField()->getValue());
        # Neither: a page is the likelier pick
        $this->assertSame('Page', $this->canonicalField($this->editForm($this->page())->Fields())->getLinkmodeField()->getValue());
    }

    public function testPickingAPageSavesItAndClearsTheUrl(): void
    {
        $original = $this->page([], true);
        $page = $this->page(['CanonicalURL' => 'https://other.example.org/old']);
        $form = $this->editForm($page);
        # The URL input is hidden, not removed, so its old value is still submitted
        $this->submit($form, [
            'CanonicalLinkmode' => 'Page',
            'CanonicalPageID' => $original->ID,
            'CanonicalURL' => 'https://other.example.org/old',
        ]);
        $this->assertTrue($form->validate()->isValid());
        $reloaded = $this->saveAndReload($form, $page);
        $this->assertSame($original->ID, (int) $reloaded->CanonicalPageID);
        $this->assertSame('', (string) $reloaded->CanonicalURL);
    }

    public function testEnteringAUrlSavesItAndClearsThePage(): void
    {
        $original = $this->page([], true);
        $page = $this->page(['CanonicalPageID' => $original->ID]);
        $form = $this->editForm($page);
        $this->submit($form, [
            'CanonicalLinkmode' => 'URL',
            'CanonicalPageID' => $original->ID,
            'CanonicalURL' => 'https://other.example.org/original?id=4',
        ]);
        $reloaded = $this->saveAndReload($form, $page);
        $this->assertSame(0, (int) $reloaded->CanonicalPageID);
        # A query string on another site's URL is kept: it may be what identifies the original there
        $this->assertSame('https://other.example.org/original?id=4', $reloaded->CanonicalURL);
        $this->assertSame('https://other.example.org/original?id=4', $reloaded->SeoCanonicalURL());
    }

    public function testATypeOtherThanPageOrUrlIsRejected(): void
    {
        $page = $this->page();
        $form = $this->editForm($page);
        $this->submit($form, ['CanonicalLinkmode' => 'Email', 'CanonicalURL' => 'someone@example.org']);
        $this->assertFalse($form->validate()->isValid());
    }

    public function testAnInvalidUrlIsStillRefused(): void
    {
        $page = $this->page();
        $form = $this->editForm($page);
        $this->submit($form, ['CanonicalLinkmode' => 'URL', 'CanonicalURL' => 'javascript:alert(1)']);
        $form->saveInto($page);
        $result = $page->validate();
        $this->assertFalse($result->isValid());
        $this->assertContains('CanonicalURL', array_column($result->getMessages(), 'fieldName'));
    }

    public function testNoPageAnchorIsOffered(): void
    {
        # A canonical names a document; search engines ignore a #fragment in it, so the picker offers none
        $original = $this->page(['URLSegment' => 'original'], true);
        $page = $this->page();
        $form = $this->editForm($page);
        $this->submit($form, [
            'CanonicalLinkmode' => 'Page',
            'CanonicalPageID' => $original->ID,
            'CanonicalPageAnchor' => 'section',
        ]);
        $reloaded = $this->saveAndReload($form, $page);
        $this->assertSame(Director::absoluteURL('/original'), $reloaded->SeoCanonicalURL());
        $this->assertStringNotContainsString('LinkFormFieldPageAnchor', (string) $this->canonicalField($form->Fields())->Field());
    }

    public function testTheFieldRendersThePageAndUrlInputs(): void
    {
        $html = (string) $this->canonicalField($this->editForm($this->page())->Fields())->Field();
        $this->assertStringContainsString('LinkFormFieldLinkmode', $html);
        $this->assertStringContainsString('LinkFormFieldPageID', $html);
        $this->assertStringContainsString('LinkFormFieldCustomURL', $html);
        $this->assertStringContainsString('name="CanonicalURL"', $html);
        $this->assertStringNotContainsString('LinkFormFieldTitle', $html);
    }

    public function testHidingTheUrlLeavesOnlyAPageAndKeepsAStoredUrl(): void
    {
        SeoTestPage::config()->set('seo_hidden_fields', ['CanonicalURL']);
        $original = $this->page([], true);
        $page = $this->page(['CanonicalURL' => 'https://other.example.org/kept']);
        $form = $this->editForm($page);
        $field = $this->canonicalField($form->Fields());
        $this->assertSame(['Page'], $field->getAllowedLinkTypes());
        $this->assertTrue($field->getHideLinkmode());
        $this->assertNull($form->Fields()->dataFieldByName('CanonicalURL'));

        $this->submit($form, ['CanonicalLinkmode' => 'Page', 'CanonicalPageID' => $original->ID]);
        $reloaded = $this->saveAndReload($form, $page);
        $this->assertSame($original->ID, (int) $reloaded->CanonicalPageID);
        $this->assertSame('https://other.example.org/kept', $reloaded->CanonicalURL, 'a hidden field is not touched');
    }

    public function testHidingThePageLeavesOnlyAUrl(): void
    {
        SeoTestPage::config()->set('seo_hidden_fields', ['CanonicalPage']);
        $field = $this->canonicalField($this->page()->getCMSFields());
        $this->assertSame(['URL'], $field->getAllowedLinkTypes());
    }

    public function testHidingBothRemovesTheField(): void
    {
        SeoTestPage::config()->set('seo_hidden_fields', ['CanonicalPageID', 'CanonicalURL']);
        $this->assertNull($this->canonicalField($this->page()->getCMSFields()));
    }

    public function testAReadonlyPageIsKeptWhenAUrlIsSaved(): void
    {
        SeoTestPage::config()->set('seo_readonly_fields', ['CanonicalPage']);
        $original = $this->page([], true);
        $page = $this->page(['CanonicalPageID' => $original->ID]);
        $form = $this->editForm($page);
        $this->assertNotNull($this->canonicalField($form->Fields()), 'still the one field');
        $this->assertTrue($form->Fields()->dataFieldByName('CanonicalPageID')->isReadonly());

        $this->submit($form, ['CanonicalLinkmode' => 'URL', 'CanonicalURL' => 'https://other.example.org/x']);
        $reloaded = $this->saveAndReload($form, $page);
        $this->assertSame($original->ID, (int) $reloaded->CanonicalPageID, 'a read-only field is not touched');
    }

    public function testOnAVirtualPageBothAreReadonly(): void
    {
        $source = $this->page(['CanonicalURL' => 'https://other.example.org/source'], true);
        $virtual = VirtualPage::create(['Title' => 'Virtual', 'URLSegment' => 'virtual', 'CopyContentFromID' => $source->ID]);
        $virtual->write();
        $fields = $virtual->getCMSFields();
        $this->assertNotNull($this->canonicalField($fields));
        $this->assertTrue($fields->dataFieldByName('CanonicalPageID')->isReadonly());
        $this->assertTrue($fields->dataFieldByName('CanonicalURL')->isReadonly());
        $this->assertTrue($fields->dataFieldByName('CanonicalLinkmode')->isReadonly());
    }
}
