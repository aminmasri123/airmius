<script setup>
import { useI18n } from 'vue-i18n'

defineProps({ page: Object, busy: Boolean, label: String })
defineEmits(['change'])
const { t } = useI18n()
</script>

<template>
    <nav v-if="page" :aria-label="label" class="my-2 flex min-w-0 flex-wrap items-center gap-2 text-sm text-secondary">
        <span aria-live="polite">{{ t('sponsors_admin.results', { count: page.total }) }}</span>
        <template v-if="page.last_page > 1">
            <button type="button" class="min-h-10 rounded-lg border border-border px-3 font-semibold disabled:opacity-50"
                :disabled="busy || page.current_page <= 1" @click="$emit('change', page.current_page - 1)">{{ t('files.back') }}</button>
            <span dir="ltr" aria-live="polite">{{ page.current_page }} / {{ page.last_page }}</span>
            <button type="button" class="min-h-10 rounded-lg border border-border px-3 font-semibold disabled:opacity-50"
                :disabled="busy || page.current_page >= page.last_page" @click="$emit('change', page.current_page + 1)">{{ t('files.next') }}</button>
        </template>
    </nav>
</template>
