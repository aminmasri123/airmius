import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdir, mkdtemp, writeFile, readFile } from 'node:fs/promises';
import { join, dirname } from 'node:path';
import { testOffice } from './support.mjs';

for (const mode of ['success','rollback','transient']) test('Reparatur mit Fachprüfung · ' + mode, async t => {
  await mkdir('.runtime', { recursive: true });
  const workspaceRoot = await mkdtemp(join(process.cwd(), '.runtime', 'repair-'));
  execFileSync('git', ['init','-q'], { cwd: workspaceRoot, windowsHide: true });
  const path = 'resources/js/Pages/Auth/Login.vue';
  const file = join(workspaceRoot, path);
  await mkdir(dirname(file), { recursive: true });
  await writeFile(file, '<template><p>Alt</p></template>\n');
  let tests = 0, calls = 0;
  const office = await testOffice(t, { workspaceRoot, provider: {
    status: async () => ({ available: true }),
    async run({ prompt }) {
      calls++;
      assert.ok(prompt.includes(path) && prompt.includes('Text falsch'));
      return JSON.stringify({ summary: 'Beschriftung', edits: [{ path, find: 'Alt', replace: 'Neu' }] });
    }
  }, workspaceJobRunner: async ({ job }) => {
    if (job.type === 'build') return { passed: true, results: [] };
    tests++;
    const passed = mode === 'transient' ? tests > 1 : mode === 'success' && (await readFile(file,'utf8')).includes('Neu');
    return { passed, results: [{ passed, confirmedCase: 'label', expected: 'Beschriftung', observed: 'Text falsch' }] };
  } });
  const run = await office.request('/api/runs', { projectId: 'airmius', job: 'ui-copy', brief: 'Beschriftung testen' }, 201);
  const original = await office.waitFor(run.id, 'failed');
  const id = original.run.findingLinks[0].id;
  assert.equal((await office.request('/api/state')).routine.repairs, false);
  await office.request('/api/qa-routine', { action: 'repairs-on' });
  const result = await office.waitFor(id, mode === 'rollback' ? 'blocked' : 'completed', 6000);
  assert.equal(result.run.testerName, 'Henry');
  assert.equal(result.run.assigneeName, 'Luna');
  assert.equal(calls, mode === 'transient' ? 0 : 1);
  assert.equal(tests, mode === 'transient' ? 2 : 3);
  assert.equal((await readFile(file, 'utf8')).includes('Neu'), mode === 'success');
  if (mode === 'rollback') assert.equal(result.run.reverted, true);
});

test('Büro zeigt die erlaubten Dateien und schaltet Reparaturen separat', async t => {
  const { launchBrowser } = await import('../src/browser.mjs');
  const office = await testOffice(t, { workspaceRoot: process.cwd(), provider: { status: async () => ({ available: true }) } });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage();
  page.setDefaultTimeout(5000);
  await page.goto(office.origin + '/#' + office.ownerKey);
  await page.getByRole('button', { name: 'Aufträge & Tests' }).click();
  await page.getByText('Automatische Fehlerbehebung · aus').click();
  await page.getByText('Prüfprofile und erlaubte Quelldateien').click();
  for (const width of [1440,768,390]) {
    await page.setViewportSize({ width, height: 900 });
    await page.getByText(/useTeamsWorkspace.js/).first().waitFor();
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
  }
  await page.getByText('Quellübermittlung und lokale Reparaturen erlauben').click();
  await page.getByText('Automatische Reparaturen stoppen').click();
  await page.getByText('Automatische Fehlerbehebung · aus').waitFor();
  assert.equal((await office.request('/api/state')).routine.repairs, false);
});

