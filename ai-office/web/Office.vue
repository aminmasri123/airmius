<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue';
import Avatar from './Avatar.vue';
import { drawOffice, stations } from './pixel-office.js';

const state = ref(null);
const detail = ref(null);
const projectId = ref('');
const runId = ref('');
const section = ref('office');
const selection = ref('orion');
const tab = ref('overview');
const activeDialog = ref('');
const notice = ref('');
const locked = ref(false);
const isLive = ref(false);
const pending = ref(false);
const busyAction = ref(false);
const loginKey = ref('');
const nativeDialog = useTemplateRef('dialog');
const projectGoal = useTemplateRef('projectGoal');
const planForm = ref({ brief: '', mode: 'assisted' });
const projectForm = ref({ name: '', target: '', expected: '', authorized: false });
const employeeForm = ref({ id: '', name: '', roleId: '' });
const developmentForm = ref({ brief: '', assignee: '', files: '', verification: '' });
const managerForm = ref({ brief: '', assignee: '', authorized: false });
const clarification = ref('');
const projectPaths = ref('');
const sourceQuery = ref('');
const sourceMatches = ref(null);
const patchPreview = ref('');
const canvaDesk = ref(null);
const canvaForm = ref({ page: 47, elementId: '', text: '' });
const handbook = 'https://www.canva.com/design/DAHdhBpn3lM/edit';
const floor = useTemplateRef('floor');
const mapCanvas = useTemplateRef('canvas');
const zoom = ref(100);
let source;
let refreshTimer;
let requestNumber = 0;

const labels = {
  planning: 'Planung läuft', testing: 'Browserprüfung läuft', proposing: 'Korrektur in Arbeit', executing: 'Werkzeug läuft',
  retesting: 'Korrekturprüfung läuft', 'plan-approval': 'Planfreigabe offen',
  'fix-assignment': 'Zuweisung offen', 'fix-approval': 'Änderungsfreigabe offen',
  completed: 'Abgeschlossen', blocked: 'Blockiert', failed: 'Fehlgeschlagen',
  cancelled: 'Abgebrochen', interrupted: 'Unterbrochen', draft: 'Zum Start bereit',
  'handbook-review': 'Canva-Fortsetzung offen',
  'source-approval': 'Quellfreigabe offen', 'development-proposing': 'Codex erstellt den Vorschlag',
  'development-review': 'Codeprüfung und Freigabe offen', 'development-applying': 'Änderung und Tests laufen',
  'project-question': 'Entscheidung offen', 'project-source-question': 'Dateiauswahl offen', 'project-open': 'Abnahmepunkte offen',
  confirmed: 'Bestätigt', review: 'Freigabe offen', resolved: 'Behoben', reopened: 'Wieder offen'
};
const working = new Set(['planning', 'testing', 'proposing', 'retesting', 'executing', 'development-proposing', 'development-applying']);
const actions = {
  draft: ['start-workspace', 'Handbuchtest starten'],
  'handbook-review': ['confirm-handbook', 'Speicherung in Canva bestätigen'],
  'plan-approval': ['approve-plan', 'Plan freigeben'],
  'fix-assignment': ['assign-fix', 'Leo zuweisen'],
  'fix-approval': ['approve-fix', 'Korrektur freigeben'],
  'source-approval': ['send-development', 'Ausgewählte Quellen an Codex senden'],
  'development-review': ['apply-development', 'Diff lokal übernehmen']
};
const needsDecision = entry => Boolean(actions[entry?.status]) ||
  ['project-question', 'project-source-question'].includes(entry?.status);
const rooms = [
  ['Geschäftsführung', 18.5, 37.2], ['Projektplanung', 47.8, 37.2],
  ['Entwicklung', 79, 37.2], ['Lounge', 18.5, 84.9],
  ['Konferenz', 47.8, 84.9], ['Web-Testing', 79, 84.9]
];
const tabs = [
  ['overview', 'Übersicht'], ['live', 'Live'], ['terminal', 'Terminal'], ['browser', 'Browser']
];

const project = computed(() => state.value?.projects.find(item => item.id === projectId.value));
const airmius = computed(() => project.value?.kind === 'airmius');
const members = computed(() => state.value?.people.filter(member => airmius.value || ['ceo', 'orion', 'leo', 'benjamin'].includes(member.roleId)) ?? []);
const extraStations = [[10, 29], [33, 29], [63, 50], [92, 48], [10, 66], [32, 71], [39, 73], [55, 75], [68, 74], [87, 77], [37, 54], [57, 55]];
const boardMembers = computed(() => {
  let custom = 0;
  return members.value.flatMap(member => {
    const station = stations[member.id];
    if (station) return [{ ...member, ...station }];
    const position = extraStations[custom++];
    return position ? [{ ...member, x: position[0], y: position[1] }] : [];
  });
});
const activeJob = computed(() => state.value?.jobs.find(job => job.id === planForm.value.job));
const jobEmployees = computed(() => members.value.filter(member => member.roleId === (activeJob.value?.assigneeRole ?? activeJob.value?.agent)));
const handbookTester = computed(() => {
  if (!activeJob.value?.handbook) return undefined;
  const testers = members.value.filter(member => member.roleId === activeJob.value.agent);
  return testers.find(member => member.id === activeJob.value.agent) ?? testers[0];
});
const developers = computed(() => members.value.filter(member => state.value?.developmentRoles.includes(member.roleId)));
const managers = computed(() => members.value.filter(member => member.roleId === 'orion'));
const taskJobs = computed(() => airmius.value
  ? state.value?.jobs.filter(job => (job.assigneeRole ?? job.agent) === person.value?.roleId) ?? []
  : []);
const projectRuns = computed(() => {
  const runs = state.value?.runs.filter(item => item.projectId === projectId.value) ?? [];
  const handbook = runs.find(item => item.job === 'handbook' && ['draft', 'handbook-review', 'blocked', 'failed'].includes(item.status));
  return handbook ? [handbook, ...runs.filter(item => item.id !== handbook.id)] : runs;
});
const activeRuns = computed(() => state.value?.runs.filter(item => working.has(item.status)) ?? []);
const waitingCount = computed(() => state.value?.runs.filter(needsDecision).length ?? 0);
const person = computed(() => members.value.find(item => item.id === selection.value) ??
  members.value.find(item => item.roleId === 'orion') ?? members.value[0]);
const run = computed(() => detail.value?.run?.id === runId.value ? detail.value.run : null);
const runProfileTitle = entry => entry.profile?.title ?? state.value?.jobs.find(job => job.id === entry.job)?.title;
const runStatus = entry => {
  if (entry.status === 'completed' && entry.mode === 'project-lead') return 'Projektprüfungen bestanden';
  return entry.status === 'completed' && entry.mode === 'workspace' && !entry.canvaUrl
    ? 'Prüfprofil bestanden'
    : labels[entry.status];
};
const events = computed(() => run.value ? detail.value.events : []);
const personEvents = computed(() => events.value.filter(event => event.agent === selection.value));
const terminal = computed(() => personEvents.value.filter(event => event.type === 'terminal'));
const frame = computed(() => personEvents.value.filter(event => event.type === 'frame').at(-1));
const traces = computed(() => personEvents.value.filter(event => event.type === 'trace'));
const taskAction = computed(() => {
  const entry = run.value;
  if (entry?.mode === 'project-lead' && entry.status === 'project-open' && !entry.applied) {
    return ['replan-project', 'Mit Codex neu planen'];
  }
  if (entry?.mode === 'project-lead' && entry.status === 'failed') return ['resume-project', 'Projekt erneut prüfen'];
  if (entry?.mode === 'project-lead' && ['blocked', 'interrupted'].includes(entry.status)) {
    return ['resume-project', entry.projectPhase === 'plan' ? 'Planung mit Codex wiederholen' : 'Projektauftrag fortsetzen'];
  }
  return actions[entry?.status] ??
    (entry?.mode === 'workspace' && ['blocked', 'failed', 'interrupted'].includes(entry.status) ? ['start-workspace', 'Erneut versuchen'] : null);
});
const allowCancel = computed(() => needsDecision(run.value) || working.has(run.value?.status));
const projectStepStatus = { running: 'Läuft', passed: 'Bestanden', failed: 'Fehlgeschlagen',
  inconclusive: 'Nicht eindeutig', skipped: 'Entfällt', applied: 'Übernommen' };
