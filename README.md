# SEO for Silverstripe CMS 6

SEO checks on the rendered HTML of each page, Elemental blocks and template text included. Editors see a
count of problems, warnings and tips, with an explanation and a suggested fix for each finding. The module
also manages search and sharing metadata and builds structured data from the records you already have. No
score and no focus keyword.

![The SEO tab of a page: "1 problem, 1 warning, 2 tips", findings grouped under Content, Images and Links, each with a "How to fix" line such as "choose the page or file again with the link tool, or remove the link", and "19 checks OK" folded below](docs/images/seo-checks.png)

*Maintained by [Restruct](https://github.com/restruct). If this module saves you time, you can
[support ongoing maintenance](https://github.com/sponsors/restruct).*

## What the Content field leaves out

A page can have an empty Content field while its Elemental blocks hold the entire article, and its template
adds headings, images and links of its own. Checks that read the CMS fields do not see that text. This
module renders the draft in-process and checks the HTML that comes out, so blocks and template output are
checked along with the Content field.

Out of the box, Silverstripe core gives editors a meta description and a free-form box for extra meta
tags. There is no separate meta title, no robots setting per page, no canonical URL field, no Open Graph
and no structured data.

## Find and fix problems before publishing

Open the SEO tab of a page to see 23 checks on its saved draft, grouped by topic: titles, descriptions,
headings, images, links, canonical, structured data and indexing. Each finding explains what to change and
why. If a check does not apply to a page, you can ignore it for that page. Edit the meta title and
description to see the search result preview update as you type.

![Search preview above the editable title and description, with a title width indicator and character count](docs/images/search-preview.png)

## Review the whole site

Use **Reports > SEO status** to filter pages by their findings or export a CSV. The report shows stored
results: a page's result is brought up to date when an editor saves the page or opens it with an
out-of-date result, and for every page when you run the site check (a queued job, or a sake task). Installing the module does not start one. Scheduling and the task
options are in the [site report guide](docs/site-report.md#checking-the-whole-site).

## Set search and sharing metadata

Set a search title, description, sharing image, canonical URL and indexing preferences for each page. A
page that shows a record on its own URL, such as an event detail page, can let that record supply the
metadata ([records shown on a page](docs/records-shown-on-a-page.md)). Map records to JSON-LD in YAML; if
required fields are missing, editors see what to complete ([structured data](docs/structured-data.md)).

- **Sitemap**: with wilr/silverstripe-googlesitemaps, pages set to noindex are left out of the
  sitemap ([FAQ](docs/faq.md#does-it-generate-sitemapxml-or-robotstxt)).
- **AI suggestions (optional)**: with restruct/silverstripe-ai, editors can ask for suggested titles and
  descriptions and pick one; the page text is sent to the AI provider
  ([what is sent, cost and privacy](docs/ai-suggestions.md)).
- **Migration**: run a migration dry run to see which fields can be copied and which need review
  ([supported modules](docs/migrating-from-other-modules.md#per-source-module)).

## No score, no focus keyword

Checks count problems, warnings and tips. There is no overall score or focus keyword. See
[check specifications](docs/checks/) and [checks we left out](docs/dropped-checks.md). Use separate tools
for sitemaps, robots.txt and redirects.

## Comparing Silverstripe SEO modules

Several Silverstripe SEO modules output metadata, and some advise editors; hubertusanton/silverstripe-seo
and quinninteractive/silverstripe-seo also read the rendered page for some of their advice. This module
puts head output, structured data mapped from existing records, checks on the rendered page and a
site-wide report together, for Silverstripe 6 only. What each module covers:
[Other Silverstripe SEO modules](docs/other-seo-modules.md).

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

Optional: [restruct/silverstripe-namedlinkfield](https://github.com/restruct/silverstripe-namedlinkfield)
3.1 or later makes the canonical target one field ("a page of this site" or "a URL on another site").
Without it, the canonical is a page picker and a URL field.

If your theme already outputs a title or metadata, check the
[theme integration guide](docs/setup.md#theme-integration) first to avoid duplicate tags. Otherwise, put
`$MetaTags` in the `<head>` of your page template.

Set the allowed hosts and the base URL in `.env`. Canonical and `og:url` are absolute URLs, and in a web
request Silverstripe takes their host from the request: `SS_ALLOWED_HOSTS` makes it refuse requests for any
other host name. The site check run from sake or a queued job has no request and uses `SS_BASE_URL`.

```bash
SS_ALLOWED_HOSTS="www.example.com"
SS_BASE_URL="https://www.example.com"
```

The fields appear on a new **SEO** tab of every page (sub-tabs **Checks**, **Search and sharing** and
**Structured data**); the site-wide defaults are under **Settings > SEO**.

### Check your first page

Open a page in the CMS, select **SEO > Checks** and wait for the results. Then edit the meta description
under **Search and sharing** and confirm the preview changes.

### Configuration

After installation and theme setup, the following YAML overrides are optional. Put them in a config file
of your project, such as `app/_config/seo.yml`:

```yml
SilverStripe\CMS\Model\SiteTree:
  # Between page title and site name (default ' | ')
  seo_title_separator: ' - '
  # noindex, nofollow on every page when the environment is not live (default false)
  seo_noindex_non_live: true

# Switch a check off; the keys are listed in docs/checks/
Restruct\Silverstripe\SEO\Checks\CheckRunner:
  checks:
    thin-content:
      enabled: false
```

`seo_noindex_non_live` changes the output only: the checks still treat a page as its own robots settings
say. `thin-content` gives a tip when the rendered content area (by default `<main>`, else the body) has fewer than 50
words; it is not a word-count target. Every setting is in [Configuration](docs/configuration.md).

### Documentation

- [Installation and theme integration](docs/setup.md): the SEO tab, `$MetaTags` or your own `<title>`, switching output off
- [Configuration](docs/configuration.md): every setting, Settings > SEO, the sharing image, values decided in code
- [Canonical URLs](docs/canonical-urls.md)
- [Records shown on a page](docs/records-shown-on-a-page.md): `setSeoSubject()` on the controller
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

MIT, see [LICENSE](LICENSE).
