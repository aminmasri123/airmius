import { createHash, randomBytes } from 'node:crypto';

const endpoint = 'https://api.canva.com/connect/v1/mcp';
const tokenEndpoint = 'https://api.canva.com/rest/v1/oauth/token';
const designId = 'DAHdhBpn3lM';
const protocol = '2025-11-25';
export const canvaCallback = '/api/canva/callback';

function problem(message, status = 409) {
  return Object.assign(new Error(message), { status });
}

function validPreview(value) {
  if (!value) return undefined;
  const url = new URL(value);
  return url.protocol === 'https:' && ['media.canva.com', 'design-manipulation-download.canva.com',
    'export-download.canva.com', 'design.canva.ai'].includes(url.hostname) && !url.username && !url.password ? url.href : undefined;
}

async function rpcBody(response, id) {
  if (!response.headers.get('content-type')?.includes('text/event-stream')) return response.json();
  const reader = response.body.getReader();
  const decoder = new TextDecoder();
  let buffer = '';
  try {
    while (true) {
      const { value, done } = await reader.read();
      if (done) break;
      buffer += decoder.decode(value, { stream: true });
      if (buffer.length > 10_000_000) throw problem('Die Canva-Antwort ist zu groß.', 502);
      let end;
      while ((end = /\r?\n\r?\n/.exec(buffer))) {
        const event = buffer.slice(0, end.index);
        buffer = buffer.slice(end.index + end[0].length);
        const data = event.split(/\r?\n/).filter(line => line.startsWith('data:'))
          .map(line => line.slice(5).trimStart()).join('\n');
        if (!data) continue;
        const message = JSON.parse(data);
        if (message.id === id) return message;
      }
    }
  } finally { await reader.cancel().catch(() => {}); }
  throw problem('Canva lieferte keine vollständige Antwort.', 502);
}

