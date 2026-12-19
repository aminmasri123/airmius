<script setup>
import { confirmDialog } from '@/services/dialogService'
import { calculatePenaltyRuleAmount } from '@/utils/penaltyCalculation'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    teamId: {
        type: [Number, String],
        required: true,
    },
    teamName: {
        type: String,
        default: '',
    },
    members: {
        type: Array,
        default: () => [],
    },
    enabled: {
        type: Boolean,
        default: true,
    },
    sectionId: {
        type: String,
        default: '',
    },
})

const { t, te, locale, messages } = useI18n({ useScope: 'global' })
const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatDate = (value) => new Intl.DateTimeFormat(localeCode.value, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(value))
const tAuto = (value, params = {}) => {
    const source = String(value ?? '').trim()
    if (!source || locale.value === 'de') return source
    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]
    return te(source) ? t(source, params) : source
}

const penaltiesLoading = ref(false)
const penaltiesError = ref('')
const penalties = ref({
    can_manage: false,
    rules: [],
    fees: [],
    money_accounts: [],
    pagination: {
        current_page: 1,
        last_page: 1,
        per_page: 50,
        total: 0,
    },
    summary: {
        open_amount: 0,
        paid_amount: 0,
        expense_amount: 0,
        cashbox_balance: 0,
        open_count: 0,
    },
})
const showInactiveRules = ref(false)
const activeSubTab = ref('fees')
const showRuleModal = ref(false)
const showFeeModal = ref(false)

const openNewRuleModal = () => {
    resetRuleForm()
    showRuleModal.value = true
}

const closeRuleModal = () => {
    showRuleModal.value = false
    resetRuleForm()
}

const openFeeModal = () => {
    penaltiesError.value = ''
    showFeeModal.value = true
}

const closeFeeModal = () => {
    showFeeModal.value = false
}

const handleModalKeydown = (event) => {
    if (event.key !== 'Escape') return
    if (showRuleModal.value) closeRuleModal()
    if (showFeeModal.value) closeFeeModal()
}
const feeFilters = ref({
    status: '',
    category: '',
    user_id: '',
    search: '',
    page: 1,
})
const bulkFeeMode = ref(false)
const editingRuleId = ref(null)
const ruleForm = ref({
    title: '',
    trigger: 'late',
    calculation_type: 'per_minute',
    amount: '',
    threshold_minutes: '',
    max_amount: '',
    unit_label: '',
    description: '',
    is_active: true,
})
const feeForm = ref({
    category: 'penalty',
    user_id: '',
    user_ids: [],
    penalty_rule_id: '',
    amount: '',
    minutes: '',
    note: '',
    due_date: '',
})
const savingFee = ref(false)
const feePaymentAccount = ref('cash')
const feeMoneyAccountId = ref(null)

const activePenaltyRules = computed(() => penalties.value.rules.filter((rule) => rule.is_active !== false))
const inactivePenaltyRules = computed(() => penalties.value.rules.filter((rule) => rule.is_active === false))
const displayedPenaltyRules = computed(() => showInactiveRules.value ? penalties.value.rules : activePenaltyRules.value)
const canManagePenalties = computed(() => penalties.value.can_manage === true)
const selectedPenaltyRule = computed(() => activePenaltyRules.value.find((rule) => Number(rule.id) === Number(feeForm.value.penalty_rule_id)))
const ruleNeedsMinuteThreshold = computed(() => ruleForm.value.calculation_type === 'threshold_fixed')

const triggerLabels = computed(() => ({
    late: tAuto('Zu spät'),
    absence: tAuto('Fehlt'),
    forgotten_equipment: tAuto('Ausrüstung vergessen'),
    custom: tAuto('Individuell'),
}))

const calculationLabels = computed(() => ({
    fixed: tAuto('Fester Betrag'),
    per_minute: tAuto('Pro Minute'),
    threshold_fixed: tAuto('Ab Minuten-Grenze'),
    item: tAuto('Sachstrafe'),
}))

const feeStatusLabel = (status) => ({
    open: tAuto('Offen'),
    paid: tAuto('Bezahlt'),
    cancelled: tAuto('Storniert'),
}[status] || tAuto(status || 'Unbekannt'))

const formatMoney = (amount, currency = 'EUR') => new Intl.NumberFormat(localeCode.value, {
    style: 'currency',
    currency: currency || 'EUR',
}).format(Number(amount || 0))

const resetRuleForm = () => {
    editingRuleId.value = null
    ruleForm.value = {
        title: '',
        trigger: 'late',
        calculation_type: 'per_minute',
        amount: '',
        threshold_minutes: '',
        max_amount: '',
        unit_label: '',
        description: '',
        is_active: true,
    }
}

const resetFeeForm = () => {
    feeForm.value = {
        category: feeForm.value.category || 'penalty',
        user_id: '',
        user_ids: [],
        penalty_rule_id: '',
        amount: '',
        minutes: '',
        note: '',
        due_date: '',
    }
}

