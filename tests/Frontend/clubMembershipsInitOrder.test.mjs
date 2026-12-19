import assert from 'node:assert/strict'
import { readFile } from 'node:fs/promises'
import test from 'node:test'

const root = new URL('../../', import.meta.url)
const page = await readFile(new URL('resources/js/Pages/Auth/Dashboard/ClubMemberships/Index.vue', root), 'utf8')

test('ClubMemberships Index declares selectedClub before watching it', () => {
    const declarationIndex = page.indexOf('const selectedClub = computed(')
    assert.ok(declarationIndex > -1, 'selectedClub computed declaration must exist')

    const watchMatches = [...page.matchAll(/watch\(\s*\[[^\]]*\bselectedClub\b/g)]
    assert.ok(watchMatches.length > 0, 'expected at least one watcher referencing selectedClub')

    for (const match of watchMatches) {
        assert.ok(
            match.index > declarationIndex,
            `watcher referencing selectedClub at offset ${match.index} appears before declaration at offset ${declarationIndex}`,
        )
    }
})
