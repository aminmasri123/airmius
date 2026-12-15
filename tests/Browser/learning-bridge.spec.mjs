import { execFile } from 'node:child_process'
import { randomBytes } from 'node:crypto'
import { promisify } from 'node:util'
import { expect, test } from '@playwright/test'
import { useApp } from './flutter-client.mjs'
import { checkBridge, login } from './bridge-session.mjs'

test.beforeEach(checkBridge)

async function openIntro(page) {
    const plan = page.locator('#course-plan')
    const toggle = page.locator('[aria-controls="course-plan"]')
    await expect(toggle).toBeVisible()
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    await plan.getByRole('button', { name: /QA Grundlagen/ }).click()
    const room = page.locator('#learning-room')
    await expect(room).toContainText('Synthetischer Inhalt')
    return room
}

async function expand(room, text) {
    const toggle = room.locator('summary').filter({ hasText: text })
    const panel = toggle.locator('..')
    if (!await panel.evaluate(el => el.open)) await toggle.click()
    return panel
}

test('T41-05 Paid course survives hide, leave and resume with the original order', async ({ page, baseURL }) => {
    const seed = async (mode, prefix, ...args) => {
        const { stdout } = await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs', mode, ...args])
        const line = stdout.split(/\r?\n/).find(s => s.startsWith(prefix))
        expect(line, 'Fixture output missing for ' + mode).toBeTruthy()
        return JSON.parse(line.slice(prefix.length))
    }
    const course = await seed('seed-learning-paid', 'BROWSER_QA_COURSE=')
    const key = String(course.order_id).padStart(32, '0') + ':' + course.id
    const url = '/e-learning/courses/' + course.id + '?locale=de'
    const list = '/learning/my-courses?locale=de'
    const confirmation = () => seed('confirm-learning', 'BROWSER_QA_PAID=', String(course.order_id))
    page.setDefaultTimeout(15000)
    await login(page, baseURL, 'sportler@airmius.test')
    await page.goto(url)
    await expect(page.getByRole('button', { name: 'Kurs kaufen', exact: true })).toBeVisible()
    await expect(page.getByText('QA Voraussetzung für den Einstieg', { exact: true })).toBeVisible()
    await expect(page.getByText(/49,00/).first()).toBeVisible()
    await expect(page.getByText('Synthetischer Inhalt für den Handbuchtest.')).toHaveCount(0)
    await useApp(baseURL, key, 'start', 'paid_course')
    const paid = await confirmation()
    expect(paid).toMatchObject({ status: 'completed', orders: 1, course_id: course.id })
    await page.reload()
    await expect(page.getByRole('button', { name: 'Zum Lernraum', exact: true })).toBeVisible()
    const room = await openIntro(page)
    await room.getByRole('button', { name: 'Lektion abschließen', exact: true }).click()
    await expect(room.getByRole('button', { name: 'Lektion abgeschlossen', exact: true })).toBeDisabled()
    const card = page.locator('article').filter({ hasText: course.title })
    const button = name => page.getByRole('button', { name, exact: true })
    const action = async name => {
        await card.getByRole('button', { name, exact: true }).click()
        await expect(page.getByRole('heading', { name, exact: true })).toBeVisible()
        await button('Bestätigen').click()
        await expect(button('Bestätigen')).toBeHidden()
        await expect(card).toHaveCount(0)
    }
    await page.goto(list)
    await expect(card).toContainText('50%')
    await action('Kurs ausblenden')
    await button('Ausgeblendete Kurse').click()
    await expect(card).toContainText('50%')
    await card.getByRole('link', { name: 'Weiterlernen' }).click()
    await expect(room).toContainText('Zweiter Abschnitt')
    await page.goto(list)
    await button('Ausgeblendete Kurse').click()
    await action('Wieder einblenden')
    await button('Aktive Kurse').click()
    await action('Kurs verlassen')
    await page.goto(url)
    await expect(button('Erneut teilnehmen')).toBeVisible()
    await expect(room).not.toContainText('Synthetischer Inhalt')
    await page.goto(list)
    await button('Verlassene Kurse').click()
    await expect(card).toContainText('Teilnahme beendet')
    await expect(card).toContainText('50%')
    await action('Erneut teilnehmen')
    await button('Aktive Kurse').click()
    await expect(card).toContainText('50%')
    await card.getByRole('link', { name: 'Weiterlernen' }).click()
    await expect(room).toContainText('Zweiter Abschnitt')
    expect(await useApp(baseURL, key, 'verify', 'paid_course')).toBe(String(paid.enrollment_id))
    expect(await confirmation()).toEqual(paid)
})

