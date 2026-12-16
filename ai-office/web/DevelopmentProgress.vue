<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps(['state', 'api']);
defineEmits(['open','settings']);
const data = ref(), period = ref(1), error = ref(''), selection = ref(''), diff = ref(''), message = ref(''), busy = ref(false);
const report = ref(false);
const periods = [[1,'Heute'], [7,'7 Tage'], [30,'30 Tage'], [0,'Gesamt']];
const kinds = { fix:'Fehlerbehebung', improvement:'Verbesserung', feature:'Neue Funktion', newFile:'Neue Datei', change:'Änderung' };
const day = new Intl.DateTimeFormat('sv-SE', { timeZone:'Europe/Paris' });
const date = value => new Date(value).toLocaleString('de-DE', { timeZone:'Europe/Paris', dateStyle:'short', timeStyle:'short' });
let timer, version = 0;
async function load() {
  const request = ++version;
  try {
    const next = await props.api('/api/progress');
    if (version === request) { data.value = next; error.value = ''; }
  } catch (e) { error.value = e.message; }
}
onMounted(() => { load(); timer = setInterval(load, 15000); });
onBeforeUnmount(() => clearInterval(timer));
const runs = computed(() => props.state.runs.filter(r => r.projectId === 'airmius'));
const start = computed(() => {
  if (!period.value) return '';
  const d = new Date(day.format(new Date(data.value.now)));
  d.setUTCDate(d.getUTCDate() - period.value + 1);
  return d.toISOString().slice(0,10);
});
const within = at => at && day.format(new Date(at)) >= start.value;
const unchanged = computed(() => runs.value.filter(r => r.noChange && within(r.updatedAt)));
const history = computed(() => data.value.changes.filter(c => within(c.at)));
const kept = computed(() => history.value.filter(c => !c.undone));
const stats = computed(() => {
  const list = kept.value;
  const verified = list.filter(c => c.passed);
  const count = kind => verified.filter(c => c.kind === kind).length;
  const total = key => list.some(c => c[key] == null) ? '–' : list.reduce((n,c) => n + c[key],0);
  const tests = Object.entries(data.value.days).filter(([d]) => d >= start.value).map(([,row]) => row);
  return [
    ['Übernahmen', list.length], ['Behobene Fehler', count('fix')], ['Verbesserungen', count('improvement')],
    ['Neue Funktionen', count('feature')], ['Geänderte Dateien', new Set(list.flatMap(c => c.paths)).size],
    ['Codezeilen', '+' + total('added') + ' / −' + total('removed')],
    ['Testereignisse', tests.reduce((n,t) => n+t.tests,0)],
    ['Fehlerbefunde', runs.value.filter(r => r.finding?.kind === 'defect' && within(r.createdAt)).length],
    ['Nachtests bestanden', new Set(verified.map(c => c.runId)).size],
    ['Ohne Änderung', unchanged.value.length]
  ];
});
const staff = computed(() => props.state.people.filter(p => props.state.developmentRoles.includes(p.roleId)).map(p => {
  const job = runs.value.find(r => ['planning','testing','executing','development-proposing','development-applying','retesting'].includes(r.status)
    && [r.agent, r.developerId, r.assignee].includes(p.id));
  const status = { 'development-proposing':'Erstellt Vorschlag', 'development-applying':'Übernimmt Code', testing:'Prüfung', retesting:'Nachtest' };
  return { ...p, count: kept.value.filter(c => c.developer === p.id).length,
    status: job ? status[job.status] ?? 'In Arbeit' : 'Kein aktiver Auftrag' };
}));
const key = c => c.runId + c.hash;
const current = computed(() => history.value.find(c => key(c) === selection.value));
const owner = c => c.name ?? props.state.people.find(p => p.id === c.developer)?.name ?? c.developer;
const apiRun = c => '/api/runs/' + c.runId;
async function show(c, mode) {
  selection.value = key(c);
  report.value = mode === 'report';
  message.value = diff.value = '';
  busy.value = true;
  try {
    if (mode === 'diff') diff.value = (await props.api(apiRun(c) + '/progress-diff', { hash:c.hash })).diff;
    if (mode === 'result') {
      const qa = await props.api('/api/qa-ready');
      if (qa.origin) window.open(new URL(c.target, qa.origin).href, '_blank', 'noopener,noreferrer');
      else message.value = 'Lokale QA-Webseite derzeit nicht erreichbar. Verfügbare Bilder stehen unten.';
    }
    if (mode === 'undo' && confirm('Diese lokale Änderung zurücknehmen?\n' + c.paths.join('\n'))) {
      await props.api(apiRun(c) + '/undo-change', { hash:c.hash });
      await load();
      message.value = 'Zurückgenommen. Der Nachtest gilt für den früheren Stand.';
    }
  } catch (e) { message.value = e.message; }
  finally { busy.value = false; }
}
</script>

