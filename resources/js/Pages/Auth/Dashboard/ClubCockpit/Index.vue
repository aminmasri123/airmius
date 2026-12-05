<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { usePermissions } from '@/composables/usePermissions'

defineOptions({ layout: AppLayout })

const props = defineProps({
    clubs: { type: Array, default: () => [] },
})

const page = usePage()
const { t } = useI18n()
const { can } = usePermissions()
const queryParams = new URLSearchParams(String(page.url || '').split('?')[1] || '')
const requestedClubId = Number(queryParams.get('club_id') || 0)
const selectedClubId = ref(props.clubs.some((club) => Number(club.id) === requestedClubId) ? requestedClubId : (props.clubs[0]?.id || null))

watch(() => props.clubs, (clubs) => {
    if (!clubs.some((club) => club.id === selectedClubId.value)) {
        selectedClubId.value = clubs[0]?.id || null
    }
})

const selectedClub = computed(() => props.clubs.find((club) => club.id === selectedClubId.value) || props.clubs[0] || null)
const subscriptionStatuses = { active: 'Aktiv', trialing: 'Testphase', past_due: 'Zahlung überfällig', cancelled: 'Gekündigt', cancels_at_period_end: 'Kündigung zum Laufzeitende', expired: 'Abgelaufen' }
const volunteerCandidates = ref([])
const volunteerCandidatesLoading = ref(false)
const volunteerCandidatesError = ref('')
const selectedVolunteerCandidate = ref(null)
let volunteerRequestId = 0
watch(selectedClubId, async (clubId) => {
    const requestId = ++volunteerRequestId
    volunteerCandidates.value = []
    selectedVolunteerCandidate.value = null
    volunteerCandidatesError.value = ''
    if (!selectedClub.value?.can_manage_candidates) return
    volunteerCandidatesLoading.value = true
    try {
        const response = await window.axios.get(`/api/v1/clubs/${clubId}/volunteer-candidates`)
        if (requestId === volunteerRequestId) volunteerCandidates.value = response.data?.data || []
    } catch {
        if (requestId === volunteerRequestId) volunteerCandidatesError.value = 'Kandidaten konnten nicht geladen werden.'
    } finally {
        if (requestId === volunteerRequestId) volunteerCandidatesLoading.value = false
    }
}, { immediate: true })
const onboarding = computed(() => selectedClub.value?.onboarding || null)
const openSetupSteps = computed(() => (onboarding.value?.steps || []).filter((step) => !step.done))
const setupExpanded = ref(false)
const setupStorageKey = computed(() => 'club-setup:' + (page.props.auth?.user?.id || 'user') + ':' + selectedClubId.value)
watch(setupStorageKey, (key) => {
    try { setupExpanded.value = typeof window !== 'undefined' && window.localStorage.getItem(key) === 'open' }
    catch { setupExpanded.value = false }
}, { immediate: true })
const toggleSetup = () => {
    setupExpanded.value = !setupExpanded.value
    try { window.localStorage.setItem(setupStorageKey.value, setupExpanded.value ? 'open' : 'closed') } catch { /* Optional display preference. */ }
}
const locale = computed(() => page.props.locale || 'de')
const currency = computed(() => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }))
const numberFormat = computed(() => new Intl.NumberFormat(locale.value))
const clubTasks = ref([])
const clubTaskMeta = ref({ members: [], teams: [] })
const clubTasksLoading = ref(false)
const clubTasksSaving = ref(false)
const clubTaskError = ref('')
const clubTaskScope = ref('all')
const showAllClubTasks = ref(queryParams.get('task_scope') === 'all')
const clubTaskDraft = ref({ title: '', description: '', priority: 'normal', status: 'open', visibility: 'club', assignment_mode: 'single', participant_ids: [], team_id: '', due_at: '', checklist_text: '', attachment_links_text: '' })
const clubTaskDraftFiles = ref([])
const clubTaskComments = ref({})
const activeCockpitView = computed(() => {
    const panel = new URLSearchParams(String(page.url || '').split('?')[1] || '').get('panel')

    return ['tasks', 'calendar', 'setup'].includes(panel) ? panel : 'overview'
})
const activeWorkPanel = computed(() => activeCockpitView.value === 'calendar' ? 'calendar' : 'tasks')
const cockpitViews = [
    { key: 'overview', label: 'Übersicht', icon: 'las la-th-large' },
    { key: 'tasks', label: 'To-dos', icon: 'las la-tasks' },
    { key: 'calendar', label: 'Kalender', icon: 'las la-calendar-alt' },
    { key: 'setup', label: 'clubCockpitSetup.navigation', icon: 'las la-cog' },
]
watch(() => page.url, (url) => {
    const params = new URLSearchParams(String(url || '').split('?')[1] || '')
    const clubId = Number(params.get('club_id') || 0)
    selectedClubId.value = props.clubs.find((club) => Number(club.id) === clubId)?.id || props.clubs[0]?.id || null
    showAllClubTasks.value = params.get('task_scope') === 'all'
})
const selectCockpitView = (view) => {
    const url = new URL(page.url, window.location.origin)
    if (view === 'overview') url.searchParams.delete('panel')
    else url.searchParams.set('panel', view)
    if (selectedClubId.value) url.searchParams.set('club_id', selectedClubId.value)
    if (view === 'tasks' && showAllClubTasks.value) url.searchParams.set('task_scope', 'all')
    else url.searchParams.delete('task_scope')
    router.push({ url: `${url.pathname}${url.search}${url.hash}`, preserveState: true, preserveScroll: false })
}
const selectWorkPanel = (panel) => selectCockpitView(panel)
const clubCalendarView = ref('week')
const clubCalendarCursor = ref(new Date())

watch(() => clubTaskDraft.value.participant_ids, (ids) => {
    if ((ids || []).length > 1 && clubTaskDraft.value.assignment_mode === 'single') {
        clubTaskDraft.value.assignment_mode = 'shared_all'
    }
}, { deep: true })

watch(() => clubTaskDraft.value.assignment_mode, (mode) => {
    if (mode === 'single' && clubTaskDraft.value.participant_ids.length > 1) {
        clubTaskDraft.value.participant_ids = clubTaskDraft.value.participant_ids.slice(0, 1)
    }
})

const formatMoney = (value) => currency.value.format(Number(value || 0))
const formatNumber = (value) => numberFormat.value.format(Number(value || 0))
const formatBytes = (bytes) => {
    const value = Number(bytes || 0)

    if (value < 1024 * 1024) return `${Math.round(value / 1024)} KB`
    if (value < 1024 * 1024 * 1024) return `${(value / 1024 / 1024).toFixed(1)} MB`

    return `${(value / 1024 / 1024 / 1024).toFixed(2)} GB`
}
const formatDateTime = (value) => {
    if (!value) return t('Noch kein Termin')

    return new Intl.DateTimeFormat(locale.value, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value))
}
const formatDate = (value) => {
    if (!value) return ''

    return new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(value instanceof Date ? value : new Date(`${value}T00:00:00`))
}

