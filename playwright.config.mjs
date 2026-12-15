import { defineConfig } from '@playwright/test'

const capacity = process.env.AIRMIUS_BROWSER_QA_CAPACITY === '1'
const baseURL = 'http://127.0.0.1:43211'
process.env.PLAYWRIGHT_BROWSERS_PATH ??= '0'

export default defineConfig({
    testDir: './tests/Browser',
    outputDir: './tmp/browser-qa/playwright-results',
    reporter: [['list'], ['html', { outputFolder: './tmp/browser-qa/playwright-report', open: 'never' }]],
    timeout: 60_000,
    workers: 1,
    use: {
        baseURL,
        ...(capacity ? { capacityFixture: 'browser-qa' } : {}),
        browserName: 'chromium',
        locale: 'de-DE',
        serviceWorkers: 'block',
    },
    projects: [
        { name: 'desktop', use: { viewport: { width: 1440, height: 900 } } },
        { name: 'tablet', use: { viewport: { width: 768, height: 1024 }, hasTouch: true } },
        { name: 'smartphone', use: { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } },
    ],
    webServer: {
        command: 'node scripts/browser-qa.mjs serve',
        url: baseURL + '/up',
        reuseExistingServer: !capacity && !process.env.CI,
        timeout: 180_000,
    },
})
