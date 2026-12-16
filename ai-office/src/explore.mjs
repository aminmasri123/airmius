import { createHash } from 'node:crypto';

const widths = [390, 768, 1440];
const criteria = {
  heading: 'Eine sichtbare Hauptüberschrift benennt die Seite.',
  links: 'Jeder sichtbare Link hat einen zugänglichen Namen.',
  images: 'Sichtbare Bilder haben ein Alternativattribut oder sind als dekorativ markiert.',
  layout: 'Die Seite passt ohne horizontales Scrollen ins Fenster.',
  fields: 'Sichtbare Eingabefelder haben einen zugänglichen Namen.',
  buttons: 'Sichtbare Schaltflächen haben einen zugänglichen Namen.',
  tabs: 'Nach einem Tabwechsel ist der gewählte Reiter aktiv.'
};
const profiles = new Map([
  ['/login', 'ui-copy'], ['/training', 'ui'], ['/teams', 'sportler'],
  ['/jobs', 'volunteer-offer']
]);

export function safePath(path) {
  return typeof path === 'string' && /^\/(?:[a-z][a-z0-9-]{0,48}(?:\/[a-z][a-z0-9-]{0,48}){0,5})?$/.test(path) &&
    path.length <= 120 && !/(logout|delete|destroy|remove|unsubscribe|download|export|impersonate|verify|token|password|callback|redirect|oauth|confirm|accept|reject|cancel|switch|activate|billing-portal|^\/(api|admin|storage|auth)\b)/i.test(path);
}

export function caseId(item) {
  return 'explore-' + createHash('sha256').update(JSON.stringify([item.roleId,item.path,item.width,item.rule,item.tab])).digest('hex').slice(0,20);
}

export function candidates(roleId, paths) {
  return [...new Set(paths.filter(safePath))].slice(0,100).flatMap(path => widths.map(width =>
    ({ roleId, path, width, key: roleId + ':' + width + ':' + path })));
}

export async function visiblePaths(page, origin) {
  if (new URL(page.url()).origin !== origin) return [];
  return page.evaluate(() => [location.pathname, ...Array.from(document.links)
    .filter(a => a.origin === location.origin && !a.search && !a.hash && !a.download &&
      a.getClientRects().length && getComputedStyle(a).visibility === 'visible')
    .map(a => a.pathname)]);
}

