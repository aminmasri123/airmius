<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import translations from '@/i18n/clubFinanceWorkspaceLocalization.json'
import SearchableSelect from '@/Components/SearchableSelect.vue'
import { normalizeLocalizedDecimal } from '@/utils/localizedNumber.js'

const props = defineProps({ club: { type: Object, required: true }, prepayment: Boolean, accounts: { type: Array, default: () => [] } })
const emit = defineEmits(['recorded', 'cancel'])
const { locale } = useI18n()
const text = key => translations[locale.value.split('-')[0]]?.[key] || key
const type = ref('member')
const donor = ref('')
const name = ref('')
const email = ref('')
const address = ref('')
const amount = ref('')
const method = ref('cash')
const account = ref(null)
const choices = computed(() => props.accounts.filter(a => a.is_active !== false && !a.team_id && a.type === (method.value === 'cash' ? 'cash' : 'bank')))
watch(method, () => { account.value = null })
const today = new Date().toLocaleDateString('sv-SE')
const paidAt = ref(today)
const reference = ref('')
const notes = ref('')
const saving = ref(false)
const error = ref('')
const groups = computed(() => [
    ['member', text('Internes Mitglied')],
    ['external_member', text('Externes Mitglied')],
    ['partner', text('Partner')],
    ['sponsor', text('Sponsor')],
    ['other', text('Andere Person / Organisation')],
])
const activeMemberIds = computed(() => new Set((props.club.members || []).filter(m => m.pivot?.membership_status === 'active').map(m => Number(m.id))))
const options = computed(() => (props.club.donor_options || []).filter(option => option.type === type.value && (!props.prepayment || activeMemberIds.value.has(Number(option.id))))
    .map(option => ({ ...option, label: option.name + (option.email ? ` - ${option.email}` : '') })))
watch(type, () => { donor.value = ''; error.value = '' })

async function save() {
    if (saving.value) return
    const normalizedAmount = normalizeLocalizedDecimal(amount.value)
    if (normalizedAmount === null || normalizedAmount <= 0 || !/^[0-9]{1,6}([.,][0-9]{1,2})?$/.test(amount.value.trim())) {
        error.value = text('Bitte einen gültigen Betrag eingeben.')
        return
    }
    saving.value = true
    error.value = ''
    try {
        const fields = { member: 'user_id', external_member: 'club_external_member_id', partner: 'club_business_partner_id', sponsor: 'sponsor_id' }
        const payload = {
            ...(props.prepayment ? {} : { donor_type: type.value }), club_money_account_id: account.value, amount: normalizedAmount.toFixed(2), method: method.value,
            paid_at: paidAt.value, reference: reference.value || null, notes: notes.value || null,
            ...(type.value === 'other'
                ? { donor_name: name.value.trim(), donor_email: email.value.trim() || null, donor_address: address.value.trim() || null }
                : { [fields[type.value]]: Number(donor.value.split(':').pop()) || null }),
        }
        const response = await window.axios.post(`/api/v1/clubs/${props.club.id}/${props.prepayment ? 'prepayments' : 'donations'}`, payload)
        emit('recorded', response.data)
    } catch (failure) {
        const errors = failure.response?.data?.errors
        error.value = errors ? Object.values(errors).flat().join(' ') : text('Die Aktion konnte nicht abgeschlossen werden.')
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <form class="mt-5 space-y-4 border-t border-border pt-5" @submit.prevent="save">
        <h3 class="text-lg font-semibold text-primary">{{ text(prepayment ? 'Vorauszahlung erfassen' : 'Spende erfassen') }}</h3>
        <div class="grid gap-4 md:grid-cols-2">
            <label v-if="!prepayment" class="text-sm text-primary">{{ text('Spendergruppe') }}
                <select v-model="type" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                    <option v-for="[value, label] in groups" :key="value" :value="value">{{ label }}</option>
                </select>
            </label>
            <div v-if="type !== 'other'" class="text-sm text-primary">
                <label for="donation-donor">{{ text(prepayment ? 'Mitglied' : 'Spender') }}</label>
                <SearchableSelect v-model="donor" :options="options" label-key="label" value-key="key" input-id="donation-donor" :allow-custom="false" :placeholder="text(prepayment ? 'Mitglied suchen' : 'Spender suchen')" :empty-text="text('Keine passenden Einträge.')" />
            </div>
            <template v-else>
                <label class="text-sm text-primary">{{ text('Name') }}<input v-model="name" required maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></label>
                <label class="text-sm text-primary">{{ text('E-Mail (optional)') }}<input v-model="email" type="email" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></label>
                <label class="text-sm text-primary">{{ text('Adresse (optional)') }}<textarea v-model="address" maxlength="1000" rows="2" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></textarea></label>
            </template>
            <label class="text-sm text-primary">{{ text('Betrag in EUR') }}<input v-model="amount" required inputmode="decimal" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></label>
            <label class="text-sm text-primary">{{ text('Zahlungsart') }}<select v-model="method" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"><option value="cash">{{ text('Bar') }}</option><option value="bank_transfer">{{ text('Überweisung') }}</option></select></label>
            <label v-if="choices.length" class="min-w-0 text-sm text-primary">{{ text('Kasse / Konto') }}
                <select v-model="account" :required="choices.length > 1" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2">
                    <option :value="null" :disabled="choices.length > 1">{{ text(choices.length > 1 ? 'Auswählen' : 'Automatische Zuordnung') }}</option>
                    <option v-for="a in choices" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
            </label>
            <label class="text-sm text-primary">{{ text('Erhalten am') }}<input v-model="paidAt" required type="date" :max="today" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></label>
            <label class="text-sm text-primary">{{ text('Referenz (optional)') }}<input v-model="reference" maxlength="255" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></label>
            <label class="text-sm text-primary md:col-span-2">{{ text('Notiz (optional)') }}<textarea v-model="notes" maxlength="2000" rows="2" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2"></textarea></label>
        </div>
        <p v-if="error" class="text-sm font-semibold text-readable-red" role="alert">{{ error }}</p>
        <div class="flex justify-end gap-3">
            <button type="button" :disabled="saving" class="rounded-lg border border-border px-4 py-2 text-primary" @click="emit('cancel')">{{ text('Abbrechen') }}</button>
            <button type="submit" :disabled="saving || (type !== 'other' && !donor)" class="rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary disabled:opacity-50"><i class="las la-save" aria-hidden="true"></i> {{ saving ? text('Wird gespeichert…') : text('Speichern') }}</button>
        </div>
    </form>
</template>
