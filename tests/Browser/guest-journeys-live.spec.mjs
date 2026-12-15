import { execFile } from 'node:child_process'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const test = base.extend({
    guestJourneyFixture: ['browser-qa', { option: true }],
    guest: async ({ page, context, baseURL, request, guestJourneyFixture }, use) => {
        test.setTimeout(180000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        await context.route('**/*', route =>
            new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
        await context.routeWebSocket('**/*', socket => socket.close())
        const script = guestJourneyFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + guestJourneyFixture + '/isolated.mjs'
        const seed = async (mode, prefix) => {
            const { stdout } = await promisify(execFile)(process.execPath, [script, mode])
            return JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
        }
        const failures = []
        page.on('pageerror', e => failures.push(e.message))
        await visit(page, '/?locale=de')
        await button(page, 'Nur notwendige').click()
        await use({ page, seed })
        expect(failures).toEqual([])
    },
})

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
async function fits(page) {
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - innerWidth),
        { message: page.url() }).toBeLessThanOrEqual(1)
}
async function capture(page, title) {
    await fits(page)
    await page.screenshot({ path: test.info().outputPath(title + '.png'), animations: 'disabled' })
}
async function visit(page, path) {
    const response = await page.goto(path)
    expect(response.status(), path).toBe(200)
    await expect(page.locator('h1').first()).toBeVisible()
    await fits(page)
    return response
}
async function primaryNav(page) {
    const mobile = page.locator('#nav [aria-controls="guest-mobile-menu"]')
    if (!await mobile.isVisible()) return page.locator('#nav')
    await mobile.click()
    await expect(page.locator('#guest-mobile-menu')).toBeVisible()
    return page.locator('#guest-mobile-menu')
}
async function quickLink(page, path) {
    const nav = page.locator('div[role="navigation"]')
    await expect(nav).toBeVisible()
    await expect.poll(() => nav.evaluate(el => {
        const bounds = el.getBoundingClientRect()
        return [...el.querySelectorAll('a,button')].filter(link => {
            const box = link.getBoundingClientRect()
            return box.width && (box.left < bounds.left - 1 || box.right > bounds.right + 1
                || box.bottom > bounds.bottom + 1 || box.top < bounds.top - 1)
        }).map(link => link.innerText)
    })).toEqual([])
    const link = nav.locator('a[href*="' + path + '"]:visible').first()
    if (await link.isVisible()) await link.click()
    else {
        await nav.locator('button[aria-haspopup="dialog"]').click()
        await page.locator('dialog nav a[href*="' + path + '"]').click()
    }
    await expect(page).toHaveURL(url => url.pathname === path)
    await fits(page)
}