async function inspect(page, origin, item) {
  const { path, width } = item;
  if (!safePath(path) || !widths.includes(width)) throw new Error('Unzulässiges Testziel');
  await page.setViewportSize({ width, height: 900 });
  const response = await page.goto(origin + path, { waitUntil: 'domcontentloaded', timeout: 55000 });
  if (response?.status() !== 200 || new URL(page.url()).pathname !== path ||
      new URL(page.url()).origin !== origin || !response.headers()['content-type']?.includes('text/html')) {
    throw new Error('Ziel nicht erreichbar oder Weiterleitung');
  }
  await page.locator('#app').waitFor({ state: 'visible', timeout: 20000 });
  await page.evaluate(async () => {
    await Promise.race([document.fonts.ready, new Promise(resolve => setTimeout(resolve, 2000))]);
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  });
  const checks = [];
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  checks.push({ rule: 'layout', passed: overflow <= 1, detail: overflow + ' px Überbreite' });
  for (const [rule, roles] of [['fields',['textbox','searchbox','combobox','spinbutton']],['buttons',['button']]]) {
    let count = 0, missing = 0;
    for (const role of roles) {
      count += await page.getByRole(role).count();
      missing += await page.getByRole(role, { name: '', exact: true }).count();
    }
    if (count) checks.push({ rule, passed: missing === 0, detail: missing + ' von ' + count + ' ohne Namen' });
  }
  const extra = item.rule || item.nextTest;
  if (extra === 'heading') {
    const count = await page.getByRole('heading', { level: 1 }).count();
    checks.push({ rule: extra, passed: count > 0, detail: count + ' Hauptüberschriften' });
  }
  if (extra === 'links' && await page.getByRole('link').count()) {
    const count = await page.getByRole('link', { name: '', exact: true }).count();
    checks.push({ rule: extra, passed: count === 0, detail: count + ' unbenannte Links' });
  }
  if (extra === 'images' && await page.locator('img:visible').count()) {
    const count = await page.locator('img:visible:not([alt]):not([aria-hidden=true]):not([role=presentation]):not([aria-label]):not([aria-labelledby])').count();
    checks.push({ rule: extra, passed: count === 0, detail: count + ' Bilder ohne Alternative' });
  }
  const paths = await visiblePaths(page, origin);
  const tabs = page.locator('button[type="button"][role="tab"]:visible');
  const count = await tabs.count();
  if (count > 1) {
    const tab = item.tab ?? (await tabs.first().getAttribute('aria-selected') === 'true' ? 1 : 0);
    const target = tabs.nth(tab);
    if (tab < count && await target.isEnabled() && await target.getAttribute('aria-selected') === 'false') {
      const pending = new Set();
      let invalid = false;
      const started = request => {
        if (['xhr','fetch'].includes(request.resourceType())) pending.add(request);
      };
      const finished = request => pending.delete(request);
      const failed = request => { if (pending.delete(request)) invalid = true; };
      const responseStatus = response => {
        if (pending.has(response.request()) && response.status() >= 400) invalid = true;
      };
      page.on('request', started).on('requestfinished', finished).on('requestfailed', failed).on('response', responseStatus);
      try {
        const clicked = await target.click({ timeout: 3000 }).then(() => true, () => false);
        if (clicked && new URL(page.url()).pathname === path) {
          const passed = await page.waitForFunction(index => {
            const tabs = Array.from(document.querySelectorAll('button[type="button"][role="tab"]'))
              .filter(el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
            return tabs[index]?.getAttribute('aria-selected') === 'true';
          }, tab, { timeout: 30000 }).then(() => true, () => false);
          const uncertain = invalid || pending.size > 0 || !await target.isVisible() || new URL(page.url()).pathname !== path;
          checks.push({ rule: 'tabs', tab, passed: passed && !uncertain, uncertain,
            detail: uncertain ? 'Antwort oder Ziel des Tabwechsels ungeklärt' : 'Reiter ' + (tab + 1) });
        }
      } finally {
        page.off('request', started).off('requestfinished', finished).off('requestfailed', failed).off('response', responseStatus);
      }
    }
  }
  return { paths, checks };
}

export async function explorePage(page, origin, item, signal) {
  signal.throwIfAborted();
  try {
    const first = await inspect(page, origin, item);
    const checks = first.checks.filter(c => !item.rule || c.rule === item.rule);
    if (!checks.length) throw new Error('Prüfelement fehlt');
    const again = checks.some(c => !c.passed && !c.uncertain) ? await inspect(page, origin, item) : null;
    const cases = checks.map(c => {
      const test = { ...item, rule: c.rule, tab: c.tab };
      const confirmed = !c.passed && !c.uncertain && again.checks.some(r => r.rule === c.rule && r.tab === c.tab && !r.passed && !r.uncertain);
      const id = caseId(test);
      return { test, id, expected: criteria[c.rule], observed: c.detail, passed: c.passed, inconclusive: !c.passed && !confirmed,
        verification: profiles.get(item.path), confirmedCase: confirmed ? id : undefined };
    });
    return { item, paths: first.paths.filter(safePath), cases };
  } catch {
    signal.throwIfAborted();
    return { item, paths: [], cases: [], issue: 'Seite oder Prüfelement nicht eindeutig erreichbar' };
  }
}

export function nextTarget(store, roleId, links, pair) {

  const prior = store.exploration().filter(e => e.roleId === roleId);
  const known = new Set(prior.map(e => e.key));
  const added = candidates(roleId, links).filter(e => !known.has(e.key)).slice(0, Math.max(0, 900 - prior.length));
  if (added.length) store.saveExploration(added);
  const queue = [...prior, ...added].sort((a,b) => (a.last ?? 0) - (b.last ?? 0));
  const available = queue.filter(e => (!e.nextTest || e.assignedPair === pair) &&
    (!e.reserved || Date.now() - e.reserved > 300000));
  const next = available.find(e => e.nextTest && e.assignedPair === pair) ?? available[0];
  if (next) store.saveExploration([{ ...next, reserved: Date.now() }]);
  if (!next) return;
  const { key, path, width } = next;
  return { key, roleId, path, width, pair, nextTest: next.nextTest, suggestion: next.suggestion };
}

export function saveExperience(store, report, runId) {
  const { item, cases } = report;
  const entries = store.exploration();
  const prior = entries.find(e => e.key === item.key);
  const known = new Set(entries.map(e => e.key));
  const added = candidates(item.roleId, report.paths).filter(e => !known.has(e.key))
    .slice(0, Math.max(0, 900 - entries.filter(e => e.roleId === item.roleId).length));
  const previous = prior?.cases ?? [];
  const updated = cases.map(c => {
    const old = previous.find(p => p.id === c.id);
    return { ...c, attempts: (old?.attempts ?? 0) + 1,
      open: c.passed ? false : !!(c.confirmedCase || old?.open), lastRun: runId };
  });
  const retained = previous.filter(p => !updated.some(c => c.id === p.id));
  const { key, roleId, path, width } = item;
  store.saveExploration([...added, { key, roleId, path, width, last: Date.now(), tried: prior?.tried, issue: report.issue, cases: [...updated, ...retained] }]);
}

export function queueSuggestion(store, entry, answer) {
  if (!entry?.cases.length || !answer.nextTest) return;
  const target = store.exploration().find(e => e.key === entry.item.key);
  if (!target || target.nextTest || target.tried?.includes(answer.nextTest)) return;
  store.saveExploration([{ ...target, nextTest: answer.nextTest, assignedPair: entry.item.pair,
    suggestion: answer.proposal, tried: [...(target.tried ?? []), answer.nextTest] }]);
  return answer.nextTest;
}
