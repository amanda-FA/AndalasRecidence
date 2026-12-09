const { defineConfig } = require('@playwright/test');
const path = require('node:path');
const output = path.resolve(__dirname, '../../../docs/testing/non-functional-security-performance/KNF07_BrowserCompatibility');
module.exports = defineConfig({
  testDir: __dirname, testMatch: 'compatibility.spec.cjs', fullyParallel: false, workers: 2, retries: 0,
  timeout: 45000, expect: { timeout: 10000 }, outputDir: path.join(output, 'evidence/artifacts'),
  reporter: [['list'], ['./reporter.cjs'], ['json', { outputFile: path.join(output, 'logs/playwright-results.json') }]],
  use: { baseURL: 'http://127.0.0.1:8766', viewport: { width: 1440, height: 1000 }, headless: true,
    trace: 'retain-on-failure', screenshot: 'only-on-failure', acceptDownloads: true },
  projects: [
    { name: 'chrome', use: { browserName: 'chromium', channel: 'chrome' } },
    { name: 'firefox', use: { browserName: 'firefox' } },
    { name: 'edge', use: { browserName: 'chromium', channel: 'msedge' } },
    { name: 'webkit', use: { browserName: 'webkit' } },
  ],
});