test('T36-08 Gastmenü, Abschnittsziele und Kontakt mit Fehlerkorrektur', async ({ guest }) => {
    const { page } = guest
    await button(await primaryNav(page), 'Über uns').click()
    await expect(page.locator('#ueber h2')).toBeInViewport()
    await button(await primaryNav(page), 'Kontakt').click()
    await expect(page.locator('#kontakt h2')).toBeInViewport()
    await quickLink(page, '/jobs')
    await button(page.locator('footer'), 'Über uns').click()
    await expect(page.locator('#ueber h2')).toBeInViewport()
    await button(page.locator('footer'), 'Kontakt').click()
    await expect(page.locator('#kontakt h2')).toBeInViewport()
    const form = page.locator('#kontakt form')
    const submit = form.locator('button[type="submit"]')
    for (const [field, length] of [['name', '100'], ['email', '150'], ['msg', '2000']]) {
        await expect(form.locator('#cf-' + field)).toHaveAttribute('maxlength', length)
    }
    const requests = []
    page.on('request', r => {
        if (r.method() === 'POST' && new URL(r.url()).pathname === '/standort/anlegen') requests.push(r)
    })
    await form.locator('#cf-name').fill('   ')
    await submit.click()
    await expect(form.locator('[aria-invalid="true"]')).toHaveCount(3)
    await expect(form.locator('#cf-name')).toBeFocused()
    await form.locator('#cf-name').fill('QA Guest')
    await form.locator('#cf-email').fill('qa')
    await form.locator('#cf-msg').fill('1234567')
    await submit.click()
    await expect(form.locator('#cf-email')).toBeFocused()
    await expect(form.getByRole('alert')).toHaveCount(2)
    await expect(form.locator('#cf-email')).toHaveAccessibleDescription(/gültige E-Mail-Adresse ein/)
    await expect(form.locator('#cf-msg')).toHaveAccessibleDescription(/ausführlicher/)
    for (const selector of ['#kontakt-form-title', '#cf-name', '#cf-email', '#cf-msg']) {
        await expect(page.locator(selector)).toHaveCSS('color', await page.locator('#kontakt h2').evaluate(el => getComputedStyle(el).color))
    }
    await capture(page, 'contact-validation')
    expect(requests).toHaveLength(0)
    await form.locator('#cf-email').fill('qa-visitor@airmius.test')
    await form.locator('#cf-msg').fill('12345678')
    await submit.click()
    await expect(form.getByRole('status')).toBeVisible()
    await expect(form.locator('#cf-msg')).toHaveValue('')
    expect(requests).toHaveLength(1)
    await capture(page, 'contact-accepted')
    await form.locator('#cf-name').fill('QA Guest')
    await expect(form.getByRole('status')).toBeHidden()
    await form.locator('#cf-msg').fill('X'.repeat(2001))
    await expect(form.locator('#cf-msg')).toHaveValue('X'.repeat(2000))
})

test('T36-08 Öffentliche Stellen filtern, Interesse senden und interne Stellen abweisen', async ({ guest }) => {
    const { page, seed } = guest
    const { id, job, members, draft } = await seed('seed-guest-journeys', 'BROWSER_QA_GUEST_JOURNEYS=')
    const assertPublic = payload => {
        expect(payload).toContain('QA Coach ' + id)
        for (const hidden of ['QA Intern ', 'QA Entwurf ', 'Internweg ', 'qa-internal-', 'qa-owner-']) {
            expect(payload).not.toContain(hidden + id)
        }
    }
    await quickLink(page, '/jobs')
    const address = page.locator('#jobs-filter-address')
    const filter = page.locator('form').filter({ has: address })
    await filter.locator('#jobs-filter-role').selectOption('volunteer')
    await address.fill('Laufstadt' + id)
    const results = page.waitForResponse(r => r.url().includes('address=Laufstadt' + id))
    await filter.locator('button[type="submit"]').click()
    const response = await results
    expect(response.status()).toBe(200)
    expect(response.headers()['cache-control']).toContain('no-store')
    assertPublic(await response.text())
    const title = 'QA Coach ' + id
    const card = page.locator('article').filter({ hasText: title })
    await expect(card).toBeVisible()
    await expect(page.locator('article')).toHaveCount(1)
    await fits(page)
    const requests = []
    page.on('request', r => {
        if (r.method() === 'POST' && r.url().endsWith('/jobs/' + job + '/interest')) requests.push(r)
    })
    const initial = page.viewportSize()
    const narrow = initial.width < 420
    if (narrow) await page.setViewportSize({ width: 320, height: 568 })
    await card.locator('button').click()
    const form = page.locator('form').filter({ has: page.locator('#jobs-interest-name') })
    await form.locator('#jobs-interest-name').fill('QA Abbruch')
    await form.locator('#jobs-interest-message').fill('QA Àäöü 🏃')
    await expect(form.locator('button[type="submit"]')).toBeDisabled()
    await form.locator('input[type="checkbox"]').check()
    await capture(page, 'job-before-close')
    await form.locator('button[type="button"]').click()
    await expect(form).toBeHidden()
    expect(requests).toHaveLength(0)
    if (narrow) await page.setViewportSize({ width: 844, height: 390 })
    await card.locator('button').click()
    await expect(form.locator('#jobs-interest-name')).toHaveValue('')
    await expect(form.locator('#jobs-interest-message')).toHaveValue('')
    await expect(form.locator('input[type="checkbox"]')).not.toBeChecked()
    if (narrow) {
        await form.locator('#jobs-interest-message').fill('QA Querformat')
        await capture(page, 'job-landscape')
        await page.keyboard.press('Escape')
        await expect(form).toBeHidden()
        await page.setViewportSize(initial)
        await card.locator('button').click()
        await expect(form.locator('#jobs-interest-message')).toHaveValue('')
    }
    await form.locator('#jobs-interest-name').fill('QA Guest')
    await form.locator('#jobs-interest-email').fill('qa-candidate-' + id + '@airmius.test')
    await form.locator('#jobs-interest-message').fill('QA Bewerbung ' + id)
    await expect(form.locator('input[type="checkbox"]')).toHaveCount(1)
    await expect(form.locator('input[type="checkbox"]')).not.toBeChecked()
    await form.locator('input[type="checkbox"]').check()
    await capture(page, 'job-application')
    const applied = page.waitForResponse(r => r.url().endsWith('/jobs/' + job + '/interest'))
    await form.locator('button[type="submit"]').click()
    expect((await applied).status()).toBe(302)
    expect(requests).toHaveLength(1)
    await expect(page.getByRole('status').filter({ hasText: title })).toBeVisible()
    await capture(page, 'job-received')
    const api = '/api/v1/public/recruiting/jobs'
    const list = await page.request.get(api + '?address=Laufstadt' + id)
    expect(list.status()).toBe(200)
    assertPublic(await list.text())
    expect((await list.json()).data).toMatchObject([{ id: job, application_id: null, application_status: null }])
    expect(await list.text()).not.toContain('qa-candidate-' + id)
    for (const forbidden of [members, draft]) {
        const denied = await page.request.post(api + '/' + forbidden + '/interest', {
            data: { name: 'QA Guest', email: 'qa-denied@airmius.test', accepted_privacy: true },
            headers: { Accept: 'application/json' },
        })
        expect(denied.status()).toBe(404)
    }
})

