import { execFile } from 'node:child_process'
import { readFile } from 'node:fs/promises'
import { promisify } from 'node:util'
import { expect, test as base } from '@playwright/test'

const button = (root, name) => root.getByRole('button', { name, exact: true })
async function api(page, method, path, data, status = 200) {
    const response = await page.evaluate(async ({ method, path, data }) => {
        const res = await window.axios({ method, url: '/api/v1' + path, data, validateStatus: () => true })
        return { status: res.status, data: res.data.data, errors: res.data.errors }
    }, { method, path, data })
    expect(response.status, method + ' ' + path + ' ' + JSON.stringify(response.errors)).toBe(status)
    return response.data
}

async function signIn(page, baseURL, login, password) {
    const origin = new URL(baseURL).origin
    await page.context().route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort())
    await page.context().routeWebSocket('**/*', socket => socket.close())
    await page.goto('/login?redirect=%2Fe-learning', { waitUntil: 'domcontentloaded' })
    await button(page, 'Nur notwendige').click()
    await page.locator('#email').fill(login + '@airmius.test')
    await page.locator('#password').evaluate((input, value) => {
        input.value = value
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }, password)
    await button(page.locator('form'), 'Anmelden').click()
    await expect(page).toHaveURL(/\/e-learning(?:[/?]|$)/, { timeout: 20000 })
}

const test = base.extend({
    sessions: async ({ page, browser, request, baseURL }, use, testInfo) => {
        test.setTimeout(150000)
        expect(new URL(baseURL).hostname).toBe('127.0.0.1')
        const health = await request.get('/up', { maxRedirects: 0 })
        expect(health.headers()['x-airmius-browser-qa']).toBe('isolated-sqlite')
        const { password } = JSON.parse(await readFile(new URL('../../tmp/browser-qa/credentials.json', import.meta.url), 'utf8'))
        const seed = async (mode, prefix, ...args) => {
            const script = 'scripts/browser-qa.mjs'
            const { stdout } = await promisify(execFile)(process.execPath, [script, mode, ...args])
            const line = stdout.split(/\r?\n/).find(s => s.startsWith(prefix))
            return JSON.parse(line.slice(prefix.length))
        }
        const tutor = await browser.newPage({ baseURL, ...testInfo.project.use, serviceWorkers: 'block' })
        try {
            await signIn(page, baseURL, 'sportler', password)
            await signIn(tutor, baseURL, 'trainer', password)
            await use({ learner: page, tutor, seed, signInLearner: tab => signIn(tab, baseURL, 'sportler', password) })
        } finally {
            await tutor.close()
        }
    },
})

async function openIntro(page) {
    const toggle = page.locator('[aria-controls="course-plan"]')
    await expect(toggle).toBeVisible()
    if (await toggle.getAttribute('aria-expanded') === 'false') await toggle.click()
    await page.locator('#course-plan').getByRole('button', { name: /QA Grundlagen/ }).click()
    const room = page.locator('#learning-room')
    await expect(room).toContainText('Synthetischer Inhalt')
    return room
}

async function snapshot(page, target, name) {
    await target.scrollIntoViewIfNeeded()
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
    await page.screenshot({ path: test.info().outputPath(name + '.png'), animations: 'disabled' })
}

