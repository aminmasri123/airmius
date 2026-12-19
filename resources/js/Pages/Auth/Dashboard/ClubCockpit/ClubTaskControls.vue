<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    task: { type: Object, required: true },
    activeClubId: { type: Number, required: true },
    saving: Boolean,
})
defineEmits(['edit', 'delete', 'toggle', 'leave'])
const { t } = useI18n()

const checklistTotal = computed(() => props.task.checklist?.length || 0)
const checklistDone = computed(() => (props.task.checklist || []).filter(item => item.done).length)
const checklistPercent = computed(() => (checklistTotal.value ? Math.round((checklistDone.value / checklistTotal.value) * 100) : 0))
</script>

<template>
    <div v-if="task.can_update || task.can_delete || task.can_leave || checklistTotal" class="mt-3 space-y-2">
        <div v-if="checklistTotal" class="space-y-1.5">
            <div class="flex items-center justify-between gap-2 text-xs font-semibold text-secondary">
                <span>{{ t('Checkliste') }} · {{ checklistDone }}/{{ checklistTotal }}</span>
                <span>{{ checklistPercent }}%</span>
            </div>
            <div
                role="progressbar"
                :aria-valuenow="checklistDone"
                :aria-valuemin="0"
                :aria-valuemax="checklistTotal"
                :aria-label="t('Checkliste')"
                class="h-1.5 w-full overflow-hidden rounded-full bg-border/60"
            >
                <div
                    class="h-full rounded-full bg-buttonPrimary transition-all duration-200"
                    :style="{ width: checklistPercent + '%' }"
                />
            </div>
            <label v-for="(item, index) in task.checklist" :key="index"
                class="flex min-h-11 items-center gap-2 rounded-lg border border-border px-2.5 py-1.5 text-sm text-primary">
                <input type="checkbox" :checked="item.done" :disabled="saving || !(task.can_toggle_checklist || task.can_update)"
                    class="h-5 w-5 shrink-0 rounded border-border text-readable-accent" @click.prevent="$emit('toggle', index)" />
                <i v-if="item.done" class="las la-check text-readable-emerald" aria-hidden="true"></i>
                <span class="min-w-0 break-words" :class="{ 'line-through opacity-70': item.done }">
                    {{ item.title }} <span v-if="item.assigned_name">· {{ item.assigned_name }}</span>
                </span>
            </label>
        </div>
        <div v-if="task.can_update || task.can_delete || task.can_leave" class="flex flex-wrap gap-2">
            <button v-if="task.can_update && Number(task.club_id) === activeClubId" type="button" :disabled="saving"
                class="min-h-11 rounded-lg border border-border px-3 text-sm font-bold text-primary" @click="$emit('edit')">
                {{ t('clubTaskEditor.edit') }}
            </button>
            <button v-if="task.can_leave" type="button" :disabled="saving"
                class="min-h-11 rounded-lg border border-border px-3 text-sm font-bold text-secondary hover:text-primary" @click="$emit('leave')">
                {{ t('Verlassen') }}
            </button>
            <button v-if="task.can_delete" type="button" :disabled="saving"
                class="min-h-11 rounded-lg border border-border px-3 text-sm font-bold text-readable-red" @click="$emit('delete')">
                {{ t('clubTaskEditor.delete') }}
            </button>
        </div>
    </div>
</template>
