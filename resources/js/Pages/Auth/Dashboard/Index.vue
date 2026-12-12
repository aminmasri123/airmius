<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import DashboardDailyFlowWidget from '@/Components/Dashboard/DashboardDailyFlowWidget.vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const props = defineProps({
    dashboard: { type: Object, default: () => ({}) },
})

const page = usePage()
const { t, locale, messages } = useI18n()
const tx = (key, fallback = key, values = {}) => {
    const auto = messages.value?.[locale.value]?.auto?.[key]
    if (auto) return t(key, values) === key ? auto : t(key, values)
    const translated = t(key, values)
    return translated === key ? fallback : translated
}
const storage = computed(() => page.props.auth?.user?.storage_usage || null)
const showCustomize = ref(false)
const defaultWidgetKeys = ['daily_flow', 'training', 'focus', 'nutrition', 'events', 'sport_map', 'files', 'notifications']
const visibleWidgetKeys = ref([...defaultWidgetKeys])
const defaultQuickActionKeys = ['training_log', 'route', 'nutrition', 'training_plan']
const visibleQuickActionKeys = ref([...defaultQuickActionKeys])
const preferencesLoaded = ref(false)
const legacyStorageKey = 'airmius.dashboard.widgets.v2'
const storageKey = computed(() => `airmius.dashboard.widgets.v3.${page.props.auth?.user?.id || 'guest'}`)
const quickActionStorageKey = computed(() => `airmius.dashboard.quick-actions.v1.${page.props.auth?.user?.id || 'guest'}`)
let preferencesSaveTimer = null

const widgets = computed(() => [
    { key: 'daily_flow', label: tx('Heute'), icon: 'las la-compass' },
    { key: 'training', label: tx('Training'), icon: 'las la-running' },
    { key: 'focus', label: tx('Heute wichtig'), icon: 'las la-bolt' },
    { key: 'nutrition', label: tx('Ernährung'), icon: 'las la-utensils' },
    { key: 'events', label: tx('Termine'), icon: 'las la-calendar-check' },
    { key: 'sport_map', label: tx('Sportkarte'), icon: 'las la-map-marked-alt' },
    { key: 'files', label: tx('Dateien'), icon: 'las la-folder-open' },
    { key: 'notifications', label: tx('Inbox'), icon: 'las la-bell' },
])

const userName = computed(() => props.dashboard?.profile?.name || page.props.auth?.user?.first_name || page.props.auth?.user?.name || tx('Sportler'))
const dailyFlow = computed(() => props.dashboard?.daily_flow || {})
const training = computed(() => props.dashboard?.training || {})
const events = computed(() => props.dashboard?.events || {})
const nutrition = computed(() => props.dashboard?.nutrition || {})
const sportMap = computed(() => props.dashboard?.sport_map || {})
const files = computed(() => props.dashboard?.files || {})
const notifications = computed(() => props.dashboard?.notifications || {})
const attention = computed(() => props.dashboard?.attention || { total: 0, items: [] })
const focusItems = computed(() => props.dashboard?.focus || [])
const trainingChart = computed(() => training.value.chart || [])
const nutritionChart = computed(() => nutrition.value.chart || [])
const chartMaxMinutes = computed(() => Math.max(1, ...trainingChart.value.map((item) => Number(item.minutes || 0))))
const chartMaxCalories = computed(() => Math.max(1, ...nutritionChart.value.map((item) => Number(item.calories || 0))))
const hasTrainingChart = computed(() => trainingChart.value.some((item) => Number(item.minutes || 0) > 0))
const hasNutritionChart = computed(() => nutritionChart.value.some((item) => Number(item.calories || 0) > 0))

