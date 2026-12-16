import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdir, mkdtemp, writeFile } from 'node:fs/promises';
import { join } from 'node:path';
import { drought, lineCounts, recordChange, verdict } from '../src/progress.mjs';
import { testOffice } from './support.mjs';
import { openStore } from '../src/store.mjs';
import { airmiusProject } from '../src/airmius.mjs';
import { launchBrowser } from '../src/browser.mjs';

const now = Date.now();
const at = minutes => new Date(now - minutes * 60000).toISOString();
const tests = [120,100,80,60,40,20,0].map(n => ({ at: at(n) }));

test('Fortlaufende Tests, Pausen, Rücknahme und echte Übernahmen', () => {
  assert.ok(drought(tests, [], now).stalled);
  assert.ok(!drought(tests.slice(1), [], now).stalled);
  assert.ok(!drought([tests[0],tests.at(-1)], [], now).stalled);
  assert.ok(!drought(tests, [{applied:true,updatedAt:at(50)}], now).stalled);
  assert.ok(drought(tests, [{reverted:true,updatedAt:at(50)}], now).stalled);
  assert.deepEqual(lineCounts('--- a\n+++ b\n@@ -1 +1 @@\n---a\n+++b\n'), {added:1,removed:1});
  const run = {mode:'project-lead',status:'completed',projectChecks:[{attempt:0,phase:'baseline',status:'passed'}]};
  assert.equal(verdict(run).passed,false);
  for (const hash of ['one','two','two']) {
    run.development = {patchHash:hash,changedPaths:['a']};
    run.changeHistory = recordChange(run,{applied:true},{employee:()=>({name:'Luna'})});
  }
  assert.equal(run.changeHistory.length,2);
});

test('Salvatore vergibt nach zwei Stunden genau einen zusätzlichen Auftrag und respektiert Freigaben', async t => {
  await mkdir('.runtime',{recursive:true});
  for (const enabled of [false,true]) {
    const root = await mkdtemp(join(process.cwd(),'.runtime','progress-'));
    const store = openStore(join(root,'office.sqlite'),airmiusProject);
    const id = crypto.randomUUID();
    store.change({id,routine:true,mode:'project-lead',projectId:'airmius',status:'completed',
      projectChecks:[{attempt:0,status:'passed'}],results:[]});
    store.change({id:crypto.randomUUID(),mode:'development',projectId:'airmius',improvement:{origin:id},
      verification:'appdev',roleId:'appdev',status:'completed',noChange:true,createdAt:at(120)});
    for (const item of tests) store.addEvent(id,{...item,type:'test',passed:true});
    store.setCycle(Date.now()+3600000);
    store.setRepairs(true);
    store.setImprovements(enabled);
    store.close();
    const office = await testOffice(t,{root,workspaceRoot:root,provider:{status:async()=>({available:false})},
      workspaceJobRunner:async()=>({passed:false,results:[]})});
    const result = await office.request('/api/progress');
    assert.equal(result.watch.stalled,true);
    assert.equal(result.changes.length,0);
    assert.equal((await office.request('/api/state')).runs.filter(r=>r.improvement?.escalated).length,Number(enabled));
    assert.equal((await office.call('/api/progress',undefined,{Cookie:''})).status,401);
  }
});

test('Dashboard im Browser auf Desktop, Tablet und Smartphone', async t => {
  const root = await mkdtemp(join(process.cwd(),'.runtime','progress-ui-'));
  const db = openStore(join(root,'office.sqlite'),airmiusProject);
  const id = crypto.randomUUID();
  const old = crypto.randomUUID();
  db.change({id, projectId:'airmius',mode:'development',status:'completed',brief:'Keine Anpassung',
    assigneeName:'Luna',noChange:true,reviewReason:'Bereits korrigiert', results:[]});
  db.change({id:old,projectId:'airmius',mode:'development',status:'completed',brief:'Bildvergleich',
    applied:true,changeHistory:[{at:at(60*24*12),name:'Luna',hash:'demo',kind:'fix',paths:['Demo.vue']}],
    results:[{passed:true}]});
  for (const [file,age] of [['before.png',13],['after.png',11]]) {
    db.addEvent(old,{type:'frame',title:'Profil',file,at:at(60*24*age)});
  }
  db.close();
  const office = await testOffice(t,{root,workspaceRoot:process.cwd(), provider:{status:async()=>({available:false})}});
  const browser = await launchBrowser();
  t.after(()=>browser.close());
  const page = await browser.newPage();
  page.setDefaultTimeout(6500);
  await page.goto(office.origin+'/#'+office.ownerKey);
  await page.getByRole('button',{name:'Entwicklungsfortschritt'}).click();
  await page.getByText('Keine lokalen Codeübernahmen',{exact:false}).waitFor();
  for (const width of [1440,1024,768,390,320]) {
    await page.setViewportSize({width,height:900});
    await page.getByRole('button',{name:'7 Tage'}).click();
    assert.equal(await page.evaluate(()=>document.documentElement.scrollWidth-innerWidth),0,String(width));
  }
  await page.getByText('Prüfungen ohne Codeänderung',{exact:false}).click();
  await page.getByText('Bereits korrigiert').waitFor();
  const artifacts = join(root,'runs',old,'artifacts');
  await mkdir(artifacts,{recursive:true});
  for (const file of ['before.png','after.png']) await writeFile(join(artifacts,file),await page.screenshot());
  await page.getByRole('button',{name:'30 Tage'}).click();
  await page.getByRole('button',{name:'Vorher / Nachher'}).click();
  await page.waitForFunction(()=>document.querySelectorAll('.pictures img').length===2 &&
    [...document.querySelectorAll('.pictures img')].every(i=>i.naturalWidth>0));
  await page.getByRole('button',{name:'Automatik prüfen'}).click();
  await page.getByRole('heading',{name:'Aufträge & Tests'}).waitFor();
});
