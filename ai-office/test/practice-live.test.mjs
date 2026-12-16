import test from 'node:test';
import assert from 'node:assert/strict';
import { resolve } from 'node:path';
import { testOffice } from './support.mjs';

test('Projektleitung koordiniert fünf Vereins- und Sportlerpaare im isolierten Browser', {timeout: 330000}, async t => {
  const office = await testOffice(t, { workspaceRoot: resolve('..'),
    provider: {status: async () => ({available:false})},
    workspaceJobRunner: async ({ job }) => ({passed:true,results:[{passed:true,phase:job.id,expected:job.title}]}) });
  const {run} = await office.request('/api/qa-routine',{action:'continuous-on'});
  assert.equal(run.teamChecks.length,22);
  const started = Date.now();
  let current;
  do {
    current = (await office.request('/api/runs/'+run.id)).run;
    if (!['testing','executing','queued'].includes(current.status)) break;
    await new Promise(resolve => setTimeout(resolve,1000));
  } while (Date.now()-started < 310000);
  console.log(current.status, current.error, current.discoveries?.length, current.discoveries?.flatMap(d=>d.cases).length);
  for (const result of current.results.filter(r=>!r.passed)) console.log(result.label, result.observed.slice(0,120));
  assert.equal(current.teamChecks.filter(c=>c.pair && c.status === 'passed').length,10);
  assert.ok(current.discoveries.filter(d=>d.item.pair && d.cases.length).length >= 5);
  assert.ok(new Set(current.discoveries.filter(d=>d.item.pair).map(d=>d.item.key)).size >= 5);
});

test('Feed-Filter wartet auf die Serverantwort bei Smartphone und Tablet', { timeout: 200000 }, async t => {
  const { executeTeamBrowsers, teamBrowserChecks } = await import('../src/airmius-team.mjs');
  const { randomUUID } = await import('node:crypto');
  const { mkdtemp } = await import('node:fs/promises');
  const { candidates } = await import('../src/explore.mjs');
  const reports = [];
  await executeTeamBrowsers({root:resolve('..'),runId:randomUUID(),directory:await mkdtemp(resolve('.runtime','feed-')),
    checks:teamBrowserChecks(['appdev','benjamin'].map(id=>({id,roleId:id,name:id}))),
    signal:AbortSignal.timeout(180000), onReady(){}, onPage(){}, onResult(){},emit(){},
    chooseTarget:role=>candidates(role,['/feed'])[role==='appdev'?0:1], onExplored:(_,r)=>reports.push(r)});
  assert.equal(reports.length,2);
  for (const r of reports) assert.equal(r.cases.find(c=>c.test.rule==='tabs')?.passed,true);
});