test('T14-02 T14-04 T14-06 T14-07 T14-08 T16-04 T41-01/02 quizzes, manual review and certificate', async ({ sessions }) => {
    const { learner, tutor, seed } = sessions
    const course = await seed('seed-learning', 'BROWSER_QA_COURSE=')
    const studio = '/learning-studio/courses/' + course.id
    const path = '/learning/courses/' + course.id
    const url = '/e-learning/courses/' + course.id + '?locale=de'
    const detail = () => api(learner, 'get', path)
    const short = { question_type: 'short_text', question: 'Trainingsort', correct_options: ['Halle'] }
    const automatic = await api(tutor, 'post', studio + '/quizzes', {
        title: 'Einstiegstest', pass_percent: 100, questions: [short],
    }, 201)
    const panel = '/learning/studio?course=' + course.id + '&locale=de&panel='
    await tutor.goto(panel + 'quiz')
    const quiz = tutor.locator('#learning-studio-panel-quiz form')
    await quiz.locator('#studio-completion').fill('Abschlusstest')
    await quiz.locator('input[type="number"]').fill('80')
    const questions = [
        ['short_text', 'Ort der Übung'],
        ['single_choice', 'Material', ['Ball', 'Boot']],
        ['multiple_choice', 'Bewegungen', ['Gehen', 'Laufen', 'Sitzen']],
        ['ordering', 'Ablauf', ['Aufwärmen', 'Übung']],
        ['long_text', 'Begründung'],
    ]
    for (const [i, [type, prompt, options = []]] of questions.entries()) {
        if (i) await button(quiz, 'Frage hinzufügen').click()
        const field = quiz.locator('fieldset').nth(i)
        await field.locator('textarea').first().fill(prompt)
        await field.locator('select').selectOption(type)
        if (type === 'short_text') await field.getByLabel(/Akzeptierte Antworten/).fill('Halle')
        for (const [j, text] of options.entries()) {
            if (j >= 2) await button(field, 'Antwort hinzufügen').click()
            await field.getByLabel('Antwort ' + (j + 1), { exact: true }).fill(text)
        }
        if (type === 'single_choice') await field.getByRole('radio').first().check()
        if (type === 'multiple_choice') {
            await field.getByRole('checkbox').nth(0).check()
            await field.getByRole('checkbox').nth(1).check()
        }
    }
    await button(quiz, 'Quiz speichern').click()
    await expect(tutor.getByText('Abschlusstest', { exact: true })).toBeVisible()
    await tutor.goto(panel + 'assignments')
    const task = tutor.locator('#learning-studio-panel-assignments form').last()
    await task.locator('select').first().selectOption({ label: 'QA Grundlagen' })
    await task.getByLabel('Aufgabentitel').fill('Trainingsbeginn')
    await task.getByLabel('Aufgabenstellung').fill('Beschreibe zwei Übungen')
    await task.locator('input[type="number"]').first().fill('10')
    await task.locator('input[type="number"]').nth(1).fill('1')
    await button(task, 'Frage entfernen').click()
    await button(task, 'Aufgabe speichern').click()
    await expect(tutor.getByText('Trainingsbeginn', { exact: true })).toBeVisible()
    await api(learner, 'post', path + '/reviews', { rating: 5 }, 403)
    await learner.goto(url)
    await button(learner, 'Kostenlos einschreiben').click()
    await expect(button(learner, 'Zum Lernraum')).toBeVisible()
    const room = await openIntro(learner)
    const saved = await detail()
    const mixed = saved.quizzes.find(q => q.title === 'Abschlusstest')
    expect(mixed.questions).toHaveLength(5)
    expect(JSON.stringify(saved.quizzes)).not.toContain('correct_options')
    expect(JSON.stringify(saved.quizzes)).not.toContain('Halle')
    const assignment = room.locator('article[id^="assignment-"]').filter({ hasText: 'Trainingsbeginn' })
    const deadline = saved.assignments.find(item => item.title === 'Trainingsbeginn')
    expect(deadline.due_after_days).toBe(1)
    await expect(assignment.locator('time')).toHaveAttribute('datetime', deadline.due_at)
    const answer = 'Einlaufen und Mobilisation ' + course.id
    await assignment.locator('textarea').fill(answer)
    const link = 'https://example.test/plan/'.padEnd(500, 'a')
    await assignment.locator('input[type="url"]').fill(link + 'x')
    await expect(assignment.locator('input[type="url"]')).toHaveValue(link)
    await button(assignment, 'Abgeben').click()
    await expect(assignment).toContainText('Eingereicht')
    await tutor.goto('/learning/studio?course=' + course.id + '&panel=assignments&locale=de')
    const submission = tutor.locator('[id^="submission-"]').filter({ hasText: answer })
    await submission.locator('select').selectOption('passed')
    await submission.locator('input[type="number"]').fill('9')
    await submission.getByRole('textbox').fill('Gute Vorbereitung')
    await Promise.all([tutor.waitForResponse(r => r.request().method() === 'PUT'), button(submission, 'Bewerten').click()])
    await learner.reload()
    await openIntro(learner)
    await expect(assignment).toContainText('Gute Vorbereitung')
    await expect(assignment).toContainText('Punkte: 9 / 10')
    for (let i = 0; i < 2; i++) {
        if (i) await button(room, 'Nächste Lektion').click()
        await button(room, 'Lektion abschließen').click()
        await expect(button(room, 'Lektion abgeschlossen')).toBeDisabled()
    }
    const autoForm = learner.locator('form').filter({ hasText: 'Einstiegstest' })
    await autoForm.getByLabel('Trainingsort').fill('Draußen')
    await button(autoForm, 'Quiz abgeben').click()
    await expect(autoForm).toContainText('0%')
    expect((await detail()).quizzes.find(q => q.id === automatic.id).attempt.passed).toBe(false)
    await autoForm.getByLabel('Trainingsort').fill('Halle')
    await button(autoForm, 'Quiz abgeben').click()
    await expect(button(autoForm, 'Quiz bestanden')).toBeDisabled()
    const form = learner.locator('form').filter({ hasText: 'Abschlusstest' })
    await form.getByLabel('Ort der Übung').fill('Halle')
    for (const label of ['Ball', 'Gehen', 'Laufen']) await form.getByLabel(label, { exact: true }).check()
    if ((await form.locator('ol li').first().innerText()).includes('Übung')) await button(form.locator('ol li').first(), 'Nach unten').click()
    await form.getByLabel('Begründung').fill('Aufwärmen vor dem Training')
    await button(form, 'Quiz abgeben').click()
    await expect(form).toContainText('Bewertung ausstehend')
    const pending = await detail()
    const attempt = pending.quizzes.find(q => q.id === mixed.id).attempt
    expect(attempt).toMatchObject({ review_status: 'pending', score_percent: 80, passed: false })
    expect(pending.enrollment.certificate).toBeNull()
    await expect(learner.getByRole('link', { name: 'Zertifikat PDF' })).toHaveCount(0)
    await snapshot(learner, form, 'T41-02-awaiting')
    await tutor.goto('/learning/studio?course=' + course.id + '&panel=quiz&locale=de')
    const review = tutor.locator('#learning-studio-panel-quiz details').filter({ hasText: 'Bewertung ausstehend' })
    await review.locator('summary').click()
    await expect(review).toContainText('Aufwärmen vor dem Training')
    await review.getByRole('radio', { name: 'Richtige Antwort' }).check()
    await review.locator('textarea').fill('Freitext richtig')
    await Promise.all([tutor.waitForResponse(r => r.request().method() === 'PUT'), button(review, 'Bewertung speichern').click()])
    await learner.reload()
    await openIntro(learner)
    await expect(form).toContainText('Freitext richtig')
    await expect(button(form, 'Quiz bestanden')).toBeDisabled()
    const finished = await detail()
    expect(finished.enrollment.progress_percent).toBe(100)
    expect(finished.quizzes.find(q => q.id === mixed.id).attempt.score_percent).toBe(100)
    const certificate = finished.enrollment.certificate
    await learner.locator('summary').filter({ hasText: 'Kurs bewerten' }).click()
    const ratings = learner.locator('form').filter({ hasText: 'Bewertung speichern' })
    await button(ratings, '4').click()
    await ratings.locator('textarea').fill('Klarer Ablauf ' + course.id)
    await button(ratings, 'Bewertung speichern').click()
    await learner.locator('summary').filter({ hasText: 'Über den Kurs' }).click()
    await expect(learner.getByText('Klarer Ablauf ' + course.id, { exact: true }).first()).toBeVisible()
    const pdf = learner.getByRole('link', { name: 'Zertifikat PDF' })
    await snapshot(learner, pdf, 'T14-08-passed')
    const href = await pdf.getAttribute('href')
    const file = await learner.request.get(href)
    expect(file.status()).toBe(200)
    expect((await file.body()).subarray(0, 5).toString()).toBe('%PDF-')
    expect((await tutor.request.get(href)).status()).toBe(403)
    await learner.getByRole('link', { name: 'Öffentlich prüfen' }).click()
    await expect(learner.getByText(course.title, { exact: true }).first()).toBeVisible()
    await expect(learner.locator('body')).toContainText(certificate.code)
    await learner.goto('/learning/my-courses?locale=de')
    const card = learner.locator('article').filter({ hasText: course.title })
    await expect(card).toHaveCount(1)
    await expect(card).toContainText('100%')
})

