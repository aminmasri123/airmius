<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import Modal from '@/Components/Modal.vue'
import translations from '@/i18n/clubFinanceWorkspaceLocalization.json'
import { decimalToMinorUnits } from '@/utils/localizedNumber.js'

const props = defineProps({ clubId: { type: Number, required: true }, options: { type: Object, required: true } })
const { locale } = useI18n()
const c = key => translations[locale.value.split('-')[0]]?.[key] || key
const statusNames = {
    draft: 'Entwurf', ready: 'Bereit', submitted: 'Eingereicht', approved: 'Genehmigt',
    rejected: 'Abgelehnt', own_contribution_secured: 'Eigenanteil gesichert',
    paid_out: 'Ausgezahlt', closed: 'Abgeschlossen', withdrawn: 'Zurückgezogen',
}
const actions = {
    draft: 'Als Entwurf fortsetzen', ready: 'Als bereit markieren', submitted: 'Einreichen',
    approved: 'Genehmigen', rejected: 'Ablehnen', own_contribution_secured: 'Eigenanteil bestätigen',
    paid_out: 'Auszahlung erfassen', closed: 'Förderprogramm abschließen', withdrawn: 'Zurückziehen',
}
const amounts = { requested_amount: 'Beantragt', approved_amount: 'Bewilligt', own_contribution: 'Eigenanteil', paid_out_amount: 'Ausgezahlt' }
const transitionAmounts = {
    approved: ['approved_amount', 'Bewilligter Betrag (EUR)'],
    own_contribution_secured: ['own_contribution', 'Gesicherter Eigenanteil (EUR)'],
    paid_out: ['paid_out_amount', 'Ausgezahlter Betrag (EUR)'],
}
const dates = { submitted: ['submitted_on', 'Eingereicht am'], approved: ['approved_on', 'Genehmigt am'], paid_out: ['paid_out_on', 'Ausgezahlt am'] }
const contact = { name: 'Kontaktperson', role: 'Funktion der Kontaktperson', email: 'E-Mail der Kontaktperson', phone: 'Telefon der Kontaktperson' }
const application = { reference: 'Aktenzeichen', channel: 'Einreichungsweg' }
const currency = computed(() => new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }))
const endpoint = '/api/v1/clubs/' + props.clubId + '/funding-programs'
const data = ref(null)
const busy = ref(false)
const error = ref('')
const draft = ref(null)
const next = ref('')
const moneyFields = computed(() => next.value
    ? (transitionAmounts[next.value] ? [transitionAmounts[next.value]] : [])
    : [['requested_amount', 'Beantragter Betrag (EUR)'], ['own_contribution', 'Eigenanteil (EUR)']])
const failure = e => Object.values(e.response?.data?.errors || {}).flat().join(' ') || e.response?.data?.message || c('Die Aktion konnte nicht abgeschlossen werden.')
const input = 'mt-1 block w-full min-w-0 rounded-lg border-border bg-inputBg text-primary'
const primary = 'rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary disabled:opacity-50'
const secondary = 'rounded-lg border border-border px-3 py-2 font-semibold text-primary disabled:opacity-50'
let version = 0

async function load() {
    const current = ++version
    busy.value = true
    error.value = ''
    try {
        const response = await window.axios.get(endpoint)
        if (version === current) data.value = response.data.data
    } catch (e) {
        if (version === current) {
            data.value = null
            error.value = failure(e)
        }
    } finally {
        if (version === current) busy.value = false
    }
}
watch(() => props.options, load, { immediate: true })

function open(program = {}, target = '') {
    error.value = ''
    next.value = target
    const today = new Date()
    const date = dates[target]?.[0]
    draft.value = {
        id: program.id, program_name: program.program_name, provider_name: program.provider_name,
        club_year_period_id: program.club_year_period_id ?? null, responsible_user_id: program.responsible_user_id ?? null,
        deadline_on: program.deadline_on, internal_note: program.internal_note,
        contact_snapshot: { ...program.contact_snapshot }, application_snapshot: { ...program.application_snapshot },
        requested_amount: program.id ? (program.requested_amount_cents / 100).toFixed(2) : '',
        own_contribution: ((program.own_contribution_cents ?? 0) / 100).toFixed(2),
        approved_amount: ((program.requested_amount_cents ?? 0) / 100).toFixed(2),
        paid_out_amount: ((program.approved_amount_cents ?? 0) / 100).toFixed(2),
        ...(date ? { [date]: new Date(today.getTime() - today.getTimezoneOffset() * 60000).toISOString().slice(0, 10) } : {}),
    }
}

function cancel() {
    if (busy.value) return
    draft.value = null
    error.value = ''
}

async function save() {
    if (busy.value) return
    const { id, ...fields } = draft.value
    const date = dates[next.value]?.[0]
    const payload = next.value ? { status: next.value, ...(date ? { [date]: fields[date] } : {}) } : { ...fields }
    for (const key of Object.keys(amounts)) delete payload[key]
    for (const [key] of moneyFields.value) {
        const value = decimalToMinorUnits(fields[key])
        if (value === null || value < 0 || value > 999999999) {
            error.value = c('Bitte prüfe den Betrag.')
            return
        }
        payload[key + '_cents'] = value
    }
    busy.value = true
    error.value = ''
    try {
        if (id) await window.axios.put(endpoint + '/' + id + (next.value ? '/status' : ''), payload)
        else await window.axios.post(endpoint, payload)
        draft.value = null
        await load()
    } catch (e) {
        error.value = failure(e)
        busy.value = false
    }
}
</script>

