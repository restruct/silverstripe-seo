# SEO for Silverstripe CMS 6

Search and sharing metadata for every page, structured data from the records you already have, and
SEO checks that look at the page the way a search engine gets it: rendered, with its Elemental blocks
and template text. Editors see what is wrong, why it matters and how to fix it, as a count of
problems, warnings and tips. No score to chase and no focus keyword to fill in.

![The SEO tab of a page in the Silverstripe CMS: "1 problem, 1 warning, 2 tips", with findings grouped under Content, Images and Links (a skipped heading level, an image without alt text, a link to a page that does not exist, a "Click here" link), each with a severity and priority badge and a "How to fix" line, and "19 checks OK" folded below](docs/images/seo-checks.png)

*Maintained by [Restruct](https://github.com/restruct). If this module saves you time, you can
[support ongoing maintenance](https://github.com/sponsors/restruct).*

## Out of the box, a page has a description field and little else

Silverstripe core gives a page a meta description and a free-form box for extra meta tags. There is
no meta title separate from the page title, no robots setting per page, no canonical URL, no Open
Graph, no structured data, and nothing that tells an editor whether a page will do well in search.

Advice that reads the CMS fields (the Content field, the title) misses what content blocks and
templates add, so it judges a page no visitor or search engine ever sees. And advice packaged as a
score or a focus keyword teaches editors to chase a number instead of fixing what is actually wrong.

## What this module adds

**For every page, in the head and the response headers**
- **Meta title** separate from the page title, with the site name appended.
- **Meta description** with a fallback from the page's content when the editor leaves it empty.
- **Robots per page** (noindex, nofollow, nosnippet, noarchive) as a meta tag *and* an `X-Robots-Tag`
  header; noindex pages are left out of the sitemap of
  [wilr/silverstripe-googlesitemaps](https://github.com/wilr/silverstripe-googlesitemaps).
- **Canonical URL**, self-referencing by default or pointed at another page or site, as a tag *and*
  a `Link` header.
- **Open Graph** and `twitter:card`, each with fallbacks down to a site-wide default image.
- **Records shown on a page** (`/events/event/12`) describe themselves: title, description,
  canonical, sharing and robots come from the record.

**Structured data (JSON-LD)** as one linked `@graph` per page: WebSite, Organization (from
Settings), WebPage and BreadcrumbList, plus nodes you map in YAML from your own pages and
DataObjects (events, vacancies, courses). Nodes that miss required properties are left out, and the
editor is told which field to fill in.

**SEO checks** on the rendered draft: 23 checks for titles, descriptions, headings, images, links,
canonical, structured data and indexing. Each finding says what was found, how much it matters and
how to fix it; an editor can mark a check as fine for this page. A search result preview updates
while you type.

![The "Search and sharing" sub-tab: a search result preview with title, URL and description, its title width (471 of 600 px) and description length (139 characters), above the meta title and meta description fields](docs/images/search-preview.png)

**Site report** under Reports: every page with its problems, warnings and tips, filters and a CSV
export, and the site checked in the background with
[symbiote/silverstripe-queuedjobs](https://github.com/symbiote/silverstripe-queuedjobs) or a sake task.

**AI suggestions (optional).** With [restruct/silverstripe-ai](https://github.com/restruct/silverstripe-ai)
installed, editors can ask for three meta titles and three descriptions written from the rendered
page. The editor picks one, or none; nothing is filled in automatically.

**Moving over from another SEO module** is a task with a dry run: it copies what has a home here
from liveseo, hubertusanton, PlasticStudio (and Cyber-Duck), simpleseo and jellygnite, and reports
the rest.

## What it deliberately does not do

- **No 0-100 score.** A score invites chasing the number, and it keeps outdated checks weighted.
  The panel and the report count problems, warnings and tips instead.
- **No focus keyword.** One keyphrase per page is an editorial device, not something search engines
  use, and it is what most SEO scores are made of. Keyword density and word-count targets went with it.
- **No readability score**, meta keywords or click-bait title advice: every dropped check and the
  reason is in [docs/dropped-checks.md](docs/dropped-checks.md).
- **No sitemap.xml, robots.txt or redirects.** Other modules own those; this one bridges to the
  sitemap module.

Each check has a short spec with its source in Google Search Central and the date it was last
reviewed: [docs/checks/](docs/checks).

## How it differs from other Silverstripe SEO modules

Most Silverstripe SEO modules cover the head output: a meta title, Open Graph, sometimes structured
data. Of those that advise editors, three ask for a focus keyword, one sums its findings into a
score, and two read the rendered page for some of their checks. This module combines the head output, structured data
mapped from existing records, checks on the rendered page with counts instead of a score, a
site-wide report, and a migration task from five of the others. It is for Silverstripe 6 only.
A fact-by-fact comparison: [docs/other-seo-modules.md](docs/other-seo-modules.md).

## Technical

### Requirements and versions

| Branch | Module version | Silverstripe | PHP |
|--------|----------------|--------------|-----|
| `main` | `0.x` | 6 | 8.3+ |

`composer.json` is the source of truth for exact constraints. Installed with it:
[restruct/silverstripe-rendered-content-extractor](https://github.com/restruct/silverstripe-rendered-content-extractor),
which renders a page in-process for the checks. The module is pre-1.0: read the
[CHANGELOG](CHANGELOG.md) before updating to a new minor version.

### Installation

```bash
composer require restruct/silverstripe-seo
vendor/bin/sake db:build --flush
```

Recommended alongside it: [restruct/silverstripe-namedlinkfield](https://github.com/restruct/silverstripe-namedlinkfield)
^3.1, which makes the canonical target one field ("a page of this site" or "a URL on another site").

Put `$MetaTags` in the `<head>` of your page template, and set the site's base URL in `.env`, so
canonical and `og:url` never take their host from the request:

```bash
SS_BASE_URL="https://www.example.com"
```

The fields appear on a new **SEO** tab of every page (sub-tabs **Checks**, **Search and sharing** and
**Structured data**); the site-wide defaults are under **Settings > SEO**.

### Configuration

Everything works without configuration. The settings most projects touch:

```yml
SilverStripe\CMS\Model\SiteTree:
  # Between page title and site name
  seo_title_separator: ' - '
  # noindex, nofollow on every page when the environment is not live
  seo_noindex_non_live: true

# Switch a check off
Restruct\Silverstripe\SEO\Checks\CheckRunner:
  checks:
    thin-content:
      enabled: false
```

### Documentation

- [Installation and theme integration](docs/setup.md): the SEO tab, `$MetaTags` or your own `<title>`, switching output off
- [Configuration](docs/configuration.md): every setting, Settings > SEO, the sharing image, values decided in code
- [Canonical URLs](docs/canonical-urls.md)
- [Records shown on a page](docs/records-shown-on-a-page.md): `setSeoSubject()` for holder pages
- [Structured data](docs/structured-data.md): mapping records in YAML, the organisation, required properties
- [SEO checks](docs/seo-checks.md): the panel, when checks run, the catalogue, writing your own check
- [Site report](docs/site-report.md): permissions, checking the whole site
- [AI suggestions](docs/ai-suggestions.md): what is sent, cost, prompt, privacy
- [Extension hooks](docs/extension-hooks.md)
- [Migrating from another SEO module](docs/migrating-from-other-modules.md)
- [Other Silverstripe SEO modules](docs/other-seo-modules.md) and [FAQ](docs/faq.md)
- [Development and tests](docs/development.md)

### Contributing

Issues and pull requests are welcome on [GitHub](https://github.com/restruct/silverstripe-seo/issues).
A new or changed check comes with its spec in `docs/checks/` and a test; how to run the tests is in
[docs/development.md](docs/development.md).

### Licence

MIT, see [LICENSE](LICENSE). Written from scratch; no code from other SEO modules is included.
