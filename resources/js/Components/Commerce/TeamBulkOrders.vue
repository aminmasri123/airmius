<script setup>
import axios from 'axios'
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const { locale } = useI18n()
const copy = (de, en) => String(locale.value || 'de').startsWith('de') ? de : en
const orders = ref([])
const teams = ref([])
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')
const showCreate = ref(false)
const itemForms = reactive({})
const createForm = reactive({
    club_id: '',
    team_id: '',
    marketplace_product_id: '',
    title: '',
    order_deadline_at: '',
})

const endpoint = '/api/v1/commerce/team-bulk-orders'
const page = ref(1)
const lastPage = ref(1)
const managerClubs = ref([])
const teamwearProducts = ref([])
const selectionLoading = ref(false)
const selectionError = ref('')
const clubsError = ref('')
const selectionPageSize = 50
let selectionRequest
let clubRequest
let orderRequest

async function loadChoices(url, params, signal) {
    const rows = new Map()
    let last = 1
    for (let current = 1; current <= last; current++) {
        const { data } = await axios.get(url, {
            signal,
            params: { ...params, page: current, per_page: selectionPageSize },
        })
        if (!Array.isArray(data?.data) || Number(data.meta?.current_page ?? 1) !== current) {
            throw new Error('Invalid selection page')
        }
        const count = Number(data.meta?.last_page ?? 1)
        if (!Number.isSafeInteger(count) || count < 1) throw new Error('Invalid page count')
        last = current === 1 ? count : Math.min(last, count)
        for (const row of data.data) {
            if (params.club_id && Number(row.club_id) !== Number(params.club_id)) continue
            if (Number(row.id) > 0) rows.set(Number(row.id), row)
        }
    }
    return [...rows.values()]
}

const acceptedAt = (order, time) => {
    const deadline = Date.parse(order.order_deadline_at)
    if (order.status !== 'open' || !Number.isFinite(deadline) || deadline < time) return false
    return !order.order_window_starts_at || Date.parse(order.order_window_starts_at) <= time
}
const now = ref(Date.now())
let clock
let dismissNotice
watch(notice, (value) => {
    clearTimeout(dismissNotice)
    if (value) dismissNotice = setTimeout(() => { notice.value = '' }, 4000)
})
const scheduled = (order) => order.status === 'open' && Date.parse(order.order_window_starts_at) > now.value
const statusLabel = (order) => {
    if (acceptedAt(order, now.value)) return copy('Offen', 'Open')
    return scheduled(order)
        ? copy('Geplant', 'Scheduled')
        : copy('Beendet', 'Closed')
}

const money = (cents, currency = 'EUR') => new Intl.NumberFormat(
    String(locale.value || 'de'),
    { style: 'currency', currency: currency || 'EUR' },
).format(Number(cents || 0) / 100)

