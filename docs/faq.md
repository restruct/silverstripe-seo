# FAQ

## Why is there no SEO score?

A score invites chasing the number, and it keeps outdated checks weighted long after search engines
stopped caring about them. The checks panel and the site report count problems, warnings and tips
instead, and the report shows how many indexable pages have no problems at all. Severity (problem,
warning, tip) says how bad a finding is; priority (high, medium, low) how much it matters.

## Why is there no focus keyword?

A single keyphrase per page is an editorial device, not something search engines use, and it is
what most SEO scores are made of. Keyword density and word-count targets went with it. The full list
of checks left out on purpose, with the reason for each: [dropped-checks.md](dropped-checks.md).

## Do the checks see Elemental blocks and text from templates?

Yes. The page is rendered in-process through its own controller and templates, as the draft, and
the checks read that render. See [SEO checks](seo-checks.md).

## Does checking a page make HTTP requests?

No. The page is rendered inside the same PHP process, and links are resolved from the database and
the public folder. Drafts, basic auth and test environments all work. Code with side effects (view
counters, mail) can test `PageRenderer::isRendering()`; see [SEO checks](seo-checks.md).

## Is anything sent to an AI provider?

Only when restruct/silverstripe-ai is installed and set up, and only when an editor presses the
**Suggest title and description** button: then the text of the page goes to the AI provider. See
[AI suggestions](ai-suggestions.md).

## Does it support Silverstripe 5?

No. The module is for Silverstripe 6 only.

## Does it work with Fluent?

Not yet. A URL with a locale prefix is not resolved by the link checks (it shows up as broken), and
the migration task does not migrate localised values. See [SEO checks](seo-checks.md) and
[Migrating from another SEO module](migrating-from-other-modules.md).

## Can I add my own checks, or switch checks off?

Yes, both in YAML; thresholds, severity and priority are config of each check class. See
[SEO checks](seo-checks.md#configuration).

## Does it generate sitemap.xml or robots.txt?

No. With wilr/silverstripe-googlesitemaps installed, pages set to noindex are left out of its
sitemap. Redirects are not handled either.