test('Neustart während Charlottes Nachtest übernimmt Lunas Patch nur einmal', async t => {
  const root = await mkdtemp(join(process.cwd(), '.runtime', 'resume-office-'));
  const workspaceRoot = await mkdtemp(join(process.cwd(), '.runtime', 'resume-project-'));
  execFileSync('git', ['init', '-q'], { cwd: workspaceRoot, windowsHide: true });
  const path = 'resources/js/Pages/Auth/Dashboard/Training/Index.vue';
  const file = join(workspaceRoot, path);
  await mkdir(dirname(file), { recursive: true });
  for (const name of ['Index.vue', 'LogCreate.vue']) await writeFile(join(dirname(file), name), '<template><p>Alt</p></template>\n');
  let calls = 0, checks = 0, id;
  const provider = {
    status: async () => ({ available: true }),
    async run() {
      calls++;
      return JSON.stringify({ summary: 'Training', edits: [{ path, find: 'Alt', replace: 'Neu' }] });
    }
  };
  const options = { root, workspaceRoot, provider, workspaceJobRunner: async ({ job, signal }) => {
    if (job.type === 'build') return { passed: true, results: [] };
    checks++;
    if (checks === 3) return new Promise((_, reject) => signal.addEventListener('abort', () => reject(signal.reason)));
    const passed = (await readFile(file, 'utf8')).includes('Neu');
    return { passed, results: [{ passed, confirmedCase: 'training', expected: 'Training', observed: 'Text falsch' }] };
  } };
  await t.test('Nachprüfung unterbrechen', async stage => {
    const office = await testOffice(stage, options);
    const run = await office.request('/api/runs', { projectId: 'airmius', job: 'pdf-qa-training', brief: 'Training testen' }, 201);
    id = (await office.waitFor(run.id, 'failed')).run.findingLinks[0].id;
    await office.request('/api/qa-routine', { action: 'repairs-on' });
    await office.waitFor(id, 'retesting', 8000);
    assert.equal(checks, 3);
  });
  const office = await testOffice(t, { ...options, provider: { status: async () => ({ available: false }) } });
  const { run } = await office.waitFor(id, 'completed', 8000);
  assert.equal(run.assigneeName, 'Luna');
  assert.equal(run.testerName, 'Charlotte');
  assert.equal(calls, 1);
  assert.equal(checks, 4);
  assert.equal(run.baseline[0].passed, false);
  assert.equal(run.results[0].passed, true);
});

for (const [profile, developer, tester, paths] of [
  ['sponsor-roles', 'leo', 'sponsor-qa', ['app/Http/Controllers/ClubSponsorPartnershipController.php']],
  ['appdev', 'appdev', 'athlete-qa', ['mobile/airmius_mobile/lib/widgets/team_role_offers_panel.dart',
    'mobile/airmius_mobile/lib/core/team_role_offers_copy.dart']]
]) test('Automatische Übergabe und Nachprüfung · ' + profile, async t => {
  const workspaceRoot = await mkdtemp(join(process.cwd(), '.runtime', 'handoff-'));
  execFileSync('git', ['init','-q'], { cwd: workspaceRoot, windowsHide: true });
  for (const path of paths) {
    await mkdir(dirname(join(workspaceRoot, path)), { recursive: true });
    await writeFile(join(workspaceRoot, path), path.endsWith('php') ? "<?php return 'Old';\n" : "const text = 'Old';\n");
  }
  let requests = 0;
  const checks = [];
  const office = await testOffice(t, { workspaceRoot, provider: {
    status: async () => ({ available: true }),
    run: async () => ++requests === 1 ? 'unvollständig' : JSON.stringify({
      summary: 'Beschriftung verbessert', edits: [{ path: paths[0], find: 'Old', replace: 'New' }]
    })
  }, workspaceJobRunner: async ({ job }) => {
    assert.equal(job.id, profile);
    const passed = (await readFile(join(workspaceRoot, paths[0]), 'utf8')).includes('New');
    checks.push(passed);
    return { passed, results: [{ passed, confirmedCase: 'label', expected: 'New', observed: passed ? 'New' : 'Old' }] };
  } });
  const start = await office.request('/api/runs', { projectId: 'airmius', job: profile, brief: 'Beschriftung prüfen' }, 201);
  const id = (await office.waitFor(start.id, 'failed')).run.findingLinks[0].id;
  await office.request('/api/qa-routine', { action: 'repairs-on' });
  const { run } = await office.waitFor(id, 'completed', 9000);
  assert.equal(run.assignee, developer);
  assert.equal(run.agent, tester);
  assert.equal(run.applied, true);
  assert.equal(requests, 2);
  assert.deepEqual(checks, [false, false, true]);
});

