<?php

namespace Restruct\Silverstripe\SEO\Forms;

use Restruct\Silverstripe\RenderedContentExtractor\PageEligibility;
use Restruct\Silverstripe\SEO\AI\MetaSuggester;
use Restruct\Silverstripe\SEO\Control\SeoCheckController;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Forms\FormField;
use SilverStripe\Security\Permission;

/**
 * The "Suggest title and description" button under the meta description, with the AI module
 * (restruct/silverstripe-ai, optional). The script (client/dist/js/seo-checks.js) asks the CMS endpoint
 * (`admin/seo-checks/suggest`) for suggestions, shows them as options, and fills the field an option is for when
 * it is clicked (unsaved until the page is saved), updating the search result preview.
 *
 * Shown ({@see forPage()}) only when it can work: the AI module is installed, the page is saved and is a type the
 * checks render, the member may edit it, and at least one of the two fields is the editor's to change (not hidden
 * or read-only, and for the title not decided in code). When AI is switched off or has no API key, administrators
 * get the button disabled with the reason, so they know why it does nothing; other editors get nothing.
 *
 * Not a data field: nothing is read from it on save.
 */
class SeoMetaSuggestField extends FormField
{
    protected $schemaDataType = FormField::SCHEMA_DATA_TYPE_STRUCTURAL;

    /**
     * Why the button is disabled (for administrators), or null when it works.
     */
    protected ?string $disabledReason = null;

    /**
     * @param string[] $targets 'title' and/or 'description': the fields the suggestions may fill
     */
    public function __construct(string $name, ?string $title, protected SiteTree $page, protected array $targets)
    {
        parent::__construct($name, $title);
        $this->addExtraClass('seo-suggest-field');
    }

    /**
     * The field for a page, or null when it is not shown (see the class description).
     */
    public static function forPage(SiteTree $page, string $name = 'SeoMetaSuggest'): ?static
    {
        # Without the optional AI module the class does not load (see the guard at the top of its file)
        if (!class_exists(MetaSuggester::class)) {
            return null;
        }
        if (!$page->isInDB() || !PageEligibility::singleton()->isEligible($page, 'seo') || !$page->canEdit()) {
            return null;
        }
        $targets = static::targetsFor($page);
        if (!$targets) {
            return null;
        }
        $suggester = MetaSuggester::singleton();
        $reason = null;
        if (!$suggester->isAIEnabled()) {
            $reason = _t(__CLASS__ . '.DisabledOff', 'AI is switched off on this site.');
        } elseif (!$suggester->isEnabled()) {
            $reason = _t(__CLASS__ . '.DisabledNoKey', 'No API key is set for an AI provider.');
        }
        # Only administrators can do something about it; for everyone else the button would only be noise
        if ($reason !== null && !Permission::check('ADMIN')) {
            return null;
        }
        $field = static::create($name, '', $page, $targets);
        $field->disabledReason = $reason;
        return $field;
    }

    /**
     * The fields an editor can change: the title unless the page decides it in code or locks it, the description
     * unless `seo_hidden_fields` or `seo_readonly_fields` lists it.
     *
     * @return string[]
     */
    public static function targetsFor(SiteTree $page): array
    {
        $locked = array_merge(
            (array) $page->config()->get('seo_hidden_fields'),
            (array) $page->config()->get('seo_readonly_fields')
        );
        $targets = [];
        if (!$page->SeoTitleFromCode()) {
            $targets[] = 'title';
        }
        if (!in_array('MetaDescription', $locked, true)) {
            $targets[] = 'description';
        }
        return $targets;
    }

    public function hasData()
    {
        return false;
    }

    public function performReadonlyTransformation()
    {
        return $this;
    }

    public function getTargets(): string
    {
        return implode(' ', $this->targets);
    }

    public function getDisabledReason(): ?string
    {
        return $this->disabledReason;
    }

    public function getSuggestURL(): string
    {
        return SeoCheckController::singleton()->Link('suggest');
    }

    public function getButtonLabel(): string
    {
        return in_array('title', $this->targets, true) && in_array('description', $this->targets, true)
            ? _t(__CLASS__ . '.Button', 'Suggest title and description')
            : (in_array('title', $this->targets, true)
                ? _t(__CLASS__ . '.ButtonTitle', 'Suggest a title')
                : _t(__CLASS__ . '.ButtonDescription', 'Suggest a description'));
    }

    /**
     * Messages for the script, translated here and handed over in data-msg-* attributes.
     */
    public function getMsgLoading(): string
    {
        return _t(__CLASS__ . '.Loading', 'Reading the page and writing suggestions...');
    }

    /**
     * The button's label while the request runs (the button is disabled and aria-busy meanwhile).
     */
    public function getMsgBusy(): string
    {
        return _t(__CLASS__ . '.Busy', 'Making suggestions...');
    }

    public function getMsgFailed(): string
    {
        return _t(__CLASS__ . '.Failed', 'No suggestions (HTTP {status}).');
    }

    public function getMsgTitles(): string
    {
        return _t(__CLASS__ . '.Titles', 'Meta title');
    }

    public function getMsgDescriptions(): string
    {
        return _t(__CLASS__ . '.Descriptions', 'Meta description');
    }

    public function getMsgPick(): string
    {
        return _t(__CLASS__ . '.Pick', 'Click a suggestion to put it in the field; it is saved with the page.');
    }

    public function getMsgFilled(): string
    {
        return _t(__CLASS__ . '.Filled', 'Filled in. Save the page to keep it.');
    }

    public function getPrivacyNote(): string
    {
        return _t(__CLASS__ . '.Privacy', 'The text of the page is sent to an AI service to write the suggestions.');
    }
}
