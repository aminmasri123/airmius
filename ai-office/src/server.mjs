import { createServer } from 'node:http';
import { randomBytes, timingSafeEqual } from 'node:crypto';
import { access, mkdir, mkdtemp, readFile, rmdir } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { pathToFileURL, fileURLToPath } from 'node:url';
import { openStore } from './store.mjs';
import { createCodex } from './provider.mjs';
import { createWorkflow, InputError, projectFromInput } from './workflow.mjs';
import { airmiusJobs, airmiusProject } from './airmius.mjs';
import { attachTeam } from './team.mjs';
import { developmentRoles, findDevelopmentFiles } from './development.mjs';
import { canvaCallback, createCanva } from './canva.mjs';

const app = fileURLToPath(new URL('../', import.meta.url));
const dist = join(app, 'dist');
const idPattern = '[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}';
const runRoute = new RegExp(`^/api/runs/(${idPattern})(?:/([a-z-]+))?$`);
const artifactRoute = new RegExp(`^/api/runs/(${idPattern})/artifacts/([a-z0-9-]+\\.(?:png|zip))$`);
const types = { js: 'text/javascript', css: 'text/css', png: 'image/png', zip: 'application/zip' };
const employeeRoute = /^\/api\/team\/([a-z0-9-]+)\/(rename|remove|restore)$/;
const equal = (first, second) => typeof first === 'string' && first.length === second.length &&
  Buffer.byteLength(first) === Buffer.byteLength(second) && timingSafeEqual(Buffer.from(first), Buffer.from(second));

function json(res, status, data) {
  res.writeHead(status, { 'Content-Type': 'application/json; charset=utf-8' }).end(JSON.stringify(data));
}

function employeeName(value) {
  const name = typeof value === 'string' ? value.trim().replace(/ +/g, ' ') : '';
  if (name.length < 2 || name.length > 50 || /[\p{Cc}\p{Cf}]/u.test(name)) {
    throw new InputError('Der Name muss 2 bis 50 sichtbare Zeichen enthalten.');
  }
  return name;
}

function ensureUniqueName(store, name, id) {
  const normalized = name.normalize('NFKC').toLocaleLowerCase('de');
  if (store.employees().some(person => person.id !== id && person.name.normalize('NFKC').toLocaleLowerCase('de') === normalized)) {
    throw new InputError('Dieser Name wird bereits von einem aktiven Mitarbeiter verwendet.', 409);
  }
}

async function bodyOf(req) {
  if (req.headers['content-type']?.split(';')[0] !== 'application/json') {
    throw new InputError('JSON-Inhalt erforderlich.', 415);
  }
  const chunks = [];
  let bytes = 0;
  for await (const chunk of req) {
    bytes += chunk.length;
    if (bytes > 8192) throw new InputError('Anfrage zu groß.', 413);
    chunks.push(chunk);
  }
  let result;
  try { result = JSON.parse(Buffer.concat(chunks).toString('utf8')); } catch { throw new InputError('Ungültiger JSON-Inhalt.'); }
  if (!result || typeof result !== 'object' || Array.isArray(result)) throw new InputError('Ein JSON-Objekt ist erforderlich.');
  return result;
}

