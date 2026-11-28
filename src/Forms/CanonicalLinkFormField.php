<?php

namespace Restruct\Silverstripe\SEO\Forms;

use Override;
use Restruct\SilverStripe\Forms\NamedLinkFormField;
use Restruct\SilverStripe\Forms\NamedLinkModeField;
use SilverStripe\Forms\FormField;
use SilverStripe\Forms\TextField;
use SilverStripe\Forms\TreeDropdownField;

# restruct/silverstripe-namedlinkfield is optional (3.1 or later, the first with NamedLinkModeField and
# setAllowedLinkTypes()): without it this file declares nothing, and the page keeps the two separate canonical
# fields. The manifest autoloads every class it lists on flush, which would fatal on the missing parent class
if (!class_exists(NamedLinkModeField::class)) {
    return;
}

/**
 * The canonical target as one field: a page of this site or a URL on another site (product owner's call,
 * 2026-11-28). Only the UI: it loads from and saves into the page's existing columns, `CanonicalPageID` (the
 * page tree) and `CanonicalURL` (the text input), so the data, its precedence and the migrations stay as they
 * are. Its own name only prefixes those child fields.
 *
 * Of the named link field only the type choice, the page tree and the URL input are kept; the link title, the
 * file, the page anchor and the shortcode have no column here and are left out of the form. No page anchor on
 * purpose: a canonical names a document, and search engines ignore a #fragment in it.
 *
 * Rendered by its own template in the page editor. React forms get the children as a plain field group (its
 * schema component), since the named link field's React component expects all seven children.
 */
class CanonicalLinkFormField extends NamedLinkFormField
{
    public const TYPE_PAGE = 'Page';
    public const TYPE_URL = 'URL';

    protected $schemaComponent = 'FieldGroup';

    protected $schemaDataType = FormField::SCHEMA_DATA_TYPE_STRUCTURAL;

    public function __construct($name = 'Canonical', $title = null, $value = null)
    {
        parent::__construct($name, $title, $value);
        $children = $this->getChildren();

        # The type choice without a column of its own (CanonicalLinkModeField), in the named link field's place
        $mode = CanonicalLinkModeField::create($this->fieldLinkmode->getName(), _t(__CLASS__ . '.Type', 'Points to'))
            ->setLinkFormField($this)
            ->addExtraClass('LinkmodePicker');
        $children->replaceField($this->fieldLinkmode->getName(), $mode);
        $this->fieldLinkmode = $mode;

        # The URL input saves into the page's CanonicalURL column (named "<name>CustomURL" in the link field)
        $this->fieldCustomURL->setName($name . 'URL');

        # No column for these on a page
        $children->removeByName([
            $this->fieldTitle->getName(),
            $this->fieldFileID->getName(),
            $this->fieldPageAnchor->getName(),
            $this->fieldShortcode->getName(),
        ], true);

        $this->setAllowedLinkTypes([static::TYPE_PAGE, static::TYPE_URL]);
    }

    /** The page tree, bound to the CanonicalPageID column. */
    public function getPageField(): TreeDropdownField
    {
        return $this->fieldPageID;
    }

    /** The URL input, bound to the CanonicalURL column. */
    public function getURLField(): TextField
    {
        return $this->fieldCustomURL;
    }

    /**
     * Leave a target out of the form (a `seo_hidden_fields` rule): its column is then neither shown, loaded nor
     * saved, and the field only offers the other type. Returns false when no target is left, so the caller
     * removes the whole field.
     */
    public function hideLinkType(string $type): bool
    {
        $field = $type === static::TYPE_PAGE ? $this->fieldPageID : $this->fieldCustomURL;
        $this->getChildren()->removeByName($field->getName(), true);
        $left = array_values(array_diff($this->getAllowedLinkTypes(), [$type]));
        if (!$left) {
            return false;
        }
        $this->setAllowedLinkTypes($left);
        return true;
    }

    /**
     * Make a target read-only in place (a `seo_readonly_fields` rule, a virtual page): it is shown, but neither
     * loaded from a submission nor saved, and choosing the other type leaves it alone. With every target
     * read-only the type choice is read-only too.
     */
    public function setTargetReadonly(string $fieldName): void
    {
        $field = $this->getChildren()->dataFieldByName($fieldName);
        $field?->setReadonly(true);
        foreach ($this->targetFields() as $target) {
            if (!$target->isReadonly()) {
                return;
            }
        }
        $this->fieldLinkmode->setReadonly(true);
    }

    /**
     * The type matching what is stored: a picked page, else a URL, else the first type offered (a page). A type
     * that is not offered (a stored URL whose input is hidden) gives way to one that is.
     *
     * @internal Called by CanonicalLinkModeField.
     */
    public function storedLinkType(): string
    {
        $allowed = $this->getAllowedLinkTypes();
        $stored = match (true) {
            (int) $this->fieldPageID->getValue() > 0 => static::TYPE_PAGE,
            trim((string) $this->fieldCustomURL->getValue()) !== '' => static::TYPE_URL,
            default => reset($allowed),
        };
        return in_array($stored, $allowed, true) ? $stored : reset($allowed);
    }

    /** Whether the page tree is in the form (for the template). */
    public function getOffersPage(): bool
    {
        return (bool) $this->getChildren()->dataFieldByName($this->fieldPageID->getName());
    }

    /** Whether the URL input is in the form (for the template). */
    public function getOffersURL(): bool
    {
        return (bool) $this->getChildren()->dataFieldByName($this->fieldCustomURL->getName());
    }

    /** The type choice as rendered. */
    public function getModeTarget(): FormField
    {
        return $this->fieldLinkmode;
    }

    /** Whether there is nothing to choose: every target is read-only (for the template). */
    public function getModeReadonly(): bool
    {
        return $this->fieldLinkmode->isReadonly();
    }

    /** The target of the stored type, as rendered: what a read-only field shows. */
    public function getActiveTarget(): FormField
    {
        $field = $this->fieldLinkmode->getValue() === static::TYPE_URL && $this->getOffersURL()
            ? $this->fieldCustomURL
            : $this->fieldPageID;
        return $this->rendered($field);
    }

    /** The page tree as rendered. */
    public function getPageTarget(): FormField
    {
        return $this->rendered($this->fieldPageID);
    }

    /** The URL input as rendered. */
    public function getURLTarget(): FormField
    {
        return $this->rendered($this->fieldCustomURL);
    }

    #[Override]
    public function Field($properties = [])
    {
        return $this->renderWith(self::class);
    }

    /**
     * The option labels say what each type is for.
     */
    #[Override]
    protected function applyAllowedLinkTypes(): void
    {
        parent::applyAllowedLinkTypes();
        $labels = [
            static::TYPE_PAGE => _t(__CLASS__ . '.TypePage', 'A page of this site'),
            static::TYPE_URL => _t(__CLASS__ . '.TypeURL', 'A URL on another site'),
        ];
        $this->fieldLinkmode->setSource(array_intersect_key($labels, $this->fieldLinkmode->getSource()));
    }

    /**
     * The targets still in the form.
     *
     * @return FormField[]
     */
    protected function targetFields(): array
    {
        return array_values(array_filter(
            [$this->fieldPageID, $this->fieldCustomURL],
            fn (FormField $field) => (bool) $this->getChildren()->dataFieldByName($field->getName())
        ));
    }

    /**
     * A field as the template shows it: itself, or a read-only copy of it (a field set read-only in place still
     * renders as an input).
     */
    protected function rendered(FormField $field): FormField
    {
        return $field->isReadonly() ? $field->performReadonlyTransformation() : $field;
    }
}
