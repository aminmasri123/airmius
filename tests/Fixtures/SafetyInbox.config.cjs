const { defineConfig } = require('@playwright/test')
const baseURL = 'http://127.0.0.1:44941'
if (process.env.AIRMIUS_QA_SAFETY_INBOX !== '1') throw new Error('Enable AIRMIUS_QA_SAFETY_INBOX=1 first.')

module.exports = defineConfig({
    testDir: '../Browser',
    testMatch: 'SafetyInbox-live.spec.mjs',
    workers: 1,
    timeout: 210000,
    outputDir: '../../tmp/qa41safety/results',
    reporter: 'list',
    use: { baseURL, channel: 'msedge', locale: 'de-DE', serviceWorkers: 'block' },
    projects: [['desktop', 1440], ['tablet', 768], ['mobile', 390]].map(([name, width]) => ({
        name, use: { viewport: { width, height: 900 } },
    })),
    webServer: { command: 'node SafetyInbox.mjs serve', url: baseURL + '/up', reuseExistingServer: false, stderr: 'ignore' },
})
