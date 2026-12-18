<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ClubFundingPrograms from './ClubFundingPrograms.vue'
import Modal from '@/Components/Modal.vue'
import ConfirmActionModal from '@/Components/ConfirmActionModal.vue'
import translations from '@/i18n/clubFinanceWorkspaceLocalization.json'
import { decimalToMinorUnits } from '@/utils/localizedNumber.js'
import { maskIban } from '@/utils/financePrivacy.js'

const props = defineProps({ clubId: { type: Number, required: true }, accountsOnly: { type: Boolean, default: false }, initialView: { type: String, default: '' }, invoices: { type: Array, default: () => [] }, payments: { type: Array, default: () => [] } })
const emit = defineEmits(['changed', 'options'])
const { locale } = useI18n()
const c = key => translations[(locale.value || 'de').split('-')[0]]?.[key] || key
const data = ref({ teams: [], departments: [], projects: [], cost_centers: [], periods: [], accounts: [] })
const budgets = ref([])
const orders = ref([])
const allowedInitialViews = ['budgets', 'accounts', 'orders', 'assignments', 'closing', 'funding']
const view = ref(props.accountsOnly ? 'accounts' : (allowedInitialViews.includes(props.initialView) ? props.initialView : 'budgets'))
const activeAccounts = computed(() => data.value.accounts.filter(a => a.is_active !== false))
const manageableTeams = computed(() => data.value.teams.filter(t => (data.value.manageable_team_ids || []).includes(t.id)))
const canManageTeam = teamId => teamId ? (data.value.manageable_team_ids || []).includes(teamId) : Boolean(data.value.can_manage_club)
const manageableAccounts = computed(() => activeAccounts.value.filter(a => canManageTeam(a.team_id)))
const workspaceTabs = computed(() => [
    { id: 'budgets', name: 'Budgets' },
    { id: 'accounts', name: 'Kassen & Konten' },
    { id: 'orders', name: 'Beschaffungen' },
    ...(data.value.can_view_club ? [{ id: 'assignments', name: 'Zuordnungen' }, { id: 'closing', name: 'Jahresabschluss' }, { id: 'funding', name: 'Fördermittel' }] : []),
])
const report = ref(null)
const periodId = ref('')
const busy = ref(false)
const error = ref('')
const modal = ref('')
const budgetToDelete = ref(null)
const form = reactive({})
const creatingPeriod = ref(false)
const periodBusy = ref(false)
const periodError = ref('')
const periodForm = reactive({ name: '', starts_on: '', ends_on: '' })
let generation = 0
const labels = { club: 'Verein', department: 'Abteilung', team: 'Team', project: 'Projekt', draft: 'Entwurf', submitted: 'Eingereicht', approved: 'Genehmigt', rejected: 'Abgelehnt', archived: 'Archiviert', ordered: 'Bestellt', partially_received: 'Teilweise geliefert', received: 'Geliefert' }
const money = cents => new Intl.NumberFormat(locale.value || 'de', { style: 'currency', currency: 'EUR' }).format(Number(cents || 0) / 100)
const cents = value => decimalToMinorUnits(value)
const today = () => new Date().toISOString().slice(0, 10)
const filteredBudgets = computed(() => budgets.value.filter(b => !periodId.value || Number(b.club_year_period_id) === Number(periodId.value)))
const revealedIbans = ref({})
const toggleIban = id => { revealedIbans.value = { ...revealedIbans.value, [id]: !revealedIbans.value[id] } }
const budgetSummary = computed(() => filteredBudgets.value.reduce((acc, b) => {
    acc.planned += Number(b.planned_expense_cents || 0)
    acc.spent += Number(b.financial_report?.actual_expense_cents || 0)
    acc.reserved += Number(b.financial_report?.reserved_expense_cents || 0)
    acc.remaining += Number(b.financial_report?.remaining_budget_cents || 0)
    return acc
}, { planned: 0, spent: 0, reserved: 0, remaining: 0 }))
const accountSummary = computed(() => data.value.accounts.reduce((acc, a) => {
    const bal = Number(a.balance_cents || 0)
    acc.total += bal
    if (a.is_active !== false) acc.active += 1
    if (a.type === 'cash') acc.cash += bal
    else acc.bank += bal
    return acc
}, { total: 0, active: 0, cash: 0, bank: 0 }))
const budgetUtilization = b => {
    const planned = Number(b.planned_expense_cents || 0)
    const used = Number(b.financial_report?.actual_expense_cents || 0) + Number(b.financial_report?.reserved_expense_cents || 0)
    const rawPct = planned > 0 ? Math.round((used / planned) * 100) : (used > 0 ? 100 : 0)
    const barClass = rawPct > 100 ? 'bg-red-500' : rawPct >= 80 ? 'bg-amber-500' : 'bg-emerald-500'
    return { pct: rawPct, width: Math.min(100, Math.max(0, rawPct)), barClass }
}
const statusBadgeClass = status => ({
    approved: 'bg-emerald-500/15 text-readable-emerald',
    submitted: 'bg-amber-500/15 text-amber-600 dark:text-amber-300',
    rejected: 'bg-red-500/15 text-readable-red',
    archived: 'bg-gray-500/15 text-secondary',
    draft: 'bg-sky-500/15 text-readable-accent',
}[status] || 'bg-gray-500/15 text-secondary')
const title = computed(() => ({ budget: 'Budget', account: 'Kasse / Bankkonto', transfer: 'Geldtransfer', order: 'Beschaffung', delivery: 'Wareneingang', pay: 'Zahlung erfassen', assign: 'Zuordnung', reference: 'Projekt / Kostenstelle', close: 'Jahresabschluss' })[modal.value] || '')
const teamName = id => data.value.teams.find(t => t.id === id)?.name || c('Verein')
const api = path => `/api/v1/clubs/${props.clubId}/${path}`
const failure = e => Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || c('Die Aktion konnte nicht abgeschlossen werden.')

async function showReport(period) {
    const current = generation
    busy.value = true
    error.value = ''
    try {
        const response = await window.axios.get(api('year-periods/report'), { params: { type: 'business', period_id: period.id } })
        if (current === generation && view.value === 'closing') report.value = response.data.data
    } catch (e) {
        if (current === generation) error.value = failure(e)
    } finally {
        if (current === generation) busy.value = false
    }
}

