import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { runInNewContext } from 'node:vm'
import { computed, ref, reactive } from 'vue'
import { parse } from '@vue/compiler-sfc'
import { matchesNavigation } from '../../resources/js/support/navigationMatch.js'

const root = new URL('../../', import.meta.url)
const subnav = parse(await readFile(new URL('resources/js/Components/Guest/Subnav.vue', root), 'utf8')).descriptor.scriptSetup.content
const shell = await readFile(new URL('resources/js/composables/useAirmiusShellNavigation.js', root), 'utf8')

test('club overview, tasks and calendar have exactly one active tool, including filtered deep links', () => {
    const page = reactive({ url: '/club-cockpit', props: { auth: { user: {} } } })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can: () => true, hasAny: () => false, hasAnyRole: roles => roles.includes('club_owner') }),
        route: name => name === 'auth.club-cockpit.index' ? '/club-cockpit' : `/${name}`,
    })
    for (const [url, expected] of [
        ['/club-cockpit?club_id=7', 'club-cockpit'],
        ['/club-cockpit?panel=tasks&task_scope=all', 'club-todos'],
        ['/club-cockpit?club_id=7&panel=calendar', 'club-calendar'],
    ]) {
        page.url = url
        const items = navigation.groups.value.find(group => group.key === 'organization').items
        assert.deepEqual(Array.from(items.filter(item => item.active), item => item.key), [expected])
        // The sidebar must agree with the group's open/closed state.
        for (const item of items) {
            assert.equal(matchesNavigation(url, [item.href, ...item.activePaths], item.activeQuery), item.active)
        }
    }
})

test('platform administrators have a sidebar link to trainer applications', () => {
    const page = reactive({ url: '/admin/trainer-applications', props: { auth: { user: {} } } })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({
            can: permission => permission === 'system.manage',
            hasAny: permissions => permissions.includes('system.manage'),
            hasAnyRole: roles => roles.includes('admin'),
        }),
        route: name => name === 'admin.trainer-applications.index' ? '/admin/trainer-applications' : `/${name}`,
    })
    const trainerApplications = navigation.groups.value
        .find(group => group.key === 'operations')
        ?.items.find(item => item.key === 'trainer-applications')

    assert.ok(trainerApplications)
    assert.equal(trainerApplications.href, '/admin/trainer-applications')
    assert.equal(trainerApplications.active, true)
})

test('platform administrators can open the tutor studio from management without activating My Courses', () => {
    const page = reactive({ url: '/learning/studio?course=4', props: { auth: { user: {} } } })
    for (const role of ['super_admin', 'admin', 'club_admin', 'player']) {
        const nav = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
            computed, matchesNavigation, usePage: () => page,
            usePermissions: () => ({ can: () => true, hasAny: () => true, hasAnyRole: roles => roles.includes(role) }),
            route: name => name === 'auth.learning.studio.index' ? '/learning/studio' : `/${name}`,
        })
        const studio = nav.groups.value.find(g => g.key === 'operations').items.find(i => i.key === 'tutor-studio')
        if (['admin', 'super_admin'].includes(role)) {
            assert.equal(studio.href, '/learning/studio')
            assert.equal(studio.active, true)
            assert.equal(nav.groups.value.find(g => g.key === 'discover').items.find(i => i.key === 'courses').active, false)
        } else assert.equal(studio, undefined)
    }
})

test('operations links follow the current subscription grants, including a change of account', () => {
    const page = reactive({ url: '/admin/outfit-subscriptions', props: { auth: { user: { can: {} } } } })
    const can = key => Boolean(page.props.auth.user.can[key])
    const nav = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can, hasAny: keys => keys.some(can), hasAnyRole: roles => roles.includes('admin') }),
        route: name => `/${name}`,
    })
    const items = () => nav.groups.value.find(g => g.key === 'operations')?.items ?? []
    const links = () => Array.from(items().filter(i => ['commerce', 'subscription-management', 'outfit-management'].includes(i.key)), i => i.key)
    const home = () => nav.primarySpaces.value.find(i => i.key === 'operations')?.href
    page.props.auth.user.can = { 'system.manage': true, 'subscriptions.view': true }
    assert.deepEqual(links(), [])
    page.props.auth.user.can = { 'subscriptions.manage': true }
    assert.deepEqual(links(), ['commerce', 'subscription-management'])
    assert.equal(home(), '/admin.commerce.index')
    page.props.auth.user.can = { 'outfit-subscriptions.manage': true }
    assert.deepEqual(links(), ['outfit-management'])
    assert.equal(home(), '/admin.outfit-subscriptions.index')
    assert.equal(items().find(i => i.key === 'outfit-management').active, true)
    page.props.auth.user = { can: {} }
    assert.deepEqual(links(), [])
    assert.equal(home(), undefined)
})

