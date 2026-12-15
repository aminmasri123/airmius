<script setup>
import { computed, ref, watch } from 'vue'
import { Head, useForm } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'

const { t, locale } = useI18n({ useScope: 'global' })

const localeCode = computed(() => String(locale.value || 'de').replace('_', '-'))
const formatNumber = (value) => new Intl.NumberFormat(localeCode.value).format(Number(value || 0))

const props = defineProps({
    rules: { type: Object, default: () => ({}) },
    actorTypes: { type: Array, default: () => ['sportler', 'trainer', 'verein', 'team'] },
    health: { type: Object, default: () => ({}) },
})

const selectedActor = ref(props.actorTypes[0] || 'sportler')

const flattenRules = (actor) => Object.values(props.rules[actor] || {}).flat()

const form = useForm({
    rules: flattenRules(selectedActor.value).map((rule) => ({ ...rule })),
})

const drafts = new Map()
const search = ref('')
const visible = ref(25)
const firstError = computed(() => Object.values(form.errors || {})[0])
watch(search, () => { visible.value = 25 })
watch(selectedActor, (actor, previous) => {
    drafts.set(previous, form.rules)
    form.rules = drafts.get(actor) ?? flattenRules(actor).map((rule) => ({ ...rule }))
    form.clearErrors()
    search.value = ''
    visible.value = 25
})

const matches = computed(() => form.rules.filter((rule) =>
    [rule.key, rule.label, rule.category].join(' ').toLowerCase().includes(search.value.trim().toLowerCase())
))

const groupedRules = computed(() => {
    return matches.value.slice(0, visible.value).reduce((groups, rule) => {
        groups[rule.category] ??= []
        groups[rule.category].push(rule)
        return groups
    }, {})
})

const selectedHealth = computed(() => props.health[selectedActor.value] || {
    rules: 0,
    active_rules: 0,
    penalties: 0,
    daily_limited_rules: 0,
    max_positive_xp: 0,
    avg_positive_xp: 0,
    events_today: 0,
    xp_today: 0,
    capped_today: 0,
    risk_notes: [],
    quality_score: 1,
})

const healthTone = computed(() => {
    const score = selectedHealth.value.quality_score

    if (score >= 9) return 'text-readable-emerald'
    if (score >= 7) return 'text-readable-accent'

    return 'text-readable-red'
})

const ruleRisk = (rule) => {
    if (!rule.is_active) return [t('gamification_rules.risk.paused'), 'bg-muted text-secondary']
    if (rule.is_penalty) return [t('gamification_rules.risk.safety'), 'bg-error/10 text-readable-red']
    if (rule.xp_amount > 50) return [t('gamification_rules.risk.high_reward'), 'bg-warning/10 text-readable-amber']
    if (!rule.daily_limit && rule.xp_amount > 0) return [t('gamification_rules.risk.no_daily_limit'), 'bg-air-blue/10 text-readable-accent']

    return [t('gamification_rules.risk.balanced'), 'bg-air-green/10 text-readable-emerald']
}

const actorLabel = (actor) => ({
    sportler: t('gamification_rules.actors.sportler'),
    trainer: t('gamification_rules.actors.trainer'),
    verein: t('gamification_rules.actors.verein'),
    team: t('gamification_rules.actors.team'),
}[actor] || actor)

const riskNoteLabel = (note) => {
    const keys = {
        'Viele positive Regeln ohne Daily Limit': 'many_without_limit',
        'Mindestens ein Reward ist sehr hoch': 'high_reward_exists',
        'XP-Vorzeichen passt nicht zur Regelart': 'xp_sign_mismatch',
        'Keine Penalty-Regel für Missbrauch': 'no_penalty_rule',
        'Alle Regeln sind pausiert': 'all_paused',
    }

    return keys[note] ? t(`gamification_rules.risk_notes.${keys[note]}`) : note
}

const changedRules = computed(() => {
    const saved = new Map(flattenRules(selectedActor.value).map((rule) => [rule.id, rule]))
    return form.rules.filter((rule) => {
        const original = saved.get(rule.id)
        return original && ['label', 'description', 'xp_amount', 'daily_limit', 'trust_delta', 'is_active']
            .some((key) => original[key] !== rule[key])
    })
})

const save = () => {
    if (!changedRules.value.length || form.processing) return
    form.transform(() => ({
        rules: changedRules.value.map((rule) => ({
            ...rule,
            daily_limit: rule.is_penalty ? null : rule.daily_limit,
        })),
    })).put(route('gamification-rules.update'), {
        preserveScroll: true,
        onSuccess: () => {
            drafts.delete(selectedActor.value)
            form.rules = flattenRules(selectedActor.value).map((rule) => ({ ...rule }))
        },
    })
}
</script>

