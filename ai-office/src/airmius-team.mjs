import { visiblePaths, explorePage } from './explore.mjs';
import assert from 'node:assert/strict';
import { execFile, fork } from 'node:child_process';
import { once } from 'node:events';
import { mkdir, readFile, realpath } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { createServer } from 'node:net';
import { join } from 'node:path';
import { setTimeout as sleep } from 'node:timers/promises';
import { redact } from './provider.mjs';
import { loginCopyIssues, visibleCopyIssues } from './ui-copy.mjs';

const require = createRequire(import.meta.url);
const desktop = { width: 1200, height: 800 };
const mobile = { width: 390, height: 844 };
const go = (page, path) => page.goto(path, { waitUntil: 'domcontentloaded' });
const cookie = page => page.getByRole('button', { name: 'Nur notwendige', exact: true });
const acceptCookies = page => cookie(page).click();
const visible = locator => locator.waitFor({ state: 'visible' });
const data = async page => JSON.parse(await page.locator('#app').getAttribute('data-page')).props;

const profiles = {
  ceo: { title: 'Gastzugang zur Vereinsverwaltung', async check(page) {
    await go(page, '/club-memberships');
    await page.waitForURL(/\/login(?:[/?]|$)/);
    await acceptCookies(page);
    await visible(page.locator('#email'));
  } },
  orion: { title: 'Arbeitsbereich von Verein A', account: 'verein', async check(page) {
    await page.waitForURL(url => url.pathname === '/workspaces');
    await page.getByRole('main').locator('a[href$="/club-cockpit"]').click();
    await page.waitForURL(url => url.pathname === '/club-cockpit');
    await page.reload({ waitUntil: 'domcontentloaded' });
    assert.deepEqual((await data(page)).clubs.map(club => club.name), ['QA Verein A']);
  } },
  leo: { title: 'Mitgliederverwaltung für fremde Rolle gesperrt', account: 'sportler', async check(page) {
    assert.equal((await go(page, '/club-memberships')).status(), 403);
  } },
  benjamin: { title: 'Globale Suche ohne Treffer', account: 'sportler', async check(page) {
    await page.getByRole('button', { name: /^(Globale Suche öffnen|Suche öffnen)$/ }).click();
    const search = page.getByRole('dialog', { name: 'Airmius durchsuchen' });
    await search.getByRole('searchbox').fill('qa-suche-ohne-treffer');
    await visible(search.getByText('Keine passenden Ergebnisse.'));
  } },
  'athlete-qa': { title: 'Trainingspläne im Sportlerkonto', account: 'sportler', async check(page) {
    assert.equal((await go(page, '/training?locale=de')).status(), 200);
    await visible(page.getByRole('main').getByRole('heading', { level: 1, name: 'Trainingspläne' }));
  } },
  'trainer-qa': { title: 'Eigenes Trainer-Cockpit', account: 'trainer', async check(page) {
    await page.waitForURL(url => url.pathname === '/trainer-cockpit');
    await page.reload({ waitUntil: 'domcontentloaded' });
    assert.deepEqual((await data(page)).auth.user.roles, ['coach']);
  } },
  'sponsor-qa': { title: 'Arbeitsbereich von Sponsor B', account: 'sponsor-b', async check(page) {
    await page.waitForURL(url => url.pathname === '/sponsor-cockpit');
    await page.reload({ waitUntil: 'domcontentloaded' });
    assert.equal((await data(page)).workspace.current_organization.name, 'QA Sponsor B');
  } },
  ux: { title: 'Cookie-Einstellungen auf dem Smartphone', mobile: true, async check(page) {
    await go(page, '/login?locale=de');
    await acceptCookies(page);
    await page.getByRole('button', { name: 'Cookie-Einstellungen öffnen' }).click();
    await visible(page.getByRole('dialog', { name: 'Cookie-Einstellungen' }));
  } },
  ui: { title: 'Arabische Anmeldung, Schrift und Satzzeichen', async check(page) {
    await go(page, '/?locale=de');
    await acceptCookies(page);
    await page.locator('#nav').getByRole('button', { name: 'DE', exact: true }).click();
    const [submission] = await Promise.all([
      page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname === '/user/language'),
      page.getByRole('button', { name: 'العربية', exact: true }).click()
    ]);
    assert.equal(submission.status(), 302);
    await page.waitForURL(url => url.searchParams.get('locale') === 'ar');
    await go(page, '/login');
    assert.equal(await page.locator('html').getAttribute('dir'), 'rtl');
    return loginCopyIssues(page, 'ar');
  } },
  webdev: { title: 'Passwort-Link und Rücksetzformular', async check(page) {
    await go(page, '/login?locale=de');
    await acceptCookies(page);
    await page.getByRole('link', { name: 'Passwort vergessen?' }).click();
    await page.waitForURL(url => url.pathname === '/forgot-password');
    await visible(page.locator('#email'));
  } },
  appdev: { title: 'Mobiler Web-Einstieg nach der Anmeldung', account: 'sportler', mobile: true, async check(page) {
    await page.waitForURL(url => url.pathname === '/feed');
    await visible(page.getByRole('main'));
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  } },
  eva: { title: 'Registrierungsformular für den Einstieg', async check(page) {
    await go(page, '/register?locale=de');
    await acceptCookies(page);
    await visible(page.locator('#first_name'));
    await visible(page.locator('#email'));
    await visible(page.locator('#terms'));
  } },
};

