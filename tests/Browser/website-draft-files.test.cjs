const { test } = require('node:test')
const assert = require('node:assert/strict')
const { readFileSync } = require('node:fs')
const { chromium } = require('playwright')
const { parse, compileScript } = require('@vue/compiler-sfc')
const { transformSync } = require('esbuild')
const postcss = require('postcss')
const tailwindcss = require('tailwindcss')

const source = readFileSync('resources/js/Components/Commerce/WebsiteProjectConversation.vue', 'utf8')
const compile = code => transformSync(code, { format: 'cjs' }).code
const panel = compile(compileScript(parse(source).descriptor, { id: 'website', inlineTemplate: true }).content)
const translations = compile(readFileSync('resources/js/composables/useWebsiteProjectCopy.js', 'utf8'))
const styles = postcss([tailwindcss({ content: [{ raw: source, extension: 'html' }] })])
    .process('@tailwind base; @tailwind utilities;', { from: undefined })
const file = name => ({ name, mimeType: 'image/png', buffer: Buffer.from('local-file') })
const button = (page, name) => page.getByRole('button', { name, exact: true })
const input = 'input[name="draft_files"]'
const attached = '[data-message-kind="draft_files"] a'

async function mount(t, language, width, height) {
    const browser = await chromium.launch({ channel: process.env.WEBSITE_TEST_CHANNEL || undefined })
    t.after(() => browser.close())
    const page = await browser.newPage({ viewport: { width, height }, serviceWorkers: 'block' })
    page.setDefaultTimeout(4000)
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    t.after(() => assert.deepEqual(errors, []))
    await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body: '<div id="app"></div>' }))
    await page.goto('http://127.0.0.1/website-component')
    await page.addStyleTag({ content: (await styles).css + 'html { font-size: 150% } #app { padding: 1.5rem }' })
    await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
    await page.evaluate(locale => {
        document.documentElement.lang = locale
        document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr'
        window.session = Vue.reactive({ props: { auth: { user: { id: 8 } } } })
        window.selected = Vue.ref(7)
        window.posts = []
        window.deletes = []
        window.patches = []
        window.reads = []
        window.state = { status: 'draft', can_edit: true, can_manage_draft_files: true, can_comment: false }
        window.saved = []
        window.route = (name, args) => ({ name, args })
        window.api = {
            get: async ({ args }, { params }) => {
                reads.push(params.page)
                const response = { data: {
                    data: { id: args, project_title: 'Project ' + args, contact_preference: 'app', ...state },
                    messages: { data: saved.length ? [{ id: 4, kind: 'draft_files', request_key: window.savedKey, attachments: saved }] : [], last_page: window.lastPage || 1 },
                } }
                if (window.delayRead) await new Promise(resolve => { window.finishRead = resolve })
                return response
            },
            post: async (route, payload) => {
                const files = payload.getAll('files[]').map(file => file.name)
                posts.push({ route, files, key: payload.get('request_key'), draft: payload.get('draft_files'), body: payload.get('body') })
                if (window.delayWrite) await new Promise(resolve => { window.finishWrite = resolve })
                else if (window.offline) throw new Error('offline')
                else saved = files.map((name, id) => ({ name, id: id + 10, download_url: '/local/' + id, size: 15 }))
                return { data: { ok: !window.noConfirmation } }
            },
            delete: async route => {
                deletes.push(route)
                if (window.offline) throw new Error('offline')
                saved = saved.filter(file => file.id !== route.args.attachment)
                return { data: { ok: true } }
            },
            patch: async (route, payload) => {
                patches.push({ route, payload })
                Object.assign(state, { status: payload.status, can_manage_draft_files: false, can_comment: true })
            },
        }
        window.module = { exports: {} }
        window.require = name => {
            if (name === 'vue') return Vue
            if (name === 'vue-i18n') return { useI18n: () => ({ locale: Vue.ref(locale) }) }
            if (name === '@inertiajs/vue3') return { usePage: () => session }
            if (name === 'axios') return api
            if (name.endsWith('useWebsiteProjectCopy')) return window.copy
            throw new Error(name)
        }
    }, language)
    await page.addScriptTag({ content: translations })
    await page.evaluate(() => { window.copy = module.exports; window.module = { exports: {} } })
    await page.addScriptTag({ content: panel })
    await page.evaluate(() => {
        const panel = module.exports.default
        const app = Vue.createApp({ render: () => Vue.h(panel, { projectId: selected.value }) })
        app.config.globalProperties.route = route
        app.mount('#app')
    })
    await page.locator(input).waitFor()
    return page
}

