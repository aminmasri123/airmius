<script setup>
import { confirmationMissing, pendingSubmission, submissionRetryHint } from '@/utils/pendingSubmission'
import ClubTaskControls from './ClubTaskControls.vue'
import ClubTaskDiscussion from './ClubTaskDiscussion.vue'
import ClubTaskNotification from './ClubTaskNotification.vue'
import { resolveWorkspaceClubId } from '@/support/clubWorkspace'
import { useClubSwitch } from '@/composables/useClubSwitch'
import { computed, nextTick, reactive, ref, watch } from 'vue'
import Modal from '@/Components/Modal.vue'
import { Head, Link, router, usePage, useRemember } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import TeamsClubJobsSection from '@/Components/Teams/TeamsClubJobsSection.vue'
import TeamsJobModal from '@/Components/Teams/TeamsJobModal.vue'
import { usePermissions } from '@/composables/usePermissions'
import { useTeamsJobs } from '@/composables/useTeamsJobs'
import { confirmDialog } from '@/services/dialogService'

defineOptions({ layout: AppLayout })

const props = defineProps({
    clubs: { type: Array, default: () => [] },
    sports: { type: Array, default: () => [] },
})

const page = usePage()
const { t } = useI18n()
const { can } = usePermissions()
const jobsNotice = ref(null)
const setJobsNotice = (type, message) => {
    jobsNotice.value = type ? { type, message } : null
}
const openJobDeleteConfirm = async ({ title, description, route: routeName, params, successMessage, errorMessage }) => {
    const confirmed = await confirmDialog({
        title,
        message: description,
        confirmText: t('Löschen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    })
    if (!confirmed) return
    router.delete(route(routeName, params), {
        preserveScroll: true,
        onSuccess: () => setJobsNotice('success', successMessage),
        onError: () => setJobsNotice('error', errorMessage),
    })
}
const {
    closeJobModal,
    deleteJob,
    editJob,
    editingJobId,
    isSubmittingJob,
    jobFormFor,
    jobModalNotice,
    openJobModal,
    selectedJobClub,
    showJobModal,
    submitJob,
} = useTeamsJobs({
    openDeleteModal: openJobDeleteConfirm,
    setActionNotice: setJobsNotice,
})
const { changeClub, switchClub, switching } = useClubSwitch()
const queryParams = new URLSearchParams(String(page.url || '').split('?')[1] || '')
function resolveClub(params) {
    return resolveWorkspaceClubId(props.clubs, params, page.props.workspaceContext)
}
const selectedClubId = ref(resolveClub(queryParams))

watch(() => props.clubs, (clubs) => {
    if (!clubs.some(club => club.id === selectedClubId.value)) {
        selectedClubId.value = null
    }
})

const selectedClub = computed(() => props.clubs.find(club => club.id === selectedClubId.value) ?? null)
const subscriptionStatuses = { active: 'Aktiv', trialing: 'Testphase', past_due: 'Zahlung überfällig', cancelled: 'Gekündigt', cancels_at_period_end: 'Kündigung zum Laufzeitende', expired: 'Abgelaufen' }
const volunteerCandidates = ref([])
const volunteerCandidatesLoading = ref(false)
const volunteerCandidatesError = ref('')
const selectedVolunteerCandidate = ref(null)
let volunteerRequestId = 0
watch([selectedClubId, () => selectedClub.value?.can_manage_candidates], async ([clubId]) => {
    const requestId = ++volunteerRequestId
    volunteerCandidates.value = []
    selectedVolunteerCandidate.value = null
    volunteerCandidatesError.value = ''
    volunteerCandidatesLoading.value = false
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
const shortcutLabels = computed(() => ({
    de: { title: 'Schnellaktionen', edit: 'Anpassen', hint: 'Wähle bis zu fünf Aktionen für diesen Verein.', add: 'Mitglied hinzufügen', failed: 'Die Auswahl konnte nicht auf diesem Gerät gespeichert werden.' },
    en: { title: 'Quick actions', edit: 'Customize', hint: 'Choose up to five actions for this club.', add: 'Add member', failed: 'Your selection could not be saved on this device.' },
    fr: { title: 'Actions rapides', edit: 'Personnaliser', hint: 'Sélectionnez jusqu’à cinq actions pour ce club.', add: 'Ajouter un membre', failed: 'Votre sélection n’a pas pu être enregistrée sur cet appareil.' },
    ar: { title: 'إجراءات سريعة', edit: 'تخصيص', hint: 'اختر ما يصل إلى خمسة إجراءات لهذا النادي.', add: 'إضافة عضو', failed: 'تعذر حفظ اختيارك على هذا الجهاز.' },
})[locale.value])
const shortcutOptions = computed(() => {
    const club = selectedClub.value
    if (!club || !page.props.auth?.user?.id) return []
    const context = { club_id: club.id }
    return [
        ...(club.can_add_member ? [{ key: 'addMember', label: shortcutLabels.value.add, href: route('auth.club-memberships.index', { ...context, tab: 'members', add_member: 1 }) }] : []),
        { key: 'calendar', label: t('Kalender'), href: route('auth.club-cockpit.index', { ...context, panel: 'calendar' }) },
        { key: 'todos', label: t('To-dos'), href: route('auth.club-cockpit.index', { ...context, panel: 'tasks' }) },
        { key: 'profile', label: t('Vereinsprofil'), href: route('auth.clubs.show', club.id) },
        { key: 'teams', label: t('Teams'), href: route('auth.teams.index', context) },
        ...(club.can_manage_members ? [{ key: 'members', label: t('Mitglieder'), href: route('auth.club-memberships.index', { ...context, tab: 'members' }) }] : []),
        ...(club.can_view_finance ? [{ key: 'finance', label: t('Rechnungen'), href: route('auth.club-memberships.index', { ...context, tab: 'invoices' }) }] : []),
    ]
})
const shortcutsKey = computed(() => `airmius.clubQuickActions.v1.${page.props.auth?.user?.id}.${selectedClubId.value}`)
const savedShortcuts = ref([])
const shortcutDraft = ref(null)
const shortcutError = ref(false)
const shortcuts = computed(() => {
    const options = shortcutOptions.value
    const selected = savedShortcuts.value.map(key => options.find(option => option.key === key)).filter(Boolean)
    return selected.length ? selected : options.slice(0, 3)
})
watch(shortcutsKey, key => {
    shortcutDraft.value = null
    shortcutError.value = false
    savedShortcuts.value = []
    try {
        const saved = JSON.parse(window.localStorage.getItem(key))
        if (Array.isArray(saved)) savedShortcuts.value = [...new Set(saved)].slice(0, 5)
    } catch { /* Local storage may be unavailable. */ }
}, { immediate: true })
const saveShortcuts = () => {
    const keys = shortcutDraft.value.filter(key => shortcutOptions.value.some(option => option.key === key))
    if (!keys.length || keys.length > 5) return
    try {
        window.localStorage.setItem(shortcutsKey.value, JSON.stringify(keys))
        savedShortcuts.value = keys
        shortcutDraft.value = null
    } catch { shortcutError.value = true }
}
const currency = computed(() => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }))
const numberFormat = computed(() => new Intl.NumberFormat(locale.value))
const clubTasks = ref([])
const clubTaskMeta = ref({ members: [], teams: [] })
const clubTasksLoading = ref(false)
const clubTasksSaving = ref(false)
const taskAccessDenied = ref(false)
const clubTaskError = ref('')
const clubTaskNotice = ref('')
let clubTaskNoticeTimer = null
const taskAlert = ref(null)
const clubTaskScope = ref('all')
const clubTaskSort = ref('due')
const clubTaskViewMode = ref('list')
const showAllClubTasks = ref(queryParams.get('task_scope') === 'all')
const showTaskForm = ref(false)
const quickTaskTitle = ref('')
const quickTaskPriority = ref('normal')
const quickTaskDueOffset = ref(null)
const participantSearch = ref('')
const taskSteps = ['basic', 'planning', 'checklist']
const taskStep = ref('basic')
const taskTitleInput = ref(null)
const taskTeamSelect = ref(null)
const editingTask = ref(null)
const expandedTaskIds = ref({})

function showTaskNotice(message) {
    clubTaskNotice.value = message
    if (clubTaskNoticeTimer) clearTimeout(clubTaskNoticeTimer)
    clubTaskNoticeTimer = setTimeout(() => {
        clubTaskNotice.value = ''
    }, 3500)
}

function toggleTaskExpanded(taskId) {
    expandedTaskIds.value = {
        ...expandedTaskIds.value,
        [taskId]: !expandedTaskIds.value[taskId],
    }
}

function priorityAccentClass(priority) {
    if (priority === 'urgent') return 'border-l-4 border-l-red-500'
    if (priority === 'high') return 'border-l-4 border-l-amber-500'
    if (priority === 'low') return 'border-l-4 border-l-border'
    return 'border-l-4 border-l-buttonPrimary/70'
}

function formatIsoDateOffset(offsetDays) {
    const target = new Date()
    target.setDate(target.getDate() + offsetDays)
    return target.toISOString().slice(0, 10)
}
const defaultVisibility = () => clubTaskMeta.value.visibilities?.includes('club') ? 'club' : 'personal'
const newTaskDraft = () => ({
    title: '', description: '', priority: 'normal', status: 'open', visibility: defaultVisibility(),
    assignment_mode: 'single', participant_ids: [], team_id: '', start_at: '', due_at: '', due_time: '',
    checklist: [], attachment_links: [],
})
const clubTaskDraft = ref(newTaskDraft())
const draftFileInput = ref(null)
const clubTaskDraftFiles = ref([])
const clubTaskComments = ref({})
const taskAttempt = pendingSubmission()
const commentAttempts = new Map()
function clearTaskComments() {
    commentAttempts.clear()
    clubTaskComments.value = {}
}
const originalDraft = ref(JSON.stringify(clubTaskDraft.value))
const taskDirty = computed(() => clubTaskDraftFiles.value.length > 0
    || JSON.stringify(clubTaskDraft.value) !== originalDraft.value)
const hasPendingChanges = computed(() => taskDirty.value
    || Object.values(clubTaskComments.value).some(value => value?.trim()))

watch(hasPendingChanges, (dirty, _, cleanup) => {
    if (!dirty) return
    const warn = event => {
        event.preventDefault()
        event.returnValue = true
    }
    const stop = router.on('before', event => {
        const visit = event.detail.visit
        const leavesForm = visit.data?.workspace_page === 'club-cockpit'
            || (visit.method === 'get' && !visit.preserveState && !visit.prefetch)
        if (leavesForm && !window.confirm(t('clubTaskEditor.discard'))) event.preventDefault()
    })
    window.addEventListener('beforeunload', warn)
    cleanup(() => {
        stop()
        window.removeEventListener('beforeunload', warn)
    })
})
const activeCockpitView = computed(() => {
    const panel = new URLSearchParams(String(page.url || '').split('?')[1] || '').get('panel')

    return ['tasks', 'calendar', 'jobs', 'setup'].includes(panel) ? panel : 'overview'
})
const activeWorkPanel = computed(() => activeCockpitView.value === 'calendar' ? 'calendar' : 'tasks')
const cockpitViews = [
    { key: 'overview', label: 'Übersicht', icon: 'las la-th-large' },
    { key: 'tasks', label: 'To-dos', icon: 'las la-tasks' },
    { key: 'calendar', label: 'Kalender', icon: 'las la-calendar-alt' },
    { key: 'jobs', label: 'teams_workspace.jobs.title', icon: 'las la-hands-helping' },
    { key: 'setup', label: 'clubCockpitSetup.navigation', icon: 'las la-cog' },
]
watch(() => page.url, (url) => {
    const params = new URLSearchParams(String(url || '').split('?')[1] || '')
    selectedClubId.value = resolveClub(params)
    showAllClubTasks.value = params.get('task_scope') === 'all'
})
const selectCockpitView = (view, onSuccess = () => {}) => {
    const url = new URL(page.url, window.location.origin)
    if (view !== 'tasks') url.searchParams.delete('task_id')
    if (view === 'overview') url.searchParams.delete('panel')
    else url.searchParams.set('panel', view)
    if (selectedClubId.value) url.searchParams.set('club_id', selectedClubId.value)
    if (view === 'tasks' && showAllClubTasks.value) url.searchParams.set('task_scope', 'all')
    else url.searchParams.delete('task_scope')
    router.push({ url: `${url.pathname}${url.search}${url.hash}`, preserveState: true, preserveScroll: false, onSuccess })
}
const selectWorkPanel = (panel) => selectCockpitView(panel)
// Only remember navigation, never task or event data, in browser history.
const calendar = useRemember(reactive({ view: 'week', at: Date.now() }), 'ClubCockpit.calendar')
const clubCalendarView = computed({
    get: () => calendar.view,
    set: value => { calendar.view = value },
})
const clubCalendarCursor = computed({
    get: () => new Date(calendar.at),
    set: value => { calendar.at = value.getTime() },
})
const calendarSelection = ref(null)
watch([selectedClubId, activeWorkPanel], () => { calendarSelection.value = null })

watch(() => clubTaskDraft.value.title, title => {
    if (title.trim() && clubTaskError.value === t('clubTaskEditor.required')) clubTaskError.value = ''
})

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

const clubTaskSearch = ref('')
const clubTaskQuickFilter = ref('all')

const currentUserId = computed(() => Number(page.props.auth?.user?.id || 0))

const isTaskOverdue = (task) => {
    if (!task?.due_at || task.status === 'done') return false
    const today = new Date()
    const yyyy = today.getFullYear()
    const mm = String(today.getMonth() + 1).padStart(2, '0')
    const dd = String(today.getDate()).padStart(2, '0')
    return String(task.due_at).slice(0, 10) < `${yyyy}-${mm}-${dd}`
}

const isAssignedToCurrentUser = (task) => {
    const uid = currentUserId.value
    if (!uid) return false
    if (Number(task.assigned_to) === uid) return true
    return (task.participants || []).some((member) => Number(member.id) === uid)
}

const setQuickDueDate = (daysOffset) => {
    if (daysOffset === null) {
        clubTaskDraft.value.due_at = ''
        clubTaskDraft.value.due_time = ''
        return
    }
    const target = new Date()
    target.setDate(target.getDate() + daysOffset)
    const yyyy = target.getFullYear()
    const mm = String(target.getMonth() + 1).padStart(2, '0')
    const dd = String(target.getDate()).padStart(2, '0')
    clubTaskDraft.value.due_at = `${yyyy}-${mm}-${dd}`
}

const visibilityHint = computed(() => {
    switch (clubTaskDraft.value.visibility) {
        case 'personal':
            return t('Nur für dich sichtbar.')
        case 'shared':
            return t('Nur für dich und die zugewiesenen Personen sichtbar.')
        case 'team':
            return t('Für das gewählte Team und die Vereinsleitung sichtbar.')
        case 'club':
            return t('Für alle Mitglieder dieses Vereins sichtbar.')
        default:
            return ''
    }
})

const scopedClubTasks = computed(() => clubTasks.value.filter((task) => {
    if (clubTaskScope.value === 'all') return true
    if (clubTaskScope.value === 'personal') return ['personal', 'shared'].includes(task.visibility)

    return task.visibility === clubTaskScope.value
}))

const taskQuickFilterCounts = computed(() => {
    const open = scopedClubTasks.value.filter((task) => task.status !== 'done')
    return {
        all: scopedClubTasks.value.length,
        mine: open.filter((task) => isAssignedToCurrentUser(task)).length,
        overdue: open.filter((task) => isTaskOverdue(task)).length,
        high: open.filter((task) => ['high', 'urgent'].includes(task.priority)).length,
        unassigned: open.filter((task) => !taskResponsibleNames(task)).length,
    }
})

const filteredClubTasks = computed(() => {
    const q = clubTaskSearch.value.trim().toLowerCase()
    return scopedClubTasks.value.filter((task) => {
        if (clubTaskQuickFilter.value === 'mine' && !isAssignedToCurrentUser(task)) return false
        if (clubTaskQuickFilter.value === 'overdue' && !isTaskOverdue(task)) return false
        if (clubTaskQuickFilter.value === 'high' && !['high', 'urgent'].includes(task.priority)) return false
        if (clubTaskQuickFilter.value === 'unassigned' && Boolean(taskResponsibleNames(task))) return false
        if (!q) return true
        const haystack = [task.title, task.description, taskResponsibleNames(task), task.team?.name]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
        return haystack.includes(q)
    })
})

const openClubTasks = computed(() => filteredClubTasks.value.filter((task) => task.status !== 'done'))
const doneClubTasks = computed(() => filteredClubTasks.value.filter((task) => task.status === 'done'))
const taskProgressStats = computed(() => {
    const all = scopedClubTasks.value
    const done = all.filter((task) => task.status === 'done').length
    const open = all.length - done
    const inProgress = all.filter((task) => task.status === 'in_progress').length
    const overdue = all.filter((task) => task.status !== 'done' && isTaskOverdue(task)).length
    const percent = all.length ? Math.round((done / all.length) * 100) : 0
    return { total: all.length, open, inProgress, overdue, done, percent }
})
const boardColumns = computed(() => [
    { key: 'open', label: t('Offen'), icon: 'las la-inbox', accent: 'text-readable-accent', tasks: filteredClubTasks.value.filter((task) => ['open', 'read'].includes(task.status)) },
    { key: 'in_progress', label: t('In Bearbeitung'), icon: 'las la-spinner', accent: 'text-readable-amber', tasks: filteredClubTasks.value.filter((task) => task.status === 'in_progress') },
    { key: 'waiting', label: t('Wartend'), icon: 'las la-pause-circle', accent: 'text-secondary', tasks: filteredClubTasks.value.filter((task) => task.status === 'waiting') },
    { key: 'done', label: t('Erledigt'), icon: 'las la-check-circle', accent: 'text-readable-emerald', tasks: doneClubTasks.value },
])
watch(() => clubTaskDraft.value.visibility, (visibility) => {
    if (visibility === 'team' && !clubTaskDraft.value.team_id && (clubTaskMeta.value.teams || []).length === 1) {
        clubTaskDraft.value.team_id = clubTaskMeta.value.teams[0].id
    }
    if (visibility !== 'team' && clubTaskError.value === t('Bitte wähle ein Team für Team-Aufgaben aus.')) {
        clubTaskError.value = ''
    }
})
watch(() => clubTaskDraft.value.team_id, (teamId) => {
    if (teamId && clubTaskError.value === t('Bitte wähle ein Team für Team-Aufgaben aus.')) {
        clubTaskError.value = ''
    }
})
const taskLink = computed(() => {
    const params = new URLSearchParams(String(page.url || '').split('?')[1] || '')
    if (params.get('panel') !== 'tasks' || !params.has('task_id')) return null
    return { club: params.get('club_id'), task: params.get('task_id') }
})
const linkedTask = computed(() => {
    const target = taskLink.value
    if (!selectedClub.value || String(selectedClub.value.id) !== target?.club) return null
    return clubTasks.value.find(task => String(task.club_id) === target.club && String(task.id) === target.task)
})
const clubCalendarItems = computed(() => [
    ...clubTasks.value
        .filter((task) => task.due_at && (!task.club_id || Number(task.club_id) === Number(selectedClubId.value)))
        .map((task) => ({
            id: `task-${task.id}`,
            type: 'task',
            record: task,
            title: task.title,
            date: new Date(`${task.due_at}T00:00:00`),
            label: t('clubCalendar.task') + ' · ' + t(taskStatusLabels[task.status] || task.status)
                + (task.due_time ? ' · ' + task.due_time.slice(0, 5) : '')
                + (task.priority ? ' · ' + t(taskPriorityLabels[task.priority] || task.priority) : ''),
            icon: 'las la-check-circle',
        })),
    ...(clubTaskMeta.value.calendar_events || [])
        .filter((event) => event.start_time)
        .map((event) => ({
            id: `event-${event.id}`,
            type: 'event',
            record: event,
            title: event.title,
            date: new Date(event.start_time),
            label: t('clubCalendar.event'),
            icon: 'las la-calendar-check',
        })),
].filter((item) => !Number.isNaN(item.date.getTime())).sort((a, b) => a.date - b.date))

const calendarEntry = computed(() => clubCalendarItems.value.find(item => item.id === calendarSelection.value))

async function openCalendarEditor(task = null) {
    if (taskDirty.value && !(await confirmDialog({
        title: t('Änderungen verwerfen'),
        message: t('clubTaskEditor.discardDraft'),
        confirmText: t('Verwerfen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    }))) return
    const clubId = selectedClubId.value
    const date = clubCalendarCursor.value
    calendarSelection.value = null
    // Edit in the calendar's club even when a shared URL carried task_scope=all.
    showAllClubTasks.value = false
    selectCockpitView('tasks', () => {
        if (selectedClubId.value !== clubId || taskAccessDenied.value) return
        resetTaskDraft()
        if (task) return editTask(task)
        clubTaskDraft.value.due_at = [date.getFullYear(), date.getMonth() + 1, date.getDate()]
            .map(value => String(value).padStart(2, '0')).join('-')
        nextTick(() => taskTitleInput.value?.focus())
    })
}

function cycleCalendarFocus(event) {
    // At the last action Chromium otherwise tabs into the browser toolbar.
    const controls = event.currentTarget.querySelectorAll('button:not(:disabled), a[href]')
    if (!controls.length) return
    const first = controls[0]
    const last = controls[controls.length - 1]
    if (event.target !== (event.shiftKey ? first : last)) return
    event.preventDefault()
    const target = event.shiftKey ? last : first
    target.focus()
}

function openCalendarBucket(date) {
    clubCalendarCursor.value = date
    clubCalendarView.value = clubCalendarView.value === 'year' ? 'month' : 'day'
}

function itemsInPeriod(start, end) {
    return clubCalendarItems.value.filter(item => item.date < end && (
        item.date >= start || (item.type === 'event' && Date.parse(item.record.end_time) > start)
    ))
}

function openCalendarEditorForDate(date) {
    clubCalendarCursor.value = startOfDay(date)
    return openCalendarEditor()
}

function isSameDay(a, b) {
    return a.getFullYear() === b.getFullYear()
        && a.getMonth() === b.getMonth()
        && a.getDate() === b.getDate()
}

function isWeekend(date) {
    const day = date.getDay()
    return day === 0 || day === 6
}

const calendarWeekdayHeaders = computed(() => {
    const monday = new Date(2026, 0, 5) // Monday
    const shortFmt = new Intl.DateTimeFormat(locale.value, { weekday: 'short' })
    return Array.from({ length: 7 }, (_, index) => {
        const d = new Date(monday)
        d.setDate(monday.getDate() + index)
        return {
            key: index,
            label: shortFmt.format(d),
            isWeekend: index >= 5,
        }
    })
})

function monthGridDays(value) {
    const year = value.getFullYear()
    const month = value.getMonth()
    const firstOfMonth = new Date(year, month, 1)
    const lastOfMonth = new Date(year, month + 1, 0)
    const startOffset = (firstOfMonth.getDay() || 7) - 1
    const gridStart = new Date(year, month, 1 - startOffset)
    const totalDays = startOffset + lastOfMonth.getDate()
    const cellCount = Math.ceil(totalDays / 7) * 7
    return Array.from({ length: cellCount }, (_, index) => {
        const date = new Date(gridStart)
        date.setDate(gridStart.getDate() + index)
        return {
            date,
            isCurrentMonth: date.getMonth() === month && date.getFullYear() === year,
        }
    })
}

const calendarBuckets = computed(() => {
    const today = startOfDay(new Date())

    if (clubCalendarView.value === 'year') {
        const monthFmt = new Intl.DateTimeFormat(locale.value, { month: 'long' })
        const fullFmt = new Intl.DateTimeFormat(locale.value, { month: 'long', year: 'numeric' })
        return Array.from({ length: 12 }, (_, index) => {
            const date = new Date(clubCalendarCursor.value.getFullYear(), index, 1)
            return {
                key: `${date.getFullYear()}-${index + 1}`,
                label: monthFmt.format(date),
                fullLabel: fullFmt.format(date),
                date,
                isToday: date.getFullYear() === today.getFullYear() && date.getMonth() === today.getMonth(),
                isCurrentMonth: true,
                isWeekend: false,
                items: itemsInPeriod(date, new Date(date.getFullYear(), index + 1, 1)),
            }
        })
    }

    const fullFmt = new Intl.DateTimeFormat(locale.value, { dateStyle: 'full' })
    const weekdayShortFmt = new Intl.DateTimeFormat(locale.value, { weekday: 'short' })

    if (clubCalendarView.value === 'month') {
        return monthGridDays(clubCalendarCursor.value).map(({ date, isCurrentMonth }) => ({
            key: date.toISOString(),
            label: fullFmt.format(date),
            dayNumber: date.getDate(),
            weekdayShort: weekdayShortFmt.format(date),
            date,
            isCurrentMonth,
            isToday: isSameDay(date, today),
            isWeekend: isWeekend(date),
            items: itemsInPeriod(date, new Date(date.getFullYear(), date.getMonth(), date.getDate() + 1)),
        }))
    }

    const days = clubCalendarView.value === 'day'
        ? [startOfDay(clubCalendarCursor.value)]
        : weekDays(clubCalendarCursor.value)
    return days.map((date) => ({
        key: date.toISOString(),
        label: fullFmt.format(date),
        dayNumber: date.getDate(),
        weekdayShort: weekdayShortFmt.format(date),
        date,
        isCurrentMonth: true,
        isToday: isSameDay(date, today),
        isWeekend: isWeekend(date),
        items: itemsInPeriod(date, new Date(date.getFullYear(), date.getMonth(), date.getDate() + 1)),
    }))
})
const calendarHasAnyItems = computed(() => calendarBuckets.value.some((bucket) => bucket.items.length > 0))
const monthAgendaBuckets = computed(() => calendarBuckets.value.filter((bucket) => bucket.isCurrentMonth && bucket.items.length > 0))
const expandedCalendarBuckets = ref([])
const calendarBucketLimit = computed(() => (clubCalendarView.value === 'month' ? 3 : 8))
const visibleCalendarItems = (bucket) => expandedCalendarBuckets.value.includes(bucket.key)
    ? bucket.items
    : bucket.items.slice(0, calendarBucketLimit.value)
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

let taskRequest = 0
let taskContext = 0
const loadAllTasks = computed(() => showAllClubTasks.value && activeWorkPanel.value === 'tasks')
watch([selectedClub, loadAllTasks], ([club], [previous]) => {
    taskContext++
    clubTasksSaving.value = false
    clubTasks.value = []
    clubTaskMeta.value = { members: [], teams: [] }
    if (club?.id !== previous?.id) {
        clearTaskComments()
        resetTaskDraft()
    }
    loadClubTasks()
}, { immediate: true })

watch(clubTaskSort, () => {
    if (activeWorkPanel.value === 'tasks') loadClubTasks()
})

async function loadClubTasks() {
    const request = ++taskRequest
    const clubId = selectedClubId.value
    const all = loadAllTasks.value
    clubTasksLoading.value = Boolean(clubId)
    clubTaskError.value = ''
    if (!clubId) return
    try {
        const path = '/api/v1/clubs/' + clubId + '/tasks'
        const params = { sort: clubTaskSort.value }
        const response = await window.axios.get(all ? '/api/v1/tasks' : path, { params })
        if (request !== taskRequest) return
        const local = all ? await window.axios.get(path, { params }) : response
        if (request !== taskRequest) return
        taskAccessDenied.value = false
        clubTasks.value = response.data.data || []
        clubTaskMeta.value = local.data.meta || { members: [], teams: [] }
        if (!editingTask.value && !taskDirty.value && clubTaskDraft.value.visibility !== defaultVisibility()) {
            resetTaskDraft()
        }
        if (editingTask.value && !clubTasks.value.some(task => task.id === editingTask.value.id && task.can_update)) {
            resetTaskDraft()
            clubTaskError.value = t('clubTaskEditor.unavailable')
        }
    } catch (error) {
        if (request !== taskRequest) return
        if ([401, 403, 404].includes(error?.response?.status)) {
            taskAccessDenied.value = true
            resetTaskDraft()
            clearTaskComments()
        }
        clubTasks.value = []
        clubTaskMeta.value = { members: [], teams: [] }
        clubTaskError.value = error?.response?.data?.message || t('Aufgaben konnten nicht geladen werden.')
    } finally {
        if (request === taskRequest) clubTasksLoading.value = false
    }
}

function startOfDay(value) {
    return new Date(value.getFullYear(), value.getMonth(), value.getDate())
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

const filteredTaskMembers = computed(() => {
    const q = participantSearch.value.trim().toLowerCase()
    const members = clubTaskMeta.value.members || []
    if (!q) return members
    return members.filter(m => String(m.name || '').toLowerCase().includes(q))
})

function toggleParticipant(memberId) {
    const id = Number(memberId)
    const current = (clubTaskDraft.value.participant_ids || []).map(Number)
    if (clubTaskDraft.value.assignment_mode === 'single') {
        clubTaskDraft.value.participant_ids = current.includes(id) ? [] : [id]
        return
    }
    clubTaskDraft.value.participant_ids = current.includes(id)
        ? current.filter(item => item !== id)
        : [...current, id]
}

watch(() => clubTaskDraft.value.assignment_mode, (mode) => {
    if (mode === 'single' && clubTaskDraft.value.participant_ids.length > 1) {
        clubTaskDraft.value.participant_ids = [clubTaskDraft.value.participant_ids[0]]
    }
})

function priorityBadgeClass(priority) {
    if (priority === 'urgent') return 'bg-red-500/15 text-readable-red'
    if (priority === 'high') return 'bg-amber-500/15 text-readable-amber'
    if (priority === 'low') return 'bg-card text-secondary opacity-75'
    return 'bg-card text-secondary'
}

function formatActivityDetail(entry) {
    const data = entry?.data || {}
    if (entry?.type === 'status_changed' && data.from && data.to) {
        return `${t(taskStatusLabels[data.from] || data.from)} → ${t(taskStatusLabels[data.to] || data.to)}`
    }
    if (entry?.type === 'progress_changed' && data.to) {
        return t(taskStatusLabels[data.to] || data.to)
    }
    if (entry?.type === 'checklist_updated' && data.item) {
        return `${data.item} (${data.done ? t('Erledigt') : t('Offen')})`
    }
    return ''
}

async function createTaskFromSystemAction(action) {
    const title = t(actionText[action.key]?.title || action.key)
    const desc = t(actionText[action.key]?.description || '')
    const href = action.href?.startsWith('http') ? action.href : `${window.location.origin}${action.href}`
    selectWorkPanel('tasks')
    resetTaskDraft()
    showTaskForm.value = true
    clubTaskDraft.value = {
        ...newTaskDraft(),
        title: `${title} (${formatNumber(action.count)})`,
        description: desc,
        priority: action.key === 'overdue_invoices' ? 'high' : 'normal',
        attachment_links: href ? [{ title, url: href }] : [],
    }
    originalDraft.value = JSON.stringify(clubTaskDraft.value)
    await nextTick()
    taskTitleInput.value?.focus({ preventScroll: true })
}

function resetTaskDraft() {
    taskAttempt.clear()
    editingTask.value = null
    taskStep.value = 'basic'
    participantSearch.value = ''
    clubTaskDraft.value = newTaskDraft()
    originalDraft.value = JSON.stringify(clubTaskDraft.value)
    if (draftFileInput.value) draftFileInput.value.value = ''
    clubTaskDraftFiles.value = []
}

async function openCreateTaskModal() {
    if (clubTasksSaving.value || clubTasksLoading.value) return
    resetTaskDraft()
    showTaskForm.value = true
    clubTaskError.value = ''
    await nextTick()
    taskTitleInput.value?.focus({ preventScroll: true })
}

async function cancelTaskEdit() {
    if (taskDirty.value && !(await confirmDialog({
        title: t('Änderungen verwerfen'),
        message: t('clubTaskEditor.discardDraft'),
        confirmText: t('Verwerfen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    }))) return
    resetTaskDraft()
    showTaskForm.value = false
    clubTaskError.value = ''
}

async function editTask(task) {
    if (!task.can_update || clubTasksSaving.value || Number(task.club_id) !== Number(selectedClubId.value)) return
    if (taskDirty.value && !(await confirmDialog({
        title: t('Änderungen verwerfen'),
        message: t('clubTaskEditor.discardDraft'),
        confirmText: t('Verwerfen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    }))) return
    resetTaskDraft()
    editingTask.value = task
    showTaskForm.value = true
    clubTaskError.value = ''
    clubTaskDraft.value = {
        title: task.title, description: task.description || '', priority: task.priority,
        status: task.status, visibility: task.visibility, assignment_mode: task.assignment_mode,
        participant_ids: [...new Set([...(task.participant_ids || []), task.assigned_to].filter(Boolean).map(Number))],
        team_id: task.team_id || '', start_at: task.start_at || '', due_at: task.due_at || '', due_time: task.due_time?.slice(0, 5) || '',
        checklist: (task.checklist || []).map(item => ({
            ...item,
            assigned_to: item.assigned_to || '',
            description: item.description || '',
            due_at: item.due_at || '',
            attachment_name: item.attachment_name || '',
            attachment_url: item.attachment_url || '',
            attachment_file_id: item.attachment_file_id || null,
            _pendingFile: null,
        })),
        attachment_links: (task.attachment_links || []).map(item => ({ title: item.title || '', url: item.url || '' })),
    }
    originalDraft.value = JSON.stringify(clubTaskDraft.value)
    await nextTick()
    taskTitleInput.value?.focus({ preventScroll: true })
}

async function selectChecklistItem(task, index) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!(task.can_toggle_checklist || task.can_update) || !clubId || clubTasksSaving.value) return
    const context = taskContext
    clubTaskError.value = ''
    clubTasksSaving.value = true
    try {
        const response = await window.axios.patch(`/api/v1/clubs/${clubId}/tasks/${task.id}/checklist/${index}`)
        if (context !== taskContext) return
        clubTasks.value = clubTasks.value.map(item => item.id === task.id ? response.data.data : item)
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Aufgabe konnte nicht aktualisiert werden.', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function leaveTask(task) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!task.can_leave || !clubId || clubTasksSaving.value) return
    const confirmed = await confirmDialog({
        title: t('Aufgabe verlassen'),
        message: `${t('Aufgabe wirklich verlassen?')}\n${task.title}`,
        confirmText: t('Verlassen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    })
    if (!confirmed) return
    const context = taskContext
    clubTaskError.value = ''
    clubTasksSaving.value = true
    try {
        await window.axios.post(`/api/v1/clubs/${clubId}/tasks/${task.id}/leave`)
        if (context !== taskContext) return
        clubTasks.value = clubTasks.value.filter(item => item.id !== task.id)
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Aufgabe konnte nicht verlassen werden.', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function quickCreateTask() {
    const title = quickTaskTitle.value.trim()
    if (!title || clubTasksSaving.value || clubTasksLoading.value || !selectedClubId.value) return
    const context = taskContext
    clubTaskError.value = ''
    clubTasksSaving.value = true
    try {
        const payload = {
            title,
            visibility: defaultVisibility(),
            priority: quickTaskPriority.value || 'normal',
            status: 'open',
            ...(quickTaskDueOffset.value !== null ? { due_at: formatIsoDateOffset(quickTaskDueOffset.value) } : {}),
        }
        const response = await window.axios.post('/api/v1/clubs/' + selectedClubId.value + '/tasks', payload, {
            headers: { 'Idempotency-Key': taskAttempt.forPayload(payload) },
        })
        if (context !== taskContext) return
        clubTasks.value = [response.data.data, ...clubTasks.value.filter(item => item.id !== response.data.data.id)]
        quickTaskTitle.value = ''
        quickTaskPriority.value = 'normal'
        quickTaskDueOffset.value = null
        taskAttempt.clear()
        showTaskNotice(t('Aufgabe wurde angelegt.'))
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Aufgabe konnte nicht gespeichert werden.', context, true)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function handleTaskFailure(error, fallback, context, retryable = false) {
    if (context !== taskContext) return
    const status = error?.response?.status
    const fieldErrors = error?.response?.data?.errors
    if (retryable && confirmationMissing(error)) {
        clubTaskError.value = submissionRetryHint(locale.value)
    } else if ([401, 403, 404, 409].includes(status)) {
        if (status === 401 || status === 403) {
            // A second network failure must not leave the revoked editor on screen.
            taskAccessDenied.value = true
            resetTaskDraft()
            clubTasks.value = []
            clubTaskMeta.value = { members: [], teams: [] }
            clearTaskComments()
        }
        await loadClubTasks()
        if (context !== taskContext) return
        clubTaskError.value = t(status === 409 ? 'clubTaskEditor.conflict' : 'clubTaskEditor.unavailable')
    } else if (status === 422 && fieldErrors && typeof fieldErrors === 'object') {
        const firstMessage = Object.values(fieldErrors).flat().find(Boolean)
        clubTaskError.value = firstMessage || error?.response?.data?.message || t(fallback)
        if (fieldErrors.team_id) {
            taskStep.value = 'basic'
            await nextTick()
            taskTeamSelect.value?.focus()
        }
    } else {
        clubTaskError.value = error?.response?.data?.message || t(fallback)
    }
    await nextTick()
    taskAlert.value?.focus()
}

async function deleteTask(task) {
    if (!task.can_delete || clubTasksSaving.value) return
    const confirmed = await confirmDialog({
        title: t('clubTaskEditor.delete'),
        message: `${t('clubTaskEditor.confirmDelete')}\n${task.title}`,
        confirmText: t('Löschen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    })
    if (!confirmed) return
    const context = taskContext
    clubTasksSaving.value = true
    clubTaskError.value = ''
    try {
        await window.axios.delete('/api/v1/clubs/' + task.club_id + '/tasks/' + task.id, { data: { revision: task.revision } })
        if (context !== taskContext) return
        clubTasks.value = clubTasks.value.filter(item => item.id !== task.id)
        commentAttempts.delete(task.id)
        delete clubTaskComments.value[task.id]
        if (editingTask.value?.id === task.id) resetTaskDraft()
    } catch (error) {
        await handleTaskFailure(error, 'clubTaskEditor.deleteFailed', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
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

async function saveTask() {
    if (clubTasksSaving.value || clubTasksLoading.value || !selectedClubId.value) return
    if (!clubTaskDraft.value.title.trim()) {
        taskStep.value = 'basic'
        await nextTick()
        taskTitleInput.value?.focus()
        clubTaskError.value = t('clubTaskEditor.required')
        return
    }
    if (clubTaskDraft.value.visibility === 'team' && !clubTaskDraft.value.team_id) {
        taskStep.value = 'basic'
        await nextTick()
        taskTeamSelect.value?.focus()
        clubTaskError.value = t('Bitte wähle ein Team für Team-Aufgaben aus.')
        return
    }
    const original = editingTask.value
    clubTaskError.value = ''
    const context = taskContext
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
            start_at: clubTaskDraft.value.start_at || null,
            due_at: clubTaskDraft.value.due_at || null,
            participant_ids: participantIds,
            due_time: clubTaskDraft.value.due_at && clubTaskDraft.value.due_time || null,
            checklist: clubTaskDraft.value.checklist
                .filter(item => item.title.trim())
                .map(item => ({
                    title: item.title.trim(),
                    done: Boolean(item.done),
                    assigned_to: item.assigned_to ? Number(item.assigned_to) : null,
                    description: (item.description || '').trim() || null,
                    due_at: item.due_at || null,
                    attachment_name: (item.attachment_name || '').trim() || null,
                    attachment_url: (item.attachment_url || '').trim() || null,
                    attachment_file_id: item.attachment_file_id ? Number(item.attachment_file_id) : null,
                })),
            attachment_links: (clubTaskDraft.value.attachment_links || [])
                .map(item => ({ title: (item.title || '').trim(), url: (item.url || '').trim() }))
                .filter(item => item.url),
        }
        const path = '/api/v1/clubs/' + selectedClubId.value + '/tasks'
        if (original) {
            const before = JSON.parse(originalDraft.value)
            // Keep assignment progress, checklist owners and untouched link titles intact.
            if (before.status === clubTaskDraft.value.status) delete payload.status
            if (JSON.stringify(before.attachment_links) === JSON.stringify(clubTaskDraft.value.attachment_links)) delete payload.attachment_links
            if (before.assignment_mode === payload.assignment_mode && JSON.stringify(before.participant_ids) === JSON.stringify(participantIds)) {
                delete payload.participant_ids
                delete payload.assigned_to
                delete payload.assignment_mode
            }
        }
        const response = original
            ? await window.axios.put(path + '/' + original.id, { ...payload, revision: original.revision, updated_at: original.updated_at })
            : await window.axios.post(path, payload, {
                headers: { 'Idempotency-Key': taskAttempt.forPayload(payload) },
            })
        if (context !== taskContext) return
        const task = response.data.data
        const files = clubTaskDraftFiles.value
        const pendingChecklistFiles = clubTaskDraft.value.checklist
            .filter(item => item.title.trim())
            .map((item, idx) => ({ idx, file: item._pendingFile }))
            .filter(entry => entry.file)
        clubTasks.value = [task, ...clubTasks.value.filter(item => item.id !== task.id)]
        resetTaskDraft()
        showTaskForm.value = false
        showTaskNotice(t(original ? 'Aufgabe wurde aktualisiert.' : 'Aufgabe wurde angelegt.'))
        if (files.length || pendingChecklistFiles.length) {
            try {
                if (files.length) {
                    await sendAttachments(selectedClubId.value, task.id, files)
                }
                if (pendingChecklistFiles.length) {
                    let latestTask = task
                    const updatedChecklist = (latestTask.checklist || []).map(item => ({
                        title: item.title,
                        done: Boolean(item.done),
                        assigned_to: item.assigned_to ? Number(item.assigned_to) : null,
                        description: item.description || null,
                        due_at: item.due_at || null,
                        attachment_name: item.attachment_name || null,
                        attachment_url: item.attachment_url || null,
                        attachment_file_id: item.attachment_file_id ? Number(item.attachment_file_id) : null,
                    }))
                    for (const entry of pendingChecklistFiles) {
                        const prevIds = new Set((latestTask.attachments || []).map(a => a.id))
                        const uploadRes = await sendAttachments(selectedClubId.value, task.id, [entry.file])
                        latestTask = uploadRes.data?.data || latestTask
                        const uploaded = (latestTask.attachments || []).find(a => !prevIds.has(a.id)) || (latestTask.attachments || []).slice(-1)[0]
                        if (uploaded && updatedChecklist[entry.idx]) {
                            updatedChecklist[entry.idx].attachment_file_id = uploaded.id
                            updatedChecklist[entry.idx].attachment_name = uploaded.display_name || entry.file.name
                            updatedChecklist[entry.idx].attachment_url = uploaded.url
                        }
                    }
                    await window.axios.put(path + '/' + task.id, {
                        checklist: updatedChecklist,
                        revision: latestTask.revision,
                        updated_at: latestTask.updated_at,
                    })
                }
            } catch (error) {
                if ([401, 403, 404].includes(error?.response?.status)) {
                    await handleTaskFailure(error, 'clubTaskEditor.attachmentFailed', context)
                } else if (context === taskContext) {
                    clubTaskError.value = t('clubTaskEditor.attachmentFailed')
                }
                return
            }
            if (context === taskContext) await loadClubTasks()
        }
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Aufgabe konnte nicht gespeichert werden.', context, !original)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function updateClubTask(task, payload) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!clubId || clubTasksSaving.value || !(task.can_update || task.can_update_progress)) return
    const context = taskContext
    clubTaskError.value = ''
    clubTasksSaving.value = true
    try {
        const personalProgress = task.can_update_progress && Object.keys(payload).length === 1 && payload.status
        const response = await window.axios.put(
            personalProgress ? `/api/v1/clubs/${clubId}/tasks/${task.id}/progress` : `/api/v1/clubs/${clubId}/tasks/${task.id}`,
            personalProgress ? { ...payload, expected_status: task.my_progress || 'open' }
                : { ...payload, revision: task.revision, updated_at: task.updated_at },
        )
        if (context !== taskContext) return
        clubTasks.value = clubTasks.value.map((item) => item.id === task.id ? response.data.data : item)
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Aufgabe konnte nicht aktualisiert werden.', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function respondToClubTaskAssignment(task, accepted) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!clubId || clubTasksSaving.value) return
    const context = taskContext
    clubTasksSaving.value = true
    try {
        const action = accepted ? 'accept' : 'decline'
        const response = await window.axios.post(`/api/v1/clubs/${clubId}/tasks/${task.id}/assignment/${action}`)
        if (context !== taskContext) return
        if (accepted) {
            clubTasks.value = clubTasks.value.map((item) => item.id === task.id ? response.data.data : item)
        } else {
            clubTasks.value = clubTasks.value.filter((item) => item.id !== task.id)
        }
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Antwort konnte nicht gespeichert werden.', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function addClubTaskComment(task) {
    const body = String(clubTaskComments.value[task.id] || '').trim()
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!body || !clubId || clubTasksSaving.value) return
    clubTaskError.value = ''
    const context = taskContext
    clubTasksSaving.value = true
    try {
        const attempt = commentAttempts.get(task.id) ?? pendingSubmission()
        commentAttempts.set(task.id, attempt)
        await window.axios.post(`/api/v1/clubs/${clubId}/tasks/${task.id}/comments`, { body }, {
            headers: { 'Idempotency-Key': attempt.forPayload({ body }) },
        })
        if (context !== taskContext) return
        commentAttempts.delete(task.id)
        if (clubTaskComments.value[task.id]?.trim() === body) clubTaskComments.value[task.id] = ''
        await loadClubTasks()
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Kommentar konnte nicht gespeichert werden.', context, true)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function editClubTaskComment(task, { comment, body }) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!clubId || !comment?.id || !body || clubTasksSaving.value) return
    const context = taskContext
    clubTaskError.value = ''
    clubTasksSaving.value = true
    try {
        await window.axios.put(`/api/v1/clubs/${clubId}/tasks/${task.id}/comments/${comment.id}`, { body })
        if (context === taskContext) await loadClubTasks()
    } catch (error) {
        if (context === taskContext) await handleTaskFailure(error, 'Kommentar konnte nicht gespeichert werden.', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function deleteClubTaskComment(task, comment) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!clubId || !comment?.id || clubTasksSaving.value) return
    const confirmed = await confirmDialog({
        title: t('Kommentar löschen'),
        message: t('Kommentar wirklich löschen?'),
        confirmText: t('Löschen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    })
    if (!confirmed) return
    const context = taskContext
    clubTaskError.value = ''
    clubTasksSaving.value = true
    try {
        await window.axios.delete(`/api/v1/clubs/${clubId}/tasks/${task.id}/comments/${comment.id}`)
        if (context === taskContext) await loadClubTasks()
    } catch (error) {
        if (context === taskContext) await handleTaskFailure(error, 'Kommentar konnte nicht gelöscht werden.', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

async function detachTaskFile(task, file) {
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!(file.can_detach ?? task.can_update) || !clubId || !file.id || clubTasksSaving.value) return
    const confirmed = await confirmDialog({
        title: t('clubTaskEditor.detach'),
        message: `${t('clubTaskEditor.confirmDetach')}\n${file.display_name}`,
        confirmText: t('Entfernen'),
        cancelText: t('Abbrechen'),
        tone: 'danger',
    })
    if (!confirmed) return
    const context = taskContext
    clubTaskError.value = ''
    clubTasksSaving.value = true
    try {
        await window.axios.delete(`/api/v1/clubs/${clubId}/tasks/${task.id}/attachments/${file.id}`)
        if (context === taskContext) {
            await loadClubTasks()
            if (editingTask.value?.id === task.id) {
                editingTask.value = clubTasks.value.find(item => item.id === task.id) || editingTask.value
            }
        }
    } catch (error) {
        if (context === taskContext) await handleTaskFailure(error, 'clubTaskEditor.detachFailed', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
    }
}

function sendAttachments(clubId, taskId, files) {
    const form = new FormData()
    files.forEach(file => form.append('attachments[]', file))
    return window.axios.post(`/api/v1/clubs/${clubId}/tasks/${taskId}/attachments`, form)
}

async function handleChecklistFileChange(item, event) {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    if (editingTask.value && selectedClubId.value) {
        clubTaskError.value = ''
        clubTasksSaving.value = true
        try {
            const prevIds = new Set((editingTask.value.attachments || []).map(a => a.id))
            const res = await sendAttachments(selectedClubId.value, editingTask.value.id, [file])
            const updatedTask = res.data?.data
            if (updatedTask) {
                editingTask.value = updatedTask
                clubTasks.value = clubTasks.value.map(t => t.id === updatedTask.id ? updatedTask : t)
                const uploaded = (updatedTask.attachments || []).find(a => !prevIds.has(a.id)) || (updatedTask.attachments || []).slice(-1)[0]
                if (uploaded) {
                    item.attachment_file_id = uploaded.id
                    item.attachment_name = uploaded.display_name || file.name
                    item.attachment_url = uploaded.url
                    item._pendingFile = null
                }
            }
        } catch (error) {
            clubTaskError.value = t('clubTaskEditor.attachmentFailed')
        } finally {
            clubTasksSaving.value = false
        }
    } else {
        item._pendingFile = file
        item.attachment_name = file.name
        item.attachment_url = ''
        item.attachment_file_id = null
    }
}

function clearChecklistAttachment(item) {
    item._pendingFile = null
    item.attachment_name = ''
    item.attachment_url = ''
    item.attachment_file_id = null
}

async function uploadClubTaskAttachments(task, event) {
    const files = Array.from(event.target.files || [])
    event.target.value = ''
    const clubId = Number(task.club_id || selectedClubId.value)
    if (!files.length || !clubId || clubTasksSaving.value) return
    clubTaskError.value = ''
    const context = taskContext
    clubTasksSaving.value = true
    try {
        await sendAttachments(clubId, task.id, files)
        if (context !== taskContext) return
        await loadClubTasks()
    } catch (error) {
        if (context !== taskContext) return
        await handleTaskFailure(error, 'Anhang konnte nicht hochgeladen werden.', context)
    } finally {
        if (context === taskContext) clubTasksSaving.value = false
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
                        {{ activeCockpitView === 'tasks' ? t('To-dos') : activeCockpitView === 'calendar' ? t('Kalender') : activeCockpitView === 'jobs' ? t('teams_workspace.jobs.title') : activeCockpitView === 'setup' ? t('clubCockpitSetup.navigation') : t('Vereins-Cockpit') }}
                    </h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-secondary">
                        {{ activeCockpitView === 'tasks'
                            ? t('Aufgaben erstellen, Verantwortliche festlegen und Fortschritt gemeinsam verfolgen.')
                            : activeCockpitView === 'calendar'
                                ? t('Termine und Fristen des Vereins übersichtlich planen und prüfen.')
                                : activeCockpitView === 'jobs'
                                    ? t('teams_workspace.jobs.intro')
                                    : t('Alle wichtigen Vereinssignale an einem Ort: Anfragen, Beiträge, Termine, Speicher und nächste Aufgaben.') }}
                    </p>
                </div>

                <label v-if="clubs.length > 1 || (clubs.length && !selectedClub)" class="block">
                    <span class="mb-2 block text-xs font-bold uppercase text-secondary">{{ t('Verein') }}</span>
                    <select :value="selectedClubId" :disabled="switching || clubTasksSaving" @change="changeClub($event, selectedClubId)" class="w-full rounded-lg border-border bg-inputBg text-sm font-semibold text-primary">
                        <option v-if="!selectedClub" disabled :value="null">{{ t('Verein auswählen') }}</option>
                        <option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option>
                    </select>
                </label>
            </div>

            <div v-if="selectedClub && activeCockpitView === 'overview'" class="border-t border-border px-4 py-2">
                <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-bold text-primary">{{ selectedClub.name }}</h2>
                            <span
                                v-if="selectedClub.verification_status"
                                class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="selectedClub.verification_status === 'verified'
                                    ? 'bg-success/15 text-readable-emerald'
                                    : selectedClub.verification_status === 'rejected'
                                        ? 'bg-error/15 text-readable-red'
                                        : 'bg-warning/15 text-readable-amber'"
                            >
                                <i
                                    :class="selectedClub.verification_status === 'verified'
                                        ? 'las la-check-circle'
                                        : selectedClub.verification_status === 'rejected'
                                            ? 'las la-times-circle'
                                            : 'las la-clock'"
                                    aria-hidden="true"
                                ></i>
                                {{ selectedClub.verification_status === 'verified'
                                    ? t('Freigegeben')
                                    : selectedClub.verification_status === 'rejected'
                                        ? t('Abgelehnt')
                                        : t('Wartet auf Prüfung') }}
                            </span>
                            <span
                                v-if="selectedClub.is_official"
                                class="inline-flex items-center gap-1 rounded-full bg-success/15 px-2.5 py-0.5 text-xs font-semibold text-readable-emerald"
                            >
                                <i class="las la-certificate" aria-hidden="true"></i>
                                {{ t('Offizieller Verein') }}
                            </span>
                        </div>
                        <p
                            v-if="selectedClub.verification_status === 'pending_verification'"
                            class="mt-1 text-xs text-readable-amber"
                        >
                            {{ t('Die Admin-Prüfung läuft noch.') }}
                            <template v-if="selectedClub.requested_official_club_number">
                                · {{ t('Beantragte Vereinsnummer') }}: {{ selectedClub.requested_official_club_number }}
                            </template>
                        </p>
                        <p
                            v-else-if="selectedClub.verification_status === 'rejected'"
                            class="mt-1 text-xs text-readable-red"
                        >
                            {{ t('Die Vereinsprüfung wurde abgelehnt.') }}
                            <template v-if="selectedClub.verification_notes"> · {{ selectedClub.verification_notes }}</template>
                            <Link :href="route('auth.clubs.show', selectedClub.id)" class="ms-1 underline">
                                {{ t('Vereinsdaten prüfen') }}
                            </Link>
                        </p>
                        <p class="mt-1 text-sm text-secondary">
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
            <Link
                :href="route('auth.clubs.show', selectedClub.id)"
                class="inline-flex min-h-11 min-w-max flex-1 items-center justify-center gap-2 rounded-lg px-4 text-sm font-bold text-secondary transition hover:bg-inputBg hover:text-primary"
            >
                <i class="las la-id-card text-lg" aria-hidden="true"></i>
                {{ t('Profil') }}
            </Link>
        </nav>


        <ClubTaskNotification v-if="taskLink && !clubTasksLoading && !linkedTask && (!clubTaskError || taskAccessDenied)" />
        <p v-if="!selectedClub && clubs.length" role="status" class="surface-card p-4">{{ t('Verein auswählen') }}</p>
        <section v-else-if="!selectedClub" class="surface-card overflow-hidden">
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



            <section v-if="activeCockpitView === 'overview' && shortcuts.length" class="surface-card space-y-3 p-4" aria-labelledby="club-shortcuts">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="club-shortcuts" class="text-lg font-bold text-primary">{{ shortcutLabels.title }}</h2>
                    <button v-if="!shortcutDraft" type="button" class="min-h-11 text-sm font-bold text-readable-accent"
                        @click="shortcutDraft = shortcuts.map(item => item.key); shortcutError = false">{{ shortcutLabels.edit }}</button>
                </div>
                <form v-if="shortcutDraft" class="space-y-3" @submit.prevent="saveShortcuts">
                    <fieldset>
                        <legend class="mb-2 text-sm text-secondary">{{ shortcutLabels.hint }} <span aria-live="polite">{{ shortcutDraft.length }} / 5</span></legend>
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            <label v-for="item in shortcutOptions" :key="item.key" class="flex min-h-11 items-center gap-2 rounded-lg border border-border px-3 text-sm text-primary">
                                <input v-model="shortcutDraft" type="checkbox" :value="item.key"
                                    :disabled="shortcutDraft.includes(item.key) ? shortcutDraft.length === 1 : shortcutDraft.length >= 5" />
                                {{ item.label }}
                            </label>
                        </div>
                    </fieldset>
                    <p v-if="shortcutError" role="alert" class="text-readable-red">{{ shortcutLabels.failed }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="min-h-11 rounded-lg bg-buttonPrimary px-4 font-bold text-buttonTextPrimary">{{ t('Speichern') }}</button>
                        <button type="button" class="min-h-11 px-4 text-primary" @click="shortcutDraft = null">{{ t('Abbrechen') }}</button>
                    </div>
                </form>
                <div v-else class="flex flex-wrap gap-2">
                    <Link v-for="item in shortcuts" :key="item.key" :href="item.href"
                        class="inline-flex min-h-11 items-center rounded-lg border border-border bg-inputBg/50 px-3 py-2 text-sm font-semibold text-primary hover:border-borderHover">
                        {{ item.label }}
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
                        <div
                            v-for="action in selectedClub.actions"
                            :key="action.key"
                            class="flex items-center gap-2 rounded-lg border border-border bg-inputBg/50 p-3 transition hover:border-borderHover"
                        >
                            <Link :href="action.href" class="flex min-w-0 flex-1 items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-card text-readable-accent">
                                    <i :class="[action.icon, 'text-xl']"></i>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-bold text-primary">{{ t(actionText[action.key]?.title || action.key) }}</span>
                                    <span class="block text-xs leading-5 text-secondary">{{ t(actionText[action.key]?.description || '') }}</span>
                                </span>
                                <span class="rounded-full bg-card px-2 py-1 text-xs font-bold text-primary">{{ formatNumber(action.count) }}</span>
                            </Link>
                            <button
                                v-if="!taskAccessDenied"
                                type="button"
                                class="min-h-10 shrink-0 rounded-lg border border-border bg-card px-2.5 text-xs font-bold text-readable-accent hover:border-borderHover"
                                :title="t('Als Aufgabe zuweisen')"
                                @click="createTaskFromSystemAction(action)"
                            >
                                <i class="las la-plus mr-1" aria-hidden="true"></i>{{ t('Aufgabe') }}
                            </button>
                        </div>
                    </div>
                </div>

                <div class="surface-card p-5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Kalender') }}</p>
                            <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Nächste Termine') }}</h2>
                        </div>
                        <button type="button" class="min-h-10 text-sm font-bold text-readable-accent" @click="selectWorkPanel('calendar')">{{ t('clubCalendar.open') }}</button>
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

            <section
                v-if="activeCockpitView === 'overview' && selectedClub && (selectedClub.approval_inbox?.items || []).length"
                class="surface-card p-5"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Genehmigungs-Postfach') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Offene Freigaben & Vereinsbetrieb') }}</h2>
                    </div>
                    <span
                        class="rounded-full px-3 py-1 text-xs font-bold"
                        :class="(selectedClub.approval_inbox?.total || 0) > 0 ? 'bg-warning/15 text-readable-amber' : 'bg-success/15 text-readable-emerald'"
                    >
                        {{ selectedClub.approval_inbox?.total || 0 }} {{ t('offen') }}
                    </span>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Link
                        v-for="inboxItem in selectedClub.approval_inbox.items"
                        :key="inboxItem.key"
                        :href="inboxItem.href"
                        class="flex items-center justify-between gap-3 rounded-lg border border-border bg-inputBg/40 p-4 transition hover:border-air-blue/50 hover:bg-inputBg"
                    >
                        <span class="text-sm font-semibold text-primary">{{ t(inboxItem.label) }}</span>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-sm font-bold"
                            :class="inboxItem.count > 0 ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-card text-secondary'"
                        >
                            {{ inboxItem.count }}
                        </span>
                    </Link>
                </div>
            </section>

            <section v-if="activeCockpitView === 'overview' && selectedClub" class="surface-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase text-readable-accent">{{ t('Audit-Log') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ t('Letzte Vereinsaktivitäten') }}</h2>
                    </div>
                    <Link
                        :href="`${route('auth.clubs.administration', selectedClub.id)}?tab=audit`"
                        class="inline-flex min-h-10 items-center gap-1.5 text-sm font-bold text-readable-accent hover:underline"
                    >
                        <span>{{ t('Alle Logs in der Vereinsverwaltung öffnen') }}</span>
                        <i class="las la-arrow-right" aria-hidden="true"></i>
                    </Link>
                </div>

                <div v-if="(selectedClub.recent_audit_logs || []).length" class="mt-4 divide-y divide-border rounded-lg border border-border bg-inputBg/30">
                    <div
                        v-for="entry in selectedClub.recent_audit_logs"
                        :key="entry.id"
                        class="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-primary">{{ entry.label }}</p>
                            <p class="text-xs text-secondary">
                                {{ entry.actor?.name || t('System') }}
                            </p>
                        </div>
                        <span class="whitespace-nowrap text-xs text-secondary">
                            {{ formatDateTime(entry.created_at) }}
                        </span>
                    </div>
                </div>

                <div v-else class="mt-4 rounded-lg border border-dashed border-border p-6 text-center text-sm text-secondary">
                    {{ t('Noch keine aktuellen Vereinsaktivitäten in den letzten 7 Tagen.') }}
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
                            v-if="step.action_path && step.action_label"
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

            <section v-if="activeCockpitView === 'setup' && selectedClub.can_delete" class="surface-card border-error/40 p-5">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-error/10 text-readable-red">
                            <i class="las la-trash-alt text-2xl" aria-hidden="true"></i>
                        </span>
                        <div>
                            <p class="text-xs font-bold uppercase text-readable-red">{{ t('Gefahrenzone') }}</p>
                            <h2 class="mt-1 text-lg font-bold text-primary">{{ t('Verein löschen') }}</h2>
                            <p class="mt-1 text-sm leading-6 text-secondary">
                                {{ t('Starte den geschützten Löschvorgang für diesen Verein inkl. Finanzexport-Prüfung, Bestätigungscode und Widerrufsfrist.') }}
                            </p>
                        </div>
                    </div>
                    <Link
                        :href="route('auth.clubs.settings.deletion', selectedClub.id)"
                        class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg border border-error bg-error/10 px-4 py-2 text-sm font-bold text-readable-red transition hover:bg-error/20"
                    >
                        <i class="las la-trash-alt" aria-hidden="true"></i>
                        {{ t('Verein löschen') }}
                    </Link>
                </div>
            </section>

            <section v-if="activeCockpitView === 'jobs' && selectedClub.jobs_workspace" class="space-y-4">
                <div
                    v-if="jobsNotice"
                    class="rounded-xl border px-4 py-3 text-sm"
                    :class="jobsNotice.type === 'error'
                        ? 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300'
                        : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'"
                >
                    {{ jobsNotice.message }}
                </div>
                <TeamsClubJobsSection
                    :club="selectedClub.jobs_workspace"
                    :open-job-modal="openJobModal"
                    :edit-job="editJob"
                    :delete-job="deleteJob"
                />
            </section>

            <section v-if="activeCockpitView === 'tasks' || activeCockpitView === 'calendar'" class="surface-card p-4 sm:p-5 [overflow-wrap:anywhere]">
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
                            <input v-model="showAllClubTasks" :disabled="clubTasksSaving" type="checkbox" class="rounded border-border text-readable-accent focus:ring-buttonPrimary" />
                            {{ t('Alle meine Vereine') }}
                        </label>
                        <div class="inline-flex flex-wrap gap-1 rounded-lg border border-border bg-inputBg p-1">
                            <button type="button" :aria-pressed="activeWorkPanel === 'tasks'" :class="['rounded-md px-3 py-2 text-sm font-bold', activeWorkPanel === 'tasks' ? 'bg-card text-primary shadow-sm' : 'text-secondary']" @click="selectWorkPanel('tasks')">
                                <i class="las la-tasks mr-1" aria-hidden="true"></i>{{ t('To-dos') }}
                            </button>
                            <button type="button" :aria-pressed="activeWorkPanel === 'calendar'" :class="['rounded-md px-3 py-2 text-sm font-bold', activeWorkPanel === 'calendar' ? 'bg-card text-primary shadow-sm' : 'text-secondary']" @click="selectWorkPanel('calendar')">
                                <i class="las la-calendar-alt mr-1" aria-hidden="true"></i>{{ t('Kalender') }}
                            </button>
                        </div>
                        <button
                            type="button"
                            class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-border px-4 text-sm font-bold text-primary transition hover:border-borderHover"
                            :disabled="clubTasksLoading || clubTasksSaving"
                            @click="loadClubTasks"
                        >
                            <i class="las la-sync" aria-hidden="true"></i>
                            {{ t('Aktualisieren') }}
                        </button>
                    </div>
                </div>

                <div v-if="clubTaskError" ref="taskAlert" tabindex="-1" role="alert" class="mt-4 rounded-lg border border-red-400/40 bg-red-500/10 p-3 text-sm font-semibold text-readable-red">
                    {{ clubTaskError }}
                </div>

                <div v-if="activeWorkPanel === 'calendar'" class="mt-5">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-inputBg/40 p-4">
                        <div class="inline-flex flex-wrap rounded-lg border border-border bg-card p-1">
                            <button v-for="view in ['day', 'week', 'month', 'year']" :key="view" type="button" :aria-pressed="clubCalendarView === view" :class="['rounded-md px-3 py-2 text-sm font-bold', clubCalendarView === view ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary']" @click="clubCalendarView = view">
                                {{ t('clubCalendar.' + view) }}
                            </button>
                            <button type="button" class="min-h-10 rounded-md px-3 text-sm font-bold text-readable-accent hover:bg-inputBg" @click="clubCalendarCursor = new Date()">{{ t('clubCalendar.today') }}</button>
                        </div>
                        <button v-if="!taskAccessDenied" type="button" class="min-h-10 rounded-lg border border-border bg-card px-3 text-sm font-bold text-primary hover:border-primary" :disabled="clubTasksLoading || clubTasksSaving" @click="openCalendarEditor()">
                            <i class="las la-plus" aria-hidden="true"></i> {{ t('clubTaskEditor.add') }}
                        </button>
                        <div class="flex items-center justify-between gap-2">
                            <button type="button" :aria-label="t('Zurück')" :title="t('Zurück')" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-border text-primary" @click="moveClubCalendar(-1)">
                                <i class="las la-angle-left rtl:rotate-180" aria-hidden="true"></i>
                            </button>
                            <strong aria-live="polite" class="min-w-0 text-center text-primary">{{ calendarTitle }}</strong>
                            <button type="button" :aria-label="t('Weiter')" :title="t('Weiter')" class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-border text-primary" @click="moveClubCalendar(1)">
                                <i class="las la-angle-right rtl:rotate-180" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Month view: classic 7-column Mon-Sun grid on md+, compact agenda on mobile -->
                    <div v-if="clubCalendarView === 'month'" class="mt-4 space-y-3">
                        <div class="hidden overflow-hidden rounded-xl border border-border bg-border md:block">
                            <div class="grid grid-cols-7 gap-px bg-border">
                                <div v-for="weekday in calendarWeekdayHeaders" :key="weekday.key"
                                    :class="['px-3 py-2 text-center text-xs font-bold uppercase tracking-wider', weekday.isWeekend ? 'bg-inputBg/60 text-secondary' : 'bg-card text-secondary']">
                                    {{ weekday.label }}
                                </div>
                            </div>
                            <div class="mt-px grid grid-cols-7 gap-px bg-border">
                                <article v-for="bucket in calendarBuckets" :key="bucket.key"
                                    :class="[
                                        'group flex min-h-[7.5rem] flex-col p-2 transition-colors',
                                        !bucket.isCurrentMonth ? 'bg-inputBg/20 opacity-45' : bucket.isWeekend ? 'bg-inputBg/40' : 'bg-card',
                                        bucket.isToday ? 'ring-1 ring-inset ring-primary/50' : '',
                                    ]">
                                    <div class="flex items-center justify-between gap-1">
                                        <button type="button" :aria-label="bucket.label" :title="bucket.label"
                                            :class="[
                                                'flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold transition-colors',
                                                bucket.isToday ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-primary hover:bg-inputBg',
                                            ]"
                                            @click="openCalendarBucket(bucket.date)">
                                            {{ bucket.dayNumber }}
                                        </button>
                                        <div class="flex items-center gap-1">
                                            <span v-if="bucket.items.length" class="rounded-full bg-inputBg px-1.5 py-0.5 text-[11px] font-bold text-secondary">
                                                {{ bucket.items.length }}
                                            </span>
                                            <button v-if="!taskAccessDenied && bucket.isCurrentMonth" type="button"
                                                :aria-label="t('clubTaskEditor.add') + ' · ' + bucket.label"
                                                :title="t('clubTaskEditor.add')"
                                                class="flex h-6 w-6 items-center justify-center rounded-md text-secondary opacity-0 transition-opacity hover:bg-inputBg hover:text-primary focus-visible:opacity-100 group-hover:opacity-100"
                                                @click="openCalendarEditorForDate(bucket.date)">
                                                <i class="las la-plus text-xs" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </div>
                                    <div v-if="bucket.items.length" class="mt-1.5 space-y-1">
                                        <button v-for="item in visibleCalendarItems(bucket)" :key="item.id" type="button" aria-haspopup="dialog"
                                            :title="item.title + ' · ' + item.label"
                                            class="flex w-full min-w-0 items-center gap-1.5 rounded-md bg-inputBg/70 px-2 py-1 text-start text-xs font-semibold text-primary hover:bg-inputBg focus-visible:ring-2 focus-visible:ring-primary"
                                            @click="calendarSelection = item.id">
                                            <i aria-hidden="true" :class="[item.icon, item.type === 'task' ? 'text-readable-emerald' : 'text-readable-accent', 'shrink-0 text-sm']"></i>
                                            <span class="truncate">{{ item.title }}</span>
                                        </button>
                                        <button v-if="bucket.items.length > calendarBucketLimit" type="button"
                                            class="w-full rounded-md px-1.5 py-0.5 text-start text-xs font-bold text-readable-accent hover:bg-inputBg"
                                            :aria-expanded="expandedCalendarBuckets.includes(bucket.key)"
                                            @click="toggleCalendarBucket(bucket.key)">
                                            {{ expandedCalendarBuckets.includes(bucket.key) ? t('clubCalendar.less') : t('clubCalendar.more', { count: bucket.items.length - calendarBucketLimit }) }}
                                        </button>
                                    </div>
                                </article>
                            </div>
                        </div>

                        <div class="space-y-2 md:hidden">
                            <article v-for="bucket in monthAgendaBuckets" :key="bucket.key" class="rounded-lg border border-border bg-inputBg/40 p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <button type="button" class="text-start text-sm font-bold text-primary hover:underline" @click="openCalendarBucket(bucket.date)">
                                        {{ bucket.label }}
                                    </button>
                                    <span class="rounded-full bg-card px-2 py-0.5 text-xs font-bold text-secondary">{{ bucket.items.length }}</span>
                                </div>
                                <div class="mt-2 space-y-1.5">
                                    <button v-for="item in bucket.items" :key="item.id" type="button" aria-haspopup="dialog"
                                        class="flex w-full min-w-0 [overflow-wrap:anywhere] items-start gap-2.5 rounded-lg bg-card px-3 py-2.5 text-start hover:ring-1 focus-visible:ring-2 focus-visible:ring-primary"
                                        @click="calendarSelection = item.id">
                                        <i aria-hidden="true" :class="[item.icon, item.type === 'task' ? 'text-readable-emerald' : 'text-readable-accent', 'mt-0.5 text-base']"></i>
                                        <span class="min-w-0 flex-1 break-words">
                                            <span class="block text-sm font-bold text-primary">{{ item.title }}</span>
                                            <span class="block text-xs text-secondary">{{ item.label }}</span>
                                        </span>
                                    </button>
                                </div>
                            </article>
                        </div>

                        <p v-if="!calendarHasAnyItems" class="rounded-lg border border-border bg-inputBg/30 px-4 py-3 text-center text-sm text-secondary">
                            {{ t('clubCalendar.empty') }}
                        </p>
                    </div>

                    <!-- Week view: 7-column grid on lg+, stacked compact days on mobile/tablet -->
                    <div v-else-if="clubCalendarView === 'week'" class="mt-4 space-y-3">
                        <div class="grid grid-cols-1 gap-2 lg:grid-cols-7">
                            <article v-for="bucket in calendarBuckets" :key="bucket.key"
                                :class="[
                                    'group flex flex-col rounded-xl border p-3 transition-colors',
                                    bucket.isToday ? 'border-primary/60 bg-card' : bucket.isWeekend ? 'border-border bg-inputBg/35' : 'border-border bg-card',
                                ]">
                                <div class="flex items-center justify-between gap-2">
                                    <button type="button" :aria-label="bucket.label" class="flex min-w-0 items-center gap-2 text-start hover:underline" @click="openCalendarBucket(bucket.date)">
                                        <span :class="['flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-sm font-bold', bucket.isToday ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-inputBg text-primary']">
                                            {{ bucket.dayNumber }}
                                        </span>
                                        <span class="truncate text-xs font-bold uppercase tracking-wide text-secondary">
                                            {{ bucket.weekdayShort }}
                                        </span>
                                    </button>
                                    <div class="flex items-center gap-1">
                                        <span v-if="bucket.items.length" class="rounded-full bg-inputBg px-2 py-0.5 text-xs font-bold text-secondary">
                                            {{ bucket.items.length }}
                                        </span>
                                        <button v-if="!taskAccessDenied" type="button"
                                            :aria-label="t('clubTaskEditor.add') + ' · ' + bucket.label"
                                            :title="t('clubTaskEditor.add')"
                                            class="flex h-7 w-7 items-center justify-center rounded-md text-secondary opacity-0 transition-opacity hover:bg-inputBg hover:text-primary focus-visible:opacity-100 group-hover:opacity-100"
                                            @click="openCalendarEditorForDate(bucket.date)">
                                            <i class="las la-plus text-xs" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                                <div v-if="bucket.items.length" class="mt-3 space-y-2">
                                    <button v-for="item in visibleCalendarItems(bucket)" :key="item.id" type="button" aria-haspopup="dialog"
                                        class="flex w-full min-w-0 [overflow-wrap:anywhere] scroll-mt-40 scroll-mb-28 items-start gap-2 rounded-lg bg-inputBg/60 px-2.5 py-2 text-start hover:bg-inputBg focus-visible:ring-2 focus-visible:ring-primary"
                                        @click="calendarSelection = item.id">
                                        <i aria-hidden="true" :class="[item.icon, item.type === 'task' ? 'text-readable-emerald' : 'text-readable-accent', 'mt-0.5 shrink-0 text-base']"></i>
                                        <span class="min-w-0 flex-1 break-words">
                                            <span class="block text-xs font-bold text-primary">{{ item.title }}</span>
                                            <span class="block text-[11px] text-secondary">{{ item.label }}</span>
                                        </span>
                                    </button>
                                    <button v-if="bucket.items.length > calendarBucketLimit" type="button"
                                        class="min-h-9 rounded-lg px-2 text-start text-xs font-bold text-readable-accent hover:bg-inputBg"
                                        :aria-expanded="expandedCalendarBuckets.includes(bucket.key)"
                                        @click="toggleCalendarBucket(bucket.key)">
                                        {{ expandedCalendarBuckets.includes(bucket.key) ? t('clubCalendar.less') : t('clubCalendar.more', { count: bucket.items.length - calendarBucketLimit }) }}
                                    </button>
                                </div>
                            </article>
                        </div>
                        <p v-if="!calendarHasAnyItems" class="rounded-lg border border-border bg-inputBg/30 px-4 py-3 text-center text-sm text-secondary">
                            {{ t('clubCalendar.empty') }}
                        </p>
                    </div>

                    <!-- Year view: 12 clean month cards -->
                    <div v-else-if="clubCalendarView === 'year'" class="mt-4 space-y-3">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            <article v-for="bucket in calendarBuckets" :key="bucket.key"
                                :class="['rounded-xl border p-4 transition-colors', bucket.isToday ? 'border-primary/60 bg-card' : 'border-border bg-inputBg/40']">
                                <div class="flex items-center justify-between gap-3">
                                    <h3 class="min-w-0 break-words font-bold text-primary">
                                        <button type="button" :aria-label="bucket.fullLabel" class="min-h-9 max-w-full text-start [overflow-wrap:anywhere] hover:underline" @click="openCalendarBucket(bucket.date)">
                                            {{ bucket.label }}
                                        </button>
                                    </h3>
                                    <span v-if="bucket.items.length" class="rounded-full bg-card px-2 py-0.5 text-xs font-bold text-secondary">{{ bucket.items.length }}</span>
                                </div>
                                <div v-if="bucket.items.length" class="mt-3 space-y-1.5">
                                    <button v-for="item in visibleCalendarItems(bucket)" :key="item.id" type="button" aria-haspopup="dialog"
                                        class="flex w-full min-w-0 [overflow-wrap:anywhere] items-start gap-2 rounded-lg bg-card px-3 py-2 text-start hover:ring-1 focus-visible:ring-2 focus-visible:ring-primary"
                                        @click="calendarSelection = item.id">
                                        <i aria-hidden="true" :class="[item.icon, item.type === 'task' ? 'text-readable-emerald' : 'text-readable-accent', 'mt-0.5 shrink-0 text-base']"></i>
                                        <span class="min-w-0 flex-1 break-words">
                                            <span class="block text-sm font-bold text-primary">{{ item.title }}</span>
                                            <span class="block text-xs text-secondary">{{ item.label }} · {{ item.type === 'event' ? formatDateTime(item.date) : formatDate(item.date) }}</span>
                                        </span>
                                    </button>
                                    <button v-if="bucket.items.length > calendarBucketLimit" type="button"
                                        class="min-h-9 rounded-lg px-2 text-start text-xs font-bold text-readable-accent hover:bg-card"
                                        :aria-expanded="expandedCalendarBuckets.includes(bucket.key)"
                                        @click="toggleCalendarBucket(bucket.key)">
                                        {{ expandedCalendarBuckets.includes(bucket.key) ? t('clubCalendar.less') : t('clubCalendar.more', { count: bucket.items.length - calendarBucketLimit }) }}
                                    </button>
                                </div>
                            </article>
                        </div>
                        <p v-if="!calendarHasAnyItems" class="rounded-lg border border-border bg-inputBg/30 px-4 py-3 text-center text-sm text-secondary">
                            {{ t('clubCalendar.empty') }}
                        </p>
                    </div>

                    <!-- Day view: single focused day card -->
                    <div v-else class="mt-4">
                        <article v-for="bucket in calendarBuckets" :key="bucket.key" class="rounded-xl border border-border bg-inputBg/40 p-4">
                            <div class="flex items-center justify-between gap-3">
                                <h3 class="min-w-0 break-words font-bold text-primary">{{ bucket.label }}</h3>
                                <span v-if="bucket.items.length" class="rounded-full bg-card px-2 py-1 text-xs font-bold text-secondary">{{ bucket.items.length }}</span>
                            </div>
                            <div class="mt-3 space-y-2">
                                <button v-for="item in visibleCalendarItems(bucket)" :key="item.id" type="button" aria-haspopup="dialog"
                                    class="flex w-full min-w-0 [overflow-wrap:anywhere] scroll-mt-40 scroll-mb-28 items-start gap-3 rounded-lg bg-card px-3 py-3 text-start hover:ring-1 focus-visible:ring-2 focus-visible:ring-primary"
                                    @click="calendarSelection = item.id">
                                    <i aria-hidden="true" :class="[item.icon, item.type === 'task' ? 'text-readable-emerald' : 'text-readable-accent', 'mt-0.5 text-lg']"></i>
                                    <span class="min-w-0 flex-1 break-words">
                                        <span class="block text-sm font-bold text-primary">{{ item.title }}</span>
                                        <span class="block text-xs text-secondary">{{ item.label }} · {{ item.type === 'event' ? formatDateTime(item.date) : formatDate(item.date) }}</span>
                                    </span>
                                    <i class="las la-angle-right mt-1 text-secondary rtl:rotate-180" aria-hidden="true"></i>
                                </button>
                                <p v-if="!bucket.items.length" class="rounded-lg border border-dashed border-border p-4 text-center text-sm text-secondary">{{ t('clubCalendar.empty') }}</p>
                                <button v-if="bucket.items.length > calendarBucketLimit" type="button" class="min-h-10 rounded-lg px-2 text-start text-sm font-bold text-readable-accent hover:bg-card" :aria-expanded="expandedCalendarBuckets.includes(bucket.key)" @click="toggleCalendarBucket(bucket.key)">
                                    {{ expandedCalendarBuckets.includes(bucket.key) ? t('clubCalendar.less') : t('clubCalendar.more', { count: bucket.items.length - calendarBucketLimit }) }}
                                </button>
                            </div>
                        </article>
                    </div>
                </div>

                <Modal v-if="activeWorkPanel === 'calendar'" :show="Boolean(calendarEntry)" aria-labelledby="calendar-entry-title" max-width="lg" @keydown.tab="cycleCalendarFocus" @close="calendarSelection = null">
                    <div v-if="calendarEntry" class="space-y-3 [overflow-wrap:anywhere] p-2 text-start text-primary">
                        <p class="pe-12 text-sm text-secondary">{{ calendarEntry.label }}</p>
                        <h2 id="calendar-entry-title" class="text-xl font-bold">{{ calendarEntry.title }}</h2>
                        <template v-if="calendarEntry.type === 'event'">
                            <p>{{ formatDateTime(calendarEntry.date) }}<span v-if="calendarEntry.record.end_time"> – {{ formatDateTime(calendarEntry.record.end_time) }}</span></p>
                            <p v-if="calendarEntry.record.location">{{ calendarEntry.record.location }}</p>
                            <Link :href="route('auth.events.show', calendarEntry.record.id)" class="inline-flex min-h-11 items-center rounded-lg bg-buttonPrimary px-4 font-bold text-buttonTextPrimary">{{ t('clubCalendar.openEvent') }}</Link>
                        </template>
                        <template v-else>
                            <p>{{ formatDate(calendarEntry.date) }}</p>
                            <p v-if="calendarEntry.record.description" class="whitespace-pre-wrap">{{ calendarEntry.record.description }}</p>
                            <button v-if="calendarEntry.record.can_update" type="button" class="min-h-11 rounded-lg bg-buttonPrimary px-4 font-bold text-buttonTextPrimary" @click="openCalendarEditor(calendarEntry.record)">{{ t('clubTaskEditor.edit') }}</button>
                        </template>
                    </div>
                </Modal>

                <div v-if="activeWorkPanel === 'tasks' && !taskAccessDenied" class="mt-5 space-y-4">
                    <div v-if="clubTaskNotice" role="status" aria-live="polite"
                        class="flex items-center justify-between gap-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-2.5 text-sm font-bold text-readable-emerald">
                        <span class="inline-flex items-center gap-2">
                            <i class="las la-check-circle text-lg" aria-hidden="true"></i>
                            {{ clubTaskNotice }}
                        </span>
                        <button type="button" class="text-xs opacity-80 hover:opacity-100" :aria-label="t('Schließen')" @click="clubTaskNotice = ''">
                            <i class="las la-times" aria-hidden="true"></i>
                        </button>
                    </div>

                    <div v-if="taskProgressStats.total > 0" class="rounded-xl border border-border bg-inputBg/35 p-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-card px-2.5 py-1.5 text-primary border border-border/70">
                                    <i class="las la-inbox text-readable-accent" aria-hidden="true"></i>
                                    {{ t('Offen') }}: {{ taskProgressStats.open }}
                                </span>
                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-card px-2.5 py-1.5 text-primary border border-border/70">
                                    <i class="las la-spinner text-readable-amber" aria-hidden="true"></i>
                                    {{ t('In Bearbeitung') }}: {{ taskProgressStats.inProgress }}
                                </span>
                                <button v-if="taskProgressStats.overdue > 0" type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-red-500/30 bg-red-500/10 px-2.5 py-1.5 text-readable-red transition hover:bg-red-500/15"
                                    @click="clubTaskQuickFilter = clubTaskQuickFilter === 'overdue' ? 'all' : 'overdue'">
                                    <i class="las la-exclamation-circle" aria-hidden="true"></i>
                                    {{ t('Überfällig') }}: {{ taskProgressStats.overdue }}
                                </button>
                                <span class="inline-flex items-center gap-1.5 rounded-lg bg-card px-2.5 py-1.5 text-readable-emerald border border-border/70">
                                    <i class="las la-check-double" aria-hidden="true"></i>
                                    {{ t('Erledigt') }}: {{ taskProgressStats.done }}
                                </span>
                            </div>
                            <span class="text-xs font-extrabold text-primary">{{ taskProgressStats.percent }}% {{ t('Erledigt') }}</span>
                        </div>
                        <div role="progressbar" :aria-valuenow="taskProgressStats.percent" aria-valuemin="0" aria-valuemax="100"
                            :aria-label="t('Fortschritt')" class="mt-2.5 h-2 w-full overflow-hidden rounded-full bg-border/60">
                            <div class="h-full rounded-full bg-gradient-to-r from-buttonPrimary to-emerald-500 transition-all duration-500"
                                :style="{ width: taskProgressStats.percent + '%' }" />
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            :disabled="clubTasksSaving || clubTasksLoading"
                            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-buttonPrimary px-4 text-sm font-bold text-buttonTextPrimary transition hover:opacity-95 disabled:opacity-50"
                            @click="openCreateTaskModal"
                        >
                            <i class="las la-plus" aria-hidden="true"></i>
                            {{ t('clubTaskEditor.add') }}
                        </button>
                    </div>
                </div>

                <Modal
                    :show="activeWorkPanel === 'tasks' && !taskAccessDenied && (showTaskForm || Boolean(editingTask))"
                    max-width="2xl"
                    :aria-label="t(editingTask ? 'clubTaskEditor.edit' : 'clubTaskEditor.add')"
                    @close="cancelTaskEdit"
                >
                <form :inert="clubTasksSaving || clubTasksLoading"
                    class="grid min-w-0 grid-cols-1 gap-3.5 p-5 sm:p-6 lg:grid-cols-12"
                    novalidate @submit.prevent="saveTask">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 pb-3 lg:col-span-12">
                        <h3 class="break-words text-base font-bold text-primary">{{ t(editingTask ? 'clubTaskEditor.edit' : 'clubTaskEditor.add') }}</h3>
                        <div class="flex flex-wrap items-center gap-2">
                            <div role="group" :aria-label="t('Aufgabe')" class="flex flex-wrap gap-1.5">
                                <button v-for="(step, index) in taskSteps" :key="step" type="button" :aria-pressed="taskStep === step"
                                    class="min-h-9 rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                                    :class="taskStep === step ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary shadow-sm' : 'border-border bg-card text-secondary hover:text-primary'"
                                    @click="taskStep = step">
                                    {{ index + 1 }} · {{ t('clubTaskEditor.' + step) }}
                                    <span v-if="step === 'planning' && (clubTaskDraft.participant_ids.length || clubTaskDraft.due_at)" class="ml-1 rounded-full bg-black/15 px-1.5 text-[11px]">
                                        {{ clubTaskDraft.participant_ids.length + (clubTaskDraft.due_at ? 1 : 0) }}
                                    </span>
                                    <span v-if="step === 'checklist' && (clubTaskDraft.checklist.length || clubTaskDraft.attachment_links.length)" class="ml-1 rounded-full bg-black/15 px-1.5 text-[11px]">
                                        {{ clubTaskDraft.checklist.length + clubTaskDraft.attachment_links.length }}
                                    </span>
                                </button>
                            </div>
                            <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-border bg-card text-secondary transition hover:text-primary" :aria-label="t('Schließen')" @click="cancelTaskEdit">
                                <i class="las la-times text-base" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                    <div v-if="clubTaskError" role="alert" class="rounded-xl border border-red-400/30 bg-red-500/10 px-3.5 py-2.5 text-xs font-semibold text-readable-red lg:col-span-12">
                        {{ clubTaskError }}
                    </div>
                    <label v-show="taskStep === 'basic'" class="min-w-0 lg:col-span-6">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Aufgabe') }} <span class="text-readable-red">*</span></span>
                        <input ref="taskTitleInput" v-model="clubTaskDraft.title" required maxlength="255" class="w-full rounded-xl border-border bg-card text-sm text-primary" :placeholder="t('z.B. Sommerfest Helferplan finalisieren')" />
                    </label>
                    <label v-show="taskStep === 'basic'" class="min-w-0 lg:col-span-6">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Beschreibung') }}</span>
                        <textarea rows="2" maxlength="10000" v-model="clubTaskDraft.description" class="w-full rounded-xl border-border bg-card text-sm text-primary" :placeholder="t('Kurznotiz für alle Beteiligten')" />
                    </label>
                    <div v-show="taskStep === 'basic'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Priorität') }}</span>
                        <div role="group" :aria-label="t('Priorität')" class="grid grid-cols-2 gap-1.5">
                            <button v-for="(label, key) in taskPriorityLabels" :key="key" type="button"
                                :aria-pressed="clubTaskDraft.priority === key"
                                class="min-h-9 rounded-xl border px-2.5 text-xs font-bold transition"
                                :class="clubTaskDraft.priority === key ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border bg-card text-secondary hover:text-primary'"
                                @click="clubTaskDraft.priority = key">
                                {{ t(label) }}
                            </button>
                        </div>
                    </div>
                    <label v-show="taskStep === 'basic'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Status') }}</span>
                        <select v-model="clubTaskDraft.status" class="w-full rounded-xl border-border bg-card text-sm text-primary">
                            <option v-for="(label, key) in taskStatusLabels" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                    </label>
                    <label v-show="taskStep === 'basic'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('clubTaskEditor.visibility') }}</span>
                        <select v-model="clubTaskDraft.visibility" class="w-full rounded-xl border-border bg-card text-sm text-primary">
                            <option v-if="clubTaskMeta.visibilities?.includes('personal')" value="personal">{{ t('Privat') }}</option>
                            <option v-if="clubTaskMeta.visibilities?.includes('shared')" value="shared">{{ t('Geteilt') }}</option>
                            <option v-if="clubTaskMeta.visibilities?.includes('team')" value="team">{{ t('Team') }}</option>
                            <option v-if="clubTaskMeta.visibilities?.includes('club')" value="club">{{ t('Verein') }}</option>
                        </select>
                        <span v-if="visibilityHint" class="mt-1 block text-xs text-secondary">{{ visibilityHint }}</span>
                    </label>
                    <label v-if="clubTaskDraft.visibility === 'team'" v-show="taskStep === 'basic'" class="min-w-0 lg:col-span-12">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">
                            {{ t('Team') }} <span class="text-readable-red">*</span>
                        </span>
                        <select ref="taskTeamSelect" v-model="clubTaskDraft.team_id"
                            :class="['w-full rounded-xl bg-card text-sm text-primary', !clubTaskDraft.team_id ? 'border-amber-500/70 ring-1 ring-amber-500/40' : 'border-border']">
                            <option value="">{{ t('Bitte Team auswählen...') }}</option>
                            <option v-for="team in clubTaskMeta.teams" :key="team.id" :value="team.id">{{ team.name }}</option>
                        </select>
                        <span v-if="!(clubTaskMeta.teams || []).length" class="mt-1 block text-xs font-semibold text-readable-amber">
                            {{ t('Für diesen Verein sind noch keine Teams angelegt. Wähle eine andere Sichtbarkeit oder lege zuerst ein Team an.') }}
                        </span>
                    </label>
                    <div v-show="taskStep === 'planning'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Verantwortliche') }} ({{ clubTaskDraft.participant_ids.length }})</span>
                        <input v-model="participantSearch" type="search" class="mb-2 w-full rounded-lg border-border bg-card text-sm text-primary" :placeholder="t('Person suchen...')" />
                        <div class="max-h-36 space-y-1 overflow-y-auto rounded-lg border border-border bg-card p-2">
                            <label v-for="member in filteredTaskMembers" :key="member.id" class="flex min-h-9 cursor-pointer items-center gap-2 rounded px-2 py-1 text-sm text-primary hover:bg-inputBg">
                                <input
                                    :type="clubTaskDraft.assignment_mode === 'single' ? 'radio' : 'checkbox'"
                                    :checked="clubTaskDraft.participant_ids.includes(Number(member.id))"
                                    class="rounded border-border text-readable-accent"
                                    @change="toggleParticipant(member.id)"
                                />
                                <span class="min-w-0 truncate">{{ member.name }}</span>
                            </label>
                            <p v-if="!filteredTaskMembers.length" class="py-2 text-center text-xs text-secondary">{{ t('Keine Treffer') }}</p>
                        </div>
                    </div>
                    <label v-show="taskStep === 'planning'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Art der Zuweisung') }}</span>
                        <select v-model="clubTaskDraft.assignment_mode" class="w-full rounded-lg border-border bg-card text-sm text-primary">
                            <option v-for="(label, key) in taskAssignmentModeLabels" :key="key" :value="key">{{ t(label) }}</option>
                        </select>
                    </label>
                    <label v-show="taskStep === 'planning'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Team') }}<span v-if="clubTaskDraft.visibility === 'team'" class="text-readable-red"> *</span></span>
                        <select v-model="clubTaskDraft.team_id" class="w-full rounded-xl border-border bg-card text-sm text-primary">
                            <option value="">{{ t('Kein Team') }}</option>
                            <option v-for="team in clubTaskMeta.teams" :key="team.id" :value="team.id">{{ team.name }}</option>
                        </select>
                    </label>
                    <label v-show="taskStep === 'planning'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Startdatum') }}</span>
                        <input v-model="clubTaskDraft.start_at" type="date" class="w-full rounded-lg border-border bg-card text-sm text-primary" />
                    </label>
                    <div v-show="taskStep === 'planning'" class="min-w-0 lg:col-span-4">
                        <label class="block">
                            <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Fällig') }}</span>
                            <input v-model="clubTaskDraft.due_at" type="date" @change="!clubTaskDraft.due_at && (clubTaskDraft.due_time = '')" class="w-full rounded-lg border-border bg-card text-sm text-primary" />
                        </label>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <button type="button" class="min-h-9 rounded-lg border border-border bg-card px-2.5 text-xs font-bold text-secondary hover:text-primary" @click="setQuickDueDate(0)">{{ t('Heute') }}</button>
                            <button type="button" class="min-h-9 rounded-lg border border-border bg-card px-2.5 text-xs font-bold text-secondary hover:text-primary" @click="setQuickDueDate(1)">{{ t('Morgen') }}</button>
                            <button type="button" class="min-h-9 rounded-lg border border-border bg-card px-2.5 text-xs font-bold text-secondary hover:text-primary" @click="setQuickDueDate(7)">{{ t('+7 Tage') }}</button>
                            <button v-if="clubTaskDraft.due_at" type="button" class="min-h-9 rounded-lg border border-border bg-card px-2.5 text-xs font-bold text-readable-red" @click="setQuickDueDate(null)">{{ t('Entfernen') }}</button>
                        </div>
                    </div>
                    <label v-show="taskStep === 'planning'" class="min-w-0 lg:col-span-4">
                        <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('clubTaskEditor.time') }}</span>
                        <input v-model="clubTaskDraft.due_time" type="time" :disabled="!clubTaskDraft.due_at" class="w-full rounded-lg border-border bg-card text-sm text-primary disabled:opacity-60" />
                    </label>
                    <div v-show="taskStep === 'checklist'" class="task-checklist min-w-0 space-y-2.5 lg:col-span-12">
                        <div v-for="(item, index) in clubTaskDraft.checklist" :key="index" class="checklist-line space-y-2 rounded-xl border border-border/80 bg-inputBg/35 p-2.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="inline-flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center">
                                    <input v-model="item.done" type="checkbox" class="h-5 w-5 rounded border-border text-readable-accent" :aria-label="t('Erledigt') + ' ' + (index + 1)" />
                                </label>
                                <input v-model="item.title" :aria-label="t('Checkliste') + ' ' + (index + 1)" maxlength="255" :placeholder="t('Checklistenpunkt...')" class="min-w-0 flex-1 rounded-lg border-border bg-card text-sm text-primary" />
                                <select v-model="item.assigned_to" :aria-label="t('Verantwortlich') + ' ' + (index + 1)" class="rounded-lg border-border bg-card text-xs text-primary">
                                    <option value="">{{ t('Unzugewiesen') }}</option>
                                    <option v-for="member in clubTaskMeta.members" :key="member.id" :value="member.id">{{ member.name }}</option>
                                </select>
                                <button type="button" class="min-h-10 min-w-10 rounded-lg border border-border text-readable-red" :aria-label="t('clubTaskEditor.removeItem') + ' ' + (index + 1)" @click="clubTaskDraft.checklist.splice(index, 1)">
                                    <i class="las la-trash" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="grid grid-cols-1 gap-2 pl-0 sm:grid-cols-12 sm:pl-12">
                                <input v-model="item.description" maxlength="1000" :aria-label="t('Beschreibung') + ' ' + (index + 1)" :placeholder="t('Beschreibung (optional)')" class="min-w-0 rounded-lg border-border bg-card text-xs text-primary sm:col-span-8" />
                                <input v-model="item.due_at" type="date" :aria-label="t('Frist') + ' ' + (index + 1)" class="min-w-0 rounded-lg border-border bg-card text-xs text-primary sm:col-span-4" />
                            </div>
                            <div class="flex flex-wrap items-center gap-2 pl-0 sm:pl-12">
                                <template v-if="item.attachment_url || item._pendingFile">
                                    <a v-if="item.attachment_url" :href="item.attachment_url" target="_blank" rel="noopener noreferrer"
                                        class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-semibold text-readable-accent hover:border-borderHover">
                                        <i class="las la-paperclip shrink-0" aria-hidden="true"></i>
                                        <span class="truncate">{{ item.attachment_name || item.attachment_url }}</span>
                                    </a>
                                    <span v-else class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-semibold text-primary">
                                        <i class="las la-paperclip shrink-0 text-readable-accent" aria-hidden="true"></i>
                                        <span class="truncate">{{ item._pendingFile.name }}</span>
                                    </span>
                                    <button type="button" class="inline-flex h-7 w-7 items-center justify-center rounded-lg border border-border bg-card text-xs text-readable-red hover:border-red-500/50" :aria-label="t('Entfernen')" @click="clearChecklistAttachment(item)">
                                        <i class="las la-times" aria-hidden="true"></i>
                                    </button>
                                </template>
                                <template v-else>
                                    <label class="inline-flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-semibold text-secondary transition hover:border-borderHover hover:text-primary">
                                        <i class="las la-paperclip" aria-hidden="true"></i>
                                        <span>{{ t('Anhang') }}</span>
                                        <input type="file" class="sr-only" :disabled="clubTasksSaving" @change="handleChecklistFileChange(item, $event)" />
                                    </label>
                                    <input v-model="item.attachment_url" type="url" maxlength="2048" :aria-label="t('Anhang-Link') + ' ' + (index + 1)" :placeholder="t('oder Anhang-Link (https://...)')" class="min-w-0 flex-1 rounded-lg border-border bg-card text-xs text-primary" />
                                </template>
                            </div>
                        </div>
                        <button type="button" class="min-h-10 rounded-lg border border-border bg-card px-3 text-sm font-bold text-primary" :disabled="clubTaskDraft.checklist.length >= 50" @click="clubTaskDraft.checklist.push({ title: '', done: false, assigned_to: '', description: '', due_at: '', attachment_name: '', attachment_url: '', attachment_file_id: null, _pendingFile: null })">
                            + {{ t('clubTaskEditor.addItem') }}
                        </button>
                    </div>
                    <div v-show="taskStep === 'checklist'" class="min-w-0 space-y-2 lg:col-span-6">
                        <span class="block text-xs font-bold uppercase text-secondary">{{ t('Links') }}</span>
                        <div v-for="(link, idx) in clubTaskDraft.attachment_links" :key="idx" class="flex flex-wrap items-center gap-2">
                            <input v-model="link.title" maxlength="160" class="min-w-0 flex-1 rounded-lg border-border bg-card text-sm text-primary" :placeholder="t('Titel (optional)')" />
                            <input v-model="link.url" type="url" maxlength="2048" class="min-w-0 flex-[2] rounded-lg border-border bg-card text-sm text-primary" :placeholder="'https://...'" />
                            <button type="button" class="min-h-10 min-w-10 rounded-lg border border-border text-readable-red" @click="clubTaskDraft.attachment_links.splice(idx, 1)">
                                <i class="las la-trash" aria-hidden="true"></i>
                            </button>
                        </div>
                        <button type="button" class="min-h-10 rounded-lg border border-border bg-card px-3 text-sm font-bold text-primary" :disabled="clubTaskDraft.attachment_links.length >= 20" @click="clubTaskDraft.attachment_links.push({ title: '', url: '' })">
                            + {{ t('Link hinzufügen') }}
                        </button>
                    </div>
                    <div v-show="taskStep === 'checklist'" class="min-w-0 space-y-2 lg:col-span-6">
                        <span class="block text-xs font-bold uppercase text-secondary">{{ t('Dateien') }}</span>
                        <div v-if="editingTask?.attachments?.length" class="space-y-1.5">
                            <div v-for="attachment in editingTask.attachments" :key="attachment.id"
                                class="flex items-center justify-between gap-2 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs">
                                <a :href="attachment.url" target="_blank" rel="noopener noreferrer"
                                    class="inline-flex min-w-0 flex-1 items-center gap-1.5 font-semibold text-readable-accent hover:underline">
                                    <i class="las la-paperclip shrink-0" aria-hidden="true"></i>
                                    <span class="truncate">{{ attachment.display_name || attachment.name }}</span>
                                </a>
                                <button v-if="attachment.can_detach ?? editingTask.can_update" type="button"
                                    class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-border text-readable-red transition hover:border-red-500/50"
                                    :disabled="clubTasksSaving"
                                    :aria-label="t('Entfernen') + ' ' + (attachment.display_name || attachment.name)"
                                    @click="detachTaskFile(editingTask, attachment)">
                                    <i class="las la-trash" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <span v-if="clubTaskDraftFiles.length" class="block break-all text-xs text-secondary">{{ clubTaskDraftFiles.map(file => file.name).join(', ') }}</span>
                        <input ref="draftFileInput" :key="selectedClubId" type="file" multiple class="w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-primary" @change="updateTaskDraftFiles" />
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-border pt-3 lg:col-span-12">
                        <div class="flex gap-2">
                            <button v-if="taskStep !== 'basic'" type="button" class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-secondary hover:text-primary" @click="taskStep = taskSteps[taskSteps.indexOf(taskStep) - 1]">
                                {{ t('Zurück') }}
                            </button>
                            <button v-if="taskStep !== 'checklist'" type="button" class="min-h-10 rounded-lg border border-border px-3 text-sm font-bold text-primary" @click="taskStep = taskSteps[taskSteps.indexOf(taskStep) + 1]">
                                {{ t('Weiter') }}
                            </button>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="min-h-10 rounded-lg border border-border px-4 text-sm font-bold text-primary" @click="cancelTaskEdit">{{ t('Abbrechen') }}</button>
                            <button type="submit" class="min-h-10 rounded-lg bg-buttonPrimary px-4 text-sm font-bold text-buttonTextPrimary disabled:opacity-60"
                                :disabled="clubTasksSaving || !clubTaskDraft.title.trim()">
                                {{ t(editingTask ? 'Speichern' : 'Anlegen') }}
                            </button>
                        </div>
                    </div>
                </form>
                </Modal>

                <div v-if="clubTasksLoading" class="mt-5 h-1 overflow-hidden rounded-full bg-inputBg">
                    <div class="h-full w-1/2 animate-pulse rounded-full bg-buttonPrimary"></div>
                </div>

                <div v-if="activeWorkPanel === 'tasks'" class="mt-5 grid gap-4 xl:grid-cols-2">
                    <div class="space-y-3 xl:col-span-2">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <label class="block">
                                <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('clubTaskEditor.filter') }}</span>
                                <select v-model="clubTaskScope" class="w-full rounded-lg border-border bg-inputBg text-sm font-semibold text-primary">
                                    <option value="all">{{ t('Alle Bereiche') }}</option>
                                    <option value="personal">{{ t('Persönlich & geteilt') }}</option>
                                    <option value="team">{{ t('Team') }}</option>
                                    <option value="club">{{ t('Verein') }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Sortierung') }}</span>
                                <select v-model="clubTaskSort" class="w-full rounded-lg border-border bg-inputBg text-sm font-semibold text-primary">
                                    <option value="due">{{ t('Fälligkeit') }}</option>
                                    <option value="priority">{{ t('Priorität') }}</option>
                                    <option value="newest">{{ t('Neueste') }}</option>
                                </select>
                            </label>
                            <label class="block">
                                <span class="mb-1 block text-xs font-bold uppercase text-secondary">{{ t('Suchen') }}</span>
                                <input v-model="clubTaskSearch" type="search" class="w-full rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="t('Titel, Beschreibung oder Person suchen...')" />
                            </label>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div role="group" :aria-label="t('Schnellfilter')" class="flex flex-wrap gap-2">
                                <button
                                    v-for="chip in [
                                        { key: 'all', label: t('Alle'), count: taskQuickFilterCounts.all },
                                        { key: 'mine', label: t('Mir zugewiesen'), count: taskQuickFilterCounts.mine },
                                        { key: 'overdue', label: t('Überfällig'), count: taskQuickFilterCounts.overdue },
                                        { key: 'high', label: t('Hohe Priorität'), count: taskQuickFilterCounts.high },
                                        { key: 'unassigned', label: t('Ohne Verantwortlichen'), count: taskQuickFilterCounts.unassigned },
                                    ]"
                                    :key="chip.key"
                                    type="button"
                                    :aria-pressed="clubTaskQuickFilter === chip.key"
                                    class="min-h-9 rounded-full border px-3 py-1 text-xs font-bold transition"
                                    :class="clubTaskQuickFilter === chip.key ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary shadow-sm' : 'border-border bg-card text-secondary hover:text-primary'"
                                    @click="clubTaskQuickFilter = chip.key"
                                >
                                    {{ chip.label }} ({{ chip.count }})
                                </button>
                            </div>
                            <div role="group" :aria-label="t('Ansicht')" class="inline-flex rounded-xl border border-border bg-inputBg/60 p-1">
                                <button type="button" :aria-pressed="clubTaskViewMode === 'list'"
                                    class="inline-flex min-h-8 items-center gap-1.5 rounded-lg px-3 text-xs font-bold transition"
                                    :class="clubTaskViewMode === 'list' ? 'bg-card text-primary shadow-sm' : 'text-secondary hover:text-primary'"
                                    @click="clubTaskViewMode = 'list'">
                                    <i class="las la-list" aria-hidden="true"></i>
                                    {{ t('Liste') }}
                                </button>
                                <button type="button" :aria-pressed="clubTaskViewMode === 'board'"
                                    class="inline-flex min-h-8 items-center gap-1.5 rounded-lg px-3 text-xs font-bold transition"
                                    :class="clubTaskViewMode === 'board' ? 'bg-card text-primary shadow-sm' : 'text-secondary hover:text-primary'"
                                    @click="clubTaskViewMode = 'board'">
                                    <i class="las la-columns" aria-hidden="true"></i>
                                    {{ t('Board') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="clubTaskViewMode === 'board'" class="grid gap-3 md:grid-cols-2 xl:col-span-2 xl:grid-cols-4">
                        <div v-for="col in boardColumns" :key="col.key" class="flex min-w-0 flex-col rounded-xl border border-border bg-inputBg/30 p-3">
                            <div class="mb-3 flex items-center justify-between gap-2">
                                <h3 class="inline-flex items-center gap-1.5 text-sm font-bold text-primary">
                                    <i :class="[col.icon, col.accent]" aria-hidden="true"></i>
                                    {{ col.label }}
                                </h3>
                                <span class="rounded-full bg-card px-2 py-0.5 text-xs font-bold text-secondary border border-border/70">{{ col.tasks.length }}</span>
                            </div>
                            <div class="space-y-2.5">
                                <article v-for="task in col.tasks" :key="task.id"
                                    :class="['rounded-xl border border-border bg-card p-3 transition hover:border-borderHover', priorityAccentClass(task.priority), task.status === 'done' ? 'opacity-80' : '']">
                                    <div class="flex items-start justify-between gap-2">
                                        <h4 class="text-sm font-bold text-primary break-words" :class="{ 'line-through': task.status === 'done' }">{{ task.title }}</h4>
                                        <span :class="['shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold', priorityBadgeClass(task.priority)]">{{ t(taskPriorityLabels[task.priority] || task.priority) }}</span>
                                    </div>
                                    <p v-if="task.description" class="mt-1 line-clamp-2 text-xs text-secondary">{{ task.description }}</p>
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-secondary">
                                        <span v-if="task.team" class="rounded-md bg-inputBg px-1.5 py-0.5 text-primary">{{ task.team.name }}</span>
                                        <span v-if="task.due_at" :class="isTaskOverdue(task) ? 'text-readable-red font-bold' : ''">
                                            <i class="las la-calendar mr-0.5" aria-hidden="true"></i>{{ formatDate(task.due_at) }}
                                        </span>
                                        <span v-if="task.checklist?.length">
                                            <i class="las la-check-square mr-0.5" aria-hidden="true"></i>{{ task.checklist.filter(i => i.done).length }}/{{ task.checklist.length }}
                                        </span>
                                    </div>
                                    <div v-if="!task.requires_response && (task.can_update || task.can_update_progress)" class="mt-2.5 flex flex-wrap items-center justify-between gap-1.5 border-t border-border/60 pt-2">
                                        <select :aria-label="t('Status') + ' – ' + task.title" :value="task.status" :disabled="clubTasksSaving"
                                            class="rounded-lg border-border bg-inputBg px-2 py-1 text-[11px] font-bold text-primary"
                                            @change="updateClubTask(task, { status: $event.target.value })">
                                            <option v-for="(label, key) in taskStatusLabels" :key="key" :value="key">{{ t(label) }}</option>
                                        </select>
                                        <button v-if="task.can_update && Number(task.club_id) === Number(selectedClubId)" type="button" :disabled="clubTasksSaving"
                                            class="rounded-lg border border-border px-2 py-1 text-[11px] font-bold text-secondary hover:text-primary"
                                            @click="editTask(task)">
                                            <i class="las la-pen" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </article>
                                <p v-if="!col.tasks.length" class="rounded-lg border border-dashed border-border p-4 text-center text-xs text-secondary">{{ t('Leer') }}</p>
                            </div>
                        </div>
                    </div>

                    <template v-else>
                    <div>
                        <div class="mb-3 flex items-center justify-between">
                            <h3 class="font-bold text-primary">{{ t('Offen') }}</h3>
                            <span class="rounded-full bg-inputBg px-2.5 py-0.5 text-xs font-bold text-secondary">{{ openClubTasks.length }}</span>
                        </div>
                        <div class="space-y-3">
                            <article v-for="task in openClubTasks" :key="task.id" :id="'club-task-' + task.id"
                                :aria-current="task === linkedTask ? 'true' : null" tabindex="-1"
                                :class="['rounded-xl border border-border bg-inputBg/40 p-4 transition hover:border-borderHover aria-current:ring-2 aria-current:ring-buttonPrimary', priorityAccentClass(task.priority)]">
                                <ClubTaskNotification v-if="task === linkedTask" :club="selectedClub" :switching="switching" @switch="switchClub(selectedClub.id)" />
                                <div class="flex items-start gap-3">
                                    <button v-if="!task.requires_response && (task.can_update || task.can_update_progress)" type="button" :aria-label="t('Erledigt') + ' – ' + task.title" class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-secondary transition hover:border-emerald-500/60 hover:bg-emerald-500/10 hover:text-readable-emerald" :disabled="clubTasksSaving" @click="updateClubTask(task, { status: 'done' })">
                                        <i class="las la-check"></i>
                                    </button>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <h4 class="font-bold text-primary">{{ task.title }}</h4>
                                            <span v-if="showAllClubTasks && task.club?.name" class="rounded-full bg-card px-2 py-0.5 text-[11px] font-bold text-primary border border-border/60"><i class="las la-building mr-1"></i>{{ task.club.name }}</span>
                                            <span :class="['rounded-full px-2 py-0.5 text-[11px] font-bold', priorityBadgeClass(task.priority)]">{{ t(taskPriorityLabels[task.priority] || task.priority) }}</span>
                                            <span v-if="isTaskOverdue(task)" class="rounded-full bg-red-500/15 px-2 py-0.5 text-[11px] font-bold text-readable-red"><i class="las la-exclamation-circle mr-1" aria-hidden="true"></i>{{ t('Überfällig') }}</span>
                                            <span v-if="task.requires_response" class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-bold text-readable-amber">{{ t('Antwort ausstehend') }}</span>
                                            <span class="rounded-full bg-card px-2 py-0.5 text-[11px] font-bold text-readable-accent border border-border/60">{{ task.visibility === 'shared' ? t('Geteilt') : task.visibility === 'team' ? t('Team') : task.visibility === 'club' ? t('Verein') : t('Privat') }}</span>
                                        </div>
                                        <p v-if="task.description" class="mt-1.5 text-sm leading-5 text-secondary">{{ task.description }}</p>
                                        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs font-semibold text-secondary">
                                            <span v-if="taskResponsibleNames(task)" class="inline-flex items-center gap-1">
                                                <i class="las la-user text-readable-accent" aria-hidden="true"></i>{{ taskResponsibleNames(task) }}
                                            </span>
                                            <span v-if="task.due_at" :class="['inline-flex items-center gap-1', isTaskOverdue(task) ? 'text-readable-red font-bold' : '']">
                                                <i class="las la-calendar" aria-hidden="true"></i>{{ formatDate(task.due_at) }} {{ task.due_time?.slice(0, 5) }}
                                            </span>
                                            <span v-if="task.team" class="inline-flex items-center gap-1">
                                                <i class="las la-users text-readable-accent" aria-hidden="true"></i>{{ task.team.name }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                                <div v-if="task.participant_progress?.length" class="mt-3 flex flex-wrap gap-1.5">
                                    <span v-for="person in task.participant_progress" :key="person.id" class="rounded-lg border border-border bg-card px-2 py-1 text-xs text-secondary">
                                        <strong class="text-primary">{{ person.name }}</strong>: {{ t(taskStatusLabels[person.status] || person.status) }}
                                    </span>
                                </div>
                                <div v-if="!task.requires_response && (task.can_update_progress || task.can_update)" class="mt-3 flex flex-wrap gap-1.5">
                                    <button v-for="statusKey in ['open', 'read', 'in_progress', 'waiting', 'done']" :key="statusKey" type="button"
                                        class="rounded-lg border px-2.5 py-1 text-xs font-bold transition disabled:opacity-50"
                                        :class="(task.can_update_progress ? task.my_progress : task.status) === statusKey
                                            ? 'border-buttonPrimary bg-buttonPrimary/15 text-primary'
                                            : statusKey === 'done'
                                                ? 'border-border bg-card text-secondary hover:border-emerald-500/60 hover:bg-emerald-500/10 hover:text-readable-emerald'
                                                : 'border-border bg-card text-secondary hover:text-primary'"
                                        :disabled="clubTasksSaving || (task.can_update_progress ? task.my_progress : task.status) === statusKey"
                                        @click="updateClubTask(task, { status: statusKey })">
                                        {{ t(taskStatusLabels[statusKey]) }}
                                    </button>
                                </div>
                                <div v-if="task.requires_response" class="mt-3 flex flex-wrap gap-2 rounded-xl border border-amber-400/30 bg-amber-500/10 p-3">
                                    <button type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-bold text-buttonTextPrimary" :disabled="clubTasksSaving" @click="respondToClubTaskAssignment(task, true)">{{ t('Annehmen') }}</button>
                                    <button type="button" class="rounded-lg border border-border px-3 py-2 text-xs font-bold text-primary" :disabled="clubTasksSaving" @click="respondToClubTaskAssignment(task, false)">{{ t('Ablehnen') }}</button>
                                </div>
                                <ClubTaskControls :task="task" :saving="clubTasksSaving || clubTasksLoading" :active-club-id="Number(selectedClubId)"
                                    @toggle="selectChecklistItem(task, $event)" @edit="editTask(task)" @delete="deleteTask(task)" @leave="leaveTask(task)" />
                                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-border/60 pt-2.5">
                                    <button type="button"
                                        class="inline-flex min-h-8 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-bold text-secondary transition hover:text-primary"
                                        :aria-expanded="Boolean(expandedTaskIds[task.id])"
                                        @click="toggleTaskExpanded(task.id)">
                                        <i class="las la-comments" aria-hidden="true"></i>
                                        {{ t('clubTaskEditor.thread') }} ({{ (task.comments?.length || 0) + (task.attachments?.length || 0) + (task.attachment_links?.length || 0) }})
                                        <i :class="['las', expandedTaskIds[task.id] ? 'la-angle-up' : 'la-angle-down']" aria-hidden="true"></i>
                                    </button>
                                    <details v-if="task.activity?.length" class="inline-block">
                                        <summary class="inline-flex min-h-8 cursor-pointer list-none items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-bold text-secondary hover:text-primary">
                                            <i class="las la-history" aria-hidden="true"></i>
                                            {{ t('Aktivitäten') }} ({{ task.activity.length }})
                                        </summary>
                                        <div class="mt-2 space-y-1 rounded-xl border border-border bg-card p-2.5">
                                            <p v-for="(entry, index) in [...task.activity].reverse().slice(0, 20)" :key="`${entry.created_at}-${index}`" class="text-xs text-secondary">
                                                <strong class="text-primary">{{ entry.user?.name || t('Unbekannt') }}</strong> · {{ t(taskActivityLabels[entry.type] || entry.type) }}<span v-if="formatActivityDetail(entry)"> ({{ formatActivityDetail(entry) }})</span> · {{ formatDateTime(entry.created_at) }}
                                            </p>
                                        </div>
                                    </details>
                                </div>
                                <ClubTaskDiscussion
                                    v-if="expandedTaskIds[task.id] || task === linkedTask"
                                    v-model="clubTaskComments[task.id]"
                                    :task="task"
                                    :saving="clubTasksSaving"
                                    :format-date-time="formatDateTime"
                                    @attach="uploadClubTaskAttachments(task, $event)"
                                    @detach="detachTaskFile(task, $event)"
                                    @submit="addClubTaskComment(task)"
                                    @edit-comment="editClubTaskComment(task, $event)"
                                    @delete-comment="deleteClubTaskComment(task, $event)"
                                />
                            </article>
                            <p v-if="!openClubTasks.length && !clubTasksLoading" class="rounded-xl border border-dashed border-border p-6 text-center text-sm text-secondary">{{ t('Keine offenen Vereinsaufgaben.') }}</p>
                        </div>
                    </div>

                    <div>
                        <div class="mb-3 flex items-center justify-between">
                            <h3 class="font-bold text-primary">{{ t('Erledigt') }}</h3>
                            <span class="rounded-full bg-inputBg px-2.5 py-0.5 text-xs font-bold text-secondary">{{ doneClubTasks.length }}</span>
                        </div>
                        <div class="space-y-3">
                            <article v-for="task in doneClubTasks" :key="task.id" :id="'club-task-' + task.id"
                                :aria-current="task === linkedTask ? 'true' : null" tabindex="-1"
                                class="rounded-xl border border-border bg-inputBg/30 p-4 opacity-85 transition hover:opacity-100 aria-current:ring-2 aria-current:ring-buttonPrimary">
                                <ClubTaskNotification v-if="task === linkedTask" :club="selectedClub" :switching="switching" @switch="switchClub(selectedClub.id)" />
                                <div class="flex items-start gap-3">
                                    <button v-if="!task.requires_response && (task.can_update || task.can_update_progress)" type="button" :aria-label="t('clubTaskEditor.reopen') + ' – ' + task.title" class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-emerald-400/50 bg-emerald-500/10 text-readable-emerald transition hover:bg-emerald-500/20" :disabled="clubTasksSaving" @click="updateClubTask(task, { status: 'open' })">
                                        <i class="las la-undo"></i>
                                    </button>
                                    <div class="min-w-0 flex-1">
                                        <h4 class="font-bold text-primary line-through">{{ task.title }}</h4>
                                        <p v-if="showAllClubTasks && task.club?.name" class="mt-1 text-xs font-bold text-readable-accent">{{ task.club.name }} · {{ t(taskRelationshipLabels[task.relationship] || 'Vereinsaufgabe') }}</p>
                                        <p class="mt-1 text-xs text-secondary">{{ taskResponsibleNames(task) || t('Nicht zugewiesen') }}</p>
                                    </div>
                                </div>
                                <ClubTaskControls :task="task" :saving="clubTasksSaving || clubTasksLoading" :active-club-id="Number(selectedClubId)"
                                    @toggle="selectChecklistItem(task, $event)" @edit="editTask(task)" @delete="deleteTask(task)" @leave="leaveTask(task)" />
                                <details class="mt-2">
                                    <summary class="cursor-pointer rounded-lg py-2 text-xs font-bold text-secondary hover:text-primary">{{ t('clubTaskEditor.thread') }} ({{ (task.comments?.length || 0) + (task.attachments?.length || 0) + (task.attachment_links?.length || 0) }})</summary>
                                    <ClubTaskDiscussion
                                        v-model="clubTaskComments[task.id]"
                                        :task="task"
                                        :saving="clubTasksSaving"
                                        :format-date-time="formatDateTime"
                                        @attach="uploadClubTaskAttachments(task, $event)"
                                        @detach="detachTaskFile(task, $event)"
                                        @submit="addClubTaskComment(task)"
                                        @edit-comment="editClubTaskComment(task, $event)"
                                        @delete-comment="deleteClubTaskComment(task, $event)"
                                    />
                                </details>
                            </article>
                            <p v-if="!doneClubTasks.length && !clubTasksLoading" class="rounded-xl border border-dashed border-border p-6 text-center text-sm text-secondary">{{ t('Noch keine erledigten Aufgaben.') }}</p>
                        </div>
                    </div>
                    </template>
                </div>
            </section>
        </template>

        <TeamsJobModal
            :show="showJobModal"
            :selected-club="selectedJobClub"
            :editing-job-id="editingJobId"
            :job-form-for="jobFormFor"
            :job-modal-notice="jobModalNotice"
            :is-submitting-job="isSubmittingJob"
            :sports="sports"
            :errors="page.props.errors || {}"
            @close="closeJobModal"
            @submit="submitJob"
        />
    </div>
</template>

<style scoped>
.task-checklist {
    container: task-checklist / inline-size;
}
@container task-checklist (max-width: 15rem) {
    .checklist-line {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .checklist-line > input {
        grid-row: 1;
        grid-column: 1 / -1;
    }
    .checklist-line > button {
        justify-self: end;
    }
}
</style>