function practiceProfile({ roleId, pair }) {
  if (!Number.isInteger(pair) || pair < 1 || pair > 5 || !['practice-athlete','practice-club'].includes(roleId)) return profiles[roleId];
  const club = roleId === 'practice-club';
  const account = 'praxis-' + (club ? 'verein-' : 'sportler-') + pair;
  const path = club ? ['/club-cockpit','/club-memberships','/teams','/club-cockpit','/teams'][pair-1]
    : ['/training','/teams','/feed','/training','/teams'][pair-1];
  const width = [390,1440,768,390,1440][pair-1];
  return { account, width, title: 'Praxisverein ' + pair + ' · ' + path + ' · ' + width + ' px',
    async check(page) {
      const response = await go(page, path + '?locale=de');
      assert.equal(response.status(), 200);
      assert.equal(new URL(page.url()).pathname, path);
      const props = await data(page);
      assert.equal(props.auth.user.email, account + '@airmius.test');
      if (path === '/club-cockpit') assert.deepEqual(props.clubs.map(c => c.name), ['QA Praxisverein ' + pair]);
      await visible(page.getByRole('main').first());
    }
  };
}

export function teamBrowserChecks(people) {
  return people.filter(person => practiceProfile(person)).map(({ id, name, roleId, pair }) => ({
    id, name, roleId, pair, title: practiceProfile({roleId, pair}).title, status: 'pending'
  }));
}

async function localPort() {
  const server = createServer();
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  const { port } = server.address();
  await new Promise(resolve => server.close(resolve));
  return port;
}

async function signIn(page, username, password) {
  await go(page, '/login?locale=de');
  await acceptCookies(page);
  await page.locator('#email').fill(`${username}@airmius.test`);
  await page.locator('#password').evaluate((input, value) => {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }, password);
  await page.locator('form').getByRole('button', { name: 'Anmelden', exact: true }).click();
  await page.waitForURL(url => url.pathname !== '/login');
}

