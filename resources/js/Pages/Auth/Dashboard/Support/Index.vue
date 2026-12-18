<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { confirmDialog } from '@/composables/useConfirmDialog'
import { confirmationMissing, pendingSubmission, submissionRetryHint } from '@/utils/pendingSubmission'
import { ticketChanges } from './ticketChanges.js'
import { Head, usePage } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    clubs: { type: Array, default: () => [] },
    supportClubs: { type: Array, default: () => [] },
    abilities: { type: Object, default: () => ({ operate: false, cross_tenant: false }) },
    currentUser: { type: Object, required: true },
    copy: { type: Object, required: true },
    options: { type: Object, required: true },
    inboxCopy: { type: Object, required: true },
    lifecycleCopy: { type: Object, required: true },
    supportAdminAlerts: { type: Boolean, default: true },
})

const page = usePage()
const activeTab = ref('mine')
const inbox = ref(new URLSearchParams(typeof window === 'undefined' ? '' : window.location.search).get('inbox') === 'safety' ? 'safety' : 'general')
const adminAlerts = ref(props.supportAdminAlerts)
const preferencesSaving = ref(false)
const safetyEmail = ref('')
const grantingSafety = ref(false)
const grantSafety = async () => {
    if (grantingSafety.value) return
    grantingSafety.value = true
    try {
        const response = await window.axios.post(route('api.v1.admin.support.safety-operators.store'), { email: safetyEmail.value })
        notice.value = response.data.message
        window.location.reload()
    } catch (requestError) { error.value = requestMessage(requestError) }
    finally { grantingSafety.value = false }
}
const saveInboxPreferences = async () => {
    if (preferencesSaving.value) return
    preferencesSaving.value = true
    try {
        await window.axios.patch(route('api.v1.support.inbox-preferences.update'), { support_admin_alerts: adminAlerts.value })
        notice.value = props.inboxCopy.saved
    } catch (requestError) {
        adminAlerts.value = !adminAlerts.value
        error.value = requestMessage(requestError)
    } finally { preferencesSaving.value = false }
}
const tickets = ref([])
const hiddenTickets = ref(false)
const lifecycleBusy = ref(false)
const ticketLifecycle = async (ticket, action) => {
    if (lifecycleBusy.value) return
    if (action !== 'restore' && !(await confirmDialog(props.lifecycleCopy[action === 'withdraw' ? 'withdraw_confirm' : 'hide_confirm']))) return
    lifecycleBusy.value = true
    error.value = ''
    try {
        const response = action === 'withdraw'
            ? await window.axios.post(route('api.v1.support.tickets.withdraw', ticket.id))
            : await window.axios.patch(route('api.v1.support.tickets.visibility', ticket.id), { hidden: action === 'hide' })
        notice.value = response.data.message
        delete ticketDetails.value[ticket.id]
        if (openTicketId.value === ticket.id) openTicketId.value = null
        await loadTickets()
    } catch (failure) { error.value = failure.response?.data?.message || props.lifecycleCopy.action_failed }
    finally { lifecycleBusy.value = false }
}
const ticketsLoaded = ref(false)
const ticketsLoading = ref(false)
const operations = ref({ tickets: [], summary: {}, tenants: [] })
const operationsLoaded = ref(false)
const operationsLoading = ref(false)
const creating = ref(false)
const createError = ref('')
const draft = pendingSubmission()
const pendingReplies = new Map()
const replyErrors = ref({})
const writeError = failure => confirmationMissing(failure)
    ? submissionRetryHint(page.props.locale || 'de')
    : requestMessage(failure)
const focusTicket = async id => {
    await nextTick()
    const card = document.getElementById('support-ticket-' + id)
    card?.focus({ preventScroll: true })
    card?.scrollIntoView({ block: 'center' })
}
const notice = ref('')
const error = ref('')
const formErrors = ref({})
const savingIds = ref([])
const openTicketId = ref(null)
const ticketDetails = ref({})
const replyBodies = ref({})
const conversationBusyIds = ref([])
let ticketsController = null
let operationsController = null
let createController = null
const saveControllers = new Map()

const form = ref({
    subject: '',
    message: '',
    category: 'technical',
    priority: 'normal',
    club_id: '',
    club_department_id: '',
    team_id: '',
})
const emptyFilters = () => ({ query: '', status: '', priority: '', category: '', club_id: '', club_department_id: '', team_id: '', overdue: false })
const filters = ref(emptyFilters())
const searchLabel = computed(() => ({
    de: 'Betreff oder #Ticketnummer',
    en: 'Subject or #ticket number',
    fr: 'Objet ou #numéro de ticket',
    ar: 'الموضوع أو #رقم التذكرة',
}[page.props.locale] || 'Subject or #ticket number'))

const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[page.props.locale] || 'de-DE')
const clubOptions = computed(() => {
    const { tenants, selectedTenant, abilities } = operations.value
    const reports = selectedTenant ? [...tenants, selectedTenant] : tenants
    // Linked clubs carry team/department options. Do not retain revoked scopes from the initial page.
    const linked = abilities && !abilities.cross_tenant ? props.supportClubs.flatMap(club => {
        if (abilities.club_ids?.includes(Number(club.id))) return [club]
        const departments = club.departments?.filter(row => abilities.department_ids?.includes(Number(row.id))) || []
        const teams = club.teams?.filter(row => abilities.team_ids?.includes(Number(row.id))) || []
        return departments.length || teams.length ? [{ ...club, departments, teams }] : []
    }) : []
    const clubs = [...reports.map(tenant => ({ id: tenant.club_id, name: tenant.club_name })), ...linked]

    return [...new Map(clubs.map((club) => [Number(club.id), { ...club, id: Number(club.id) }])).values()]
        .sort((left, right) => left.name.localeCompare(right.name, localeCode.value))
})
const formClub = computed(() => props.clubs.find((club) => Number(club.id) === Number(form.value.club_id)))
const formDepartments = computed(() => formClub.value?.departments || [])
const formTeams = computed(() => (formClub.value?.teams || []).filter((team) => !form.value.club_department_id || Number(team.club_department_id) === Number(form.value.club_department_id)))
const filterClub = computed(() => clubOptions.value.find((club) => Number(club.id) === Number(filters.value.club_id)))
const filterDepartments = computed(() => filterClub.value?.departments || [])
const filterTeams = computed(() => (filterClub.value?.teams || []).filter((team) => !filters.value.club_department_id || Number(team.club_department_id) === Number(filters.value.club_department_id)))
const resetFormClubScope = () => {
    form.value.club_department_id = ''
    form.value.team_id = ''
}
const resetFilterClubScope = () => {
    filters.value.club_department_id = ''
    filters.value.team_id = ''
}
const resetFormTeam = () => { form.value.team_id = '' }
const resetFilterTeam = () => { filters.value.team_id = '' }
const metrics = computed(() => [
    ['metric_total', operations.value.summary.total || 0],
    ['metric_open', operations.value.summary.open || 0],
    ['metric_urgent', operations.value.summary.urgent || 0],
    ['metric_overdue', operations.value.summary.overdue || 0],
    ['metric_response_overdue', operations.value.summary.response_overdue || 0],
    ['metric_resolution_overdue', operations.value.summary.resolution_overdue || 0],
    ['metric_escalated', operations.value.summary.escalated || 0],
    ['metric_health', `${operations.value.summary.sla_health_percent ?? 100}%`],
])

