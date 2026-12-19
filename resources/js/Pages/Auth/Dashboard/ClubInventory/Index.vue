<script setup>
import { resolveWorkspaceClubId } from '@/support/clubWorkspace'
import { useClubSwitch } from '@/composables/useClubSwitch'
import { confirmDialog } from '@/composables/useConfirmDialog'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import ClubWorkspaceNav from '@/Components/Auth/ClubWorkspaceNav.vue'
import ClubMetadataSubjectEditor from '@/Components/Clubs/ClubMetadataSubjectEditor.vue'
import clubInventoryLocalization from '@/i18n/clubInventoryLocalization.json'
import { Head, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const props = defineProps({ clubs: { type: Array, default: () => [] } })
const { t, locale, mergeLocaleMessage } = useI18n({ useScope: 'global' })
Object.entries(clubInventoryLocalization).forEach(([language, messages]) => {
    mergeLocaleMessage(language, { club_inventory: messages })
})
const tx = (key, fallback, values = {}) => {
    const translated = t(key, values)
    return translated === key ? fallback : translated
}

const initialQuery = typeof window === 'undefined' ? new URLSearchParams() : new URLSearchParams(window.location.search)
const page = usePage()
const { changeClub, switching, chooseClub } = useClubSwitch()
const selectedClubId = ref(resolveWorkspaceClubId(props.clubs, initialQuery, page.props.workspaceContext))
const selectedClub = computed(() => props.clubs.find((club) => club.id === selectedClubId.value) || null)
const activeTab = ref(['items', 'resources', 'loans', 'maintenance'].includes(initialQuery.get('tab')) ? initialQuery.get('tab') : 'items')
const inventory = ref({ items: [], loans: [], maintenance: [], can_manage: false, can_create: false })
const loading = ref(false)
const saving = ref('')
const errorMessage = ref('')
const successMessage = ref('')
const editingItemId = ref(null)
const qrItem = ref(null)

const resourceTypes = ['facility', 'hall', 'field', 'room', 'area', 'locker_room']
const isResource = (item) => resourceTypes.includes(item?.resource_type)
const emptyItemForm = () => ({ club_department_id: '', team_id: '', resource_type: activeTab.value === 'resources' ? 'hall' : 'equipment', name: '', sku: '', category: '', size: '', dimensions: '', location: '', description: '', quantity_total: 1, condition: 'good', status: 'active', is_loanable: activeTab.value !== 'resources', requires_approval: false })
const itemForm = ref(emptyItemForm())
watch(() => itemForm.value.is_loanable, (enabled) => {
    if (!enabled) itemForm.value.requires_approval = false
})
const checkoutForm = ref({ item_id: '', borrower_id: '', quantity: 1, starts_at: '', due_at: '', notes: '' })
const resourceBookingForm = ref({ item_id: '', starts_at: '', due_at: '', notes: '' })
const editingRequestId = ref(null)
const loanCommentDrafts = ref({})
const maintenanceForm = ref({ item_id: '', title: '', description: '', cost: '' })
const maintenanceMode = ref('maintenance')
const damageForm = ref({ item_id: '', title: '', description: '', severity: 'major', booking_impact: 'warning', estimated_cost: '', starts_at: '', ends_at: '' })
const qrScanInput = ref('')
const qrScanResult = ref(null)

const inventoryItems = computed(() => inventory.value.items.filter((item) => !isResource(item)))
const resourceItems = computed(() => inventory.value.items.filter(isResource))
const visibleItems = computed(() => activeTab.value === 'resources' ? resourceItems.value : inventoryItems.value)
const activeLoans = computed(() => inventory.value.loans.filter((loan) => !isResource(loan.item) && ['pending', 'active', 'return_pending'].includes(loan.status)))
const openMaintenance = computed(() => inventory.value.maintenance.filter((record) => record.status !== 'completed'))
const editableItems = computed(() => inventory.value.items.filter((item) => item.can_edit))
const checkoutItems = computed(() => inventoryItems.value.filter((item) => item.is_loanable !== false && item.can_checkout))
const bookableResources = computed(() => resourceItems.value.filter((item) => item.is_loanable !== false && item.can_checkout))
const availableTeams = computed(() => (selectedClub.value?.teams || []).filter((team) => !itemForm.value.club_department_id || Number(team.club_department_id) === Number(itemForm.value.club_department_id)))
const tabs = computed(() => [
    { key: 'items', label: tx('club_inventory.tabs.items', 'Inventar'), count: inventoryItems.value.length },
    { key: 'resources', label: tx('club_inventory.tabs.resources', 'Ressourcen'), count: resourceItems.value.length },
    { key: 'loans', label: tx('club_inventory.tabs.loans', 'Ausleihen'), count: activeLoans.value.length },
    { key: 'maintenance', label: tx('club_inventory.tabs.maintenance', 'Wartung'), count: openMaintenance.value.length },
])

const showError = (error, fallback) => {
    const values = error.response?.data?.errors ? Object.values(error.response.data.errors).flat() : []
    errorMessage.value = values[0] || error.response?.data?.message || fallback
}
const notify = (message) => {
    successMessage.value = message
    window.setTimeout(() => { if (successMessage.value === message) successMessage.value = '' }, 4000)
}

const loadInventory = async () => {
    if (!selectedClub.value || loading.value) return
    loading.value = true
    errorMessage.value = ''
    try {
        const response = await window.axios.get(route('api.v1.clubs.inventory.index', selectedClub.value.id), { headers: { Accept: 'application/json' } })
        inventory.value = response.data.data
    } catch (error) {
        showError(error, tx('club_inventory.errors.load', 'Das Inventar konnte nicht geladen werden.'))
    } finally {
        loading.value = false
    }
}

const resetItemForm = () => { editingItemId.value = null; itemForm.value = emptyItemForm() }
const selectTab = (tab) => {
    activeTab.value = tab
    if (!editingItemId.value || (tab === 'resources') !== isResource(itemForm.value)) resetItemForm()
}
const editItem = (item) => {
    activeTab.value = isResource(item) ? 'resources' : 'items'
    editingItemId.value = item.id
    itemForm.value = { ...emptyItemForm(), ...item, is_loanable: item.is_loanable !== false }
    window.scrollTo({ top: 0, behavior: 'smooth' })
}
const saveItem = async () => {
    if (!selectedClub.value || saving.value) return
    saving.value = 'item'; errorMessage.value = ''
    try {
        const resourceMode = isResource(itemForm.value)
        const payload = { ...itemForm.value, quantity_total: resourceMode ? 1 : itemForm.value.quantity_total, condition: resourceMode ? 'good' : itemForm.value.condition }
        const response = editingItemId.value
            ? await window.axios.put(route('api.v1.clubs.inventory.update', [selectedClub.value.id, editingItemId.value]), payload, { headers: { Accept: 'application/json' } })
            : await window.axios.post(route('api.v1.clubs.inventory.store', selectedClub.value.id), payload, { headers: { Accept: 'application/json' } })
        notify(response.data.message); resetItemForm(); await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.save', 'Der Gegenstand konnte nicht gespeichert werden.')) }
    finally { saving.value = '' }
}

const deleteItem = async (item) => {
    if (!selectedClub.value || saving.value || !(await confirmDialog(tx('club_inventory.confirm_delete', 'Inventargegenstand wirklich löschen?')))) return
    saving.value = `delete-${item.id}`; errorMessage.value = ''
    try {
        const response = await window.axios.delete(route('api.v1.clubs.inventory.destroy', [selectedClub.value.id, item.id]), { headers: { Accept: 'application/json' } })
        notify(response.data.message); if (editingItemId.value === item.id) resetItemForm(); await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.delete', 'Der Gegenstand konnte nicht gelöscht werden.')) }
    finally { saving.value = '' }
}

const utcTime = value => value ? new Date(value).toISOString() : null
const localTime = value => {
    if (!value) return ''
    const date = new Date(value)
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
}

const checkoutItem = async () => {
    if (!selectedClub.value || saving.value) return
    saving.value = 'checkout'; errorMessage.value = ''
    try {
        const response = editingRequestId.value
            ? await window.axios.put(route('api.v1.clubs.inventory.loans.request.update', [selectedClub.value.id, editingRequestId.value]), { quantity: checkoutForm.value.quantity, starts_at: utcTime(checkoutForm.value.starts_at), due_at: utcTime(checkoutForm.value.due_at), notes: checkoutForm.value.notes || null }, { headers: { Accept: 'application/json' } })
            : await window.axios.post(route('api.v1.clubs.inventory.checkout', [selectedClub.value.id, checkoutForm.value.item_id]), { ...checkoutForm.value, borrower_id: checkoutForm.value.borrower_id || null, due_at: utcTime(checkoutForm.value.due_at) }, { headers: { Accept: 'application/json' } })
        notify(response.data.message)
        editingRequestId.value = null
        checkoutForm.value = { item_id: '', borrower_id: '', quantity: 1, starts_at: '', due_at: '', notes: '' }
        await loadInventory(); activeTab.value = 'loans'
    } catch (error) { showError(error, tx('club_inventory.errors.checkout', 'Die Ausleihe konnte nicht gespeichert werden.')) }
    finally { saving.value = '' }
}

const bookResource = async () => {
    if (!selectedClub.value || saving.value) return
    saving.value = 'resource-booking'; errorMessage.value = ''
    try {
        const response = await window.axios.post(route('api.v1.clubs.inventory.checkout', [selectedClub.value.id, resourceBookingForm.value.item_id]), {
            quantity: 1,
            starts_at: utcTime(resourceBookingForm.value.starts_at),
            due_at: utcTime(resourceBookingForm.value.due_at),
            notes: resourceBookingForm.value.notes || null,
        }, { headers: { Accept: 'application/json' } })
        notify(response.data.message)
        resourceBookingForm.value = { item_id: '', starts_at: '', due_at: '', notes: '' }
        await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.booking', 'Die Ressource konnte nicht gebucht werden.')) }
    finally { saving.value = '' }
}

const editRequest = (item) => {
    const request = item.pending_request
    if (!request) return
    editingRequestId.value = request.id
    checkoutForm.value = { item_id: item.id, borrower_id: '', quantity: request.quantity || 1, starts_at: localTime(request.starts_at), due_at: localTime(request.due_at), notes: request.notes || '' }
    activeTab.value = 'loans'
}

const cancelRequest = async (item) => {
    if (!item.pending_request || saving.value) return
    saving.value = 'cancel-request'; errorMessage.value = ''
    try {
        const response = await window.axios.delete(route('api.v1.clubs.inventory.loans.request.cancel', [selectedClub.value.id, item.pending_request.id]), { headers: { Accept: 'application/json' } })
        notify(response.data.message)
        if (editingRequestId.value === item.pending_request.id) editingRequestId.value = null
        await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.cancel_request', 'Die Anfrage konnte nicht zurückgezogen werden.')) }
    finally { saving.value = '' }
}

const loanAction = async (loan, action) => {
    if (!selectedClub.value || saving.value) return
    saving.value = `${action}-${loan.id}`; errorMessage.value = ''
    try {
        const response = await window.axios.post(route(`api.v1.clubs.inventory.loans.${action}`, [selectedClub.value.id, loan.id]), action === 'return' ? { return_condition: 'good' } : {}, { headers: { Accept: 'application/json' } })
        notify(response.data.message); await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.loan_action', 'Die Ausleihe konnte nicht aktualisiert werden.')) }
    finally { saving.value = '' }
}

const addLoanComment = async (loan) => {
    const message = String(loanCommentDrafts.value[loan.id] || '').trim()
    if (!selectedClub.value || saving.value || !message) return
    saving.value = `comment-${loan.id}`; errorMessage.value = ''
    try {
        const response = await window.axios.post(route('api.v1.clubs.inventory.loans.comments.store', [selectedClub.value.id, loan.id]), { message }, { headers: { Accept: 'application/json' } })
        loanCommentDrafts.value[loan.id] = ''
        notify(response.data.message); await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.comment', 'Die Nachricht konnte nicht gespeichert werden.')) }
    finally { saving.value = '' }
}

const createMaintenance = async () => {
    if (!selectedClub.value || saving.value) return
    saving.value = 'maintenance'; errorMessage.value = ''
    try {
        if (maintenanceMode.value === 'damage') {
            const estimatedCents = damageForm.value.estimated_cost !== '' && damageForm.value.estimated_cost !== null
                ? Math.round(Number(damageForm.value.estimated_cost) * 100)
                : null
            const response = await window.axios.post(route('api.v1.clubs.inventory.damage-reports.store', [selectedClub.value.id, damageForm.value.item_id]), {
                title: damageForm.value.title,
                description: damageForm.value.description || null,
                severity: damageForm.value.severity,
                booking_impact: damageForm.value.booking_impact,
                estimated_cost_cents: estimatedCents,
                starts_at: utcTime(damageForm.value.starts_at),
                ends_at: utcTime(damageForm.value.ends_at),
            }, { headers: { Accept: 'application/json' } })
            notify(response.data.message)
            damageForm.value = { item_id: '', title: '', description: '', severity: 'major', booking_impact: 'warning', estimated_cost: '', starts_at: '', ends_at: '' }
            await loadInventory()
            return
        }
        const response = await window.axios.post(route('api.v1.clubs.inventory.maintenance.store', [selectedClub.value.id, maintenanceForm.value.item_id]), { title: maintenanceForm.value.title, description: maintenanceForm.value.description || null, cost: maintenanceForm.value.cost || null }, { headers: { Accept: 'application/json' } })
        notify(response.data.message); maintenanceForm.value = { item_id: '', title: '', description: '', cost: '' }; await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.maintenance', 'Der Wartungsfall konnte nicht gespeichert werden.')) }
    finally { saving.value = '' }
}

const createProcurementFromMaintenance = async (record) => {
    if (!selectedClub.value || saving.value) return
    saving.value = `procurement-${record.id}`; errorMessage.value = ''
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.inventory.maintenance.procurement.store', [selectedClub.value.id, record.id]),
            {},
            { headers: { Accept: 'application/json' } },
        )
        notify(response.data.message || tx('club_inventory.procurement_created', 'Beschaffungsantrag wurde angelegt.'))
    } catch (error) {
        showError(error, tx('club_inventory.errors.procurement', 'Der Beschaffungsantrag konnte nicht angelegt werden.'))
    } finally {
        saving.value = ''
    }
}

const scanQrCode = async () => {
    const code = String(qrScanInput.value || '').trim()
    if (!selectedClub.value || saving.value || !code) return
    saving.value = 'qr-scan'; errorMessage.value = ''; qrScanResult.value = null
    try {
        const response = await window.axios.post(
            route('api.v1.clubs.inventory.scan', selectedClub.value.id),
            { code },
            { headers: { Accept: 'application/json' } },
        )
        qrScanResult.value = response.data.data || null
    } catch (error) {
        showError(error, tx('club_inventory.errors.qr_scan', 'QR-Code ist ungültig oder wurde widerrufen.'))
    } finally {
        saving.value = ''
    }
}

const isLoanOverdue = (loan) => loan?.status === 'active' && Boolean(loan?.due_at) && new Date(loan.due_at).getTime() < Date.now()

const completeMaintenance = async (record) => {
    if (!selectedClub.value || saving.value) return
    saving.value = `maintenance-${record.id}`
    try {
        const response = await window.axios.put(route('api.v1.clubs.inventory.maintenance.update', [selectedClub.value.id, record.id]), { status: 'completed', description: record.description, cost: record.cost }, { headers: { Accept: 'application/json' } })
        notify(response.data.message); await loadInventory()
    } catch (error) { showError(error, tx('club_inventory.errors.maintenance', 'Der Wartungsfall konnte nicht aktualisiert werden.')) }
    finally { saving.value = '' }
}

const qrAction = async (item, action) => {
    if (!selectedClub.value || saving.value || !item?.id) return
    const confirmKey = action === 'reissue' ? 'club_inventory.qr.confirm_reissue' : 'club_inventory.qr.confirm_revoke'
    const confirmFallback = action === 'reissue'
        ? 'QR-Code neu ausstellen? Der alte Code wird danach ungültig.'
        : 'QR-Code widerrufen? Der aktuelle Code kann danach nicht mehr gescannt werden.'
    if (!(await confirmDialog(tx(confirmKey, confirmFallback)))) return
    saving.value = `qr-${action}-${item.id}`; errorMessage.value = ''
    try {
        const response = await window.axios.post(
            route(`api.v1.clubs.inventory.qr.${action}`, [selectedClub.value.id, item.id]),
            {},
            { headers: { Accept: 'application/json' } },
        )
        notify(response.data.message)
        qrItem.value = response.data.data || null
        await loadInventory()
    } catch (error) {
        showError(error, tx('club_inventory.errors.qr', 'Der QR-Code konnte nicht aktualisiert werden.'))
    } finally {
        saving.value = ''
    }
}

const conditionLabel = (value) => tx(`club_inventory.condition.${value}`, value)
const loanStatusLabel = (value) => tx(`club_inventory.loan_status.${value}`, value)
const maintenanceStatusLabel = (value) => tx(`club_inventory.maintenance_status.${value}`, value)
const formatDate = (value) => value ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium' }).format(new Date(value)) : '—'
const formatDateTime = (value) => value ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value)) : '—'

watch(selectedClubId, () => {
    inventory.value = { items: [], loans: [], maintenance: [], can_manage: false, can_create: false }
    qrItem.value = null
    editingRequestId.value = null
    checkoutForm.value = { item_id: '', borrower_id: '', quantity: 1, starts_at: '', due_at: '', notes: '' }
    resourceBookingForm.value = { item_id: '', starts_at: '', due_at: '', notes: '' }
    maintenanceForm.value = { item_id: '', title: '', description: '', cost: '' }
    loanCommentDrafts.value = {}
    resetItemForm(); loadInventory()
}, { immediate: true })
</script>

<template>
    <Head :title="tx('club_inventory.title', 'Inventar & Ausleihe')" />
    <div class="space-y-6">
        <ClubWorkspaceNav active="inventory" :description="tx('club_inventory.nav_description', 'Geräte, Ausleihen, QR-Codes, Rückgaben und Wartung an einem Ort.')" />

        <section class="surface-card p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div><p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('club_inventory.area', 'Vereinsbetrieb') }}</p><h1 class="mt-1 text-2xl font-bold text-primary">{{ tx('club_inventory.title', 'Inventar & Ausleihe') }}</h1><p class="mt-1 text-sm text-secondary">{{ tx('club_inventory.intro', 'Bestände in Echtzeit verwalten, Material ausgeben und Wartungen nachvollziehen.') }}</p></div>
                <div class="w-full lg:w-80"><label for="club-inventory-club" class="text-xs font-semibold uppercase text-secondary">{{ tx('auto.Verein', 'Verein') }}</label><select id="club-inventory-club" :value="selectedClubId" @change="changeClub($event, selectedClubId)" :disabled="switching || loading || Boolean(saving)" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-semibold text-primary"><option v-if="!selectedClub" :value="null" disabled>{{ chooseClub }}</option><option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option></select></div>
            </div>
            <div class="mt-5 grid gap-3 md:grid-cols-2">
                <button type="button" class="rounded-lg border p-4 text-left transition" :class="activeTab === 'items' ? 'border-air-blue bg-air-blue/10' : 'border-border bg-bg hover:bg-inputBg'" @click="selectTab('items')"><span class="block font-semibold text-primary">{{ tx('club_inventory.definitions.inventory_title', 'Inventar') }}</span><span class="mt-1 block text-sm text-secondary">{{ tx('club_inventory.definitions.inventory_text', 'Bewegliche Gegenstände und Mengen verwalten. Gegenstände können optional ausgeliehen werden.') }}</span></button>
                <button type="button" class="rounded-lg border p-4 text-left transition" :class="activeTab === 'resources' ? 'border-air-blue bg-air-blue/10' : 'border-border bg-bg hover:bg-inputBg'" @click="selectTab('resources')"><span class="block font-semibold text-primary">{{ tx('club_inventory.definitions.resources_title', 'Ressourcen') }}</span><span class="mt-1 block text-sm text-secondary">{{ tx('club_inventory.definitions.resources_text', 'Hallen, Plätze und Räume werden für einen festen Zeitraum reserviert.') }}</span></button>
            </div>
            <div class="mt-5 flex gap-2 overflow-x-auto" role="tablist" :aria-label="tx('club_inventory.sections', 'Inventarbereiche')"><button v-for="tab in tabs" :key="tab.key" type="button" role="tab" :aria-selected="activeTab === tab.key" class="inline-flex shrink-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold" :class="activeTab === tab.key ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-secondary hover:bg-inputBg'" @click="selectTab(tab.key)">{{ tab.label }} <span class="rounded bg-black/10 px-1.5 py-0.5 text-xs">{{ tab.count }}</span></button></div>
            <form class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-end" @submit.prevent="scanQrCode">
                <div class="min-w-0 flex-1">
                    <label for="inventory-qr-scan" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.qr.scan_label', 'QR-Code / Artikelcode prüfen') }}</label>
                    <input id="inventory-qr-scan" v-model="qrScanInput" type="text" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tx('club_inventory.qr.scan_placeholder', 'QR-Token oder Artikelcode einfügen …')">
                </div>
                <button type="submit" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg disabled:opacity-60" :disabled="Boolean(saving) || !qrScanInput.trim()">{{ tx('club_inventory.qr.scan_button', 'Code prüfen') }}</button>
            </form>
            <div v-if="qrScanResult" class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-air-blue/40 bg-air-blue/10 p-3 text-sm">
                <div><strong class="text-primary">{{ qrScanResult.name }}</strong> <span class="text-secondary">· {{ [qrScanResult.sku, qrScanResult.location, conditionLabel(qrScanResult.condition)].filter(Boolean).join(' · ') }}</span></div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="qrScanResult.can_edit" type="button" class="rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary" @click="damageForm.item_id = qrScanResult.id; maintenanceMode = 'damage'; activeTab = 'maintenance'">{{ tx('club_inventory.buttons.report_damage', 'Schaden melden') }}</button>
                    <button type="button" class="rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary" @click="qrScanResult = null">{{ tx('club_inventory.buttons.close', 'Schließen') }}</button>
                </div>
            </div>
        </section>

        <p v-if="errorMessage" class="rounded-lg border border-error/30 bg-error/10 px-4 py-3 text-sm font-semibold text-readable-red" role="alert">{{ errorMessage }}</p>
        <p v-if="successMessage" class="rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm font-semibold text-readable-emerald" role="status">{{ successMessage }}</p>
        <p v-if="loading" class="surface-card p-6 text-sm text-secondary" role="status">{{ tx('auto.Wird geladen …', 'Wird geladen …') }}</p>

        <section v-else-if="['items', 'resources'].includes(activeTab)" class="grid gap-6" :class="inventory.can_create ? 'xl:grid-cols-[minmax(20rem,0.7fr)_minmax(0,1.3fr)]' : ''">
            <form v-if="inventory.can_create" class="surface-card h-fit space-y-4 p-5" @submit.prevent="saveItem">
                <div><h2 class="text-lg font-semibold text-primary">{{ activeTab === 'resources' ? (editingItemId ? tx('club_inventory.item_form.resource_edit_title', 'Ressource bearbeiten') : tx('club_inventory.item_form.resource_create_title', 'Ressource anlegen')) : (editingItemId ? tx('club_inventory.item_form.edit_title', 'Gegenstand bearbeiten') : tx('club_inventory.item_form.create_title', 'Gegenstand anlegen')) }}</h2><p class="mt-1 text-sm text-secondary">{{ activeTab === 'resources' ? tx('club_inventory.item_form.resource_hint', 'Neue Ressourcen sind zunächst nicht buchbar. Aktiviere die Buchung bewusst, sobald die Ressource bereit ist.') : tx('club_inventory.item_form.hint', 'Änderungen erscheinen direkt im Bestand.') }}</p></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2"><label for="inventory-name" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.name', 'Name') }}</label><input id="inventory-name" v-model="itemForm.name" required maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div v-if="activeTab === 'resources'" class="sm:col-span-2"><label for="inventory-resource-type" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.resource_type', 'Art der Ressource') }}</label><select id="inventory-resource-type" v-model="itemForm.resource_type" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option v-for="type in resourceTypes" :key="type" :value="type">{{ tx(`club_inventory.resource_type.${type}`, type) }}</option></select></div>
                    <div><label for="inventory-sku" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.sku', 'Inventarnummer') }}</label><input id="inventory-sku" v-model="itemForm.sku" maxlength="100" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div><label for="inventory-category" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.category', 'Kategorie') }}</label><input id="inventory-category" v-model="itemForm.category" maxlength="120" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div><label for="inventory-size" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.size', 'Größe') }}</label><input id="inventory-size" v-model="itemForm.size" maxlength="120" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div><label for="inventory-dimensions" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.dimensions', 'Maße') }}</label><input id="inventory-dimensions" v-model="itemForm.dimensions" maxlength="180" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div><label for="inventory-location" class="text-xs font-semibold uppercase text-secondary">{{ activeTab === 'resources' ? tx('club_inventory.labels.resource_location', 'Ort / Standort') : tx('club_inventory.labels.location', 'Lagerort') }}</label><input id="inventory-location" v-model="itemForm.location" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div v-if="activeTab === 'items'"><label for="inventory-quantity" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.quantity_total', 'Gesamtmenge') }}</label><input id="inventory-quantity" v-model.number="itemForm.quantity_total" type="number" min="1" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div v-if="activeTab === 'items'"><label for="inventory-condition" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.condition', 'Zustand') }}</label><select id="inventory-condition" v-model="itemForm.condition" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="new">{{ tx('club_inventory.condition.new', 'Neu') }}</option><option value="good">{{ tx('club_inventory.condition.good', 'Gut') }}</option><option value="worn">{{ tx('club_inventory.condition.worn', 'Gebraucht') }}</option><option value="damaged">{{ tx('club_inventory.condition.damaged', 'Beschädigt') }}</option></select></div>
                    <div><label for="inventory-status" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.status', 'Status') }}</label><select id="inventory-status" v-model="itemForm.status" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="active">{{ tx('club_inventory.item_status.active', 'Aktiv') }}</option><option value="maintenance">{{ tx('club_inventory.item_status.maintenance', 'In Wartung') }}</option><option value="retired">{{ tx('club_inventory.item_status.retired', 'Ausgemustert') }}</option></select></div>
                    <div><label for="inventory-department" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.department', 'Abteilung') }}</label><select id="inventory-department" v-model="itemForm.club_department_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="" :disabled="!selectedClub?.can_edit_inventory_globally">{{ tx('club_inventory.scope.club', 'Gesamter Verein') }}</option><option v-for="department in selectedClub?.departments || []" :key="department.id" :value="department.id">{{ department.name }}</option></select></div>
                    <div><label for="inventory-team" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.team', 'Mannschaft') }}</label><select id="inventory-team" v-model="itemForm.team_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="">{{ tx('club_inventory.scope.no_team', 'Keine Mannschaft') }}</option><option v-for="team in availableTeams" :key="team.id" :value="team.id">{{ team.name }}</option></select></div>
                </div>
                <div><label for="inventory-description" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.description', 'Beschreibung') }}</label><textarea id="inventory-description" v-model="itemForm.description" rows="3" maxlength="2000" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></textarea></div>
                <label class="flex items-start gap-2 rounded-lg border border-border bg-bg p-3 text-sm text-primary"><input v-model="itemForm.is_loanable" type="checkbox" class="mt-1"><span>{{ activeTab === 'resources' ? tx('club_inventory.item_form.resource_bookable', 'Für Buchungen freigeben') : tx('club_inventory.item_form.loanable', 'Zur Ausleihe freigeben') }}<span class="block text-xs text-secondary">{{ activeTab === 'resources' ? tx('club_inventory.item_form.resource_bookable_hint', 'Ohne Aktivierung bleibt die Ressource sichtbar, kann aber von niemandem gebucht werden.') : tx('club_inventory.item_form.loanable_hint', 'Ohne Freigabe bleibt der Gegenstand im Inventar, kann aber nicht ausgeliehen werden.') }}</span></span></label>
                <label v-if="itemForm.is_loanable" class="flex items-start gap-2 rounded-lg border border-border bg-bg p-3 text-sm text-primary"><input v-model="itemForm.requires_approval" type="checkbox" class="mt-1"><span>{{ activeTab === 'resources' ? tx('club_inventory.item_form.resource_approval', 'Buchung muss freigegeben werden') : tx('club_inventory.item_form.approval', 'Ausleihe muss freigegeben werden') }}<span class="block text-xs text-secondary">{{ activeTab === 'resources' ? tx('club_inventory.item_form.resource_approval_hint', 'Eine berechtigte Person prüft die Reservierung vor der Bestätigung.') : tx('club_inventory.item_form.approval_hint', 'Der Bestand wird erst bei Freigabe reserviert.') }}</span></span></label>
                <div class="flex flex-wrap justify-end gap-2"><button v-if="editingItemId" type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="resetItemForm">{{ tx('club_inventory.buttons.cancel', 'Abbrechen') }}</button><button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="Boolean(saving)">{{ saving === 'item' ? tx('club_inventory.buttons.saving', 'Wird gespeichert …') : tx('club_inventory.buttons.save', 'Speichern') }}</button></div>
            </form>
            <div class="space-y-4"><div v-if="!visibleItems.length" class="surface-card p-8 text-center text-sm text-secondary">{{ activeTab === 'resources' ? tx('club_inventory.empty.resources', 'Noch keine buchbaren Ressourcen vorhanden.') : tx('club_inventory.empty.items', 'Noch kein Inventar vorhanden.') }}</div><article v-for="item in visibleItems" :key="item.id" class="surface-card p-5"><div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between"><div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold text-primary">{{ item.name }}</h2><span class="rounded-full bg-inputBg px-2 py-1 text-xs font-semibold text-secondary">{{ isResource(item) ? tx(`club_inventory.resource_type.${item.resource_type}`, item.resource_type) : conditionLabel(item.condition) }}</span><span v-if="item.pending_request" class="rounded-full border border-air-blue/40 bg-air-blue/10 px-2 py-1 text-xs font-semibold text-readable-accent">{{ tx('club_inventory.request_sent', 'Anfrage gesendet') }}</span></div><p class="mt-1 text-sm text-secondary">{{ [item.sku, item.category, item.location].filter(Boolean).join(' · ') || tx('club_inventory.no_details', 'Ohne Zusatzangaben') }}</p><p v-if="item.description" class="mt-2 text-sm text-secondary">{{ item.description }}</p></div><div v-if="!isResource(item)" class="text-left sm:text-right"><p class="text-2xl font-bold" :class="item.quantity_available ? 'text-readable-emerald' : 'text-readable-red'">{{ item.quantity_available }} / {{ item.quantity_total }}</p><p class="text-xs text-secondary">{{ tx('club_inventory.available', 'verfügbar') }}</p></div></div><div class="mt-4 flex flex-wrap gap-2"><button v-if="item.can_edit" type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary" @click="editItem(item)">{{ tx('club_inventory.buttons.edit', 'Bearbeiten') }}</button><button v-if="!isResource(item) && item.qr_svg_data_uri" type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary" @click="qrItem = item">{{ tx('club_inventory.buttons.qr_code', 'QR-Code') }}</button><button v-if="!isResource(item) && item.can_checkout && !item.pending_request" type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary disabled:opacity-50" :disabled="!item.quantity_available || item.status !== 'active'" @click="checkoutForm.item_id = item.id; activeTab = 'loans'">{{ inventory.can_manage ? tx('club_inventory.buttons.checkout', 'Ausgeben') : tx('club_inventory.buttons.request_checkout', 'Ausleihe anfragen') }}</button><button v-if="isResource(item) && item.can_checkout" type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="item.status !== 'active'" @click="resourceBookingForm.item_id = item.id; activeTab = 'loans'">{{ tx('club_inventory.buttons.book_resource', 'Zeitraum buchen') }}</button><button v-if="item.pending_request" type="button" class="rounded-lg border border-air-blue/40 px-3 py-2 text-sm font-semibold text-readable-accent" @click="editRequest(item)">{{ tx('club_inventory.buttons.update_request', 'Anfrage anpassen') }}</button><button v-if="item.pending_request" type="button" class="rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red" :disabled="Boolean(saving)" @click="cancelRequest(item)">{{ tx('club_inventory.buttons.cancel_request', 'Zurückziehen') }}</button><button v-if="item.can_edit" type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary" @click="maintenanceForm.item_id = item.id; activeTab = 'maintenance'">{{ tx('club_inventory.buttons.report_maintenance', 'Wartung melden') }}</button><button v-if="item.can_delete" type="button" class="rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red" :disabled="Boolean(saving)" @click="deleteItem(item)">{{ tx('club_inventory.buttons.delete', 'Löschen') }}</button></div><ClubMetadataSubjectEditor v-if="inventory.can_manage_metadata && item.can_edit" class="mt-3" :club-id="selectedClub.id" subject-type="inventory_item" :subject-id="item.id" :subject-label="item.name" /></article></div>
            <div v-if="activeTab === 'items' && inventoryItems.length" class="xl:col-span-2">
                <h2 class="text-base font-semibold text-primary">{{ tx('club_inventory.damage_year_title', 'Schadensmeldungen im laufenden Jahr') }}</h2>
                <div class="mt-2 divide-y divide-border border-y border-border">
                    <div v-for="item in inventoryItems" :key="`damage-${item.id}`" class="flex items-center justify-between gap-3 py-2 text-sm">
                        <span class="min-w-0 truncate text-primary">{{ item.name }}<span v-if="item.category || item.size" class="text-secondary"> · {{ [item.category, item.size].filter(Boolean).join(' · ') }}</span><span v-if="item.is_loanable === false" class="text-secondary"> · {{ tx('club_inventory.inventory_only', 'Nur Inventar') }}</span></span>
                        <span class="shrink-0 font-semibold text-primary">{{ item.damage_reports_this_year || 0 }}</span>
                    </div>
                </div>
            </div>
        </section>

        <section v-else-if="activeTab === 'loans'" class="grid gap-6 xl:grid-cols-[minmax(20rem,0.7fr)_minmax(0,1.3fr)]">
            <form v-if="bookableResources.length" class="surface-card h-fit space-y-4 p-5" @submit.prevent="bookResource"><div><h2 class="text-lg font-semibold text-primary">{{ tx('club_inventory.booking.title', 'Ressource buchen') }}</h2><p class="mt-1 text-sm text-secondary">{{ tx('club_inventory.booking.hint', 'Hallen, Plätze und Räume verbindlich reservieren.') }}</p></div><label class="block text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.booking.resource', 'Ressource') }}<select v-model="resourceBookingForm.item_id" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="" disabled>{{ tx('club_inventory.select', 'Bitte wählen') }}</option><option v-for="item in bookableResources" :key="item.id" :value="item.id">{{ item.name }}</option></select></label><div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-1"><label class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.booking.start', 'Beginn') }}<input v-model="resourceBookingForm.starts_at" type="datetime-local" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></label><label class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.booking.end', 'Ende') }}<input v-model="resourceBookingForm.due_at" type="datetime-local" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></label></div><label class="block text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.booking.purpose', 'Zweck') }}<input v-model="resourceBookingForm.notes" required maxlength="2000" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary" :placeholder="tx('club_inventory.booking.purpose_example', 'z. B. Training U15')"></label><button class="w-full rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="Boolean(saving)">{{ tx('club_inventory.booking.submit', 'Verbindlich buchen') }}</button></form>
            <form v-if="checkoutItems.length" class="surface-card h-fit space-y-4 p-5" @submit.prevent="checkoutItem"><h2 class="text-lg font-semibold text-primary">{{ inventory.can_manage ? tx('club_inventory.checkout_title', 'Material ausgeben') : tx('club_inventory.request_title', 'Ausleihe anfragen') }}</h2><div><label for="loan-item" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.item', 'Gegenstand') }}</label><select id="loan-item" v-model="checkoutForm.item_id" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="" disabled>{{ tx('club_inventory.select', 'Bitte wählen') }}</option><option v-for="item in checkoutItems" :key="item.id" :value="item.id" :disabled="!item.quantity_available || item.status !== 'active'">{{ item.name }} ({{ tx('club_inventory.free_count', '{available} frei', { available: item.quantity_available }) }})</option></select></div><div v-if="inventory.can_manage"><label for="loan-member" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.member', 'Mitglied') }}</label><select id="loan-member" v-model="checkoutForm.borrower_id" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="" disabled>{{ tx('club_inventory.select', 'Bitte wählen') }}</option><option v-for="member in selectedClub?.members || []" :key="member.id" :value="member.id">{{ member.name }}</option></select></div><p v-else class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-secondary">{{ tx('club_inventory.self_checkout_hint', 'Die Ausleihe wird für dein angemeldetes Mitgliedskonto angefragt.') }}</p><div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-1"><div><label for="loan-quantity" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.quantity', 'Menge') }}</label><input id="loan-quantity" v-model.number="checkoutForm.quantity" type="number" min="1" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div><div><label for="loan-due" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.due_at', 'Rückgabe bis') }}</label><input id="loan-due" v-model="checkoutForm.due_at" type="datetime-local" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div></div><div><label for="loan-notes" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.notes', 'Notiz') }}</label><textarea id="loan-notes" v-model="checkoutForm.notes" rows="2" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></textarea></div><button class="w-full rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="Boolean(saving)">{{ inventory.can_manage ? tx('club_inventory.buttons.save_checkout', 'Ausleihe speichern') : tx('club_inventory.buttons.request_checkout', 'Ausleihe anfragen') }}</button></form>
            <div class="space-y-3"><div v-if="!inventory.loans.length" class="surface-card p-8 text-center text-sm text-secondary">{{ tx('club_inventory.empty.loans', 'Noch keine Ausleihen vorhanden.') }}</div><article v-for="loan in inventory.loans" :key="loan.id" class="surface-card p-4"><div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div><h2 class="font-semibold text-primary">{{ loan.item?.name }}</h2><p class="mt-1 text-sm text-secondary">{{ loan.borrower?.name || loan.borrower_name_snapshot || loan.external_renter_name || '-' }} · {{ loan.quantity }} {{ tx('club_inventory.piece', 'Stück') }} · <template v-if="loan.starts_at">{{ formatDateTime(loan.starts_at) }} – {{ formatDateTime(loan.due_at) }}</template><template v-else>{{ tx('club_inventory.return', 'Rückgabe') }} {{ formatDate(loan.due_at) }}</template></p></div><span class="self-start rounded-full bg-inputBg px-2.5 py-1 text-xs font-semibold text-secondary">{{ loanStatusLabel(loan.status) }}</span><span v-if="isLoanOverdue(loan)" class="self-start rounded-full border border-error/40 bg-error/10 px-2.5 py-1 text-xs font-semibold text-readable-red">{{ tx('club_inventory.overdue', 'Überfällig') }}</span></div><div v-if="['pending', 'active'].includes(loan.status)" class="mt-4 flex flex-wrap gap-2"><button v-if="loan.status === 'pending' && loan.can_approve" type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary" :disabled="Boolean(saving)" @click="loanAction(loan, 'approve')">{{ tx('club_inventory.buttons.approve', 'Freigeben') }}</button><button v-if="loan.status === 'pending' && loan.can_approve" type="button" class="rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red" :disabled="Boolean(saving)" @click="loanAction(loan, 'reject')">{{ tx('club_inventory.buttons.reject', 'Ablehnen') }}</button><button v-if="loan.status === 'active' && loan.can_return" type="button" class="rounded-lg border border-success/40 px-3 py-2 text-sm font-semibold text-readable-emerald" :disabled="Boolean(saving)" @click="loanAction(loan, 'return')">{{ tx('club_inventory.buttons.record_return', 'Rückgabe buchen') }}</button></div><section v-if="['active', 'returned'].includes(loan.status)" class="mt-4 border-t border-border pt-4"><h3 class="text-sm font-semibold text-primary">{{ tx('club_inventory.coordination.title', 'Abholung abstimmen') }}</h3><p class="mt-1 text-xs text-secondary">{{ tx('club_inventory.coordination.hint', 'Klärt hier Abholung, Treffpunkt oder einen passenden Termin.') }}</p><div v-if="loan.comments?.length" class="mt-3 space-y-2"><div v-for="comment in loan.comments" :key="comment.id" class="rounded-lg bg-inputBg p-3"><div class="flex justify-between gap-3 text-xs text-secondary"><strong class="text-primary">{{ comment.user?.name }}</strong><span>{{ formatDateTime(comment.created_at) }}</span></div><p class="mt-1 whitespace-pre-wrap text-sm text-primary">{{ comment.message }}</p></div></div><p v-else class="mt-3 text-sm text-secondary">{{ tx('club_inventory.coordination.empty', 'Noch keine Nachricht zur Übergabe.') }}</p><form v-if="loan.status === 'active'" class="mt-3 flex flex-col gap-2 sm:flex-row" @submit.prevent="addLoanComment(loan)"><label :for="`loan-comment-${loan.id}`" class="sr-only">{{ tx('club_inventory.coordination.message', 'Nachricht') }}</label><textarea :id="`loan-comment-${loan.id}`" v-model="loanCommentDrafts[loan.id]" rows="2" maxlength="2000" required class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tx('club_inventory.coordination.placeholder', 'z. B. Du kannst den Ball heute ab 18 Uhr am Vereinsheim abholen.')"></textarea><button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="Boolean(saving)">{{ tx('club_inventory.coordination.send', 'Senden') }}</button></form></section></article></div>
            <div v-for="loan in inventory.loans.filter((entry) => entry.can_confirm_return)" :key="`return-${loan.id}`" class="surface-card border border-warning/40 p-4 xl:col-start-2"><p class="font-semibold text-primary">{{ tx('club_inventory.return_pending_title', 'Rückgabe wartet auf Bestätigung') }}</p><p class="mt-1 text-sm text-secondary">{{ loan.borrower?.name || loan.borrower_name_snapshot || loan.external_renter_name || '-' }} · {{ loan.item?.name }}</p><button type="button" class="mt-3 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary" :disabled="Boolean(saving)" @click="loanAction(loan, 'return')">{{ tx('club_inventory.buttons.confirm_return', 'Rückgabe bestätigen') }}</button></div>
        </section>

        <section v-else class="grid gap-6 xl:grid-cols-[minmax(20rem,0.7fr)_minmax(0,1.3fr)]">
            <form v-if="editableItems.length" class="surface-card h-fit space-y-4 p-5" @submit.prevent="createMaintenance">
                <div class="flex gap-2">
                    <button type="button" class="flex-1 rounded-lg border px-3 py-2 text-sm font-semibold" :class="maintenanceMode === 'maintenance' ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-secondary'" @click="maintenanceMode = 'maintenance'">{{ tx('club_inventory.maintenance_title', 'Wartung melden') }}</button>
                    <button type="button" class="flex-1 rounded-lg border px-3 py-2 text-sm font-semibold" :class="maintenanceMode === 'damage' ? 'border-error bg-error/15 text-readable-red' : 'border-border text-secondary'" @click="maintenanceMode = 'damage'">{{ tx('club_inventory.buttons.report_damage', 'Schaden melden') }}</button>
                </div>
                <template v-if="maintenanceMode === 'maintenance'">
                    <div><label for="maintenance-item" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.item', 'Gegenstand') }}</label><select id="maintenance-item" v-model="maintenanceForm.item_id" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="" disabled>{{ tx('club_inventory.select', 'Bitte wählen') }}</option><option v-for="item in editableItems" :key="item.id" :value="item.id">{{ item.name }}</option></select></div>
                    <div><label for="maintenance-title" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.maintenance_title', 'Problem/Aufgabe') }}</label><input id="maintenance-title" v-model="maintenanceForm.title" required maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div><label for="maintenance-description" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.description', 'Beschreibung') }}</label><textarea id="maintenance-description" v-model="maintenanceForm.description" rows="3" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></textarea></div>
                    <div><label for="maintenance-cost" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.cost', 'Kosten') }}</label><input id="maintenance-cost" v-model="maintenanceForm.cost" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <button class="w-full rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="Boolean(saving)">{{ tx('club_inventory.buttons.create_maintenance', 'Wartungsfall anlegen') }}</button>
                </template>
                <template v-else>
                    <div><label for="damage-item" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.item', 'Gegenstand') }}</label><select id="damage-item" v-model="damageForm.item_id" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="" disabled>{{ tx('club_inventory.select', 'Bitte wählen') }}</option><option v-for="item in editableItems" :key="item.id" :value="item.id">{{ item.name }}</option></select></div>
                    <div><label for="damage-title" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.damage_title', 'Schadensbeschreibung (Kurz)') }}</label><input id="damage-title" v-model="damageForm.title" required maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label for="damage-severity" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.severity', 'Schweregrad') }}</label><select id="damage-severity" v-model="damageForm.severity" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="minor">{{ tx('club_inventory.severity.minor', 'Leicht') }}</option><option value="major">{{ tx('club_inventory.severity.major', 'Erheblich') }}</option><option value="critical">{{ tx('club_inventory.severity.critical', 'Kritisch / Sicherheitsrelevant') }}</option></select></div>
                        <div><label for="damage-impact" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.booking_impact', 'Auswirkung') }}</label><select id="damage-impact" v-model="damageForm.booking_impact" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"><option value="none">{{ tx('club_inventory.impact.none', 'Keine Sperre') }}</option><option value="warning">{{ tx('club_inventory.impact.warning', 'Warnhinweis') }}</option><option value="partial_block">{{ tx('club_inventory.impact.partial_block', 'Teilsperre') }}</option><option value="full_block">{{ tx('club_inventory.impact.full_block', 'Vollsperre') }}</option></select></div>
                    </div>
                    <div v-if="['partial_block', 'full_block'].includes(damageForm.booking_impact)" class="grid gap-3 sm:grid-cols-2">
                        <div><label for="damage-starts" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.booking.start', 'Sperre ab') }}</label><input id="damage-starts" v-model="damageForm.starts_at" type="datetime-local" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                        <div><label for="damage-ends" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.booking.end', 'Sperre bis') }}</label><input id="damage-ends" v-model="damageForm.ends_at" type="datetime-local" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    </div>
                    <div><label for="damage-cost" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.estimated_cost', 'Geschätzte Kosten (€)') }}</label><input id="damage-cost" v-model="damageForm.estimated_cost" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></div>
                    <div><label for="damage-description" class="text-xs font-semibold uppercase text-secondary">{{ tx('club_inventory.labels.description', 'Details') }}</label><textarea id="damage-description" v-model="damageForm.description" rows="2" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"></textarea></div>
                    <button class="w-full rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60" :disabled="Boolean(saving)">{{ tx('club_inventory.buttons.submit_damage', 'Schaden melden') }}</button>
                </template>
            </form>
            <div class="space-y-3"><div v-if="!inventory.maintenance.length" class="surface-card p-8 text-center text-sm text-secondary">{{ tx('club_inventory.empty.maintenance', 'Keine Wartungsfälle vorhanden.') }}</div><article v-for="record in inventory.maintenance" :key="record.id" class="surface-card p-4"><div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div><div class="flex flex-wrap items-center gap-2"><h2 class="font-semibold text-primary">{{ record.title }}</h2><span v-if="record.type === 'damage'" class="rounded-full border border-error/40 bg-error/10 px-2 py-0.5 text-xs font-semibold text-readable-red">{{ tx('club_inventory.damage_badge', 'Schaden') }}</span><span v-if="record.blocks_resource" class="rounded-full border border-warning/40 bg-warning/10 px-2 py-0.5 text-xs font-semibold text-readable-amber">{{ tx('club_inventory.blocked_badge', 'Gesperrt') }}</span></div><p class="mt-1 text-sm text-secondary">{{ record.item?.name }}<template v-if="record.description"> · {{ record.description }}</template></p></div><span class="self-start rounded-full bg-inputBg px-2.5 py-1 text-xs font-semibold text-secondary">{{ maintenanceStatusLabel(record.status) }}</span></div><div class="mt-4 flex flex-wrap gap-2"><button v-if="record.status !== 'completed'" type="button" class="rounded-lg border border-success/40 px-3 py-2 text-sm font-semibold text-readable-emerald" :disabled="Boolean(saving)" @click="completeMaintenance(record)">{{ tx('club_inventory.buttons.complete_maintenance', 'Als erledigt markieren') }}</button><button v-if="record.status !== 'completed' && inventory.can_create_procurement" type="button" class="rounded-lg border border-air-blue/40 px-3 py-2 text-sm font-semibold text-readable-accent" :disabled="Boolean(saving)" @click="createProcurementFromMaintenance(record)">{{ tx('club_inventory.buttons.request_replacement', 'Ersatz beschaffen') }}</button></div></article></div>
        </section>

        <div v-if="qrItem" class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 p-4" role="dialog" aria-modal="true" :aria-label="tx('club_inventory.qr.dialog_label', 'QR-Code für {name}', { name: qrItem.name })" @click.self="qrItem = null"><div class="w-full max-w-sm rounded-xl bg-card p-5 text-center shadow-xl"><h2 class="text-lg font-semibold text-primary">{{ qrItem.name }}</h2><p class="mt-1 text-sm text-secondary">{{ tx('club_inventory.qr.hint', 'QR-Code am Gegenstand anbringen') }}</p><img v-if="qrItem.qr_svg_data_uri" :src="qrItem.qr_svg_data_uri" :alt="tx('club_inventory.qr.image_alt', 'Inventar-QR-Code für {name}', { name: qrItem.name })" width="256" height="256" class="mx-auto mt-4 aspect-square w-full max-w-64 rounded-lg bg-white p-3"><p v-else class="mt-4 rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-sm font-semibold text-readable-amber">{{ tx('club_inventory.qr.revoked', 'Dieser QR-Code ist widerrufen.') }}</p><div v-if="qrItem.can_edit" class="mt-4 grid gap-2 sm:grid-cols-2"><button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:opacity-60" :disabled="Boolean(saving)" @click="qrAction(qrItem, 'reissue')">{{ tx('club_inventory.buttons.qr_reissue', 'Neu ausstellen') }}</button><button type="button" class="rounded-lg border border-error/40 px-4 py-2 text-sm font-semibold text-readable-red disabled:opacity-60" :disabled="Boolean(saving) || Boolean(qrItem.qr_revoked_at)" @click="qrAction(qrItem, 'revoke')">{{ tx('club_inventory.buttons.qr_revoke', 'Widerrufen') }}</button></div><button type="button" class="mt-4 rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="qrItem = null">{{ tx('club_inventory.buttons.close', 'Schließen') }}</button></div></div>
    </div>
</template>
