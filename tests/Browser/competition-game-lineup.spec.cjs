const { test, expect } = require('@playwright/test')
const { readFileSync } = require('node:fs')
const { compileScript, parse } = require('vue/compiler-sfc')
const postcss = require('postcss')
const tailwindcss = require('tailwindcss')

const planning = 'resources/js/Components/Planning/'
const index = 'resources/js/Pages/Auth/Dashboard/Planning/Index.vue'
const board = planning + 'GameLineupBoard.vue'
const read = file => readFileSync(file, 'utf8')

function compile(file, name, setup = '') {
    const source = read(file)
        .replace(/^import .*$/gm, '')
        .replace('defineOptions({ layout: AppLayout })', '')
        .replace('<script setup>', '<script setup>\nconst { computed, onMounted, ref, watch } = Vue\n' + setup)
    const script = compileScript(parse(source, { filename: file }).descriptor, { id: name, inlineTemplate: true }).content
        .replace(/import \{([^}]+)\} from "vue"/g, (_, names) => 'const {' + names.replaceAll(' as ', ':') + '} = Vue')
        .replace('export default', 'window.' + name + ' =')
    return '(() => { ' + script + ' })()'
}

test('T44-03 two teams keep their own shirts, positions and field markers after reopening', async ({ page }) => {
    await page.setContent('<meta name="viewport" content="width=device-width, initial-scale=1"><div id="app"></div>')
    const { css } = await postcss([tailwindcss({ content: [index, board] })])
        .process('@tailwind base; @tailwind utilities;', { from: undefined })
    await page.addStyleTag({ content: css })
    await page.addScriptTag({ path: require.resolve('vue/dist/vue.global.prod.js') })
    await page.addScriptTag({ content: compile(board, 'GameLineupBoard') })
    const helpers = [planning + 'competitionLabels.js', planning + 'planningState.js', 'resources/js/support/clubWorkspace.js']
        .map(file => read(file).replace(/^export \{.*$/gm, '').replaceAll('export ', '')).join('\n')
    await page.addScriptTag({ content: compile(index, 'PlanningView', `
        const { competitionLabel, registrationSummary, apiDateTime, localDateTime, planningError, seasonDraft, resolveWorkspaceClubId } = (() => {
            ${helpers}
            return { competitionLabel, registrationSummary, apiDateTime, localDateTime, planningError, seasonDraft, resolveWorkspaceClubId }
        })()
        const usePage = () => ({props: {}})
        const useClubSwitch = () => ({})
        const useI18n = () => ({locale: ref('de')})
        const Head = {}, Link = {}, PlanningFields = {}
        const GameLineupBoard = window.GameLineupBoard
    `) })
    await page.evaluate(() => {
        if (innerWidth < 500) {
            document.documentElement.dir = 'rtl'
            document.documentElement.style.fontSize = '24px'
        }
        const teams = [{ id: 1, name: 'Team A' }, { id: 2, name: 'Team B' }]
        const cups = teams.map(team => ({
            ...team, team_id: team.id, status: 'open', sport_type: 'football', game_planning_enabled: true, can_edit: true,
            classes: [], venues: [], registrations: [], tournament_matches: [], standings: [], lineups: [],
            games: [{ id: team.id * 10, sport_type: 'football', opponent: 'City', lineup: null }],
            roster_entries: team.id === 1 ? [{id: 7, display_name: 'Alex'}, {id: 8, display_name: 'Sam'}] : [{id: 9, display_name: 'Mika'}],
            eligible_roster_ids: team.id === 1 ? [7, 8] : [9],
        }))
        const response = data => ({data: {data: structuredClone(data)}})
        window.publishTeamB = () => { cups[1].games[0].lineup.status = 'published' }
        window.writes = []
        window.axios = async ({ url }) => {
            if (url === '/api/v1/planning/workspace') return response({clubs: [{id: 3, name: 'Club', teams, members: []}]})
            if (url === '/api/v1/clubs/3/competitions') return response(cups)
            const cup = cups.find(c => url === '/api/v1/competitions/' + c.id)
            if (!cup) throw Error(url)
            if (cup.id === 1 && window.holdRead) await new Promise(resolve => { window.completeRead = resolve })
            return response(cup)
        }
        window.axios.put = async (url, body) => {
            const cup = cups.find(c => url === '/api/v1/competitions/' + c.id + '/games/' + c.games[0].id + '/lineup')
            const entries = JSON.parse(JSON.stringify(body.entries))
            writes.push({url, entries})
            if (writes.length === 1) throw Error('offline')
            const lineup = {
                id: cup.id * 100, competition_id: cup.id, competition_game_id: cup.games[0].id, status: 'draft',
                entries: entries.map(e => ({...e, shirt_number: String(Number(e.shirt_number))})),
            }
            cup.games[0].lineup = lineup
            cup.lineups = [lineup]
            return response(lineup)
        }
        const app = Vue.createApp(PlanningView)
        app.config.globalProperties.route = () => '#'
        app.mount('#app')
    })
    const open = async team => {
        await page.locator('nav button').filter({ hasText: team }).click()
        await page.getByRole('button', { name: /^City/ }).click()
    }
    const add = page.getByRole('combobox', { name: 'Person hinzufügen' })
    const save = page.getByRole('button', { name: 'Aufstellung speichern' })
    const shirt = name => page.getByLabel('Trikotnummer: ' + name)
    const position = name => page.getByLabel('Position: ' + name)
    await open('Team A')
    await add.selectOption('7')
    await shirt('Alex').fill('09')
    await position('Alex').fill('Tor')
    await page.getByRole('button', { name: 'Hier platzieren' }).press('Enter')
    await page.getByRole('button', { name: 'Alex #09' }).press('ArrowRight')
    await add.selectOption('8')
    await shirt('Sam').fill('9')
    await position('Sam').fill('Abwehr')
    const form = page.getByRole('group', {name: 'Spielfeld'}).locator('..')
    expect(await form.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true)
    await save.click()
    await expect(page.getByRole('alert')).toContainText('doppelt')
    expect(await page.evaluate(() => writes)).toHaveLength(0)
    await shirt('Sam').fill('0')
    await save.click()
    await expect(page.getByRole('alert')).toContainText('Speichern fehlgeschlagen')
    await expect(position('Sam')).toHaveValue('Abwehr')
    await page.evaluate(() => { window.holdRead = true })
    await save.click()
    await expect(save).toBeEnabled()
    await expect(shirt('Alex')).toHaveValue('9')
    await open('Team B')
    await page.evaluate(() => { window.holdRead = false; window.completeRead?.() })
    await expect(page.getByRole('heading', { name: /Team B/ })).toBeVisible()
    await expect(shirt('Alex')).toHaveCount(0)
    await expect(add.locator('option')).toHaveText(['Aus Kader wählen', 'Mika'])
    await add.selectOption('9')
    await shirt('Mika').fill('9')
    await position('Mika').fill('Sturm')
    await save.click()
    await expect(page.getByRole('status')).toContainText('Aufstellung gespeichert.')
    await open('Team A')
    await expect(shirt('Alex')).toHaveValue('9')
    await expect(position('Alex')).toHaveValue('Tor')
    await expect(shirt('Sam')).toHaveValue('0')
    await expect(position('Sam')).toHaveValue('Abwehr')
    await expect(page.getByRole('button', { name: 'Alex #9' })).toHaveAttribute('style', /left: 52%/)
    await page.evaluate(() => publishTeamB())
    await open('Team B')
    await expect(shirt('Mika')).toHaveValue('9')
    await expect(shirt('Mika')).toBeDisabled()
    await expect(position('Mika')).toHaveValue('Sturm')
    await expect(position('Mika')).toBeDisabled()
    await expect(position('Sam')).toHaveCount(0)
    await expect(save).toHaveCount(0)
    const writes = await page.evaluate(() => window.writes)
    expect(writes).toHaveLength(3)
    expect(writes[1]).toEqual(writes[0])
    expect(writes[1].url).toBe('/api/v1/competitions/1/games/10/lineup')
    expect(writes[2].url).toBe('/api/v1/competitions/2/games/20/lineup')
})