for (const [locale, width, height, choose, save, submit] of [
    ['de', 320, 640, 'Entwurfsdateien auswählen', 'Dateien privat speichern', 'Anfrage absenden'],
    ['fr', 640, 320, 'Choisir les fichiers du brouillon', 'Enregistrer les fichiers en privé', 'Envoyer la demande'],
    ['ar', 390, 844, 'اختيار ملفات المسودة', 'حفظ الملفات بشكل خاص', 'إرسال الطلب'],
    ['en', 768, 1024, 'Choose draft files', 'Save files privately', 'Submit request'],
]) {
    test('T45-06 private draft retry, removal and explicit submission in ' + locale, async t => {
        const page = await mount(t, locale, width, height)
        const attach = page.getByLabel(choose, { exact: true })
        const formats = (await attach.getAttribute('accept')).split(',').map(extension => extension.slice(1).toUpperCase())
        assert.equal(await page.locator('form bdi[dir=ltr]').innerText(), formats.join(', '))
        const long = 'Équipe'.repeat(14) + 'Süd.png'
        assert.equal(await page.locator('textarea').count(), 0)
        if (locale !== 'de') {
            assert.doesNotMatch(await page.locator('body').innerText(), /Auftragsart|Leistungen|Bevorzugter Kontaktweg|Privat[e]? Entwurfsdateien|Kanäle/)
        }
        await attach.setInputFiles(Array.from({ length: 6 }, (_, index) => file(index + '.png')))
        await page.getByRole('alert').waitFor()
        assert.ok(await button(page, submit).isDisabled())
        assert.ok(await button(page, save).isDisabled())
        await attach.setInputFiles([file(long), file('Nord.png')])
        assert.ok(await button(page, submit).isDisabled())
        await page.evaluate(() => { window.offline = true })
        await button(page, save).click()
        await page.getByRole('alert').waitFor()
        assert.ok(await button(page, submit).isDisabled())
        await page.evaluate(() => { window.offline = false })
        await button(page, save).click()
        await page.locator(attached).nth(1).waitFor()
        const sent = await page.evaluate(() => posts)
        assert.equal(sent.length, 2)
        assert.ok(sent[0].key)
        assert.deepEqual(sent[0], sent[1])
        assert.deepEqual(sent[1].route, { name: 'auth.commerce.website-project.messages', args: 7 })
        assert.deepEqual(sent[1].files, [long, 'Nord.png'])
        assert.equal(sent[1].draft, '1')
        assert.equal(sent[1].body, null)
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1))
        const discard = page.locator('[data-message-kind=draft_files] button').first()
        page.once('dialog', dialog => dialog.dismiss())
        await discard.click()
        assert.deepEqual(await page.evaluate(() => deletes), [])
        page.once('dialog', dialog => dialog.accept())
        await discard.click()
        await page.waitForFunction(() => document.querySelectorAll('article a').length === 1)
        assert.deepEqual(await page.evaluate(() => deletes), [{
            name: 'auth.commerce.website-project.draft-attachments.destroy', args: { websiteRequest: 7, attachment: 10 },
        }])
        assert.deepEqual(await page.evaluate(() => patches), [])
        await button(page, submit).click()
        await page.locator('textarea').waitFor()
        assert.deepEqual(await page.evaluate(() => patches), [{
            route: { name: 'auth.commerce.website-project.update', args: 7 }, payload: { status: 'new' },
        }])
        assert.equal(await page.locator(input).count(), 0)
        assert.equal(await discard.count(), 0)
        assert.match(await page.locator(attached).innerText(), /Nord\.png/)
    })
}

test('T45-06 late responses never restore files across projects or accounts', async t => {
    const page = await mount(t, 'de', 390, 844)
    await page.locator(input).setInputFiles(file('Privat.png'))
    await page.evaluate(() => { window.delayWrite = true })
    await button(page, 'Dateien privat speichern').click()
    await page.waitForFunction(() => !!window.finishWrite)
    await page.evaluate(() => { selected.value = 9 })
    await page.getByText('Project 9').waitFor()
    assert.equal(await page.getByText('Privat.png').count(), 0)
    await page.locator(input).setInputFiles(file('Whisper.png'))
    await page.evaluate(() => finishWrite())
    await page.getByText('Whisper.png').waitFor()
    assert.ok(await button(page, 'Anfrage absenden').isDisabled())
    await button(page, 'Auswahl verwerfen').click()
    await page.evaluate(() => {
        window.saved = [{ name: 'Alpha.png', id: 99, download_url: '/local/99', size: 10 }]
        window.delayRead = true
    })
    await button(page, 'Aktualisieren').click()
    await page.waitForFunction(() => !!window.finishRead)
    await page.evaluate(() => {
        window.saved = []
        window.delayRead = false
        Object.assign(state, { can_edit: false, can_manage_draft_files: false })
        session.props.auth.user.id++
    })
    await page.waitForFunction(() => document.querySelector('section[aria-busy=false] h3')?.textContent === 'Project 9')
    await page.evaluate(async () => { finishRead(); await Vue.nextTick() })
    assert.equal(await page.locator('article a, textarea, input').count(), 0)
    assert.equal(await button(page, 'Anfrage absenden').count(), 0)
})

