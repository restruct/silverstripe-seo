<?php

namespace Restruct\Silverstripe\SEO\AI;

use Locale;
use Restruct\AI\Prompt\PromptRegistry;
use Restruct\AI\Provider\AIContentAnalyzer;
use Restruct\Silverstripe\SEO\Checks\CheckRunner;
use Restruct\Silverstripe\SEO\Checks\PageAnalysis;
use Restruct\Silverstripe\SEO\Forms\SeoSnippetPreviewField;
use Restruct\Silverstripe\SEO\Text\TitleWidth;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Security\Member;
use SilverStripe\SiteConfig\SiteConfig;

# restruct/silverstripe-ai is optional: without it the parent class does not exist, and loading this file must not
# fatal (the class manifest and class_exists() load it). Everything that uses this class checks class_exists() first
if (!class_exists(AIContentAnalyzer::class)) {
    return;
}

/**
 * Suggestions for a page's meta title and meta description, written by an AI model from the page's rendered
 * content; the editor picks one or none (restruct/silverstripe-ai, optional).
 *
 * Input: the text of the page's content area, rendered as the editor asking, the way the SEO checks render it
 * ({@see CheckRunner::withRenderedDraft()}), cut to `max_content_chars`; plus the site name, the current title,
 * meta title and description, the room the title has in a search result (the title-width check's maximum minus
 * the site name the module appends) and the description length the description-length check advises, and the
 * page's language. The page text goes into the prompt between delimiters, as data.
 *
 * The prompt is `seo.meta_suggestions` in the AI module's {@see PromptRegistry} (registered in _config/ai.yml,
 * editable in the CMS). Calls are logged and capped as the feature `seo_meta_suggestions` (AIUsageGuard).
 *
 * The answer is parsed to at most three titles and three descriptions; anything else is dropped. An answer that
 * cannot be used (a truncated or invalid one) gives no suggestions, never an error. A refused or failed call
 * throws the AI module's AIException (budget, disabled, configuration, provider, response).
 */
class MetaSuggester extends AIContentAnalyzer
{
    public const PROMPT_KEY = 'seo.meta_suggestions';

    /**
     * Usage log and monthly cap key (Restruct\AI\Usage\AIUsageGuard.features, see _config/ai.yml).
     */
    private static ?string $ai_feature = 'seo_meta_suggestions';

    /**
     * The newest Haiku: short output, low cost.
     */
    private static string $anthropic_model = 'auto:haiku';

    /**
     * Haiku thinks by default and its thinking counts toward max_tokens; a call that hits the limit returns no
     * usable text. 2048 is the floor for three titles and three descriptions; this leaves room.
     */
    private static int $max_tokens = 4096;

    # No temperature of its own (2026-12-02): the AI module's default, null, sends none. Current models (Haiku 5.5)
    # reject a non-default temperature, which cost a failed call and a retry without it on every first request.
    # Was: low for consistent, on-topic text. A model that rejects a non-default temperature is retried without it by
    # the AI module (once per model, then remembered).
    // private static float $temperature = 0.3;

    /**
     * Characters of page text sent to the model: enough for the gist of a page, without paying for a long one.
     */
    private static int $max_content_chars = 6000;

    /**
     * How many suggestions of each kind are kept.
     */
    private static int $suggestion_count = 3;

    /**
     * Longer suggestions are dropped as unusable (a title or description gone wrong), in characters.
     */
    private static int $max_title_chars = 120;

    private static int $max_description_chars = 320;

    /**
     * The page text and the prompt context for a page, rendered as $member; null when the page cannot be
     * rendered (not eligible, no draft, an error status) or has no text in its content area.
     *
     * @return array{content: string, context: array<string, string|int>}|null
     */
    public function inputFor(SiteTree $page, ?Member $member): ?array
    {
        $rendered = CheckRunner::singleton()->withRenderedDraft($page, $member, function (PageAnalysis $analysis) {
            if (!$analysis->isRendered()) {
                return null;
            }
            return ['text' => $analysis->contentText(), 'language' => $analysis->language()];
        });
        $content = $this->plainText((string) ($rendered['text'] ?? ''));
        if ($content === '') {
            return null;
        }
        return [
            'content' => $this->truncate($content, (int) static::config()->get('max_content_chars')),
            'context' => $this->contextFor($page, (string) $rendered['language']),
        ];
    }

    /**
     * Ask the model. The provider is $provider, else the configured default when it has a key, else the first
     * provider that has one; with none, the AI module throws its AIDisabledException.
     *
     * @param array{content: string, context: array} $input From {@see inputFor()}
     * @return array{titles: string[], descriptions: string[]}
     * @throws \Restruct\AI\Exception\AIException When the call is refused or fails
     */
    public function suggest(array $input, ?string $provider = null): array
    {
        $result = $this->analyze((string) $input['content'], (array) $input['context'], $provider ?? $this->preferredProvider());
        # analyze() answers [] for empty content without calling the model
        return [
            'titles' => array_values((array) ($result['titles'] ?? [])),
            'descriptions' => array_values((array) ($result['descriptions'] ?? [])),
        ];
    }