watch(() => run.value?.development?.patchHash, () => { patchPreview.value = ''; });
watch(runId, () => { clarification.value = ''; });
watch(() => run.value?.sourceIssue?.entries.join('\n'), value => { projectPaths.value = value ?? ''; });
const isActive = id => activeRuns.value.some(item => item.agent === id && item.projectId === projectId.value);
const personStatus = id => isActive(id) ? 'Arbeitet' :
  id === 'ceo' && projectRuns.value.some(needsDecision) ? 'Entscheidung offen' :
  !airmius.value && ['orion', 'leo'].includes(id) && !state.value?.provider.available ? 'Codex nicht verbunden' : 'Bereit';
const fileUrl = file => `/api/runs/${runId.value}/artifacts/${file}`;
const time = value => value ? new Date(value).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '–';
const date = value => value ? new Date(value).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' }) : '–';

async function api(url, data) {
  const response = await fetch(url, data === undefined ? undefined : {
    method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data)
  });
  const result = await response.json();
  if (!response.ok) {
    const error = new Error(result.error);
    error.status = response.status;
    throw error;
  }
  return result;
}

async function refresh() {
  const version = ++requestNumber;
  try {
    const latest = await api('/api/state');
    if (version !== requestNumber) return;
    state.value = latest;
    if (!latest.projects.some(item => item.id === projectId.value)) projectId.value = latest.projects[0]?.id ?? '';
    if (person.value && person.value.id !== selection.value) selection.value = person.value.id;
    locked.value = false;
    if (!projectRuns.value.some(item => item.id === runId.value)) runId.value = projectRuns.value[0]?.id ?? '';
    const id = runId.value;
    if (!id) { detail.value = null; return; }
    const bundle = await api(`/api/runs/${id}`);
    if (id === runId.value && version === requestNumber) detail.value = bundle;
  } catch (error) {
    if (error.status === 401) {
      state.value = null;
      locked.value = true;
      source?.close();
      source = undefined;
      isLive.value = false;
    } else {
      notice.value = error.message;
    }
  }
}

function connect() {
  source?.close();
  source = new EventSource('/api/events');
  source.onopen = () => { isLive.value = true; };
  source.onerror = () => { isLive.value = false; void refresh(); };
  source.addEventListener('change', () => {
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(refresh, 90);
  });
}

async function login() {
  pending.value = true;
  notice.value = '';
  try {
    await api('/api/login', { key: loginKey.value.trim() });
    loginKey.value = '';
    await refresh();
    if (state.value) connect();
  } catch (error) {
    locked.value = true;
    notice.value = error.message;
  } finally { pending.value = false; }
}

onMounted(async () => {
  const canvaReturn = new URLSearchParams(location.search).has('canva');
  if (location.hash.length > 1) {
    loginKey.value = location.hash.slice(1);
    history.replaceState(null, '', location.pathname + location.search);
    await login();
  } else {
    await refresh();
    if (state.value) connect();
  }
  if (canvaReturn && state.value) {
    history.replaceState(null, '', location.pathname);
    await openCanva();
  }
});
onBeforeUnmount(() => { source?.close(); clearTimeout(refreshTimer); });
watch(mapCanvas, canvas => { if (canvas) drawOffice(canvas); });
watch(runId, () => {
  patchPreview.value = '';
  if (state.value) void refresh();
});

function navigate(next) {
  section.value = next;
  notice.value = '';
}

function updateCanva(desk) {
  canvaDesk.value = desk;
  if (!desk.fields?.some(field => field.id === canvaForm.value.elementId)) {
    canvaForm.value.elementId = desk.fields?.[0]?.id ?? '';
    canvaForm.value.text = desk.fields?.[0]?.text ?? '';
  }
}

function openCanva() {
  navigate('canva');
  return perform(async () => updateCanva(await api('/api/canva')));
}

function connectCanva() {
  return perform(async () => {
    const connection = await api('/api/canva/connect', {});
    location.assign(connection.url);
  });
}

function openCanvaPage() {
  return perform(async () => updateCanva(await api('/api/canva/open', { page: Number(canvaForm.value.page) })));
}

function previewCanva() {
  return perform(async () => updateCanva(await api('/api/canva/preview', {
    elementId: canvaForm.value.elementId, text: canvaForm.value.text
  })));
}

function finalizeCanva(save) {
  return perform(async () => {
    await api('/api/canva/finalize', { save });
    updateCanva(await api('/api/canva'));
    if (save) canvaDesk.value = { ...canvaDesk.value, saved: true };
  });
}

function select(id) {
  selection.value = id;
  if (!['live', 'overview'].includes(tab.value)) tab.value = 'overview';
}

function chooseProject(id, destination) {
  projectId.value = id;
  if (!members.value.some(item => item.id === selection.value)) select('orion');
  runId.value = projectRuns.value[0]?.id ?? '';
  notice.value = '';
  if (destination) section.value = destination;
  void refresh();
}

function inspectActivity() {
  const relevant = projectRuns.value.find(item => item.mode === 'project-lead' && needsDecision(item)) ??
    projectRuns.value.find(needsDecision);
  if (relevant) runId.value = relevant.id;
  navigate('runs');
}

async function showDialog(name, argument) {
  activeDialog.value = name;
  notice.value = '';
  if (name === 'order') {
    const job = airmius.value ? state.value.jobs.find(item => item.id === argument) ?? state.value.jobs[0] : undefined;
    planForm.value = { brief: job?.title ?? (project.value?.kind === 'fixture' ? 'Überprüfe, ob neue Notizen gespeichert und in der Liste angezeigt werden.' : ''),
      job: job?.id, mode: state.value?.provider.available ? 'assisted' : 'manual',
      assignee: job && person.value?.roleId === (job.assigneeRole ?? job.agent) ? person.value.id : undefined };
  }
  if (name === 'project') projectForm.value = { name: '', target: '', expected: '', authorized: false };
  if (name === 'project-lead') {
    const manager = person.value?.roleId === 'orion' ? person.value :
      managers.value.find(member => member.id === 'orion') ?? managers.value[0];
    managerForm.value = { brief: argument ?? '', assignee: manager?.id ?? '', authorized: false };
  }
  if (name === 'employee-new') employeeForm.value = { id: '', name: '', roleId: '' };
  if (['employee-rename', 'employee-remove'].includes(name)) employeeForm.value = { ...argument };
  if (name === 'development') {
    const assigned = developers.value.find(member => member.id === selection.value) ?? developers.value[0];
    developmentForm.value = { brief: '', assignee: assigned?.id ?? '', files: '',
      verification: assigned?.roleId === 'appdev' ? 'appdev' : 'web-qa' };
    sourceQuery.value = '';
    sourceMatches.value = null;
  }
  await nextTick();
  if (!nativeDialog.value.open) nativeDialog.value.showModal();
  else if (name === 'project-lead') projectGoal.value?.focus();
}

