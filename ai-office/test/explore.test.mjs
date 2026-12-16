import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdir, mkdtemp, writeFile, readFile } from 'node:fs/promises';
import { join, dirname } from 'node:path';
import { testOffice } from './support.mjs';
import { launchBrowser } from '../src/browser.mjs';
import { candidates, explorePage, visiblePaths } from '../src/explore.mjs';

test('Sichtbare Links, Rollenbindung, Formular und Tabwechsel', async t => {
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage();
  const origin = 'http://127.0.0.1:43211';
  await page.route('**/*', route => route.fulfill({ contentType: 'text/html', body:
    '<div id="app"><a href="/training">Training</a><a href="/logout">Abmelden</a><a href="https://example.org">Extern</a><a hidden href="/hidden">Hidden</a><input><button role="tab" type="button" aria-selected="true">A</button><button role="tab" type="button" aria-selected="false" onclick="this.setAttribute(&quot;aria-selected&quot;,&quot;true&quot;)">B</button></div>' }));
  await page.goto(origin+'/login');
  const targets = candidates('ux', await visiblePaths(page, origin));
  assert.deepEqual([...new Set(targets.map(x => x.path))], ['/login','/training']);
  const report = await explorePage(page, origin, targets[0], new AbortController().signal);
  assert.ok(report.cases.find(c=>c.test.rule==='fields').confirmedCase);
  assert.ok(report.cases.find(c=>c.test.rule==='tabs').passed);
});

test('Vorschlag wird zum eigenen Test und löst Korrektur mit Nachtest aus', async t => {
  await mkdir('.runtime', { recursive: true });
  const workspaceRoot = await mkdtemp(join(process.cwd(), '.runtime', 'explore-'));
  execFileSync('git',['init','-q'],{cwd:workspaceRoot,windowsHide:true});
  const path = 'resources/js/Pages/Auth/Login.vue';
  const file = join(workspaceRoot,path);
  await mkdir(dirname(file),{recursive:true});
  await writeFile(file,'<template><p>Anmelden</p></template>\n');
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage();
  const origin = 'http://127.0.0.1:43211';
  await page.route('**/*',async route => route.fulfill({ contentType:'text/html',body:
    '<div id="app">'+(await readFile(file,'utf8')).replace(/<\/?template>/g,'')+'</div>' }));
  let active=0, peak=0, replays=0;
  const office = await testOffice(t,{workspaceRoot, provider:{
    status:async()=>({available:true}),
    async run({schema,prompt}) {
      if(schema.endsWith('agent-schema.json')) {
        peak=Math.max(peak,++active);
        await new Promise(resolve=>setTimeout(resolve,10));
        active--;
        return JSON.stringify({profile:'',lesson:'Seiten benennen',proposal:'Anmelden als Überschrift auszeichnen',nextTest:'heading'});
      }
      assert.match(prompt,/Anmelden als Überschrift/);
      return JSON.stringify({summary:'Überschrift ergänzt',edits:[{path,find:'<p>Anmelden</p>',replace:'<h1>Anmelden</h1>'}]});
    }
  }, workspaceJobRunner: async ({job})=>({passed:true,results:[{passed:true,expected:job.title,phase:job.id}]}),
  teamBrowserRunner: async ({checks,onReady,onResult,chooseTarget,onExplored,signal})=>{
    onReady();
    for(const c of checks) {
      onResult(c.id,{label:c.title,passed:true,expected:c.title,observed:'OK'});
      if(c.id!=='ux')continue;
      const item=chooseTarget('ux',['/login']);
      if(item.rule)replays++;
      onExplored(c.id,await explorePage(page,origin,item,signal));
    }
  }});
  const first=await office.request('/api/qa-routine',{action:'agents-on'});
  await office.waitFor(first.run.id,'project-open');
  assert.equal(peak,3);
  const second=await office.request('/api/qa-routine',{action:'start'});
  const {run}=await office.waitFor(second.run.id,'failed');
  assert.equal(run.findingLinks.length,1);
  await office.request('/api/qa-routine',{action:'repairs-on'});
  await office.waitFor(run.findingLinks[0].id,'completed',8000);
  assert.equal(replays,2);
  assert.match(await readFile(file,'utf8'),/<h1>/);
  const state=await office.request('/api/state');
  assert.equal(state.routine.exploration.open,0);
  assert.ok(state.people.find(p=>p.id==='webdev').memory.some(n=>n.includes('Überschrift ergänzt')));
});

test('Unklare Erkundung bleibt offen und löst keine Reparatur aus', async t => {
  const office = await testOffice(t, { workspaceRoot: process.cwd(), provider:{status:async()=>({available:false})},
    workspaceJobRunner: async ({job}) => ({passed:true,results:[{passed:true,phase:job.id,expected:job.title}]}),
    teamBrowserRunner: async ({checks,onReady,onResult,chooseTarget,onExplored}) => {
      onReady();
      for(const check of checks) {
        if(check.id==='ux') onExplored('ux',{item:chooseTarget('ux',['/login']),paths:[],cases:[],issue:'Antwort fehlt'});
        onResult(check.id,{passed:true,label:check.title,expected:check.title});
      }
    }
  });
  const {run}=await office.request('/api/qa-routine',{action:'continuous-on'});
  const detail=await office.waitFor(run.id,'project-open');
  assert.equal(detail.run.routineFollowUps.length,0);
});
