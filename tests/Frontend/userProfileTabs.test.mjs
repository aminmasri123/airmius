import test from 'node:test'
import assert from 'node:assert/strict'
import fs from 'node:fs'
import vm from 'node:vm'

test('profile tab clicks request their lazy server data without showing an empty tab first', () => {
    const source = fs.readFileSync(new URL('../../resources/js/Pages/Auth/Dashboard/Users/Profile.vue', import.meta.url), 'utf8')
    const handler = source.match(/const selectProfileTab = \(tab\) => \{([\s\S]*?)\n\}/)[1]
    for (const tab of ['posts', 'skills', 'recommendations', 'overview']) {
        let request
        const activeProfileTab = { value: 'overview' }
        vm.runInNewContext(handler, {
            tab,
            props: { profileUser: { id: 42 } },
            activeProfileTab,
            route: (name, id) => { assert.equal(name, 'auth.users.show'); return `/users/${id}` },
            router: { get: (url, data, options) => { request = { url, data, options } } },
        })
        assert.equal(request.url, '/users/42')
        assert.equal(request.data.tab, tab)
        for (const prop of ['posts', 'profileUser', 'activeTab']) assert.ok(request.options.only.includes(prop))
        assert.equal(activeProfileTab.value, 'overview')
        assert.equal(request.options.preserveScroll, true)
    }
})
