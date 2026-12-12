import test from 'node:test';
import assert from 'node:assert/strict';
import { runBrief, testOffice } from './support.mjs';

test('real ChatGPT-backed Codex plans and proposes a repair that independently passes Chromium', async t => {
  const office = await testOffice(t);
  assert.equal((await office.request('/api/state')).provider.available, true);
  const run = await office.request('/api/runs', { projectId: 'lumen', brief: runBrief, mode: 'assisted' }, 201);
  const planned = await office.waitFor(run.id, 'plan-approval', 125_000);
  assert.ok(planned.run.plan.length > 10);
  assert.ok(planned.events.some(event => event.type === 'provider' && event.threadId && event.agent === 'orion'));
  assert.ok(planned.events.some(event => event.type === 'usage' && event.output > 0));
  await office.request(`/api/runs/${run.id}/approve-plan`, {});
  await office.waitFor(run.id, 'fix-assignment');
  await office.request(`/api/runs/${run.id}/assign-fix`, {}, 400);
  await office.request(`/api/runs/${run.id}/assign-fix`, { allowSource: true });
  const proposed = await office.waitFor(run.id, 'fix-approval', 125_000);
  assert.equal(proposed.run.proposal.source, 'Codex');
  assert.ok(proposed.events.some(event => event.type === 'provider' && event.threadId && event.agent === 'leo'));
  await office.request(`/api/runs/${run.id}/approve-fix`, {});
  const complete = await office.waitFor(run.id, 'completed');
  assert.deepEqual(complete.run.results.map(result => result.passed), [false, false, true]);
  assert.ok(complete.events.some(event => event.type === 'terminal' && event.exitCode === 0));
  assert.ok(complete.events.some(event => event.type === 'trace' && event.phase === 'retest'));
});
