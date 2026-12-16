import assert from 'node:assert/strict';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { launchBrowser } from '../src/browser.mjs';
import { testOffice } from './support.mjs';

const workspaceRoot = fileURLToPath(new URL('../../', import.meta.url));
const provider = { status: async () => ({ available: false, message: 'Lokaler Airmius-Test' }) };

test('Amelias Sponsor- und Vereinsbrowser liefern während des Laufs echte Bilder', { timeout: 240_000 }, async t => {
  const office = await testOffice(t, { workspaceRoot, provider });
  const browser = await launchBrowser();
  t.after(() => browser.close());
  const page = await browser.newPage();
  await page.goto(`${office.origin}/#${office.ownerKey}`);
  await page.getByRole('button', { name: 'Amelia, Sponsor- und Vereins-Tests', exact: true }).click();
  await page.getByRole('button', { name: 'Sponsoring-Anfrage im Web prüfen', exact: false }).click();
  const dialog = page.getByRole('dialog');
  if (process.env.AI_OFFICE_TEST_HEADED === '1') {
    await dialog.getByLabel('Chromium-Fenster auf diesem Rechner anzeigen').check();
  }
  await dialog.getByRole('button', { name: 'Auftrag starten' }).click();
  await page.getByText('desktop · Verein öffnet seine offenen Anfragen', { exact: true }).waitFor({ timeout: 180_000 });
  await page.getByRole('button', { name: 'Browser', exact: true }).click();
  const image = page.locator('.browser-frame img');
  await image.waitFor({ timeout: 50_000 });
  const state = await office.request('/api/state');
  const run = state.runs.find(item => item.job === 'sponsor');
  assert.equal(run.status, 'testing', 'Das Browserbild muss vor dem Ende des Profils sichtbar sein.');
  const inFlight = await office.request(`/api/runs/${run.id}`);
  assert.ok(inFlight.events.some(event => event.type === 'frame' && event.agent === 'sponsor-qa'));

  const result = await office.waitFor(run.id, 'completed', 110_000);
  assert.equal(result.run.results.length, 3);
  const phases = new Set(result.run.results.map(item => item.phase));
  const frames = result.events.filter(event => event.type === 'frame');
  assert.equal(frames.length, 9);
  for (const frame of frames) {
    assert.ok(phases.has(frame.phase));
    const response = await office.call(`/api/runs/${run.id}/artifacts/${frame.file}`);
    assert.equal(response.status, 200);
    assert.equal(response.headers.get('content-type'), 'image/png');
  }
  assert.ok(frames.some(event => event.title === 'Sponsor · eigenes Cockpit'));
  assert.ok(frames.some(event => event.title === 'Verein · bestätigte Entscheidung'));
});