test('T41-04 Legacy submission retains its text, attachment and zero grade on revision', async ({ page, browser, baseURL }, testInfo) => {
    const { stdout } = await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs', 'seed-learning'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_COURSE='))
    const course = JSON.parse(line.slice('BROWSER_QA_COURSE='.length))
    const id = randomBytes(16).toString('hex')
    const url = '/e-learning/courses/' + course.id + '?locale=de'
    const body = 'Exercise ' + id
    const link = 'https://example.test/answer/' + id
    const feedback = 'Feedback ' + id
    const another = () => browser.newPage({ baseURL, ...testInfo.project.use, serviceWorkers: 'block' })
    page.setDefaultTimeout(15000)
    await login(page, baseURL, 'sportler@airmius.test')
    await page.goto(url)
    await page.getByRole('button', { name: 'Kostenlos einschreiben', exact: true }).click()
    await expect(page.getByRole('button', { name: 'Zum Lernraum', exact: true })).toBeVisible()
    const room = await openIntro(page)
    const assignment = room.locator('article[id^="assignment-"]').filter({ hasText: 'Aufwärmphase planen' })
    await assignment.locator('textarea').fill(body)
    await assignment.locator('input[type="url"]').fill(link)
    await assignment.getByRole('button', { name: 'Abgeben', exact: true }).click()
    await expect(assignment).toContainText('Eingereicht')
    const tutor = await another()
    tutor.setDefaultTimeout(15000)
    try {
        await login(tutor, baseURL, 'trainer@airmius.test')
        await tutor.goto('/learning/studio?course=' + course.id + '&panel=assignments&locale=de')
        const submission = tutor.locator('[id^="submission-"]').filter({ hasText: body })
        await expect(submission).toBeVisible()
        await expect(submission.getByRole('link')).toHaveAttribute('href', link)
        await submission.locator('select').selectOption('needs_revision')
        const score = submission.locator('input[type="number"]')
        await score.fill('0')
        await submission.getByRole('textbox').fill(feedback)
        const result = tutor.waitForResponse(r => r.request().method() === 'PUT')
        await submission.getByRole('button', { name: 'Bewerten' }).click()
        expect((await result).status()).toBeLessThan(400)
        await tutor.goto('/learning/studio?course=' + course.id + '&panel=assignments&locale=de')
        await expect(score).toHaveValue('0')
        await expect(submission.getByRole('textbox')).toHaveValue(feedback)
        expect(await tutor.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    } finally { await tutor.close() }
    await page.reload()
    await openIntro(page)
    await expect(assignment).toContainText('Überarbeitung nötig')
    await expect(assignment).toContainText(feedback)
    await expect(assignment).toContainText('Punkte: 0 / 10')
    await expect(assignment.locator('textarea')).toHaveValue(body)
    await expect(assignment.getByRole('textbox', { name: 'Link zum Anhang (optional)' })).toHaveValue(link)
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await useApp(baseURL, id + ':' + course.id, 'verify', 'assignment')
    const peer = await another()
    try {
        await login(peer, baseURL, 'verein@airmius.test')
        await peer.goto(url)
        await peer.getByRole('button', { name: 'Kostenlos einschreiben', exact: true }).click()
        await expect(peer.getByRole('button', { name: 'Zum Lernraum', exact: true })).toBeVisible()
        const peerRoom = await openIntro(peer)
        await expect(peerRoom.locator('article[id^="assignment-"] textarea')).toHaveValue('')
        expect(await peer.content()).not.toContain(id)
    } finally { await peer.close() }
})

