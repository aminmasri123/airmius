import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, test as base } from '@playwright/test'

const directory = '/feed'

async function signIn(page, baseURL, login, password) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Ffeed', { waitUntil: 'domcontentloaded' })
    await page.getByRole('button', { name: 'Nur notwendige', exact: true }).click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    const accepted = responseFor(page, 'POST', '/login')
    await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click()
    expect((await accepted).status()).toBe(302)
    await expect(page).toHaveURL(/\/feed(?:[/?]|$)/, { timeout: 20000 })
}

function responseFor(page, method, path) {
    return page.waitForResponse(response =>
        response.request().method() === method && new URL(response.url()).pathname === path)
}

async function api(page, method, path, data, expected = 200) {
    const result = await page.evaluate(async ({ method, path, data }) => {
        const response = await window.axios({ method, url: '/api/v1' + path, data, validateStatus: () => true })
        return { status: response.status, data: response.data.data }
    }, { method, path, data })
    expect(result.status, method + ' ' + path).toBe(expected)
    return result.data
}

const test = base.extend({
    communityFixture: ['browser-qa', { option: true }],
    scenario: createScenario(false),
    videoScenario: createScenario(true),
})

function createScenario(videoOnly) {
    return async ({ browser, page, request, baseURL, communityFixture }, use) => {
        test.setTimeout(120000)
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.status()).toBe(200)
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/' + communityFixture + '/credentials.json', import.meta.url), 'utf8'))
        const contexts = []
        const newSession = async login => {
            const viewport = page.viewportSize()
            const context = await browser.newContext({
                baseURL, viewport, isMobile: viewport.width < 500, hasTouch: viewport.width <= 768,
                serviceWorkers: 'block', locale: 'de-DE',
            })
            contexts.push(context)
            const tab = await context.newPage()
            await signIn(tab, baseURL, login, password)
            return tab
        }
        try {
            await signIn(page, baseURL, 'trainer', password)
            let player = 'sportler'
            if (videoOnly) {
                // Use a new pair of synthetic players so repeated runs do not consume
                // the shared athlete's publication allowance of five posts per day.
                const output = execFileSync(process.execPath, ['scripts/browser-qa.mjs', 'seed-chat-request'], { encoding: 'utf8' })
                const fresh = JSON.parse(output.match(/^BROWSER_QA_CHAT_REQUEST=(.+)$/m)[1])
                expect(fresh.sender_email).toMatch(/^qa-sender-[a-f0-9]+@airmius\.test$/)
                player = fresh.sender_email.split('@')[0]
            }
            const athlete = await newSession(player)
            const foreign = await newSession('verein-b')
            await use({ author: page, athlete, foreign })
        } finally {
            await Promise.all(contexts.map(context => context.close()))
        }
    }
}

const button = (parent, name) => parent.getByRole('button', { name, exact: true })
const cardFor = (page, content) => page.getByRole('article').filter({ hasText: content })
const mediaStatus = (page, url) => page.evaluate(async src => {
    const response = await fetch(src, { cache: 'no-store', headers: { Accept: 'application/json' } })
    return response.status
}, url)
async function record(card, name) {
    const path = test.info().outputPath(name + '.png')
    await card.screenshot({ path, animations: 'disabled' })
    await test.info().attach(name, { path, contentType: 'image/png' })
}

async function interact(page, control, method, path, status = [302, 303]) {
    const sent = responseFor(page, method, path)
    await control.click()
    expect(status, method + ' ' + path).toContain((await sent).status())
}

async function openComposer(page) {
    await page.getByRole('button', { name: /Was gibt es Neues/ }).click()
    const composer = page.locator('form').filter({ has: page.getByPlaceholder('Was gibt es Neues?') })
    await expect(composer).toBeVisible()
    return composer
}

async function addImage(page, composer) {
    const data = await page.evaluate(() => {
        const canvas = document.createElement('canvas')
        canvas.width = 480
        canvas.height = 270
        const context = canvas.getContext('2d')
        context.fillStyle = '#175683'
        context.fillRect(0, 0, canvas.width, canvas.height)
        context.fillStyle = 'white'
        context.font = '32px sans-serif'
        context.fillText('QA Team A', 30, 80)
        return canvas.toDataURL('image/png').split(',')[1]
    })
    const picker = page.waitForEvent('filechooser')
    await composer.getByRole('button', { name: /Bild$/ }).click()
    await (await picker).setFiles({ name: 'team.png', mimeType: 'image/png', buffer: Buffer.from(data, 'base64') })
    const preview = composer.locator('img[src^="blob:"]')
    await expect(preview).toBeVisible()
    await expect.poll(() => preview.evaluate(img => img.naturalWidth)).toBe(480)
}

