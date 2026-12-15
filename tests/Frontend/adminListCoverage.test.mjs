import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

const read = file => readFileSync(new URL('../../' + file, import.meta.url), 'utf8')
const rows = read('docs/qa/admin-lists-r45.md').split(/\r?\n/).filter(line => line.startsWith('| /'))
    .map(line => line.slice(1, -1).split('|').map(cell => cell.trim()))
const routes = read('routes/admin.php')
const details = new Map([
    ['/admin/users/create', '/admin/users'], ['/admin/users/{user}/edit', '/admin/users'],
    ['/admin/members/create', '/admin/members'], ['/admin/members/{user}/edit', '/admin/members'],
    ['/admin/blogs/{blogPost}/preview', '/admin/blogs'],
    ['/admin/subscription-invoices/{subscriptionInvoice}/download', '/admin/subscription-invoices'],
    ['/admin/commerce/orders/{order}/invoice', '/admin/commerce'],
    ['/admin/commerce/orders/{order}/credit-note', '/admin/commerce'],
    ['/admin/commerce/public-contact-requests', '/admin/commerce'],
    ['/admin/commerce/export.csv', '/admin/commerce'],
    ['/admin/sponsors/create', '/admin/sponsors'], ['/admin/sponsors/{sponsor}/edit', '/admin/sponsors'],
    ['/admin/sponsors/{sponsor}/contract', '/admin/sponsors'],
])

test('T33-21 the comparison names every admin GET or its specific parent list', () => {
    const paths = [...routes.matchAll(/^\s*Route::get\(['"]([^'"]+)['"]/gm)].map(match => match[1])
    assert.equal(paths.filter(value => value === '/').length, 1)
    assert.match(routes, /prefix\('admin\/commerce\/club-payouts'\)[^\n]+\n\s*Route::get\('\/', 'index'/)
    assert.match(read('routes/auth.php'), /Route::get\('\/support',/)
    for (const detail of details.keys()) assert.ok(paths.includes(detail), detail)
    const lists = new Set(paths.map(path => path === '/' ? '/admin/commerce/club-payouts' : details.get(path) ?? path))
    assert.deepEqual(new Set(rows.map(row => row[0])), new Set([...lists, '/support']))
    assert.equal(new Set(rows.map(([path, name]) => path + '#' + name)).size, rows.length)
    assert.deepEqual(rows.filter(row => row[3] === '–').map(row => row[1]), [], 'Every admin list needs a Flutter entry point')
    console.log({ get: paths.length, lists: lists.size, support: 1, comparisons: rows.length, nativeUnmatched: rows.filter(row => row[3] === '–').length })
})

test('T33-21 retain specific sublists, action anchors, test references and explicit gaps', () => {
    const problems = []
    const anchors = new Set()
    for (const [path, name, web, native, filters, download, action, suite, gap] of rows) {
        const label = path + ' · ' + name
        assert.ok(filters.length > 3 && download && action && gap.length > 16, label)
        assert.ok(!anchors.has(path + web), 'Duplicate web marker ' + label)
        anchors.add(path + web)
        for (const [anchor, folder, ext] of [[web, 'resources/js/Pages/Auth/Dashboard/', '.vue'], [native, 'mobile/airmius_mobile/lib/screens/', '.dart']]) {
            if (anchor === '–') continue
            const [file, marker] = anchor.split('#')
            assert.ok(file && marker && !file.includes('..'), label)
            const source = read(folder + file + ext)
            if (source.includes(marker.replace(/^!/, '')) === marker.startsWith('!')) problems.push(label + ' ' + anchor)
        }
        assert.ok(read('tests/Feature/' + suite + 'Test.php').includes('class ' + suite + 'Test'), label)
    }
    assert.deepEqual(problems, [])
})