const stats = computed(() => [
    {
        key: 'trainings',
        label: tx('Trainings diese Woche'),
        value: formatNumber(training.value.week_count || 0),
        meta: trendLabel(training.value.trend_percent),
        icon: 'las la-running',
        tone: 'from-sky-500 to-cyan-400',
    },
    {
        key: 'minutes',
        label: tx('Trainingszeit'),
        value: `${formatNumber(training.value.week_minutes || 0)} min`,
        meta: `${formatNumber(training.value.active_days || 0)} ${tx('aktive Tage')}`,
        icon: 'las la-stopwatch',
        tone: 'from-emerald-500 to-lime-400',
    },
    {
        key: 'fitness',
        label: tx('Aktivitätswert'),
        value: `${formatNumber(training.value.activity_score || 0)}%`,
        meta: `${formatNumber(training.value.streak_days || 0)} ${tx('Tage Serie')}`,
        icon: 'las la-chart-line',
        tone: 'from-violet-500 to-fuchsia-400',
    },
    {
        key: 'storage',
        label: tx('Speicher frei'),
        value: storage.value ? formatBytes(storage.value.remaining_bytes) : formatBytes(files.value.bytes || 0),
        meta: storage.value ? `${storage.value.used_percent}% ${tx('genutzt')}` : `${formatNumber(files.value.count || 0)} ${tx('Dateien')}`,
        icon: 'las la-database',
        tone: 'from-amber-400 to-orange-500',
    },
])

const quickActionCatalog = computed(() => [
    {
        key: 'training_log',
        title: tx('Training'),
        subtitle: tx('Dokumentieren'),
        href: route('auth.training.logs.create'),
        icon: 'las la-clipboard-check',
        tone: 'bg-sky-500/10 border-sky-400/35',
    },
    {
        key: 'route',
        title: tx('Route'),
        subtitle: tx('Planen'),
        href: route('auth.sport-map.index'),
        icon: 'las la-route',
        tone: 'bg-emerald-500/10 border-emerald-400/35',
    },
    {
        key: 'nutrition',
        title: tx('Ernährung'),
        subtitle: tx('Eintragen'),
        href: route('auth.nutrition.index'),
        icon: 'las la-utensils',
        tone: 'bg-orange-500/10 border-orange-400/35',
    },
    {
        key: 'training_plan',
        title: tx('Plan'),
        subtitle: tx('Öffnen'),
        href: route('auth.training.index'),
        icon: 'las la-calendar-plus',
        tone: 'bg-violet-500/10 border-violet-400/35',
    },
    {
        key: 'events',
        title: tx('Termine'),
        subtitle: tx('Öffnen'),
        href: route('auth.events.index'),
        icon: 'las la-calendar-check',
        tone: 'bg-rose-500/10 border-rose-400/35',
    },
    {
        key: 'teams',
        title: tx('Teams'),
        subtitle: tx('Öffnen'),
        href: route('auth.teams.index'),
        icon: 'las la-users',
        tone: 'bg-indigo-500/10 border-indigo-400/35',
    },
    {
        key: 'files',
        title: tx('Dateien'),
        subtitle: tx('Öffnen'),
        href: route('auth.files.index'),
        icon: 'las la-folder-open',
        tone: 'bg-amber-500/10 border-amber-400/35',
    },
    {
        key: 'feed',
        title: tx('Feed'),
        subtitle: tx('Öffnen'),
        href: route('auth.feed.index'),
        icon: 'las la-stream',
        tone: 'bg-cyan-500/10 border-cyan-400/35',
    },
    {
        key: 'notifications',
        title: tx('Inbox'),
        subtitle: tx('Öffnen'),
        href: route('auth.notifications.index'),
        icon: 'las la-bell',
        tone: 'bg-fuchsia-500/10 border-fuchsia-400/35',
    },
])
const quickActions = computed(() => visibleQuickActionKeys.value
    .map((key) => quickActionCatalog.value.find((action) => action.key === key))
    .filter(Boolean))

const isWidgetVisible = (key) => visibleWidgetKeys.value.includes(key)
const toggleWidget = (key) => {
    if (isWidgetVisible(key)) {
        visibleWidgetKeys.value = visibleWidgetKeys.value.filter((item) => item !== key)
        return
    }

    visibleWidgetKeys.value = [...visibleWidgetKeys.value, key]
}

const validWidgetKeys = computed(() => widgets.value.map((widget) => widget.key))
const validQuickActionKeys = computed(() => quickActionCatalog.value.map((action) => action.key))

const normalizeWidgetKeys = (keys) => {
    if (!Array.isArray(keys)) return null

    return keys.filter((key, index) => validWidgetKeys.value.includes(key) && keys.indexOf(key) === index)
}

const normalizeQuickActionKeys = (keys) => {
    if (!Array.isArray(keys)) return null

    return keys
        .filter((key, index) => validQuickActionKeys.value.includes(key) && keys.indexOf(key) === index)
        .slice(0, 4)
}