const feeCategoryLabel = (category) => ({
    penalty: tAuto('Strafe'),
    deposit: tAuto('Einzahlung'),
    expense: tAuto('Ausgabe'),
    payment: tAuto('Zahlung'),
}[category] || category)

const isItemFee = (fee) => fee?.rule?.calculation_type === 'item' || (fee?.category === 'penalty' && Number(fee?.amount || 0) === 0)

const penaltyRuleLabel = (rule) => {
    if (!rule) return tAuto('Manueller Betrag')
    if (rule.calculation_type === 'item') return `${rule.title} (${rule.unit_label || tAuto('Sachstrafe')})`
    if (rule.calculation_type === 'per_minute') return `${rule.title} (${formatMoney(rule.amount, rule.currency)} / Min.)`
    if (rule.calculation_type === 'threshold_fixed') return `${rule.title} (ab ${rule.threshold_minutes || 0} Min.)`
    return `${rule.title} (${formatMoney(rule.amount, rule.currency)})`
}

const loadPenalties = async (page = feeFilters.value.page) => {
    if (!props.enabled || !props.teamId) return
    penaltiesLoading.value = true
    penaltiesError.value = ''
    feeFilters.value.page = Number.isInteger(page) ? page : feeFilters.value.page

    try {
        const params = {
            page: feeFilters.value.page,
        }
        if (feeFilters.value.status) params.status = feeFilters.value.status
        if (feeFilters.value.category) params.category = feeFilters.value.category
        if (feeFilters.value.user_id) params.user_id = feeFilters.value.user_id
        if (feeFilters.value.search.trim()) params.search = feeFilters.value.search.trim()

        const response = await window.axios.get(route('auth.teams.penalties.index', props.teamId), { params })
        penalties.value = response.data.data
    } catch (error) {
        penaltiesError.value = error.response?.data?.message || tAuto('Strafkatalog konnte nicht geladen werden.')
    } finally {
        penaltiesLoading.value = false
    }
}

const optimisticRuleFromPayload = (payload, id) => ({
    id,
    team_id: props.teamId,
    title: payload.title,
    trigger: payload.trigger,
    calculation_type: payload.calculation_type,
    amount: payload.amount,
    currency: 'EUR',
    threshold_minutes: payload.threshold_minutes,
    max_amount: payload.max_amount,
    unit_label: payload.unit_label,
    description: payload.description,
    is_active: payload.is_active,
    sort_order: 0,
    is_saving: true,
})

const submitRule = async () => {
    penaltiesError.value = ''
    const payload = {
        title: ruleForm.value.title,
        trigger: ruleForm.value.trigger,
        calculation_type: ruleForm.value.calculation_type,
        amount: ruleForm.value.amount === '' ? null : Number(ruleForm.value.amount),
        threshold_minutes: ruleNeedsMinuteThreshold.value && ruleForm.value.threshold_minutes !== '' ? Number(ruleForm.value.threshold_minutes) : null,
        max_amount: ruleForm.value.max_amount === '' ? null : Number(ruleForm.value.max_amount),
        unit_label: ruleForm.value.unit_label || null,
        description: ruleForm.value.description || null,
        is_active: ruleForm.value.is_active,
    }
    const previousRules = [...penalties.value.rules]
    const targetRuleId = editingRuleId.value
    const optimisticId = targetRuleId || `temp-${Date.now()}`
    const optimisticRule = optimisticRuleFromPayload(payload, optimisticId)

    penalties.value.rules = targetRuleId
        ? penalties.value.rules.map((rule) => Number(rule.id) === Number(targetRuleId) ? { ...rule, ...optimisticRule, id: targetRuleId } : rule)
        : [optimisticRule, ...penalties.value.rules]

    showRuleModal.value = false
    resetRuleForm()

    try {
        let response
        if (targetRuleId) {
            response = await window.axios.put(route('auth.teams.penalty-rules.update', [props.teamId, targetRuleId]), payload)
        } else {
            response = await window.axios.post(route('auth.teams.penalty-rules.store', props.teamId), payload)
        }

        const savedRule = response.data?.data
        if (savedRule) {
            penalties.value.rules = penalties.value.rules.map((rule) => String(rule.id) === String(optimisticId) ? savedRule : rule)
        } else {
            await loadPenalties()
        }
    } catch (error) {
        penalties.value.rules = previousRules
        penaltiesError.value = error.response?.data?.message || tAuto('Regel konnte nicht gespeichert werden.')
    }
}

const editRule = (rule) => {
    editingRuleId.value = rule.id
    ruleForm.value = {
        title: rule.title || '',
        trigger: rule.trigger || 'custom',
        calculation_type: rule.calculation_type || 'fixed',
        amount: rule.amount ?? '',
        threshold_minutes: rule.threshold_minutes ?? '',
        max_amount: rule.max_amount ?? '',
        unit_label: rule.unit_label || '',
        description: rule.description || '',
        is_active: rule.is_active !== false,
    }
    showRuleModal.value = true
}