async function load() {
    const current = ++generation
    const clubId = props.clubId
    busy.value = true
    error.value = ''
    try {
        const metadata = await window.axios.get(`/api/v1/clubs/${clubId}/finance-workspace`)
        if (current !== generation) return
        if (!metadata.data.data.available) {
            data.value.available = false
            return
        }
        if (props.accountsOnly) {
            data.value = metadata.data.data
            emit('options', data.value)
            return
        }
        const results = await Promise.all([
            window.axios.get(`/api/v1/clubs/${clubId}/budgets`),
            window.axios.get(`/api/v1/clubs/${clubId}/procurements`),
        ])
        if (current !== generation) return
        data.value = metadata.data.data
        if (!workspaceTabs.value.some(tab => tab.id === view.value)) view.value = 'budgets'
        budgets.value = results[0].data.data.budgets
        orders.value = results[1].data.data.procurement_requests
        emit('options', { ...data.value, budgets: budgets.value })
    } catch (e) {
        if (current === generation) error.value = failure(e)
    } finally {
        if (current === generation) busy.value = false
    }
}

watch(() => props.clubId, () => {
    modal.value = ''
    report.value = null
    periodId.value = ''
    data.value = { teams: [], departments: [], projects: [], cost_centers: [], periods: [], accounts: [] }
    budgets.value = []
    orders.value = []
    load()
}, { immediate: true })

function resetPeriodForm() {
    const year = new Date().getFullYear()
    periodForm.name = `${c('Geschäftsjahr')} ${year}`
    periodForm.starts_on = `${year}-01-01`
    periodForm.ends_on = `${year}-12-31`
    periodError.value = ''
}

function toggleCreatePeriod() {
    if (creatingPeriod.value) {
        creatingPeriod.value = false
        periodError.value = ''
        return
    }
    resetPeriodForm()
    creatingPeriod.value = true
}

async function createPeriod() {
    if (periodBusy.value) return
    const name = String(periodForm.name || '').trim()
    if (!name || !periodForm.starts_on || !periodForm.ends_on) {
        periodError.value = c('Bitte Name, Beginn und Ende angeben.')
        return
    }
    const clubId = props.clubId
    periodBusy.value = true
    periodError.value = ''
    try {
        const response = await window.axios.post(api('year-periods'), {
            type: 'business',
            name,
            starts_on: periodForm.starts_on,
            ends_on: periodForm.ends_on,
        })
        if (clubId !== props.clubId) return
        const created = response.data?.data
        if (created?.id) {
            const nextPeriods = [...(data.value.periods || []).filter(p => p.id !== created.id), created]
                .sort((a, b) => String(b.starts_on || '').localeCompare(String(a.starts_on || '')))
            data.value = { ...data.value, periods: nextPeriods }
            form.club_year_period_id = created.id
            emit('options', { ...data.value, budgets: budgets.value })
        }
        creatingPeriod.value = false
    } catch (e) {
        if (clubId === props.clubId) periodError.value = failure(e)
    } finally {
        periodBusy.value = false
    }
}

function open(mode, row = null, extra = null) {
    Object.keys(form).forEach(key => delete form[key])
    error.value = ''
    creatingPeriod.value = false
    periodError.value = ''
    if (mode === 'budget') Object.assign(form, {
        id: row?.id, name: row?.name || '', scope_type: row?.scope_type || 'club',
        club_year_period_id: row?.club_year_period_id || periodId.value || data.value.periods[0]?.id || '',
        parent_id: row?.parent_id || null, team_id: row?.team_id || null,
        club_department_id: row?.club_department_id || null, club_project_id: row?.club_project_id || null,
        project_name: row?.project_name || '', version: row?.version || 1,
        approval_status: row?.approval_status || 'draft', notes: row?.notes || '',
        responsible_user_id: row?.responsible_user_id || null,
        income: (row?.planned_income_cents || 0) / 100, expense: (row?.planned_expense_cents || 0) / 100,
    })
    if (mode === 'account') Object.assign(form, { id: row?.id, name: row?.name || '', type: row?.type || 'cash', team_id: row?.team_id || (!data.value.can_manage_club && manageableTeams.value.length === 1 ? manageableTeams.value[0].id : null), opening: 0, opened_on: today(), bank_name: row?.bank_name || '', account_holder: row?.account_holder || '', iban: row?.iban || '', bic: row?.bic || '', is_active: row?.is_active !== false })
    if (mode === 'transfer') Object.assign(form, { from_id: '', to_id: '', amount: '', booked_on: today(), reference: '', idempotency_key: crypto.randomUUID() })
    if (mode === 'order') Object.assign(form, {
        title: '', supplier: '', description: '', club_budget_id: null,
        team_id: !data.value.can_manage_club && manageableTeams.value.length === 1 ? manageableTeams.value[0].id : null,
        items: [{ name: '', quantity_requested: 1, price: 0 }],
    })
    if (mode === 'delivery') Object.assign(form, { id: row.id, received_on: today(), reference: '', items: row.items.map(i => ({ id: i.id, name: i.name, quantity_received: 0, remaining: i.quantity_ordered - i.quantity_received })) })
    if (mode === 'pay') Object.assign(form, { id: row.id, receiptId: extra.id, team_id: row.team_id || null, paid_on: today(), account: 'bank', club_money_account_id: null, reference: extra.reference || '' })
    if (mode === 'assign') Object.assign(form, { id: row.id, kind: extra, team_id: row.team_id || null, club_budget_id: row.club_budget_id || null, club_department_id: row.club_department_id || null, club_project_id: row.club_project_id || null, club_cost_center_id: row.club_cost_center_id || null, club_money_account_id: row.club_money_account_id || null, account: row.method === 'cash' ? 'cash' : 'bank' })
    if (mode === 'reference') Object.assign(form, { name: '', code: '', kind: 'cost-center' })
    if (mode === 'close') Object.assign(form, { id: row.id, next_period_id: '', confirmed: false })
    modal.value = mode
}

const deleteBudgetMessage = computed(() => (
    budgetToDelete.value ? c(`Budget "${budgetToDelete.value.name}" wirklich löschen?`) : ''
))

function deleteBudget(b) {
    budgetToDelete.value = b
}

async function confirmDeleteBudget() {
    if (!budgetToDelete.value) return
    const ok = await action('delete', `budgets/${budgetToDelete.value.id}`)
    if (ok) {
        budgetToDelete.value = null
    }
}

const parentBudgetName = parentId => budgets.value.find(b => b.id === parentId)?.name || ''