async function language(page, lang, label) {
    await page.locator('button[aria-expanded][aria-busy]:visible').first().click()
    await button(page, label).click()
    await expect(page.locator('html')).toHaveAttribute('lang', lang)
    await expect(page.locator('html')).toHaveAttribute('dir', lang === 'ar' ? 'rtl' : 'ltr')
}
async function footerLink(page, path) {
    await page.locator('footer a[href*="' + path + '"]').first().click()
    await expect(page).toHaveURL(url => url.pathname === path)
    await expect(page.locator('h1').first()).toBeVisible()
    await fits(page)
}

test('T36-08 Blog, Verzeichnisse, Lernangebote und Marktplatz über die Navigation', async ({ guest }) => {
    const { page, seed } = guest
    const { id, club, email } = await seed('seed-public', 'BROWSER_QA_PUBLIC=')
    await (await primaryNav(page)).locator('a[href*="/blog"]').first().click()
    await expect(page).toHaveURL(url => url.pathname === '/blog')
    await page.locator('main select').first().selectOption('sportwissen-' + id)
    await page.locator('main a[href*="/blog/de-' + id + '"]').first().click()
    await expect(page.locator('h1')).toHaveText('Training ' + id)
    await page.locator('main a[hreflang="en"]').click()
    await expect(page.locator('h1')).toHaveText('Practice ' + id)
    await expect.poll(() => page.getByAltText('Practice ' + id, { exact: true }).evaluate(img => img.naturalWidth)).toBeGreaterThan(0)
    await capture(page, 'blog-en')
    await page.locator('.blog-content a').click()
    await expect(page).toHaveURL(url => url.pathname === '/vereine/' + club)
    await expect(page.locator('h1').first()).toHaveText('QA Sport ' + id)
    await footerLink(page, '/sponsoren')
    await page.locator('main input').first().fill(id)
    await expect(page.locator('main')).toContainText('Partner QA Sport ' + id)
    await footerLink(page, '/sportstaedte')
    await page.locator('main a[href*="/sport-in/de/stadt' + id + '"]').first().click()
    await expect(page).toHaveURL(url => url.pathname === '/sport-in/de/stadt' + id)
    for (const path of ['/vereine', '/veranstaltungen', '/sportarten', '/e-learning', '/gamification', '/top-inhalte', '/werbeagentur-fuer-vereine', '/marketplace']) {
        await quickLink(page, path)
        await expect(page.locator('h1:visible').first()).toBeVisible()
        const text = await page.locator('main').innerText()
        for (const secret of [email, 'Privatweg ' + id, 'Privattermin ' + id, 'Interne Notiz ' + id, 'Intern ' + id]) {
            expect(text).not.toContain(secret)
        }
    }
    await capture(page, 'marketplace')
})