const statCards = computed(() => {
    const stats = selectedClub.value?.stats || {}

    return [
        { key: 'members', label: 'Mitglieder', value: `${formatNumber(stats.members)} / ${stats.member_limit ? formatNumber(stats.member_limit) : t('Unbegrenzt')}`, icon: 'las la-users', tone: 'from-sky-500/20 to-sky-500/5' },
        { key: 'teams', label: 'Teams', value: `${formatNumber(stats.teams)} / ${stats.team_limit ? formatNumber(stats.team_limit) : t('Unbegrenzt')}`, icon: 'las la-sitemap', tone: 'from-emerald-500/20 to-emerald-500/5' },
        { key: 'open', label: 'Offene Beträge', value: formatMoney(stats.open_invoice_amount), sub: t('{count} offene Rechnungen', { count: formatNumber(stats.open_invoice_count) }), icon: 'las la-file-invoice-dollar', tone: 'from-amber-500/20 to-amber-500/5' },
        { key: 'requests', label: 'Anfragen', value: formatNumber(stats.pending_requests), sub: t('Mitgliedschaft und Teams'), icon: 'las la-user-check', tone: 'from-violet-500/20 to-violet-500/5' },
        { key: 'events', label: 'Nächste Termine', value: formatNumber(stats.upcoming_events), sub: t('Geplante Vereins- und Teamtermine'), icon: 'las la-calendar-check', tone: 'from-cyan-500/20 to-cyan-500/5' },
        { key: 'storage', label: 'Speicher', value: stats.storage_gb ? `${formatBytes(stats.storage_bytes)} / ${formatNumber(stats.storage_gb)} GB` : formatBytes(stats.storage_bytes), sub: stats.storage_gb ? t('Verwendet / Planlimit') : t('Plan ohne festes Limit'), icon: 'las la-database', tone: 'from-rose-500/20 to-rose-500/5' },
    ]
})

const actionText = {
    requests: {
        title: 'Anfragen prüfen',
        description: 'Offene Mitglieds- oder Teambeitritte sauber entscheiden.',
    },
    billing: {
        title: 'Rechnungen klären',
        description: 'Offene Beiträge prüfen, Zahlung erfassen oder erinnern.',
    },
    sepa: {
        title: 'SEPA vervollständigen',
        description: 'Mandate und IBANs für automatische Abbuchungen nachziehen.',
    },
    structure: {
        title: 'Vereinsstruktur pflegen',
        description: 'Teams, Rollen und Vereinsdaten aktuell halten.',
    },
    events: {
        title: 'Termine steuern',
        description: 'Trainings, Spiele und Meetings im Blick behalten.',
    },
}

const taskStatusLabels = {
    open: 'Offen',
    read: 'Gelesen',
    in_progress: 'In Arbeit',
    waiting: 'Wartet',
    done: 'Erledigt',
}

const taskPriorityLabels = {
    low: 'Niedrig',
    normal: 'Normal',
    high: 'Hoch',
    urgent: 'Dringend',
}

const taskRelationshipLabels = {
    creator: 'Von mir erstellt',
    assigned: 'Mir zugewiesen',
    shared: 'Mit mir geteilt',
    team: 'Aufgabe meines Teams',
    club: 'Vereinsaufgabe',
}

const taskAssignmentModeLabels = {
    single: 'Direkt zuweisen',
    shared_all: 'Gemeinsam erledigen',
    open_claim: 'Offene Übernahme',
}

const taskActivityLabels = {
    created: 'Aufgabe erstellt',
    updated: 'Aufgabe bearbeitet',
    status_changed: 'Status geändert',
    progress_changed: 'Persönlichen Fortschritt geändert',
    assignment_accepted: 'Aufgabe angenommen',
    assignment_declined: 'Aufgabe abgelehnt',
    left: 'Aufgabe verlassen',
    commented: 'Kommentar geschrieben',
    attachments_added: 'Anhang hinzugefügt',
    attachment_removed: 'Anhang entfernt',
}

const taskResponsibleNames = (task) => {
    if (task.assignee?.name) return task.assignee.name

    return (task.participants || [])
        .map((member) => member.name)
        .filter(Boolean)
        .join(', ')
}

const scopedClubTasks = computed(() => clubTasks.value.filter((task) => {
    if (clubTaskScope.value === 'all') return true
    if (clubTaskScope.value === 'personal') return ['personal', 'shared'].includes(task.visibility)

    return task.visibility === clubTaskScope.value
}))
const openClubTasks = computed(() => scopedClubTasks.value.filter((task) => task.status !== 'done'))
const doneClubTasks = computed(() => scopedClubTasks.value.filter((task) => task.status === 'done'))
const clubCalendarItems = computed(() => [
    ...clubTasks.value
        .filter((task) => task.due_at)
        .map((task) => ({
            id: `task-${task.id}`,
            type: 'task',
            title: task.title,
            date: new Date(`${task.due_at}T00:00:00`),
            label: t('Aufgabe'),
            icon: 'las la-check-circle',
        })),
    ...(clubTaskMeta.value.calendar_events || [])
        .filter((event) => event.start_time)
        .map((event) => ({
            id: `event-${event.id}`,
            type: 'event',
            title: event.title,
            date: new Date(event.start_time),
            label: t('Termin'),
            icon: 'las la-calendar-check',
        })),
].filter((item) => !Number.isNaN(item.date.getTime())).sort((a, b) => a.date - b.date))

const calendarBuckets = computed(() => {
    if (clubCalendarView.value === 'year') {
        return Array.from({ length: 12 }, (_, index) => {
            const date = new Date(clubCalendarCursor.value.getFullYear(), index, 1)
            return {
                key: `${date.getFullYear()}-${index + 1}`,
                label: new Intl.DateTimeFormat(locale.value, { month: 'long', year: 'numeric' }).format(date),
                items: clubCalendarItems.value.filter((item) => item.date.getFullYear() === date.getFullYear() && item.date.getMonth() === index),
            }
        })
    }

    const days = clubCalendarView.value === 'day'
        ? [startOfDay(clubCalendarCursor.value)]
        : clubCalendarView.value === 'month'
            ? monthDays(clubCalendarCursor.value)
            : weekDays(clubCalendarCursor.value)
    return days.map((date) => ({
        key: date.toISOString(),
        label: new Intl.DateTimeFormat(locale.value, { dateStyle: 'full' }).format(date),
        items: clubCalendarItems.value.filter((item) => sameDay(item.date, date)),
    }))
})
const expandedCalendarBuckets = ref([])
const visibleCalendarItems = (bucket) => expandedCalendarBuckets.value.includes(bucket.key)
    ? bucket.items
    : bucket.items.slice(0, 8)
const toggleCalendarBucket = (key) => {
    expandedCalendarBuckets.value = expandedCalendarBuckets.value.includes(key)
        ? expandedCalendarBuckets.value.filter((item) => item !== key)
        : [...expandedCalendarBuckets.value, key]
}

const calendarTitle = computed(() => {
    if (clubCalendarView.value === 'year') return `${clubCalendarCursor.value.getFullYear()}`
    if (clubCalendarView.value === 'month') return new Intl.DateTimeFormat(locale.value, { month: 'long', year: 'numeric' }).format(clubCalendarCursor.value)
    if (clubCalendarView.value === 'day') return new Intl.DateTimeFormat(locale.value, { dateStyle: 'full' }).format(clubCalendarCursor.value)
    const days = weekDays(clubCalendarCursor.value)
    const format = new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' })
    return `${format.format(days[0])} - ${format.format(days[6])}`
})

watch([selectedClubId, showAllClubTasks], () => {
    loadClubTasks()
}, { immediate: true })

