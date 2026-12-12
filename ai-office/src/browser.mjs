import { createServer } from 'node:http';
import { readFile, mkdir } from 'node:fs/promises';
import { join } from 'node:path';
import { redact } from './provider.mjs';

const fixtureFiles = new Map([
  ['/', ['index.html', 'text/html; charset=utf-8']],
  ['/notes.css', ['notes.css', 'text/css; charset=utf-8']],
  ['/notes.mjs', ['notes.mjs', 'text/javascript; charset=utf-8']]
]);
const note = 'QA · Lumen note 01';

export async function launchBrowser(options) {
  process.env.PLAYWRIGHT_BROWSERS_PATH ??= '0';
  const { chromium } = await import('playwright');
  const channel = process.env.AI_OFFICE_BROWSER_CHANNEL;
  return chromium.launch({ timeout: 12_000, ...(channel ? { channel } : {}), ...options });
}

export async function serveFixture(directory) {
  const listener = createServer(async (req, res) => {
    const file = fixtureFiles.get(req.url);
    if (req.method !== 'GET' || !file) return res.writeHead(404).end();
    try {
      const source = await readFile(join(directory, file[0]));
      res.writeHead(200, {
        'Content-Type': file[1],
        'Cache-Control': 'no-store',
        'Content-Security-Policy': "default-src 'self'; connect-src 'none'; form-action 'none'"
      }).end(source);
    } catch {
      res.writeHead(500).end();
    }
  });
  await new Promise((resolve, reject) => {
    listener.once('error', reject);
    listener.listen(0, '127.0.0.1', resolve);
  });
  return {
    url: `http://127.0.0.1:${listener.address().port}/`,
    close: () => new Promise(resolve => {
      listener.close(resolve);
      listener.closeAllConnections();
    })
  };
}

export async function browserCheck({ target, fixture, expected, phase, directory, emit, signal, browserOptions }) {
  const url = new URL(target);
  await mkdir(directory, { recursive: true });
  signal.throwIfAborted();
  const browser = await launchBrowser(browserOptions);
  const cancel = () => { void browser.close().catch(() => {}); };
  signal.addEventListener('abort', cancel, { once: true });
  let context;
  let tracing = false;
  try {
    signal.throwIfAborted();
    context = await browser.newContext({ viewport: { width: 900, height: 620 }, serviceWorkers: 'block' });
    let requests = 0;
    await context.routeWebSocket('**/*', socket => socket.close());
    await context.route('**/*', async route => {
      const request = route.request();
      const destination = new URL(request.url());
      if (destination.origin !== url.origin || !['GET', 'HEAD'].includes(request.method()) || ++requests > 40) {
        await route.abort();
        return;
      }
      try {
        const upstream = await route.fetch({ maxRedirects: 0, maxRetries: 0, timeout: 6500 });
        if (upstream.status() >= 300 && upstream.status() < 400) {
          await route.abort();
        } else {
          await route.fulfill({ response: upstream });
        }
        await upstream.dispose();
      } catch {
        await route.abort().catch(() => {});
      }
    });
    if (fixture) {
      await context.tracing.start({ screenshots: true, snapshots: true, sources: false });
      tracing = true;
    }
    const page = await context.newPage();
    let frame = 0;
    let logLines = 0;
    if (fixture) {
      page.on('console', message => {
        if (logLines++ < 15) emit('browser-log', 'Browser-Konsole', { output: redact(message.text()).slice(0, 500) });
      });
      page.on('pageerror', error => {
        if (logLines++ < 15) emit('browser-log', 'JavaScript-Fehler', { output: redact(error.message).slice(0, 500) });
      });
    }
    const capture = async title => {
      const file = `${phase}-${++frame}.png`;
      await page.screenshot({ path: join(directory, file), timeout: 5000 });
      emit('frame', title, { file, phase, url: new URL(page.url()).origin + new URL(page.url()).pathname });
    };
    emit('browser', 'Seite aufrufen', { url: target, phase, engine: `Chromium ${browser.version()}` });
    const response = await page.goto(target, { waitUntil: 'domcontentloaded', timeout: 9000 });
    if (!response?.ok()) throw new Error(`Seitenaufruf fehlgeschlagen (HTTP ${response?.status() ?? 'unbekannt'}).`);
    await capture('Seite geladen');
    let result;
    if (fixture) {
      await page.getByRole('textbox', { name: 'New note' }).fill(note, { timeout: 5000 });
      emit('browser', 'Synthetische Notiz eingegeben', { phase });
      const button = page.getByRole('button', { name: 'Add note', exact: true });
      const handle = await button.elementHandle({ timeout: 5000 });
      await handle.evaluate(element => { element.style.outline = '4px solid #7952cb'; });
      await capture('Schaltfläche Add note markiert');
      await button.click({ timeout: 5000 });
      emit('browser', 'Add note angeklickt', { phase });
      result = await page.getByRole('listitem').filter({ hasText: note }).waitFor({ timeout: 1800 })
        .then(() => true, error => { if (error.name === 'TimeoutError') return false; throw error; });
      await capture(result ? 'Notiz in der Liste sichtbar' : 'Notiz fehlt nach dem Klick');
    } else {
      result = await page.getByRole('heading', { name: expected, exact: true }).waitFor({ timeout: 3000 })
        .then(() => true, error => { if (error.name === 'TimeoutError') return false; throw error; });
    }
    const observed = fixture
      ? (result ? 'Notiz ist in der Liste sichtbar.' : 'Nach dem Klick erscheint keine Notiz in der Liste.')
      : (result ? 'Die erwartete Überschrift ist sichtbar.' : 'Die erwartete Überschrift wurde nicht sichtbar.');
    emit('test', result ? 'Prüfung bestanden' : 'Prüfung fehlgeschlagen', { expected, observed, phase, passed: result });
    return { passed: result, expected, observed, phase, url: target };
  } finally {
    try {
      if (tracing && !signal.aborted) {
        const file = `${phase}-trace.zip`;
        await context.tracing.stop({ path: join(directory, file) });
        emit('trace', 'Playwright-Trace gespeichert', { file, phase });
      }
    } finally {
      signal.removeEventListener('abort', cancel);
      await browser.close().catch(() => {});
    }
  }
}
