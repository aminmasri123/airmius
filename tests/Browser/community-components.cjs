const { test } = require('node:test')
const assert = require('node:assert/strict')
const { readFileSync } = require('node:fs')
const { resolve } = require('node:path')
const { chromium, expect } = require('@playwright/test')
const { parse, compileScript } = require('@vue/compiler-sfc')

const source = path => readFileSync(resolve(__dirname, '../../resources/js', path), 'utf8')
const components = {
    article: 'Components/Blogs/BlogArticleLink.vue',
    comments: 'Components/Auth/Feed/FeedComments.vue',
    index: 'Pages/Guest/Blog/Index.vue',
    detail: 'Pages/Guest/Blog/Show.vue',
}

// Real Vue templates and Inertia visits with a local shell and synthetic HTTP responses.
async function mount(t, width) {
    const browser = await chromium.launch()
    t.after(() => browser.close())
    const page = await browser.newPage({ viewport: { width, height: 900 } })
    page.setDefaultTimeout(5000)
    const errors = []
    page.on('pageerror', error => errors.push(error.message))
    const modules = {
        '/vue': readFileSync(require.resolve('vue/dist/vue.esm-browser.prod.js'), 'utf8'),
        '/copy': 'export default ' + source('Pages/Blog/blogLocalizationCopy.json'),
        '/shell': `
            import { ref } from '/vue'
            export default { render: () => null }
            export const usePermissions = () => ({ can: () => false })
            const feedback = ${JSON.stringify(JSON.parse(source('lang/fr.json')).global_feedback)}
            export const useI18n = () => ({
                t: key => key.startsWith('global_feedback.') ? feedback[key.split('.')[1]] : key,
                locale: ref('fr'),
            })
        `,
    }
    const inertia = require('esbuild').buildSync({
        entryPoints: [resolve(require.resolve('@inertiajs/vue3'), '../index.esm.js')],
        bundle: true, format: 'esm', external: ['vue'], write: false,
    })
    modules['/inertia'] = inertia.outputFiles[0].text.replaceAll('from "vue"', 'from "/vue"')
    for (const [name, path] of Object.entries(components)) {
        const { descriptor } = parse(source(path))
        modules['/' + name] = compileScript(descriptor, { id: name, inlineTemplate: true }).content
            .replace(/from ['"]([^'"]+)['"]/g, (_, specifier) =>
                "from '/" + (specifier === 'vue' ? 'vue'
                    : specifier === '@inertiajs/vue3' ? 'inertia'
                    : specifier.endsWith('BlogArticleLink.vue') ? 'article'
                    : specifier.endsWith('.json') ? 'copy' : 'shell') + "'")
    }
    await page.route('**/*', route => {
        const path = new URL(route.request().url()).pathname
        if (path === '/') return route.fulfill({ contentType: 'text/html', body: '<div id="app"></div>' })
        if (!modules[path]) return route.abort()
        return route.fulfill({ contentType: 'text/javascript', body: modules[path] })
    })
    await page.goto('http://community.test/')
    await page.evaluate(async () => {
        const { createApp, h, shallowRef, reactive } = await import('/vue')
        const { router } = await import('/inertia')
        const view = shallowRef()
        const props = shallowRef()
        window.show = async (component, data) => {
            view.value = (await import('/' + component)).default
            props.value = reactive(data)
        }
        window.route = (name, args) => name === 'guest.blog.show'
            ? '/blog/' + args.blogPost + '?locale=' + args.locale
            : '/' + name + '/' + args
        const app = createApp(() => view.value ? h(view.value, props.value) : null)
        app.config.globalProperties.route = window.route
        app.mount('#app')
        await new Promise(done => router.init({
            initialPage: { component: 'index', url: '/', props: {}, version: null },
            resolveComponent: async name => (await import('/' + name)).default,
            swapComponent: async ({ page }) => page.url === '/' ? done() : show(page.component, page.props),
        }))
        window.pending = []
        window.axios = { get: url => new Promise((resolve, reject) => pending.push({ url, resolve, reject })) }
    })
    t.after(() => assert.deepEqual(errors, []))
    return page
}