test('T04-02 video preview, playback and privacy on the published card', async ({ videoScenario }) => {
    const { athlete, foreign } = videoScenario
    const title = 'Video ' + randomUUID().slice(0, 8)
    const composer = await openComposer(athlete)
    await composer.getByPlaceholder('Was gibt es Neues?').fill(title)
    await composer.getByRole('button', { name: /Zielgruppe/ }).click()
    await composer.getByRole('combobox').first().selectOption('private')
    await athlete.bringToFront()
    const bytes = await athlete.evaluate(async () => {
        const canvas = document.createElement('canvas')
        canvas.width = 480
        canvas.height = 270
        const context = canvas.getContext('2d')
        const stream = canvas.captureStream(10)
        const recorder = new MediaRecorder(stream, { mimeType: 'video/webm;codecs=vp8' })
        const chunks = []
        recorder.ondataavailable = event => chunks.push(event.data)
        const stopped = new Promise(resolve => { recorder.onstop = resolve })
        // A busy headless browser can otherwise stop with just the WebM header.
        const track = stream.getVideoTracks()[0]
        recorder.start(250)
        for (let frame = 0; frame < 60; frame++) {
            context.fillStyle = '#175683'
            context.fillRect(0, 0, canvas.width, canvas.height)
            context.fillStyle = 'white'
            context.fillRect(35 + (frame % 6) * 55, 80, 40, 40)
            track.requestFrame?.()
            await new Promise(resolve => setTimeout(resolve, 110))
            if (frame >= 5 && chunks.some(chunk => chunk.size > 256)) break
        }
        recorder.stop()
        await stopped
        stream.getTracks().forEach(track => track.stop())
        return Array.from(new Uint8Array(await new Blob(chunks).arrayBuffer()))
    })
    expect(bytes.length, 'Expected encoded video frames before uploading').toBeGreaterThan(256)
    expect(bytes.slice(0, 4), 'The locally recorded test video must have a WebM header').toEqual([26, 69, 223, 163])
    const name = 'Training.webm'
    const picker = athlete.waitForEvent('filechooser')
    await composer.getByRole('button', { name: /Dateien$/ }).click()
    await (await picker).setFiles({ name, mimeType: 'video/webm', buffer: Buffer.from(bytes) })
    const preview = composer.locator('video')
    await expect.poll(() => preview.evaluate(video => video.videoWidth), { timeout: 15000 }).toBe(480)
    await expect(composer.getByText(name)).toBeVisible()
    await interact(athlete, button(composer, 'Posten'), 'POST', '/posts')
    await expect(composer).toBeHidden()
    await athlete.reload({ waitUntil: 'domcontentloaded' })
    const card = cardFor(athlete, title)
    const video = card.locator('video')
    await expect(card).toContainText('Privat')
    await expect(card).not.toContainText('Public')
    await expect(video).toHaveAttribute('aria-label', name)
    await video.scrollIntoViewIfNeeded()
    await video.evaluate(async element => { element.muted = true; await element.play() })
    await expect.poll(() => video.evaluate(element => element.currentTime)).toBeGreaterThan(0)
    expect(await video.evaluate(element => element.controls && element.clientWidth <= element.closest('article').clientWidth)).toBe(true)
    const src = new URL(await video.getAttribute('src'), athlete.url())
    expect(src.origin).toBe(new URL(athlete.url()).origin)
    const download = await athlete.evaluate(async url => {
        const response = await fetch(url, { cache: 'no-store', redirect: 'error' })
        return {
            status: response.status,
            type: response.headers.get('Content-Type'),
            cache: response.headers.get('Cache-Control'),
            bytes: Array.from(new Uint8Array(await response.arrayBuffer())),
        }
    }, src.href)
    expect(download.status).toBe(200)
    expect(download.type).toMatch(/^video\/webm\b/)
    expect(download.cache).toMatch(/private/)
    expect(download.cache).toMatch(/no-store/)
    expect(Buffer.from(download.bytes).equals(Buffer.from(bytes))).toBe(true)
    expect(await mediaStatus(foreign, src.href)).toBe(403)
    await record(card, 'T04-02 privates Video')
})

