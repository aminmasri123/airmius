<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import AdminListControls from '@/Components/Admin/AdminListControls.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { confirmDialog } from '@/services/dialogService'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const { t, locale } = useI18n()
const tx = (key, fallback, values = {}) => {
    const translated = t(key, values)
    return translated === key ? fallback : translated
}

const props = defineProps({
    tab: String,
    flagCategories: { type: Array, default: () => [] },
    warningCategories: { type: Array, default: () => [] },
    pagination: Object,
    flags: { type: Array, default: () => [] },
    reports: { type: Array, default: () => [] },
    reportDecisionLabels: { type: Object, required: true },
    warnings: { type: Array, default: () => [] },
    warningSummary: { type: Object, default: () => ({}) },
})

const page = usePage()
const activeTab = ref(['flags', 'warnings'].includes(props.tab) ? props.tab : 'reports')
const reportReasons = ref({})
const appealReasons = ref({})
const savingReport = ref(null)
const decisionErrors = ref({})

const filters = ref({})
const filtering = ref(false)
const flagReasons = ref({})
const savingFlag = ref(null)
const severityLabels = computed(() => ({
    de: { low: 'Niedrig', medium: 'Mittel', high: 'Hoch' },
    en: { low: 'Low', medium: 'Medium', high: 'High' },
    fr: { low: 'Faible', medium: 'Moyen', high: 'Élevé' },
    ar: { low: 'منخفض', medium: 'متوسط', high: 'مرتفع' },
}[locale.value] || {}))
const categories = computed(() => {
    const values = activeTab.value === 'warnings' ? props.warningCategories : props.flagCategories
    const selected = filters.value.category
    return selected && selected !== 'all' && !values.includes(selected) ? [...values, selected] : values
})
const filterFields = { flags: ['status', 'severity', 'category'], reports: ['status', 'appeal'], warnings: ['search', 'severity', 'category'] }
watch([activeTab, () => props.pagination], () => {
    filters.value = { ...props.pagination?.[activeTab.value] }
}, { immediate: true })
const visitFilters = (reset = false) => {
    if (filtering.value) return
    const tab = activeTab.value
    const url = new URL(page.url, window.location.origin)
    url.searchParams.set('tab', tab)
    url.searchParams.delete(tab + '_page')
    if (tab === 'warnings') url.searchParams.delete('warnings_search')
    for (const field of filterFields[tab]) {
        const param = tab + '_' + (field === 'search' ? 'q' : field)
        const value = filters.value[field]?.trim()
        if (reset || !value || (field !== 'search' && value === 'all')) url.searchParams.delete(param)
        else url.searchParams.set(param, value)
    }
    filtering.value = true
    router.get(url.pathname + url.search, {}, {
        preserveState: true, preserveScroll: true,
        onFinish: () => { filtering.value = false },
    })
}
const storageUrl = (path) => path?.startsWith('http') ? path : `${page.props.uploads?.url || '/storage'}/${path}`
const isVideo = (content) => content?.media_type?.startsWith('video/')
const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatDateTime = (value) => value
    ? new Intl.DateTimeFormat(localeCode.value, { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value))
    : tx('moderation.unknown_date', 'Unbekannt')

const badgeClass = (severity) => ({
    high: 'bg-error/10 text-readable-red border-error/30',
    medium: 'bg-warning/10 text-readable-amber border-warning/30',
    low: 'bg-muted text-secondary border-border',
}[severity] || 'bg-muted text-secondary border-border')

const contentLabel = (content) => {
    if (!content) return tx('moderation.deleted_content', 'Gelöschter Inhalt')
    if (content.type === 'Post') return props.reportDecisionLabels.post + ' #' + content.id
    return `${content.type} #${content.id}`
}

const persistReportUpdate = (report, status, removeContent) => {
    savingReport.value = report.id
    delete decisionErrors.value[report.id]
    router.put(route('admin.moderation.reports.update', report.id), {
        status,
        remove_content: removeContent,
        decision_reason: reportReasons.value[report.id] || null,
    }, {
        preserveScroll: true,
        onError: (errors) => { decisionErrors.value[report.id] = errors.decision_reason },
        onFinish: () => { savingReport.value = null },
    })
}

const decideAppeal = (report, status) => {
    savingReport.value = report.id
    delete decisionErrors.value[report.id]
    router.put(route('admin.moderation.reports.appeal.update', report.id), {
        appeal_status: status,
        appeal_decision: appealReasons.value[report.id],
    }, {
        preserveScroll: true,
        onError: (errors) => { decisionErrors.value[report.id] = errors.appeal_decision },
        onFinish: () => { savingReport.value = null },
    })
}

