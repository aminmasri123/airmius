<script setup>
import AppLoadingState from '@/Components/UI/AppLoadingState.vue'
import { confirmDialog } from '@/services/dialogService'
import periodTranslations from '@/i18n/clubYearPeriodsLocalization.json'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({ clubId: { type: [Number, String], required: true } })
const { locale } = useI18n({ useScope: 'global' })
const messages = computed(() => periodTranslations[locale.value] || periodTranslations.de)
const pt = (key) => messages.value[key] || periodTranslations.de[key] || key
const baseUrl = `/api/v1/clubs/${encodeURIComponent(props.clubId)}/year-periods`
const state = ref({ periods: [], can_manage: false, can_view_reports: false })
const loading = ref(true)
const saving = ref(false)
const reportLoading = ref(false)
const report = ref(null)
const error = ref('')
const success = ref('')
const formSectionRef = ref(null)
const emptyForm = (type = 'business') => ({ id: null, type, name: '', starts_on: '', ends_on: '' })
const form = ref(emptyForm())
const types = ['business', 'contribution', 'sport']
const currentYear = new Date().getFullYear()
const presetYears = [currentYear, currentYear + 1]
const canEdit = computed(() => state.value.can_edit === true || (!Object.hasOwn(state.value, 'can_edit') && state.value.can_manage === true))
const canDelete = computed(() => state.value.can_delete === true || (!Object.hasOwn(state.value, 'can_delete') && state.value.can_manage === true))
const periodsFor = (type) => state.value.periods.filter((period) => period.type === type)
const number = (value) => new Intl.NumberFormat(locale.value).format(Number(value || 0))
const money = (value) => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }).format(Number(value || 0))
const formatDate = (isoDate) => {
    if (!isoDate) return ''
    const [year, month, day] = String(isoDate).split('-').map(Number)
    if (!year || !month || !day) return isoDate
    return new Intl.DateTimeFormat(locale.value, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(year, month - 1, day))
}
const statusBadgeClass = (status) => {
    if (status === 'current') return 'bg-success/15 text-readable-emerald'
    if (status === 'upcoming') return 'bg-link/15 text-link'
    return 'bg-inputBg text-secondary'
}
const defaultPeriodName = (type, year) => {
    const label = pt(type)
    const singular = label.endsWith('e') ? label.slice(0, -1) : label
    return `${singular} ${year}`
}
const applyYearPreset = (year) => {
    form.value.starts_on = `${year}-01-01`
    form.value.ends_on = `${year}-12-31`
    if (!form.value.name || /\b20\d{2}\b/.test(form.value.name)) {
        form.value.name = defaultPeriodName(form.value.type, year)
    }
}
const startCreateForType = (type) => {
    form.value = emptyForm(type)
    success.value = ''
    error.value = ''
    formSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
}
const apiError = (cause) => Object.values(cause?.response?.data?.errors || {}).flat()[0]
    || cause?.response?.data?.message || pt('saveError')