const toggleQuickAction = (key) => {
    if (visibleQuickActionKeys.value.includes(key)) {
        visibleQuickActionKeys.value = visibleQuickActionKeys.value.filter((item) => item !== key)
        return
    }

    if (visibleQuickActionKeys.value.length < 4) {
        visibleQuickActionKeys.value = [...visibleQuickActionKeys.value, key]
    }
}

const readStoredWidgetKeys = () => {
    try {
        const saved = window.localStorage.getItem(storageKey.value)
        const legacySaved = saved === null ? window.localStorage.getItem(legacyStorageKey) : null
        const raw = saved ?? legacySaved

        if (raw === null) return null

        const parsed = normalizeWidgetKeys(JSON.parse(raw))

        if (legacySaved !== null) {
            window.localStorage.removeItem(legacyStorageKey)
        }

        return parsed
    } catch (error) {
        window.localStorage.removeItem(storageKey.value)
        window.localStorage.removeItem(legacyStorageKey)
        return null
    }
}

const storeWidgetKeysLocally = (keys) => {
    try {
        window.localStorage.setItem(storageKey.value, JSON.stringify(keys))
    } catch (error) {
        // The backend persistence still keeps the preference when local storage is unavailable.
    }
}

const readStoredQuickActionKeys = () => {
    try {
        const saved = window.localStorage.getItem(quickActionStorageKey.value)

        return saved === null ? null : normalizeQuickActionKeys(JSON.parse(saved))
    } catch (error) {
        window.localStorage.removeItem(quickActionStorageKey.value)
        return null
    }
}

const storeQuickActionKeysLocally = (keys) => {
    try {
        window.localStorage.setItem(quickActionStorageKey.value, JSON.stringify(keys))
    } catch (error) {
        // The backend persistence still keeps the preference when local storage is unavailable.
    }
}

const syncDashboardPreferences = () => {
    window.clearTimeout(preferencesSaveTimer)
    preferencesSaveTimer = window.setTimeout(() => {
        if (!window.axios) return

        window.axios.patch(route('auth.dashboard.preferences.update'), {
            widget_keys: visibleWidgetKeys.value,
            quick_action_keys: visibleQuickActionKeys.value,
        }).catch(() => {
            // Local storage is the offline fallback; the next change will try syncing again.
        })
    }, 350)
}

const barHeight = (value, max) => `${Math.max(10, Math.round((Number(value || 0) / max) * 100))}%`

const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatNumber = (value) => new Intl.NumberFormat(localeCode.value).format(Number(value || 0))
const formatMoney = (cents) => new Intl.NumberFormat(localeCode.value, {
    style: 'currency',
    currency: 'EUR',
}).format(Number(cents || 0) / 100)

const attentionTitle = (item) => ({
    applications: tx('Offene Anträge'),
    payments: tx('Überfällige Zahlungen'),
    approvals: tx('Ausstehende Freigaben'),
    documents: tx('Fehlende Dokumente'),
    deadlines: tx('Auslaufende Fristen'),
    tasks: tx('Offene Aufgaben'),
})[item.key] || item.key

const attentionBody = (item) => {
    if (item.key === 'applications') {
        return `${formatNumber(item.membership_count)} ${tx('Mitgliedschaft')} · ${formatNumber(item.team_count)} ${tx('Team')}`
    }
    if (item.key === 'payments') {
        return `${formatMoney(item.amount_cents)} ${tx('offener Betrag')}`
    }
    if (item.key === 'documents') {
        return `${formatNumber(item.request_count)} ${tx('betroffene Anträge')}`
    }
    if (item.key === 'deadlines') {
        return `${formatNumber(item.contract_count)} ${tx('Verträge')} · ${formatNumber(item.license_count)} ${tx('Lizenzen')} · ${formatNumber(item.policy_document_count + item.legal_record_count)} ${tx('Vereinsnachweise')}`
    }
    if (item.key === 'tasks') {
        return `${formatNumber(item.team_count)} ${tx('betroffene Teams')}`
    }

    return `${formatNumber(item.inventory_count)} ${tx('Inventar')} · ${formatNumber(item.handover_count)} ${tx('Zugriffsübergaben')}`
}