test('comments retry, ignore late results and reconcile duplicates and empty lists', async t => {
    const page = await mount(t, 390)
    const open = id => page.evaluate(id => show('comments', {
        post: { id, comments_count: 7, comments: [] }, user: { id: 8 },
    }), id)
    const all = page.getByRole('button', { name: 'Alle anzeigen' })
    const answer = (index, ids) => page.evaluate(([index, ids]) => pending[index].resolve({
        data: { comments: ids.map(id => ({ id, content: 'Kommentar ' + id, user: { id, name: 'Mira' } })) },
    }), [index, ids])
    await open(1)
    await all.press('Enter')
    await expect(page.getByRole('button', { name: 'Lade...' })).toBeDisabled()
    await open(2)
    await all.click()
    await answer(0, [99])
    await expect(page.getByText('Kommentar 99')).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Lade...' })).toBeDisabled()
    await page.evaluate(() => pending[1].reject(new Error('offline')))
    await expect(page.getByRole('alert')).toBeVisible()
    await all.click()
    await answer(2, [4, 4, 3])
    await expect(page.getByText('Kommentar 4')).toHaveCount(1)
    await expect(page.getByRole('alert')).toHaveCount(0)
    await expect(all).toHaveCount(0)
    await open(3)
    await all.click()
    await answer(3, [])
    await expect(all).toHaveCount(0)
    await expect(page.getByRole('textbox')).toBeVisible()
    await open(4)
    await all.click()
    await open(4) // An Inertia refresh replaced the same post while it was loading.
    await all.click()
    await answer(5, [20])
    await answer(4, [19])
    await expect(page.getByText('Kommentar 20')).toHaveCount(1)
    await expect(page.getByText('Kommentar 19')).toHaveCount(0)
    assert.deepEqual(await page.evaluate(() => pending.map(item => item.url)),
        [1, 2, 2, 3, 4, 4].map(id => '/auth.comments.index/' + id))
})

test('blog empty list, opening an article and following a localized related link', async t => {
    const page = await mount(t, 1280)
    const post = { id: 1, title: 'Alpha', slug: 'alpha', content: '<p>Artikel A</p>' }
    const next = { id: 2, title: 'Beta', slug: 'beta', content: '<p>Artikel B</p>' }
    await page.evaluate(() => show('index', { posts: { data: [] } }))
    await expect(page.getByText('Keine passenden Blogbeiträge gefunden.')).toBeVisible()
    await page.evaluate(post => show('index', { posts: { data: [post] } }), post)
    let attempts = 0
    await page.route('http://community.test/blog/**', route => {
        const url = new URL(route.request().url())
        const first = url.pathname === '/blog/alpha'
        if (++attempts === 1) return route.abort('failed')
        if (attempts === 2) return route.fulfill({ status: 404, body: 'missing' })
        return route.fulfill({
            headers: { 'X-Inertia': 'true' },
            json: {
                component: 'detail', url: url.pathname + url.search, version: null,
                props: { errors: {}, post: first ? post : next, relatedPosts: first ? [next] : [] },
            },
        })
    })
    const read = page.getByRole('link', { name: 'Lesen' })
    await expect(read).toHaveAttribute('href', '/blog/alpha?locale=fr')
    await read.click()
    await expect(page.getByRole('alert')).toHaveText('Une erreur inattendue est survenue. Réessayez.')
    await read.click()
    await expect(page.getByRole('alert')).toHaveText('Le contenu demandé est introuvable.')
    await read.click()
    await expect(page.getByRole('alert')).toHaveCount(0)
    await expect(page.getByText('Artikel A')).toBeVisible()
    await expect(read).toHaveAttribute('href', '/blog/beta?locale=fr')
    await read.press('Enter')
    await expect(page.getByText('Artikel B')).toBeVisible()
    await expect(page.getByText('Artikel A')).toHaveCount(0)
})
