import { test, expect, type Page } from '@playwright/test';
import * as path from 'path';

// Generates the README screenshots in docs/images/. Not a test suite: run it with
// screenshots/playwright.config.ts (see README.md next to this file). The content comes from the
// browser fixtures in tests/browser/fixtures/: SeoDemoPage seeds a made-up ceramics studio with
// five published pages, the organisation's details and one image; SeoDemoPageController renders
// them without a theme. The "Workshops" page is written to give the checks something to report.

const IMAGES = path.join(__dirname, '..', '..', '..', 'docs', 'images');

/** The CMS edit URL of a page, found by its title in the site tree. */
async function editUrl(page: Page, title: string): Promise<string> {
    await page.goto('/admin/pages');
    const link = page.locator('.cms-tree a').filter({ has: page.locator('.text', { hasText: new RegExp(`^${title}$`) }) }).first();
    await expect(link).toBeVisible();
    return (await link.getAttribute('href'))!;
}

/**
 * Open a page's SEO tab on a sub-tab and wait for the checks panel: the panel re-checks a page
 * whose stored result is missing or stale by itself, and the result is stored for the report.
 */
async function openSeo(page: Page, title: string, subTab: 'Checks' | 'Search' | 'StructuredData'): Promise<void> {
    const url = await editUrl(page, title);
    await page.goto(`${url}#Root_SEO_Sections_${subTab}`);
    await expect(page.locator('#Form_EditForm')).toBeVisible();
    // "Checked <date>, on the saved draft." and nothing after it once a fresh result is stored and
    // shown (an unchecked page has no such line, a stale one adds "The page has changed since"),
    // so moving on to the next page cannot cut the check off.
    await expect(page.locator('#Root_SEO_Sections_Checks .seo-checks__meta')).toHaveText(/^\s*Checked .*on the saved draft\.\s*$/, { timeout: 30_000 });
    await expect(page.locator('#Root_SEO_Sections_Checks .seo-checks__recheck')).toBeEnabled({ timeout: 30_000 });
}

/** No hover state, no focus ring: move the mouse to an empty spot and blur the active element. */
async function settle(page: Page): Promise<void> {
    await page.mouse.move(1270, 790);
    await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur());
    await page.waitForTimeout(500);
}

/** A clip from the top of the window to just below an element, the full window width. */
async function downTo(page: Page, selector: string, margin = 16) {
    const box = (await page.locator(selector).first().boundingBox())!;
    return { x: 0, y: 0, width: 1280, height: Math.ceil(box.y + box.height + margin) };
}

test('Checks panel: counts per severity, the findings with how to fix them', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 1100 });
    // Check the other pages first, so the site report has a result for each of them.
    for (const title of ['Home', 'About us', 'Open studio', 'Contact us']) {
        await openSeo(page, title, 'Checks');
    }
    await openSeo(page, 'Workshops', 'Checks');
    await settle(page);
    await page.screenshot({ path: path.join(IMAGES, 'seo-checks.png'), clip: await downTo(page, '#Root_SEO_Sections_Checks .seo-checks') });
});

test('Search and sharing: the search result preview above the fields', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 1100 });
    await openSeo(page, 'Workshops', 'Search');
    await expect(page.locator('.seo-snippet')).toBeVisible();
    await settle(page);
    // The preview, the meta title and description, and the indexing fields below them.
    await page.screenshot({ path: path.join(IMAGES, 'search-preview.png'), clip: await downTo(page, '#Root_SEO_Sections_Search .seo-snippet-field', 260) });
});

test('Structured data: what search engines get from the page', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 1100 });
    await openSeo(page, 'Workshops', 'StructuredData');
    await expect(page.locator('.seo-schema')).toBeVisible();
    await settle(page);
    await page.screenshot({ path: path.join(IMAGES, 'structured-data.png'), clip: await downTo(page, '#Root_SEO_Sections_StructuredData .seo-schema') });
});

test('Site report: the summary, and every page with its counts per severity, status and failing checks', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 1400 });
    await page.goto('/admin/reports');
    await page.locator('a').filter({ hasText: 'SEO status' }).first().click();
    const grid = page.locator('.grid-field').first();
    await expect(grid.locator('tr.ss-gridfield-item')).toHaveCount(5);
    const summary = page.locator('.seo-report-summary');
    await expect(summary).toBeVisible();
    await settle(page);
    // From the summary at the top down to the end of the list, right of the CMS menu: the summary,
    // the filters, and the list with its Print and Export buttons.
    // Before (the summary was not shown, see the CHANGELOG of 0.12.3):
    // The list with its Print and Export buttons, right of the CMS menu. The summary and the
    // filters above it are left out: the shot is about the list.
    // const box = (await grid.boundingBox())!;
    const top = (await summary.boundingBox())!;
    const bottom = (await grid.boundingBox())!;
    const menu = (await page.locator('.cms-menu').boundingBox())!;
    const x = Math.ceil(menu.x + menu.width);
    await page.screenshot({
        path: path.join(IMAGES, 'site-report.png'),
        // clip: { x, y: Math.floor(box.y - 8), width: 1280 - x, height: Math.ceil(box.height + 16) },
        clip: { x, y: Math.floor(top.y - 8), width: 1280 - x, height: Math.ceil(bottom.y + bottom.height - top.y + 16) },
    });
});
