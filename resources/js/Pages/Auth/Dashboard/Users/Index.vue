<script setup>
import { Head, Link, router } from '@inertiajs/vue3'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import RoleAssignmentManager from '@/Components/Auth/RoleAssignmentManager.vue'
import DeleteConfirmModal from '@/Components/Auth/DeleteConfirmModal.vue'
import { computed, ref, watch, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'

const { t, locale } = useI18n()
const paginationLabel = (label) => String(label || '')
    .replace(/<[^>]*>/g, '')
    .replace(/&laquo;/g, '«')
    .replace(/&raquo;/g, '»')
    .replace(/&amp;/g, '&')
const tx = (key, fallback, values = {}) => {
    const translated = t(key, values)
    return translated === key ? fallback : translated
}

const props = defineProps({
    canAssignRoles: Boolean,
    listAlias: { type: String, default: 'members' },
    canCreateUsers: Boolean,
    canManageSubscriptions: Boolean,
    users: {
        type: Object,
        default: () => ({
            data: [],
            links: [],
            from: null,
            to: null,
            total: 0,
        }),
    },
    filters: {
        type: Object,
        default: () => ({
            search: '',
            status: 'all',
            tab: 'users',
            inactive_search: '',
            inactive_stage: 'all',
        }),
    },
    inactiveUsers: {
        type: Object,
        default: () => ({
            data: [],
            links: [],
            from: null,
            to: null,
            total: 0,
        }),
    },
    inactiveSummary: {
        type: Object,
        default: () => ({}),
    },
    inactiveRules: {
        type: Array,
        default: () => [],
    },
    canManageInactivity: {
        type: Boolean,
        default: false,
    },
    warningsMeta: { type: Object, default: () => ({}) },
    warningCategories: { type: Array, default: () => [] },
    warnings: {
        type: Array,
        default: () => [],
    },
})

const searchQuery = ref(props.filters.search || '')
const statusFilter = ref(props.filters.status || 'all')
const activeTab = ref(props.filters.tab || 'users')
const inactiveSearch = ref(props.filters.inactive_search || '')
const inactiveStage = ref(props.filters.inactive_stage || 'all')
const warningCategoryFilter = ref(props.filters.warnings_category || 'all')
const warningSearch = ref(props.filters.warnings_q || '')
const editMember = (user) => {
    if (!user?.can_edit) return
    clearTimeout(searchTimeout)
    const filters = props.filters
    const context = activeTab.value === 'warnings'
        ? { warnings_page: props.warningsMeta.current_page, warnings_q: filters.warnings_q, warnings_category: filters.warnings_category }
        : activeTab.value === 'inactivity'
            ? { inactive_page: props.inactiveUsers.current_page, inactive_search: filters.inactive_search, inactive_stage: filters.inactive_stage }
            : { page: props.users.current_page, search: filters.search, status: filters.status }
    router.visit(route(props.listAlias + '.edit', { user: user.id, tab: activeTab.value, ...context }))
}
const showWarnings = (page = 1) => {
    clearTimeout(searchTimeout)
    router.get(route(props.listAlias + '.index'), {
        tab: 'warnings',
        warnings_page: page,
        warnings_q: warningSearch.value.trim() || undefined,
        warnings_category: warningCategoryFilter.value !== 'all' ? warningCategoryFilter.value : undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}
const showDeleteModal = ref(false)
const userToDelete = ref(null)
const sendingNoticeId = ref(null)

const createUser = () => {
    router.visit(route(props.listAlias + '.create'))
}

const clearSearch = () => {
    searchQuery.value = ''
    statusFilter.value = 'all'
}

const clearInactiveFilters = () => {
    inactiveSearch.value = ''
    inactiveStage.value = 'all'
}

let searchTimeout = null
onBeforeUnmount(() => clearTimeout(searchTimeout))
watch([searchQuery, statusFilter], ([search, status]) => {
    clearTimeout(searchTimeout)

    searchTimeout = setTimeout(() => {
        router.get(route(props.listAlias + '.index'), {
            search: search || undefined,
            status: status !== 'all' ? status : undefined,
            tab: activeTab.value,
        }, {
            preserveState: true,
            replace: true,
        })
    }, 300)
})

watch(activeTab, (tab) => {
    clearTimeout(searchTimeout)
    if (tab === 'warnings') return showWarnings()
    router.get(route(props.listAlias + '.index'), {
        tab,
        search: searchQuery.value || undefined,
        status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
        inactive_search: inactiveSearch.value || undefined,
        inactive_stage: inactiveStage.value !== 'all' ? inactiveStage.value : undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
})

watch([inactiveSearch, inactiveStage], ([search, stage]) => {
    clearTimeout(searchTimeout)

    searchTimeout = setTimeout(() => {
        router.get(route(props.listAlias + '.index'), {
            tab: 'inactivity',
            inactive_search: search || undefined,
            inactive_stage: stage !== 'all' ? stage : undefined,
        }, {
            preserveState: true,
            replace: true,
        })
    }, 300)
})

const visitPage = (url) => {
    if (!url) return

    router.visit(url, {
        preserveState: true,
        preserveScroll: true,
    })
}

const openDeleteModal = (user) => {
    if (!user.can_delete) return
    userToDelete.value = user
    showDeleteModal.value = true
}

const deletionPrompt = computed(() => {
    const user = userToDelete.value
    const target = user ? `\u2068${user.name}\u2069 (\u2066#${user.id} · ${user.email}\u2069)` : ''
    return ({
        de: ['Nutzer löschen', `${target} endgültig löschen? Diese Aktion kann nicht rückgängig gemacht werden.`],
        en: ['Delete user', `Permanently delete ${target}? This cannot be undone.`],
        fr: ['Supprimer le compte', `Supprimer définitivement ${target} ? Cette action est irréversible.`],
        ar: ['حذف المستخدم', `هل تريد حذف ${target} نهائيًا؟ لا يمكن التراجع عن هذا الإجراء.`],
    })[locale.value] || ['Delete user', `Permanently delete ${target}? This cannot be undone.`]
})

const handleDeleteConfirm = () => {
    if (userToDelete.value) {
        router.delete(route(props.listAlias + '.destroy', userToDelete.value.id))
        showDeleteModal.value = false
        userToDelete.value = null
    }
}

const handleDeleteCancel = () => {
    showDeleteModal.value = false
    userToDelete.value = null
}

const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatDate = (value) => value ? new Intl.DateTimeFormat(localeCode.value, { dateStyle: 'short', timeStyle: 'short' }).format(new Date(value)) : '-'

const inactiveCards = computed(() => [
    { label: tx('users_admin.inactivity.12', '12+ Monate'), value: props.inactiveSummary.inactive_12 || 0, tone: 'text-readable-amber' },
    { label: tx('users_admin.inactivity.18', '18+ Monate'), value: props.inactiveSummary.inactive_18 || 0, tone: 'text-readable-amber' },
    { label: tx('users_admin.inactivity.24', '24+ Monate'), value: props.inactiveSummary.inactive_24 || 0, tone: 'text-readable-red' },
    { label: tx('users_admin.inactivity.36', '36+ Monate'), value: props.inactiveSummary.inactive_36 || 0, tone: 'text-readable-red' },
    { label: tx('users_admin.inactivity.mail_failed', 'Mail-Fehler'), value: props.inactiveSummary.mail_failed || 0, tone: 'text-readable-red' },
])

const statusLabel = (user) => {
    if (user.account_status === 'suspended') {
        return user.suspended_until ? tx('users_admin.status.suspended_until', 'Gesperrt bis {date}', { date: formatDate(user.suspended_until) }) : tx('users_admin.status.suspended', 'Gesperrt')
    }

    return tx('users_admin.status.active', 'Aktiv')
}


const badgeClass = (severity) => {
    if (severity === 'high') return 'bg-error/10 text-readable-red'
    if (severity === 'medium') return 'bg-warning/10 text-readable-amber'
    return 'bg-secondary/20 text-secondary'
}

const initials = (name) => (name || '?')
    .split(' ')
    .map((part) => part[0])
    .join('')
    .slice(0, 2)
    .toUpperCase()

const stageLabel = (stage) => ({
    first: tx('users_admin.stage.first', 'Erste Mail fällig'),
    second: tx('users_admin.stage.second', 'Zweite Mail fällig'),
    scheduled: tx('users_admin.stage.scheduled', 'Profil ausblenden'),
    anonymize: tx('users_admin.stage.anonymize', 'Anonymisierung prüfen'),
    waiting: tx('users_admin.stage.waiting', 'Warten'),
    active: tx('users_admin.stage.active', 'Aktiv'),
    check: tx('users_admin.stage.check', 'Prüfen'),
}[stage] || stage)

const stageClass = (stage) => {
    if (['anonymize', 'scheduled'].includes(stage)) return 'bg-error/10 text-readable-red'
    if (['first', 'second', 'check'].includes(stage)) return 'bg-warning/10 text-readable-amber'
    return 'bg-success/10 text-readable-emerald'
}

const mailBadgeClass = (status) => {
    if (status === 'sent') return 'bg-success/10 text-readable-emerald'
    if (status === 'failed') return 'bg-error/10 text-readable-red'
    if (status === 'skipped') return 'bg-warning/10 text-readable-amber'
    return 'bg-secondary/20 text-secondary'
}

const sendInactivityNotice = (user, stage) => {
    if (sendingNoticeId.value) return
    sendingNoticeId.value = `${user.id}-${stage}`

    router.post(route('admin.members.inactivity-notice', user.id), {
        stage,
    }, {
        preserveScroll: true,
        onFinish: () => {
            sendingNoticeId.value = null
        },
    })
}
</script>

<template>
    <AppLayout>

        <Head :title="tx('users_admin.page_title', 'Nutzerverwaltung')" />

        <div class="space-y-6">
            <div class="mb-6">
                <h1 class="text-2xl font-semibold text-primary">{{ tx('users_admin.title', 'Admin Dashboard – Nutzer') }}</h1>
                <p class="mt-2 text-sm text-secondary">
                    {{ tx('users_admin.intro', 'Übersicht aller registrierten Nutzer.') }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2 rounded-lg border border-border bg-card p-3">
                <button
                    type="button"
                    @click="activeTab = 'users'"
                    class="rounded-md px-4 py-2 text-sm font-semibold transition"
                    :class="activeTab === 'users' ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary hover:bg-secondary/10 hover:text-primary'"
                >
                    {{ tx('users_admin.tabs.users', 'Nutzer') }}
                    <span class="ml-2 rounded-full bg-secondary/20 px-2 py-0.5 text-xs">{{ users.total }}</span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'warnings'"
                    class="rounded-md px-4 py-2 text-sm font-semibold transition"
                    :class="activeTab === 'warnings' ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary hover:bg-secondary/10 hover:text-primary'"
                >
                    {{ tx('users_admin.tabs.warnings', 'Warnungen') }}
                    <span class="ml-2 rounded-full bg-secondary/20 px-2 py-0.5 text-xs">{{ warningsMeta.total ?? warnings.length }}</span>
                </button>
                <button
                    type="button"
                    v-if="canManageInactivity"
                    @click="activeTab = 'inactivity'"
                    class="rounded-md px-4 py-2 text-sm font-semibold transition"
                    :class="activeTab === 'inactivity' ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary hover:bg-secondary/10 hover:text-primary'"
                >
                    {{ tx('users_admin.tabs.inactivity', 'Inaktivität & DSGVO') }}
                    <span class="ml-2 rounded-full bg-secondary/20 px-2 py-0.5 text-xs">{{ inactiveSummary.inactive_12 || 0 }}</span>
                </button>
            </div>

            <!-- Suchfeld und Aktionen -->
            <div v-if="activeTab === 'users'" class="mb-4 flex flex-wrap gap-y-2">
                <button v-if="canCreateUsers" :aria-label="tx('users_admin.actions.create', 'Nutzer anlegen')" @click="createUser"
                    class="inline-flex items-center justify-center px-4 py-2 bg-buttonPrimary text-buttonTextPrimary rounded-l-lg hover:bg-primary/90 transition">
                    <i class="las la-plus "></i>

                </button>

                <div class="relative flex-1">
                    <input data-member-search v-model="searchQuery" type="text" :placeholder="tx('users_admin.search', 'Suche nach Name oder E-Mail...')"
                        class="w-full px-4 py-2 border border-border bg-card text-primary placeholder-secondary focus:ring-1 focus:ring-bg " />
                    
                </div>
                    <select data-member-status v-model="statusFilter" class="border border-border bg-card px-4 py-2 text-primary focus:ring-1 focus:ring-bg">
                        <option value="all">{{ tx('users_admin.filters.all', 'Alle Status') }}</option>
                        <option value="active">{{ tx('users_admin.status.active', 'Aktiv') }}</option>
                        <option value="suspended">{{ tx('users_admin.status.suspended', 'Gesperrt') }}</option>
                    </select>
                    <button @click="clearSearch"
                    class="inline-flex items-center justify-center px-4 py-2 bg-buttonPrimary text-buttonTextPrimary rounded-r-lg hover:bg-primary/90 transition">
                        <i class="las la-sync"></i>
                    </button>
            </div>

            <div v-if="activeTab === 'users'" class="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
                <table class="min-w-full divide-y divide-border">
                    <thead class="bg-card">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">
                                ID</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">
                                Name</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">
                                E-Mail</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">
                                Status</th>
                            <th v-if="canManageSubscriptions" class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">
                                {{ tx('users_admin.subscriptions', 'Abos') }}</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">
                                Erstellt am</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">
                                Aktionen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-table">
                        <tr v-for="user in users.data" :key="user.id">
                            <td class="px-4 py-4 text-sm text-primary">{{ user.id }}</td>
                            <td class="px-4 py-4 text-sm text-primary">{{ user.name }}</td>
                            <td class="px-4 py-4 text-sm text-primary">{{ user.email }}</td>
                            <td class="px-4 py-4 text-sm">
                                <span
                                    class="rounded-full px-3 py-1 text-xs font-semibold"
                                    :class="user.account_status === 'suspended' ? 'bg-error/10 text-readable-red' : 'bg-success/10 text-readable-emerald'"
                                >
                                    {{ statusLabel(user) }}
                                </span>
                                <p v-if="user.suspension_reason" class="mt-1 max-w-xs truncate text-xs text-secondary">
                                    {{ user.suspension_reason }}
                                </p>
                            </td>
                            <td v-if="canManageSubscriptions" class="px-4 py-4 text-sm">
                                <ul v-if="user.subscriptions?.length" class="space-y-1">
                                    <li v-for="subscription in user.subscriptions" :key="subscription.id">
                                        <span class="text-primary">{{ subscription.plan?.name || '–' }}</span>
                                        <span class="ms-2 text-xs text-secondary">{{ tx(`subscriptions.status.${subscription.status}`, subscription.status) }}</span>
                                    </li>
                                </ul>
                                <span v-else class="text-secondary">{{ tx('users_admin.no_subscriptions', 'Kein Abo') }}</span>
                            </td>
                            <td class="px-4 py-4 text-sm text-primary">{{ formatDate(user.created_at) }}</td>
                            <td class="px-4 py-4 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <RoleAssignmentManager v-if="canAssignRoles && $page.props.auth?.user?.id !== user.id" :user-id="user.id" />
                                    <Link v-if="canManageSubscriptions"
                                        :href="`${route('admin.subscriptions.index', { user_id: user.id })}#user-subscriptions`"
                                        class="rounded border border-border px-3 py-1 text-primary hover:bg-muted">
                                        {{ tx('users_admin.actions.manage_subscriptions', 'Abos verwalten') }}
                                    </Link>
                                    <button v-if="user.can_edit" @click="editMember(user)"
                                        class="px-3 py-1 bg-primary text-buttonTextPrimary rounded hover:bg-primary/80 transition-colors">
                                        {{ tx('users_admin.actions.edit', 'Bearbeiten') }}
                                    </button>
                                    <button v-if="user.can_delete" @click="openDeleteModal(user)"
                                        class="px-3 py-1 bg-error text-buttonTextSecondary rounded hover:bg-error/80 transition-colors">
                                        {{ tx('users_admin.actions.delete', 'Löschen') }}
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="users.data.length === 0">
                            <td :colspan="canManageSubscriptions ? 7 : 6" class="px-4 py-4 text-center text-sm text-secondary">
                                {{ tx('users_admin.empty', 'Keine Nutzer gefunden.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="activeTab === 'users'" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-secondary">
                    <span v-if="users.total > 0">
                        Zeige {{ users.from }} bis {{ users.to }} von {{ users.total }} Nutzern.
                    </span>
                    <span v-else>{{ tx('users_admin_ui.no_users', 'Keine Nutzer vorhanden.') }}</span>
                </p>

                <div v-if="users.links.length > 3" class="flex flex-wrap gap-1">
                    <button
                        v-for="link in users.links"
                        :key="link.label"
                        type="button"
                        :disabled="!link.url"
                        @click="visitPage(link.url)"
                        class="min-w-10 rounded border border-border px-3 py-2 text-sm transition disabled:cursor-not-allowed disabled:opacity-50"
                        :class="link.active
                            ? 'bg-primary text-buttonTextPrimary'
                            : 'bg-card text-primary hover:bg-secondary/20'"
                    >
                        {{ paginationLabel(link.label) }}
                    </button>
                </div>
            </div>

            <section v-if="activeTab === 'warnings'" class="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
                <div class="flex flex-col gap-3 border-b border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('users_admin_ui.warning_title', 'User-Warnungen') }}</h2>
                        <p class="text-sm text-secondary">
                            Hier siehst du, welche Nutzer bereits Moderationswarnungen bekommen haben.
                        </p>
                    </div>

                    <form class="flex min-w-0 flex-wrap gap-2" @submit.prevent="showWarnings()">
                        <input v-model="warningSearch" type="search" class="min-w-0 flex-1 rounded-md border-border bg-card text-primary"
                            :aria-label="tx('users_admin.search', 'Suche')" :placeholder="tx('users_admin.search', 'Suche')" />
                        <button type="submit" class="rounded-md border border-border px-3 text-primary" :aria-label="tx('users_admin.search', 'Suche')">
                            <i class="las la-search" aria-hidden="true"></i>
                        </button>
                    </form>
                    <select
                        v-model="warningCategoryFilter"
                        :aria-label="tx('users_admin_ui.category', 'Kategorie')"
                        @change="showWarnings()"
                        class="rounded-md border border-border bg-card px-3 py-2 text-sm text-primary focus:ring-1 focus:ring-bg"
                    >
                        <option value="all">{{ tx('users_admin_ui.all_categories', 'Alle Kategorien') }}</option>
                        <option v-for="category in warningCategories" :key="category" :value="category">
                            {{ category }}
                        </option>
                    </select>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border">
                        <thead class="bg-card">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.user', 'Nutzer') }}</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.category', 'Kategorie') }}</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.severity', 'Severity') }}</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.points', 'Punkte') }}</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.reason', 'Grund') }}</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.date', 'Datum') }}</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.action', 'Aktion') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-table">
                            <tr v-for="warning in warnings" :key="warning.id">
                                <td class="px-4 py-4 text-sm text-primary">
                                    <div class="font-semibold">{{ warning.user?.name || 'Unbekannt' }}</div>
                                    <div class="text-xs text-secondary">{{ warning.user?.email || '-' }}</div>
                                    <span
                                        v-if="warning.user?.account_status === 'suspended'"
                                        class="mt-2 inline-flex rounded-full bg-error/10 px-2 py-1 text-xs font-semibold text-readable-red"
                                    >
                                        Gesperrt bis {{ formatDate(warning.user?.suspended_until) }}
                                    </span>
                                </td>
                                <td class="px-4 py-4 text-sm text-primary">
                                    <div class="flex flex-wrap gap-1">
                                        <span
                                            v-for="category in warning.flag?.categories || []"
                                            :key="`${warning.id}-${category}`"
                                            class="rounded-full bg-secondary/20 px-2 py-1 text-xs font-semibold text-secondary"
                                        >
                                            {{ category }}
                                        </span>
                                        <span v-if="!(warning.flag?.categories || []).length" class="text-secondary">-</span>
                                    </div>
                                    <div v-if="(warning.flag?.matched_terms || []).length" class="mt-2 text-xs text-secondary">
                                        Treffer: {{ warning.flag.matched_terms.join(', ') }}
                                    </div>
                                </td>
                                <td class="px-4 py-4 text-sm">
                                    <span class="rounded-full px-3 py-1 text-xs font-semibold" :class="badgeClass(warning.severity)">
                                        {{ warning.severity || '-' }}
                                    </span>
                                </td>
                                <td class="px-4 py-4 text-sm font-semibold text-primary">{{ warning.points }}</td>
                                <td class="max-w-md px-4 py-4 text-sm text-secondary">{{ warning.reason || '-' }}</td>
                                <td class="px-4 py-4 text-sm text-primary">{{ formatDate(warning.created_at) }}</td>
                                <td class="px-4 py-4 text-sm">
                                    <button
                                        v-if="warning.user?.can_edit"
                                        type="button"
                                        @click="editMember(warning.user)"
                                        class="rounded bg-primary px-3 py-1 text-buttonTextPrimary transition-colors hover:bg-primary/80"
                                    >
                                        Bearbeiten
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="warnings.length === 0">
                                <td colspan="7" class="px-4 py-8 text-center text-sm text-secondary">
                                    Keine Warnungen gefunden.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="warningsMeta.last_page > 1" class="flex flex-wrap items-center justify-center gap-3 p-3 text-primary">
                    <button type="button" class="min-h-11 min-w-11 rounded border border-border disabled:opacity-50"
                        :disabled="warningsMeta.current_page <= 1" :aria-label="String(warningsMeta.current_page - 1)"
                        @click="showWarnings(warningsMeta.current_page - 1)">‹</button>
                    <span>{{ warningsMeta.current_page }} / {{ warningsMeta.last_page }} · {{ warningsMeta.total }}</span>
                    <button type="button" class="min-h-11 min-w-11 rounded border border-border disabled:opacity-50"
                        :disabled="warningsMeta.current_page >= warningsMeta.last_page" :aria-label="String(warningsMeta.current_page + 1)"
                        @click="showWarnings(warningsMeta.current_page + 1)">›</button>
                </div>
            </section>

            <section v-if="activeTab === 'inactivity' && canManageInactivity" class="space-y-4">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <article
                        v-for="card in inactiveCards"
                        :key="card.label"
                        class="rounded-lg border border-border bg-card p-4"
                    >
                        <p class="text-xs font-semibold uppercase text-secondary">{{ card.label }}</p>
                        <p class="mt-2 text-2xl font-bold" :class="card.tone">{{ card.value }}</p>
                    </article>
                </div>

                <section class="rounded-lg border border-border bg-card p-5">
                    <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-primary">{{ tx('users_admin_ui.rules', 'Regeln') }}</h2>
                            <p class="text-sm text-secondary">
                                Diese Regeln gelten für die automatische Prüfung und deine manuelle Kontrolle.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="rounded-md border border-border bg-inputBg px-4 py-2 text-sm font-semibold text-primary transition hover:bg-muted"
                            @click="router.visit(route('admin.mail-center.index', { type: 'inactive_account.first' }))"
                        >
                            Mail-Zentrale öffnen
                        </button>
                    </div>

                    <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-5">
                        <article
                            v-for="rule in inactiveRules"
                            :key="rule.month"
                            class="rounded-lg border border-border bg-inputBg p-4"
                        >
                            <p class="text-xs font-bold uppercase text-readable-accent">{{ rule.month }}</p>
                            <h3 class="mt-2 text-sm font-semibold text-primary">{{ rule.title }}</h3>
                            <p class="mt-2 text-xs leading-5 text-secondary">{{ rule.description }}</p>
                        </article>
                    </div>
                </section>

                <section class="overflow-hidden rounded-lg border border-border bg-card shadow-sm">
                    <div class="grid gap-3 border-b border-border p-4 lg:grid-cols-[1fr_220px_auto]">
                        <div class="relative">
                            <i class="las la-search absolute left-3 top-1/2 -translate-y-1/2 text-lg text-secondary"></i>
                            <input
                                v-model="inactiveSearch" data-inactive-search
                                type="search"
                                class="w-full rounded-md border border-border bg-inputBg py-2 pl-10 pr-3 text-sm text-primary placeholder-secondary focus:border-buttonPrimary focus:ring-1 focus:ring-buttonPrimary"
                                :placeholder="tx('users_admin_ui.inactive_search', 'Name oder E-Mail suchen')"
                            />
                        </div>

                        <select
                            v-model="inactiveStage" data-inactive-stage
                            class="rounded-md border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:ring-1 focus:ring-buttonPrimary"
                        >
                            <option value="all">{{ tx('users_admin_ui.all_users', 'Alle Nutzer') }}</option>
                            <option value="12">{{ tx('users_admin_ui.inactive_12', '12+ Monate inaktiv') }}</option>
                            <option value="18">{{ tx('users_admin_ui.inactive_18', '18+ Monate inaktiv') }}</option>
                            <option value="24">{{ tx('users_admin_ui.inactive_24', '24+ Monate inaktiv') }}</option>
                            <option value="36">{{ tx('users_admin_ui.inactive_36', '36+ Monate inaktiv') }}</option>
                            <option value="mail_failed">{{ tx('users_admin_ui.mail_failed', 'Mail fehlgeschlagen') }}</option>
                        </select>

                        <button
                            type="button"
                            class="rounded-md border border-border bg-inputBg px-4 py-2 text-sm font-semibold text-primary transition hover:bg-muted"
                            @click="clearInactiveFilters"
                        >
                            Zurücksetzen
                        </button>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-border">
                            <thead class="bg-card">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.user', 'Nutzer') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.last_login', 'Letzter Login') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.privacy_status', 'DSGVO-Status') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.mail_status', 'Mailstatus') }}</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-primary">{{ tx('users_admin_ui.action', 'Aktionen') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border bg-table">
                                <tr v-for="user in inactiveUsers.data" :key="user.id">
                                    <td class="px-4 py-4">
                                        <div class="flex items-center gap-3">
                                            <img
                                                v-if="user.profile_photo_url"
                                                :src="user.profile_photo_url"
                                                :alt="user.name"
                                                class="h-10 w-10 rounded-full object-cover"
                                            />
                                            <div
                                                v-else
                                                class="flex h-10 w-10 items-center justify-center rounded-full bg-buttonPrimary text-sm font-bold text-buttonTextPrimary"
                                            >
                                                {{ initials(user.name) }}
                                            </div>
                                            <div>
                                                <p class="font-semibold text-primary">{{ user.name }}</p>
                                                <p class="text-xs text-secondary">{{ user.email }}</p>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="px-4 py-4 text-sm text-primary">
                                        <p>{{ user.last_login_at || user.last_seen_at || '-' }}</p>
                                        <p class="mt-1 text-xs text-secondary">
                                            {{ user.inactive_days ?? '-' }} Tage inaktiv
                                        </p>
                                    </td>

                                    <td class="px-4 py-4 text-sm">
                                        <span class="rounded-full px-3 py-1 text-xs font-semibold" :class="stageClass(user.recommended_stage)">
                                            {{ stageLabel(user.recommended_stage) }}
                                        </span>
                                        <p class="mt-2 text-xs text-secondary">
                                            Datenschutz: {{ user.privacy_status }} · Profil: {{ user.profile_visibility }}
                                        </p>
                                        <p v-if="user.deletion_scheduled_at" class="mt-1 text-xs text-readable-red">
                                            Anonymisierung geplant: {{ user.deletion_scheduled_at }}
                                        </p>
                                    </td>

                                    <td class="px-4 py-4 text-sm">
                                        <div class="space-y-1 text-xs text-secondary">
                                            <p>12M: {{ user.first_warning_sent_at || 'nicht gesendet' }}</p>
                                            <p>18M: {{ user.second_warning_sent_at || 'nicht gesendet' }}</p>
                                        </div>
                                        <div v-if="user.last_mail" class="mt-2">
                                            <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="mailBadgeClass(user.last_mail.status)">
                                                {{ user.last_mail.status }}
                                            </span>
                                            <p class="mt-1 max-w-xs truncate text-xs text-secondary">
                                                {{ user.last_mail.type }} · {{ user.last_mail.created_at }}
                                            </p>
                                            <p v-if="user.last_mail.error_message" class="mt-1 max-w-xs truncate text-xs text-readable-red">
                                                {{ user.last_mail.error_message }}
                                            </p>
                                        </div>
                                    </td>

                                    <td class="px-4 py-4">
                                        <div class="flex flex-wrap gap-2">
                                            <button
                                                type="button"
                                                class="rounded-md border border-border bg-inputBg px-3 py-2 text-xs font-semibold text-primary transition hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
                                                :disabled="!!sendingNoticeId"
                                                @click="sendInactivityNotice(user, 'first')"
                                            >
                                                12M-Mail
                                            </button>
                                            <button v-if="user.can_edit" type="button"
                                                class="rounded-md border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-muted"
                                                @click="editMember(user)">
                                                {{ tx('users_admin.actions.edit', 'Bearbeiten') }}
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-md border border-border bg-inputBg px-3 py-2 text-xs font-semibold text-primary transition hover:bg-muted disabled:cursor-not-allowed disabled:opacity-60"
                                                :disabled="!!sendingNoticeId"
                                                @click="sendInactivityNotice(user, 'second')"
                                            >
                                                18M-Mail
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-md border border-error/40 bg-error/10 px-3 py-2 text-xs font-semibold text-readable-red transition hover:bg-error/20 disabled:cursor-not-allowed disabled:opacity-60"
                                                :disabled="!!sendingNoticeId"
                                                @click="sendInactivityNotice(user, 'scheduled')"
                                            >
                                                24M-Hinweis
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="inactiveUsers.data.length === 0">
                                    <td colspan="5" class="px-4 py-8 text-center text-sm text-secondary">
                                        Keine passenden Nutzer gefunden.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-col gap-3 border-t border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                        <p class="text-sm text-secondary">
                            <span v-if="inactiveUsers.total > 0">
                                Zeige {{ inactiveUsers.from }} bis {{ inactiveUsers.to }} von {{ inactiveUsers.total }} Nutzern.
                            </span>
                            <span v-else>{{ tx('users_admin_ui.no_users', 'Keine Nutzer vorhanden.') }}</span>
                        </p>

                        <div v-if="inactiveUsers.links.length > 3" class="flex flex-wrap gap-1">
                            <button
                                v-for="link in inactiveUsers.links"
                                :key="link.label"
                                type="button"
                                :disabled="!link.url"
                                @click="visitPage(link.url)"
                                class="min-w-10 rounded border border-border px-3 py-2 text-sm transition disabled:cursor-not-allowed disabled:opacity-50"
                                :class="link.active
                                    ? 'bg-primary text-buttonTextPrimary'
                                    : 'bg-card text-primary hover:bg-secondary/20'"
                            >
                                {{ paginationLabel(link.label) }}
                            </button>
                        </div>
                    </div>
                </section>
            </section>
        </div>

        <DeleteConfirmModal
            :show="showDeleteModal"
            :title="deletionPrompt[0]"
            :message="deletionPrompt[1]"
            confirm-text="delete"
            @confirm="handleDeleteConfirm"
            @cancel="handleDeleteCancel"
        />
    </AppLayout>
</template>