function saveEmployee() {
  return perform(async () => {
    const { id, name, roleId } = employeeForm.value;
    const route = id ? `/api/team/${id}/${activeDialog.value === 'employee-remove' ? 'remove' : 'rename'}` : '/api/team';
    await api(route, { name, roleId });
    nativeDialog.value.close();
  });
}

function chooseJob() {
  planForm.value.brief = activeJob.value.title;
  planForm.value.assignee = undefined;
}

function stageDevelopment() {
  return perform(async () => {
    const { brief, assignee, files, verification } = developmentForm.value;
    const created = await api('/api/development', {
      brief, assignee, verification, files: files.split('\n').map(line => line.trim()).filter(Boolean)
    });
    runId.value = created.id;
    section.value = 'runs';
    nativeDialog.value.close();
  });
}

function startProjectLead() {
  return perform(async () => {
    const created = await api('/api/runs', { projectId: projectId.value, mode: 'project-lead', ...managerForm.value });
    runId.value = created.id;
    selection.value = created.agent;
    section.value = 'runs';
    nativeDialog.value.close();
  });
}

function findSources() {
  return perform(async () => {
    const role = developers.value.find(member => member.id === developmentForm.value.assignee)?.roleId;
    const query = new URLSearchParams({ q: sourceQuery.value, role });
    sourceMatches.value = (await api('/api/development/files?' + query)).files;
  });
}

function chooseSource(path) {
  const paths = developmentForm.value.files.split('\n').map(line => line.trim()).filter(Boolean);
  if (!paths.includes(path)) developmentForm.value.files = [...paths, path].join('\n');
}

function showPatch() {
  const id = runId.value;
  const patchHash = run.value?.development?.patchHash;
  return perform(async () => {
    const response = await fetch(`/api/runs/${id}/patch`);
    if (!response.ok) throw new Error('Der Diff konnte nicht geladen werden.');
    const patch = await response.text();
    if (runId.value === id && run.value?.development?.patchHash === patchHash) patchPreview.value = patch;
  });
}

async function perform(operation) {
  busyAction.value = true;
  notice.value = '';
  try {
    await operation();
    await refresh();
  } catch (error) { notice.value = error.message; }
  finally { busyAction.value = false; }
}

function createOrder() {
  return perform(async () => {
    const created = await api('/api/runs', { projectId: projectId.value, ...planForm.value });
    runId.value = created.id;
    selection.value = created.agent;
    tab.value = 'live';
    section.value = 'office';
    nativeDialog.value.close();
  });
}

function refreshProvider() {
  return perform(() => api('/api/provider-refresh', {}));
}

function createProject() {
  return perform(async () => {
    const created = await api('/api/projects', projectForm.value);
    nativeDialog.value.close();
    chooseProject(created.id, 'projects');
  });
}

function act(action) {
  return perform(async () => {
    const entry = run.value;
    const changed = await api(`/api/runs/${entry.id}/${action}`, {
      ...(action === 'assign-fix' && entry.mode === 'assisted' ? { allowSource: true } : {}),
      ...(action === 'confirm-handbook' ? { saved: true } : {}),
      ...(action === 'send-development' ? { authorized: true, candidateId: entry.candidateId } : {}),
      ...(action === 'apply-development' ? { approved: true, candidateId: entry.candidateId, patchHash: entry.development?.patchHash } : {}),
      ...(action === 'replan-project' ? { authorized: true } : {}),
      ...(action === 'resume-project' && entry.projectPhase === 'plan' ? { authorized: true } : {}),
      ...(action === 'answer-project' ? { answer: clarification.value, authorized: true } : {}),
      ...(action === 'resolve-project-sources' ? { paths: projectPaths.value } : {})
    });
    if (action === 'answer-project') clarification.value = '';
    if (action !== 'cancel') {
      selection.value = changed.agent;
      tab.value = changed.agent === 'benjamin' ? 'browser' : 'live';
    }
  });
}

function stop(value) {
  return perform(async () => {
    await api('/api/stop', { stopped: value });
    if (nativeDialog.value.open) nativeDialog.value.close();
  });
}

function fullscreen() {
  return perform(async () => {
    if (document.fullscreenElement) await document.exitFullscreen();
    else await floor.value.requestFullscreen();
  });
}
</script>

