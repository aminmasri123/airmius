import { test } from 'node:test'
import assert from 'node:assert/strict'
import { formatCockpitDate, formatCockpitDateTime } from '../../resources/js/Pages/Auth/Dashboard/TrainerCockpit/dateFormatting.mjs'

test('trainer cockpit dates always use dd.MM.yyyy without shifting date-only values', () => {
    assert.equal(formatCockpitDate('2026-02-03'), '03.02.2026')
    assert.equal(formatCockpitDateTime('2026-02-03', 'en'), '03.02.2026')
})

test('trainer cockpit timestamps keep their time after the numeric date', () => {
    assert.equal(formatCockpitDateTime('2026-02-03T14:05:00', 'de'), '03.02.2026 14:05')
    assert.equal(formatCockpitDate('not-a-date'), '')
})
