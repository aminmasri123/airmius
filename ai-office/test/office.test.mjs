import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { join } from 'node:path';
import { existsSync } from 'node:fs';
import { mkdir, mkdtemp, readFile, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { execFileSync } from 'node:child_process';
import { launchBrowser } from '../src/browser.mjs';
import { runBrief, testOffice } from './support.mjs';
import { openStore } from '../src/store.mjs';
import { airmiusJobs, firstHandbookId } from '../src/airmius.mjs';
import { createCanva } from '../src/canva.mjs';

const disconnected = { status: async () => ({ available: false, message: 'Codex nicht verbunden (Testprofil)' }) };

const workspaceRoot = fileURLToPath(new URL('../../', import.meta.url));
const workspacePlaywright = join(workspaceRoot, 'node_modules', '@playwright', 'test', 'cli.js');

test('Airmius PDF browser profiles select runnable tests', { skip: !existsSync(workspacePlaywright) }, () => {
  for (const profile of airmiusJobs.filter(job => job.id.startsWith('pdf-qa-') && job.type === 'browser')) {
    const listing = execFileSync(process.execPath, [
      workspacePlaywright, 'test', 'tests/Browser/' + profile.file,
      '--project=desktop', '--grep', profile.grep, '--list'
    ], { cwd: workspaceRoot, encoding: 'utf8' });
    assert.match(listing, /Total: [1-9]\d* tests? in 1 file/, profile.id);
  }
});

test('authenticated desk: origin checks, local project boundary, and stop gate', async t => {
  const office = await testOffice(t, { provider: disconnected });
  assert.equal((await fetch(office.origin + '/api/state')).status, 401);
  assert.equal((await fetch(office.origin + '/api/events')).status, 401);
  assert.equal((await office.call('/api/stop', { stopped: true }, { Origin: 'http://example.test' })).status, 403);
  const bad = await office.call('/api/projects', { name: 'External', target: 'https://example.test', expected: 'Title', authorized: true });
  assert.equal(bad.status, 400);
  await office.request('/api/projects', { name: 'Local QA', target: 'http://127.0.0.1:43032/', expected: 'Title', authorized: false }, 400);
  await office.request('/api/stop', { stopped: true });
  const rejected = await office.call('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'manual' });
  assert.equal(rejected.status, 409);
  await office.request('/api/stop', { stopped: false });
  await office.request('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'assisted' }, 409);
});

test('real Chromium workflow persists failure, approval, source change, retest and evidence', async t => {
  const office = await testOffice(t, { provider: disconnected });
  const run = await office.request('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'manual' }, 201);
  const duplicate = await office.call('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'manual' });
  assert.equal(duplicate.status, 409);
  const failing = await office.waitFor(run.id, 'fix-assignment');
  assert.deepEqual(failing.run.results.map(result => result.passed), [false, false]);
  assert.equal(failing.run.bug.status, 'confirmed');
  const file = join(office.root, 'runs', run.id, 'project', 'index.html');
  assert.match(await readFile(file, 'utf8'), /type="button" id="add-note"/);
  await office.request(`/api/runs/${run.id}/approve-fix`, {}, 409);
  await office.request(`/api/runs/${run.id}/assign-fix`, {});
  const proposed = await office.waitFor(run.id, 'fix-approval');
  assert.match(proposed.run.proposal.after, /type="submit"/);
  assert.match(await readFile(file, 'utf8'), /type="button" id="add-note"/);
  await office.request(`/api/runs/${run.id}/approve-fix`, {});
  const completed = await office.waitFor(run.id, 'completed');
  assert.deepEqual(completed.run.results.map(result => result.passed), [false, false, true]);
  assert.equal(completed.run.bug.status, 'resolved');
  assert.equal(completed.run.bug.id, failing.run.bug.id);
  assert.match(await readFile(file, 'utf8'), /type="submit" id="add-note"/);
  assert.ok(completed.events.some(event => event.type === 'terminal' && event.exitCode === 0));
  const screenshot = completed.events.findLast(event => event.type === 'frame');
  assert.equal((await office.call(`/api/runs/${run.id}/artifacts/${screenshot.file}`)).headers.get('content-type'), 'image/png');
  const trace = completed.events.findLast(event => event.type === 'trace');
  assert.equal((await office.call(`/api/runs/${run.id}/artifacts/${trace.file}`)).headers.get('content-type'), 'application/zip');
  assert.equal((await fetch(`${office.origin}/api/runs/${run.id}/artifacts/${trace.file}`)).status, 401);
  assert.match(await (await office.call(`/api/runs/${run.id}/report`)).text(), /Korrektur unabhängig bestätigt/);
  const persisted = openStore(join(office.root, 'office.sqlite'));
  try { assert.equal(persisted.run(run.id).status, 'completed'); } finally { persisted.close(); }
  const repeated = await office.request('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'manual' }, 201);
  const reopened = await office.waitFor(repeated.id, 'fix-assignment');
  assert.equal(reopened.run.bug.id, failing.run.bug.id);
  assert.equal(reopened.run.bug.occurrences, 2);
});

test('real local target is bound to the approved origin and external redirects are blocked', async t => {
  let forbiddenRequests = 0;
  const forbidden = createServer((req, res) => { ++forbiddenRequests; res.end('unexpected'); });
  const target = createServer((req, res) => {
    if (req.url === '/redirect') {
      res.writeHead(302, { Location: `http://127.0.0.1:${forbidden.address().port}/` }).end();
    } else res.writeHead(200, { 'Content-Type': 'text/html' }).end('<!doctype html><h1>Local QA project</h1>');
  });
  for (const server of [forbidden, target]) {
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    t.after(() => { server.close(); server.closeAllConnections(); });
  }
  const office = await testOffice(t, { provider: disconnected });
  const project = url => ({ name: 'Local QA', target: `http://127.0.0.1:${target.address().port}${url}`,
    expected: 'Local QA project', authorized: true });
  const allowed = await office.request('/api/projects', project('/'), 201);
  const run = await office.request('/api/runs', { projectId: allowed.id, brief: runBrief, mode: 'manual' }, 201);
  await office.waitFor(run.id, 'completed');
  const redirected = await office.request('/api/projects', project('/redirect'), 201);
  const blocked = await office.request('/api/runs', { projectId: redirected.id, brief: runBrief, mode: 'manual' }, 201);
  await office.waitFor(blocked.id, 'blocked');
  assert.equal(forbiddenRequests, 0);
});

test('emergency stop aborts active work and requires explicit release', async t => {
  const provider = {
    status: async () => ({ available: true, message: 'Testadapter' }),
    run: ({ signal }) => new Promise((resolve, reject) => {
      if (signal.aborted) reject(signal.reason);
      else signal.addEventListener('abort', () => reject(signal.reason), { once: true });
    })
  };
  const office = await testOffice(t, { provider });
  const run = await office.request('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'assisted' }, 201);
  await office.request('/api/stop', { stopped: true });
  await office.waitFor(run.id, 'cancelled');
  assert.equal((await office.request('/api/state')).stopped, true);
  await office.request('/api/stop', { stopped: false });
  assert.equal((await office.request('/api/state')).stopped, false);
});

test('Chromium interface and evidence controls work at desktop, tablet and phone sizes', async t => {
  const office = await testOffice(t, { provider: disconnected });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  for (const [width, height] of [[1440, 900], [768, 1024], [390, 844]]) {
    const page = await browser.newPage({ viewport: { width, height }, reducedMotion: 'reduce' });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(`${office.origin}/#${office.ownerKey}`);
    await page.getByRole('heading', { name: 'Virtuelles Büro' }).waitFor();
    await page.getByText('Live verbunden').waitFor();
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    assert.notEqual(await page.locator('.floor-canvas').evaluate(canvas => canvas.getContext('2d').getImageData(25, 30, 1, 1).data[3]), 0);
    assert.equal(await page.evaluate(() => location.hash), '');
    await page.getByRole('button', { name: 'Benjamin, Web-Tester', exact: true }).click();
    await page.getByRole('button', { name: 'Browser', exact: true }).click();
    await page.getByText('Browserbilder erscheinen während eines Browserlaufs bei Benjamin.').waitFor();
    await page.getByRole('button', { name: 'Vergrößern' }).click();
    await page.getByText('125%', { exact: true }).waitFor();
    await page.getByRole('button', { name: 'Verkleinern' }).click();
    if (width === 1440) {
      await page.getByRole('button', { name: 'Vollbild umschalten' }).click();
      await page.waitForFunction(() => document.fullscreenElement?.classList.contains('floor'));
      await page.getByRole('button', { name: 'Vollbild umschalten' }).click();
      await page.waitForFunction(() => !document.fullscreenElement);
    }
    await page.getByRole('button', { name: 'Neuer Auftrag' }).click();
    await page.getByRole('dialog').waitFor();
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'hidden' });
    if (width === 1440 && process.env.AI_OFFICE_PREVIEW_PATH) {
      await page.getByRole('button', { name: 'Orion, Projektmanager', exact: true }).click();
      await page.screenshot({ path: process.env.AI_OFFICE_PREVIEW_PATH, fullPage: true });
    }
    assert.deepEqual(errors, []);
    await page.close();
  }
});

test('operator can approve, retest and retrieve real evidence in the browser interface', async t => {
  const office = await testOffice(t, { provider: disconnected });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('button', { name: 'Neuer Auftrag' }).click();
  await page.getByRole('button', { name: 'Auftrag starten' }).click();
  await page.getByRole('button', { name: 'Aufträge & Tests' }).click();
  await page.getByRole('button', { name: 'Leo zuweisen' }).click({ timeout: 20_000 });
  await page.getByRole('button', { name: 'Korrektur freigeben' }).click();
  await page.getByText('Abgeschlossen', { exact: true }).waitFor({ timeout: 20_000 });
  await page.getByText('Wiederholungstest', { exact: true }).waitFor();
  await page.getByRole('link', { name: 'Bericht laden' }).waitFor();
  assert.ok(await page.getByRole('link', { name: 'Screenshot' }).count() >= 3);
  await page.getByRole('button', { name: 'Büro', exact: true }).click();
  await page.getByRole('button', { name: 'Benjamin, Web-Tester', exact: true }).click();
  await page.getByRole('button', { name: 'Browser', exact: true }).click();
  await page.getByRole('img', { name: 'Notiz in der Liste sichtbar' }).waitFor();
  await page.getByRole('button', { name: 'Leo, Entwickler', exact: true }).click();
  await page.getByRole('button', { name: 'Terminal', exact: true }).click();
  await page.getByText('node --check notes.mjs', { exact: true }).waitFor();
});

test('Airmius archive, automatic assignment and Canva test-to-editor handoff', async t => {
  const runtime = fileURLToPath(new URL('../.runtime/', import.meta.url));
  const root = await mkdtemp(join(runtime, 'test-'));
  const oldRun = '9dfce125-e20e-4e8c-ae34-6fe5140a839d';
  const persisted = openStore(join(root, 'office.sqlite'));
  persisted.change({ id: oldRun, projectId: 'lumen', brief: runBrief, mode: 'manual', status: 'completed', results: [] });
  persisted.close();
  const workspaceRoot = fileURLToPath(new URL('../../', import.meta.url));
  const jobsRun = [];
  const office = await testOffice(t, {
    root, provider: disconnected, workspaceRoot,
    workspaceJobRunner: async ({ job, emit }) => {
      jobsRun.push(job.id);
      emit('test', 'Prüfereignis des isolierten Testadapters', { passed: true });
      return { passed: true, results: [] };
    }
  });
  const state = await office.request('/api/state');
  assert.deepEqual(state.projects.map(project => project.id), ['airmius']);
  assert.equal(state.runs.length, 1);
  assert.equal(state.runs[0].id, firstHandbookId);
  assert.equal(state.runs[0].status, 'draft');
  const pdfProfiles = state.jobs.filter(job => job.id.startsWith('pdf-qa-'));
  assert.deepEqual(pdfProfiles.map(({ id, agent }) => [id, agent]), [
    ['pdf-qa-login', 'benjamin'],
    ['pdf-qa-onboarding', 'athlete-qa'],
    ['pdf-qa-training', 'trainer-qa'],
    ['pdf-qa-finance', 'sponsor-qa'],
    ['pdf-qa-moderation', 'benjamin'],
    ['pdf-qa-family', 'athlete-qa']
  ]);
  assert.match(pdfProfiles.find(job => job.id === 'pdf-qa-finance').limit, /Gerätewechsel/);
  assert.ok(['athlete-qa', 'trainer-qa', 'sponsor-qa', 'ux', 'ui', 'webdev', 'appdev', 'eva']
    .every(id => state.people.some(person => person.id === id)));
  assert.equal((await office.request(`/api/runs/${oldRun}`)).project.archived, true);
  await office.request('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'manual' }, 400);
  await office.request('/api/runs', { projectId: 'airmius', brief: runBrief, job: 'free-command' }, 400);
  await office.request('/api/team/eva/rename', { name: 'Anika' });
  const editor = await office.request('/api/team', { name: 'Testredaktion', roleId: 'eva' }, 201);
  await office.request('/api/runs', { projectId: 'airmius', job: 'handbook', brief: runBrief, assignee: 'sponsor-qa' }, 409);
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('button', { name: 'Anika, Handbuch und Dokumentation', exact: true }).click();
  await page.getByRole('button', { name: 'Auftrag öffnen' }).click();
  await page.getByRole('button', { name: 'Handbuchtest starten' }).click();
  await page.getByRole('link', { name: 'Handbuch in Canva öffnen' }).waitFor();
  await page.getByText('Canva-Fortsetzung offen', { exact: true }).waitFor();
  const firstReview = await office.waitFor(firstHandbookId, 'handbook-review');
  assert.equal(firstReview.run.assignee, 'eva');
  assert.equal(firstReview.run.agent, 'eva');
  assert.ok(firstReview.events.some(event => event.type === 'test' && event.agent === 'sponsor-qa'));
  await page.getByText('Handbuchverantwortung · Anika', { exact: true }).waitFor();
  await page.getByText('Vorprüfung · Amelia', { exact: true }).waitFor();
  await office.request(`/api/runs/${firstHandbookId}/confirm-handbook`, {}, 400);
  await page.getByRole('button', { name: 'Speicherung in Canva bestätigen' }).click();
  await page.getByText('Abgeschlossen', { exact: true }).waitFor();

  await page.setViewportSize({ width: 390, height: 844 });
  const runsNav = page.getByRole('navigation').getByRole('button', { name: 'Aufträge & Tests' });
  await page.getByRole('button', { name: 'Einzelprüfung' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Prüfprofil').selectOption('handbook');
  await dialog.getByText('Vorprüfung durch Amelia', { exact: false }).waitFor();
  const select = dialog.getByLabel('Handbuchverantwortung');
  assert.deepEqual(await select.locator('option').allTextContents(), ['Automatisch zuweisen', 'Anika', 'Testredaktion']);
  await select.selectOption(editor.id);
  await dialog.getByRole('button', { name: 'Auftrag starten' }).click();
  await dialog.waitFor({ state: 'hidden' });
  await runsNav.click();
  await page.getByText('Handbuchverantwortung · Testredaktion', { exact: true }).waitFor();
  const handbook = (await office.request('/api/state')).runs.find(run => run.assignee === editor.id);
  assert.equal((await office.waitFor(handbook.id, 'handbook-review')).run.agent, editor.id);

  await page.getByRole('button', { name: 'Einzelprüfung' }).click();
  await dialog.getByLabel('Prüfprofil').selectOption('web-qa');
  await dialog.getByLabel('Auftragstext', { exact: true }).fill('Prüfe ein synthetisches Ehrenamtsangebot.');
  await dialog.getByText('Gastweiterleitung, Sportleranmeldung und Zugriff auf die Vereinsverwaltung.').waitFor();
  await dialog.getByRole('button', { name: 'Auftrag starten' }).click();
  await dialog.waitFor({ state: 'hidden' });
  await runsNav.click();
  await page.getByText('Zugewiesen an · Benjamin', { exact: true }).waitFor();
  const webCheck = (await office.request('/api/state')).runs.find(run => run.job === 'web-qa');
  assert.equal((await office.waitFor(webCheck.id, 'completed')).run.assignee, 'benjamin');
  await page.getByText('Prüfprofil bestanden', { exact: true }).waitFor();
  await page.getByText('Prüfprofil · Web-Grundfunktionen prüfen', { exact: true }).waitFor();
  const report = await (await office.call(`/api/runs/${webCheck.id}/report`)).text();
  assert.match(report, /## Prüfprofil\s+Web-Grundfunktionen prüfen/);
  assert.match(report, /Gastweiterleitung, Sportleranmeldung und Zugriff/);

  await page.getByRole('button', { name: 'Einzelprüfung' }).click();
  await dialog.getByLabel('Prüfprofil').selectOption('volunteer-offer');
  await dialog.getByText(/Für Mitgliederangebote gibt es ein eigenes Prüfprofil/).waitFor();
  await dialog.getByRole('button', { name: 'Auftrag starten' }).click();
  await dialog.waitFor({ state: 'hidden' });
  await runsNav.click();
  await page.getByText('Prüfprofil · Ehrenamtsangebot und Bewerbungen prüfen', { exact: true }).waitFor();
  assert.deepEqual(jobsRun, ['handbook', 'handbook', 'web-qa', 'volunteer-offer']);
});

test('project lead opens by default, honors named workers, and verifies the approved change', async t => {
  const runtime = fileURLToPath(new URL('../.runtime/', import.meta.url));
  const workspaceRoot = await mkdtemp(join(runtime, 'project-lead-checkout-'));
  execFileSync('git', ['init', '-q'], { cwd: workspaceRoot, windowsHide: true });
  const backend = 'app/Support/OfficeExample.mjs';
  const frontend = 'resources/js/office-example.mjs';
  const initial = "export const audience = 'public';";
  const changed = "export const audience = 'members';";
  for (const file of [backend, frontend]) {
    await mkdir(join(workspaceRoot, file, '..'), { recursive: true });
    await writeFile(join(workspaceRoot, file), initial + '\n');
  }
  const received = [];
  const checks = [];
  const plan = {
    summary: 'Die Zuständigkeiten für Mitglieder und Gäste prüfen.',
    question: '', open: [],
    checks: [
      { profile: 'volunteer-offer', purpose: 'Öffentliche Bewerbung erneut prüfen. '.repeat(35), assignee: null },
      { profile: 'sportler', purpose: '', assignee: 'Ilias' }
    ],
    changes: [
      { role: 'leo', condition: 'failed-checks', brief: 'Die Zielgruppe im Test-Backend speichern.', files: ['OfficeExample.mjs'] },
      { role: 'webdev', condition: 'always', brief: 'Die Zielgruppe in der Testoberfläche abbilden.', files: [frontend], assignee: 'Tessa' }
    ]
  };
  const office = await testOffice(t, {
    workspaceRoot,
    provider: {
      status: async () => ({ available: true, message: 'Testadapter' }),
      async run({ prompt, schema, textOnly }) {
        assert.equal(textOnly, true);
        received.push(prompt);
        if (schema.endsWith('project-plan-schema.json')) {
          assert.doesNotMatch(prompt, /export const audience/);
          assert.match(prompt, /"name":"Ilias","roleId":"athlete-qa"/);
          assert.match(prompt, /"name":"Tessa","roleId":"webdev"/);
          assert.doesNotMatch(prompt, /"name":"Ethan"/);
          if (received.length === 1) return JSON.stringify({ ...plan, question: 'Wer darf sich bewerben?' });
          assert.match(prompt, /Aktive Mitglieder/);
          return JSON.stringify(plan);
        }
        const path = prompt.includes(frontend) ? frontend : backend;
        const other = path === frontend ? backend : frontend;
        assert.ok(prompt.includes(path));
        assert.ok(!prompt.includes(other));
        return JSON.stringify({ summary: 'Synthetische Änderung', edits: [{ path, find: initial, replace: changed }] });
      }
    },
    workspaceJobRunner: async ({ job, emit }) => {
      checks.push(job.id);
      const after = await readFile(join(workspaceRoot, frontend), 'utf8');
      const passed = job.id !== 'volunteer-offer' || after.includes(changed);
      const result = { phase: 'synthetic', expected: job.title, observed: 'Testadapter', passed };
      emit('test', job.title, result);
      return { passed, results: [result] };
    }
  });
  await office.request('/api/team/orion/rename', { name: 'Salvatore' });
  await office.request('/api/team', { name: 'Ilias', roleId: 'athlete-qa' }, 201);
  await office.request('/api/team', { name: 'Tessa', roleId: 'webdev' }, 201);
  const goal = { mode: 'project-lead', projectId: 'airmius',
    brief: 'Prüfe und verbessere das synthetische Ehrenamt. Ilias prüft die Mitgliederrolle. Tessa entwickelt die Oberfläche.' };
  await office.request('/api/runs', goal, 400);
  assert.equal(received.length, 0);

  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('button', { name: 'Neuer Auftrag', exact: true }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('heading', { name: 'Neuer Airmius-Projektauftrag' }).waitFor();
  assert.equal(await dialog.getByLabel('Prüfprofil', { exact: true }).count(), 0);
  assert.equal(await dialog.getByLabel('Projektleitung').locator('option:checked').textContent(), 'Salvatore');
  await dialog.getByRole('button', { name: 'Dialog schließen' }).click();
  for (const [width, height] of [[1440, 900], [768, 1024], [390, 844]]) {
    await page.setViewportSize({ width, height });
    await page.getByRole('button', { name: 'Einzelprüfung', exact: true }).click();
    await dialog.getByLabel('Prüfprofil').selectOption('volunteer-members');
    await dialog.getByLabel('Auftragstext', { exact: true }).fill(goal.brief);
    await dialog.getByRole('button', { name: 'Zum Projektauftrag wechseln' }).click();
    const projectGoal = dialog.getByLabel('Auftragstext', { exact: true });
    assert.equal(await projectGoal.inputValue(), goal.brief);
    assert.equal(await projectGoal.evaluate(input => document.activeElement === input), true);
    const manager = dialog.getByLabel('Projektleitung');
    assert.equal(await manager.locator('option:checked').textContent(), 'Salvatore');
    assert.equal(await dialog.getByRole('button', { name: 'Projektauftrag starten' }).isEnabled(), false);
    if (width !== 390) await dialog.getByRole('button', { name: 'Dialog schließen' }).click();
  }
  assert.equal(received.length, 0);
  await dialog.getByRole('checkbox', { name: /Auftragstext, Prüfprofile und Rollen .* zur Planung an Codex senden/ }).check();
  await dialog.getByRole('button', { name: 'Projektauftrag starten' }).click();
  await page.getByLabel('Wer darf sich bewerben?').fill('Aktive Mitglieder');
  assert.deepEqual(checks, []);
  await page.getByRole('button', { name: 'Antwort an Codex senden' }).click();
  const project = (await office.request('/api/state')).runs.find(run => run.mode === 'project-lead');
  assert.equal(project.assigneeName, 'Salvatore');
  let detail = await office.waitFor(project.id, 'source-approval');
  assert.deepEqual(checks, ['volunteer-offer', 'sportler']);
  assert.ok(detail.run.projectPlan.checks[0].purpose.endsWith('…'));
  assert.equal(detail.run.projectPlan.checks[1].purpose, 'Sportler und Teammitglied prüfen');
  assert.deepEqual(detail.run.files.map(file => file.path), [backend]);
  assert.equal(detail.run.projectChanges[0].worker, 'Leo');
  await office.request(`/api/runs/${project.id}/send-development`, { candidateId: detail.run.candidateId }, 400);
  await office.request(`/api/runs/${project.id}/send-development`, { authorized: true, candidateId: 'old' }, 409);

  for (const [file, worker] of [[backend, 'Leo'], [frontend, 'Tessa']]) {
    detail = await office.waitFor(project.id, 'source-approval');
    assert.deepEqual(detail.run.files.map(item => item.path), [file]);
    assert.ok(detail.run.projectChanges.some(item => item.status === 'source-approval' && item.worker === worker));
    await page.getByRole('button', { name: 'Ausgewählte Quellen an Codex senden' }).click();
    detail = await office.waitFor(project.id, 'development-review');
    assert.equal(await readFile(join(workspaceRoot, file), 'utf8'), initial + '\n');
    await office.request(`/api/runs/${project.id}/apply-development`, {
      approved: true, candidateId: detail.run.candidateId, patchHash: 'old'
    }, 409);
    await page.getByRole('button', { name: 'Diff ansehen' }).click();
    await page.getByRole('button', { name: 'Diff lokal übernehmen' }).click();
  }
  await page.getByText('Projektprüfungen bestanden', { exact: true }).waitFor();
  const complete = await office.waitFor(project.id, 'completed');
  assert.deepEqual(checks, ['volunteer-offer', 'sportler', 'webdev', 'volunteer-offer', 'sportler']);
  assert.deepEqual(complete.run.projectChecks.map(item => item.status), ['failed', 'passed', 'passed', 'passed', 'passed']);
  assert.ok(complete.run.projectChanges.every(item => item.status === 'applied'));
  assert.equal(new Set(complete.run.results.map(item => item.phase)).size, 5);
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
  const report = await (await office.call(`/api/runs/${project.id}/report`)).text();
  assert.match(report, /Salvatore/);
  assert.match(report, /Benjamin · Ausgangsprüfung/);
  assert.match(report, /Ilias · Nachprüfung/);
});

test('project start can refresh Codex login without losing the draft or sending the goal', async t => {
  const workspaceRoot = fileURLToPath(new URL('../../', import.meta.url));
  let probes = 0;
  let sent = 0;
  const office = await testOffice(t, {
    workspaceRoot,
    provider: {
      async status() {
        const available = ++probes > 1;
        return { available, message: available ? 'ChatGPT-Anmeldung erkannt' : 'Codex-CLI konnte nicht gestartet werden' };
      },
      async run() {
        sent++;
        return JSON.stringify({ summary: 'Synthetische Prüfung', question: 'Welches Verhalten ist gewünscht?', checks: [], changes: [], open: [] });
      }
    }
  });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('button', { name: 'Neuer Auftrag', exact: true }).click();
  const dialog = page.getByRole('dialog');
  const draft = 'Prüfe die Anlegung eines Ehrenamtsangebots im synthetischen Testprojekt.';
  await dialog.getByLabel('Auftragstext', { exact: true }).fill(draft);
  const start = dialog.getByRole('button', { name: 'Projektauftrag starten' });
  assert.equal(await start.isEnabled(), false);
  await dialog.getByRole('button', { name: 'Codex-Verbindung prüfen' }).click();
  await dialog.getByRole('status').getByText('ChatGPT-Anmeldung erkannt').waitFor();
  assert.equal(await dialog.getByLabel('Auftragstext', { exact: true }).inputValue(), draft);
  assert.equal(await start.isEnabled(), false);
  assert.equal(probes, 2);
  assert.equal(sent, 0);
  await dialog.getByRole('checkbox', { name: /Auftragstext, Prüfprofile und Rollen .* zur Planung an Codex senden/ }).check();
  await start.click();
  await page.getByLabel('Welches Verhalten ist gewünscht?').waitFor();
  assert.equal(sent, 1);
});

test('project lead can replan uncovered acceptance points and retain earlier evidence', async t => {
  const workspaceRoot = fileURLToPath(new URL('../../', import.meta.url));
  let planned = 0;
  let executions = 0;
  const office = await testOffice(t, {
    workspaceRoot,
    provider: {
      status: async () => ({ available: true }),
      async run() {
        planned++;
        return JSON.stringify({
          summary: 'Zugriff auf das Mitgliederangebot prüfen.',
          question: '',
          open: planned === 1 ? [{ text: 'Prüfung der Sichtbarkeit steht aus.', condition: 'always' }] :
            [{ text: 'Bei einer übernommenen Änderung bitte erneut prüfen.', condition: 'after-change' }],
          checks: [{ profile: 'volunteer-members', purpose: 'Mitgliederangebot prüfen.' }],
          changes: [{ role: 'leo', brief: 'Bestätigten Fehler im Beispiel beheben.', files: ['Example.php'], condition: 'failed-checks' }]
        });
      }
    },
    workspaceJobRunner: async ({ job }) => {
      const passed = ++executions > 1;
      return { passed, results: [{ phase: 'synthetic', passed, inconclusive: !passed, expected: job.title, observed: 'Testadapter' }] };
    }
  });
  const run = await office.request('/api/runs', {
    mode: 'project-lead', projectId: 'airmius', brief: 'Prüfe die Sichtbarkeit eines Mitgliederangebots.', authorized: true
  }, 201);
  const interrupted = await office.waitFor(run.id, 'blocked');
  assert.equal(interrupted.run.projectChecks[0].status, 'inconclusive');
  assert.deepEqual(interrupted.run.projectChanges, []);
  await office.request(`/api/runs/${run.id}/resume-project`, {});
  const before = await office.waitFor(run.id, 'project-open');
  await office.request(`/api/runs/${run.id}/replan-project`, {}, 400);
  await office.request(`/api/runs/${run.id}/replan-project`, { authorized: true });
  const after = await office.waitFor(run.id, 'completed');
  assert.equal(after.run.results.length, 3);
  assert.equal(after.run.results[0].phase, before.run.results[0].phase);
  assert.notEqual(after.run.results[2].phase, before.run.results[1].phase);
  assert.deepEqual(after.run.projectPlan.open, []);
  assert.deepEqual(after.run.projectPlan.followUps.map(item => item.condition), ['after-change']);
});

test('project lead requests a local path correction without sending source text', async t => {
  const runtime = fileURLToPath(new URL('../.runtime/', import.meta.url));
  const workspaceRoot = await mkdtemp(join(runtime, 'project-paths-'));
  execFileSync('git', ['init', '-q'], { cwd: workspaceRoot, windowsHide: true });
  const allowed = 'resources/js/example.mjs';
  await mkdir(join(workspaceRoot, 'resources', 'js'), { recursive: true });
  await writeFile(join(workspaceRoot, allowed), "export const example = 'synthetic';\n");
  let calls = 0;
  const office = await testOffice(t, {
    workspaceRoot,
    provider: {
      status: async () => ({ available: true }),
      async run({ prompt }) {
        calls++;
        if (prompt.includes('Hanna')) {
          return JSON.stringify({
            summary: 'Die Profilzuweisung prüfen.', question: '', open: [], changes: [],
            checks: [{ profile: 'volunteer-members', purpose: 'Mitglieder sehen das Angebot.', assignee: 'Hanna' }]
          });
        }
        return JSON.stringify({
          summary: 'Ordne eine Datei für die synthetische Oberfläche zu.', question: '', checks: [],
          open: ['Funktionstest fehlt.'], changes: [
            { role: 'webdev', brief: 'Beschriftung verbessern.', files: ['NichtGefunden.mjs'], condition: 'always' }
          ],
        });
      }
    }
  });
  const run = await office.request('/api/runs', {
    mode: 'project-lead', projectId: 'airmius', brief: 'Verbessere die Beispieloberfläche.', authorized: true,
  }, 201);
  const correction = await office.waitFor(run.id, 'project-source-question');
  assert.match(correction.run.sourceIssue.message, /0 Treffer/);
  await office.request(`/api/runs/${run.id}/resolve-project-sources`, { paths: '../.env' });
  const denied = await office.waitFor(run.id, 'project-source-question');
  assert.match(denied.run.sourceIssue.message, /außerhalb des zugelassenen Bereichs/);
  await office.request(`/api/runs/${run.id}/resolve-project-sources`, { paths: allowed });
  assert.deepEqual((await office.waitFor(run.id, 'source-approval')).run.files.map(file => file.path), [allowed]);
  assert.equal(calls, 1);
  await office.request('/api/team', { name: 'Hanna', roleId: 'trainer-qa' }, 201);
  const mismatched = await office.request('/api/runs', {
    mode: 'project-lead', projectId: 'airmius', brief: 'Hanna prüft das Ehrenamtsangebot für Mitglieder.', authorized: true,
  }, 201);
  const question = await office.waitFor(mismatched.id, 'project-question');
  assert.match(question.run.projectPlan.question, /Wer soll „Ehrenamtsangebot für Vereinsmitglieder prüfen“ übernehmen/);
  assert.deepEqual(question.run.projectChecks, []);
});

test('employee management assigns new roles and retains renamed and archived employees across restarts', async t => {
  const workspaceRoot = fileURLToPath(new URL('../../', import.meta.url));
  const office = await testOffice(t, {
    workspaceRoot, provider: disconnected,
    workspaceJobRunner: async ({ job, emit }) => {
      emit('test', job.title, { passed: true });
      return { passed: true, results: [] };
    }
  });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('navigation').getByRole('button', { name: 'Mitarbeiter' }).click();
  await page.getByRole('button', { name: 'Mitarbeiter hinzufügen' }).click();
  await page.getByLabel('Name', { exact: true }).fill('Noa Neu');
  await page.getByLabel('Rolle', { exact: true }).selectOption('athlete-qa');
  await page.getByRole('button', { name: 'Speichern', exact: true }).click();
  await page.getByRole('button', { name: 'Noa Neu umbenennen' }).click();
  await page.getByLabel('Name', { exact: true }).fill('Noa Test');
  await page.getByRole('button', { name: 'Speichern', exact: true }).click();
  await page.getByRole('button', { name: 'Noa Test löschen' }).waitFor();
  const member = (await office.request('/api/state')).people.find(person => person.name === 'Noa Test');
  await office.request('/api/team', { roleId: 'ux', name: 'noa test' }, 409);
  const run = await office.request('/api/runs', { projectId: 'airmius', job: 'sportler', brief: runBrief, assignee: member.id }, 201);
  assert.equal((await office.waitFor(run.id, 'completed')).run.assigneeName, 'Noa Test');
  await page.getByRole('button', { name: 'Noa Test löschen' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Mitarbeiter löschen' }).click();
  await page.getByText('Entfernte Mitarbeiter (1)').click();
  await page.getByRole('button', { name: 'Noa Test wiederherstellen' }).waitFor();
  await office.request('/api/runs', { projectId: 'airmius', job: 'sportler', brief: runBrief, assignee: member.id }, 409);
  const persisted = openStore(join(office.root, 'office.sqlite'));
  try { assert.equal(persisted.employee(member.id).archived, true); } finally { persisted.close(); }
  await page.getByRole('button', { name: 'Noa Test wiederherstellen' }).click();
  await page.getByRole('button', { name: 'Noa Test löschen' }).waitFor();
  await office.request(`/api/team/${member.id}/rename`, { name: 'Noa Test', roleId: 'ux' });
  assert.equal((await office.request('/api/state')).people.find(person => person.id === member.id).roleId, 'ux');
  assert.equal((await office.request(`/api/runs/${run.id}`)).run.assignee, member.id);
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
});

test('development drafts restrict source, need two approvals, and reject checkout drift', async t => {
  const runtime = fileURLToPath(new URL('../.runtime/', import.meta.url));
  const workspaceRoot = await mkdtemp(join(runtime, 'sources-'));
  execFileSync('git', ['init', '-q'], { cwd: workspaceRoot, windowsHide: true });
  const relativePath = 'resources/js/example.mjs';
  const source = join(workspaceRoot, relativePath);
  await mkdir(join(workspaceRoot, 'resources', 'js'), { recursive: true });
  const before = "export const example = 'before';\n";
  await writeFile(source, before);
  let calls = 0;
  const office = await testOffice(t, {
    workspaceRoot,
    provider: {
      status: async () => ({ available: true, message: 'Testadapter' }),
      async run({ prompt, textOnly }) {
        assert.equal(textOnly, true);
        assert.ok(prompt.includes(relativePath));
        calls++;
        return JSON.stringify({ summary: 'Testvorschlag', edits: [
          { path: relativePath, find: "'before'", replace: "'after'" },
          { path: 'resources/js/new.mjs', find: '', replace: 'export const added = true;\n' }
        ] });
      }
    }
  });
  const brief = 'Verbessere das synthetische Beispielprojekt.';
  assert.deepEqual((await office.request('/api/development/files?role=webdev&q=example')).files, [relativePath]);
  assert.deepEqual((await office.request('/api/development/files?role=appdev&q=example')).files, []);
  await office.request('/api/development', { brief, assignee: 'webdev', files: ['../.env'] }, 400);
  await office.request('/api/development', { brief, assignee: 'appdev', files: [relativePath] }, 400);
  const draft = await office.request('/api/development', {
    brief, assignee: 'webdev', files: [relativePath, 'neu:resources/js/new.mjs']
  }, 201);
  assert.equal(calls, 0);
  await office.request(`/api/runs/${draft.id}/send-development`, {}, 400);
  await office.request(`/api/runs/${draft.id}/send-development`, { authorized: true });
  const review = await office.waitFor(draft.id, 'development-review');
  assert.equal(review.run.development.validation.length, 2);
  assert.ok(review.run.development.validation.every(result => result.status === 'passed'));
  assert.equal(await readFile(source, 'utf8'), before);
  const patch = await (await office.call(`/api/runs/${draft.id}/patch`)).text();
  assert.match(patch, /\+export const example = 'after';/);
  await office.request(`/api/runs/${draft.id}/apply-development`, {}, 400);
  await writeFile(source, before + '// Parallel bearbeitet\n');
  await office.request(`/api/runs/${draft.id}/apply-development`, { approved: true });
  const blocked = await office.waitFor(draft.id, 'blocked');
  assert.match(blocked.run.error, /Seit dem Entwurf/);
  assert.match(await readFile(source, 'utf8'), /Parallel bearbeitet/);
  await writeFile(source, before);
  const retry = await office.request('/api/development', {
    brief, assignee: 'webdev', files: [relativePath, 'neu:resources/js/new.mjs']
  }, 201);
  await office.request(`/api/runs/${retry.id}/send-development`, { authorized: true });
  await office.waitFor(retry.id, 'development-review');
  await office.request(`/api/runs/${retry.id}/apply-development`, { approved: true });
  assert.equal((await office.waitFor(retry.id, 'completed')).run.applied, true);
  assert.match(await readFile(source, 'utf8'), /'after'/);
  assert.match(await readFile(join(workspaceRoot, 'resources/js/new.mjs'), 'utf8'), /added = true/);
});

test('Canva OAuth and draft preview require separate confirmation to commit', async t => {
  let commits = 0;
  const canvaIntegration = createCanva({
    clientId: 'local-test-app', clientSecret: 'synthetic-only',
    fetcher: async (target, options) => {
      if (target.endsWith('/oauth/token')) {
        assert.equal(options.body.get('grant_type'), 'authorization_code');
        assert.equal(options.headers.Authorization, 'Basic ' + Buffer.from('local-test-app:synthetic-only').toString('base64'));
        assert.ok(options.body.get('code_verifier').length >= 43);
        return Response.json({ access_token: 'fixture-access', expires_in: 3600 });
      }
      assert.equal(options.headers.Authorization, 'Bearer fixture-access');
      const request = JSON.parse(options.body);
      const respond = (result, extra = {}) => Response.json({ jsonrpc: '2.0', id: request.id, result }, extra);
      if (request.method === 'initialize') return respond({ protocolVersion: '2025-11-25' }, { headers: { 'Mcp-Session-Id': 'fixture-session' } });
      assert.equal(options.headers['Mcp-Session-Id'], 'fixture-session');
      if (request.method === 'notifications/initialized') return new Response(null, { status: 202 });
      if (request.method === 'tools/list') return respond({ tools: [
        'start-editing-transaction', 'perform-editing-operations', 'commit-editing-transaction', 'cancel-editing-transaction'
      ].map(name => ({ name })) });
      const { name, arguments: args } = request.params;
      if (name === 'start-editing-transaction') {
        assert.equal(args.design_id, 'DAHdhBpn3lM');
        return respond({ structuredContent: { transaction: { transaction_id: 'fixture-draft' },
          pages: [{ page_number: 47, is_editable: true }], richtexts: [
            { page_index: 47, element_id: 'heading', regions: [{ text: 'Alter Titel' }] }
          ] } });
      }
      assert.equal(args.transaction_id, 'fixture-draft');
      if (name === 'perform-editing-operations') {
        assert.equal(args.operations[0].element_id, 'heading');
        const result = { structuredContent: { edit_operation_results: [{ status: 'success' }],
          richtexts: [{ element_id: 'heading', regions: [{ text: args.operations[0].text }] }] } };
        return new Response(`event: message\ndata: ${JSON.stringify({ jsonrpc: '2.0', id: request.id, result })}\n\n`,
          { headers: { 'Content-Type': 'text/event-stream' } });
      }
      assert.equal(name, 'commit-editing-transaction');
      commits++;
      return respond({ structuredContent: { transaction: { status: 'committed' } } });
    }
  });
  const office = await testOffice(t, {
    workspaceRoot: fileURLToPath(new URL('../../', import.meta.url)), provider: disconnected, canvaIntegration
  });
  const config = await office.request('/api/canva');
  assert.equal(config.configured, true);
  assert.equal(config.connected, false);
  const { url } = await office.request('/api/canva/connect', {});
  const authorize = new URL(url);
  assert.equal(authorize.hostname, 'www.canva.com');
  assert.equal(authorize.searchParams.get('code_challenge_method'), 'S256');
  const redirect = authorize.searchParams.get('redirect_uri');
  assert.equal((await fetch(redirect + '?code=fixture&state=wrong')).status, 400);
  const callback = await fetch(redirect + '?code=fixture&state=' + authorize.searchParams.get('state'), { redirect: 'manual' });
  assert.equal(callback.status, 303);
  const draft = await office.request('/api/canva/open', { page: 47 });
  assert.equal(draft.fields[0].text, 'Alter Titel');
  await office.request('/api/canva/finalize', { save: true }, 409);
  const review = await office.request('/api/canva/preview', { elementId: 'heading', text: 'Neuer Titel' });
  assert.equal(review.review.after, 'Neuer Titel');
  assert.equal(commits, 0);
  await office.request('/api/stop', { stopped: true });
  await office.request('/api/canva/finalize', { save: true }, 409);
  assert.equal(commits, 0);
  await office.request('/api/stop', { stopped: false });
  await office.request('/api/canva/finalize', { save: true });
  assert.equal(commits, 1);
  assert.equal((await office.request('/api/canva')).hasDraft, false);
});
