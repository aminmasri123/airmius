import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import test from 'node:test'
import { runInNewContext } from 'node:vm'

const require = createRequire(import.meta.url)
const { createSSRApp } = require('vue')
const { renderToString } = require('vue/server-renderer')
const { computed, reactive, ref, watch, nextTick } = require('vue')
const profile = readFileSync(new URL(
    '../../resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue', import.meta.url,
), 'utf8')

function cardScreen(post) {
    const start = profile.indexOf('let cardContext')
    const end = profile.indexOf('const resolveRequestedProfileTab', start)
    const source = profile.slice(start, end !== -1 ? end : profile.indexOf('onMounted(', start))
    const screen = {
        computed, ref, watch, window: { axios: { post }, location: { href: 'http://localhost/', search: '', hash: '' } }, URL, URLSearchParams, route: () => '', tAuto: s => s,
        props: reactive({ clubProfile: { id: 7 }, viewer: { is_member: true } }),
        memberCardRetryAfter: 0,
        memberCard: { value: { token: { expires_at: new Date(Date.now() + 60000).toISOString() } } },
        memberCardCountdown: { value: '' }, memberCardLoading: { value: false },
        memberCardDesignSaving: { value: false }, memberCardDesignOpen: { value: false },
        memberCardError: { value: '' },
    }
    return runInNewContext(source + '\n;({tick: updateMemberCardCountdown, load: loadMemberCard, memberCard, memberCardCountdown, props})', screen)
}

test('QR image disappears on expiry even when rotation fails', async () => {
    let attempts = 0
    const screen = cardScreen(async () => { attempts++; throw { response: { status: 503 } } })
    const start = profile.lastIndexOf('<div ', profile.indexOf(':src="memberCard.token.qr_svg_data_uri"'))
    const template = profile.slice(start, profile.indexOf('</div>', start) + 6)
    const render = () => renderToString(createSSRApp({
        template, setup: () => ({
            memberCardCountdown: screen.memberCardCountdown.value, memberCard: screen.memberCard.value,
            tAuto: s => s, formatDateTime: s => s,
        }),
    }))
    screen.tick()
    assert.match(await render(), /<img/)
    for (const date of ['2000-01-01T00:00:00Z', 'invalid']) {
        screen.memberCard.value.token.expires_at = date
        screen.tick()
        assert.doesNotMatch(await render(), /<img/)
    }
    assert.equal(attempts, 1)
})

test('access loss clears the card and late responses cannot restore a previous club', async () => {
    for (const status of [401, 403, 404]) {
        const screen = cardScreen(async () => { throw { response: { status } } })
        await screen.load(true)
        assert.equal(screen.memberCard.value, null)
    }
    const screen = cardScreen(async () => {
        screen.props.clubProfile.id = 8
        await nextTick()
        return { data: { data: { club: { id: 7 } } } }
    })
    await screen.load(true)
    assert.equal(screen.memberCard.value, null)
})

test('QR instructions appear only before requesting a card', async () => {
    const hint = 'Der QR-Code wird erst'
    const start = profile.lastIndexOf('<div ', profile.indexOf(hint))
    const template = profile.slice(start, profile.indexOf('</div>', start) + 6)
    for (const [memberCard, memberCardLoading, memberCardError, visible] of [
        [null, false, '', true],
        [null, true, '', false],
        [null, false, 'Fehler', false],
        [{}, false, '', false],
    ]) {
        const app = createSSRApp({
            template,
            setup: () => ({ memberCard, memberCardLoading, memberCardError, tAuto: s => s }),
        })
        assert.equal((await renderToString(app)).includes(hint), visible)
    }
})