const deactivateRule = async (rule) => {
    if (!(await confirmDialog(t('teams_profile.messages.deactivate_rule', { title: rule.title })))) return

    try {
        await window.axios.delete(route('auth.teams.penalty-rules.destroy', [props.teamId, rule.id]))
        await loadPenalties()
    } catch (error) {
        penaltiesError.value = error.response?.data?.message || tAuto('Regel konnte nicht deaktiviert werden.')
    }
}

const reactivateRule = async (rule) => {
    try {
        await window.axios.put(route('auth.teams.penalty-rules.update', [props.teamId, rule.id]), { is_active: true })
        await loadPenalties()
    } catch (error) {
        penaltiesError.value = error.response?.data?.message || tAuto('Regel konnte nicht reaktiviert werden.')
    }
}

const submitFee = async () => {
    if (savingFee.value) return
    savingFee.value = true
    penaltiesError.value = ''
    const isExpense = feeForm.value.category === 'expense'
    const payload = {
        category: feeForm.value.category || 'penalty',
        penalty_rule_id: feeForm.value.category === 'penalty' && feeForm.value.penalty_rule_id ? Number(feeForm.value.penalty_rule_id) : null,
        amount: feeForm.value.amount === '' ? null : Number(feeForm.value.amount),
        minutes: feeForm.value.category === 'penalty' && feeForm.value.minutes !== '' ? Number(feeForm.value.minutes) : null,
        note: feeForm.value.note || null,
        due_date: !isExpense && feeForm.value.due_date ? feeForm.value.due_date : null,
        account: feePaymentAccount.value,
        club_money_account_id: feeMoneyAccountId.value,
    }
    if (!isExpense) {
        if (bulkFeeMode.value && feeForm.value.user_ids.length) {
            payload.user_ids = feeForm.value.user_ids.map((id) => Number(id))
        } else if (feeForm.value.user_id) {
            payload.user_id = Number(feeForm.value.user_id)
        }
    }

    try {
        await window.axios.post(route('auth.teams.penalty-fees.store', props.teamId), payload)
        resetFeeForm()
        showFeeModal.value = false
        activeSubTab.value = 'fees'
        await loadPenalties(1)
    } catch (error) {
        penaltiesError.value = error.response?.data?.message || tAuto('Buchung konnte nicht gespeichert werden.')
    } finally {
        savingFee.value = false
    }
}

const markFeePaid = async (fee) => {
    try {
        await window.axios.post(route('auth.teams.penalty-fees.paid', [props.teamId, fee.id]), {
            account: feePaymentAccount.value,
            club_money_account_id: feeMoneyAccountId.value,
        })
        await loadPenalties()
    } catch (error) {
        penaltiesError.value = error.response?.data?.message || tAuto('Buchung konnte nicht bezahlt markiert werden.')
    }
}

const refundFee = async (fee) => {
    if (!(await confirmDialog({ message: tAuto('Zahlung tatsächlich zurückerstattet?'), title: tAuto('Erstattung') }))) return
    try {
        await window.axios.post(route('auth.teams.penalty-fees.refund', [props.teamId, fee.id]), {
            refunded_on: new Date().toISOString().slice(0, 10),
        })
        await loadPenalties()
    } catch (error) {
        penaltiesError.value = error.response?.data?.message || tAuto('Erstattung konnte nicht erfasst werden.')
    }
}

const cancelFee = async (fee) => {
    if (!(await confirmDialog(t('teams_profile.messages.cancel_fee')))) return
    const reason = window.prompt(tAuto('Optionaler Stornogrund:'), '') ?? ''

    try {
        await window.axios.post(route('auth.teams.penalty-fees.cancel', [props.teamId, fee.id]), {
            cancel_reason: reason.trim() || null,
        })
        await loadPenalties()
    } catch (error) {
        penaltiesError.value = error.response?.data?.message || tAuto('Buchung konnte nicht storniert werden.')
    }
}

watch(() => ruleForm.value.calculation_type, (type) => {
    if (type !== 'threshold_fixed') {
        ruleForm.value.threshold_minutes = ''
    }
})

watch(
    () => [feeForm.value.category, feeForm.value.penalty_rule_id, feeForm.value.minutes],
    ([category]) => {
        if (category !== 'penalty') return
        feeForm.value.amount = calculatePenaltyRuleAmount(selectedPenaltyRule.value, feeForm.value.minutes)
    },
)

watch(() => [props.teamId, props.enabled], ([teamId, enabled], [prevTeamId, prevEnabled] = []) => {
    if (enabled && teamId && (teamId !== prevTeamId || !prevEnabled)) {
        loadPenalties(1)
    }
})

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', handleModalKeydown)
    }
    if (props.enabled && props.teamId) {
        loadPenalties(1)
    }
})

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleModalKeydown)
    }
})
</script>

