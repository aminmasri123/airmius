import assert from 'node:assert/strict';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { launchBrowser } from '../src/browser.mjs';
import { testOffice } from './support.mjs';

const workspaceRoot = fileURLToPath(new URL('../../', import.meta.url));
const provider = { status: async () => ({ available: false, message: 'Lokaler Airmius-Test' }) };

async function waitForParallel(office, id) {
  let latest;
  const deadline = Date.now() + 120_000;
  do {
    latest = await office.request(`/api/runs/${id}`);
    if (latest.run.teamChecks.some(check => check.status !== 'pending')) break;
    if (!['executing', 'testing'].includes(latest.run.status)) break;
    await new Promise(resolve => setTimeout(resolve, 200));
  } while (Date.now() < deadline);
  assert.equal(latest.run.teamChecks.filter(check => check.status === 'running').length, 12, latest.run.error);
  return latest;
}

test('all twelve roles test concurrently and have independent authenticated live views', { timeout: 330_000 }, async t => {
  const office = await testOffice(t, { workspaceRoot, provider });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('button', { name: 'Aufträge & Tests' }).click();
  await page.getByRole('button', { name: 'Parallelen Browserlauf starten' }).click();
  await page.getByRole('heading', { name: 'Paralleler Browserlauf', exact: true }).waitFor();
  await page.getByText('12 Browser-Sitzungen', { exact: false }).waitFor();
  const run = (await office.request('/api/state')).runs.find(entry => entry.mode === 'team-browser');
  assert.equal(new Set(run.teamChecks.map(check => check.id)).size, 12);
  const anonymous = await fetch(`${office.origin}/api/runs/${run.id}/live/ceo`);
  assert.equal(anonymous.status, 401);
  const queued = await office.request('/api/qa-team', {}, 201);
  assert.equal(queued.status, 'queued');
  assert.equal(queued.resourceWait.runId, run.id);
  await office.request(`/api/runs/${queued.id}/cancel`, {});

  const latest = await waitForParallel(office, run.id);
  const images = await Promise.all(['ceo', 'ui', 'sponsor-qa'].map(async id => {
    let response;
    const expires = Date.now() + 40_000;
    do {
      response = await office.call(`/api/runs/${run.id}/live/${id}`);
      if (response.status !== 204) break;
      await new Promise(resolve => setTimeout(resolve, 600));
    } while (Date.now() < expires);
    assert.equal(response.status, 200);
    assert.equal(response.headers.get('content-type'), 'image/jpeg');
    return Buffer.from(await response.arrayBuffer());
  }));
  assert.ok(images.every(image => image.subarray(0, 2).equals(Buffer.from([0xff, 0xd8]))));

  await page.getByRole('button', { name: 'Einzelansicht', exact: true }).click();
  await page.getByRole('button', { name: /Amelia.*Arbeitsbereich von Sponsor B/ }).click();
  const link = page.getByRole('link', { name: 'Browser in eigenem Tab öffnen' });
  const separate = await context.newPage();
  await separate.goto(`${office.origin}${await link.getAttribute('href')}`);
  await separate.getByRole('heading', { name: 'Browser von Amelia' }).waitFor();
  await separate.getByRole('img', { name: 'Browser von Amelia' }).waitFor({ timeout: 100_000 });
  await page.setViewportSize({ width: 390, height: 844 });
  assert.ok(await link.isVisible());
  assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

  const result = await office.waitFor(run.id, 'completed', 180_000).catch(async error => {
    const { run } = await office.request(`/api/runs/${latest.run.id}`);
    throw new Error(JSON.stringify(run.results.filter(item => !item.passed)), { cause: error });
  });
  assert.equal(result.run.results.filter(item => item.passed).length, 12);
  assert.equal(result.events.filter(event => event.type === 'frame').length, 12);
  assert.equal((await office.call(`/api/runs/${run.id}/live/ceo`)).status, 204);

  const interrupted = await office.request('/api/qa-team', {}, 201);
  await office.request('/api/stop', { stopped: true });
  const cancelled = await office.waitFor(interrupted.id, 'cancelled', 15_000);
  assert.ok(cancelled.run.teamChecks.every(check => check.status === 'cancelled'));
  await office.request('/api/qa-team', {}, 409);
});

test('the routine opens the twelve live browsers and keeps its additional checks in the same run', { timeout: 310_000 }, async t => {
  const jobs = [];
  const office = await testOffice(t, { workspaceRoot, provider, workspaceJobRunner: async ({ job }) => {
    jobs.push(job.id);
    return { passed: true, results: [{ passed: true, phase: job.id, expected: job.roles, observed: 'Synthetischer Fachprüfnachweis' }] };
  } });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('button', { name: 'Aufträge & Tests' }).click();
  await page.getByRole('button', { name: 'Dauerprüfung jetzt starten', exact: true }).click();
  await page.getByRole('heading', { name: 'Dauerprüfung im Browser' }).waitFor();
  const run = (await office.request('/api/state')).runs.find(entry => entry.routine);
  assert.equal(run.teamChecks.length, 12);
  await waitForParallel(office, run.id);
  assert.deepEqual(jobs, ['webdev']);

  const gallery = page.getByRole('region', { name: 'Alle Team-Browser' });
  await gallery.getByRole('link', { name: 'Browser von Amelia in eigenem Tab öffnen' }).waitFor();
  assert.equal(await gallery.getByRole('link').count(), 12);
  await Promise.all(['Amelia', 'Benjamin', 'Ethan'].map(name =>
    gallery.getByRole('img', { name: `Browser von ${name}`, exact: true }).waitFor({ timeout: 90_000 })));
  const link = gallery.getByRole('link', { name: 'Browser von Amelia in eigenem Tab öffnen' });
  const separate = await context.newPage();
  await separate.goto(`${office.origin}${await link.getAttribute('href')}`);
  await separate.getByRole('img', { name: 'Browser von Amelia' }).waitFor({ timeout: 90_000 });

  const overview = await context.newPage();
  await overview.setViewportSize({ width: 390, height: 844 });
  await overview.goto(`${office.origin}${await page.getByRole('link', { name: 'Übersicht in eigenem Tab öffnen' }).getAttribute('href')}`);
  await overview.getByRole('heading', { name: 'Alle Team-Browser' }).waitFor();
  assert.equal(await overview.getByRole('region', { name: 'Alle Team-Browser' }).getByRole('link').count(), 12);
  assert.equal(await overview.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
  await overview.close();

  const result = await office.waitFor(run.id, 'project-open', 180_000);
  assert.equal(result.run.teamChecks.filter(check => check.status === 'passed').length, 12);
  assert.equal(result.events.filter(event => event.type === 'frame').length, 12);
  assert.ok(result.run.projectChecks.some(check => check.profile === 'team-browser' && check.status === 'passed'));
  assert.ok(result.run.projectChecks.some(check => check.profile === 'appdev' && check.status === 'passed'));
  assert.equal(jobs.length, result.run.projectPlan.checks.length);
  const snapshot = await office.request('/api/state');
  assert.equal(snapshot.runs.filter(entry => entry.mode === 'team-browser').length, 0);
  await page.getByRole('button', { name: 'Zum Auftrag' }).click();
  await page.getByRole('button', { name: 'Team-Browser ansehen', exact: true }).waitFor();
});