export function createCanva({
  clientId = process.env.AI_OFFICE_CANVA_CLIENT_ID,
  clientSecret = process.env.AI_OFFICE_CANVA_CLIENT_SECRET,
  scopes = process.env.AI_OFFICE_CANVA_SCOPES || 'design:content:read design:content:write design:meta:read',
  fetcher = fetch
} = {}) {
  const configured = Boolean(clientId && clientSecret);
  let pending;
  let tokens;
  let session;
  let draft;
  let locked = false;
  let sequence = 0;
  const ready = () => Boolean(tokens);
  const status = () => ({ configured, connected: ready(), hasDraft: Boolean(draft), canSave: Boolean(draft?.review),
    ...(draft && { page: draft.page, fields: draft.fields, review: draft.review }) });

  async function exchange(parameters) {
    const response = await fetcher(tokenEndpoint, {
      method: 'POST', redirect: 'error', signal: AbortSignal.timeout(15000),
      headers: { Authorization: 'Basic ' + Buffer.from(clientId + ':' + clientSecret).toString('base64'),
        'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams(parameters)
    });
    if (!response.ok) throw problem('Canva konnte die Anmeldung nicht bestätigen.', 502);
    const value = await response.json();
    if (typeof value.access_token !== 'string' || !Number.isFinite(value.expires_in)) {
      throw problem('Canva lieferte keine gültige Anmeldung.', 502);
    }
    tokens = { access: value.access_token, refresh: value.refresh_token, expires: Date.now() + value.expires_in * 1000 };
    session = undefined;
  }

  async function post(message) {
    const response = await fetcher(endpoint, {
      method: 'POST', redirect: 'error', signal: AbortSignal.timeout(45000),
      headers: { Authorization: 'Bearer ' + tokens.access, 'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream',
        ...(session?.version && { 'MCP-Protocol-Version': session.version }),
        ...(session?.id && { 'Mcp-Session-Id': session.id }) },
      body: JSON.stringify({ jsonrpc: '2.0', ...message })
    });
    if (response.status === 401) {
      tokens = undefined;
      session = undefined;
      draft = undefined;
      throw problem('Die Canva-Sitzung ist abgelaufen. Melde dich erneut an.');
    }
    if (!response.ok) throw problem(`Canva meldet HTTP ${response.status}.`, 502);
    if (message.id === undefined) return {};
    const data = await rpcBody(response, message.id);
    if (data.id !== message.id || data.error || !data.result) throw problem('Canva konnte den angeforderten Schritt nicht ausführen.', 502);
    return { result: data.result, sessionId: response.headers.get('Mcp-Session-Id') };
  }

  async function call(name, args) {
    if (!tokens) throw problem('Verbinde zuerst dein Canva-Konto.');
    if (tokens.expires < Date.now() + 15000) {
      if (!tokens.refresh) throw problem('Die Canva-Anmeldung muss erneuert werden.');
      await exchange({ grant_type: 'refresh_token', refresh_token: tokens.refresh });
    }
    if (!session) {
      const opened = await post({ id: ++sequence, method: 'initialize',
        params: { protocolVersion: protocol, clientInfo: { name: 'AI Office', version: '0.1.0' }, capabilities: {} } });
      session = { id: opened.sessionId, version: opened.result.protocolVersion, tools: new Map() };
      try {
        await post({ method: 'notifications/initialized' });
        const seen = new Set();
        let cursor;
        do {
          const listed = await post({ id: ++sequence, method: 'tools/list', params: cursor ? { cursor } : {} });
          for (const tool of listed.result.tools ?? []) session.tools.set(tool.name, tool.inputSchema?.properties ?? {});
          cursor = listed.result.nextCursor;
          if (cursor && (seen.has(cursor) || seen.size >= 8)) throw problem('Die Canva-Werkzeugliste ist unvollständig.', 502);
          if (cursor) seen.add(cursor);
        } while (cursor);
      } catch (error) {
        session = undefined;
        throw error;
      }
    }
    if (!session.tools.has(name)) throw problem(`Das Canva-Konto stellt ${name} derzeit nicht bereit.`);
    const argumentsToSend = typeof args === 'function' ? args(session.tools.get(name)) : args;
    const reply = (await post({ id: ++sequence, method: 'tools/call', params: { name, arguments: argumentsToSend } })).result;
    if (reply.isError) throw problem(`Canva konnte ${name} nicht ausführen. Prüfe deine Designberechtigung und starte den Entwurf erneut.`);
    if (reply.structuredContent) return reply.structuredContent;
    const text = reply.content?.find(item => item.type === 'text')?.text;
    try { return JSON.parse(text); } catch { throw problem('Canva lieferte kein lesbares Bearbeitungsergebnis.', 502); }
  }

  async function one(operation) {
    if (locked) throw problem('Canva bearbeitet gerade einen anderen Schritt.');
    locked = true;
    try { return await operation(); } finally { locked = false; }
  }

  return {
    status,
    begin(redirect) {
      if (!configured) throw problem('Richte zuerst die Canva-App des lokalen AI Office ein.');
      const verifier = randomBytes(48).toString('base64url');
      const state = randomBytes(32).toString('base64url');
      pending = { state, verifier, redirect, expiry: Date.now() + 300_000 };
      const url = new URL('https://www.canva.com/api/oauth/authorize');
      url.search = new URLSearchParams({ client_id: clientId, redirect_uri: redirect, state, scope: scopes,
        response_type: 'code', code_challenge_method: 'S256', code_challenge: createHash('sha256').update(verifier).digest('base64url') });
      return url.href;
    },
    async authorize(query) {
      const state = query.get('state');
      const code = query.get('code');
      if (!pending || !state || state !== pending.state || pending.expiry < Date.now()) {
        throw problem('Die Canva-Anmeldung ist ungültig oder abgelaufen.', 400);
      }
      const { verifier, redirect } = pending;
      pending = undefined;
      if (!code || code.length > 4096) throw problem('Canva hat keine Anmeldung bestätigt.', 400);
      await one(async () => {
        await exchange({ grant_type: 'authorization_code', code, code_verifier: verifier, redirect_uri: redirect });
        draft = undefined;
      });
    },
    async openPage(page) {
      return one(async () => {
        if (!Number.isInteger(page) || page < 1 || page > 500) throw problem('Wähle eine vorhandene Seitenzahl.', 400);
        if (draft) throw problem('Speichere oder verwirf zuerst den offenen Canva-Entwurf.');
        const value = await call('start-editing-transaction', schema => ({
          [schema.id && !schema.design_id ? 'id' : 'design_id']: designId,
          ...(schema.page_index ? { page_index: page } : schema.page_indices ? { page_indices: [page] } :
            schema.page_number ? { page_number: page } : {})
        }));
        const id = value.transaction?.transaction_id;
        if (!id) throw problem('Canva hat keine Bearbeitungssitzung geöffnet.', 502);
        const target = value.pages?.find(item => item.page_number === page);
        const fields = (value.richtexts ?? []).filter(item => item.page_index === page)
          .map(item => ({ id: item.element_id, text: (item.regions ?? []).map(region => region.text ?? '').join('') }))
          .filter(item => typeof item.id === 'string' && item.text.trim()).slice(0, 40);
        if (!target?.is_editable || !fields.length) {
          await call('cancel-editing-transaction', { transaction_id: id }).catch(() => {});
          throw problem('Für diese Seite wurde kein bearbeitbarer Text gefunden.', 404);
        }
        draft = { id, page, fields, responsive: target.is_responsive };
        return status();
      });
    },
    async preview(id, text) {
      return one(async () => {
        const field = draft?.fields.find(item => item.id === id);
        if (!field || draft.review) throw problem('Öffne zuerst ein Textfeld aus der gewünschten Canva-Seite.');
        if (typeof text !== 'string' || text.trim().length < 1 || text.length > 4000 || text === field.text) {
          throw problem('Gib einen geänderten Text bis 4.000 Zeichen ein.', 400);
        }
        if (draft.responsive) throw problem('Dieser Arbeitsschritt unterstützt feste Canva-Seiten.');
        const edited = await call('perform-editing-operations', { transaction_id: draft.id, page_index: draft.page,
          operations: [{ type: 'replace_text', element_id: id, text }] });
        const returned = edited.richtexts?.find(item => item.element_id === id)?.regions?.map(item => item.text ?? '').join('');
        if (edited.edit_operation_results?.length !== 1 || edited.edit_operation_results[0].status !== 'success' || returned !== text) {
          throw problem('Canva hat den Entwurf noch nicht eindeutig bestätigt. Verwirf ihn vor einem erneuten Versuch.', 502);
        }
        draft.review = { before: field.text, after: returned, page: draft.page, thumbnail: validPreview(edited.thumbnails?.[0]?.url) };
        return status();
      });
    },
    async finalize(save) {
      return one(async () => {
        if (!draft || (save && !draft.review)) throw problem('Erstelle zuerst eine geprüfte Vorschau.');
        const result = await call(save ? 'commit-editing-transaction' : 'cancel-editing-transaction',
          { transaction_id: draft.id });
        if (save && result.transaction?.status !== 'committed') {
          throw problem('Canva hat die Speicherung nicht bestätigt. Prüfe den Stand des Designs.', 502);
        }
        draft = undefined;
        return { saved: save, url: `https://www.canva.com/design/${designId}/edit` };
      });
    }
  };
}
