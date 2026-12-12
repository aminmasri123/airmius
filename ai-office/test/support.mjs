import assert from 'node:assert/strict';
import { mkdir, mkdtemp } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { join } from 'node:path';
import { createOffice } from '../src/server.mjs';

export async function testOffice(t, options = {}) {
  const runtime = fileURLToPath(new URL('../.runtime/', import.meta.url));
  await mkdir(runtime, { recursive: true });
  const root = options.root ?? await mkdtemp(join(runtime, 'test-'));
  const office = await createOffice({ port: 0, root, ...options });
  t.after(() => office.close());
  const login = await fetch(office.origin + '/api/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Origin: office.origin },
    body: JSON.stringify({ key: office.ownerKey })
  });
  assert.equal(login.status, 200);
  const cookie = login.headers.get('set-cookie').split(';')[0];
  const call = (path, data, overrides = {}) => fetch(office.origin + path, {
    method: data === undefined ? 'GET' : 'POST',
    headers: { Cookie: cookie, 'Content-Type': 'application/json', Origin: office.origin, ...overrides },
    body: data === undefined ? undefined : JSON.stringify(data)
  });
  const request = async (path, data, status = 200) => {
    const response = await call(path, data);
    const body = await response.json();
    assert.equal(response.status, status, JSON.stringify(body));
    return body;
  };
  const waitFor = async (id, status, timeout = 40_000) => {
    const deadline = Date.now() + timeout;
    let detail;
    while (Date.now() < deadline) {
      detail = await request(`/api/runs/${id}`);
      if (detail.run.status === status) return detail;
      if (['blocked', 'failed', 'completed', 'cancelled'].includes(detail.run.status)) break;
      await new Promise(resolve => setTimeout(resolve, 120));
    }
    assert.equal(detail?.run.status, status, JSON.stringify(detail?.run));
  };
  return { ...office, root, call, request, waitFor };
}

export const runBrief = 'Prüfe, ob die synthetische Notiz nach dem Klick in der Liste angezeigt wird.';
