import { execFile } from 'node:child_process'
import { readFile, realpath } from 'node:fs/promises'
import { DatabaseSync } from 'node:sqlite'
import { fileURLToPath } from 'node:url'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })

test('T02-04 language, system appearance and invoice formats', async ({ page, request, baseURL }, info) => {
    test.setTimeout(150000)
    const isolated = baseURL === 'http://127.0.0.1:44917' && info.project.use.familyFixture === 'qa15-family'
    if (!isolated) expect(baseURL).toBe('http://127.0.0.1:43211')
    const health = await request.get('/up', { maxRedirects: 0 })
    expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
    const state = new URL(isolated ? '../../tmp/qa15-family/' : '../../tmp/browser-qa/', import.meta.url)
    const file = fileURLToPath(new URL('airmius.sqlite', state))
    expect(await realpath(file)).toBe(file)
    const { stdout } = await promisify(execFile)(process.execPath, [
        isolated ? 'tmp/qa15-family/isolated.mjs' : 'scripts/browser-qa.mjs', 'seed-search',
    ])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_WORKSPACE='))
    const data = JSON.parse(line.slice(line.indexOf('=') + 1))
    const { password } = JSON.parse(await readFile(new URL('credentials.json', state), 'utf8'))
    const db = new DatabaseSync(file)
    try {
        expect(db.prepare('UPDATE invoices SET amount=1234.56 WHERE number=? AND club_id=?').run(data.search.invoice, data.clubs.A.id).changes).toBe(1)
    } finally { db.close() }

    const html = page.locator('html')
    const main = page.getByRole('main')
    const design = '/settings?tab=design'
    const language = '/settings?tab=language'
    await page.context().route('**/*', route => new URL(route.request().url()).origin === baseURL ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.emulateMedia({ colorScheme: 'light' })
    await page.goto('/login?redirect=' + encodeURIComponent(language))
    await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(data.login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(new URL(language, baseURL).href, { timeout: 20000 })

    const changeLanguage = async (before, after, label) => {
        await button(main, before.toUpperCase()).click()
        await button(page, label).click()
        await expect(html).toHaveAttribute('lang', after)
        await expect(html).toHaveAttribute('dir', after === 'ar' ? 'rtl' : 'ltr')
    }
    const option = label => main.locator('button[aria-pressed]').filter({ has: page.getByText(label, { exact: true }) })
    const mode = async (choice, resolved, label) => {
        await page.mouse.move(0, 0)
        await expect(html).toHaveAttribute('data-theme', choice)
        await expect(html).toHaveClass(new RegExp('\\btheme-' + resolved + '\\b'))
        await expect(option(label)).toHaveCSS('background-color', resolved === 'dark'
            ? 'rgb(12, 16, 22)' : 'rgb(247, 251, 255)')
        await expect(option(label)).toHaveAttribute('aria-pressed', 'true')
        await expect(option(label)).toBeEnabled()
        expect(await page.evaluate(() => localStorage.getItem('theme'))).toBe(choice)
        expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    }
    const select = async (choice, resolved, label) => {
        const saved = page.waitForResponse(r => r.request().method() === 'PUT' && new URL(r.url()).pathname === '/settings')
        await option(label).click()
        const response = await saved
        expect(response.status()).toBeLessThan(400)
        expect(response.request().postDataJSON()).toEqual({ theme: choice })
        await mode(choice, resolved, label)
    }
    const contrast = async label => {
        const values = await option(label).evaluate(async el => {
            await Promise.all(el.getAnimations({ subtree: true }).map(animation => animation.finished))
            const ctx = document.createElement('canvas').getContext('2d')
            const luminance = color => {
                ctx.clearRect(0, 0, 1, 1)
                ctx.fillStyle = color
                ctx.fillRect(0, 0, 1, 1)
                const [r, g, b, a] = [...ctx.getImageData(0, 0, 1, 1).data].map(v => v / 255)
                if (a !== 1) throw new Error('Expected opaque theme color, got ' + color)
                const linear = v => v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)
                return 0.2126 * linear(r) + 0.7152 * linear(g) + 0.0722 * linear(b)
            }
            const background = luminance(getComputedStyle(el).backgroundColor)
            return [...el.querySelectorAll(':scope > span')].filter(n => n.innerText.trim()).map(n => {
                const text = luminance(getComputedStyle(n).color)
                return (Math.max(background, text) + 0.05) / (Math.min(background, text) + 0.05)
            })
        })
        expect(values).toHaveLength(3)
        info.annotations.push({ type: 'contrast', description: label + ' ' + values.map(value => value.toFixed(2)).join(' / ') })
        expect(Math.min(...values), JSON.stringify(values)).toBeGreaterThanOrEqual(4.5)
    }

    await changeLanguage('de', 'en', 'English')
    await page.goto(design)
    await mode('air', 'air', 'Air')
    await select('dark', 'dark', 'Dark')
    await contrast('Dark')
    await select('system', 'air', 'System')
    await contrast('System')
    await page.emulateMedia({ colorScheme: 'dark' })
    await mode('system', 'dark', 'System')
    await contrast('System')
    await page.reload()
    await mode('system', 'dark', 'System')
    await page.emulateMedia({ colorScheme: 'light' })
    await mode('system', 'air', 'System')
    await select('air', 'air', 'Air')
    await page.emulateMedia({ colorScheme: 'dark' })
    await mode('air', 'air', 'Air')
    await contrast('Air')
    await select('system', 'dark', 'System')

    for (const [before, locale, languageName, system] of [
        [null, 'en-US', 'English', 'System'],
        ['en', 'fr-FR', 'Français', 'Système'],
        ['fr', 'ar-SA', 'العربية', 'النظام'],
        ['ar', 'de-DE', 'Deutsch', 'System'],
    ]) {
        const code = locale.slice(0, 2)
        if (before) {
            await page.goto(language)
            await changeLanguage(before, code, languageName)
            await page.goto(design)
        }
        await mode('system', 'dark', system)
        await contrast(system)
        await page.goto('/settings?tab=billing')
        const invoice = main.getByRole('row').filter({ hasText: data.search.invoice })
        const amount = new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).format(1234.56)
        await expect(invoice).toContainText(amount)
        await expect(html).toHaveAttribute('lang', code)
        await expect(html).toHaveClass(/\btheme-dark\b/)
    }
    // The guest landing page must retain the resolved colors even when the
    // saved browser preference is the abstract "system" choice.
    await page.context().clearCookies()
    await page.goto('/')
    await expect(html).toHaveAttribute('data-theme', 'system')
    await expect(html).toHaveClass(/\btheme-dark\b/)
    await page.emulateMedia({ colorScheme: 'light' })
    await expect(html).toHaveClass(/\btheme-air\b/)
})