const text = (key, replacements = {}) => Object.entries(replacements).reduce(
    (value, [name, replacement]) => String(value).replaceAll(`:${name}`, String(replacement)),
    props.copy[key] || key,
)
const optionLabel = (group, value) => props.options[group]?.find((option) => option.value === value)?.label || value
const formatDate = (value) => value
    ? new Intl.DateTimeFormat(localeCode.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : '—'
const slaLabel = (ticket) => text(`sla_${ticket.sla?.state || 'on_track'}`)
const slaTone = (ticket) => ({
    breached: 'border-error/30 bg-error/10 text-readable-red',
    at_risk: 'border-warning/30 bg-warning/10 text-readable-amber',
    met: 'border-success/30 bg-success/10 text-readable-emerald',
}[ticket.sla?.state] || 'border-air-blue/30 bg-air-blue/10 text-readable-accent')
const isSaving = (ticket) => savingIds.value.includes(ticket.id)
const validationMessage = (field) => formErrors.value[field]?.[0] || ''
// HTML length limits count UTF-16 units and can truncate a valid final emoji.
const validLength = (value, min, max) => {
    const length = Array.from(String(value ?? '').trim()).length
    return length >= min && length <= max
}
const conversationBusy = (id) => conversationBusyIds.value.includes(id)
const isCanceled = (requestError) => requestError?.code === 'ERR_CANCELED' || requestError?.name === 'CanceledError'
const requestMessage = (requestError, fallback = 'error_generic') => requestError?.response?.status === 422
    ? text('error_validation')
    : (requestError?.response?.data?.message || text(fallback))

const normalizeOperationTicket = (ticket) => ({
    ...ticket,
    form: {
        status: ticket.status,
        priority: ticket.priority,
        assigned_to: ticket.assignee?.id || null,
        admin_note: ticket.admin_note || '',
        escalated: Boolean(ticket.escalated_at),
    },
})

const loadTickets = async () => {
    ticketsController?.abort()
    const controller = new AbortController()
    ticketsController = controller
    ticketsLoading.value = true
    error.value = ''

    try {
        const response = await window.axios.get(route('api.v1.support.tickets.index'), {
            params: { hidden: hiddenTickets.value ? 1 : 0 },
            signal: controller.signal,
            headers: { 'X-Locale': page.props.locale },
        })
        if (ticketsController === controller) {
            tickets.value = response.data?.data || []
            ticketsLoaded.value = true
        }
    } catch (requestError) {
        if (ticketsController === controller && !isCanceled(requestError)) {
            tickets.value = []
            error.value = requestMessage(requestError, 'load_failed')
        }
    } finally {
        if (ticketsController === controller && !controller.signal.aborted) ticketsLoading.value = false
    }
}

const tenantPage = computed(() => operations.value.tenantPagination?.current_page || 1)
const loadOperations = async (focusId = null, pageNumber = 1, reportPage = tenantPage.value) => {
    if (!props.abilities.operate) return
    operationsController?.abort()
    const controller = new AbortController()
    operationsController = controller
    operationsLoading.value = true
    error.value = ''

    const params = Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value !== '' && value !== false))
    params.inbox = inbox.value
    params.per_page = 25
    params.tenant_page = reportPage
    params.tenant_per_page = 25
    if (Number.isSafeInteger(focusId) && focusId > 0) params.focus_ticket_id = focusId
    else params.page = pageNumber
    if (filters.value.overdue) params.overdue = 1

    try {
        const response = await window.axios.get(route('api.v1.admin.support.tickets.index'), {
            params,
            signal: controller.signal,
            headers: { 'X-Locale': page.props.locale },
        })
        if (operationsController === controller) {
            const data = response.data?.data || {}
            operations.value = {
                tickets: (data.tickets || []).map(normalizeOperationTicket),
                pagination: data.pagination,
                summary: data.summary || {},
                tenants: data.tenants || [],
                tenantPagination: data.tenant_pagination,
                selectedTenant: data.selected_tenant,
                abilities: data.abilities,
            }
            operationsLoaded.value = true
        }
    } catch (requestError) {
        if (operationsController === controller && !isCanceled(requestError)) {
            operations.value = { tickets: [], summary: {}, tenants: [] }
            error.value = requestMessage(requestError, 'load_failed')
        }
    } finally {
        if (operationsController === controller && !controller.signal.aborted) operationsLoading.value = false
    }
}

const activateTab = (tab) => {
    if (tab === 'operations' && !props.abilities.operate) return
    activeTab.value = tab
    notice.value = ''
    error.value = ''
    window.history.replaceState(window.history.state, '', `${window.location.pathname}?tab=${tab}`)
    if (tab === 'mine' && !ticketsLoaded.value) void loadTickets()
    if (tab === 'operations' && !operationsLoaded.value) void loadOperations()
}

const createTicket = async () => {
    if (creating.value) return
    createError.value = ''
    formErrors.value = {}
    for (const [field, min, max] of [['subject', 1, 160], ['message', 10, 10000]]) {
        if (!validLength(form.value[field], min, max)) {
            formErrors.value[field] = [text('character_range', { min, max })]
        }
    }
    if (Object.keys(formErrors.value).length) {
        createError.value = text('error_validation')
        return
    }
    const controller = new AbortController()
    createController = controller
    creating.value = true
    notice.value = ''
    error.value = ''

    try {
        const response = await window.axios.post(route('api.v1.support.tickets.store'), draft.prepare({
            ...form.value,
            recipient: form.value.club_id ? 'club' : 'airmius',
            club_id: form.value.club_id || null,
            club_department_id: form.value.club_department_id || null,
            team_id: form.value.team_id || null,
        }), {
            formFeedback: false,
            signal: controller.signal,
            headers: { 'X-Locale': page.props.locale },
        })
        if (createController === controller) {
            draft.clear()
            const ticket = response.data.data
            const switchList = hiddenTickets.value !== Boolean(ticket.requester_hidden_at)
            if (switchList || ticketsLoading.value || !ticketsLoaded.value) {
                hiddenTickets.value = Boolean(ticket.requester_hidden_at)
                if (switchList) tickets.value = []
                await loadTickets()
            }
            tickets.value = [ticket, ...tickets.value.filter(item => item.id !== ticket.id)].slice(0, 50)
            ticketsLoaded.value = true
            form.value = { subject: '', message: '', category: 'technical', priority: 'normal', club_id: '', club_department_id: '', team_id: '' }
            notice.value = text('created') + ' ' + text('ticket_number', { id: ticket.id })
            if (activeTab.value === 'mine') await focusTicket(ticket.id)
        }
    } catch (requestError) {
        if (!isCanceled(requestError)) {
            formErrors.value = requestError?.response?.data?.errors || {}
            createError.value = writeError(requestError)
        }
    } finally {
        if (createController === controller && !controller.signal.aborted) creating.value = false
    }
}