function report(run, project, events) {
  const lines = [
    `# AI Office – ${project.name}`,
    '', `Auftrag ${run.id}`, `Status: ${run.status}`, `Modus: ${run.mode}`, `Stand: ${run.updatedAt}`,
    '', '## Auftrag', '', run.brief
  ];
  const profileTitle = run.profile?.title ?? airmiusJobs.find(job => job.id === run.job)?.title;
  if (profileTitle) {
    lines.push('', '## Prüfprofil', '', profileTitle);
    if (run.profile?.scope) lines.push('', run.profile.scope);
    if (run.profile?.limit) lines.push('', run.profile.limit);
    lines.push('', 'Die Prüfnachweise beziehen sich auf das gewählte Profil.');
  }
  if (run.testerName) lines.push('', `Handbuchverantwortung · ${run.assigneeName}`, `Vorprüfung · ${run.testerName}`);
  if (run.projectPlan) {
    lines.push('', '## Projektleitung', '', run.assigneeName, '', run.projectPlan.summary);
    if (run.projectPlan.question) lines.push('', `Entscheidung offen · ${run.projectPlan.question}`);
    for (const { question, answer } of run.clarifications ?? []) lines.push('', question, answer);
    for (const item of run.projectChecks) lines.push(`- ${item.title} · ${item.worker} · ${item.phase === 'baseline' ? 'Ausgangsprüfung' : 'Nachprüfung'} · ${item.status}`);
    for (const item of run.projectChanges) lines.push(`- ${run.projectPlan.changes[item.index].brief} · ${item.worker ?? 'ohne Zuweisung'} · ${item.status}`);
    if (run.projectPlan.open.length) lines.push('', '### Offene Abnahmepunkte', '', ...run.projectPlan.open.map(item => `- ${item}`));
    const followUps = (run.projectPlan.followUps ?? []).filter(item =>
      (item.condition === 'after-failure' && run.status === 'failed') ||
      (item.condition === 'after-change' && run.applied && run.status !== 'completed'));
    if (followUps.length) lines.push('', '### Bedingte Folgeprüfungen', '', ...followUps.map(item => `- ${item.text}`));
  }
  if (run.plan) lines.push('', '## Codex-Arbeitsplan', '', run.plan);
  if (run.bug) lines.push('', `## ${run.bug.id} · ${run.bug.title}`, '', `Status: ${run.bug.status}`,
    '', ...run.bug.steps.map(step => `- ${step}`));
  if (run.proposal) lines.push('', '## Korrekturvorschlag', '', run.proposal.reason, '',
    '```diff', `- ${run.proposal.before}`, `+ ${run.proposal.after}`, '```');
  if (run.error) lines.push('', '## Ausführungsproblem', '', run.error);
  if (run.canvaUrl) lines.push('', `[Airmius-Bedienungsanleitung in Canva](${run.canvaUrl})`);
  if (run.development) {
    lines.push('', '## Entwicklungsvorschlag', '', run.development.summary, '',
      ...run.development.validation.map(item => `- ${item.path} · ${item.status} · ${item.check}`),
      '', `[Vorschlag als Diff](/api/runs/${run.id}/patch)`);
  }
  if (run.applied) lines.push('', 'Die Änderung wurde lokal in den Airmius-Checkout übernommen.');
  lines.push('', '## Prüfnachweise', '');
  if (!run.results.length) lines.push('Keine abgeschlossene Prüfung.');
  for (const result of run.results) {
    lines.push(`- ${result.label ?? result.phase} · ${result.passed ? 'Bestanden' : result.inconclusive ? 'Nicht eindeutig' : 'Fehlgeschlagen'}${result.url ? ` · ${result.url}` : ''}`,
      `  Erwartet: ${result.expected}`, `  Beobachtet: ${result.observed}`);
  }
  for (const event of events.filter(item => item.file && ['frame', 'trace'].includes(item.type))) {
    lines.push(`- [${event.title}](/api/runs/${run.id}/artifacts/${event.file})`);
  }
  lines.push('', '## Aktivitäten', '',
    ...events.filter(item => !['frame', 'trace'].includes(item.type)).map(item =>
      `- ${item.at} · ${item.agent} · ${item.title}${item.command ? ` · ${item.command} · Exit ${item.exitCode ?? 'unbekannt'}` : ''}`
    ));
  return lines.join('\n') + '\n';
}

