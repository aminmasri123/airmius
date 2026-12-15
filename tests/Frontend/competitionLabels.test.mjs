import { test } from 'node:test'
import assert from 'node:assert/strict'
import { competitionLabel, registrationSummary } from '../../resources/js/Components/Planning/competitionLabels.js'

const expected = {
    de: ['Bestätigung ausstehend', 'Lizenz gültig', 'Lizenz noch nicht geprüft', 'Lizenz ungültig oder fehlend'],
    en: ['Awaiting confirmation', 'License valid', 'License not yet checked', 'License invalid or missing'],
    fr: ['En attente de confirmation', 'Licence valide', 'Licence non vérifiée', 'Licence non valide ou manquante'],
    ar: ['بانتظار التأكيد', 'الترخيص صالح', 'لم يتم التحقق من الترخيص بعد', 'الترخيص غير صالح أو مفقود'],
}
for (const [locale, [pending, valid, unchecked, invalid]] of Object.entries(expected)) {
    test('competition labels are complete in ' + locale, () => {
        for (const key of ['draft', 'nominated', 'pending_confirmation', 'confirmed', 'rejected', 'withdrawn',
            'planned', 'open', 'closed', 'completed', 'cancelled', 'feeDue', 'eligibility', 'paid', 'confirm']) {
            const text = competitionLabel(locale, key)
            assert.ok(text && text !== key && text !== competitionLabel(locale, 'unknown'))
            if (locale !== 'en') assert.notEqual(text, competitionLabel('en', key))
        }
    })
    test('registration fields and separators in ' + locale, () => {
        const row = { status: 'pending_confirmation', start_fee_cents: 500 }
        assert.equal(registrationSummary(locale, row, false), pending)
        for (const [license_status, label] of [['valid', valid], ['invalid', invalid], ['unchecked', unchecked]]) {
            assert.equal(registrationSummary(locale, { ...row, license_status }, false), pending + ' · ' + label)
        }
        assert.equal(registrationSummary(locale, { status: row.status, license_status: '  ' }, true), pending)
        assert.match(registrationSummary(locale, { ...row, start_fee_cents: 0 }, true), / · 0 /)
        assert.doesNotMatch(registrationSummary(locale, { status: 'future_state', license_status: 'new_state' }, false), /_state/)
    })
}
