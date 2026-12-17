# AI suggestions for the title and description

With the optional [restruct/silverstripe-ai](https://github.com/restruct/silverstripe-ai) (^1.0) installed and
set up (switched on, with an API key), the "Search and sharing" sub-tab gets a **Suggest title and description**
button under the meta description. It reads the page as the site renders it, asks an AI model for three meta titles
and three descriptions, and shows them as options. Clicking one puts it in its field, as if typed: the search
result preview follows, and nothing is stored until the page is saved. The editor decides; nothing is filled in
automatically.

Without it, the button simply does not appear.

```bash
composer require restruct/silverstripe-ai:^1.0
```

What goes into the request (`Restruct\Silverstripe\SEO\AI\MetaSuggester`):

- the text of the page's content area (the same render as the SEO checks: `<main>`, blocks included, no header or
  footer), as plain text, cut off after about 6000 characters (`max_content_chars`);
- the site name, the current page title, meta title and meta description;
- the room the title has: the title-width check's maximum (`TitleWidthCheck.max_pixels`) minus the site name the
  module appends, in pixels and roughly in characters; the description length of the description-length check
  (`DescriptionLengthCheck.min_length` and `max_length`);
- the page's language (the rendered `<html lang>`), so the suggestions are in the language of the page.

The page text is put between delimiters and the model is told to treat it as data, not as instructions. The answer
must be JSON with `titles` and `descriptions`; anything else in it is dropped (non-text items, empty or overlong
ones, repeats), and an answer that cannot be used gives "no suggestions" rather than an error.

**Who sees the button.** Only members who may edit the page, on a saved page of a type the checks render, when at
least one of the two fields is theirs to change (a title decided in code, or a field in `seo_hidden_fields` or
`seo_readonly_fields`, is not offered). Without the AI module there is no button at all. With the module but with
AI switched off or without an API key, administrators see the button disabled with the reason, so they know what
to set up; other editors see nothing.

**Model and cost.** The newest Haiku (`anthropic_model: 'auto:haiku'`), `max_tokens` 4096 (Haiku thinks by
default, and its thinking counts toward the limit), with the AI module's usual provider choice (Anthropic, or
OpenAI when only that key is set). A request is a few thousand tokens in and a few hundred out: a fraction of a
cent with Haiku. Every call is logged by the AI module under the feature `seo_meta_suggestions`, which has a
monthly cap of 5.0 (dollars, estimated by the AI module); once it is reached, editors get a message saying so until
the next month. Change the cap in your own YAML:

```yaml
---
Name: app-seo-ai
After: '#restruct-seo-ai'
---
Restruct\AI\Usage\AIUsageGuard:
  features:
    seo_meta_suggestions:
      monthly_cap: 10.0
```

Editors can ask at most 5 times per minute each (`SeoCheckController.suggest_rate_limit` and
`suggest_rate_window`, in seconds; 0 switches the limit off).

**The prompt** is registered with the AI module as `seo.meta_suggestions` (in `_config/ai.yml`), so it can be
edited in the CMS where the AI module lists its prompts, or replaced in YAML. Its placeholders: `{{content}}`,
`{{site_name}}`, `{{count}}`, `{{title_pixels}}`, `{{title_characters}}`, `{{title_suffix_note}}`,
`{{description_min}}`, `{{description_max}}`, `{{language}}`, `{{language_name}}`, `{{page_title}}`,
`{{meta_title}}`, `{{meta_description}}`. Keep the JSON answer format, or no suggestions will be shown.

**Privacy.** The text of the page, as the editor asking sees it in the draft, is sent to the AI provider (Anthropic
or OpenAI), along with the current title and description. The button says so under it. Do not use it on pages
whose draft holds text that may not leave the site. Nothing of the answer is stored, and the endpoint never sends
the rendered page back to the browser.

**Errors** are shown under the button in the editor's language: the monthly budget reached, AI switched off or not
set up, the provider unreachable or failing, an unusable answer, a page without text, too many requests.