const updateReport = async (report, status, removeContent = false) => {
    if (removeContent) {
        const post = report.content?.type === 'Post'
        const confirmed = await confirmDialog({
            title: tx('moderation.remove_title', 'Inhalt entfernen'),
            message: post ? props.reportDecisionLabels.remove_post : tx('moderation.remove_message', 'Dieser Inhalt wird dauerhaft entfernt. Fortfahren?'),
            confirmLabel: post ? props.reportDecisionLabels.confirm_post : tx('moderation.remove_confirm', 'Endgültig entfernen'),
            danger: true,
        })
        if (!confirmed) return
    }

    persistReportUpdate(report, status, removeContent)
}

const persistFlagUpdate = (flag, status, removeContent) => {
    if (savingFlag.value !== null) return
    savingFlag.value = flag.id
    router.put(route('admin.moderation.flags.update', flag.id), {
        status,
        remove_content: removeContent,
        decision_reason: flagReasons.value[flag.id] ?? flag.decision_reason ?? null,
    }, {
        preserveScroll: true,
        onSuccess: () => { delete flagReasons.value[flag.id] },
        onFinish: () => { savingFlag.value = null },
    })
}

const updateFlag = async (flag, status, removeContent = false) => {
    if (removeContent) {
        const confirmed = await confirmDialog({
            title: tx('moderation.remove_title', 'Inhalt entfernen'),
            message: tx('moderation.remove_message', 'Dieser Inhalt wird dauerhaft entfernt. Fortfahren?'),
            confirmLabel: tx('moderation.remove_confirm', 'Endgültig entfernen'),
            danger: true,
        })
        if (!confirmed) return
    }

    persistFlagUpdate(flag, status, removeContent)
}
</script>

