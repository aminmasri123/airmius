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
    <div v-if="task.can_update || task.can_delete || task.can_leave || checklistTotal" class="mt-3 space-y-2.5">
        <div v-if="checklistTotal" class="rounded-xl border border-border/80 bg-card/70 p-2.5 space-y-2">
            <div class="flex items-center justify-between gap-2 text-xs font-bold text-secondary">
                <span class="inline-flex items-center gap-1.5">
                    <i class="las la-tasks text-readable-accent" aria-hidden="true"></i>
                    {{ t('Checkliste') }} · {{ checklistDone }}/{{ checklistTotal }}
                </span>
                <span :class="checklistPercent === 100 ? 'text-readable-emerald' : 'text-secondary'">{{ checklistPercent }}%</span>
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
                    class="h-full rounded-full transition-all duration-300"
                    :class="checklistPercent === 100 ? 'bg-emerald-500' : 'bg-buttonPrimary'"
                    :style="{ width: checklistPercent + '%' }"
                />
            </div>
            <div class="space-y-1">
                <label v-for="(item, index) in task.checklist" :key="index"
                    class="flex min-h-10 cursor-pointer items-center gap-2.5 rounded-lg border border-transparent px-2 py-1.5 text-sm text-primary transition hover:border-border/80 hover:bg-inputBg/60">
                    <input type="checkbox" :checked="item.done" :disabled="saving || !(task.can_toggle_checklist || task.can_update)"
                        class="h-4 w-4 shrink-0 rounded border-border text-readable-accent" @click.prevent="$emit('toggle', index)" />
                    <span class="min-w-0 flex-1 break-words transition" :class="{ 'line-through opacity-60': item.done }">
                        {{ item.title }}
                    </span>
                    <span v-if="item.assigned_name" class="shrink-0 rounded-full bg-inputBg px-2 py-0.5 text-[11px] font-semibold text-secondary">
                        {{ item.assigned_name }}
                    </span>
                </label>
            </div>
        </div>
        <div v-if="task.can_update || task.can_delete || task.can_leave" class="flex flex-wrap items-center gap-1.5">
            <button v-if="task.can_update && Number(task.club_id) === activeClubId" type="button" :disabled="saving"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-bold text-primary transition hover:border-borderHover hover:bg-inputBg disabled:opacity-50" @click="$emit('edit')">
                <i class="las la-pen" aria-hidden="true"></i>
                {{ t('clubTaskEditor.edit') }}
            </button>
            <button v-if="task.can_leave" type="button" :disabled="saving"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-bold text-secondary transition hover:border-borderHover hover:text-primary disabled:opacity-50" @click="$emit('leave')">
                <i class="las la-sign-out-alt" aria-hidden="true"></i>
                {{ t('Verlassen') }}
            </button>
            <button v-if="task.can_delete" type="button" :disabled="saving"
                class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-red-500/25 bg-red-500/5 px-3 text-xs font-bold text-readable-red transition hover:border-red-500/50 hover:bg-red-500/10 disabled:opacity-50" @click="$emit('delete')">
                <i class="las la-trash-alt" aria-hidden="true"></i>
                {{ t('clubTaskEditor.delete') }}
            </button>
        </div>
    </div>
</template>
