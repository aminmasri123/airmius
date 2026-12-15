module.exports = {
    testDir: '../Browser',testMatch:'social-login-live.spec.mjs', workers: 1, reporter: 'list',
    outputDir: '../../tmp/browser-qa-social/results',
    use: { browserName:'chromium', channel:'msedge', baseURL:'http://127.0.0.1:45193',
        locale:'de-DE', serviceWorkers:'block', actionTimeout:6000 },
    projects: [
        { name:'phone', use:{viewport:{width:320,height:640},hasTouch:true,isMobile:true} },
        { name:'tablet', use:{viewport:{width:768,height:1024},hasTouch:true} },
        { name:'desktop', use:{viewport:{width:1440,height:900}} }
    ],
    webServer:{command:'node scripts/browser-qa.mjs --social serve', cwd:require('node:path').resolve(__dirname, '../..'),
        url:'http://127.0.0.1:45193/login', reuseExistingServer:false, timeout:30000, stderr:'ignore'}
}