<template>
    <AppLayout>
        <Head :title="t('gamification_rules.page_title')" />

        <div class="space-y-6">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wide text-readable-accent">{{ t('gamification_rules.eyebrow') }}</p>
                    <h1 class="mt-1 text-2xl font-bold text-primary">{{ t('gamification_rules.title') }}</h1>
                    <p class="mt-2 max-w-3xl text-sm leading-relaxed text-secondary">
                        {{ t('gamification_rules.intro') }}
                    </p>
                </div>

                <button
                    class="rounded-lg bg-buttonPrimary px-5 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                    :disabled="form.processing || !changedRules.length"
                    @click="save"
                >
                    {{ t('gamification_rules.save') }}
                </button>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    v-for="actor in actorTypes"
                    :key="actor"
                    type="button"
                    class="rounded-full border px-4 py-2 text-sm font-semibold"
                    :class="selectedActor === actor ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border bg-card text-primary hover:bg-muted'"
                    :disabled="form.processing"
                    @click="selectedActor = actor"
                >
                    {{ actorLabel(actor) }}
                </button>
            </div>

            <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-8">
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.quality') }}</p>
                    <p :class="['mt-2 text-2xl font-bold', healthTone]">{{ formatNumber(selectedHealth.quality_score) }}/10</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.active_rules') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(selectedHealth.active_rules) }}/{{ formatNumber(selectedHealth.rules) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.daily_limits') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(selectedHealth.daily_limited_rules) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.penalties') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(selectedHealth.penalties) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.max_xp') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(selectedHealth.max_positive_xp) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.average_xp') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(selectedHealth.avg_positive_xp) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.today') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(selectedHealth.events_today) }}</p>
                    <p class="text-xs text-secondary">{{ formatNumber(selectedHealth.xp_today) }} XP</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ t('gamification_rules.metrics.capped') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(selectedHealth.capped_today) }}</p>
                    <p class="text-xs text-secondary">{{ t('gamification_rules.metrics.daily_limit_hits') }}</p>
                </div>
            </section>

            <section
                v-if="selectedHealth.risk_notes?.length"
                class="rounded-xl border border-warning/30 bg-warning/10 p-4"
            >
                <p class="text-xs font-semibold uppercase tracking-wide text-readable-amber">{{ t('gamification_rules.balance_heading') }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <span
                        v-for="note in selectedHealth.risk_notes"
                        :key="note"
                        class="rounded-full bg-card px-3 py-1 text-xs font-semibold text-primary"
                    >
                        {{ riskNoteLabel(note) }}
                    </span>
                </div>
            </section>

            <section
                v-if="firstError"
                class="rounded-xl border border-error/30 bg-error/10 p-4 text-sm font-semibold text-readable-red"
                role="alert"
            >
                {{ firstError }}
            </section>

            <input v-model="search" type="search" class="w-full min-w-0 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="t('Suchen')" :aria-label="t('Suchen')">
            <fieldset :disabled="form.processing" class="grid min-w-0 gap-5 [overflow-wrap:anywhere]">
                <div
                    v-for="(items, category) in groupedRules"
                    :key="category"
                    class="rounded-xl border border-border bg-card"
                >
                    <div class="flex items-center justify-between border-b border-border px-4 py-3">
                        <div>
                            <h2 class="font-semibold text-primary">{{ category }}</h2>
                            <p class="text-xs text-secondary">{{ t('gamification_rules.rules_count', { count: formatNumber(items.length) }) }}</p>
                        </div>
                    </div>

                    <div class="divide-y divide-border">
                        <article
                            v-for="rule in items"
                            :key="rule.id"
                            class="grid gap-4 p-4 xl:grid-cols-[1.2fr_120px_140px_120px_100px]"
                        >
                            <div class="space-y-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <input
                                        v-model="rule.label"
                                        class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-semibold text-primary"
                                    >
                                    <span class="rounded-full bg-inputBg px-2 py-1 font-mono text-xs text-secondary">{{ rule.key }}</span>
                                    <span v-if="rule.is_penalty" class="rounded-full bg-error/10 px-2 py-1 text-xs font-semibold text-readable-red">{{ t('gamification_rules.penalty') }}</span>
                                    <span :class="['rounded-full px-2 py-1 text-xs font-semibold', ruleRisk(rule)[1]]">{{ ruleRisk(rule)[0] }}</span>
                                </div>
                                <textarea
                                    v-model="rule.description"
                                    rows="2"
                                    class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                ></textarea>
                            </div>

                            <label class="space-y-1">
                                <span class="text-xs font-semibold uppercase text-secondary">XP</span>
                                <input v-model.number="rule.xp_amount" type="number" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            </label>

                            <label class="space-y-1" :class="{ 'opacity-50': rule.is_penalty }">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ t('gamification_rules.fields.daily_limit') }}</span>
                                <input
                                    v-model.number="rule.daily_limit"
                                    type="number"
                                    min="1"
                                    :placeholder="t('gamification_rules.fields.no_limit')"
                                    :disabled="rule.is_penalty"
                                    class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary disabled:cursor-not-allowed disabled:opacity-60"
                                >
                            </label>

                            <label class="space-y-1">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ t('gamification_rules.fields.trust') }}</span>
                                <input v-model.number="rule.trust_delta" type="number" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            </label>

                            <label class="flex items-center gap-2 self-center rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <input v-model="rule.is_active" type="checkbox" class="rounded border-border bg-card">
                                {{ t('gamification_rules.active') }}
                            </label>
                        </article>
                    </div>
                </div>
                <button v-if="visible < matches.length" type="button" class="w-full p-3 text-readable-accent" @click="visible += 25">{{ t('files.next') }} · {{ visible }} / {{ matches.length }}</button>
            </fieldset>
        </div>
    </AppLayout>
</template>
