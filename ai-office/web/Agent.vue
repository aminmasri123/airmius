<script setup>
import { ref } from 'vue'
const props = defineProps(['member', 'skill', 'api'])
const instructions = ref(props.member.instructions || '')
const message = ref('')
async function save(clear) {
  try {
    await props.api('/api/agent', { id: props.member.id, instructions: instructions.value, clear })
    message.value = clear ? 'Gedächtnis geleert.' : 'Gespeichert.'
  } catch (error) { message.value = error.message }
}
</script>
<template>
  <details>
    <summary>Skills und Gedächtnis</summary>
    <p>{{ skill }}</p>
    <label>Persönliche Arbeitsanweisungen
      <textarea v-model="instructions" maxlength="1200" rows="4" @input="message = ''"></textarea>
    </label>
    <button class="secondary" @click="save(false)">Anweisungen speichern</button>
    <p>Bis zu 80 Merksätze. Die zwölf passendsten begleiten den nächsten Auftrag. Ein Rollenwechsel löscht Anweisungen und Merksätze.</p>
    <details v-if="member.history?.length">
      <summary>Prüferfahrung ({{ member.history.length }})</summary>
      <p v-for="item in member.history" :key="item.profile">
        <strong>{{ item.profile }}</strong> · {{ item.count }} Prüfungen, {{ item.failures }} Fehlschläge ·
        {{ item.status === 'passed' ? 'bestanden' : item.status === 'failed' ? 'fehlgeschlagen' : 'unklar' }}
        {{ item.open ? ' · Fehler offen' : '' }}
        <a :href="'/api/runs/' + item.runId + '/report'" target="_blank" rel="noopener">Nachweis vom {{ new Date(item.at).toLocaleDateString('de-DE') }}</a>
      </p>
    </details>
    <ul><li v-for="note in member.memory" :key="note">{{ note }}</li></ul>
    <button v-if="member.memory?.length || member.history?.length" class="secondary" @click="save(true)">Gedächtnis leeren</button>
    <span role="status">{{ message }}</span>
  </details>
</template>
<style scoped>
details { margin-block: .6rem; overflow-wrap: anywhere; }
summary { cursor: pointer; }
textarea { display:block; width:100%; box-sizing:border-box; margin-block:.5rem; }
</style>