const attentionTone = (tone) => ({
    amber: 'border-amber-400/35 bg-amber-500/10 text-readable-amber',
    rose: 'border-rose-400/35 bg-rose-500/10 text-readable-rose',
    sky: 'border-sky-400/35 bg-sky-500/10 text-readable-sky',
})[tone] || 'border-border bg-card text-readable-accent'

const formatBytes = (bytes) => {
    const value = Number(bytes || 0)

    if (value < 1024) return `${value} B`
    if (value < 1024 * 1024) return `${Math.round(value / 1024)} KB`
    if (value < 1024 * 1024 * 1024) return `${(value / 1024 / 1024).toFixed(1)} MB`

    return `${(value / 1024 / 1024 / 1024).toFixed(2)} GB`
}

const formatDistance = (meters) => {
    const value = Number(meters || 0)

    if (value <= 0) return '0 km'

    return `${(value / 1000).toLocaleString(localeCode.value, { maximumFractionDigits: value >= 10000 ? 0 : 1 })} km`
}

const formatDateTime = (value) => {
    if (!value) return tx('Kein Termin')

    return new Intl.DateTimeFormat(localeCode.value, {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value))
}

const formatEventDateTime = (event) => {
    if (!event?.start_time) return tx('Kein Termin')

    return new Intl.DateTimeFormat(localeCode.value, {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: event.event_timezone || Intl.DateTimeFormat().resolvedOptions().timeZone,
    }).format(new Date(event.start_time))
}

const trendLabel = (value) => {
    const trend = Number(value || 0)

    if (trend > 0) return `+${trend}% ${tx('zur Vorwoche')}`
    if (trend < 0) return `${trend}% ${tx('zur Vorwoche')}`

    return tx('stabil zur Vorwoche')
}

const notificationTime = (value) => {
    if (!value) return ''

    return new Intl.DateTimeFormat(localeCode.value, {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value))
}

onMounted(() => {
    const serverKeys = normalizeWidgetKeys(props.dashboard?.preferences?.widgets)
    const storedKeys = serverKeys ?? readStoredWidgetKeys()
    const serverQuickActionKeys = normalizeQuickActionKeys(props.dashboard?.preferences?.quick_actions)
    const storedQuickActionKeys = serverQuickActionKeys ?? readStoredQuickActionKeys()

    if (storedKeys !== null) {
        visibleWidgetKeys.value = storedKeys
    }
    if (storedQuickActionKeys !== null) {
        visibleQuickActionKeys.value = storedQuickActionKeys
    }

    storeWidgetKeysLocally(visibleWidgetKeys.value)
    storeQuickActionKeysLocally(visibleQuickActionKeys.value)
    preferencesLoaded.value = true
})

watch(visibleWidgetKeys, (keys) => {
    if (!preferencesLoaded.value) return

    const normalized = normalizeWidgetKeys(keys) ?? [...defaultWidgetKeys]

    if (normalized.length !== keys.length || normalized.some((key, index) => key !== keys[index])) {
        visibleWidgetKeys.value = normalized
        return
    }

    storeWidgetKeysLocally(normalized)
    syncDashboardPreferences()
}, { deep: true })

watch(visibleQuickActionKeys, (keys) => {
    if (!preferencesLoaded.value) return

    const normalized = normalizeQuickActionKeys(keys) ?? [...defaultQuickActionKeys]

    if (normalized.length !== keys.length || normalized.some((key, index) => key !== keys[index])) {
        visibleQuickActionKeys.value = normalized
        return
    }

    storeQuickActionKeysLocally(normalized)
    syncDashboardPreferences()
}, { deep: true })
</script>

