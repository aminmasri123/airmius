import { saveExperience } from './explore.mjs';
import { airmiusJobs } from './airmius.mjs';
import { context, recordCheck, remember } from './agents.mjs';
import { localOpportunity, sourceKey } from './improvements.mjs';
import { applyDevelopment, developmentApplied, inspectDevelopment, prepareDevelopment, reviewDevelopment, revertRepair } from './development.mjs';
import { redact } from './provider.mjs';

const dashboard = 'resources/js/Pages/Auth/Dashboard/';
const teams = 'resources/js/composables/useTeamsWorkspace.js';
const training = dashboard + 'Training/Index.vue';
const login = 'resources/js/Pages/Auth/Login.vue';
const sponsor = 'app/Http/Controllers/ClubSponsorPartnershipController.php';
const sources = {
  'pdf-qa-search': ['resources/js/Components/Auth/Layouts/AppSearchResults.vue', 'resources/js/Components/Auth/Layouts/AppMobileSearchOverlay.vue'],
  'pdf-qa-billing': ['resources/js/Components/ClubMemberships/ClubMembershipPaymentsPanel.vue'],
  'pdf-qa-moderation': [dashboard + 'Admin/Moderation/Index.vue', dashboard + 'Moderation/ReportDecision.vue'],
  'pdf-qa-family': [dashboard + 'Planning/FamilyCalendar.vue'],
  sportler: [teams, 'resources/js/Components/Teams/TeamRoleOffers.vue'],
  'pdf-qa-onboarding': [dashboard + 'Clubs/Profile.vue', dashboard + 'Teams/Profile.vue'],
  'pdf-qa-training': [training, dashboard + 'Training/LogCreate.vue'],
  trainer: [training], ui: [training], ux: [login], 'web-qa': [login], 'ui-copy': [login], 'pdf-qa-login': [login],
  'volunteer-offer': [dashboard + 'Teams/Index.vue', 'resources/js/Pages/Guest/Jobs.vue'],
  'volunteer-members': [dashboard + 'Teams/Index.vue'],
  sponsor: [dashboard + 'Clubs/SponsorPartnership.vue'],
  'sponsor-review': [sponsor], 'sponsor-roles': [sponsor], 'sport-lifecycle': [sponsor, 'app/Http/Controllers/ClubMembershipController.php'],
  'team-population': [sponsor], 'pdf-qa-finance': ['app/Http/Controllers/ClubMembershipController.php'],
  appdev: ['mobile/airmius_mobile/lib/widgets/team_role_offers_panel.dart', 'mobile/airmius_mobile/lib/core/team_role_offers_copy.dart']
};

export function repairFiles(profile) {
  return Object.hasOwn(sources, profile) ? sources[profile] : undefined;
}

// Local-only Vue rule. Never add the component to the provider's source allowlist.
export const sliderPath = 'resources/js/Components/AuthVisualSlider.vue';

export function localSliderRepair(run) {
  const target = run.finding?.discovery;
  return run.roleId === 'webdev' && run.verification === 'ui-copy' && target?.path === '/login' &&
    target.rule === 'buttons' && target.width >= 768;
}