const toggleConversation = async (ticket) => {
    if (openTicketId.value === ticket.id) {
        openTicketId.value = null
        return
    }
    openTicketId.value = ticket.id
    if (conversationBusy(ticket.id)) return
    delete ticketDetails.value[ticket.id]
    conversationBusyIds.value = [...conversationBusyIds.value, ticket.id]
    error.value = ''
    try {
        const response = await window.axios.get(route('api.v1.support.tickets.show', ticket.id), {
            headers: { 'X-Locale': page.props.locale },
        })
        ticketDetails.value = { ...ticketDetails.value, [ticket.id]: response.data.data }
    } catch (requestError) {
        error.value = requestMessage(requestError, 'load_failed')
    } finally {
        conversationBusyIds.value = conversationBusyIds.value.filter((id) => id !== ticket.id)
    }
}

const sendReply = async (ticket) => {
    const body = String(replyBodies.value[ticket.id] || '').trim()
    if (conversationBusy(ticket.id)) return
    if (!validLength(body, 2, 10000)) {
        replyErrors.value[ticket.id] = text('character_range', { min: 2, max: 10000 })
        return
    }
    conversationBusyIds.value = [...conversationBusyIds.value, ticket.id]
    error.value = ''
    notice.value = ''
    delete replyErrors.value[ticket.id]
    const pending = pendingReplies.get(ticket.id) || pendingSubmission()
    pendingReplies.set(ticket.id, pending)
    try {
        const response = await window.axios.post(route('api.v1.support.tickets.messages.store', ticket.id), pending.prepare({ body }), {
            formFeedback: false,
            headers: { 'X-Locale': page.props.locale },
        })
        pendingReplies.delete(ticket.id)
        const detail = ticketDetails.value[ticket.id] || { ...ticket, messages: [] }
        const reply = response.data.data.message
        ticketDetails.value = {
            ...ticketDetails.value,
            [ticket.id]: {
                ...detail,
                messages: [...(detail.messages || []).filter(item => item.id !== reply.id), reply],
                can_reply: response.data.data.can_reply ?? detail.can_reply,
                status: response.data.data.status,
                last_reply_at: response.data.data.last_reply_at,
            },
        }
        if (ticket.form && ticket.form.status === ticket.status) ticket.form.status = response.data.data.status
        ticket.status = response.data.data.status
        replyBodies.value = { ...replyBodies.value, [ticket.id]: '' }
        notice.value = text('reply_sent')
    } catch (requestError) {
        replyErrors.value[ticket.id] = writeError(requestError)
    } finally {
        conversationBusyIds.value = conversationBusyIds.value.filter((id) => id !== ticket.id)
    }
}

const resetFilters = () => {
    filters.value = emptyFilters()
    void loadOperations(null, 1, 1)
}

const assignToMe = (ticket) => {
    if (!ticket.can_assign) return
    ticket.form.assigned_to = props.currentUser.id
    void saveTicket(ticket)
}

const statusOptionDisabled = (ticket, status) => ['resolved', 'closed'].includes(status)
    ? !ticket.can_resolve
    : !ticket.can_edit

const canChangeTicket = (ticket) => ticket.can_edit || ticket.can_assign || ticket.can_resolve

const saveTicket = async (ticket) => {
    if (isSaving(ticket)) return
    const changes = ticketChanges(ticket)
    if (!Object.keys(changes).length) return
    saveControllers.get(ticket.id)?.abort()
    const controller = new AbortController()
    saveControllers.set(ticket.id, controller)
    savingIds.value = [...savingIds.value, ticket.id]
    notice.value = ''
    error.value = ''

    try {
        const response = await window.axios.patch(route('api.v1.admin.support.tickets.update', ticket.id), changes, {
            headers: { 'X-Locale': page.props.locale },
            signal: controller.signal,
        })
        const updated = normalizeOperationTicket(response.data.data)
        if (openTicketId.value === updated.id) {
            openTicketId.value = null
            await toggleConversation(updated)
        }
        operations.value.tickets = operations.value.tickets.map((item) => item.id === updated.id ? updated : item)
        notice.value = text('updated')
        await loadOperations(null, operations.value.pagination?.current_page || 1)
    } catch (requestError) {
        if (requestError.response?.status === 403) {
            delete ticketDetails.value[ticket.id]
            if (openTicketId.value === ticket.id) openTicketId.value = null
            await loadOperations(null, operations.value.pagination?.current_page || 1)
        }
        if (!isCanceled(requestError)) error.value = requestMessage(requestError)
    } finally {
        if (saveControllers.get(ticket.id) === controller) saveControllers.delete(ticket.id)
        savingIds.value = savingIds.value.filter((id) => id !== ticket.id)
    }
}

onMounted(async () => {
    const requestedTab = new URLSearchParams(window.location.search).get('tab')
    const requestedTicketId = Number(new URLSearchParams(window.location.search).get('ticket') || 0)
    activeTab.value = requestedTab === 'operations' && props.abilities.operate ? 'operations' : 'mine'
    if (activeTab.value === 'operations') await loadOperations(requestedTicketId)
    else await loadTickets()
    if (requestedTicketId) {
        const source = activeTab.value === 'operations' ? operations.value.tickets : tickets.value
        const ticket = source.find((item) => Number(item.id) === requestedTicketId)
        if (ticket) {
            await toggleConversation(ticket)
            await focusTicket(requestedTicketId)
        }
        else if (activeTab.value === 'mine') {
            // A notification may point to a personally hidden or older ticket.
            try {
                const response = await window.axios.get(route('api.v1.support.tickets.show', requestedTicketId))
                const linked = response.data.data
                if (linked.can_hide) {
                    hiddenTickets.value = !!linked.requester_hidden_at
                    await loadTickets()
                    if (!tickets.value.some((item) => Number(item.id) === requestedTicketId)) tickets.value.unshift(linked)
                    await toggleConversation(linked)
                    await focusTicket(linked.id)
                }
            } catch (failure) { error.value = requestMessage(failure, 'load_failed') }
        }
    }
})

