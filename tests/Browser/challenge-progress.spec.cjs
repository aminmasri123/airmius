const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { compileScript, parse } = require('vue/compiler-sfc')

// Mount the real challenge view without a Laravel session or external services.
function compileView(path, name) {
    const filename = 'resources/js/Pages/Auth/Dashboard/' + path
    const source = readFileSync(filename, 'utf8')
        .replace(/^import .*$/gm, '')
        .replace('defineOptions({ layout: AppLayout })', '')
        .replace('<script setup>', `<script setup>
            ${readFileSync('resources/js/utils/pendingSubmission.js', 'utf8').replaceAll('export function ', 'function ')}
            ${readFileSync('resources/js/utils/formTextLimits.js', 'utf8').replaceAll('export function ', 'function ')}
            ${readFileSync('resources/js/composables/useDraftLeave.js', 'utf8').replace(/^import .*$/gm, '').replaceAll('export function ', 'function ')}
            const router = { on: () => () => {} }
            const { computed, nextTick, onMounted, reactive, ref, watch } = Vue
            const usePage = () => ({props: {auth: {user: {id: 5}}}})
            const useRemember = data => window.navigationState ??= data
            const useI18n = () => ({t: key => key, te: () => true, locale: ref('de'), mergeLocaleMessage: () => {}})
            const challengeArabicLocalization = {}, Head = {}, Link = {template: '<a><slot /></a>'}
        `)
    return compileScript(parse(source, { filename }).descriptor, { id: 'challenge', inlineTemplate: true }).content
        .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
        .replace('export default', 'window.' + name + ' =')
}

test('T13 changing sections ignores stale pages and never sends the same pending comment twice', async ({ page }) => {
    await page.setContent('<div id="app"></div>')
    await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
    await page.addScriptTag({ content: '(() => { ' + compileView('Challenges/Index.vue', 'ChallengeView') + ' })()' })
    await page.evaluate(() => {
        window.writes = []
        const row = {
            id: 8, title: 'Private QA', visibility: 'invite_only', status: 'published', state: 'active',
            creator: {id: 2}, starts_on: '2026-12-01', ends_on: '2026-12-31',
            my_participation: {status: 'pending'}, unit: 'km', target_value: 10, can_comment: true,
        }
        window.axios = {
            async get(url, { params } = {}) {
                if (url === '/api/v1/challenges/8') return {data: {data: {...row, comments: []}}}
                if (params.section === 'public' && params.page === 2) {
                    await new Promise(resolve => { window.completeOldPage = resolve })
                    throw Error('obsolete')
                }
                if (params.section === 'invited' && params.page === 1) return {data: {data: [row]}}
                return {data: {data: [{...row, title: 'Public QA', visibility: 'public'}], meta: {has_more: true}}}
            },
            async post(url, payload) {
                writes.push({url, payload})
                await new Promise(resolve => { window.completeSend = resolve })
                return {data: {data: {id: 6, content: payload.content, created_at: '2026-12-01T10:00:00Z'}}}
            },
        }
        const view = Vue.createApp(ChallengeView)
        view.config.globalProperties.route = name => '#' + name
        view.mount('#app')
    })
    await page.getByText('Nächste Seite').click()
    await page.getByText('challenges.filters.invited').click()
    await page.evaluate(() => completeOldPage())
    await expect(page.getByRole('alert')).toHaveCount(0)
    await expect(page.locator('article')).toContainText('Private QA')
    await page.getByText('challenges.actions.details').click()
    await page.getByPlaceholder('challenges.comment_placeholder').fill('Hallo')
    await page.locator('article form').evaluate(form => {
        form.requestSubmit()
        form.requestSubmit()
    })
    await expect(page.getByRole('button', { name: 'Kommentar senden' })).toBeDisabled()
    await page.evaluate(() => completeSend())
    await expect(page.getByText('Hallo', { exact: true })).toHaveCount(1)
    expect(await page.evaluate(() => writes)).toEqual([{ url: '/api/v1/challenges/8/comments', payload: {content: 'Hallo'} }])
})

test('T13-03 check-in retries only the failed step and refreshes on return', async ({ page }) => {
    await page.setContent('<div id="app"></div>')
    await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
    for (const [path, name] of [['Challenges/Index.vue', 'ChallengeView'], ['Badges/UserIndex.vue', 'BadgeView']]) {
        await page.addScriptTag({ content: '(() => { ' + compileView(path, name) + ' })()' })
    }
    await page.evaluate(() => {
        if (innerWidth < 500) {
            document.documentElement.dir = 'rtl'
            document.documentElement.style.fontSize = '24px'
        }
        window.writes = []
        let reads = 0
        let lists = 0
        const challenge = value => ({
            id: 7, title: 'Lauf', visibility: 'invite_only', status: 'published', state: 'active',
            creator: {id: 2}, starts_on: '2026-12-01', ends_on: '2026-12-31', checkin_today: '2026-12-14',
            my_participation: {status: 'accepted'}, can_checkin: true, unit: 'km', target_value: 10,
            progress: {completed: value >= 10 ? 1 : 0, total: 1, percentage: value >= 10 ? 100 : 0},
            my_checkins: value ? [{date: '2026-12-13', slot: 'anytime', value, completed: value >= 10}] : [],
        })
        window.axios = {
            async get(url) {
                if (url === '/api/v1/challenges') return {data: {data: [challenge(lists++ ? 8 : null)]}}
                if (url !== '/api/v1/challenges/7' || ++reads === 1) throw Error('offline')
                return {data: {data: challenge(10)}}
            },
            async put(url, payload) {
                writes.push({url, payload})
                if (writes.length === 1) throw Error('offline')
            },
        }
        const awards = [{id: 3, badge: {name: 'Trainingsstart'}, reason: 'Erstes Training', meta: {xp: 25, level: 2}}]
        function mountView() {
            window.view?.unmount()
            window.view = location.hash === '#auth.badges.index'
                ? Vue.createApp(BadgeView, { awards })
                : Vue.createApp(ChallengeView)
            view.config.globalProperties.route = name => '#' + name
            view.mount('#app')
        }
        window.addEventListener('hashchange', mountView)
        mountView()
    })
    await page.getByText('challenges.filters.invited').click()
    await page.locator('article input[type=date]').fill('2026-12-13')
    const amount = page.locator('article input[name=amount]')
    await amount.fill('10')
    await amount.press('Enter')
    await expect(page.getByRole('alert')).toBeVisible()
    await expect(amount).toHaveValue('10')
    await page.locator('article form').evaluate(form => {
        form.requestSubmit()
        form.requestSubmit()
    })
    await expect(amount).toBeDisabled()
    await expect(page.getByRole('alert')).toContainText('Gespeichert.')
    await page.getByText('Fortschritt neu laden').click()
    await expect(page.locator('article')).toContainText('1/1 · 100%')
    const attempt = {url: '/api/v1/challenges/7/check-ins/2026-12-13', payload: {slot: 'anytime', completed: true, value: 10}}
    expect(await page.evaluate(() => writes)).toEqual([attempt, attempt])
    await page.locator('a[href="#auth.badges.index"]').click()
    await expect(page.locator('a[href="#auth.badges.show"]')).toContainText('Trainingsstart')
    await page.goBack()
    await expect(amount).toHaveValue('8')
    await expect(page.locator('article')).toContainText('0/1 · 0%')
})
