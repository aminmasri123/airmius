import test from 'node:test';
import assert from 'node:assert/strict';
import { testOffice } from './support.mjs';

test('Agenten wählen eigene Tests, übergeben Ideen und behalten getrennte Erinnerungen', async t => {
  const calls = [];
  const jobs = [];
  const office = await testOffice(t, { workspaceRoot: process.cwd(), provider: {
    status: async () => ({ available: true }),
    async run({ prompt, schema }) {
      if (schema.endsWith('project-plan-schema.json')) {
        assert.match(prompt, /Idee ux/);
        return JSON.stringify({ summary: 'Testplan', checks: [], changes: [], open: [], question: '' });
      }
      const data = JSON.parse(prompt.split('\n').at(-1));
      calls.push(data);
      const id = data.agent.id;
      return JSON.stringify({ profile: id === 'ux' && !data.outcomes ? 'ux' : '', proposal: 'Idee ' + id, lesson: 'Regel ' + id });
    }
  }, workspaceJobRunner: async ({ job }) => {
    jobs.push(job.id);
    return { passed: true, results: [{ passed: true, phase: job.id, observed: 'OK' }] };
  } });
  await office.request('/api/agent', { id: 'ceo', instructions: '' }, 400);
  await office.request('/api/agent', { id: 'ux', instructions: 'Fokus prüfen' });
  const goal = { mode: 'project-lead', projectId: 'airmius', agentTeam: true, authorized: true, brief: 'Einstieg verbessern' };
  const run = await office.request('/api/runs', goal, 201);
  await office.waitFor(run.id, 'completed', 3000);
  assert.deepEqual(jobs, ['webdev','ux']);
  const people = (await office.request('/api/state')).people;
  for (const p of people.filter(p => !['ceo','orion'].includes(p.id))) assert.deepEqual(p.memory, ['Regel ' + p.id]);
  assert.equal(calls.find(c => c.agent.id === 'ux').agent.instructions, 'Fokus prüfen');
  assert.deepEqual(calls.find(c => c.outcomes).agent.memory, ['Regel ux']);
  assert.deepEqual((await office.request('/api/agent', { id: 'ux', instructions: '', clear: true })).memory, []);
});

test('Persönliche Anweisungen im Büro auf drei Bildschirmgrößen', async t => {
  const { launchBrowser } = await import('../src/browser.mjs');
  const office = await testOffice(t, { workspaceRoot: process.cwd(), provider: { status: async () => ({ available: false }) } });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage();
  page.setDefaultTimeout(4000);
  await page.goto(office.origin + '/#' + office.ownerKey);
  await page.getByRole('navigation').getByRole('button', { name: 'Mitarbeiter' }).click();
  const card = page.locator('.management-row').filter({ hasText: 'Maya' });
  await card.locator('summary').click();
  for (const width of [1440,768,390]) {
    await page.setViewportSize({ width, height: 900 });
    await card.locator('textarea').fill('Tastatur prüfen ' + width);
    await card.getByText('Anweisungen speichern').click();
    await card.getByText('Gespeichert.').waitFor();
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
    assert.equal((await office.request('/api/state')).people.find(p => p.id === 'ux').instructions, 'Tastatur prüfen ' + width);
  }
});

test('Autonome Zusatzprüfung, Teamübergabe und Pause über Neustart', async t => {
  const calls = [];
  let firstUi = true;
  const options = { workspaceRoot: process.cwd(), provider: {
    status: async () => ({ available: true }),
    async run({ prompt }) {
      const data = JSON.parse(prompt.split('\n').at(-1));
      calls.push(data);
      return JSON.stringify({ profile: data.agent.id === 'ux' ? 'ux' : '', proposal: 'Fokus prüfen', lesson: 'Tastatur beachten' });
    }
  }, teamBrowserRunner: async ({ checks, onReady, onResult }) => {
    onReady();
    for (const { id, title } of checks) onResult(id, { label: title, expected: title, passed: true, observed: 'OK' });
  }, workspaceJobRunner: async ({ job }) => {
    const passed = job.id !== 'ui' || !firstUi;
    if (job.id === 'ui') firstUi = false;
    return { passed, results: [{ phase: job.id, passed, expected: job.title, observed: 'OK' }] };
  } };
  let root;
  await t.test('Start', async stage => {
    const office = await testOffice(stage, options);
    root = office.root;
    await office.request('/api/stop', { stopped: true });
    await office.request('/api/qa-routine', { action: 'agents-on' }, 409);
    await office.request('/api/stop', { stopped: false });
    const first = await office.request('/api/qa-routine', { action: 'agents-on' });
    assert.ok(first.enabled && first.autonomous);
    const { run } = await office.waitFor(first.run.id, 'project-open', 4000);
    assert.ok(run.projectChecks.some(c => c.profile === 'ux' && c.status === 'passed'));
    assert.equal(calls.at(-1).agent.id, 'orion');
    assert.ok(calls.at(-1).outcomes.at(-1).proposals.length);
  });
  const office = await testOffice(t, { ...options, root });
  const state = await office.request('/api/state');
  assert.ok(state.routine.autonomous);
  const maya = state.people.find(p => p.id === 'ux');
  assert.equal(maya.history[0].profile, 'ux');
  assert.equal(maya.memory[0], 'Tastatur beachten');
  assert.ok(maya.history.some(item => item.profile === 'team-browser-ux'));
  const failed = await office.request('/api/runs', { projectId: 'airmius', job: 'ui', brief: 'Zusatzprofil prüfen' }, 201);
  await office.waitFor(failed.id, 'failed');
  const retry = await office.request('/api/qa-routine', { action: 'start' });
  const result = await office.waitFor(retry.run.id, 'project-open');
  assert.ok(result.run.projectChecks.some(c => c.profile === 'ui' && c.status === 'passed'));
  assert.equal((await office.request('/api/state')).people.find(p => p.id === 'ui').history.find(h => h.profile === 'ui').open, false);
  const before = calls.length;
  await office.request('/api/qa-routine', { action: 'agents-off' });
  const next = await office.request('/api/qa-routine', { action: 'start' });
  await office.waitFor(next.run.id, 'project-open', 4000);
  assert.equal(calls.length, before);
});

test('Unsichere Befunde erhalten offene Fehler, Regression schließt sie, relevante ältere Notizen bleiben abrufbar', async () => {
  const { recordCheck, context, remember } = await import('../src/agents.mjs');
  let person = { roleId: 'ux', id: 'maya' };
  const store = { employee: () => person, saveEmployee: p => { person = p; } };
  remember(store, person, 'Tastatur immer prüfen');
  for (let i=0;i<30;i++) remember(store, person, 'Hinweis ' + i);
  assert.equal(context(person,'Tastatur').memory[0], 'Tastatur immer prüfen');
  for (const status of ['failed','inconclusive']) recordCheck(store, person, 'ux', status, status);
  assert.ok(person.history[0].open);
  recordCheck(store, person, 'ux', 'passed', 'next');
  assert.equal(person.history[0].open, false);
  assert.equal(person.history[0].failures, 1);
});
