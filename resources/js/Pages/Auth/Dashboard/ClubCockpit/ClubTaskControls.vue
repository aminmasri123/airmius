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

function isChecklistItemOverdue(item) {
    if (!item?.due_at || item.done) return false
    const due = new Date(`${item.due_at}T23:59:59`)
    return !Number.isNaN(due.getTime()) && due.getTime() < Date.now()
}

function formatChecklistDue(dateStr) {
    if (!dateStr) return ''
    const parts = String(dateStr).split('-')
    if (parts.length === 3) return `${parts[2]}.${parts[1]}.${parts[0]}`
    return dateStr
}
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
                <div v-for="(item, index) in task.checklist" :key="index"
                    class="rounded-lg border border-transparent px-2 py-1.5 text-sm text-primary transition hover:border-border/80 hover:bg-inputBg/60">
                    <label class="flex min-h-7 cursor-pointer items-start gap-2.5">
                        <input type="checkbox" :checked="item.done" :disabled="saving || !(task.can_toggle_checklist || task.can_update)"
                            class="mt-0.5 h-4 w-4 shrink-0 rounded border-border text-readable-accent" @click.prevent="$emit('toggle', index)" />
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="min-w-0 break-words transition" :class="{ 'line-through opacity-60': item.done }">
                                    {{ item.title }}
                                </span>
                                <span v-if="item.assigned_name" class="shrink-0 rounded-full bg-inputBg px-2 py-0.5 text-[11px] font-semibold text-secondary">
                                    {{ item.assigned_name }}
                                </span>
                                <span v-if="item.due_at"
                                    class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                    :class="isChecklistItemOverdue(item) ? 'bg-red-500/15 text-readable-red' : 'bg-inputBg text-secondary'">
                                    <i class="las la-calendar" aria-hidden="true"></i>
                                    {{ formatChecklistDue(item.due_at) }}
                                </span>
                            </div>
                            <p v-if="item.description" class="mt-0.5 break-words text-xs text-secondary" :class="{ 'opacity-60': item.done }">
                                {{ item.description }}
                            </p>
                            <div v-if="item.attachment_url" class="mt-1">
                                <a :href="item.attachment_url" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-card px-2 py-0.5 text-[11px] font-semibold text-readable-accent transition hover:border-borderHover"
                                    @click.stop>
                                    <i class="las la-paperclip shrink-0" aria-hidden="true"></i>
                                    <span class="truncate">{{ item.attachment_name || item.attachment_url }}</span>
                                </a>
                            </div>
                        </div>
                    </label>
                </div>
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
