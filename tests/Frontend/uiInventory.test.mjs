import { uiResponses } from '../../scripts/qa-ui-responses.mjs'
import test from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { csv, inspectUi } from '../../scripts/qa-ui-inventory.mjs'

const read = f => readFileSync(new URL('../../' + f, import.meta.url), 'utf8').replace(/\r/g, '')
const rows = inspectUi()
const byName = new Map(rows.map(row => [row.path, row]))
const screen = name => byName.get('mobile/airmius_mobile/lib/screens/' + name + '_screen.dart')

test('UI inventory matches checked-in files and accounts for every original page and screen', () => {
    const historic = JSON.parse(read('docs/Airmius_Testinventar_2026-09-29.json')).files
    assert.equal(rows.length, byName.size)
    for (const path of [...historic['Web-Seiten'], ...historic['Flutter-Screen-Dateien']]) assert.ok(byName.has(path), path)
    const actual = csv(rows).trimEnd().split('\n')
    const expected = read('tests/Fixtures/ui_surfaces.csv').trimEnd().split('\n')
    assert.equal(actual.length, expected.length)
    actual.forEach((value, i) => assert.equal(value, expected[i], 'Check UI inventory line ' + (i + 1)))
})

test('Vue pages, nested controls, special entry points and test references are distinct', () => {
    const page = byName.get('resources/js/Pages/Guest/LearningCourseShow.vue')
    assert.ok(page.button && page.form && page.call)
    assert.match(page.endpoint, /GET \/e-learning\/courses\/\{course\}/)
    assert.match(page.matched, /Tests\\Feature\\/)
    assert.equal(byName.get('resources/js/Pages/Maintenance.vue').endpoint, '')
    assert.equal(byName.get('resources/js/Pages/API/Index.vue').status, 'Altbestand')
    const component = byName.get('resources/js/Components/Commerce/OrderShipments.vue')
    assert.equal(component.from, 'resources/js/Pages/Auth/Dashboard/Commerce/Index.vue')
    assert.equal(component.test, 'tests/Frontend/orderShipmentsRender.test.mjs')
    assert.equal(component.matched, '')
    assert.match(read('resources/js/app.js'), /resolvePageComponent\(.*import\.meta\.glob\('\.\/Pages\/\*\*\/\*\.vue'\)/)
    assert.equal(byName.get('resources/js/Components/Privacy/CookiePreferences.vue').from, 'resources/js/app.js')
    assert.equal(byName.get('resources/js/Pages/Auth/Dashboard/Admin/ReviewNavigation.vue').importedBy, 2)
    assert.equal(byName.get('resources/js/Pages/Auth/Dashboard/ClubCockpit/ClubTaskControls.vue').from,
        'resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue')
    assert.equal(byName.get('resources/js/Components/Auth/Layouts/AppLayout.vue').status, 'Produktpfad')
    const oldLayout = byName.get('resources/js/Layouts/AppLayout.vue')
    assert.equal(oldLayout.from, 'resources/js/Pages/API/Index.vue')
    assert.equal(oldLayout.gap, 'Nur Seitenglob')
    assert.equal(byName.get('resources/js/Components/Banner.vue').from, oldLayout.path)
    const card = byName.get('resources/js/Components/Auth/Feed/FeedPostCard.vue')
    const body = byName.get('resources/js/Components/Auth/Feed/FeedPostBody.vue')
    assert.equal(card.gap, 'Kein Import')
    assert.equal(body.from, card.path)
    assert.equal(body.gap, 'Import ohne Einstieg')
    assert.equal(byName.get('resources/js/Components/Auth/Feed/FeedComposer.vue').status, 'Produktpfad')
})

test('Flutter flags and actual imports distinguish developer, simulated and regular suite screens', () => {
    const gate = read('mobile/airmius_mobile/lib/core/airmius_mvp_surface.dart')
    assert.match(gate, /AIRMIUS_SHOW_DEV_SUITES',\s*defaultValue: false/)
    assert.match(gate, /get isOperationsHubVisible => showDeveloperSuites/)
    assert.match(read(screen('operations_hub').from), /if \(AirmiusMvpSurface.isOperationsHubVisible\)[^}]*OperationsHubScreen\(\)/)
    assert.equal(screen('facility_booking_resource_scheduler_suite').status, 'Entwicklerzweig')
    assert.equal(screen('club_asset_inventory_checkout_suite').status, 'Produktpfad')
    assert.equal(screen('deep_link_route_resolver_suite').status, 'Simulation')
    assert.equal(screen('lesson_detail').constructedInTest, 'ja')
    assert.ok(screen('lesson_detail').call)
    assert.ok(rows.some(row => row.kind === 'Screen-Datei' && row.test && !row.constructedInTest))
})

test('each active Inertia page has an observed web GET and an attributable passing test', () => {
    const pages = rows.filter(r => r.kind === 'Seite' && r.status === 'Produktpfad').map(r => r.path)
    const observed = read('tests/Fixtures/ui_responses.csv').trimEnd().split('\n').slice(1).map(l => l.split(';'))
    const paths = new Map(observed.map(r => [r[0], r]))
    assert.deepEqual(observed.map(r => r[0]), pages)
    const special = new Map([['Errors/Forbidden', '403'], ['Auth/Suspended', '423'],
        ['Maintenance', '503'], ['Auth/Dashboard/Chat/Unavailable', '404']])
    const statuses = new Map(read('tests/Fixtures/route_observations.csv').trimEnd().split('\n')
        .slice(1).map(l => l.split(';')).map(r => [r.slice(0, 3).join(';'), r[3].split(',')]))
    for (const [page, code, domain, uri, , testId] of observed) {
        const name = page.replace('resources/js/Pages/', '').replace(/\.vue$/, '')
        assert.equal(code, special.get(name) || '200', name)
        assert.ok(!uri.startsWith('api/') && statuses.get(['GET', domain, uri].join(';'))?.includes(code), page)
        const [file, method] = testId.split('::')
        assert.match(testId, /^Tests\\[\w\\]+::\w+$/)
        assert.ok(read(file.replace(/^Tests/, 'tests').replaceAll('\\', '/') + '.php').includes('function ' + method + '('), testId)
    }
    assert.equal(paths.get('resources/js/Pages/Auth/Dashboard/Users/Edit.vue')[3], 'admin/members/{user}/edit')
    assert.equal(paths.get('resources/js/Pages/Auth/Dashboard/TrainerCockpit/Resignation.vue')[3], 'trainer-resignation')
})

test('an API response, another Inertia component or a mismatched controller cannot stand in for a web page', () => {
    const page = 'resources/js/Pages/Example.vue'
    const route = ['GET', '', 'example', 'example', 'ExampleController@__invoke']
    const api = ['GET', '', 'api/example', 'api.example', 'ExampleController@__invoke']
    const run = request => uiResponses([page], [route, api], [{ test: 'Tests\\Feature\\Demo::test_show', requests: [request] }])
    assert.throws(() => run([...api, 200, 'Example']), /No observed/)
    assert.throws(() => run([...route, 200, 'Other']), /Unlisted/)
    assert.throws(() => run([...route.slice(0, 4), 'Another', 200, 'Example']), /No observed/)
    assert.match(run([...route.slice(0, 4), 'ExampleController', 200, 'Example']), /Example\.vue;200;;example;/)
})

test('every Flutter screen without an entry has a review case and a live comparison or explicit gap', () => {
    const open = new Set(rows.filter(row => row.kind === 'Screen-Datei' && row.status === 'Einstieg offen').map(row => row.path))
    const cases = new Set(read('docs/qa/airmius-web-pruefmatrix.csv').trimEnd().split('\n').slice(1).map(line => line.split(';')[0]))
    const review = read('docs/qa/flutter-screen-review.csv').trimEnd().split('\n').slice(1)
    for (const line of review) {
        const [source, comparison, id, subject] = line.split(';')
        assert.ok(open.delete(screen(source)?.path), 'Unexpected or duplicate entry ' + source)
        assert.ok(cases.has(id) && subject?.trim(), line)
        if (comparison === '-') continue
        const current = screen(comparison)
        assert.equal(current?.status, 'Produktpfad', comparison)
        assert.ok(current.from && read(current.from).includes(comparison + '_screen.dart'), current.from)
    }
    assert.deepEqual([...open], [])
})
