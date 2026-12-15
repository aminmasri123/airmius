module.exports = {
    testDir: '../Browser', testMatch: ['trainer-authorization-live.spec.mjs', 'training-privacy-live.spec.mjs', 'context-switch-live.spec.mjs', 'private-files-history-live.spec.mjs', 'search-context-live.spec.mjs', 'usability-live.spec.mjs', 'private-history-live.spec.mjs', 'club-isolation-live.spec.mjs'],
    workers: 1, reporter: 'list', outputDir: '../../tmp/browser-qa/trainer-approval-results',
    use: { browserName: 'chromium', channel: 'msedge', baseURL: 'http://127.0.0.1:43211',
        locale: 'de-DE', serviceWorkers: 'block', actionTimeout: 12000 },
    projects: [
        { name: 'phone', use: { viewport: {width: 320, height: 640}, hasTouch: true, isMobile: true } },
        { name: 'tablet', use: { viewport: {width: 768, height: 1024}, hasTouch: true } },
        { name: 'desktop', use: { viewport: {width: 1440, height: 900} } },
    ],
    webServer: { command: 'node scripts/browser-qa.mjs serve', cwd: require('node:path').resolve(__dirname, '../..'),
        url: 'http://127.0.0.1:43211/up', reuseExistingServer: false, timeout: 90000, stderr: 'ignore' },
}
