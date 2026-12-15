<script setup>
import axios from 'axios'
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    field: { type: String, required: true },
    endpoint: { type: String, required: true },
    modelValue: [Number, String],
    initial: Object,
    labelText: String,
    clubId: [Number, String],
    userId: [Number, String],
    error: String,
})
const emit = defineEmits(['update:modelValue', 'selected'])
const { locale } = useI18n()
const messages = {
    de: {
        club_id: 'Verein', user_id: 'Zahler', invoice_id: 'Rechnung (optional)', owner_user_id: 'Verantwortlich',
        search: 'Suchen', clear: 'Auswahl entfernen', previous: 'Zurück', next: 'Weiter',
        empty: 'Keine Treffer', error: 'Suche fehlgeschlagen. Bitte erneut suchen.', wait: 'Suche läuft …',
        context: 'Zuerst Verein und Zahler wählen.', users: 'Name oder E-Mail', clubs: 'Vereinsname', invoices: 'Nummer oder Titel',
    },
    en: {
        club_id: 'Club', user_id: 'Payer', invoice_id: 'Invoice (optional)', owner_user_id: 'Person responsible',
        search: 'Search', clear: 'Clear selection', previous: 'Previous', next: 'Next',
        empty: 'No matches', error: 'Search failed. Please try again.', wait: 'Searching …',
        context: 'Select a club and payer first.', users: 'Name or email', clubs: 'Club name', invoices: 'Number or title',
    },
    fr: {
        club_id: 'Club', user_id: 'Payeur', invoice_id: 'Facture (facultative)', owner_user_id: 'Responsable',
        search: 'Rechercher', clear: 'Retirer la sélection', previous: 'Précédent', next: 'Suivant',
        empty: 'Aucun résultat', error: 'Échec de la recherche. Veuillez réessayer.', wait: 'Recherche en cours …',
        context: 'Sélectionnez le club et le payeur.', users: 'Nom ou e-mail', clubs: 'Nom du club', invoices: 'Numéro ou titre',
    },
    ar: {
        club_id: 'النادي', user_id: 'الدافع', invoice_id: 'الفاتورة (اختياري)', owner_user_id: 'المسؤول',
        search: 'بحث', clear: 'إلغاء الاختيار', previous: 'السابق', next: 'التالي',
        empty: 'لا توجد نتائج', error: 'تعذر البحث. يرجى المحاولة مرة أخرى.', wait: 'جارٍ البحث …',
        context: 'اختر النادي والدافع أولاً.', users: 'الاسم أو البريد الإلكتروني', clubs: 'اسم النادي', invoices: 'الرقم أو العنوان',
    },
}
const copy = computed(() => messages[locale.value] || messages.en)
const kind = computed(() => ({ club_id: 'clubs', invoice_id: 'invoices' })[props.field] || 'users')
const disabled = computed(() => kind.value === 'invoices' && (!props.clubId || !props.userId))
const selected = ref(props.initial)
const query = ref('')
const results = ref(null)
const pending = ref(false)
const failed = ref(false)
let current
const label = row => {
    if (kind.value === 'invoices') {
        const amount = new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }).format(row.amount)
        return [row.number || '#' + row.id, row.title, amount].filter(Boolean).join(' · ')
    }
    return [row.name, row.email, '#' + row.id].filter(Boolean).join(' · ')
}

function resetResults() {
    current?.abort()
    results.value = null
    failed.value = false
    pending.value = false
}
function choose(record) {
    selected.value = record
    emit('update:modelValue', record?.id || '')
    emit('selected', record)
    query.value = ''
    resetResults()
}
watch(() => props.modelValue, id => {
    if (!id) {
        selected.value = null
        query.value = ''
        resetResults()
    }
})
watch(() => [props.clubId, props.userId], () => choose(null))
onBeforeUnmount(resetResults)

async function search(page = 1) {
    if (disabled.value) return
    resetResults()
    const controller = current = new AbortController()
    pending.value = true
    try {
        const { data } = await axios.get(props.endpoint, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
            params: { lookup: kind.value, q: query.value.trim(), page, club_id: props.clubId, user_id: props.userId },
        })
        if (!Array.isArray(data?.data) || !data.meta) throw new Error('Invalid lookup')
        if (!controller.signal.aborted) results.value = data
    } catch {
        if (!controller.signal.aborted) failed.value = true
    } finally {
        if (!controller.signal.aborted) pending.value = false
    }
}
</script>

<template>
    <div class="min-w-0 space-y-2" :data-assignment="field">
        <label :for="'lookup-' + field" class="block text-sm font-semibold text-primary">{{ labelText || copy[field] }}</label>
        <div v-if="selected" class="rounded-lg border border-border p-2 text-sm text-primary">
            <p class="[overflow-wrap:anywhere]" dir="auto">{{ label(selected) }}</p>
            <button type="button" class="min-h-10 text-sm font-semibold text-readable-accent" @click="choose(null)">{{ copy.clear }}</button>
        </div>
        <p v-else-if="disabled" class="text-sm text-secondary">{{ copy.context }}</p>
        <template v-else>
            <div class="flex flex-wrap gap-2">
                <input :id="'lookup-' + field" v-model="query" type="search" maxlength="120" :placeholder="copy[kind]"
                    class="min-w-0 flex-1 basis-36 rounded-lg border-border bg-card text-primary"
                    @input="resetResults" @keydown.enter.prevent.stop="search()">
                <button type="button" class="min-h-10 rounded-lg border border-border px-3 text-sm font-semibold text-primary hover:bg-muted"
                    @click="search()">{{ copy.search }}</button>
            </div>
            <p v-if="pending || failed || results" role="status" class="text-sm text-secondary">
                {{ pending ? copy.wait : failed ? copy.error : results.meta.total || copy.empty }}
            </p>
            <template v-if="results?.data.length">
                <ul class="max-h-60 overflow-y-auto rounded-lg border border-border">
                    <li v-for="row in results.data" :key="row.id" class="border-b border-border last:border-0">
                        <button type="button" class="min-h-11 w-full p-2 text-start text-sm text-primary hover:bg-muted [overflow-wrap:anywhere]"
                            @click="choose(row)"><bdi>{{ label(row) }}</bdi></button>
                    </li>
                </ul>
                <div v-if="results.meta.last_page > 1" class="flex flex-wrap items-center justify-between gap-1 text-sm text-primary">
                    <button type="button" class="min-h-10 px-2 disabled:opacity-50" :disabled="results.meta.current_page <= 1"
                        @click="search(results.meta.current_page - 1)">{{ copy.previous }}</button>
                    <span>{{ results.meta.current_page }} / {{ results.meta.last_page }}</span>
                    <button type="button" class="min-h-10 px-2 disabled:opacity-50" :disabled="results.meta.current_page >= results.meta.last_page"
                        @click="search(results.meta.current_page + 1)">{{ copy.next }}</button>
                </div>
            </template>
        </template>
        <p v-if="error" role="alert" class="text-xs text-readable-red">{{ error }}</p>
    </div>
</template>
