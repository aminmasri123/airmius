import { DatabaseSync } from 'node:sqlite';

export const fixtureProject = Object.freeze({
  id: 'lumen',
  name: 'Lumen Notes',
  kind: 'fixture',
  target: null,
  expected: 'A new note appears in the list'
});

export const people = Object.freeze([
  { id: 'ceo', name: 'Du', role: 'Geschäftsführung', provider: 'Mensch', department: 'Geschäftsführung', color: '#b59aee' },
  { id: 'orion', name: 'Orion', role: 'Projektmanager', provider: 'Codex', department: 'Planung', color: '#a69ffa' },
  { id: 'leo', name: 'Leo', role: 'Entwickler', provider: 'Codex', department: 'Entwicklung', color: '#8fd7bd' },
  { id: 'benjamin', name: 'Benjamin', role: 'Web-Tester', provider: 'Playwright', department: 'Qualitätssicherung', color: '#84c5f8' }
]);

const decode = row => JSON.parse(row.data);

export function openStore(filename, workspaceProject) {
  const db = new DatabaseSync(filename);
  db.exec(`
    PRAGMA foreign_keys = ON;
    PRAGMA journal_mode = WAL;
    CREATE TABLE IF NOT EXISTS projects (id TEXT PRIMARY KEY, data TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS runs (id TEXT PRIMARY KEY, data TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS events (
      seq INTEGER PRIMARY KEY,
      run_id TEXT NOT NULL REFERENCES runs(id),
      data TEXT NOT NULL
    );
    CREATE INDEX IF NOT EXISTS events_by_run ON events(run_id, seq);
    CREATE TABLE IF NOT EXISTS desk (key TEXT PRIMARY KEY, value INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS bugs (fingerprint TEXT PRIMARY KEY, data TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS employees (id TEXT PRIMARY KEY, data TEXT NOT NULL);
  `);
  const statement = query => db.prepare(query);
  const addProject = project => statement('INSERT OR IGNORE INTO projects VALUES (?, ?)').run(project.id, JSON.stringify(project));
  if (workspaceProject) {
    addProject(workspaceProject);
    const previous = statement('SELECT data FROM projects WHERE id=?').get(fixtureProject.id);
    if (previous && !decode(previous).archived) {
      statement('UPDATE projects SET data=? WHERE id=?')
        .run(JSON.stringify({ ...decode(previous), archived: true }), fixtureProject.id);
    }
  } else {
    addProject(fixtureProject);
  }
  const listeners = new Set();
  const notify = () => listeners.forEach(fn => fn());
  const transaction = fn => {
    db.exec('BEGIN IMMEDIATE');
    let result;
    try {
      result = fn();
      db.exec('COMMIT');
    } catch (error) {
      db.exec('ROLLBACK');
      throw error;
    }
    notify();
    return result;
  };
  const store = {
    close: () => db.close(),
    subscribe(fn) {
      listeners.add(fn);
      return () => listeners.delete(fn);
    },
    projects: () => statement('SELECT data FROM projects ORDER BY rowid').all().map(decode).filter(project => !project.archived),
    project(id) {
      const row = statement('SELECT data FROM projects WHERE id=?').get(id);
      return row && decode(row);
    },
    addProject: project => transaction(() => addProject(project)),
    seedEmployees(people) {
      const insert = statement('INSERT OR IGNORE INTO employees VALUES (?, ?)');
      transaction(() => {
        for (const person of people) insert.run(person.id, JSON.stringify(person));
      });
    },
    employees: (archived = false) => statement('SELECT data FROM employees ORDER BY rowid').all().map(decode)
      .filter(person => Boolean(person.archived) === archived),
    employee(id) {
      if (typeof id !== 'string' || !id) return undefined;
      const row = statement('SELECT data FROM employees WHERE id=?').get(id);
      return row && decode(row);
    },
    saveEmployee(person) {
      return transaction(() => {
        statement('INSERT INTO employees VALUES (?, ?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')
          .run(person.id, JSON.stringify(person));
        return person;
      });
    },
    runs: () => statement('SELECT data FROM runs ORDER BY rowid DESC').all().map(decode),
    run(id) {
      const row = statement('SELECT data FROM runs WHERE id=?').get(id);
      return row && decode(row);
    },
    events(id) {
      return statement('SELECT seq,data FROM events WHERE run_id=? ORDER BY seq').all(id)
        .map(row => ({ id: row.seq, ...decode(row) }));
    },
    stopped: () => Boolean(statement("SELECT value FROM desk WHERE key='stopped'").get()?.value),
    setStopped: value => transaction(() => statement("INSERT OR REPLACE INTO desk VALUES ('stopped', ?)").run(Number(value))),
    change(run, event, bug) {
      const at = new Date().toISOString();
      const next = { ...run, updatedAt: at };
      return transaction(() => {
        statement('INSERT INTO runs VALUES (?, ?) ON CONFLICT(id) DO UPDATE SET data=excluded.data')
          .run(next.id, JSON.stringify(next));
        if (event) {
          statement('INSERT INTO events(run_id,data) VALUES (?,?)').run(next.id, JSON.stringify({ at, ...event }));
        }
        if (bug) {
          statement('INSERT OR REPLACE INTO bugs VALUES (?,?)').run(bug.fingerprint, JSON.stringify(bug));
        }
        return next;
      });
    },
    addEvent(runId, event) {
      return transaction(() => statement('INSERT INTO events(run_id,data) VALUES (?,?)')
        .run(runId, JSON.stringify({ at: new Date().toISOString(), ...event })));
    },
    bug(fingerprint) {
      const row = statement('SELECT data FROM bugs WHERE fingerprint=?').get(fingerprint);
      return row && decode(row);
    }
  };
  return store;
}
