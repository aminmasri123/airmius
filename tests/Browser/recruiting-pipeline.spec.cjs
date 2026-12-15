const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { resolve } = require('node:path')
const { compileScript, parse } = require('vue/compiler-sfc')
const postcss = require('postcss')
const tailwind = require('tailwindcss')
const loadConfig = require('tailwindcss/loadConfig')

// Keep the real pages, dialogs and buttons. Stub navigation and the Inertia/network boundary.
const files = {
    AppButton: 'resources/js/Components/UI/AppButton.vue',
    Modal: 'resources/js/Components/Modal.vue',
    ConfirmActionModal: 'resources/js/Components/ConfirmActionModal.vue',
    Pipeline: 'resources/js/Pages/Auth/Dashboard/Recruiting/Index.vue',
    Jobs: 'resources/js/Pages/Guest/Jobs.vue',
}

function compile(name, filename) {
    const source = readFileSync(filename, 'utf8')
        .replace(/^import \{(.*)\} from 'vue';?$/gm, 'const {$1} = Vue')
        .replace(/^import (\w+) from .*$/gm, 'const $1 = window.$1')
        .replace(/^import .*$/gm, '')
        .replace('defineOptions({ layout: AppLayout })', 'const Head = {}, Link = {template: "<a><slot /></a>"}')
    const { descriptor } = parse(source, { filename })
    const code = compileScript(descriptor, { id: name, inlineTemplate: true }).content
        .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
        .replace('export default', 'window.' + name + ' =')
    return '(() => { ' + code + ' })();'
}

let styles
test.beforeAll(async () => {
    const config = loadConfig(resolve('tailwind.config.js'))
    const css = await postcss([tailwind({ ...config, content: Object.values(files) })])
        .process('@tailwind base; @tailwind utilities;', { from: undefined })
    styles = css.css
})

async function mount(page, directory = false) {
    const width = page.viewportSize().width
    const language = width < 500 ? 'ar' : width < 1000 ? 'fr' : 'de'
    const { guest, recruiting_pipeline, recruiting } = JSON.parse(readFileSync('resources/js/lang/' + language + '.json', 'utf8'))
    const labels = { guest: { jobs: guest.jobs }, recruiting_pipeline, recruiting }
    await page.setContent('<meta name="viewport" content="width=device-width, initial-scale=1"><main id="app"></main>')
    await page.addStyleTag({ content: styles })
    await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
    await page.addScriptTag({ content: Object.entries(files).map(([name, path]) => compile(name, path)).join('\n') })
    await page.evaluate(({ labels, language, directory }) => {
        document.documentElement.lang = language
        if (language === 'ar') {
            document.documentElement.dir = 'rtl'
            document.documentElement.style.fontSize = '20px'
        }
        window.useI18n = () => ({
            locale: Vue.ref(language),
            te: () => false,
            t: (key, values = {}) => (key.split('.').reduce((obj, field) => obj?.[field], labels) || key)
                .replace(/\{(\w+)\}/g, (_, field) => values[field]),
        })
        window.writes = []
        window.route = (name, id) => name + '/' + id
        window.router = {
            put(path, body, callbacks) {
                writes.push({ path, body })
                window.pending = callbacks
            },
            post(path, body, callbacks) {
                writes.push({ path, body })
                if (directory) {
                    window.pending = callbacks
                    return
                }
                callbacks.onError({ conversation: 'QA chat revoked' })
                callbacks.onFinish()
            },
            delete(path, callbacks) {
                writes.push({ path })
                window.pending = callbacks
            },
        }
        const row = {
            id: 11, name: 'QA Ada', email: 'ada@example.test', message: 'A'.repeat(140),
            job: { title: 'QA Job', club: { name: 'QA Club' } },
            status: 'new', allowed_statuses: ['new', 'reviewing', 'rejected'],
            internal_note: 'QA original', can_open_chat: true, can_edit: true, can_delete: true,
        }
        window.state = Vue.reactive({ applications: { data: [row] } })
        window.refresh = fields => {
            state.applications = { data: fields ? [{ ...row, ...fields }] : [] }
        }
        if (directory) {
            window.Nav = window.Subnav = window.Footer = window.SearchableSelect = window.SeoHead = {}
            window.usePage = () => ({ props: { auth: { user: { name: 'QA Ada', email: 'ada@example.test' } } } })
            window.state = Vue.reactive({ jobs: { data: [{ id: 21, title: 'QA Coach', type: 'volunteer', club: { name: 'QA Club' } }] } })
        }
        const app = Vue.createApp({ render: () => Vue.h(directory ? Jobs : Pipeline, { ...state }) })
        app.config.globalProperties.route = route
        app.config.globalProperties.$t = useI18n().t
        app.mount('#app')
    }, { labels, language, directory })
    return directory ? labels : recruiting_pipeline
}

