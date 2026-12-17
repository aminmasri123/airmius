<script setup>
import { useI18n } from 'vue-i18n'

defineProps({
    canSubmit: { type: Boolean, default: false },
    form: { type: Object, required: true },
    personalPlanOnly: { type: Boolean, default: false },
    people: { type: Array, default: () => [] },
    privatePeople: { type: Array, default: () => [] },
    selectedTeamMembers: { type: Array, default: () => [] },
    teams: { type: Array, default: () => [] },
    setPlanTargetType: { type: Function, required: true },
    setPlanTeamMode: { type: Function, required: true },
    togglePlanUser: { type: Function, required: true },
})

const emit = defineEmits(['submit'])
const { locale, t } = useI18n()

const copy = {
    de: {
        advancedPlanning: 'Erweiterte Planung',
        advancedPlanningHint: 'Für Trainer, Periodisierung und Wettkampfvorbereitung.',
        allowEdit: 'Empfänger dürfen Plan bearbeiten',
        allowEditHint: 'Standardmäßig können Empfänger den Plan lesen und ihre Einheiten dokumentieren.',
    },
    en: {
        advancedPlanning: 'Advanced planning',
        advancedPlanningHint: 'For coaches, periodization, and competition prep.',
        allowEdit: 'Recipients can edit this plan',
        allowEditHint: 'By default, recipients can view the plan and log their sessions.',
    },
    fr: {
        advancedPlanning: 'Planification avancée',
        advancedPlanningHint: 'Pour les coachs, la périodisation et la préparation compétition.',
        allowEdit: 'Les destinataires peuvent modifier le plan',
        allowEditHint: 'Par défaut, les destinataires peuvent consulter le plan et enregistrer leurs séances.',
    },
    ar: {
        advancedPlanning: 'تخطيط متقدم',
        advancedPlanningHint: 'للمدربين والتقسيم المرحلي والاستعداد للمنافسة.',
        allowEdit: 'السماح للمستلمين بتعديل الخطة',
        allowEditHint: 'افتراضياً يمكن للمستلمين قراءة الخطة وتوثيق جلساتهم فقط.',
    },
}
const c = (key) => (copy[locale.value] || copy.de)[key] || copy.de[key] || key
</script>