<template>
    <section
        :id="sectionId || undefined"
        class="min-w-0 scroll-mt-24 overflow-hidden rounded-xl border border-border bg-card p-4 sm:p-5"
    >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <p class="text-[11px] font-semibold uppercase tracking-wider text-secondary">{{ tAuto('Teamkasse') }}</p>
                <h2 class="mt-0.5 text-lg font-bold text-primary sm:text-xl">{{ tAuto('Strafkatalog & Kasse') }}</h2>
                <p class="mt-0.5 text-xs text-secondary sm:text-sm">
                    {{ tAuto('Individuelle Regeln für') }} {{ teamName }} {{ tAuto('und offene Strafbuchungen.') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="canManagePenalties"
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-buttonPrimary px-3.5 py-2 text-xs font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover sm:text-sm"
                    @click="openFeeModal"
                >
                    <i class="las la-plus text-base" aria-hidden="true"></i>
                    {{ tAuto('Buchung erfassen') }}
                </button>
                <button
                    v-if="canManagePenalties"
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-inputBg px-3.5 py-2 text-xs font-semibold text-primary hover:bg-muted sm:text-sm"
                    @click="openNewRuleModal"
                >
                    <i class="las la-gavel text-base" aria-hidden="true"></i>
                    {{ tAuto('Neue Regel') }}
                </button>
                <button
                    type="button"
                    class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border px-3 py-2 text-xs font-semibold text-secondary hover:bg-inputBg hover:text-primary disabled:opacity-60 sm:text-sm"
                    :disabled="penaltiesLoading"
                    :title="tAuto('Aktualisieren')"
                    @click="loadPenalties()"
                >
                    <i class="las la-sync" :class="{ 'animate-spin': penaltiesLoading }" aria-hidden="true"></i>
                    <span class="hidden sm:inline">{{ tAuto('Aktualisieren') }}</span>
                </button>
            </div>
        </div>

        <div v-if="penaltiesError" role="alert" class="mt-4 rounded-lg border border-error/40 bg-error/10 px-4 py-3 text-sm font-semibold text-readable-red">
            {{ penaltiesError }}
        </div>

        <div class="mt-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
            <div class="rounded-lg border border-border bg-inputBg p-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Kassenstand') }}</p>
                <p class="mt-1 text-xl font-bold text-primary sm:text-2xl">{{ formatMoney(penalties.summary?.cashbox_balance) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-inputBg p-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Offen') }}</p>
                <p class="mt-1 text-xl font-bold text-readable-amber sm:text-2xl">{{ formatMoney(penalties.summary?.open_amount) }}</p>
                <p class="mt-0.5 text-[11px] text-secondary">{{ penalties.summary?.open_count || 0 }} {{ tAuto('offene Fälle') }}</p>
            </div>
            <div class="rounded-lg border border-border bg-inputBg p-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Bezahlt') }}</p>
                <p class="mt-1 text-xl font-bold text-readable-emerald sm:text-2xl">{{ formatMoney(penalties.summary?.paid_amount) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-inputBg p-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Ausgaben') }}</p>
                <p class="mt-1 text-xl font-bold text-readable-red sm:text-2xl">{{ formatMoney(penalties.summary?.expense_amount) }}</p>
            </div>
        </div>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-b border-border pb-2.5">
            <div class="inline-flex rounded-lg border border-border bg-inputBg p-1" role="tablist" :aria-label="tAuto('Teamkasse Bereiche')">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeSubTab === 'fees'"
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition sm:text-sm"
                    :class="activeSubTab === 'fees'
                        ? 'bg-buttonPrimary text-buttonTextPrimary shadow-sm'
                        : 'text-secondary hover:text-primary'"
                    @click="activeSubTab = 'fees'"
                >
                    <i class="las la-receipt" aria-hidden="true"></i>
                    {{ tAuto('Buchungen') }}
                    <span
                        class="rounded-full px-1.5 py-0.5 text-[11px]"
                        :class="activeSubTab === 'fees' ? 'bg-white/20 text-buttonTextPrimary' : 'bg-card text-secondary'"
                    >
                        {{ penalties.pagination?.total ?? penalties.fees.length }}
                    </span>
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="activeSubTab === 'rules'"
                    class="inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-xs font-semibold transition sm:text-sm"
                    :class="activeSubTab === 'rules'
                        ? 'bg-buttonPrimary text-buttonTextPrimary shadow-sm'
                        : 'text-secondary hover:text-primary'"
                    @click="activeSubTab = 'rules'"
                >
                    <i class="las la-list-ul" aria-hidden="true"></i>
                    {{ tAuto('Strafenkatalog') }}
                    <span
                        class="rounded-full px-1.5 py-0.5 text-[11px]"
                        :class="activeSubTab === 'rules' ? 'bg-white/20 text-buttonTextPrimary' : 'bg-card text-secondary'"
                    >
                        {{ activePenaltyRules.length }}
                    </span>
                </button>
            </div>

            <label
                v-if="activeSubTab === 'rules' && canManagePenalties && inactivePenaltyRules.length"
                class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-secondary"
            >
                <input v-model="showInactiveRules" type="checkbox" class="rounded border-border">
                {{ tAuto('Inaktive anzeigen') }} ({{ inactivePenaltyRules.length }})
            </label>

            <div
                v-if="activeSubTab === 'fees' && canManagePenalties"
                class="flex flex-wrap items-center gap-2.5 text-xs text-secondary"
            >
                <label class="inline-flex items-center gap-1.5">
                    <span>{{ tAuto('Zahlart') }}</span>
                    <select v-model="feePaymentAccount" class="rounded-lg border border-border bg-inputBg px-2 py-1 text-xs text-primary" @change="feeMoneyAccountId = null">
                        <option value="cash">{{ tAuto('Bar') }}</option>
                        <option value="bank">{{ tAuto('Bank') }}</option>
                    </select>
                </label>
                <label v-if="penalties.money_accounts?.length" class="inline-flex items-center gap-1.5">
                    <span>{{ tAuto('Teamkonto') }}</span>
                    <select v-model="feeMoneyAccountId" class="max-w-full rounded-lg border border-border bg-inputBg px-2 py-1 text-xs text-primary">
                        <option :value="null">{{ tAuto('Standard') }}</option>
                        <option v-for="account in penalties.money_accounts.filter(a => a.type === feePaymentAccount)" :key="account.id" :value="account.id">{{ account.name }}</option>
                    </select>
                </label>
            </div>
        </div>

        <!-- BUCHUNGEN SUB-TAB -->
        <div v-if="activeSubTab === 'fees'" role="tabpanel" class="mt-4 space-y-3">
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <select v-model="feeFilters.status" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-xs text-primary" @change="loadPenalties(1)">
                    <option value="">{{ tAuto('Alle Status') }}</option>
                    <option value="open">{{ tAuto('Offen') }}</option>
                    <option value="paid">{{ tAuto('Bezahlt') }}</option>
                    <option value="cancelled">{{ tAuto('Storniert') }}</option>
                </select>
                <select v-model="feeFilters.category" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-xs text-primary" @change="loadPenalties(1)">
                    <option value="">{{ tAuto('Alle Arten') }}</option>
                    <option value="penalty">{{ tAuto('Strafe') }}</option>
                    <option value="deposit">{{ tAuto('Einzahlung') }}</option>
                    <option value="expense">{{ tAuto('Ausgabe') }}</option>
                </select>
                <select v-if="canManagePenalties" v-model="feeFilters.user_id" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-xs text-primary" @change="loadPenalties(1)">
                    <option value="">{{ tAuto('Alle Mitglieder') }}</option>
                    <option v-for="member in members" :key="member.id" :value="member.id">{{ member.name }}</option>
                </select>
                <input v-model="feeFilters.search" type="search" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-xs text-primary" :placeholder="tAuto('Suchen…')" @keydown.enter.prevent="loadPenalties(1)" @change="loadPenalties(1)">
            </div>

            <div class="overflow-hidden rounded-lg border border-border">
                <div v-for="fee in penalties.fees" :key="fee.id" class="border-b border-border bg-card p-3 transition hover:bg-inputBg/60 last:border-b-0">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <p class="font-semibold text-primary">
                                    {{ fee.category === 'expense' ? tAuto('Teamkasse') : (fee.member?.name || tAuto('Mitglied')) }}
                                </p>
                                <span class="rounded bg-inputBg px-1.5 py-0.5 text-[11px] font-semibold text-secondary">{{ feeCategoryLabel(fee.category) }}</span>
                                <span
                                    class="rounded px-1.5 py-0.5 text-[11px] font-semibold"
                                    :class="fee.status === 'paid'
                                        ? 'bg-success/15 text-readable-emerald'
                                        : fee.status === 'cancelled'
                                            ? 'bg-error/15 text-readable-red'
                                            : 'bg-warning/15 text-readable-amber'"
                                >
                                    {{ feeStatusLabel(fee.status) }}
                                </span>
                            </div>
                            <p class="mt-1 text-sm text-secondary">
                                {{ fee.rule?.title || fee.note || tAuto('Strafe') }}
                                <span v-if="!isItemFee(fee)" class="font-semibold text-primary"> · {{ fee.category === 'expense' ? '-' : '' }}{{ formatMoney(fee.amount, fee.currency) }}</span>
                                <span v-else class="ms-1 rounded bg-inputBg px-1.5 py-0.5 text-xs font-semibold text-primary">{{ fee.rule?.unit_label || tAuto('Sachstrafe') }}</span>
                            </p>
                            <p v-if="fee.due_date || fee.paid_at || fee.cancel_reason" class="mt-0.5 text-xs text-secondary">
                                <span v-if="fee.due_date">{{ tAuto('fällig') }} {{ formatDate(fee.due_date) }}</span>
                                <span v-if="fee.paid_at">{{ fee.due_date ? ' · ' : '' }}{{ tAuto('bezahlt') }} {{ formatDate(fee.paid_at) }}</span>
                                <span v-if="fee.cancel_reason">{{ (fee.due_date || fee.paid_at) ? ' · ' : '' }}{{ tAuto('Grund:') }} {{ fee.cancel_reason }}</span>
                            </p>
                        </div>
                        <div v-if="canManagePenalties && fee.status === 'open'" class="flex shrink-0 gap-2">
                            <button type="button" class="rounded-lg bg-buttonPrimary px-3 py-1.5 text-xs font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover" @click="markFeePaid(fee)">
                                {{ tAuto('Bezahlt') }}
                            </button>
                            <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-secondary hover:text-readable-red" @click="cancelFee(fee)">
                                {{ tAuto('Storno') }}
                            </button>
                        </div>
                        <button v-if="canManagePenalties && fee.status === 'paid' && fee.club_finance_entry_id" type="button" class="shrink-0 text-xs font-semibold text-secondary hover:text-primary" @click="refundFee(fee)">
                            {{ tAuto('Erstattung erfassen') }}
                        </button>
                    </div>
                </div>
                <div v-if="!penalties.fees.length" class="flex flex-col items-center justify-center gap-2 bg-inputBg/40 px-4 py-8 text-center">
                    <i class="las la-receipt text-2xl text-secondary" aria-hidden="true"></i>
                    <p class="text-sm font-medium text-secondary">{{ tAuto('Noch keine Buchungen.') }}</p>
                    <button
                        v-if="canManagePenalties"
                        type="button"
                        class="mt-1 inline-flex items-center gap-1.5 rounded-lg bg-buttonPrimary px-3.5 py-1.5 text-xs font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                        @click="openFeeModal"
                    >
                        <i class="las la-plus" aria-hidden="true"></i>
                        {{ tAuto('Erste Buchung erfassen') }}
                    </button>
                </div>
            </div>

            <div v-if="penalties.pagination?.last_page > 1" class="flex items-center justify-between gap-2 text-xs text-secondary">
                <button type="button" class="rounded-lg border border-border bg-card px-3 py-1.5 font-semibold text-primary disabled:opacity-40" :disabled="penalties.pagination.current_page <= 1" @click="loadPenalties(penalties.pagination.current_page - 1)">
                    {{ tAuto('Zurück') }}
                </button>
                <span>{{ tAuto('Seite') }} {{ penalties.pagination.current_page }} / {{ penalties.pagination.last_page }}</span>
                <button type="button" class="rounded-lg border border-border bg-card px-3 py-1.5 font-semibold text-primary disabled:opacity-40" :disabled="penalties.pagination.current_page >= penalties.pagination.last_page" @click="loadPenalties(penalties.pagination.current_page + 1)">
                    {{ tAuto('Weiter') }}
                </button>
            </div>
        </div>

        <!-- STRAFENKATALOG SUB-TAB -->
        <div v-if="activeSubTab === 'rules'" role="tabpanel" class="mt-4">
            <div class="divide-y divide-border overflow-hidden rounded-lg border border-border">
                <div v-for="rule in displayedPenaltyRules" :key="rule.id" class="bg-card p-3 transition hover:bg-inputBg/60" :class="{ 'opacity-65': rule.is_active === false }">
                    <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-semibold text-primary">
                                {{ rule.title }}
                                <span v-if="rule.is_active === false" class="ms-1 rounded bg-inputBg px-1.5 py-0.5 text-[11px] font-semibold text-secondary">{{ tAuto('Inaktiv') }}</span>
                            </p>
                            <p class="mt-0.5 text-xs text-secondary">
                                {{ triggerLabels[rule.trigger] || rule.trigger }} · {{ calculationLabels[rule.calculation_type] || rule.calculation_type }}
                                <span v-if="rule.calculation_type !== 'item'" class="font-semibold text-primary"> · {{ formatMoney(rule.amount, rule.currency) }}</span>
                                <span v-if="rule.threshold_minutes"> · {{ tAuto('ab') }} {{ rule.threshold_minutes }} {{ tAuto('Min.') }}</span>
                                <span v-if="rule.max_amount"> · {{ tAuto('max.') }} {{ formatMoney(rule.max_amount, rule.currency) }}</span>
                                <span v-if="rule.unit_label"> · {{ rule.unit_label }}</span>
                                <span v-if="rule.is_saving"> · {{ tAuto('wird gespeichert…') }}</span>
                            </p>
                            <p v-if="rule.description" class="mt-1 text-xs text-secondary">{{ rule.description }}</p>
                        </div>
                        <div v-if="canManagePenalties" class="flex shrink-0 gap-2">
                            <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg" @click="editRule(rule)">
                                {{ tAuto('Bearbeiten') }}
                            </button>
                            <button v-if="rule.is_active !== false" type="button" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-secondary hover:text-readable-red" @click="deactivateRule(rule)">
                                {{ tAuto('Deaktivieren') }}
                            </button>
                            <button v-else type="button" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg" @click="reactivateRule(rule)">
                                {{ tAuto('Reaktivieren') }}
                            </button>
                        </div>
                    </div>
                </div>
                <div v-if="!displayedPenaltyRules.length" class="flex flex-col items-center justify-center gap-2 bg-inputBg/40 px-4 py-8 text-center">
                    <i class="las la-gavel text-2xl text-secondary" aria-hidden="true"></i>
                    <p class="text-sm font-medium text-secondary">{{ tAuto('Noch keine aktiven Regeln.') }}</p>
                    <button
                        v-if="canManagePenalties"
                        type="button"
                        class="mt-1 inline-flex items-center gap-1.5 rounded-lg bg-buttonPrimary px-3.5 py-1.5 text-xs font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                        @click="openNewRuleModal"
                    >
                        <i class="las la-plus" aria-hidden="true"></i>
                        {{ tAuto('Erste Regel anlegen') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL: NEUE REGEL / REGEL BEARBEITEN -->
        <div
            v-if="showRuleModal && canManagePenalties"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            :aria-label="editingRuleId ? tAuto('Regel bearbeiten') : tAuto('Neue Regel')"
            @click.self="closeRuleModal"
        >
            <form class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-xl border border-border bg-card p-5 shadow-xl" @submit.prevent="submitRule">
                <div class="flex items-center justify-between gap-3 border-b border-border pb-3">
                    <h3 class="text-base font-bold text-primary">{{ editingRuleId ? tAuto('Regel bearbeiten') : tAuto('Neue Regel') }}</h3>
                    <button type="button" class="rounded-lg p-1.5 text-secondary hover:bg-inputBg hover:text-primary" :aria-label="tAuto('Schließen')" @click="closeRuleModal">
                        <i class="las la-times text-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="mt-4 grid gap-3">
                    <label class="text-sm font-semibold text-primary">
                        {{ tAuto('Titel') }}
                        <input v-model="ruleForm.title" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tAuto('Zu spät zum Training')">
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="text-sm font-semibold text-primary">
                            {{ tAuto('Auslöser') }}
                            <select v-model="ruleForm.trigger" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <option value="late">{{ tAuto('Zu spät') }}</option>
                                <option value="absence">{{ tAuto('Fehlt') }}</option>
                                <option value="forgotten_equipment">{{ tAuto('Ausrüstung vergessen') }}</option>
                                <option value="custom">{{ tAuto('Individuell') }}</option>
                            </select>
                        </label>
                        <label class="text-sm font-semibold text-primary">
                            {{ tAuto('Berechnung') }}
                            <select v-model="ruleForm.calculation_type" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <option value="fixed">{{ tAuto('Fester Betrag') }}</option>
                                <option value="per_minute">{{ tAuto('Pro Minute') }}</option>
                                <option value="threshold_fixed">{{ tAuto('Ab Minuten-Grenze') }}</option>
                                <option value="item">{{ tAuto('Sachstrafe') }}</option>
                            </select>
                        </label>
                    </div>
                    <div class="grid gap-3" :class="ruleNeedsMinuteThreshold ? 'sm:grid-cols-3' : 'sm:grid-cols-2'">
                        <label class="text-sm font-semibold text-primary">
                            {{ tAuto('Betrag') }}
                            <input v-model="ruleForm.amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="1.00">
                        </label>
                        <label v-if="ruleNeedsMinuteThreshold" class="text-sm font-semibold text-primary">
                            {{ tAuto('Grenze Min.') }}
                            <input v-model="ruleForm.threshold_minutes" type="number" min="0" step="1" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="10">
                        </label>
                        <label class="text-sm font-semibold text-primary">
                            {{ tAuto('Max.') }}
                            <input v-model="ruleForm.max_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="optional">
                        </label>
                    </div>
                    <label class="text-sm font-semibold text-primary">
                        {{ tAuto('Sachstrafe / Einheit') }}
                        <input v-model="ruleForm.unit_label" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="Kiste, Kuchen, Teamdienst">
                    </label>
                    <label class="text-sm font-semibold text-primary">
                        {{ tAuto('Beschreibung') }}
                        <textarea v-model="ruleForm.description" rows="2" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="Optionaler Hinweis für das Team"></textarea>
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 text-sm font-semibold text-primary">
                        <input v-model="ruleForm.is_active" type="checkbox" class="peer sr-only">
                        <span class="flex h-5 w-5 items-center justify-center rounded-md border border-border bg-inputBg text-xs font-black text-transparent transition peer-checked:border-buttonPrimary peer-checked:bg-buttonPrimary peer-checked:text-buttonTextPrimary">
                            ✓
                        </span>
                        {{ tAuto('Aktiv') }}
                    </label>
                </div>

                <div class="mt-5 flex flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg" @click="closeRuleModal">
                        {{ tAuto('Abbrechen') }}
                    </button>
                    <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover">
                        {{ editingRuleId ? tAuto('Regel speichern') : tAuto('Regel anlegen') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- MODAL: BUCHUNG ERFASSEN -->
        <div
            v-if="showFeeModal && canManagePenalties"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            :aria-label="tAuto('Buchung erfassen')"
            @click.self="closeFeeModal"
        >
            <form class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-xl border border-border bg-card p-5 shadow-xl" @submit.prevent="submitFee">
                <div class="flex items-center justify-between gap-3 border-b border-border pb-3">
                    <div class="flex items-center gap-3">
                        <h3 class="text-base font-bold text-primary">{{ tAuto('Buchung erfassen') }}</h3>
                        <label v-if="feeForm.category !== 'expense'" class="flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-secondary">
                            <input v-model="bulkFeeMode" type="checkbox" class="rounded border-border">
                            {{ tAuto('Sammelbuchung') }}
                        </label>
                    </div>
                    <button type="button" class="rounded-lg p-1.5 text-secondary hover:bg-inputBg hover:text-primary" :aria-label="tAuto('Schließen')" @click="closeFeeModal">
                        <i class="las la-times text-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="mt-4 grid gap-3">
                    <label class="text-sm font-semibold text-primary">
                        {{ tAuto('Art') }}
                        <select v-model="feeForm.category" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            <option value="penalty">{{ tAuto('Strafe') }}</option>
                            <option value="deposit">{{ tAuto('Einzahlung') }}</option>
                            <option value="expense">{{ tAuto('Ausgabe (Teamkasse)') }}</option>
                        </select>
                    </label>
                    <label v-if="feeForm.category !== 'expense' && !bulkFeeMode" class="text-sm font-semibold text-primary">
                        {{ tAuto('Mitglied') }}
                        <select v-model="feeForm.user_id" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            <option value="">{{ tAuto('Auswählen') }}</option>
                            <option v-for="member in members" :key="member.id" :value="member.id">
                                {{ member.name }}
                            </option>
                        </select>
                    </label>
                    <div v-if="feeForm.category !== 'expense' && bulkFeeMode" class="text-sm font-semibold text-primary">
                        <span>{{ tAuto('Mitglieder auswählen') }} ({{ feeForm.user_ids.length }})</span>
                        <div class="mt-1 max-h-36 space-y-1 overflow-y-auto rounded-lg border border-border bg-inputBg p-2">
                            <label v-for="member in members" :key="member.id" class="flex cursor-pointer items-center gap-2 text-xs font-normal text-primary">
                                <input v-model="feeForm.user_ids" type="checkbox" :value="member.id" class="rounded border-border">
                                <span>{{ member.name }}</span>
                            </label>
                        </div>
                    </div>
                    <label v-if="feeForm.category === 'penalty'" class="text-sm font-semibold text-primary">
                        {{ tAuto('Regel') }}
                        <select v-model="feeForm.penalty_rule_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            <option value="">{{ tAuto('Manueller Betrag') }}</option>
                            <option v-for="rule in activePenaltyRules" :key="rule.id" :value="rule.id">
                                {{ penaltyRuleLabel(rule) }}
                            </option>
                        </select>
                    </label>
                    <div class="grid gap-3" :class="feeForm.category === 'penalty' ? 'sm:grid-cols-3' : 'sm:grid-cols-2'">
                        <label v-if="feeForm.category === 'penalty'" class="text-sm font-semibold text-primary">
                            {{ tAuto('Minuten') }}
                            <input v-model="feeForm.minutes" type="number" min="0" step="1" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="0">
                        </label>
                        <label class="text-sm font-semibold text-primary">
                            {{ tAuto('Betrag') }}
                            <input v-model="feeForm.amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="feeForm.category === 'penalty' && selectedPenaltyRule ? tAuto('Automatisch') : '5.00'">
                        </label>
                        <label v-if="feeForm.category !== 'expense'" class="text-sm font-semibold text-primary">
                            {{ tAuto('Fällig') }}
                            <input v-model="feeForm.due_date" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </label>
                    </div>
                    <label class="text-sm font-semibold text-primary">
                        {{ tAuto('Notiz') }}
                        <input v-model="feeForm.note" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="feeForm.category === 'expense' ? tAuto('z.B. Getränke Mannschaftsabend') : tAuto('z.B. Training Dienstag')">
                    </label>
                </div>

                <div class="mt-5 flex flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg" @click="closeFeeModal">
                        {{ tAuto('Abbrechen') }}
                    </button>
                    <button type="submit" :disabled="savingFee" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-50">
                        {{ feeForm.category === 'expense' ? tAuto('Ausgabe buchen') : (feeForm.category === 'deposit' ? tAuto('Einzahlung buchen') : tAuto('Strafe buchen')) }}
                    </button>
                </div>
            </form>
        </div>
    </section>
</template>