test('T36-08 Sprachwahl und Preisdetails bis zur Anmeldung ohne Zahlung', async ({ guest }) => {
    const { page, seed } = guest
    await seed('seed-guest-journeys', 'BROWSER_QA_GUEST_JOURNEYS=')
    await language(page, 'en', 'English')
    await quickLink(page, '/jobs')
    await expect(page.locator('html')).toHaveAttribute('lang', 'en')
    await language(page, 'fr', 'Français')
    await quickLink(page, '/abos')
    await expect(page.locator('html')).toHaveAttribute('lang', 'fr')
    const card = page.locator('.plan-card').filter({ hasText: 'QA Gasttarif' })
    await expect(card).toBeVisible()
    await expect(card.locator('.plan-price')).toContainText('9,50')
    await card.locator('.pricing-detail-action').click()
    await expect(page.locator('#pricing-details')).toBeVisible()
    await expect(page.locator('#pricing-details')).toContainText('QA Gasttarif')
    await capture(page, 'price-details-fr')
    await page.locator('#pricing-plans-tab').click()
    await card.locator('button.pricing-primary-action').click()
    await expect(page).toHaveURL(url => url.pathname === '/login')
    const redirect = new URL(new URL(page.url()).searchParams.get('redirect'), page.url())
    expect(redirect.origin).toBe(new URL(page.url()).origin)
    expect(redirect.pathname).toBe('/abos')
    await expect(page.locator('#email')).toBeVisible()
    await fits(page)
})

test('T36-08 Elf Informationsseiten, Löschhilfen und Sprache über den Footer', async ({ guest }) => {
    const { page } = guest
    await language(page, 'ar', 'العربية')
    await footerLink(page, '/impressum')
    for (const path of ['/impressum', '/datenschutz', '/konto-loeschen', '/verein-loeschen', '/daten-loeschen',
        '/agb', '/community-richtlinien', '/jugendschutz', '/cookies', '/widerruf', '/kontakt-und-melden']) {
        if (path !== '/impressum') await page.locator('aside a[href*="' + path + '"]').click()
        await expect(page).toHaveURL(url => url.pathname === path && url.searchParams.get('locale') === 'ar')
        await expect(page.locator('main')).toHaveAttribute('lang', 'ar')
        await expect(page.locator('html')).toHaveAttribute('dir', 'rtl')
        await expect(page.locator('article section h2').first()).toBeVisible()
        await fits(page)
        if (['/konto-loeschen', '/verein-loeschen'].includes(path)) {
            await page.locator('article a[href="#section-1"]').click()
            await expect(page.locator('#section-1 h2')).toBeInViewport()
            await capture(page, path.substring(1) + '-ar')
        }
    }
    await language(page, 'fr', 'Français')
    await page.locator('aside a[href*="/datenschutz"]').click()
    await expect(page.locator('main')).toHaveAttribute('lang', 'fr')
    await expect(page.locator('html')).toHaveAttribute('dir', 'ltr')
    await fits(page)
})
