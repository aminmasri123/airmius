import { readFile } from 'node:fs/promises';
import { join } from 'node:path';

const profilesByCase = {
  'T01-05': ['pdf-qa-login'],
  'T03-08': ['pdf-qa-search'],
  'T37-01': ['pdf-qa-onboarding'],
  'T37-10': ['pdf-qa-training'],
  'T48-01': ['pdf-qa-billing', 'pdf-qa-finance'],
  'T48-02': ['pdf-qa-moderation'],
  'T48-03': ['pdf-qa-family']
};

export async function airmiusCases(root) {
  const contents = await readFile(join(root, 'docs', 'qa', 'airmius-web-pruefmatrix.csv'), 'utf8');
  const rows = [];
  let row = [];
  let field = '';
  let quoted = false;
  for (const token of contents.replace(/^\uFEFF/, '').match(/""|"|;|\r?\n|[^";\r\n]+/g) ?? []) {
    if (token === '"') quoted = !quoted;
    else if (!quoted && (token === ';' || token.endsWith('\n'))) {
      row.push(field);
      field = '';
      if (token.endsWith('\n')) {
        rows.push(row);
        row = [];
      }
    } else if (token !== '""' || quoted) field += token === '""' ? '"' : token;
  }
  if (row.length || field) rows.push([...row, field]);
  const headings = rows.shift()?.join(';');
  const fields = 'Fall-ID;Kapitel;Bereich;PDF-Seite;Szenario;Schritte;Erwartung;Zuständig;Priorität;Referenzstatus PDF;Web-Status;Nachweis oder Bemerkung';
  if (quoted || headings !== fields) throw new Error('Das Format der Airmius-Webprüfmatrix ist ungültig.');
  const ids = new Set();
  return rows.map(columns => {
    const [id, chapter, area, page, title, steps, expected, assigned, priority, , status, evidence] = columns;
    if (columns.length !== 12 || !/^T\d{2}-\d{2}$/.test(id) || ids.has(id)) {
      throw new Error('Ungültiger oder doppelter Fall in der Airmius-Webprüfmatrix.');
    }
    ids.add(id);
    return { id, chapter, area, page, title, steps, expected, assigned, priority, status, evidence, profiles: profilesByCase[id] ?? [] };
  });
}