test('T14-05 T16-06 Course notes stay private while learners and tutor share replies', async ({ page, browser, baseURL }, testInfo) => {
    const { stdout } = await promisify(execFile)(process.execPath, ['scripts/browser-qa.mjs', 'seed-learning'])
    const line = stdout.split(/\r?\n/).find(s => s.startsWith('BROWSER_QA_COURSE='))
    const course = JSON.parse(line.slice('BROWSER_QA_COURSE='.length))
    const id = randomBytes(16).toString('hex')
    const key = id + ':' + course.id
    const url = '/e-learning/courses/' + course.id + '?locale=de'
    const note = 'Web private ' + id
    const question = 'Question ' + id
    const answer = 'Answer ' + id
    const appNote = 'App private ' + id
    const another = () => browser.newPage({ baseURL, ...testInfo.project.use, serviceWorkers: 'block' })
    page.setDefaultTimeout(15000)
    await login(page, baseURL, 'sportler@airmius.test')
    await page.goto('/e-learning?locale=de')
    await page.getByLabel('Kurse suchen').fill(course.title)
    await page.getByRole('button', { name: 'Filtern', exact: true }).click()
    await page.locator('article').filter({ hasText: course.title }).getByRole('link', { name: 'Ansehen' }).click()
    await expect(page.getByRole('heading', { name: course.title })).toBeVisible()
    await expect(page.getByRole('heading', { name: 'Voraussetzungen', exact: true })).toBeVisible()
    await expect(page.getByText('QA Voraussetzung für den Einstieg', { exact: true })).toBeVisible()
    await page.getByRole('button', { name: 'Kostenlos einschreiben', exact: true }).click()
    await expect(page.getByRole('button', { name: 'Zum Lernraum', exact: true })).toBeVisible()
    const room = await openIntro(page)
    const notes = await expand(room, 'Private Notiz')
    const save = notes.getByRole('button', { name: 'Notiz speichern' })
    await notes.getByRole('textbox').fill('   ')
    await expect(save).toBeDisabled()
    await notes.getByRole('textbox').fill(note)
    await room.getByRole('button', { name: 'Nächste Lektion' }).click()
    await expect((await expand(room, 'Private Notiz')).getByRole('textbox')).toHaveValue('')
    await room.getByRole('button', { name: 'Vorherige Lektion' }).click()
    await expect(notes.getByRole('textbox')).toHaveValue(note)
    await save.click()
    await expect(notes.getByText(note, { exact: true })).toBeVisible()
    const questions = await expand(room, 'Fragen und Antworten')
    await questions.getByRole('textbox').fill(question)
    await questions.getByRole('button', { name: 'Frage senden' }).click()
    await expect(questions.getByText(question, { exact: true })).toBeVisible()
    await expect(notes.getByRole('textbox')).toHaveValue('')
    await room.getByRole('button', { name: 'Lektion abschließen', exact: true }).click()
    await expect(room.getByRole('button', { name: 'Lektion abgeschlossen', exact: true })).toBeDisabled()
    await useApp(baseURL, key, 'start', 'learning')

    const second = await another()
    second.setDefaultTimeout(15000)
    try {
        await login(second, baseURL, 'verein@airmius.test')
        await second.goto(url)
        const enroll = second.getByRole('button', { name: 'Kostenlos einschreiben', exact: true })
        await expect(enroll).toBeVisible()
        expect(await second.content()).not.toContain(question)
        expect(await second.content()).not.toContain(note)
        await enroll.click()
        await expect(second.getByRole('button', { name: 'Zum Lernraum', exact: true })).toBeVisible()
        const otherRoom = await openIntro(second)
        const otherQs = await expand(otherRoom, 'Fragen und Antworten')
        await expect(otherQs.getByText(question, { exact: true })).toBeVisible()
        expect(await second.content()).not.toContain(note)
        expect(await second.content()).not.toContain(appNote)
    } finally { await second.close() }

    const tutor = await another()
    tutor.setDefaultTimeout(15000)
    try {
        await login(tutor, baseURL, 'trainer@airmius.test')
        await tutor.goto('/learning/studio?course=' + course.id + '&panel=questions&locale=de')
        await expect(tutor.getByText(question, { exact: true })).toBeVisible()
        expect(await tutor.content()).not.toContain(note)
        expect(await tutor.content()).not.toContain(appNote)
        await tutor.getByRole('textbox', { name: 'Antwort für den Teilnehmer schreiben' }).fill(answer)
        await tutor.getByRole('button', { name: 'Antwort senden' }).click()
        await expect(tutor.getByText(answer, { exact: true })).toBeVisible()
        expect(await tutor.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    } finally { await tutor.close() }

    await useApp(baseURL, key, 'verify', 'learning')
    await page.reload()
    await openIntro(page)
    const saved = await expand(room, 'Private Notiz')
    await expect(saved.getByRole('listitem')).toHaveCount(2)
    await expect(saved.getByRole('listitem').first()).toContainText(appNote)
    await expect(saved.getByRole('listitem').last()).toContainText(note)
    const discussion = await expand(room, 'Fragen und Antworten')
    await expect(discussion.getByText(answer, { exact: true })).toBeVisible()
    await expect(discussion.getByText('Beantwortet', { exact: true })).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await room.getByRole('button', { name: 'Nächste Lektion' }).click()
    await expect(room.getByRole('button', { name: 'Lektion abgeschlossen', exact: true })).toBeDisabled()
    await expect((await expand(room, 'Private Notiz')).getByRole('listitem')).toHaveCount(0)
})
