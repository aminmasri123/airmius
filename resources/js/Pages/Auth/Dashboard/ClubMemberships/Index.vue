<script setup>
import { resolveWorkspaceClubId } from '@/support/clubWorkspace'
import { useClubSwitch } from '@/composables/useClubSwitch'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import ClubWorkspaceNav from '@/Components/Auth/ClubWorkspaceNav.vue'
import ClubSepaBatches from '@/Components/ClubMemberships/ClubSepaBatches.vue'
import receiptLabels from '@/i18n/clubReceiptUpload.json'
import ClubFinanceWorkspace from '@/Components/ClubMemberships/ClubFinanceWorkspace.vue'
import financeLabels from '@/i18n/clubFinanceWorkspaceLocalization.json'
import ClubDonationForm from '@/Components/ClubMemberships/ClubDonationForm.vue'
import ClubMetadataSubjectEditor from '@/Components/Clubs/ClubMetadataSubjectEditor.vue'
import legalFieldLabels from '@/i18n/clubLegalMasterDataLocalization.json'
import ClubAccessManager from '@/Components/ClubMemberships/ClubAccessManager.vue'
import MemberQualifications from '@/Components/ClubMemberships/MemberQualifications.vue'
import ManualMemberInvoice from '@/Components/ClubMemberships/ManualMemberInvoice.vue'
import manualInvoiceLabels from '@/i18n/manualMemberInvoice.json'
import MemberStatusSelection from '@/Components/ClubMemberships/MemberStatusSelection.vue'
import ClubGuardianRelationships from '@/Components/ClubMemberships/ClubGuardianRelationships.vue'
import ClubMembershipProspects from '@/Components/ClubMemberships/ClubMembershipProspects.vue'
import feeTranslations from '@/i18n/sepaFeeLocalization.json'
import contributionPolicyLinkTranslations from '@/i18n/contributionPolicyLinkLocalization.json'
import prospectTranslations from '@/i18n/clubMembershipProspectsLocalization.json'
import ledgerTranslations from '@/i18n/clubPaymentLedgerLocalization.json'
import Modal from '@/Components/Modal.vue'
import SearchableSelect from '@/Components/SearchableSelect.vue'
import SavedViewBar from '@/Components/SavedViewBar.vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { confirmDialog, promptDialog } from '@/services/dialogService'
import { useI18n } from 'vue-i18n'
import { useSavedViews } from '@/composables/useSavedViews'

defineOptions({ layout: AppLayout })

const props = defineProps({
    clubs: { type: Array, default: () => [] },
    workspaceSection: { type: String, default: 'members' },
    membershipStatuses: { type: Array, default: () => ['active', 'non_member', 'pending', 'former'] },
    contributionIntervals: { type: Array, default: () => ['none', 'monthly', 'quarterly', 'yearly', 'once'] },
    contributionRuleTypes: { type: Array, default: () => [{ value: 'standard', label: 'Standardbeitrag' }] },
    contributionDiscountOperators: { type: Array, default: () => [{ value: 'percent', label: 'Prozentualer Rabatt' }] },
    contributionProrationPolicies: { type: Array, default: () => [
        { value: 'prorate_days', label: 'Anteilig nach Tagen' },
        { value: 'full_amount', label: 'Voller Betrag' },
        { value: 'next_period', label: 'Erst ab nächstem Zeitraum' },
    ] },
    invoiceStatusOptions: { type: Array, default: () => [
        { value: 'open', label: 'Offen' },
        { value: 'paid', label: 'Bezahlt' },
        { value: 'overdue', label: 'Überfällig' },
        { value: 'cancelled', label: 'Storniert' },
        { value: 'waived', label: 'Erlassen' },
    ] },
    clubRoles: { type: Array, default: () => [{ value: 'member', label: 'Mitglied' }] },
    teamRoles: { type: Array, default: () => ['Coach', 'Captain', 'Player'] },
})

const page = usePage()
const { t, locale } = useI18n()
const feeText = key => (feeTranslations[locale.value] || feeTranslations.en)[key]
const contributionPolicyText = key => (contributionPolicyLinkTranslations[locale.value] || contributionPolicyLinkTranslations.en)[key]
const prospectText = key => (prospectTranslations[locale.value] || prospectTranslations.de)[key]
const receiptText = key => (receiptLabels[locale.value] || receiptLabels.en)[key]
const ledgerText = key => (ledgerTranslations[locale.value] || ledgerTranslations.en)[key]
const tx = (key, fallback = key, values = {}) => {
    const translated = t(key, values)
    if (translated !== key) return translated
    return String(fallback).replace(/\{(\w+)\}/g, (match, token) => (
        Object.prototype.hasOwnProperty.call(values, token) ? String(values[token]) : match
    ))
}
const initialQuery = new URLSearchParams(String(page.url || '').split('?')[1] || '')
const { changeClub, switching, chooseClub } = useClubSwitch()
const requestedTab = initialQuery.get('tab')
const requestedFinanceView = initialQuery.get('finance_view') || ''
const selectedClubId = ref(resolveWorkspaceClubId(props.clubs, initialQuery, page.props.workspaceContext))
const defaultTabForSection = props.workspaceSection === 'finance' ? 'payments' : 'members'
const resolvedInitialTab = requestedTab === 'payments' && requestedFinanceView
    ? 'budgets'
    : requestedTab
const activeTab = ref(['members', 'prospects', 'requests', 'rules', 'schedule', 'invoices', 'payments', 'cashbook', 'bank', 'budgets', 'surveys', 'audit', 'exports'].includes(resolvedInitialTab) ? resolvedInitialTab : defaultTabForSection)
const rulesWizardStep = ref(0)
const membershipTypeMode = ref('choose')
const memberSearch = ref('')
const memberStatusFilter = ref('all')
const memberEndFilter = ref('all')
const invoiceStatusFilter = ref('all')
const transactionStatusFilter = ref('all')
const memberSavedViews = useSavedViews('members', t('search.saved_views_error'))
const invoiceSavedViews = useSavedViews('invoices', t('search.saved_views_error'))
const editingMemberId = ref(null)
const accessMember = ref(null)
const invoiceMemberId = ref(null)
const paymentInvoice = ref(null)
const cancellationInvoice = ref(null)
const cancellationAction = ref('credit')
const replacementInvoice = ref(null)
const receiptInvoice = ref(null)
const receiptPayment = ref(null)
const processingInvoiceIds = ref(new Set())
const invoiceActionFeedback = ref('')
const invoiceActionError = ref('')
const showAddMemberModal = ref(false)
const showImportModal = ref(false)
const showBankImportModal = ref(false)
const showFinanceEntryModal = ref(false)
const reviewingReceipt = ref(null)
const uploadingReceipt = ref(false)
const receiptFeedback = ref('')
const editingFinanceEntryId = ref(null)
const financeWorkspace = ref(null)
const financeOptions = ref({ teams: [], departments: [], projects: [], cost_centers: [], budgets: [], accounts: [] })
const memberForms = ref({})
const sepaSettingsForms = ref({})
const datevSettingsForms = ref({})
const datevExportForms = ref({})
const membershipSettingsForms = ref({})
const documentSearch = ref('')
const documentTypeFilter = ref('all')
const expandedDocumentId = ref(null)
const showDocumentTypesManager = ref(false)
const processingJoinRequestIds = ref(new Set())
const processingClubRequestIds = ref(new Set())
const savingMemberIds = ref(new Set())
const membershipActionFeedback = ref('')
const membershipActionError = ref('')
const duplicateMergeMember = ref(null)
const duplicateMergeForm = useForm({
    resolution: 'keep_registered',
    confirm_email: '',
})
const timelineMember = ref(null)
const timelineForm = useForm({
    type: 'honor',
    title: '',
    description: '',
    occurred_on: new Date().toISOString().slice(0, 10),
})
const externalMemberEdit = ref(null)
const externalMemberForm = useForm({
    name: '',
    email: '',
    phone: '',
    country: '',
    street: '',
    house_number: '',
    postal_code: '',
    city: '',
    role: 'member',
    membership_status: 'active',
    club_membership_type_id: '',
    contribution_rule_id: '',
    family_group_key: '',
    contribution_payer_user_id: '',
    member_number: '',
    athlete_license_number: '',
    athlete_license_valid_until: '',
    contribution_amount: '',
    contribution_interval: 'none',
    payment_method: '',
    contribution_next_invoice_on: '',
    sepa_iban: '',
    sepa_bic: '',
    sepa_mandate_reference: '',
    sepa_mandate_signed_on: '',
    sepa_mandate_active: false,
    joined_on: '',
    membership_ends_on: '',
    membership_notes: '',
})
const createEmailMemberRow = () => ({
    name: '',
    email: '',
    phone: '',
    country: '',
    street: '',
    house_number: '',
    postal_code: '',
    city: '',
    role: 'member',
    membership_status: 'active',
    club_membership_type_id: '',
    contribution_rule_id: '',
    family_group_key: '',
    contribution_payer_user_id: '',
    member_number: '',
    athlete_license_number: '',
    athlete_license_valid_until: '',
    contribution_amount: '',
    contribution_interval: 'none',
    payment_method: 'bank_transfer',
    contribution_next_invoice_on: '',
    sepa_iban: '',
    sepa_bic: '',
    sepa_mandate_reference: '',
    sepa_mandate_signed_on: '',
    sepa_mandate_active: false,
    membership_ends_on: '',
    metadata_values: {},
    metadata_category_ids: [],
})
const memberMetadataEditorRef = ref(null)
const externalMetadataEditorRef = ref(null)
const memberMetadataFields = ref([])
const memberMetadataCategories = ref([])
const memberMetadataCanEdit = ref(false)
const loadMemberMetadataConfig = async (club) => {
    memberMetadataFields.value = []
    memberMetadataCategories.value = []
    memberMetadataCanEdit.value = false
    if (!club?.id || !club.can_view_metadata) return
    try {
        const data = (await window.axios.get(`/api/v1/clubs/${encodeURIComponent(club.id)}/metadata`, { headers: { Accept: 'application/json' } })).data?.data || {}
        memberMetadataFields.value = (data.custom_fields || []).filter((field) => field.entity_type === 'member' && field.is_active)
        memberMetadataCategories.value = (data.categories || []).filter((category) => category.scope === 'member' && category.is_active)
        memberMetadataCanEdit.value = data.can_edit === true
    } catch {
        memberMetadataFields.value = []
        memberMetadataCategories.value = []
        memberMetadataCanEdit.value = false
    }
}
const emailMemberForm = ref({
    send_invitation: true,
    invitation_expires_at: '',
    members: [createEmailMemberRow()],
})
const importForm = useForm({
    file: null,
    send_invitation: false,
})
const importPreview = ref(null)
const importPreviewLoading = ref(false)
const importPreviewError = ref('')
const importSubmitting = ref(false)
const importOutcome = ref(null)
const surveys = ref([])
const surveysLoading = ref(false)
const surveysError = ref('')
const surveySavingId = ref(null)
const surveyForm = ref({
    question: '',
    description: '',
    quorum: '',
    closes_at: '',
    options: ['', ''],
})
const bankImportForm = useForm({
    file: null,
    club_money_account_id: null,
    auto_book_exact: false,
})
const bankImportPreview = ref(null)
const bankImportMapping = ref({})
const bankImportPreviewLoading = ref(false)
const bankImportSubmitting = ref(false)
const bankImportFeedback = ref('')
const financeActionFeedback = ref('')
const financeActionError = ref('')
const financeSettingsSaving = ref(false)
const processingBankTransactionIds = ref(new Set())
const membershipTypeForm = useForm({
    name: '',
    slug: '',
    description: '',
    is_public: true,
    is_active: true,
    sort_order: 0,
    application_fields: {},
})
const editingMembershipTypeId = ref(null)
const contributionRuleForm = useForm({
    club_membership_type_id: '',
    contribution_rule_id: '',
    club_policy_document_id: '',
    name: '',
    valid_from: new Date().toISOString().slice(0, 10),
    valid_until: '',
    billing_interval: 'monthly',
    proration_policy: 'prorate_days',
    amount: '',
    age_min: '',
    age_max: '',
    factor_key: 'standard',
    factor_operator: '',
    factor_value: '',
    tax_account: '',
    accounting_account: '',
    is_active: true,
    notes: '',
})
const editingContributionRuleId = ref(null)
const financeEntryForm = useForm({
    team_id: null,
    club_department_id: null,
    club_project_id: null,
    club_cost_center_id: null,
    club_budget_id: null,
    club_money_account_id: null,
    type: 'expense',
    account: 'cash',
    category: '',
    title: '',
    amount: '',
    booked_on: new Date().toISOString().slice(0, 10),
    reference: '',
    description: '',
})

const financeExpenseCategories = [
    'Miete & Hallenkosten',
    'Material & Ausrüstung',
    'Trikots & Kleidung',
    'Trainerhonorare',
    'Schiedsrichter & Gebühren',
    'Verbandsbeiträge',
    'Versicherungen',
    'Reisekosten & Fahrtkosten',
    'Verpflegung',
    'Turniere & Wettkämpfe',
    'Lizenzen & Software',
    'Marketing & Werbung',
    'Büro & Verwaltung',
    'Bankgebühren',
    'Steuern & Abgaben',
    'Reparatur & Wartung',
    'Reinigung',
    'Energie & Nebenkosten',
    'Telefon & Internet',
    'Fortbildung',
    'Veranstaltungskosten',
    'Sonstige Ausgabe',
]

const financeIncomeCategories = [
    'Mitgliedsbeiträge',
    'Aufnahmegebühren',
    'Spenden',
    'Sponsoring',
    'Zuschüsse & Fördermittel',
    'Kursgebühren',
    'Event-Einnahmen',
    'Ticketverkauf',
    'Merchandise',
    'Vermietung',
    'Rückerstattung',
    'Zinsen',
    'Sonstige Einnahme',
]

const fieldModeOptions = [
    { value: 'off', label: 'Aus' },
    { value: 'optional', label: 'Optional' },
    { value: 'required', label: 'Pflicht' },
]

const createMembershipDocumentRow = () => ({
    id: `doc-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
    membership_type_id: null,
    type: 'privacy',
    title: '',
    url: '',
    file: null,
    file_id: null,
    file_name: '',
    description: '',
    is_visible: true,
    is_required: false,
})

const selectedClub = computed(() => props.clubs.find((club) => club.id === selectedClubId.value) || null)
watch([selectedClub, showAddMemberModal], ([club, open]) => {
    if (open && club) {
        loadMemberMetadataConfig(club)
    }
}, { immediate: true })
const pageError = computed(() => {
    const errors = page.props.errors || {}
    // The duplicate review already associates this error with its input.
    if (errors.confirm_email && Object.keys(errors).length === 1) return null
    const value = errors.join_request || errors.general || errors.message || Object.values(errors)[0]

    return Array.isArray(value) ? value[0] : value
})
const pendingRequests = computed(() => selectedClub.value?.pending_requests || [])
const clubRequests = computed(() => selectedClub.value?.club_requests || [])
const membershipTypes = computed(() => selectedClub.value?.membership_types || [])
const contributionRules = computed(() => selectedClub.value?.contribution_rules || [])
const matchingContributionRulesFor = (membershipTypeId) => {
    const typeId = membershipTypeId ? String(membershipTypeId) : ''
    return contributionRules.value
        .filter((rule) => rule.is_active !== false)
        .filter((rule) => !typeId
            ? !rule.club_membership_type_id
            : (!rule.club_membership_type_id || String(rule.club_membership_type_id) === typeId))
        .sort((a, b) => {
            const aSpecific = a.club_membership_type_id && String(a.club_membership_type_id) === typeId ? 0 : 1
            const bSpecific = b.club_membership_type_id && String(b.club_membership_type_id) === typeId ? 0 : 1
            return aSpecific - bSpecific
        })
}
const contributionRuleOptionLabel = (rule) => {
    const amount = Number(rule.amount ?? 0).toLocaleString(locale.value === 'en' ? 'en-US' : 'de-DE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })
    return `${rule.name} · ${amount} € (${intervalLabel(rule.billing_interval)})`
}
const applyContributionRuleToRow = (row, rule) => {
    if (!rule) return
    row.contribution_rule_id = rule.id
    row.contribution_amount = rule.amount !== null && rule.amount !== undefined
        ? Number(rule.amount).toFixed(2)
        : ''
    if (rule.billing_interval) {
        row.contribution_interval = rule.billing_interval
    }
}
const onEmailMemberTypeChange = (row) => {
    const candidates = matchingContributionRulesFor(row.club_membership_type_id)
    if (!candidates.length) {
        row.contribution_rule_id = ''
        return
    }
    const preferred = (row.contribution_interval && row.contribution_interval !== 'none'
        ? candidates.find((rule) => rule.billing_interval === row.contribution_interval)
        : null) || candidates[0]
    applyContributionRuleToRow(row, preferred)
}
const onEmailMemberRuleChange = (row) => {
    if (!row.contribution_rule_id) return
    const rule = contributionRules.value.find((item) => String(item.id) === String(row.contribution_rule_id))
    if (rule) applyContributionRuleToRow(row, rule)
}
const onEmailMemberIntervalChange = (row) => {
    if (!row.contribution_interval || row.contribution_interval === 'none') {
        row.contribution_rule_id = ''
        return
    }
    const candidates = matchingContributionRulesFor(row.club_membership_type_id)
    const matched = candidates.find((rule) => rule.billing_interval === row.contribution_interval)
    if (matched) {
        applyContributionRuleToRow(row, matched)
    } else {
        row.contribution_rule_id = ''
    }
}
const dunningRules = computed(() => selectedClub.value?.dunning_rules || [])
const showDunningRulesPanel = ref(false)
const editingDunningRuleId = ref(null)
const dunningRuleForm = useForm({
    name: '',
    level: 1,
    days_overdue: 7,
    grace_days: 7,
    fee_amount: '0.00',
    is_active: true,
    message_template: '',
})

const resetDunningRuleForm = () => {
    editingDunningRuleId.value = null
    dunningRuleForm.reset()
    dunningRuleForm.clearErrors()
}

const editDunningRule = (rule) => {
    editingDunningRuleId.value = rule.id
    showDunningRulesPanel.value = true
    dunningRuleForm.name = rule.name || ''
    dunningRuleForm.level = rule.level || 1
    dunningRuleForm.days_overdue = rule.days_overdue ?? 7
    dunningRuleForm.grace_days = rule.grace_days ?? 7
    dunningRuleForm.fee_amount = rule.fee_amount != null ? Number(rule.fee_amount).toFixed(2) : '0.00'
    dunningRuleForm.is_active = rule.is_active !== false
    dunningRuleForm.message_template = rule.message_template || ''
    dunningRuleForm.clearErrors()
}

const saveDunningRule = () => {
    if (!selectedClub.value) return
    const options = {
        preserveScroll: true,
        only: ['clubs', 'flash'],
        onSuccess: () => resetDunningRuleForm(),
    }
    if (editingDunningRuleId.value) {
        dunningRuleForm.put(route('auth.club-memberships.dunning-rules.update', [selectedClub.value.id, editingDunningRuleId.value]), options)
    } else {
        dunningRuleForm.post(route('auth.club-memberships.dunning-rules.store', selectedClub.value.id), options)
    }
}

const removeDunningRule = async (rule) => {
    if (!selectedClub.value || !rule?.id) return
    const confirmed = await confirmDialog({
        title: tx('club_memberships.workspace.remove_dunning_rule_title', 'Mahnregel entfernen'),
        message: tx('club_memberships.workspace.remove_dunning_rule_confirm', 'Möchtest du die Mahnregel „{name}“ wirklich entfernen?', { name: rule.name }),
        confirmLabel: tx('club_memberships.workspace.remove', 'Entfernen'),
        danger: true,
    })
    if (!confirmed) return
    router.delete(route('auth.club-memberships.dunning-rules.destroy', [selectedClub.value.id, rule.id]), {
        preserveScroll: true,
        only: ['clubs', 'flash'],
        onSuccess: () => {
            if (editingDunningRuleId.value === rule.id) resetDunningRuleForm()
        },
    })
}
const contributionPolicyDocuments = computed(() => selectedClub.value?.contribution_policy_documents || [])
const applicationFieldDefinitions = computed(() => selectedClub.value?.membership_application_fields || [])
const capabilities = computed(() => selectedClub.value?.capabilities || {})
const canOpenEmailMembers = computed(() => selectedClub.value?.can_edit_members === true
    && (capabilities.value.external_members !== false || capabilities.value.member_invitations !== false))
const members = computed(() => selectedClub.value?.members || [])
const externalMembers = computed(() => selectedClub.value?.external_members || [])
const filteredExternalMembers = computed(() => {
    const search = memberSearch.value.trim().toLowerCase()

    return externalMembers.value.filter((member) => {
        if (memberStatusFilter.value !== 'all' && member.membership_status !== memberStatusFilter.value) return false
        if (memberEndFilter.value !== 'all') {
            const days = daysUntil(member.membership_ends_on)
            if (memberEndFilter.value === 'ending_30' && !(days !== null && days >= 0 && days <= 30)) return false
            if (memberEndFilter.value === 'ending_60' && !(days !== null && days >= 0 && days <= 60)) return false
            if (memberEndFilter.value === 'expired' && !(days !== null && days < 0)) return false
            if (memberEndFilter.value === 'no_end' && days !== null) return false
        }
        if (!search) return true

        return [member.name, member.email, member.phone, member.postal_code, member.city, member.member_number, member.athlete_license_number]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(search)
    })
})
const invoices = computed(() => selectedClub.value?.invoices || [])
const payments = computed(() => selectedClub.value?.payments || [])
const receiptPayments = computed(() => {
    if (!receiptInvoice.value) return receiptPayment.value ? [receiptPayment.value] : []

    const linkedPayments = Array.isArray(receiptInvoice.value.payments)
        ? receiptInvoice.value.payments
        : payments.value.filter((payment) => Number(payment.invoice_id) === Number(receiptInvoice.value.id))

    return [...linkedPayments]
        .sort((left, right) => Number(right.id) - Number(left.id))
})
const receiptReceivedAmount = computed(() => receiptInvoice.value?.received_amount ?? receiptPayments.value
    .filter((payment) => payment.status === 'paid' && payment.counts_toward_balance !== false)
    .reduce((sum, payment) => sum + Number(payment.amount || 0), 0))
const paymentStateClass = (payment) => payment.status === 'paid' ? 'text-readable-emerald'
    : ['cancelled', 'failed'].includes(payment.status) ? 'text-readable-red' : 'text-readable-amber'
const paymentStateLabel = (payment) => ({
    paid: invoiceStatusLabel('paid'), cancelled: invoiceStatusLabel('cancelled'),
    failed: ledgerText('failed'), pending: ledgerText('pending'),
    returned: ledgerText('returned'), credited: ledgerText('credited'),
}[payment.status] || ledgerText('pending'))
const editableInvoiceStatuses = (invoice) => props.invoiceStatusOptions.filter((option) =>
    option.value === invoice.status || (invoice.status !== 'cancelled' &&
        (option.value === 'cancelled' || (option.value === 'waived' && !['paid', 'waived'].includes(invoice.status)))))
const financeEntries = computed(() => selectedClub.value?.finance_entries || [])
const bankTransactions = computed(() => selectedClub.value?.bank_transactions || [])
const auditLogs = computed(() => selectedClub.value?.audit_logs || [])

const activeMembersCount = computed(() => members.value.filter((member) => formFor(member).membership_status === 'active').length)
const openInvoices = computed(() => invoices.value.filter((invoice) => ['open', 'overdue'].includes(invoice.status)))
const openInvoiceTotal = computed(() => selectedClub.value?.invoice_summary?.open_amount
    ?? openInvoices.value.reduce((sum, invoice) => sum + Number(invoice.outstanding_amount ?? invoice.amount ?? 0), 0))
const invoiceSummary = computed(() => selectedClub.value?.invoice_summary || {
    total_count: invoices.value.length,
    open_count: openInvoices.value.length,
    paid_count: invoices.value.filter((invoice) => invoice.status === 'paid').length,
    overdue_count: invoices.value.filter((invoice) => invoice.status === 'overdue').length,
    cancelled_count: invoices.value.filter((invoice) => invoice.status === 'cancelled').length,
    open_amount: openInvoiceTotal.value,
    paid_amount: invoices.value.filter((invoice) => invoice.status === 'paid').reduce((sum, invoice) => sum + Number(invoice.amount || 0), 0),
    overdue_amount: invoices.value.filter((invoice) => invoice.status === 'overdue').reduce((sum, invoice) => sum + Number(invoice.amount || 0), 0),
    cancelled_amount: invoices.value.filter((invoice) => invoice.status === 'cancelled').reduce((sum, invoice) => sum + Number(invoice.amount || 0), 0),
})
const paymentAmount = (payment) => Number(payment.amount || 0)
const settledPaymentAmount = (payment) => (!payment.status || payment.status === 'paid') ? paymentAmount(payment) : 0
const fallbackCashBalance = computed(() => payments.value
    .filter((payment) => payment.method === 'cash')
    .reduce((sum, payment) => sum + settledPaymentAmount(payment), 0))
const fallbackBankBalance = computed(() => payments.value
    .filter((payment) => ['bank_transfer', 'sepa_debit'].includes(payment.method))
    .reduce((sum, payment) => sum + settledPaymentAmount(payment), 0))
const fallbackTotalBalance = computed(() => payments.value.reduce((sum, payment) => sum + settledPaymentAmount(payment), 0))
const cashBalance = computed(() => Number(selectedClub.value?.cash_balance ?? fallbackCashBalance.value))
const bankBalance = computed(() => Number(selectedClub.value?.bank_balance ?? fallbackBankBalance.value))
const totalBalance = computed(() => Number(selectedClub.value?.total_balance ?? fallbackTotalBalance.value))
const unassignedBalance = computed(() => Number(selectedClub.value?.unassigned_balance ?? Math.max(0, totalBalance.value - cashBalance.value - bankBalance.value)))
const financeEntryAmount = (entry) => Number(entry.amount || 0)
const currentYear = new Date().getFullYear()
const isInCurrentYear = (value) => {
    if (!value) return false

    const raw = String(value).trim()
    const datePrefix = raw.match(/^(\d{4})-/)

    if (datePrefix) return Number(datePrefix[1]) === currentYear

    const date = new Date(value)

    return !Number.isNaN(date.getTime()) && date.getFullYear() === currentYear
}
const incomePeriodTotal = computed(() => Number(selectedClub.value?.income_period_total ?? (
    payments.value.filter((payment) => isInCurrentYear(payment.paid_at || payment.created_at)).reduce((sum, payment) => sum + paymentAmount(payment), 0)
    + financeEntries.value.filter((entry) => entry.type === 'income' && isInCurrentYear(entry.booked_on)).reduce((sum, entry) => sum + financeEntryAmount(entry), 0)
)))
const expensePeriodTotal = computed(() => Number(selectedClub.value?.expense_period_total ?? (
    financeEntries.value.filter((entry) => entry.type === 'expense' && isInCurrentYear(entry.booked_on)).reduce((sum, entry) => sum + financeEntryAmount(entry), 0)
)))
const financePeriodLabel = computed(() => selectedClub.value?.finance_period_label || 'Dieses Jahr')
const sepaReadyMembersCount = computed(() => members.value.filter((member) => {
    const form = formFor(member)

    return form.sepa_mandate_active && form.sepa_iban && form.sepa_mandate_reference && form.sepa_mandate_signed_on
}).length)
const memberUsagePercent = computed(() => {
    const limit = Number(selectedClub.value?.subscription?.member_limit || 0)

    if (!limit) return 0

    return Math.min(100, Math.round(((selectedClub.value?.subscription?.member_usage || members.value.length) / limit) * 100))
})
const recurringContributionTotal = computed(() => members.value.reduce((sum, member) => {
    const form = formFor(member)

    return form.membership_status === 'active' && form.contribution_interval !== 'none'
        ? sum + Number(form.contribution_amount || 0)
        : sum
}, 0))

const dateOnly = (value) => {
    if (!value) return null
    const [year, month, day] = String(value).slice(0, 10).split('-').map(Number)
    if (!year || !month || !day) return null

    return new Date(year, month - 1, day)
}

const isoDate = (value) => {
    if (!value) return ''

    const date = value instanceof Date ? value : dateOnly(value)
    if (!date) return ''

    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
}

const addPeriod = (date, interval) => {
    const months = { monthly: 1, quarterly: 3, four_monthly: 4, semi_yearly: 6, yearly: 12 }[interval]
    if (!months) return new Date(date)
    const target = date.getMonth() + months
    const lastDay = new Date(date.getFullYear(), target + 1, 0).getDate()
    return new Date(date.getFullYear(), target, Math.min(date.getDate(), lastDay) - 1)
}

const inclusiveDays = (start, end) => Math.max(1, Math.round((end.getTime() - start.getTime()) / 86400000) + 1)

const daysUntil = (value) => {
    const target = dateOnly(value)
    if (!target) return null

    const now = new Date()
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate())

    return Math.ceil((target.getTime() - today.getTime()) / 86400000)
}

const matchesMembershipEndFilter = (member) => {
    const days = daysUntil(member.pivot.membership_ends_on)

    if (memberEndFilter.value === 'all') return true
    if (memberEndFilter.value === 'ending_30') return days !== null && days >= 0 && days <= 30
    if (memberEndFilter.value === 'ending_60') return days !== null && days >= 0 && days <= 60
    if (memberEndFilter.value === 'expired') return days !== null && days < 0
    if (memberEndFilter.value === 'no_end') return days === null

    return true
}

const endingSoonMembersCount = computed(() => members.value.filter((member) => {
    const days = daysUntil(formFor(member).membership_ends_on)

    return days !== null && days >= 0 && days <= 30
}).length)

const endLabel = (value) => {
    const days = daysUntil(value)
    if (days === null) return null
    if (days < 0) return 'abgelaufen'
    if (days === 0) return 'endet heute'
    if (days <= 30) return `endet in ${days} Tag${days === 1 ? '' : 'en'}`

    return null
}

const paymentDueLabel = (days) => {
    if (days === null) return tx('club_memberships.workspace.no_due_date', 'Kein Datum')
    if (days < 0) return tx('club_memberships.workspace.overdue_days', 'überfällig seit {days} Tagen', { days: Math.abs(days) })
    if (days === 0) return tx('club_memberships.workspace.due_today', 'heute fällig')
    if (days <= 14) return tx('club_memberships.workspace.due_in_days', 'in {days} Tagen fällig', { days })

    return tx('club_memberships.workspace.due_later', 'später fällig')
}

const paymentDueClass = (days) => {
    if (days === null) return 'bg-secondary/10 text-secondary'
    if (days < 0) return 'bg-error/10 text-readable-red'
    if (days <= 14) return 'bg-warning/10 text-readable-amber'

    return 'bg-success/10 text-readable-emerald'
}

const paymentSchedule = computed(() => members.value
    .map((member) => {
        const form = formFor(member)
        const days = daysUntil(form.contribution_next_invoice_on)

        return {
            member,
            form,
            days,
            sort: days === null ? 999999 : days,
        }
    })
    .filter(({ form }) => form.membership_status === 'active' && form.contribution_interval !== 'none')
    .sort((a, b) => a.sort - b.sort || String(a.member.name || '').localeCompare(String(b.member.name || ''))))

const filteredMembers = computed(() => {
    const search = memberSearch.value.trim().toLowerCase()

    return members.value.filter((member) => {
        const form = { ...member.pivot, athlete_license_number: member.athlete_license_number }
        const matchesStatus = memberStatusFilter.value === 'all' || form.membership_status === memberStatusFilter.value

        if (!matchesStatus) return false
        if (!matchesMembershipEndFilter(member)) return false
        if (!search) return true

        return [
            member.name,
            member.email,
            member.phone,
            member.postal_code,
            member.city,
            form.member_number,
            form.athlete_license_number,
        ].filter(Boolean).join(' ').toLowerCase().includes(search)
    })
})

const memberPage = ref(1)
const pageSize = 20
const selection = ref([])
const savingStatus = ref(false)
const memberLabels = computed(() => ({
    de: ['Auswählen', 'Vorherige Seite', 'Nächste Seite', 'Seite'],
    en: ['Select', 'Previous page', 'Next page', 'Page'],
    fr: ['Sélectionner', 'Page précédente', 'Page suivante', 'Page'],
    ar: ['تحديد', 'الصفحة السابقة', 'الصفحة التالية', 'صفحة'],
}[locale.value] || ['Select', 'Previous page', 'Next page', 'Page']))
const memberPageCount = computed(() => Math.max(1, Math.ceil((filteredMembers.value.length + filteredExternalMembers.value.length) / pageSize)))
const firstRow = computed(() => (memberPage.value - 1) * pageSize)
const visibleMembers = computed(() => filteredMembers.value.slice(firstRow.value, firstRow.value + pageSize))
const visibleExternalMembers = computed(() => {
    const start = firstRow.value - filteredMembers.value.length
    return filteredExternalMembers.value.slice(Math.max(start, 0), Math.max(start + pageSize, 0))
})
const selectedTargets = computed(() => [
    ...members.value.filter(m => selection.value.includes('m' + m.id)).map(m => ({
        type: 'member', id: m.id, name: m.name, previous_status: m.pivot.membership_status || 'non_member',
    })),
    ...externalMembers.value.filter(m => selection.value.includes('e' + m.id)).map(m => ({
        type: 'external_member', id: m.id, name: m.name || m.email, previous_status: m.membership_status,
    })),
])
const selectionDisabled = key => savingStatus.value || editingMemberId.value !== null ||
    (selection.value.length >= 100 && !selection.value.includes(key))

function refreshStatuses() {
    selection.value = []
    memberForms.value = {}
    router.reload({ only: ['clubs'] })
}

watch([memberSearch, memberStatusFilter, memberEndFilter], () => {
    memberPage.value = 1
    selection.value = []
})
watch(memberPageCount, count => { memberPage.value = Math.min(memberPage.value, count) })

function editMember(member) {
    const previous = editingMemberId.value
    if (previous) delete memberForms.value[previous]
    editingMemberId.value = previous === member.id ? null : member.id
    if (editingMemberId.value) {
        const index = filteredMembers.value.findIndex(row => row.id === member.id)
        if (index >= 0) memberPage.value = Math.floor(index / pageSize) + 1
    }
}

const filteredInvoices = computed(() => invoices.value.filter((invoice) => (
    invoiceStatusFilter.value === 'all' || invoice.status === invoiceStatusFilter.value
)))

const filteredBankTransactions = computed(() => bankTransactions.value.filter((transaction) => (
    transactionStatusFilter.value === 'all' || transaction.status === transactionStatusFilter.value
)))

// Club-bound filters must never switch the workspace behind the navigation.
const inCurrentClub = (view) => {
    const clubId = view.configuration?.filters?.club_id
    return clubId == null || String(clubId) === String(selectedClubId.value)
}

const applyMemberSavedView = (view) => {
    if (!inCurrentClub(view)) return
    const configuration = view.configuration || {}
    memberSearch.value = configuration.query || ''
    memberStatusFilter.value = configuration.filters?.status || 'all'
    memberEndFilter.value = configuration.filters?.membership_end || 'all'
}

const saveMemberView = async () => {
    const name = await promptDialog({
        title: tx('search.save_view', 'Ansicht speichern'),
        inputLabel: tx('search.saved_view_name', 'Name der Ansicht'),
        required: true,
        minLength: 1,
    })
    if (!name?.trim()) return
    await memberSavedViews.save(name.trim(), {
        query: memberSearch.value.trim(),
        filters: {
            club_id: selectedClubId.value,
            status: memberStatusFilter.value,
            membership_end: memberEndFilter.value,
        },
    })
}

const applyInvoiceSavedView = (view) => {
    if (!inCurrentClub(view)) return
    const configuration = view.configuration || {}
    invoiceStatusFilter.value = configuration.filters?.status || 'all'
}

const saveInvoiceView = async () => {
    const name = await promptDialog({
        title: tx('search.save_view', 'Ansicht speichern'),
        inputLabel: tx('search.saved_view_name', 'Name der Ansicht'),
        required: true,
        minLength: 1,
    })
    if (!name?.trim()) return
    await invoiceSavedViews.save(name.trim(), {
        filters: {
            status: invoiceStatusFilter.value,
            club_id: selectedClubId.value,
        },
    })
}

const receiptRequest = new AbortController()
onBeforeUnmount(() => receiptRequest.abort())
async function openSearchInvoice() {
    const id = initialQuery.get('invoice_id')
    const clubId = selectedClubId.value
    if (!id || activeTab.value !== 'invoices') return
    const unavailable = () => { membershipActionError.value = t('search.invoice_unavailable') }
    if (!clubId || initialQuery.get('club_id') !== String(clubId) || !/^[1-9]\d*$/.test(id)) return unavailable()
    try {
        const { data } = await window.axios.get(route('api.v1.clubs.billing.invoice', [clubId, id]), {
            signal: receiptRequest.signal, headers: { Accept: 'application/json' },
        })
        if (receiptRequest.signal.aborted || selectedClubId.value !== clubId || activeTab.value !== 'invoices' || receiptInvoice.value || receiptPayment.value) return
        const invoice = data.data
        if (String(invoice?.id) !== id || Number(invoice.club_id) !== Number(clubId)) return unavailable()
        openInvoiceReceipt(invoice)
    } catch {
        if (!receiptRequest.signal.aborted && selectedClubId.value === clubId && activeTab.value === 'invoices') unavailable()
    }
}

onMounted(() => {
    if (initialQuery.get('add_member') === '1' && requestedTab === 'members' && selectedClub.value
        && initialQuery.get('club_id') === String(selectedClub.value.id) && canOpenEmailMembers.value) {
        showAddMemberModal.value = true
    }
    void openSearchInvoice()
    void memberSavedViews.load()
    void invoiceSavedViews.load()
})

const tabAllowed = (club, key) => {
    if (!club) return true
    if (['members', 'prospects'].includes(key)) return club.can_view_members !== false
    if (key === 'requests') return club.can_view_requests !== false
    if (key === 'rules') return club.can_view_rules !== false
    if (['payments', 'cashbook', 'bank', 'invoices', 'budgets', 'exports', 'schedule'].includes(key)) return club.can_view_finance !== false
    if (key === 'surveys') return club.can_view_surveys !== false
    if (key === 'audit') return club.can_view_audit !== false
    return true
}

const syncTabToUrl = (tab) => {
    if (typeof window === 'undefined' || !tab) return
    const url = new URL(window.location.href)
    if (url.searchParams.get('tab') === tab) return
    url.searchParams.set('tab', tab)
    if (tab !== 'budgets') url.searchParams.delete('finance_view')
    window.history.replaceState(window.history.state, '', `${url.pathname}${url.search}${url.hash}`)
}

const selectTab = (tab) => {
    if (!tabAllowed(selectedClub.value, tab)) return
    activeTab.value = tab
    syncTabToUrl(tab)
}

const tabs = computed(() => [
    { key: 'members', label: tx('auto.Mitglieder', 'Mitglieder'), count: members.value.length + externalMembers.value.length, icon: 'las la-users' },
    { key: 'prospects', label: prospectText('tab'), count: null, icon: 'las la-user-clock' },
    { key: 'requests', label: tx('auto.Anfragen', 'Anfragen'), count: pendingRequests.value.length + clubRequests.value.length, icon: 'las la-user-plus' },
    { key: 'rules', label: tx('auto.Beitragsregeln', 'Beitragsregeln'), count: contributionRules.value.length, icon: 'las la-sliders-h' },
    { key: 'payments', label: tx('auto.Übersicht', 'Übersicht'), count: payments.value.length, icon: 'las la-university' },
    { key: 'cashbook', label: tx('club_memberships.workspace.cashbook', 'Kassenbuch'), count: financeEntries.value.length, icon: 'las la-book' },
    { key: 'bank', label: tx('club_memberships.workspace.bank_reconciliation', 'Bankabgleich'), count: bankTransactions.value.length, icon: 'las la-exchange-alt' },
    { key: 'invoices', label: tx('auto.Rechnungen', 'Rechnungen'), count: openInvoices.value.length, icon: 'las la-file-invoice' },
    { key: 'schedule', label: tx('club_memberships.workspace.payment_schedule', 'Fälligkeiten'), count: paymentSchedule.value.length, icon: 'las la-calendar-check' },
    { key: 'budgets', label: tx('club_memberships.workspace.budgets_and_accounts', 'Budgets & Kassen'), count: financeOptions.value.budgets?.length || null, icon: 'las la-wallet' },
    { key: 'surveys', label: tx('auto.Umfragen', 'Umfragen'), count: surveys.value.length, icon: 'las la-poll' },
    { key: 'audit', label: tx('club_memberships.workspace.audit_log', 'Audit'), count: auditLogs.value.length, icon: 'las la-history' },
    { key: 'exports', label: 'SEPA & DATEV', count: sepaReadyMembersCount.value, icon: 'las la-file-export' },
].filter(tab => tabAllowed(selectedClub.value, tab.key)))

const ALL_TAB_KEYS = ['members', 'prospects', 'requests', 'rules', 'payments', 'cashbook', 'bank', 'invoices', 'schedule', 'budgets', 'surveys', 'audit', 'exports']
const FINANCE_TAB_KEYS = ['payments', 'cashbook', 'bank', 'invoices', 'schedule', 'budgets', 'exports']
const MEMBER_TAB_KEYS = ['members', 'prospects', 'requests', 'rules', 'surveys', 'audit']
const isFinanceWorkspace = computed(() => props.workspaceSection === 'finance')
const sectionTabKeys = computed(() => (isFinanceWorkspace.value ? FINANCE_TAB_KEYS : MEMBER_TAB_KEYS))
const allowedTabKeys = computed(() => sectionTabKeys.value.filter(key => tabAllowed(selectedClub.value, key)))
const visibleSectionTabs = computed(() => tabs.value.filter(tab => sectionTabKeys.value.includes(tab.key)))
const hasMemberSectionAccess = computed(() => MEMBER_TAB_KEYS.some(key => tabAllowed(selectedClub.value, key)))
const hasFinanceSectionAccess = computed(() => FINANCE_TAB_KEYS.some(key => tabAllowed(selectedClub.value, key)))
const switchWorkspaceSection = (section) => {
    const targetRoute = section === 'finance' ? route('auth.club-finance.index') : route('auth.club-memberships.index')
    const query = selectedClubId.value ? { club_id: selectedClubId.value } : {}
    router.visit(targetRoute, { data: query })
}
const emailMemberSummary = (row) => {
    const typeName = membershipTypes.value.find(item => String(item.id) === String(row.club_membership_type_id))?.name
    const paymentLabel = selectedClub.value?.membership_payment_method_options?.find(item => item.value === row.payment_method)?.label
    const amountNum = Number(row.contribution_amount)
    const contributionPart = row.contribution_interval && row.contribution_interval !== 'none'
        ? `${Number.isFinite(amountNum) ? amountNum.toLocaleString(locale.value === 'en' ? 'en-US' : 'de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '0,00'} € (${intervalLabel(row.contribution_interval)})`
        : tx('auto.Kein Beitrag', 'Kein Beitrag')
    return [typeName, contributionPart, paymentLabel].filter(Boolean).join(' · ')
}

watch([selectedClub, activeTab, allowedTabKeys], ([club, tab, allowed]) => {
    if (!allowed.length) return
    if (!tabAllowed(club, tab) || !allowed.includes(tab)) {
        const fallback = allowed[0]
        activeTab.value = fallback
        syncTabToUrl(fallback)
    }
}, { immediate: true })

watch(() => page.url, (url) => {
    const params = new URLSearchParams(String(url || '').split('?')[1] || '')
    const nextTab = params.get('tab') || (allowedTabKeys.value.includes('members') ? 'members' : allowedTabKeys.value[0])
    if (nextTab && allowedTabKeys.value.includes(nextTab) && activeTab.value !== nextTab) {
        activeTab.value = nextTab
    }
})

const surveyErrorMessage = (error, fallback) => {
    const validationErrors = error.response?.data?.errors
    const firstValidationError = validationErrors ? Object.values(validationErrors).flat()[0] : null
    return firstValidationError || error.response?.data?.message || fallback
}

const loadSurveys = async () => {
    if (!selectedClub.value || surveysLoading.value) return
    surveysLoading.value = true
    surveysError.value = ''

    try {
        const response = await window.axios.get(route('api.v1.clubs.surveys.index', selectedClub.value.id), {
            headers: { Accept: 'application/json' },
        })
        surveys.value = response.data?.data || []
    } catch (error) {
        surveysError.value = surveyErrorMessage(error, tx('club_memberships.surveys.load_failed', 'Die Umfragen konnten nicht geladen werden.'))
    } finally {
        surveysLoading.value = false
    }
}

const addSurveyOption = () => {
    if (surveyForm.value.options.length < 6) surveyForm.value.options.push('')
}

const removeSurveyOption = (index) => {
    if (surveyForm.value.options.length > 2) surveyForm.value.options.splice(index, 1)
}

const createSurvey = async () => {
    if (!selectedClub.value || surveySavingId.value) return
    surveySavingId.value = 'create'
    surveysError.value = ''

    try {
        await window.axios.post(route('api.v1.clubs.surveys.store', selectedClub.value.id), {
            question: surveyForm.value.question,
            description: surveyForm.value.description || null,
            audience_type: 'all_members',
            quorum: surveyForm.value.quorum || null,
            closes_at: surveyForm.value.closes_at || null,
            options: surveyForm.value.options.map((option) => option.trim()).filter(Boolean),
        }, { headers: { Accept: 'application/json' } })
        surveyForm.value = { question: '', description: '', quorum: '', closes_at: '', options: ['', ''] }
        await loadSurveys()
    } catch (error) {
        surveysError.value = surveyErrorMessage(error, tx('club_memberships.surveys.create_failed', 'Die Umfrage konnte nicht erstellt werden.'))
    } finally {
        surveySavingId.value = null
    }
}

const voteSurvey = async (survey, optionId) => {
    if (!selectedClub.value || surveySavingId.value) return
    surveySavingId.value = `vote-${survey.id}`
    surveysError.value = ''
    try {
        await window.axios.post(route('api.v1.clubs.surveys.vote', [selectedClub.value.id, survey.id]), { option_id: optionId }, { headers: { Accept: 'application/json' } })
        await loadSurveys()
    } catch (error) {
        surveysError.value = surveyErrorMessage(error, tx('club_memberships.surveys.vote_failed', 'Die Stimme konnte nicht gespeichert werden.'))
    } finally {
        surveySavingId.value = null
    }
}

const closeSurvey = async (survey) => {
    if (!selectedClub.value || surveySavingId.value) return
    surveySavingId.value = `close-${survey.id}`
    surveysError.value = ''
    try {
        await window.axios.post(route('api.v1.clubs.surveys.close', [selectedClub.value.id, survey.id]), {}, { headers: { Accept: 'application/json' } })
        await loadSurveys()
    } catch (error) {
        surveysError.value = surveyErrorMessage(error, tx('club_memberships.surveys.close_failed', 'Die Umfrage konnte nicht geschlossen werden.'))
    } finally {
        surveySavingId.value = null
    }
}

watch([activeTab, selectedClubId], ([tab]) => {
    if (tab === 'surveys') loadSurveys()
}, { immediate: true })

const rulesWizardSteps = computed(() => [
    {
        key: 'types',
        label: tx('auto.Mitgliedschaftstyp', 'Mitgliedschaftstypen'),
        hint: tx('club_memberships.workspace.wizard_types_hint', 'Lege fest, welche Arten von Mitgliedschaften Interessenten auswählen können.'),
    },
    {
        key: 'application',
        label: tx('club_memberships.workspace.application_fields', 'Mitgliedsantrag-Felder'),
        hint: tx('club_memberships.workspace.wizard_application_hint', 'Bestimme, welche Informationen Interessenten im Antrag angeben müssen.'),
    },
    {
        key: 'contributions',
        label: tx('auto.Beitragsregeln', 'Beitragsregeln'),
        hint: tx('club_memberships.workspace.wizard_contributions_hint', 'Definiere Beitrag, Intervall und optionale Alters- oder Rabattregeln.'),
    },
    {
        key: 'access',
        label: tx('club_memberships.workspace.member_requests_enabled', 'Anfragezugang'),
        hint: tx('club_memberships.workspace.wizard_access_hint', 'Entscheide, ob Interessenten online Anfragen stellen und Pausen beantragen können.'),
    },
    {
        key: 'payment',
        label: tx('club_memberships.workspace.allowed_payment_methods', 'Zahlungsarten'),
        hint: tx('club_memberships.workspace.wizard_payment_hint', 'Lege fest, wie Beiträge bezahlt werden können.'),
    },
    {
        key: 'documents',
        label: tx('club_memberships.workspace.documents_confirmations', 'Dokumente'),
        hint: tx('club_memberships.workspace.wizard_documents_hint', 'Verknüpfe wichtige Dokumente und Bestätigungen.'),
    },
    {
        key: 'summary',
        label: tx('club_memberships.workspace.summary', 'Zusammenfassung'),
        hint: tx('club_memberships.workspace.summary_hint', 'Prüfe deine Angaben ein letztes Mal und schließe die Einrichtung ab.'),
    },
])

const rulesWizardNext = () => {
    if (rulesWizardStep.value < rulesWizardSteps.value.length - 1) rulesWizardStep.value += 1
}

const rulesWizardBack = () => {
    if (rulesWizardStep.value > 0) rulesWizardStep.value -= 1
}

const cancelRulesWizard = () => {
    cancelMembershipTypeEdit()
    cancelContributionRuleEdit()
    rulesWizardStep.value = 0
    activeTab.value = 'overview'
}

const statusLabel = (status) => ({
    removal_pending: 'Entfernung ausstehend (30 Tage)',
    removal_objected: 'Entfernung gestoppt · Widerspruch',
    active: 'Vereinsmitglied',
    non_member: 'Kein Vereinsmitglied',
    pending: 'In Prüfung',
    paused: 'Pausiert',
    former: 'Ehemalig',
}[status] || status)

const statusClass = (status) => ({
    active: 'bg-air-green/15 text-readable-emerald',
    non_member: 'bg-muted text-secondary',
    pending: 'bg-air-blue/15 text-readable-accent',
    paused: 'bg-warning/10 text-readable-amber',
    former: 'bg-error/10 text-readable-red',
}[status] || 'bg-muted text-secondary')

const invoiceStatusLabel = (status) => props.invoiceStatusOptions.find((option) => option.value === status)?.label || status || '-'
const invoiceStatusClass = (status) => ({
    open: 'bg-air-blue/15 text-readable-accent',
    paid: 'bg-air-green/15 text-readable-emerald',
    overdue: 'bg-error/15 text-readable-red',
    cancelled: 'bg-muted text-secondary',
    waived: 'bg-air-green/10 text-readable-emerald',
}[status] || 'bg-muted text-secondary')

const auditDetail = (entry) => {
    const data = entry.data || {}

    if (entry.type?.startsWith('club.master_data_change.') && Array.isArray(data.fields)) {
        const labels = legalFieldLabels[locale.value] || legalFieldLabels.en
        const fields = data.fields.filter(field => typeof field === 'string').map(field => {
            const key = field.replace(/_([a-z])/g, (_, letter) => letter.toUpperCase())
            return labels[key] || field.replaceAll('_', ' ')
        })
        return [entry.subject_id ? '#' + entry.subject_id : null, ...fields].filter(Boolean).join(' · ')
    }

    if (data.from_role || data.to_role) {
        return `${data.from_role || '-'} → ${data.to_role || '-'}`
    }

    if (data.before && data.after) {
        const fields = [...new Set([...Object.keys(data.before), ...Object.keys(data.after)])]
        const changed = fields.filter((field) => data.before[field] !== data.after[field])
        if (changed.length) {
            return changed.map((field) => `${field}: ${data.before[field] ?? '-'} → ${data.after[field] ?? '-'}`).join(' · ')
        }
    }

    if (data.entity_type) {
        return `${data.entity_type}${entry.subject_id ? ` #${entry.subject_id}` : ''}`
    }

    if (data.old_status && data.new_status) {
        return `${invoiceStatusLabel(data.old_status)} -> ${invoiceStatusLabel(data.new_status)}`
    }

    if (data.invoice_number && data.amount) {
        return `${data.invoice_number} · ${formatMoney(data.amount)}`
    }

    if (data.invoice_number) {
        return data.invoice_number
    }

    if (data.member_name) {
        return data.member_name
    }

    return '-'
}

const clubRoleOptions = [
    { value: 'owner', label: 'Owner' },
    { value: 'admin', label: 'Verein-Admin' },
    { value: 'manager', label: 'Manager' },
    { value: 'academy_manager', label: 'Akademie-Manager' },
    { value: 'financial_controller', label: 'Kassierer' },
    { value: 'trainer', label: 'Trainer' },
    { value: 'member', label: 'Mitglied' },
]

const intervalLabel = (interval) => ({
    none: 'Kein Beitrag',
    monthly: 'Monatlich',
    quarterly: 'Quartal',
    four_monthly: 'Alle 4 Monate',
    semi_yearly: 'Halbjährlich',
    yearly: 'Jährlich',
    once: 'Einmalig',
}[interval] || interval)

const paymentMethodLabel = (method) => selectedClub.value?.membership_payment_method_options?.find((option) => option.value === method)?.label || method

const paymentPersonLabel = (payment) => payment?.donor_snapshot?.name
    || payment?.user?.name
    || payment?.external_member?.name
    || payment?.invoice?.member?.name
    || '-'

const openInvoiceReceipt = (invoice, payment = null) => {
    receiptInvoice.value = invoice
    receiptPayment.value = payment
}

const paymentEntry = ref('')
const paymentKind = { membership_invoice: 'Rechnungszahlung', donation: 'Spende', prepayment: 'Vorauszahlung' }
const financeLabel = key => financeLabels[locale.value.split('-')[0]]?.[key] || key
watch(selectedClubId, () => {
    memberForms.value = {}
    editingMemberId.value = null
    memberSearch.value = ''
    memberStatusFilter.value = 'all'
    memberEndFilter.value = 'all'
    memberPage.value = 1
    selection.value = []
    savingStatus.value = false
    membershipActionError.value = ''
    membershipActionFeedback.value = ''
    accessMember.value = timelineMember.value = duplicateMergeMember.value = externalMemberEdit.value = null
    invoiceMemberId.value = null
    paymentEntry.value = ''
    paymentInvoice.value = null
    financeOptions.value = { teams: [], departments: [], projects: [], cost_centers: [], budgets: [], accounts: [] }
    showFinanceEntryModal.value = false
})
const donationRecorded = (response) => {
    if (!applyMembershipManagement(response.data)) return
    financeWorkspace.value?.refresh()
    paymentEntry.value = ''
    financeActionFeedback.value = response.message
}

const openPaymentReceipt = (payment) => {
    const invoice = invoices.value.find((candidate) => Number(candidate.id) === Number(payment.invoice_id)) || payment.invoice || null
    openInvoiceReceipt(invoice, payment)
}

const closeReceipt = () => {
    receiptInvoice.value = null
    receiptPayment.value = null
}

const requestDataLabel = (key) => {
    const field = selectedClub.value?.membership_application_fields?.find((candidate) => candidate.key === key)
    const fieldLabelByKey = {
        first_name: 'first_name',
        last_name: 'last_name',
        birth_date: 'Geburtsdatum',
        gender: 'Geschlecht',
        email: 'Email',
        phone: 'Telefon',
        country: 'country',
        street: 'street',
        house_number: 'house_number',
        postal_code: 'postal_code',
        city: 'city',
        state: 'state',
        guardian_name: 'Erziehungsberechtigte',
        guardian_email: 'E-Mail des Erziehungsberechtigten',
        guardian_phone: 'Telefon',
        emergency_contact_name: 'Name',
        emergency_contact_phone: 'Telefon',
        athlete_license_number: 'license_number',
        sepa_iban: 'sepa_iban',
        sepa_bic: 'sepa_bic',
    }[key]

    if (fieldLabelByKey) {
        return tx(fieldLabelByKey, key)
    }

    if (field?.label) {
        const label = String(field.label).trim()
        if (label && /^[a-z0-9_]+$/.test(label)) {
            return tx(label, label) || label
        }

        const normalizedLabel = label
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .replace(/_+/g, '_')

        if (normalizedLabel && /^[a-z0-9_]+$/.test(normalizedLabel)) {
            return tx(normalizedLabel, label)
        }

        return label
    }

    return tx(key, key)
}

const requestDataValue = (key, value) => {
    const field = selectedClub.value?.membership_application_fields?.find((candidate) => candidate.key === key)

    if ((field?.type || '') === 'checkbox') return value ? 'Ja' : 'Nein'
    if (field?.options) return field.options.find((option) => option.value === value)?.label || value

    return value
}

const membershipDocumentTypes = computed(() => {
    if (!selectedClub.value) return []
    const types = membershipSettingsFor(selectedClub.value).membership_application_document_types || selectedClub.value.membership_application_document_types || []
    const language = ['de', 'en', 'fr', 'ar'].includes(locale.value) ? locale.value : 'de'

    return types.map((type) => ({
        ...type,
        label: type.labels?.[language] || type.labels?.de || type.value,
    }))
})
const documentTypeLabel = (type) => membershipDocumentTypes.value.find((option) => option.value === type)?.label || type

const membershipFieldSections = computed(() => {
    const sections = []

    ;(selectedClub.value?.membership_application_fields || []).forEach((field) => {
        let section = sections.find((candidate) => candidate.name === field.section)

        if (!section) {
            section = { name: field.section, fields: [] }
            sections.push(section)
        }

        section.fields.push(field)
    })

    return sections
})

const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatMoney = (value) => new Intl.NumberFormat(localeCode.value, {
    style: 'currency',
    currency: 'EUR',
}).format(Number(value || 0))

const formatDate = (value) => {
    if (!value) return '-'
    return new Intl.DateTimeFormat(localeCode.value, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(value))
}

const formatDateTime = (value) => {
    if (!value) return '-'
    return new Intl.DateTimeFormat(localeCode.value, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value))
}

const financeTypeLabel = (type) => tx(`club_memberships.finance.type.${type}`, type)

const financeAccountLabel = (account) => tx(`club_memberships.finance.account.${account}`, account)

const financeEntryClasses = (entry) => entry.type === 'income'
    ? 'border-air-green/30 bg-air-green/5 text-readable-emerald'
    : 'border-error/30 bg-error/5 text-readable-red'

const normalizedFinanceCategory = (value) => String(value || '').trim().toLowerCase()
const financeCategoryBaseList = computed(() => financeEntryForm.type === 'income' ? financeIncomeCategories : financeExpenseCategories)
const financeCategoryOptions = computed(() => {
    const selected = String(financeEntryForm.category || '').trim()
    const base = financeCategoryBaseList.value
    const categories = selected && !base.some((category) => normalizedFinanceCategory(category) === normalizedFinanceCategory(selected))
        ? [selected, ...base]
        : base

    return categories.map((category) => ({ name: category }))
})

const syncFinanceEntryCategoryForType = () => {
    const selected = String(financeEntryForm.category || '').trim()

    if (!selected) return
    if (financeCategoryBaseList.value.some((category) => normalizedFinanceCategory(category) === normalizedFinanceCategory(selected))) return

    financeEntryForm.category = ''
}

const resetFinanceEntryForm = (type = 'expense', entry = null) => {
    for (const field of ['team_id', 'club_department_id', 'club_project_id', 'club_cost_center_id', 'club_budget_id', 'club_money_account_id']) financeEntryForm[field] = entry?.[field] || null
    reviewingReceipt.value = null
    editingFinanceEntryId.value = entry?.id || null
    financeEntryForm.type = entry?.type || type
    financeEntryForm.account = entry?.account || 'cash'
    financeEntryForm.category = entry?.category || ''
    financeEntryForm.title = entry?.title || ''
    financeEntryForm.amount = entry?.amount || ''
    financeEntryForm.booked_on = entry?.booked_on || new Date().toISOString().slice(0, 10)
    financeEntryForm.reference = entry?.reference || ''
    financeEntryForm.description = entry?.description || ''
    financeEntryForm.clearErrors()
}

const editingFinanceEntryReceipt = computed(() => financeEntries.value.find((e) => e.id === editingFinanceEntryId.value)?.receipt_file || null)

const openFinanceEntryModal = (type = 'expense', entry = null) => {
    if (financeEntryForm.processing) return
    financeActionError.value = ''
    receiptFeedback.value = ''
    resetFinanceEntryForm(type, entry)
    showFinanceEntryModal.value = true
}

watch(selectedClubId, () => {
    reviewingReceipt.value = null
    receiptFeedback.value = ''
})

const reviewReceipt = async event => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file || uploadingReceipt.value || !selectedClub.value) return
    const clubId = selectedClubId.value
    uploadingReceipt.value = true
    receiptFeedback.value = ''
    try {
        const payload = new FormData()
        payload.append('file', file)
        const { data } = await window.axios.post(route('api.v1.clubs.receipt-uploads.store', clubId), payload)
        if (selectedClubId.value !== clubId || activeTab.value !== 'payments') return
        const receipt = data.data.receipt_upload
        if (receipt.status === 'confirmed') {
            receiptFeedback.value = [receiptText('already'), receipt.finance_entry?.title].filter(Boolean).join(' ')
            return
        }
        if (showFinanceEntryModal.value) return
        openFinanceEntryModal()
        reviewingReceipt.value = receipt
        const suggested = receipt.ocr_suggestion ?? {}
        financeEntryForm.title = suggested.title ?? ''
        financeEntryForm.amount = suggested.amount ?? ''
        financeEntryForm.booked_on = suggested.booked_on ?? financeEntryForm.booked_on
    } catch (error) {
        if (clubId === selectedClubId.value) receiptFeedback.value = invoiceErrorMessage(error, receiptText('failed'))
    } finally {
        uploadingReceipt.value = false
    }
}

const saveFinanceEntry = async () => {
    if (!selectedClub.value || financeEntryForm.processing) return
    financeEntryForm.processing = true
    financeEntryForm.clearErrors()
    financeActionFeedback.value = ''
    financeActionError.value = ''
    try {
        const editingId = editingFinanceEntryId.value
        const clubId = selectedClubId.value
        const review = reviewingReceipt.value
        const response = editingId
            ? await window.axios.put(
                route('api.v1.clubs.finance-entries.update', [selectedClub.value.id, editingId]),
                financeEntryForm.data(),
                { headers: { Accept: 'application/json' } },
            )
            : await window.axios.post(
                review ? route('api.v1.clubs.receipt-uploads.confirm', [clubId, review.id])
                    : route('api.v1.clubs.finance-entries.store', clubId),
                financeEntryForm.data(),
                { headers: { Accept: 'application/json' } },
            )
        if (selectedClubId.value !== clubId) return
        applyMembershipManagement(review ? response.data.data.management : response.data?.data)
        financeWorkspace.value?.refresh()
        financeActionFeedback.value = response.data?.message || tx('club_memberships.workspace.finance_saved', 'Kassenbucheintrag wurde gespeichert.')
        showFinanceEntryModal.value = false
        resetFinanceEntryForm()
    } catch (error) {
        const errors = error.response?.data?.errors || {}
        Object.entries(errors).forEach(([field, messages]) => financeEntryForm.setError(field, Array.isArray(messages) ? messages[0] : messages))
        financeActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.finance_save_failed', 'Der Kassenbucheintrag konnte nicht gespeichert werden.'))
    } finally {
        financeEntryForm.processing = false
    }
}

const formFor = (member) => {
    memberForms.value[member.id] ??= {
        role: member.pivot.role || 'member',
        roles: Array.isArray(member.pivot.roles) && member.pivot.roles.length
            ? [...member.pivot.roles]
            : [member.pivot.role || 'member'],
        membership_status: member.pivot.membership_status || 'non_member',
        club_membership_type_id: member.pivot.club_membership_type_id || '',
        family_group_key: member.pivot.family_group_key || '',
        contribution_payer_user_id: member.pivot.contribution_payer_user_id || '',
        member_number: member.pivot.member_number || '',
        athlete_license_number: member.athlete_license_number || '',
        athlete_license_valid_until: member.athlete_license_valid_until || '',
        contribution_amount: member.pivot.contribution_amount || '',
        contribution_interval: member.pivot.contribution_interval || 'none',
        payment_method: member.pivot.payment_method || '',
        contribution_next_invoice_on: member.pivot.contribution_next_invoice_on || '',
        sepa_iban: member.pivot.sepa_iban || '',
        sepa_bic: member.pivot.sepa_bic || '',
        sepa_mandate_reference: member.pivot.sepa_mandate_reference || '',
        sepa_mandate_signed_on: member.pivot.sepa_mandate_signed_on || '',
        sepa_mandate_active: Boolean(member.pivot.sepa_mandate_active),
        joined_on: member.pivot.joined_on || '',
        membership_ends_on: member.pivot.membership_ends_on || '',
        paused_from: member.pivot.paused_from ? String(member.pivot.paused_from).slice(0, 10) : '',
        paused_until: member.pivot.paused_until ? String(member.pivot.paused_until).slice(0, 10) : '',
        membership_notes: member.pivot.membership_notes || '',
    }

    return memberForms.value[member.id]
}

const sepaSettingsFor = (club) => {
    sepaSettingsForms.value[club.id] ??= {
        sepa_creditor_id: club.sepa_creditor_id || '',
        sepa_account_holder: club.sepa_account_holder || '',
        sepa_iban: club.sepa_iban || '',
        sepa_bic: club.sepa_bic || '',
    }

    return sepaSettingsForms.value[club.id]
}

const saveSepaSettings = async () => {
    if (!selectedClub.value || financeSettingsSaving.value) return
    financeSettingsSaving.value = true
    financeActionFeedback.value = ''
    financeActionError.value = ''
    try {
        const response = await window.axios.put(
            route('api.v1.clubs.membership.sepa-settings.update', selectedClub.value.id),
            sepaSettingsFor(selectedClub.value),
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        financeActionFeedback.value = response.data?.message || tx('club_memberships.workspace.sepa_settings_saved', 'SEPA-Einstellungen wurden gespeichert.')
    } catch (error) {
        financeActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.sepa_settings_failed', 'Die SEPA-Einstellungen konnten nicht gespeichert werden.'))
    } finally {
        financeSettingsSaving.value = false
    }
}

const datevSettingsFor = (club) => {
    datevSettingsForms.value[club.id] ??= {
        datev_consultant_number: club.datev_consultant_number || '',
        datev_client_number: club.datev_client_number || '',
        datev_revenue_account: club.datev_revenue_account || '2110',
        datev_bank_account: club.datev_bank_account || '1200',
        datev_fee_account: club.datev_fee_account || '',
    }

    return datevSettingsForms.value[club.id]
}

const datevExportFor = (club) => {
    const now = new Date()
    const firstDay = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().slice(0, 10)
    const today = now.toISOString().slice(0, 10)

    datevExportForms.value[club.id] ??= {
        from: firstDay,
        to: today,
    }

    return datevExportForms.value[club.id]
}

const saveDatevSettings = async () => {
    if (!selectedClub.value || financeSettingsSaving.value) return
    financeSettingsSaving.value = true
    financeActionFeedback.value = ''
    financeActionError.value = ''
    try {
        const response = await window.axios.put(
            route('api.v1.clubs.membership.datev-settings.update', selectedClub.value.id),
            datevSettingsFor(selectedClub.value),
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        financeActionFeedback.value = response.data?.message || tx('club_memberships.workspace.datev_settings_saved', 'DATEV-Einstellungen wurden gespeichert.')
    } catch (error) {
        financeActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.datev_settings_failed', 'Die DATEV-Einstellungen konnten nicht gespeichert werden.'))
    } finally {
        financeSettingsSaving.value = false
    }
}

const membershipSettingsFor = (club) => {
    membershipSettingsForms.value[club.id] ??= {
        membership_requests_enabled: Boolean(club.membership_requests_enabled),
        member_pause_requests_enabled: Boolean(club.member_pause_requests_enabled),
        member_pause_max_months: Number(club.member_pause_max_months || 1),
        membership_application_fields: Object.fromEntries((club.membership_application_fields || []).map((field) => [field.key, field.mode || 'off'])),
        membership_payment_methods: [...(club.membership_payment_methods || [])],
        membership_application_document_types: (club.membership_application_document_types || []).map((type) => ({
            value: type.value,
            labels: { ...(type.labels || {}) },
        })),
        membership_application_documents: (club.membership_application_documents || []).map((document) => ({ ...document, file: null })),
    }

    return membershipSettingsForms.value[club.id]
}

const addMembershipDocument = () => {
    const document = createMembershipDocumentRow()
    membershipSettingsFor(selectedClub.value).membership_application_documents.push(document)
    expandedDocumentId.value = document.id
}

const removeMembershipDocument = (index) => {
    membershipSettingsFor(selectedClub.value).membership_application_documents.splice(index, 1)
}

const filteredMembershipDocuments = computed(() => {
    const documents = membershipSettingsFor(selectedClub.value).membership_application_documents || []
    const search = documentSearch.value.trim().toLowerCase()

    return documents
        .map((document, index) => ({ document, index }))
        .filter(({ document }) => {
            const matchesType = documentTypeFilter.value === 'all' || document.type === documentTypeFilter.value
            const haystack = [document.title, document.description, document.file_name].filter(Boolean).join(' ').toLowerCase()
            return matchesType && (!search || haystack.includes(search))
        })
})

const toggleMembershipDocument = (id) => {
    expandedDocumentId.value = expandedDocumentId.value === id ? null : id
}

const addMembershipDocumentType = () => {
    membershipSettingsFor(selectedClub.value).membership_application_document_types.push({
        value: `custom_${Date.now()}`,
        labels: { de: '', en: '', fr: '', ar: '' },
    })
}

const removeMembershipDocumentType = (index) => {
    const types = membershipSettingsFor(selectedClub.value).membership_application_document_types
    if (types[index]?.value && ['privacy', 'statutes', 'rules', 'fees', 'sepa', 'other'].includes(types[index].value)) return
    types.splice(index, 1)
}

const saveMembershipSettings = () => {
    router.post(route('auth.club-memberships.settings.update', selectedClub.value.id), {
        ...membershipSettingsFor(selectedClub.value),
        _method: 'put',
    }, {
        forceFormData: true,
        preserveScroll: true,
    })
}

const attachMembershipDocumentFile = (document, event) => {
    const file = event.target.files?.[0] || null

    document.file = file

    if (file && !document.title) {
        document.title = file.name
    }
}

const datevExportUrl = computed(() => {
    if (!selectedClub.value) return '#'

    const params = new URLSearchParams(datevExportFor(selectedClub.value)).toString()

    return `${route('auth.club-memberships.datev-export', selectedClub.value.id)}?${params}`
})

const datevPeriodInvalid = computed(() => {
    if (!selectedClub.value) return true
    const { from, to } = datevExportFor(selectedClub.value)
    return !from || !to || from > to
})

const invoiceForm = useForm({
    title: 'Mitgliedsbeitrag',
    description: '',
    amount: '',
    billing_period_start: '',
    billing_period_end: '',
    due_date: '',
    waived: false,
    waiver_reason: '',
    mark_paid: false,
    payment_method: 'cash',
    paid_at: '',
    payment_reference: '',
    payment_notes: '',
})
const invoiceRunForm = useForm({
    run_date: new Date().toISOString().slice(0, 10),
    due_date: new Date().toISOString().slice(0, 10),
    title: 'Mitgliedsbeitrag',
})
const invoiceRunPreview = ref(null)
const invoiceRunPreviewLoading = ref(false)
const invoiceRunBlockingCount = computed(() => (invoiceRunPreview.value?.rows || [])
    .filter((row) => row.skip_reason === 'missing_recipient').length)
const paymentForm = useForm({
    amount: '',
    partial_payment: false,
    method: 'bank_transfer',
    paid_at: new Date().toISOString().slice(0, 10),
    reference: '',
    notes: '',
    idempotency_key: '',
    club_money_account_id: null,
})
const paymentOutstanding = computed(() => Number(paymentInvoice.value?.outstanding_amount ?? paymentInvoice.value?.amount ?? 0))
const paymentRemaining = computed(() => paymentForm.partial_payment
    ? Math.max(0, paymentOutstanding.value - Number(paymentForm.amount || 0))
    : 0)
const newPaymentIdempotencyKey = () => window.crypto?.randomUUID?.()
    || `web-payment-${Date.now()}-${Math.random().toString(36).slice(2)}`

const approveRequest = (request) => {
    if (processingJoinRequestIds.value.has(request.id)) return
    processingJoinRequestIds.value.add(request.id)

    router.post(route('auth.team-join-requests.approve', request.id), {
        role: 'Player',
    }, {
        preserveScroll: true,
        onFinish: () => processingJoinRequestIds.value.delete(request.id),
    })
}

const declineRequest = (request) => {
    if (processingJoinRequestIds.value.has(request.id)) return
    processingJoinRequestIds.value.add(request.id)

    router.post(route('auth.team-join-requests.decline', request.id), {}, {
        preserveScroll: true,
        onFinish: () => processingJoinRequestIds.value.delete(request.id),
    })
}

const applyMembershipManagement = (management) => {
    if (!selectedClub.value || !management || (management.club_id && Number(management.club_id) !== selectedClub.value.id)) return false
    // API responses use membership/status while the initial Inertia page uses pivot/membership_status.
    if (management.members) {
        const existing = new Map(members.value.map(member => [member.id, member]))
        management = { ...management, members: management.members.map(member => {
            if (member.pivot || !member.membership) return member
            return { ...existing.get(member.id), ...member, pivot: {
                ...member.membership, membership_status: member.membership.status,
            } }
        }) }
    }
    if (management.summary?.payment_period_cents) {
        for (const key of ['payment_period_cents', 'income_period_total', 'expense_period_total', 'finance_period_label', 'income_total', 'expense_total', 'cash_balance', 'bank_balance', 'total_balance', 'unassigned_balance']) {
            if (key in management.summary) selectedClub.value[key] = management.summary[key]
        }
    }
    Object.assign(selectedClub.value, management)
    return true
}

const decideClubRequest = async (request, decision) => {
    if (!selectedClub.value || processingClubRequestIds.value.has(request.id)) return

    processingClubRequestIds.value.add(request.id)
    membershipActionFeedback.value = ''
    membershipActionError.value = ''
    try {
        const response = await window.axios.post(
            route(`api.v1.clubs.membership-requests.${decision}`, [selectedClub.value.id, request.id]),
            {},
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.management)
        membershipActionFeedback.value = decision === 'approve'
            ? tx('club_memberships.workspace.decision_accepted', 'Anfrage angenommen.')
            : tx('club_memberships.workspace.decision_declined', 'Anfrage abgelehnt.')
    } catch (error) {
        membershipActionError.value = error.response?.data?.message
            || tx('club_memberships.workspace.request_decision_failed', 'Die Anfrage konnte nicht bearbeitet werden.')
    } finally {
        processingClubRequestIds.value.delete(request.id)
    }
}

const approveClubRequest = (request) => decideClubRequest(request, 'approve')

const declineClubRequest = (request) => decideClubRequest(request, 'decline')

const requestClubInformation = async (request) => {
    const message = window.prompt(tx('club_memberships.workspace.request_information_prompt', 'Welche Angaben oder Unterlagen fehlen?'))?.trim()
    if (!message || !selectedClub.value || processingClubRequestIds.value.has(request.id)) return

    processingClubRequestIds.value.add(request.id)
    membershipActionFeedback.value = ''
    membershipActionError.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.membership-requests.request-information', [selectedClub.value.id, request.id]),
            { message },
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.management)
        membershipActionFeedback.value = tx('club_memberships.workspace.request_information_sent', 'Rückfrage wurde gesendet.')
    } catch (error) {
        membershipActionError.value = error.response?.data?.message
            || tx('club_memberships.workspace.request_decision_failed', 'Die Anfrage konnte nicht bearbeitet werden.')
    } finally {
        processingClubRequestIds.value.delete(request.id)
    }
}

const waitlistClubRequest = async (request) => {
    const enteredNote = window.prompt(tx('club_memberships.workspace.waitlist_note_prompt', 'Optionale Notiz zur Warteliste:'))
    if (enteredNote === null) return
    const reviewNote = enteredNote.trim()
    if (!selectedClub.value || processingClubRequestIds.value.has(request.id)) return

    processingClubRequestIds.value.add(request.id)
    membershipActionFeedback.value = ''
    membershipActionError.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.membership-requests.waitlist', [selectedClub.value.id, request.id]),
            { review_note: reviewNote },
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.management)
        membershipActionFeedback.value = tx('club_memberships.workspace.request_waitlisted', 'Anfrage wurde auf die Warteliste gesetzt.')
    } catch (error) {
        membershipActionError.value = error.response?.data?.message
            || tx('club_memberships.workspace.request_decision_failed', 'Die Anfrage konnte nicht bearbeitet werden.')
    } finally {
        processingClubRequestIds.value.delete(request.id)
    }
}

const storeMembershipType = () => {
    const submittedTypeId = editingMembershipTypeId.value
    const submittedTypeName = membershipTypeForm.name.trim()
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            const savedType = submittedTypeId
                ? membershipTypes.value.find((type) => type.id === submittedTypeId)
                : [...membershipTypes.value].reverse().find((type) => type.name === submittedTypeName)

            if (savedType) {
                editMembershipType(savedType)
                return
            }

            editingMembershipTypeId.value = null
            membershipTypeMode.value = 'choose'
            membershipTypeForm.reset('name', 'slug', 'description')
        },
    }

    if (editingMembershipTypeId.value) {
        membershipTypeForm.put(route('auth.club-memberships.types.update', [selectedClub.value.id, editingMembershipTypeId.value]), options)
    } else {
        membershipTypeForm.post(route('auth.club-memberships.types.store', selectedClub.value.id), options)
    }
}

const applySolidarityMembershipTemplate = () => {
    membershipTypeMode.value = 'edit'
    editingMembershipTypeId.value = null
    membershipTypeForm.name = tx('club_memberships.workspace.solidarity_type_name', 'Solidarische Mitgliedschaft')
    membershipTypeForm.slug = 'solidarische-mitgliedschaft'
    membershipTypeForm.description = tx(
        'club_memberships.workspace.solidarity_type_description',
        'Für Mitglieder, die aus sozialen Gründen einen ermäßigten oder beitragsfreien Zugang benötigen. Die Entscheidung erfolgt vertraulich durch den Verein.',
    )
    membershipTypeForm.is_public = true
    membershipTypeForm.is_active = true
    membershipTypeForm.sort_order = membershipTypes.value.length + 1
}

const storeContributionRule = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            editingContributionRuleId.value = null
            contributionRuleForm.reset('club_policy_document_id', 'name', 'amount', 'valid_until', 'age_min', 'age_max', 'factor_operator', 'factor_value', 'tax_account', 'accounting_account', 'notes')
            contributionRuleForm.proration_policy = 'prorate_days'
            contributionRuleForm.factor_key = 'standard'
        },
    }

    if (editingContributionRuleId.value) {
        contributionRuleForm.put(route('auth.club-memberships.contribution-rules.update', [selectedClub.value.id, editingContributionRuleId.value]), options)
    } else {
        contributionRuleForm.post(route('auth.club-memberships.contribution-rules.store', selectedClub.value.id), options)
    }
}

const editMembershipType = (type) => {
    membershipTypeMode.value = 'edit'
    editingMembershipTypeId.value = type.id
    membershipTypeForm.name = type.name || ''
    membershipTypeForm.slug = type.slug || ''
    membershipTypeForm.description = type.description || ''
    membershipTypeForm.is_public = type.is_public !== false
    membershipTypeForm.is_active = type.is_active !== false
    membershipTypeForm.sort_order = type.sort_order || 0
    membershipTypeForm.application_fields = {
        ...Object.fromEntries(applicationFieldDefinitions.value.map((field) => [field.key, field.mode || 'off'])),
        ...(type.application_fields || {}),
    }
}

const removeContributionRule = async (rule) => {
    if (!selectedClub.value || !rule?.id) return

    const confirmed = await confirmDialog({
        title: tx('club_memberships.workspace.remove_rule_title', 'Beitragsregel entfernen'),
        message: tx('club_memberships.workspace.remove_rule_confirm', 'Möchtest du die Beitragsregel „{name}“ wirklich dauerhaft entfernen?', { name: rule.name }),
        confirmLabel: tx('club_memberships.workspace.remove', 'Entfernen'),
        danger: true,
    })

    if (!confirmed) return

    router.delete(route('auth.club-memberships.contribution-rules.destroy', [selectedClub.value.id, rule.id]), {
        preserveScroll: true,
        only: ['clubs', 'flash'],
        onSuccess: () => {
            if (editingContributionRuleId.value === rule.id) {
                editingContributionRuleId.value = null
                contributionRuleForm.reset()
            }
        },
    })
}

const editContributionRule = (rule) => {
    editingContributionRuleId.value = rule.id
    contributionRuleForm.club_membership_type_id = rule.club_membership_type_id || ''
    contributionRuleForm.club_policy_document_id = rule.club_policy_document_id || ''
    contributionRuleForm.name = rule.name || ''
    contributionRuleForm.valid_from = rule.valid_from || new Date().toISOString().slice(0, 10)
    contributionRuleForm.valid_until = rule.valid_until || ''
    contributionRuleForm.billing_interval = rule.billing_interval || 'monthly'
    contributionRuleForm.proration_policy = rule.proration_policy || 'prorate_days'
    contributionRuleForm.amount = rule.amount ?? ''
    contributionRuleForm.age_min = rule.age_min ?? ''
    contributionRuleForm.age_max = rule.age_max ?? ''
    contributionRuleForm.factor_key = rule.factor_key || 'standard'
    contributionRuleForm.factor_operator = rule.factor_operator || ''
    contributionRuleForm.factor_value = rule.factor_value ?? ''
    contributionRuleForm.tax_account = rule.tax_account || ''
    contributionRuleForm.accounting_account = rule.accounting_account || ''
    contributionRuleForm.is_active = rule.is_active !== false
    contributionRuleForm.notes = rule.notes || ''
}

const cancelMembershipTypeEdit = () => {
    editingMembershipTypeId.value = null
    membershipTypeMode.value = 'choose'
    membershipTypeForm.reset('name', 'slug', 'description')
    membershipTypeForm.is_public = true
    membershipTypeForm.is_active = true
    membershipTypeForm.sort_order = 0
    membershipTypeForm.application_fields = Object.fromEntries(applicationFieldDefinitions.value.map((field) => [field.key, field.mode || 'off']))
}

const startNewMembershipType = () => {
    cancelMembershipTypeEdit()
    membershipTypeMode.value = 'new'
}

const cancelContributionRuleEdit = () => {
    editingContributionRuleId.value = null
    contributionRuleForm.reset()
    contributionRuleForm.valid_from = new Date().toISOString().slice(0, 10)
    contributionRuleForm.billing_interval = 'monthly'
    contributionRuleForm.proration_policy = 'prorate_days'
    contributionRuleForm.factor_key = 'standard'
    contributionRuleForm.tax_account = ''
    contributionRuleForm.accounting_account = ''
    contributionRuleForm.is_active = true
}

const contributionRuleTypeLabel = (value) => props.contributionRuleTypes.find((type) => type.value === value)?.label || value || 'Standardbeitrag'
const contributionDiscountOperatorLabel = (value) => props.contributionDiscountOperators.find((operator) => operator.value === value)?.label || value

const normalizedMembershipTypeId = (value) => {
    const number = Number(value)

    return Number.isFinite(number) && number > 0 ? number : null
}

const localDateString = () => {
    const now = new Date()

    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
}

const contributionRuleIsCurrent = (rule) => {
    const today = localDateString()
    const validFrom = rule.valid_from ? String(rule.valid_from).slice(0, 10) : ''
    const validUntil = rule.valid_until ? String(rule.valid_until).slice(0, 10) : ''

    const factorKey = rule.factor_key || 'standard'

    return rule.is_active !== false
        && (!validFrom || validFrom <= today)
        && (!validUntil || validUntil >= today)
        && ['standard', 'base'].includes(factorKey)
}

const matchingContributionRuleForType = (typeId) => {
    const selectedTypeId = normalizedMembershipTypeId(typeId)

    return [...contributionRules.value]
        .filter(contributionRuleIsCurrent)
        .filter((rule) => {
            const ruleTypeId = normalizedMembershipTypeId(rule.club_membership_type_id)

            if (!selectedTypeId) return ruleTypeId === null

            return ruleTypeId === selectedTypeId || ruleTypeId === null
        })
        .sort((a, b) => {
            const aExact = normalizedMembershipTypeId(a.club_membership_type_id) === selectedTypeId ? 1 : 0
            const bExact = normalizedMembershipTypeId(b.club_membership_type_id) === selectedTypeId ? 1 : 0

            if (aExact !== bExact) return bExact - aExact

            const priorityDifference = Number(b.priority || 0) - Number(a.priority || 0)

            if (priorityDifference !== 0) return priorityDifference

            return String(b.valid_from || '').localeCompare(String(a.valid_from || ''))
        })[0] || null
}

const contributionRulePreviewForMember = (member) => {
    const rule = matchingContributionRuleForType(formFor(member).club_membership_type_id)

    if (!rule) return ''

    return `${tx('auto.Wird übernommen', 'Wird übernommen')}: ${formatMoney(rule.amount)} · ${intervalLabel(rule.billing_interval)}`
}

const contributionInvoiceSuggestionFor = (member) => {
    const form = member.is_external ? member : formFor(member)
    const rule = matchingContributionRuleForType(form.club_membership_type_id)
    const amount = Number(form.contribution_amount || rule?.amount || 0)
    const interval = form.contribution_interval || rule?.billing_interval || 'none'
    const periodStart = dateOnly(form.contribution_next_invoice_on) || dateOnly(form.joined_on) || dateOnly(localDateString())
    const periodEnd = addPeriod(periodStart, interval)
    const joinedOn = dateOnly(form.joined_on)
    const policy = rule?.proration_policy || 'prorate_days'
    let invoiceAmount = amount
    let description = ''

    if (joinedOn && periodEnd && joinedOn > periodStart && joinedOn <= periodEnd) {
        if (policy === 'next_period') {
            invoiceAmount = 0
            description = tx('club_memberships.workspace.invoice_next_period_hint', 'Eintritt liegt im laufenden Zeitraum. Laut Beitragsregel beginnt die Berechnung erst im nächsten Zeitraum.')
        } else if (policy === 'full_amount') {
            description = tx('club_memberships.workspace.invoice_full_amount_hint', 'Voller Betrag laut Beitragsregel.')
        }
    }

    if (policy === 'prorate_days' && periodEnd) {
        const first = joinedOn && joinedOn > periodStart ? joinedOn : periodStart
        const exit = dateOnly(form.membership_ends_on)
        const last = exit && exit <= periodEnd ? new Date(exit.getFullYear(), exit.getMonth(), exit.getDate() - 1) : periodEnd
        if (first > periodStart || last < periodEnd) {
            const days = last < first ? 0 : inclusiveDays(first, last)
            invoiceAmount = Math.round(Math.round(amount * 100) * days / inclusiveDays(periodStart, periodEnd)) / 100
            description = (manualInvoiceLabels[locale.value] || manualInvoiceLabels.en).prorated
        }
    }

    const due = new Date()
    due.setDate(due.getDate() + 14)

    return {
        amount: invoiceAmount.toFixed(2),
        billing_period_start: isoDate(periodStart),
        billing_period_end: isoDate(periodEnd),
        due_date: isoDate(due),
        description,
    }
}

const applyContributionRuleToMember = (member) => {
    const form = formFor(member)
    const rule = matchingContributionRuleForType(form.club_membership_type_id)

    if (!rule) return

    form.contribution_amount = rule.amount ?? ''
    form.contribution_interval = rule.billing_interval || 'none'
}

const activeContributionRules = computed(() => contributionRules.value.filter((rule) => rule.is_active !== false))
const selectedMemberRuleIds = ref({})
const selectedExternalRuleId = ref('')

const matchedContributionRuleId = (form) => {
    const typeId = normalizedMembershipTypeId(form.club_membership_type_id)
    const amount = Number(form.contribution_amount)
    const interval = form.contribution_interval || 'none'
    const match = activeContributionRules.value.find((rule) => {
        const ruleTypeId = normalizedMembershipTypeId(rule.club_membership_type_id)
        const typeMatches = ruleTypeId === null || ruleTypeId === typeId
        return typeMatches && Number(rule.amount) === amount && (rule.billing_interval || 'none') === interval
    })
    return match ? String(match.id) : ''
}

const applySelectedContributionRuleToMember = (member, ruleId) => {
    selectedMemberRuleIds.value[member.id] = ruleId || ''
    const rule = activeContributionRules.value.find((item) => String(item.id) === String(ruleId))
    if (!rule) return

    const form = formFor(member)
    if (rule.club_membership_type_id) {
        form.club_membership_type_id = rule.club_membership_type_id
    }
    form.contribution_amount = rule.amount ?? ''
    form.contribution_interval = rule.billing_interval || 'none'
}

const applySelectedContributionRuleToExternal = (ruleId) => {
    selectedExternalRuleId.value = ruleId || ''
    const rule = activeContributionRules.value.find((item) => String(item.id) === String(ruleId))
    if (!rule) return

    if (rule.club_membership_type_id) {
        externalMemberForm.club_membership_type_id = rule.club_membership_type_id
    }
    externalMemberForm.contribution_amount = rule.amount ?? ''
    externalMemberForm.contribution_interval = rule.billing_interval || 'none'
}

const saveMember = async (member) => {
    if (!selectedClub.value || savingMemberIds.value.has(member.id)) return

    savingMemberIds.value.add(member.id)
    membershipActionFeedback.value = ''
    membershipActionError.value = ''
    try {
        const details = { ...formFor(member) }
        delete details.role
        if (!selectedClub.value.can_edit_member_roles) delete details.roles
        const response = await window.axios.put(
            route('api.v1.clubs.members.update', [selectedClub.value.id, member.id]),
            details,
            { headers: { Accept: 'application/json' } },
        )
        if (!applyMembershipManagement(response.data?.data)) return
        const metadataEditor = Array.isArray(memberMetadataEditorRef.value)
            ? memberMetadataEditorRef.value[0]
            : memberMetadataEditorRef.value
        if (metadataEditor?.save) {
            const metadataSaved = await metadataEditor.save()
            if (!metadataSaved) return
        }
        delete memberForms.value[member.id]
        editingMemberId.value = null
        membershipActionFeedback.value = response.data?.message
            || tx('club_memberships.workspace.member_saved', 'Mitgliedsdaten wurden gespeichert.')
    } catch (error) {
        membershipActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.member_save_failed', 'Die Mitgliedsdaten konnten nicht gespeichert werden.'))
    } finally {
        savingMemberIds.value.delete(member.id)
    }
}

const generateMemberNumber = (member) => {
    router.post(route('auth.club-memberships.members.member-number', [selectedClub.value.id, member.id]), {}, {
        preserveScroll: true,
        only: ['clubs', 'flash'],
        onSuccess: () => {
            delete memberForms.value[member.id]
        },
    })
}

const generateExternalMemberNumber = (member) => {
    if (!selectedClub.value) return
    router.post(route('auth.club-memberships.external-members.member-number', [selectedClub.value.id, member.id]), {}, {
        preserveScroll: true,
        only: ['clubs', 'flash'],
    })
}

const removeMember = async (member) => {
    if (!selectedClub.value) return

    const confirmed = await confirmDialog({
        title: 'Mitglied entfernen',
        message: `Entfernung für ${member.name} einleiten? Mitglieder mit Konto bleiben bis zur Bestätigung oder für 30 Tage aufgelistet. Ein Widerspruch stoppt die Entfernung. Ohne Konto erfolgt die Entfernung sofort.`,
        confirmLabel: 'Entfernen',
        danger: true,
    })

    if (!confirmed) return

    const reason = await promptDialog({
        title: 'Grund für die Entfernung',
        message: 'Bitte gib an, warum dieses Mitglied aus dem Verein entfernt wird. Die Begründung wird gespeichert und der Person mitgeteilt.',
        inputLabel: 'Begründung',
        placeholder: 'Begründung eingeben',
        multiline: true,
        required: true,
        minLength: 3,
        minLengthMessage: tx('club_memberships.workspace.removal_reason_min', 'Mindestens 3 Zeichen.'),
        confirmLabel: 'Entfernen',
        danger: true,
    })

    if (!reason?.trim()) return

    router.delete(route('auth.club-memberships.members.destroy', [selectedClub.value.id, member.id]), {
        data: { reason: reason.trim() },
        preserveScroll: true,
        only: ['clubs', 'flash'],
    })
}

const activeInvoiceMember = ref(null)

const pausedDaysInRange = (member, startDate, endDate) => {
    if (!selectedClub.value?.member_pause_requests_enabled) return 0
    const pauses = Array.isArray(member?.pauses) ? member.pauses : []
    if (!pauses.length || !startDate || !endDate || endDate < startDate) return 0

    const clipped = []
    for (const pause of pauses) {
        const pStart = dateOnly(pause.paused_from)
        const pEnd = dateOnly(pause.paused_until)
        if (!pStart || !pEnd || pEnd < startDate || pStart > endDate) continue
        clipped.push([pStart > startDate ? pStart : startDate, pEnd < endDate ? pEnd : endDate])
    }
    if (!clipped.length) return 0

    clipped.sort((a, b) => a[0].getTime() - b[0].getTime())
    const merged = [clipped[0]]
    for (let i = 1; i < clipped.length; i += 1) {
        const prev = merged[merged.length - 1]
        const cur = clipped[i]
        const nextDay = new Date(prev[1].getFullYear(), prev[1].getMonth(), prev[1].getDate() + 1)
        if (cur[0] <= nextDay) {
            if (cur[1] > prev[1]) prev[1] = cur[1]
        } else {
            merged.push(cur)
        }
    }
    return merged.reduce((sum, [s, e]) => sum + inclusiveDays(s, e), 0)
}

const calculateAmountForPeriod = (member, startStr, endStr) => {
    const form = member.is_external ? member : formFor(member)
    const rule = matchingContributionRuleForType(form.club_membership_type_id)
    const baseAmount = Number(form.contribution_amount || rule?.amount || 0)
    const interval = form.contribution_interval || rule?.billing_interval || 'none'
    const startDate = dateOnly(startStr)
    const endDate = dateOnly(endStr)

    if (!baseAmount || !startDate || !endDate || endDate < startDate) return null
    let totalCents = 0
    if (!['monthly', 'quarterly', 'half_yearly', 'yearly'].includes(interval)) {
        totalCents = Math.round(baseAmount * 100)
    } else {
        let cursor = new Date(startDate.getFullYear(), startDate.getMonth(), startDate.getDate())
        let guard = 0
        while (cursor <= endDate && guard < 120) {
            guard += 1
            const periodEnd = addPeriod(cursor, interval)
            if (!periodEnd) break
            if (periodEnd <= endDate) {
                totalCents += Math.round(baseAmount * 100)
                cursor = new Date(periodEnd.getFullYear(), periodEnd.getMonth(), periodEnd.getDate() + 1)
            } else {
                const fullDays = inclusiveDays(cursor, periodEnd)
                const activeDays = inclusiveDays(cursor, endDate)
                if (fullDays > 0 && activeDays > 0) {
                    totalCents += Math.round(Math.round(baseAmount * 100) * activeDays / fullDays)
                }
                break
            }
        }
    }

    const totalDays = inclusiveDays(startDate, endDate)
    const pausedDays = pausedDaysInRange(member, startDate, endDate)
    let note = null
    if (pausedDays > 0 && totalDays > 0) {
        const billableDays = Math.max(0, totalDays - pausedDays)
        totalCents = Math.round(totalCents * billableDays / totalDays)
        note = `Abzüglich ${pausedDays} Pausentage (${billableDays} von ${totalDays} Tagen berechnet).`
    }

    return {
        amount: (totalCents / 100).toFixed(2),
        note,
    }
}

watch(
    () => [invoiceForm.billing_period_start, invoiceForm.billing_period_end],
    ([start, end], [prevStart, prevEnd]) => {
        if (!activeInvoiceMember.value || invoiceForm.waived) return
        if (!start || !end || (start === prevStart && end === prevEnd)) return
        if (!prevStart && !prevEnd) return
        const calculated = calculateAmountForPeriod(activeInvoiceMember.value, start, end)
        if (calculated !== null) {
            invoiceForm.amount = calculated.amount
            if (calculated.note) {
                invoiceForm.description = calculated.note
            }
        }
    },
)

const openInvoice = (member) => {
    if (invoiceForm.processing) return
    activeInvoiceMember.value = null
    invoiceForm.reset()
    invoiceForm.clearErrors()
    invoiceForm.paid_at = localDateString()
    const suggestion = contributionInvoiceSuggestionFor(member)
    invoiceMemberId.value = member.is_external ? `external-${member.id}` : member.id
    invoiceForm.title = 'Mitgliedsbeitrag'
    invoiceForm.description = suggestion.description
    invoiceForm.amount = suggestion.amount
    invoiceForm.billing_period_start = suggestion.billing_period_start
    invoiceForm.billing_period_end = suggestion.billing_period_end
    invoiceForm.due_date = suggestion.due_date
    invoiceForm.waived = false
    invoiceForm.waiver_reason = ''
    activeInvoiceMember.value = member
}

const invoiceErrorMessage = (error, fallback) => surveyErrorMessage(error, fallback)

const previewInvoiceRun = async () => {
    if (!selectedClub.value || invoiceRunPreviewLoading.value) return

    invoiceRunPreviewLoading.value = true
    invoiceActionFeedback.value = ''
    invoiceActionError.value = ''
    invoiceRunForm.clearErrors()
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.membership-invoice-runs.preview', selectedClub.value.id),
            {
                run_date: invoiceRunForm.run_date || null,
                due_date: invoiceRunForm.due_date || null,
                title: invoiceRunForm.title || null,
            },
            { headers: { Accept: 'application/json' } },
        )
        invoiceRunPreview.value = response.data?.data || null
    } catch (error) {
        const validationErrors = error.response?.data?.errors || {}
        Object.entries(validationErrors).forEach(([field, messages]) => invoiceRunForm.setError(field, messages?.[0] || String(messages)))
        invoiceActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.invoice_run_preview_failed', 'Der Rechnungslauf konnte nicht geprüft werden.'))
    } finally {
        invoiceRunPreviewLoading.value = false
    }
}

const createInvoiceRun = async () => {
    if (!selectedClub.value || invoiceRunForm.processing) return

    if (!invoiceRunPreview.value) {
        await previewInvoiceRun()
    }
    if (!invoiceRunPreview.value?.billable_count) return

    if (invoiceRunBlockingCount.value > 0) {
        const warning = tx(
            'club_memberships.workspace.invoice_run_data_warning',
            'Bei {count} Mitglied(ern) fehlen Daten, die den Rechnungsversand verhindern. Diese Personen erhalten keine Rechnung, E-Mail oder Benachrichtigung. Ergänze die E-Mail- oder SEPA-Mandatsdaten oder ändere die Zahlungsart auf Überweisung beziehungsweise Bar. Möchtest du nur die übrigen Rechnungen erstellen?',
            { count: invoiceRunBlockingCount.value },
        )
        if (!(await confirmDialog({ message: warning }))) return
    }

    invoiceRunForm.processing = true
    invoiceActionFeedback.value = ''
    invoiceActionError.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.membership-invoice-runs.store', selectedClub.value.id),
            {
                run_date: invoiceRunForm.run_date || null,
                due_date: invoiceRunForm.due_date || null,
                title: invoiceRunForm.title || null,
            },
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        const run = response.data?.invoice_run
        invoiceRunPreview.value = null
        invoiceActionFeedback.value = tx('club_memberships.workspace.invoice_run_created', '{count} Rechnung(en) wurden erstellt und benachrichtigt.', { count: run?.created_count ?? 0 })
        activeTab.value = 'invoices'
    } catch (error) {
        const validationErrors = error.response?.data?.errors || {}
        Object.entries(validationErrors).forEach(([field, messages]) => invoiceRunForm.setError(field, messages?.[0] || String(messages)))
        invoiceActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.invoice_run_failed', 'Der Rechnungslauf konnte nicht erstellt werden.'))
    } finally {
        invoiceRunForm.processing = false
    }
}

const createInvoice = async (member) => {
    if (!selectedClub.value || invoiceForm.processing) return

    invoiceForm.processing = true
    invoiceForm.clearErrors()
    invoiceActionFeedback.value = ''
    invoiceActionError.value = ''
    try {
        const invoiceUrl = member.is_external
            ? route('api.v1.clubs.external-members.invoices.store', [selectedClub.value.id, member.id])
            : route('api.v1.clubs.members.invoices.store', [selectedClub.value.id, member.id])
        const response = await window.axios.post(
            invoiceUrl,
            {
                title: invoiceForm.title,
                description: invoiceForm.description || null,
                amount: invoiceForm.amount,
                billing_period_start: invoiceForm.billing_period_start || null,
                billing_period_end: invoiceForm.billing_period_end || null,
                due_date: invoiceForm.due_date,
                waived: invoiceForm.waived,
                waiver_reason: invoiceForm.waived ? invoiceForm.waiver_reason || null : null,
                ...(invoiceForm.mark_paid ? {
                    mark_paid: true,
                    payment_method: invoiceForm.payment_method,
                    paid_at: invoiceForm.paid_at,
                    payment_reference: invoiceForm.payment_reference.trim() || null,
                    payment_notes: invoiceForm.payment_notes.trim() || null,
                } : {}),
            },
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        invoiceMemberId.value = null
        invoiceForm.reset()
        invoiceForm.title = 'Mitgliedsbeitrag'
        invoiceActionFeedback.value = response.data?.message || tx('club_memberships.workspace.invoice_created', 'Rechnung wurde erstellt.')
        activeTab.value = 'invoices'
    } catch (error) {
        const validationErrors = error.response?.data?.errors || {}
        Object.entries(validationErrors).forEach(([field, messages]) => invoiceForm.setError(field, messages?.[0] || String(messages)))
        invoiceActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.invoice_create_failed', 'Die Rechnung konnte nicht erstellt werden.'))
    } finally {
        invoiceForm.processing = false
    }
}

// The invoices tab can be opened without mounting the treasury workspace.
const paymentAccounts = ref([])
const paymentAccountsState = ref('idle')
const paymentAccountsRetry = ref(0)
const awaitingPaymentAccounts = computed(() => paymentForm.method !== 'manual' && paymentAccountsState.value !== 'ready')
watch([paymentInvoice, paymentAccountsRetry], async ([invoice], _, onCleanup) => {
    paymentAccounts.value = []
    paymentAccountsState.value = 'idle'
    if (!invoice || !selectedClub.value) return

    const request = new AbortController()
    onCleanup(() => request.abort())
    paymentAccountsState.value = 'loading'
    try {
        const response = await window.axios.get(route('api.v1.clubs.finance-workspace.index', selectedClub.value.id), {
            signal: request.signal,
        })
        if (request.signal.aborted) return
        paymentAccounts.value = (response.data.data.accounts ?? []).filter(account => account.is_active !== false)
        paymentAccountsState.value = 'ready'
    } catch {
        if (!request.signal.aborted) paymentAccountsState.value = 'error'
    }
})

const openPayment = (invoice) => {
    paymentInvoice.value = invoice
    paymentForm.amount = invoice.outstanding_amount ?? invoice.amount
    paymentForm.partial_payment = false
    paymentForm.method = 'bank_transfer'
    paymentForm.club_money_account_id = null
    paymentForm.paid_at = localDateString()
    paymentForm.reference = ''
    paymentForm.notes = ''
    paymentForm.idempotency_key = newPaymentIdempotencyKey()
    paymentForm.clearErrors()
}

const recordInvoicePayment = async () => {
    const invoice = paymentInvoice.value
    if (!invoice || !selectedClub.value || paymentForm.processing || awaitingPaymentAccounts.value) return

    const enteredAmount = Number(paymentForm.amount || 0)
    if (paymentForm.partial_payment && (enteredAmount <= 0 || enteredAmount >= paymentOutstanding.value)) {
        paymentForm.setError('amount', tx(
            'club_memberships.workspace.partial_payment_invalid',
            'Die Teilzahlung muss größer als 0 und kleiner als der offene Betrag sein.',
        ))
        return
    }
    if (paymentForm.paid_at && paymentForm.paid_at > localDateString()) {
        paymentForm.setError('paid_at', tx(
            'club_memberships.workspace.payment_date_future',
            'Das Zahlungsdatum darf nicht in der Zukunft liegen.',
        ))
        return
    }

    paymentForm.processing = true
    invoiceActionFeedback.value = ''
    invoiceActionError.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.membership-invoices.payments.store', [selectedClub.value.id, invoice.id]),
            {
                amount: paymentForm.partial_payment ? paymentForm.amount : null,
                partial_payment: paymentForm.partial_payment,
                method: paymentForm.method,
                club_money_account_id: paymentForm.club_money_account_id,
                paid_at: paymentForm.paid_at || null,
                reference: paymentForm.reference || null,
                notes: paymentForm.notes || null,
                idempotency_key: paymentForm.idempotency_key,
            },
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        paymentInvoice.value = null
        invoiceActionFeedback.value = response.data?.message || tx('club_memberships.workspace.payment_recorded', 'Zahlung wurde erfasst.')
    } catch (error) {
        const validationErrors = error.response?.data?.errors || {}
        Object.entries(validationErrors).forEach(([field, messages]) => paymentForm.setError(field, messages?.[0] || String(messages)))
        invoiceActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.payment_failed', 'Die Zahlung konnte nicht erfasst werden.'))
        if (!error.response || error.response.status >= 500) {
            router.reload({ only: ['clubs'], preserveScroll: true })
        }
    } finally {
        paymentForm.processing = false
    }
}

const requestInvoiceStatusUpdate = (invoice, status, event = null) => {
    if (event) event.target.value = invoice.status
    if (status === 'cancelled' && Number(invoice.received_amount || 0) > 0) {
        cancellationInvoice.value = invoice
        cancellationAction.value = 'credit'
        return
    }
    updateInvoiceStatus(invoice, status)
}

const confirmInvoiceCancellation = () => {
    const invoice = cancellationInvoice.value
    if (!invoice) return
    cancellationInvoice.value = null
    updateInvoiceStatus(invoice, 'cancelled', cancellationAction.value)
}

const createReplacementInvoice = async () => {
    const invoice = replacementInvoice.value
    if (!invoice || invoice.replacement_invoice_id || !selectedClub.value || processingInvoiceIds.value.has(invoice.id)) return
    replacementInvoice.value = null
    processingInvoiceIds.value.add(invoice.id)
    invoiceActionFeedback.value = ''
    invoiceActionError.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.membership-invoices.replacement.store', [selectedClub.value.id, invoice.id]),
            {},
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        invoiceActionFeedback.value = response.data?.message || tx('club_memberships.workspace.replacement_created', 'Ersatzrechnung wurde erstellt und das Mitglied wurde informiert.')
    } catch (error) {
        invoiceActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.replacement_failed', 'Die Ersatzrechnung konnte nicht erstellt werden.'))
    } finally {
        processingInvoiceIds.value.delete(invoice.id)
    }
}

const updateInvoiceStatus = async (invoice, status, selectedCancellationAction = null) => {
    if (!selectedClub.value || processingInvoiceIds.value.has(invoice.id)) return
    processingInvoiceIds.value.add(invoice.id)
    invoiceActionFeedback.value = ''
    invoiceActionError.value = ''
    try {
        const response = await window.axios.put(
            route('api.v1.clubs.membership-invoices.status.update', [selectedClub.value.id, invoice.id]),
            {
                status,
                cancellation_action: selectedCancellationAction,
            },
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        invoiceActionFeedback.value = response.data?.message || tx('club_memberships.workspace.invoice_status_updated', 'Rechnungsstatus wurde aktualisiert.')
    } catch (error) {
        invoiceActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.invoice_status_failed', 'Der Rechnungsstatus konnte nicht aktualisiert werden.'))
    } finally {
        processingInvoiceIds.value.delete(invoice.id)
    }
}

const sendReminder = async (invoice) => {
    if (!selectedClub.value || processingInvoiceIds.value.has(invoice.id)) return
    processingInvoiceIds.value.add(invoice.id)
    invoiceActionFeedback.value = ''
    invoiceActionError.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.membership-invoices.reminder.store', [selectedClub.value.id, invoice.id]),
            {},
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        invoiceActionFeedback.value = response.data?.message || tx('club_memberships.workspace.reminder_sent', 'Zahlungserinnerung wurde gesendet.')
    } catch (error) {
        invoiceActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.reminder_failed', 'Die Zahlungserinnerung konnte nicht gesendet werden.'))
    } finally {
        processingInvoiceIds.value.delete(invoice.id)
    }
}

const resetBankImportPreview = (file = null) => {
    bankImportForm.file = file
    bankImportPreview.value = null
    bankImportMapping.value = {}
    bankImportFeedback.value = ''
    bankImportForm.clearErrors()
}

const closeBankImportModal = () => {
    if (bankImportPreviewLoading.value || bankImportSubmitting.value) return
    showBankImportModal.value = false
    bankImportForm.reset()
    bankImportPreview.value = null
    bankImportMapping.value = {}
    bankImportFeedback.value = ''
}

const bankImportPayload = () => {
    const payload = new FormData()
    if (bankImportForm.file) payload.append('file', bankImportForm.file)
    if (bankImportForm.club_money_account_id) payload.append('club_money_account_id', bankImportForm.club_money_account_id)
    if (bankImportForm.auto_book_exact) payload.append('auto_book_exact', '1')
    const mapping = Object.fromEntries(Object.entries(bankImportMapping.value).filter(([, index]) => Number.isInteger(index)))
    if (Object.keys(mapping).length) payload.append('mapping', JSON.stringify(mapping))
    return payload
}

const previewBankTransactions = async () => {
    if (!selectedClub.value || !bankImportForm.file || bankImportPreviewLoading.value) return
    bankImportPreviewLoading.value = true
    bankImportForm.clearErrors()
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.bank-transactions.preview', selectedClub.value.id),
            bankImportPayload(),
            { headers: { Accept: 'application/json', 'Content-Type': 'multipart/form-data' } },
        )
        bankImportPreview.value = response.data?.data || null
        if (bankImportPreview.value?.needs_mapping) bankImportMapping.value = { ...bankImportPreview.value.mapping }
    } catch (error) {
        bankImportForm.setError('file', invoiceErrorMessage(error, tx('club_memberships.workspace.bank_preview_failed', 'Die Bankdatei konnte nicht geprüft werden.')))
    } finally {
        bankImportPreviewLoading.value = false
    }
}

const importBankTransactions = async () => {
    if (!selectedClub.value || !bankImportPreview.value?.can_import || bankImportSubmitting.value) return
    bankImportSubmitting.value = true
    bankImportForm.clearErrors()
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.bank-transactions.import', selectedClub.value.id),
            bankImportPayload(),
            { headers: { Accept: 'application/json', 'Content-Type': 'multipart/form-data' } },
        )
        applyMembershipManagement(response.data?.data)
        bankImportFeedback.value = response.data?.message || tx('club_memberships.workspace.bank_import_complete', 'Bankabgleich wurde abgeschlossen.')
        bankImportForm.reset()
        bankImportPreview.value = null
        bankImportMapping.value = {}
        showBankImportModal.value = false
    } catch (error) {
        bankImportForm.setError('file', invoiceErrorMessage(error, tx('club_memberships.workspace.bank_import_failed', 'Die Bankdatei konnte nicht importiert werden.')))
    } finally {
        bankImportSubmitting.value = false
    }
}

const confirmBankTransaction = async (transaction) => {
    if (!selectedClub.value || processingBankTransactionIds.value.has(transaction.id)) return
    processingBankTransactionIds.value.add(transaction.id)
    financeActionFeedback.value = ''
    financeActionError.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.bank-transactions.confirm', [selectedClub.value.id, transaction.id]),
            {},
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        financeActionFeedback.value = response.data?.message || tx('club_memberships.workspace.bank_transaction_booked', 'Bankumsatz wurde verbucht.')
    } catch (error) {
        financeActionError.value = invoiceErrorMessage(error, tx('club_memberships.workspace.bank_transaction_failed', 'Der Bankumsatz konnte nicht verbucht werden.'))
    } finally {
        processingBankTransactionIds.value.delete(transaction.id)
    }
}

const addEmailMember = () => {
    const invitationCount = invitationRowsToSend()
    const includeMetadata = memberMetadataCanEdit.value
        && (memberMetadataFields.value.length > 0 || memberMetadataCategories.value.length > 0)
    const payload = {
        ...emailMemberForm.value,
        members: emailMemberForm.value.members.map((row) => {
            const next = { ...row }
            if (includeMetadata) {
                next.metadata_values = Object.fromEntries(
                    memberMetadataFields.value.map((field) => [field.id, row.metadata_values?.[field.id] ?? null]),
                )
                next.metadata_category_ids = Array.isArray(row.metadata_category_ids) ? [...row.metadata_category_ids] : []
            } else {
                delete next.metadata_values
                delete next.metadata_category_ids
            }
            return next
        }),
    }

    router.post(route('auth.club-memberships.email-members.store', selectedClub.value.id), payload, {
        preserveScroll: true,
        onSuccess: () => {
            decrementInvitationLimit(selectedClub.value, invitationCount)
            emailMemberForm.value = {
                send_invitation: true,
                invitation_expires_at: '',
                members: [createEmailMemberRow()],
            }
            showAddMemberModal.value = false
        },
    })
}

const addEmailMemberRow = () => {
    emailMemberForm.value.members.push(createEmailMemberRow())
}

const removeEmailMemberRow = (index) => {
    if (emailMemberForm.value.members.length === 1) {
        emailMemberForm.value.members = [createEmailMemberRow()]
        return
    }

    emailMemberForm.value.members.splice(index, 1)
}

const invitationRowsToSend = () => {
    if (!emailMemberForm.value.send_invitation) {
        return 0
    }

    return emailMemberForm.value.members.filter((member) => String(member.email || '').trim()).length
}

const decrementInvitationLimit = (club, amount = 1) => {
    const capabilities = club?.capabilities

    if (!capabilities || capabilities.member_invitation_daily_limit === null || capabilities.member_invitation_daily_limit === undefined) {
        return
    }

    capabilities.member_invitation_usage_today = Number(capabilities.member_invitation_usage_today || 0) + amount
    capabilities.member_invitation_remaining_today = Math.max(
        0,
        Number(capabilities.member_invitation_daily_limit || 0) - capabilities.member_invitation_usage_today,
    )
}

const importMapping = ref({})
const importMappingChanged = ref(false)
const importRowLimit = ref(25)
const importErrorLimit = ref(20)
let previewRequest = null

const resetImportPreview = () => {
    previewRequest?.abort()
    previewRequest = null
    importPreviewLoading.value = false
    importPreview.value = null
    importPreviewError.value = ''
    importMapping.value = {}
    importMappingChanged.value = false
    importRowLimit.value = 25
    importErrorLimit.value = 20
}

const selectImportFile = (event) => {
    importForm.file = event.target.files?.[0] || null
    importForm.clearErrors('file')
    resetImportPreview()
}

const closeImportModal = () => {
    if (importSubmitting.value) return
    showImportModal.value = false
    importForm.reset()
    importForm.clearErrors()
    resetImportPreview()
}

watch(selectedClubId, () => {
    importOutcome.value = null
    resetImportPreview()
    showImportModal.value = false
    importForm.reset()
    importForm.clearErrors()
})

const importPayload = () => {
    const payload = new FormData()
    payload.append('file', importForm.file)
    if (importPreview.value) payload.append('mapping', JSON.stringify(importMapping.value))
    return payload
}

const previewEmailMembers = async () => {
    if (!importForm.file || !selectedClub.value || importPreviewLoading.value || importSubmitting.value) return

    const signal = (previewRequest = new AbortController()).signal
    importPreviewLoading.value = true
    importPreviewError.value = ''
    importForm.clearErrors('file')

    try {
        const response = await window.axios.post(
            route('api.v1.clubs.members.import-preview', selectedClub.value.id),
            importPayload(),
            { headers: { Accept: 'application/json' }, signal },
        )
        if (signal.aborted) return
        importPreview.value = response.data?.data || null
        importMapping.value = Object.fromEntries((importPreview.value?.mapping_fields || [])
            .map(field => [field, importPreview.value.mapping?.[field] ?? null]))
        importMappingChanged.value = false
        importRowLimit.value = 25
        importErrorLimit.value = 20
    } catch (error) {
        if (signal.aborted) return
        const fileError = error.response?.data?.errors?.file?.[0]
        importPreviewError.value = fileError
            || error.response?.data?.message
            || tx('club_memberships.workspace.preview_failed', 'Die Datei konnte nicht geprüft werden. Bitte kontrolliere Format und Inhalt.')
    } finally {
        if (!signal.aborted) importPreviewLoading.value = false
    }
}

const importEmailMembers = async () => {
    if (!importPreview.value?.can_import || !selectedClub.value || importSubmitting.value) return

    if (importMappingChanged.value || importPreviewLoading.value || !importForm.file) return
    const clubId = selectedClubId.value
    importSubmitting.value = true
    importForm.clearErrors()
    const payload = importPayload()
    payload.append('send_invitation', importForm.send_invitation ? '1' : '0')

    try {
        const response = await window.axios.post(
            route('api.v1.clubs.members.import', selectedClub.value.id),
            payload,
            { headers: { Accept: 'application/json' } },
        )
        if (clubId !== selectedClubId.value) return
        const management = response.data?.data
        if (management && typeof management === 'object') {
            Object.assign(selectedClub.value, management)
        }
        importOutcome.value = {
            message: response.data?.message || tx('club_memberships.workspace.import_complete', 'Mitglieder wurden importiert.'),
            errors: response.data?.import_report?.errors ?? importPreview.value.errors ?? [],
        }
        importForm.reset()
        showImportModal.value = false
        resetImportPreview()
    } catch (error) {
        if (clubId !== selectedClubId.value) return
        const fileError = error.response?.data?.errors?.file?.[0]
        importForm.setError('file', fileError
            || error.response?.data?.message
            || tx('club_memberships.workspace.import_failed', 'Der Import konnte nicht abgeschlossen werden.'))
    } finally {
        importSubmitting.value = false
    }
}

const inviteExternalMember = (member) => {
    router.post(route('auth.club-memberships.email-members.invite', member.id), {}, {
        preserveScroll: true,
        onSuccess: () => decrementInvitationLimit(selectedClub.value),
    })
}

const openDuplicateMerge = (member) => {
    duplicateMergeMember.value = member
    duplicateMergeForm.reset()
    duplicateMergeForm.clearErrors()
}

const closeDuplicateMerge = () => {
    if (duplicateMergeForm.processing) return
    duplicateMergeMember.value = null
    duplicateMergeForm.reset()
    duplicateMergeForm.clearErrors()
}

const mergeDuplicate = () => {
    const member = duplicateMergeMember.value
    if (!member?.duplicate_candidate || !selectedClub.value) return

    duplicateMergeForm.post(route('auth.club-memberships.external-members.merge', [
        selectedClub.value.id,
        member.id,
        member.duplicate_candidate.user_id,
    ]), {
        preserveScroll: true,
        onSuccess: closeDuplicateMerge,
    })
}

const timelineEntriesFor = (member) => {
    const subjectType = member.is_external ? 'external_member' : 'member'
    return (selectedClub.value?.member_timeline_entries || []).filter((entry) => (
        entry.subject_type === subjectType && Number(entry.subject_id) === Number(member.id)
    ))
}

const openTimeline = (member, isExternal = false) => {
    timelineMember.value = { ...member, is_external: isExternal }
    timelineForm.reset()
    timelineForm.occurred_on = new Date().toISOString().slice(0, 10)
    timelineForm.clearErrors()
}

const closeTimeline = () => {
    if (timelineForm.processing) return
    timelineMember.value = null
    timelineForm.reset()
    timelineForm.clearErrors()
}

const saveTimelineEntry = async () => {
    if (!selectedClub.value || !timelineMember.value || timelineForm.processing) return
    timelineForm.processing = true
    timelineForm.clearErrors()
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.member-timeline.store', selectedClub.value.id),
            {
                ...timelineForm.data(),
                subject_type: timelineMember.value.is_external ? 'external_member' : 'member',
                subject_id: timelineMember.value.id,
            },
            { headers: { Accept: 'application/json' } },
        )
        selectedClub.value.member_timeline_entries ??= []
        selectedClub.value.member_timeline_entries.unshift(response.data.data)
        timelineForm.reset()
        timelineForm.occurred_on = new Date().toISOString().slice(0, 10)
    } catch (error) {
        const errors = error.response?.data?.errors || {}
        Object.entries(errors).forEach(([field, messages]) => timelineForm.setError(field, Array.isArray(messages) ? messages[0] : messages))
    } finally {
        timelineForm.processing = false
    }
}

const deleteTimelineEntry = async (entry) => {
    if (!selectedClub.value || !['honor', 'anniversary', 'note'].includes(entry.type)) return
    await window.axios.delete(route('api.v1.clubs.member-timeline.destroy', [selectedClub.value.id, entry.id]), {
        headers: { Accept: 'application/json' },
    })
    selectedClub.value.member_timeline_entries = selectedClub.value.member_timeline_entries.filter((item) => item.id !== entry.id)
}

const openExternalMemberEdit = (member) => {
    externalMemberEdit.value = member
    const dateFields = ['athlete_license_valid_until', 'contribution_next_invoice_on', 'sepa_mandate_signed_on', 'joined_on', 'membership_ends_on']
    for (const field of [
        'name', 'email', 'phone', 'country', 'street', 'house_number', 'postal_code', 'city',
        'role', 'membership_status', 'club_membership_type_id',
        'family_group_key', 'contribution_payer_user_id',
        'member_number', 'athlete_license_number', 'athlete_license_valid_until',
        'contribution_amount', 'contribution_interval', 'payment_method', 'contribution_next_invoice_on',
        'sepa_iban', 'sepa_bic', 'sepa_mandate_reference', 'sepa_mandate_signed_on',
        'joined_on', 'membership_ends_on', 'membership_notes',
    ]) {
        const raw = member[field]
        if (dateFields.includes(field)) {
            externalMemberForm[field] = raw ? String(raw).slice(0, 10) : ''
        } else if (field === 'contribution_interval') {
            externalMemberForm[field] = raw || 'none'
        } else {
            externalMemberForm[field] = raw ?? ''
        }
    }
    externalMemberForm.sepa_mandate_active = Boolean(member.sepa_mandate_active)
    externalMemberForm.clearErrors()
}

const closeExternalMemberEdit = () => {
    if (externalMemberForm.processing) return
    externalMemberEdit.value = null
    externalMemberForm.reset()
    externalMemberForm.clearErrors()
}

const saveExternalMember = async () => {
    if (!selectedClub.value || !externalMemberEdit.value || externalMemberForm.processing) return
    externalMemberForm.processing = true
    externalMemberForm.clearErrors()
    try {
        const member = externalMemberEdit.value
        const formData = externalMemberForm.data()
        const response = await window.axios.put(
            route('api.v1.clubs.external-members.update', [selectedClub.value.id, member.id]),
            {
                ...member,
                ...formData,
                club_membership_type_id: formData.club_membership_type_id || null,
                family_group_key: formData.family_group_key || null,
                contribution_payer_user_id: formData.contribution_payer_user_id || null,
                member_number: formData.member_number || null,
                athlete_license_number: formData.athlete_license_number || null,
                athlete_license_valid_until: formData.athlete_license_valid_until || null,
                contribution_amount: formData.contribution_amount === '' ? null : formData.contribution_amount,
                contribution_interval: formData.contribution_interval || null,
                payment_method: formData.payment_method || null,
                contribution_next_invoice_on: formData.contribution_next_invoice_on || null,
                sepa_iban: formData.sepa_iban || null,
                sepa_bic: formData.sepa_bic || null,
                sepa_mandate_reference: formData.sepa_mandate_reference || null,
                sepa_mandate_signed_on: formData.sepa_mandate_signed_on || null,
                sepa_mandate_active: Boolean(formData.sepa_mandate_active),
                joined_on: formData.joined_on || null,
                membership_ends_on: formData.membership_ends_on || null,
                membership_notes: formData.membership_notes || null,
            },
            { headers: { Accept: 'application/json' } },
        )
        applyMembershipManagement(response.data?.data)
        if (externalMetadataEditorRef.value?.save) {
            const metadataSaved = await externalMetadataEditorRef.value.save()
            if (!metadataSaved) return
        }
        externalMemberEdit.value = null
        externalMemberForm.reset()
    } catch (error) {
        const errors = error.response?.data?.errors || {}
        Object.entries(errors).forEach(([field, messages]) => externalMemberForm.setError(field, Array.isArray(messages) ? messages[0] : messages))
    } finally {
        externalMemberForm.processing = false
    }
}

const removingExternalMemberId = ref(null)

const removeExternalMember = async (member) => {
    if (!selectedClub.value || removingExternalMemberId.value === member.id) return

    const label = member.name || member.email
    const confirmed = await confirmDialog({
        title: tx('club_memberships.workspace.remove_external_title', 'Externes Mitglied entfernen'),
        message: tx('club_memberships.workspace.remove_external_confirm', 'Möchtest du {name} wirklich aus dem Verein entfernen? Da kein Airmius-Konto verknüpft ist, erfolgt die Entfernung sofort.', { name: label }),
        confirmLabel: tx('club_memberships.workspace.remove', 'Entfernen'),
        danger: true,
    })

    if (!confirmed) return

    const reason = await promptDialog({
        title: tx('club_memberships.workspace.removal_reason_title', 'Grund für die Entfernung'),
        message: tx('club_memberships.workspace.removal_reason_external_message', 'Bitte gib an, warum dieses externe Mitglied aus dem Verein entfernt wird. Die Begründung wird im Vereinsprotokoll gespeichert.'),
        inputLabel: tx('club_memberships.workspace.removal_reason_label', 'Begründung'),
        placeholder: tx('club_memberships.workspace.removal_reason_placeholder', 'Begründung eingeben'),
        multiline: true,
        required: true,
        minLength: 3,
        minLengthMessage: tx('club_memberships.workspace.removal_reason_min', 'Mindestens 3 Zeichen.'),
        confirmLabel: tx('club_memberships.workspace.remove', 'Entfernen'),
        danger: true,
    })

    if (!reason?.trim()) return

    removingExternalMemberId.value = member.id
    try {
        const response = await window.axios.delete(
            route('api.v1.clubs.external-members.destroy', [selectedClub.value.id, member.id]),
            {
                data: { reason: reason.trim() },
                headers: { Accept: 'application/json' },
            },
        )
        applyMembershipManagement(response.data?.data)
        selection.value = selection.value.filter((item) => item !== `e${member.id}`)
        if (invoiceMemberId.value === `external-${member.id}`) {
            invoiceMemberId.value = null
        }
    } finally {
        removingExternalMemberId.value = null
    }
}
</script>

<template>
    <Head :title="isFinanceWorkspace ? tx('auto.Finanzen', 'Finanzen') : tx('auto.Mitglieder', 'Mitglieder')" />

    <div class="space-y-6">
        <div
            v-if="page.props.flash?.success"
            class="rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm font-semibold text-readable-emerald"
        >
            {{ page.props.flash.success }}
        </div>

        <div
            v-if="page.props.flash?.import_report?.total_errors"
            class="rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-primary"
        >
            <p class="font-semibold">{{ tx('club_memberships.workspace.import_error_title', 'Import-Fehlerbericht') }}</p>
            <p class="mt-1 text-secondary">
                {{ tx('club_memberships.workspace.import_error_summary', '{count} Meldungen wurden protokolliert; betroffene Datensätze wurden übersprungen.', { count: page.props.flash.import_report.total_errors }) }}
            </p>
            <ul class="mt-3 space-y-1 text-xs text-secondary">
                <li
                    v-for="error in page.props.flash.import_report.errors"
                    :key="`${error.row}-${error.email}-${error.reason}`"
                >
                    {{ tx('club_memberships.workspace.row', 'Zeile') }} {{ error.row }}<template v-if="error.email">, {{ error.email }}</template>: {{ error.reason }}
                </li>
            </ul>
        </div>

        <div
            v-if="importOutcome"
            class="rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm text-primary"
            role="status"
            aria-live="polite"
        >
            <p class="font-semibold text-readable-emerald">{{ importOutcome.message }}</p>
            <p v-if="importOutcome.errors.length" class="mt-1 text-secondary">
                {{ tx('club_memberships.workspace.import_error_summary', '{count} Meldungen wurden protokolliert; betroffene Datensätze wurden übersprungen.', { count: importOutcome.errors.length }) }}
            </p>
            <ul v-if="importOutcome.errors.length" class="mt-2 max-h-56 space-y-1 overflow-auto break-words text-xs text-secondary">
                <li v-for="error in importOutcome.errors" :key="`inline-${error.row}-${error.email}-${error.reason}`">
                    {{ tx('club_memberships.workspace.preview_error_row', 'Zeile {row}: {reason}', { row: error.row, reason: error.reason }) }}
                </li>
            </ul>
        </div>

        <div
            v-if="membershipActionFeedback"
            class="rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm font-semibold text-readable-emerald"
            role="status"
            aria-live="polite"
        >
            {{ membershipActionFeedback }}
        </div>

        <div
            v-if="membershipActionError"
            class="rounded-lg border border-error/30 bg-error/10 px-4 py-3 text-sm font-semibold text-readable-red"
            role="alert"
        >
            {{ membershipActionError }}
        </div>

        <div
            v-if="pageError"
            class="rounded-lg border border-error/30 bg-error/10 px-4 py-3 text-sm font-semibold text-readable-red"
        >
            {{ pageError }}
        </div>

        <ClubWorkspaceNav
            active="memberships"
            :description="tx('club_memberships.workspace.nav_description', 'Mitgliedschaft, Beiträge, Finanzen und Exporte.')"
        />

        <section class="surface-card overflow-hidden">
            <div class="grid gap-5 p-5 lg:grid-cols-[minmax(0,1fr)_20rem] lg:items-end">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('club_memberships.workspace.eyebrow', 'Vereinsverwaltung') }}</p>
                    <div class="mt-1 flex flex-wrap items-center gap-3">
                        <h1 class="text-2xl font-bold text-primary">
                            {{ isFinanceWorkspace ? tx('auto.Finanzen', 'Finanzen') : tx('auto.Mitglieder', 'Mitglieder') }}
                        </h1>
                        <button
                            v-if="!isFinanceWorkspace && hasFinanceSectionAccess"
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg"
                            @click="switchWorkspaceSection('finance')"
                        >
                            <i class="las la-university" aria-hidden="true"></i>
                            <span>{{ tx('auto.Zu Finanzen', 'Zu Finanzen') }}</span>
                        </button>
                        <button
                            v-else-if="isFinanceWorkspace && hasMemberSectionAccess"
                            type="button"
                            class="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg"
                            @click="switchWorkspaceSection('members')"
                        >
                            <i class="las la-users" aria-hidden="true"></i>
                            <span>{{ tx('auto.Zu Mitgliedern', 'Zu Mitgliedern') }}</span>
                        </button>
                    </div>
                    <p class="mt-2 max-w-2xl text-sm leading-6 text-secondary">
                        {{ isFinanceWorkspace
                            ? tx('auto.Kassenbuch, Rechnungen, Fälligkeiten und SEPA-/DATEV-Exporte verwalten.', 'Kassenbuch, Rechnungen, Fälligkeiten und SEPA-/DATEV-Exporte verwalten.')
                            : tx('auto.Mitglieder pflegen, Interessenten und Anfragen prüfen, Beitragsregeln und Umfragen verwalten.', 'Mitglieder pflegen, Interessenten und Anfragen prüfen, Beitragsregeln und Umfragen verwalten.') }}
                    </p>
                </div>

                <label v-if="clubs.length" class="block">
                    <span class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.active_club', 'Aktiver Verein') }}</span>
                    <select :value="selectedClubId" :disabled="switching" @change="changeClub($event, selectedClubId)" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm font-semibold text-primary">
                        <option v-if="!selectedClub" disabled :value="null">{{ chooseClub }}</option>
                        <option v-for="club in clubs" :key="club.id" :value="club.id">
                            {{ club.name }}
                        </option>
                    </select>
                </label>
            </div>
        </section>

        <section v-if="!clubs.length" class="surface-card p-8 text-center text-secondary">
            {{ tx('club_memberships.workspace.no_club', 'Du verwaltest aktuell keinen Verein.') }}
        </section>

        <template v-else-if="selectedClub">
            <section class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <div class="surface-card p-3 sm:p-4">
                    <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.active_members', 'Aktive Mitglieder') }}</div>
                    <div class="mt-2 text-xl font-bold text-primary sm:text-2xl">{{ activeMembersCount }}</div>
                    <div class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.linked_people', 'von {count} verknüpften Personen', { count: members.length }) }}</div>
                </div>
                <div class="surface-card p-3 sm:p-4">
                    <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.open', 'Offen') }}</div>
                    <div class="mt-2 text-xl font-bold text-primary sm:text-2xl">{{ formatMoney(openInvoiceTotal) }}</div>
                    <div class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.open_invoices', '{count} offene Rechnung(en)', { count: openInvoices.length }) }}</div>
                </div>
                <div class="surface-card p-3 sm:p-4">
                    <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.sepa_ready', 'SEPA bereit') }}</div>
                    <div class="mt-2 text-xl font-bold text-primary sm:text-2xl">{{ sepaReadyMembersCount }}</div>
                    <div class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.mandates', 'Mandate mit IBAN und Referenz') }}</div>
                </div>
                <div class="surface-card p-3 sm:p-4">
                    <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.recurring_contributions', 'Wiederkehrende Beiträge') }}</div>
                    <div class="mt-2 text-xl font-bold text-primary sm:text-2xl">{{ formatMoney(recurringContributionTotal) }}</div>
                    <div class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.active_rules_sum', 'Summe aktiver Beitragssätze') }}</div>
                </div>
            </section>

            <section class="surface-card overflow-hidden">
                <div class="grid gap-4 border-b border-border p-5 xl:grid-cols-[minmax(0,1fr)_auto] xl:items-center">
                    <div>
                        <p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.current_plan', 'Aktueller Vereinsplan') }}</p>
                        <h2 class="mt-1 text-xl font-semibold text-primary">{{ selectedClub.subscription?.plan?.name || 'Free' }}</h2>
                        <div class="mt-3 h-2 max-w-xl overflow-hidden rounded-full bg-inputBg">
                            <div class="h-full rounded-full bg-buttonPrimary" :style="{ width: `${memberUsagePercent}%` }"></div>
                        </div>
                        <p class="mt-2 text-xs text-secondary">
                            Mitglieder: {{ selectedClub.subscription?.member_usage || members.length }}
                            / {{ selectedClub.subscription?.member_limit || tx('club_memberships.workspace.unlimited', 'unbegrenzt') }}
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2 xl:justify-end">
                        <a
                            :href="route('auth.club-memberships.import-template')"
                            class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
                        >
                            {{ tx('club_memberships.workspace.excel_template', 'Excel-Vorlage') }}
                        </a>
                        <button
                            type="button"
                            class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!selectedClub.can_edit_members || capabilities.member_import === false"
                            :title="capabilities.member_import === false ? tx('club_memberships.workspace.import_unavailable', 'Import ist ab Starter verfügbar') : ''"
                            @click="importOutcome = null; showImportModal = true"
                        >
                            {{ tx('club_memberships.workspace.import', 'Importieren') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="!canOpenEmailMembers"
                            :title="!canOpenEmailMembers ? tx('club_memberships.workspace.external_members_unavailable', 'Externe Mitglieder sind ab Starter verfügbar') : ''"
                            @click="showAddMemberModal = true"
                        >
                            {{ tx('club_memberships.workspace.add_member', 'Mitglied hinzufügen') }}
                        </button>
                    </div>
                </div>

                <div class="custom-scrollbar flex gap-2 overflow-x-auto p-3" role="tablist" :aria-label="tx('club_memberships.workspace.sections', 'Mitgliederbereiche')">
                    <button
                        v-for="tab in visibleSectionTabs"
                        :key="tab.key"
                        type="button"
                        role="tab"
                        :aria-selected="activeTab === tab.key"
                        class="inline-flex shrink-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold transition"
                        :class="activeTab === tab.key
                            ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                            : 'border-border bg-card text-secondary hover:bg-inputBg hover:text-primary'"
                        @click="selectTab(tab.key)"
                    >
                        <i :class="tab.icon"></i>
                        <span>{{ tab.label }}</span>
                        <span v-if="tab.count !== null" class="rounded bg-black/10 px-1.5 py-0.5 text-xs">{{ tab.count }}</span>
                    </button>
                </div>
            </section>

            <section v-if="activeTab === 'surveys'" class="grid gap-6 xl:grid-cols-[minmax(0,1.4fr)_minmax(20rem,0.6fr)]">
                <div class="surface-card p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.surveys.title', 'Vereinsumfragen') }}</h2>
                            <p class="mt-1 text-sm text-secondary">{{ tx('club_memberships.surveys.intro', 'Hole Entscheidungen und Rückmeldungen direkt von euren Mitgliedern ein.') }}</p>
                        </div>
                        <button
                            type="button"
                            class="self-start rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-inputBg disabled:opacity-60"
                            :disabled="surveysLoading"
                            @click="loadSurveys"
                        >
                            {{ tx('auto.Aktualisieren', 'Aktualisieren') }}
                        </button>
                    </div>

                    <p v-if="surveysError" class="mt-4 rounded-lg border border-error/30 bg-error/10 px-4 py-3 text-sm font-semibold text-readable-red" role="alert">
                        {{ surveysError }}
                    </p>
                    <p v-if="surveysLoading" class="mt-5 text-sm text-secondary" role="status">
                        {{ tx('club_memberships.surveys.loading', 'Umfragen werden geladen …') }}
                    </p>
                    <div v-else-if="!surveys.length" class="mt-5 rounded-lg border border-dashed border-border p-6 text-center text-sm text-secondary">
                        {{ tx('club_memberships.surveys.empty', 'Noch keine Umfrage vorhanden. Erstelle rechts die erste Vereinsumfrage.') }}
                    </div>

                    <div v-else class="mt-5 space-y-4">
                        <article v-for="survey in surveys" :key="survey.id" class="rounded-xl border border-border bg-bg p-4">
                            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <h3 class="font-semibold text-primary">{{ survey.question }}</h3>
                                    <p v-if="survey.description" class="mt-1 text-sm text-secondary">{{ survey.description }}</p>
                                </div>
                                <span class="self-start rounded-full px-2.5 py-1 text-xs font-semibold" :class="survey.status === 'open' ? 'bg-success/10 text-readable-emerald' : 'bg-muted text-secondary'">
                                    {{ survey.status === 'open' ? tx('auto.Offen', 'Offen') : tx('auto.Geschlossen', 'Geschlossen') }}
                                </span>
                            </div>

                            <fieldset class="mt-4 space-y-2" :disabled="survey.status !== 'open' || Boolean(surveySavingId)">
                                <legend class="sr-only">{{ survey.question }}</legend>
                                <label
                                    v-for="option in survey.options"
                                    :key="option.id"
                                    class="flex cursor-pointer items-center justify-between gap-3 rounded-lg border border-border bg-card px-3 py-2 text-sm text-primary"
                                >
                                    <span class="flex min-w-0 items-center gap-2">
                                        <input
                                            type="radio"
                                            :name="`survey-${survey.id}`"
                                            :checked="survey.my_option_id === option.id"
                                            @change="voteSurvey(survey, option.id)"
                                        >
                                        <span class="truncate">{{ option.label }}</span>
                                    </span>
                                    <span class="shrink-0 text-xs font-semibold text-secondary">{{ option.votes }}</span>
                                </label>
                            </fieldset>

                            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-xs text-secondary">
                                <span>{{ tx('club_memberships.surveys.votes', '{count} Stimme(n)', { count: survey.votes }) }}</span>
                                <span v-if="survey.quorum">{{ tx('club_memberships.surveys.quorum', 'Quorum: {value}% · {status}', { value: survey.quorum, status: survey.quorum_reached ? tx('auto.Erreicht', 'erreicht') : tx('auto.Offen', 'offen') }) }}</span>
                                <button
                                    v-if="survey.can_close && survey.status === 'open'"
                                    type="button"
                                    class="rounded-lg border border-border px-3 py-1.5 font-semibold text-primary hover:bg-inputBg disabled:opacity-60"
                                    :disabled="Boolean(surveySavingId)"
                                    @click="closeSurvey(survey)"
                                >
                                    {{ tx('club_memberships.surveys.close', 'Umfrage schließen') }}
                                </button>
                            </div>
                        </article>
                    </div>
                </div>

                <form class="surface-card h-fit space-y-4 p-5" @submit.prevent="createSurvey">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.surveys.create_title', 'Neue Umfrage') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('club_memberships.surveys.all_members_hint', 'Die Umfrage ist für alle aktiven Vereinsmitglieder sichtbar.') }}</p>
                    </div>
                    <div>
                        <label for="club-survey-question" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Frage', 'Frage') }}</label>
                        <input id="club-survey-question" v-model="surveyForm.question" required maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </div>
                    <div>
                        <label for="club-survey-description" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Beschreibung', 'Beschreibung') }}</label>
                        <textarea id="club-survey-description" v-model="surveyForm.description" rows="3" maxlength="2000" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"></textarea>
                    </div>
                    <fieldset class="space-y-2">
                        <legend class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.surveys.answers', 'Antwortmöglichkeiten') }}</legend>
                        <div v-for="(option, index) in surveyForm.options" :key="index" class="flex gap-2">
                            <label :for="`club-survey-option-${index}`" class="sr-only">{{ tx('club_memberships.surveys.answer_number', 'Antwort {number}', { number: index + 1 }) }}</label>
                            <input :id="`club-survey-option-${index}`" v-model="surveyForm.options[index]" required maxlength="255" class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            <button v-if="surveyForm.options.length > 2" type="button" class="rounded-lg border border-border px-3 text-secondary hover:bg-inputBg" :aria-label="tx('club_memberships.surveys.remove_answer', 'Antwort entfernen')" @click="removeSurveyOption(index)">
                                <i class="las la-times" aria-hidden="true"></i>
                            </button>
                        </div>
                        <button v-if="surveyForm.options.length < 6" type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-inputBg" @click="addSurveyOption">
                            {{ tx('club_memberships.surveys.add_answer', 'Antwort hinzufügen') }}
                        </button>
                    </fieldset>
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-1">
                        <div>
                            <label for="club-survey-quorum" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.surveys.quorum_optional', 'Quorum in % (optional)') }}</label>
                            <input id="club-survey-quorum" v-model="surveyForm.quorum" type="number" min="1" max="100" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </div>
                        <div>
                            <label for="club-survey-closes-at" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.surveys.closes_at', 'Endet am (optional)') }}</label>
                            <input id="club-survey-closes-at" v-model="surveyForm.closes_at" type="datetime-local" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </div>
                    </div>
                    <button class="w-full rounded-lg bg-buttonPrimary px-4 py-2.5 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="Boolean(surveySavingId)">
                        {{ surveySavingId === 'create' ? tx('club_memberships.surveys.creating', 'Umfrage wird erstellt …') : tx('club_memberships.surveys.create', 'Umfrage erstellen') }}
                    </button>
                </form>
            </section>

            <ClubMembershipProspects v-if="activeTab === 'prospects'" :club="selectedClub" />

            <section v-if="activeTab === 'audit'" class="surface-card p-5">
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.audit_log', 'Audit Log') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('club_memberships.workspace.club_actions', '{count} Vereinsaktion(en)', { count: auditLogs.length }) }}</p>
                    </div>
                </div>

                <div class="mt-4 rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm text-primary" role="note">
                    <strong>{{ tx('club_memberships.audit.retention_title', 'Aufbewahrung: 7 Tage') }}</strong>
                    <p class="mt-1 text-secondary">{{ tx('club_memberships.audit.retention_body', 'Audit-Einträge werden sieben Tage gespeichert und danach automatisch sowie dauerhaft gelöscht.') }}</p>
                </div>

                <div class="custom-scrollbar mt-4 overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="text-xs uppercase text-secondary">
                            <tr>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.time', 'Zeit') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.action', 'Aktion') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.person', 'Person') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.details', 'Details') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="entry in auditLogs" :key="entry.id">
                                <td class="py-3 pr-4 text-secondary">{{ formatDateTime(entry.created_at) }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full bg-air-blue/15 px-2 py-1 text-xs font-semibold text-readable-accent">
                                        {{ entry.label }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-primary">{{ entry.actor?.name || '-' }}</td>
                                <td class="py-3 pr-4 text-secondary">{{ auditDetail(entry) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!auditLogs.length" class="py-6 text-sm text-secondary">{{ tx('club_memberships.empty_audit', 'Noch keine Audit-Einträge.') }}</p>
                </div>
            </section>

            <section v-if="activeTab === 'exports'" class="surface-card p-5">
                <ClubSepaBatches v-if="capabilities.sepa_export !== false" :key="selectedClub.id" :club-id="selectedClub.id" :invoices="invoices" />
                <p v-if="financeActionFeedback" class="mb-4 rounded-lg border border-success/30 bg-success/10 px-3 py-2 text-sm font-semibold text-readable-emerald" aria-live="polite">
                    {{ financeActionFeedback }}
                </p>
                <p v-if="financeActionError" class="mb-4 rounded-lg border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-readable-red" role="alert">
                    {{ financeActionError }}
                </p>
                <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div class="max-w-2xl">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.sepa_debit', 'SEPA-Lastschrift') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tx('club_memberships.workspace.sepa_intro', 'Hinterlege die Vereinsdaten und exportiere offene Rechnungen mit aktivem Mandat als SEPA-XML.') }}
                        </p>
                        <p class="mt-2 text-sm text-secondary">{{ tx('club_memberships.workspace.sepa_validation_hint', 'Für den Einzug sind eine gültige Gläubiger-ID und Vereins-IBAN erforderlich. BIC ist optional (8 oder 11 Zeichen). Ohne Kontoinhaber wird der Vereinsname verwendet. Unvollständige Entwürfe sind nicht einziehbar.') }}
                        </p>
                    </div>

                    <a
                        :href="route('auth.club-memberships.sepa-export', selectedClub.id)"
                        class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50"
                        :class="{ 'pointer-events-none opacity-50': capabilities.sepa_export === false }"
                        :title="capabilities.sepa_export === false ? tx('club_memberships.workspace.sepa_export_unavailable', 'SEPA-Export ist ab Pro verfügbar') : ''"
                    >
                        {{ tx('club_memberships.workspace.sepa_export', 'SEPA-XML exportieren') }}
                    </a>
                </div>

                <form class="mt-4 grid gap-3 sm:grid-cols-2 2xl:grid-cols-[1fr_1fr_1fr_1fr_auto]" @submit.prevent="saveSepaSettings">
                    <div>
                        <label for="club-export-sepa-creditor-id" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.creditor_id', 'Gläubiger-ID') }}</label>
                        <input id="club-export-sepa-creditor-id" v-model="sepaSettingsFor(selectedClub).sepa_creditor_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="DE98ZZZ09999999999">
                    </div>
                    <div>
                        <label for="club-export-sepa-account-holder" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.account_holder', 'Kontoinhaber') }}</label>
                        <input id="club-export-sepa-account-holder" v-model="sepaSettingsFor(selectedClub).sepa_account_holder" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="Name laut Bankkonto">
                    </div>
                    <div>
                        <label for="club-export-sepa-iban" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.club_iban', 'Vereins-IBAN') }}</label>
                        <input id="club-export-sepa-iban" v-model="sepaSettingsFor(selectedClub).sepa_iban" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="DE...">
                    </div>
                    <div>
                        <label for="club-export-sepa-bic" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.bic_optional', 'BIC optional') }}</label>
                        <input id="club-export-sepa-bic" v-model="sepaSettingsFor(selectedClub).sepa_bic" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="GENODE...">
                    </div>
                    <div class="flex items-end">
                        <button
                            class="w-full rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="capabilities.sepa_export === false || financeSettingsSaving"
                            :title="capabilities.sepa_export === false ? tx('club_memberships.workspace.sepa_export_unavailable', 'SEPA-Export ist ab Pro verfügbar') : ''"
                        >
                            {{ tx('club_memberships.workspace.save', 'Speichern') }}
                        </button>
                    </div>
                </form>
            </section>

            <Modal :show="Boolean(duplicateMergeMember)" max-width="lg" @close="closeDuplicateMerge">
                <form v-if="duplicateMergeMember" class="space-y-4 p-6" @submit.prevent="mergeDuplicate">
                    <div>
                        <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.merge_duplicate_title', 'Dublette kontrolliert zusammenführen') }}</h2>
                        <p class="mt-2 text-sm text-secondary">
                            {{ duplicateMergeMember.name || duplicateMergeMember.email }} → {{ duplicateMergeMember.duplicate_candidate.name }}
                        </p>
                    </div>

                    <fieldset class="space-y-2">
                        <legend class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.conflict_resolution', 'Umgang mit abweichenden Daten') }}</legend>
                        <label class="flex items-start gap-3 rounded-lg border border-border p-3 text-sm text-primary">
                            <input v-model="duplicateMergeForm.resolution" type="radio" value="keep_registered" class="mt-1">
                            <span><strong class="block">{{ tx('club_memberships.workspace.keep_registered', 'Bestehende Akte bevorzugen') }}</strong>{{ tx('club_memberships.workspace.keep_registered_hint', 'Nur bisher leere Felder werden aus der externen Akte ergänzt.') }}</span>
                        </label>
                        <label class="flex items-start gap-3 rounded-lg border border-border p-3 text-sm text-primary">
                            <input v-model="duplicateMergeForm.resolution" type="radio" value="use_external" class="mt-1">
                            <span><strong class="block">{{ tx('club_memberships.workspace.use_external', 'Externe Fachdaten übernehmen') }}</strong>{{ tx('club_memberships.workspace.use_external_hint', 'Mitgliedschafts- und Beitragsdaten werden übernommen; Rollen und Rechte bleiben unverändert.') }}</span>
                        </label>
                    </fieldset>

                    <div>
                        <label for="duplicate-confirm-email" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.confirm_external_email', 'Externe E-Mail zur Bestätigung eingeben') }}</label>
                        <input id="duplicate-confirm-email" v-model.trim="duplicateMergeForm.confirm_email" type="email" required autocomplete="off" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="duplicateMergeMember.email">
                        <p v-if="duplicateMergeForm.errors.target_user_id" class="mt-1 text-sm text-readable-red">{{ duplicateMergeForm.errors.target_user_id }}</p>
                        <p v-if="duplicateMergeForm.errors.member_number" class="mt-1 text-sm text-readable-red">{{ duplicateMergeForm.errors.member_number }}</p>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" :disabled="duplicateMergeForm.processing" @click="closeDuplicateMerge">{{ tx('auto.Abbrechen', 'Abbrechen') }}</button>
                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="duplicateMergeForm.processing">{{ tx('club_memberships.workspace.merge_now', 'Jetzt zusammenführen') }}</button>
                    </div>
                </form>
            </Modal>

            <Modal :show="Boolean(timelineMember)" max-width="2xl" @close="closeTimeline">
                <div v-if="timelineMember" class="space-y-5 p-6">
                    <div>
                        <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.timeline_title', 'Mitgliedschaftsverlauf') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ timelineMember.name || timelineMember.email }}</p>
                    </div>
                    <div class="max-h-72 space-y-2 overflow-y-auto">
                        <article v-for="entry in timelineEntriesFor(timelineMember)" :key="entry.id" class="rounded-lg border border-border bg-bg p-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="text-xs font-semibold uppercase text-secondary">{{ formatDate(entry.occurred_on) }} · {{ tx(`club_memberships.workspace.timeline_type_${entry.type}`, entry.type) }}</p>
                                    <h3 class="mt-1 font-semibold text-primary">{{ entry.title }}</h3>
                                    <p v-if="entry.created_by?.name" class="text-xs text-secondary">{{ entry.created_by.name }}</p>
                                    <p v-if="entry.description" class="mt-1 text-sm text-secondary">{{ entry.description }}</p>
                                    <p v-if="entry.from_value !== null || entry.to_value !== null" class="mt-1 text-xs text-secondary">{{ entry.from_value || '–' }} → {{ entry.to_value || '–' }}</p>
                                </div>
                                <button v-if="['honor', 'anniversary', 'note'].includes(entry.type)" type="button" class="text-xs font-semibold text-readable-red" @click="deleteTimelineEntry(entry)">{{ tx('auto.Löschen', 'Löschen') }}</button>
                            </div>
                        </article>
                        <p v-if="!timelineEntriesFor(timelineMember).length" class="text-sm text-secondary">{{ tx('club_memberships.workspace.timeline_empty', 'Noch keine Verlaufseinträge.') }}</p>
                    </div>
                    <form class="grid gap-3 rounded-xl border border-border bg-bg p-4 md:grid-cols-2" @submit.prevent="saveTimelineEntry">
                        <div>
                            <label class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.timeline_type', 'Art') }}</label>
                            <select v-model="timelineForm.type" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <option value="honor">{{ tx('club_memberships.workspace.timeline_type_honor', 'Ehrung') }}</option>
                                <option value="anniversary">{{ tx('club_memberships.workspace.timeline_type_anniversary', 'Jubiläum') }}</option>
                                <option value="note">{{ tx('club_memberships.workspace.timeline_type_note', 'Verlaufsnotiz') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Datum', 'Datum') }}</label>
                            <input v-model="timelineForm.occurred_on" type="date" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </div>
                        <div class="md:col-span-2">
                            <label class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Titel', 'Titel') }}</label>
                            <input v-model.trim="timelineForm.title" required maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            <p v-if="timelineForm.errors.title" class="mt-1 text-sm text-readable-red">{{ timelineForm.errors.title }}</p>
                        </div>
                        <div class="md:col-span-2">
                            <label class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Beschreibung', 'Beschreibung') }}</label>
                            <textarea v-model.trim="timelineForm.description" rows="3" maxlength="2000" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"></textarea>
                        </div>
                        <div class="flex justify-end gap-2 md:col-span-2">
                            <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="closeTimeline">{{ tx('auto.Schließen', 'Schließen') }}</button>
                            <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="timelineForm.processing">{{ tx('auto.Speichern', 'Speichern') }}</button>
                        </div>
                    </form>
                </div>
            </Modal>

            <Modal :show="Boolean(externalMemberEdit)" max-width="2xl" @close="closeExternalMemberEdit">
                <div v-if="externalMemberEdit" class="max-h-[85vh] overflow-y-auto">
                <form class="space-y-5 p-6" @submit.prevent="saveExternalMember">
                    <div>
                        <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.external_record', 'Externe Personenakte bearbeiten') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('club_memberships.workspace.external_record_hint', 'Kontaktdaten und Mitgliedschaft bleiben auch ohne Airmius-Konto vollständig pflegbar.') }}</p>
                    </div>
                    <div class="grid gap-3 md:grid-cols-2">
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.name', 'Name') }}
                            <input v-model.trim="externalMemberForm.name" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.email', 'E-Mail') }}
                            <input v-model.trim="externalMemberForm.email" type="email" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                            <span v-if="externalMemberForm.errors.email" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.email }}</span>
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.Telefon', 'Telefon') }}
                            <input v-model.trim="externalMemberForm.phone" maxlength="40" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.membership_type', 'Mitgliedschaftstyp') }}
                            <select v-model="externalMemberForm.club_membership_type_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <option value="">{{ tx('auto.Kein Typ', 'Kein Typ') }}</option>
                                <option v-for="type in membershipTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                            </select>
                        </label>
                        <label v-if="activeContributionRules.length" class="text-sm text-primary">{{ tx('club_memberships.workspace.apply_contribution_rule', 'Beitragsregel übernehmen') }}
                            <select
                                :value="selectedExternalRuleId || matchedContributionRuleId(externalMemberForm)"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"
                                @change="applySelectedContributionRuleToExternal($event.target.value)"
                            >
                                <option value="">{{ tx('club_memberships.workspace.select_contribution_rule', 'Regel auswählen …') }}</option>
                                <option v-for="rule in activeContributionRules" :key="rule.id" :value="String(rule.id)">
                                    {{ rule.name }} · {{ formatMoney(rule.amount) }} / {{ intervalLabel(rule.billing_interval) }}
                                </option>
                            </select>
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.Status', 'Status') }}
                            <select v-model="externalMemberForm.membership_status" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <option v-for="status in membershipStatuses" :key="status" :value="status">{{ statusLabel(status) }}</option>
                            </select>
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.club_role', 'Vereinsrolle') }}
                            <select v-model="externalMemberForm.role" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <option v-for="role in clubRoles" :key="role.value" :value="role.value">{{ role.label }}</option>
                            </select>
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.joined', 'Eintritt') }}
                            <input v-model="externalMemberForm.joined_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                            <span v-if="externalMemberForm.errors.joined_on" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.joined_on }}</span>
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.Ende der Mitgliedschaft', 'Ende der Mitgliedschaft') }}
                            <input v-model="externalMemberForm.membership_ends_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                            <span v-if="externalMemberForm.errors.membership_ends_on" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.membership_ends_on }}</span>
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.Mitgliedsnummer', 'Mitgliedsnummer') }}
                            <input v-model.trim="externalMemberForm.member_number" maxlength="80" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                            <span v-if="externalMemberForm.errors.member_number" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.member_number }}</span>
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.license', 'Lizenznummer') }}
                            <input v-model.trim="externalMemberForm.athlete_license_number" maxlength="120" :placeholder="tx('auto.z. B. Spielerpass- oder Verbandsnummer', 'z. B. Spielerpass- oder Verbandsnummer')" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.Lizenz gültig bis', 'Lizenz gültig bis') }}
                            <input v-model="externalMemberForm.athlete_license_valid_until" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.household', 'Familie / Haushalt') }}
                            <input v-model.trim="externalMemberForm.family_group_key" maxlength="80" :placeholder="tx('club_memberships.workspace.household_placeholder', 'z. B. Familie-Mustermann')" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                            <span v-if="externalMemberForm.errors.family_group_key" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.family_group_key }}</span>
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.contribution_payer', 'Beitragszahler') }}
                            <select v-model="externalMemberForm.contribution_payer_user_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <option value="">{{ tx('club_memberships.workspace.pays_self', 'Mitglied zahlt selbst') }}</option>
                                <option v-for="payer in selectedClub.members" :key="payer.id" :value="payer.id">
                                    {{ payer.name }} · {{ payer.email }}
                                </option>
                            </select>
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.contribution', 'Beitrag') }}
                            <input v-model="externalMemberForm.contribution_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.interval_label', 'Intervall') }}
                            <select v-model="externalMemberForm.contribution_interval" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <option v-for="interval in contributionIntervals" :key="interval" :value="interval">{{ intervalLabel(interval) }}</option>
                            </select>
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.payment_method_label', 'Zahlmethode') }}
                            <select
                                v-model="externalMemberForm.payment_method"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"
                                @change="externalMemberForm.sepa_mandate_active = externalMemberForm.payment_method === 'sepa_debit'"
                            >
                                <option value="">{{ tx('auto.Offen', 'Offen') }}</option>
                                <option v-for="method in selectedClub.membership_payment_method_options" :key="method.value" :value="method.value">{{ method.label }}</option>
                            </select>
                        </label>
                        <label class="text-sm text-primary">{{ tx('club_memberships.workspace.next_invoice', 'Nächste automatische Rechnung') }}
                            <input v-model="externalMemberForm.contribution_next_invoice_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <template v-if="externalMemberForm.payment_method === 'sepa_debit'">
                            <p class="text-xs text-secondary md:col-span-2">{{ tx('club_memberships.workspace.sepa_payer_hint', 'Nur mit unterschriebenem Mandat aktivieren. Referenz: maximal 35 SEPA-Zeichen, je Zahlungspflichtigem eindeutig. Das Mandatsdatum darf nicht in der Zukunft liegen. Bei abweichendem Beitragszahler werden dessen Name und Mandat für seine Rechnung verwendet.') }}</p>
                            <label class="text-sm text-primary">{{ tx('club_memberships.workspace.sepa_iban', 'SEPA IBAN') }}
                                <input v-model.trim="externalMemberForm.sepa_iban" placeholder="DE..." class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <span v-if="externalMemberForm.errors.sepa_iban" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.sepa_iban }}</span>
                            </label>
                            <label class="text-sm text-primary">{{ tx('club_memberships.workspace.sepa_bic', 'SEPA BIC optional') }}
                                <input v-model.trim="externalMemberForm.sepa_bic" placeholder="GENODE..." class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <span v-if="externalMemberForm.errors.sepa_bic" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.sepa_bic }}</span>
                            </label>
                            <label class="text-sm text-primary">{{ tx('club_memberships.workspace.mandate_reference', 'Mandatsreferenz') }}
                                <input v-model.trim="externalMemberForm.sepa_mandate_reference" placeholder="MANDAT-1001" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <span v-if="externalMemberForm.errors.sepa_mandate_reference" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.sepa_mandate_reference }}</span>
                            </label>
                            <label class="text-sm text-primary">{{ tx('club_memberships.workspace.mandate_date', 'Mandatsdatum') }}
                                <input v-model="externalMemberForm.sepa_mandate_signed_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <span v-if="externalMemberForm.errors.sepa_mandate_signed_on" class="mt-1 block text-xs text-readable-red">{{ externalMemberForm.errors.sepa_mandate_signed_on }}</span>
                            </label>
                            <label class="flex items-center gap-2 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary md:col-span-2">
                                <input v-model="externalMemberForm.sepa_mandate_active" type="checkbox" class="rounded border-border bg-bg">
                                {{ tx('auto.SEPA-Mandat aktiv', 'SEPA-Mandat aktiv') }}
                            </label>
                        </template>
                        <label class="text-sm text-primary md:col-span-2">{{ tx('auto.Straße', 'Straße') }}
                            <div class="mt-1 grid grid-cols-[1fr_8rem] gap-2">
                                <input v-model.trim="externalMemberForm.street" maxlength="255" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                                <input v-model.trim="externalMemberForm.house_number" maxlength="40" :placeholder="tx('auto.Hausnummer', 'Hausnummer')" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                            </div>
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.PLZ', 'PLZ') }}
                            <input v-model.trim="externalMemberForm.postal_code" maxlength="30" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.Ort', 'Ort') }}
                            <input v-model.trim="externalMemberForm.city" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                        </label>
                        <label class="text-sm text-primary">{{ tx('auto.Land', 'Land') }}
                            <input v-model.trim="externalMemberForm.country" maxlength="2" placeholder="DE" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 uppercase">
                        </label>
                        <label class="text-sm text-primary md:col-span-2">{{ tx('auto.Notiz', 'Notiz') }}
                            <textarea v-model="externalMemberForm.membership_notes" rows="3" maxlength="2000" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></textarea>
                        </label>
                    </div>
                    <ClubMetadataSubjectEditor v-if="selectedClub.can_view_metadata" ref="externalMetadataEditorRef" direct embedded :club-id="selectedClub.id" subject-type="external_member" :subject-id="externalMemberEdit.id" :subject-label="externalMemberEdit.name || externalMemberEdit.email" />
                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" :disabled="externalMemberForm.processing" @click="closeExternalMemberEdit">{{ tx('auto.Abbrechen', 'Abbrechen') }}</button>
                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="externalMemberForm.processing">{{ tx('auto.Speichern', 'Speichern') }}</button>
                    </div>
                </form>
                </div>
            </Modal>

            <section v-if="activeTab === 'requests'" class="surface-card p-5">
                <div class="flex items-center justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.requests_title', 'Offene Beitrittsanfragen') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tx('club_memberships.workspace.requests_intro', 'Personen treten erst nach Annahme dem Team und Verein bei.') }}
                        </p>
                    </div>
                </div>

                <div class="mt-4 space-y-3">
                    <article v-for="request in clubRequests" :key="`club-${request.id}`" class="rounded-lg border border-air-blue/30 bg-air-blue/5 p-4">
                        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p class="font-semibold text-primary">{{ request.user.name }}</p>
                                <p class="text-sm text-secondary">
                                    {{ request.user.email }}
                                    <span v-if="request.type === 'pause'">{{ tx('club_memberships.workspace.pause_request', 'möchte die Mitgliedschaft pausieren') }}</span>
                                    <span v-else-if="request.type === 'termination'">{{ tx('club_memberships.workspace.termination_request', 'beantragt den Austritt') }}<template v-if="request.requested_termination_on"> · {{ formatDate(request.requested_termination_on + 'T12:00:00') }}</template></span>
                                    <span v-else-if="request.type === 'membership_change'">{{ tx('club_memberships.workspace.change_request', 'beantragt eine Änderung der Mitgliedschaft') }}</span>
                                    <span v-else-if="request.type === 'removal_objection'">{{ tx('club_memberships.workspace.removal_objection', 'widerspricht der Entfernung aus dem Verein') }}</span>
                                    <span v-else>{{ tx('club_memberships.workspace.wants_membership', 'möchte Vereinsmitglied werden') }}</span>
                                </p>
                                <p v-if="request.membership_type" class="mt-1 text-xs text-secondary">
                                    {{ tx('club_memberships.workspace.type', 'Typ') }}: {{ request.membership_type.name }} · {{ tx('club_memberships.workspace.preview', 'Vorschau') }} {{ formatMoney(request.preview_amount) }} / {{ intervalLabel(request.preview_interval) }}
                                </p>
                                <p v-if="request.requested_pause_from" class="mt-1 text-xs text-secondary">
                                    {{ tx('club_memberships.workspace.pause', 'Pause') }}: {{ formatDate(request.requested_pause_from) }} {{ tx('club_memberships.workspace.until', 'bis') }} {{ formatDate(request.requested_pause_until) }}
                                </p>
                                <p v-if="request.message" class="mt-2 text-sm text-secondary">{{ request.message }}</p>
                                <p v-if="request.status === 'information_requested'" class="mt-2 rounded-lg border border-warning/40 bg-warning/10 p-2 text-sm text-primary">
                                    <span class="font-semibold">{{ tx('club_memberships.workspace.information_requested', 'Rückfrage gesendet') }}:</span>
                                    {{ request.information_request_message }}
                                </p>
                                <p v-if="request.status === 'waitlisted'" class="mt-2 rounded-lg border border-border bg-muted p-2 text-sm text-secondary">
                                    {{ tx('club_memberships.workspace.waitlisted', 'Auf Warteliste') }}<span v-if="request.review_note"> · {{ request.review_note }}</span>
                                </p>
                                <p v-if="request.applicant_response_message" class="mt-2 rounded-lg border border-success/30 bg-success/5 p-2 text-sm text-secondary">
                                    <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.applicant_response', 'Antwort') }}:</span>
                                    {{ request.applicant_response_message }}
                                </p>
                                <div v-if="request.application_data && Object.keys(request.application_data).length" class="mt-3 grid gap-2 rounded-lg border border-border bg-bg p-3 text-xs text-secondary md:grid-cols-2">
                                    <p v-for="(value, key) in request.application_data" :key="key">
                                        <span class="font-semibold text-primary">{{ requestDataLabel(key) }}:</span>
                                        {{ requestDataValue(key, value) }}
                                    </p>
                                </div>
                                <div v-if="request.accepted_documents?.length" class="mt-3 rounded-lg border border-border bg-bg p-3 text-xs text-secondary">
                                    <p class="font-semibold text-primary">{{ tx('club_memberships.workspace.confirmed_documents', 'Bestätigte Dokumente') }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <a
                                            v-for="document in request.accepted_documents"
                                            :key="document.id"
                                            :href="document.url || '#'"
                                            target="_blank"
                                            rel="noreferrer"
                                            class="rounded-full bg-muted px-2 py-1 text-secondary hover:text-primary"
                                        >
                                            {{ document.title }}
                                        </a>
                                    </div>
                                </div>
                                <div v-if="request.preferred_payment_method || request.requested_billing_interval" class="mt-2 flex flex-wrap gap-2 text-xs">
                                    <span v-if="request.preferred_payment_method" class="rounded-full bg-muted px-2 py-1 text-secondary">
                                        {{ tx('club_memberships.workspace.payment_method', 'Zahlmethode') }}: {{ paymentMethodLabel(request.preferred_payment_method) }}
                                    </span>
                                    <span v-if="request.requested_billing_interval" class="rounded-full bg-muted px-2 py-1 text-secondary">
                                        {{ tx('club_memberships.workspace.interval', 'Intervall') }}: {{ intervalLabel(request.requested_billing_interval) }}
                                    </span>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button v-if="request.status !== 'information_requested'" type="button" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-wait disabled:opacity-60" :disabled="processingClubRequestIds.has(request.id)" @click="approveClubRequest(request)">
                                    {{ processingClubRequestIds.has(request.id) ? tx('auto.Wird gespeichert …', 'Wird gespeichert …') : tx('club_memberships.workspace.accept', 'Annehmen') }}
                                </button>
                                <button v-if="request.type === 'membership' && (request.status === 'pending' || request.status === 'waitlisted')" type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:cursor-wait disabled:opacity-60" :disabled="processingClubRequestIds.has(request.id)" @click="requestClubInformation(request)">
                                    {{ tx('club_memberships.workspace.request_information', 'Angaben nachfordern') }}
                                </button>
                                <button v-if="request.type === 'membership' && request.status === 'pending'" type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:cursor-wait disabled:opacity-60" :disabled="processingClubRequestIds.has(request.id)" @click="waitlistClubRequest(request)">
                                    {{ tx('club_memberships.workspace.waitlist', 'Warteliste') }}
                                </button>
                                <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:cursor-wait disabled:opacity-60" :disabled="processingClubRequestIds.has(request.id)" @click="declineClubRequest(request)">
                                    {{ tx('club_memberships.workspace.decline', 'Ablehnen') }}
                                </button>
                            </div>
                        </div>
                    </article>

                    <article v-for="request in pendingRequests" :key="request.id" class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p class="font-semibold text-primary">{{ request.user.name }}</p>
                                <p class="text-sm text-secondary">
                                    {{ request.user.email }} {{ tx('club_memberships.workspace.team_join_request', 'möchte zu {team}', { team: request.team.name }) }}
                                </p>
                            </div>

                            <div class="flex gap-2">
                                <button
                                    type="button"
                                    class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60"
                                    :disabled="processingJoinRequestIds.has(request.id)"
                                    @click="approveRequest(request)"
                                >
                                    {{ tx('club_memberships.workspace.accept', 'Annehmen') }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:opacity-60"
                                    :disabled="processingJoinRequestIds.has(request.id)"
                                    @click="declineRequest(request)"
                                >
                                    {{ tx('club_memberships.workspace.decline', 'Ablehnen') }}
                                </button>
                            </div>
                        </div>
                    </article>

                    <p v-if="!pendingRequests.length && !clubRequests.length" class="rounded-lg border border-border bg-bg p-4 text-sm text-secondary">
                        {{ tx('club_memberships.workspace.no_requests', 'Keine offenen Anfragen.') }}
                    </p>
                </div>
            </section>

            <section v-if="activeTab === 'rules'" class="space-y-6">
                <section class="surface-card overflow-hidden">
                    <div class="border-b border-border bg-gradient-to-r from-buttonPrimary/10 to-transparent p-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ tx('club_memberships.workspace.wizard_title', 'Beitrittsregeln einrichten') }}</p>
                                <h2 class="mt-1 text-xl font-bold text-primary">{{ rulesWizardSteps[rulesWizardStep].label }}</h2>
                                <p class="mt-1 max-w-2xl text-sm leading-6 text-secondary">{{ rulesWizardSteps[rulesWizardStep].hint }}</p>
                            </div>
                            <div class="flex shrink-0 items-center gap-3">
                                <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-secondary hover:bg-inputBg" @click="cancelRulesWizard">
                                    {{ tx('club_memberships.workspace.wizard_cancel', 'Abbrechen') }}
                                </button>
                                <span class="rounded-full bg-buttonPrimary/15 px-3 py-1.5 text-xs font-bold text-readable-accent">
                                    {{ tx('club_memberships.workspace.wizard_step', 'Schritt') }} {{ rulesWizardStep + 1 }} / {{ rulesWizardSteps.length }}
                                </span>
                            </div>
                        </div>
                        <div class="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                            <button
                                v-for="(step, index) in rulesWizardSteps"
                                :key="step.key"
                                type="button"
                                class="group min-h-11 rounded-lg p-2 text-left"
                                :aria-current="index === rulesWizardStep ? 'step' : undefined"
                                @click="rulesWizardStep = index"
                            >
                                <div class="h-1.5 rounded-full transition" :class="index <= rulesWizardStep ? 'bg-buttonPrimary' : 'bg-inputBg'"></div>
                                <div class="mt-2 break-words text-xs font-semibold text-secondary">{{ index + 1 }}. {{ step.label }}</div>
                            </button>
                        </div>
                    </div>
                    <div class="flex items-center gap-3 p-4 text-sm text-secondary">
                        <i class="las la-lightbulb text-lg text-readable-amber"></i>
                        <span>{{ tx('club_memberships.workspace.wizard_intro', 'Du kannst jederzeit zurückgehen. Deine Eingaben bleiben erhalten, bis du am Ende speicherst.') }}</span>
                    </div>
                </section>

                <div
                    class="grid gap-6"
                    :class="rulesWizardStep === 2 ? 'xl:grid-cols-[minmax(0,1fr)_24rem]' : 'xl:grid-cols-1'"
                >
                <div class="space-y-6">
                    <section v-if="rulesWizardStep >= 3" class="surface-card p-5">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.online_requests', 'Online-Anfragen') }}</h2>
                        <form class="mt-4" @submit.prevent="saveMembershipSettings">
                            <div class="grid gap-3 md:grid-cols-3">
                            <label v-show="rulesWizardStep === 3" class="flex items-start gap-3 rounded-lg border border-border bg-bg p-3 text-sm text-primary">
                                <input v-model="membershipSettingsFor(selectedClub).membership_requests_enabled" type="checkbox" class="mt-1 rounded border-border bg-inputBg">
                                <span>
                                    <span class="block font-semibold">{{ tx('club_memberships.workspace.member_requests_enabled', 'Mitgliedsanfragen erlauben') }}</span>
                                    <span class="block text-secondary">{{ tx('club_memberships.workspace.member_requests_hint', 'Interessenten sehen die Beitragstypen und können eine Anfrage stellen.') }}</span>
                                </span>
                            </label>
                            <label v-show="rulesWizardStep === 3" class="flex items-start gap-3 rounded-lg border border-border bg-bg p-3 text-sm text-primary">
                                <input v-model="membershipSettingsFor(selectedClub).member_pause_requests_enabled" type="checkbox" class="mt-1 rounded border-border bg-inputBg">
                                <span>
                                    <span class="block font-semibold">{{ tx('club_memberships.workspace.pause_requests_enabled', 'Pausen-Anfragen erlauben') }}</span>
                                    <span class="block text-secondary">{{ tx('club_memberships.workspace.pause_requests_hint', 'Mitglieder können eine Pause beantragen; der Verein entscheidet.') }}</span>
                                </span>
                            </label>
                            <label v-show="rulesWizardStep === 3 && membershipSettingsFor(selectedClub).member_pause_requests_enabled" class="rounded-lg border border-border bg-bg p-3 text-sm text-primary">
                                <span class="block font-semibold">{{ tx('club_memberships.workspace.pause_max_months', 'Maximale Pausendauer') }}</span>
                                <span class="block text-secondary">{{ tx('club_memberships.workspace.pause_max_months_hint', 'Der Verein genehmigt oder lehnt jede Anfrage ab. Erlaubt sind 1 bis 6 Monate.') }}</span>
                                <select v-model.number="membershipSettingsFor(selectedClub).member_pause_max_months" class="mt-2 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary">
                                    <option v-for="months in 6" :key="months" :value="months">{{ months }} {{ months === 1 ? 'Monat' : 'Monate' }}</option>
                                </select>
                            </label>
                            <div v-show="rulesWizardStep === 4" class="rounded-lg border border-border bg-bg p-3 md:col-span-3">
                                <p class="text-sm font-semibold text-primary">{{ tx('club_memberships.workspace.allowed_payment_methods', 'Erlaubte Zahlmethoden') }}</p>
                                <div class="mt-3 flex flex-wrap gap-3">
                                    <label
                                        v-for="method in selectedClub.membership_payment_method_options"
                                        :key="method.value"
                                        class="flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm text-primary"
                                    >
                                        <input v-model="membershipSettingsFor(selectedClub).membership_payment_methods" :value="method.value" type="checkbox" class="rounded border-border bg-inputBg">
                                        {{ method.label }}
                                    </label>
                                </div>
                            </div>
                            <div v-show="false" class="rounded-lg border border-border bg-bg p-3 md:col-span-3">
                                <p class="text-sm font-semibold text-primary">{{ tx('club_memberships.workspace.application_fields', 'Mitgliedsantrag-Felder') }}</p>
                                <div class="mt-4 space-y-4">
                                    <section v-for="section in membershipFieldSections" :key="section.name">
                                        <h3 class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ section.name }}</h3>
                                        <div class="mt-2 grid gap-2 md:grid-cols-2 xl:grid-cols-3">
                                            <label v-for="field in section.fields" :key="field.key" class="rounded-lg border border-border bg-card p-3 text-sm">
                                                <span class="font-semibold text-primary">{{ field.label }}</span>
                                                <select v-model="membershipSettingsFor(selectedClub).membership_application_fields[field.key]" class="mt-2 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                                    <option v-for="mode in fieldModeOptions" :key="mode.value" :value="mode.value">{{ mode.label }}</option>
                                                </select>
                                            </label>
                                        </div>
                                    </section>
                                </div>
                            </div>
                            </div>
                            <div v-show="rulesWizardStep === 5" class="space-y-4">
                            <div class="rounded-xl border border-border bg-bg p-4 md:col-span-3">
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <p class="text-base font-semibold text-primary">{{ tx('club_memberships.workspace.documents_confirmations', 'Dokumente & Bestätigungen') }}</p>
                                        <p class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.documents_hint', 'Verknüpfe Datenschutz, Satzung, Regeln oder Beitragsordnung. Pflichtdokumente müssen Interessenten vor dem Absenden bestätigen.') }}</p>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-inputBg"
                                            :aria-expanded="showDocumentTypesManager"
                                            @click="showDocumentTypesManager = !showDocumentTypesManager"
                                        >
                                            <i class="las la-tags text-sm" aria-hidden="true"></i>
                                            {{ tx('club_memberships.workspace.manage_document_types', 'Kategorien verwalten') }} ({{ membershipDocumentTypes.length }})
                                            <i class="las text-sm text-secondary" :class="showDocumentTypesManager ? 'la-angle-up' : 'la-angle-down'" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="inline-flex items-center gap-1.5 rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-semibold text-buttonTextPrimary" @click="addMembershipDocument">
                                            <i class="las la-plus text-sm" aria-hidden="true"></i>
                                            {{ tx('club_memberships.workspace.add_document', 'Dokument hinzufügen') }}
                                        </button>
                                    </div>
                                </div>

                                <div class="mt-4 grid gap-3 md:grid-cols-[minmax(0,1fr)_14rem_auto]">
                                    <label class="flex items-center gap-2 rounded-lg border border-border bg-inputBg px-3 py-2">
                                        <i class="las la-search text-lg text-secondary" aria-hidden="true"></i>
                                        <input v-model="documentSearch" class="min-w-0 flex-1 bg-transparent text-sm text-primary outline-none" :placeholder="tx('club_memberships.workspace.document_search_placeholder', 'Dokumente durchsuchen ...')">
                                    </label>
                                    <select v-model="documentTypeFilter" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                        <option value="all">{{ tx('club_memberships.workspace.all_document_types', 'Alle Dokument-Kategorien') }}</option>
                                        <option v-for="type in membershipDocumentTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                    </select>
                                    <span class="flex items-center justify-center rounded-lg border border-border bg-card px-3 py-2 text-xs font-semibold text-secondary">{{ filteredMembershipDocuments.length }} / {{ membershipSettingsFor(selectedClub).membership_application_documents.length }}</span>
                                </div>

                                <div class="mt-3 space-y-2">
                                    <article
                                        v-for="item in filteredMembershipDocuments"
                                        :key="item.document.id || item.index"
                                        class="overflow-hidden rounded-xl border border-border bg-card"
                                    >
                                        <button type="button" class="flex w-full items-center gap-3 p-3 text-left hover:bg-inputBg" @click="toggleMembershipDocument(item.document.id)">
                                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-buttonPrimary/10 text-readable-accent"><i class="las la-file-alt text-lg"></i></span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-sm font-semibold text-primary">{{ item.document.title || 'Dokument ohne Titel' }}</span>
                                                <span class="mt-1 flex flex-wrap gap-1.5 text-[11px] text-secondary">
                                                    <span class="rounded-full bg-bg px-2 py-0.5">{{ documentTypeLabel(item.document.type) }}</span>
                                                    <span class="rounded-full bg-bg px-2 py-0.5">{{ item.document.membership_type_id ? (membershipTypes.find((type) => type.id === item.document.membership_type_id)?.name || 'Typ') : 'Alle Typen' }}</span>
                                                    <span v-if="item.document.is_required" class="rounded-full bg-warning/15 px-2 py-0.5 text-readable-amber">{{ tx('club_memberships.workspace.confirmation_required', 'Bestätigung erforderlich') }}</span>
                                                    <span v-if="item.document.is_visible" class="rounded-full bg-air-green/15 px-2 py-0.5 text-readable-emerald">{{ tx('club_memberships.workspace.application_visible', 'Im Antrag sichtbar') }}</span>
                                                </span>
                                            </span>
                                            <i class="las text-lg text-secondary" :class="expandedDocumentId === item.document.id ? 'la-angle-up' : 'la-angle-down'"></i>
                                        </button>
                                        <div v-if="expandedDocumentId === item.document.id" class="border-t border-border p-4">
                                            <div class="grid gap-3 md:grid-cols-2">
                                                <label class="block text-sm">
                                                    <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.document_title', 'Titel') }}</span>
                                                    <input v-model="item.document.title" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.document_title_placeholder', 'z. B. Datenschutzinformation')">
                                                </label>
                                                <label class="block text-sm">
                                                    <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.type', 'Kategorie') }}</span>
                                                    <select v-model="item.document.type" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                                        <option v-for="type in membershipDocumentTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                                    </select>
                                                </label>
                                                <label class="block text-sm md:col-span-2">
                                                    <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.applies_to_type', 'Gilt für Mitgliedschaftstyp') }}</span>
                                                    <select v-model="item.document.membership_type_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                                        <option :value="null">{{ tx('auto.Alle Typen', 'Alle Typen') }}</option>
                                                        <option v-for="type in membershipTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                                                    </select>
                                                </label>
                                                <label class="block text-sm md:col-span-2">
                                                    <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.file_link', 'Link zur Datei oder Seite') }}</span>
                                                    <input v-model="item.document.url" type="url" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="'https://...'">
                                                </label>
                                                <label class="block text-sm md:col-span-2">
                                                    <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.upload_file', 'Oder Datei hochladen') }}</span>
                                                    <input type="file" class="mt-1 block w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" @change="attachMembershipDocumentFile(item.document, $event)">
                                                    <span v-if="item.document.file" class="mt-1 block text-xs text-readable-accent">{{ tx('club_memberships.workspace.new_file', 'Neue Datei') }}: {{ item.document.file.name }}</span>
                                                    <a v-else-if="item.document.file_id" :href="item.document.url || '#'" target="_blank" rel="noreferrer" class="mt-1 inline-flex text-xs font-semibold text-readable-accent hover:underline">{{ tx('club_memberships.workspace.open_saved_file', 'Gespeicherte Datei öffnen') }}: {{ item.document.file_name || item.document.title }}</a>
                                                    <span class="mt-1 block text-xs text-secondary">{{ tx('club_memberships.workspace.upload_location', 'Hochgeladene Dateien landen im Vereins-Dateimanager im Ordner „Mitgliedsantrag“.') }}</span>
                                                </label>
                                                <label class="block text-sm md:col-span-2">
                                                    <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.hint_text', 'Hinweistext') }}</span>
                                                    <textarea v-model="item.document.description" rows="2" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.hint_placeholder', 'Optionaler Hinweis für Interessenten')"></textarea>
                                                </label>
                                                <label class="flex items-start gap-2 rounded-lg border border-border bg-bg p-3 text-sm text-primary"><input v-model="item.document.is_visible" type="checkbox" class="mt-1 rounded border-border bg-inputBg"><span><span class="block font-semibold">{{ tx('club_memberships.workspace.show_in_application', 'Im Antrag anzeigen') }}</span><span class="block text-xs text-secondary">{{ tx('club_memberships.workspace.show_in_application_hint', 'User sehen dieses Dokument vor dem Absenden.') }}</span></span></label>
                                                <label class="flex items-start gap-2 rounded-lg border border-border bg-bg p-3 text-sm text-primary"><input v-model="item.document.is_required" type="checkbox" class="mt-1 rounded border-border bg-inputBg"><span><span class="block font-semibold">{{ tx('club_memberships.workspace.confirmation_required', 'Bestätigung erforderlich') }}</span><span class="block text-xs text-secondary">{{ tx('club_memberships.workspace.confirmation_hint', 'Ohne Häkchen kann der Antrag nicht gesendet werden.') }}</span></span></label>
                                            </div>
                                            <div class="mt-3 flex items-center justify-between gap-3"><span class="text-xs text-secondary">{{ documentTypeLabel(item.document.type) }}</span><button type="button" class="rounded-lg border border-error/40 px-3 py-1.5 text-xs font-semibold text-readable-red hover:bg-error/10" @click="removeMembershipDocument(item.index)">{{ tx('club_memberships.workspace.remove', 'Entfernen') }}</button></div>
                                        </div>
                                    </article>
                                    <div v-if="!filteredMembershipDocuments.length" class="flex flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border bg-card/50 p-6 text-center">
                                        <i class="las la-file-alt text-3xl text-secondary" aria-hidden="true"></i>
                                        <p class="text-sm text-secondary">
                                            {{ documentSearch || documentTypeFilter !== 'all' ? 'Keine Dokumente für diesen Filter gefunden.' : tx('club_memberships.workspace.no_documents', 'Noch keine Dokumente verknüpft.') }}
                                        </p>
                                        <button v-if="!documentSearch && documentTypeFilter === 'all'" type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-semibold text-buttonTextPrimary" @click="addMembershipDocument">
                                            {{ tx('club_memberships.workspace.add_document', 'Dokument hinzufügen') }}
                                        </button>
                                    </div>
                                </div>

                                <div v-if="showDocumentTypesManager" class="mt-4 rounded-xl border border-border bg-card p-4">
                                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                        <div>
                                            <p class="text-sm font-semibold text-primary">{{ tx('club_memberships.workspace.document_types_multilingual_title', 'Dokument-Kategorien in allen Sprachen') }}</p>
                                            <p class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.document_types_multilingual_body', 'Lege eigene Kategorien fest oder passe Bezeichnungen an.') }}</p>
                                        </div>
                                        <button type="button" class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-inputBg" @click="addMembershipDocumentType">{{ tx('club_memberships.workspace.add_type', '+ Kategorie') }}</button>
                                    </div>
                                    <div class="mt-3 space-y-2">
                                        <div v-for="(type, index) in membershipDocumentTypes" :key="type.value" class="rounded-lg border border-border bg-bg p-3">
                                            <div class="mb-2 flex items-center justify-between gap-3">
                                                <span class="text-xs font-semibold text-secondary">{{ type.value }}</span>
                                                <button v-if="!['privacy', 'statutes', 'rules', 'fees', 'sepa', 'other'].includes(type.value)" type="button" class="text-xs font-semibold text-readable-red hover:underline" @click="removeMembershipDocumentType(index)">{{ tx('club_memberships.workspace.remove', 'Entfernen') }}</button>
                                            </div>
                                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                <label v-for="language in [{key:'de',label:'Deutsch'},{key:'en',label:'English'},{key:'fr',label:'Français'},{key:'ar',label:'العربية'}]" :key="language.key" class="text-xs font-semibold text-primary">{{ language.label }}<input v-model="type.labels[language.key]" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm font-normal text-primary" :placeholder="language.label"></label>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-4 flex justify-end border-t border-border pt-3">
                                    <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-2 text-xs font-semibold text-buttonTextPrimary">
                                        {{ tx('club_memberships.workspace.save_documents', 'Dokumente speichern') }}
                                    </button>
                                </div>
                            </div>
                            </div>
                        </form>
                    </section>

                    <section v-if="rulesWizardStep === 1" class="surface-card p-5">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.18em] text-readable-accent">Schritt 2</p>
                                <h2 class="mt-1 text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.application_fields', 'Antragsfelder für diesen Typ') }}</h2>
                                <p class="mt-1 text-sm text-secondary">{{ tx('club_memberships.workspace.wizard_club_standard_hint', 'Der Vereinsstandard wird nur für den ausgewählten Typ angepasst. Der Mitgliedschaftstyp selbst wird im vorherigen Schritt bearbeitet.') }}</p>
                            </div>
                            <button type="button" class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-inputBg" @click="rulesWizardStep = 0">{{ tx('club_memberships.workspace.select_type', 'Typ auswählen') }}</button>
                        </div>
                        <div v-if="membershipTypeMode === 'choose'" class="mt-4 rounded-xl border border-dashed border-border bg-bg p-4 text-sm text-secondary">
                            Bitte zuerst im Schritt „Mitgliedschaftstyp“ einen neuen Typ erstellen oder einen bestehenden Typ bearbeiten.
                        </div>
                        <div v-else class="mt-4 grid gap-3 sm:grid-cols-2">
                            <label v-for="field in applicationFieldDefinitions" :key="field.key" class="rounded-xl border border-border bg-bg p-3 text-sm text-primary">
                                <span class="font-semibold">{{ field.label }}</span>
                                <select v-model="membershipTypeForm.application_fields[field.key]" class="mt-2 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option value="required">{{ tx('club_memberships.workspace.required', 'Pflichtfeld') }}</option>
                                    <option value="optional">{{ tx('club_memberships.workspace.optional', 'Optional') }}</option>
                                    <option value="off">{{ tx('club_memberships.workspace.hidden', 'Ausgeblendet') }}</option>
                                </select>
                            </label>
                            <p v-if="!applicationFieldDefinitions.length" class="sm:col-span-2 rounded-lg border border-dashed border-border p-4 text-sm text-secondary">{{ tx('club_memberships.workspace.no_standard_fields', 'Keine Vereinsstandardfelder konfiguriert.') }}</p>
                        </div>
                        <div v-if="membershipTypeMode !== 'choose'" class="mt-4 flex justify-end">
                            <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary" @click="storeMembershipType">{{ tx('club_memberships.workspace.save_type_and_fields', 'Typ und Antragsfelder speichern') }}</button>
                        </div>
                    </section>

                    <section v-if="rulesWizardStep === 6" class="surface-card p-5">
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-readable-accent">{{ tx('club_memberships.workspace.last_step', 'Letzter Schritt') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ tx('club_memberships.workspace.summary', 'Zusammenfassung') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('club_memberships.workspace.review_summary', 'Bitte prüfe die wichtigsten Einstellungen. Mit „Fertig“ werden die Vereinsregeln gespeichert.') }}</p>
                        <div class="mt-5 grid gap-3 md:grid-cols-2">
                            <div class="rounded-xl border border-border bg-bg p-4"><p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.membership_types_count', 'Mitgliedschaftstypen') }}</p><p class="mt-1 text-lg font-bold text-primary">{{ membershipTypes.length }}</p></div>
                            <div class="rounded-xl border border-border bg-bg p-4"><p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.contribution_rules_count', 'Beitragsregeln') }}</p><p class="mt-1 text-lg font-bold text-primary">{{ contributionRules.length }}</p></div>
                            <div class="rounded-xl border border-border bg-bg p-4"><p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.application_fields_count', 'Antragsfelder') }}</p><p class="mt-1 text-lg font-bold text-primary">{{ applicationFieldDefinitions.length }}</p></div>
                            <div class="rounded-xl border border-border bg-bg p-4"><p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.documents_count', 'Dokumente') }}</p><p class="mt-1 text-lg font-bold text-primary">{{ membershipSettingsFor(selectedClub).membership_application_documents.length }}</p></div>
                        </div>
                    </section>

                    <section v-if="rulesWizardStep === 2" class="surface-card p-5">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('auto.Historische Beitragsregeln', 'Historische Beitragsregeln') }}</h2>
                        <div class="mt-4 space-y-3">
                            <article v-for="rule in contributionRules" :key="rule.id" class="rounded-lg border border-border bg-bg p-4">
                                <div class="flex flex-col gap-2 md:flex-row md:items-start md:justify-between">
                                    <div>
                                        <p class="font-semibold text-primary">{{ rule.name }}</p>
                                        <p class="text-sm text-secondary">
                                            {{ rule.membership_type_name || tx('auto.Alle Typen', 'Alle Typen') }} · {{ formatMoney(rule.amount) }} / {{ intervalLabel(rule.billing_interval) }}
                                        </p>
	                                        <p class="mt-1 text-xs text-secondary">
                                            {{ tx('club_memberships.workspace.applies', 'Gilt') }} {{ formatDate(rule.valid_from) }} {{ tx('auto.bis', 'bis') }} {{ formatDate(rule.valid_until) }}
                                            <span v-if="rule.age_min || rule.age_max"> · {{ tx('club_memberships.workspace.age', 'Alter') }} {{ rule.age_min || 0 }}-{{ rule.age_max || tx('auto.offen', 'offen') }}</span>
	                                        </p>
	                                        <p class="mt-2 flex flex-wrap gap-2 text-xs">
	                                            <span class="rounded-full bg-muted px-2 py-1 font-semibold text-secondary">
	                                                {{ rule.factor_label || contributionRuleTypeLabel(rule.factor_key) }}
	                                            </span>
	                                            <span v-if="rule.factor_key === 'discount' && rule.factor_value" class="rounded-full bg-warning/10 px-2 py-1 font-semibold text-readable-amber">
	                                                {{ rule.factor_operator_label || contributionDiscountOperatorLabel(rule.factor_operator) }}: {{ rule.factor_value }}
	                                            </span>
	                                        </p>
	                                        <p v-if="rule.policy_document" class="mt-2 text-xs font-semibold text-secondary">
	                                            {{ contributionPolicyText('linked') }}: {{ rule.policy_document.title }} · {{ rule.policy_document.version_label }}
	                                        </p>
	                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="rule.is_active ? 'bg-air-green/15 text-readable-emerald' : 'bg-muted text-secondary'">
                                            {{ rule.is_active ? tx('auto.aktiv', 'aktiv') : tx('club_memberships.workspace.inactive', 'inaktiv') }}
                                        </span>
                                        <button type="button" class="rounded-lg border border-border px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg" @click="editContributionRule(rule)">
                                            {{ tx('club_memberships.workspace.edit', 'Bearbeiten') }}
                                        </button>
                                        <button type="button" class="rounded-lg border border-error/40 px-2.5 py-1.5 text-xs font-semibold text-readable-red hover:bg-error/10" @click="removeContributionRule(rule)">
                                            {{ tx('club_memberships.workspace.remove', 'Entfernen') }}
                                        </button>
                                    </div>
                                </div>
                            </article>
                            <p v-if="!contributionRules.length" class="rounded-lg border border-border bg-bg p-4 text-sm text-secondary">{{ tx('auto.Noch keine Beitragsregeln.', 'Noch keine Beitragsregeln.') }}</p>
                        </div>
                    </section>
                </div>

                <aside class="space-y-6">
                    <section v-if="rulesWizardStep === 0" class="surface-card p-5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-lg font-semibold text-primary">{{ editingMembershipTypeId ? tx('club_memberships.workspace.edit_type', 'Mitgliedschaftstyp bearbeiten') : tx('auto.Mitgliedschaftstyp', 'Mitgliedschaftstyp') }}</h2>
                            <button v-if="editingMembershipTypeId" type="button" class="text-xs font-semibold text-secondary hover:text-primary" @click="cancelMembershipTypeEdit">
                                {{ tx('club_memberships.workspace.cancel_edit', 'Abbrechen') }}
                            </button>
                        </div>
                        <div v-if="membershipTypeMode === 'choose'" class="mt-4 grid gap-3 sm:grid-cols-2">
                            <button type="button" class="group rounded-xl border-2 border-dashed border-buttonPrimary/50 bg-buttonPrimary/5 p-4 text-left transition hover:border-buttonPrimary hover:bg-buttonPrimary/10" @click="startNewMembershipType">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-buttonPrimary text-xl text-buttonTextPrimary">+</span>
                                <span class="mt-3 block font-semibold text-primary">{{ tx('club_memberships.workspace.create_type_choice', 'Neuen Typ erstellen') }}</span>
                                <span class="mt-1 block text-xs leading-5 text-secondary">{{ tx('club_memberships.workspace.create_type_choice_hint', 'Starte mit einem neuen Mitgliedschaftsmodell.') }}</span>
                            </button>
                            <button type="button" class="group rounded-xl border border-emerald-400/50 bg-emerald-500/10 p-4 text-left transition hover:border-emerald-400 hover:bg-emerald-500/15" @click="applySolidarityMembershipTemplate">
                                <span class="flex h-10 w-10 items-center justify-center rounded-full bg-emerald-500 text-xl text-black">
                                    <i class="las la-hands-helping" aria-hidden="true"></i>
                                </span>
                                <span class="mt-3 block font-semibold text-primary">{{ tx('club_memberships.workspace.solidarity_type_name', 'Solidarische Mitgliedschaft') }}</span>
                                <span class="mt-1 block text-xs leading-5 text-secondary">{{ tx('club_memberships.workspace.solidarity_type_hint', 'Vorlage für ermäßigte oder beitragsfreie Mitgliedschaften aus sozialen Gründen.') }}</span>
                            </button>
                            <div class="rounded-xl border border-border bg-bg p-4">
                                <p class="font-semibold text-primary">{{ tx('club_memberships.workspace.edit_type_choice', 'Bestehenden Typ bearbeiten') }}</p>
                                <p class="mt-1 text-xs leading-5 text-secondary">{{ tx('club_memberships.workspace.edit_type_choice_hint', 'Wähle unten einen Typ aus, um ihn zu ändern.') }}</p>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button v-for="type in membershipTypes" :key="type.id" type="button" class="rounded-lg border border-border bg-card px-3 py-2 text-xs font-semibold text-primary hover:border-buttonPrimary" @click="editMembershipType(type)">
                                        {{ type.name }}
                                    </button>
                                    <span v-if="!membershipTypes.length" class="text-xs text-secondary">{{ tx('club_memberships.workspace.no_types_yet', 'Noch keine Typen vorhanden.') }}</span>
                                </div>
                            </div>
                            <div class="sm:col-span-2 rounded-xl border border-dashed border-border bg-bg p-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('club_memberships.workspace.examples_title', 'Beispiele zur Orientierung') }}</p>
                                <p class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.examples_body', 'Diese Beispiele werden nicht als echte Vereinseinstellungen gespeichert.') }}</p>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <span v-for="example in ['Jugendmitglied', 'Aktives Mitglied', 'Probetraining', 'Fördermitglied']" :key="example" class="rounded-full bg-card px-3 py-1.5 text-xs font-semibold text-primary">{{ example }}</span>
                                </div>
                            </div>
                        </div>
                        <form v-else class="mt-4 grid gap-3" @submit.prevent="storeMembershipType">
                            <input v-model="membershipTypeForm.name" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('auto.z. B. Jugendmitglied', 'z. B. Jugendmitglied')" required>
                            <p v-if="membershipTypeForm.errors.name" class="text-xs font-semibold text-readable-red">{{ membershipTypeForm.errors.name }}</p>
                            <input v-model="membershipTypeForm.slug" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('auto.slug optional', 'slug optional')">
                            <textarea v-model="membershipTypeForm.description" rows="3" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('Beschreibung', 'Beschreibung')"></textarea>
                            <label class="flex items-center gap-2 text-sm text-primary"><input v-model="membershipTypeForm.is_public" type="checkbox" class="rounded border-border bg-inputBg"> {{ tx('auto.Öffentlich sichtbar', 'Öffentlich sichtbar') }}</label>
                            <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">{{ editingMembershipTypeId ? tx('club_memberships.workspace.update_type', 'Typ aktualisieren') : tx('auto.Typ speichern', 'Typ speichern') }}</button>
                        </form>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <div v-for="type in membershipTypes" :key="type.id" class="flex items-center gap-2 rounded-lg border border-border bg-bg px-3 py-2">
                                <span class="text-xs font-semibold text-secondary">{{ type.name }}</span>
                                <button type="button" class="text-xs font-semibold text-readable-accent hover:underline" @click="editMembershipType(type)">
                                    {{ tx('club_memberships.workspace.edit', 'Bearbeiten') }}
                                </button>
                            </div>
                        </div>
                    </section>

                    <section v-if="rulesWizardStep === 2" class="surface-card p-5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-lg font-semibold text-primary">{{ editingContributionRuleId ? tx('club_memberships.workspace.edit_rule', 'Beitragsregel bearbeiten') : tx('auto.Neue Beitragsregel', 'Neue Beitragsregel') }}</h2>
                            <button v-if="editingContributionRuleId" type="button" class="text-xs font-semibold text-secondary hover:text-primary" @click="cancelContributionRuleEdit">
                                {{ tx('club_memberships.workspace.cancel_edit', 'Abbrechen') }}
                            </button>
                        </div>
                        <form class="mt-4 grid gap-3" @submit.prevent="storeContributionRule">
                            <select v-model="contributionRuleForm.club_membership_type_id" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('club_memberships.workspace.membership_type', 'Mitgliedschaftstyp')">
                                <option value="">{{ tx('auto.Alle Typen', 'Alle Typen') }}</option>
                                <option v-for="type in membershipTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
	                            </select>
                            <label class="grid gap-1 text-xs font-semibold text-secondary">
                                {{ contributionPolicyText('model') }}
                                <select v-model="contributionRuleForm.club_policy_document_id" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="contributionPolicyText('model')">
                                    <option value="">{{ contributionPolicyText('noLink') }}</option>
                                    <option v-for="document in contributionPolicyDocuments" :key="document.id" :value="document.id">
                                        {{ document.title }} · {{ document.version_label }} ({{ formatDate(document.valid_from) }}–{{ formatDate(document.valid_until) }})
                                    </option>
                                </select>
                                <span v-if="contributionRuleForm.errors.club_policy_document_id" class="text-xs font-semibold text-readable-red">{{ contributionRuleForm.errors.club_policy_document_id }}</span>
                            </label>
                            <input v-model="contributionRuleForm.name" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.rule_name', 'Regelname')" :aria-label="tx('club_memberships.workspace.rule_name', 'Regelname')" required>
                            <input v-model="contributionRuleForm.amount" type="number" min="0" step="0.01" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.amount_eur', 'Beitrag EUR')" :aria-label="tx('club_memberships.workspace.amount_eur', 'Beitrag EUR')" required>
	                            <select v-model="contributionRuleForm.factor_key" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('club_memberships.workspace.rule_type', 'Regelart')">
	                                <option v-for="type in contributionRuleTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
	                            </select>
	                            <select v-model="contributionRuleForm.billing_interval" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('club_memberships.workspace.interval', 'Intervall')">
	                                <option v-for="interval in contributionIntervals" :key="interval" :value="interval">{{ intervalLabel(interval) }}</option>
	                            </select>
	                            <select v-model="contributionRuleForm.proration_policy" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('club_memberships.workspace.entry_billing', 'Eintrittsabrechnung')">
	                                <option v-for="policy in contributionProrationPolicies" :key="policy.value" :value="policy.value">{{ policy.label }}</option>
	                            </select>
	                            <div v-if="contributionRuleForm.factor_key === 'discount'" class="grid grid-cols-2 gap-2">
	                                <select v-model="contributionRuleForm.factor_operator" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('club_memberships.workspace.discount_type', 'Rabatt-Typ')">
                                    <option value="">{{ tx('club_memberships.workspace.discount_type', 'Rabatt-Typ') }}</option>
	                                    <option v-for="operator in contributionDiscountOperators" :key="operator.value" :value="operator.value">{{ operator.label }}</option>
	                                </select>
                                <input v-model="contributionRuleForm.factor_value" type="number" min="0" step="0.01" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.discount_value', 'Rabattwert')" :aria-label="tx('club_memberships.workspace.discount_value', 'Rabattwert')">
	                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <input v-model="contributionRuleForm.tax_account" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.tax_account', 'Steuerkonto')" :aria-label="tx('club_memberships.workspace.tax_account', 'Steuerkonto')">
                                <input v-model="contributionRuleForm.accounting_account" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.accounting_account', 'Buchungskonto')" :aria-label="tx('club_memberships.workspace.accounting_account', 'Buchungskonto')">
                            </div>
	                            <div class="grid grid-cols-2 gap-2">
	                                <input v-model="contributionRuleForm.valid_from" type="date" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('club_memberships.workspace.valid_from', 'Gültig ab')" required>
	                                <input v-model="contributionRuleForm.valid_until" type="date" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('club_memberships.workspace.valid_until', 'Gültig bis')">
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <input v-model="contributionRuleForm.age_min" type="number" min="0" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.age_min', 'Alter von')" :aria-label="tx('club_memberships.workspace.age_min', 'Alter von')">
                                <input v-model="contributionRuleForm.age_max" type="number" min="0" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.age_max', 'Alter bis')" :aria-label="tx('club_memberships.workspace.age_max', 'Alter bis')">
                            </div>
                            <textarea v-model="contributionRuleForm.notes" rows="2" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('club_memberships.workspace.notes', 'Notiz')" :aria-label="tx('club_memberships.workspace.notes', 'Notiz')"></textarea>
                            <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">{{ editingContributionRuleId ? tx('club_memberships.workspace.update_rule', 'Regel aktualisieren') : tx('auto.Regel speichern', 'Regel speichern') }}</button>
                        </form>
                    </section>
                </aside>
                </div>

                <div class="surface-card flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <button
                        v-if="rulesWizardStep > 0"
                        type="button"
                        class="rounded-lg border border-border px-4 py-2.5 text-sm font-semibold text-primary hover:bg-inputBg"
                        @click="rulesWizardBack"
                    >
                        {{ tx('club_memberships.workspace.wizard_back', 'Zurück') }}
                    </button>
                    <span v-else></span>
                    <p class="text-xs font-semibold text-secondary">{{ rulesWizardSteps[rulesWizardStep].label }}</p>
                    <button
                        v-if="rulesWizardStep < rulesWizardSteps.length - 1"
                        type="button"
                        class="rounded-lg bg-buttonPrimary px-5 py-2.5 text-sm font-semibold text-buttonTextPrimary"
                        @click="rulesWizardNext"
                    >
                        {{ tx('club_memberships.workspace.wizard_next', 'Weiter') }}
                    </button>
                    <button
                        v-else
                        type="button"
                        class="rounded-lg bg-buttonPrimary px-5 py-2.5 text-sm font-semibold text-buttonTextPrimary"
                        @click="saveMembershipSettings"
                    >
                        {{ tx('club_memberships.workspace.wizard_finish', 'Regeln speichern') }}
                    </button>
                </div>
            </section>

            <section v-if="activeTab === 'members'" class="surface-card overflow-hidden">
                <div class="border-b border-border p-5">
                    <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-primary">{{ tx('auto.Mitglieder & Beitragsdaten', 'Mitglieder & Beitragsdaten') }}</h2>
                            <p class="mt-1 text-sm text-secondary">
                                {{ tx('auto.Teammitglieder können als echte Vereinsmitglieder oder als reine Teamteilnehmer markiert werden.', 'Teammitglieder können als echte Vereinsmitglieder oder als reine Teamteilnehmer markiert werden.') }}
                            </p>
                        </div>

                        <div class="grid gap-2 sm:grid-cols-[minmax(13rem,1fr)_12rem_14rem]">
                            <label class="flex items-center gap-2 rounded-lg border border-border bg-inputBg px-3 py-2">
                                <i class="las la-search text-lg text-secondary"></i>
                                <input
                                    v-model="memberSearch"
                                    type="search"
                                    class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-primary placeholder-secondary focus:ring-0"
                                    :placeholder="tx('auto.Mitglied suchen', 'Mitglied suchen')"
                                >
                            </label>
                            <select v-model="memberStatusFilter" :aria-label="tx('club_memberships.workspace.member_status_filter', 'Mitgliedschaft filtern')" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <option value="all">{{ tx('auto.Alle Status', 'Alle Status') }}</option>
                                <option v-for="status in membershipStatuses" :key="status" :value="status">{{ statusLabel(status) }}</option>
                            </select>
                            <select v-model="memberEndFilter" :aria-label="tx('club_memberships.workspace.membership_end_filter', 'Laufzeit filtern')" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <option value="all">{{ tx('auto.Alle Laufzeiten', 'Alle Laufzeiten') }}</option>
                                <option value="ending_30">{{ tx('auto.Endet in 30 Tagen', 'Endet in 30 Tagen') }}</option>
                                <option value="ending_60">{{ tx('auto.Endet in 60 Tagen', 'Endet in 60 Tagen') }}</option>
                                <option value="expired">{{ tx('auto.Bereits abgelaufen', 'Bereits abgelaufen') }}</option>
                                <option value="no_end">{{ tx('auto.Ohne Enddatum', 'Ohne Enddatum') }}</option>
                            </select>
                        </div>
                    </div>
                    <SavedViewBar
                        :views="memberSavedViews.views.value.filter(inCurrentClub)"
                        :loading="memberSavedViews.loading.value"
                        :error="memberSavedViews.error.value"
                        @apply="applyMemberSavedView"
                        @save="saveMemberView"
                        @remove="memberSavedViews.remove"
                        @renamed="memberSavedViews.replace"
                    />
                    <div v-if="endingSoonMembersCount" class="mt-4 rounded-lg border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-readable-amber">
                        {{ endingSoonMembersCount }} Mitgliedschaft{{ endingSoonMembersCount === 1 ? '' : 'en' }} endet innerhalb der nächsten 30 Tage.
                    </div>
                </div>

                <div class="px-5">
                    <MemberStatusSelection v-if="selectedClub.can_edit_members" :key="selectedClub.id"
                        :club-id="selectedClub.id" :targets="selectedTargets" :statuses="membershipStatuses" :status-label="statusLabel"
                        @clear="selection = []" @busy="savingStatus = $event" @saved="refreshStatuses" />
                    <nav v-if="memberPageCount > 1" class="my-3 flex flex-wrap items-center justify-between gap-2 text-sm text-primary" :aria-label="memberLabels[3]" data-member-pages>
                        <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="memberPage === 1" @click="memberPage--">{{ memberLabels[1] }}</button>
                        <span aria-live="polite">{{ memberLabels[3] }} {{ memberPage }} / {{ memberPageCount }}</span>
                        <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="memberPage >= memberPageCount" @click="memberPage++">{{ memberLabels[2] }}</button>
                    </nav>
                </div>

                <div class="divide-y divide-border">
                    <article v-for="member in visibleMembers" :key="member.id" class="min-w-0 break-words p-5" :data-member-id="member.id">
                        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <label v-if="selectedClub.can_edit_members && member.id !== selectedClub.owner_id && member.id !== page.props.auth?.user?.id && !String(member.pivot.membership_status).startsWith('removal_')" :class="selection.includes('m' + member.id) ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-secondary'" class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-2 py-1 text-xs font-semibold">
                                        <input v-model="selection" type="checkbox" class="h-4 w-4 rounded" :value="'m' + member.id" :disabled="selectionDisabled('m' + member.id)" :aria-label="memberLabels[0] + ' ' + (member.name || member.email)">
                                        {{ memberLabels[0] }}
                                    </label>
                                    <Link :href="route('auth.users.show', member.id)" class="font-semibold text-primary hover:underline">
                                        {{ member.name }}
                                    </Link>
                                    <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="statusClass(formFor(member).membership_status)">
                                        {{ statusLabel(formFor(member).membership_status) }}
                                    </span>
                                    <span
                                        v-if="endLabel(formFor(member).membership_ends_on)"
                                        class="rounded-full bg-warning/10 px-2 py-1 text-xs font-semibold text-readable-amber"
                                    >
                                        {{ endLabel(formFor(member).membership_ends_on) }}
                                    </span>
                                </div>
                                <p class="mt-1 text-sm text-secondary">{{ member.email }}</p>
                                <p v-if="member.phone || member.city" class="mt-1 text-xs text-secondary">{{ [member.phone, member.postal_code, member.city].filter(Boolean).join(' · ') }}</p>
                                <p class="mt-2 text-xs text-secondary">
                                    Nr. {{ formFor(member).member_number || '-' }} · Beitrag {{ formatMoney(formFor(member).contribution_amount) }} · {{ intervalLabel(formFor(member).contribution_interval) }} · {{ paymentMethodLabel(formFor(member).payment_method) || 'Zahlmethode offen' }}
                                </p>
                                <p class="mt-1 text-xs text-secondary">
                                    Lizenznummer: {{ formFor(member).athlete_license_number || '-' }} - Ende {{ formatDate(formFor(member).membership_ends_on) }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-if="selectedClub.can_manage_access"
                                    type="button"
                                    class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:border-buttonPrimary hover:text-readable-accent"
                                    @click="accessMember = member"
                                >
                                    <i class="las la-user-shield me-1" aria-hidden="true"></i>{{ tx('club_memberships.workspace.access', 'Zugriff') }}
                                </button>
                                <button v-if="selectedClub.can_edit_members" type="button" class="rounded-lg border border-border px-3 py-2 text-sm text-primary" :disabled="savingStatus || !!selection.length" @click="editMember(member)">
                                    Bearbeiten
                                </button>
                                <button type="button" class="rounded-lg border border-border px-3 py-2 text-sm text-primary" @click="openTimeline(member)">
                                    {{ tx('club_memberships.workspace.timeline', 'Verlauf') }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50"
                                    :disabled="capabilities.invoices === false"
                                    :title="capabilities.invoices === false ? tx('club_memberships.workspace.invoices_unavailable', 'Rechnungen sind ab Starter verfügbar') : ''"
                                    @click="openInvoice(member)"
                                >
                                    {{ tx('auto.Rechnung', 'Rechnung') }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red hover:bg-error/10"
                                    v-if="selectedClub.can_remove_members && member.id !== selectedClub.owner_id"
                                    @click="removeMember(member)"
                                >
                                    {{ tx('auto.Aus Verein entfernen', 'Aus Verein entfernen') }}
                                </button>
                            </div>
                        </div>

                        <MemberQualifications v-if="selectedClub.can_edit_members" :key="`qualification-${selectedClub.id}-${member.id}`" :club-id="selectedClub.id" :member-id="member.id" />
                        <ClubGuardianRelationships
                            v-if="member.has_guardian_assignments"
                            :key="`${selectedClub.id}:${member.id}`"
                            :club-id="selectedClub.id"
                            :child-id="member.id"
                        />
                        <form v-if="selectedClub.can_edit_members && editingMemberId === member.id" class="mt-4 grid gap-3 rounded-lg border border-border bg-bg p-4 md:grid-cols-3" @submit.prevent="saveMember(member)">
                            <fieldset v-if="selectedClub.can_edit_member_roles">
                                <legend class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.roles', 'Rollen') }}</legend>
                                <div class="mt-1 grid gap-2 rounded-lg border border-border bg-inputBg p-3">
                                    <label v-for="role in clubRoleOptions" :key="role.value" class="flex items-center gap-2 text-sm text-primary">
                                        <input
                                            v-model="formFor(member).roles"
                                            type="checkbox"
                                            :value="role.value"
                                            class="rounded border-border bg-card"
                                        >
                                        <span>{{ role.label }}</span>
                                    </label>
                                </div>
                                <p class="mt-1 text-xs text-secondary">{{ tx('auto.Mehrere Rollen sind möglich, z. B. Trainer und Kassierer.', 'Mehrere Rollen sind möglich, z. B. Trainer und Kassierer.') }}</p>
                            </fieldset>

                            <div>
                                <label :for="`club-member-${member.id}-membership-status`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Mitgliedschaft', 'Mitgliedschaft') }}</label>
                                <select :id="`club-member-${member.id}-membership-status`" v-model="formFor(member).membership_status" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                    <option v-for="status in membershipStatuses" :key="status" :value="status">{{ statusLabel(status) }}</option>
                                </select>
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-membership-type`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Mitgliedschaftstyp', 'Mitgliedschaftstyp') }}</label>
                                <select :id="`club-member-${member.id}-membership-type`" v-model="formFor(member).club_membership_type_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" @change="applyContributionRuleToMember(member)">
                                    <option value="">{{ tx('auto.Kein Typ', 'Kein Typ') }}</option>
                                    <option v-for="type in membershipTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                                </select>
                                <p v-if="contributionRulePreviewForMember(member)" class="mt-1 text-xs text-secondary">{{ contributionRulePreviewForMember(member) }}</p>
                            </div>

                            <div v-if="activeContributionRules.length">
                                <label :for="`club-member-${member.id}-contribution-rule`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.apply_contribution_rule', 'Beitragsregel übernehmen') }}</label>
                                <select
                                    :id="`club-member-${member.id}-contribution-rule`"
                                    :value="selectedMemberRuleIds[member.id] ?? matchedContributionRuleId(formFor(member))"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                    @change="applySelectedContributionRuleToMember(member, $event.target.value)"
                                >
                                    <option value="">{{ tx('club_memberships.workspace.select_contribution_rule', 'Regel auswählen …') }}</option>
                                    <option v-for="rule in activeContributionRules" :key="rule.id" :value="String(rule.id)">
                                        {{ rule.name }} · {{ formatMoney(rule.amount) }} / {{ intervalLabel(rule.billing_interval) }}
                                    </option>
                                </select>
                                <p class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.apply_contribution_rule_hint', 'Übernimmt Betrag, Intervall und ggf. den Mitgliedschaftstyp.') }}</p>
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-family-group`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.household', 'Familie / Haushalt') }}</label>
                                <input
                                    :id="`club-member-${member.id}-family-group`"
                                    v-model.trim="formFor(member).family_group_key"
                                    maxlength="80"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                    :placeholder="tx('club_memberships.workspace.household_placeholder', 'z. B. Familie-Mustermann')"
                                >
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-contribution-payer`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.contribution_payer', 'Beitragszahler') }}</label>
                                <select :id="`club-member-${member.id}-contribution-payer`" v-model="formFor(member).contribution_payer_user_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                    <option value="">{{ tx('club_memberships.workspace.pays_self', 'Mitglied zahlt selbst') }}</option>
                                    <option v-for="payer in selectedClub.members" :key="payer.id" :value="payer.id">
                                        {{ payer.name }} · {{ payer.email }}
                                    </option>
                                </select>
                                <p class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.contribution_payer_hint', 'Beitragsrechnungen werden an diese Person adressiert.') }}</p>
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-member-number`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Mitgliedsnummer', 'Mitgliedsnummer') }}</label>
                                <div class="mt-1 flex gap-2">
                                    <input :id="`club-member-${member.id}-member-number`" v-model="formFor(member).member_number" class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                    <button type="button" class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-inputBg" @click="generateMemberNumber(member)">
                                        Generieren
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-license-number`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.license', 'Lizenznummer') }}</label>
                                <input
                                    :id="`club-member-${member.id}-license-number`"
                                    v-model="formFor(member).athlete_license_number"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                    :placeholder="tx('auto.z. B. Spielerpass- oder Verbandsnummer', 'z. B. Spielerpass- oder Verbandsnummer')"
                                >
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-license-valid-until`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Lizenz gültig bis', 'Lizenz gültig bis') }}</label>
                                <input
                                    :id="`club-member-${member.id}-license-valid-until`"
                                    v-model="formFor(member).athlete_license_valid_until"
                                    type="date"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                >
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-contribution`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.contribution', 'Beitrag') }}</label>
                                <input :id="`club-member-${member.id}-contribution`" v-model="formFor(member).contribution_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-interval`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.interval_label', 'Intervall') }}</label>
                                <select :id="`club-member-${member.id}-interval`" v-model="formFor(member).contribution_interval" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                    <option v-for="interval in contributionIntervals" :key="interval" :value="interval">{{ intervalLabel(interval) }}</option>
                                </select>
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-payment-method`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.payment_method_label', 'Zahlmethode') }}</label>
                                <select
                                    :id="`club-member-${member.id}-payment-method`"
                                    v-model="formFor(member).payment_method"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                    @change="formFor(member).sepa_mandate_active = formFor(member).payment_method === 'sepa_debit'"
                                >
                                    <option value="">{{ tx('auto.Offen', 'Offen') }}</option>
                                    <option v-for="method in selectedClub.membership_payment_method_options" :key="method.value" :value="method.value">{{ method.label }}</option>
                                </select>
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-next-invoice`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.next_invoice', 'Nächste automatische Rechnung') }}</label>
                                <input :id="`club-member-${member.id}-next-invoice`" v-model="formFor(member).contribution_next_invoice_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <p class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.automation_hint', 'Automatik wird ab Pro/Elite ausgeführt.') }}</p>
                            </div>

                            <template v-if="formFor(member).payment_method === 'sepa_debit'">
                            <p class="text-sm text-secondary md:col-span-2">{{ tx('club_memberships.workspace.sepa_payer_hint', 'Nur mit unterschriebenem Mandat aktivieren. Referenz: maximal 35 SEPA-Zeichen, je Zahlungspflichtigem eindeutig. Das Mandatsdatum darf nicht in der Zukunft liegen. Bei abweichendem Beitragszahler werden dessen Name und Mandat für seine Rechnung verwendet.') }}</p>
                            <div>
                                <label :for="`club-member-${member.id}-sepa-iban`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.sepa_iban', 'SEPA IBAN') }}</label>
                                <input :id="`club-member-${member.id}-sepa-iban`" v-model="formFor(member).sepa_iban" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="DE...">
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-sepa-bic`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.sepa_bic', 'SEPA BIC optional') }}</label>
                                <input :id="`club-member-${member.id}-sepa-bic`" v-model="formFor(member).sepa_bic" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="GENODE...">
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-mandate-reference`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.mandate_reference', 'Mandatsreferenz') }}</label>
                                <input :id="`club-member-${member.id}-mandate-reference`" v-model="formFor(member).sepa_mandate_reference" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="MANDAT-1001">
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-mandate-date`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.mandate_date', 'Mandatsdatum') }}</label>
                                <input :id="`club-member-${member.id}-mandate-date`" v-model="formFor(member).sepa_mandate_signed_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            </div>

                            <label class="flex items-center gap-2 self-end rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                <input v-model="formFor(member).sepa_mandate_active" type="checkbox" class="rounded border-border bg-bg">
                                {{ tx('auto.SEPA-Mandat aktiv', 'SEPA-Mandat aktiv') }}
                            </label>
                            </template>

                            <div>
                                <label :for="`club-member-${member.id}-joined`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.joined', 'Eintritt') }}</label>
                                <input :id="`club-member-${member.id}-joined`" v-model="formFor(member).joined_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            </div>

                            <div>
                                <label :for="`club-member-${member.id}-membership-end`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Ende der Mitgliedschaft', 'Ende der Mitgliedschaft') }}</label>
                                <input :id="`club-member-${member.id}-membership-end`" v-model="formFor(member).membership_ends_on" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            </div>

                            <template v-if="formFor(member).membership_status === 'paused'">
                                <div>
                                    <label :for="`club-member-${member.id}-paused-from`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.paused_from', 'Pause von') }}</label>
                                    <input :id="`club-member-${member.id}-paused-from`" v-model="formFor(member).paused_from" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                </div>
                                <div>
                                    <label :for="`club-member-${member.id}-paused-until`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.paused_until', 'Pause bis') }}</label>
                                    <input :id="`club-member-${member.id}-paused-until`" v-model="formFor(member).paused_until" type="date" :min="formFor(member).paused_from || undefined" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                </div>
                            </template>

                            <div v-if="member.pauses?.length" class="rounded-lg border border-border bg-card p-3 md:col-span-3">
                                <p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.pause_history', 'Erfasste Pausen') }}</p>
                                <ul class="mt-1.5 flex flex-wrap gap-2 text-xs text-primary">
                                    <li v-for="pause in member.pauses" :key="pause.id || `${pause.paused_from}-${pause.paused_until}`" class="rounded-full border border-border bg-bg px-2.5 py-1">
                                        {{ formatDate(pause.paused_from) }} – {{ formatDate(pause.paused_until) }}
                                    </li>
                                </ul>
                            </div>

                            <div class="md:col-span-2">
                                <label :for="`club-member-${member.id}-notes`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Notiz', 'Notiz') }}</label>
                                <textarea :id="`club-member-${member.id}-notes`" v-model="formFor(member).membership_notes" rows="3" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"></textarea>
                            </div>

                            <ClubMetadataSubjectEditor v-if="selectedClub.can_view_metadata" ref="memberMetadataEditorRef" direct embedded class="md:col-span-3" :club-id="selectedClub.id" subject-type="member" :subject-id="member.id" :subject-label="member.name" />

                            <div class="md:col-span-3">
                                <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-wait disabled:opacity-60" :disabled="savingMemberIds.has(member.id)">
                                    {{ savingMemberIds.has(member.id) ? tx('auto.Wird gespeichert …', 'Wird gespeichert …') : tx('auto.Speichern', 'Speichern') }}
                                </button>
                            </div>
                        </form>

                        <ManualMemberInvoice v-if="invoiceMemberId === member.id" :invoice-form="invoiceForm" :today="localDateString()" @create="createInvoice(member)" />
                    </article>
                    <p v-if="!filteredMembers.length && !filteredExternalMembers.length" class="p-6 text-sm text-secondary">
                        {{ tx('club_memberships.workspace.search_empty', 'Keine Mitglieder passen zu deiner Suche.') }}
                    </p>
                </div>
            </section>

            <section v-if="activeTab === 'members' && visibleExternalMembers.length" class="surface-card p-5">
                <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.external_title', 'Externe Mitglieder ohne Verknüpfung') }}</h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ tx('club_memberships.workspace.external_intro', 'Diese Personen sind im Verein hinterlegt, aber noch nicht mit einem Airmius-Konto verbunden.') }}
                </p>

                <div class="mt-4 grid gap-3 lg:grid-cols-2">
                    <article v-for="member in visibleExternalMembers" :key="member.id" class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <label v-if="selectedClub.can_edit_members" :class="selection.includes('e' + member.id) ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-secondary'" class="inline-flex cursor-pointer items-center gap-2 rounded-lg border px-2 py-1 text-xs font-semibold">
                                        <input v-model="selection" type="checkbox" class="h-4 w-4 rounded" :value="'e' + member.id" :disabled="selectionDisabled('e' + member.id)" :aria-label="memberLabels[0] + ' ' + (member.name || member.email)">
                                        {{ memberLabels[0] }}
                                    </label>
                                <h3 class="font-semibold text-primary">{{ member.name || member.email }}</h3>
                                <p class="break-all text-sm text-secondary">{{ member.email }}</p>
                                <p v-if="member.phone || member.city" class="mt-1 text-xs text-secondary">
                                    {{ [member.phone, member.postal_code, member.city].filter(Boolean).join(' · ') }}
                                </p>
                                <p class="mt-1 text-xs text-secondary">
                                    {{ tx('club_memberships.workspace.membership_type', 'Mitgliedschaftstyp') }}: {{ member.membership_type?.name || tx('auto.Kein Typ', 'Kein Typ') }}
                                </p>
                                <p class="mt-1 text-xs text-secondary">
                                    {{ tx('club_memberships.workspace.end', 'Ende') }}: {{ formatDate(member.membership_ends_on) }}
                                </p>
                                <p class="mt-2 text-xs text-secondary">
                                    {{ tx('club_memberships.workspace.member_number', 'Mitgliedsnummer') }}: {{ member.member_number || '-' }} · {{ tx('club_memberships.workspace.license_number', 'Lizenznummer') }}: {{ member.athlete_license_number || '-' }} · {{ tx('auto.Gültig bis', 'Gültig bis') }}: {{ formatDate(member.athlete_license_valid_until) }}
                                </p>
                                <p class="mt-1 text-xs text-secondary">
                                    {{ tx('club_memberships.workspace.invitation', 'Einladung') }}: {{ member.invitation_status === 'pending' ? tx('club_memberships.workspace.sent', 'gesendet') : member.invitation_status === 'linked' ? tx('club_memberships.workspace.linked', 'verknüpft') : tx('club_memberships.workspace.not_sent', 'nicht gesendet') }}
                                </p>
                                <div v-if="member.duplicate_candidate" class="mt-3 rounded-lg border border-warning/40 bg-warning/10 p-3 text-xs text-primary">
                                    <p class="font-semibold">{{ tx('club_memberships.workspace.duplicate_detected', 'Mögliche Dublette erkannt') }}</p>
                                    <p v-if="!member.duplicate_candidate.ambiguous" class="mt-1">
                                        {{ tx('club_memberships.workspace.duplicate_matches', 'Übereinstimmung mit {name} ({email}) über: {reasons}', {
                                            name: member.duplicate_candidate.name,
                                            email: member.duplicate_candidate.email,
                                            reasons: member.duplicate_candidate.reasons.join(', '),
                                        }) }}
                                    </p>
                                    <p v-else class="mt-1">{{ tx('club_memberships.workspace.duplicate_ambiguous', 'Mehrere Akten passen. Korrigiere zuerst E-Mail oder Mitgliedsnummer des externen Datensatzes.') }}</p>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-2">
                            <button type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary" @click="openExternalMemberEdit(member)">
                                {{ tx('auto.Bearbeiten', 'Bearbeiten') }}
                            </button>
                            <button type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary" @click="generateExternalMemberNumber(member)">
                                {{ tx('auto.Mitgliedsnummer', 'Mitgliedsnummer') }}: {{ tx('auto.Generieren', 'Generieren') }}
                            </button>
                            <button type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary" @click="openTimeline(member, true)">
                                {{ tx('club_memberships.workspace.timeline', 'Verlauf') }}
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary"
                                :disabled="capabilities.invoices === false"
                                :title="capabilities.invoices === false ? tx('club_memberships.workspace.invoices_unavailable', 'Rechnungen sind ab Starter verfügbar') : ''"
                                @click="openInvoice({ ...member, is_external: true })"
                            >
                                {{ tx('club_memberships.workspace.create_invoice', 'Rechnung erstellen') }}
                            </button>
                            <button
                                v-if="member.duplicate_candidate?.user_id"
                                type="button"
                                class="rounded-lg border border-warning/50 px-3 py-2 text-sm font-semibold text-primary hover:bg-warning/10"
                                @click="openDuplicateMerge(member)"
                            >
                                {{ tx('club_memberships.workspace.review_duplicate', 'Prüfen & zusammenführen') }}
                            </button>
                            <button
                                v-else-if="member.invitation_status !== 'linked'"
                                type="button"
                                class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary"
                                @click="inviteExternalMember(member)"
                            >
                                {{ tx('club_memberships.workspace.invite_link', 'Einladung/Verknüpfung') }}
                            </button>
                            <button
                                v-if="selectedClub.can_remove_members"
                                type="button"
                                class="rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red hover:bg-error/10 disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="removingExternalMemberId === member.id"
                                @click="removeExternalMember(member)"
                            >
                                {{ tx('club_memberships.workspace.remove', 'Entfernen') }}
                            </button>
                            </div>
                        </div>
                        <MemberQualifications v-if="selectedClub.can_edit_members" :key="`external-qualification-${selectedClub.id}-${member.id}`" :club-id="selectedClub.id" :member-id="member.id" external />
                        <ManualMemberInvoice v-if="invoiceMemberId === `external-${member.id}`" :invoice-form="invoiceForm" :today="localDateString()" @create="createInvoice({ ...member, is_external: true })" />
                    </article>
                    <p v-if="!filteredExternalMembers.length" class="text-sm text-secondary">{{ tx('auto.Keine passenden externen Personen gefunden.', 'Keine passenden externen Personen gefunden.') }}</p>
                </div>
            </section>

            <section v-if="activeTab === 'schedule'" class="surface-card p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.payment_schedule', 'Fälligkeiten') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('club_memberships.workspace.payment_schedule_hint', 'Nächste Zahlungen nach Datum sortiert, damit Erinnerungen schneller vorbereitet sind.') }}</p>
                    </div>
                    <span class="rounded-full border border-border bg-bg px-3 py-1 text-xs font-semibold text-secondary">
                        {{ paymentSchedule.length }} {{ tx('auto.Mitglieder', 'Mitglieder') }}
                    </span>
                </div>
                <div class="custom-scrollbar mt-4 overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="text-xs uppercase text-secondary">
                            <tr>
                                <th class="py-2 pr-4">{{ tx('auto.Mitglied', 'Mitglied') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.next_payment_date', 'Nächste Zahlung') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Status', 'Status') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.contribution', 'Beitrag') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.interval_label', 'Intervall') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.payment_method_label', 'Zahlmethode') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Aktion', 'Aktion') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="item in paymentSchedule" :key="item.member.id">
                                <td class="py-3 pr-4">
                                    <span class="block font-semibold text-primary">{{ item.member.name }}</span>
                                    <span class="block text-xs text-secondary">{{ item.member.email }}</span>
                                </td>
                                <td class="py-3 pr-4 font-semibold text-primary">{{ formatDate(item.form.contribution_next_invoice_on) }}</td>
                                <td class="py-3 pr-4">
                                    <span class="inline-flex rounded-full px-2 py-1 text-xs font-semibold" :class="paymentDueClass(item.days)">
                                        {{ paymentDueLabel(item.days) }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-primary">{{ formatMoney(item.form.contribution_amount) }}</td>
                                <td class="py-3 pr-4 text-secondary">{{ intervalLabel(item.form.contribution_interval) }}</td>
                                <td class="py-3 pr-4 text-secondary">{{ paymentMethodLabel(item.form.payment_method) || tx('auto.Offen', 'Offen') }}</td>
                                <td class="py-3 pr-4">
                                    <div class="flex flex-wrap gap-2">
                                        <button type="button" class="rounded bg-buttonPrimary px-2 py-1 text-xs font-semibold text-buttonTextPrimary" @click="openInvoice(item.member); activeTab = 'members'">
                                            {{ tx('club_memberships.workspace.create_invoice', 'Rechnung erstellen') }}
                                        </button>
                                        <button type="button" class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary" @click="editMember(item.member); activeTab = 'members'">
                                            {{ tx('club_memberships.workspace.edit', 'Bearbeiten') }}
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!paymentSchedule.length" class="py-6 text-sm text-secondary">{{ tx('club_memberships.workspace.no_payment_schedule', 'Noch keine nächsten Zahlungen geplant.') }}</p>
                </div>
            </section>

            <section v-if="activeTab === 'invoices'" class="surface-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-lg font-semibold text-primary">{{ tx('auto.Rechnungen', 'Rechnungen') }}</h2>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-inputBg"
                        :aria-expanded="showDunningRulesPanel"
                        @click="showDunningRulesPanel = !showDunningRulesPanel"
                    >
                        <i class="las la-bell text-sm" aria-hidden="true"></i>
                        {{ tx('club_memberships.workspace.dunning_rules', 'Mahnregeln') }} ({{ dunningRules.length }})
                        <i class="las text-sm text-secondary" :class="showDunningRulesPanel ? 'la-angle-up' : 'la-angle-down'" aria-hidden="true"></i>
                    </button>
                </div>

                <div v-if="showDunningRulesPanel" class="mt-4 rounded-xl border border-border bg-bg p-4">
                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="text-sm font-semibold text-primary">{{ tx('club_memberships.workspace.dunning_rules_title', 'Mahnregeln & Mahngebühren') }}</h3>
                            <p class="text-xs text-secondary">{{ tx('club_memberships.workspace.dunning_rules_hint', 'Lege Fristen nach Fälligkeit, Zahlungsfristen und optionale Mahngebühren je Mahnstufe fest.') }}</p>
                        </div>
                    </div>

                    <form class="mt-4 grid gap-3 md:grid-cols-3" @submit.prevent="saveDunningRule">
                        <label class="text-xs font-semibold text-primary">
                            {{ tx('club_memberships.workspace.name', 'Name') }}
                            <input v-model.trim="dunningRuleForm.name" maxlength="120" required :placeholder="tx('club_memberships.workspace.dunning_name_placeholder', 'z. B. 1. Mahnung')" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary">
                        </label>
                        <label class="text-xs font-semibold text-primary">
                            {{ tx('club_memberships.workspace.dunning_level', 'Mahnstufe') }}
                            <select v-model.number="dunningRuleForm.level" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary">
                                <option :value="1">{{ tx('auto.Stufe 1 (Zahlungserinnerung)', 'Stufe 1 (Zahlungserinnerung)') }}</option>
                                <option :value="2">{{ tx('auto.Stufe 2 (1. Mahnung)', 'Stufe 2 (1. Mahnung)') }}</option>
                                <option :value="3">{{ tx('auto.Stufe 3 (Letzte Mahnung)', 'Stufe 3 (Letzte Mahnung)') }}</option>
                            </select>
                        </label>
                        <label class="text-xs font-semibold text-primary">
                            {{ tx('club_memberships.workspace.dunning_days_overdue', 'Überfällig ab (Tage)') }}
                            <input v-model.number="dunningRuleForm.days_overdue" type="number" min="1" max="365" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary">
                        </label>
                        <label class="text-xs font-semibold text-primary">
                            {{ tx('club_memberships.workspace.dunning_grace_days', 'Zahlungsfrist (Tage)') }}
                            <input v-model.number="dunningRuleForm.grace_days" type="number" min="1" max="90" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary">
                        </label>
                        <label class="text-xs font-semibold text-primary">
                            {{ tx('club_memberships.workspace.dunning_fee', 'Mahngebühr (€ optional)') }}
                            <input v-model="dunningRuleForm.fee_amount" type="number" min="0" max="9999.99" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary">
                        </label>
                        <label class="flex items-center gap-2 self-end rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            <input v-model="dunningRuleForm.is_active" type="checkbox" class="rounded border-border bg-bg">
                            {{ tx('auto.aktiv', 'aktiv') }}
                        </label>
                        <label class="text-xs font-semibold text-primary md:col-span-3">
                            {{ tx('club_memberships.workspace.dunning_message', 'Hinweistext / Mahntext (optional)') }}
                            <textarea v-model="dunningRuleForm.message_template" rows="2" maxlength="2000" :placeholder="tx('club_memberships.workspace.dunning_message_placeholder', 'Bitte überweise den offenen Betrag innerhalb der genannten Frist.')" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary"></textarea>
                        </label>
                        <div class="flex flex-wrap items-center justify-end gap-2 md:col-span-3">
                            <button v-if="editingDunningRuleId" type="button" class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary" @click="resetDunningRuleForm">{{ tx('auto.Abbrechen', 'Abbrechen') }}</button>
                            <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-2 text-xs font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="dunningRuleForm.processing">
                                {{ editingDunningRuleId ? tx('club_memberships.workspace.update_dunning_rule', 'Mahnregel aktualisieren') : tx('club_memberships.workspace.save_dunning_rule', 'Mahnregel speichern') }}
                            </button>
                        </div>
                    </form>

                    <div v-if="dunningRules.length" class="mt-4 space-y-2 border-t border-border pt-3">
                        <article v-for="rule in dunningRules" :key="rule.id" class="flex flex-col gap-2 rounded-lg border border-border bg-card p-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-sm font-semibold text-primary">
                                    {{ rule.name }}
                                    <span class="ms-2 rounded-full bg-bg px-2 py-0.5 text-[11px] font-semibold text-secondary">{{ tx('auto.Stufe', 'Stufe') }} {{ rule.level }}</span>
                                    <span class="ms-1 rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="rule.is_active ? 'bg-air-green/15 text-readable-emerald' : 'bg-muted text-secondary'">{{ rule.is_active ? 'aktiv' : 'inaktiv' }}</span>
                                </p>
                                <p class="mt-0.5 text-xs text-secondary">
                                    Ab {{ rule.days_overdue }} Tagen überfällig · Zahlungsfrist {{ rule.grace_days }} Tage · Mahngebühr {{ formatMoney(rule.fee_amount) }}
                                </p>
                            </div>
                            <div class="flex items-center gap-2">
                                <button type="button" class="rounded-lg border border-border px-2.5 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg" @click="editDunningRule(rule)">{{ tx('club_memberships.workspace.edit', 'Bearbeiten') }}</button>
                                <button type="button" class="rounded-lg border border-error/40 px-2.5 py-1.5 text-xs font-semibold text-readable-red hover:bg-error/10" @click="removeDunningRule(rule)">{{ tx('club_memberships.workspace.remove', 'Entfernen') }}</button>
                            </div>
                        </article>
                    </div>
                </div>
                <p v-if="invoiceActionFeedback" class="mt-3 rounded-lg border border-success/30 bg-success/10 px-3 py-2 text-sm font-semibold text-readable-emerald" aria-live="polite">{{ invoiceActionFeedback }}</p>
                <p v-if="invoiceActionError" class="mt-3 rounded-lg border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-readable-red" role="alert">{{ invoiceActionError }}</p>
                <div class="mt-4 rounded-xl border border-border bg-bg p-4">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-end">
                        <label class="flex-1 text-xs font-semibold uppercase text-secondary">
                            {{ tx('club_memberships.workspace.invoice_run_date', 'Stichtag') }}
                            <input v-model="invoiceRunForm.run_date" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </label>
                        <label class="flex-1 text-xs font-semibold uppercase text-secondary">
                            {{ tx('club_memberships.workspace.due_date', 'Fällig am') }}
                            <input v-model="invoiceRunForm.due_date" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </label>
                        <label class="flex-1 text-xs font-semibold uppercase text-secondary">
                            {{ tx('auto.Titel', 'Titel') }}
                            <input v-model="invoiceRunForm.title" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </label>
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:cursor-wait disabled:opacity-60" :disabled="invoiceRunPreviewLoading" @click="previewInvoiceRun">
                            {{ invoiceRunPreviewLoading ? tx('auto.Wird geprüft …', 'Wird geprüft …') : tx('club_memberships.workspace.preview_invoice_run', 'Vorschau prüfen') }}
                        </button>
                        <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-60" :disabled="invoiceRunForm.processing || !invoiceRunPreview?.billable_count" @click="createInvoiceRun">
                            {{ invoiceRunForm.processing ? tx('auto.Wird gespeichert …', 'Wird gespeichert …') : tx('club_memberships.workspace.create_invoice_run', 'Rechnungslauf erstellen') }}
                        </button>
                    </div>
                    <p v-if="invoiceRunForm.errors.run_date || invoiceRunForm.errors.due_date || invoiceRunForm.errors.title" class="mt-2 text-sm font-semibold text-readable-red">
                        {{ invoiceRunForm.errors.run_date || invoiceRunForm.errors.due_date || invoiceRunForm.errors.title }}
                    </p>
                    <div v-if="invoiceRunPreview" class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        <div class="rounded-lg border border-border bg-inputBg p-3">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.billable_members', 'Erstellbar') }}</p>
                            <p class="mt-1 text-lg font-bold text-primary">{{ invoiceRunPreview.billable_count }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-inputBg p-3">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.invoice_run_total', 'Gesamt') }}</p>
                            <p class="mt-1 text-lg font-bold text-primary">{{ formatMoney(invoiceRunPreview.total_amount) }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-inputBg p-3">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.bank_transfer', 'Überweisung') }}</p>
                            <p class="mt-1 text-lg font-bold text-primary">{{ invoiceRunPreview.transfer_count }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-inputBg p-3">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.direct_debit', 'Lastschrift') }}</p>
                            <p class="mt-1 text-lg font-bold text-primary">{{ invoiceRunPreview.direct_debit_count }}</p>
                        </div>
                        <div class="rounded-lg border p-3" :class="invoiceRunBlockingCount ? 'border-error/40 bg-error/10' : 'border-border bg-inputBg'">
                            <p class="text-xs font-semibold uppercase" :class="invoiceRunBlockingCount ? 'text-readable-red' : 'text-secondary'">{{ tx('club_memberships.workspace.skipped', 'Übersprungen') }}</p>
                            <p class="mt-1 text-lg font-bold" :class="invoiceRunBlockingCount ? 'text-readable-red' : 'text-primary'">{{ invoiceRunPreview.skipped_count }}</p>
                        </div>
                    </div>
                    <div v-if="invoiceRunPreview?.rows?.length" class="mt-4 max-h-80 overflow-auto rounded-lg border border-border">
                        <table class="min-w-full text-left text-xs">
                            <thead class="bg-inputBg text-secondary">
                                <tr>
                                    <th class="px-3 py-2">{{ tx('auto.Mitglied', 'Mitglied') }}</th>
                                    <th class="px-3 py-2">{{ tx('auto.Betrag', 'Betrag') }}</th>
                                    <th class="px-3 py-2">{{ tx('club_memberships.workspace.period', 'Zeitraum') }}</th>
                                    <th class="px-3 py-2">{{ tx('club_memberships.workspace.payment_method_label', 'Zahlmethode') }}</th>
                                    <th class="px-3 py-2">{{ tx('auto.Status', 'Status') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr v-for="row in invoiceRunPreview.rows" :key="`${row.member_type}-${row.member_id}`" :class="row.skip_reason === 'missing_recipient' ? 'bg-error/5' : ''">
                                    <td class="px-3 py-2 text-primary">
                                        <span class="block font-semibold">{{ row.member_name }}</span>
                                        <span class="block text-secondary">{{ row.member_email || '-' }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-primary">
                                        <span class="block font-semibold">{{ formatMoney(row.amount) }}</span>
                                        <span v-if="row.snapshot?.prorated" class="block text-secondary">
                                            {{ row.snapshot.billable_days }}/{{ row.snapshot.period_days }} Tage ·
                                            Vollbetrag {{ formatMoney(row.snapshot.full_amount) }}
                                        </span>
                                        <span v-if="Number(row.snapshot?.component_amount || 0) > 0" class="block text-secondary">
                                            Zuschläge: {{ formatMoney(row.snapshot.component_amount) }}
                                        </span>
                                        <span v-if="Number(row.snapshot?.discount_amount || 0) > 0" class="block text-secondary">
                                            Rabatte: -{{ formatMoney(row.snapshot.discount_amount) }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2 text-secondary">{{ formatDate(row.billing_period_start) }} – {{ formatDate(row.billing_period_end) }}</td>
                                    <td class="px-3 py-2 text-secondary">{{ row.payment_flow === 'direct_debit' ? tx('club_memberships.workspace.direct_debit', 'Lastschrift') : tx('club_memberships.workspace.bank_transfer', 'Überweisung') }}</td>
                                    <td class="px-3 py-2">
                                        <span class="rounded-full px-2 py-1 font-semibold" :class="row.can_create
                                            ? 'bg-success/10 text-readable-emerald'
                                            : (row.skip_reason === 'missing_recipient' ? 'bg-error/10 text-readable-red' : 'bg-warning/10 text-readable-amber')">
                                            {{ row.can_create
                                                ? tx('club_memberships.workspace.ready', 'Bereit')
                                                : (row.skip_reason === 'duplicate'
                                                    ? tx('club_memberships.workspace.duplicate_invoice', 'Schon vorhanden')
                                                    : (row.skip_reason === 'missing_recipient'
                                                        ? tx('club_memberships.workspace.missing_recipient', 'Zahlungs- oder Empfängerdaten fehlen')
                                                        : tx('club_memberships.workspace.skipped', 'Übersprungen'))) }}
                                        </span>
                                        <span v-if="row.skip_reason === 'missing_recipient'" class="mt-2 block font-semibold text-readable-red">
                                            {{ row.payment_flow === 'direct_debit'
                                                ? tx('club_memberships.workspace.missing_sepa_details', 'Lastschriftangaben oder Mandat fehlen.')
                                                : tx('club_memberships.workspace.missing_invoice_email', 'Für den Rechnungsversand fehlt eine E-Mail-Adresse.') }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-sm text-secondary">{{ filteredInvoices.length }} von {{ invoices.length }} {{ tx('auto.Rechnungen', 'Rechnungen') }} sichtbar.</p>
                    <select v-model="invoiceStatusFilter" :aria-label="tx('club_memberships.workspace.invoice_status_filter', 'Rechnungsstatus filtern')" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        <option value="all">{{ tx('auto.Alle Status', 'Alle Status') }}</option>
                        <option v-for="status in invoiceStatusOptions" :key="status.value" :value="status.value">
                            {{ status.label }}
                        </option>
                    </select>
                </div>
                <SavedViewBar
                    :views="invoiceSavedViews.views.value.filter(inCurrentClub)"
                    :loading="invoiceSavedViews.loading.value"
                    :error="invoiceSavedViews.error.value"
                    @apply="applyInvoiceSavedView"
                    @save="saveInvoiceView"
                    @remove="invoiceSavedViews.remove"
                    @renamed="invoiceSavedViews.replace"
                />
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-lg border border-border bg-bg p-4">
                        <p class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Offen', 'Offen') }}</p>
                        <p class="mt-2 text-xl font-bold text-primary">{{ invoiceSummary.open_count || 0 }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ formatMoney(invoiceSummary.open_amount) }}</p>
                    </div>
                    <div class="rounded-lg border border-border bg-bg p-4">
                        <p class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Bezahlt', 'Bezahlt') }}</p>
                        <p class="mt-2 text-xl font-bold text-primary">{{ invoiceSummary.paid_count || 0 }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ formatMoney(invoiceSummary.paid_amount) }}</p>
                    </div>
                    <div class="rounded-lg border border-border bg-bg p-4">
                        <p class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Überfällig', 'Überfällig') }}</p>
                        <p class="mt-2 text-xl font-bold text-primary">{{ invoiceSummary.overdue_count || 0 }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ formatMoney(invoiceSummary.overdue_amount) }}</p>
                    </div>
                    <div class="rounded-lg border border-border bg-bg p-4">
                        <p class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Storniert', 'Storniert') }}</p>
                        <p class="mt-2 text-xl font-bold text-primary">{{ invoiceSummary.cancelled_count || 0 }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ formatMoney(invoiceSummary.cancelled_amount) }}</p>
                    </div>
                </div>
                <div class="custom-scrollbar mt-4 overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="text-xs uppercase text-secondary">
                            <tr>
                                <th class="py-2 pr-4">{{ tx('auto.Nr.', 'Nr.') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.User', 'User') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Titel', 'Titel') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Betrag', 'Betrag') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Fällig', 'Fällig') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Status', 'Status') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Aktion', 'Aktion') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="invoice in filteredInvoices" :key="invoice.id">
                                <td class="py-3 pr-4">
                                    <button type="button" class="font-semibold text-readable-accent underline-offset-2 hover:underline" @click="openInvoiceReceipt(invoice)">
                                        {{ invoice.number }}
                                    </button>
                                </td>
                                <td class="py-3 pr-4 text-secondary">{{ invoice.member?.name || invoice.user?.name || '-' }}</td>
                                <td class="py-3 pr-4 text-primary">
                                    <span class="block">{{ invoice.title || '-' }}</span>
                                    <span v-if="invoice.billing_period_start || invoice.billing_period_end" class="mt-1 block text-xs text-secondary">
                                        {{ formatDate(invoice.billing_period_start) }} – {{ formatDate(invoice.billing_period_end) }}
                                    </span>
                                    <span class="mt-1 block text-xs text-secondary">
                                        {{ tx('club_memberships.workspace.business_year', 'Geschäftsjahr') }}: {{ invoice.business_year_period?.name || tx('club_memberships.workspace.historically_unassigned', 'historisch unzugeordnet') }}
                                    </span>
                                    <span v-if="['recurring_contribution', 'membership_contribution'].includes(invoice.source)" class="mt-1 block text-xs text-secondary">
                                        {{ tx('club_memberships.workspace.contribution_year', 'Beitragsjahr') }}: {{ invoice.contribution_year_period?.name || tx('club_memberships.workspace.historically_unassigned', 'historisch unzugeordnet') }}
                                    </span>
                                    <span v-if="invoice.reminder_sent_at" class="mt-1 block text-xs font-semibold text-readable-amber">
                                        {{ tx('club_memberships.workspace.reminder_sent_on', 'Erinnert am {date}', { date: formatDate(invoice.reminder_sent_at) }) }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-primary">
                                    {{ formatMoney(invoice.amount) }}
                                    <span v-if="invoice.is_partially_paid" class="mt-1 block text-xs text-secondary">
                                        {{ tx('club_memberships.workspace.outstanding_balance', 'Restbetrag') }}: {{ formatMoney(invoice.outstanding_amount) }}
                                    </span>
                                    <span v-if="Number(invoice.overpaid_amount) > 0" class="mt-1 block text-xs text-secondary">
                                        {{ tx('club_memberships.workspace.overpayment', 'Überzahlung') }}: {{ formatMoney(invoice.overpaid_amount) }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-secondary">{{ formatDate(invoice.due_date) }}</td>
                                <td class="py-3 pr-4">
                                    <div class="flex flex-col gap-2">
                                        <span class="inline-flex w-fit rounded-full px-2 py-1 text-xs font-semibold" :class="invoiceStatusClass(invoice.status)">
                                            {{ invoice.status_label || invoiceStatusLabel(invoice.status) }}
                                        </span>
                                        <select :value="invoice.status" class="rounded border border-border bg-inputBg px-2 py-1 text-xs text-primary disabled:cursor-wait disabled:opacity-60" :disabled="processingInvoiceIds.has(invoice.id)" @change="requestInvoiceStatusUpdate(invoice, $event.target.value, $event)">
                                            <option v-for="status in editableInvoiceStatuses(invoice)" :key="status.value" :value="status.value">
                                                {{ status.label }}
                                            </option>
                                        </select>
                                    </div>
                                </td>
                                <td class="py-3 pr-4">
                                    <div class="flex flex-wrap gap-2">
                                        <button v-if="!['paid', 'cancelled', 'waived'].includes(invoice.status)" type="button" class="rounded bg-buttonPrimary px-2 py-1 text-xs text-buttonTextPrimary disabled:cursor-wait disabled:opacity-60" :disabled="processingInvoiceIds.has(invoice.id)" @click="openPayment(invoice)">
                                            {{ tx('club_memberships.workspace.record_payment', 'Zahlung erfassen') }}
                                        </button>
                                        <button
                                            v-if="!['paid', 'cancelled', 'waived'].includes(invoice.status)"
                                            type="button"
                                            class="rounded border border-border px-2 py-1 text-xs text-primary disabled:cursor-not-allowed disabled:opacity-50"
                                            :disabled="capabilities.payment_reminders === false || processingInvoiceIds.has(invoice.id)"
                                            :title="capabilities.payment_reminders === false ? tx('club_memberships.workspace.payment_reminders_unavailable', 'Mahnungen sind ab Club verfügbar') : ''"
                                            @click="sendReminder(invoice)"
                                        >
                                            {{ tx('club_memberships.workspace.payment_reminder', 'Mahnung') }}
                                        </button>
                                        <button
                                            v-if="invoice.status === 'cancelled' && !invoice.replacement_invoice_id"
                                            type="button"
                                            class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary disabled:cursor-wait disabled:opacity-60"
                                            :disabled="processingInvoiceIds.has(invoice.id)"
                                            @click="replacementInvoice = invoice"
                                        >
                                            {{ tx('club_memberships.workspace.accidentally_cancelled', 'Ersatzrechnung erstellen') }}
                                        </button>
                                        <span
                                            v-else-if="invoice.status === 'cancelled' && invoice.replacement_invoice_id"
                                            class="rounded border border-border bg-inputBg px-2 py-1 text-xs text-secondary"
                                        >
                                            {{ invoice.replacement_invoice_number
                                                ? tx('club_memberships.workspace.replacement_invoice_badge', 'Ersatzrechnung: {number}', { number: invoice.replacement_invoice_number })
                                                : tx('club_memberships.workspace.replacement_invoice_exists', 'Ersatzrechnung erstellt') }}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!filteredInvoices.length" class="py-6 text-sm text-secondary">{{ tx('auto.Keine passenden Rechnungen.', 'Keine passenden Rechnungen.') }}</p>
                </div>
            </section>

            <section v-if="activeTab === 'payments'" class="surface-card p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ tx('club_memberships.workspace.treasury_eyebrow', 'Vereinskasse') }}</p>
                        <h2 class="mt-1 text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.treasury_title', 'Einnahmen, Ausgaben und Bestände') }}</h2>
                        <p class="mt-1 max-w-2xl text-sm text-secondary">
                            {{ tx('club_memberships.workspace.treasury_intro', 'Mitgliedszahlungen, Spenden und Vorauszahlungen fließen automatisch ein. Zusätzliche Einnahmen und Ausgaben werden im Kassenbuch erfasst.') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <template v-if="selectedClub.can_manage_finance">
                            <button v-for="(label, kind) in { donation: 'Spende erfassen', prepayment: 'Vorauszahlung erfassen' }" :key="kind"
                                type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary"
                                :aria-expanded="paymentEntry === kind" :disabled="capabilities.payment_tracking === false" @click="paymentEntry = paymentEntry === kind ? '' : kind">
                                {{ financeLabel(label) }}
                            </button>
                        </template>
                        <button
                            type="button"
                            class="rounded-lg border border-air-green/50 px-4 py-2 text-sm font-semibold text-readable-emerald hover:bg-air-green/10"
                            @click="openFinanceEntryModal('income')"
                        >
                            {{ tx('club_memberships.workspace.book_income', 'Einnahme buchen') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg border border-error/50 px-4 py-2 text-sm font-semibold text-readable-red hover:bg-error/10"
                            @click="openFinanceEntryModal('expense')"
                        >
                            {{ tx('club_memberships.workspace.book_expense', 'Ausgabe buchen') }}
                        </button>
                    </div>
                </div>

                <p v-if="bankImportFeedback" class="mt-4 rounded-lg border border-success/30 bg-success/10 px-3 py-2 text-sm font-semibold text-readable-emerald" aria-live="polite">
                    {{ bankImportFeedback }}
                </p>
                <ClubDonationForm v-if="paymentEntry && selectedClub.can_manage_finance" :key="selectedClub.id + paymentEntry" :club="selectedClub" :accounts="financeOptions.accounts" :prepayment="paymentEntry === 'prepayment'" @recorded="donationRecorded" @cancel="paymentEntry = ''" />
                <p v-if="financeActionFeedback" class="mt-4 rounded-lg border border-success/30 bg-success/10 px-3 py-2 text-sm font-semibold text-readable-emerald" aria-live="polite">
                    {{ financeActionFeedback }}
                </p>
                <p v-if="financeActionError" class="mt-4 rounded-lg border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-readable-red" role="alert">
                    {{ financeActionError }}
                </p>

                <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <div class="rounded-lg border border-border bg-inputBg/60 p-4">
                        <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.cash_balance', 'Barbestand') }}</div>
                        <div class="mt-2 text-2xl font-bold text-primary">{{ formatMoney(cashBalance) }}</div>
                        <div class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.current_balance', 'aktueller Bestand') }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-inputBg/60 p-4">
                        <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.bank_balance', 'Bankbestand') }}</div>
                        <div class="mt-2 text-2xl font-bold text-primary">{{ formatMoney(bankBalance) }}</div>
                        <div class="mt-1 text-xs text-secondary">{{ tx('club_memberships.workspace.current_balance', 'aktueller Bestand') }}</div>
                    </div>
                    <div class="rounded-lg border border-border bg-inputBg/60 p-4">
                        <div class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Gesamt', 'Gesamt') }}</div>
                        <div class="mt-2 text-2xl font-bold text-primary">{{ formatMoney(totalBalance) }}</div>
                        <div class="mt-1 text-xs text-secondary">
                            <span v-if="unassignedBalance > 0">{{ tx('club_memberships.workspace.manual_included', 'inkl. {amount} manuell', { amount: formatMoney(unassignedBalance) }) }}</span>
                            <span v-else>{{ tx('club_memberships.workspace.current_total', 'aktueller Gesamtbestand') }}</span>
                        </div>
                    </div>
                    <div class="rounded-lg border border-air-green/25 bg-air-green/5 p-4">
                        <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.income', 'Einnahmen') }}</div>
                        <div class="mt-2 text-2xl font-bold text-readable-emerald">{{ formatMoney(incomePeriodTotal) }}</div>
                        <div class="mt-1 text-xs text-secondary">{{ financePeriodLabel }}</div>
                    </div>
                    <div class="rounded-lg border border-error/25 bg-error/5 p-4">
                        <div class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.expenses', 'Ausgaben') }}</div>
                        <div class="mt-2 text-2xl font-bold text-readable-red">{{ formatMoney(expensePeriodTotal) }}</div>
                        <div class="mt-1 text-xs text-secondary">{{ financePeriodLabel }}</div>
                    </div>
                </div>
            </section>

            <section v-if="activeTab === 'payments' && selectedClub?.payment_period_cents" class="surface-card p-5">
                <h3 class="font-semibold text-primary">{{ financeLabel('Zahlungseingänge nach Art') }} · {{ financePeriodLabel }}</h3>
                <dl class="mt-3 flex flex-wrap gap-x-10 gap-y-3">
                    <div v-for="(label, kind) in paymentKind" :key="kind">
                        <dt class="text-sm text-secondary">{{ financeLabel(label) }}</dt>
                        <dd class="font-semibold tabular-nums text-primary">{{ formatMoney(selectedClub.payment_period_cents[kind] / 100) }}</dd>
                    </div>
                </dl>
            </section>
            <ClubFinanceWorkspace v-if="isFinanceWorkspace && selectedClub" v-show="activeTab === 'budgets'" ref="financeWorkspace" :club-id="selectedClub.id" :initial-view="requestedFinanceView" :invoices="invoices" :payments="payments" @options="financeOptions = $event" @changed="router.reload({ only: ['clubs'] })" />

            <section v-if="activeTab === 'payments'" class="surface-card p-5">
                <div>
                    <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.recorded_payments', 'Erfasste Zahlungen') }}</h2>
                    <p class="mt-1 text-sm text-secondary">
                        {{ tx('club_memberships.workspace.recorded_payments_intro', 'Öffne eine Zahlung, um den Beleg und alle Teilzahlungen der zugehörigen Rechnung zu prüfen.') }}
                    </p>
                </div>
                <div class="custom-scrollbar mt-4 overflow-x-auto">
                    <table v-if="payments.length" class="min-w-full text-left text-sm">
                        <thead class="text-xs uppercase text-secondary">
                            <tr>
                                <th class="py-2 pr-4">{{ tx('auto.Beleg', 'Beleg') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Mitglied', 'Mitglied') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Datum', 'Datum') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.payment_method', 'Zahlungsart') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Betrag', 'Betrag') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="payment in payments" :key="payment.id" class="cursor-pointer hover:bg-inputBg/50" @click="openPaymentReceipt(payment)">
                                <td class="py-3 pr-4">
                                    <button type="button" class="font-semibold text-readable-accent underline-offset-2 hover:underline" @click.stop="openPaymentReceipt(payment)">
                                        {{ payment.receipt_number || `#${payment.id}` }}
                                    </button>
                                    <span v-if="paymentKind[payment.purpose]" class="block text-xs text-secondary">{{ financeLabel(paymentKind[payment.purpose]) }}</span>
                                    <span v-if="payment.invoice?.number" class="mt-1 block text-xs text-secondary">
                                        {{ tx('auto.Rechnung', 'Rechnung') }} {{ payment.invoice.number }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-primary">{{ paymentPersonLabel(payment) }}</td>
                                <td class="py-3 pr-4 text-secondary">{{ formatDate(payment.paid_at || payment.created_at) }}</td>
                                <td class="py-3 pr-4 text-secondary">{{ paymentMethodLabel(payment.method) }}<span class="block text-xs">{{ financeOptions.accounts.find(a => a.id === payment.club_money_account_id)?.name || tx('club_memberships.workspace.historically_unassigned', 'Nicht zugeordnet') }}</span></td>
                                <td class="py-3 pr-4 font-semibold" :class="paymentStateClass(payment)">{{ formatMoney(payment.amount) }}
                                    <span class="mt-1 block text-xs">{{ paymentStateLabel(payment) }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="rounded-lg border border-dashed border-border bg-bg/50 p-4 text-sm text-secondary">
                        {{ tx('club_memberships.workspace.no_recorded_payments', 'Noch keine Zahlungen erfasst.') }}
                    </p>
                </div>
            </section>

            <section v-if="activeTab === 'cashbook'" class="surface-card p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.cashbook', 'Kassenbuch') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tx('club_memberships.workspace.cashbook_intro', 'Freie Einnahmen und Ausgaben, die nicht aus einer Mitgliedsrechnung entstehen.') }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <label class="inline-flex cursor-pointer items-center rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary focus-within:ring-2 focus-within:ring-air-blue">
                            <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp,application/pdf" :disabled="uploadingReceipt || financeEntryForm.processing" @change="reviewReceipt">
                            {{ receiptText('upload') }}{{ uploadingReceipt ? ' …' : '' }}
                        </label>
                        <button
                            type="button"
                            class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
                            @click="openFinanceEntryModal('expense')"
                        >
                            {{ tx('club_memberships.workspace.add_booking', 'Buchung hinzufügen') }}
                        </button>
                    </div>
                </div>
                <p v-if="receiptFeedback" class="mt-2 text-sm text-primary" role="status">{{ receiptFeedback }}</p>

                <div class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-lg border border-border bg-inputBg/60 px-4 py-2.5 text-sm">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.cash_balance', 'Barbestand') }}:</span>
                        <span class="font-bold tabular-nums text-primary">{{ formatMoney(cashBalance) }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.bank_balance', 'Bankbestand') }}:</span>
                        <span class="font-bold tabular-nums text-primary">{{ formatMoney(bankBalance) }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Gesamt', 'Gesamt') }}:</span>
                        <span class="font-bold tabular-nums text-primary">{{ formatMoney(totalBalance) }}</span>
                    </div>
                </div>

                <div class="custom-scrollbar mt-4 overflow-x-auto">
                    <table v-if="financeEntries.length" class="min-w-full text-left text-sm">
                        <thead class="text-xs uppercase text-secondary">
                            <tr>
                                <th class="py-2 pr-4">{{ tx('auto.Datum', 'Datum') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.booking', 'Buchung') }}</th>
                                <th class="py-2 pr-4">{{ tx('club_memberships.workspace.account', 'Konto') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Betrag', 'Betrag') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Aktion', 'Aktion') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="entry in financeEntries" :key="entry.id">
                                <td class="py-3 pr-4 text-secondary">{{ formatDate(entry.booked_on) }}</td>
                                <td class="py-3 pr-4">
                                    <div class="font-semibold text-primary">{{ entry.title }}</div>
                                    <div v-if="entry.receipt_file?.display_name" class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-secondary [overflow-wrap:anywhere]">
                                        <a
                                            v-if="entry.receipt_file.preview_url"
                                            :href="entry.receipt_file.preview_url"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="inline-flex items-center gap-1 font-semibold text-link underline-offset-2 hover:underline"
                                        >
                                            <i class="las la-paperclip" aria-hidden="true"></i>
                                            {{ receiptText('file') }} · {{ entry.receipt_file.display_name }}
                                        </a>
                                        <span v-else>{{ receiptText('file') }} · {{ entry.receipt_file.display_name }}</span>
                                        <a
                                            v-if="entry.receipt_file.download_url"
                                            :href="entry.receipt_file.download_url"
                                            class="inline-flex items-center gap-1 font-semibold text-secondary underline-offset-2 hover:text-primary hover:underline"
                                        >
                                            <i class="las la-download" aria-hidden="true"></i>
                                            {{ receiptText('download') }}
                                        </a>
                                    </div>
                                    <div class="text-xs text-secondary">
                                        {{ entry.entry_kind === 'transfer' ? 'Transfer' : entry.entry_kind === 'opening' ? 'Anfangsbestand' : entry.category || financeTypeLabel(entry.type) }}
                                        <span v-if="entry.reference"> · {{ entry.reference }}</span>
                                    </div>
                                    <div class="mt-1 text-xs text-secondary">
                                        {{ tx('club_memberships.workspace.business_year', 'Geschäftsjahr') }}: {{ entry.business_year_period?.name || tx('club_memberships.workspace.historically_unassigned', 'historisch unzugeordnet') }}
                                    </div>
                                </td>
                                <td class="py-3 pr-4 text-secondary">{{ financeOptions.accounts.find(a => a.id === entry.club_money_account_id)?.name || financeAccountLabel(entry.account) }}</td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="financeEntryClasses(entry)">
                                        {{ entry.type === 'income' ? '+' : '-' }} {{ formatMoney(entry.amount) }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4">
                                    <button
                                        v-if="!entry.entry_kind || entry.entry_kind === 'operating'"
                                        type="button"
                                        class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary hover:bg-inputBg"
                                        @click="openFinanceEntryModal(entry.type, entry)"
                                    >
                                        {{ tx('auto.Bearbeiten', 'Bearbeiten') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="rounded-lg border border-dashed border-border bg-bg/50 p-4 text-sm text-secondary">
                        {{ tx('club_memberships.workspace.no_entries', 'Noch keine freien Einnahmen oder Ausgaben erfasst.') }}
                    </p>
                </div>
            </section>

            <section v-if="activeTab === 'bank'" class="surface-card p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.bank_reconciliation', 'Bankabgleich') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tx('club_memberships.workspace.bank_intro', 'CSV-Umsätze importieren, Rechnungen automatisch zuordnen und unklare Treffer manuell bestätigen.') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="!selectedClub.can_manage_finance || capabilities.bank_reconciliation === false"
                        :title="capabilities.bank_reconciliation === false ? tx('club_memberships.workspace.bank_unavailable', 'Bankabgleich ist ab Pro verfügbar') : ''"
                        @click="showBankImportModal = true"
                    >
                        {{ tx('club_memberships.workspace.import_bank_csv', 'Bank-CSV importieren') }}
                    </button>
                </div>

                <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-wrap items-center gap-3">
                        <p class="text-sm text-secondary">{{ tx('club_memberships.workspace.visible_transactions', '{visible} von {total} Umsätzen sichtbar.', { visible: filteredBankTransactions.length, total: bankTransactions.length }) }}</p>
                        <span class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-inputBg/60 px-3 py-1 text-xs font-semibold text-secondary">
                            <span>{{ tx('club_memberships.workspace.bank_balance', 'Bankbestand') }}:</span>
                            <span class="font-bold tabular-nums text-primary">{{ formatMoney(bankBalance) }}</span>
                        </span>
                    </div>
                    <select v-model="transactionStatusFilter" :aria-label="tx('club_memberships.workspace.transaction_status_filter', 'Bankumsatzstatus filtern')" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        <option value="all">{{ tx('auto.Alle Status', 'Alle Status') }}</option>
                        <option value="matched">{{ tx('club_memberships.workspace.matched', 'Verbucht') }}</option>
                        <option value="suggested">{{ tx('club_memberships.workspace.suggested', 'Vorschlag') }}</option>
                        <option value="unmatched">{{ tx('auto.Offen', 'Offen') }}</option>
                    </select>
                </div>

                <div class="custom-scrollbar mt-4 overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="text-xs uppercase text-secondary">
                            <tr>
                                <th class="py-2 pr-4">{{ tx('auto.Datum', 'Datum') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Zahler', 'Zahler') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Betrag', 'Betrag') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Rechnung', 'Rechnung') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Status', 'Status') }}</th>
                                <th class="py-2 pr-4">{{ tx('auto.Aktion', 'Aktion') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="transaction in filteredBankTransactions" :key="transaction.id">
                                <td class="py-3 pr-4 text-secondary">
                                    {{ formatDate(transaction.booking_date) }}
                                    <span class="mt-1 block text-xs">{{ transaction.business_year_period?.name || tx('club_memberships.workspace.historically_unassigned', 'historisch unzugeordnet') }}</span>
                                </td>
                                <td class="py-3 pr-4">
                                    <div class="text-primary">{{ transaction.debtor_name || '-' }}</div>
                                    <div class="text-xs text-secondary">{{ financeOptions.accounts.find(a => a.id === transaction.club_money_account_id)?.name || tx('club_memberships.workspace.historically_unassigned', 'Nicht zugeordnet') }}</div>
                                    <div class="text-xs text-secondary">{{ transaction.debtor_iban || transaction.purpose || '-' }}</div>
                                </td>
                                <td class="py-3 pr-4 text-primary">{{ formatMoney(transaction.amount) }}</td>
                                <td class="py-3 pr-4 text-secondary">
                                    {{ transaction.invoice?.number || '-' }}
                                    <span v-if="transaction.invoice?.title">- {{ transaction.invoice.title }}</span>
                                </td>
                                <td class="py-3 pr-4">
                                    <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="{
                                        'bg-air-green/15 text-readable-emerald': transaction.status === 'matched',
                                        'bg-air-blue/15 text-readable-accent': transaction.status === 'suggested',
                                        'bg-muted text-secondary': transaction.status === 'unmatched',
                                    }">
                                        {{ transaction.status === 'matched' ? tx('club_memberships.workspace.matched', 'Verbucht') : transaction.status === 'suggested' ? tx('club_memberships.workspace.suggested', 'Vorschlag') : tx('auto.Offen', 'Offen') }}
                                    </span>
                                    <div class="mt-1 text-xs text-secondary">{{ transaction.match_reason }}</div>
                                </td>
                                <td class="py-3 pr-4">
                                    <button
                                        v-if="transaction.status === 'suggested' && transaction.invoice"
                                        type="button"
                                        class="rounded border border-border px-2 py-1 text-xs text-primary disabled:cursor-wait disabled:opacity-60"
                                        :disabled="processingBankTransactionIds.has(transaction.id)"
                                        @click="confirmBankTransaction(transaction)"
                                    >
                                        {{ processingBankTransactionIds.has(transaction.id) ? tx('auto.Wird gespeichert …', 'Wird gespeichert …') : tx('club_memberships.workspace.confirm', 'Bestätigen') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-if="!filteredBankTransactions.length" class="py-6 text-sm text-secondary">{{ tx('club_memberships.workspace.no_bank_transactions', 'Keine passenden Bankumsätze.') }}</p>
                </div>
            </section>

            <section v-if="activeTab === 'exports'" class="surface-card p-5">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
                    <div class="max-w-2xl">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('club_memberships.workspace.datev_title', 'DATEV / SKR42') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tx('club_memberships.workspace.datev_intro', 'Exportiere bezahlte Mitgliedsbeiträge als CSV-Buchungsstapel. Konten bitte mit Steuerberatung abstimmen.') }}
                        </p>
                    </div>

                    <a
                        :href="datevPeriodInvalid ? undefined : datevExportUrl"
                        :aria-disabled="datevPeriodInvalid || capabilities.datev_export === false"
                        class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary"
                        :class="{ 'pointer-events-none opacity-50': capabilities.datev_export === false || datevPeriodInvalid }"
                        :title="capabilities.datev_export === false ? tx('club_memberships.workspace.datev_unavailable', 'DATEV-Export ist ab Pro verfügbar') : ''"
                    >
                        {{ tx('club_memberships.workspace.datev_export', 'DATEV-CSV exportieren') }}
                    </a>
                </div>

                <div class="mt-4 grid gap-4 xl:grid-cols-[1fr_1fr]">
                    <form class="grid gap-3 md:grid-cols-2" @submit.prevent="saveDatevSettings">
                        <div>
                            <label for="club-export-datev-consultant-number" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.advisor_number', 'Beraternummer') }}</label>
                            <input id="club-export-datev-consultant-number" v-model="datevSettingsFor(selectedClub).datev_consultant_number" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tx('club_memberships.workspace.optional', 'Optional')">
                        </div>
                        <div>
                            <label for="club-export-datev-client-number" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.client_number', 'Mandantennummer') }}</label>
                            <input id="club-export-datev-client-number" v-model="datevSettingsFor(selectedClub).datev_client_number" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tx('club_memberships.workspace.optional', 'Optional')">
                        </div>
                        <div>
                            <label for="club-export-datev-revenue-account" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.revenue_account', 'Erlöskonto SKR42') }}</label>
                            <input id="club-export-datev-revenue-account" v-model="datevSettingsFor(selectedClub).datev_revenue_account" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="z. B. 2110">
                        </div>
                        <div>
                            <label for="club-export-datev-bank-account" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.bank_account', 'Bankkonto SKR42') }}</label>
                            <input id="club-export-datev-bank-account" v-model="datevSettingsFor(selectedClub).datev_bank_account" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="z. B. 1200">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm">{{ feeText('exportAccount') }}
                                <input v-model="datevSettingsFor(selectedClub).datev_fee_account" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            </label>
                            <p class="text-xs text-secondary">{{ feeText('exportAccountHelp') }}</p>
                        </div>
                        <div class="md:col-span-2">
                            <button
                                class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="capabilities.datev_export === false || financeSettingsSaving"
                                :title="capabilities.datev_export === false ? tx('club_memberships.workspace.datev_unavailable', 'DATEV-Export ist ab Pro verfügbar') : ''"
                            >
                                DATEV-Einstellungen speichern
                            </button>
                        </div>
                    </form>

                    <div class="grid gap-3 rounded-lg border border-border bg-bg p-4 md:grid-cols-2">
                        <div>
                            <label for="club-export-from" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Von', 'Von') }}</label>
                            <input id="club-export-from" v-model="datevExportFor(selectedClub).from" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </div>
                        <div>
                            <label for="club-export-to" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Bis', 'Bis') }}</label>
                            <input id="club-export-to" v-model="datevExportFor(selectedClub).to" type="date" :min="datevExportFor(selectedClub).from" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </div>
                        <p class="text-xs text-secondary md:col-span-2">
                            {{ tx('club_memberships.workspace.datev_period_hint', 'Exportiert werden bezahlte Zahlungen im Zeitraum. Der CSV-Aufbau ist für die Beta bewusst schlicht und prüfbar gehalten.') }}
                        </p>
                    </div>
                </div>
            </section>
        </template>

        <ClubAccessManager
            :key="[selectedClub?.id, accessMember?.id].join('-')"
            :show="Boolean(accessMember)"
            :club="selectedClub"
            :member="accessMember"
            :members="members"
            @close="accessMember = null"
        />

        <Modal :show="Boolean(receiptInvoice || receiptPayment)" max-width="2xl" @close="closeReceipt">
            <div class="p-2">
                <div class="rounded-lg border border-border bg-bg p-5 sm:p-7">
                    <div class="text-center">
                        <i class="las la-receipt text-4xl text-readable-accent" aria-hidden="true"></i>
                        <h2 class="mt-2 text-2xl font-bold text-primary">
                            {{ receiptInvoice
                                ? tx('club_memberships.workspace.invoice_payment_details', 'Rechnung & Zahlungen')
                                : tx('club_memberships.workspace.payment_receipt', 'Zahlungsbeleg') }}
                        </h2>
                        <p class="mt-1 text-sm text-secondary">{{ selectedClub?.name }}</p>
                    </div>

                    <dl v-if="receiptInvoice" class="mt-7 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div class="flex justify-between gap-4 border-b border-border pb-2">
                            <dt class="text-secondary">{{ tx('club_memberships.workspace.invoice_number', 'Rechnungsnummer') }}</dt>
                            <dd class="font-semibold text-primary">{{ receiptInvoice.number }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-border pb-2">
                            <dt class="text-secondary">{{ tx('auto.Mitglied', 'Mitglied') }}</dt>
                            <dd class="text-right font-semibold text-primary">{{ receiptInvoice.member?.name || receiptInvoice.user?.name || '-' }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-border pb-2">
                            <dt class="text-secondary">{{ tx('club_memberships.workspace.invoice_date', 'Rechnungsdatum') }}</dt>
                            <dd class="font-semibold text-primary">{{ formatDate(receiptInvoice.issued_at || receiptInvoice.created_at) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-border pb-2">
                            <dt class="text-secondary">{{ tx('auto.Fällig', 'Fällig') }}</dt>
                            <dd class="font-semibold text-primary">{{ formatDate(receiptInvoice.due_date) }}</dd>
                        </div>
                        <div v-if="receiptInvoice.billing_period_start || receiptInvoice.billing_period_end" class="flex justify-between gap-4 border-b border-border pb-2 sm:col-span-2">
                            <dt class="text-secondary">{{ tx('club_memberships.workspace.billing_period', 'Abrechnungszeitraum') }}</dt>
                            <dd class="font-semibold text-primary">{{ formatDate(receiptInvoice.billing_period_start) }} – {{ formatDate(receiptInvoice.billing_period_end) }}</dd>
                        </div>
                    </dl>

                    <dl v-else-if="receiptPayment" class="mt-7 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        <div class="flex justify-between gap-4 border-b border-border pb-2">
                            <dt class="text-secondary">{{ tx('auto.Beleg', 'Beleg') }}</dt>
                            <dd class="font-semibold text-primary">{{ receiptPayment.receipt_number || `#${receiptPayment.id}` }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-border pb-2">
                            <dt class="text-secondary">{{ tx('auto.Mitglied', 'Mitglied') }}</dt>
                            <dd class="text-right font-semibold text-primary">{{ paymentPersonLabel(receiptPayment) }}</dd>
                        </div>
                    </dl>

                    <div class="mt-6 space-y-2 border-y border-border py-4 text-sm">
                        <div v-if="receiptInvoice" class="flex items-center justify-between gap-4">
                            <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.invoice_amount', 'Rechnungsbetrag') }}</span>
                            <span class="font-bold text-primary">{{ formatMoney(receiptInvoice.amount) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.amount_received', 'Eingegangen') }}</span>
                            <span class="font-bold text-readable-emerald">{{ formatMoney(receiptReceivedAmount) }}</span>
                        </div>
                        <div v-if="receiptInvoice" class="flex items-center justify-between gap-4">
                            <span class="font-semibold text-primary">{{ tx('club_memberships.workspace.outstanding_balance', 'Restbetrag') }}</span>
                            <span class="font-bold" :class="Number(receiptInvoice.outstanding_amount) > 0 ? 'text-readable-amber' : 'text-readable-emerald'">
                                {{ formatMoney(receiptInvoice.outstanding_amount) }}
                            </span>
                        </div>
                        <div v-if="Number(receiptInvoice?.waived_amount) > 0" class="flex items-center justify-between gap-4">
                            <span class="font-semibold text-primary">{{ invoiceStatusLabel('waived') }}</span>
                            <span class="font-bold text-primary">{{ formatMoney(receiptInvoice.waived_amount) }}</span>
                        </div>
                    </div>
                </div>

                <h3 class="mt-6 text-lg font-bold text-primary">{{ tx('club_memberships.workspace.payment_history', 'Zahlungsverlauf') }}</h3>
                <div v-if="receiptPayments.length" class="mt-3 space-y-3">
                    <div
                        v-for="(payment, index) in receiptPayments"
                        :key="payment.id"
                        class="rounded-lg border p-4"
                        :class="Number(payment.id) === Number(receiptPayment?.id) ? 'border-air-blue bg-air-blue/5' : 'border-border bg-inputBg/40'"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p class="font-semibold text-primary">
                                    {{ tx('club_memberships.workspace.partial_payment_number', 'Zahlung {number}', { number: receiptPayments.length - index }) }}
                                </p>
                                <p class="mt-1 text-xs text-secondary">
                                    {{ payment.receipt_number || `#${payment.id}` }} · {{ formatDate(payment.paid_at || payment.created_at) }}
                                </p>
                            </div>
                            <span class="font-bold" :class="paymentStateClass(payment)">{{ formatMoney(payment.amount) }}</span>
                        </div>
                        <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <div :class="paymentStateClass(payment)">{{ paymentStateLabel(payment) }}</div>
                            <div v-if="payment.purpose === 'credit_allocation'" class="text-secondary">{{ ledgerText('creditApplied') }}</div>
                            <div><dt class="inline text-secondary">{{ tx('club_memberships.workspace.payment_method', 'Zahlungsart') }}: </dt><dd class="inline font-semibold text-primary">{{ paymentMethodLabel(payment.method) }}</dd></div>
                            <div v-if="payment.reference"><dt class="inline text-secondary">{{ tx('club_memberships.workspace.reference', 'Referenz') }}: </dt><dd class="inline font-semibold text-primary">{{ payment.reference }}</dd></div>
                            <div v-if="payment.notes" class="sm:col-span-2"><dt class="inline text-secondary">{{ tx('club_memberships.workspace.notes', 'Notiz') }}: </dt><dd class="inline text-primary">{{ payment.notes }}</dd></div>
                        </dl>
                    </div>
                </div>
                <p v-else class="mt-3 rounded-lg border border-dashed border-border p-4 text-sm text-secondary">
                    {{ tx('club_memberships.workspace.no_payments_for_invoice', 'Für diese Rechnung wurde noch keine Zahlung erfasst.') }}
                </p>

                <div class="mt-6 flex justify-end">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="closeReceipt">
                        {{ tx('auto.Schließen', 'Schließen') }}
                    </button>
                </div>
            </div>
        </Modal>

        <Modal :show="showAddMemberModal" max-width="2xl" @close="showAddMemberModal = false">
            <div class="p-2">
                <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.email_add_title', 'Mitglieder per E-Mail hinzufügen') }}</h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ tx('club_memberships.workspace.email_add_intro', 'Erfasse mehrere Mitglieder auf einmal. Wenn eine Einladung aktiv ist, werden vorhandene Konten verknüpft, sonst geht eine Einladung per E-Mail raus.') }}
                </p>
                <p
                    v-if="capabilities.member_invitation_daily_limit"
                    class="mt-2 rounded-lg border border-border bg-bg px-3 py-2 text-xs font-semibold text-secondary"
                >
                    {{ tx('club_memberships.workspace.free_limit', 'Free-Limit: {remaining} von {limit} Einladungen heute übrig.', { remaining: capabilities.member_invitation_remaining_today, limit: capabilities.member_invitation_daily_limit }) }}
                </p>

                <form class="mt-5 space-y-4" @submit.prevent="addEmailMember">
                    <label class="flex items-center gap-2 rounded-lg border border-border bg-bg px-3 py-2 text-sm text-primary">
                        <input v-model="emailMemberForm.send_invitation" type="checkbox" class="rounded border-border bg-inputBg">
                        {{ tx('club_memberships.workspace.send_invitation', 'Einladung zu Airmius verschicken') }}
                    </label>

                    <div v-if="emailMemberForm.send_invitation">
                        <label for="email-member-invitation-expires" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.invitation_expires', 'Einladung gültig bis') }}</label>
                        <input
                            id="email-member-invitation-expires"
                            v-model="emailMemberForm.invitation_expires_at"
                            type="date"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >
                    </div>

                    <div class="max-h-[60vh] space-y-3 overflow-y-auto pr-1">
                        <article
                            v-for="(member, index) in emailMemberForm.members"
                            :key="index"
                            class="rounded-lg border border-border bg-bg p-4"
                        >
                            <div class="mb-3 flex items-center justify-between gap-3">
                                <h3 class="text-sm font-semibold text-primary">{{ tx('club_memberships.workspace.member_numbered', 'Mitglied {number}', { number: index + 1 }) }}</h3>
                                <button
                                    type="button"
                                    class="rounded-lg border border-border px-3 py-1 text-xs font-semibold text-primary hover:bg-inputBg"
                                    @click="removeEmailMemberRow(index)"
                                >
                                    {{ tx('club_memberships.workspace.remove_row', 'Entfernen') }}
                                </button>
                            </div>

                            <div class="space-y-4">
                                <div class="space-y-3">
                                    <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">
                                        {{ tx('auto.1. Basisdaten', '1. Basisdaten') }}
                                    </p>
                                    <div class="grid gap-3 md:grid-cols-2">
                                        <div>
                                            <label :for="`email-member-${index}-name`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.name', 'Name') }}</label>
                                            <input
                                                :id="`email-member-${index}-name`"
                                                v-model="member.name"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                :placeholder="tx('club_memberships.workspace.optional', 'Optional')"
                                            >
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-email`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.email', 'E-Mail') }} *</label>
                                            <input
                                                :id="`email-member-${index}-email`"
                                                v-model="member.email"
                                                type="email"
                                                required
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                placeholder="mitglied@example.org"
                                            >
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-role`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.club_role', 'Vereinsrolle') }}</label>
                                            <select :id="`email-member-${index}-role`" v-model="member.role" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                                <option v-for="role in clubRoles" :key="role.value" :value="role.value">{{ role.label }}</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-membership-status`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Mitgliedschaft', 'Mitgliedschaft') }}</label>
                                            <select :id="`email-member-${index}-membership-status`" v-model="member.membership_status" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                                <option v-for="status in membershipStatuses" :key="status" :value="status">{{ statusLabel(status) }}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div class="space-y-3 border-t border-border pt-4">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">
                                            {{ tx('auto.2. Tarif & Beitrag', '2. Tarif & Beitrag') }}
                                        </p>
                                        <span class="rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-semibold text-primary">
                                            {{ emailMemberSummary(member) }}
                                        </span>
                                    </div>
                                    <div class="grid gap-3 md:grid-cols-2">
                                        <div>
                                            <label :for="`email-member-${index}-membership-type`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.membership_type', 'Mitgliedschaftstyp') }}</label>
                                            <select
                                                :id="`email-member-${index}-membership-type`"
                                                v-model="member.club_membership_type_id"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                @change="onEmailMemberTypeChange(member)"
                                            >
                                                <option value="">{{ tx('auto.Kein Typ', 'Kein Typ') }}</option>
                                                <option v-for="type in membershipTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
                                            </select>
                                        </div>

                                        <div v-if="matchingContributionRulesFor(member.club_membership_type_id).length">
                                            <label :for="`email-member-${index}-contribution-rule`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Beitragsregel', 'Beitragsregel') }}</label>
                                            <select
                                                :id="`email-member-${index}-contribution-rule`"
                                                v-model="member.contribution_rule_id"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                @change="onEmailMemberRuleChange(member)"
                                            >
                                                <option value="">{{ tx('auto.Manueller Beitrag', 'Manueller Beitrag') }}</option>
                                                <option
                                                    v-for="rule in matchingContributionRulesFor(member.club_membership_type_id)"
                                                    :key="rule.id"
                                                    :value="rule.id"
                                                >
                                                    {{ contributionRuleOptionLabel(rule) }}
                                                </option>
                                            </select>
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-contribution`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.contribution', 'Beitrag') }}</label>
                                            <input
                                                :id="`email-member-${index}-contribution`"
                                                v-model="member.contribution_amount"
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                placeholder="0,00"
                                            >
                                            <p v-if="member.contribution_rule_id" class="mt-1 text-[11px] text-secondary">
                                                {{ tx('auto.Aus Beitragsregel übernommen (jederzeit anpassbar).', 'Aus Beitragsregel übernommen (jederzeit anpassbar).') }}
                                            </p>
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-interval`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.interval_label', 'Intervall') }}</label>
                                            <select
                                                :id="`email-member-${index}-interval`"
                                                v-model="member.contribution_interval"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                @change="onEmailMemberIntervalChange(member)"
                                            >
                                                <option v-for="interval in contributionIntervals" :key="interval" :value="interval">{{ intervalLabel(interval) }}</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-payment-method`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.payment_method_label', 'Zahlungsart') }}</label>
                                            <select
                                                :id="`email-member-${index}-payment-method`"
                                                v-model="member.payment_method"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                @change="member.sepa_mandate_active = member.payment_method === 'sepa_debit'"
                                            >
                                                <option v-for="method in selectedClub.membership_payment_method_options" :key="method.value" :value="method.value">{{ method.label }}</option>
                                            </select>
                                        </div>

                                        <template v-if="member.payment_method === 'sepa_debit'">
                                            <div>
                                                <label :for="`email-member-${index}-sepa-iban`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.sepa_iban', 'SEPA IBAN') }}</label>
                                                <input
                                                    :id="`email-member-${index}-sepa-iban`"
                                                    v-model="member.sepa_iban"
                                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                    :placeholder="tx('club_memberships.workspace.optional', 'Optional')"
                                                >
                                            </div>

                                            <div>
                                                <label :for="`email-member-${index}-sepa-bic`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.sepa_bic', 'SEPA BIC') }}</label>
                                                <input
                                                    :id="`email-member-${index}-sepa-bic`"
                                                    v-model="member.sepa_bic"
                                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                    :placeholder="tx('club_memberships.workspace.optional', 'Optional')"
                                                >
                                            </div>

                                            <div>
                                                <label :for="`email-member-${index}-mandate-reference`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.mandate_reference', 'Mandatsreferenz') }}</label>
                                                <input
                                                    :id="`email-member-${index}-mandate-reference`"
                                                    v-model="member.sepa_mandate_reference"
                                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                    :placeholder="tx('club_memberships.workspace.optional', 'Optional')"
                                                >
                                            </div>

                                            <div>
                                                <label :for="`email-member-${index}-mandate-date`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.mandate_date', 'Mandatsdatum') }}</label>
                                                <input
                                                    :id="`email-member-${index}-mandate-date`"
                                                    v-model="member.sepa_mandate_signed_on"
                                                    type="date"
                                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                >
                                            </div>

                                            <label class="flex items-center gap-2 self-end rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                                <input
                                                    v-model="member.sepa_mandate_active"
                                                    type="checkbox"
                                                    class="rounded border-border bg-bg"
                                                    @change="member.payment_method = member.sepa_mandate_active ? 'sepa_debit' : 'bank_transfer'"
                                                >
                                                {{ tx('club_memberships.workspace.sepa_active', 'SEPA aktiv') }}
                                            </label>
                                        </template>
                                    </div>
                                </div>

                                <details class="rounded-lg border border-border bg-card p-3">
                                    <summary class="flex cursor-pointer list-none items-center justify-between text-xs font-bold uppercase tracking-wide text-primary">
                                        <span>+ {{ tx('auto.Adresse, Telefon & Haushalt (optional)', 'Adresse, Telefon & Haushalt (optional)') }}</span>
                                        <i class="las la-angle-down text-secondary" aria-hidden="true"></i>
                                    </summary>
                                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                                        <div>
                                            <label :for="`email-member-${index}-phone`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Telefon', 'Telefon') }}</label>
                                            <input :id="`email-member-${index}-phone`" v-model.trim="member.phone" maxlength="40" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-family-group`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.household', 'Familie / Haushalt') }}</label>
                                            <input :id="`email-member-${index}-family-group`" v-model.trim="member.family_group_key" maxlength="80" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                        </div>

                                        <div class="md:col-span-2 grid gap-3 sm:grid-cols-[1fr_8rem]">
                                            <label :for="`email-member-${index}-street`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Straße', 'Straße') }}
                                                <input :id="`email-member-${index}-street`" v-model.trim="member.street" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                            </label>
                                            <label :for="`email-member-${index}-house-number`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Hausnummer', 'Hausnummer') }}
                                                <input :id="`email-member-${index}-house-number`" v-model.trim="member.house_number" maxlength="40" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                            </label>
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-postal-code`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.PLZ', 'PLZ') }}</label>
                                            <input :id="`email-member-${index}-postal-code`" v-model.trim="member.postal_code" maxlength="30" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-city`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Ort', 'Ort') }}</label>
                                            <input :id="`email-member-${index}-city`" v-model.trim="member.city" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-country`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Land', 'Land') }}</label>
                                            <input :id="`email-member-${index}-country`" v-model.trim="member.country" maxlength="2" placeholder="DE" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm uppercase text-primary">
                                        </div>
                                    </div>
                                </details>

                                <details class="rounded-lg border border-border bg-card p-3">
                                    <summary class="flex cursor-pointer list-none items-center justify-between text-xs font-bold uppercase tracking-wide text-primary">
                                        <span>+ {{ tx('auto.Mitgliedsnummer, Lizenz, Beitragszahler & Laufzeit (optional)', 'Mitgliedsnummer, Lizenz, Beitragszahler & Laufzeit (optional)') }}</span>
                                        <i class="las la-angle-down text-secondary" aria-hidden="true"></i>
                                    </summary>
                                    <div class="mt-3 grid gap-3 md:grid-cols-2">
                                        <div>
                                            <label :for="`email-member-${index}-member-number`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.member_number', 'Mitgliedsnummer') }}</label>
                                            <input
                                                :id="`email-member-${index}-member-number`"
                                                v-model="member.member_number"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                :placeholder="tx('club_memberships.workspace.optional', 'Optional')"
                                            >
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-payer`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.contribution_payer', 'Beitragszahler') }}</label>
                                            <select :id="`email-member-${index}-payer`" v-model="member.contribution_payer_user_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                                <option value="">{{ tx('club_memberships.workspace.pays_self', 'Mitglied zahlt selbst') }}</option>
                                                <option v-for="payer in selectedClub.members" :key="payer.id" :value="payer.id">{{ payer.name }} · {{ payer.email }}</option>
                                            </select>
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-license-number`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.license_number', 'Lizenznummer') }}</label>
                                            <input
                                                :id="`email-member-${index}-license-number`"
                                                v-model="member.athlete_license_number"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                                :placeholder="tx('club_memberships.workspace.optional', 'Optional')"
                                            >
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-license-valid-until`" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Lizenz gültig bis', 'Lizenz gültig bis') }}</label>
                                            <input
                                                :id="`email-member-${index}-license-valid-until`"
                                                v-model="member.athlete_license_valid_until"
                                                type="date"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                            >
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-next-invoice`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.next_invoice', 'Nächste automatische Rechnung') }}</label>
                                            <input
                                                :id="`email-member-${index}-next-invoice`"
                                                v-model="member.contribution_next_invoice_on"
                                                type="date"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                            >
                                        </div>

                                        <div>
                                            <label :for="`email-member-${index}-membership-end`" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.membership_end', 'Ende der Mitgliedschaft') }}</label>
                                            <input
                                                :id="`email-member-${index}-membership-end`"
                                                v-model="member.membership_ends_on"
                                                type="date"
                                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                            >
                                        </div>
                                    </div>
                                </details>

                                <div v-if="memberMetadataCanEdit && (memberMetadataFields.length || memberMetadataCategories.length)" class="mt-4 space-y-3 rounded-lg border border-border bg-card p-3">
                                    <p class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.custom_metadata_title', 'Eigene Daten') }}</p>
                                    <div v-if="memberMetadataFields.length" class="grid gap-3 md:grid-cols-2">
                                        <label v-for="field in memberMetadataFields" :key="field.id" class="rounded-lg border p-3 text-xs font-semibold" :class="field.is_sensitive ? 'border-warning/40 bg-warning/5 text-primary' : 'border-border text-secondary'">
                                            <span>{{ field.label }}<span v-if="field.is_required" class="text-readable-red"> *</span></span>
                                            <span v-if="field.is_sensitive" class="mt-1 block text-[11px] font-normal text-readable-amber">{{ tx('club_memberships.workspace.custom_metadata_sensitive', 'Sensibel – nur für berechtigte Vereinsverwaltung sichtbar') }}</span>
                                            <textarea v-if="field.field_type === 'textarea'" v-model="member.metadata_values[field.id]" :required="field.is_required" rows="3" maxlength="10000" class="mt-2 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary"></textarea>
                                            <select v-else-if="field.field_type === 'select'" v-model="member.metadata_values[field.id]" :required="field.is_required" class="mt-2 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary"><option :value="null">{{ tx('auto.Nicht festgelegt', 'Nicht festgelegt') }}</option><option v-for="option in field.options" :key="option" :value="option">{{ option }}</option></select>
                                            <select v-else-if="field.field_type === 'boolean'" v-model="member.metadata_values[field.id]" :required="field.is_required" class="mt-2 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary"><option :value="null">{{ tx('auto.Nicht festgelegt', 'Nicht festgelegt') }}</option><option :value="true">{{ tx('auto.Ja', 'Ja') }}</option><option :value="false">{{ tx('auto.Nein', 'Nein') }}</option></select>
                                            <input v-else v-model="member.metadata_values[field.id]" :required="field.is_required" :type="field.field_type === 'number' ? 'number' : field.field_type === 'date' ? 'date' : 'text'" :step="field.field_type === 'number' ? '0.0001' : undefined" :maxlength="field.field_type === 'text' ? 1000 : undefined" class="mt-2 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary">
                                        </label>
                                    </div>
                                    <fieldset v-if="memberMetadataCategories.length" class="rounded-lg border border-border p-3">
                                        <legend class="px-1 text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.custom_metadata_categories', 'Kategorien') }}</legend>
                                        <div class="flex flex-wrap gap-2">
                                            <label v-for="category in memberMetadataCategories" :key="category.id" class="flex items-center gap-2 rounded-full border border-border px-3 py-1.5 text-sm text-primary">
                                                <input v-model="member.metadata_category_ids" type="checkbox" :value="category.id" class="rounded border-border">
                                                <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: category.color || '#64748B' }"></span>
                                                {{ category.name }}
                                            </label>
                                        </div>
                                    </fieldset>
                                </div>
                            </div>
                    </article>
                    </div>

                    <button
                        type="button"
                        class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
                        @click="addEmailMemberRow"
                    >
                        {{ tx('club_memberships.workspace.add_another_member', 'Weiteres Mitglied') }}
                    </button>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="showAddMemberModal = false">
                            {{ tx('auto.Abbrechen', 'Abbrechen') }}
                        </button>
                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">
                            {{ tx('club_memberships.workspace.save_members', 'Mitglieder speichern') }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal :show="showImportModal" max-width="2xl" @close="closeImportModal">
            <div class="p-2">
                <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.import_title', 'Mitglieder importieren') }}</h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ tx('club_memberships.workspace.import_intro', 'Importiere Excel- oder CSV-Listen mit Name, E-Mail, Mitgliedsnummer, Lizenznummer, Beitrag, Eintritts- und Enddatum.') }}
                </p>

                <div class="mt-4 rounded-lg border border-border bg-bg p-4 text-sm text-secondary">
                    <p class="font-semibold text-primary">{{ tx('club_memberships.workspace.recommended', 'Empfohlen') }}</p>
                    <p class="mt-1">
                        {{ tx('club_memberships.workspace.template_intro', 'Lade zuerst die Airmius Excel-Vorlage herunter. Die erste Beispielzeile kannst du ersetzen oder entfernen.') }}
                    </p>
                    <a
                        :href="route('auth.club-memberships.import-template')"
                        class="mt-3 inline-flex rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
                    >
                        {{ tx('club_memberships.workspace.download_template', 'Vorlage herunterladen') }}
                    </a>
                </div>

                <form class="mt-5 space-y-4" @submit.prevent="importPreview && !importMappingChanged ? importEmailMembers() : previewEmailMembers()">
                    <div>
                        <label for="club-member-import-file" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.file', 'Datei') }}</label>
                        <input
                            id="club-member-import-file"
                            :disabled="importSubmitting"
                            type="file"
                            accept=".xlsx,.csv,.txt"
                            required
                            class="mt-1 block w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            @change="selectImportFile"
                        >
                        <p v-if="importForm.errors.file" class="mt-2 text-sm text-readable-red">{{ importForm.errors.file }}</p>
                        <p v-if="importPreviewError" class="mt-2 text-sm font-semibold text-readable-red" role="alert">{{ importPreviewError }}</p>
                    </div>

                    <section
                        v-if="importPreview"
                        class="rounded-lg border border-border bg-bg p-4"
                        aria-live="polite"
                        aria-labelledby="club-member-import-preview-title"
                    >
                        <h3 id="club-member-import-preview-title" class="font-semibold text-primary">
                            {{ tx('club_memberships.workspace.preview_title', 'Import-Vorschau') }}
                        </h3>
                        <p v-if="!importMappingChanged" class="mt-1 text-sm text-secondary">
                            {{ tx('club_memberships.workspace.preview_summary', '{valid} von {total} Zeilen können importiert werden. {errors} Fehler wurden gefunden.', { valid: importPreview.valid_rows, total: importPreview.total_rows, errors: importPreview.error_count }) }}
                        </p>

                        <details v-if="importPreview.columns?.length" :open="importPreview.needs_mapping" class="mt-3">
                            <summary class="cursor-pointer text-sm font-semibold text-primary">
                                {{ tx('club_memberships.workspace.mapping', 'Spalten zuordnen') }}
                            </summary>
                            <div class="mt-2 grid max-h-64 gap-3 overflow-auto p-1 sm:grid-cols-2">
                                <label v-for="field in importPreview.mapping_fields" :key="field" class="min-w-0 text-xs text-secondary">
                                    {{ t('club_memberships.workspace.import_fields.' + field) }}
                                    <select
                                        v-model="importMapping[field]"
                                        :disabled="importPreviewLoading || importSubmitting"
                                        :aria-label="t('club_memberships.workspace.import_fields.' + field)"
                                        class="mt-1 block w-full min-w-0 rounded-lg border border-border bg-inputBg text-sm text-primary"
                                        @change="importMappingChanged = true"
                                    >
                                        <option :value="null" :disabled="field === 'email'">{{ tx('club_memberships.workspace.mapping_unassigned', 'Nicht zugeordnet') }}</option>
                                        <option v-for="(column, index) in importPreview.columns" :key="index" :value="index">
                                            {{ index + 1 }} · {{ column }}
                                        </option>
                                    </select>
                                </label>
                            </div>
                        </details>
                        <div v-if="!importMappingChanged && importPreview.rows?.length" class="mt-3 max-h-44 overflow-auto rounded-lg border border-border">
                            <table class="min-w-full text-left text-xs">
                                <thead class="sticky top-0 bg-inputBg text-secondary">
                                    <tr>
                                        <th scope="col" class="px-3 py-2">{{ tx('auto.Zeile', 'Zeile') }}</th>
                                        <th scope="col" class="px-3 py-2">{{ tx('auto.Name', 'Name') }}</th>
                                        <th scope="col" class="px-3 py-2">{{ tx('auto.E-Mail', 'E-Mail') }}</th>
                                        <th scope="col" class="px-3 py-2">{{ tx('auto.Aktion', 'Aktion') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-border text-primary">
                                    <tr v-for="row in importPreview.rows.slice(0, importRowLimit)" :key="`${row.row}-${row.email}`">
                                        <td class="px-3 py-2">{{ row.row }}</td>
                                        <td class="px-3 py-2">{{ row.name || '—' }}</td>
                                        <td class="px-3 py-2">{{ row.email }}</td>
                                        <td class="px-3 py-2">
                                            {{ row.action === 'update_external_member'
                                                ? tx('club_memberships.workspace.preview_update', 'Mitglied aktualisieren')
                                                : tx('club_memberships.workspace.preview_create', 'Mitglied anlegen') }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <button v-if="!importMappingChanged && importPreview.rows?.length > importRowLimit" type="button" class="mt-2 text-sm font-semibold text-primary" @click="importRowLimit += 50">
                            {{ tx('club_memberships.workspace.preview_more', 'Mehr anzeigen') }}
                        </button>
                        <ul v-if="!importMappingChanged && importPreview.errors?.length" class="mt-3 max-h-40 space-y-1 overflow-auto text-xs text-readable-red">
                            <li v-for="error in importPreview.errors.slice(0, importErrorLimit)" :key="`${error.row}-${error.email}-${error.reason}`">
                                {{ tx('club_memberships.workspace.preview_error_row', 'Zeile {row}: {reason}', { row: error.row, reason: error.reason }) }}
                            </li>
                        </ul>
                        <button v-if="!importMappingChanged && importPreview.errors?.length > importErrorLimit" type="button" class="mt-2 text-sm font-semibold text-primary" @click="importErrorLimit += 50">
                            {{ tx('club_memberships.workspace.preview_more', 'Mehr anzeigen') }}
                        </button>
                        <p v-if="!importMappingChanged && !importPreview.can_import" class="mt-3 text-sm font-semibold text-readable-red" role="alert">
                            {{ tx('club_memberships.workspace.preview_empty', 'Es wurden keine importierbaren Mitglieder gefunden.') }}
                        </p>
                    </section>

                    <label class="flex items-start gap-2 rounded-lg border border-border bg-bg px-3 py-2 text-sm text-primary">
                        <input v-model="importForm.send_invitation" type="checkbox" class="mt-1 rounded border-border bg-inputBg">
                        <span>
                            {{ tx('club_memberships.workspace.invitation_link_direct', 'Einladungen per E-Mail senden') }}
                            <span class="block text-xs text-secondary">
                                {{ tx('club_memberships.workspace.invitation_link_hint', 'Die Verknüpfung erfolgt erst nach Annahme der Einladung.') }}
                            </span>
                        </span>
                    </label>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="closeImportModal">
                            {{ tx('auto.Abbrechen', 'Abbrechen') }}
                        </button>
                        <button
                            class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="importSubmitting || importPreviewLoading || (importPreview && !importMappingChanged && !importPreview.can_import)"
                        >
                            {{ importPreviewLoading
                                ? tx('club_memberships.workspace.preview_loading', 'Datei wird geprüft …')
                                : importPreview && !importMappingChanged
                                    ? tx('club_memberships.workspace.start_import', 'Import jetzt starten')
                                    : tx('club_memberships.workspace.preview_action', 'Vorschau prüfen') }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal :show="Boolean(paymentInvoice)" max-width="lg" @close="paymentInvoice = null">
            <div class="p-2">
                <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.record_payment', 'Zahlung erfassen') }}</h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ paymentInvoice?.user?.name || paymentInvoice?.member?.name || '-' }} · {{ formatMoney(paymentInvoice?.amount) }}
                </p>
                <form class="mt-5 space-y-4" @submit.prevent="recordInvoicePayment">
                    <dl class="grid gap-3 rounded-lg border border-border bg-bg p-3 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.invoice_number', 'Rechnungsnummer') }}</dt>
                            <dd class="mt-1 text-sm font-semibold text-primary">{{ paymentInvoice?.number || '-' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.contribution_period', 'Beitragszeitraum') }}</dt>
                            <dd class="mt-1 text-sm font-semibold text-primary">
                                <template v-if="paymentInvoice?.billing_period_start || paymentInvoice?.billing_period_end">
                                    {{ paymentInvoice?.billing_period_start ? formatDate(paymentInvoice.billing_period_start) : '-' }}
                                    -
                                    {{ paymentInvoice?.billing_period_end ? formatDate(paymentInvoice.billing_period_end) : '-' }}
                                </template>
                                <template v-else>{{ tx('club_memberships.workspace.period_not_specified', 'Nicht angegeben') }}</template>
                            </dd>
                        </div>
                    </dl>
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-border bg-bg p-3">
                        <input
                            v-model="paymentForm.partial_payment"
                            type="checkbox"
                            class="mt-1 rounded border-border text-readable-accent focus:ring-buttonPrimary"
                            @change="paymentForm.amount = paymentForm.partial_payment ? '' : paymentOutstanding; paymentForm.clearErrors('amount')"
                        >
                        <span>
                            <span class="block text-sm font-bold text-primary">{{ tx('club_memberships.workspace.partial_payment', 'Teilzahlung') }}</span>
                            <span class="block text-xs text-secondary">{{ tx('club_memberships.workspace.partial_payment_hint', 'Nur aktivieren, wenn weniger als der offene Betrag eingegangen ist.') }}</span>
                        </span>
                    </label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="club-invoice-payment-amount" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.amount_eur', 'Betrag EUR') }}</label>
                            <input
                                id="club-invoice-payment-amount"
                                v-model="paymentForm.amount"
                                type="number"
                                min="0.01"
                                :max="paymentForm.partial_payment ? Math.max(0, paymentOutstanding - 0.01) : paymentOutstanding"
                                step="0.01"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary disabled:cursor-not-allowed disabled:opacity-60"
                                :disabled="!paymentForm.partial_payment"
                                required
                                @input="paymentForm.clearErrors('amount')"
                            >
                            <p v-if="paymentForm.errors.amount" class="mt-1 text-xs text-readable-red">{{ paymentForm.errors.amount }}</p>
                        </div>
                        <div>
                            <label for="club-invoice-payment-method" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.payment_method', 'Zahlungsart') }}</label>
                            <select id="club-invoice-payment-method" v-model="paymentForm.method" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" @change="paymentForm.club_money_account_id = null">
                                <option value="bank_transfer">{{ tx('club_memberships.payment_method.bank_transfer', 'Überweisung') }}</option>
                                <option value="cash">{{ tx('club_memberships.payment_method.cash', 'Bar') }}</option>
                                <option value="sepa_debit">{{ tx('club_memberships.payment_method.sepa_debit', 'SEPA-Lastschrift') }}</option>
                                <option value="manual">{{ tx('club_memberships.payment_method.manual', 'Manuell') }}</option>
                            </select>
                        </div>
                        <div v-if="paymentForm.method !== 'manual'" class="text-sm text-secondary">
                            <label for="club-invoice-payment-account">{{ ledgerText('account') }}</label>
                            <p v-if="paymentAccountsState === 'error'" class="mt-1 text-readable-red" role="alert">
                                {{ ledgerText('accountsFailed') }}
                                <button type="button" class="font-semibold underline" @click="paymentAccountsRetry++">{{ ledgerText('retry') }}</button>
                            </p>
                            <select v-else id="club-invoice-payment-account" v-model="paymentForm.club_money_account_id"
                                :disabled="awaitingPaymentAccounts || paymentForm.processing"
                                class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                                <option :value="null">{{ ledgerText(awaitingPaymentAccounts ? 'loadingAccounts' : 'unassigned') }}</option>
                                <option v-for="account in paymentAccounts.filter(a => a.type === (paymentForm.method === 'cash' ? 'cash' : 'bank'))" :key="account.id" :value="account.id">{{ account.name }}</option>
                            </select>
                            <span v-if="paymentForm.errors.club_money_account_id" class="text-readable-red">{{ paymentForm.errors.club_money_account_id }}</span>
                        </div>
                        <dl class="grid gap-3 rounded-lg border border-border bg-bg p-3 sm:col-span-2 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.current_outstanding', 'Aktuell offen') }}</dt>
                                <dd class="mt-1 text-sm font-bold text-primary">{{ formatMoney(paymentOutstanding) }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.remaining_after_payment', 'Danach offen') }}</dt>
                                <dd class="mt-1 text-sm font-bold text-readable-accent">{{ formatMoney(paymentRemaining) }}</dd>
                            </div>
                        </dl>
                        <div>
                            <label for="club-invoice-payment-date" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.paid_at', 'Zahlungsdatum') }}</label>
                            <input id="club-invoice-payment-date" v-model="paymentForm.paid_at" type="date" :max="localDateString()" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" @input="paymentForm.clearErrors('paid_at')">
                            <p v-if="paymentForm.errors.paid_at" class="mt-1 text-xs text-readable-red">{{ paymentForm.errors.paid_at }}</p>
                        </div>
                        <div>
                            <label for="club-invoice-payment-reference" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.reference', 'Referenz') }}</label>
                            <input id="club-invoice-payment-reference" v-model="paymentForm.reference" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        </div>
                        <div class="sm:col-span-2">
                            <label for="club-invoice-payment-notes" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Notiz', 'Notiz') }}</label>
                            <textarea id="club-invoice-payment-notes" v-model="paymentForm.notes" rows="3" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"></textarea>
                        </div>
                    </div>
                    <p v-if="Object.keys(paymentForm.errors).length" class="text-sm font-semibold text-readable-red" role="alert">{{ Object.values(paymentForm.errors)[0] }}</p>
                    <div class="flex flex-wrap justify-end gap-3">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" :disabled="paymentForm.processing" @click="paymentInvoice = null">{{ tx('auto.Abbrechen', 'Abbrechen') }}</button>
                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-wait disabled:opacity-60" :disabled="paymentForm.processing || awaitingPaymentAccounts">
                            {{ paymentForm.processing ? tx('auto.Wird gespeichert …', 'Wird gespeichert …') : tx('club_memberships.workspace.record_payment', 'Zahlung erfassen') }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal :show="Boolean(cancellationInvoice)" max-width="lg" @close="cancellationInvoice = null">
            <div class="p-2">
                <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.cancel_paid_invoice', 'Bezahlte Rechnung stornieren') }}</h2>
                <p class="mt-2 text-sm text-secondary">
                    {{ tx('club_memberships.workspace.cancel_paid_invoice_hint', 'Für diese Rechnung wurde bereits Geld erfasst. Entscheide, was mit der Zahlung passieren soll.') }}
                </p>
                <div class="mt-5 space-y-3">
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-4" :class="cancellationAction === 'credit' ? 'border-air-blue bg-air-blue/10' : 'border-border'">
                        <input v-model="cancellationAction" type="radio" value="credit" class="mt-1">
                        <span>
                            <span class="block font-semibold text-primary">{{ tx('club_memberships.workspace.keep_as_credit', 'Als Mitgliedsguthaben behalten') }}</span>
                            <span class="mt-1 block text-sm text-secondary">{{ tx('club_memberships.workspace.keep_as_credit_hint', 'Das Geld bleibt in Kasse oder Bank und wird als Vorauszahlung ohne Rechnung geführt.') }}</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-4" :class="cancellationAction === 'payment_error' ? 'border-error bg-error/10' : 'border-border'">
                        <input v-model="cancellationAction" type="radio" value="payment_error" class="mt-1">
                        <span>
                            <span class="block font-semibold text-primary">{{ tx('club_memberships.workspace.payment_was_error', 'Zahlung war falsch erfasst') }}</span>
                            <span class="mt-1 block text-sm text-secondary">{{ tx('club_memberships.workspace.payment_was_error_hint', 'Nur wählen, wenn das Geld tatsächlich nie eingegangen ist. Verknüpfte Bankzahlungen können so nicht zurückgenommen werden.') }}</span>
                        </span>
                    </label>
                </div>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="cancellationInvoice = null">{{ tx('auto.Abbrechen', 'Abbrechen') }}</button>
                    <button type="button" class="rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white" @click="confirmInvoiceCancellation">
                        {{ tx('club_memberships.workspace.cancel_invoice_confirm', 'Rechnung stornieren') }}
                    </button>
                </div>
            </div>
        </Modal>

        <Modal :show="Boolean(replacementInvoice)" max-width="lg" @close="replacementInvoice = null">
            <div class="p-2">
                <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.create_replacement', 'Ersatzrechnung erstellen?') }}</h2>
                <p class="mt-3 text-sm leading-6 text-secondary">
                    {{ tx('club_memberships.workspace.create_replacement_warning', 'Es wird eine neue Rechnung mit neuer Rechnungsnummer erstellt. Vorhandenes Mitgliedsguthaben wird übernommen. Das Mitglied erhält anschließend eine Benachrichtigung und eine E-Mail mit der neuen Rechnung.') }}
                </p>
                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="replacementInvoice = null">{{ tx('auto.Abbrechen', 'Abbrechen') }}</button>
                    <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary" @click="createReplacementInvoice">
                        {{ tx('club_memberships.workspace.create_and_notify', 'Erstellen und informieren') }}
                    </button>
                </div>
            </div>
        </Modal>

        <Modal :show="showFinanceEntryModal" max-width="2xl" @close="showFinanceEntryModal = false">
            <div class="p-2">
                <h2 class="text-xl font-bold text-primary">
                    {{ reviewingReceipt ? receiptText('review') : editingFinanceEntryId ? tx('club_memberships.workspace.finance_edit_title', 'Buchung bearbeiten') : tx('club_memberships.workspace.finance_add_title', '{type} buchen', { type: financeTypeLabel(financeEntryForm.type) }) }}
                </h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ tx('club_memberships.workspace.finance_intro', 'Erfasse freie Einnahmen und Ausgaben für Kasse oder Bank. Mitgliedszahlungen werden weiterhin über Rechnungen, Spenden oder Vorauszahlungen gebucht.') }}
                </p>

                <p v-if="reviewingReceipt" class="my-2 text-sm text-primary [overflow-wrap:anywhere]">
                    <strong>{{ reviewingReceipt.file?.display_name }}</strong> · {{ receiptText('hint') }}
                </p>
                <div v-else-if="editingFinanceEntryReceipt?.display_name" class="my-2 flex flex-wrap items-center gap-3 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary [overflow-wrap:anywhere]">
                    <span class="font-semibold">{{ receiptText('file') }} · {{ editingFinanceEntryReceipt.display_name }}</span>
                    <a
                        v-if="editingFinanceEntryReceipt.preview_url"
                        :href="editingFinanceEntryReceipt.preview_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-link hover:underline"
                    >
                        <i class="las la-external-link-alt" aria-hidden="true"></i>
                        {{ receiptText('open') }}
                    </a>
                    <a
                        v-if="editingFinanceEntryReceipt.download_url"
                        :href="editingFinanceEntryReceipt.download_url"
                        class="inline-flex items-center gap-1 text-xs font-semibold text-secondary hover:text-primary hover:underline"
                    >
                        <i class="las la-download" aria-hidden="true"></i>
                        {{ receiptText('download') }}
                    </a>
                </div>
                <form class="mt-5 space-y-4" @submit.prevent="saveFinanceEntry">
                    <p v-if="financeActionError" role="alert" class="text-readable-red">{{ financeActionError }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="club-entry-type" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Typ', 'Typ') }}</label>
                            <select
                                id="club-entry-type" v-model="financeEntryForm.type"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                @change="syncFinanceEntryCategoryForType"
                            >
                                <option value="income">{{ tx('club_memberships.finance.type.income', 'Einnahme') }}</option>
                                <option value="expense">{{ tx('club_memberships.finance.type.expense', 'Ausgabe') }}</option>
                            </select>
                            <p v-if="financeEntryForm.errors.type" class="mt-1 text-xs text-readable-red">{{ financeEntryForm.errors.type }}</p>
                        </div>
                        <div>
                            <label for="club-entry-account" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.account', 'Konto') }}</label>
                            <select id="club-entry-account" v-model="financeEntryForm.account" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" @change="financeEntryForm.club_money_account_id = null">
                                <option value="cash">{{ tx('club_memberships.finance.account.cash', 'Bar') }}</option>
                                <option value="bank">{{ tx('club_memberships.finance.account.bank', 'Bank') }}</option>
                            </select>
                            <p v-if="financeEntryForm.errors.account" class="mt-1 text-xs text-readable-red">{{ financeEntryForm.errors.account }}</p>
                        </div>
                        <label class="text-sm text-secondary">Kasse / Bankkonto
                            <select v-model="financeEntryForm.club_money_account_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">Allgemein</option><option v-for="a in financeOptions.accounts.filter(a => a.is_active !== false && a.type === financeEntryForm.account)" :key="a.id" :value="a.id">{{ a.name }}</option></select>
                        </label>
                        <label class="text-sm text-secondary">Team
                            <select v-model="financeEntryForm.team_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">Verein</option><option v-for="team in financeOptions.teams" :key="team.id" :value="team.id">{{ team.name }}</option></select>
                        </label>
                        <label class="text-sm text-secondary">Budget
                            <select v-model="financeEntryForm.club_budget_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">Keines</option><option v-for="b in financeOptions.budgets" :key="b.id" :value="b.id">{{ b.name }} · {{ b.year_period?.name }}</option></select>
                        </label>
                        <label class="text-sm text-secondary">Abteilung
                            <select v-model="financeEntryForm.club_department_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">Keine</option><option v-for="d in financeOptions.departments" :key="d.id" :value="d.id">{{ d.name }}</option></select>
                        </label>
                        <label class="text-sm text-secondary">Projekt
                            <select v-model="financeEntryForm.club_project_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">Keines</option><option v-for="p in financeOptions.projects" :key="p.id" :value="p.id">{{ p.name }}</option></select>
                        </label>
                        <label class="text-sm text-secondary">Kostenstelle
                            <select v-model="financeEntryForm.club_cost_center_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary"><option :value="null">Keine</option><option v-for="c in financeOptions.cost_centers" :key="c.id" :value="c.id">{{ c.code }} · {{ c.name }}</option></select>
                        </label>
                        <div>
                            <label for="club-entry-title" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Titel', 'Titel') }}</label>
                            <input
                                id="club-entry-title" v-model="financeEntryForm.title"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                :placeholder="tx('club_memberships.workspace.category_placeholder', 'z. B. Hallenmiete')"
                                required
                            >
                            <p v-if="financeEntryForm.errors.title" class="mt-1 text-xs text-readable-red">{{ financeEntryForm.errors.title }}</p>
                        </div>
                        <div>
                            <label for="club-entry-category" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.category', 'Kategorie') }}</label>
                            <SearchableSelect
                                input-id="club-entry-category"
                                :aria-label="tx('club_memberships.workspace.category', 'Kategorie')"
                                v-model="financeEntryForm.category"
                                :options="financeCategoryOptions"
                                :placeholder="tx('club_memberships.workspace.category_placeholder', 'Kategorie suchen oder auswählen')"
                                :empty-text="tx('club_memberships.workspace.category_empty', 'Keine Kategorie gefunden.')"
                                :allow-custom="false"
                                class="mt-1"
                            />
                            <p v-if="financeEntryForm.errors.category" class="mt-1 text-xs text-readable-red">{{ financeEntryForm.errors.category }}</p>
                        </div>
                        <div>
                            <label for="club-entry-amount" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.amount_eur', 'Betrag EUR') }}</label>
                            <input
                                id="club-entry-amount" v-model="financeEntryForm.amount"
                                type="number"
                                min="0.01"
                                step="0.01"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                required
                            >
                            <p v-if="financeEntryForm.errors.amount" class="mt-1 text-xs text-readable-red">{{ financeEntryForm.errors.amount }}</p>
                        </div>
                        <div>
                            <label for="club-entry-booked-on" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Datum', 'Datum') }}</label>
                            <input
                                id="club-entry-booked-on" v-model="financeEntryForm.booked_on"
                                type="date"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            >
                        </div>
                        <div class="sm:col-span-2">
                            <label for="club-entry-reference" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.reference', 'Referenz') }}</label>
                            <input
                                id="club-entry-reference" v-model="financeEntryForm.reference"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                :placeholder="tx('club_memberships.workspace.reference_placeholder', 'Belegnummer, Kontoauszug, Notiz')"
                            >
                        </div>
                        <div class="sm:col-span-2">
                            <label for="club-entry-description" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.description', 'Beschreibung') }}</label>
                            <textarea
                                id="club-entry-description" v-model="financeEntryForm.description"
                                rows="3"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                :placeholder="tx('club_memberships.workspace.optional', 'Optional')"
                            ></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="showFinanceEntryModal = false">
                            {{ tx('auto.Abbrechen', 'Abbrechen') }}
                        </button>
                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary" :disabled="financeEntryForm.processing">
                            {{ reviewingReceipt ? receiptText('confirm') : tx('auto.Speichern', 'Speichern') }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>

        <Modal :show="showBankImportModal" max-width="2xl" @close="closeBankImportModal">
            <div class="p-2">
                <h2 class="text-xl font-bold text-primary">{{ tx('club_memberships.workspace.bank_import_title', 'Bankumsätze importieren') }}</h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ tx('club_memberships.workspace.bank_import_intro', 'Lade eine CSV aus dem Online-Banking hoch. Erkannt werden typische Spalten wie Datum, Betrag, Auftraggeber, IBAN und Verwendungszweck.') }}
                </p>

                <form class="mt-5 space-y-4" @submit.prevent="bankImportPreview && !bankImportPreview.needs_mapping ? importBankTransactions() : previewBankTransactions()">
                    <label v-if="financeOptions.accounts.some(a => a.type === 'bank')" class="block text-sm text-secondary">Bankkonto<select :disabled="bankImportPreviewLoading || bankImportSubmitting" v-model="bankImportForm.club_money_account_id" required class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" @change="bankImportPreview = null"><option :value="null" disabled>Auswählen</option><option v-for="a in financeOptions.accounts.filter(a => a.type === 'bank' && a.is_active !== false)" :key="a.id" :value="a.id">{{ a.name }}</option></select></label>
                    <div>
                        <label for="bank-import-file" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_memberships.workspace.csv_file', 'Bankdatei (CSV, CAMT.053 XML, MT940)') }}</label>
                        <input
                            id="bank-import-file" type="file" :disabled="bankImportPreviewLoading || bankImportSubmitting"
                            accept=".csv,.txt,.xml,.sta,.mt940"
                            required
                            class="mt-1 block w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            @input="resetBankImportPreview($event.target.files[0])"
                        >
                        <p v-if="bankImportForm.errors.file" class="mt-2 text-sm text-readable-red">{{ bankImportForm.errors.file }}</p>
                    </div>

                    <label class="flex items-center gap-2 text-xs text-secondary">
                        <input v-model="bankImportForm.auto_book_exact" type="checkbox" :disabled="bankImportPreviewLoading || bankImportSubmitting" class="rounded border-border">
                        Eindeutige 100%-Treffer (Rechnungsnummer &amp; Betrag exakt) beim Import direkt verbuchen
                    </label>

                    <p class="rounded-lg border border-border bg-bg p-3 text-xs text-secondary">
                        {{ tx('club_memberships.workspace.bank_import_hint', 'Die Vorschau schreibt noch nichts. Nach dem Import bleiben Treffer Vorschläge; eine Zahlung entsteht erst durch Bestätigung der Zuordnung.') }}
                    </p>

                    <div v-if="bankImportPreview?.needs_mapping && bankImportPreview.columns?.length" class="rounded-xl border border-border bg-bg p-4">
                        <p class="mb-3 font-semibold text-primary">{{ tx('club_memberships.workspace.bank_map_title', 'Bankspalten zuordnen') }}</p>
                        <p class="mb-3 text-sm text-secondary">{{ tx('club_memberships.workspace.bank_map_body', 'Wähle das Buchungsdatum und den eingegangenen Betrag. Weitere Spalten verbessern die Zuordnung.') }}</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label v-for="field in [
                                { key: 'date', label: tx('club_memberships.workspace.bank_map_date', 'Buchungsdatum') },
                                { key: 'amount', label: tx('club_memberships.workspace.bank_map_amount', 'Eingegangener Betrag') },
                                { key: 'purpose', label: tx('club_memberships.workspace.bank_map_purpose', 'Verwendungszweck') },
                                { key: 'debtor_name', label: tx('club_memberships.workspace.bank_map_debtor_name', 'Name des Zahlers') },
                                { key: 'debtor_iban', label: tx('club_memberships.workspace.bank_map_debtor_iban', 'IBAN des Zahlers') },
                                { key: 'currency', label: tx('club_memberships.workspace.bank_map_currency', 'Währung') },
                            ]" :key="field.key" class="block text-sm text-secondary">
                                {{ field.label }}
                                <select :disabled="bankImportPreviewLoading || bankImportSubmitting" v-model.number="bankImportMapping[field.key]" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                                    <option :value="null">{{ tx('club_memberships.workspace.bank_map_none', 'Nicht zuordnen') }}</option>
                                    <option v-for="(column, index) in bankImportPreview.columns" :key="`${field.key}-${index}`" :value="index">{{ column }}</option>
                                </select>
                            </label>
                        </div>
                    </div>
                    <p v-if="bankImportPreview?.needs_mapping && !bankImportPreview.columns?.length" class="text-sm text-readable-red">
                        {{ tx('club_memberships.workspace.bank_map_no_columns', 'Keine CSV-Spalten erkannt. Bitte eine CSV-Datei mit Spaltenüberschriften auswählen.') }}
                    </p>

                    <div v-if="bankImportPreview" class="rounded-xl border border-border bg-bg p-4" aria-live="polite">
                        <p v-if="bankImportPreview.statement_balance" class="mb-2 rounded-lg border border-air-blue/30 bg-air-blue/10 px-3 py-1.5 text-xs text-readable-accent">
                            Kontoauszugs-Endsaldo ({{ bankImportPreview.format?.toUpperCase() }}): <strong>{{ bankImportPreview.statement_balance.amount }} {{ bankImportPreview.statement_balance.currency }}</strong><span v-if="bankImportPreview.statement_balance.date"> am {{ bankImportPreview.statement_balance.date }}</span>
                        </p>
                        <p class="font-semibold text-primary">
                            {{ tx('club_memberships.workspace.bank_preview_summary', '{importable} von {total} Zeilen können importiert werden; {invalid} fehlerhaft, {duplicates} bereits vorhanden.', {
                                importable: bankImportPreview.stats?.importable || 0,
                                total: bankImportPreview.stats?.total || 0,
                                invalid: bankImportPreview.stats?.invalid || 0,
                                duplicates: bankImportPreview.stats?.duplicates || 0,
                            }) }}
                        </p>
                        <div v-if="bankImportPreview.rows?.length" tabindex="0" class="mt-3 max-h-56 overflow-auto focus-visible:ring-2">
                            <table class="min-w-full text-start text-xs">
                                <thead class="uppercase text-secondary">
                                    <tr><th class="py-2 pe-3">{{ tx('auto.Zeile', 'Zeile') }}</th><th class="py-2 pe-3">{{ tx('auto.Datum', 'Datum') }}</th><th class="py-2 pe-3">{{ tx('auto.Betrag', 'Betrag') }}</th><th class="py-2 pe-3">{{ tx('auto.Zuordnung', 'Zuordnung') }}</th></tr>
                                </thead>
                                <tbody class="divide-y divide-border">
                                    <tr v-for="row in bankImportPreview.rows" :key="`${row.row}-${row.amount}-${row.purpose}`">
                                        <td class="py-2 pe-3 text-secondary">{{ row.row }}</td>
                                        <td class="py-2 pe-3 text-secondary">{{ formatDate(row.booking_date) }}</td>
                                        <td class="py-2 pe-3 text-primary">{{ formatMoney(row.amount) }}</td>
                                        <td class="py-2 pe-3 text-primary">
                                            <span v-if="row.invoice?.number || !row.reason" class="block font-semibold">{{ row.invoice?.number || row.status }}</span>
                                            <span class="block text-secondary">{{ row.reason }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <ul v-if="bankImportPreview.errors?.length" class="mt-3 space-y-1 text-xs text-readable-red">
                            <li v-for="error in bankImportPreview.errors" :key="`${error.row}-${error.reason}`">
                                {{ tx('club_memberships.workspace.bank_preview_error_row', 'Zeile {row}: {reason}', { row: error.row, reason: error.reason }) }}
                            </li>
                        </ul>
                    </div>

                    <div class="flex flex-wrap justify-end gap-2">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" :disabled="bankImportPreviewLoading || bankImportSubmitting" @click="closeBankImportModal">
                            {{ tx('auto.Abbrechen', 'Abbrechen') }}
                        </button>
                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-60" :disabled="bankImportPreviewLoading || bankImportSubmitting || (Boolean(bankImportPreview) && !bankImportPreview.can_import && !bankImportPreview.needs_mapping) || (bankImportPreview?.needs_mapping && (!Number.isInteger(bankImportMapping.date) || !Number.isInteger(bankImportMapping.amount)))">
                            {{ bankImportPreviewLoading
                                ? tx('club_memberships.workspace.preview_loading', 'Datei wird geprüft …')
                                : bankImportSubmitting
                                    ? tx('auto.Wird gespeichert …', 'Wird gespeichert …')
                                    : bankImportPreview && !bankImportPreview.needs_mapping
                                        ? tx('club_memberships.workspace.start_import', 'Import jetzt starten')
                                        : tx('club_memberships.workspace.preview_action', 'Vorschau prüfen') }}
                        </button>
                    </div>
                </form>
            </div>
        </Modal>
    </div>
</template>
