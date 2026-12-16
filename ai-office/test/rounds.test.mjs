import test from 'node:test';
import assert from 'node:assert/strict';
import { join } from 'node:path';
import { testOffice } from './support.mjs';
import { openStore } from '../src/store.mjs';
import { airmiusProject, airmiusJobs } from '../src/airmius.mjs';
import { roundPlan } from '../src/rounds.mjs';
import { launchBrowser } from '../src/browser.mjs';

test('Sieben unterschiedliche Praxisrunden mit priorisierter Nachprüfung', () => {
  const plans = Array.from({ length: 8 }, (_, i) => roundPlan(i, [{ history: [{ profile: 'trainer', open: true }] }]));
  assert.equal(new Set(plans.map(p => p.title)).size, 7);
  assert.equal(plans[0].title, plans[7].title);
  for (const plan of plans) {
    const ids = plan.checks.map(c => c.profile);
    assert.deepEqual(ids.slice(0,2), ['webdev','trainer']);
    assert.equal(new Set(ids).size, ids.length);
    assert.ok(ids.every(id => airmiusJobs.some(j => j.id === id)));
  }
});

test('Praxisrunden starten, nach Neustart selbstständig wechseln und pausieren', async t => {
  let root;
  const jobs = [];
  const options = { workspaceRoot: process.cwd(), provider: { status: async () => ({ available: false }) },
    teamBrowserRunner: async ({ checks, onReady, onResult }) => {
      onReady();
      for (const { id, title } of checks) onResult(id, { label: title, expected: title, passed: true, observed: 'OK' });
    },
    workspaceJobRunner: async ({ job }) => {
      jobs.push(job.id);
      return { passed: true, results: [{ phase: job.id, passed: true, expected: job.title, observed: 'OK' }] };
    }
  };
  await t.test('Start über das Büro', async stage => {
    const office = await testOffice(stage, options);
    root = office.root;
    await office.request('/api/stop', { stopped: true });
    await office.request('/api/qa-routine', { action: 'continuous-on' }, 409);
    await office.request('/api/stop', { stopped: false });
    const browser = await launchBrowser();
    stage.after(() => browser.close());
    const page = await browser.newPage();
    await page.goto(office.origin + '/#' + office.ownerKey);
    await page.getByRole('button', { name: 'Aufträge & Tests' }).click();
    for (const width of [1440,768,390]) {
      await page.setViewportSize({ width, height: 900 });
      assert.ok(await page.getByText('Fortlaufende Praxisrunden starten').isVisible());
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    }
    await page.getByText('Fortlaufende Praxisrunden starten').click();
    await page.getByText('Weitere Praxisrunden pausieren').waitFor();
    const first = (await office.request('/api/state')).runs.find(r => r.round);
    await office.waitFor(first.id, 'completed');
    assert.deepEqual(jobs, ['webdev','pdf-qa-onboarding','sportler']);
    const { routine } = await office.request('/api/state');
    assert.ok(Date.parse(routine.cycle.nextAt) <= Date.now() + 2000);
    assert.equal(routine.cycle.next.number, 2);
  });
  const store = openStore(join(root, 'office.sqlite'), airmiusProject);
  store.setCycle(Date.now() - 1);
  store.close();
  const office = await testOffice(t, { ...options, root });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage();
  await page.goto(office.origin + '/#' + office.ownerKey);
  await page.getByRole('button', { name: 'Aufträge & Tests' }).click();
  await page.getByText(/Nächste Runde 3/).waitFor({ timeout: 22000 });
  assert.ok(jobs.includes('team-population'));
  const paused = await office.request('/api/qa-routine', { action: 'continuous-off' });
  assert.equal(paused.cycle, null);
  assert.equal(paused.enabled, true);
});

test('Projektleitung vergibt freie Plätze parallel und respektiert die Pause', async t => {
  const started = [];
  const office = await testOffice(t, {
    workspaceRoot: process.cwd(), provider: { status: async () => ({ available: false }) },
    workspaceJobRunner: ({ job, signal }) => new Promise((resolve, reject) => {
      started.push(job);
      signal.addEventListener('abort', () => reject(signal.reason), { once: true });
    })
  });
  const result = await office.request('/api/qa-routine', { action: 'continuous-on' });
  assert.equal(result.supervision.manager, 'Orion');
  const deadline = Date.now() + 7000;
  while (started.length < 3 && Date.now() < deadline) await new Promise(resolve => setTimeout(resolve, 100));
  const { routine, runs } = await office.request('/api/state');
  assert.equal(routine.supervision.assignments.length, 2);
  assert.equal(new Set(started.map(j => j.agent)).size, 3);
  assert.equal(started[0].id, 'webdev');
  assert.ok(started.slice(1).every(j => ['php', 'lint', 'flutter'].includes(j.type)));
  for (const assignment of routine.supervision.assignments) {
    const run = runs.find(r => r.id === assignment.id);
    assert.equal(run.dispatchedBy, 'orion');
    assert.equal(run.parentRoutine, result.run.id);
    assert.equal(airmiusJobs.find(j => j.id === run.job).agent, run.assignee);
  }
  await office.request('/api/qa-routine', { action: 'continuous-off' });
  await office.request('/api/runs/' + routine.supervision.assignments[0].id + '/cancel', {});
  await new Promise(resolve => setTimeout(resolve, 2200));
  assert.equal(started.length, 3);
  assert.equal((await office.request('/api/state')).routine.supervision, null);
});

test('Freie Testkonten erkunden parallel während einer laufenden Fachprüfung', async t => {
  const groups = [];
  const office = await testOffice(t, {
    workspaceRoot: process.cwd(), provider: { status: async () => ({ available: false }) },
    workspaceJobRunner: async ({ job, signal }) => {
      if (job.id === 'pdf-qa-onboarding') return new Promise((_, reject) =>
        signal.addEventListener('abort', () => reject(signal.reason), { once: true }));
      return { passed: true, results: [{ passed: true, label: job.title }] };
    },
    teamBrowserRunner: async ({ checks, onReady, onResult, chooseTarget }) => {
      assert.equal(typeof chooseTarget, 'function');
      groups.push(checks.map(c => c.id));
      onReady();
      for (const check of checks) onResult(check.id, { passed: true, label: check.title });
    }
  });
  const first = await office.request('/api/qa-routine', { action: 'continuous-on' });
  const deadline = Date.now() + 9500;
  while (groups.slice(1).flat().length < 18 && Date.now() < deadline) await new Promise(resolve => setTimeout(resolve, 100));
  const extra = groups.slice(1).flat();
  assert.ok(extra.length >= 18, extra.join(','));
  assert.ok(extra.includes('eva') && extra.includes('trainer-qa') && extra.includes('practice-club-5'));
  assert.ok(!extra.includes('athlete-qa') && !extra.includes('ceo') && !extra.includes('orion'));
  assert.equal(new Set(extra).size, extra.length);
  const { runs } = await office.request('/api/state');
  assert.ok(runs.some(r => r.parentRoutine === first.run.id && r.mode === 'team-browser' && r.status === 'completed'));
});