<template>
    <Head :title="tx('moderation.page_title', 'Moderation')" />

    <div class="space-y-5">
        <section class="surface-card p-5">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('moderation.eyebrow', 'Admin') }}</p>
                    <h1 class="mt-1 text-2xl font-semibold text-primary">{{ tx('moderation.title', 'Moderation') }}</h1>
                    <p class="mt-2 max-w-2xl text-sm text-secondary">
                        {{ tx('moderation.intro', 'Prüfe gemeldete und automatisch markierte Inhalte aus Feed, Kommentaren und Chat.') }}
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4 xl:min-w-[32rem]">
                    <div class="rounded-lg border border-border bg-bg px-4 py-3">
                        <p class="text-xs text-secondary">{{ tx('moderation.metrics.reports', 'Offene Meldungen') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-primary">{{ warningSummary.open_reports }}</p>
                    </div>
                    <div class="rounded-lg border border-border bg-bg px-4 py-3">
                        <p class="text-xs text-secondary">{{ tx('moderation.metrics.flags', 'Automatische Treffer') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-primary">{{ warningSummary.open_flags }}</p>
                    </div>
                    <div class="rounded-lg border border-border bg-bg px-4 py-3">
                        <p class="text-xs text-secondary">{{ tx('moderation.metrics.warnings', 'Warnungen 90 Tage') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-primary">{{ warningSummary.warnings_90_days || 0 }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ warningSummary.users_with_warnings_90_days || 0 }} {{ tx('moderation.users', 'Nutzer') }}</p>
                    </div>
                    <div class="rounded-lg border border-danger/30 bg-danger/10 px-4 py-3">
                        <p class="text-xs text-secondary">{{ tx('moderation.metrics.suspended', 'Gesperrte Konten') }}</p>
                        <p class="mt-1 text-2xl font-semibold text-primary">{{ warningSummary.suspended_users || 0 }}</p>
                    </div>
                </div>
            </div>
        </section>

        <section class="surface-card overflow-hidden">
            <div class="flex flex-wrap gap-2 border-b border-border p-3">
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-semibold"
                    :class="activeTab === 'reports' ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-muted text-secondary'"
                    @click="activeTab = 'reports'"
                >
                    {{ tx('moderation.tabs.reports', 'Meldungen') }}
                </button>
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-semibold"
                    :class="activeTab === 'flags' ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-muted text-secondary'"
                    @click="activeTab = 'flags'"
                >
                    {{ tx('moderation.tabs.flags', 'Automatisch markiert') }}
                </button>
                <button
                    type="button"
                    class="rounded-lg px-4 py-2 text-sm font-semibold"
                    :class="activeTab === 'warnings' ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-muted text-secondary'"
                    @click="activeTab = 'warnings'"
                >
                    {{ tx('moderation.tabs.warnings', 'Warnungen') }}
                </button>
            </div>

            <div v-if="page.props.flash?.success" class="m-4 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm text-readable-emerald">
                {{ page.props.flash.success }}
            </div>

            <AdminListControls :key="activeTab" :list="activeTab" :tab="activeTab">
                <template #filters="{ loading }">
                    <form class="flex min-w-0 flex-1 basis-full flex-wrap gap-2" @submit.prevent="visitFilters()">
                        <input v-if="activeTab === 'warnings'" v-model="filters.search" type="search" name="warnings_q"
                            :aria-label="t('Suchen')" :placeholder="t('Suchen')" maxlength="255"
                            class="min-w-0 flex-1 basis-44 rounded-lg border-border bg-inputBg text-sm text-primary">
                        <select v-else v-model="filters.status" :name="activeTab + '_status'" :aria-label="t('Status')"
                            class="min-w-0 max-w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                            <option value="all">{{ t('Status') }} · {{ t('Alle') }}</option>
                            <option v-for="(label, value) in reportDecisionLabels.report_status" :key="value" :value="value">{{ label }}</option>
                        </select>
                        <select v-if="activeTab === 'reports'" v-model="filters.appeal" name="reports_appeal" :aria-label="reportDecisionLabels.appeal"
                            class="min-w-0 max-w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                            <option value="all">{{ reportDecisionLabels.appeal }} · {{ t('Alle') }}</option>
                            <option v-for="(label, value) in reportDecisionLabels.status" :key="value" :value="value">{{ label }}</option>
                        </select>
                        <template v-else>
                            <select v-model="filters.severity" :name="activeTab + '_severity'" :aria-label="tx('users_admin_ui.severity', 'Schweregrad')"
                                class="min-w-0 max-w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                <option value="all">{{ tx('users_admin_ui.severity', 'Schweregrad') }} · {{ t('Alle') }}</option>
                                <option v-for="value in ['low', 'medium', 'high']" :key="value" :value="value">{{ severityLabels[value] || value }}</option>
                            </select>
                            <select v-model="filters.category" :name="activeTab + '_category'" :aria-label="tx('users_admin_ui.all_categories', 'Alle Kategorien')"
                                class="min-w-0 max-w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                <option value="all">{{ tx('users_admin_ui.all_categories', 'Alle Kategorien') }}</option>
                                <option v-for="category in categories" :key="category" :value="category">{{ category }}</option>
                            </select>
                        </template>
                        <button type="submit" class="btn-primary" :disabled="loading || filtering">{{ t('Filter') }}</button>
                        <button type="button" class="btn" :disabled="loading || filtering" @click="visitFilters(true)">{{ t('Alle') }}</button>
                    </form>
                </template>
            </AdminListControls>
            <div v-if="activeTab === 'reports'" class="divide-y divide-border">
                <article v-for="report in reports" :key="report.id" class="grid min-w-0 gap-4 p-4 [overflow-wrap:anywhere] lg:grid-cols-[minmax(0,1fr)_18rem]">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded border border-border bg-bg px-2 py-1 text-xs font-semibold text-primary">
                                {{ contentLabel(report.content) }}
                            </span>
                            <span class="rounded border border-border px-2 py-1 text-xs text-secondary">
                                {{ reportDecisionLabels.report_reason[report.reason] || report.reason }}
                            </span>
                            <span class="rounded border border-border px-2 py-1 text-xs text-secondary">
                                {{ reportDecisionLabels.report_status[report.status] || report.status }}
                            </span>
                        </div>

                        <p class="mt-3 whitespace-pre-line rounded-lg bg-bg p-3 text-sm leading-6 text-primary">
                            {{ report.content?.text || 'Kein Inhalt mehr vorhanden.' }}
                        </p>

                        <video
                            v-if="report.content?.image && isVideo(report.content)"
                            :src="storageUrl(report.content.image)"
                            controls
                            class="mt-3 max-h-96 w-full rounded-lg border border-border bg-black"
                        ></video>

                        <img
                            v-else-if="report.content?.image"
                            :src="storageUrl(report.content.image)"
                            alt=""
                            class="mt-3 max-h-96 w-full rounded-lg border border-border object-contain bg-bg"
                        />

                        <p v-if="report.details" class="mt-2 text-sm text-secondary">
                            {{ tx('moderation.note', 'Hinweis:') }} {{ report.details }}
                        </p>
                        <p class="mt-2 text-xs text-secondary">
                            {{ tx('moderation.reported_by', 'Gemeldet von') }} {{ report.reporter?.name || tx('moderation.unknown_user', 'Unbekannt') }} · {{ formatDateTime(report.created_at) }}
                        </p>
                        <p v-if="report.decision_reason" class="mt-2 break-words text-sm text-secondary">{{ report.decision_reason }}</p>
                        <div v-if="report.appeal_status" class="mt-3 space-y-1 break-words text-sm">
                            <p class="font-semibold">{{ reportDecisionLabels.status[report.appeal_status] }}</p>
                            <p>{{ report.appeal_reason }}</p>
                            <p v-if="report.appeal_decision" class="text-secondary">{{ report.appeal_decision }}</p>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <template v-if="report.status === 'open'">
                            <label :for="`report-reason-${report.id}`" class="text-sm">{{ reportDecisionLabels.reason }}</label>
                            <textarea :id="`report-reason-${report.id}`" v-model="reportReasons[report.id]" maxlength="2000" rows="2"
                                class="w-full rounded-lg border-border bg-inputBg text-primary" />
                            <button class="btn" :disabled="savingReport !== null" @click="updateReport(report, 'dismissed')">{{ tx('moderation.actions.dismiss', 'Als unkritisch schließen') }}</button>
                            <button class="btn-primary" :disabled="savingReport !== null" @click="updateReport(report, 'actioned')">{{ tx('moderation.actions.actioned', 'Als bearbeitet markieren') }}</button>
                            <button class="rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white" :disabled="savingReport !== null"
                                @click="updateReport(report, 'actioned', true)">{{ tx('moderation.actions.remove', 'Inhalt entfernen') }}</button>
                        </template>
                        <template v-if="report.appeal_status === 'pending'">
                            <label :for="`appeal-decision-${report.id}`" class="text-sm">{{ reportDecisionLabels.decision }}</label>
                            <textarea :id="`appeal-decision-${report.id}`" v-model="appealReasons[report.id]" minlength="10" maxlength="2000" rows="2"
                                class="w-full rounded-lg border-border bg-inputBg text-primary" />
                            <button class="btn-primary" :disabled="savingReport !== null || Array.from(appealReasons[report.id]?.trim() || '').length < 10"
                                @click="decideAppeal(report, 'accepted')">{{ reportDecisionLabels.accept }}</button>
                            <button class="btn" :disabled="savingReport !== null || Array.from(appealReasons[report.id]?.trim() || '').length < 10"
                                @click="decideAppeal(report, 'rejected')">{{ reportDecisionLabels.reject }}</button>
                        </template>
                        <p v-if="decisionErrors[report.id]" role="alert" class="text-sm text-readable-red">{{ decisionErrors[report.id] }}</p>
                    </div>
                </article>

                <div v-if="!reports.length" class="p-8 text-center text-sm text-secondary">
                    {{ tx('moderation.empty.reports', 'Keine Meldungen vorhanden.') }}
                </div>
            </div>

            <div v-else-if="activeTab === 'flags'" class="divide-y divide-border">
                <article v-for="flag in flags" :key="flag.id" class="grid gap-4 p-4 lg:grid-cols-[1fr_18rem]">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded border border-border bg-bg px-2 py-1 text-xs font-semibold text-primary">
                                #{{ flag.id }} · {{ contentLabel(flag.content) }}
                            </span>
                            <span class="rounded border px-2 py-1 text-xs font-semibold" :class="badgeClass(flag.severity)">
                                {{ severityLabels[flag.severity] || flag.severity }}
                            </span>
                            <span class="rounded border border-border px-2 py-1 text-xs text-secondary">
                                {{ reportDecisionLabels.report_status[flag.status] || flag.status }}
                            </span>
                            <span v-if="flag.automated_action" class="rounded border border-warning/40 bg-warning/10 px-2 py-1 text-xs text-readable-amber">
                                {{ flag.automated_action }}
                            </span>
                        </div>

                        <p class="mt-3 whitespace-pre-line rounded-lg bg-bg p-3 text-sm leading-6 text-primary">
                            {{ flag.content?.text || 'Kein Inhalt mehr vorhanden.' }}
                        </p>

                        <video
                            v-if="flag.content?.image && isVideo(flag.content)"
                            :src="storageUrl(flag.content.image)"
                            controls
                            class="mt-3 max-h-96 w-full rounded-lg border border-border bg-black"
                        ></video>

                        <img
                            v-else-if="flag.content?.image"
                            :src="storageUrl(flag.content.image)"
                            alt=""
                            class="mt-3 max-h-96 w-full rounded-lg border border-border object-contain bg-bg"
                        />

                        <div class="mt-2 flex flex-wrap gap-2 text-xs text-secondary">
                            <span v-for="category in flag.categories" :key="category" class="rounded bg-muted px-2 py-1">
                                {{ category }}
                            </span>
                            <span v-for="term in flag.matched_terms" :key="term" class="rounded bg-muted px-2 py-1">
                                Treffer: {{ term }}
                            </span>
                        </div>
                        <p class="mt-2 text-xs text-secondary">
                            {{ tx('moderation.source', 'Quelle:') }} {{ flag.source }} · {{ tx('moderation.user', 'Benutzer:') }} {{ flag.user?.name || tx('moderation.system', 'System') }} · {{ formatDateTime(flag.created_at) }}
                        </p>
                    </div>

                    <div class="flex flex-col gap-2">
                        <label :for="`flag-reason-${flag.id}`" class="text-sm">{{ reportDecisionLabels.reason }}</label>
                        <textarea :id="`flag-reason-${flag.id}`" :value="flagReasons[flag.id] ?? flag.decision_reason" maxlength="2000" rows="2"
                            class="w-full rounded-lg border-border bg-inputBg text-primary" @input="flagReasons[flag.id] = $event.target.value" />
                        <button class="btn" :disabled="savingFlag !== null" @click="updateFlag(flag, 'dismissed')">{{ tx('moderation.actions.dismiss', 'Als unkritisch schließen') }}</button>
                        <button class="btn-primary" :disabled="savingFlag !== null" @click="updateFlag(flag, 'actioned')">{{ tx('moderation.actions.actioned', 'Als bearbeitet markieren') }}</button>
                        <button class="rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white" :disabled="savingFlag !== null" @click="updateFlag(flag, 'actioned', true)">
                            {{ tx('moderation.actions.remove', 'Inhalt entfernen') }}
                        </button>
                    </div>
                </article>

                <div v-if="!flags.length" class="p-8 text-center text-sm text-secondary">
                    {{ tx('moderation.empty.flags', 'Keine automatischen Treffer vorhanden.') }}
                </div>
            </div>

            <div v-else>
                <div class="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('users_admin_ui.warning_title', 'User-Warnungen') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('users_admin.intro', 'Übersicht der Warnpunkte und Kategorien.') }}</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="border-b border-border bg-bg">
                            <tr>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('users_admin_ui.user', 'User') }}</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('users_admin_ui.category', 'Kategorie') }}</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('users_admin_ui.severity', 'Severity') }}</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('users_admin_ui.points', 'Punkte') }}</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('users_admin_ui.reason', 'Grund') }}</th>
                                <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('users_admin_ui.date', 'Datum') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="warning in warnings" :key="warning.id">
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-primary">{{ warning.user?.name || tx('moderation.unknown_user', 'Unbekannt') }}</p>
                                    <p class="text-xs text-secondary">{{ warning.user?.email || '-' }}</p>
                                    <p v-if="warning.user?.account_status === 'suspended'" class="mt-1 text-xs font-semibold text-readable-red">
                                        {{ t('users_admin.status.suspended_until', { date: warning.user?.suspended_until || '-' }) }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <span v-if="warning.flag">#{{ warning.flag.id }} · {{ reportDecisionLabels.report_status[warning.flag.status] || warning.flag.status }}</span>
                                        <span v-for="category in warning.flag?.categories || []" :key="category" class="rounded bg-muted px-2 py-1 text-xs text-secondary">
                                            {{ category }}
                                        </span>
                                        <span v-if="!(warning.flag?.categories || []).length" class="text-secondary">-</span>
                                    </div>
                                    <div v-if="(warning.flag?.matched_terms || []).length" class="mt-1 flex flex-wrap gap-1">
                                        <span v-for="term in warning.flag.matched_terms" :key="term" class="rounded bg-warning/10 px-2 py-1 text-xs text-readable-amber">
                                            {{ term }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="rounded border px-2 py-1 text-xs font-semibold" :class="badgeClass(warning.severity)">
                                        {{ warning.severity }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 font-semibold text-primary">{{ warning.points }}</td>
                                <td class="max-w-sm px-4 py-3 text-secondary">{{ warning.reason }}</td>
                                <td class="px-4 py-3 text-secondary">{{ formatDateTime(warning.created_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="!warnings.length" class="p-8 text-center text-sm text-secondary">
                    {{ tx('moderation.empty.warnings', 'Keine Warnungen zu diesem Filter vorhanden.') }}
                </div>
            </div>
        </section>
    </div>
</template>
