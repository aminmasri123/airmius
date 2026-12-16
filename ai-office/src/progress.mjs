import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { createHash } from 'node:crypto';

export function recordChange(run, patch, store) {
  const history = run.changeHistory ?? [];
  if (patch.reverted) return history.map(entry => entry.hash === run.development?.patchHash
    ? { ...entry, undone: new Date().toISOString() } : entry);
  const dev = run.development;
  if (!patch.applied || !dev?.patchHash || history.some(e => e.hash === dev.patchHash)) return history;
  const task = run.projectPlan?.changes?.[run.candidateIndex];
  const developer = run.developerId ?? run.assignee;
  return [...history, {
    hash: dev.patchHash, at: new Date().toISOString(), developer,
    name: store.employee(developer)?.name ?? run.assigneeName,
    candidateId: run.candidateId, sourceDraft: run.sourceDraft,
    paths: dev.changedPaths, summary: dev.summary,
    kind: run.finding?.kind === 'missing' ? 'feature' : run.finding?.kind === 'defect' || task?.condition === 'failed-checks' ? 'fix' : run.improvement ? 'improvement'
      : run.files?.some(f => f.base === null && dev.changedPaths.includes(f.path)) ? 'newFile' : 'change'
  }];
}

export function historyOf(run, events) {
  if (run.changeHistory?.length) return run.changeHistory;
  if ((!run.applied && !run.reverted) || !run.development?.patchHash) return [];
  const at = events.find(e => e.type === 'state' && /übernommen|angewendete Änderung verifiziert/.test(e.title))?.at;
  return [{ hash: run.development.patchHash, at: at ?? run.updatedAt,
    developer: run.developerId ?? run.assignee, name: run.projectChanges?.find(c => c.index === run.candidateIndex)?.worker ?? run.assigneeName,
    paths: run.development.changedPaths, summary: run.development.summary, sourceDraft: run.sourceDraft,
    candidateId: run.candidateId, kind: run.finding?.kind === 'missing' ? 'feature' : run.improvement ? 'improvement' : run.finding?.kind === 'defect' ? 'fix' : 'change',
    undone: run.reverted && run.updatedAt, estimated: !at }];
}

export async function savedDiff(directory, entry) {
  const patch = await readFile(join(directory, 'vorschlag.patch'));
  if (createHash('sha256').update(patch).digest('hex') !== entry.hash) throw new Error('Diff verändert');
  return patch.toString();
}

export function lineCounts(diff) {
  let added = 0, removed = 0, hunk = false;
  for (const line of diff.split('\n')) {
    if (line.startsWith('diff --git')) hunk = false;
    if (line.startsWith('@@ ')) hunk = true;
    if (hunk && line.startsWith('+')) added++;
    if (hunk && line.startsWith('-')) removed++;
  }
  return { added, removed };
}

const interval = 7200000;
export function drought(tests, runs, now = Date.now()) {
  let last = 0;
  for (const r of runs) {
    if (r.applied && !r.reverted) last = Math.max(last, Date.parse(r.changeHistory?.at(-1)?.at ?? r.updatedAt) || 0);
  }
  let first, previous;
  for (const t of tests) {
    const time = Date.parse(t.at);
    if (time <= last || time > now) continue;
    if (!first || time - previous > 1800000) first = time;
    previous = time;
  }
  if (!first || now - previous > 1800000) return { stalled: false };
  return { since: new Date(first).toISOString(), stalled: now - first >= interval };
}

export function verdict(run) {
  const project = run.mode === 'project-lead';
  const checks = project ? (run.projectChecks ?? []).filter(c => c.phase === 'regression' &&
    c.attempt === (run.projectAttempt ?? 0)) : run.results ?? [];
  const passed = checks.length > 0 && checks.every(c => project ? c.status === 'passed' : c.passed && !c.inconclusive);
  return { passed: Boolean(passed && ['completed','project-open'].includes(run.status)),
    tester: project ? [...new Set(checks.map(c => c.worker).filter(Boolean))].join(', ') : run.testerName ?? run.assigneeName };
}
