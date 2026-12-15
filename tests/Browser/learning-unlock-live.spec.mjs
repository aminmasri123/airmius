import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { join, resolve } from 'node:path'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
async function capture(page, locator, title) {
    await locator.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: test.info().outputPath(title + '.png'), animations: 'disabled' })
}

async function send(page, method, path, data, status = 200) {
    const response = await page.evaluate(async ({ method, path, data }) => {
        const res = await window.axios({ method, url: path, data, validateStatus: () => true })
        return { status: res.status, data: res.data, errors: res.data?.errors }
    }, { method, path, data })
    expect(response.status, method + ' ' + path + ' ' + JSON.stringify(response.errors)).toBe(status)
    return response.data
}
const api = async (page, method, path, data, status) => (await send(page, method, '/api/v1' + path, data, status))?.data
async function fillSecret(page, selector, secret) {
    await page.locator(selector).evaluate((element, value) => {
        element.value = value
        element.dispatchEvent(new Event('input', { bubbles: true }))
    }, secret)
}

const test = base.extend({
    learningFixture: ['browser-qa', { option: true }],
    sessions: async ({ browser, request, baseURL, learningFixture }, use, testInfo) => {
        test.setTimeout(300000)
        const origin = new URL(baseURL).origin
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + learningFixture + '/credentials.json', import.meta.url), 'utf8'))
        const script = learningFixture === 'browser-qa' ? 'scripts/browser-qa.mjs' : 'tmp/' + learningFixture + '/isolated.mjs'
        const { stdout } = await promisify(execFile)(process.execPath, [script, 'seed-learning-unlock'])
        const prefix = 'BROWSER_QA_LEARNING_UNLOCK='
        const fixture = JSON.parse(stdout.split(/\r?\n/).find(s => s.startsWith(prefix)).slice(prefix.length))
        const contexts = []
        const login = async role => {
            const context = await browser.newContext({
                baseURL, ...testInfo.project.use, serviceWorkers: 'block', locale: 'de-DE', timezoneId: 'UTC',
            })
            contexts.push(context)
            await context.route('**/*', route =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
            await context.routeWebSocket('**/*', socket => socket.close())
            const page = await context.newPage()
            page.setDefaultTimeout(12000)
            await page.goto('/login?redirect=%2Fe-learning', { waitUntil: 'domcontentloaded' })
            await button(page, 'Nur notwendige').click()
            await page.locator('#email').fill(fixture[role])
            await fillSecret(page, '#password', password)
            await button(page.locator('form'), 'Anmelden').click()
            await expect(page).toHaveURL(/\/e-learning(?:[/?]|$)/, { timeout: 20000 })
            return page
        }
        try {
            await use({ login, ...fixture, state: resolve("tmp", learningFixture) })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    },
})

