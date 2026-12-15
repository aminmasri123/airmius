module.exports = {
    testDir: '../Browser', testMatch: ['commerce-catalog-live.spec.mjs'], workers: 1, reporter: 'list',
    outputDir: '../../tmp/browser-qa-commerce-catalog/results',
    use: { browserName: 'chromium', channel: 'msedge', baseURL: 'http://127.0.0.1:45247',
        locale: 'de-DE', serviceWorkers: 'block', actionTimeout: 7000 },
    projects: [
        { name: 'phone', use: {viewport: {width: 320, height: 640}, hasTouch: true, isMobile: true} },
        { name: 'landscape', use: {viewport: {width: 720, height: 360}, hasTouch: true} },
        { name: 'desktop', use: {viewport: {width: 1440, height: 900}} },
    ],
    webServer: {command: 'node scripts/browser-qa.mjs --commerce-catalog serve', cwd: require('node:path').resolve(__dirname, '../..'),
        url: 'http://127.0.0.1:45247/login', reuseExistingServer: false, timeout: 50000, stderr: 'ignore'}
}
