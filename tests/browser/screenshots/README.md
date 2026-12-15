# README screenshots

`readme.shot.ts` writes the PNGs in `docs/images/` that the module README and the pages in `docs/`
show. It is not a test suite: it runs with its own config, `playwright.config.ts` in this
directory. Never edit the PNGs by hand; regenerate them.

What it needs:

- a Silverstripe 6 host with this module installed (and `restruct/silverstripe-namedlinkfield`
  ^3.1, so the canonical is one field, as recommended), the browser fixtures from
  `tests/browser/fixtures/` loaded (PHP classes in `app/src/`), then the database built.
  `SeoDemoPage` seeds the content on that build: a made-up ceramics studio with five published
  pages, its contact details on Settings > SEO and one image drawn with GD. The "Workshops" page
  is written to give the checks something to report;
- `BROWSER_TARGET_URLS` pointing at that host (only the `ss6` target is used, else the first).

The first shot opens every demo page's SEO tab, which checks the page and stores the result, so
the site report shot has a row for each of them.

The shared browser runner in the maintainers' workspace does all of that:

```bash
BROWSER_ONLY=ss6 tools/browser/run.sh silverstripe-seo --config=screenshots/playwright.config.ts
```

Against a host you started yourself, from `tests/browser/`:

```bash
npm ci
BROWSER_TARGET_URLS="ss6=http://127.0.0.1:8917" npx playwright test --config=screenshots/playwright.config.ts
```