    /**
     * The variables of the prompt: everything but the page text.
     *
     * @return array<string, string|int>
     */
    public function contextFor(SiteTree $page, string $language): array
    {
        # The numbers the search result preview and the checks use ({@see SeoSnippetPreviewField::getClientConfig()})
        $preview = SeoSnippetPreviewField::create('SeoSnippetPreview', null, $page)->getClientConfig();
        $title = $preview['title'];
        $width = TitleWidth::singleton();
        $suffix = $title['appendSiteName'] && $title['suffix'] !== '' ? $title['separator'] . $title['suffix'] : '';
        $pixels = max(0, (int) floor($title['maxPixels'] - $width->pixels($suffix)));
        $language = $language !== '' ? $language : 'en';
        return [
            'site_name' => trim((string) SiteConfig::current_site_config()->Title),
            'count' => (int) static::config()->get('suggestion_count'),
            'title_pixels' => $pixels,
            'title_characters' => (int) floor($pixels / $this->averageCharPixels()),
            'title_suffix_note' => $suffix !== ''
                ? sprintf('Do not add the site name: the site adds "%s" after it.', $suffix)
                : 'The site adds nothing after it.',
            'description_min' => (int) $preview['description']['min'],
            'description_max' => (int) $preview['description']['max'],
            'language' => $language,
            'language_name' => $this->languageName($language),
            'page_title' => (string) $page->Title,
            'meta_title' => (string) $page->MetaTitle,
            'meta_description' => (string) $page->MetaDescription,
        ];
    }

    protected function buildPrompt(string $content, array $context): string
    {
        $vars = ['content' => $this->undelimit($content)];
        foreach ($context as $name => $value) {
            # The editor's own fields sit between tags too; none may close or open one
            $vars[$name] = is_string($value) ? $this->undelimit($value) : $value;
        }
        # Registered in _config/ai.yml; an editor's version in the CMS wins
        return PromptRegistry::singleton()->render(static::PROMPT_KEY, $vars);
    }

    /**
     * @return array{titles: string[], descriptions: string[]}
     */
    protected function parseResponse(string $response): array
    {
        $data = $this->parseJsonResponse($response) ?? [];
        return [
            'titles' => $this->validItems($data['titles'] ?? null, (int) static::config()->get('max_title_chars')),
            'descriptions' => $this->validItems($data['descriptions'] ?? null, (int) static::config()->get('max_description_chars')),
        ];
    }

    protected function getTypeName(): string
    {
        return 'SEO meta suggestion';
    }

    /**
     * The strings of a list, cleaned (plain text, one line), without empty, overlong and repeated ones, at most
     * `suggestion_count`. Anything that is not a list gives none.
     *
     * @return string[]
     */
    protected function validItems(mixed $items, int $maxChars): array
    {
        if (!is_array($items) || !array_is_list($items)) {
            return [];
        }
        $valid = [];
        foreach ($items as $item) {
            if (!is_string($item)) {
                continue;
            }
            $text = $this->plainText(strip_tags($item), true);
            # Quotation marks around the whole text, which the prompt asks not to add
            $text = trim(preg_replace('/^["\'\x{201C}\x{2018}](.*)["\'\x{201D}\x{2019}]$/u', '$1', $text));
            if ($text === '' || mb_strlen($text) > $maxChars) {
                continue;
            }
            $valid[mb_strtolower($text)] ??= $text;
        }
        return array_slice(array_values($valid), 0, (int) static::config()->get('suggestion_count'));
    }

    /**
     * Whitespace collapsed; line breaks kept as single newlines (between blocks), or none at all on one line.
     */
    protected function plainText(string $text, bool $oneLine = false): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($oneLine) {
            return trim((string) preg_replace('/\s+/u', ' ', $text));
        }
        $text = (string) preg_replace('/[^\S\n]+/u', ' ', $text);
        $text = (string) preg_replace('/ *\n[\s]*/u', "\n", $text);
        return trim($text);
    }

    /**
     * At most $max characters, cut at the last space before it.
     */
    protected function truncate(string $text, int $max): string
    {
        if ($max <= 0 || mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');
        return rtrim($space > $max / 2 ? mb_substr($cut, 0, $space) : $cut) . ' [cut off]';
    }

    /**
     * The page text cannot end the delimited block early: a delimiter tag in it is defused.
     */
    protected function undelimit(string $text): string
    {
        return (string) preg_replace('#<\s*(/?)\s*(page_content|current_[a-z_]+)#i', '[$1$2', $text);
    }

    /**
     * The width of an average character of a title, in pixels: the lowercase letters and the space of the title
     * width table, for the rough character count next to the pixel budget.
     */
    protected function averageCharPixels(): float
    {
        $sample = 'abcdefghijklmnopqrstuvwxyz ';
        return max(1.0, TitleWidth::singleton()->pixels($sample) / mb_strlen($sample));
    }

    /**
     * "Dutch" for "nl": the prompt is in English, so the name is too.
     */
    protected function languageName(string $code): string
    {
        $name = class_exists(Locale::class) ? (string) Locale::getDisplayLanguage($code, 'en') : '';
        return $name !== '' && $name !== $code ? $name : $code;
    }

    /**
     * The configured provider when it has a key, else the first that has one, else the configured one (which
     * then fails with the AI module's own "disabled" exception).
     */
    protected function preferredProvider(): string
    {
        $default = (string) static::config()->get('default_provider');
        $available = $this->getAvailableProviders();
        if (in_array($default, $available, true) || !$available) {
            return $default;
        }
        return (string) $available[0];
    }
}
