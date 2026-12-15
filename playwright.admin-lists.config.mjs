import { defineConfig } from '@playwright/test'

const invoices = process.env.AIRMIUS_QA_INVOICE_WINDOW === '1'
const mailLists = process.env.AIRMIUS_QA_MAIL_LISTS === '1'
const roleLists = process.env.AIRMIUS_QA_ROLE_LISTS === '1'
const supportLists = process.env.AIRMIUS_QA_SUPPORT_LISTS === '1'
if ([mailLists, invoices, roleLists, supportLists].filter(Boolean).length !== 1) throw new Error('Choose exactly one isolated admin list suite.')
const suite = invoices ? 'invoices' : roleLists ? 'role-lists' : supportLists ? 'support-lists' : 'mail-lists'
const baseURL = invoices ? 'http://127.0.0.1:44938' : roleLists ? 'http://127.0.0.1:45184' : supportLists ? 'http://127.0.0.1:45185' : 'http://127.0.0.1:45183'

export default defineConfig({
    testDir: './tests/Browser',
    testMatch: invoices ? 'admin-invoice-window-live.spec.mjs' : suite + '-live.spec.mjs',
    outputDir: './tmp/browser-qa-' + suite + '/results',
    workers: 1,
    reporter: 'list',
    use: {
        baseURL, browserName: 'chromium', serviceWorkers: 'block', locale: 'de-DE',
        channel: process.platform === 'win32' ? 'msedge' : undefined,
    },
    projects: [
        { name: 'desktop', use: { viewport: { width: 1440, height: 900 } } },
        { name: 'tablet', use: { viewport: { width: 768, height: 1024 }, hasTouch: true } },
        { name: 'smartphone', use: { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true } },
    ],
    webServer: {
        command: 'node scripts/browser-qa.mjs --' + suite + ' serve',
        url: baseURL + '/up',
        reuseExistingServer: false,
        stderr: 'ignore',
    },
})
