<?php

namespace Restruct\Silverstripe\SEO\Forms;

use Override;
use Restruct\SilverStripe\Forms\NamedLinkModeField;
use SilverStripe\ORM\DataObjectInterface;

# restruct/silverstripe-namedlinkfield is optional (3.1 or later, the first with NamedLinkModeField): without it
# this file declares nothing. The manifest autoloads every class it lists on flush, which would fatal on the
# missing parent class
if (!class_exists(NamedLinkModeField::class)) {
    return;
}

/**
 * The "page or URL" choice of {@see CanonicalLinkFormField}. There is no column for it: the choice is read from
 * what is stored (a picked page, else a URL), and saving it empties the target that was not chosen, so a page
 * and a URL are never both stored from this field.
 *
 * @internal Created by CanonicalLinkFormField.
 */
class CanonicalLinkModeField extends NamedLinkModeField
{
    /**
     * The submitted or set choice, else the one that matches the stored values.
     */
    #[Override]
    public function getValue(): mixed
    {
        $value = parent::getValue();
        if (($value === null || $value === '') && $this->linkFormField instanceof CanonicalLinkFormField) {
            return $this->linkFormField->storedLinkType();
        }
        return $value;
    }

    #[Override]
    public function dataValue()
    {
        return $this->getValue();
    }

    /**
     * Saves no value of its own: it clears the target that was not chosen, in the record and in its field (so the
     * order the form saves its fields in does not matter). A target that is read-only or not in the form is left
     * alone, as a field rule or a virtual page wants.
     */
    #[Override]
    public function saveInto(DataObjectInterface $record)
    {
        $link = $this->linkFormField;
        if (!$link instanceof CanonicalLinkFormField) {
            return;
        }
        $other = match ($this->getValue()) {
            CanonicalLinkFormField::TYPE_PAGE => $link->getURLField(),
            CanonicalLinkFormField::TYPE_URL => $link->getPageField(),
            default => null,
        };
        if (!$other || !$other->canSubmitValue() || !$link->getChildren()->dataFieldByName($other->getName())) {
            return;
        }
        $empty = $other === $link->getPageField() ? 0 : '';
        $other->setValue($empty);
        $record->setCastedField($other->getName(), $empty);
    }
}
