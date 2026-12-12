import { randomUUID } from 'node:crypto';
import { join } from 'node:path';
import { airmiusJobs } from './airmius.mjs';
import { applyDevelopment, developmentApplied, prepareDevelopment, reviewDevelopment } from './development.mjs';
import { planProject, projectEvidence, projectProfiles, projectSources } from './project-plan.mjs';

const normalizeName = name => name.normalize('NFKC').toLocaleLowerCase('de');
const nameWords = value => normalizeName(value).match(/[\p{L}\p{M}\p{N}]+/gu)?.join(' ') ?? '';

export function attachProjectLead({
  workspaceRoot, provider, workspaceJobRunner, startStep, change: progress, eventsFor, directory, teamMember, store,
  activeAgent, field, InputError
}) {
  const candidateDirectory = run => join(directory(run.id), 'entwicklung', run.candidateId);
  const issue = message => new InputError(message, 409);

  function manager(run) {
    const person = teamMember('orion', run.assignee);
    if (!person) throw issue('Lege eine aktive Projektleitung an.');
    return person;
  }

  function worker(role, id) {
    const person = teamMember(role, id);
    if (!person) throw issue('Für einen Teilauftrag fehlt eine aktive Person mit der benötigten Rolle.');
    return person;
  }

  async function checks(run, phase, signal) {
    const planned = run.projectPlan.checks.map(item => projectProfiles.find(job => job.id === item.profile));
    const build = airmiusJobs.find(job => job.id === 'webdev');
    const jobs = phase === 'regression' && planned.some(job => job.type === 'browser')
      ? [build, ...planned.filter(job => job.id !== build.id)]
      : planned;
    for (const job of jobs) {
      signal.throwIfAborted();
      const attempt = run.projectAttempt ?? 0;
      const key = phase + '-' + attempt + '-' + job.id;
      if (run.projectChecks.some(item => item.key === key && ['passed', 'failed', 'inconclusive'].includes(item.status))) continue;
      const person = worker(job.agent, run.projectPlan.checks.find(item => item.profile === job.id)?.workerId);
      activeAgent(person.id);
      const item = { key, profile: job.id, title: job.title, phase, attempt, status: 'running', worker: person.name };
      const before = run.projectChecks.filter(entry => entry.key !== key);
      run = progress(run, 'testing', person.id, job.title + ' · gestartet', { projectChecks: [...before, item] });
      const emit = eventsFor(run.id, person.id);
      const { passed, results } = await workspaceJobRunner({
        root: workspaceRoot, directory: join(directory(run.id), 'artifacts'), job, signal,
        emit: (type, title, data = {}) => emit(type, title, data.phase ? { ...data, phase: key + '-' + data.phase } : data)
      });
      signal.throwIfAborted();
      if (!results.length) throw new Error('Das Prüfprofil hat keine Prüfnachweise geliefert.');
      const ok = passed && results.every(result => result.passed);
      const state = ok ? 'passed' : results.some(result => result.inconclusive) ? 'inconclusive' : 'failed';
      const scope = phase === 'baseline' ? 'Ausgangsprüfung' : 'Nachprüfung';
      const outcome = { passed: 'bestanden', failed: 'fehlgeschlagen', inconclusive: 'ohne eindeutiges Ergebnis' }[state];
      run = progress(run, 'testing', person.id, job.title + ' · ' + outcome, {
        projectChecks: [...before, { ...item, status: state, checkedAt: new Date().toISOString() }],
        results: [...run.results, ...results.map(result => ({
          ...result, phase: key + '-' + result.phase, label: scope + ' · ' + (result.label ?? result.expected)
        }))]
      });
      if (phase === 'regression' && job.id === build.id && !ok) break;
    }
    return run;
  }

  function finish(run) {
    const phase = run.applied ? 'regression' : 'baseline';
    const evidence = run.projectChecks.filter(item => item.phase === phase && item.attempt === (run.projectAttempt ?? 0));
    if (evidence.some(item => item.status === 'inconclusive')) {
      return progress(run, 'blocked', run.assignee, 'Mindestens eine Projektprüfung hat kein eindeutiges Ergebnis', {
        error: 'Wiederhole den Prüflauf. Ein beendeter oder übersprungener Browsertest reicht für die Abnahme nicht aus.'
      });
    }
    if (evidence.some(item => item.status === 'failed')) {
      return progress(run, 'failed', run.assignee, 'Mindestens eine Projektprüfung ist fehlgeschlagen');
    }
    if (!evidence.length || run.projectPlan.open.length) {
      return progress(run, 'project-open', run.assignee, 'Projektaufgaben ausgeführt · Abnahmepunkte offen');
    }
    return progress(run, 'completed', run.assignee, 'Geplante Projektprüfungen bestanden');
  }

  async function nextChange(run, signal) {
    signal.throwIfAborted();
    activeAgent(run.assignee);
    const attempt = run.projectAttempt ?? 0;
    if (run.projectChecks.some(entry => entry.phase === 'baseline' && entry.attempt === attempt && entry.status === 'inconclusive')) {
      return finish(run);
    }
    for (const [index, item] of run.projectPlan.changes.entries()) {
      if (run.projectChanges.some(entry => entry.index === index && ['applied', 'skipped'].includes(entry.status))) continue;
      const previous = run.projectChanges.filter(entry => entry.index !== index);
      const failed = run.projectChecks.some(entry => entry.phase === 'baseline' && entry.attempt === attempt && entry.status === 'failed');
      if (item.condition === 'failed-checks' && !failed) {
        run = progress(run, 'executing', run.assignee, 'Entwicklungsauftrag entfällt nach bestandener Ausgangsprüfung', {
          projectChanges: [...previous, { index, status: 'skipped' }]
        });
        continue;
      }
      const person = worker(item.role, item.workerId);
      const candidateId = randomUUID();
      const entries = run.projectSources?.[index] ?? item.files;
      let files;
      try {
        const paths = await projectSources(workspaceRoot, { ...item, files: entries }, signal);
        files = await prepareDevelopment(workspaceRoot, candidateDirectory({ ...run, candidateId }), paths, item.role);
      } catch (error) {
        signal.throwIfAborted();
        if (error.status !== 400 && error.status !== 409) throw error;
        return progress(run, 'project-source-question', 'ceo', 'Projektleitung benötigt einen eindeutigen Dateiumfang', {
          projectPhase: 'development', candidateIndex: index, files: [], development: undefined,
          sourceIssue: { entries, message: error.message }
        });
      }
      signal.throwIfAborted();
      return progress(run, 'source-approval', 'ceo', 'Entwicklungsauftrag vorbereitet · Quellfreigabe offen', {
        projectPhase: 'development', candidateId, candidateIndex: index, files, roleId: item.role,
        developerId: person.id, development: undefined, sourceIssue: undefined,
        projectChanges: [...previous, { index, status: 'source-approval', worker: person.name }]
      });
    }
    if (!run.applied) return finish(run);
    run = progress(run, 'testing', run.assignee, 'Nachprüfung der Änderungen gestartet', { projectPhase: 'regression' });
    return finish(await checks(run, 'regression', signal));
  }

  async function executePlan(run, signal) {
    const brief = ' ' + nameWords([run.brief, ...(run.clarifications ?? []).map(item => item.answer)].join('\n')) + ' ';
    const named = store.employees().filter(person => {
      const name = nameWords(person.name);
      return name && brief.includes(' ' + name + ' ');
    });
    const namedRoles = named.map(({ name, roleId }) => ({ name, roleId }));
    const planned = await planProject(run, provider, projectEvidence(store.runs()), namedRoles, signal, eventsFor(run.id, run.assignee));
    function assign(item, role, title) {
      if (!item.assignee) return item;
      const name = normalizeName(item.assignee);
      const person = named.find(member => member.roleId === role && normalizeName(member.name) === name);
      if (!person) {
        planned.question ||= `Wer soll „${title}“ übernehmen? Für die gewünschte Zuweisung fehlt eine passende aktive Rolle.`;
        return item;
      }
      return { ...item, assignee: person.name, workerId: person.id };
    }
    planned.checks = planned.checks.map(item => {
      const job = projectProfiles.find(profile => profile.id === item.profile);
      return assign(item, job.agent, job.title);
    });
    planned.changes = planned.changes.map(item => assign(item, item.role, item.brief));
    if (planned.question) {
      return progress(run, 'project-question', 'ceo', 'Projektleitung benötigt eine Entscheidung', { projectPlan: planned });
    }
    const active = progress(run, 'executing', run.assignee, 'Projektplan erstellt · Teilaufträge werden ausgeführt', {
      projectPlan: planned, projectPhase: 'baseline'
    });
    return nextChange(await checks(active, 'baseline', signal), signal);
  }

  function plan(run, input, available) {
    if (input.authorized !== true) throw new InputError('Bestätige die Übergabe des Zieltexts an Codex.');
    if (!available) throw issue('Die Codex-Anmeldung ist nicht verfügbar.');
    const person = manager(run);
    const assigned = { ...run, assignee: person.id, assigneeName: person.name, projectPhase: 'plan', error: undefined };
    return startStep(assigned, 'planning', person.id, 'Projektleitung plant mit Codex', executePlan);
  }

  function markChange(run, status, agent, title, patch) {
    const projectChanges = run.projectChanges.map(item => item.index === run.candidateIndex ? { ...item, status } : item);
    return progress(run, status === 'applied' ? 'executing' : status, agent, title, { ...patch, projectChanges });
  }

  return {
    candidateDirectory,
    start(body, available) {
      if (!workspaceRoot) throw issue('Das Airmius-Repository ist nicht eingebunden.');
      return plan({
        id: randomUUID(), mode: 'project-lead', projectId: 'airmius', assignee: body.assignee,
        brief: field(body.brief, 10, 1600, 'Projektziel'), projectChecks: [], projectChanges: [],
        results: [], createdAt: new Date().toISOString()
      }, body, available);
    },
    trigger(run, action, input, available) {
      if (!workspaceRoot) throw issue('Das Airmius-Repository ist nicht eingebunden.');
      if (action === 'replan-project' && ['project-open', 'source-approval'].includes(run.status) && !run.applied) {
        return plan({
          ...run, projectPlan: undefined, projectChanges: [], projectAttempt: (run.projectAttempt ?? 0) + 1,
          files: undefined, candidateId: undefined, candidateIndex: undefined, developerId: undefined, roleId: undefined
        }, input, available);
      }
      if (action === 'answer-project' && run.status === 'project-question') {
        const parts = run.clarifications ?? [];
        if (parts.length >= 5) throw issue('Bitte formuliere das Projektziel mit den bisherigen Entscheidungen als neuen Auftrag.');
        return plan({ ...run, clarifications: [...parts, {
          question: run.projectPlan.question, answer: field(input.answer, 3, 1000, 'Antwort')
        }] }, input, available);
      }
      if (action === 'resolve-project-sources' && run.status === 'project-source-question') {
        const person = manager(run);
        const paths = field(input.paths, 5, 1250, 'Dateiliste').split(/\r?\n/).map(path => path.trim()).filter(Boolean);
        if (paths.length > 6) throw new InputError('Wähle höchstens sechs Dateien.');
        return startStep({
          ...run, projectSources: { ...run.projectSources, [run.candidateIndex]: paths }
        }, 'executing', person.id, 'Projektleitung prüft die Dateiliste lokal', nextChange);
      }
      if (action === 'resume-project' && ['blocked', 'interrupted', 'failed'].includes(run.status)) {
        if (run.projectPhase === 'plan') return plan(run, input, available);
        const person = manager(run);
        const incomplete = run.projectChecks.some(item =>
          item.attempt === (run.projectAttempt ?? 0) && item.status === 'inconclusive');
        const projectAttempt = (run.projectAttempt ?? 0) + Number(run.status === 'failed' || incomplete);
        return startStep({ ...run, error: undefined, projectAttempt }, 'executing', person.id, 'Projektauftrag wird fortgesetzt', async (updated, signal) => {
          if (updated.projectPhase === 'baseline') return nextChange(await checks(updated, 'baseline', signal), signal);
          if (updated.projectPhase === 'regression') return finish(await checks(updated, 'regression', signal));
          if (updated.projectPhase === 'apply') {
            if (await developmentApplied(workspaceRoot, candidateDirectory(updated), updated, signal)) {
              return nextChange(markChange(updated, 'applied', 'ceo', 'Bereits angewendete Änderung verifiziert', {
                applied: true, projectPhase: 'development'
              }), signal);
            }
            return markChange(updated, 'development-review', 'ceo', 'Lokale Übernahme erneut prüfen', {});
          }
          return nextChange(updated, signal);
        });
      }
      if (action === 'send-development' && run.status === 'source-approval') {
        if (input.authorized !== true) throw new InputError('Bestätige die Übergabe der angegebenen Dateien an Codex.');
        if (input.candidateId !== run.candidateId) throw issue('Der Quellumfang hat sich geändert. Prüfe den aktuellen Teilauftrag.');
        if (!available) throw issue('Die Codex-Anmeldung ist nicht verfügbar.');
        const person = teamMember(run.roleId, run.developerId);
        if (!person) throw issue('Für den Entwicklungsauftrag fehlt ein aktiver Mitarbeiter.');
        const projectChanges = run.projectChanges.map(item => item.index === run.candidateIndex
          ? { ...item, status: 'development-proposing' } : item);
        return startStep({ ...run, projectChanges }, 'development-proposing', person.id, 'Freigegebene Quellen an Codex übergeben', async (updated, signal) => {
          const item = updated.projectPlan.changes[updated.candidateIndex];
          const candidate = { ...updated, brief: item.brief };
          const proposal = await reviewDevelopment(candidateDirectory(updated), candidate, provider, signal, eventsFor(run.id, person.id));
          signal.throwIfAborted();
          markChange(updated, 'development-review', 'ceo', 'Änderungsvorschlag und Syntaxprüfungen liegen vor', { development: proposal });
        });
      }
      if (action === 'apply-development' && run.status === 'development-review') {
        if (input.approved !== true) throw new InputError('Bestätige die Übernahme des geprüften Vorschlags.');
        if (input.candidateId !== run.candidateId || input.patchHash !== run.development.patchHash) {
          throw issue('Der Vorschlag hat sich geändert. Prüfe den aktuellen Diff.');
        }
        if (run.development.validation.some(item => item.status === 'failed')) {
          throw issue('Der Vorschlag enthält eine fehlgeschlagene Syntaxprüfung.');
        }
        const projectChanges = run.projectChanges.map(item => item.index === run.candidateIndex
          ? { ...item, status: 'development-applying' } : item);
        return startStep({ ...run, projectChanges, projectPhase: 'apply' }, 'development-applying', 'ceo', 'Lokale Übernahme freigegeben', async (updated, signal) => {
          await applyDevelopment(workspaceRoot, candidateDirectory(updated), updated, signal);
          return nextChange(markChange(updated, 'applied', 'ceo', 'Änderung im lokalen Airmius-Checkout übernommen', {
            applied: true, projectPhase: 'development'
          }), signal);
        });
      }
      throw issue('Diese Aktion ist für den Projektauftrag derzeit nicht verfügbar.');
    }
  };
}
