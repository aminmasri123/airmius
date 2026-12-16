const shared = 'shared';
const exclusive = 'exclusive';

export const workspaceRead = { checkout: shared };
export const workspaceWrite = { checkout: exclusive };
export const codexWork = { codex: exclusive };
// Each actual test claims checkout via withResources. A waiting coordinator holds no files.
export const routineWork = { routine: exclusive };

export function employeesWork(ids) {
  return Object.fromEntries(ids.filter(Boolean).map(id => [`employee:${id}`, exclusive]));
}

export function airmiusWork(job, ids = []) {
  const people = employeesWork(ids);
  const common = { ...workspaceRead, ...people };
  switch (job.type) {
    case 'browser':
      return { ...common, browserQa: exclusive, webAssets: shared };
    case 'build':
      return { ...common, webAssets: exclusive };
    case 'flutter':
      return { ...common, flutter: exclusive };
    case 'php':
    case 'lint':
      return common;
    default:
      throw new Error('Das Prüfprofil hat keinen definierten Ressourcenbedarf.');
  }
}

export function teamBrowserWork(checks) {
  return { ...workspaceRead, webAssets: shared, largeBrowserGroup: exclusive, ...employeesWork(checks.map(check => check.id)) };
}

export function localBrowserWork(project) {
  const people = employeesWork(['benjamin']);
  if (!project?.target) return people;
  const target = new URL(project.target).origin;
  return target === 'http://127.0.0.1:43211' ? { ...people, browserQa: exclusive, webAssets: shared }
    : { ...people, [`site:${target}`]: exclusive };
}

export function overlap(left, right) {
  return Object.keys(left).find(key => Object.hasOwn(right, key) && (left[key] === exclusive || right[key] === exclusive));
}

export function resourceTitle(key, employeeName) {
  if (key.startsWith('employee:')) return `Mitarbeiter ${employeeName(key.slice(9)) ?? key.slice(9)}`;
  if (key.startsWith('site:')) return 'dieselbe lokale Testseite';
  return ({ checkout: 'Airmius-Arbeitsdateien', codex: 'Codex-Ausführung', routine: 'Dauerprüfung',
    browserQa: 'gemeinsame Browser-Testinstanz mit Testdaten', webAssets: 'lokales Web-Build',
    flutter: 'Flutter-Arbeitsverzeichnis', largeBrowserGroup: 'paralleler Team-Browserlauf' })[key];
}
