import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolveWorkspaceClubId, workspaceTransition } from '../../resources/js/support/clubWorkspace.js'

const clubs = [{ id: 8 }, { id: 12 }]
const selected = { current: { id: 12 } }
const resolve = (query, workspace = selected) => resolveWorkspaceClubId(clubs, new URLSearchParams(query), workspace)

test('workspace selection respects links and never falls back from an unavailable request', () => {
    assert.equal(resolve(''), 12)
    assert.equal(resolve('club_id=8'), 8)
    for (const id of ['', '08', '91', 'invalid', '0']) assert.equal(resolve('club_id=' + id), null)
    assert.equal(resolve('', { current: { id: 1 } }), null)
    assert.equal(resolve('', { current: null }), 8)
    assert.equal(resolveWorkspaceClubId([], new URLSearchParams(), selected), null)
})

test('switches preserve only the selected module view, never an old record or team', () => {
    assert.deepEqual(workspaceTransition('/club-cockpit?club_id=8&panel=tasks&task_scope=all&task_id=13'), {
        workspace_page: 'club-cockpit', panel: 'tasks',
    })
    assert.deepEqual(workspaceTransition('/club-memberships?tab=invoices&invoice_id=5&member=99&finance_view=open'), {
        workspace_page: 'club-memberships', tab: 'invoices', finance_view: 'open',
    })
    assert.deepEqual(workspaceTransition('/club-staff-scheduling?shift_id=8&tab=/unsafe'), { workspace_page: 'club-staff-scheduling' })
    assert.deepEqual(workspaceTransition('/settings?tab=profile'), {})
})

test('club setup steps keep their action links available after completion in web and Flutter', () => {
    const webCockpit = readFileSync('resources/js/Pages/Auth/Dashboard/ClubCockpit/Index.vue', 'utf8')
    const setupSection = webCockpit.slice(
        webCockpit.indexOf('id="club-setup-details"'),
        webCockpit.indexOf('</section>', webCockpit.indexOf('id="club-setup-details"')),
    )
    assert.match(setupSection, /v-if="step\.action_path && step\.action_label"/)
    assert.doesNotMatch(setupSection, /v-if="!step\.done"/)

    const flutterCockpit = readFileSync('mobile/airmius_mobile/lib/screens/club_cockpit_screen.dart', 'utf8')
    const onboardingBlock = flutterCockpit.slice(
        flutterCockpit.indexOf('...visibleSteps.asMap().entries.map'),
        flutterCockpit.indexOf('if (steps.length > visibleSteps.length)'),
    )
    assert.match(onboardingBlock, /onTap:\s*hasAction/)
    assert.doesNotMatch(onboardingBlock, /onTap:\s*done\s*\?\s*null/)
    assert.match(onboardingBlock, /if \(actionLabel\.isNotEmpty\)/)
    assert.match(onboardingBlock, /if \(hasAction\) const Icon\(Icons\.chevron_right\)/)

    const cockpitNav = webCockpit.slice(
        webCockpit.indexOf('<nav'),
        webCockpit.indexOf('</nav>', webCockpit.indexOf('<nav')),
    )
    assert.match(cockpitNav, /:href="route\('auth\.clubs\.show', selectedClub\.id\)"/)
    assert.match(cockpitNav, /t\('Profil'\)/)
})

test('accounting receipt files expose secure preview and download links in web UI', () => {
    const controller = readFileSync('app/Http/Controllers/ClubMembershipController.php', 'utf8')
    assert.match(controller, /'preview_url'\s*=>\s*route\('auth\.files\.preview', \$entry->receiptFile->id\)/)
    assert.match(controller, /'download_url'\s*=>\s*route\('auth\.files\.download', \$entry->receiptFile->id\)/)

    const page = readFileSync('resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue', 'utf8')
    assert.match(page, /:href="entry\.receipt_file\.preview_url"/)
    assert.match(page, /:href="entry\.receipt_file\.download_url"/)
    assert.match(page, /:href="editingFinanceEntryReceipt\.preview_url"/)
    assert.match(page, /:href="editingFinanceEntryReceipt\.download_url"/)

    const labels = JSON.parse(readFileSync('resources/js/i18n/clubReceiptUpload.json', 'utf8'))
    for (const lang of ['de', 'en', 'fr', 'ar']) {
        assert.ok(labels[lang]?.open, `missing open label for ${lang}`)
        assert.ok(labels[lang]?.download, `missing download label for ${lang}`)
    }
})
