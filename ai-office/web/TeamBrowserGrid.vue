<script setup>
import LiveBrowser from './LiveBrowser.vue';

defineProps({ run: Object, active: Boolean, statusFor: Function, browserUrl: Function });
</script>

<template>
  <section class="team-browser-grid" aria-label="Alle Team-Browser">
    <a v-for="(check, index) in run.teamChecks" :key="check.id" class="card team-browser-tile"
      :href="browserUrl(run.id, check.id)" target="_blank" rel="noopener" :aria-label="`Browser von ${check.name} in eigenem Tab öffnen`">
      <div class="team-browser-tile-heading">
        <strong>{{ check.name }}</strong>
        <span>{{ statusFor(run, check) }}</span>
      </div>
      <LiveBrowser :run-id="run.id" :check="check" :running="active && check.status === 'running'"
        :refresh-ms="1400" :delay-ms="index * 100" compact />
      <small>{{ check.title }}</small>
    </a>
  </section>
</template>
