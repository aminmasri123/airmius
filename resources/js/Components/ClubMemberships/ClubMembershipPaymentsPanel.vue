<script setup>
import { computed, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

const { t, te, locale, messages } = useI18n()
const tAuto = (source) => messages.value?.[locale.value]?.auto?.[source] || (te(source) ? t(source) : source)

const props = defineProps({
    clubId: { type: [Number, String], default: null },
    bankTransactions: { type: Array, default: () => [] },
    filteredBankTransactions: { type: Array, default: () => [] },
    openInvoices: { type: Array, default: () => [] },
    paidInvoices: { type: Array, default: () => [] },
    transactionStatusFilter: { type: String, default: 'all' },
    capabilities: { type: Object, default: () => ({}) },
    formatMoney: { type: Function, required: true },
    formatDate: { type: Function, required: true },
    setTransactionStatusFilter: { type: Function, required: true },
    openBankImportModal: { type: Function, required: true },
    confirmBankTransaction: { type: Function, required: true },
})

const searchQuery = ref('')
const showFullIban = ref(false)
const busy = ref(false)

// Active dialog state: 'allocate' | 'finance' | 'chargeback' | 'reverse' | null
const activeDialog = ref(null)
const activeTx = ref(null)

// Allocation modal state (supports 1:1 and 1:n Sammelzahlung + overpayment as FinanceEntry)
const allocationRows = ref([{ invoice_id: '', amount: '' }])
const overpaymentAsFinanceEntry = ref(false)
const overpaymentCategory = ref('Spende / Überzahlung')
const overpaymentTitle = ref('')

// FinanceEntry modal state
const financeCategory = ref('Sonstige Ausgaben')
const financeTitle = ref('')
const financeNotes = ref('')
const financeTaxSphere = ref('ideell')
const financeSaveRule = ref(true)

// Chargeback modal state
const chargebackInvoiceId = ref('')
const chargebackFee = ref('0')

// Reverse modal state
const reverseReason = ref('')

const maskIban = (iban) => {
    if (!iban) return null
    const clean = String(iban).replace(/\s+/g, '')
    if (showFullIban.value || clean.length <= 4) return clean
    return `•••• ${clean.slice(-4)}`
}

const kpis = computed(() => {
    const all = props.bankTransactions || []
    return {
        suggested: all.filter((t) => t.status === 'suggested').length,
        exactSuggested: all.filter((t) => t.status === 'suggested' && Number(t.match_confidence || 0) >= 100 && Number(t.amount) > 0 && t.invoice).length,
        unmatched: all.filter((t) => t.status === 'unmatched').length,
        matched: all.filter((t) => t.status === 'matched').length,
        ignored: all.filter((t) => t.status === 'ignored').length,
    }
})

const visibleTransactions = computed(() => {
    const base = props.filteredBankTransactions || []
    const q = searchQuery.value.trim().toLowerCase()
    if (!q) return base
    return base.filter((t) => {
        const hay = [
            t.debtor_name,
            t.purpose,
            t.debtor_iban,
            t.invoice?.number,
            t.invoice?.title,
            String(t.amount ?? ''),
            t.match_reason,
        ]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
        return hay.includes(q)
    })
})

const effectiveClubId = computed(() => props.clubId || props.bankTransactions?.[0]?.club_id || null)

const bulkConfirmExact = () => {
    if (!effectiveClubId.value || busy.value) return
    busy.value = true
    router.post(
        route('auth.club-memberships.bank-transactions.bulk-confirm', effectiveClubId.value),
        { min_confidence: 100 },
        { preserveScroll: true, onFinish: () => { busy.value = false } }
    )
}

const openAllocateDialog = (tx) => {
    activeTx.value = tx
    allocationRows.value = [{
        invoice_id: tx.invoice_id || '',
        amount: Math.abs(Number(tx.amount || 0)).toFixed(2),
    }]
    overpaymentAsFinanceEntry.value = false
    overpaymentCategory.value = 'Spende / Überzahlung'
    overpaymentTitle.value = `Überzahlung ${tx.debtor_name || ''}`.trim()
    activeDialog.value = 'allocate'
}

const addAllocationRow = () => {
    allocationRows.value.push({ invoice_id: '', amount: '' })
}

const removeAllocationRow = (index) => {
    if (allocationRows.value.length > 1) {
        allocationRows.value.splice(index, 1)
    }
}

const submitAllocation = () => {
    if (!activeTx.value || busy.value) return
    const valid = allocationRows.value
        .filter((r) => r.invoice_id && Number(r.amount) > 0)
        .map((r) => ({ invoice_id: Number(r.invoice_id), amount: Number(r.amount) }))
    if (!valid.length) return
    busy.value = true
    router.post(
        route('auth.club-memberships.bank-transactions.allocate', activeTx.value.id),
        {
            allocations: valid,
            overpayment_as_finance_entry: overpaymentAsFinanceEntry.value,
            overpayment_category: overpaymentCategory.value,
            overpayment_title: overpaymentTitle.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => { activeDialog.value = null; activeTx.value = null },
            onFinish: () => { busy.value = false },
        }
    )
}

const openFinanceDialog = (tx, presetDonation = false) => {
    activeTx.value = tx
    const isExpense = Number(tx.amount) < 0
    financeCategory.value = presetDonation ? 'Spende' : (isExpense ? 'Sonstige Ausgaben' : 'Sonstige Einnahmen')
    financeTitle.value = presetDonation ? `Spende ${tx.debtor_name || ''}`.trim() : (tx.debtor_name || tx.purpose || 'Bankumsatz')
    financeNotes.value = tx.purpose || ''
    financeTaxSphere.value = 'ideell'
    financeSaveRule.value = !presetDonation
    activeDialog.value = 'finance'
}

const submitFinanceEntry = () => {
    if (!activeTx.value || busy.value) return
    busy.value = true
    router.post(
        route('auth.club-memberships.bank-transactions.finance-entry', activeTx.value.id),
        {
            type: Number(activeTx.value.amount) < 0 ? 'expense' : 'income',
            category: financeCategory.value,
            title: financeTitle.value,
            notes: financeNotes.value,
            tax_sphere: financeTaxSphere.value,
            save_rule: financeSaveRule.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => { activeDialog.value = null; activeTx.value = null },
            onFinish: () => { busy.value = false },
        }
    )
}

const isDonationCandidate = (tx) => {
    if (Number(tx.amount) <= 0) return false
    const text = `${tx.purpose || ''} ${tx.match_reason || ''}`.toLowerCase()
    return /spende|donation|schenkung|zuwendung/.test(text)
}

const isBookedDonation = (tx) => {
    if (tx.status !== 'matched' || Number(tx.amount) <= 0) return false
    const text = `${tx.match_reason || ''} ${tx.purpose || ''} ${tx.raw_data?.finance_category || ''}`.toLowerCase()
    return /spende|donation|schenkung|zuwendung/.test(text)
}

const openChargebackDialog = (tx) => {
    activeTx.value = tx
    chargebackInvoiceId.value = tx.invoice_id || ''
    chargebackFee.value = '0'
    activeDialog.value = 'chargeback'
}

const submitChargeback = () => {
    if (!activeTx.value || !chargebackInvoiceId.value || busy.value) return
    busy.value = true
    router.post(
        route('auth.club-memberships.bank-transactions.chargeback', activeTx.value.id),
        {
            invoice_id: Number(chargebackInvoiceId.value),
            fee_amount: Number(chargebackFee.value || 0),
        },
        {
            preserveScroll: true,
            onSuccess: () => { activeDialog.value = null; activeTx.value = null },
            onFinish: () => { busy.value = false },
        }
    )
}

const ignoreTx = (tx) => {
    if (busy.value) return
    busy.value = true
    router.post(
        route('auth.club-memberships.bank-transactions.ignore', tx.id),
        { reason: 'Nicht beitragsrelevant' },
        { preserveScroll: true, onFinish: () => { busy.value = false } }
    )
}

const openReverseDialog = (tx) => {
    activeTx.value = tx
    reverseReason.value = ''
    activeDialog.value = 'reverse'
}

const submitReverse = () => {
    if (!activeTx.value || reverseReason.value.trim().length < 3 || busy.value) return
    busy.value = true
    router.post(
        route('auth.club-memberships.bank-transactions.reverse', activeTx.value.id),
        { reason: reverseReason.value.trim() },
        {
            preserveScroll: true,
            onSuccess: () => { activeDialog.value = null; activeTx.value = null },
            onFinish: () => { busy.value = false },
        }
    )
}
</script>

<template>
    <section class="surface-card p-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h2 class="text-lg font-semibold text-primary">{{ tAuto('Bankabgleich') }}</h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ tAuto('CSV-, CAMT.053- & MT940-Umsätze importieren, Sammelzahlungen & Rücklastschriften zuordnen oder als Finanzbuchung erfassen.') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="kpis.exactSuggested > 0"
                    type="button"
                    class="rounded-lg border border-air-green/40 bg-air-green/10 px-3 py-2 text-sm font-semibold text-readable-emerald disabled:opacity-50"
                    :disabled="busy || capabilities.bank_reconciliation === false"
                    @click="bulkConfirmExact"
                >
                    {{ tAuto('Alle eindeutigen Treffer bestätigen') }} ({{ kpis.exactSuggested }})
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="capabilities.bank_reconciliation === false"
                    :title="capabilities.bank_reconciliation === false ? tAuto('Bankabgleich ist ab Pro verfügbar') : ''"
                    @click="openBankImportModal"
                >
                    {{ tAuto('Bankdatei importieren') }}
                </button>
            </div>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl border border-border bg-bg p-3">
                <p class="text-xs text-secondary">{{ tAuto('Vorschläge') }}</p>
                <p class="mt-1 text-lg font-semibold text-readable-accent">{{ kpis.suggested }}</p>
            </div>
            <div class="rounded-xl border border-border bg-bg p-3">
                <p class="text-xs text-secondary">{{ tAuto('Offen') }}</p>
                <p class="mt-1 text-lg font-semibold text-primary">{{ kpis.unmatched }}</p>
            </div>
            <div class="rounded-xl border border-border bg-bg p-3">
                <p class="text-xs text-secondary">{{ tAuto('Verbucht') }}</p>
                <p class="mt-1 text-lg font-semibold text-readable-emerald">{{ kpis.matched }}</p>
            </div>
            <div class="rounded-xl border border-border bg-bg p-3">
                <p class="text-xs text-secondary">{{ tAuto('Ignoriert') }}</p>
                <p class="mt-1 text-lg font-semibold text-secondary">{{ kpis.ignored }}</p>
            </div>
        </div>

        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-1 flex-wrap items-center gap-2">
                <input
                    v-model="searchQuery"
                    type="search"
                    :placeholder="tAuto('Suchen nach Name, Verwendungszweck, Rechnung, Betrag...')"
                    class="w-full max-w-sm rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                >
                <button
                    type="button"
                    class="rounded-lg border border-border px-3 py-2 text-xs font-medium text-secondary hover:text-primary"
                    @click="showFullIban = !showFullIban"
                >
                    {{ showFullIban ? tAuto('IBAN maskieren') : tAuto('IBAN anzeigen') }}
                </button>
            </div>
            <div class="flex items-center gap-3">
                <p class="text-xs text-secondary">{{ visibleTransactions.length }} / {{ bankTransactions.length }} {{ tAuto('Umsätze') }}</p>
                <select
                    :value="transactionStatusFilter"
                    class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    @change="setTransactionStatusFilter($event.target.value)"
                >
                    <option value="all">{{ tAuto('Alle Status') }}</option>
                    <option value="suggested">{{ tAuto('Vorschlag') }}</option>
                    <option value="unmatched">{{ tAuto('Offen') }}</option>
                    <option value="matched">{{ tAuto('Verbucht') }}</option>
                    <option value="ignored">{{ tAuto('Ignoriert') }}</option>
                </select>
            </div>
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="text-xs uppercase text-secondary">
                    <tr>
                        <th class="py-2 pr-4">{{ tAuto('Datum') }}</th>
                        <th class="py-2 pr-4">{{ tAuto('Zahler & Verwendungszweck') }}</th>
                        <th class="py-2 pr-4">{{ tAuto('Betrag') }}</th>
                        <th class="py-2 pr-4">{{ tAuto('Rechnung') }}</th>
                        <th class="py-2 pr-4">{{ tAuto('Status') }}</th>
                        <th class="py-2 pr-4">{{ tAuto('Aktion') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="transaction in visibleTransactions" :key="transaction.id">
                        <td class="py-3 pr-4 align-top text-secondary whitespace-nowrap">{{ formatDate(transaction.booking_date) }}</td>
                        <td class="py-3 pr-4 align-top">
                            <div class="font-medium text-primary">{{ transaction.debtor_name || '-' }}</div>
                            <div v-if="transaction.purpose" class="mt-0.5 text-xs text-secondary">{{ transaction.purpose }}</div>
                            <div v-if="transaction.debtor_iban" class="mt-0.5 font-mono text-xs text-secondary/80">{{ maskIban(transaction.debtor_iban) }}</div>
                        </td>
                        <td class="py-3 pr-4 align-top font-semibold whitespace-nowrap" :class="Number(transaction.amount) < 0 ? 'text-readable-red' : 'text-readable-emerald'">
                            {{ formatMoney(transaction.amount) }}
                        </td>
                        <td class="py-3 pr-4 align-top text-secondary">
                            {{ transaction.invoice?.number || '-' }}
                            <span v-if="transaction.invoice?.title"> – {{ transaction.invoice.title }}</span>
                        </td>
                        <td class="py-3 pr-4 align-top">
                            <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="{
                                'bg-air-green/15 text-readable-emerald': transaction.status === 'matched',
                                'bg-air-blue/15 text-readable-accent': transaction.status === 'suggested',
                                'bg-muted text-secondary': transaction.status === 'unmatched' || transaction.status === 'ignored',
                            }">
                                {{ transaction.status === 'matched' ? tAuto('Verbucht') : transaction.status === 'suggested' ? tAuto('Vorschlag') : transaction.status === 'ignored' ? tAuto('Ignoriert') : tAuto('Offen') }}
                            </span>
                            <div class="mt-1 text-xs text-secondary">{{ transaction.match_reason }}</div>
                        </td>
                        <td class="py-3 pr-4 align-top">
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    v-if="transaction.status === 'suggested' && transaction.invoice && Number(transaction.amount) > 0"
                                    type="button"
                                    class="rounded bg-buttonPrimary px-2.5 py-1 text-xs font-semibold text-buttonTextPrimary"
                                    :disabled="busy"
                                    @click="confirmBankTransaction(transaction)"
                                >
                                    {{ tAuto('Bestätigen') }}
                                </button>
                                <button
                                    v-if="(transaction.status === 'unmatched' || transaction.status === 'suggested') && Number(transaction.amount) > 0"
                                    type="button"
                                    class="rounded border border-border px-2 py-1 text-xs text-primary"
                                    :disabled="busy"
                                    @click="openAllocateDialog(transaction)"
                                >
                                    {{ tAuto('Zuordnen') }}
                                </button>
                                <button
                                    v-if="(transaction.status === 'unmatched' || transaction.status === 'suggested') && Number(transaction.amount) < 0"
                                    type="button"
                                    class="rounded border border-readable-red/40 px-2 py-1 text-xs text-readable-red"
                                    :disabled="busy"
                                    @click="openChargebackDialog(transaction)"
                                >
                                    {{ tAuto('Rücklastschrift') }}
                                </button>
                                <button
                                    v-if="(transaction.status === 'unmatched' || transaction.status === 'suggested') && isDonationCandidate(transaction)"
                                    type="button"
                                    class="rounded border border-air-green/40 bg-air-green/10 px-2 py-1 text-xs font-semibold text-readable-emerald"
                                    :disabled="busy"
                                    @click="openFinanceDialog(transaction, true)"
                                >
                                    {{ tAuto('Als Spende buchen') }}
                                </button>
                                <button
                                    v-if="transaction.status === 'unmatched' || transaction.status === 'suggested'"
                                    type="button"
                                    class="rounded border border-border px-2 py-1 text-xs text-secondary hover:text-primary"
                                    :disabled="busy"
                                    @click="openFinanceDialog(transaction)"
                                >
                                    {{ Number(transaction.amount) < 0 ? tAuto('Als Ausgabe') : tAuto('Als Einnahme') }}
                                </button>
                                <a
                                    v-if="isBookedDonation(transaction)"
                                    :href="route('auth.club-memberships.bank-transactions.donation-receipt', transaction.id)"
                                    target="_blank"
                                    rel="noopener"
                                    class="rounded border border-air-blue/40 px-2 py-1 text-xs text-readable-accent"
                                >
                                    {{ tAuto('Spendenquittung') }}
                                </a>
                                <button
                                    v-if="transaction.status === 'unmatched' || transaction.status === 'suggested'"
                                    type="button"
                                    class="rounded border border-border px-2 py-1 text-xs text-secondary hover:text-primary"
                                    :disabled="busy"
                                    @click="ignoreTx(transaction)"
                                >
                                    {{ tAuto('Ignorieren') }}
                                </button>
                                <button
                                    v-if="transaction.status === 'matched' || transaction.status === 'ignored'"
                                    type="button"
                                    class="rounded border border-border px-2 py-1 text-xs text-secondary hover:text-readable-red"
                                    :disabled="busy"
                                    @click="openReverseDialog(transaction)"
                                >
                                    {{ tAuto('Stornieren') }}
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-if="!visibleTransactions.length" class="py-6 text-sm text-secondary">{{ tAuto('Keine passenden Bankumsätze.') }}</p>
        </div>

        <!-- Allocate Modal (1:1 & 1:n Sammelzahlung + Overpayment) -->
        <div v-if="activeDialog === 'allocate' && activeTx" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-lg rounded-2xl border border-border bg-card p-5 shadow-xl">
                <h3 class="text-base font-semibold text-primary">{{ tAuto('Bankumsatz zuordnen (1:1 / Sammelzahlung)') }}</h3>
                <p class="mt-1 text-xs text-secondary">
                    {{ activeTx.debtor_name || tAuto('Unbekannt') }} · {{ formatMoney(activeTx.amount) }} · {{ activeTx.purpose || '-' }}
                </p>

                <div class="mt-4 space-y-2">
                    <div v-for="(row, idx) in allocationRows" :key="idx" class="flex items-center gap-2">
                        <select v-model="row.invoice_id" class="flex-1 rounded-lg border border-border bg-inputBg px-2.5 py-2 text-sm text-primary">
                            <option value="">{{ tAuto('Rechnung wählen...') }}</option>
                            <option v-for="inv in openInvoices" :key="inv.id" :value="inv.id">
                                {{ inv.number }} – {{ inv.user?.name || inv.title }} ({{ formatMoney(inv.amount) }})
                            </option>
                        </select>
                        <input v-model="row.amount" type="number" step="0.01" min="0.01" :placeholder="tAuto('Betrag')" class="w-28 rounded-lg border border-border bg-inputBg px-2.5 py-2 text-sm text-primary">
                        <button v-if="allocationRows.length > 1" type="button" class="text-xs text-readable-red" @click="removeAllocationRow(idx)">✕</button>
                    </div>
                    <button type="button" class="text-xs font-semibold text-readable-accent" @click="addAllocationRow">{{ tAuto('+ Weitere Rechnung hinzufügen (Sammelzahlung)') }}</button>
                </div>

                <label class="mt-4 flex items-center gap-2 text-xs text-secondary">
                    <input v-model="overpaymentAsFinanceEntry" type="checkbox" class="rounded border-border">
                    {{ tAuto('Restbetrag (Überzahlung) als Spende / Einnahme verbuchen') }}
                </label>
                <div v-if="overpaymentAsFinanceEntry" class="mt-2 grid grid-cols-2 gap-2">
                    <input v-model="overpaymentCategory" type="text" :placeholder="tAuto('Kategorie')" class="rounded-lg border border-border bg-inputBg px-2.5 py-1.5 text-xs text-primary">
                    <input v-model="overpaymentTitle" type="text" :placeholder="tAuto('Titel')" class="rounded-lg border border-border bg-inputBg px-2.5 py-1.5 text-xs text-primary">
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-sm text-primary" @click="activeDialog = null">{{ tAuto('Abbrechen') }}</button>
                    <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-1.5 text-sm font-semibold text-buttonTextPrimary" :disabled="busy" @click="submitAllocation">{{ tAuto('Verbuchen') }}</button>
                </div>
            </div>
        </div>

        <!-- Finance Entry Modal -->
        <div v-if="activeDialog === 'finance' && activeTx" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl border border-border bg-card p-5 shadow-xl">
                <h3 class="text-base font-semibold text-primary">{{ tAuto('Als Finanzbuchung erfassen') }}</h3>
                <p class="mt-1 text-xs text-secondary">{{ formatMoney(activeTx.amount) }} · {{ activeTx.debtor_name || '-' }}</p>
                <div class="mt-4 space-y-3">
                    <input v-model="financeCategory" type="text" :placeholder="tAuto('Kategorie (z. B. Hallenmiete, Spende)')" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    <input v-model="financeTitle" type="text" :placeholder="tAuto('Titel')" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    <label class="block text-xs text-secondary">
                        {{ tAuto('Steuersphäre (DATEV / Gemeinnützigkeit)') }}
                        <select v-model="financeTaxSphere" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                            <option value="ideell">{{ tAuto('Ideeller Bereich (Beiträge, Spenden)') }}</option>
                            <option value="zweckbetrieb">{{ tAuto('Zweckbetrieb (Sportbetrieb, Startgelder)') }}</option>
                            <option value="wirtschaftlich">{{ tAuto('Wirtschaftlicher Geschäftsbetrieb (Sponsoring, Verkauf)') }}</option>
                            <option value="vermoegensverwaltung">{{ tAuto('Vermögensverwaltung (Zinsen, Miete)') }}</option>
                        </select>
                    </label>
                    <textarea v-model="financeNotes" rows="2" :placeholder="tAuto('Notiz')" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" />
                    <label class="flex items-center gap-2 text-xs text-secondary">
                        <input v-model="financeSaveRule" type="checkbox" class="rounded border-border">
                        {{ tAuto('Zuordnungsregel für diesen Zahler/IBAN künftig merken') }}
                    </label>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-sm text-primary" @click="activeDialog = null">{{ tAuto('Abbrechen') }}</button>
                    <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-1.5 text-sm font-semibold text-buttonTextPrimary" :disabled="busy" @click="submitFinanceEntry">{{ tAuto('Verbuchen') }}</button>
                </div>
            </div>
        </div>

        <!-- Chargeback Modal -->
        <div v-if="activeDialog === 'chargeback' && activeTx" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl border border-border bg-card p-5 shadow-xl">
                <h3 class="text-base font-semibold text-primary">{{ tAuto('SEPA-Rücklastschrift verbuchen') }}</h3>
                <p class="mt-1 text-xs text-secondary">{{ formatMoney(activeTx.amount) }} · {{ activeTx.purpose || '-' }}</p>
                <div class="mt-4 space-y-3">
                    <select v-model="chargebackInvoiceId" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                        <option value="">{{ tAuto('Betroffene Rechnung wählen...') }}</option>
                        <option v-for="inv in paidInvoices" :key="inv.id" :value="inv.id">
                            {{ inv.number }} – {{ inv.user?.name || inv.title }} ({{ formatMoney(inv.amount) }})
                        </option>
                    </select>
                    <label class="block text-xs text-secondary">
                        {{ tAuto('Optional: Bankgebühr (EUR)') }}
                        <input v-model="chargebackFee" type="number" step="0.01" min="0" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </label>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-sm text-primary" @click="activeDialog = null">{{ tAuto('Abbrechen') }}</button>
                    <button type="button" class="rounded-lg bg-readable-red px-4 py-1.5 text-sm font-semibold text-white" :disabled="busy || !chargebackInvoiceId" @click="submitChargeback">{{ tAuto('Rücklastschrift buchen') }}</button>
                </div>
            </div>
        </div>

        <!-- Reverse / Undo Modal -->
        <div v-if="activeDialog === 'reverse' && activeTx" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-2xl border border-border bg-card p-5 shadow-xl">
                <h3 class="text-base font-semibold text-primary">{{ tAuto('Zuordnung stornieren') }}</h3>
                <p class="mt-1 text-xs text-secondary">{{ tAuto('Die verknüpfte Zahlung bzw. Finanzbuchung wird zurückgesetzt (nur bei offenem Geschäftsjahr).') }}</p>
                <input v-model="reverseReason" type="text" :placeholder="tAuto('Pflichtgrund (mind. 3 Zeichen)...')" class="mt-4 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-sm text-primary" @click="activeDialog = null">{{ tAuto('Abbrechen') }}</button>
                    <button type="button" class="rounded-lg bg-readable-red px-4 py-1.5 text-sm font-semibold text-white" :disabled="busy || reverseReason.trim().length < 3" @click="submitReverse">{{ tAuto('Stornieren') }}</button>
                </div>
            </div>
        </div>
    </section>
</template>