onBeforeUnmount(() => {
    ticketsController?.abort()
    operationsController?.abort()
    createController?.abort()
    saveControllers.forEach((controller) => controller.abort())
    saveControllers.clear()
})
</script>

<template>
    <Head :title="text('title')" />

    <main class="mx-auto max-w-7xl space-y-6" aria-labelledby="support-title">
        <header class="overflow-hidden rounded-3xl border border-border bg-gradient-to-br from-air-blue/15 via-card to-emerald-400/10 p-5 shadow-sm sm:p-8">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
                <div class="max-w-3xl">
                    <p class="text-xs font-black uppercase tracking-[0.18em] text-readable-accent">{{ text('eyebrow') }}</p>
                    <h1 id="support-title" class="mt-2 text-3xl font-black text-primary sm:text-4xl">{{ text('title') }}</h1>
                    <p class="mt-3 text-sm leading-6 text-secondary sm:text-base">{{ text('subtitle') }}</p>
                </div>
                <aside class="max-w-xl rounded-2xl border border-success/25 bg-success/10 p-4" aria-labelledby="support-privacy-title">
                    <h2 id="support-privacy-title" class="flex items-center gap-2 text-sm font-bold text-primary">
                        <i class="las la-user-shield text-xl text-readable-emerald" aria-hidden="true"></i>
                        {{ text('privacy_title') }}
                    </h2>
                    <p class="mt-1 text-xs leading-5 text-secondary">{{ text('privacy_body') }}</p>
                </aside>
            </div>
        </header>

        <div class="flex gap-2 overflow-x-auto rounded-2xl border border-border bg-card p-2" role="tablist" :aria-label="text('title')">
            <button
                type="button"
                class="min-h-11 shrink-0 rounded-xl px-4 py-2 text-sm font-bold transition"
                :class="activeTab === 'mine' ? 'bg-buttonPrimary text-buttonTextPrimary shadow-sm' : 'text-secondary hover:bg-muted hover:text-primary'"
                role="tab"
                :aria-selected="activeTab === 'mine'"
                @click="activateTab('mine')"
            >
                <i class="las la-ticket-alt me-2" aria-hidden="true"></i>{{ text('mine_tab') }}
            </button>
            <button
                v-if="abilities.operate"
                type="button"
                class="min-h-11 shrink-0 rounded-xl px-4 py-2 text-sm font-bold transition"
                :class="activeTab === 'operations' ? 'bg-buttonPrimary text-buttonTextPrimary shadow-sm' : 'text-secondary hover:bg-muted hover:text-primary'"
                role="tab"
                :aria-selected="activeTab === 'operations'"
                @click="activateTab('operations')"
            >
                <i class="las la-headset me-2" aria-hidden="true"></i>{{ text('operations_tab') }}
            </button>
        </div>

        <p v-if="notice" class="rounded-xl border border-success/30 bg-success/10 p-3 text-sm font-semibold text-readable-emerald" role="status" aria-live="polite">{{ notice }}</p>
        <div v-if="error" class="flex items-center justify-between gap-4 rounded-xl border border-error/30 bg-error/10 p-3 text-sm font-semibold text-readable-red" role="alert" aria-live="assertive">
            <span>{{ error }}</span>
            <button type="button" class="shrink-0 underline" @click="activeTab === 'operations' ? loadOperations() : loadTickets()">{{ text('retry') }}</button>
        </div>

        <section v-if="activeTab === 'mine'" class="grid gap-6 xl:grid-cols-[minmax(0,0.85fr)_minmax(0,1.15fr)]" role="tabpanel">
            <form class="surface-card h-fit p-5 sm:p-6" @submit.prevent="createTicket">
                <h2 class="text-xl font-black text-primary">{{ text('new_title') }}</h2>
                <p class="mt-1 text-sm leading-6 text-secondary">{{ text('new_body') }}</p>

                <fieldset :disabled="creating" class="mt-5 min-w-0 space-y-4">
                    <label class="block text-sm font-bold text-primary">
                        {{ text('subject') }}
                        <input v-model.trim="form.subject" type="text" required class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary focus:border-air-blue focus:ring-air-blue" :aria-invalid="Boolean(validationMessage('subject'))">
                        <span v-if="validationMessage('subject')" class="mt-1 block text-xs text-readable-red">{{ validationMessage('subject') }}</span>
                    </label>
                    <label class="block text-sm font-bold text-primary">
                        {{ text('message') }}
                        <textarea v-model.trim="form.message" rows="6" required class="mt-1 w-full rounded-xl border border-border bg-inputBg px-3 py-2 text-primary focus:border-air-blue focus:ring-air-blue" :aria-invalid="Boolean(validationMessage('message'))"></textarea>
                        <span v-if="validationMessage('message')" class="mt-1 block text-xs text-readable-red">{{ validationMessage('message') }}</span>
                    </label>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <label class="block text-sm font-bold text-primary">
                            {{ text('category') }}
                            <select v-model="form.category" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary focus:border-air-blue focus:ring-air-blue">
                                <option v-for="option in options.categories" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </label>
                        <label class="block text-sm font-bold text-primary">
                            {{ text('priority') }}
                            <select v-model="form.priority" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary focus:border-air-blue focus:ring-air-blue">
                                <option v-for="option in options.priorities" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </label>
                    </div>
                    <p v-if="form.category === 'safety'" class="rounded-xl border border-warning/30 bg-warning/10 p-3 text-sm text-primary">{{ text('safety_hint') }}</p>
                    <label class="block text-sm font-bold text-primary">
                        {{ text('recipient') }}
                        <select v-model="form.club_id" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary focus:border-air-blue focus:ring-air-blue" @change="resetFormClubScope">
                            <option value="">{{ text('airmius_support') }}</option>
                            <option v-for="club in clubs" :key="club.id" :value="club.id">{{ text('contact_club') }}: {{ club.name }}</option>
                        </select>
                        <span v-if="validationMessage('club_id')" class="mt-1 block text-xs text-readable-red">{{ validationMessage('club_id') }}</span>
                    </label>
                    <div v-if="formClub" class="grid gap-4 sm:grid-cols-2">
                        <label class="block text-sm font-bold text-primary">
                            {{ text('department') }}
                            <select v-model="form.club_department_id" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary focus:border-air-blue focus:ring-air-blue" @change="resetFormTeam">
                                <option value="">{{ text('no_department') }}</option>
                                <option v-for="department in formDepartments" :key="department.id" :value="department.id">{{ department.name }}</option>
                            </select>
                        </label>
                        <label class="block text-sm font-bold text-primary">
                            {{ text('team') }}
                            <select v-model="form.team_id" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary focus:border-air-blue focus:ring-air-blue">
                                <option value="">{{ text('no_team') }}</option>
                                <option v-for="team in formTeams" :key="team.id" :value="team.id">{{ team.name }}</option>
                            </select>
                        </label>
                    </div>
                    <p v-if="createError" class="text-sm font-semibold text-readable-red" role="alert">{{ createError }}</p>
                    <button type="submit" :disabled="creating" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-buttonPrimary px-4 py-3 text-sm font-black text-buttonTextPrimary transition hover:bg-buttonPrimaryHover disabled:cursor-wait disabled:opacity-60">
                        <i class="las me-2" :class="creating ? 'la-circle-notch animate-spin' : 'la-paper-plane'" aria-hidden="true"></i>
                        {{ creating ? text('sending') : text('send') }}
                    </button>
                </fieldset>
            </form>

            <section class="surface-card overflow-hidden" aria-labelledby="ticket-history-title">
                <div class="flex items-start justify-between gap-4 border-b border-border p-5 sm:p-6">
                    <div>
                        <h2 id="ticket-history-title" class="text-xl font-black text-primary">{{ text('history_title') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ text('history_body') }}</p>
                    </div>
                    <button type="button" :disabled="ticketsLoading" class="inline-flex min-h-10 shrink-0 items-center rounded-xl border border-border px-3 text-sm font-bold text-primary hover:border-air-blue hover:text-readable-accent disabled:opacity-50" @click="loadTickets">
                        <i class="las la-sync me-2" :class="{ 'animate-spin': ticketsLoading }" aria-hidden="true"></i>{{ text('reload') }}
                    </button>
                </div>
                <label class="block border-t border-border px-5 py-3 text-sm text-primary"><input v-model="hiddenTickets" type="checkbox" :disabled="ticketsLoading || lifecycleBusy || creating" @change="loadTickets" /> {{ lifecycleCopy.hidden_list }}</label>
                <div v-if="ticketsLoading && !ticketsLoaded" class="space-y-3 p-5" aria-busy="true" :aria-label="text('loading')">
                    <div v-for="index in 3" :key="index" class="h-28 animate-pulse rounded-2xl bg-inputBg"></div>
                </div>
                <div v-else-if="tickets.length" class="divide-y divide-border">
                    <article v-for="ticket in tickets" :id="'support-ticket-' + ticket.id" :key="ticket.id" tabindex="-1" class="scroll-mt-24 p-5 [overflow-wrap:anywhere] sm:p-6">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-secondary">{{ text('ticket_number', { id: ticket.id }) }}</p>
                                <h3 class="mt-1 break-words text-base font-black text-primary">{{ ticket.subject }}</h3>
                            </div>
                            <span class="rounded-full border px-2.5 py-1 text-xs font-bold" :class="slaTone(ticket)">{{ slaLabel(ticket) }}</span>
                        </div>
                        <p class="mt-3 whitespace-pre-wrap break-words text-sm leading-6 text-secondary">{{ ticket.message }}</p>
                        <div class="mt-4 flex flex-wrap gap-2 text-xs font-semibold">
                            <span class="rounded-full bg-muted px-2.5 py-1 text-primary">{{ ticket.withdrawn_at ? lifecycleCopy.withdrawn : optionLabel('statuses', ticket.status) }}</span>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-primary">{{ optionLabel('priorities', ticket.priority) }}</span>
                            <span class="rounded-full bg-muted px-2.5 py-1 text-primary">{{ optionLabel('categories', ticket.category) }}</span>
                            <span v-if="ticket.club" class="rounded-full bg-muted px-2.5 py-1 text-primary">{{ ticket.club.name }}</span>
                            <span v-if="ticket.department" class="rounded-full bg-muted px-2.5 py-1 text-primary">{{ ticket.department.name }}</span>
                            <span v-if="ticket.team" class="rounded-full bg-muted px-2.5 py-1 text-primary">{{ ticket.team.name }}</span>
                        </div>
                        <div class="mt-4 grid gap-1 text-xs text-secondary sm:grid-cols-2">
                            <span>{{ text('created_at', { date: formatDate(ticket.created_at) }) }}</span>
                            <span>{{ text('response_due', { date: formatDate(ticket.response_due_at) }) }}</span>
                            <span>{{ text('resolution_due', { date: formatDate(ticket.due_at) }) }}</span>
                        </div>
                        <button type="button" class="mt-4 inline-flex min-h-10 items-center rounded-xl border border-border px-3 text-sm font-bold text-primary hover:border-air-blue hover:text-readable-accent" @click="toggleConversation(ticket)">
                            <i class="las la-comments me-2" aria-hidden="true"></i>{{ openTicketId === ticket.id ? text('close_ticket') : text('open_ticket') }}
                        </button>
                        <div class="mt-3 flex flex-wrap gap-3">
                            <button v-if="ticket.can_withdraw" type="button" :disabled="lifecycleBusy" class="min-h-10 rounded-xl border border-border px-3 text-sm text-primary disabled:opacity-50" @click="ticketLifecycle(ticket, 'withdraw')">{{ lifecycleCopy.withdraw }}</button>
                            <button v-if="ticket.can_hide" type="button" :disabled="lifecycleBusy" class="min-h-10 rounded-xl border border-border px-3 text-sm text-primary disabled:opacity-50" @click="ticketLifecycle(ticket, ticket.requester_hidden_at ? 'restore' : 'hide')">{{ ticket.requester_hidden_at ? lifecycleCopy.restore : lifecycleCopy.hide }}</button>
                        </div>
                        <section v-if="openTicketId === ticket.id" class="mt-4 rounded-2xl border border-border bg-inputBg p-4" :aria-label="text('conversation_title')">
                            <div v-if="conversationBusy(ticket.id) && !ticketDetails[ticket.id]" class="h-20 animate-pulse rounded-xl bg-muted"></div>
                            <template v-else-if="ticketDetails[ticket.id]">
                                <h4 class="font-black text-primary">{{ text('conversation_title') }}</h4>
                                <div class="mt-3 space-y-3">
                                    <div class="rounded-xl border border-border bg-card p-3"><p class="text-xs font-bold text-secondary">{{ text('initial_message') }}</p><p class="mt-1 whitespace-pre-wrap break-words text-sm text-primary">{{ ticketDetails[ticket.id].message }}</p></div>
                                    <div v-for="message in ticketDetails[ticket.id].messages" :key="message.id" class="rounded-xl border p-3" :class="message.is_staff ? 'border-air-blue/30 bg-air-blue/10' : 'border-border bg-card'">
                                        <div class="flex justify-between gap-3 text-xs font-bold text-secondary"><span>{{ message.is_staff ? text('support_author') : text('you_author') }}</span><span>{{ formatDate(message.created_at) }}</span></div>
                                        <p class="mt-1 whitespace-pre-wrap break-words text-sm text-primary">{{ message.body }}</p>
                                    </div>
                                </div>
                                <p v-if="replyErrors[ticket.id]" class="mt-2 text-sm text-readable-red" role="alert">{{ replyErrors[ticket.id] }}</p>
                                <form v-if="ticketDetails[ticket.id].can_reply" class="mt-4" @submit.prevent="sendReply(ticket)">
                                    <label class="text-sm font-bold text-primary">{{ text('reply') }}<textarea v-model="replyBodies[ticket.id]" :disabled="conversationBusy(ticket.id)" rows="3" required class="mt-1 w-full rounded-xl border border-border bg-card px-3 py-2 text-primary" :placeholder="text('reply_placeholder')"></textarea></label>
                                    <div class="mt-2 flex flex-wrap items-center justify-between gap-3"><span class="text-xs text-secondary">{{ text('attachments_unavailable') }}</span><button type="submit" :disabled="conversationBusy(ticket.id)" class="min-h-10 rounded-xl bg-buttonPrimary px-4 text-sm font-black text-buttonTextPrimary disabled:opacity-50">{{ text('send_reply') }}</button></div>
                                </form>
                            </template>
                        </section>
                    </article>
                </div>
                <div v-else class="p-10 text-center">
                    <i class="las la-ticket-alt text-4xl text-secondary" aria-hidden="true"></i>
                    <h3 class="mt-3 text-lg font-black text-primary">{{ text('empty_title') }}</h3>
                    <p class="mt-1 text-sm text-secondary">{{ text('empty_body') }}</p>
                </div>
            </section>
        </section>

        <section v-else-if="abilities.operate" class="space-y-6" role="tabpanel" aria-labelledby="operations-title">
            <div class="surface-card space-y-3 p-5">
                <label class="block font-bold text-primary">
                    <select v-model="inbox" class="rounded-lg border border-border bg-card px-3 py-2" @change="resetFilters">
                        <option value="general">{{ inboxCopy.general }}</option>
                        <option v-if="abilities.safety" value="safety">{{ inboxCopy.safety }}</option>
                    </select>
                </label>
                <label v-if="abilities.admin_alerts_configurable" class="block text-primary">
                    <input v-model="adminAlerts" type="checkbox" :disabled="preferencesSaving" @change="saveInboxPreferences" /> {{ inboxCopy.admin_alerts }}
                    <span class="block text-sm text-secondary">{{ inboxCopy.admin_alerts_hint }}</span>
                </label>
                <form v-if="abilities.configure_safety" class="flex flex-wrap items-end gap-3" @submit.prevent="grantSafety">
                    <label class="text-sm text-primary">{{ inboxCopy.safety_user }}
                        <input v-model.trim="safetyEmail" type="email" required class="block rounded-lg border border-border bg-card p-2" />
                    </label>
                    <button :disabled="grantingSafety" class="rounded-lg bg-buttonPrimary px-3 py-2 text-buttonTextPrimary">{{ inboxCopy.grant_safety }}</button>
                </form>
            </div>
            <div>
                <h2 id="operations-title" class="text-2xl font-black text-primary">{{ text('operations_title') }}</h2>
                <p class="mt-1 text-sm text-secondary">{{ text('operations_body') }}</p>
            </div>

            <form data-support-filters class="surface-card p-5" @submit.prevent="loadOperations()">
                <h3 class="text-base font-black text-primary">{{ text('filters_title') }}</h3>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="min-w-0 text-xs font-bold text-secondary sm:col-span-2">{{ searchLabel }}
                        <input v-model.trim="filters.query" type="search" maxlength="120" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-sm text-primary">
                    </label>
                    <label class="text-xs font-bold text-secondary">{{ text('status') || text('all_statuses') }}
                        <select v-model="filters.status" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-sm text-primary"><option value="">{{ text('all_statuses') }}</option><option v-for="option in options.statuses" :key="option.value" :value="option.value">{{ option.label }}</option></select>
                    </label>
                    <label class="text-xs font-bold text-secondary">{{ text('priority') }}
                        <select v-model="filters.priority" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-sm text-primary"><option value="">{{ text('all_priorities') }}</option><option v-for="option in options.priorities" :key="option.value" :value="option.value">{{ option.label }}</option></select>
                    </label>
                    <label class="text-xs font-bold text-secondary">{{ text('category') }}
                        <select v-model="filters.category" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-sm text-primary"><option value="">{{ text('all_categories') }}</option><option v-for="option in options.categories" :key="option.value" :value="option.value">{{ option.label }}</option></select>
                    </label>
                    <div class="min-w-0">
                        <label class="text-xs font-bold text-secondary">{{ text('club') }}
                            <select data-support-club v-model="filters.club_id" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-sm text-primary" @change="resetFilterClubScope"><option value="">{{ text('all_clubs') }}</option><option v-for="club in clubOptions" :key="club.id" :value="club.id">{{ club.name }}</option></select>
                        </label>
                        <nav v-if="operations.tenantPagination?.last_page > 1" data-support-tenant-pager
                            :aria-label="text('tenants_title')" class="mt-2 flex flex-wrap items-center gap-2 text-sm text-primary">
                            <span class="basis-full" role="status">{{ text('club') }} · {{ $t('Gesamt') }} {{ operations.tenantPagination.total }}</span>
                            <button type="button" class="min-h-11 rounded-xl border border-border px-2 disabled:opacity-50"
                                :disabled="operationsLoading || tenantPage <= 1"
                                @click="loadOperations(null, operations.pagination.current_page, tenantPage - 1)">{{ $t('files.back') }}</button>
                            <span dir="ltr" aria-live="polite">{{ tenantPage }} / {{ operations.tenantPagination.last_page }}</span>
                            <button type="button" class="min-h-11 rounded-xl border border-border px-2 disabled:opacity-50"
                                :disabled="operationsLoading || tenantPage >= operations.tenantPagination.last_page"
                                @click="loadOperations(null, operations.pagination.current_page, tenantPage + 1)">{{ $t('files.next') }}</button>
                        </nav>
                    </div>
                    <label v-if="filterClub" class="text-xs font-bold text-secondary">{{ text('department') }}
                        <select v-model="filters.club_department_id" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-sm text-primary" @change="resetFilterTeam"><option value="">{{ text('all_departments') }}</option><option v-for="department in filterDepartments" :key="department.id" :value="department.id">{{ department.name }}</option></select>
                    </label>
                    <label v-if="filterClub" class="text-xs font-bold text-secondary">{{ text('team') }}
                        <select v-model="filters.team_id" class="mt-1 min-h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-sm text-primary"><option value="">{{ text('all_teams') }}</option><option v-for="team in filterTeams" :key="team.id" :value="team.id">{{ team.name }}</option></select>
                    </label>
                    <label class="flex min-h-11 items-center gap-2 self-end rounded-xl border border-border bg-inputBg px-3 text-sm font-bold text-primary"><input v-model="filters.overdue" type="checkbox" class="rounded border-border text-readable-accent focus:ring-air-blue">{{ text('overdue_only') }}</label>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="submit" :disabled="operationsLoading" class="min-h-10 rounded-xl bg-buttonPrimary px-4 text-sm font-black text-buttonTextPrimary disabled:opacity-50">{{ text('apply_filters') }}</button>
                    <button type="button" :disabled="operationsLoading" class="min-h-10 rounded-xl border border-border px-4 text-sm font-bold text-primary disabled:opacity-50" @click="resetFilters">{{ text('reset_filters') }}</button>
                </div>
            </form>

            <div v-if="operationsLoading && !operationsLoaded" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-busy="true" :aria-label="text('loading')">
                <div v-for="index in 8" :key="index" class="h-24 animate-pulse rounded-2xl bg-inputBg"></div>
            </div>
            <template v-else>
                <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" :aria-label="text('metric_health')">
                    <div v-for="metric in metrics" :key="metric[0]" class="surface-card p-4">
                        <p class="text-xs font-bold uppercase tracking-wide text-secondary">{{ text(metric[0]) }}</p>
                        <p class="mt-2 text-2xl font-black text-primary">{{ metric[1] }}</p>
                    </div>
                </section>

                <section v-if="operations.tenants.length" class="surface-card p-5" aria-labelledby="tenant-report-title">
                    <h3 id="tenant-report-title" class="text-lg font-black text-primary">{{ text('tenants_title') }} <span v-if="operations.tenantPagination?.last_page > 1" dir="ltr">{{ tenantPage }} / {{ operations.tenantPagination.last_page }}</span></h3>
                    <p class="mt-1 text-sm text-secondary">{{ text('tenants_body') }}</p>
                    <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        <article v-for="tenant in operations.tenants" :key="tenant.club_id" class="rounded-2xl border border-border bg-inputBg p-4">
                            <div class="flex items-start justify-between gap-3"><h4 class="min-w-0 font-black text-primary [overflow-wrap:anywhere]">{{ tenant.club_name }}</h4><span class="text-sm font-black text-readable-accent">{{ tenant.sla_health_percent }}%</span></div>
                            <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold text-secondary"><span>{{ text('tenant_total', { count: tenant.total }) }}</span><span>{{ text('tenant_open', { count: tenant.open }) }}</span><span>{{ text('tenant_overdue', { count: tenant.overdue }) }}</span></div>
                        </article>
                    </div>
                </section>

                <section aria-labelledby="operation-tickets-title">
                    <h3 id="operation-tickets-title" class="text-xl font-black text-primary">{{ text('tickets_title') }}</h3>
                    <p v-if="operations.pagination" class="mt-1 text-sm font-semibold text-secondary" role="status">{{ $t('Gesamt') }} · {{ operations.pagination.total }}</p>
                    <div v-if="operations.pagination?.last_page > 1" class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                        <button type="button" class="min-h-10 rounded-xl border border-border px-3 font-bold disabled:opacity-50"
                            :disabled="operationsLoading || operations.pagination.current_page <= 1"
                            @click="loadOperations(null, operations.pagination.current_page - 1)">{{ $t('files.back') }}</button>
                        <span dir="ltr" aria-live="polite">{{ operations.pagination.current_page }} / {{ operations.pagination.last_page }}</span>
                        <button type="button" class="min-h-10 rounded-xl border border-border px-3 font-bold disabled:opacity-50"
                            :disabled="operationsLoading || operations.pagination.current_page >= operations.pagination.last_page"
                            @click="loadOperations(null, operations.pagination.current_page + 1)">{{ $t('files.next') }}</button>
                    </div>
                    <div v-if="operations.tickets.length" class="mt-4 space-y-4">
                        <article v-for="ticket in operations.tickets" :id="'support-ticket-' + ticket.id" :key="ticket.id" tabindex="-1" class="surface-card min-w-0 scroll-mt-24 p-5 [overflow-wrap:anywhere] sm:p-6">
                            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2"><span class="text-xs font-bold text-secondary">{{ text('ticket_number', { id: ticket.id }) }}</span><span class="rounded-full border px-2.5 py-1 text-xs font-bold" :class="slaTone(ticket)">{{ slaLabel(ticket) }}</span></div>
                                    <h4 class="mt-2 break-words text-lg font-black text-primary">{{ ticket.subject }}</h4><p v-if="ticket.withdrawn_at" class="mt-2 text-sm font-semibold text-primary">{{ lifecycleCopy.withdrawn_notice }}</p>
                                    <p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6 text-secondary">{{ ticket.message }}</p>
                                    <dl class="mt-4 grid gap-2 text-xs sm:grid-cols-2">
                                        <div><dt class="font-bold text-secondary">{{ text('requester') }}</dt><dd class="mt-0.5 break-words text-primary">{{ ticket.requester?.name || '—' }} · {{ ticket.requester?.email || '—' }}</dd></div>
                                        <div><dt class="font-bold text-secondary">{{ text('club') }}</dt><dd class="mt-0.5 text-primary">{{ ticket.club?.name || text('no_club') }}</dd></div>
                                        <div v-if="ticket.department"><dt class="font-bold text-secondary">{{ text('department') }}</dt><dd class="mt-0.5 text-primary">{{ ticket.department.name }}</dd></div>
                                        <div v-if="ticket.team"><dt class="font-bold text-secondary">{{ text('team') }}</dt><dd class="mt-0.5 text-primary">{{ ticket.team.name }}</dd></div>
                                        <div><dt class="font-bold text-secondary">{{ text('created_at', { date: formatDate(ticket.created_at) }) }}</dt></div>
                                        <div><dt class="font-bold text-secondary">{{ text('response_due', { date: formatDate(ticket.response_due_at) }) }}</dt></div>
                                        <div><dt class="font-bold text-secondary">{{ text('resolution_due', { date: formatDate(ticket.due_at) }) }}</dt></div>
                                    </dl>
                                </div>
                                <div class="w-full rounded-2xl border border-border bg-inputBg p-4 lg:max-w-md">
                                    <div class="grid gap-3 sm:grid-cols-2">
                                        <label class="text-xs font-bold text-secondary">{{ text('status') }}<select v-model="ticket.form.status" :disabled="!!ticket.withdrawn_at || (!ticket.can_edit && !ticket.can_resolve)" class="mt-1 min-h-10 w-full rounded-lg border border-border bg-card px-2 text-sm text-primary disabled:cursor-not-allowed disabled:opacity-60"><option v-for="option in options.statuses" :key="option.value" :value="option.value" :disabled="statusOptionDisabled(ticket, option.value)">{{ option.label }}</option></select></label>
                                        <label class="text-xs font-bold text-secondary">{{ text('priority') }}<select v-model="ticket.form.priority" :disabled="!ticket.can_edit" class="mt-1 min-h-10 w-full rounded-lg border border-border bg-card px-2 text-sm text-primary disabled:cursor-not-allowed disabled:opacity-60"><option v-for="option in options.priorities" :key="option.value" :value="option.value">{{ option.label }}</option></select></label>
                                    </div>
                                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm"><span class="text-secondary"><strong>{{ text('assignee') }}:</strong> {{ ticket.form.assigned_to === currentUser.id ? currentUser.name : (ticket.assignee?.name || text('unassigned')) }}</span><button v-if="ticket.can_assign && ticket.form.assigned_to !== currentUser.id" type="button" class="font-bold text-readable-accent underline" @click="assignToMe(ticket)">{{ text('assign_me') }}</button></div>
                                    <label v-if="ticket.can_assign && ticketDetails[ticket.id]?.assignees?.length" class="mt-3 block text-sm text-primary">
                                        {{ text('assignee') }}
                                        <select v-model="ticket.form.assigned_to" :disabled="isSaving(ticket)" class="block w-full rounded-lg border border-border bg-card p-2">
                                            <option :value="null">{{ text('unassigned') }}</option>
                                            <option v-for="person in ticketDetails[ticket.id].assignees" :key="person.id" :value="person.id">{{ person.name }}</option>
                                        </select>
                                    </label>
                                    <label class="mt-3 block text-xs font-bold text-secondary">{{ text('internal_note') }}<textarea v-model.trim="ticket.form.admin_note" :disabled="!ticket.can_edit" rows="3" maxlength="4000" class="mt-1 w-full rounded-lg border border-border bg-card px-2 py-2 text-sm text-primary disabled:cursor-not-allowed disabled:opacity-60"></textarea><span class="mt-1 block font-normal">{{ text('internal_note_hint') }}</span></label>
                                    <label class="mt-3 flex items-center gap-2 text-sm font-bold text-primary"><input v-model="ticket.form.escalated" :disabled="!ticket.can_edit" type="checkbox" class="rounded border-border text-readable-accent focus:ring-air-blue disabled:cursor-not-allowed disabled:opacity-60">{{ text('escalated') }}</label>
                                    <button v-if="canChangeTicket(ticket)" type="button" :disabled="isSaving(ticket)" class="mt-4 inline-flex min-h-10 w-full items-center justify-center rounded-xl bg-buttonPrimary px-4 text-sm font-black text-buttonTextPrimary disabled:opacity-50" @click="saveTicket(ticket)"><i class="las me-2" :class="isSaving(ticket) ? 'la-circle-notch animate-spin' : 'la-save'" aria-hidden="true"></i>{{ isSaving(ticket) ? text('saving') : text('save') }}</button>
                                </div>
                            </div>
                            <div class="mt-4 border-t border-border pt-4">
                                <button type="button" class="inline-flex min-h-10 items-center rounded-xl border border-border px-3 text-sm font-bold text-primary hover:border-air-blue hover:text-readable-accent" @click="toggleConversation(ticket)"><i class="las la-comments me-2" aria-hidden="true"></i>{{ openTicketId === ticket.id ? text('close_ticket') : text('open_ticket') }}</button>
                                <section v-if="openTicketId === ticket.id" class="mt-3 rounded-2xl border border-border bg-inputBg p-4" :aria-label="text('conversation_title')">
                                    <div v-if="conversationBusy(ticket.id) && !ticketDetails[ticket.id]" class="h-20 animate-pulse rounded-xl bg-muted"></div>
                                    <template v-else-if="ticketDetails[ticket.id]">
                                        <h4 class="font-black text-primary">{{ text('conversation_title') }}</h4>
                                        <div class="mt-3 space-y-3">
                                            <div class="rounded-xl border border-border bg-card p-3"><p class="text-xs font-bold text-secondary">{{ text('initial_message') }}</p><p class="mt-1 whitespace-pre-wrap break-words text-sm text-primary">{{ ticketDetails[ticket.id].message }}</p></div>
                                            <div v-for="message in ticketDetails[ticket.id].messages" :key="message.id" class="rounded-xl border p-3" :class="message.is_staff ? 'border-air-blue/30 bg-air-blue/10' : 'border-border bg-card'"><div class="flex justify-between gap-3 text-xs font-bold text-secondary"><span>{{ message.is_staff ? text('support_author') : (message.author?.name || text('you_author')) }}</span><span>{{ formatDate(message.created_at) }}</span></div><p class="mt-1 whitespace-pre-wrap break-words text-sm text-primary">{{ message.body }}</p></div>
                                        </div>
                                        <p v-if="replyErrors[ticket.id]" class="mt-2 text-sm text-readable-red" role="alert">{{ replyErrors[ticket.id] }}</p>
                                <form v-if="ticketDetails[ticket.id].can_reply" class="mt-4" @submit.prevent="sendReply(ticket)"><label class="text-sm font-bold text-primary">{{ text('reply') }}<textarea v-model="replyBodies[ticket.id]" :disabled="conversationBusy(ticket.id)" rows="3" required class="mt-1 w-full rounded-xl border border-border bg-card px-3 py-2 text-primary" :placeholder="text('reply_placeholder')"></textarea></label><div class="mt-2 flex flex-wrap items-center justify-between gap-3"><span class="text-xs text-secondary">{{ text('attachments_unavailable') }}</span><button type="submit" :disabled="conversationBusy(ticket.id)" class="min-h-10 rounded-xl bg-buttonPrimary px-4 text-sm font-black text-buttonTextPrimary disabled:opacity-50">{{ text('send_reply') }}</button></div></form>
                                    </template>
                                </section>
                            </div>
                        </article>
                    </div>
                    <p v-else class="mt-4 surface-card p-8 text-center text-sm text-secondary">{{ text('no_operation_tickets') }}</p>
                </section>
            </template>
        </section>
    </main>
</template>