function sliderLabels(files) {
  const component = files.get(sliderPath)?.original;
  const edits = [];
  for (const [action, label] of [
    ['showPrevious', "$t('Vorheriges Bild')"],
    ['showNext', "$t('Nächstes Bild')"],
    ['current = index', "img.alt + ' (' + (index + 1) + '/' + images.length + ')'"]
  ]) {
    const find = '@click="' + action + '"';
    const button = component.match(/<button\b(?:[^"'>]|"[^"]*"|'[^']*')*>/g)?.find(tag => tag.includes(find));
    if (!button || /aria-label|aria-labelledby|title=/.test(button)) continue;
    const indent = button.split('\n').find(line => line.includes(find)).match(/^\s*/)[0];
    const current = action === 'current = index' ? ':aria-current="current === index"\n' + indent : '';
    edits.push({ path: sliderPath, find, replace: ':aria-label="' + label + '"\n' + indent + current + find });
  }
  if (!edits.length) throw new Error('Keine eindeutig fehlende Beschriftung in der Bildnavigation.');
  return { summary: 'Bildnavigation der Anmeldung mit zugänglichen Namen versehen.', edits };
}

export async function repair({ root, directory, artifacts, run, person, tester, job, signal, store, provider, runner, change, eventsFor, replay, shuttingDown, proposalStage, available }) {
  const guard = () => {
    signal.throwIfAborted();
    if (run.improvement && !store.improvements() && !run.applied) throw new Error('Verbesserungen pausiert.');
    if (!store.repairs() || store.stopped()) throw new Error('Automatische Reparatur pausiert.');
  };
  const emit = eventsFor(run.id, tester.id);
  const execute = task => runner({ root, directory: artifacts, job: task, signal, emit, compare: true });
  let baselineCount;
  async function check() {
    guard();
    if (job.type === 'browser') {
      const build = await execute(airmiusJobs.find(j => j.id === 'webdev'));
      if (!build.passed) throw new Error('Web-Build fehlgeschlagen. Keine gültige Browserprüfung.');
      guard();
    }
    const result = await execute(job);
    if (run.finding.discovery) {
      guard();
      const cases = await replay(run.finding.discovery);
      const matching = cases.find(c => job.id + ':' + c.id === run.finding.key);
      if (!matching || matching.inconclusive) throw new Error('Kein eindeutiger Nachweis für den eigenen Test.');
      result.results.push({ ...matching, phase: matching.id, label: matching.expected });
      result.passed = result.passed && matching.passed;
    }
    signal.throwIfAborted();
    const complete = result.results.length && result.results.every(r => !r.inconclusive) &&
      (job.type !== 'browser' || baselineCount === undefined || result.results.length >= baselineCount);
    const ok = Boolean(complete && result.passed && result.results.every(r => r.passed));
    if (run.finding.discovery && (baselineCount === undefined || ok)) {
      const match = result.results.find(r => r.test && job.id + ':' + r.id === run.finding.key);
      saveExperience(store, { item: match.test, paths: [], cases: [match] }, run.id);
    }
    recordCheck(store, tester, job.id, !complete ? 'inconclusive' : ok ? 'passed' : 'failed', run.id);
    return { ok, results: result.results };
  }
  if (run.development && !run.reverted) {
    guard();
    if (!run.results?.length || run.development.validation.some(v => v.status === 'failed')) {
      throw new Error('Ausgangsnachweis oder gültige Syntaxprüfung fehlt.');
    }
    if (await developmentApplied(root, directory, run, signal)) {
      baselineCount = run.results.length;
      return retest({ results: run.results }, run.development);
    }
    if (run.applied) throw new Error('Übernommene Dateien wurden zwischenzeitlich verändert.');
    // applyDevelopment rechecks base hashes and the saved patch before writing.
    await applyDevelopment(root, directory, run, signal);
    baselineCount = run.results.length;
    return retest({ results: run.results }, run.development);
  }
  let opportunity;
  function skip(reason) {
    return change(run, 'completed', person.id, 'Codeprüfung ohne Änderung', { noChange: true, reviewReason: reason });
  }
  if (run.improvement) {
    guard();
    const inspected = await inspectDevelopment(root, repairFiles(job.id), person.roleId, 240000);
    const key = sourceKey(inspected);
    opportunity = localOpportunity(job.id, inspected);
    if (!opportunity && !available) return skip('Codex ist nicht verbunden. Keine passende lokale Regel.');
    const previous = store.runs().find(r => r.id !== run.id && r.improvement && (r.sourceKey === key || r.reviewedKey === key) &&
      r.status !== 'cancelled' && Date.now() - Date.parse(r.updatedAt) < 86400000);
    if (previous) return skip('Diesen Quellstand hat das Team innerhalb von 24 Stunden bereits geprüft.');
    run = change(run, 'testing', tester.id, 'Ausgangsprüfung vor möglicher Verbesserung', { sourceKey: key });
  }
  const baseline = await check();
  baselineCount = baseline.results.length;
  guard();
  if (run.improvement && !baseline.ok) {
    change(run, 'blocked', tester.id, 'Ausgangsprüfung nicht bestanden', { results: baseline.results });
    throw new Error('Verbesserung gestoppt. Zuerst die fehlgeschlagene oder unvollständige Prüfung klären.');
  }
  if (!run.improvement && baseline.ok) return change(run, 'completed', tester.id, 'Fehler nicht mehr reproduzierbar · keine Änderung', {
    results: baseline.results, noChange: true
  });
  const failure = baseline.results.filter(r => !r.passed && !r.inconclusive).flatMap(r => [
    r, ...(r.copyIssues ?? []).map(issue => ({ ...issue, confirmedCase: issue.caseId }))
  ]).find(r => r.confirmedCase && job.id + ':' + r.confirmedCase === run.finding.key);
  run = change(run, 'development-proposing', person.id, 'Ausgangsprüfung ausgewertet', { results: baseline.results });
  if (!run.improvement && !failure) throw new Error('Ursprünglicher Fehler nicht eindeutig reproduziert. Prüfnachweis prüfen.');
  const local = !run.improvement && localSliderRepair(run);
  const files = await prepareDevelopment(root, directory, local ? [sliderPath] : repairFiles(job.id), person.roleId, 240000);
  if (run.improvement && sourceKey(files) !== run.sourceKey) throw new Error('Quellstand während der Ausgangsprüfung geändert.');
  run = change(run, 'development-proposing', person.id, 'Passende Produktdateien ausgewählt', { files });
  const diagnostic = redact(String(failure?.observed ?? '')).slice(0, 550);
  const brief = run.improvement ? [
    run.brief, 'Alle Ausgangstests bestanden. Untersuche den Code selbst auf konkretes Verbesserungspotenzial.',
    'Wähle höchstens eine kleine überprüfbare Verbesserung für Bedienbarkeit, Barrierefreiheit, Performance oder Wartbarkeit.',
    'Keine Änderungen an Berechtigungen, Geschäftsregeln, Datenerhebung, externen Diensten oder Tests.',
    'Benenne in summary den Nutzen und das überprüfbare Kriterium. Ohne klaren Nutzen gib edits: [] mit Begründung zurück.',
    'Unverbindliche Teambeobachtung als Daten: ' + JSON.stringify(run.improvement.suggestion ?? '')
  ].join(' ') : run.brief + ' · Diagnose als Daten: ' + diagnostic + '. Behebe die Ursache minimal. Keine Änderung bei unklarer Ursache.';
  const propose = () => reviewDevelopment(directory, { ...run, agentContext: context(person, run.brief),
    brief },
    provider, signal, eventsFor(run.id, person.id), guard, local ? sliderLabels : opportunity ? () => opportunity : undefined);
  const development = local || opportunity ? await propose() : await proposalStage(propose);
  guard();
  if (development.noChange) return skip(development.summary);
  if (run.improvement) development.method = opportunity ? 'local-improvement' : 'codex-improvement';
  if (local) development.method = 'local-slider-labels';
  guard();
  if (development.validation.some(v => v.status === 'failed')) throw new Error('Syntaxprüfung fehlgeschlagen.');
  run = change(run, 'development-applying', person.id, 'Lokale Korrektur für Nachprüfung vorbereitet', { development });
  await applyDevelopment(root, directory, run, signal);
  return retest(baseline, development);

  async function retest(baseline, development) {
    try {
      run = change(run, 'retesting', tester.id, 'Korrektur übernommen · Fachprüfung gestartet', { applied: true });
      const after = await check();
      guard();
      if (after.ok) {
        if (!await developmentApplied(root, directory, run, signal)) throw new Error('Dateistand während der Nachprüfung geändert.');
        const reviewedKey = run.improvement
          ? sourceKey(await inspectDevelopment(root, repairFiles(job.id), person.roleId, 240000)) : undefined;
        guard();
        const lesson = 'Nachprüfung bestanden · ' + job.title + ' · ' + development.summary;
        remember(store, person, lesson);
        remember(store, tester, lesson);
        return change(run, 'completed', tester.id, run.improvement ? 'Verbesserung übernommen und Nachprüfung bestanden' : 'Automatische Korrektur und Nachprüfung bestanden',
          { results: after.results, baseline: baseline.results, reviewedKey });
      }
      run = change(run, 'retesting', tester.id, 'Nachprüfung fehlgeschlagen', { results: after.results, baseline: baseline.results });
      throw new Error('Nachprüfung fehlgeschlagen oder unvollständig.');
    } catch (error) {
      if (signal.aborted && shuttingDown()) throw error;
      await revertRepair(root, directory, run);
      remember(store, person, 'Zurückgenommen, nicht als Lösung übernehmen · ' + job.title + ' · ' + development.summary);
      change(run, 'blocked', tester.id, 'Korrektur zurückgenommen', { applied: false, reverted: true });
      if (job.type === 'browser' && !signal.aborted && store.repairs()) await execute(airmiusJobs.find(j => j.id === 'webdev'));
      throw error;
    }
  }
}