test('Blockierte Login-Navigation wird lokal repariert und unabhängig erneut geprüft', async t => {
  const { openStore } = await import('../src/store.mjs');
  const { airmiusProject } = await import('../src/airmius.mjs');
  const { sliderPath } = await import('../src/repair.mjs');
  const root = await mkdtemp(join(process.cwd(), '.runtime', 'slider-office-'));
  const workspaceRoot = await mkdtemp(join(process.cwd(), '.runtime', 'slider-checkout-'));
  execFileSync('git', ['init', '-q'], { cwd: workspaceRoot, windowsHide: true });
  const file = join(workspaceRoot, sliderPath);
  await mkdir(dirname(file), { recursive: true });
  await writeFile(file, '<template><button v-if="images.length > 1" @click="showPrevious"/><button @click="showNext"/><button v-for="(img,index) in images" @click="current = index"/></template>\n');
  const store = openStore(join(root, 'office.sqlite'), airmiusProject);
  const id = crypto.randomUUID();
  const discovery = { path: '/login', width: 768, key: 'ui:768:/login', rule: 'buttons', roleId: 'ui' };
  store.change({ id, mode: 'development', projectId: 'airmius', assignee: 'webdev', roleId: 'webdev',
    brief: 'Vier Schaltflächen ohne Namen', status: 'blocked', automaticRepair: true, verification: 'ui-copy',
    finding: { kind: 'defect', key: 'ui-copy:buttons', profile: 'ui-copy', discovery },
    error: 'Codex hat keinen gültigen Änderungsvorschlag geliefert.', results: [] });
  store.setRepairs(true);
  store.close();
  const observed = [];
  const office = await testOffice(t, { root, workspaceRoot, provider: { status: async () => ({ available: false }) },
    workspaceJobRunner: async () => ({ passed: true, results: [{ passed: true }] }),
    teamBrowserRunner: async ({ checks, onExplored }) => {
      assert.equal(checks[0].id, 'ui');
      const text = await readFile(file, 'utf8');
      const passed = text.split(':aria-label=').length === 4 && text.includes(':aria-current=');
      observed.push(passed);
      onExplored('ui', { cases: [{ id: 'buttons', test: discovery, passed, confirmedCase: passed ? undefined : 'buttons' }] });
    }
  });
  const { run } = await office.waitFor(id, 'completed', 8000);
  assert.deepEqual(observed, [false, true]);
  assert.equal(run.assignee, 'webdev');
  assert.equal(run.agent, 'ui');
  assert.equal(run.development.method, 'local-slider-labels');
  assert.deepEqual(run.development.changedPaths, [sliderPath]);
  const {changes} = await office.request('/api/progress');
  assert.equal(changes.length,1);
  const [entry] = changes;
  assert.ok(entry.passed && entry.canUndo && entry.added);
  assert.equal(entry.kind,'fix');
  const {launchBrowser} = await import('../src/browser.mjs');
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage({viewport:{width:390,height:844}});
  page.setDefaultTimeout(5000);
  await page.goto(office.origin+'/#'+office.ownerKey);
  await page.getByRole('button',{name:'Entwicklungsfortschritt'}).click();
  await page.getByRole('button',{name:'Änderung ansehen'}).click();
  await page.locator('.progress-view pre').filter({hasText:'aria-label'}).waitFor();
  assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0);
  await page.getByRole('button',{name:'Testbericht'}).click();
  await page.getByText('Bericht herunterladen').waitFor();
  const hash = entry.hash;
  const endpoint = '/api/runs/' + id;
  assert.match((await office.request(endpoint + '/progress-diff',{hash})).diff,/aria-label/);
  const undo = endpoint + '/undo-change';
  await office.request(undo,{hash:'wrong'},409);
  const patched = await readFile(file,'utf8');
  await writeFile(file,patched+'other');
  await office.request(undo,{hash},409);
  assert.equal(await readFile(file,'utf8'),patched+'other');
  await writeFile(file,patched);
  await office.request(undo,{hash});
  assert.ok(!(await readFile(file,'utf8')).includes('aria-label'));
  assert.ok((await office.request('/api/progress')).changes[0].undone);
  await office.request(undo,{hash},409);
  assert.equal(run.error, undefined);
});

test('Reparatur erhält zwischen zwei Prüfphasen Vorrang, ohne auf das Rundenende zu warten', async t => {
  const started = Promise.withResolvers();
  const release = Promise.withResolvers();
  const order = [];
  let reports = 0;
  const office = await testOffice(t, {
    workspaceRoot: process.cwd(), provider: { status: async () => ({ available: true }) },
    teamBrowserRunner: async ({ checks, onReady, onResult }) => {
      onReady();
      for (const check of checks) onResult(check.id, { passed: true, label: check.title });
    },
    workspaceJobRunner: async ({job, signal}) => {
      order.push(job.id);
      if (job.id === 'sport-lifecycle') {
        started.resolve();
        await Promise.race([release.promise, new Promise((_,reject) =>
          signal.addEventListener('abort', () => reject(signal.reason), {once:true}))]);
      }
      const passed = job.id !== 'ui-copy' || ++reports > 1;
      return { passed, results: [{passed, confirmedCase: 'label', expected: 'Beschriftung', observed: 'Text'}] };
    }
  });
  const first = await office.request('/api/runs', { projectId: 'airmius', job: 'ui-copy', brief: 'Beschriftung prüfen' }, 201);
  const id = (await office.waitFor(first.id, 'failed')).run.findingLinks[0].id;
  const { run } = await office.request('/api/qa-routine', { action: 'start' });
  await started.promise;
  await office.request('/api/qa-routine', { action: 'repairs-on' });
  const waiting = await office.waitFor(id, 'testing', 6500);
  assert.equal(waiting.run.resourceWait.runId, run.id);
  release.resolve();
  assert.equal((await office.waitFor(id, 'completed')).run.noChange, true);
  await office.waitFor(run.id, 'project-open');
  assert.deepEqual(order.slice(order.indexOf('sport-lifecycle'), order.indexOf('sport-lifecycle') + 4),
    ['sport-lifecycle', 'webdev', 'ui-copy', 'team-population']);
});

