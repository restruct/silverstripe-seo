# Other Silverstripe SEO modules

There are good SEO modules for Silverstripe already, and the right one depends on what you need. This
page lists the main ones next to this module, with facts only: what each covers, whether it advises
editors and how. Read from each module's own README, `composer.json` and source on its default
branch, and from Packagist, on 2026-12-15. Corrections are welcome as an issue or pull request.

| Module | Silverstripe 6 release | What it covers | Advice for editors |
|---|---|---|---|
| [plasticstudio/silverstripe-seo](https://github.com/PlasticStudio/Silverstripe-SEO) (a fork of cyber-duck/silverstripe-seo) | yes, 6.1.3 (2026-12) | meta title and description, robots, canonical, Open Graph and Twitter, JSON-LD through dorsetdigital/silverstripe-schema-manager, XML and HTML sitemap, robots.txt, search result preview | none found |
| [hubertusanton/silverstripe-seo](https://github.com/hubertusanton/silverstripe-seo) | yes, 6.0.3 (2026-01) | Open Graph and Twitter, search result preview, SEO score | a score out of 12, shown as stars, built around a "page subject" (focus keyword); renders the page through a request to its URL, so blocks are included; refreshed after saving |
| [bigfork/silverstripe-simpleseo](https://github.com/bigfork/silverstripe-simpleseo) with [kinglozzer/metatitle](https://github.com/lozcalver/silverstripe-metatitle) | yes, 5.0.0 (2025-08) | meta title, a search result preview, a canonical link | live length tips for the meta title and description |
| [kinglozzer/metatitle](https://github.com/lozcalver/silverstripe-metatitle) | yes, 4.0.1 (2026-02) | the meta title field and a title format | none |
| [quinninteractive/silverstripe-seo](https://github.com/Quinn-Interactive/silverstripe-seo) | no (Silverstripe 5; an `ss6` branch is unreleased) | canonical, Open Graph and Twitter, search result preview, analytics fields | "SEO Health Analysis": a colour per check, with a focus keyword; one check reads the rendered page, the others CMS fields |
| [silverstripers/seo](https://github.com/HelloBetterLTD/seo) | no (Silverstripe 4 and 5, last release 2023) | meta title and description, robots, canonical, Open Graph and Twitter with previews, title templates, robots.txt, JSON-LD mapped in YAML, a report | length bars and messages per field, with a focus keyword |
| [innoweb/silverstripe-social-metadata](https://github.com/xini/silverstripe-social-metadata) | yes, 9.1.1 (2026-10) | meta title, canonical, Open Graph, X/Twitter, site-level JSON-LD (organisation, locations, opening hours), multisite | target lengths only |
| [tractorcow/silverstripe-opengraph](https://github.com/tractorcow/silverstripe-opengraph) | yes, 6.0.0 (2025-09) | Open Graph, every type, driven by interfaces in code | none |
| **restruct/silverstripe-seo** (this module) | yes, 0.x (Silverstripe 6 only) | meta title and description fallback, robots (tag and header), canonical (tag and header), Open Graph and Twitter, JSON-LD mapped from existing records, sitemap bridge, a report, migration from five modules | 23 checks on the rendered draft (blocks and templates included), counted as problems, warnings and tips; no score, no focus keyword; optional AI suggestions |

## Choosing

- **Only a meta title?** kinglozzer/metatitle is one field and nothing else.
- **Open Graph only, set from code?** tractorcow/silverstripe-opengraph.
- **Organisation and location data for the whole site, set by editors?**
  innoweb/silverstripe-social-metadata.
- **Gentle hints for editors, little else?** bigfork/silverstripe-simpleseo.
- **A page score with a focus keyword?** hubertusanton/silverstripe-seo is the Silverstripe 6
  option; this module deliberately has neither (see the [FAQ](faq.md)).
- **Head output, structured data, checks on the rendered page and a site report in one module, on
  Silverstripe 6?** This one.

## Coming from one of them

`tasks:seo-migrate` copies the data of liveseo, hubertusanton/silverstripe-seo,
plasticstudio/silverstripe-seo (and cyber-duck/silverstripe-seo and its forks),
bigfork/silverstripe-simpleseo with kinglozzer/metatitle, and jellygnite/silverstripe-seo. A dry run
reports per column what it would copy and what has no home here:
[Migrating from another SEO module](migrating-from-other-modules.md).