test('desktop sidebar mirrors the app groups without duplicate destinations', () => {
    const page = reactive({ url: '/feed', props: { auth: { user: {} } } })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can: () => true, hasAny: () => true, hasAnyRole: roles => roles.includes('club_owner') }),
        route: name => `/${name}`,
    })

    assert.deepEqual(
        Array.from(navigation.groups.value, group => group.label),
        [
            'shell.groups.sport',
            'shell.groups.community',
            'shell.groups.club',
            'shell.groups.management',
            'shell.groups.discover',
            'shell.groups.account',
        ],
    )

    const destinations = navigation.groups.value.flatMap(group => group.items.map(item => item.key))
    assert.equal(new Set(destinations).size, destinations.length)
})

test('home stays reachable once per role and canonical admin routes expand their group', () => {
    const routes = {
        'auth.feed.index': '/feed', 'auth.club-cockpit.index': '/club-cockpit',
        'auth.trainer-cockpit.index': '/trainer-cockpit', 'auth.sponsor-workspace.index': '/sponsor-cockpit',
        'roles-permissions.index': '/admin/roles-permissions', 'admin.clubs.index': '/admin/clubs',
    }
    for (const [role, grants] of [
        ['player', []], ['coach', ['trainer-cockpit.view']],
        ['club_admin', ['club-cockpit.view']], ['sponsor', ['sponsor.workspace.view']],
        ['super_admin', ['roles.manage', 'system.manage']],
    ]) {
        const page = reactive({ url: '/admin/roles-permissions', props: { auth: { user: {} } } })
        const nav = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
            computed, matchesNavigation, usePage: () => page,
            usePermissions: () => ({
                can: permission => grants.includes(permission),
                hasAny: permissions => permissions.some(p => grants.includes(p)),
                hasAnyRole: roles => roles.includes(role),
            }),
            route: name => routes[name] ?? '/' + name,
        })
        const items = nav.groups.value.flatMap(g => g.items)
        const destinations = Array.from(items, item => item.href)
        if (nav.showOverview.value) destinations.push(nav.roleHome.value)
        assert.ok(destinations.includes(nav.roleHome.value), role)
        assert.equal(destinations.length, new Set(destinations).size, role)
        if (role === 'super_admin') {
            assert.equal(destinations.filter(href => href === '/admin/clubs').length, 1)
            assert.deepEqual(Array.from(items.filter(item => item.active), item => item.key), ['roles'])
        }
    }
})

test('ordinary athletes can discover clubs without team management permissions', () => {
    const page = reactive({ url: '/feed', props: { auth: { user: {} } } })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can: () => false, hasAny: () => false, hasAnyRole: () => false }),
        route: name => `/${name}`,
    })

    const organization = navigation.groups.value.find(group => group.key === 'organization')
    const discover = navigation.groups.value.find(group => group.key === 'discover')
    assert.ok(discover.items.some(item => item.key === 'club-discovery' && item.href === '/guest.vereine'))
    assert.ok(discover.items.some(item => item.key === 'jobs' && item.href === '/guest.jobs?type=professional'))
    assert.ok(discover.items.some(item => item.key === 'volunteer' && item.href === '/guest.jobs?type=volunteer'))
    assert.ok(!organization.items.some(item => item.key === 'teams'))
})

test('jobs and volunteering links keep their own filter active in discover', () => {
    const page = reactive({ url: '/jobs?type=volunteer', props: { auth: { user: {} } } })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can: () => false, hasAny: () => false, hasAnyRole: () => false }),
        route: name => `/${name}`,
    })
    const discover = navigation.groups.value.find(group => group.key === 'discover')
    assert.equal(discover.items.find(item => item.key === 'volunteer').active, true)
    assert.equal(discover.items.find(item => item.key === 'jobs').active, false)
})