<template>
    <Head :title="tx('Dashboard')" />

    <div class="space-y-4 pb-20 md:space-y-6">
        <section class="surface-card overflow-hidden">
            <div class="relative isolate p-4 sm:p-6">
                <div class="absolute inset-x-0 top-0 -z-10 h-28 bg-gradient-to-r from-air-blue/25 via-emerald-400/15 to-fuchsia-500/20"></div>
                <div class="flex min-w-0 flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0 max-w-2xl">
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">{{ tx('Dashboard') }}</p>
                        <h1 class="mt-1 truncate text-2xl font-black text-primary sm:text-3xl">{{ tx('Hallo') }} {{ userName }}</h1>
                        <p class="mt-2 max-w-xl text-sm leading-6 text-secondary">
                            {{ tx('Deine wichtigsten Werte, Aufgaben und Schnellstarts auf einen Blick.') }}
                        </p>
                    </div>

                    <button
                        type="button"
                        class="inline-flex w-full items-center justify-center gap-2 rounded-xl border border-border bg-card px-4 py-3 text-sm font-semibold text-primary transition hover:border-air-blue hover:text-readable-accent sm:w-auto"
                        @click="showCustomize = !showCustomize"
                    >
                        <i class="las la-sliders-h text-lg"></i>
                        {{ tx('Dashboard anpassen') }}
                    </button>
                </div>

                <div
                    v-if="showCustomize"
                    class="mt-4 rounded-2xl border border-border bg-inputBg/70 p-3 shadow-inner shadow-black/10 sm:p-4"
                >
                    <div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-primary">{{ tx('Widgets') }}</p>
                            <p class="text-xs text-secondary">{{ tx('Wähle aus, was auf deinem Dashboard sichtbar ist.') }}</p>
                        </div>
                        <button type="button" class="w-full rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-muted sm:w-auto" @click="visibleWidgetKeys = widgets.map((widget) => widget.key)">
                            {{ tx('Alles zeigen') }}
                        </button>
                    </div>
                    <div class="mt-4 flex min-w-0 flex-wrap gap-2">
                        <button
                            v-for="widget in widgets"
                            :key="widget.key"
                            type="button"
                            class="inline-flex min-w-0 max-w-full items-center gap-2 rounded-full border px-3 py-2 text-xs font-bold transition"
                            :class="isWidgetVisible(widget.key) ? 'border-air-blue bg-air-blue/15 text-readable-accent' : 'border-border bg-card text-secondary'"
                            @click="toggleWidget(widget.key)"
                        >
                            <i :class="[widget.icon, 'shrink-0 text-base']"></i>
                            <span class="truncate">{{ widget.label }}</span>
                        </button>
                    </div>
                    <div class="mt-5 border-t border-border pt-4">
                        <div class="flex min-w-0 flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm font-bold text-primary">{{ tx('Schnellaktionen') }}</p>
                                <p class="text-xs text-secondary">{{ tx('Wähle bis zu vier persönliche Favoriten.') }}</p>
                            </div>
                            <p class="text-xs font-semibold text-secondary">{{ visibleQuickActionKeys.length }}/4</p>
                        </div>
                        <div class="mt-3 flex min-w-0 flex-wrap gap-2">
                            <button
                                v-for="action in quickActionCatalog"
                                :key="action.key"
                                type="button"
                                class="inline-flex min-w-0 max-w-full items-center gap-2 rounded-full border px-3 py-2 text-xs font-bold transition disabled:cursor-not-allowed disabled:opacity-45"
                                :class="visibleQuickActionKeys.includes(action.key) ? 'border-air-blue bg-air-blue/15 text-readable-accent' : 'border-border bg-card text-secondary'"
                                :disabled="!visibleQuickActionKeys.includes(action.key) && visibleQuickActionKeys.length >= 4"
                                @click="toggleQuickAction(action.key)"
                            >
                                <i :class="[action.icon, 'shrink-0 text-base']"></i>
                                <span class="truncate">{{ action.title }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mt-5 grid min-w-0 grid-cols-2 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Link
                        v-for="action in quickActions"
                        :key="action.title"
                        :href="action.href"
                        class="min-w-0 rounded-2xl border p-3 transition hover:-translate-y-0.5 hover:border-air-blue sm:p-4"
                        :class="action.tone"
                    >
                        <i :class="[action.icon, 'text-xl text-readable-accent sm:text-2xl']"></i>
                        <p class="mt-2 truncate text-sm font-black text-primary sm:mt-3">{{ action.title }}</p>
                        <p class="truncate text-xs font-semibold text-secondary">{{ action.subtitle }}</p>
                    </Link>
                </div>
            </div>
        </section>

        <DashboardDailyFlowWidget
            v-if="isWidgetVisible('daily_flow')"
            :daily-flow="dailyFlow"
        />

        <section class="grid grid-cols-2 gap-3 xl:grid-cols-4">
            <div v-for="item in stats" :key="item.key" class="surface-card overflow-hidden p-4">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wide text-secondary">{{ item.label }}</p>
                        <p class="mt-2 text-2xl font-black text-primary">{{ item.value }}</p>
                        <p class="mt-1 text-xs font-semibold text-secondary">{{ item.meta }}</p>
                    </div>
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br text-white shadow-lg" :class="item.tone">
                        <i :class="[item.icon, 'text-xl']"></i>
                    </span>
                </div>
            </div>
        </section>

        <section v-if="attention.items?.length" class="surface-card p-4 sm:p-5">
            <div class="flex min-w-0 items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">{{ tx('Arbeitsübersicht') }}</p>
                    <h2 class="mt-1 text-xl font-black text-primary">{{ tx('Offene Vorgänge und Freigaben') }}</h2>
                    <p class="mt-1 text-sm text-secondary">{{ tx('Nur Vorgänge aus Bereichen, für die du aktuell berechtigt bist.') }}</p>
                </div>
                <span class="shrink-0 rounded-full bg-air-blue/15 px-3 py-1 text-xs font-bold text-readable-accent">{{ formatNumber(attention.total) }}</span>
            </div>

            <div class="mt-4 grid gap-3 md:grid-cols-3">
                <Link
                    v-for="item in attention.items"
                    :key="item.key"
                    :href="item.href"
                    class="group min-w-0 rounded-2xl border p-4 transition hover:-translate-y-0.5 hover:border-air-blue"
                    :class="attentionTone(item.tone)"
                >
                    <div class="flex items-start justify-between gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-card/70">
                            <i :class="[item.icon, 'text-xl']"></i>
                        </span>
                        <span class="text-2xl font-black">{{ formatNumber(item.count) }}</span>
                    </div>
                    <p class="mt-3 truncate text-sm font-black text-primary">{{ attentionTitle(item) }}</p>
                    <p class="mt-1 truncate text-xs font-semibold text-secondary">{{ attentionBody(item) }}</p>
                    <p class="mt-3 text-xs font-bold text-current">{{ tx('Bearbeiten') }} <i class="las la-arrow-right ml-1"></i></p>
                </Link>
            </div>
        </section>

        <section class="grid gap-4 xl:grid-cols-12">
            <div v-if="isWidgetVisible('training')" class="surface-card p-4 sm:p-5 xl:col-span-7">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">{{ tx('Wochenübersicht') }}</p>
                        <h2 class="mt-1 text-xl font-black text-primary">{{ tx('Training') }}</h2>
                    </div>
                    <Link :href="route('auth.training.index')" class="rounded-xl border border-border px-3 py-2 text-xs font-bold text-primary hover:border-air-blue hover:text-readable-accent">
                        {{ tx('Öffnen') }}
                    </Link>
                </div>

                <div class="mt-5 h-44">
                    <div v-if="hasTrainingChart" class="flex h-full items-end gap-2">
                        <div v-for="day in trainingChart" :key="day.date" class="flex h-full flex-1 flex-col items-center justify-end gap-2">
                            <div class="flex h-32 w-full items-end rounded-full bg-inputBg/80 px-1">
                                <div
                                    class="w-full rounded-full bg-gradient-to-t from-air-blue to-cyan-300"
                                    :style="{ height: barHeight(day.minutes, chartMaxMinutes) }"
                                    :title="`${day.minutes} min`"
                                ></div>
                            </div>
                            <span class="text-[11px] font-semibold text-secondary">{{ day.label }}</span>
                        </div>
                    </div>
                    <div v-else class="flex h-full items-center justify-center rounded-2xl border border-dashed border-border text-center text-sm text-secondary">
                        {{ tx('Noch keine Trainingsdaten für diese Woche.') }}
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-3 gap-2 text-center">
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatDistance(training.week_distance_meters) }}</p>
                        <p class="text-xs text-secondary">{{ tx('Distanz') }}</p>
                    </div>
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(training.week_calories) }}</p>
                        <p class="text-xs text-secondary">{{ tx('Kalorien') }}</p>
                    </div>
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(training.plan_count) }}</p>
                        <p class="text-xs text-secondary">{{ tx('Pläne') }}</p>
                    </div>
                </div>
            </div>

            <div v-if="isWidgetVisible('focus')" class="surface-card p-4 sm:p-5 xl:col-span-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">{{ tx('Heute wichtig') }}</p>
                        <h2 class="mt-1 text-xl font-black text-primary">{{ tx('Nächste Schritte') }}</h2>
                    </div>
                    <span class="rounded-full bg-air-blue/15 px-3 py-1 text-xs font-bold text-readable-accent">{{ focusItems.length }}</span>
                </div>

                <div v-if="focusItems.length" class="mt-5 divide-y divide-border">
                    <Link
                        v-for="item in focusItems"
                        :key="`${item.title}-${item.body}`"
                        :href="item.href"
                        class="flex items-center gap-3 py-3 transition hover:text-readable-accent"
                    >
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-inputBg text-readable-accent">
                            <i :class="[item.icon, 'text-xl']"></i>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-black text-primary">{{ item.title }}</span>
                            <span class="block truncate text-xs text-secondary">{{ item.body }}</span>
                        </span>
                        <span class="text-right text-xs font-semibold text-secondary">{{ item.meta }}</span>
                    </Link>
                </div>
                <div v-else class="mt-5 rounded-2xl border border-dashed border-border p-6 text-center text-sm text-secondary">
                    {{ tx('Alles ruhig. Du hast gerade keine offenen Punkte.') }}
                </div>
            </div>
        </section>

        <section class="grid gap-4 xl:grid-cols-3">
            <div v-if="isWidgetVisible('nutrition')" class="surface-card p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-orange">{{ tx('Ernährung') }}</p>
                        <h2 class="mt-1 text-lg font-black text-primary">{{ tx('Heute') }}</h2>
                    </div>
                    <Link :href="route('auth.nutrition.index')" class="rounded-xl border border-border px-3 py-2 text-xs font-bold text-primary hover:border-air-blue hover:text-readable-accent">
                        {{ tx('Öffnen') }}
                    </Link>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(nutrition.today_calories) }}</p>
                        <p class="text-xs text-secondary">kcal</p>
                    </div>
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(Math.round(nutrition.today_protein_g || 0)) }} g</p>
                        <p class="text-xs text-secondary">{{ tx('Protein') }}</p>
                    </div>
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(nutrition.meals_today) }}</p>
                        <p class="text-xs text-secondary">{{ tx('Mahlzeiten') }}</p>
                    </div>
                </div>

                <div class="mt-5 h-24">
                    <div v-if="hasNutritionChart" class="flex h-full items-end gap-2">
                        <div v-for="day in nutritionChart" :key="day.date" class="flex h-full flex-1 flex-col items-center justify-end gap-1">
                            <div class="flex h-16 w-full items-end rounded-full bg-inputBg/80 px-1">
                                <div
                                    class="w-full rounded-full bg-gradient-to-t from-orange-500 to-amber-300"
                                    :style="{ height: barHeight(day.calories, chartMaxCalories) }"
                                ></div>
                            </div>
                            <span class="text-[10px] font-semibold text-secondary">{{ day.label }}</span>
                        </div>
                    </div>
                    <div v-else class="flex h-full items-center justify-center rounded-xl border border-dashed border-border text-center text-xs text-secondary">
                        {{ tx('Noch keine Mahlzeiten eingetragen.') }}
                    </div>
                </div>
            </div>

            <div v-if="isWidgetVisible('events')" class="surface-card p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-emerald">{{ tx('Termine') }}</p>
                        <h2 class="mt-1 text-lg font-black text-primary">{{ formatNumber(events.upcoming_count) }} {{ tx('geplant') }}</h2>
                    </div>
                    <Link :href="route('auth.events.index')" class="rounded-xl border border-border px-3 py-2 text-xs font-bold text-primary hover:border-air-blue hover:text-readable-accent">
                        {{ tx('Kalender') }}
                    </Link>
                </div>

                <div v-if="events.next?.length" class="mt-4 divide-y divide-border">
                    <Link v-for="event in events.next.slice(0, 3)" :key="event.id" :href="route('auth.events.index')" class="block py-3">
                        <p class="truncate text-sm font-black text-primary">{{ event.title }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ formatEventDateTime(event) }} · {{ event.location || tx('ohne Ort') }}</p>
                    </Link>
                </div>
                <div v-else class="mt-5 rounded-2xl border border-dashed border-border p-6 text-center text-sm text-secondary">
                    {{ tx('Keine kommenden Termine.') }}
                </div>
            </div>

            <div v-if="isWidgetVisible('sport_map')" class="surface-card p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-sky">{{ tx('Sportkarte') }}</p>
                        <h2 class="mt-1 text-lg font-black text-primary">{{ tx('Routen & Orte') }}</h2>
                    </div>
                    <Link :href="route('auth.sport-map.index')" class="rounded-xl border border-border px-3 py-2 text-xs font-bold text-primary hover:border-air-blue hover:text-readable-accent">
                        {{ tx('Karte') }}
                    </Link>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(sportMap.routes_count) }}</p>
                        <p class="text-xs text-secondary">{{ tx('Routen') }}</p>
                    </div>
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(sportMap.tracks_count) }}</p>
                        <p class="text-xs text-secondary">{{ tx('Tracks') }}</p>
                    </div>
                    <div>
                        <p class="text-lg font-black text-primary">{{ formatNumber(sportMap.places_count) }}</p>
                        <p class="text-xs text-secondary">{{ tx('Plätze') }}</p>
                    </div>
                </div>

                <div class="mt-5 rounded-2xl border border-border p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-secondary">{{ tx('Diese Woche getrackt') }}</p>
                    <p class="mt-1 text-2xl font-black text-primary">{{ formatDistance(sportMap.week_track_distance_meters) }}</p>
                    <p class="mt-2 truncate text-xs text-secondary">
                        {{ tx('Letzte Route') }}: {{ sportMap.last_route?.title || tx('Noch keine Route') }}
                    </p>
                </div>
            </div>

            <div v-if="isWidgetVisible('files')" class="surface-card p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-violet">{{ tx('Dateien') }}</p>
                        <h2 class="mt-1 text-lg font-black text-primary">{{ tx('Speicher') }}</h2>
                    </div>
                    <Link :href="route('auth.files.index')" class="rounded-xl border border-border px-3 py-2 text-xs font-bold text-primary hover:border-air-blue hover:text-readable-accent">
                        {{ tx('Dateien') }}
                    </Link>
                </div>

                <div v-if="storage" class="mt-5">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-2xl font-black text-primary">{{ formatBytes(storage.remaining_bytes) }}</p>
                        <span class="rounded-full border border-border px-3 py-1 text-xs font-bold text-primary">{{ storage.plan_name }}</span>
                    </div>
                    <p class="mt-1 text-sm text-secondary">{{ tx('frei von') }} {{ storage.limit_gb }} GB</p>
                    <div class="mt-4 h-3 overflow-hidden rounded-full bg-inputBg">
                        <div class="h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400" :style="{ width: `${storage.used_percent}%` }"></div>
                    </div>
                    <p class="mt-2 text-xs text-secondary">{{ formatBytes(storage.used_bytes) }} {{ tx('genutzt') }} · {{ storage.used_percent }}%</p>
                </div>
                <div v-else class="mt-5 rounded-2xl border border-border p-4">
                    <p class="text-2xl font-black text-primary">{{ formatBytes(files.bytes) }}</p>
                    <p class="mt-1 text-sm text-secondary">{{ formatNumber(files.count) }} {{ tx('Dateien gespeichert') }}</p>
                </div>
            </div>

            <div v-if="isWidgetVisible('notifications')" class="surface-card p-4 sm:p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-readable-amber">{{ tx('Inbox') }}</p>
                        <h2 class="mt-1 text-lg font-black text-primary">{{ formatNumber(notifications.unread_count) }} {{ tx('ungelesen') }}</h2>
                    </div>
                    <Link :href="route('auth.notifications.index')" class="rounded-xl border border-border px-3 py-2 text-xs font-bold text-primary hover:border-air-blue hover:text-readable-accent">
                    {{ tx('Öffnen') }}
                    </Link>
                </div>

                <div v-if="notifications.latest?.length" class="mt-4 divide-y divide-border">
                    <Link
                        v-for="item in notifications.latest.slice(0, 3)"
                        :key="item.id"
                        :href="route('auth.notifications.index')"
                        class="block py-3"
                    >
                        <p class="truncate text-sm font-black" :class="item.read ? 'text-secondary' : 'text-primary'">{{ item.title }}</p>
                        <p class="mt-1 truncate text-xs text-secondary">{{ item.body || notificationTime(item.created_at) }}</p>
                    </Link>
                </div>
                <div v-else class="mt-5 rounded-2xl border border-dashed border-border p-6 text-center text-sm text-secondary">
                    {{ tx('Keine neuen Nachrichten.') }}
                </div>
            </div>
        </section>
    </div>
</template>