export async function executeTeamBrowsers({ root, runId, directory, checks, signal, onReady, onPage, onResult, emit, chooseTarget, onExplored }) {
  const port = await localPort();
  signal.throwIfAborted();
  const origin = `http://127.0.0.1:${port}`;
  const site = fork(join(root, 'scripts', 'browser-qa.mjs'), ['serve-team', runId, String(port)], {
    cwd: root, execArgv: [], silent: true, windowsHide: true,
    env: { ...process.env, AIRMIUS_QA_PAIRS: String(Math.max(0, ...checks.map(c => c.pair ?? 0))) }
  });
  let diagnostics = '';
  let siteFailure;
  const siteExited = Promise.race([once(site, 'exit'), once(site, 'error')]).catch(() => undefined);
  site.once('error', error => { siteFailure = error; });
  site.stdout.resume();
  site.stderr.setEncoding('utf8').on('data', chunk => { diagnostics = (diagnostics + chunk).slice(-1800); });
  let browser;
  const stop = () => {
    if (site.connected) site.disconnect();
    void browser?.close().catch(() => {});
  };
  signal.addEventListener('abort', stop, { once: true });
  try {
    const ready = AbortSignal.any([signal, AbortSignal.timeout(90_000)]);
    while (true) {
      ready.throwIfAborted();
      if (siteFailure || site.exitCode !== null) throw new Error(diagnostics || siteFailure?.message || 'Die isolierte Browserinstanz konnte nicht starten.');
      const response = await fetch(origin + '/up', { redirect: 'manual', signal: ready }).catch(() => undefined);
      if (response) {
        await response.body?.cancel();
        if (!response.ok || response.headers.get('x-airmius-browser-qa-run') !== runId) {
          throw new Error('Die lokale Browserinstanz konnte diesem Prüflauf nicht zugeordnet werden.');
        }
        break;
      }
      await sleep(250, undefined, { signal: ready });
    }
    const { password } = JSON.parse(await readFile(join(root, 'tmp', 'browser-qa', 'team', runId, 'credentials.json'), 'utf8'));
    await mkdir(directory, { recursive: true });
    process.env.PLAYWRIGHT_BROWSERS_PATH ??= '0';
    const { chromium } = require(require.resolve('playwright', { paths: [root] }));
    browser = await chromium.launch({ timeout: 20_000 });
    signal.throwIfAborted();

    // Only immutable assets from this isolated build can be shared across accounts.
    const assets = new Map();
    const assetRoot = join(root, 'public', 'browser-qa-build', 'assets');
    async function staticAsset(name) {
      const file = join(assetRoot, name);
      if (await realpath(file) !== file) throw new Error('Unzulässiger Assetpfad');
      return readFile(file);
    }
    const pages = await Promise.all(checks.map(async ({ id, roleId, pair }) => {
      const profile = practiceProfile({roleId, pair});
      const phone = Boolean(profile.mobile || profile.width === 390);
      const context = await browser.newContext({ baseURL: origin, viewport: phone ? mobile : profile.width ? { width: profile.width, height: 900 } : desktop,
        isMobile: phone, hasTouch: phone, locale: 'de-DE', serviceWorkers: 'block' });
      await context.route('**/*', async route => {
        const request = route.request();
        const url = new URL(request.url());
        const allowedPost = (profile.account && url.pathname === '/login') || (roleId === 'ui' && url.pathname === '/user/language');
        const allowed = ['GET', 'HEAD'].includes(request.method()) || (request.method() === 'POST' && allowedPost);
        if (url.origin !== origin || !allowed) return route.abort();
        const match = /^\/browser-qa-build\/assets\/([a-zA-Z0-9_.-]+\.(js|css))$/.exec(url.pathname);
        if (match && request.method() === 'GET') {
          if (!assets.has(match[1])) assets.set(match[1], staticAsset(match[1]));
          const body = await assets.get(match[1]).catch(() => undefined);
          if (body) return route.fulfill({ body, contentType: match[2] === 'js' ? 'text/javascript' : 'text/css' });
        }
        return route.continue();
      });
      await context.routeWebSocket('**/*', socket => socket.close());
      const page = await context.newPage();
      page.setDefaultTimeout(65_000);
      page.setDefaultNavigationTimeout(100_000);
      onPage(id, page);
      return page;
    }));

    signal.throwIfAborted();
    onReady();
    await Promise.all(checks.map(async ({ id, title, roleId }, index) => {
      const page = pages[index];
      const profile = practiceProfile(checks[index]);
      let observed = 'Prüfziel erfüllt.';
      let passed = true;
      let copyIssues = [];
      try {
        if (profile.account) {
          emit(id, 'browser', 'Synthetisches Testkonto anmelden');
          await signIn(page, profile.account, password);
        }
        emit(id, 'browser', title);
        copyIssues = (await profile.check(page)) ?? [];
        if (!copyIssues.length) copyIssues = await visibleCopyIssues(page);
        if (copyIssues.length) {
          passed = false;
          observed = copyIssues.map(issue => `${issue.expected} · ${issue.observed}`).join('\n');
        } else {
          emit(id, 'test', 'Sichtbare Beschriftungen auf Zeichenfehler geprüft', { phase: id, passed: true });
        }
      } catch (error) {
        signal.throwIfAborted();
        passed = false;
        observed = redact(error.message).slice(0, 480);
      }
      signal.throwIfAborted();
      const file = `team-${runId}-${id}.png`;
      const evidence = await page.screenshot({ path: join(directory, file), timeout: 6_000 }).then(() => file, () => undefined);
      signal.throwIfAborted();
      if (evidence) emit(id, 'frame', title, { phase: id, file: evidence });
      emit(id, 'test', passed ? 'Prüfung bestanden' : 'Prüfung fehlgeschlagen', { phase: id, expected: title, observed, passed });
      const complete = () => onResult(id, { phase: id, label: title, expected: title, observed, passed, file: evidence, copyIssues });
      if (chooseTarget && passed && roleId !== 'ceo') {
        const links = await visiblePaths(page, origin).catch(() => []);
        const target = chooseTarget(roleId, links, checks[index].pair);
        if (!target || target.roleId !== roleId) return complete();
        emit(id, 'browser', 'Eigener Test · ' + target.path + ' · ' + target.width + ' px');
        await page.context().route('**/*', route => {
          const request = route.request();
          return new URL(request.url()).origin === origin && ['GET', 'HEAD'].includes(request.method())
            ? route.fallback() : route.abort();
        });
        const report = await explorePage(page, origin, target, signal);
        signal.throwIfAborted();
        onExplored(id, report);
      }
      complete();
    }));
  } finally {
    signal.removeEventListener('abort', stop);
    stop();
    if (browser) await browser.close().catch(() => {});
    await Promise.race([siteExited, sleep(3000, undefined, { ref: false })]);
    if (site.pid && site.exitCode === null && site.signalCode === null) {
      if (process.platform === 'win32') {
        await new Promise(resolve => execFile('taskkill.exe', ['/PID', String(site.pid), '/T', '/F'],
          { windowsHide: true, timeout: 5000 }, () => resolve()));
      } else {
        site.kill('SIGTERM');
      }
    }
  }
}
