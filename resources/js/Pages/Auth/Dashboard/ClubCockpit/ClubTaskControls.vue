<script setup>
import { useI18n } from 'vue-i18n'

defineProps({
    task: { type: Object, required: true },
    activeClubId: { type: Number, required: true },
    saving: Boolean,
})
defineEmits(['edit', 'delete', 'toggle'])
const { t } = useI18n()
</script>

<template>
    <div v-if="task.can_update || task.can_delete || task.checklist?.length" class="mt-3 space-y-2">
        <div v-if="task.checklist?.length">
            <p class="mb-1 text-xs font-semibold text-secondary">
                {{ t('Checkliste') }} · {{ task.checklist.filter(item => item.done).length }}/{{ task.checklist.length }}
            </p>
            <label v-for="(item, index) in task.checklist" :key="index"
                class="flex min-h-10 items-center gap-2 rounded-lg border border-border px-2 py-1 text-sm text-primary">
                <input type="checkbox" :checked="item.done" :disabled="saving || !task.can_update"
                    class="h-5 w-5 shrink-0 rounded border-border text-readable-accent" @click.prevent="$emit('toggle', index)" />
                <i v-if="item.done" class="las la-check text-readable-emerald" aria-hidden="true"></i>
                <span class="min-w-0 break-words" :class="{ 'line-through': item.done }">
                    {{ item.title }} <span v-if="item.assigned_name">· {{ item.assigned_name }}</span>
                </span>
            </label>
        </div>
        <div v-if="task.can_update || task.can_delete" class="flex flex-wrap gap-2">
            <button v-if="task.can_update && Number(task.club_id) === activeClubId" type="button" :disabled="saving"
                class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-primary" @click="$emit('edit')">
                {{ t('clubTaskEditor.edit') }}
            </button>
            <button v-if="task.can_delete" type="button" :disabled="saving"
                class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-readable-red" @click="$emit('delete')">
                {{ t('clubTaskEditor.delete') }}
            </button>
        </div>
    </div>
</template>
