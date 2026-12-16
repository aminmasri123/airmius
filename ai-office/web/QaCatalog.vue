<script setup>
import { computed, ref, watch } from 'vue';

const props = defineProps({ cases: Array, jobs: Array, runs: Array, stopped: Boolean });
const emit = defineEmits(['start', 'review']);
const query = ref('');
const status = ref('');
const chapter = ref('');
const page = ref(1);
const pageSize = 15;
const chapters = computed(() => new Map(props.cases?.map(item => [item.chapter, item.area])));
const statuses = computed(() => [...new Set(props.cases?.map(item => item.status))].sort());
const filtered = computed(() => {
  const search = query.value.trim().toLocaleLowerCase('de');
  return (props.cases ?? []).filter(item => (!status.value || item.status === status.value) &&
    (!chapter.value || item.chapter === chapter.value) &&
    `${item.id} ${item.area} ${item.title} ${item.assigned}`.toLocaleLowerCase('de').includes(search));
});
const pageCount = computed(() => Math.ceil(filtered.value.length / pageSize));
const visible = computed(() => filtered.value.slice((page.value - 1) * pageSize, page.value * pageSize));
const jobsById = computed(() => new Map(props.jobs.map(job => [job.id, job])));
const latest = computed(() => new Map(props.runs.slice().reverse().flatMap(run => {
  if (run.mode === 'workspace') return [[run.job, run]];
  return (run.projectChecks ?? []).map(check => [check.profile, run]);
})));
watch([query, status, chapter], () => { page.value = 1; });
</script>

<template>
  <div class="page-head">
    <div class="heading-wrap">
      <h1 id="qa-title">Airmius-Prüfkatalog</h1>
      <p v-if="cases">{{ cases.length }} Fälle aus der Webprüfmatrix</p>
    </div>
  </div>
  <template v-if="cases">
    <div class="card qa-filters">
      <label>Prüffall suchen <input v-model="query" type="search" placeholder="Fall-ID, Thema oder Person"></label>
      <label>Bereich <select v-model="chapter">
        <option value="">Alle Bereiche</option>
        <option v-for="[id, area] in chapters" :key="id" :value="id">{{ id }} · {{ area }}</option>
      </select></label>
      <label>Stand der Webabnahme <select v-model="status">
        <option value="">Alle Status</option>
        <option v-for="item in statuses" :key="item">{{ item }}</option>
      </select></label>
    </div>
    <p class="hint" role="status">{{ filtered.length }} Treffer</p>
    <div class="qa-cases">
      <details v-for="item in visible" :key="item.id" class="card qa-case">
        <summary><strong>{{ item.id }} · {{ item.title }}</strong> <span>{{ item.status }}</span></summary>
        <div class="qa-case-detail">
          <p>{{ item.area }} · PDF-Seite {{ item.page }} · {{ item.assigned }}</p>
          <dl>
            <dt>Prüfschritte</dt><dd>{{ item.steps }}</dd>
            <dt>Erwartung</dt><dd>{{ item.expected }}</dd>
            <template v-if="item.evidence"><dt>Nachweis der bisherigen Webabnahme</dt><dd>{{ item.evidence }}</dd></template>
          </dl>
          <p v-if="!item.profiles.length" class="hint">Für diesen Fall ist noch kein ausführbares Office-Profil verknüpft.</p>
          <div v-for="id in item.profiles" :key="id" class="run-actions">
            <button type="button" class="secondary" :disabled="stopped" @click="emit('start', id)">{{ jobsById.get(id)?.title }}</button>
            <button v-if="latest.has(id)" type="button" class="secondary" @click="emit('review', latest.get(id))">Letzten Lauf ansehen</button>
          </div>
        </div>
      </details>
    </div>
    <nav v-if="pageCount > 1" class="run-actions qa-pages" aria-label="Prüfkatalogseiten">
      <button type="button" class="secondary" :disabled="page === 1" @click="page--">Zurück</button>
      <span>Seite {{ page }} von {{ pageCount }}</span>
      <button type="button" class="secondary" :disabled="page === pageCount" @click="page++">Weiter</button>
    </nav>
  </template>
</template>
