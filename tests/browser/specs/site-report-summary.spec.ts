import { test, expect, type Locator, type Page } from '@playwright/test';

// The site report ("SEO status" in Reports) shows a summary above its filters: pages without
// problems, and the checks failing on most pages as a list under a "Failing on most pages:" line.
// On Silverstripe 6 that line and its list were drawn on top of each other. This spec fills the
// stored results through the CMS (opening a page's SEO tab checks the page and stores the result),
// then measures the summary: visible, and no two of its parts overlap.

/**
 * Titles of the pages at the top of the site tree, without the error pages: those are not checked
 * (they have no checks panel).
 */
async function pageTitles(page: Page): Promise<string[]> {
    await page.goto('/admin/pages');
    const texts = page.locator('.cms-tree li:not([class*="ErrorPage"]) > a .text');
    await expect(texts.first()).toBeVisible();
    return (await texts.allTextContents()).map((t) => t.trim()).filter(Boolean);
}

/**
 * Open a page's SEO checks and wait until a fresh result is stored: "Checked <date>, on the saved
 * draft." with nothing after it (a stale result adds "The page has changed since").
 */
async function checkPage(page: Page, title: string): Promise<void> {
    await page.goto('/admin/pages');
    const link = page.locator('.cms-tree li > a').filter({ has: page.locator('.text', { hasText: new RegExp(`^${title}$`) }) }).first();
    const url = (await link.getAttribute('href'))!;
    await page.goto(`${url}#Root_SEO_Sections_Checks`);
    await expect(page.locator('#Root_SEO_Sections_Checks .seo-checks__meta')).toHaveText(/^\s*Checked .*on the saved draft\.\s*$/, { timeout: 60_000 });
}

/** Two boxes overlap when they share any area (touching edges is not overlapping). */
function overlaps(a: { x: number; y: number; width: number; height: number }, b: { x: number; y: number; width: number; height: number }): boolean {
    return a.x < b.x + b.width && b.x < a.x + a.width && a.y < b.y + b.height && b.y < a.y + a.height;
}

async function box(locator: Locator) {
    const b = await locator.boundingBox();
    expect(b, 'element has a layout box').not.toBeNull();
    return b!;
}

test('the site report summary shows its failing checks under their heading, not on top of it', async ({ page }) => {
    for (const title of await pageTitles(page)) {
        await checkPage(page, title);
    }

    await page.goto('/admin/reports');
    await page.locator('a').filter({ hasText: 'SEO status' }).first().click();

    const summary = page.locator('.seo-report-summary');
    await expect(summary).toBeVisible();
    const heading = summary.getByText('Failing on most pages:', { exact: true });
    await expect(heading).toBeVisible();
    // The failing checks as list items (an ARIA list: a <ul> in the report form is taken by its tabs)
    const items = summary.getByRole('listitem');
    expect(await items.count(), 'at least one failing check is listed').toBeGreaterThan(0);

    // The summary takes up room of its own: it has height, and the list and filters below it do not
    // start inside it.
    const summaryBox = await box(summary);
    expect(summaryBox.height).toBeGreaterThan(0);
    const headingBox = await box(heading);
    const lines = summary.locator(':scope > *');
    const boxes = [];
    for (let i = 0; i < (await lines.count()); i++) {
        boxes.push(await box(lines.nth(i)));
    }
    // Every part of the summary (the counts, the heading, the list) on its own band
    for (let i = 0; i < boxes.length; i++) {
        for (let j = i + 1; j < boxes.length; j++) {
            expect(overlaps(boxes[i], boxes[j]), `summary parts ${i} and ${j} overlap`).toBe(false);
        }
    }
    // Every listed check clear of the heading, and below it
    for (let i = 0; i < (await items.count()); i++) {
        const itemBox = await box(items.nth(i));
        expect(overlaps(headingBox, itemBox), `item ${i} overlaps the heading`).toBe(false);
        expect(itemBox.y).toBeGreaterThanOrEqual(headingBox.y + headingBox.height);
    }
    // The report's form (filters, list) starts below the summary, not on top of it
    const grid = page.locator('.grid-field').first();
    await expect(grid).toBeVisible();
    expect(overlaps(summaryBox, await box(grid)), 'the summary overlaps the list').toBe(false);
});