test('T45-06 discarding after a lost response checks stored files before submission', async t => {
    const page = await mount(t, 'de', 320, 640)
    await page.locator(input).setInputFiles(file('Unklar.png'))
    await page.evaluate(() => { window.offline = true })
    await button(page, 'Dateien privat speichern').click()
    await page.getByRole('alert').waitFor()
    await page.evaluate(() => {
        window.saved = [{ name: 'Unklar.png', id: 21, download_url: '/local/21', size: 15 }]
        window.delayRead = true
    })
    await button(page, 'Auswahl verwerfen').click()
    await page.waitForFunction(() => !!window.finishRead)
    assert.ok(await button(page, 'Anfrage absenden').isDisabled())
    await page.evaluate(() => { window.delayRead = false; finishRead() })
    await page.locator(attached).waitFor()
    assert.match(await page.locator(attached).innerText(), /Unklar\.png/)
    const remove = button(page, 'Datei entfernen Unklar.png')
    page.once('dialog', dialog => dialog.accept())
    await remove.click()
    await page.getByRole('alert').waitFor()
    assert.equal(await page.locator(attached).count(), 1)
    await page.evaluate(() => { window.offline = false })
    page.once('dialog', dialog => dialog.accept())
    await remove.click()
    await page.locator(attached).waitFor({ state: 'detached' })
    assert.deepEqual(await page.evaluate(() => patches), [])
})

for (const transition of ['submitted', 'revision']) {
    test('T45-06 pagination restarts at page one after a change to ' + transition, async t => {
        const page = await mount(t, 'de', 390, 844)
        await page.evaluate(() => {
            window.saved = [{ name: 'OldFile.png', id: 21, download_url: '/local/21', size: 15 }]
            window.lastPage = 2
            state.draft_files_revision = 'a'.repeat(64)
        })
        await button(page, 'Aktualisieren').click()
        await page.locator(attached).waitFor()
        await page.evaluate(change => {
            window.saved = []
            if (change === 'revision') state.draft_files_revision = 'b'.repeat(64)
            else {
                delete state.draft_files_revision
                Object.assign(state, { status: 'new', can_manage_draft_files: false, can_comment: true })
            }
        }, transition)
        await button(page, 'Ältere Einträge laden').click()
        assert.deepEqual(await page.evaluate(() => reads), [1, 1, 2, 1])
        assert.equal(await page.locator(attached).count(), 0)
        assert.equal(await page.locator('textarea').count(), transition === 'submitted' ? 1 : 0)
    })
}

test('T45-06 only the same upload key acknowledges a pending file, never its name', async t => {
    const page = await mount(t, 'de', 390, 844)
    await page.locator(input).setInputFiles(file('Logo.png'))
    await page.evaluate(() => { window.noConfirmation = true })
    await button(page, 'Dateien privat speichern').click()
    assert.ok(await button(page, 'Anfrage absenden').isDisabled())
    await page.evaluate(() => { window.savedKey = 'another-upload' })
    await button(page, 'Aktualisieren').click()
    await page.locator(attached).waitFor()
    assert.ok(await button(page, 'Anfrage absenden').isDisabled())
    await page.evaluate(() => { window.savedKey = posts[0].key })
    await button(page, 'Aktualisieren').click()
    assert.ok(await button(page, 'Anfrage absenden').isEnabled())
    assert.ok(await button(page, 'Dateien privat speichern').isDisabled())
    assert.equal(await page.locator(attached).count(), 1)
    assert.equal(await page.evaluate(() => posts.length), 1)
})

test('T45-06 stale draft revision requires another explicit submit after review', async t => {
    const page = await mount(t, 'de', 320, 640)
    await page.evaluate(() => {
        state.draft_files_revision = 'a'.repeat(64)
        const patch = api.patch
        api.patch = async (route, payload) => {
            if (payload.draft_files_revision !== 'b'.repeat(64)) {
                patches.push({ route, payload })
                window.saved = [{ name: 'OtherDevice.png', id: 18, download_url: '/local/18', size: 10 }]
                state.draft_files_revision = 'b'.repeat(64)
                throw { response: { status: 409, data: { code: 'draft_files_changed' } } }
            }
            return patch(route, payload)
        }
    })
    await button(page, 'Aktualisieren').click()
    await button(page, 'Anfrage absenden').click()
    assert.deepEqual(await page.evaluate(() => patches.map(p => p.payload)), [{ status: 'new', draft_files_revision: 'a'.repeat(64) }])
    assert.match(await page.getByRole('alert').innerText(), /erneut/)
    assert.match(await page.locator(attached).innerText(), /OtherDevice.png/)
    await button(page, 'Anfrage absenden').click()
    await page.locator('textarea').waitFor()
    assert.deepEqual(await page.evaluate(() => patches.map(p => p.payload)), [
        { status: 'new', draft_files_revision: 'a'.repeat(64) }, { status: 'new', draft_files_revision: 'b'.repeat(64) },
    ])
})