const dateTime = (value) => value
    ? new Intl.DateTimeFormat(String(locale.value || 'de'), { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : '-'

const messageFrom = (failure) => failure?.response?.data?.message
    || Object.values(failure?.response?.data?.errors || {}).flat().join(' ')
    || copy('Die Aktion konnte nicht abgeschlossen werden.', 'The action could not be completed.')

const ensureItemForm = (order) => {
    if (itemForms[order.id]) return itemForms[order.id]
    const item = order.viewer?.item || {}
    const personalization = item.personalization || {}
    itemForms[order.id] = reactive({
        quantity: item.quantity || 1,
        size: personalization.size || '',
        name: personalization.name || order.viewer?.defaults?.name || '',
        number: personalization.number || '',
        open: false,
    })
    return itemForms[order.id]
}

const loadOrders = async (target = page.value) => {
    orderRequest?.abort()
    const { signal } = orderRequest = new AbortController()
    loading.value = true
    error.value = ''
    try {
        const { data } = await axios.get(endpoint, { params: { per_page: 25, page: target }, signal })
        if (signal.aborted) return
        const last = Number(data.meta?.last_page || 1)
        if (target > last) return loadOrders(last)
        page.value = Number(data.meta?.current_page || 1)
        lastPage.value = last
        orders.value = data.data
        orders.value.forEach(ensureItemForm)
        now.value = Date.now()
    } catch (failure) {
        if (signal.aborted) return
        if ([401, 403].includes(failure.response?.status)) {
            orders.value = []
            managerClubs.value = []
            showCreate.value = false
            clubRequest?.abort()
            selectionRequest?.abort()
            Object.keys(itemForms).forEach(key => { delete itemForms[key] })
            Object.assign(createForm, { club_id: '', title: '', order_deadline_at: '' })
            page.value = lastPage.value = 1
        }
        error.value = messageFrom(failure)
    } finally {
        if (!signal.aborted) loading.value = false
    }
}

const loadClubs = async () => {
    clubRequest?.abort()
    const { signal } = clubRequest = new AbortController()
    clubsError.value = ''
    try {
        const clubs = await loadChoices(endpoint, { choices: 'clubs' }, signal)
        if (!signal.aborted) managerClubs.value = clubs.filter(club => club.can_manage_shop_products)
    } catch (failure) {
        if (!signal.aborted) clubsError.value = messageFrom(failure)
    }
}

const loadSelection = async () => {
    selectionRequest?.abort()
    const { signal } = selectionRequest = new AbortController()
    teams.value = []
    teamwearProducts.value = []
    createForm.team_id = ''
    createForm.marketplace_product_id = ''
    selectionError.value = ''
    error.value = ''
    const club_id = createForm.club_id
    selectionLoading.value = Boolean(club_id)
    if (!club_id) return
    try {
        const [teamRows, productRows] = await Promise.all([
            loadChoices('/api/v1/teams', { club_id, choices: 'labels' }, signal),
            loadChoices(endpoint, { club_id, choices: 'products' }, signal),
        ])
        if (!signal.aborted) {
            teams.value = teamRows
            teamwearProducts.value = productRows
        }
    } catch (failure) {
        if (!signal.aborted) selectionError.value = messageFrom(failure)
    } finally {
        if (!signal.aborted) selectionLoading.value = false
    }
}

watch(() => createForm.club_id, loadSelection, { flush: 'sync' })

const createOrder = async () => {
    if (busy.value || selectionLoading.value) return
    if (!managerClubs.value.some(club => club.id === createForm.club_id)
        || !teams.value.some(team => team.id === createForm.team_id)
        || !teamwearProducts.value.some(product => product.id === createForm.marketplace_product_id)
        || !createForm.order_deadline_at) {
        error.value = copy('Bitte Verein, Team, Produkt und Frist auswählen.', 'Please select club, team, product and deadline.')
        return
    }
    busy.value = true
    error.value = ''
    notice.value = ''
    try {
        await axios.post('/api/v1/commerce/team-bulk-orders', {
            ...createForm,
            club_id: Number(createForm.club_id),
            team_id: Number(createForm.team_id),
            marketplace_product_id: Number(createForm.marketplace_product_id),
            title: createForm.title || null,
            order_deadline_at: new Date(createForm.order_deadline_at).toISOString(),
        })
        notice.value = copy('Sammelauftrag wurde angelegt.', 'Bulk order created.')
        showCreate.value = false
        Object.assign(createForm, { club_id: '', title: '', order_deadline_at: '' })
        await loadOrders(1)
    } catch (failure) {
        error.value = messageFrom(failure)
    } finally {
        busy.value = false
    }
}

const saveItem = async (order) => {
    now.value = Date.now()
    if (busy.value || !acceptedAt(order, now.value)) return
    const form = ensureItemForm(order)
    busy.value = true
    error.value = ''
    notice.value = ''
    try {
        await axios.post(`/api/v1/commerce/team-bulk-orders/${order.id}/items`, {
            quantity: Number(form.quantity),
            personalization: {
                ...(form.size ? { size: form.size } : {}),
                ...(form.name ? { name: form.name } : {}),
                ...(form.number ? { number: form.number } : {}),
            },
        })
        notice.value = copy('Deine Position wurde gespeichert.', 'Your order line was saved.')
        form.open = false
        await loadOrders()
    } catch (failure) {
        error.value = messageFrom(failure)
    } finally {
        busy.value = false
    }
}

const exportSupplierData = async (order) => {
    busy.value = true
    error.value = ''
    try {
        const response = await axios.get(`/api/v1/commerce/team-bulk-orders/${order.id}/supplier-export`)
        const blob = new Blob([JSON.stringify(response.data?.data || {}, null, 2)], { type: 'application/json' })
        const url = URL.createObjectURL(blob)
        const anchor = document.createElement('a')
        anchor.href = url
        anchor.download = `sammelbestellung-${order.id}.json`
        anchor.click()
        URL.revokeObjectURL(url)
        notice.value = copy('Lieferantenexport wurde erstellt.', 'Supplier export created.')
    } catch (failure) {
        error.value = messageFrom(failure)
    } finally {
        busy.value = false
    }
}

onMounted(() => {
    loadOrders()
    loadClubs()
    clock = setInterval(() => { now.value = Date.now() }, 10000)
})
onBeforeUnmount(() => {
    clearInterval(clock)
    clearTimeout(dismissNotice)
    selectionRequest?.abort()
    clubRequest?.abort()
    orderRequest?.abort()
})
</script>

<template>
    <section class="surface-card overflow-hidden">
        <div class="border-b border-border p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase text-readable-accent">{{ copy('Teamwear', 'Teamwear') }}</p>
                    <h2 class="mt-1 text-2xl font-bold text-primary">{{ copy('Teamsammelbestellungen', 'Team bulk orders') }}</h2>
                    <p class="mt-2 max-w-3xl text-sm text-secondary">
                        {{ copy('Mitglieder erfassen Größe, Personalisierung und Menge bis zur Frist. Der beim Anlegen gespeicherte Preis bleibt unverändert.', 'Members submit size, personalization and quantity before the deadline. The price captured at creation remains unchanged.') }}
                    </p>
                </div>
                <button
                    v-if="managerClubs.length"
                    type="button"
                    class="rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-semibold text-buttonTextPrimary"
                    @click="showCreate = !showCreate"
                >
                    <i aria-hidden="true" class="las la-plus-circle mr-1"></i>
                    {{ copy('Sammelauftrag anlegen', 'Create bulk order') }}
                </button>
            </div>
        </div>

        <div v-if="showCreate" class="border-b border-border bg-bg p-5">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <label class="min-w-0 text-sm font-semibold text-primary">
                    {{ copy('Verein', 'Club') }}
                    <select v-model="createForm.club_id" :disabled="busy" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary">
                        <option value="">{{ copy('Bitte wählen', 'Select') }}</option>
                        <option v-for="club in managerClubs" :key="club.id" :value="club.id">{{ club.name }}</option>
                    </select>
                </label>
                <label class="min-w-0 text-sm font-semibold text-primary">
                    Team
                    <select v-model="createForm.team_id" :disabled="busy || !teams.length" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary">
                        <option value="">{{ copy('Bitte wählen', 'Select') }}</option>
                        <option v-for="team in teams" :key="team.id" :value="team.id">{{ team.name }}</option>
                    </select>
                </label>
                <label class="min-w-0 text-sm font-semibold text-primary">
                    {{ copy('Teamwear-Produkt', 'Teamwear product') }}
                    <select v-model="createForm.marketplace_product_id" :disabled="busy || !teamwearProducts.length" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary">
                        <option value="">{{ copy('Bitte wählen', 'Select') }}</option>
                        <option v-for="product in teamwearProducts" :key="product.id" :value="product.id">{{ product.title }}{{ product.sku ? ' · ' + product.sku : '' }}</option>
                    </select>
                </label>
                <label class="min-w-0 text-sm font-semibold text-primary">
                    {{ copy('Bestellfrist', 'Order deadline') }}
                    <input v-model="createForm.order_deadline_at" type="datetime-local" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary">
                </label>
            </div>
            <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                <label class="flex-1 text-sm font-semibold text-primary">
                    {{ copy('Titel (optional)', 'Title (optional)') }}
                    <input v-model="createForm.title" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary" maxlength="160">
                </label>
                <button type="button" class="rounded-lg bg-buttonPrimary px-5 py-3 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="busy || selectionLoading || !!selectionError" @click="createOrder">
                    {{ copy('Speichern', 'Save') }}
                </button>
            </div>
            <p v-if="selectionLoading" class="mt-3 text-sm text-secondary" role="status">{{ copy('Teams und Produkte werden geladen …', 'Loading teams and products …') }}</p>
            <div v-else-if="selectionError" role="alert" class="mt-3 text-sm text-readable-red">
                {{ selectionError }}
                <button type="button" class="underline" @click="loadSelection">{{ copy('Erneut versuchen', 'Try again') }}</button>
            </div>
            <p v-else-if="createForm.club_id && !teams.length" class="mt-3 text-sm text-secondary">{{ copy('Keine Teams verfügbar.', 'No teams available.') }}</p>
            <p v-else-if="createForm.club_id && !teamwearProducts.length" class="mt-3 rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-sm text-readable-amber">
                {{ copy('Für diesen Verein ist kein freigegebenes Teamwear-Produkt vorhanden.', 'No approved teamwear product exists for this club.') }}
            </p>
        </div>

        <div class="p-5">
            <div v-if="clubsError" class="mb-3 text-sm text-readable-red" role="alert">
                {{ clubsError }}
                <button type="button" class="underline" @click="loadClubs">{{ copy('Vereine erneut laden', 'Reload clubs') }}</button>
            </div>
            <nav v-if="lastPage > 1" :aria-label="copy('Sammelbestellungen', 'Bulk orders')" class="mb-4 flex flex-wrap items-center justify-between gap-2 text-sm text-primary">
                <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="busy || loading || page <= 1" @click="loadOrders(page - 1)">{{ copy('Zurück', 'Previous') }}</button>
                <span aria-live="polite">{{ page }} / {{ lastPage }}</span>
                <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="busy || loading || page >= lastPage" @click="loadOrders(page + 1)">{{ copy('Weiter', 'Next') }}</button>
            </nav>
            <p v-if="notice" class="mb-4 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm font-semibold text-readable-emerald" role="status">{{ notice }}</p>
            <p v-if="error" class="mb-4 rounded-lg border border-error/30 bg-error/10 px-4 py-3 text-sm font-semibold text-readable-red" role="alert">{{ error }}</p>
            <div v-if="loading" class="py-12 text-center text-secondary">{{ copy('Wird geladen...', 'Loading...') }}</div>
            <button v-else-if="!orders.length && error" type="button" class="text-sm text-primary underline" @click="loadOrders(); loadClubs()">{{ copy('Erneut versuchen', 'Try again') }}</button>
            <div v-else-if="!orders.length" class="rounded-lg border border-dashed border-border p-8 text-center text-secondary">
                {{ copy('Noch keine Sammelbestellung für deine Vereine oder Teams.', 'No bulk order for your clubs or teams yet.') }}
            </div>
            <div v-else class="grid gap-4 xl:grid-cols-2">
                <article v-for="order in orders" :key="order.id" class="rounded-lg border border-border bg-card p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="break-words text-lg font-bold text-primary">{{ order.title }}</h3>
                            <p class="mt-1 break-words text-sm text-secondary">{{ order.team?.name || 'Team' }} · {{ order.product?.title || order.supplier_reference }}</p>
                        </div>
                        <span class="rounded-full border border-border px-2.5 py-1 text-xs font-semibold" :class="acceptedAt(order, now) ? 'text-readable-emerald' : 'text-secondary'">
                            {{ statusLabel(order) }}
                        </span>
                    </div>
                    <div class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                        <p class="rounded-lg bg-bg p-3 text-secondary">{{ copy('Dein Stückpreis', 'Your unit price') }}<br><strong class="text-primary">{{ money(order.payable_unit_price_cents, order.currency) }}</strong></p>
                        <p class="rounded-lg bg-bg p-3 text-secondary">{{ copy('Frist', 'Deadline') }}<br><strong class="text-primary">{{ dateTime(order.order_deadline_at) }}</strong></p>
                    </div>
                    <div v-if="order.team_members_count" class="mt-3 rounded-lg bg-bg p-3">
                        <div class="flex items-center justify-between text-xs font-semibold text-secondary">
                            <span>{{ copy('Rückmeldungen im Team', 'Team responses') }}</span>
                            <span>{{ order.items_count ?? 0 }} / {{ order.team_members_count }} ({{ order.completion_percent ?? 0 }}%)</span>
                        </div>
                        <div class="mt-1.5 h-2 w-full overflow-hidden rounded-full bg-border" role="progressbar" :aria-valuenow="order.completion_percent ?? 0" aria-valuemin="0" aria-valuemax="100">
                            <div class="h-full rounded-full bg-buttonPrimary transition-all" :style="{ width: `${order.completion_percent ?? 0}%` }"></div>
                        </div>
                    </div>
                    <p v-if="scheduled(order)" class="mt-3 text-sm text-secondary">
                        {{ copy('Bestellstart', 'Orders open') }} {{ dateTime(order.order_window_starts_at) }}
                    </p>
                    <p v-if="order.viewer?.item" class="mt-3 text-sm font-semibold text-readable-emerald">
                        {{ copy('Deine Position', 'Your line') }}: {{ order.viewer.item.quantity }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button
                            v-if="order.viewer?.is_team_member"
                            type="button"
                            class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                            :disabled="busy || !acceptedAt(order, now)"
                            @click="ensureItemForm(order).open = !ensureItemForm(order).open"
                        >
                            {{ order.viewer?.item ? copy('Position ändern', 'Edit line') : copy('Position erfassen', 'Add line') }}
                        </button>
                        <button v-if="order.viewer?.can_manage" type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary disabled:opacity-50" :disabled="busy" @click="exportSupplierData(order)">
                            <i aria-hidden="true" class="las la-download mr-1"></i>{{ copy('Lieferantenexport', 'Supplier export') }}
                        </button>
                    </div>
                    <div v-if="ensureItemForm(order).open" class="mt-4 grid gap-3 rounded-lg border border-border bg-bg p-4 sm:grid-cols-2">
                        <label class="min-w-0 text-sm font-semibold text-primary">{{ copy('Menge', 'Quantity') }}<input v-model.number="ensureItemForm(order).quantity" type="number" min="1" max="99" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary"></label>
                        <label class="min-w-0 text-sm font-semibold text-primary">{{ copy('Größe', 'Size') }}<input v-model="ensureItemForm(order).size" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary"></label>
                        <label class="min-w-0 text-sm font-semibold text-primary">{{ copy('Name (optional)', 'Name (optional)') }}<input v-model="ensureItemForm(order).name" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary"></label>
                        <label class="min-w-0 text-sm font-semibold text-primary">{{ copy('Nummer (optional)', 'Number (optional)') }}<input v-model="ensureItemForm(order).number" class="mt-1 min-w-0 w-full max-w-full rounded-lg border-border bg-inputBg text-primary"></label>
                        <p v-if="ensureItemForm(order).name || ensureItemForm(order).number" class="rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-xs text-readable-amber sm:col-span-2">
                            {{ copy('Hinweis: Personalisierte Artikel (z. B. mit Name oder Nummer) sind vom regulären Widerrufsrecht ausgeschlossen. Gesetzliche Gewährleistungsrechte bei Mängeln bleiben unberührt.', 'Note: Personalized items (e.g. with name or number) are excluded from standard withdrawal rights. Statutory warranty rights for defects remain unaffected.') }}
                        </p>
                        <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50 sm:col-span-2" :disabled="busy || !acceptedAt(order, now)" @click="saveItem(order)">{{ copy('Position speichern', 'Save line') }}</button>
                    </div>
                </article>
            </div>
        </div>
    </section>
</template>
