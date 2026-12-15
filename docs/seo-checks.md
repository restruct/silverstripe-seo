# SEO checks

The checks run on the **draft as the site renders it**: the page is rendered in-process through its own
controller and templates (no HTTP request, so drafts, basic auth and test environments all work), as the CMS
user who asks, by [restruct/silverstripe-rendered-content-extractor](https://github.com/restruct/silverstripe-rendered-content-extractor).
The render is parsed once and shared by all checks; content checks read the content area (by default the visible
`<main>`, else `[role=main]`, else `<body>`; configurable per site and per page type with
`ContentNarrower.custom_content_selectors` (tried first, the YAML way to name your own container),
`ContentNarrower.content_selectors` and its `updateContentSelectors` hook), minus what
`ContentNarrower.ignore_selectors` and `data-content-ignore` mark; head checks read the full head.

![The Checks sub-tab of a page: "1 problem, 1 warning, 2 tips", findings grouped under Content, Images and Links, each with a severity and priority badge, the details and a "How to fix" line, an info icon for "About this check" and an icon to ignore the check for this page](images/seo-checks.png)

In the page editor, on the **SEO** tab (the panel on **Checks**, the preview at the top of **Search and
sharing**):

- **SEO checks**: "1 problem, 2 warnings, 3 tips", then the failing checks per group (indexing, title,
  description, content, images, links, structured data, social, URL), each with its priority, the message,
  details (the images or links concerned) and how to fix it. An image is named by its file, linked to its
  edit form in the Files admin, also when the page shows a resized or converted variant; an image that is no
  file of this site keeps its URL. There is no score: severity says how bad it
  is (problem / warning / tip), priority how much it matters (high / medium / low, an outlined badge).
  A failing check is headed by what was found ("Title is not unique") next to its severity badge; the passed
  checks fold away under their count, each headed by what is right ("Title is unique") and marked **OK**; checks
  that could not run are marked **Not checked**.
- **About this check**: the info icon after a check's title opens a dialog inside the CMS, rendered on the server
  by `admin/seo-checks/doc?check=<id>`: what the check looks at and why it matters, in the editor's language, and
  the check's how-to-fix advice. Admins also get the check's spec (`docs/checks/<id>.md`, English) folded under
  "For developers". A project's own check opens the same dialog (see [Configuration](#configuration)). Without
  JavaScript the icon of a module check is a link to the published spec.
- **Ignore for this page**: the icon button at the top right of a finding ignores a check where the page is fine
  as it is; it is stored with who and when and not counted. Ignored checks are listed in the folded list of
  passed checks ("18 checks OK, 2 ignored"), marked **Ignored**, each with an icon button to check it again.
- **Search result preview** below the panel, above the fields: title, URL breadcrumb and description, with the title's
  approximate width and the description's length, updated on every keystroke. The numbers are the checks' own
  thresholds, passed from PHP config, so the counter and the checks agree.

A page that asks not to be indexed gets only the "published but noindex: intentional?" check. Redirector, virtual
and error pages are not checked (`PageEligibility.excluded_classes` of the render library).

## When the checks run

Results are stored per page (`SeoCheckResult`: page, stage, checked at, the results as JSON, counts per
severity). **Nothing is rendered while a page is saved**: a save marks the stored result stale, and the panel's
script then asks `admin/seo-checks/recheck` for a fresh check in a request of its own, once the form has
reloaded; it also re-checks after every save or publish (a save that only changed blocks does not write the
page) and on the **Re-check** button. Without JavaScript the panel still shows the stored results, marked as out
of date when they are.

The endpoint is POST only, needs the CMS's CSRF token and CMS access, checks `canEdit()` on the page (the ID is
the edit form's own) and answers with the results and the panel's markup, never with the rendered page.
The `doc` action only reads: it needs CMS access but no rights on a page, accepts only the id of a registered
module check (never a path; anything else is a 404), and renders the spec with a small Markdown subset that
escapes all text, so no raw HTML of the spec reaches the CMS (`Restruct\Silverstripe\SEO\Text\DocMarkdown`).
The dialog and the tooltips are the admin's own Bootstrap 5: the admin loads its tooltip, and the module adds the
admin's copy of its modal (`thirdparty/bootstrap/js/dist/modal.js`) to the CMS requirements.
Once authorised it releases the PHP session lock, so a slow render does not block the editor's other CMS
requests. The panel is only shown to members who may edit the page; the stored result is shared between them
and reflects the render of whoever checked last. Messages are stored as translation keys and shown in the
reader's language. Block writes, publishes and deletes (Elemental) mark the page's result stale too, and a
result older than the last edit of the page or one of its blocks counts as stale.

Two changes elsewhere also make a result stale:

- **Another page changed.** The checks that read other pages (`title-duplicate`, `description-duplicate`,
  `broken-links`, `unpublished-links`, `link-redirects`, `orphan-page`; a check says so with `cross_page: true`)
  can be wrong once any page changed. A result that holds one of them is stale when any page was edited after
  it was checked. Since most pages run `broken-links`, an edit anywhere makes most results stale: the panel
  re-checks on the next open, and a site run with only stale results checks most pages again.
- **The checks changed.** Every result stores a fingerprint of the check configuration: the enabled checks,
  their classes and config (thresholds, severity, priority), `CheckRunner::CHECKS_VERSION`, which a release
  raises when what a check finds changes, and the installed version of the module, so every result is checked
  again after an update. A result checked under another fingerprint is stale.
- **The page did not render.** A result whose render failed (a redirect, an error) is stale: the cause may be
  gone, so the panel checks again when it opens instead of showing the old failure.

When the panel cannot start a check (no endpoint URL, page ID or security token in the form) or the request
fails, it says so next to the **Re-check** button ("Could not start the check.", "Check failed (HTTP 403).",
with the server's reason when it gave one) and logs the details to the browser console.

**Rendering has side effects** that a page's own code can cause: the render runs the page's controller and
template in the same PHP process (see the render library's README). Code that should not run during a check
(analytics, counters, mail) can test
`Restruct\Silverstripe\RenderedContentExtractor\PageRenderer::isRendering()`.

## The catalogue

| Check | Finds | Severity / priority |
|---|---|---|
| `noindex-published` | a published page set to noindex | problem / high |
| `title-missing` | no `<title>`, or an empty one | problem / high |
| `title-boilerplate` | the title is the site name, has it twice, or is a placeholder ("New Page") | warning / high |
| `title-duplicate` | another indexable page with the same title | warning / high |
| `title-width` | a title wider than about 600 px (estimated per character) | tip / medium |
| `description-missing` | no description typed and a weak fallback (suggests one from the rendered page) | warning / medium |
| `description-duplicate` | another indexable page with the same typed description | warning / medium |
| `description-length` | a description under 70 or over 160 characters | tip / low |
| `h1-missing` | no H1 in the rendered page | warning / medium |
| `heading-structure` | more than one H1, or skipped heading levels in the content | tip / low |
| `image-alt-missing` | images without an alt attribute (`alt=""` counts as decorative) | warning / high |
| `image-alt-quality` | alt text that is a file name, "image of...", too short or long, duplicated, or stuffed | tip / medium |
| `broken-links` | links and images to pages and files that do not exist (database only, no HTTP) | problem / high |
| `unpublished-links` | links and images to pages and files that exist only as a draft | warning / medium |
| `link-text` | links without text, or "click here" / "lees meer" | tip / medium |
| `link-redirects` | links to redirector pages, http:// links on an https site | tip / low |
| `orphan-page` | not in the menus and no inbound links from other pages or blocks | warning / medium |
| `canonical` | a canonical pointing elsewhere, invalid, or given twice | warning / high |
| `placeholder-text` | lorem ipsum, TODO, xxx in the content, title or description | problem / high |
| `thin-content` | very little text (information only, no word-count target) | tip / low |
| `structured-data` | invalid JSON-LD, or nodes missing required properties | problem / medium |
| `og-image` | no sharing image and no site default | tip / low |
| `url-segment` | underscores, a long segment, many small words | tip / low |

Each check has a spec in [docs/checks](checks) (what, why, thresholds, source, last reviewed), and
[docs/dropped-checks.md](dropped-checks.md) lists what is left out on purpose (focus keyword, keyword
density, word-count targets, readability scores, ...) and why.

## Configuration

```yaml
# Switch a check off, or add your own (a class implementing Check, usually extending AbstractCheck)
Restruct\Silverstripe\SEO\Checks\CheckRunner:
  checks:
    thin-content:
      enabled: false
    my-check:
      class: App\Seo\MyCheck

# Thresholds, severity and priority are config of each check class
Restruct\Silverstripe\SEO\Checks\Rules\DescriptionLengthCheck:
  min_length: 80
  max_length: 155
Restruct\Silverstripe\SEO\Checks\Rules\LinkTextCheck:
  non_descriptive_texts:
    de: ['hier klicken', 'mehr']
Restruct\Silverstripe\SEO\Checks\Rules\OrphanPageCheck:
  severity: tip
```

A check gets a `PageAnalysis`: the draft record, the `RenderResult`, `content()` (the narrowed DOM, with
`query()` for XPath), `head()`, `title()`, `description()`, `links()` (resolves an internal URL to a page or file
from the database) and `site()` (duplicate lookups, inbound links, menu placement). Set `needs_render: true` on a
check that reads the render; it is then skipped, not failed, when the page does not render.

A check has three titles: `title()`, its goal ("Title is unique", shown for a skipped check and in the report's
check filter), `passTitle()` (defaults to the goal; override it when the goal is a neutral name such as
"Canonical URL") and `failTitle()`, what a failure means ("Title is not unique"). Give every check a
`failTitle()`: without one a failure is headed by the goal and reads like a pass.

Build messages with `$this->_t(key, default, params)` rather than the global `_t()`: they are stored as key and
parameters and translated when shown. Details are capped at `max_listed` (default 20, config on
`AbstractCheck` or per check class), followed by "and N more". `OrphanPageCheck.lists_children_classes` names holder classes whose template lists their children
(empty by default; a blog or news holder, say); an `updateIsOrphan(bool &$orphan, PageAnalysis $analysis)`
extension hook decides other cases.

"About this check" opens the CMS dialog for every registered, enabled check, a project's included. A check
explains itself to editors there with `about()` (empty by default on `AbstractCheck`), followed by its
`howToFix()`; a check with neither shows its title and fix text. Translate `about()` with the global `_t()`
(it is shown at once, not stored), and give the Dutch in the project's `lang/nl.yml`:

```php
class MyCheck extends AbstractCheck
{
    private static string $id = 'my-check';

    public function about(): string
    {
        return _t(__CLASS__ . '.About', 'Checks that the page names its opening hours, which visitors look for.');
    }

    # Optional: shown as a "More information" link in the dialog (new tab); only http and https links
    public function docsUrl(): string
    {
        return 'https://docs.example.com/seo/my-check';
    }
}
```

```yaml
nl:
  App\Seo\MyCheck:
    About: 'Controleert of de pagina de openingstijden noemt, waar bezoekers naar zoeken.'
```

Admins get a "For developers" fold: for a module check its spec (`docs/checks/<id>.md`), for a project's check
its class, the key it is registered under and its config (severity, priority, thresholds). The module's published
spec is linked only for the module's own checks; a project's `docsUrl()` is the link in the dialog, not the
icon's target.

Internal links are resolved from the database and the public folder, without HTTP requests: pages (an action
after the page's path is accepted), files under assets (variants and converted variants included, via core's
file ID parsing), static files in the public folder (`_resources`, favicon.ico) and the old URLs of renamed
pages (reported as a redirect). Every srcset candidate counts as a link.

**Fluent and other translation modules: not supported yet.** A URL with a locale prefix (`/nl/...`) is not
resolved and shows up as broken. A bridge can resolve it in an extension on
`Restruct\Silverstripe\SEO\Checks\LinkResolver` implementing
`updateResolveInternalLink(array &$result, string $url, string $relative)`.

The inbound-link graph comes from core's link tracking (`SiteTreeLink`, which Elemental blocks feed as well) and
is cached site-wide (`Psr\SimpleCache\CacheInterface.SeoLinkGraph`), cleared when a page is written, published,
unpublished or archived. Links printed by templates (a footer) are not in it; ignore the orphan check for pages
that are linked that way.