export async function createOffice({
  port = 43031, root = join(app, '.runtime'), provider, browserOptions, workspaceRoot, workspaceJobRunner, canvaIntegration
} = {}) {
  const html = await readFile(join(dist, 'index.html'));
  await mkdir(root, { recursive: true });
  const store = openStore(join(root, 'office.sqlite'), workspaceRoot ? airmiusProject : undefined);
  const team = attachTeam(store, Boolean(workspaceRoot));
  const canva = canvaIntegration ?? createCanva();
  const providerDirectory = provider ? undefined : await mkdtemp(join(tmpdir(), 'ai-office-codex-'));
  const removeProviderDirectory = async () => {
    if (providerDirectory) await rmdir(providerDirectory).catch(() => {});
  };
  const codex = provider ?? createCodex({ binary: process.env.AI_OFFICE_CODEX_BIN, workdir: providerDirectory });
  let availability = await codex.status();
  const workflow = createWorkflow({ store, root, provider: codex, browserOptions, workspaceRoot, workspaceJobRunner, team });
  const ownerKey = randomBytes(24).toString('base64url');
  const cookie = randomBytes(32).toString('base64url');
  const subscribers = new Set();
  const notify = store.subscribe(() => {
    for (const res of subscribers) if (!res.destroyed) res.write('event: change\ndata: {}\n\n');
  });
  const heartbeat = setInterval(() => {
    for (const res of subscribers) if (!res.destroyed) res.write(': heartbeat\n\n');
  }, 15_000);
  heartbeat.unref();
  let origin;
  const server = createServer(async (req, res) => {
    res.setHeader('Cache-Control', 'no-store');
    res.setHeader('X-Content-Type-Options', 'nosniff');
    res.setHeader('Referrer-Policy', 'no-referrer');
    res.setHeader('Content-Security-Policy', "default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    try {
      const requestUrl = new URL(req.url, origin);
      const callbackHost = '127.0.0.1:' + server.address().port;
      if (workspaceRoot && requestUrl.pathname === canvaCallback && req.method === 'GET' && req.headers.host === callbackHost) {
        await canva.authorize(requestUrl.searchParams);
        return res.writeHead(303, { Location: origin + '/?canva=connected' }).end();
      }
      if (req.headers.host !== new URL(origin).host) throw new InputError('Ungültige lokale Host-Adresse.', 403);
      if (req.headers['sec-fetch-site'] === 'cross-site') throw new InputError('Fremder Ursprung.', 403);
      const method = req.method;
      const path = requestUrl.pathname;
      if (method === 'GET' && path === '/') {
        return res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }).end(html);
      }
      if (method === 'GET' && /^\/assets\/[\w-]+\.(?:js|css)$/.test(path)) {
        const content = await readFile(join(dist, path.slice(1))).catch(() => undefined);
        if (!content) throw new InputError('Datei nicht gefunden.', 404);
        return res.writeHead(200, { 'Content-Type': types[path.split('.').at(-1)] }).end(content);
      }
      if (!path.startsWith('/api/')) throw new InputError('Seite nicht gefunden.', 404);
      if (method === 'POST' && req.headers.origin !== origin) throw new InputError('Fremder Ursprung.', 403);
      if (path === '/api/login' && method === 'POST') {
        const body = await bodyOf(req);
        if (!equal(body.key, ownerKey)) throw new InputError('Zugangsschlüssel ungültig.', 401);
        res.setHeader('Set-Cookie', `ai_office=${cookie}; HttpOnly; SameSite=Strict; Path=/`);
        return json(res, 200, { ok: true });
      }
      const signed = req.headers.cookie?.split(';').map(value => value.trim()).find(value => value.startsWith('ai_office='));
      if (!equal(signed?.slice('ai_office='.length), cookie)) throw new InputError('Lokale Anmeldung erforderlich.', 401);
      if (path === '/api/state' && method === 'GET') {
        const projects = store.projects();
        return json(res, 200, {
          people: store.employees(), archivedPeople: store.employees(true),
          teamRoles: workspaceRoot ? team.roles : [],
          developmentRoles: workspaceRoot ? developmentRoles : [],
          projects, runs: store.runs().filter(run => projects.some(project => project.id === run.projectId)),
          jobs: workspaceRoot ? airmiusJobs.map(({ id, agent, assigneeRole, title, roles, handbook, scope, limit }) => ({
            id, agent, assigneeRole, title, roles, handbook, scope, limit
          })) : [],
          stopped: store.stopped(), provider: availability
        });
      }
      if (workspaceRoot && path === '/api/team' && method === 'POST') {
        const body = await bodyOf(req);
        const name = employeeName(body.name);
        ensureUniqueName(store, name);
        const person = team.add(name, body.roleId);
        if (!person) throw new InputError('Wähle eine verfügbare Rolle.');
        return json(res, 201, person);
      }
      const memberPath = employeeRoute.exec(path);
      if (workspaceRoot && memberPath && method === 'POST') {
        const [, id, action] = memberPath;
        const body = await bodyOf(req);
        const person = store.employee(id);
        if (!person) throw new InputError('Mitarbeiter nicht gefunden.', 404);
        if (id === 'ceo') throw new InputError('Der Zugang der Geschäftsführung bleibt erhalten.', 409);
        if (action === 'remove') {
          if (workflow.isWorking(id)) throw new InputError('Beende zuerst den laufenden Auftrag dieser Person.', 409);
          return json(res, 200, store.saveEmployee({ ...person, archived: true }));
        }
        if (action === 'restore') {
          ensureUniqueName(store, person.name, id);
          return json(res, 200, store.saveEmployee({ ...person, archived: false }));
        }
        if (person.archived) throw new InputError('Stelle den Mitarbeiter vor der Umbenennung wieder her.', 409);
        const name = employeeName(body.name);
        ensureUniqueName(store, name, id);
        const roleId = body.roleId ?? person.roleId;
        if (roleId !== person.roleId && workflow.isWorking(id)) throw new InputError('Die Rolle kann nach Abschluss des laufenden Auftrags geändert werden.', 409);
        const changed = team.edit(person, name, roleId);
        if (!changed) throw new InputError('Wähle eine verfügbare Rolle.');
        return json(res, 200, changed);
      }
      if (path === '/api/events' && method === 'GET') {
        res.writeHead(200, { 'Content-Type': 'text/event-stream; charset=utf-8', Connection: 'keep-alive' });
        res.write('event: change\ndata: {}\n\n');
        subscribers.add(res);
        res.once('close', () => subscribers.delete(res));
        return;
      }
      if (path === '/api/provider-refresh' && method === 'POST') {
        availability = await codex.status();
        return json(res, 200, availability);
      }
      if (path === '/api/projects' && method === 'POST') {
        const body = await bodyOf(req);
        if (body.authorized !== true) throw new InputError('Die Freigabe der lokalen Testinstanz muss bestätigt werden.');
        const project = projectFromInput(body, server.address().port);
        store.addProject(project);
        return json(res, 201, project);
      }
      if (path === '/api/runs' && method === 'POST') {
        return json(res, 201, workflow.start(await bodyOf(req), availability.available));
      }
      if (path === '/api/development' && method === 'POST') {
        return json(res, 201, await workflow.prepareDevelopment(await bodyOf(req)));
      }
      if (workspaceRoot && path === '/api/development/files' && method === 'GET') {
        return json(res, 200, { files: await findDevelopmentFiles(workspaceRoot,
          requestUrl.searchParams.get('role'), requestUrl.searchParams.get('q')) });
      }
      if (workspaceRoot && path === '/api/canva' && method === 'GET') {
        return json(res, 200, canva.status());
      }
      if (workspaceRoot && path === '/api/canva/connect' && method === 'POST') {
        await bodyOf(req);
        return json(res, 200, { url: canva.begin('http://' + callbackHost + canvaCallback) });
      }
      if (workspaceRoot && path === '/api/canva/open' && method === 'POST') {
        const { page } = await bodyOf(req);
        if (store.stopped()) throw new InputError('Not-Aus aktiv. Betrieb zuerst wieder freigeben.', 409);
        return json(res, 200, await canva.openPage(page));
      }
      if (workspaceRoot && path === '/api/canva/preview' && method === 'POST') {
        const body = await bodyOf(req);
        if (store.stopped()) throw new InputError('Not-Aus aktiv. Betrieb zuerst wieder freigeben.', 409);
        return json(res, 200, await canva.preview(body.elementId, body.text));
      }
      if (workspaceRoot && path === '/api/canva/finalize' && method === 'POST') {
        const { save } = await bodyOf(req);
        if (typeof save !== 'boolean') throw new InputError('Bestätige Speichern oder Verwerfen.');
        if (save && store.stopped()) throw new InputError('Not-Aus aktiv. Betrieb zuerst wieder freigeben.', 409);
        return json(res, 200, await canva.finalize(save));
      }
      if (path === '/api/stop' && method === 'POST') {
        const body = await bodyOf(req);
        if (typeof body.stopped !== 'boolean') throw new InputError('Ungültiger Betriebszustand.');
        workflow.setStopped(body.stopped);
        return json(res, 200, { stopped: body.stopped });
      }
      const artifact = artifactRoute.exec(path);
      if (artifact && method === 'GET') {
        const [, id, file] = artifact;
        if (!store.events(id).some(event => event.file === file && ['frame', 'trace'].includes(event.type))) {
          throw new InputError('Nachweis nicht gefunden.', 404);
        }
        const format = file.split('.').at(-1);
        const content = await readFile(join(workflow.directory(id), 'artifacts', file)).catch(() => undefined);
        if (!content) throw new InputError('Nachweisdatei fehlt.', 404);
        if (format === 'zip') res.setHeader('Content-Disposition', `attachment; filename="${file}"`);
        return res.writeHead(200, { 'Content-Type': types[format] }).end(content);
      }
      const match = runRoute.exec(path);
      if (match) {
        const [, id, action] = match;
        const run = store.run(id);
        if (!run) throw new InputError('Auftrag nicht gefunden.', 404);
        if (method === 'GET') {
          const events = store.events(id);
          const project = store.project(run.projectId);
          if (!action) return json(res, 200, { run, project, events });
          if (action === 'patch' && run.development) {
            const patch = await readFile(join(workflow.developmentDirectory(run), 'vorschlag.patch'));
            return res.writeHead(200, {
              'Content-Type': 'text/plain; charset=utf-8',
              'Content-Disposition': `attachment; filename="airmius-${id}.patch"`
            }).end(patch);
          }
          if (action === 'report') {
            return res.writeHead(200, {
              'Content-Type': 'text/markdown; charset=utf-8',
              'Content-Disposition': `attachment; filename="ai-office-${id}.md"`
            }).end(report(run, project, events));
          }
        } else if (method === 'POST' && action) {
          const body = await bodyOf(req);
          return json(res, 200, workflow.trigger(id, action, body, availability.available));
        }
      }
      throw new InputError('Endpunkt nicht gefunden.', 404);
    } catch (error) {
      if (res.destroyed || res.headersSent) return;
      json(res, error.status ?? 500, { error: error.status ? error.message : 'Interner Fehler in AI Office.' });
      if (!error.status) console.error(error);
    }
  });
  try {
    await new Promise((resolveListen, reject) => {
      server.once('error', reject);
      server.listen(port, '127.0.0.1', resolveListen);
    });
  } catch (error) {
    clearInterval(heartbeat);
    notify();
    store.close();
    await removeProviderDirectory();
    throw error;
  }
  // Use a different cookie host from registered 127.0.0.1 test targets.
  origin = `http://localhost:${server.address().port}`;
  return {
    origin, ownerKey,
    async close() {
      clearInterval(heartbeat);
      notify();
      for (const res of subscribers) res.end();
      const closed = new Promise(resolveClosed => server.close(resolveClosed));
      server.closeAllConnections();
      await Promise.all([closed, workflow.close()]);
      store.close();
      await removeProviderDirectory();
    }
  };
}

if (process.argv[1] && import.meta.url === pathToFileURL(resolve(process.argv[1])).href) {
  const checkout = resolve(app, '..');
  const demo = process.env.AI_OFFICE_DEMO === '1';
  const workspaceRoot = demo ? undefined :
    await access(join(checkout, 'scripts', 'browser-qa.mjs')).then(() => checkout, () => undefined);
  const office = await createOffice({
    port: Number(process.env.AI_OFFICE_PORT ?? 43031),
    root: process.env.AI_OFFICE_DATA_DIR ? resolve(process.env.AI_OFFICE_DATA_DIR) : demo ? join(app, '.runtime', 'lernmodus') : undefined,
    workspaceRoot
  });
  console.log(`AI Office geöffnet unter ${office.origin}/#${office.ownerKey}`);
  const stop = async () => { await office.close(); };
  process.once('SIGINT', stop);
  process.once('SIGTERM', stop);
}