test('mobile web footer follows the saved app footer order', () => {
    const page = reactive({
        url: '/marketplace',
        props: {
            auth: { user: { app_footer_navigation: ['marketplace', 'feed', 'profile', 'training'] } },
            workspaceContext: { clubs: [] },
        },
    })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can: () => false, hasAny: () => false, hasAnyRole: () => false }),
        route: name => `/${name}`,
    })

    assert.deepEqual(
        Array.from(navigation.footerNavigationItems.value, item => item.key),
        ['marketplace', 'feed', 'profile', 'training'],
    )
})

test('mobile web footer hides unavailable role destinations and keeps at least three items', () => {
    const page = reactive({
        url: '/feed',
        props: {
            auth: { user: { app_footer_navigation: ['coach_cockpit', 'club_cockpit', 'feed'] } },
            workspaceContext: { clubs: [] },
        },
    })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can: () => false, hasAny: () => false, hasAnyRole: () => false }),
        route: name => `/${name}`,
    })
    const keys = Array.from(navigation.footerNavigationItems.value, item => item.key)

    assert.equal(keys.includes('coach_cockpit'), false)
    assert.equal(keys.includes('club_cockpit'), false)
    assert.deepEqual(keys, ['feed', 'training', 'teams'])
})

test('super_admin respects enabled sidebar areas for club and coach navigation', () => {
    const page = reactive({
        url: '/settings',
        props: {
            auth: {
                user: {
                    navigation_modules: {
                        available: ['athlete', 'coach', 'club'],
                        enabled: ['athlete', 'coach', 'club'],
                    },
                },
            },
        },
    })
    const navigation = runInNewContext(`${shell.replace(/^import .*$/gm, '').replace('export const', 'const')}; useAirmiusShellNavigation()`, {
        computed, matchesNavigation, usePage: () => page,
        usePermissions: () => ({ can: () => true, hasAny: () => true, hasAnyRole: roles => roles.includes('super_admin') }),
        route: name => `/${name}`,
    })

    const itemKeys = () => navigation.groups.value.flatMap(group => group.items.map(item => item.key))

    assert.equal(navigation.workspace.value.label, 'shell.workspace.platform')
    assert.equal(navigation.roleHome.value, '/auth.dashboard')
    assert.ok(itemKeys().includes('coach_cockpit'))
    assert.ok(itemKeys().includes('club-cockpit'))
    assert.ok(itemKeys().includes('club-calendar'))
    assert.ok(itemKeys().includes('members'))

    page.props.auth.user.navigation_modules.enabled = ['athlete', 'coach']
    assert.ok(itemKeys().includes('coach_cockpit'))
    assert.equal(itemKeys().includes('club-cockpit'), false)
    assert.equal(itemKeys().includes('club-calendar'), false)
    assert.equal(itemKeys().includes('members'), false)
})

test('section matching preserves nested routes and ignores unrelated query filters', () => {
    assert.equal(matchesNavigation('/teams/42?search=test', ['https://airmius.com/teams']), true)
    assert.equal(matchesNavigation('/teams-extra', ['/teams']), false)
    assert.equal(matchesNavigation('/teams', ['/']), false)
    assert.equal(matchesNavigation('/', ['/']), true)
    assert.equal(matchesNavigation('/club-cockpit?panel=calendar', ['/club-cockpit'], { panel: null }), false)
})

for (const authenticated of [false, true]) {
    test(`mobile navigation has four primary destinations and retains every other destination (authenticated: ${authenticated})`, () => {
        const nav = runInNewContext(`${subnav.replace(/^import .*$/gm, '')}; ({items, mobilePrimaryItems, mobileMoreItems})`, {
            computed, ref, watch: () => {}, defineProps: () => {},
            usePage: () => ({ props: { auth: { user: authenticated ? {} : null } } }),
            route: () => ({ has: () => false }),
        })
        assert.equal(nav.mobilePrimaryItems.value.length, 4)
        const visible = Array.from(nav.mobilePrimaryItems.value, item => item[1])
        assert.deepEqual(visible, [authenticated ? 'guest.subnav.feed' : 'guest.subnav.top_content', 'guest.subnav.clubs', 'Events', 'guest.subnav.shop'])
        const all = [...nav.mobilePrimaryItems.value, ...nav.mobileMoreItems.value].map(item => item[2])
        assert.equal(new Set(all).size, nav.items.value.length)
        assert.equal(all.length, nav.items.value.length)
    })
}
