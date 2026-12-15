import { test } from 'node:test'
import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import { runInNewContext } from 'node:vm'
import { parse, compileScript } from '@vue/compiler-sfc'
import { computed, ref } from 'vue'

test('sponsor workspace accepts image-only evidence only for the selected deliverable', async () => {
    const source = await readFile(new URL('../../resources/js/Pages/Auth/Dashboard/SponsorWorkspace/Index.vue', import.meta.url), 'utf8')
    const { descriptor } = parse(source)
    compileScript(descriptor, { id: 'sponsor-workspace', inlineTemplate: true })
    const script = descriptor.scriptSetup.content
    const state = script.slice(script.indexOf('const deliverableOpen'), script.indexOf('const activeSection'))
    const actions = script.slice(script.indexOf('const openDeliverable'), script.indexOf('const notifySponsor'))
    const { openDeliverable, textRequired, currentImages } = runInNewContext(
        state + actions + '\n;({ openDeliverable, textRequired, currentImages })', { computed, ref },
    )
    const image = 'data:image/jpeg;base64,/9j/2Q=='
    const proof = { id: 1, status: 'fulfilled', evidence_images: [image] }
    const empty = { id: 2, status: 'fulfilled', evidence_images: ['https://example.invalid/photo'] }
    const partner = { deliverables: [proof, empty] }
    openDeliverable(partner, proof)
    assert.equal(currentImages.value[0], image)
    assert.equal(textRequired.value, false)
    openDeliverable(partner, empty)
    assert.equal(currentImages.value.length, 0)
    assert.equal(textRequired.value, true)
    openDeliverable(partner)
    assert.equal(textRequired.value, false)
})

test('sponsor team separates administrator management from ownership and restores a cancelled role', async () => {
    const source = await readFile(new URL('../../resources/js/Pages/Auth/Dashboard/SponsorWorkspace/Index.vue', import.meta.url), 'utf8')
    const { descriptor } = parse(source)
    const script = descriptor.scriptSetup.content
    const permissions = script.slice(script.indexOf('const canAssignAdmin'), script.indexOf('const ownProfile'))
    const change = script.slice(script.indexOf('const updateMemberRole'), script.indexOf('const removeMember'))
    const currentOrganization = ref({ role: 'administrator' })
    const capabilities = ref({ manage_team: true, transfer_ownership: false })
    const calls = []
    const window = { confirm: () => false }
    const { canManageMember, canTransferOwnership, updateMemberRole } = runInNewContext(
        permissions + change + '\n;({ canManageMember, canTransferOwnership, updateMemberRole })',
        { computed, currentOrganization, capabilities, window, router: { patch: (...args) => calls.push(args) },
            t: key => key, route: (name, id) => [name, id] },
    )
    const member = { id: 12, role: 'viewer', status: 'active' }
    const admin = { ...member, role: 'administrator' }
    assert.equal(canManageMember(admin), false)
    assert.equal(canManageMember(member), true)
    assert.equal(canTransferOwnership(member), false)
    currentOrganization.value.role = 'owner'
    assert.equal(canManageMember(admin), true)
    assert.equal(canManageMember({ ...member, role: 'owner' }), false)
    assert.equal(canTransferOwnership(member), false)
    capabilities.value.transfer_ownership = true
    assert.equal(canTransferOwnership(member), true)
    assert.equal(canTransferOwnership({ ...member, is_current_user: true }), false)
    assert.equal(canTransferOwnership({ ...member, status: 'pending' }), false)
    const input = { value: 'finance' }
    updateMemberRole(member, input)
    assert.equal(input.value, 'viewer')
    assert.equal(calls.length, 0)
    window.confirm = () => true
    input.value = 'finance'
    updateMemberRole(member, input)
    assert.equal(calls.length, 1)
    assert.equal(calls[0][0][1], member.id)
    assert.equal(calls[0][1].role, 'finance')
    assert.equal(input.value, 'viewer')
    assert.equal(descriptor.template.content.match(/v-if="canAssignAdmin" value="administrator"/g)?.length, 2)
})
