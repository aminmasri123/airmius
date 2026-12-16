<script setup>
import { ref, watch } from 'vue';

const props = defineProps({ runId: String, check: Object, running: Boolean,
  refreshMs: { type: Number, default: 550 }, delayMs: { type: Number, default: 0 }, compact: Boolean });
const live = ref('');

watch(() => [props.runId, props.check.id, props.running], ([runId, id, running], previous, onCleanup) => {
  live.value = '';
  if (!running) return;
  const controller = new AbortController();
  let timer;
  let image = '';
  async function refresh() {
    try {
      const response = await fetch(`/api/runs/${runId}/live/${id}`, { signal: controller.signal });
      if (response.status === 200) {
        const content = await response.blob();
        if (controller.signal.aborted) return;
        if (image) URL.revokeObjectURL(image);
        image = URL.createObjectURL(content);
        live.value = image;
      }
    } catch { /* The next refresh can recover a disconnected local viewer. */ }
    if (!controller.signal.aborted) timer = setTimeout(refresh, props.refreshMs);
  }
  timer = setTimeout(refresh, props.delayMs);
  onCleanup(() => {
    controller.abort();
    clearTimeout(timer);
    if (image) URL.revokeObjectURL(image);
  });
}, { immediate: true });
</script>

<template>
  <div class="team-browser-image">
    <img v-if="live || check.file" :src="live || `/api/runs/${runId}/artifacts/${check.file}`" :alt="'Browser von ' + check.name">
    <p v-else class="empty-note" :role="compact ? undefined : 'status'">{{ running ? 'Warte auf das erste Browserbild.' : 'Für diesen Arbeitsplatz liegt noch kein Browserbild vor.' }}</p>
  </div>
</template>
