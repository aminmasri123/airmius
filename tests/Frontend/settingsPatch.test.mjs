import test from 'node:test'
import assert from 'node:assert/strict'
import { settingsPatch, reconcileSettings } from '../../resources/js/support/settingsPatch.js'

const saved = {
    theme: 'air', country: 'DE', city: 'Berlin', profile_visibility: 'public',
    product_analytics_consent: true, ads_personalization_consent: true,
    notification_channels: { chat: true, billing: false }, event_default_sport_ids: [1],
    app_footer_navigation: ['events', 'profile', 'feed'],
}

test('saving another panel cannot restore old consents or overwrite an unsaved draft', () => {
    const draft = { ...saved, theme: 'dark', city: 'Nancy', app_footer_navigation: ['events', 'profile', 'feed', 'nutrition'] }
    const sent = settingsPatch('theme', saved, draft)
    assert.deepEqual(sent, { theme: 'dark' })
    const fresh = { ...saved, theme: 'dark', country: 'FR', ads_personalization_consent: false, product_analytics_consent: false }
    reconcileSettings(draft, saved, sent, fresh)
    assert.equal(draft.country, 'FR')
    assert.equal(draft.city, 'Nancy')
    assert.equal(draft.ads_personalization_consent, false)
    assert.equal(draft.product_analytics_consent, false)
    assert.deepEqual(settingsPatch('footer', fresh, draft), { app_footer_navigation: draft.app_footer_navigation })
    assert.deepEqual(settingsPatch('address', fresh, draft), { city: 'Nancy' })
})

test('privacy sends only switches the user changed, including explicit false', () => {
    assert.deepEqual(settingsPatch('privacy', saved, { ...saved, profile_visibility: 'private' }), { profile_visibility: 'private' })
    assert.deepEqual(settingsPatch('privacy', saved, { ...saved, product_analytics_consent: false }), { product_analytics_consent: false })
    assert.deepEqual(settingsPatch('privacy', saved, saved), {})
})

test('late server reply keeps edits made while saving and refreshes other channels', () => {
    const draft = { ...saved, notification_channels: { chat: false, billing: false } }
    const sent = settingsPatch('notifications', saved, draft)
    assert.deepEqual(sent, { notification_channels: { chat: false } })
    draft.notification_channels.chat = true
    const fresh = { ...saved, notification_channels: { chat: false, billing: true } }
    reconcileSettings(draft, saved, sent, fresh)
    assert.deepEqual(draft.notification_channels, { chat: true, billing: true })
    assert.deepEqual(settingsPatch('notifications', fresh, draft), { notification_channels: { chat: true } })
})

test('clearing event sports and radius stays distinct from untouched values', () => {
    assert.deepEqual(settingsPatch('address', saved, { ...saved, event_default_sport_ids: [], event_radius_km: null }), {
        event_radius_km: null, event_default_sport_ids: [],
    })
})