const loadPeriods = async () => {
    loading.value = true
    error.value = ''
    try {
        state.value = (await window.axios.get(baseUrl, { headers: { Accept: 'application/json' } })).data.data
    } catch (cause) {
        error.value = apiError(cause)
    } finally {
        loading.value = false
    }
}
const editPeriod = (period) => {
    form.value = { ...period }
    success.value = ''
    error.value = ''
    formSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'nearest' })
}
const savePeriod = async () => {
    saving.value = true
    error.value = ''
    success.value = ''
    try {
        const isUpdate = Boolean(form.value.id)
        const url = `${baseUrl}${form.value.id ? `/${form.value.id}` : ''}`
        await window.axios({ method: isUpdate ? 'put' : 'post', url, data: form.value, headers: { Accept: 'application/json' } })
        form.value = emptyForm(form.value.type)
        success.value = isUpdate ? `${pt('save')} ✓` : `${pt('add')} ✓`
        await loadPeriods()
    } catch (cause) {
        error.value = apiError(cause)
    } finally {
        saving.value = false
    }
}
const deletePeriod = async (period) => {
    if (!await confirmDialog({ title: pt('deleteTitle'), message: pt('deleteMessage'), confirmLabel: pt('delete') })) return
    saving.value = true
    error.value = ''
    success.value = ''
    try {
        await window.axios.delete(`${baseUrl}/${period.id}`, { headers: { Accept: 'application/json' } })
        if (form.value.id === period.id) form.value = emptyForm()
        success.value = `${pt('delete')} ✓`
        await loadPeriods()
    } catch (cause) {
        error.value = apiError(cause)
    } finally {
        saving.value = false
    }
}
const loadReport = async (type, periodId) => {
    reportLoading.value = true
    error.value = ''
    try {
        report.value = (await window.axios.get(`${baseUrl}/report`, {
            params: { type, period_id: periodId },
            headers: { Accept: 'application/json' },
        })).data.data
    } catch (cause) {
        error.value = apiError(cause)
    } finally {
        reportLoading.value = false
    }
}

onMounted(loadPeriods)
</script>