test('T12-06 application requires fresh profile consent after removing all fields', async ({ page }) => {
    const labels = await mount(page, true)
    const text = labels.guest.jobs.interest
    const card = page.getByRole('article').filter({ hasText: 'QA Coach' })
    await card.getByRole('button').press('Enter')
    const dialog = page.getByRole('dialog', { name: text.title })
    await expect(dialog.locator('#jobs-interest-email')).toHaveValue('ada@example.test')
    const send = dialog.locator('button[type=submit]')
    await expect(send).toBeDisabled()
    await dialog.locator('input[required][type=checkbox]').check()
    await expect(send).toBeEnabled()
    const sports = dialog.locator('input[value=sports]')
    await sports.check()
    const consent = dialog.getByRole('checkbox', { name: labels.recruiting.profile_share.consent })
    await consent.check()
    await expect(send).toBeEnabled()
    await sports.uncheck()
    await dialog.locator('input[value=experience]').check()
    await expect(consent).not.toBeChecked()
    await expect(send).toBeDisabled()
    await consent.check()
    await dialog.getByRole('checkbox', { name: labels.recruiting.profile_share.chat_consent }).check()
    await dialog.locator('#jobs-interest-message').fill('QA application')
    await dialog.locator('form').evaluate(form => { form.requestSubmit(); form.requestSubmit() })
    await expect(send).toBeDisabled()
    expect(await page.evaluate(() => writes)).toEqual([{
        path: 'guest.jobs.interest/21',
        body: {
            name: 'QA Ada', email: 'ada@example.test', phone: '', message: 'QA application',
            accepted_privacy: true, shared_profile_fields: ['experience'],
            accepted_profile_sharing: true, allow_in_app_contact: true,
        },
    }])
    await page.evaluate(() => {
        Object.assign(state.jobs.data[0], { application_id: 11, application_status: 'new' })
        pending.onSuccess()
        pending.onFinish()
    })
    await expect(dialog).toBeHidden()
    await expect(card.getByRole('status')).toHaveText(labels.recruiting_pipeline.status.new)
    await expect(card.getByRole('button', { name: text.withdraw_application })).toBeVisible()
})

test('T12-06/07 a closed application replaces the withdrawal action with a conflict notice', async ({ page }) => {
    const labels = await mount(page, true)
    const card = page.getByRole('article').filter({ hasText: 'QA Coach' })
    await page.evaluate(() => {
        Object.assign(state.jobs.data[0], { application_id: 11, application_status: 'new' })
    })
    const withdraw = card.getByRole('button', { name: labels.guest.jobs.interest.withdraw_application })
    page.once('dialog', dialog => dialog.accept())
    await withdraw.press('Enter')
    await expect(withdraw).toBeDisabled()
    expect(await page.evaluate(() => writes)).toEqual([{ path: 'guest.jobs.withdraw/11' }])
    await page.evaluate(() => {
        state.jobs.data[0].application_status = 'hired'
        pending.onFlash({ withdrawal: 'QA closed application' })
        pending.onFinish()
    })
    await expect(card.getByRole('alert')).toHaveText('QA closed application')
    await expect(card.getByRole('status')).toHaveText(labels.recruiting_pipeline.status.hired)
    await expect(card.getByRole('button')).toHaveCount(0)
    await page.evaluate(() => { state.jobs.data = [] })
    await expect(page.getByRole('alert')).toHaveText('QA closed application')
})

test('T12-07 updates drafts, disallows duplicate saves and handles revoked chat access', async ({ page }) => {
    const labels = await mount(page)
    const card = page.getByRole('article').filter({ hasText: 'QA Ada' })
    const note = card.getByRole('textbox')
    const status = card.getByRole('combobox')
    await expect(note).toHaveValue('QA original')
    await page.evaluate(() => refresh({ status: 'reviewing', internal_note: 'QA refreshed' }))
    await expect(note).toHaveValue('QA refreshed')
    await expect(status).toHaveValue('reviewing')
    await card.getByRole('button', { name: labels.actions.start_chat }).click()
    await expect(card.getByRole('alert')).toHaveText('QA chat revoked')
    await status.selectOption('rejected')
    await note.fill('QA changed')
    await card.getByRole('button', { name: labels.save }).evaluate(button => { button.click(); button.click() })
    await expect(note).toBeDisabled()
    await expect(status).toBeDisabled()
    expect(await page.evaluate(() => writes)).toEqual([
        { path: 'auth.recruiting-pipeline.applications.chat/11', body: {} },
        { path: 'auth.recruiting-pipeline.applications.update/11', body: { status: 'rejected', internal_note: 'QA changed' } },
    ])
    await page.evaluate(() => {
        refresh({ status: 'rejected', internal_note: 'QA changed', can_open_chat: false })
        pending.onSuccess()
        pending.onFinish()
    })
    await expect(card.getByRole('alert')).toHaveCount(0)
    await expect(card.getByRole('button', { name: labels.actions.start_chat })).toHaveCount(0)
    await expect(status).toHaveValue('rejected')
    await expect(note).toBeEnabled()
    await page.evaluate(() => refresh({ can_edit: false, can_delete: false, can_open_chat: false }))
    await expect(card.getByRole('button')).toHaveCount(0)
    await expect(note).toHaveCount(0)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
})

test('T12-07 cancel, Escape and confirm affect only the selected application', async ({ page }) => {
    const labels = await mount(page)
    const erase = page.getByRole('button', { name: labels.erase, exact: true })
    const dialog = page.getByRole('dialog', { name: labels.erase_title })
    await erase.press('Enter')
    await expect(dialog).toContainText('QA Ada')
    await dialog.getByRole('button', { name: labels.cancel }).click()
    await expect(dialog).toBeHidden()
    await expect(erase).toBeFocused()
    await erase.press('Enter')
    await expect(dialog).toBeVisible()
    await page.keyboard.press('Escape')
    await expect(dialog).toBeHidden()
    await expect(erase).toBeFocused()
    expect(await page.evaluate(() => writes)).toEqual([])
    await erase.press('Enter')
    const confirm = dialog.getByRole('button', { name: labels.erase_confirm })
    await expect(confirm).toHaveClass(/bg-error/)
    await confirm.press('Enter')
    await expect(confirm).toBeDisabled()
    expect(await page.evaluate(() => writes)).toEqual([{ path: 'auth.recruiting-pipeline.applications.destroy/11' }])
    await page.evaluate(() => { refresh(null); pending.onSuccess(); pending.onFinish() })
    await expect(dialog).toBeHidden()
    await expect(page.getByText(labels.empty_title)).toBeVisible()
})