test('T14-03 T14-04 T14-09 T16-05 video playback, drip lock and revoked access', async ({ sessions, request, browser, baseURL }) => {
    const { learner, tutor, seed } = sessions
    const course = await seed('seed-learning', 'BROWSER_QA_COURSE=')
    const studio = '/learning-studio/courses/' + course.id
    const path = '/learning/courses/' + course.id
    const url = '/e-learning/courses/' + course.id + '?locale=de'
    const detail = () => api(learner, 'get', path)
    const [intro, later] = (await api(tutor, 'get', path)).sections[0].lessons
    const video = await tutor.evaluate(async studio => {
        const canvas = document.createElement('canvas')
        canvas.width = 480
        canvas.height = 270
        const ctx = canvas.getContext('2d')
        const stream = canvas.captureStream(12)
        const recorder = new MediaRecorder(stream, { mimeType: 'video/webm;codecs=vp8' })
        const chunks = []
        recorder.ondataavailable = e => chunks.push(e.data)
        const stopped = new Promise(resolve => { recorder.onstop = resolve })
        recorder.start()
        for (let frame = 0; frame < 16; frame++) {
            ctx.fillStyle = '#154985'
            ctx.fillRect(0, 0, canvas.width, canvas.height)
            ctx.fillStyle = '#fff'
            ctx.fillRect(20 + frame * 25, 80, 40, 40)
            await new Promise(resolve => setTimeout(resolve, 95))
        }
        recorder.stop()
        await stopped
        stream.getTracks().forEach(track => track.stop())
        const form = new FormData()
        form.append('file', new Blob(chunks, { type: 'video/webm' }), 'training.webm')
        form.append('purpose', 'lesson_video')
        return (await window.axios.post('/api/v1' + studio + '/uploads', form)).data
    }, studio)
    const media = (page, source) => page.evaluate(async src => {
        const r = await fetch(src, { cache: 'no-store', headers: { Accept: 'application/json' } })
        return r.status
    }, source)
    expect(await media(tutor, video.url)).toBe(200)
    expect(await media(learner, video.url)).toBe(403)
    expect([403, 404]).toContain((await request.get('/storage/' + video.path)).status())
    const section = (await api(tutor, 'get', path)).sections[0].id
    const update = (lesson, fields) => api(tutor, 'put', studio + '/lessons/' + lesson.id, {
        title: lesson.title, learning_course_section_id: section, type: 'video', content: lesson.content, ...fields,
    })
    await update(intro, { video_url: video.url })
    await update(later, { unlock_after_days: 1 })
    await learner.goto(url)
    await expect(button(learner, 'Kostenlos einschreiben')).toBeVisible()
    expect(await media(learner, video.url)).toBe(403)
    const enrollment = await api(tutor, 'post', studio + '/enrollments', { email: 'sportler@airmius.test' }, 201)
    const confirmation = studio + '/enrollments/' + enrollment.id + '/participation-confirmation'
    expect((await api(tutor, 'get', confirmation)).participation.confirmed).toBe(true)
    await api(learner, 'get', confirmation, undefined, 403)
    await learner.reload()
    const room = await openIntro(learner)
    const screen = room.locator('video')
    await expect.poll(() => screen.evaluate(el => el.videoWidth)).toBe(480)
    await screen.evaluate(el => { el.muted = true; return el.play() })
    await expect.poll(() => screen.evaluate(el => el.currentTime)).toBeGreaterThan(0.1)
    await screen.evaluate(el => el.pause())
    expect(await screen.evaluate(el => el.paused && !el.ended)).toBe(true)
    await snapshot(learner, screen, 'T14-03-playback')
    const synced = learner.waitForResponse(r => r.request().method() === 'PUT' && r.url().endsWith('/progress'))
    await screen.evaluate(el => el.play())
    expect((await (await synced).json()).watch_seconds).toBeGreaterThanOrEqual(1)
    await button(room, 'Lektion abschließen').click()
    await expect(button(room, 'Lektion abgeschlossen')).toBeDisabled()
    await learner.reload()
    await openIntro(learner)
    await expect(button(room, 'Lektion abgeschlossen')).toBeDisabled()
    const state = await detail()
    expect(state.sections[0].lessons[0]).toMatchObject({ completed: true, video_url: video.url })
    expect(state.sections[0].lessons[0].watch_seconds).toBeGreaterThanOrEqual(1)
    expect(state.sections[0].lessons[1]).toMatchObject({ locked: true, content: null })
    await api(learner, 'put', path + '/lessons/' + later.id + '/complete', {}, 403)

    // Start with empty cookies, storage and cache on a different screen size.
    const mobile = learner.viewportSize().width > 768
    const second = await browser.newPage({
        baseURL, serviceWorkers: 'block', isMobile: mobile, hasTouch: mobile,
        viewport: mobile ? { width: 390, height: 844 } : { width: 1440, height: 900 },
    })
    try {
        await sessions.signInLearner(second)
        await second.goto(url)
        const otherRoom = await openIntro(second)
        await expect(button(otherRoom, 'Lektion abgeschlossen')).toBeDisabled()
        const otherLessons = (await api(second, 'get', path)).sections[0].lessons
        expect(otherLessons[0]).toMatchObject({ completed: true, watch_seconds: state.sections[0].lessons[0].watch_seconds })
        expect(otherLessons[1]).toMatchObject({ locked: true, content: null })
        await api(second, 'put', path + '/lessons/' + later.id + '/complete', {}, 403)
    } finally {
        await second.close()
    }
    await tutor.goto('/learning/studio?course=' + course.id + '&panel=students&locale=de')
    await button(tutor.locator('#learning-studio-panel-students'), 'Deaktivieren').click()
    await Promise.all([
        tutor.waitForResponse(r => r.request().method() === 'PUT' && r.url().endsWith('/revoke')),
        button(tutor, 'Deaktivieren').last().click(),
    ])
    expect((await api(tutor, 'get', confirmation)).participation.confirmed).toBe(false)
    expect(await media(learner, video.url)).toBe(403)
    expect(await media(tutor, video.url)).toBe(200)
    expect((await detail()).can_use_learning_room).toBe(false)
    await api(learner, 'post', path + '/enroll', {}, 403)
    await learner.goto(url)
    await expect(button(learner, 'Zum Lernraum')).toHaveCount(0)
    await expect(learner.locator('video')).toHaveCount(0)
    await snapshot(learner, learner.getByRole('heading', { name: course.title }), 'T14-09-revoked')
})

test('T14-02 access to the paid course starts once on local payment confirmation', async ({ sessions }) => {
    const { learner, seed } = sessions
    const course = await seed('seed-learning-paid', 'BROWSER_QA_COURSE=')
    const path = '/learning/courses/' + course.id
    const confirm = () => seed('confirm-learning', 'BROWSER_QA_PAID=', String(course.order_id))
    await learner.goto('/e-learning/courses/' + course.id + '?locale=de')
    await expect(button(learner, 'Kurs kaufen')).toBeVisible()
    await expect(learner.getByText(/49,00/).first()).toBeVisible()
    await api(learner, 'post', path + '/enroll', {}, 403)
    expect((await api(learner, 'get', path)).can_use_learning_room).toBe(false)
    const paid = await confirm()
    expect(paid).toMatchObject({ status: 'completed', orders: 1, course_id: course.id })
    expect(await confirm()).toEqual(paid)
    await learner.reload()
    await openIntro(learner)
    expect((await api(learner, 'get', path)).enrollment.id).toBe(paid.enrollment_id)
    await learner.goto('/learning/my-courses?locale=de')
    await expect(learner.locator('article').filter({ hasText: course.title })).toHaveCount(1)
})
