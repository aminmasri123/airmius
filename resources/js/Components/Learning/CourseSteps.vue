<script setup>
defineProps({ labels: Array, current: Number, locked: Boolean })
defineEmits(['select'])
</script>

<template>
    <ol class="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <li v-for="(label, index) in labels" :key="index">
            <button type="button" class="flex min-h-12 w-full items-center gap-2 rounded-xl border px-3 py-2 text-start text-sm font-semibold"
                :aria-current="current === index ? 'step' : undefined"
                :class="current === index ? 'border-air-blue bg-air-blue/10 text-readable-accent' : 'border-border bg-card text-secondary enabled:hover:bg-muted'"
                :disabled="locked || current === index" @click="$emit('select', index)">
                <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full text-xs"
                    :class="current === index ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-muted'">{{ index + 1 }}</span>
                {{ label }}
            </button>
        </li>
    </ol>
</template>