const parentAvailableExpenseCents = computed(() => {
    if (modal.value !== 'budget' || !form.parent_id) return null
    const parent = budgets.value.find(b => b.id === Number(form.parent_id))
    if (!parent) return null
    const siblings = budgets.value
        .filter(b => b.parent_id === parent.id && b.id !== form.id && !['archived', 'rejected'].includes(b.approval_status))
        .reduce((sum, b) => sum + Number(b.planned_expense_cents || 0), 0)
    return Math.max(0, Number(parent.planned_expense_cents || 0) - siblings)
})

async function action(method, path, payload) {
    if (busy.value) return false
    const clubId = props.clubId
    busy.value = true
    error.value = ''
    try {
        await window.axios[method](api(path), payload)
        if (clubId !== props.clubId) return false
        modal.value = ''
        await load()
        emit('changed')
        return true
    } catch (e) {
        if (clubId === props.clubId) error.value = failure(e)
        return false
    } finally {
        busy.value = false
    }
}

async function save() {
    if (modal.value === 'budget') {
        if (cents(form.income) === null || cents(form.income) < 0 || cents(form.expense) === null || cents(form.expense) < 0) {
            error.value = c('Bitte einen gültigen Betrag eingeben.')
            return
        }
        const payload = { ...form, planned_income_cents: cents(form.income), planned_expense_cents: cents(form.expense) }
        if (form.scope_type !== 'team') payload.team_id = null
        if (form.scope_type !== 'department') payload.club_department_id = null
        if (form.scope_type !== 'project') { payload.club_project_id = null; payload.project_name = null }
        else payload.project_name = data.value.projects.find(p => p.id === form.club_project_id)?.name || form.project_name
        await action(form.id ? 'put' : 'post', form.id ? `budgets/${form.id}` : 'budgets', payload)
    } else if (modal.value === 'account') {
        if (cents(form.opening) === null) { error.value = c('Bitte einen gültigen Betrag eingeben.'); return }
        await action(form.id ? 'put' : 'post', form.id ? `money-accounts/${form.id}` : 'money-accounts', { ...form, opening_cents: cents(form.opening) })
    } else if (modal.value === 'transfer') {
        if (cents(form.amount) === null || cents(form.amount) <= 0) { error.value = c('Bitte einen gültigen Betrag eingeben.'); return }
        await action('post', 'money-transfers', { ...form, amount_cents: cents(form.amount) })
    } else if (modal.value === 'order') {
        if (form.items.some(i => cents(i.price) === null || cents(i.price) < 0)) { error.value = c('Bitte einen gültigen Betrag eingeben.'); return }
        await action('post', 'procurements', { ...form, status: 'submitted', items: form.items.map(i => ({ ...i, unit_price_cents: cents(i.price) })) })
    } else if (modal.value === 'delivery') await action('post', `procurements/${form.id}/receipts`, { ...form, items: form.items.filter(i => Number(i.quantity_received) > 0) })
    else if (modal.value === 'pay') await action('post', `procurements/${form.id}/receipts/${form.receiptId}/payment`, form)
    else if (modal.value === 'assign') await action('put', `finance-scopes/${form.kind}/${form.id}`, form)
    else if (modal.value === 'reference') await action('post', `finance-references/${form.kind}`, form)
    else if (modal.value === 'close') await action('post', `year-periods/${form.id}/finance-close`, form)
}

defineExpose({ refresh: load })
</script>

