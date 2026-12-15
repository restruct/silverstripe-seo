import { defineConfig, devices } from '@playwright/test';

// Browser tests for the module's CMS screens. Run them through the shared runner in the
// maintainers' workspace, which builds the scratch host and starts php -S:
//
//   tools/browser/run.sh silverstripe-seo
//
// The runner passes the host as BROWSER_TARGET_URLS="ss6=http://127.0.0.1:8917"; CI does the same
// with one target per job (.github/workflows/browser-tests.yml). Every target becomes one
// Playwright project, plus a "<target>-login" setup project that logs in through the real login
// form once and saves the session for that target's specs.

const targets = (process.env.BROWSER_TARGET_URLS ?? '')
    .split(',')
    .map((pair) => pair.trim())
    .filter(Boolean)
    .map((pair) => {
        const [name, url] = pair.split('=');
        return { name, url };
    });

if (targets.length === 0) {
    throw new Error(
        'BROWSER_TARGET_URLS is empty. Run through tools/browser/run.sh, or set it by hand, e.g. ' +
            'BROWSER_TARGET_URLS="ss6=http://127.0.0.1:8917" npx playwright test',
    );
}

export default defineConfig({
    testDir: './specs',
    outputDir: './test-results',
    // No retries: a check that only passes on the second try must show up red.
    retries: 0,
    // One admin session, shared: Silverstripe 6.1+ stores sessions without locking, so two workers
    // could overwrite each other's session writes. One worker.
    workers: 1,
    // Opening a page's SEO tab checks the page (renders it), which takes a few seconds per page.
    timeout: 90_000,
    expect: { timeout: 10_000 },
    // On GitHub Actions (CI=true) the 'github' reporter also annotates a failing spec on the run
    // summary; locally the output is unchanged.
    reporter: [
        ['list'],
        ...(process.env.CI ? [['github'] as ['github']] : []),
        ['html', { open: 'never', outputFolder: 'playwright-report' }],
    ],
    use: {
        ...devices['Desktop Chrome'],
        // Failure evidence: a screenshot and a trace (open with `npx playwright show-trace`).
        screenshot: 'only-on-failure',
        trace: 'retain-on-failure',
    },
    projects: targets.flatMap((t) => [
        {
            name: `${t.name}-login`,
            testMatch: /login\.setup\.ts/,
            use: { baseURL: t.url },
        },
        {
            name: t.name,
            testMatch: /.*\.spec\.ts/,
            dependencies: [`${t.name}-login`],
            use: { baseURL: t.url, storageState: `.auth/${t.name}.json` },
        },
    ]),
});
