import { defineConfig } from '@playwright/test'

// This suite can modify synthetic transfer settings. Never reuse a running server.
const baseURL = 'http://127.0.0.1:44907'
export default defineConfig({
    testDir: '.',
    testMatch: '**/shop-logistics-live.spec.mjs',
    outputDir: '../../tmp/browser-qa-shop/results',
    workers: 1,
    reporter: 'list',
    use: {
        browserName: 'chromium', channel: 'msedge', serviceWorkers: 'block',
        baseURL, locale: 'de-DE', shopFixture: 'browser-qa-shop', actionTimeout: 15_000,
    },
    projects: [
        { name: 'desktop', use: { viewport: { width: 1440, height: 900 } } },
        { name: 'tablet', use: { viewport: { width: 768, height: 1024 }, hasTouch: true } },
        { name: 'smartphone', use: { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } },
    ],
    webServer: {
        command: 'node ../../scripts/browser-qa.mjs --shop serve',
        url: baseURL + '/up', reuseExistingServer: false, timeout: 45_000,
    },
})