<template>
  <section class="progress-view" aria-labelledby="progress-title">
    <div class="page-head">
      <div><div class="context">Airmius · Lokaler Arbeitsbereich</div><h1 id="progress-title">Entwicklungsfortschritt</h1></div>
      <div class="actions"><button v-for="[n,label] in periods" :key="n" :aria-pressed="period===n"
        :class="period===n ? 'primary':'secondary'" @click="period=n">{{ label }}</button></div>
    </div>
    <p v-if="error" role="alert">{{ error }}</p>
    <p v-else-if="!data">Änderungen werden geprüft …</p>
    <template v-if="data">
      <article class="card monitor" :class="{warning:data.watch.stalled || state.stopped}">
        <div><h2>{{ data.watch.manager ?? 'Projektleitung' }} · {{ state.stopped ? 'Not-Aus aktiv' : data.watch.stalled ? 'Zwei Stunden Tests ohne Übernahme' : 'Entwicklungsüberwachung' }}</h2>
          <p v-if="data.watch.checkedAt">Geprüft am {{ date(data.watch.checkedAt) }} · {{ data.watch.since ? 'Tests seit ' + date(data.watch.since) : 'Keine laufende Testserie' }}</p>
          <p v-if="data.watch.reason">{{ data.watch.reason }}</p>
          <p v-if="data.watch.stalled && data.watch.last">{{ data.watch.last }}</p>
        </div>
        <button class="secondary" @click="$emit('settings')">Automatik prüfen</button>
      </article>
      <div class="metrics">
        <div v-for="[label,n] in stats" :key="label" class="card"><span>{{ label }}</span><strong>{{ n }}</strong></div>
      </div>
      <p>Nur lokale Office-Übernahmen zählen. Fehlerbehebungen, Verbesserungen und neue Funktionen benötigen einen bestandenen Nachtest. Rücknahmen bleiben im Verlauf.</p>
      <h2>Entwicklungsteam</h2>
      <div class="staff"><div v-for="p in staff" :key="p.id" class="card">
        <strong>{{ p.name }} · {{ p.count }}</strong><p>{{ p.role }} · {{ p.status }}</p>
      </div></div>
      <details v-if="unchanged.length" class="card">
        <summary>Prüfungen ohne Codeänderung · {{ unchanged.length }}</summary>
        <div v-for="r in unchanged" :key="r.id" class="actions">
          <button class="secondary" @click="$emit('open',r)">{{ date(r.updatedAt) }} · {{ r.assigneeName }}</button>
          <div>{{ r.brief }}<p>{{ r.reviewReason || (r.finding?.kind === 'defect' ? 'Fehler bei der Prüfung nicht reproduzierbar' : 'Keine Übernahme') }}</p></div>
        </div>
      </details>
      <h2>Änderungsverlauf · {{ history.length }}</h2>
      <article v-if="!history.length" class="card">Keine lokalen Codeübernahmen im gewählten Zeitraum.</article>
      <article v-for="c in history" :key="key(c)" class="card">
        <p>{{ date(c.at) }} {{ c.estimated ? '(geschätzt)' : '' }} · {{ owner(c) }} · {{ kinds[c.kind] }}</p>
        <h3>{{ c.summary || c.brief }}</h3>
        <strong :class="{ok:c.passed && !c.undone}">{{ c.undone ? 'Zurückgenommen · ' + date(c.undone) : c.passed ? 'Nachtest bestanden' : c.status==='failed' ? 'Prüfung fehlgeschlagen' : 'Nachtest nicht bestätigt' }}</strong>
        <p v-if="c.brief !== c.summary">{{ c.brief }}</p>
        <p>{{ c.paths.join(' · ') }} · {{ c.added == null ? 'Diff nicht verfügbar' : '+' + c.added + ' / −' + c.removed }}</p>
        <div class="actions">
          <button v-for="[mode,title] in [['images','Vorher / Nachher'],['diff','Änderung ansehen'],['result','Ergebnis öffnen'],['report','Testbericht']]"
            :key="mode" class="secondary" :disabled="busy" @click="show(c,mode)">{{ title }}</button>
          <button v-if="c.canUndo" class="secondary undo" :disabled="busy || state.stopped" @click="show(c,'undo')">Rückgängig machen</button>
        </div>
        <div v-if="current===c" class="detail">
          <p role="status">{{ message }}</p>
          <pre v-if="diff">{{ diff }}</pre>
          <div v-else-if="report">
            <p>{{ c.brief }} · Prüfung durch {{ c.tester || 'unbekannt' }}</p>
            <div class="actions"><button class="secondary" @click="$emit('open',{id:c.runId,projectId:'airmius'})">Prüflauf ansehen</button>
            <a :href="apiRun(c)+'/report'">Bericht herunterladen</a></div>
          </div>
          <template v-else-if="!busy">
            <p v-if="!c.paired">Kein identisches Bildpaar belegt. Verfügbare Aufnahmen zeigen den Prüflauf.</p>
            <div class="pictures"><div v-for="[label,url] in [['Vorher',c.before],['Nachher',c.after]]" :key="label">
              <strong>{{ label }}</strong><a v-if="url" :href="url" target="_blank" rel="noopener"><img :src="url" :alt="label"></a>
              <p v-else>Keine Aufnahme gespeichert</p>
            </div></div>
          </template>
        </div>
      </article>
    </template>
  </section>
</template>

<style scoped>
.progress-view { display:grid; grid-template-columns:minmax(0,1fr); gap:16px; overflow-wrap:anywhere }
.page-head { margin:0; flex-wrap:wrap }
.card { padding:18px }
.monitor,.actions { display:flex; align-items:center; flex-wrap:wrap; gap:10px }
.monitor { justify-content:space-between; border-inline-start:5px solid var(--purple) }
.warning { border-inline-start-color:var(--red) }
.actions { margin-block:10px 0 }
.metrics,.staff,.pictures { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,210px),1fr)); gap:12px }
.metrics { grid-template-columns:repeat(5,minmax(0,1fr)) }
.metrics strong { display:block; font-size:clamp(19px,2vw,29px); color:var(--purple-dark); font-variant-numeric:tabular-nums }
span,p { color:var(--muted); font-size:14px }
summary { cursor:pointer; font-weight:600 }
.ok { color:var(--green) }
.undo { color:var(--red) }
img { display:block; width:100%; height:auto }
.detail { margin-top:14px; border-top:1px solid var(--border); padding-top:12px }
pre { white-space:pre-wrap; overflow:auto; max-height:450px; padding:14px; background:var(--page) }
@media(max-width:850px){.metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.card{padding:12px}h1{font-size:23px}}
</style>
