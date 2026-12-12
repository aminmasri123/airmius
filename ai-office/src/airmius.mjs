import { execFile, spawn, spawnSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { existsSync } from 'node:fs';
import { copyFile, mkdir, realpath } from 'node:fs/promises';
import { dirname, isAbsolute, join, relative, sep } from 'node:path';
import { redact } from './provider.mjs';

export const handbookUrl = 'https://www.canva.com/design/DAHdhBpn3lM/edit';
export const firstHandbookId = '104f9346-313b-4acd-8dc6-18e9f16a06d5';

export const airmiusProject = Object.freeze({
  id: 'airmius',
  name: 'Airmius',
  kind: 'airmius',
  target: 'http://127.0.0.1:43211/',
  expected: 'Rollenbasierte Abläufe in der lokalen Airmius-Testinstanz'
});

export const airmiusPeople = Object.freeze([
  { id: 'athlete-qa', name: 'Ethan', role: 'Sportler-Tester', provider: 'Playwright', department: 'Qualitätssicherung', color: '#8bcbd9' },
  { id: 'trainer-qa', name: 'Charlotte', role: 'Trainer-Tests', provider: 'Playwright', department: 'Qualitätssicherung', color: '#e7aa7f' },
  { id: 'sponsor-qa', name: 'Amelia', role: 'Sponsor- und Vereins-Tests', provider: 'Playwright · PHPUnit', department: 'Qualitätssicherung', color: '#ecc57a' },
  { id: 'ux', name: 'Maya', role: 'UX-Expertin', provider: 'Playwright', department: 'Design', color: '#ec9fc5' },
  { id: 'ui', name: 'Henry', role: 'UI-Experte', provider: 'Playwright', department: 'Design', color: '#a5b7f5' },
  { id: 'webdev', name: 'Luna', role: 'Webentwicklerin', provider: 'Vite', department: 'Entwicklung', color: '#c19ffa' },
  { id: 'appdev', name: 'Liam', role: 'App-Entwickler', provider: 'Flutter', department: 'Entwicklung', color: '#91d7ce' },
  { id: 'eva', name: 'Eva', role: 'Handbuch und Dokumentation', provider: 'Canva · Freigabe', department: 'Dokumentation', color: '#e6ae9c' }
]);

const viewports = ['desktop', 'tablet', 'smartphone'];
const browser = (id, agent, title, roles, file, grep) => ({ id, agent, title, roles, file, grep, type: 'browser' });

export const airmiusJobs = Object.freeze([
  { ...browser('handbook', 'sponsor-qa', 'Canva-Handbuch fortsetzen', 'Sponsor und Vereinsverantwortlicher',
    'sponsor-handbook.spec.mjs'), handbook: true, assigneeRole: 'eva' },
  browser('sportler', 'athlete-qa', 'Sportler und Teammitglied prüfen', 'Sportler, Teammitglied, Vereinsverantwortlicher',
    'team-role-handbook.spec.mjs'),
  browser('trainer', 'trainer-qa', 'Training und Feedback prüfen', 'Trainer und Sportler',
    'training-feedback-handbook.spec.mjs'),
  browser('sponsor', 'sponsor-qa', 'Sponsoring-Anfrage im Web prüfen', 'Sponsor und Vereinsverantwortlicher',
    'sponsor-handbook.spec.mjs'),
  { id: 'sponsor-roles', agent: 'sponsor-qa', title: 'Sponsorenrollen prüfen', roles: 'Inhaber, Kampagnenverwaltung und weitere Organisationen',
    type: 'php', testFile: 'SponsorOrganizationWorkspaceTest.php' },
  { ...browser('web-qa', 'benjamin', 'Web-Grundfunktionen prüfen', 'Gast, Sportler und Vereinsverantwortlicher',
    'airmius.spec.mjs', 'Gast wird|Sportler kann sich anmelden|Vereinsverantwortlicher'),
    scope: 'Gastweiterleitung, Sportleranmeldung und Zugriff auf die Vereinsverwaltung.' },
  { ...browser('volunteer-offer', 'benjamin', 'Ehrenamtsangebot und Bewerbungen prüfen', 'Vereinsverantwortlicher, Sportler und Gast',
    'volunteer-offer.spec.mjs', 'Öffentliches Ehrenamtsangebot'),
    scope: 'Der Verein veröffentlicht ein Angebot. Sportler und Gast bekunden ihr Interesse. Der Verein sieht beide Bewerbungen.',
    limit: 'Das Profil prüft die öffentliche Variante. Für Mitgliederangebote gibt es ein eigenes Prüfprofil.' },
  { ...browser('volunteer-members', 'athlete-qa', 'Ehrenamtsangebot für Vereinsmitglieder prüfen', 'Vereinsverantwortlicher, aktives Vereinsmitglied, Gast und Mitglied eines fremden Vereins',
    'volunteer-offer.spec.mjs', 'Ehrenamtsangebot für Vereinsmitglieder'),
    scope: 'Der Verein veröffentlicht ein Mitgliederangebot und erhält die Bewerbung eines aktiven Mitglieds. Gäste und Mitglieder anderer Vereine sehen das Angebot nicht. Ihre Bewerbungen werden abgewiesen.' },
  { ...browser('pdf-qa-login', 'benjamin', 'T01-05 Anmeldung und aktiven Arbeitsbereich prüfen',
    'Sportler, Trainer, zwei Vereinskontexte und Sponsor', 'pdf-qa-onboarding.spec.mjs', 'T01-05 '),
    scope: 'Anmeldung, zulässige Rollenstartseiten und Auswahl des Arbeitsbereichs mit getrennten lokalen Testkonten.' },
  { ...browser('pdf-qa-onboarding', 'athlete-qa', 'T37-01 Neuer Sportler vom Konto bis zum Training',
    'Neuer Sportler und Vereinsverantwortlicher', 'pdf-qa-onboarding.spec.mjs', 'T37-01 '),
    scope: 'Registrierung, Bestätigung über die lokale Testmail, Vereinsaufnahme, Teambeitritt und Trainingszugang.' },
  { ...browser('pdf-qa-training', 'trainer-qa', 'T37-10 Plan, Protokoll und Trainerfeedback prüfen',
    'Trainer und Sportler', 'pdf-qa-training.spec.mjs', 'T37-10 '),
    scope: 'Trainingsplan veröffentlichen, Leistung protokollieren, antworten und die Wochenübersicht prüfen.' },
  { id: 'pdf-qa-finance', agent: 'sponsor-qa', title: 'T48-01 Vereinsaufnahme und Teilzahlung auf dem Server prüfen',
    roles: 'Sportler, Vereinsverantwortlicher, Finanzrolle und fremder Verein', type: 'php',
    testFile: 'ClubMembershipApplicationFlowTest.php', filter: 'test_web_application_through_partial_dues_payment_with_separate_club_roles',
    scope: 'Web-Antrag, Aufnahme, Rechnung über 80 Euro, Buchung über 10 Euro, 70 Euro offen im Konto und Vereinsbereich sowie Trennung zum anderen Verein.',
    limit: 'Geprüft werden die Web-Endpunkte und deren Ausgaben. Ein Gerätewechsel im Browser bleibt offen.' },
  { ...browser('pdf-qa-moderation', 'benjamin', 'T48-02 Beitragsmeldung, Moderation und Einspruch prüfen',
    'Autor, meldender Sportler und Plattformmoderation', 'pdf-qa-community.spec.mjs', 'T48-02 '),
    scope: 'Beitrag melden, Entscheidung zum Beitrag erhalten, als Autor Einspruch einlegen und Entscheidung der Moderation prüfen.' },
  { ...browser('pdf-qa-family', 'athlete-qa', 'T48-03 Familienkalender und Entzug des Zugriffs prüfen',
    'Elternperson, zwei Kinder und zwei Vereine', 'pdf-qa-community.spec.mjs', 'T48-03 '),
    scope: 'Terminantwort für Kind A, Wechsel zu Kind B, Entzug für A in der Mitgliederverwaltung und Prüfung beider angemeldeten Sitzungen.',
    limit: 'Die Browsergeräte werden mit getrennten Chromium-Sitzungen simuliert.' },
  browser('ux', 'ux', 'Einstieg und Orientierung prüfen', 'Gast und angemeldeter Sportler',
    'airmius.spec.mjs', 'Gast wird|Sprachwechsel aktualisiert'),
  browser('ui', 'ui', 'Responsive Trainingsansicht prüfen', 'Sportler und Trainer',
    'training-feedback-handbook.spec.mjs'),
  { id: 'backend', agent: 'leo', title: 'Laravel-Quellcode auf PHP-Syntax prüfen', roles: 'Partnerschaften und Vereinsverwaltung', type: 'lint' },
  { id: 'webdev', agent: 'webdev', title: 'Isoliertes Web-Build erzeugen', roles: 'Airmius-Weboberfläche', type: 'build' },
  { id: 'appdev', agent: 'appdev', title: 'Flutter-Teamrollen testen', roles: 'Teammitglied · App-Oberfläche', type: 'flutter' }
]);

const essentials = Object.fromEntries(Object.entries(process.env)
  .filter(([name]) => /^(path|systemroot|windir|systemdrive|comspec|pathext|temp|tmp|tmpdir|home|userprofile|localappdata|appdata|programfiles(?:\(x86\))?|programw6432|programdata)$/i.test(name)));

function command(binary, args, { cwd, env, signal, max = 800_000 }) {
  const deadline = AbortSignal.any([signal, AbortSignal.timeout(480_000)]);
  deadline.throwIfAborted();
  return new Promise((resolve, reject) => {
    const child = spawn(binary, args, { cwd, env, windowsHide: true });
    let stdout = '';
    let stderr = '';
    let problem;
    const stop = () => {
      if (process.platform === 'win32' && child.pid) {
        execFile('taskkill.exe', ['/PID', String(child.pid), '/T', '/F'], { windowsHide: true }, () => {});
      } else {
        child.kill('SIGTERM');
      }
    };
    deadline.addEventListener('abort', stop, { once: true });
    child.stdout.setEncoding('utf8').on('data', chunk => { stdout = (stdout + chunk).slice(-max); });
    child.stderr.setEncoding('utf8').on('data', chunk => { stderr = (stderr + chunk).slice(-3000); });
    child.on('error', error => { problem = error; });
    child.on('close', code => {
      deadline.removeEventListener('abort', stop);
      if (deadline.aborted) return reject(deadline.reason);
      if (problem) return reject(problem);
      resolve({ code, stdout, stderr });
    });
  });
}

function specs(suite) {
  return [...(suite.specs ?? []), ...(suite.suites ?? []).flatMap(specs)];
}

async function checkLocalQa(signal) {
  let response;
  try {
    response = await fetch(new URL('up', airmiusProject.target), {
      redirect: 'manual', signal: AbortSignal.any([signal, AbortSignal.timeout(8000)])
    });
  } catch (error) {
    signal.throwIfAborted();
    if (error.cause?.code === 'ECONNREFUSED') return false;
    throw new Error('Der vorhandene lokale Airmius-Port konnte nicht verifiziert werden.');
  }
  if (!response.ok || response.headers.get('x-airmius-browser-qa') !== 'isolated-sqlite') {
    throw new Error('Auf Port 43211 läuft keine verifizierte isolierte Airmius-Browser-QA-Instanz.');
  }
  return true;
}

async function browserRun(root, directory, job, emit, signal) {
  const suffix = randomUUID().slice(0, 8);
  const output = join(directory, 'playwright-' + suffix);
  await mkdir(output);
  const existing = await checkLocalQa(signal);
  const cli = 'node_modules/@playwright/test/cli.js';
  const args = ['test', `tests/Browser/${job.file}`, '--reporter=json', '--output', output,
    ...viewports.map(name => `--project=${name}`)];
  if (job.grep) args.push('--grep', job.grep);
  const invocation = `node ${cli} ${args.slice(0, 3).join(' ')} · Desktop, Tablet, Smartphone`;
  emit('browser', 'Airmius-Prüfung gestartet', { url: airmiusProject.target, roles: job.roles });
  const result = await command(process.execPath, [cli, ...args], {
    cwd: root, env: { ...essentials, PLAYWRIGHT_BROWSERS_PATH: '0', ...(existing ? {} : { CI: 'true' }), NO_COLOR: '1' }, signal
  });
  let report;
  try { report = JSON.parse(result.stdout); } catch { /* The diagnostic below contains the runner exit. */ }
  const executions = (report?.suites ?? []).flatMap(specs).flatMap(spec =>
    spec.tests.map(test => ({ title: spec.title, viewport: test.projectName, attempt: test.results.at(-1) })));
  const diagnostic = executions.length ? executions.map(item => `${item.viewport} · ${item.title} · ${item.attempt?.status ?? 'not run'}`).join('\n')
    : result.stderr || report?.errors?.map(item => item.message).join('\n') || 'Playwright lieferte keinen ausführbaren Test.';
  emit('terminal', 'Airmius-Testkommando beendet', { command: invocation, output: redact(diagnostic).slice(0, 3200), exitCode: result.code });
  if (!executions.length) throw new Error(diagnostic);
  const results = [];
  let imageNumber = 0;
  const artifactRoot = await realpath(output);
  for (const { title, viewport, attempt } of executions) {
    const phase = `${viewport}-${results.length + 1}`;
    const passed = attempt?.status === 'passed';
    const inconclusive = !attempt || ['timedOut', 'skipped', 'interrupted'].includes(attempt.status);
    const observed = passed ? 'Abnahmekriterien erfüllt.' :
      attempt?.status === 'skipped' || !attempt ? 'Prüfung wurde nicht ausgeführt.' :
        redact(attempt.errors?.[0]?.message ?? attempt.status).slice(0, 420);
    results.push({ passed, inconclusive, expected: title, observed, phase, label: `${viewport} · ${title}`, url: airmiusProject.target });
    emit('test', passed ? 'Prüfung bestanden' : inconclusive ? 'Prüfung ohne eindeutiges Ergebnis' : 'Prüfung nicht bestanden',
      { expected: title, observed, phase, passed });
    for (const attachment of attempt?.attachments ?? []) {
      if (attachment.contentType !== 'image/png' || !attachment.path || imageNumber >= 12) continue;
      const source = await realpath(attachment.path);
      const within = relative(artifactRoot, source);
      if (!within || within === '..' || within.startsWith('..' + sep) || isAbsolute(within)) continue;
      const file = `airmius-${suffix}-${++imageNumber}.png`;
      await copyFile(source, join(directory, file));
      emit('frame', attachment.name, { phase, file, url: airmiusProject.target });
    }
  }
  return { passed: result.code === 0 && results.every(item => item.passed), results };
}

function localTool(root, directory, job) {
  if (job.type === 'lint') {
    return { binary: 'php', args: ['-n', '-l', 'app/Http/Controllers/ClubSponsorPartnershipController.php'], cwd: root };
  }
  if (job.type === 'build') {
    return { binary: process.execPath, args: ['node_modules/vite/bin/vite.js', 'build', '--mode', 'browser-qa'], cwd: root };
  }
  if (job.type === 'flutter') {
    const cwd = join(root, 'mobile', 'airmius_mobile');
    const args = ['--suppress-analytics', 'test', '--no-pub', 'test/team_role_offers_test.dart'];
    const tools = join(dirname(root), 'airmius-tools');
    const sdk = process.env.AI_OFFICE_FLUTTER_SDK || join(tools, 'flutter');
    const dart = join(sdk, 'bin', 'cache', 'dart-sdk', 'bin', process.platform === 'win32' ? 'dart.exe' : 'dart');
    const snapshot = join(sdk, 'bin', 'cache', 'flutter_tools.snapshot');
    if (existsSync(dart) && existsSync(snapshot)) {
      const cache = process.env.PUB_CACHE || (existsSync(join(tools, 'pub-cache')) ? join(tools, 'pub-cache') : undefined);
      return { binary: dart, args: [snapshot, ...args], cwd,
        env: { FLUTTER_ROOT: sdk, ...(cache ? { PUB_CACHE: cache } : {}), CI: 'true' } };
    }
    if (process.platform === 'win32') {
      return { binary: 'cmd.exe', args: ['/d', '/c', 'flutter', ...args], cwd };
    }
    return { binary: 'flutter', args, cwd };
  }
  const probe = spawnSync('php', ['-n', '-r', 'echo PHP_BINARY;'], { env: essentials, encoding: 'utf8', windowsHide: true, timeout: 5000 });
  if (probe.status !== 0 || !probe.stdout.trim()) throw new Error('PHP CLI ist nicht verfügbar.');
  const php = probe.stdout.trim();
  const windowsArgs = process.platform === 'win32' ? [
    '-n', '-d', `extension_dir=${join(dirname(php), 'ext')}`,
    ...['mbstring', 'pdo_sqlite', 'fileinfo', 'openssl', 'gd'].flatMap(extension => ['-d', `extension=${extension}`])
  ] : [];
  return {
    binary: php, cwd: root,
    args: [...windowsArgs, 'vendor/bin/phpunit', '--do-not-cache-result', 'tests/Feature/' + job.testFile,
      ...(job.filter ? ['--filter', job.filter] : [])],
    env: { APP_ENV: 'testing', APP_CONFIG_CACHE: join(directory, 'missing-config.php'),
      DB_CONNECTION: 'sqlite', DB_DATABASE: ':memory:', DB_URL: '', CACHE_STORE: 'array', SESSION_DRIVER: 'array',
      QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array', AIRMIUS_AI_ENABLED: 'false' }
  };
}

export async function executeAirmiusJob({ root, directory, job, emit, signal }) {
  await mkdir(directory, { recursive: true });
  if (job.type === 'browser') return browserRun(root, directory, job, emit, signal);
  const { binary, args, cwd, env } = localTool(root, directory, job);
  const result = await command(binary, args, { cwd, env: { ...essentials, ...env, NO_COLOR: '1' }, signal, max: 5000 });
  const output = redact((result.stdout + '\n' + result.stderr).trim()).slice(-4000);
  emit('terminal', 'Lokales Arbeitswerkzeug beendet', { command: [binary, ...args].join(' '), output, exitCode: result.code });
  if (job.type === 'flutter' && result.code !== 0 && /not recognized|nicht gefunden|nicht erkannt|not found|kein befehl|could not find/i.test(output)) {
    throw new Error('Flutter CLI ist für diesen Prozess nicht verfügbar. Für den App-Test wird ein lokales Flutter-SDK mit installierten Projektabhängigkeiten benötigt.');
  }
  const passed = result.code === 0;
  const observed = passed ? 'Das lokale Werkzeug endete erfolgreich.' : `Das lokale Werkzeug endete mit Code ${result.code}.`;
  emit('test', job.title, { expected: job.roles, observed, phase: job.id, passed });
  return { passed, results: [{ passed, expected: job.roles, observed, phase: job.id, label: job.title, url: '' }] };
}
