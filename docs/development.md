# Development

The tests need a Silverstripe 6 project with this module installed through a path repository (the CI workflow in
`.github/workflows/ci.yml` builds one). Add the test namespace to the host's `autoload-dev`, then:

```bash
SS_PHPUNIT_FLUSH=1 vendor/bin/phpunit vendor/restruct/silverstripe-seo/tests
```

The sitemap tests are skipped when wilr/silverstripe-googlesitemaps is not installed.

The CMS scripts have tests of their own in `tests/js/`, plain Node scripts against a stub of jQuery and
entwine. PHPUnit runs them (`PanelScriptBehaviourTest` and others), so they need Node on the test machine and
are skipped without it; each also runs on its own: `node tests/js/seo-tabs.test.js`.

## Screenshots

The images in `docs/images/` are generated, never edited by hand: a Playwright script logs in to a
Silverstripe 6 host with demo content and photographs the CMS. How to run it:
[tests/browser/screenshots/README.md](../tests/browser/screenshots/README.md).
