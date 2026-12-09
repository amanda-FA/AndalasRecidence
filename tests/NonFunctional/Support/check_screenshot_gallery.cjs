// Validate the local evidence viewer. This does not add application test cases.
const { chromium, expect } = require('../KNF07_BrowserCompatibility/node_modules/@playwright/test');
const fs = require('node:fs');
const path = require('node:path');
const { pathToFileURL } = require('node:url');

(async () => {
  const root = path.resolve(__dirname, '../../..');
  const output = path.join(root, 'docs/testing/non-functional-security-performance');
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(pathToFileURL(path.join(output, 'Galeri_Screenshot.html')).href);
    await expect(page.locator('article.card')).toHaveCount(68);
    await expect(page.locator('#count')).toHaveText('68 screenshot ditampilkan');
    await page.locator('[data-filter=FIREFOX]').click();
    await expect(page.locator('article.card:visible')).toHaveCount(17);
    await page.locator('#search').fill('KNF07-FIREFOX-008');
    await expect(page.locator('article.card:visible')).toHaveCount(2);
    await page.locator('article.card:visible .picture').first().click();
    await expect(page.locator('#viewer')).toBeVisible();
    await expect.poll(() => page.locator('#large').evaluate(image => image.complete && image.naturalWidth === 1440)).toBeTruthy();
    await expect(page.locator('#original')).toHaveAttribute('href', /KNF07-FIREFOX-008.*\.png$/);
    await page.locator('#close').click();
    await expect(page.locator('#viewer')).not.toBeVisible();
    await page.locator('#search').clear();
    await page.locator('[data-filter=all]').click();
    await expect(page.locator('article.card:visible')).toHaveCount(68);
    await page.screenshot({ path: path.join(root, 'tests/NonFunctional/.local/screenshot-gallery-preview.png') });
    expect(errors).toEqual([]);
    fs.writeFileSync(path.join(output, 'screenshot_gallery_validation.json'), JSON.stringify({
      browser: 'Chrome', version: browser.version(), screenshots: 68,
      firefox_filter: 17, case_search: 2, original_png_loaded: true, viewer_open_close: true, javascript_errors: errors,
    }, null, 2));
    console.log('Galeri: 68 gambar, filter 17 Firefox, pencarian, pembesaran dan PNG asli terverifikasi.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