async function loadClubTasks() {
    if (!selectedClubId.value) return
    clubTasksLoading.value = true
    clubTaskError.value = ''
    try {
        const response = await window.axios.get(showAllClubTasks.value ? '/api/v1/tasks' : `/api/v1/clubs/${selectedClubId.value}/tasks`)
        clubTasks.value = response.data.data || []
        if (showAllClubTasks.value) {
            const clubResponse = await window.axios.get(`/api/v1/clubs/${selectedClubId.value}/tasks`)
            clubTaskMeta.value = clubResponse.data.meta || { members: [], teams: [] }
        } else {
            clubTaskMeta.value = response.data.meta || { members: [], teams: [] }
        }
    } catch (error) {
        clubTaskError.value = error?.response?.data?.message || t('Aufgaben konnten nicht geladen werden.')
    } finally {
        clubTasksLoading.value = false
    }
}

function startOfDay(value) {
    return new Date(value.getFullYear(), value.getMonth(), value.getDate())
}

function sameDay(a, b) {
    return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate()
}

function weekDays(value) {
    const start = startOfDay(value)
    const day = start.getDay() || 7
    start.setDate(start.getDate() - day + 1)
    return Array.from({ length: 7 }, (_, index) => {
        const date = new Date(start)
        date.setDate(start.getDate() + index)
        return date
    })
}

function monthDays(value) {
    const count = new Date(value.getFullYear(), value.getMonth() + 1, 0).getDate()
    return Array.from({ length: count }, (_, index) => new Date(value.getFullYear(), value.getMonth(), index + 1))
}

function moveClubCalendar(delta) {
    const next = startOfDay(clubCalendarCursor.value)
    if (clubCalendarView.value === 'day') next.setDate(next.getDate() + delta)
    if (clubCalendarView.value === 'week') next.setDate(next.getDate() + (delta * 7))
    if (clubCalendarView.value === 'month' || clubCalendarView.value === 'year') {
        const day = next.getDate()
        next.setDate(1)
        next.setMonth(next.getMonth() + delta * (clubCalendarView.value === 'year' ? 12 : 1))
        const lastDay = new Date(next.getFullYear(), next.getMonth() + 1, 0).getDate()
        next.setDate(Math.min(day, lastDay))
    }
    clubCalendarCursor.value = next
}

function resetTaskDraft() {
    clubTaskDraft.value = { title: '', description: '', priority: 'normal', status: 'open', visibility: 'club', assignment_mode: 'single', participant_ids: [], team_id: '', due_at: '', checklist_text: '', attachment_links_text: '' }
    clubTaskDraftFiles.value = []
}

function checklistFromText(value) {
    return String(value || '')
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
        .map((line) => {
            const done = line.startsWith('[x]') || line.startsWith('[X]')

            return { title: line.replace(/^\[[ xX]\]\s*/, '').trim(), done }
        })
        .filter((item) => item.title)
}

function linksFromText(value) {
    return String(value || '')
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
        .map((line) => {
            const separator = line.indexOf('|')

            return separator > 0
                ? { title: line.slice(0, separator).trim(), url: line.slice(separator + 1).trim() }
                : { url: line }
        })
        .filter((item) => item.url)
}

function updateTaskDraftFiles(event) {
    clubTaskDraftFiles.value = Array.from(event.target.files || [])
}

async function createClubTask() {
    if (!selectedClubId.value || !clubTaskDraft.value.title.trim()) return
    clubTasksSaving.value = true
    try {
        const participantIds = (clubTaskDraft.value.participant_ids || []).map((id) => Number(id)).filter(Boolean)
        const payload = {
            title: clubTaskDraft.value.title.trim(),
            description: clubTaskDraft.value.description.trim(),
            priority: clubTaskDraft.value.priority,
            status: clubTaskDraft.value.status,
            visibility: clubTaskDraft.value.visibility,
            assignment_mode: clubTaskDraft.value.assignment_mode,
            assigned_to: clubTaskDraft.value.assignment_mode === 'single' && participantIds.length === 1 ? participantIds[0] : null,
            team_id: clubTaskDraft.value.team_id || null,
            due_at: clubTaskDraft.value.due_at || null,
            participant_ids: participantIds,
            checklist: checklistFromText(clubTaskDraft.value.checklist_text),
            attachment_links: linksFromText(clubTaskDraft.value.attachment_links_text),
        }
        const response = await window.axios.post(`/api/v1/clubs/${selectedClubId.value}/tasks`, payload)
        if (clubTaskDraftFiles.value.length) {
            const form = new FormData()
            clubTaskDraftFiles.value.forEach((file) => form.append('attachments[]', file))
            await window.axios.post(`/api/v1/clubs/${selectedClubId.value}/tasks/${response.data.data.id}/attachments`, form, { headers: { 'Content-Type': 'multipart/form-data' } })
            await loadClubTasks()
        } else {
            clubTasks.value = [response.data.data, ...clubTasks.value]
        }
        resetTaskDraft()
    } catch (error) {
        clubTaskError.value = error?.response?.data?.message || t('Aufgabe konnte nicht gespeichert werden.')
    } finally {
        clubTasksSaving.value = false
    }
}

async function updateClubTask(task, payload) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!clubId) return
    clubTasksSaving.value = true
    try {
        const personalProgress = task.can_update_progress && Object.keys(payload).length === 1 && payload.status
        const response = await window.axios.put(
            personalProgress ? `/api/v1/clubs/${clubId}/tasks/${task.id}/progress` : `/api/v1/clubs/${clubId}/tasks/${task.id}`,
            payload,
        )
        clubTasks.value = clubTasks.value.map((item) => item.id === task.id ? response.data.data : item)
    } catch (error) {
        clubTaskError.value = error?.response?.data?.message || t('Aufgabe konnte nicht aktualisiert werden.')
    } finally {
        clubTasksSaving.value = false
    }
}

async function respondToClubTaskAssignment(task, accepted) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!clubId) return
    clubTasksSaving.value = true
    try {
        const action = accepted ? 'accept' : 'decline'
        const response = await window.axios.post(`/api/v1/clubs/${clubId}/tasks/${task.id}/assignment/${action}`)
        if (accepted) {
            clubTasks.value = clubTasks.value.map((item) => item.id === task.id ? response.data.data : item)
        } else {
            clubTasks.value = clubTasks.value.filter((item) => item.id !== task.id)
        }
    } catch (error) {
        clubTaskError.value = error?.response?.data?.message || t('Antwort konnte nicht gespeichert werden.')
    } finally {
        clubTasksSaving.value = false
    }
}

async function addClubTaskComment(task) {
    const body = String(clubTaskComments.value[task.id] || '').trim()
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!body || !clubId) return
    clubTasksSaving.value = true
    try {
        await window.axios.post(`/api/v1/clubs/${clubId}/tasks/${task.id}/comments`, { body })
        clubTaskComments.value = { ...clubTaskComments.value, [task.id]: '' }
        await loadClubTasks()
    } catch (error) {
        clubTaskError.value = error?.response?.data?.message || t('Kommentar konnte nicht gespeichert werden.')
    } finally {
        clubTasksSaving.value = false
    }
}

async function uploadClubTaskAttachments(task, event) {
    const files = Array.from(event.target.files || [])
    event.target.value = ''
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!files.length || !clubId) return
    const form = new FormData()
    files.forEach((file) => form.append('attachments[]', file))
    clubTasksSaving.value = true
    try {
        await window.axios.post(`/api/v1/clubs/${clubId}/tasks/${task.id}/attachments`, form, { headers: { 'Content-Type': 'multipart/form-data' } })
        await loadClubTasks()
    } catch (error) {
        clubTaskError.value = error?.response?.data?.message || t('Anhang konnte nicht hochgeladen werden.')
    } finally {
        clubTasksSaving.value = false
    }
}
</script>