test('T04-01 and T04-02 cancelling a private post never reopens its contents for another audience', async ({ scenario }) => {
    const { author } = scenario
    const composer = await openComposer(author)
    const text = composer.getByPlaceholder('Was gibt es Neues?')
    await text.fill('Privater Entwurf')
    await composer.getByRole('button', { name: /Zielgruppe/ }).click()
    await composer.getByRole('combobox').first().selectOption('private')
    await addImage(author, composer)
    await button(composer, 'Abbrechen').click()
    await expect(composer).toBeHidden()
    await openComposer(author)
    await expect(text).toHaveValue('')
    await expect(composer.locator('img[src^="blob:"]')).toHaveCount(0)
    await expect(button(composer, 'Posten')).toBeDisabled()
})

async function publishTeamPost(author) {
    const composer = await openComposer(author)
    const title = 'Teamtraining ' + randomUUID().slice(0, 8)
    await composer.getByPlaceholder('Was gibt es Neues?').fill(title)
    await composer.getByRole('button', { name: /Zielgruppe/ }).click()
    await composer.getByRole('combobox').first().selectOption('team')
    await expect(button(composer, 'Posten')).toBeDisabled()
    await composer.getByRole('combobox').last().selectOption({ label: 'QA Team A' })
    await addImage(author, composer)
    await interact(author, button(composer, 'Posten'), 'POST', '/posts')
    await expect(composer).toBeHidden()
    await expect(cardFor(author, title)).toHaveCount(1)
    const posts = (await api(author, 'get', '/feed')).filter(row => row.content === title)
    expect(posts).toHaveLength(1)
    expect(posts[0].visibility).toBe('team')
    return posts[0]
}

