<script setup>
import { useI18n } from 'vue-i18n'
import SavedViewRename from './SavedViewRename.vue'

defineProps({
    views: { type: Array, default: () => [] },
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
})

const emit = defineEmits(['apply', 'save', 'remove', 'renamed'])
const { t } = useI18n()
</script>

<template>
    <div class="mt-3 rounded-xl border border-border bg-bg/60 p-3">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-bold text-secondary">{{ t('search.saved_views') }}</span>
            <span v-if="loading" class="text-xs text-secondary">{{ t('search.loading') }}</span>
            <div v-for="view in views" :key="view.id" class="inline-flex max-w-full flex-wrap items-center gap-1 rounded-lg border border-border bg-card p-1">
                <button type="button" class="inline-flex min-h-9 min-w-0 items-center gap-1 px-2 text-xs font-semibold text-primary hover:underline" @click="emit('apply', view)">
                    <i class="las la-star text-readable-amber" aria-hidden="true"></i>
                    <span class="min-w-0 [overflow-wrap:anywhere]">{{ view.name }}</span>
                </button>
                <SavedViewRename :view="view" :disabled="loading" @renamed="emit('renamed', $event)" />
            </div>
            <button type="button" class="rounded-lg border border-dashed border-air-blue px-2 py-1 text-xs font-bold text-readable-accent" @click="emit('save')">
                <i class="las la-bookmark" aria-hidden="true"></i> {{ t('search.save_view') }}
            </button>
        </div>
        <div v-if="views.length" class="mt-2 flex flex-wrap gap-2">
            <button
                v-for="view in views"
                :key="`remove-${view.id}`"
                type="button"
                class="max-w-full text-xs font-semibold text-secondary [overflow-wrap:anywhere] hover:text-readable-red"
                @click="emit('remove', view)"
            >
                × {{ t('search.delete_saved_view', { name: view.name }) }}
            </button>
        </div>
        <p v-if="error" class="mt-2 text-xs font-semibold text-readable-red" role="alert">{{ error }}</p>
    </div>
</template>
