<script setup>
import { useI18n } from 'vue-i18n'

const { t, n } = useI18n({ useScope: 'global' })
defineProps({
    meta: { type: Object, default: null },
    label: { type: String, required: true },
})
defineEmits(['change'])
</script>

<template>
    <nav v-if="meta?.last_page > 1" :aria-label="label" class="flex flex-wrap items-center justify-between gap-2 text-sm text-primary">
        <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-40"
            :disabled="meta.current_page <= 1" @click="$emit('change', meta.current_page - 1)">
            {{ t('files.back') }}
        </button>
        <span aria-live="polite">
            <bdi dir="ltr">{{ n(meta.current_page) }} / {{ n(meta.last_page) }}</bdi> · {{ n(meta.total) }}
        </span>
        <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-40"
            :disabled="meta.current_page >= meta.last_page" @click="$emit('change', meta.current_page + 1)">
            {{ t('files.next') }}
        </button>
    </nav>
</template>
