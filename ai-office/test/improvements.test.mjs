import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdir, mkdtemp, writeFile, readFile } from 'node:fs/promises';
import { join, dirname } from 'node:path';
import { testOffice } from './support.mjs';
import { nextImprovement } from '../src/improvements.mjs';

test('Nur bestandene Prüfungen, pro Runde höchstens ein Auftrag und wechselnde Rollen', () => {
  const green = {id: 'green', routine: true, status: 'completed', projectChecks: [{ attempt: 0, status: 'passed' }]};
  const all = () => true;
  for (const status of ['failed', 'running', 'inconclusive']) {
    assert.equal(nextImprovement([{ ...green, projectChecks: [{ attempt: 0, status }] }], all), undefined);
  }
  assert.equal(nextImprovement([green], all).roleId, 'appdev');
  const app = { improvement: {origin: 'old'}, roleId: 'appdev', verification: 'appdev', status: 'completed' };
  const web = { ...app, roleId: 'webdev', verification: 'ui-copy' };
  assert.equal(nextImprovement([green, app], all).roleId, 'webdev');
  assert.equal(nextImprovement([green, web, app], all).roleId, 'leo');
  assert.equal(nextImprovement([green, {...app, improvement: {origin:'green'}}], all), undefined);
});

for (const mode of ['success','empty','rollback','baseline','stop']) test('Grüne Praxisrunde · ' + mode, async t => {
  await mkdir('.runtime', { recursive: true });
  const workspaceRoot = await mkdtemp(join(process.cwd(), '.runtime', 'proactive-'));
  execFileSync('git',['init','-q'], {cwd:workspaceRoot, windowsHide:true});
  const path = 'mobile/airmius_mobile/lib/widgets/team_role_offers_panel.dart';
  const file = join(workspaceRoot,path);
  for (const name of [path,'mobile/airmius_mobile/lib/core/team_role_offers_copy.dart']) {
    await mkdir(dirname(join(workspaceRoot,name)),{recursive:true});
    await writeFile(join(workspaceRoot,name),"const label = 'Old';\n");
  }
  const checks = [];
  let calls = 0;
  const office = await testOffice(t, {workspaceRoot, provider:{
    status: async () => ({available:true}),
    async run({prompt}) {
      calls++;
      assert.match(prompt,/Alle Ausgangstests bestanden/);
      assert.ok(prompt.includes(path));
      return JSON.stringify({summary:'Kürzerer Hinweis', edits: mode === 'empty' ? [] : [{path,find:'Old',replace:'New'}]});
    }
  }, workspaceJobRunner: async ({job}) => {
    let passed = true;
    if (job.id === 'appdev') {
      const updated = (await readFile(file,'utf8')).includes('New');
      checks.push(updated);
      passed = mode !== 'baseline' && !(mode === 'rollback' && updated);
    }
    return {passed,results:[{passed,label:job.title,phase:job.id}]};
  }, teamBrowserRunner: async ({checks,onReady,onResult}) => {
    onReady();
    for(const c of checks) onResult(c.id,{label:c.title,passed:true});
  }});
  const configure = (action, code=200) => office.request('/api/qa-routine',{action},code);
  await configure('improvements-on',409);
  await configure('repairs-on');
  assert.equal((await configure('improvements-on')).improvements,true);
  if(mode==='stop') await configure('improvements-off');
  const {run} = await configure('continuous-on');
  await office.waitFor(run.id,'completed');
  const deadline = Date.now()+6500;
  let task;
  do {
    await new Promise(resolve=>setTimeout(resolve,100));
    const { runs } = await office.request('/api/state');
    task = runs.find(r=>r.improvement?.origin===run.id);
    if(mode==='stop' && runs.filter(r=>r.routine).length>1)break;
  } while (!task && Date.now()<deadline);
  if(mode==='stop'){
    assert.equal(task,undefined);
    assert.equal(calls,0);
    return;
  }
  assert.ok(task);
  const current = (await office.waitFor(task.id, ['rollback','baseline'].includes(mode)?'blocked':'completed',8000)).run;
  await configure('continuous-off');
  assert.equal(current.assignee,'appdev');
  assert.equal(current.testerId,'athlete-qa');
  assert.equal(calls,mode==='baseline'?0:1);
  assert.deepEqual(checks, ['empty','baseline'].includes(mode)?[false]:[false,true]);
  assert.equal((await readFile(file,'utf8')).includes('New'),mode==='success');
  if(mode==='success') assert.ok(current.applied && current.reviewedKey && current.baseline.every(r=>r.passed));
  if(mode==='empty') assert.ok(current.noChange && current.reviewReason);
  if(mode==='rollback') assert.ok(current.reverted);
  assert.equal((await configure('repairs-off')).improvements,false);
});

test('Verbesserungsfreigabe bleibt über Neustart erhalten und lässt sich im Büro entziehen', async t => {
  const {launchBrowser} = await import('../src/browser.mjs');
  const root = await mkdtemp(join(process.cwd(), '.runtime', 'review-office-'));
  const options = {root,workspaceRoot:process.cwd(), provider:{status: async()=>({available:false})}};
  await t.test('Einschalten', async stage => {
    const office = await testOffice(stage, options);
    await office.request('/api/qa-routine',{action:'repairs-on'});
    await office.request('/api/qa-routine',{action:'improvements-on'});
  });
  const office = await testOffice(t, options);
  assert.equal((await office.request('/api/state')).routine.improvements,true);
  const browser = await launchBrowser();
  t.after(()=>browser.close());
  const page = await browser.newPage();
  page.setDefaultTimeout(5000);
  await page.goto(office.origin+'/#'+office.ownerKey);
  await page.getByRole('button',{name:'Aufträge & Tests'}).click();
  const pause = page.getByRole('button',{name:'Automatische Verbesserungen stoppen'});
  for(const width of [1440,768,390]){
    await page.setViewportSize({width,height:900});
    await pause.waitFor();
    assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth));
  }
  await pause.click();
  await page.getByRole('button',{name:'Quellübermittlung und Verbesserungen erlauben'}).waitFor();
  const {routine} = await office.request('/api/state');
  assert.equal(routine.improvements,false);
  assert.equal(routine.repairs,true);
});