<template>
  <div v-if="!state" class="entry">
    <div class="entry-card">
      <div class="entry-mark brand-mark" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
      <h1>AI Office</h1>
      <form v-if="locked" class="form" @submit.prevent="login">
        <p>Öffne den Startlink aus deinem Terminal oder gib den lokalen Zugangsschlüssel ein.</p>
        <label for="key">Lokaler Zugangsschlüssel</label>
        <input id="key" v-model="loginKey" type="password" required autocomplete="off">
        <p v-if="notice" class="error" role="alert">{{ notice }}</p>
        <button class="primary" :disabled="pending">Büro öffnen</button>
      </form>
      <p v-else role="status">Lokale Sitzung wird geöffnet …</p>
    </div>
  </div>
  <template v-else>
    <header class="topbar">
      <div class="top-inner">
        <button class="brand" type="button" aria-label="AI Office Startseite" @click="navigate('office')">
          <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
          <strong>AI Office</strong>
        </button>
        <nav class="navigation" aria-label="Unternehmensnavigation">
          <button :aria-current="section === 'office' ? 'page' : undefined" @click="navigate('office')"><span aria-hidden="true">▦</span> Büro</button>
          <button :aria-current="section === 'projects' ? 'page' : undefined" @click="navigate('projects')"><span aria-hidden="true">◫</span> Projekte</button>
          <button v-if="state.teamRoles.length" :aria-current="section === 'team' ? 'page' : undefined" @click="navigate('team')"><span aria-hidden="true">♙</span> Mitarbeiter</button>
          <button :aria-current="section === 'runs' ? 'page' : undefined" @click="navigate('runs')"><span aria-hidden="true">✓</span> Aufträge &amp; Tests</button>
        </nav>
        <div class="top-actions">
          <button class="icon-button alerts" type="button" :aria-label="`Freigaben (${waitingCount})`" @click="inspectActivity">
            <span aria-hidden="true">♧</span><strong v-if="waitingCount">{{ waitingCount }}</strong>
          </button>
          <button v-if="state.stopped" class="emergency" :disabled="busyAction" @click="stop(false)">Betrieb freigeben</button>
          <button v-else class="emergency" @click="showDialog('stop')"><span class="stop-square" aria-hidden="true"></span> Not-Aus</button>
          <span class="owner" title="Geschäftsführung"><Avatar person="ceo" /></span>
        </div>
      </div>
    </header>

    <main class="workspace">
      <div v-if="notice && !nativeDialog?.open" class="banner error" role="alert">{{ notice }}</div>
      <div v-if="state.stopped" class="banner error" role="status">Not-Aus aktiv. Neue Ausführungen sind gesperrt.</div>
      <section v-if="section === 'office'" aria-labelledby="office-title">
        <div class="page-head">
          <div class="heading-wrap">
            <div class="context"><span class="context-icon" aria-hidden="true">◇</span> Arbeitsbereich <span aria-hidden="true">/</span> Büro</div>
            <h1 id="office-title">Virtuelles Büro</h1>
            <p>Projekte steuern und echte Arbeit live verfolgen.</p>
          </div>
          <div class="head-actions">
            <label class="select-project"><span>Projekt</span>
              <select :value="projectId" aria-label="Aktives Projekt" @change="chooseProject($event.target.value)">
                <option v-for="item in state.projects" :key="item.id" :value="item.id">{{ item.name }}</option>
              </select>
            </label>
            <button v-if="airmius" class="secondary" :disabled="state.stopped" @click="showDialog('order')">Einzelprüfung</button>
            <button v-if="airmius" class="secondary" :disabled="!developers.length" @click="showDialog('development')">Entwicklungsauftrag</button>
            <button class="primary" :disabled="state.stopped" @click="showDialog(airmius ? 'project-lead' : 'order')"><span aria-hidden="true">＋</span> Neuer Auftrag</button>
          </div>
        </div>

        <div class="office-grid">
          <article ref="floor" class="floor card" aria-label="Interaktive Bürokarte">
            <div class="floor-toolbar">
              <div><h2>Büroplan</h2><span class="floor-desc">Erdgeschoss</span></div>
              <div class="floor-tools">
                <span class="connection"><i :class="{ on: isLive }"></i>{{ isLive ? 'Live verbunden' : 'Verbindung getrennt' }}</span>
                <div class="zoom" aria-label="Zoom">
                  <button aria-label="Verkleinern" :disabled="zoom === 100" @click="zoom -= 25">−</button>
                  <span>{{ zoom }}%</span>
                  <button aria-label="Vergrößern" :disabled="zoom === 200" @click="zoom += 25">+</button>
                </div>
                <button class="icon-button full" aria-label="Vollbild umschalten" @click="fullscreen">⛶</button>
              </div>
            </div>
            <div class="map-scroll">
              <div class="map" :style="{ width: `${zoom}%` }">
                <canvas ref="canvas" class="floor-canvas" width="384" height="220" aria-hidden="true"></canvas>
                <span v-for="[name, x, y] in rooms" :key="name" class="room-name"
                  :style="{ left: `${x}%`, top: `${y}%` }">{{ name }}</span>
                <button v-for="member in boardMembers" :key="member.id" class="agent-on-map" :class="{ selected: selection === member.id, working: isActive(member.id) }"
                  :style="{ left: `${member.x}%`, top: `${member.y}%`, '--agent': member.color }"
                  :aria-pressed="selection === member.id" :aria-label="`${member.name}, ${member.role}`" @click="select(member.id)">
                  <span class="map-sprite"><Avatar :person="member.id" :color="member.color" full /></span>
                  <span class="agent-name"><i></i>{{ member.name }}</span>
                </button>
              </div>
            </div>
            <div class="floor-footer">
              <span><i class="legend-dot green"></i>{{ activeRuns.filter(item => item.projectId === projectId).length }} aktiv</span>
              <span><i class="legend-dot lavender"></i>{{ members.length }} Arbeitsplätze</span>
              <button class="text-button" @click="navigate('runs')">Auftragsverlauf <span aria-hidden="true">↗</span></button>
            </div>
          </article>

          <aside class="command card" aria-labelledby="command-title">
            <div class="command-head"><span class="command-icon" aria-hidden="true">⌘</span><h2 id="command-title">Command Center</h2></div>
            <div class="agent-profile">
              <div class="profile-avatar" :style="{ '--agent': person.color }"><Avatar :person="person.id" :color="person.color" /></div>
              <div><h3>{{ person.name }}</h3><span>{{ person.role }}</span></div>
              <span class="badge" :class="{ green: isActive(person.id) }"><i></i>{{ personStatus(person.id) }}</span>
            </div>
            <div class="command-tabs" aria-label="Mitarbeiteransichten">
              <button v-for="[key, label] in tabs" :key="key" :aria-pressed="tab === key" @click="tab = key">{{ label }}</button>
            </div>
            <div class="command-body">
              <template v-if="tab === 'overview'">
                <div class="field-title">Aktuelle Aufgabe</div>
                <div class="task-box">
                  <span aria-hidden="true" class="task-icon">◫</span>
                  <div>
                    <strong>{{ isActive(person.id) ? labels[activeRuns[0].status] : person.id === 'ceo' && waitingCount ? 'Freigaben prüfen' : 'Keine laufende Aufgabe' }}</strong>
                    <p>{{ isActive(person.id) ? activeRuns[0].brief : person.id === 'ceo' && waitingCount ? 'Im Auftragsverlauf zur Entscheidung öffnen.' : 'Sobald eine Ausführung startet, erscheint ihr Status hier.' }}</p>
                  </div>
                </div>
                <dl class="facts">
                  <div><dt>Projekt</dt><dd>{{ project?.name }}</dd></div>
                  <div><dt>Ausführung</dt><dd>{{ airmius && person.id === 'leo' ? 'PHP' : airmius && person.id === 'orion' ? 'Auftragsverteilung' : person.provider }}</dd></div>
                  <div><dt>Abteilung</dt><dd>{{ person.department }}</dd></div>
                  <div><dt>Letzte Aktivität</dt><dd>{{ time(personEvents.at(-1)?.at) }}</dd></div>
                </dl>
                <button v-for="job in taskJobs" :key="job.id" class="secondary wide role-job" :disabled="state.stopped"
                  @click="showDialog('order', job.id)">{{ job.title }} <span aria-hidden="true">↗</span></button>
                <button v-if="airmius && person.roleId === 'orion'" class="secondary wide" :disabled="state.stopped" @click="showDialog('project-lead')">Projektziel erteilen <span aria-hidden="true">↗</span></button>
                <button v-else-if="!run && !taskJobs.length" class="secondary wide" :disabled="state.stopped" @click="showDialog('order')">Auftrag erstellen <span aria-hidden="true">↗</span></button>
                <button v-if="run" class="secondary wide role-job" @click="navigate('runs')">Auftrag öffnen <span aria-hidden="true">↗</span></button>
              </template>
              <template v-else-if="tab === 'live'">
                <p v-if="!personEvents.length" class="empty-note">Für diesen Mitarbeiter liegen im ausgewählten Auftrag noch keine Ereignisse vor.</p>
                <ol v-else class="timeline" aria-label="Live-Ereignisse">
                  <li v-for="event in [...personEvents].reverse().slice(0, 40)" :key="event.id">
                    <time>{{ time(event.at) }}</time><strong>{{ event.title }}</strong>
                    <p v-if="event.text">{{ event.text }}</p>
                    <p v-if="event.type === 'usage'">{{ event.input ?? '–' }} Eingabe · {{ event.output ?? '–' }} Ausgabe</p>
                  </li>
                </ol>
              </template>
              <template v-else-if="tab === 'terminal'">
                <p v-if="!terminal.length" class="empty-note">Für diesen Auftrag sind hier noch keine Werkzeugausführungen protokolliert.</p>
                <div v-for="event in terminal" :key="event.id" class="terminal">
                  <div><time>{{ time(event.at) }}</time> · Exit {{ event.exitCode ?? 'unbekannt' }}</div>
                  <pre>{{ event.command }}<template v-if="event.output">{{ '\n' + event.output }}</template></pre>
                </div>
              </template>
              <template v-else>
                <p v-if="!frame" class="empty-note">{{ airmius ? 'Browserbilder werden für die vorgesehenen Airmius-Prüfungen im Auftrag abgelegt.' : 'Browserbilder erscheinen während eines Browserlaufs bei Benjamin.' }}</p>
                <template v-else>
                  <span class="field-title">Screenshot-Ansicht</span>
                  <a class="browser-frame" :href="fileUrl(frame.file)" target="_blank" rel="noopener"><img :src="fileUrl(frame.file)" :alt="frame.title"></a>
                  <p class="frame-caption">{{ frame.title }} · {{ time(frame.at) }}<br>{{ frame.url }}</p>
                  <ul class="trace-list">
                    <li v-for="event in traces" :key="event.id"><a :href="fileUrl(event.file)">Trace · {{ event.phase }}</a></li>
                  </ul>
                </template>
              </template>
            </div>
            <div class="command-footer"><i class="legend-dot" :class="state.provider.available ? 'green' : 'lavender'"></i>
              <span>{{ state.provider.message }}</span>
              <button class="icon-button refresh" :disabled="busyAction" aria-label="Codex-Status aktualisieren"
                @click="refreshProvider">↻</button>
            </div>
          </aside>
        </div>

        <section class="team" aria-labelledby="team-title">
          <div class="team-head"><h2 id="team-title">Mitarbeiter</h2><span>{{ members.length }} im Büro</span></div>
          <div class="team-list" :class="{ extended: airmius }">
            <button v-for="member in members" :key="member.id" class="team-member" :aria-pressed="selection === member.id" @click="select(member.id)">
              <span class="team-avatar" :style="{ '--agent': member.color }"><Avatar :person="member.id" :color="member.color" /></span>
              <span><strong>{{ member.name }}</strong><small>{{ member.role }}</small></span>
              <span class="member-status"><i class="legend-dot" :class="isActive(member.id) ? 'green' : 'lavender'"></i>{{ isActive(member.id) ? 'Arbeitet' : 'Inaktiv' }}</span>
            </button>
          </div>
        </section>
      </section>

      <section v-else-if="section === 'projects'" aria-labelledby="projects-title">
        <div class="page-head">
          <div class="heading-wrap"><div class="context">Arbeitsbereich / Projekte</div><h1 id="projects-title">Projekte</h1>
            <p>Lokale Testinstanzen und ihre Abnahmekriterien.</p></div>
          <button class="primary" @click="showDialog('project')">＋ Projekt verbinden</button>
        </div>
        <div class="project-grid">
          <article v-for="item in state.projects" :key="item.id" class="card project-card">
            <span class="command-icon" aria-hidden="true">◫</span>
            <h2>{{ item.name }}</h2>
            <p>{{ item.kind === 'fixture' ? 'Isoliertes, synthetisches Testprojekt' : item.kind === 'airmius' ? 'Lokales Repository · isolierte Testinstanz' : item.target }}</p>
            <p v-if="item.kind === 'airmius'">{{ item.target }}</p>
            <p class="field-title">Erwartetes Ergebnis</p><p>{{ item.expected }}</p>
            <button class="secondary" @click="chooseProject(item.id, 'office')">Im Büro öffnen ↗</button>
            <button v-if="item.kind === 'airmius'" class="secondary management-canva" @click="openCanva">Canva-Handbuch bearbeiten</button>
          </article>
        </div>
      </section>

      <section v-else-if="section === 'canva'" aria-labelledby="canva-title">
        <div class="page-head">
          <div class="heading-wrap"><h1 id="canva-title">Canva-Handbuch</h1>
            <p>Airmius-Bedienungsanleitung</p></div>
          <a class="secondary" :href="handbook" target="_blank" rel="noopener">Original in Canva öffnen ↗</a>
        </div>
        <article class="card run-detail">
          <p v-if="!canvaDesk" role="status">Canva-Verbindung wird geprüft …</p>
          <template v-else-if="!canvaDesk.configured">
            <h2>Canva-Verbindung einrichten</h2>
            <p>AI Office braucht die Client-ID und das Client-Secret einer eigenen Canva-App mit aktiviertem Canva MCP.</p>
          </template>
          <template v-else-if="!canvaDesk.connected">
            <button class="primary" :disabled="busyAction" @click="connectCanva">Canva-Konto verbinden ↗</button>
          </template>
          <template v-else>
            <p v-if="canvaDesk.saved" class="badge green" role="status">Im Canva-Handbuch gespeichert</p>
            <form v-if="!canvaDesk.hasDraft" class="form canva-form" @submit.prevent="openCanvaPage">
              <label for="canva-page">Seitennummer</label>
              <input id="canva-page" v-model="canvaForm.page" type="number" min="1" max="500" required>
              <button class="primary" :disabled="busyAction">Seite öffnen</button>
            </form>
            <form v-else-if="!canvaDesk.review" class="form canva-form" @submit.prevent="previewCanva">
              <h3>Seite {{ canvaDesk.page }}</h3>
              <label for="canva-field">Textfeld</label>
              <select id="canva-field" v-model="canvaForm.elementId"
                @change="canvaForm.text = canvaDesk.fields.find(field => field.id === canvaForm.elementId)?.text ?? ''">
                <option v-for="field in canvaDesk.fields" :key="field.id" :value="field.id">{{ field.text.slice(0, 100) }}</option>
              </select>
              <label for="canva-text">Neuer Text</label>
              <textarea id="canva-text" v-model="canvaForm.text" rows="7" maxlength="4000" required></textarea>
              <div class="management-actions">
                <button class="primary" :disabled="busyAction">Vorschau erstellen</button>
                <button type="button" class="secondary" :disabled="busyAction" @click="finalizeCanva(false)">Verwerfen</button>
              </div>
            </form>
            <section v-else class="canva-form">
              <h3>Seite {{ canvaDesk.review.page }} · Vorschau</h3>
              <div class="diff"><pre>{{ canvaDesk.review.before }}</pre><pre>{{ canvaDesk.review.after }}</pre></div>
              <a v-if="canvaDesk.review.thumbnail" class="secondary" :href="canvaDesk.review.thumbnail" target="_blank" rel="noopener noreferrer">Seitenbild ansehen ↗</a>
              <div class="management-actions canva-finalize">
                <button class="primary" :disabled="busyAction" @click="finalizeCanva(true)">In Canva speichern</button>
                <button class="secondary" :disabled="busyAction" @click="finalizeCanva(false)">Verwerfen</button>
              </div>
            </section>
          </template>
        </article>
      </section>

      <section v-else-if="section === 'team'" aria-labelledby="team-management-title">
        <div class="page-head">
          <div class="heading-wrap"><h1 id="team-management-title">Mitarbeiter</h1>
            <p>Verwalte das Team und seine Auftragsrollen.</p></div>
          <button class="primary" @click="showDialog('employee-new')">＋ Mitarbeiter hinzufügen</button>
        </div>
        <div class="management-list">
          <article v-for="member in state.people" :key="member.id" class="card management-row">
            <span class="team-avatar" :style="{ '--agent': member.color }"><Avatar :person="member.id" :color="member.color" /></span>
            <div class="management-name"><strong>{{ member.name }}</strong><p>{{ member.role }}</p></div>
            <div v-if="member.id !== 'ceo'" class="management-actions">
              <button class="secondary" :aria-label="`${member.name} umbenennen`" @click="showDialog('employee-rename', member)">Umbenennen</button>
              <button class="emergency" :aria-label="`${member.name} löschen`" @click="showDialog('employee-remove', member)">Löschen</button>
            </div>
          </article>
        </div>
        <details v-if="state.archivedPeople.length" class="card employee-archive">
          <summary>Entfernte Mitarbeiter ({{ state.archivedPeople.length }})</summary>
          <div v-for="member in state.archivedPeople" :key="member.id" class="management-row">
            <div class="management-name"><strong>{{ member.name }}</strong><p>{{ member.role }}</p></div>
            <button class="secondary" :aria-label="`${member.name} wiederherstellen`" :disabled="busyAction"
              @click="perform(() => api(`/api/team/${member.id}/restore`, {}))">Wiederherstellen</button>
          </div>
        </details>
      </section>

      <section v-else aria-labelledby="runs-title">
        <div class="page-head">
          <div class="heading-wrap"><div class="context">Arbeitsbereich / Aufträge &amp; Tests</div><h1 id="runs-title">Aufträge &amp; Tests</h1>
            <p>Freigaben, Testergebnisse und Berichte pro Projekt.</p></div>
          <div class="head-actions">
            <label class="select-project"><span>Projekt</span><select :value="projectId" aria-label="Aktives Projekt" @change="chooseProject($event.target.value)">
              <option v-for="item in state.projects" :key="item.id" :value="item.id">{{ item.name }}</option>
            </select></label>
            <button v-if="airmius" class="secondary" :disabled="state.stopped" @click="showDialog('order')">Einzelprüfung</button>
            <button v-if="airmius" class="secondary" :disabled="!developers.length" @click="showDialog('development')">Entwicklungsauftrag</button>
            <button class="primary" :disabled="state.stopped" @click="showDialog(airmius ? 'project-lead' : 'order')">＋ Neuer Auftrag</button>
          </div>
        </div>
        <div class="runs-grid">
          <aside class="card run-index" aria-label="Auftragsliste">
            <h2>Verlauf <span>{{ projectRuns.length }}</span></h2>
            <p v-if="!projectRuns.length" class="empty-note">Bisher gibt es für dieses Projekt keine Aufträge.</p>
            <button v-for="item in projectRuns" :key="item.id" :aria-pressed="runId === item.id" @click="runId = item.id">
              <strong>{{ item.brief }}</strong>
              <small v-if="runProfileTitle(item)">{{ runProfileTitle(item) }}</small>
              <small>{{ runStatus(item) }} · {{ date(item.createdAt) }}</small>
            </button>
          </aside>
          <article v-if="run" class="card run-detail">
            <span class="field-title">{{ run.mode === 'project-lead' ? 'Airmius · Projektauftrag' : run.mode === 'development' ? 'Airmius · Entwicklungsauftrag' : run.mode === 'workspace' ? 'Airmius · lokaler Arbeitsauftrag' : run.mode === 'assisted' ? 'Assistiert · Codex' : 'Manuell · Playwright' }}</span>
            <h2>{{ run.brief }}</h2>
            <p v-if="runProfileTitle(run)" class="disclosure"><strong>Prüfprofil</strong> · {{ runProfileTitle(run) }}</p>
            <p v-if="run.profile?.scope" class="disclosure">{{ run.profile.scope }}</p>
            <p v-if="run.profile?.limit" class="disclosure">{{ run.profile.limit }}</p>
            <p v-if="run.assigneeName" class="disclosure">{{ run.testerName ? 'Handbuchverantwortung' : 'Zugewiesen an' }} · {{ run.assigneeName }}</p>
            <p v-if="run.testerName" class="disclosure">Vorprüfung · {{ run.testerName }}</p>
            <p class="badge" :class="{ green: run.status === 'completed' }" role="status"><i></i>{{ runStatus(run) }}</p>
            <p v-if="run.status === 'fix-assignment' && run.mode === 'assisted'" class="disclosure">
              „Leo zuweisen und Ausschnitt senden“ übermittelt den HTML-Button und den Formularhandler des synthetischen Projekts Lumen Notes an Codex.
            </p>
            <div class="run-actions">
              <button v-if="taskAction" class="primary" :disabled="busyAction || state.stopped ||
                (taskAction[0] === 'send-development' && !state.provider.available) ||
                (taskAction[0] === 'replan-project' && !state.provider.available) ||
                (taskAction[0] === 'resume-project' && run.projectPhase === 'plan' && !state.provider.available) ||
                (taskAction[0] === 'apply-development' && (!patchPreview || run.development.validation.some(item => item.status === 'failed')))"
                @click="act(taskAction[0])">{{
                run.status === 'fix-assignment' && run.mode === 'assisted' ? 'Leo zuweisen und Ausschnitt senden' : taskAction[1]
              }}</button>
              <button v-if="run.mode === 'project-lead' && run.status === 'source-approval' && !run.applied" class="secondary"
                :disabled="busyAction || state.stopped || !state.provider.available"
                @click="act('replan-project')">Mit Codex neu planen</button>
              <button v-if="allowCancel" class="secondary" :disabled="busyAction" @click="act('cancel')">Auftrag abbrechen</button>
              <a class="secondary" :href="`/api/runs/${run.id}/report`">Bericht laden ↓</a>
              <a v-if="run.canvaUrl" class="secondary" :href="run.canvaUrl" target="_blank" rel="noopener">Handbuch in Canva öffnen ↗</a>
            </div>
            <p v-if="run.error" class="banner error" role="alert">{{ run.error }}</p>
            <section v-if="run.projectPlan" class="evidence">
              <h3>Projektplan</h3>
              <p>{{ run.projectPlan.summary }}</p>
              <form v-if="run.status === 'project-question'" class="form" @submit.prevent="act('answer-project')">
                <label for="project-answer">{{ run.projectPlan.question }}</label>
                <textarea id="project-answer" v-model="clarification" rows="3" minlength="3" maxlength="1000" required></textarea>
                <button class="primary" :disabled="busyAction || state.stopped || !state.provider.available">Antwort an Codex senden</button>
              </form>
              <form v-if="run.status === 'project-source-question'" class="form" @submit.prevent="act('resolve-project-sources')">
                <p>{{ run.sourceIssue.message }}</p>
                <label for="project-paths">Dateipfade für diesen Teilauftrag</label>
                <textarea id="project-paths" v-model="projectPaths" rows="4" minlength="5" maxlength="1250" required></textarea>
                <button class="primary" :disabled="busyAction || state.stopped">Dateiauswahl lokal prüfen</button>
              </form>
              <template v-if="run.projectPhase !== 'plan'">
                <h4 v-if="run.projectPlan.checks.length">Prüfaufträge</h4>
                <ul>
                  <li v-for="check in run.projectPlan.checks" :key="check.profile">
                    {{ state.jobs.find(job => job.id === check.profile)?.title }} · {{ check.purpose }}<span v-if="check.assignee"> · {{ check.assignee }}</span>
                  </li>
                </ul>
                <ul v-if="run.projectChecks.length" class="results">
                  <li v-for="step in run.projectChecks" :key="step.key">
                    <strong>{{ step.phase === 'baseline' ? 'Ausgangsprüfung' : 'Nachprüfung' }} · {{ step.title }}</strong>
                    <p>{{ step.worker }} · {{ projectStepStatus[step.status] }}</p>
                  </li>
                </ul>
                <h4 v-if="run.projectPlan.changes.length">Entwicklungsaufträge</h4>
                <ul v-if="run.projectPlan.changes.length" class="results">
                  <li v-for="(step, index) in run.projectPlan.changes" :key="index">
                    <strong>{{ step.brief }}</strong>
                    <p>{{ run.projectChanges.find(item => item.index === index)?.worker ?? (step.assignee || undefined) ??
                      state.teamRoles.find(role => role.roleId === step.role)?.role }} ·
                      {{ projectStepStatus[run.projectChanges.find(item => item.index === index)?.status] ??
                        labels[run.projectChanges.find(item => item.index === index)?.status] ?? 'Geplant' }}</p>
                  </li>
                </ul>
                <template v-if="run.projectPlan.open.length">
                  <h4>Offene Abnahmepunkte</h4>
                  <ul><li v-for="item in run.projectPlan.open" :key="item">{{ item }}</li></ul>
                </template>
              </template>
            </section>
            <section v-if="run.files?.length" class="evidence">
              <h3>Ausgewählter Quellumfang</h3>
              <p v-if="run.status === 'source-approval'">Codex erhält nach deiner Freigabe den Auftrag und die unten aufgeführten Quelldateien.</p>
              <p v-if="run.status === 'source-approval' && !state.provider.available" class="banner error">Die lokale Codex-Anmeldung fehlt.</p>
              <ul><li v-for="file in run.files" :key="file.path"><code>{{ file.path }}</code><span v-if="file.create"> · neue Datei</span></li></ul>
              <p v-if="run.applied"><strong>{{ run.mode === 'project-lead' ? 'Mindestens eine Änderung wurde lokal übernommen.' : 'Die Änderung wurde lokal übernommen.' }}</strong><span v-if="run.mode === 'development' && !run.verification"> Ein Funktionstest ist offen.</span></p>
              <p v-if="run.verification">Prüfprofil nach Übernahme · {{ state.jobs.find(job => job.id === run.verification)?.title }}</p>
            </section>
            <section v-if="run.development" class="evidence">
              <h3>Vorschlag und Syntaxprüfung</h3>
              <p>{{ run.development.summary }}</p>
              <ul><li v-for="item in run.development.validation" :key="item.path">
                {{ item.path }} · {{ item.status === 'passed' ? 'Bestanden' : item.status === 'failed' ? 'Fehlgeschlagen' : 'Offen' }} · {{ item.check }}
              </li></ul>
              <button v-if="!patchPreview" class="secondary" :disabled="busyAction" @click="showPatch">Diff ansehen</button>
              <a class="secondary" :href="`/api/runs/${run.id}/patch`">Diff laden ↓</a>
              <pre v-if="patchPreview" class="terminal diff-preview">{{ patchPreview }}</pre>
            </section>
            <section v-if="run.plan" class="evidence"><h3>Codex-Arbeitsplan</h3><p class="preline">{{ run.plan }}</p></section>
            <section v-if="run.bug" class="evidence">
              <h3>{{ run.bug.id }} · {{ run.bug.title }}</h3>
              <p class="badge"><i></i>{{ labels[run.bug.status] }}</p>
              <ol><li v-for="step in run.bug.steps" :key="step">{{ step }}</li></ol>
              <p><strong>Beobachtet</strong> {{ run.bug.observed }}</p>
            </section>
            <section v-if="run.proposal" class="evidence">
              <h3>Korrekturvorschlag · {{ run.proposal.source }}</h3><p>{{ run.proposal.reason }}</p>
              <div class="diff"><pre>− {{ run.proposal.before }}</pre><pre>＋ {{ run.proposal.after }}</pre></div>
            </section>
            <section class="evidence">
              <h3>Testergebnisse</h3>
              <p v-if="runProfileTitle(run)" class="disclosure">Die Testergebnisse beziehen sich auf das gewählte Prüfprofil.</p>
              <p v-if="!run.results.length" class="empty-note">Noch keine abgeschlossene Prüfung.</p>
              <ul v-else class="results">
                <li v-for="result in run.results" :key="result.phase">
                  <strong>{{ result.label ?? { baseline: 'Erstprüfung', confirmation: 'Reproduktion', retest: 'Wiederholungstest' }[result.phase] }}</strong>
                  <span :class="result.passed ? 'result-pass' : result.inconclusive ? '' : 'result-fail'">{{ result.passed ? 'Bestanden' : result.inconclusive ? 'Nicht eindeutig' : 'Fehlgeschlagen' }}</span>
                  <p>{{ result.observed }}</p>
                  <div class="file-links">
                    <a v-for="event in events.filter(item => item.phase === result.phase && item.type === 'trace')" :key="event.id" :href="fileUrl(event.file)">Trace ↓</a>
                    <a v-if="events.some(item => item.phase === result.phase && item.type === 'frame')"
                      :href="fileUrl(events.filter(item => item.phase === result.phase && item.type === 'frame').at(-1).file)" target="_blank" rel="noopener">Screenshot ↗</a>
                  </div>
                </li>
              </ul>
            </section>
          </article>
          <article v-else class="card run-detail"><h2>Auftragsdetails</h2><p class="empty-note">Nach dem Start erscheinen hier Freigaben und Nachweise.</p></article>
        </div>
      </section>
    </main>

    <dialog ref="dialog" class="dialog" aria-labelledby="dialog-title">
      <div class="dialog-title"><h2 id="dialog-title">{{ {
        order: airmius ? 'Einzelprüfung' : 'Neuer Auftrag', project: 'Projekt verbinden', stop: 'Not-Aus auslösen',
        development: 'Airmius-Entwicklungsauftrag', 'project-lead': 'Neuer Airmius-Projektauftrag',
        'employee-new': 'Mitarbeiter hinzufügen', 'employee-rename': 'Mitarbeiter umbenennen', 'employee-remove': 'Mitarbeiter löschen'
      }[activeDialog] }}</h2>
        <button class="icon-button" aria-label="Dialog schließen" @click="nativeDialog.close()">×</button></div>
      <div v-if="notice" class="banner error" role="alert">{{ notice }}</div>
      <form v-if="activeDialog === 'order'" class="form" @submit.prevent="createOrder">
        <p>{{ project?.name }} · {{ airmius ? 'Lokale Rollen- und Entwicklungsaufträge' : project?.kind === 'fixture' ? 'Notiz erstellen und Sichtbarkeit prüfen' : 'Sichtbare Überschrift prüfen' }}</p>
        <template v-if="airmius">
          <label for="job">Prüfprofil</label>
          <select id="job" v-model="planForm.job" @change="chooseJob">
            <option v-for="job in state.jobs" :key="job.id" :value="job.id">{{ job.title }}</option>
          </select>
          <p v-if="activeJob?.handbook" class="hint">
            {{ handbookTester ? `Vorprüfung durch ${handbookTester.name} · ${activeJob.roles}` : 'Für die Vorprüfung wird ein Mitarbeiter für Sponsor- und Vereins-Tests benötigt.' }}
          </p>
          <p v-else-if="activeJob" class="hint">{{ activeJob.roles }}</p>
          <p v-if="activeJob?.scope" class="hint">{{ activeJob.scope }}</p>
          <p v-if="activeJob?.limit" class="hint">{{ activeJob.limit }}</p>
          <label for="assignee">{{ activeJob?.handbook ? 'Handbuchverantwortung' : 'Mitarbeiter' }}</label>
          <select id="assignee" v-model="planForm.assignee" :disabled="!jobEmployees.length">
            <option :value="undefined">Automatisch zuweisen</option>
            <option v-for="member in jobEmployees" :key="member.id" :value="member.id">{{ member.name }}</option>
          </select>
          <p v-if="!jobEmployees.length" class="hint">Lege für diesen Auftrag einen Mitarbeiter mit der passenden Rolle an.</p>
        </template>
        <label for="brief">{{ airmius ? 'Auftragstext' : 'Auftrag' }}</label><textarea id="brief" v-model="planForm.brief" maxlength="1200" minlength="5" required rows="4" autofocus
          :aria-describedby="airmius ? 'brief-profile-help' : undefined"></textarea>
        <p v-if="airmius" id="brief-profile-help" class="hint">Der Auftragstext wird im Verlauf gespeichert. AI Office führt die festen Schritte des gewählten Prüfprofils aus.</p>
        <template v-if="!airmius">
          <label for="mode">Betriebsmodus</label>
          <select id="mode" v-model="planForm.mode">
            <option value="assisted" :disabled="!state.provider.available">Assistiert · Codex plant, du gibst frei</option>
            <option value="manual">Manuell · festgelegten Browserlauf starten</option>
          </select>
          <p v-if="planForm.mode === 'assisted'" class="hint">Codex erhält den Auftragstext und das Abnahmekriterium. Nutze synthetische Angaben.</p>
        </template>
        <div class="management-actions">
          <button class="primary" :disabled="busyAction || state.stopped ||
            (airmius && (!jobEmployees.length || (activeJob?.handbook && !handbookTester)))">Auftrag starten</button>
          <button v-if="airmius && managers.length" type="button" class="secondary" :disabled="busyAction || state.stopped"
            @click="showDialog('project-lead', planForm.brief)">Zum Projektauftrag wechseln</button>
        </div>
      </form>
      <form v-else-if="activeDialog === 'project'" class="form" @submit.prevent="createProject">
        <label for="project-name">Projektname</label><input id="project-name" v-model="projectForm.name" maxlength="70" minlength="2" required autofocus>
        <label for="target">Lokale Testadresse</label><input id="target" v-model="projectForm.target" type="url" required placeholder="http://127.0.0.1:43211/">
        <label for="expected">Erwartete sichtbare Überschrift</label><input id="expected" v-model="projectForm.expected" maxlength="150" required>
        <label class="checkbox"><input v-model="projectForm.authorized" type="checkbox" required> Ich bin berechtigt, diese lokale Testinstanz zu prüfen, und verwende synthetische Daten.</label>
        <button class="primary" :disabled="busyAction">Projekt verbinden</button>
      </form>
      <form v-else-if="activeDialog === 'employee-new' || activeDialog === 'employee-rename'" class="form" @submit.prevent="saveEmployee">
        <label for="employee-name">Name</label>
        <input id="employee-name" v-model="employeeForm.name" minlength="2" maxlength="50" required autofocus>
        <label for="employee-role">Rolle</label>
        <select id="employee-role" v-model="employeeForm.roleId" required>
          <option value="" disabled>Rolle auswählen</option>
          <option v-for="role in state.teamRoles" :key="role.roleId" :value="role.roleId">{{ role.role }}</option>
        </select>
        <button class="primary" :disabled="busyAction">Speichern</button>
      </form>
      <form v-else-if="activeDialog === 'employee-remove'" class="form" @submit.prevent="saveEmployee">
        <p>{{ employeeForm.name }} wird aus dem aktiven Team entfernt. Der Auftragsverlauf bleibt erhalten. Du kannst die Person später wiederherstellen.</p>
        <button class="emergency confirm-stop" :disabled="busyAction">Mitarbeiter löschen</button>
      </form>
      <form v-else-if="activeDialog === 'project-lead'" class="form" @submit.prevent="startProjectLead">
        <label for="project-goal">Auftragstext</label>
        <textarea id="project-goal" ref="projectGoal" v-model="managerForm.brief" rows="4" minlength="10" maxlength="1600" required autofocus
          placeholder="Beschreibe dein Ziel. Wenn du möchtest, nenne die Person für eine Aufgabe."></textarea>
        <label for="project-manager">Projektleitung</label>
        <select id="project-manager" v-model="managerForm.assignee">
          <option value="">Automatisch zuweisen</option>
          <option v-for="member in managers" :key="member.id" :value="member.id">{{ member.name }}</option>
        </select>
        <label class="checkbox">
          <input v-model="managerForm.authorized" type="checkbox" required>
          <span>Auftragstext, Prüfprofile und Rollen der im Text genannten Mitarbeiter zur Planung an Codex senden. Quelldateien und Änderungen erhalten eigene Freigaben.</span>
        </label>
        <p v-if="!managers.length" role="status">Lege unter Mitarbeiter eine Person mit der Rolle Projektmanager an.</p>
        <p role="status" aria-live="polite">{{ state.provider.message }}</p>
        <button v-if="!state.provider.available" type="button" class="secondary" :disabled="busyAction"
          @click="refreshProvider">Codex-Verbindung prüfen</button>
        <button class="primary" :disabled="busyAction || state.stopped || !managers.length || !state.provider.available || !managerForm.authorized">Projektauftrag starten</button>
      </form>
      <form v-else-if="activeDialog === 'development'" class="form" @submit.prevent="stageDevelopment">
        <label for="dev-brief">Gewünschte Änderung</label>
        <textarea id="dev-brief" v-model="developmentForm.brief" rows="3" minlength="5" maxlength="1200" required autofocus></textarea>
        <label for="dev-assignee">Entwickler</label>
        <select id="dev-assignee" v-model="developmentForm.assignee" required @change="sourceMatches = null">
          <option v-for="member in developers" :key="member.id" :value="member.id">{{ member.name }} · {{ member.role }}</option>
        </select>
        <label for="source-query">Dateien suchen</label>
        <div class="source-search">
          <input id="source-query" v-model="sourceQuery" maxlength="100" placeholder="z. B. Training oder Team">
          <button type="button" class="secondary" :disabled="busyAction || !sourceQuery.trim()" @click="findSources">Suchen</button>
        </div>
        <div v-if="sourceMatches" class="source-results">
          <p v-if="!sourceMatches.length" class="hint">Keine passende Datei für diese Rolle gefunden.</p>
          <button v-for="path in sourceMatches" :key="path" type="button" class="secondary" @click="chooseSource(path)">{{ path }}</button>
        </div>
        <label for="dev-files">Dateien relativ zum Projektordner</label>
        <textarea id="dev-files" v-model="developmentForm.files" rows="3" required placeholder="resources/js/Components/AuthenticationCard.vue"></textarea>
        <p class="hint">Ein Pfad pro Zeile. Für eine neue Datei schreibe „neu:“ vor den Pfad. Die Quellfreigabe folgt nach dem Anlegen.</p>
        <label for="dev-verification">Prüfung nach der lokalen Übernahme</label>
        <select id="dev-verification" v-model="developmentForm.verification">
          <option value="">Nur Syntaxprüfung im Entwurf</option>
          <option v-for="job in state.jobs.filter(item => item.id !== 'handbook')" :key="job.id" :value="job.id">{{ job.title }}</option>
        </select>
        <button class="primary" :disabled="busyAction">Entwurf anlegen</button>
      </form>
      <form v-else class="form" @submit.prevent="stop(true)">
        <p>AI Office bricht den laufenden Auftrag ab und sperrt neue Ausführungen. Offene Freigaben bleiben erhalten.</p>
        <button class="emergency confirm-stop" :disabled="busyAction">Jetzt stoppen</button>
      </form>
    </dialog>
  </template>
</template>
