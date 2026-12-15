import { defineConfig, devices } from '@playwright/test';

// README screenshots, NOT tests: writes docs/images/*.png from a Silverstripe 6 host with the
// browser fixtures loaded. The module has no browser test suite yet; when one is added, it gets
// its own ../playwright.config.ts, and must never rewrite docs/images/. How to run: README.md here.
// Paths below are relative to this file; testDir is tests/browser so the login setup in specs/
// can be shared with browser tests later.

// The same BROWSER_TARGET_URLS the runner passes, but only ONE target is used: two targets would
// overwrite each other's images. ss6 when present, else the first one.
const targets = (process.env.BROWSER_TARGET_URLS ?? '')
    .split(',')
    .map((pair) => pair.trim())
    .filter(Boolean)
    .map((pair) => {
        const [name, url] = pair.split('=');
        return { name, url };
    });
const target = targets.find((t) => t.name === 'ss6') ?? targets[0];

if (!target) {
    throw new Error(
        'BROWSER_TARGET_URLS is empty. Run through tools/browser/run.sh (see screenshots/README.md), ' +
            'or set it by hand, e.g. BROWSER_TARGET_URLS="ss6=http://127.0.0.1:8917"',
    );
}

export default defineConfig({
    testDir: '..',
    outputDir: '../test-results',
    retries: 0,
    // One admin session, shared: Silverstripe 6.1+ stores sessions without locking, so two workers
    // could overwrite each other's session writes. One worker.
    workers: 1,
    timeout: 60_000,
    expect: { timeout: 10_000 },
    reporter: [['list']],
    use: {
        ...devices['Desktop Chrome'],
        // ~1280 wide, at 1x, so the PNGs are the width a README shows them at.
        viewport: { width: 1280, height: 800 },
        deviceScaleFactor: 1,
        screenshot: 'only-on-failure',
    },
    projects: [
        {
            name: `${target.name}-login`,
            testMatch: /specs\/login\.setup\.ts/,
            use: { baseURL: target.url },
        },
        {
            name: target.name,
            testMatch: /screenshots\/.*\.shot\.ts/,
            dependencies: [`${target.name}-login`],
            use: { baseURL: target.url, storageState: `.auth/${target.name}.json` },
        },
    ],
});