<template>
    <section v-if="data.available" class="min-w-0 border-y border-border py-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-lg font-semibold text-primary">{{ c(accountsOnly ? 'Kassen & Konten' : 'Budgets & Teamkassen') }}</h2>
            <button type="button" :disabled="busy" :title="c('Aktualisieren')" :aria-label="c('Aktualisieren')" class="p-2 text-secondary disabled:opacity-50" @click="load"><i aria-hidden="true" class="las la-sync text-xl"></i></button>
        </div>
        <div v-if="!accountsOnly" class="mt-3 flex flex-wrap items-center gap-2 border-b border-border">
            <button v-for="tab in workspaceTabs" :key="tab.id" type="button" :class="view === tab.id ? 'border-air-blue text-readable-accent' : 'border-transparent text-secondary'" class="border-b-2 px-3 py-2 text-sm font-semibold" @click="view = tab.id">{{ c(tab.name) }}</button>
        </div>
        <p v-if="error" role="alert" class="mt-3 text-sm text-readable-red">{{ error }}</p>
        <div v-if="view === 'budgets'" class="mt-4 space-y-4">
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Ausgabenplan") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-primary">{{ money(budgetSummary.planned) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Ausgegeben") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-primary">{{ money(budgetSummary.spent) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Reserviert") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-secondary">{{ money(budgetSummary.reserved) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Frei") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums" :class="budgetSummary.remaining < 0 ? 'text-readable-red' : 'text-readable-emerald'">{{ money(budgetSummary.remaining) }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <select v-model="periodId" :aria-label="c('Geschäftsjahr')" class="min-h-10 rounded-lg border-border bg-inputBg px-3 text-sm text-primary"><option value="">{{ c("Alle Geschäftsjahre") }}</option><option v-for="p in data.periods" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                <button v-if="data.can_manage_club" :disabled="busy" type="button" class="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-air-blue px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 disabled:opacity-50" @click="open('budget')"><i aria-hidden="true" class="las la-plus"></i> {{ c("Budget anlegen") }}</button>
            </div>
            <div v-if="filteredBudgets.length" class="space-y-3 md:hidden">
                <article v-for="b in filteredBudgets" :key="`m-b-${b.id}`" class="rounded-xl border border-border bg-card p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="truncate font-semibold text-primary">{{ b.name }}</h3>
                            <p class="text-xs text-secondary">{{ b.team_name || b.department_name || b.project_name || c('Verein') }} · {{ b.year_period?.name }} · V{{ b.version }}<template v-if="b.parent_id && parentBudgetName(b.parent_id)"> · ↳ {{ parentBudgetName(b.parent_id) }}</template></p>
                        </div>
                        <span class="inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="statusBadgeClass(b.approval_status)">{{ c(labels[b.approval_status]) }}</span>
                    </div>
                    <div class="mt-3">
                        <div class="flex items-center justify-between text-xs text-secondary">
                            <span>{{ c("Ausgegeben") }}: <strong class="tabular-nums text-primary">{{ money(b.financial_report.actual_expense_cents) }}</strong> / <span class="tabular-nums">{{ money(b.planned_expense_cents) }}</span></span>
                            <span class="tabular-nums font-semibold">{{ budgetUtilization(b).pct }}%</span>
                        </div>
                        <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-border/60">
                            <div class="h-full rounded-full transition-all" :class="budgetUtilization(b).barClass" :style="{ width: `${budgetUtilization(b).width}%` }"></div>
                        </div>
                    </div>
                    <div class="mt-3 flex items-center justify-between border-t border-border pt-2.5 text-sm">
                        <span class="text-xs text-secondary">{{ c("Frei") }}: <strong class="tabular-nums" :class="b.financial_report.remaining_budget_cents < 0 ? 'text-readable-red' : 'text-readable-emerald'">{{ money(b.financial_report.remaining_budget_cents) }}</strong></span>
                        <div class="flex gap-2">
                            <button v-if="data.can_manage && (!['approved', 'archived'].includes(b.approval_status) || data.can_approve)" :disabled="busy" :title="c('Budget bearbeiten')" :aria-label="c('Budget bearbeiten')" class="rounded-lg border border-border p-1.5 text-primary" @click="open('budget', b)"><i aria-hidden="true" class="las la-pen text-base"></i></button>
                            <button v-if="data.can_manage && (!['approved', 'archived'].includes(b.approval_status) || data.can_approve)" :disabled="busy" :title="c('Budget löschen')" :aria-label="c('Budget löschen')" class="rounded-lg border border-border p-1.5 text-readable-red" @click="deleteBudget(b)"><i aria-hidden="true" class="las la-trash text-base"></i></button>
                            <button v-if="data.can_approve && b.approval_status === 'submitted'" :disabled="busy" :title="c('Genehmigen')" :aria-label="c('Genehmigen')" class="rounded-lg border border-border p-1.5" @click="action('put', `budgets/${b.id}/approval`, { approval_status: 'approved' })"><i aria-hidden="true" class="las la-check text-base text-readable-emerald"></i></button>
                            <button v-if="data.can_approve && b.approval_status === 'submitted'" :disabled="busy" :title="c('Ablehnen')" :aria-label="c('Ablehnen')" class="rounded-lg border border-border p-1.5" @click="action('put', `budgets/${b.id}/approval`, { approval_status: 'rejected' })"><i aria-hidden="true" class="las la-times text-base text-readable-red"></i></button>
                        </div>
                    </div>
                </article>
            </div>
            <div class="hidden overflow-x-auto rounded-xl border border-border bg-card md:block">
                <table class="w-full whitespace-nowrap text-left text-sm tabular-nums">
                    <thead class="border-b border-border bg-inputBg/50 text-xs text-secondary"><tr><th class="sticky left-0 bg-card p-3">{{ c("Budget / Bereich") }}</th><th class="p-3">{{ c("Status") }}</th><th class="p-3 text-right">{{ c("Ausgabenplan") }}</th><th class="p-3 text-right">{{ c("Ausgegeben") }}</th><th class="p-3 text-right">{{ c("Reserviert") }}</th><th class="p-3 text-right">{{ c("Frei") }}</th><th class="p-3 text-right">{{ c("Einnahmen") }}</th><th class="p-3 text-right">{{ c("Offene Forderungen") }}</th><th class="p-3">{{ c("Aktionen") }}</th></tr></thead>
                    <tbody class="divide-y divide-border"><tr v-for="b in filteredBudgets" :key="b.id" class="transition-colors hover:bg-inputBg/40"><td class="sticky left-0 bg-card p-3"><span class="font-semibold text-primary">{{ b.name }}</span><span class="block text-xs text-secondary">{{ b.team_name || b.department_name || b.project_name || c('Verein') }} · {{ b.year_period?.name }} · V{{ b.version }}<template v-if="b.parent_id && parentBudgetName(b.parent_id)"> · ↳ {{ parentBudgetName(b.parent_id) }}</template></span><div class="mt-1.5 h-1.5 w-32 overflow-hidden rounded-full bg-border/60"><div class="h-full rounded-full" :class="budgetUtilization(b).barClass" :style="{ width: `${budgetUtilization(b).width}%` }"></div></div></td><td class="p-3"><span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="statusBadgeClass(b.approval_status)">{{ c(labels[b.approval_status]) }}</span></td><td class="p-3 text-right">{{ money(b.planned_expense_cents) }}</td><td class="p-3 text-right">{{ money(b.financial_report.actual_expense_cents) }}</td><td class="p-3 text-right">{{ money(b.financial_report.reserved_expense_cents) }}</td><td class="p-3 text-right font-semibold" :class="b.financial_report.remaining_budget_cents < 0 ? 'text-readable-red' : 'text-readable-emerald'">{{ money(b.financial_report.remaining_budget_cents) }}</td><td class="p-3 text-right">{{ money(b.financial_report.actual_income_cents) }}</td><td class="p-3 text-right">{{ money(b.financial_report.open_receivables_cents) }}</td><td class="p-3"><div class="flex gap-1.5"><button v-if="data.can_manage && (!['approved', 'archived'].includes(b.approval_status) || data.can_approve)" :disabled="busy" :title="c('Budget bearbeiten')" :aria-label="c('Budget bearbeiten')" class="rounded-lg p-1.5 text-secondary hover:bg-inputBg hover:text-primary" @click="open('budget', b)"><i aria-hidden="true" class="las la-pen text-lg"></i></button><button v-if="data.can_manage && (!['approved', 'archived'].includes(b.approval_status) || data.can_approve)" :disabled="busy" :title="c('Budget löschen')" :aria-label="c('Budget löschen')" class="rounded-lg p-1.5 text-secondary hover:bg-inputBg hover:text-readable-red" @click="deleteBudget(b)"><i aria-hidden="true" class="las la-trash text-lg"></i></button><button v-if="data.can_approve && b.approval_status === 'submitted'" :disabled="busy" :title="c('Genehmigen')" :aria-label="c('Genehmigen')" class="rounded-lg p-1.5 hover:bg-inputBg" @click="action('put', `budgets/${b.id}/approval`, { approval_status: 'approved' })"><i aria-hidden="true" class="las la-check text-lg text-readable-emerald"></i></button><button v-if="data.can_approve && b.approval_status === 'submitted'" :disabled="busy" :title="c('Ablehnen')" :aria-label="c('Ablehnen')" class="rounded-lg p-1.5 hover:bg-inputBg" @click="action('put', `budgets/${b.id}/approval`, { approval_status: 'rejected' })"><i aria-hidden="true" class="las la-times text-lg text-readable-red"></i></button></div></td></tr></tbody>
                </table>
            </div>
            <p v-if="!filteredBudgets.length && !busy" class="mt-3 text-sm text-secondary">{{ c("Keine Budgets vorhanden.") }}</p>
        </div>
        <div v-if="view === 'accounts'" class="mt-4 space-y-4">
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Bestand") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-primary">{{ money(accountSummary.total) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Bar") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-primary">{{ money(accountSummary.cash) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Bank") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-primary">{{ money(accountSummary.bank) }}</p>
                </div>
                <div class="rounded-xl border border-border bg-card p-3.5 shadow-sm">
                    <p class="text-xs font-medium text-secondary">{{ c("Aktiv") }}</p>
                    <p class="mt-1 text-lg font-bold tabular-nums text-readable-emerald">{{ accountSummary.active }} / {{ data.accounts.length }}</p>
                </div>
            </div>
            <div v-if="data.can_manage" class="flex flex-wrap items-center gap-2.5">
                <button :disabled="busy" type="button" class="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-air-blue px-3.5 py-2 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 disabled:opacity-50" @click="open('account')"><i aria-hidden="true" class="las la-plus"></i> {{ c("Kasse / Konto anlegen") }}</button>
                <button :disabled="busy || manageableAccounts.length < 2" type="button" class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-border bg-card px-3.5 py-2 text-sm font-semibold text-primary shadow-sm transition hover:bg-inputBg disabled:opacity-50" @click="open('transfer')"><i aria-hidden="true" class="las la-exchange-alt"></i> {{ c("Transfer") }}</button>
            </div>
            <div class="overflow-x-auto rounded-xl border border-border bg-card">
                <table class="w-full text-left text-sm tabular-nums">
                    <thead class="border-b border-border bg-inputBg/50 text-xs text-secondary"><tr><th class="p-3">{{ c("Kasse / Konto") }}</th><th class="p-3">{{ c("Bereich") }}</th><th class="p-3">{{ c("Art") }}</th><th class="p-3 text-right">{{ c("Bestand") }}</th><th class="p-3">{{ c('Aktionen') }}</th></tr></thead>
                    <tbody class="divide-y divide-border"><tr v-for="a in data.accounts" :key="a.id" class="transition-colors hover:bg-inputBg/40"><td class="p-3 font-semibold text-primary"><div class="flex flex-wrap items-center gap-2"><span>{{ a.name }}</span><span v-if="a.is_active === false" class="inline-flex items-center rounded-full bg-gray-500/15 px-2 py-0.5 text-[11px] font-medium text-secondary">{{ c('Archiviert') }}</span></div><div v-if="a.iban" class="mt-1 flex flex-wrap items-center gap-1.5 font-mono text-xs font-normal text-secondary"><span class="break-all">{{ a.bank_name ? `${a.bank_name} · ` : '' }}{{ revealedIbans[a.id] ? a.iban : maskIban(a.iban) }}</span><button type="button" class="rounded px-1.5 py-0.5 text-[11px] font-sans font-medium text-readable-accent hover:bg-inputBg" :aria-label="revealedIbans[a.id] ? 'IBAN verbergen' : 'IBAN anzeigen'" @click="toggleIban(a.id)"><i aria-hidden="true" :class="revealedIbans[a.id] ? 'las la-eye-slash' : 'las la-eye'"></i></button></div></td><td class="p-3 text-secondary">{{ teamName(a.team_id) }}</td><td class="p-3"><span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium" :class="a.type === 'cash' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-sky-500/15 text-readable-accent'"><i aria-hidden="true" :class="a.type === 'cash' ? 'las la-coins' : 'las la-university'"></i>{{ a.type === 'cash' ? c('Bar') : c('Bank') }}</span></td><td class="p-3 text-right font-semibold" :class="Number(a.balance_cents || 0) < 0 ? 'text-readable-red' : 'text-primary'">{{ money(a.balance_cents) }}</td><td class="p-3"><button v-if="canManageTeam(a.team_id)" type="button" :disabled="busy" :title="c('Bearbeiten')" :aria-label="c('Bearbeiten')" class="rounded-lg p-1.5 text-secondary hover:bg-inputBg hover:text-primary" @click="open('account', a)"><i aria-hidden="true" class="las la-pen text-lg"></i></button></td></tr></tbody>
                </table>
            </div>
            <p v-if="!data.accounts.length && !busy" class="mt-3 text-sm text-secondary">{{ c("Keine Kassen oder Konten angelegt.") }}</p>
            <p v-for="a in (data.unassigned_accounts || []).filter(a => a.balance_cents !== 0)" :key="a.type" class="mt-3 text-sm text-secondary">{{ c('Nicht zugeordnet') }} · {{ c(a.type === 'cash' ? 'Bar' : 'Bank') }}: {{ money(a.balance_cents) }}</p>
        </div>
        <div v-if="view === 'orders'" class="mt-4">
            <button v-if="data.can_manage" :disabled="busy" type="button" class="text-sm font-semibold text-readable-accent" @click="open('order')"><i aria-hidden="true" class="las la-plus"></i> {{ c("Beschaffung beantragen") }}</button>
            <div v-for="o in orders" :key="o.id" class="border-b border-border py-4">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="font-semibold text-primary">{{ o.title }}</h3><p class="text-xs text-secondary">{{ o.team_name || c('Verein') }} · {{ o.budget_name || c('Ohne Budget') }} · {{ o.supplier }} · {{ c(labels[o.status] || o.status) }} · {{ money(o.estimated_total_cents) }}</p></div><div class="flex flex-wrap gap-3 text-sm"><template v-if="data.can_approve && o.can_approve !== false && o.status === 'submitted'"><button :disabled="busy" @click="action('put', `procurements/${o.id}/approval`, { status: 'approved' })">{{ c("Genehmigen") }}</button><button :disabled="busy" @click="action('put', `procurements/${o.id}/approval`, { status: 'rejected' })">{{ c("Ablehnen") }}</button></template><button v-if="o.can_manage && o.status === 'approved'" :disabled="busy" @click="action('post', `procurements/${o.id}/order`, {})">{{ c("Bestellen") }}</button><button v-if="o.can_manage && ['ordered', 'partially_received'].includes(o.status)" :disabled="busy" @click="open('delivery', o)">{{ c("Wareneingang") }}</button></div></div>
                <div v-for="r in o.receipts" :key="r.id" class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm"><span>{{ r.received_on }} · {{ r.reference || `#${r.id}` }} · {{ money(r.total_cents) }}</span><span v-if="r.paid" class="text-readable-emerald">{{ c('Bezahlt') }} · {{ r.paid_on }}</span><button v-else-if="o.can_manage" :disabled="busy" class="text-readable-accent" @click="open('pay', o, r)">{{ c("Zahlung erfassen") }}</button><span v-else class="text-secondary">{{ c("Unbezahlt") }}</span></div>
            </div>
            <p v-if="!orders.length && !busy" class="mt-3 text-sm text-secondary">{{ c("Keine Beschaffungen vorhanden.") }}</p>
        </div>
        <div v-if="view === 'assignments'" class="mt-4 space-y-4">
            <button v-if="data.can_manage" :disabled="busy" type="button" class="text-sm font-semibold text-readable-accent" @click="open('reference')"><i aria-hidden="true" class="las la-plus"></i> {{ c("Projekt / Kostenstelle anlegen") }}</button>
            <div v-for="group in [{ kind: 'invoice', title: 'Rechnungen', rows: invoices }, { kind: 'payment', title: 'Zahlungen', rows: payments }]" :key="group.kind"><h3 class="text-sm font-semibold text-primary">{{ c(group.title) }}</h3><div v-for="row in group.rows" :key="row.id" class="flex items-center justify-between gap-3 border-b border-border py-2 text-sm"><div class="min-w-0"><span class="break-words">{{ row.number || row.receipt_number || `#${row.id}` }} · {{ row.title || row.reference || row.purpose }}</span><span class="block text-xs text-secondary">{{ row.team_id ? teamName(row.team_id) : row.club_budget_id ? budgets.find(b => b.id === row.club_budget_id)?.name : c('Verein / keine eigene Zuordnung') }}</span></div><button v-if="data.can_manage" :disabled="busy" :title="c('Zuordnung bearbeiten')" :aria-label="c('Zuordnung bearbeiten')" class="shrink-0 p-2" @click="open('assign', row, group.kind)"><i aria-hidden="true" class="las la-pen text-lg"></i></button></div></div>
        </div>
        <ClubFundingPrograms v-if="view === 'funding' && data.can_view_club" :key="clubId" :club-id="clubId" :options="data" />
        <div v-if="view === 'closing' && data.can_view_club" class="mt-4 divide-y divide-border">
            <div v-for="p in data.periods" :key="p.id" class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                <div><span class="font-semibold text-primary">{{ p.name }}</span><span class="block text-xs text-secondary">{{ p.starts_on.slice(0, 10) }} · {{ p.ends_on.slice(0, 10) }}</span></div>
                <button :disabled="busy" type="button" class="rounded-lg border border-border px-3 py-2 font-semibold text-primary" @click="showReport(p)">{{ c('Jahresbericht') }}</button>
                <span v-if="p.finance_closed_at" class="text-readable-emerald">{{ c('Abgeschlossen') }} · {{ money(p.finance_closing_snapshot?.total_cents) }}</span>
                <button v-else-if="data.can_close && p.ends_on.slice(0, 10) < today()" :disabled="busy" class="text-readable-accent" @click="open('close', p)">{{ c('Abschließen') }}</button>
            </div>
        </div>
        <Modal :show="!!report" max-width="2xl" @close="report = null">
            <section v-if="report" class="max-h-[calc(100dvh-6rem)] space-y-4 overflow-y-auto rounded-lg bg-card p-5 text-sm text-primary">
                <h3 class="text-lg font-semibold">{{ c('Jahresbericht') }} · {{ report.period.name }}</h3>
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    <div v-for="r in [report, report.comparison].filter(Boolean)" :key="r.period.id" class="rounded-xl border border-border p-3">
                        <h4 class="break-words font-semibold">{{ r.period.name }} <span v-if="r.closed_at" class="text-readable-emerald">· {{ c('Abgeschlossen') }}</span></h4>
                        <p class="mb-3 text-xs text-secondary">{{ r.period.starts_on }} – {{ r.period.ends_on }}</p>
                        <dl class="space-y-2 tabular-nums">
                            <div class="flex flex-wrap justify-between gap-1"><dt>{{ c('Buchungen') }}</dt><dd>{{ r.summary.finance_entries.total_count }}</dd></div>
                            <div v-for="(label, field) in { income_amount: 'Einnahmen', expense_amount: 'Ausgaben', net_amount: 'Jahresergebnis' }" :key="field" class="flex flex-wrap justify-between gap-1">
                                <dt>{{ c(label) }}</dt><dd class="font-semibold">{{ money(Math.round(r.summary.finance_entries[field] * 100)) }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
                <p v-if="report.comparison">{{ c('Veränderung zur Vorperiode') }} · {{ money(report.comparison.net_change_cents) }}</p>
                <p v-if="report.reconciliation?.mismatched_entry_count" role="alert" class="text-readable-red">{{ c('Abweichende Jahreszuordnungen') }} · {{ report.reconciliation.mismatched_entry_count }}</p>
                <button type="button" class="rounded-lg border border-border px-4 py-2 font-semibold" @click="report = null">{{ c('Schließen') }}</button>
            </section>
        </Modal>
        <Modal :show="Boolean(modal)" max-width="2xl" @close="modal = ''">
            <form class="max-h-[calc(100dvh-6rem)] space-y-4 overflow-y-auto rounded-lg bg-card p-5" @submit.prevent="save">
                <h3 class="pr-8 text-lg font-semibold text-primary">{{ c(title) }}</h3>
                <p v-if="error" role="alert" class="text-sm text-readable-red">{{ error }}</p>
                <template v-if="modal === 'close'">
                    <p class="text-sm text-secondary">{{ c('Buchungen dieses Jahres werden gesperrt. Der Saldo wird ohne neue Einnahmen ins Folgejahr übernommen.') }}</p>
                    <label class="block text-sm text-secondary">{{ c('Folgejahr') }}<select v-model="form.next_period_id" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option value="" disabled>{{ c('Auswählen') }}</option><option v-for="p in data.periods.filter(p => p.id !== form.id && !p.finance_closed_at && p.starts_on.slice(0, 10) > data.periods.find(x => x.id === form.id)?.ends_on.slice(0, 10))" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
                    <label class="flex min-h-11 items-center gap-2 text-sm text-primary"><input v-model="form.confirmed" class="h-4 min-h-0 w-4 shrink-0" type="checkbox" required>{{ c('Abschluss bestätigen') }}</label>
                </template>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label v-if="['budget', 'account', 'reference'].includes(modal)" class="text-sm text-secondary">{{ c("Name") }}<input v-model="form.name" required maxlength="160" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                    <template v-if="modal === 'reference'"><label class="text-sm text-secondary">{{ c("Art") }}<select v-model="form.kind" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option value="cost-center">{{ c("Kostenstelle") }}</option><option value="project">{{ c("Projekt") }}</option></select></label><label class="text-sm text-secondary">{{ c("Kennung") }}<input v-model="form.code" required maxlength="40" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label></template>
                    <template v-if="modal === 'budget'">
                        <div class="text-sm text-secondary">
                            <div class="flex items-center justify-between gap-2">
                                <label for="budget-fiscal-year">{{ c("Geschäftsjahr") }}</label>
                                <button v-if="data.can_edit_year_periods" type="button" class="text-xs font-medium text-accent hover:underline" @click="toggleCreatePeriod">{{ c(creatingPeriod ? 'Abbrechen' : '+ Geschäftsjahr anlegen') }}</button>
                            </div>
                            <select id="budget-fiscal-year" v-model="form.club_year_period_id" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option value="" disabled>{{ c("Auswählen") }}</option><option v-for="p in data.periods" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                            <p v-if="!data.periods.length && !creatingPeriod" class="mt-1 text-xs text-secondary">{{ c("Noch kein Geschäftsjahr angelegt.") }}</p>
                        </div>
                        <div v-if="creatingPeriod && data.can_edit_year_periods" class="sm:col-span-2 rounded-xl border border-border bg-secondaryBg/40 p-3 space-y-3">
                            <p class="text-xs font-semibold text-primary">{{ c("Neues Geschäftsjahr anlegen") }}</p>
                            <div v-if="periodError" class="rounded-lg border border-red-400/40 bg-red-500/10 px-3 py-2 text-xs text-red-500">{{ periodError }}</div>
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <label class="text-xs text-secondary">{{ c("Name") }}<input v-model="periodForm.name" type="text" maxlength="160" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary"></label>
                                <label class="text-xs text-secondary">{{ c("Beginn") }}<input v-model="periodForm.starts_on" type="date" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary"></label>
                                <label class="text-xs text-secondary">{{ c("Ende") }}<input v-model="periodForm.ends_on" type="date" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary"></label>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button type="button" class="px-3 py-1.5 text-xs text-secondary" @click="toggleCreatePeriod">{{ c("Abbrechen") }}</button>
                                <button type="button" :disabled="periodBusy" class="rounded-lg bg-accent px-3 py-1.5 text-xs font-semibold text-onAccent disabled:opacity-50" @click="createPeriod">{{ c("Geschäftsjahr speichern") }}</button>
                            </div>
                        </div>
                        <label class="text-sm text-secondary">{{ c("Bereich") }}<select v-model="form.scope_type" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option v-for="s in ['club', 'department', 'team', 'project']" :key="s" :value="s">{{ c(labels[s]) }}</option></select></label>
                        <label class="text-sm text-secondary">{{ c("Übergeordnetes Budget") }}<select v-model="form.parent_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">{{ c("Keines") }}</option><option v-for="b in budgets.filter(b => b.id !== form.id && b.club_year_period_id === Number(form.club_year_period_id))" :key="b.id" :value="b.id">{{ b.name }}</option></select></label>
                        <label class="text-sm text-secondary">{{ c("Geplante Einnahmen (EUR)") }}<input v-model="form.income" type="text" inputmode="decimal" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                        <label class="text-sm text-secondary">{{ c("Ausgabenbudget (EUR)") }}<input v-model="form.expense" type="text" inputmode="decimal" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><span v-if="parentAvailableExpenseCents !== null" class="mt-1 block text-xs text-secondary">{{ c("Noch verteilbar vom übergeordneten Budget") }}: <strong class="tabular-nums text-primary">{{ money(parentAvailableExpenseCents) }}</strong></span></label>
                        <label class="text-sm text-secondary">{{ c("Version") }}<input v-model.number="form.version" type="number" min="1" max="999" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                        <label class="text-sm text-secondary">{{ c("Status") }}<select v-model="form.approval_status" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option v-for="s in data.can_approve ? ['draft', 'submitted', 'approved', 'rejected', 'archived'] : ['draft', 'submitted']" :key="s" :value="s">{{ c(labels[s]) }}</option></select></label>
                        <label class="text-sm text-secondary sm:col-span-2">{{ c("Notizen") }}<textarea v-model="form.notes" maxlength="2000" rows="2" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></textarea></label>
                    </template>
                    <label v-if="modal === 'account'" class="text-sm text-secondary">{{ c("Art") }}<select v-model="form.type" :disabled="!!form.id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option value="cash">{{ c("Barkasse") }}</option><option value="bank">{{ c("Bankkonto") }}</option></select></label>
                    <label v-if="modal === 'account' && !form.id" class="text-sm text-secondary">{{ c("Anfangsbestand (EUR)") }}<input v-model="form.opening" type="text" inputmode="decimal" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                    <label v-if="modal === 'account' && !form.id" class="text-sm text-secondary">{{ c("Stichtag") }}<input v-model="form.opened_on" type="date" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                    <template v-if="modal === 'account' && form.type === 'bank'"><label v-for="field in ['bank_name', 'account_holder', 'iban', 'bic']" :key="field" class="text-sm text-secondary">{{ c({ bank_name: 'Bankname', account_holder: 'Kontoinhaber', iban: 'IBAN', bic: 'BIC' }[field]) }}<input v-model="form[field]" :maxlength="field === 'iban' ? 42 : field === 'bic' ? 11 : 160" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label></template>
                    <label v-if="modal === 'account' && form.id" class="flex items-center gap-2 text-sm text-primary"><input v-model="form.is_active" type="checkbox">{{ c('Aktiv') }}</label>
                    <label v-if="['assign', 'account'].includes(modal) || (modal === 'budget' && form.scope_type === 'team')" class="text-sm text-secondary">{{ c("Team") }}<select v-model="form.team_id" :disabled="(modal === 'account' && !!form.id) || (modal === 'account' && !data.can_manage_club && manageableTeams.length === 1)" :required="modal === 'account' && !data.can_manage_club" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option v-if="data.can_manage_club || modal !== 'account'" :value="null">{{ c("Verein") }}</option><option v-for="t in (modal === 'account' ? manageableTeams : data.teams)" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
                    <label v-if="modal === 'assign' || (modal === 'budget' && form.scope_type === 'department')" class="text-sm text-secondary">{{ c("Abteilung") }}<select v-model="form.club_department_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">{{ c("Keine") }}</option><option v-for="d in data.departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
                    <label v-if="modal === 'assign' || (modal === 'budget' && form.scope_type === 'project')" class="text-sm text-secondary">{{ c("Projekt") }}<select v-model="form.club_project_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">{{ c("Keines") }}</option><option v-for="p in data.projects" :key="p.id" :value="p.id">{{ p.name }}</option></select></label>
                    <label v-if="modal === 'budget' && form.scope_type === 'project' && !form.club_project_id" class="text-sm text-secondary">{{ c("Projektname") }}<input v-model="form.project_name" required maxlength="160" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                    <label v-if="modal === 'order'" class="text-sm text-secondary">{{ c("Team") }}<select v-model="form.team_id" :disabled="!data.can_manage_club && manageableTeams.length === 1" :required="!data.can_manage_club" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option v-if="data.can_manage_club" :value="null">{{ c("Verein") }}</option><option v-for="t in manageableTeams" :key="t.id" :value="t.id">{{ t.name }}</option></select></label>
                    <label v-if="['assign', 'order'].includes(modal)" class="text-sm text-secondary">{{ c("Budget") }}<select v-model="form.club_budget_id" @change="modal === 'order' && form.club_budget_id && (form.team_id = budgets.find(b => b.id === form.club_budget_id)?.team_id || null)" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">{{ c("Keines") }}</option><option v-for="b in budgets.filter(b => (modal !== 'order' || b.approval_status === 'approved') && (modal !== 'order' || (form.team_id ? b.team_id === form.team_id : !b.team_id)))" :key="b.id" :value="b.id">{{ b.name }} · {{ b.team_name || c('Verein') }} · {{ b.year_period?.name }}</option></select></label>
                    <label v-if="modal === 'assign'" class="text-sm text-secondary">{{ c("Kostenstelle") }}<select v-model="form.club_cost_center_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">{{ c("Keine") }}</option><option v-for="c in data.cost_centers" :key="c.id" :value="c.id">{{ c.code }} · {{ c.name }}</option></select></label>
                    <label v-if="modal === 'assign' && form.kind === 'payment'" class="text-sm text-secondary">{{ c("Kasse / Konto") }}<select v-model="form.club_money_account_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">{{ c("Allgemein") }}</option><option v-for="a in activeAccounts.filter(a => a.type === form.account)" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
                    <template v-if="modal === 'transfer'"><label v-for="field in [{ id: 'from_id', name: 'Von' }, { id: 'to_id', name: 'Nach' }]" :key="field.id" class="text-sm text-secondary">{{ c(field.name) }}<select v-model="form[field.id]" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option value="" disabled>{{ c("Auswählen") }}</option><option v-for="a in manageableAccounts" :key="a.id" :value="a.id">{{ a.name }}</option></select></label><label class="text-sm text-secondary">{{ c("Betrag (EUR)") }}<input v-model="form.amount" type="text" inputmode="decimal" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label><label class="text-sm text-secondary">{{ c("Datum") }}<input v-model="form.booked_on" type="date" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label></template>
                    <template v-if="modal === 'order'"><label class="text-sm text-secondary">{{ c("Titel") }}<input v-model="form.title" required maxlength="180" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label><label class="text-sm text-secondary">{{ c("Lieferant") }}<input v-model="form.supplier" maxlength="180" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label><label class="text-sm text-secondary sm:col-span-2">{{ c("Grund") }}<textarea v-model="form.description" maxlength="2000" rows="3" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></textarea></label></template>
                    <label v-if="modal === 'delivery'" class="text-sm text-secondary">{{ c("Lieferdatum") }}<input v-model="form.received_on" type="date" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                    <template v-if="modal === 'pay'"><label class="text-sm text-secondary">{{ c("Zahlungsdatum") }}<input v-model="form.paid_on" type="date" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label><label class="text-sm text-secondary">{{ c("Zahlart") }}<select v-model="form.account" @change="form.club_money_account_id = null" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option value="bank">{{ c("Bank") }}</option><option value="cash">{{ c("Bar") }}</option></select></label><label class="text-sm text-secondary">{{ c("Kasse / Konto") }}<select v-model="form.club_money_account_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">{{ c("Allgemein") }}</option><option v-for="a in activeAccounts.filter(a => a.type === form.account && (a.team_id || null) === (form.team_id || null))" :key="a.id" :value="a.id">{{ a.name }}</option></select></label></template>
                    <label v-if="['transfer', 'pay', 'delivery'].includes(modal)" class="text-sm text-secondary">{{ c("Referenz") }}<input v-model="form.reference" maxlength="120" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label>
                </div>
                    <template v-if="modal === 'order'"><div v-for="(item, index) in form.items" :key="index" class="grid grid-cols-1 items-end gap-2 sm:grid-cols-[1fr_90px_110px_32px]"><label class="text-sm text-secondary">{{ c("Artikel") }}<input v-model="item.name" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label><label class="text-sm text-secondary">{{ c("Anzahl") }}<input v-model.number="item.quantity_requested" type="number" min="1" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label><label class="text-sm text-secondary">{{ c("Stückpreis (EUR)") }}<input v-model="item.price" type="text" inputmode="decimal" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"></label><button type="button" :disabled="form.items.length === 1" :title="c('Artikel entfernen')" :aria-label="c('Artikel entfernen')" @click="form.items.splice(index, 1)"><i aria-hidden="true" class="las la-trash text-lg"></i></button></div><button type="button" class="text-sm text-readable-accent" @click="form.items.push({ name: '', quantity_requested: 1, price: 0 })"><i aria-hidden="true" class="las la-plus"></i> {{ c("Artikel") }}</button></template>
                <template v-if="modal === 'delivery'"><label v-for="i in form.items.filter(i => i.remaining > 0)" :key="i.id" class="flex flex-wrap items-center justify-between gap-3 text-sm text-secondary">{{ i.name }} · {{ c('offen') }} {{ i.remaining }}<input v-model.number="i.quantity_received" type="number" min="0" :max="i.remaining" class="w-28 rounded-lg border-border bg-inputBg text-primary"></label></template>
                <div class="flex justify-end gap-3"><button type="button" :disabled="busy" class="text-sm text-secondary" @click="modal = ''">{{ c("Abbrechen") }}</button><button type="submit" :disabled="busy" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50">{{ c("Speichern") }}</button></div>
            </form>
        </Modal>
        <ConfirmActionModal
            :show="!!budgetToDelete"
            :title="c('Budget löschen')"
            :message="deleteBudgetMessage"
            :confirm-label="c('Löschen')"
            :cancel-label="c('Abbrechen')"
            :processing="busy"
            danger
            @cancel="budgetToDelete = null"
            @confirm="confirmDeleteBudget"
        />
    </section>
</template>
