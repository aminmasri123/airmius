import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8')

test('ClubMasterDataChangeRequestsPanel supports four-eyes flow and is wired in Profile and Administration', () => {
    const panel = read('resources/js/Components/Clubs/ClubMasterDataChangeRequestsPanel.vue')
    const i18n = JSON.parse(read('resources/js/i18n/clubMasterDataChangeRequestLocalization.json'))
    const profile = read('resources/js/Pages/Auth/Dashboard/Clubs/Profile.vue')
    const admin = read('resources/js/Pages/Auth/Dashboard/Clubs/Administration.vue')

    for (const lang of ['de', 'en', 'fr', 'ar']) {
        assert.ok(i18n[lang]?.title, `Missing title for ${lang}`)
        assert.ok(i18n[lang]?.approve, `Missing approve label for ${lang}`)
        assert.ok(i18n[lang]?.reject, `Missing reject label for ${lang}`)
        assert.ok(i18n[lang]?.fourEyesNotice, `Missing fourEyesNotice for ${lang}`)
        assert.ok(i18n[lang]?.fieldNames?.tax_number, `Missing tax_number field label for ${lang}`)
    }

    assert.match(panel, /master-data-change-requests/)
    assert.match(panel, /isOwnRequest/)
    assert.match(panel, /decide\(item,\s*'approve'\)/)
    assert.match(panel, /decide\(item,\s*'reject'\)/)

    assert.match(profile, /ClubMasterDataChangeRequestsPanel/)
    assert.match(admin, /ClubMasterDataChangeRequestsPanel/)
})