<template>
    <section class="surface-card p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-primary">{{ pt('title') }}</h2>
                <p class="mt-1 text-sm text-secondary">{{ pt('hint') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="error"
                    type="button"
                    class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-inputBg"
                    @click="loadPeriods"
                >
                    {{ pt('retry') }}
                </button>
                <button
                    v-if="canEdit"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-buttonPrimary px-3.5 py-2 text-xs font-semibold text-buttonTextPrimary"
                    @click="startCreateForType('business')"
                >
                    <i class="las la-plus" aria-hidden="true"></i>
                    <span>{{ pt('add') }}</span>
                </button>
            </div>
        </div>

        <AppLoadingState v-if="loading" class="mt-4" :label="pt('loading')" inline />
        <p v-if="error" class="mt-3 rounded-lg border border-danger/30 bg-danger/10 p-3 text-sm text-readable-red" role="alert">{{ error }}</p>
        <p v-if="success" class="mt-3 rounded-lg border border-success/30 bg-success/10 p-3 text-sm text-readable-emerald" role="status">{{ success }}</p>

        <div v-if="!loading" class="mt-5 grid gap-4 lg:grid-cols-3">
            <div v-for="type in types" :key="type" class="flex flex-col rounded-lg border border-border bg-bg/50 p-4">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h3 class="font-semibold text-primary">{{ pt(type) }}</h3>
                        <p class="text-xs text-secondary">{{ periodsFor(type).length }}</p>
                    </div>
                    <button
                        v-if="canEdit"
                        type="button"
                        class="inline-flex items-center gap-1 rounded-md border border-border bg-card px-2.5 py-1 text-xs font-semibold text-primary hover:bg-inputBg"
                        @click="startCreateForType(type)"
                    >
                        <i class="las la-plus" aria-hidden="true"></i>
                        <span>{{ pt('add') }}</span>
                    </button>
                </div>

                <div class="mt-3 flex-1 space-y-2.5">
                    <article
                        v-for="period in periodsFor(type)"
                        :key="period.id"
                        class="rounded-lg border border-border bg-card p-3.5 text-sm transition"
                        :class="form.id === period.id ? 'ring-2 ring-buttonPrimary' : ''"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-semibold text-primary">{{ period.name }}</p>
                            <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="statusBadgeClass(period.status)">
                                {{ pt(period.status) }}
                            </span>
                        </div>
                        <p class="mt-1.5 flex items-center gap-1.5 text-xs text-secondary">
                            <i class="las la-calendar" aria-hidden="true"></i>
                            <span>{{ formatDate(period.starts_on) }} – {{ formatDate(period.ends_on) }}</span>
                        </p>
                        <div v-if="canEdit || canDelete || state.can_view_reports" class="mt-3 flex flex-wrap gap-3 border-t border-border/60 pt-2.5">
                            <button v-if="state.can_view_reports" type="button" class="text-xs font-semibold text-link hover:underline" @click="loadReport(type, period.id)">
                                {{ pt('report') }}
                            </button>
                            <button v-if="canEdit && !period.finance_closed_at" type="button" class="text-xs font-semibold text-link hover:underline" @click="editPeriod(period)">
                                {{ pt('edit') }}
                            </button>
                            <button v-if="canDelete && !period.finance_closed_at" type="button" class="text-xs font-semibold text-readable-red hover:underline" @click="deletePeriod(period)">
                                {{ pt('delete') }}
                            </button>
                        </div>
                    </article>

                    <p v-if="!periodsFor(type).length" class="rounded-lg border border-dashed border-border p-3 text-center text-xs text-secondary">
                        {{ pt('empty') }}
                    </p>
                </div>

                <button
                    v-if="state.can_view_reports"
                    type="button"
                    class="mt-3 text-left text-xs font-semibold text-link hover:underline"
                    @click="loadReport(type, 'unassigned')"
                >
                    {{ pt('unassignedReport') }}
                </button>
            </div>
        </div>
        <AppLoadingState v-if="reportLoading" class="mt-5" :label="pt('reportLoading')" inline />
        <div v-if="report && !reportLoading" class="mt-5 rounded-lg border border-border bg-bg p-4" role="status">
            <div class="flex items-start justify-between gap-3"><div><h3 class="font-semibold text-primary">{{ report.period?.name || pt('unassigned') }}</h3><p class="mt-1 text-xs text-secondary">{{ pt(report.type) }} · {{ report.period ? `${report.period.starts_on} – ${report.period.ends_on}` : pt('unassignedHint') }}</p></div><button type="button" class="text-xs font-semibold text-secondary" @click="report = null">{{ pt('close') }}</button></div>
            <div v-if="report.summary.invoices" class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('invoiceCount') }}</span>{{ number(report.summary.invoices.total_count) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('openAmount') }}</span>{{ money(report.summary.invoices.open_amount) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('paidAmount') }}</span>{{ money(report.summary.invoices.paid_amount) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('overdueCount') }}</span>{{ number(report.summary.invoices.overdue_count) }}</p>
            </div>
            <div v-if="report.summary.bank_transactions" class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('bankCount') }}</span>{{ number(report.summary.bank_transactions.total_count) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('credits') }}</span>{{ money(report.summary.bank_transactions.credit_amount) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('debits') }}</span>{{ money(report.summary.bank_transactions.debit_amount) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('net') }}</span>{{ money(report.summary.bank_transactions.net_amount) }}</p>
            </div>
            <div v-if="report.summary.finance_entries" class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('entryCount') }}</span>{{ number(report.summary.finance_entries.total_count) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('income') }}</span>{{ money(report.summary.finance_entries.income_amount) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('expenses') }}</span>{{ money(report.summary.finance_entries.expense_amount) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('net') }}</span>{{ money(report.summary.finance_entries.net_amount) }}</p>
            </div>
            <div v-if="report.summary.events" class="mt-3 grid gap-2 sm:grid-cols-3">
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('eventCount') }}</span>{{ number(report.summary.events.total_count) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('scheduledCount') }}</span>{{ number(report.summary.events.scheduled_count) }}</p>
                <p class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('cancelledCount') }}</span>{{ number(report.summary.events.cancelled_count) }}</p>
            </div>
            <div v-if="report.summary.tasks || report.summary.meetings" class="mt-3 grid gap-2 sm:grid-cols-2">
                <p v-if="report.summary.tasks" class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('visibleTasks') }}</span>{{ number(report.summary.tasks.total_count) }}</p>
                <p v-if="report.summary.meetings" class="rounded-lg bg-card p-3 text-sm text-primary"><span class="block text-xs text-secondary">{{ pt('visibleMeetings') }}</span>{{ number(report.summary.meetings.total_count) }}</p>
            </div>
            <p v-if="report.selection === 'period'" class="mt-4 rounded-lg border border-warning/30 bg-warning/10 p-3 text-xs text-secondary">{{ pt('unassignedSeparate') }} {{ report.unassigned.invoices ? `${number(report.unassigned.invoices.total_count)} ${pt('invoices')}` : `${number(report.unassigned.events.total_count)} ${pt('events')}` }}<span v-if="report.unassigned.tasks"> · {{ number(report.unassigned.tasks.total_count) }} {{ pt('visibleTasks') }}</span><span v-if="report.unassigned.meetings"> · {{ number(report.unassigned.meetings.total_count) }} {{ pt('visibleMeetings') }}</span><span v-if="report.unassigned.bank_transactions"> · {{ number(report.unassigned.bank_transactions.total_count) }} {{ pt('bankTransactions') }}</span><span v-if="report.unassigned.finance_entries"> · {{ number(report.unassigned.finance_entries.total_count) }} {{ pt('financeEntries') }}</span></p>
        </div>
        <form
            v-if="canEdit"
            ref="formSectionRef"
            class="mt-6 rounded-lg border border-border bg-bg/60 p-4"
            @submit.prevent="savePeriod"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-semibold text-primary">
                    {{ form.id ? pt('edit') : pt('add') }}
                </h3>
                <div v-if="!form.id" class="flex flex-wrap items-center gap-1.5">
                    <button
                        v-for="year in presetYears"
                        :key="year"
                        type="button"
                        class="rounded-md border border-border bg-card px-2.5 py-1 text-xs font-medium text-secondary transition hover:bg-inputBg hover:text-primary"
                        @click="applyYearPreset(year)"
                    >
                        01.01.{{ year }} – 31.12.{{ year }}
                    </button>
                </div>
            </div>

            <div class="mt-3 grid gap-3 md:grid-cols-2 lg:grid-cols-5">
                <label class="flex flex-col gap-1 text-xs font-medium text-secondary">
                    <span>{{ pt('type') }}</span>
                    <select
                        v-model="form.type"
                        class="min-h-10 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    >
                        <option v-for="type in types" :key="type" :value="type">{{ pt(type) }}</option>
                    </select>
                </label>

                <label class="flex flex-col gap-1 text-xs font-medium text-secondary">
                    <span>{{ pt('name') }}</span>
                    <input
                        v-model="form.name"
                        required
                        maxlength="160"
                        class="min-h-10 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        :placeholder="defaultPeriodName(form.type, currentYear)"
                    >
                </label>

                <label class="flex flex-col gap-1 text-xs font-medium text-secondary">
                    <span>{{ pt('startsOn') }}</span>
                    <input
                        v-model="form.starts_on"
                        required
                        type="date"
                        class="min-h-10 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    >
                </label>

                <label class="flex flex-col gap-1 text-xs font-medium text-secondary">
                    <span>{{ pt('endsOn') }}</span>
                    <input
                        v-model="form.ends_on"
                        required
                        type="date"
                        class="min-h-10 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    >
                </label>

                <div class="flex items-end gap-2">
                    <button
                        type="submit"
                        class="min-h-10 flex-1 rounded-lg bg-buttonPrimary px-4 py-2 text-xs font-semibold text-buttonTextPrimary disabled:opacity-60"
                        :disabled="saving"
                    >
                        {{ form.id ? pt('save') : pt('add') }}
                    </button>
                    <button
                        v-if="form.id"
                        type="button"
                        class="min-h-10 rounded-lg border border-border bg-card px-3 py-2 text-xs font-semibold text-secondary hover:bg-inputBg hover:text-primary"
                        @click="form = emptyForm()"
                    >
                        {{ pt('cancel') }}
                    </button>
                </div>
            </div>
        </form>
    </section>
</template>
