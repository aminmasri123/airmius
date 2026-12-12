<script setup>
import { onMounted, useTemplateRef, watch } from 'vue';
import { drawAvatar } from './pixel-office.js';
const props = defineProps({ person: { type: String, required: true }, color: String, full: Boolean });
const canvas = useTemplateRef('avatar');
const draw = () => drawAvatar(canvas.value, props.person, props.full, props.color);
onMounted(draw);
watch(() => [props.person, props.color], draw);
</script>

<template>
  <canvas ref="avatar" width="18" :height="full ? 24 : 20" aria-hidden="true" class="pixel-avatar"></canvas>
</template>