<template>
    <div class="mt-4 space-y-3 text-sm" :aria-busy="busy">
        <p v-if="error && !draft" role="alert" class="text-readable-red">{{ error }}</p>
        <template v-if="data">
            <button v-if="data.can_manage" type="button" :class="primary" :disabled="busy" @click="open()">{{ c('Förderprogramm anlegen') }}</button>
            <p v-if="!data.programs.length" class="text-secondary">{{ c('Keine Förderprogramme vorhanden.') }}</p>
            <article v-for="p in data.programs" :key="p.id" class="space-y-3 rounded-xl border border-border p-4 [overflow-wrap:anywhere]">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h3 class="font-semibold text-primary">{{ p.program_name }}</h3>
                        <p class="text-secondary">{{ [p.provider_name, p.year_period_name, p.responsible_name].filter(Boolean).join(' · ') }}</p>
                    </div>
                    <span class="rounded-full border border-border px-3 py-1 text-xs font-semibold">{{ c(statusNames[p.status]) }}</span>
                </div>
                <dl class="flex flex-wrap gap-x-8 gap-y-2">
                    <div v-for="(label, field) in amounts" :key="field">
                        <dt class="text-xs text-secondary">{{ c(label) }}</dt>
                        <dd class="font-semibold tabular-nums">{{ currency.format(p[field + '_cents'] / 100) }}</dd>
                    </div>
                </dl>
                <div class="flex flex-wrap gap-x-5 gap-y-1 text-secondary">
                    <span v-if="p.deadline_on">{{ c('Frist') }} · {{ p.deadline_on }}</span>
                    <template v-for="[field, name] in dates" :key="field">
                        <span v-if="p[field]">{{ c(name) }} · {{ p[field] }}</span>
                    </template>
                </div>
                <div v-if="data.can_manage || data.can_approve" class="flex flex-wrap gap-2">
                    <button v-if="data.can_manage" type="button" :class="secondary" :disabled="busy" @click="open(p)">{{ c('Förderprogramm bearbeiten') }}</button>
                    <template v-if="data.can_approve">
                        <button v-for="target in p.allowed_transitions.filter(t => t !== p.status && actions[t])" :key="target"
                            type="button" :class="secondary" :disabled="busy" @click="open(p, target)">{{ c(actions[target]) }}</button>
                    </template>
                </div>
            </article>
        </template>
        <Modal :show="!!draft" max-width="2xl" @close="cancel">
            <form v-if="draft" class="max-h-[calc(100dvh-6rem)] space-y-4 overflow-y-auto rounded-lg bg-card p-5 text-sm" @submit.prevent="save">
                <h3 class="text-lg font-semibold">{{ c(next ? 'Förderstatus ändern' : draft.id ? 'Förderprogramm bearbeiten' : 'Förderprogramm anlegen') }}</h3>
                <p v-if="next" class="break-words">{{ draft.program_name }} · <strong>{{ c(statusNames[next]) }}</strong></p>
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    <template v-if="!next">
                        <label>{{ c('Förderprogramm') }}<input v-model.trim="draft.program_name" required maxlength="180" :class="input"></label>
                        <label>{{ c('Förderstelle') }}<input v-model.trim="draft.provider_name" required maxlength="180" :class="input"></label>
                        <label class="min-w-0">{{ c('Geschäftsjahr') }}
                            <select v-model="draft.club_year_period_id" :class="input">
                                <option :value="null">—</option>
                                <option v-for="period in data.periods" :key="period.id" :value="period.id">{{ period.name }}</option>
                            </select>
                        </label>
                        <label class="min-w-0">{{ c('Verantwortliche Person') }}
                            <select v-model="draft.responsible_user_id" :class="input">
                                <option :value="null">—</option>
                                <option v-for="member in data.members" :key="member.id" :value="member.id">{{ member.name }}</option>
                            </select>
                        </label>
                        <label>{{ c('Antragsfrist') }}<input v-model="draft.deadline_on" type="date" :class="input"></label>
                    </template>
                    <label v-if="dates[next]">{{ c(dates[next][1]) }}<input v-model="draft[dates[next][0]]" required type="date" :class="input"></label>
                    <label v-for="[field, name] in moneyFields" :key="field">{{ c(name) }}
                        <input v-model.trim="draft[field]" required inputmode="decimal" pattern="[0-9]{1,7}([.,][0-9]{1,2})?" :class="input">
                    </label>
                    <template v-if="!next">
                        <label v-for="(label, field) in contact" :key="field">{{ c(label) }}
                            <input v-model.trim="draft.contact_snapshot[field]" :type="field === 'email' ? 'email' : 'text'" :class="input">
                        </label>
                        <label v-for="(label, field) in application" :key="field">{{ c(label) }}<input v-model.trim="draft.application_snapshot[field]" :class="input"></label>
                        <label class="sm:col-span-2">{{ c('Interne Notiz') }}<textarea v-model.trim="draft.internal_note" maxlength="2000" :class="input" /></label>
                    </template>
                </div>
                <p v-if="error" role="alert" class="text-readable-red">{{ error }}</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" :disabled="busy" :class="secondary" @click="cancel">{{ c('Abbrechen') }}</button>
                    <button :disabled="busy" type="submit" :class="primary">{{ c(next ? actions[next] : 'Speichern') }}</button>
                </div>
            </form>
        </Modal>
    </div>
</template>