test('T04-01 to T04-05 team post, protected media, reactions, comments, editing and deletion', async ({ scenario }) => {
    const { author, athlete, foreign } = scenario
    const post = await publishTeamPost(author)
    const path = '/posts/' + post.id
    await athlete.goto(directory + '?filter=team', { waitUntil: 'domcontentloaded' })
    const card = cardFor(athlete, post.content)
    await expect(card).toHaveCount(1)
    const photo = card.locator('img[width="1200"]')
    await photo.scrollIntoViewIfNeeded()
    await expect.poll(() => photo.evaluate(img => img.naturalWidth)).toBeGreaterThan(0)
    const media = await photo.getAttribute('src')
    await record(card, 'T04-02 Teambeitrag mit Bild')
    await foreign.goto(directory + '?post=' + post.id, { waitUntil: 'domcontentloaded' })
    await expect(foreign.getByRole('tab', { name: /Alle/ })).toBeVisible()
    await expect(cardFor(foreign, post.content)).toHaveCount(0)
    await api(foreign, 'get', path, undefined, 403)
    await api(foreign, 'get', path + '/comments', undefined, 403)
    await api(foreign, 'post', path + '/like', {}, 403)
    expect(await mediaStatus(foreign, media)).toBe(403)
    expect(await mediaStatus(athlete, post.image_url)).toBe(200)
    await api(athlete, 'put', path, { content: 'Fremder Text' }, 403)
    await api(athlete, 'delete', path, undefined, 403)
    await expect(button(card, 'Beitrag bearbeiten')).toHaveCount(0)
    await expect(button(card, 'Beitrag löschen')).toHaveCount(0)

    await test.step('T04-05 one like despite repeated input, helpful and undo', async () => {
        const like = button(card, 'Like')
        const helpful = button(card, 'Hilfreich')
        const visits = []
        athlete.on('request', request => {
            if (request.method() === 'POST' && new URL(request.url()).pathname === path + '/like') visits.push(request)
        })
        await like.dblclick({ delay: 15 })
        await expect(like).toHaveAttribute('aria-pressed', 'true')
        await expect(like).toBeEnabled()
        expect(visits).toHaveLength(1)
        await interact(athlete, helpful, 'POST', path + '/helpful')
        await expect(helpful).toHaveAttribute('aria-pressed', 'true')
        await expect(helpful.locator('.la-check-double')).toHaveCount(1)
        await athlete.reload({ waitUntil: 'domcontentloaded' })
        await expect(card.getByText('1 Like', { exact: true })).toBeVisible()
        expect(await api(athlete, 'get', path)).toMatchObject({ likes_count: 1, liked_by_me: true, helpfuls_count: 1, helpful_by_me: true })
        await interact(athlete, like, 'POST', path + '/like')
        await expect(like).toHaveAttribute('aria-pressed', 'false')
        await interact(athlete, helpful, 'POST', path + '/helpful')
        await expect(helpful).toHaveAttribute('aria-pressed', 'false')
        await expect(helpful.locator('.la-check-double')).toHaveCount(0)
        await athlete.reload({ waitUntil: 'domcontentloaded' })
        await expect(card).toContainText('0 Likes')
        expect(await api(athlete, 'get', path)).toMatchObject({ likes_count: 0, liked_by_me: false, helpfuls_count: 0, helpful_by_me: false })
    })

    await test.step('T04-04 own comment, rejected foreign change and removal', async () => {
        const comment = 'Treffpunkt ' + post.id
        await card.getByPlaceholder(/Kommentar schreiben/).fill(comment)
        await interact(athlete, button(card, 'Kommentar senden'), 'POST', path + '/comments')
        await expect(card.getByText(comment, { exact: true })).toBeVisible()
        await expect(card.getByText('0 hilfreich · 1 Kommentar', { exact: true })).toBeVisible()
        const [created] = await api(author, 'get', path + '/comments')
        expect(created.content).toBe(comment)
        const target = '/comments/' + created.id
        await api(foreign, 'put', target, { content: 'Fremder Text' }, 403)
        await api(foreign, 'delete', target, undefined, 403)
        await button(card, 'Kommentar bearbeiten').click()
        await card.locator('textarea').fill(comment + ' geändert')
        await interact(athlete, button(card, 'Speichern'), 'PUT', target, [200])
        await expect(card.getByText(comment + ' geändert', { exact: true })).toBeVisible()
        await author.reload({ waitUntil: 'domcontentloaded' })
        await expect(cardFor(author, post.content)).toContainText(comment + ' geändert')
        await record(card, 'T04-04 eigener Kommentar')
        await button(card, 'Kommentar löschen').click()
        const confirmation = athlete.locator('button').filter({ hasText: 'Kommentar löschen' })
        await interact(athlete, confirmation, 'DELETE', target, [200, 204])
        await expect(card).not.toContainText(comment)
        await expect(card.getByText('0 hilfreich · 0 Kommentare', { exact: true })).toBeVisible()
        expect(await api(author, 'get', path + '/comments')).toHaveLength(0)
    })

    await test.step('T04-03 cancel an edit, change visibility and confirm removal', async () => {
        const original = cardFor(author, post.content)
        const editing = author.locator('article').filter({ has: author.getByLabel('Beitragstext') })
        await button(original, 'Beitrag bearbeiten').click()
        await editing.getByLabel('Beitragstext').fill('Verworfen')
        await button(editing, 'Abbrechen').click()
        await button(original, 'Beitrag bearbeiten').click()
        await expect(editing.getByLabel('Beitragstext')).toHaveValue(post.content)
        const changed = 'Privates Training ' + post.id
        await editing.getByLabel('Beitragstext').fill(changed)
        await editing.getByLabel('Sichtbarkeit').selectOption('private')
        await interact(author, button(editing, 'Speichern'), 'POST', path)
        const saved = cardFor(author, changed)
        await expect(saved).toBeVisible()
        await author.reload({ waitUntil: 'domcontentloaded' })
        await expect(saved).toBeVisible()
        const privateImage = saved.locator('img[width="1200"]')
        await privateImage.scrollIntoViewIfNeeded()
        await expect.poll(() => privateImage.evaluate(img => img.naturalWidth)).toBeGreaterThan(0)
        await expect(privateImage).toHaveCSS('object-fit', 'contain')
        await record(saved, 'T04-02 privates Bild nach Bearbeitung')
        await athlete.reload({ waitUntil: 'domcontentloaded' })
        await expect(athlete.getByRole('tab', { name: /Team/ })).toHaveAttribute('aria-selected', 'true')
        await expect(cardFor(athlete, changed)).toHaveCount(0)
        await api(athlete, 'get', path, undefined, 403)
        expect(await mediaStatus(athlete, media)).toBe(403)
        expect(await mediaStatus(athlete, post.image_url)).toBe(403)
        expect(await mediaStatus(author, media)).toBe(200)
        await button(saved, 'Beitrag löschen').click()
        const modal = author.locator('form').filter({ has: author.getByPlaceholder('delete') })
        await expect(button(modal, 'Löschen')).toBeDisabled()
        await button(modal, 'Abbrechen').click()
        await expect(modal).toBeHidden()
        expect((await api(author, 'get', path)).content).toBe(changed)
        await button(saved, 'Beitrag löschen').click()
        await modal.getByPlaceholder('delete').fill('delete')
        await interact(author, button(modal, 'Löschen'), 'DELETE', path)
        await expect(saved).toHaveCount(0)
        await api(author, 'get', path, undefined, 404)
        expect(await mediaStatus(author, media)).toBe(404)
    })
})