async function flutter(baseURL, sessions, phase) {
    const cache = join(process.env.FLUTTER_ROOT, 'bin', 'cache')
    const dart = join(cache, 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart')
    const args = [join(cache, 'flutter_tools.snapshot'), 'test', '--no-pub', '--concurrency=1', '--reporter', 'expanded',
        'test_qa/learning_unlock_bridge_test.dart']
    const result = await promisify(execFile)(dart, args, {
        cwd: resolve('mobile/airmius_mobile'), windowsHide: true, timeout: 110000,
        env: {
            ...process.env, FLUTTER_SUPPRESS_ANALYTICS: 'true', APPDATA: sessions.state,
            QA_BRIDGE_URL: baseURL, QA_BRIDGE_DIR: sessions.state, QA_BRIDGE_ID: String(sessions.id),
            QA_LEARNING_SUFFIX: sessions.suffix, QA_LEARNING_PHASE: phase,
            QA_LEARNING_AVAILABLE: sessions.available,
        },
    }).catch(error => {
        throw new Error('Flutter ' + phase + ' failed: ' + (error.stdout || error.stderr || 'start failed').slice(0, 2600))
    })
    expect(result.stdout).toContain('All tests passed!')
}

test('T14-04 unlock the next lesson only for the earlier enrollment across clients', async ({ sessions, baseURL }) => {
    const { id, login, suffix, title, available } = sessions
    const withApp = process.env.AIRMIUS_QA_FLUTTER_BRIDGE === '1'
    const path = '/learning/courses/' + id
    const url = '/e-learning/courses/' + id + '?locale=de'
    const early = await login('early')
    const late = await login('late')
    const read = page => api(page, 'get', path)
    const room = page => page.locator('#learning-room')
    const lesson = (page, name) => page.locator('#course-plan').getByRole('button', { name })
    const plan = async page => {
        const toggle = page.locator('[aria-controls="course-plan"]')
        if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    }
    const completed = page => button(room(page), 'Lektion abgeschlossen')
    const intro = async page => {
        await page.goto(url)
        await plan(page)
        await lesson(page, /QA Grundlagen/).click()
        await expect(room(page)).toContainText('Inhalt Grundlagen ' + suffix)
        await button(room(page), 'Lektion abschließen').click()
        await expect(completed(page)).toBeDisabled()
        await page.reload()
        await plan(page)
        await expect(lesson(page, /QA Grundlagen/)).toContainText('Erledigt')
    }
    const locked = async page => {
        const state = await read(page)
        expect(state.enrollment.progress_percent).toBe(50)
        const next = state.sections[0].lessons[1]
        expect(next).toMatchObject({ locked: true, completed: false, content: null })
        await expect(lesson(page, /QA Aufbau/)).toBeDisabled()
        const time = lesson(page, /QA Aufbau/).locator('time')
        await expect(time).toHaveAttribute('datetime', next.available_at)
        const stamp = new Intl.DateTimeFormat('de-DE', {
            day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'UTC',
        }).format(new Date(next.available_at))
        await expect(time).toHaveText('Ab ' + stamp)
        if (page === early) await capture(early, time, 'locked')
        const complete = path + '/lessons/' + next.id + '/complete'
        await send(page, 'put', complete, {}, 403)
        await api(page, 'put', complete, {}, 403)
        return next
    }

    await intro(early)
    const next = await locked(early)
    expect(next.available_at).toBe(available)
    await intro(late)
    const later = await locked(late)
    const deadline = Date.parse(available)
    expect(Date.parse(later.available_at)).toBeGreaterThan(deadline)
    expect(Date.now()).toBeLessThan(deadline)
    if (withApp) await flutter(baseURL, sessions, 'locked')

    // Wait for the real server deadline. No enrollment or lesson is changed after seeding.
    const remaining = deadline - Date.now()
    if (remaining > 0) await new Promise(resolve => setTimeout(resolve, remaining))
    await expect.poll(async () => (await read(early)).sections[0].lessons[1].locked).toBe(false)
    await early.reload()
    await plan(early)
    await expect(lesson(early, /QA Aufbau/)).toBeEnabled()
    await lesson(early, /QA Aufbau/).click()
    await expect(room(early)).toContainText('Inhalt Aufbau ' + suffix)
    await expect(button(room(early), 'Lektion abschließen')).toBeEnabled()
    await capture(early, room(early), 'unlocked')
    if (withApp) {
        await flutter(baseURL, sessions, 'complete')
    } else {
        await button(room(early), 'Lektion abschließen').click()
        await expect(completed(early)).toBeDisabled()
    }
    await early.reload()
    await plan(early)
    await expect(lesson(early, /QA Aufbau/)).toContainText('Erledigt')
    await lesson(early, /QA Aufbau/).click()
    await expect(completed(early)).toBeDisabled()
    await late.reload()
    await plan(late)
    expect((await locked(late)).available_at).toBe(later.available_at)
    for (const [page, progress] of [[early, 100], [late, 50]]) {
        expect((await read(page)).enrollment.progress_percent).toBe(progress)
        await page.goto('/learning/my-courses?locale=de')
        const card = page.locator('article').filter({ hasText: title })
        await expect(card).toContainText(progress + '%')
        await capture(page, card, 'progress-' + progress)
    }
})
