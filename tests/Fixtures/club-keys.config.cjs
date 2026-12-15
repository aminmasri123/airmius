module.exports = {
    testDir: '../Browser',testMatch:['club-keys-live.spec.mjs','club-lifecycle-live.spec.mjs','admin-market-reports-live.spec.mjs'],
    grep:/T02-12 |T17-01 |T33-21 /, workers: 1, reporter: 'list',
    outputDir: '../../tmp/browser-qa-club-keys/results',
    use: { browserName:'chromium', channel:'msedge', baseURL:'http://127.0.0.1:45243',
        adminReportsFixture:'browser-qa-club-keys', lifecycleFixture:'browser-qa-club-keys',
        locale:'de-DE', serviceWorkers:'block', actionTimeout:6000 },
    projects: [
        { name:'phone', use:{viewport:{width:320,height:640},hasTouch:true,isMobile:true} },
        { name:'tablet', use:{viewport:{width:768,height:1024},hasTouch:true} },
        { name:'desktop', use:{viewport:{width:1440,height:900}} }
    ],
    webServer:{command:'node scripts/browser-qa.mjs --club-keys serve', cwd:require('node:path').resolve(__dirname, '../..'),
        url:'http://127.0.0.1:45243/login', reuseExistingServer:false, timeout:30000, stderr:'ignore'}
}