test('Salvatore verteilt während eines Entwurfs Arbeit, die Übernahme wartet auf Leser', async t => {
  const workspaceRoot = await mkdtemp(join(process.cwd(), '.runtime', 'parallel-proposal-'));
  execFileSync('git', ['init','-q'], { cwd: workspaceRoot, windowsHide: true });
  const path = 'resources/js/Pages/Auth/Login.vue';
  const file = join(workspaceRoot, path);
  await mkdir(dirname(file), { recursive: true });
  await writeFile(file, '<template><p>Alt</p></template>\n');
  const release = Promise.withResolvers();
  const draft = Promise.withResolvers();
  const readers = [];
  const parallelTeam = [];
  const office = await testOffice(t, { workspaceRoot, teamBrowserRunner: async ({ checks, onReady, onResult }) => {
    onReady();
    for (const check of checks) {
      parallelTeam.push(check.id);
      onResult(check.id, { passed: true, label: check.title });
    }
  }, provider: {
    status: async () => ({ available: true }),
    async run({ signal }) {
      await Promise.race([draft.promise, new Promise((_,reject) =>
        signal.addEventListener('abort', () => reject(signal.reason), {once:true}))]);
      return JSON.stringify({ summary: 'Beschriftung', edits: [{ path, find: 'Alt', replace: 'Neu' }] });
    }
  }, workspaceJobRunner: async ({ job, signal }) => {
    if (job.id === 'ui-copy') {
      const passed = (await readFile(file, 'utf8')).includes('Neu');
      return {passed, results: [{passed, confirmedCase: 'label', expected: 'Neu', observed: 'Alt'}]};
    }
    if (job.id !== 'webdev') {
      readers.push(job.agent);
      await Promise.race([release.promise, new Promise((_,reject) =>
        signal.addEventListener('abort', () => reject(signal.reason), {once:true}))]);
    }
    return { passed: true, results: [{ passed: true, label: job.title }] };
  } });
  const start = await office.request('/api/runs', { projectId: 'airmius', job: 'ui-copy', brief: 'Beschriftung prüfen' }, 201);
  const id = (await office.waitFor(start.id, 'failed')).run.findingLinks[0].id;
  await office.request('/api/qa-routine', { action: 'repairs-on' });
  await office.waitFor(id, 'development-proposing', 6000);
  await office.request('/api/qa-routine', { action: 'continuous-on' });
  const deadline = Date.now() + 9500;
  while (readers.length < 2 && Date.now() < deadline) await new Promise(resolve => setTimeout(resolve, 100));
  assert.equal(new Set(readers).size, 2);
  assert.ok(!readers.includes('webdev') && !readers.includes('ui'));
  const { runs } = await office.request('/api/state');
  assert.equal(runs.filter(r => r.parentRepair === id && r.mode === 'workspace').length, 2);
  assert.ok(parallelTeam.includes('trainer-qa') && parallelTeam.includes('eva'));
  assert.ok(!parallelTeam.includes('webdev') && !parallelTeam.includes('ui'));
  await office.request('/api/qa-routine', { action: 'continuous-off' });
  draft.resolve();
  let current;
  for (let i=0; i<50; i++) {
    current = (await office.request('/api/runs/' + id)).run;
    if (current.resourceWait) break;
    await new Promise(resolve => setTimeout(resolve, 50));
  }
  assert.equal(current.resourceWait?.resource, 'checkout');
  assert.match(await readFile(file,'utf8'), /Alt/);
  release.resolve();
  const { run } = await office.waitFor(id, 'completed', 7000);
  assert.equal(run.applied, true);
  assert.match(await readFile(file,'utf8'), /Neu/);
});