<template>
    <form class="space-y-4 p-4" @submit.prevent="emit('submit')">
        <div v-if="Object.keys(form.errors || {}).length" role="alert" class="rounded-xl border border-danger bg-danger/5 p-3 text-sm text-readable-red">
            <ul class="list-inside list-disc space-y-1">
                <li v-for="(error, field) in form.errors" :key="field">{{ error }}</li>
            </ul>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <label class="block text-sm font-semibold text-primary md:col-span-2">{{ $t('Planname') }}
                <input v-model="form.title" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary" required />
            </label>
            <label class="block text-sm font-semibold text-primary md:col-span-2">{{ $t('Ziel des Plans') }}
                <input v-model="form.goal" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary" />
            </label>
            <label class="block text-sm font-semibold text-primary">{{ $t('Start') }}
                <input v-model="form.starts_on" type="date" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary" />
            </label>
            <label class="block text-sm font-semibold text-primary">{{ $t('Ende') }}
                <input v-model="form.ends_on" type="date" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary" />
            </label>
            <label class="block text-sm font-semibold text-primary md:col-span-2">{{ $t('Beschreibung') }}
                <textarea v-model="form.description" rows="3" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary" />
            </label>
        </div>

        <details v-if="!personalPlanOnly" class="rounded-2xl border border-border bg-inputBg/40 p-3">
            <summary class="cursor-pointer text-sm font-semibold text-primary">
                {{ c('advancedPlanning') }}
                <span class="mt-1 block text-xs font-normal text-secondary">{{ c('advancedPlanningHint') }}</span>
            </summary>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <label class="block text-sm font-semibold text-primary">{{ $t('Einheiten pro Woche') }}
                    <input v-model="form.weekly_sessions" type="number" min="1" max="21" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary" />
                </label>
                <label class="block text-sm font-semibold text-primary">{{ $t('Wettkampf / Zieltermin') }}
                    <input v-model="form.competition_date" type="date" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary" />
                </label>
                <label class="block text-sm font-semibold text-primary">{{ $t('Trainingsphase') }}
                    <select v-model="form.phase" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary">
                        <option value="base">{{ $t('Grundlage') }}</option>
                        <option value="build">{{ $t('Aufbau') }}</option>
                        <option value="peak">{{ $t('Peak / Wettkampfnähe') }}</option>
                        <option value="recovery">{{ $t('Regeneration') }}</option>
                        <option value="rehab">{{ $t('Reha / Wiedereinstieg') }}</option>
                    </select>
                </label>
                <label class="block text-sm font-semibold text-primary">{{ $t('Niveau') }}
                    <select v-model="form.level" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary">
                        <option value="beginner">{{ $t('Einsteiger') }}</option>
                        <option value="intermediate">{{ $t('Fortgeschritten') }}</option>
                        <option value="advanced">{{ $t('Advanced') }}</option>
                        <option value="elite">{{ $t('Leistung') }}</option>
                    </select>
                </label>
            </div>
        </details>

        <div v-if="!personalPlanOnly" class="rounded-2xl border border-border bg-inputBg/40 p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-primary">{{ t('training_workspace.plan_audience.title') }}</p>
                    <p class="mt-1 text-xs text-secondary">{{ t('training_workspace.plan_audience.intro') }}</p>
                </div>
                <label class="block text-xs font-semibold text-primary">{{ $t('Status') }}
                    <select v-model="form.status" class="mt-1 rounded-xl border border-border bg-inputBg px-3 py-1.5 text-sm text-primary">
                        <option value="published">{{ $t('Freigegeben') }}</option>
                        <option value="draft">{{ $t('Entwurf') }}</option>
                    </select>
                </label>
            </div>

            <div class="mt-3 grid gap-2 md:grid-cols-3">
                <button type="button" :aria-pressed="form.target_type === 'self'" class="rounded-xl border p-3 text-start transition" :class="form.target_type === 'self' ? 'border-air-blue bg-air-blue/10 text-readable-accent' : 'border-border bg-bg/40 text-primary hover:bg-muted'" @click="setPlanTargetType('self', form)">
                    <i class="las la-user text-lg"></i>
                    <span class="mt-1 block text-sm font-semibold">{{ t('training_workspace.plan_audience.self_title') }}</span>
                    <span class="mt-1 block text-xs text-secondary">{{ t('training_workspace.plan_audience.self_hint') }}</span>
                </button>
                <button type="button" :aria-pressed="form.target_type === 'private'" class="rounded-xl border p-3 text-start transition" :class="form.target_type === 'private' ? 'border-air-blue bg-air-blue/10 text-readable-accent' : 'border-border bg-bg/40 text-primary hover:bg-muted'" @click="setPlanTargetType('private', form)">
                    <i class="las la-user-friends text-lg"></i>
                    <span class="mt-1 block text-sm font-semibold">{{ t('training_workspace.plan_audience.private_title') }}</span>
                    <span class="mt-1 block text-xs text-secondary">{{ t('training_workspace.plan_audience.private_hint') }}</span>
                </button>
                <button type="button" :aria-pressed="form.target_type === 'team'" class="rounded-xl border p-3 text-start transition" :class="form.target_type === 'team' ? 'border-air-blue bg-air-blue/10 text-readable-accent' : 'border-border bg-bg/40 text-primary hover:bg-muted'" @click="setPlanTargetType('team', form)">
                    <i class="las la-users text-lg"></i>
                    <span class="mt-1 block text-sm font-semibold">{{ t('training_workspace.plan_audience.team_title') }}</span>
                    <span class="mt-1 block text-xs text-secondary">{{ t('training_workspace.plan_audience.team_hint') }}</span>
                </button>
            </div>

            <div v-if="form.target_type === 'self'" class="mt-4 rounded-xl border border-air-blue/20 bg-air-blue/5 p-3 text-sm text-secondary">
                {{ t('training_workspace.plan_audience.self_notice') }}
            </div>

            <template v-else-if="form.target_type === 'private'">
                <div class="mt-4 flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold text-primary">{{ t('training_workspace.plan_audience.private_recipients') }}</p>
                    <span class="rounded-full bg-muted px-3 py-1 text-xs font-semibold text-secondary">{{ t('training_workspace.plan_audience.selected', { count: form.user_ids.length }) }}</span>
                </div>
                <div class="mt-3 grid max-h-52 gap-2 overflow-y-auto sm:grid-cols-2">
                    <label v-for="person in privatePeople" :key="person.id" class="flex items-center gap-2 rounded-xl border border-border bg-bg/40 px-3 py-2 text-sm text-primary">
                        <input type="checkbox" class="rounded border-border bg-inputBg" :checked="form.user_ids.map(Number).includes(Number(person.id))" @change="togglePlanUser(person.id, form)" />
                        <span class="truncate">{{ person.name }}</span>
                    </label>
                    <p v-if="!privatePeople.length" class="text-sm text-secondary">{{ t('training_workspace.plan_audience.private_empty') }}</p>
                </div>
            </template>

            <template v-else>
                <label class="mt-4 block text-sm font-semibold text-primary">{{ t('training_workspace.plan_audience.team_label') }}
                    <select v-model="form.team_id" class="mt-2 w-full rounded-xl border border-border bg-inputBg px-3 py-3 text-primary" @change="form.user_ids = []; form.team_mode = 'all'">
                        <option value="">{{ t('training_workspace.plan_audience.team_choose') }}</option>
                        <option v-for="team in teams" :key="team.id" :value="team.id">{{ team.name }}</option>
                    </select>
                </label>

                <div v-if="form.team_id" class="mt-4 grid gap-2 sm:grid-cols-2">
                    <button type="button" :aria-pressed="form.team_mode === 'all'" class="rounded-xl border p-3 text-start transition" :class="form.team_mode === 'all' ? 'border-air-blue bg-air-blue/10 text-readable-accent' : 'border-border bg-bg/40 text-primary hover:bg-muted'" @click="setPlanTeamMode('all', form)">
                        <span class="block text-sm font-semibold">{{ t('training_workspace.plan_audience.all_title') }}</span>
                        <span class="mt-1 block text-xs text-secondary">{{ t('training_workspace.plan_audience.all_hint') }}</span>
                    </button>
                    <button type="button" :aria-pressed="form.team_mode === 'individual'" class="rounded-xl border p-3 text-start transition" :class="form.team_mode === 'individual' ? 'border-air-blue bg-air-blue/10 text-readable-accent' : 'border-border bg-bg/40 text-primary hover:bg-muted'" @click="setPlanTeamMode('individual', form)">
                        <span class="block text-sm font-semibold">{{ t('training_workspace.plan_audience.individual_title') }}</span>
                        <span class="mt-1 block text-xs text-secondary">{{ t('training_workspace.plan_audience.individual_hint') }}</span>
                    </button>
                </div>

                <div v-if="form.team_id && form.team_mode === 'individual'" class="mt-4">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-primary">{{ t('training_workspace.plan_audience.team_members') }}</p>
                        <span class="rounded-full bg-muted px-3 py-1 text-xs font-semibold text-secondary">{{ t('training_workspace.plan_audience.selected', { count: form.user_ids.length }) }}</span>
                    </div>
                    <div class="mt-3 grid max-h-52 gap-2 overflow-y-auto sm:grid-cols-2">
                        <label v-for="person in selectedTeamMembers" :key="person.id" class="flex items-center gap-2 rounded-xl border border-border bg-bg/40 px-3 py-2 text-sm text-primary">
                            <input type="checkbox" class="rounded border-border bg-inputBg" :checked="form.user_ids.map(Number).includes(Number(person.id))" @change="togglePlanUser(person.id, form)" />
                            <span class="truncate">{{ person.name }}</span>
                        </label>
                        <p v-if="!selectedTeamMembers.length" class="text-sm text-secondary">{{ t('training_workspace.plan_audience.team_members_empty') }}</p>
                    </div>
                </div>
                <p v-else-if="!form.team_id" class="mt-3 rounded-xl border border-dashed border-border p-3 text-sm text-secondary">{{ t('training_workspace.plan_audience.choose_team_first') }}</p>
                <p v-else class="mt-3 text-xs text-secondary">{{ t('training_workspace.plan_audience.team_selected', { count: selectedTeamMembers.length }) }}</p>
            </template>

            <label v-if="form.target_type !== 'self'" class="mt-4 flex items-start gap-3 rounded-xl border border-border bg-bg/40 p-3 text-sm text-primary">
                <input
                    type="checkbox"
                    class="mt-0.5 rounded border-border bg-inputBg"
                    :checked="form.share_permission === 'write'"
                    @change="form.share_permission = $event.target.checked ? 'write' : 'read'"
                />
                <span>
                    <span class="block font-semibold">{{ c('allowEdit') }}</span>
                    <span class="block text-xs text-secondary">{{ c('allowEditHint') }}</span>
                </span>
            </label>
        </div>

        <button type="submit" class="w-full rounded-xl bg-buttonPrimary px-4 py-2.5 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="form.processing || !canSubmit">
            {{ $t('Änderungen speichern') }}
        </button>
    </form>
</template>