<template>
    <Head :title="t('Vereins-Cockpit')" />

    <div class="space-y-5">
        <section class="surface-card overflow-hidden">
            <div class="grid gap-3 p-4 lg:grid-cols-[1fr_280px] lg:items-center">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">{{ t('Vereinsführung') }}</p>
                    <h1 class="mt-1 text-xl font-bold text-primary md:text-2xl">
                        {{ activeCockpitView === 'tasks' ? t('To-dos') : activeCockpitView === 'calendar' ? t('Kalender') : activeCockpitView === 'setup' ? t('clubCockpitSetup.navigation') : t('Vereins-Cockpit') }}
                    </h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-secondary">
                        {{ activeCockpitView === 'tasks'
                            ? t('Aufgaben erstellen, Verantwortliche festlegen und Fortschritt gemeinsam verfolgen.')
                            : activeCockpitView === 'calendar'
                                ? t('Termine und Fristen des Vereins übersichtlich planen und prüfen.')
                                : t('Alle wichtigen Vereinssignale an einem Ort: Anfragen, Beiträge, Termine, Speicher und nächste Aufgaben.') }}
                    </p>
                </div>

                <label v-if="clubs.length > 1" class="block">
                    <span class="mb-2 block text-xs font-bold uppercase text-secondary">{{ t('Verein') }}</span>
                    <select v-model="selectedClubId" class="w-full rounded-lg border-border bg-inputBg text-sm font-semibold text-primary">
                        <option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option>
                    </select>
                </label>
            </div>

            <div v-if="selectedClub && activeCockpitView === 'overview'" class="border-t border-border px-4 py-2">
                <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h2 class="text-lg font-bold text-primary">{{ selectedClub.name }}</h2>
                        <p class="text-sm text-secondary">
                            {{ t('Aktueller Plan') }}: {{ selectedClub.plan?.name || t('Free') }}
                            <span v-if="selectedClub.subscription_term?.status"> · {{ t(subscriptionStatuses[selectedClub.subscription_term.status] || selectedClub.subscription_term.status) }}</span>
                        </p>
                        <p v-if="selectedClub.subscription_term?.period_end" class="text-sm text-secondary">
                            {{ t('Aktueller Zeitraum endet') }} · {{ formatDate(selectedClub.subscription_term.period_end) }}
                        </p>
                        <p v-if="selectedClub.subscription_term?.cancels_at" class="text-sm text-secondary">
                            {{ t('Gekündigt zum') }} {{ formatDate(selectedClub.subscription_term.cancels_at) }}
                        </p>
                    </div>
                    <Link
                        v-if="selectedClub.can_open_shop"
                        :href="route('auth.club-shop', selectedClub.id)"
                        class="rounded-lg border border-border px-4 py-2 font-bold"
                    >{{ t('Shop-Verwaltung') }}</Link>
                    <Link
                        v-if="selectedClub.can_manage_advertising || selectedClub.can_request_website"
                        :href="route('auth.commerce.index', {
                            tab: selectedClub.can_manage_advertising ? 'ads' : 'websites',
                            club_id: selectedClub.id,
                            workspace: 'club',
                        })"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-bold text-primary transition hover:border-borderHover"
                    >
                        <i class="las la-bullhorn"></i>
                        {{ t('Kampagnen & Aufträge') }}
                    </Link>
                    <Link
                        :href="route('guest.pricing', { audience: 'verein', club_id: selectedClub.id })"
                        class="inline-flex items-center justify-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-bold text-primary transition hover:border-borderHover"
                    >
                        <i class="las la-rocket"></i>
                        {{ selectedClub.can_book_shop ? t('Verein Komplett · 39 € pro Monat') : selectedClub.locked ? t('Club-Plan aktivieren') : t('Plan prüfen') }}
                    </Link>
                </div>
            </div>
        </section>

        <nav
            v-if="selectedClub"
            class="surface-card sticky top-16 z-30 flex gap-2 overflow-x-auto p-2 shadow-sm"
            :aria-label="t('Vereins-Cockpit Bereiche')"
        >
            <button
                v-for="view in cockpitViews"
                :key="view.key"
                type="button"
                :aria-current="activeCockpitView === view.key ? 'page' : undefined"
                :class="[
                    'inline-flex min-h-11 min-w-max flex-1 items-center justify-center gap-2 rounded-lg px-4 text-sm font-bold transition',
                    activeCockpitView === view.key ? 'bg-buttonPrimary text-buttonTextPrimary shadow-sm' : 'text-secondary hover:bg-inputBg hover:text-primary',
                ]"
                @click="selectCockpitView(view.key)"
            >
                <i :class="[view.icon, 'text-lg']" aria-hidden="true"></i>
                {{ t(view.label) }}
            </button>
        </nav>


        <section v-if="!selectedClub" class="surface-card overflow-hidden">
            <div class="grid gap-5 p-6 lg:grid-cols-[1fr_auto] lg:items-center">
                <div>
                    <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-buttonPrimary/10 text-readable-accent"><i class="las la-building text-2xl"></i></span>
                    <h2 class="mt-4 text-xl font-bold text-primary">{{ t('Richte deinen Vereinsbereich ein') }}</h2>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-secondary">
                        {{ can('club.create')
                            ? t('Registriere zuerst deinen Verein. Danach führst du Teams, Mitglieder, Termine und Beiträge Schritt für Schritt zusammen.')
                            : t('Dein Konto hat eine Vereinsrolle, ist aber noch keinem verwaltbaren Verein zugeordnet. Bitte den Vereinsinhaber um eine Einladung mit der passenden Rolle.') }}
                    </p>
                </div>
                <Link
                    v-if="can('club.create')"
                    :href="route('auth.teams.index', { create_club: 1 })"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-5 py-3 text-sm font-bold text-buttonTextPrimary"
                >
                    <i class="las la-plus"></i>
                    {{ t('Verein registrieren') }}
                </Link>
                <Link
                    v-else
                    :href="route('auth.teams.index')"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-border px-5 py-3 text-sm font-bold text-primary"
                >
                    <i class="las la-envelope-open-text"></i>
                    {{ t('Einladungen prüfen') }}
                </Link>
            </div>

            <div class="grid gap-px border-t border-border bg-border sm:grid-cols-3">
                <div class="bg-card p-4"><p class="text-xs font-bold uppercase text-secondary">1. {{ t('Verein') }}</p><p class="mt-1 text-sm text-primary">{{ t('Basisdaten und Sichtbarkeit festlegen') }}</p></div>
                <div class="bg-card p-4"><p class="text-xs font-bold uppercase text-secondary">2. {{ t('Team') }}</p><p class="mt-1 text-sm text-primary">{{ t('Erstes Team erstellen und Trainer zuordnen') }}</p></div>
                <div class="bg-card p-4"><p class="text-xs font-bold uppercase text-secondary">3. {{ t('Mitglieder') }}</p><p class="mt-1 text-sm text-primary">{{ t('Einladen oder bestehende Daten importieren') }}</p></div>
            </div>
        </section>

        <template v-else>
            <section v-if="selectedClub.locked" class="surface-card border-amber-400/60 bg-amber-500/10 p-5">
                <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase text-readable-amber">{{ t('Premium-Funktion') }}</p>
                        <h2 class="mt-1 text-lg font-bold text-primary">{{ t('Vereins-Cockpit ist im Club-Plan enthalten') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ t('Du siehst die Vorschau. Operative Steuerung, Warnungen und Priorisierung werden mit dem Club-Plan freigeschaltet.') }}
                        </p>
                    </div>
                    <Link :href="route('guest.pricing', { audience: 'verein' })" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary">
                        {{ t('Upgrade ansehen') }}
                    </Link>
                </div>
            </section>



            <section v-if="activeCockpitView === 'overview'" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="card in statCards"
                    :key="card.key"
                    class="surface-card bg-gradient-to-br p-4"
                    :class="card.tone"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase text-secondary">{{ t(card.label) }}</p>
                            <p class="mt-2 text-2xl font-bold text-primary">{{ card.value }}</p>
                            <p v-if="card.sub" class="mt-1 text-xs text-secondary">{{ card.sub }}</p>
                        </div>
                        <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-inputBg text-readable-accent">
                            <i :class="[card.icon, 'text-xl']"></i>
                        </div>
                    </div>
                </article>
            </section>

            <section v-if="activeCockpitView === 'overview'" class="grid gap-5 xl:grid-cols-[1.15fr_.85fr]">
                <div class="surface-card p-5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Heute wichtig') }}</p>
                            <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Nächste Aufgaben') }}</h2>
                        </div>
                        <span class="rounded-full bg-inputBg px-3 py-1 text-xs font-bold text-primary">
                            {{ selectedClub.stats.pending_requests + selectedClub.stats.overdue_invoice_count + selectedClub.stats.sepa_missing }}
                        </span>
                    </div>

                    <div class="mt-4 space-y-3">
                        <Link
                            v-for="action in selectedClub.actions"
                            :key="action.key"
                            :href="action.href"
                            class="flex items-center gap-3 rounded-lg border border-border bg-inputBg/50 p-3 transition hover:border-borderHover"
                        >
                            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-card text-readable-accent">
                                <i :class="[action.icon, 'text-xl']"></i>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-bold text-primary">{{ t(actionText[action.key]?.title || action.key) }}</span>
                                <span class="block text-xs leading-5 text-secondary">{{ t(actionText[action.key]?.description || '') }}</span>
                            </span>
                            <span class="rounded-full bg-card px-2 py-1 text-xs font-bold text-primary">{{ formatNumber(action.count) }}</span>
                        </Link>
                    </div>
                </div>

                <div class="surface-card p-5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Kalender') }}</p>
                            <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Nächste Termine') }}</h2>
                        </div>
                        <Link :href="route('auth.events.index')" class="text-sm font-bold text-readable-accent">{{ t('Öffnen') }}</Link>
                    </div>

                    <div v-if="selectedClub.upcoming_events.length" class="mt-4 space-y-3">
                        <article v-for="event in selectedClub.upcoming_events" :key="event.id" class="rounded-lg border border-border bg-inputBg/50 p-3">
                            <p class="font-bold text-primary">{{ event.title }}</p>
                            <p class="mt-1 text-xs text-secondary">{{ formatDateTime(event.start_time) }}</p>
                            <p v-if="event.location" class="mt-1 text-xs text-secondary">{{ event.location }}</p>
                        </article>
                    </div>

                    <div v-else class="mt-4 rounded-lg border border-dashed border-border p-6 text-center text-sm text-secondary">
                        {{ t('Noch keine kommenden Termine geplant.') }}
                    </div>
                </div>
            </section>

            <section v-if="onboarding && (activeCockpitView === 'setup' || (activeCockpitView === 'overview' && openSetupSteps.length))" class="surface-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                    <div class="min-w-0">
                        <h2 class="text-sm font-bold text-primary">{{ onboarding.title }} · {{ onboarding.progress_label }}</h2>
                        <p v-if="openSetupSteps.length" class="mt-1 text-sm text-secondary">{{ t('clubCockpitSetup.remaining', { count: openSetupSteps.length }) }}</p>
                    </div>
                    <button v-if="activeCockpitView !== 'setup'" type="button" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border px-3 text-sm font-semibold text-primary" :aria-expanded="setupExpanded" aria-controls="club-setup-details" @click="toggleSetup">
                        {{ t(setupExpanded ? 'clubCockpitSetup.hide' : 'clubCockpitSetup.show') }}
                        <i :class="setupExpanded ? 'las la-angle-up' : 'las la-angle-down'" aria-hidden="true"></i>
                    </button>
                </div>
                <div v-if="!setupExpanded && activeCockpitView !== 'setup' && openSetupSteps.length" class="flex flex-wrap items-center justify-between gap-3 border-t border-border px-4 py-3">
                    <p class="text-sm text-primary">{{ openSetupSteps[0].title }}</p>
                    <Link :href="openSetupSteps[0].action_path" class="inline-flex min-h-11 items-center rounded-lg border border-border px-3 text-sm font-bold text-primary">{{ openSetupSteps[0].action_label }}</Link>
                </div>
                <div v-if="setupExpanded || activeCockpitView === 'setup'" id="club-setup-details" class="grid gap-px border-t border-border bg-border md:grid-cols-2 xl:grid-cols-3">
                    <article v-for="step in onboarding.steps" :key="step.key" class="flex flex-col bg-card p-4">
                        <div class="flex items-start gap-3">
                            <span
                                class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full"
                                :class="step.done ? 'bg-emerald-500/15 text-readable-emerald' : 'bg-buttonPrimary/10 text-readable-accent'"
                                aria-hidden="true"
                            >
                                <i :class="step.done ? 'las la-check' : 'las la-arrow-right'"></i>
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-start justify-between gap-2">
                                    <h3 class="font-bold text-primary">{{ step.title }}</h3>
                                    <span class="shrink-0 rounded-full bg-inputBg px-2 py-1 text-[11px] font-bold text-secondary">{{ step.status_label }}</span>
                                </div>
                                <p class="mt-1 text-xs leading-5 text-secondary">{{ step.description }}</p>
                            </div>
                        </div>
                        <Link
                            v-if="!step.done"
                            :href="step.action_path"
                            class="mt-3 inline-flex min-h-10 items-center justify-center gap-2 self-start rounded-lg border border-border px-3 py-2 text-xs font-bold text-primary transition hover:border-borderHover"
                        >
                            {{ step.action_label }}
                            <i class="las la-arrow-right rtl:rotate-180"></i>
                        </Link>
                    </article>
                </div>
            </section>

            <section v-if="activeCockpitView === 'overview' && selectedClub.can_manage_candidates" class="border-t border-border py-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold text-primary">{{ t('Ehrenamtskandidaten') }}</h2>
                    <span class="text-sm text-secondary">{{ volunteerCandidates.length }}</span>
                </div>
                <p v-if="volunteerCandidatesLoading" class="mt-3 text-secondary">{{ t('Lädt …') }}</p>
                <p v-else-if="volunteerCandidatesError" class="mt-3 text-readable-red" role="alert">{{ t(volunteerCandidatesError) }}</p>
                <p v-else-if="!volunteerCandidates.length" class="mt-3 text-sm text-secondary">{{ t('Noch keine freigegebenen Ehrenamtsprofile.') }}</p>
                <template v-else-if="selectedVolunteerCandidate">
                    <button type="button" class="mt-3 text-sm font-semibold text-link" @click="selectedVolunteerCandidate = null">← {{ t('Alle Kandidaten') }}</button>
                    <h3 class="mt-3 font-semibold text-primary">{{ selectedVolunteerCandidate.name }}</h3>
                    <dl class="mt-3 grid gap-3 text-sm text-primary sm:grid-cols-2">
                        <div><dt class="font-semibold">{{ t('Verfügbarkeit') }}</dt><dd>{{ selectedVolunteerCandidate.availability?.join(', ') || '–' }}</dd></div>
                        <div><dt class="font-semibold">{{ t('Fähigkeiten') }}</dt><dd>{{ selectedVolunteerCandidate.skills?.join(', ') || '–' }}</dd></div>
                        <div><dt class="font-semibold">{{ t('Interessen') }}</dt><dd>{{ selectedVolunteerCandidate.interests?.join(', ') || '–' }}</dd></div>
                        <div><dt class="font-semibold">{{ t('Wunschbereiche') }}</dt><dd>{{ [...(selectedVolunteerCandidate.preferred_areas || []).map((area) => ({ all_teams: 'Alle Teams', organization: 'Organisation', administration: 'Verwaltung' }[area] || area)), ...(selectedVolunteerCandidate.preferred_teams || []).map((team) => team.name)].join(', ') || '–' }}</dd></div>
                    </dl>
                </template>
                <div v-else class="mt-3 grid gap-2 sm:grid-cols-2">
                    <button v-for="candidate in volunteerCandidates" :key="candidate.id" type="button" class="flex items-center justify-between rounded-lg border border-border bg-inputBg px-4 py-3 text-left text-primary" @click="selectedVolunteerCandidate = candidate">
                        <span>{{ candidate.name }}</span><i class="las la-angle-right" aria-hidden="true"></i>
                    </button>
                </div>
            </section>

            <section v-if="activeCockpitView === 'overview' && selectedClub.can_view_finance" class="surface-card p-5">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-buttonPrimary/10 text-readable-accent">
                            <i class="las la-shopping-cart text-2xl"></i>
                        </span>
                        <div>
                            <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Finanzen & Bedarf') }}</p>
                            <h2 class="mt-1 text-lg font-bold text-primary">{{ t('Beschaffung') }}</h2>
                            <p class="mt-1 text-sm leading-6 text-secondary">{{ t('Anträge, Genehmigungen, Bestellungen und Wareneingänge verwalten.') }}</p>
                        </div>
                    </div>
                    <Link
                        :href="route('auth.club-memberships.index', { club_id: selectedClub.id, tab: 'payments', finance_view: 'orders' })"
                        class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary"
                    >
                        <i class="las la-arrow-right rtl:rotate-180"></i>
                        {{ t('Beschaffung öffnen') }}
                    </Link>
                </div>
            </section>



            <section v-if="activeCockpitView === 'tasks' || activeCockpitView === 'calendar'" class="surface-card p-5">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Vereins-To-dos') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ activeWorkPanel === 'calendar' ? t('Kalender & Fristen') : t('Aufgaben gemeinsam steuern') }}</h2>
                        <p class="mt-1 max-w-3xl text-sm leading-6 text-secondary">
                            {{ activeWorkPanel === 'calendar'
                                ? t('Sieh Termine und To-do-Fristen täglich, wöchentlich oder jährlich.')
                                : t('Teile Aufgaben im Verein, weise Verantwortliche zu, verfolge Status, Kommentare, Checklisten und Anhänge.') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <label v-if="activeWorkPanel === 'tasks'" class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-lg border border-border px-3 text-sm font-bold text-primary">
                            <input v-model="showAllClubTasks" type="checkbox" class="rounded border-border text-readable-accent focus:ring-buttonPrimary" />
                            {{ t('Alle meine Vereine') }}
                        </label>
                        <div class="inline-flex rounded-lg border border-border bg-inputBg p-1">
                            <button type="button" :aria-pressed="activeWorkPanel === 'tasks'" :class="['rounded-md px-3 py-2 text-sm font-bold', activeWorkPanel === 'tasks' ? 'bg-card text-primary shadow-sm' : 'text-secondary']" @click="selectWorkPanel('tasks')">
                                <i class="las la-tasks mr-1"></i>{{ t('To-dos') }}
                            </button>
                            <button type="button" :aria-pressed="activeWorkPanel === 'calendar'" :class="['rounded-md px-3 py-2 text-sm font-bold', activeWorkPanel === 'calendar' ? 'bg-card text-primary shadow-sm' : 'text-secondary']" @click="selectWorkPanel('calendar')">
                                <i class="las la-calendar-alt mr-1"></i>{{ t('Kalender') }}
                            </button>
                        </div>
                        <button
                            type="button"
                            class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-border px-4 text-sm font-bold text-primary transition hover:border-borderHover"
                            :disabled="clubTasksLoading"
                            @click="loadClubTasks"
                        >
                            <i class="las la-sync"></i>
                            {{ t('Aktualisieren') }}
                        </button>
                    </div>
                </div>

                <div v-if="clubTaskError" class="mt-4 rounded-lg border border-red-400/40 bg-red-500/10 p-3 text-sm font-semibold text-readable-red">
                    {{ clubTaskError }}
                </div>

                <div v-if="activeWorkPanel === 'calendar'" class="mt-5">
                    <div class="flex flex-col gap-3 rounded-lg border border-border bg-inputBg/40 p-4 lg:flex-row lg:items-center lg:justify-between">
                        <div class="inline-flex flex-wrap rounded-lg border border-border bg-card p-1">
                            <button v-for="view in ['day', 'week', 'month', 'year']" :key="view" type="button" :aria-pressed="clubCalendarView === view" :class="['rounded-md px-3 py-2 text-sm font-bold', clubCalendarView === view ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary']" @click="clubCalendarView = view">
                                {{ view === 'day' ? t('Tag') : view === 'week' ? t('Woche') : view === 'month' ? t('Monat') : t('Jahr') }}
                            </button>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" :aria-label="t('Zurück')" :title="t('Zurück')" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-border text-primary" @click="moveClubCalendar(-1)">
                                <i class="las la-angle-left"></i>
                            </button>
                            <strong class="min-w-0 text-center text-primary">{{ calendarTitle }}</strong>
                            <button type="button" :aria-label="t('Weiter')" :title="t('Weiter')" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-border text-primary" @click="moveClubCalendar(1)">
                                <i class="las la-angle-right"></i>
                            </button>
                        </div>
                    </div>

                    <div :class="['mt-4 grid gap-3', ['month', 'year'].includes(clubCalendarView) ? 'md:grid-cols-2 xl:grid-cols-3' : '']">
                        <article v-for="bucket in calendarBuckets" :key="bucket.key" class="rounded-lg border border-border bg-inputBg/40 p-4">
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="font-bold text-primary">{{ bucket.label }}</h3>
                                <span class="rounded-full bg-card px-2 py-1 text-xs font-bold text-secondary">{{ bucket.items.length }}</span>
                            </div>
                            <div class="mt-3 space-y-2">
                                <div v-for="item in visibleCalendarItems(bucket)" :key="item.id" class="flex items-start gap-3 rounded-lg bg-card px-3 py-2">
                                    <i :class="[item.icon, item.type === 'task' ? 'text-readable-emerald' : 'text-readable-accent', 'mt-0.5 text-lg']"></i>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-primary">{{ item.title }}</p>
                                        <p class="text-xs text-secondary">{{ item.label }} · {{ formatDate(item.date) }}</p>
                                    </div>
                                </div>
                                <p v-if="!bucket.items.length" class="rounded-lg border border-dashed border-border p-4 text-center text-sm text-secondary">{{ t('Keine Termine oder Fristen.') }}</p>
                                <button v-if="bucket.items.length > 8" type="button" class="min-h-10 rounded-lg px-2 text-left text-sm font-bold text-readable-accent hover:bg-card" :aria-expanded="expandedCalendarBuckets.includes(bucket.key)" @click="toggleCalendarBucket(bucket.key)">
                                    {{ expandedCalendarBuckets.includes(bucket.key) ? t('Weniger anzeigen') : t('{count} weitere anzeigen', { count: bucket.items.length - 8 }) }}
                                </button>
                            </div>
                        </article>
                    </div>
                </div>

                <form v-if="activeWorkPanel === 'tasks'" class="mt-5 grid gap-3 rounded-lg border border-border bg-inputBg/40 p-4 lg:grid-cols-12" @submit.prevent="createClubTask">
                    <label class="lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Aufgabe') }}</span>
                        <input v-model="clubTaskDraft.title" required maxlength="255" class="w-full rounded-lg border-border bg-card text-sm text-primary" :placeholder="t('z.B. Sommerfest Helferplan finalisieren')" />
                    </label>
                    <label class="lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Beschreibung') }}</span>
                        <input v-model="clubTaskDraft.description" class="w-full rounded-lg border-border bg-card text-sm text-primary" :placeholder="t('Kurznotiz für alle Beteiligten')" />
                    </label>
                    <label class="lg:col-span-2">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Verantwortliche') }}</span>
                        <select v-model="clubTaskDraft.participant_ids" multiple class="min-h-24 w-full rounded-lg border-border bg-card text-sm text-primary">
                            <option v-for="member in clubTaskMeta.members" :key="member.id" :value="member.id">{{ member.name }}</option>
                        </select>
                    </label>
                    <label class="lg:col-span-2">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Fällig') }}</span>
                        <input v-model="clubTaskDraft.due_at" type="date" class="w-full rounded-lg border-border bg-card text-sm text-primary" />
                    </label>
                    <label class="lg:col-span-3">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Art der Zuweisung') }}</span>
                        <select v-model="clubTaskDraft.assignment_mode" class="w-full rounded-lg border-border bg-card text-sm text-primary">
                            <option v-for="(label, key) in taskAssignmentModeLabels" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                    </label>
                    <label class="lg:col-span-2">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Priorität') }}</span>
                        <select v-model="clubTaskDraft.priority" class="w-full rounded-lg border-border bg-card text-sm text-primary">
                            <option v-for="(label, key) in taskPriorityLabels" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                    </label>
                    <label class="lg:col-span-2">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Status') }}</span>
                        <select v-model="clubTaskDraft.status" class="w-full rounded-lg border-border bg-card text-sm text-primary">
                            <option v-for="(label, key) in taskStatusLabels" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                    </label>
                    <label class="lg:col-span-2">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Aufgabenbereich') }}</span>
                        <select v-model="clubTaskDraft.visibility" class="w-full rounded-lg border-border bg-card text-sm text-primary">
                            <option value="personal">{{ t('Privat') }}</option>
                            <option value="shared">{{ t('Geteilt') }}</option>
                            <option value="team">{{ t('Team') }}</option>
                            <option value="club">{{ t('Verein') }}</option>
                        </select>
                    </label>
                    <label class="lg:col-span-2">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Team') }}</span>
                        <select v-model="clubTaskDraft.team_id" class="w-full rounded-lg border-border bg-card text-sm text-primary">
                            <option value="">{{ t('Kein Team') }}</option>
                            <option v-for="team in clubTaskMeta.teams" :key="team.id" :value="team.id">{{ team.name }}</option>
                        </select>
                    </label>
                    <label class="lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Checkliste') }}</span>
                        <input v-model="clubTaskDraft.checklist_text" class="w-full rounded-lg border-border bg-card text-sm text-primary" :placeholder="t('[ ] Aufgabe pro Zeile')" />
                    </label>
                    <label class="lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Links') }}</span>
                        <textarea v-model="clubTaskDraft.attachment_links_text" rows="2" class="w-full rounded-lg border-border bg-card text-sm text-primary" :placeholder="t('Ein Link pro Zeile')" />
                    </label>
                    <label class="lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Dateien') }}</span>
                        <input type="file" multiple class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-primary" @change="updateTaskDraftFiles" />
                    </label>
                    <div class="flex items-end lg:col-span-2">
                        <button class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-4 text-sm font-bold text-buttonTextPrimary disabled:opacity-60" :disabled="clubTasksSaving || !clubTaskDraft.title.trim()">
                            <i class="las la-plus"></i>
                            {{ t('Anlegen') }}
                        </button>
                    </div>
                </form>

                <div v-if="clubTasksLoading" class="mt-5 h-1 overflow-hidden rounded-full bg-inputBg">
                    <div class="h-full w-1/2 animate-pulse rounded-full bg-buttonPrimary"></div>
                </div>

                <div v-if="activeWorkPanel === 'tasks'" class="mt-5 grid gap-4 xl:grid-cols-2">
                    <label class="xl:col-span-2">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Aufgabenbereich') }}</span>
                        <select v-model="clubTaskScope" class="w-full rounded-lg border-border bg-inputBg text-sm font-semibold text-primary sm:max-w-sm">
                            <option value="all">{{ t('Alle Bereiche') }}</option>
                            <option value="personal">{{ t('Persönlich & geteilt') }}</option>
                            <option value="team">{{ t('Team') }}</option>
                            <option value="club">{{ t('Verein') }}</option>
                        </select>
                    </label>
                    <div>
                        <div class="mb-3 flex items-center justify-between">
                            <h3 class="font-bold text-primary">{{ t('Offen') }}</h3>
                            <span class="rounded-full bg-inputBg px-2 py-1 text-xs font-bold text-secondary">{{ openClubTasks.length }}</span>
                        </div>
                        <div class="space-y-3">
                            <article v-for="task in openClubTasks" :key="task.id" class="rounded-lg border border-border bg-inputBg/40 p-4">
                                <div class="flex items-start gap-3">
                                    <button v-if="!task.requires_response" type="button" class="mt-0.5 flex h-8 w-8 items-center justify-center rounded-lg border border-border text-secondary hover:text-readable-accent" :disabled="clubTasksSaving" @click="updateClubTask(task, { status: 'done' })">
                                        <i class="las la-check"></i>
                                    </button>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h4 class="font-bold text-primary">{{ task.title }}</h4>
                                            <span v-if="showAllClubTasks && task.club?.name" class="rounded-full bg-card px-2 py-1 text-[11px] font-bold text-primary"><i class="las la-building mr-1"></i>{{ task.club.name }}</span>
                                            <span class="rounded-full bg-card px-2 py-1 text-[11px] font-bold text-readable-accent">{{ task.visibility === 'shared' ? t('Geteilt') : task.visibility === 'team' ? t('Team') : task.visibility === 'club' ? t('Verein') : t('Privat') }}</span>
                                            <span class="rounded-full bg-card px-2 py-1 text-[11px] font-bold text-secondary">{{ t(taskRelationshipLabels[task.relationship] || 'Vereinsaufgabe') }}</span>
                                            <span v-if="task.requires_response" class="rounded-full bg-amber-500/15 px-2 py-1 text-[11px] font-bold text-readable-amber">{{ t('Antwort ausstehend') }}</span>
                                            <span class="rounded-full bg-card px-2 py-1 text-[11px] font-bold text-secondary">{{ t(taskPriorityLabels[task.priority] || task.priority) }}</span>
                                            <span class="rounded-full bg-card px-2 py-1 text-[11px] font-bold text-secondary">{{ t(taskStatusLabels[task.status] || task.status) }}</span>
                                            <span class="rounded-full bg-card px-2 py-1 text-[11px] font-bold text-secondary">{{ t(taskAssignmentModeLabels[task.assignment_mode] || task.assignment_mode) }}</span>
                                        </div>
                                        <p v-if="task.description" class="mt-1 text-sm leading-5 text-secondary">{{ task.description }}</p>
                                        <p class="mt-2 text-xs font-semibold text-secondary">
                                            <span v-if="taskResponsibleNames(task)">{{ t('Verantwortlich') }}: {{ taskResponsibleNames(task) }}</span>
                                            <span v-if="task.due_at" class="ml-2">{{ t('Fällig') }}: {{ formatDate(task.due_at) }}</span>
                                            <span v-if="task.team" class="ml-2">{{ task.team.name }}</span>
                                        </p>
                                    </div>
                                </div>
                                <div v-if="task.participant_progress?.length" class="mt-3 flex flex-wrap gap-2">
                                    <span v-for="person in task.participant_progress" :key="person.id" class="rounded-lg border border-border bg-card px-2 py-1 text-xs text-secondary">
                                        <strong class="text-primary">{{ person.name }}</strong>: {{ t(taskStatusLabels[person.status] || person.status) }}
                                    </span>
                                </div>
                                <div v-if="task.can_update_progress" class="mt-3 flex flex-wrap gap-2">
                                    <button v-for="statusKey in ['read', 'in_progress', 'waiting', 'done']" :key="statusKey" type="button" class="rounded-lg border border-border px-2 py-1 text-xs font-bold text-primary disabled:opacity-50" :disabled="clubTasksSaving || task.my_progress === statusKey" @click="updateClubTask(task, { status: statusKey })">
                                        {{ t(taskStatusLabels[statusKey]) }}
                                    </button>
                                </div>
                                <div v-if="task.requires_response" class="mt-3 flex flex-wrap gap-2 rounded-lg border border-amber-400/30 bg-amber-500/10 p-3">
                                    <button type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-bold text-buttonTextPrimary" :disabled="clubTasksSaving" @click="respondToClubTaskAssignment(task, true)">{{ t('Annehmen') }}</button>
                                    <button type="button" class="rounded-lg border border-border px-3 py-2 text-xs font-bold text-primary" :disabled="clubTasksSaving" @click="respondToClubTaskAssignment(task, false)">{{ t('Ablehnen') }}</button>
                                </div>
                                <details v-if="task.activity?.length" class="mt-3 rounded-lg border border-border bg-card px-3 py-2">
                                    <summary class="cursor-pointer text-xs font-bold text-primary">{{ t('Aktivitäten') }} ({{ task.activity.length }})</summary>
                                    <div class="mt-2 space-y-1">
                                        <p v-for="(entry, index) in [...task.activity].reverse().slice(0, 20)" :key="`${entry.created_at}-${index}`" class="text-xs text-secondary">
                                            <strong class="text-primary">{{ entry.user?.name || t('Unbekannt') }}</strong> · {{ t(taskActivityLabels[entry.type] || entry.type) }} · {{ formatDateTime(entry.created_at) }}
                                        </p>
                                    </div>
                                </details>
                                <div v-if="task.checklist?.length" class="mt-3 space-y-1">
                                    <div v-for="item in task.checklist" :key="item.title" class="flex items-center gap-2 text-xs text-secondary">
                                        <i :class="item.done ? 'las la-check-square text-readable-emerald' : 'lar la-square'"></i>
                                        <span>{{ item.title }}</span>
                                    </div>
                                </div>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <a v-for="file in task.attachments || []" :key="file.id" :href="file.preview_url || file.url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-border px-2 py-1 text-xs font-bold text-primary">
                                        <i class="las la-paperclip"></i>
                                        {{ file.display_name || file.path }}
                                    </a>
                                    <a v-for="link in task.attachment_links || []" :key="link.url" :href="link.url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 rounded-lg border border-border px-2 py-1 text-xs font-bold text-primary">
                                        <i class="las la-link"></i>
                                        {{ link.title || link.url }}
                                    </a>
                                    <label class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-border px-2 py-1 text-xs font-bold text-primary">
                                        <i class="las la-paperclip"></i>
                                        {{ t('Anhang') }}
                                        <input type="file" class="hidden" multiple @change="uploadClubTaskAttachments(task, $event)" />
                                    </label>
                                </div>
                                <div class="mt-3 space-y-2">
                                    <div v-for="comment in task.comments || []" :key="comment.id" class="rounded-lg bg-card px-3 py-2 text-sm">
                                        <p class="font-bold text-primary">{{ comment.user?.name || t('Unbekannt') }}</p>
                                        <p class="mt-1 text-secondary">{{ comment.body }}</p>
                                    </div>
                                    <form class="flex gap-2" @submit.prevent="addClubTaskComment(task)">
                                        <input v-model="clubTaskComments[task.id]" class="min-w-0 flex-1 rounded-lg border-border bg-card text-sm text-primary" :placeholder="t('Kommentar schreiben')" />
                                        <button class="rounded-lg bg-buttonPrimary px-3 text-sm font-bold text-buttonTextPrimary" :disabled="clubTasksSaving">
                                            <i class="las la-paper-plane"></i>
                                        </button>
                                    </form>
                                </div>
                            </article>
                            <p v-if="!openClubTasks.length && !clubTasksLoading" class="rounded-lg border border-dashed border-border p-5 text-center text-sm text-secondary">{{ t('Keine offenen Vereinsaufgaben.') }}</p>
                        </div>
                    </div>

                    <div>
                        <div class="mb-3 flex items-center justify-between">
                            <h3 class="font-bold text-primary">{{ t('Erledigt') }}</h3>
                            <span class="rounded-full bg-inputBg px-2 py-1 text-xs font-bold text-secondary">{{ doneClubTasks.length }}</span>
                        </div>
                        <div class="space-y-3">
                            <article v-for="task in doneClubTasks" :key="task.id" class="rounded-lg border border-border bg-inputBg/30 p-4 opacity-80">
                                <div class="flex items-start gap-3">
                                    <button type="button" class="mt-0.5 flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-400/50 text-readable-emerald" :disabled="clubTasksSaving" @click="updateClubTask(task, { status: 'open' })">
                                        <i class="las la-undo"></i>
                                    </button>
                                    <div class="min-w-0 flex-1">
                                        <h4 class="font-bold text-primary line-through">{{ task.title }}</h4>
                                        <p v-if="showAllClubTasks && task.club?.name" class="mt-1 text-xs font-bold text-readable-accent">{{ task.club.name }} · {{ t(taskRelationshipLabels[task.relationship] || 'Vereinsaufgabe') }}</p>
                                        <p class="mt-1 text-xs text-secondary">{{ taskResponsibleNames(task) || t('Nicht zugewiesen') }}</p>
                                    </div>
                                </div>
                            </article>
                            <p v-if="!doneClubTasks.length && !clubTasksLoading" class="rounded-lg border border-dashed border-border p-5 text-center text-sm text-secondary">{{ t('Noch keine erledigten Aufgaben.') }}</p>
                        </div>
                    </div>
                </div>
            </section>
        </template>
    </div>
</template>
