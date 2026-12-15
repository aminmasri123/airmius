<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({ clubId: Number, memberId: Number, external: Boolean })
const { locale } = useI18n()
const messages = {
    de: ["Qualifikationen","Neue Qualifikation","Titel","Gültig ab","Gültig bis","Speichern","Abbrechen","Bearbeiten","Abgelaufen","Nur für die Mitgliederverwaltung sichtbar.","Keine Qualifikationen hinterlegt.","Laden fehlgeschlagen. Erneut versuchen","Speichern fehlgeschlagen. Bitte die Daten prüfen.","Das Ende liegt vor dem Beginn."],
    en: ["Qualifications","New qualification","Title","Valid from","Valid through","Save","Cancel","Edit","Expired","Visible to membership administrators only.","No qualifications yet.","Unable to load. Retry","Could not save. Check the details.","The end date precedes the start date."],
    fr: ["Qualifications","Nouvelle qualification","Titre","Valide à partir du","Valide jusqu’au","Enregistrer","Annuler","Modifier","Expirée","Visible uniquement par les responsables des adhésions.","Aucune qualification.","Échec du chargement. Réessayer","Échec de l’enregistrement. Vérifiez la saisie.","La date de fin précède le début."],
    ar: ["المؤهلات","مؤهل جديد","العنوان","صالح من","صالح حتى","حفظ","إلغاء","تعديل","منتهي الصلاحية","مرئي لإدارة العضوية فقط.","لا توجد مؤهلات.","تعذر التحميل. إعادة المحاولة","تعذر الحفظ. تحقق من البيانات.","تاريخ الانتهاء يسبق تاريخ البدء."],
}
const label = computed(() => messages[locale.value] || messages.en)
const target = computed(() => ({ [props.external ? 'external_member_id' : 'user_id']: props.memberId }))
const entries = ref(null)
const working = ref(false)
const failed = ref(false)
const form = ref(null)
const error = ref('')
async function load() {
    if (working.value || entries.value) return
    failed.value = false
    working.value = true
    try {
        const { data } = await window.axios.get(route('api.v1.clubs.member-qualifications.index', props.clubId), { params: target.value })
        entries.value = data.data.qualifications
    } catch {
        failed.value = true
    } finally {
        working.value = false
    }
}
function edit(row) {
    error.value = ''
    form.value = { id: row?.id, title: row?.title || '', valid_from: row?.valid_from || '', valid_until: row?.valid_until || '' }
}
async function save() {
    if (working.value || !form.value?.title.trim()) return
    const { id, title, valid_from, valid_until } = form.value
    if (valid_from && valid_until && valid_until < valid_from) {
        error.value = label.value[13]
        return
    }
    error.value = ''
    working.value = true
    try {
        const body = { ...target.value, title: title.trim(), valid_from: valid_from || null, valid_until: valid_until || null,
            type: 'qualification', proof_status: 'not_required', visibility: 'membership_admins' }
        const { data } = id
            ? await window.axios.put(route('api.v1.clubs.member-qualifications.update', [props.clubId, id]), body)
            : await window.axios.post(route('api.v1.clubs.member-qualifications.store', props.clubId), body)
        entries.value = [data.data, ...entries.value.filter(item => item.id !== data.data.id)]
        form.value = null
    } catch {
        error.value = label.value[12]
    } finally {
        working.value = false
    }
}
// Never replace a reviewed proof or change its visibility using the simple editor.
const editable = row => row.type === 'qualification' && row.proof_status === 'not_required' &&
    row.visibility === 'membership_admins' && !row.is_sensitive && !row.license_number && !row.issuer && !row.remind_on
const format = date => date ? new Date(date + 'T12:00:00').toLocaleDateString(locale.value) : '–'
</script>

<template>
    <details class="mt-3 rounded-lg border border-border p-3 text-sm text-primary" @toggle="$event.target.open && load()">
        <summary class="cursor-pointer font-semibold">{{ label[0] }}</summary>
        <button v-if="failed" class="mt-2 text-readable-red underline" type="button" @click="load">{{ label[11] }}</button>
        <progress v-else-if="working && !entries" :aria-label="label[0]" class="mt-2 max-w-full" />
        <div v-if="entries" class="mt-2 space-y-3">
            <p v-if="!entries.length" class="text-secondary">{{ label[10] }}</p>
            <div v-for="row in entries" :key="row.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-bg p-2">
                <div class="min-w-0 break-words">
                    <strong>{{ row.title }}</strong>
                    <p v-if="row.valid_from || row.valid_until">{{ format(row.valid_from) }} – {{ format(row.valid_until) }}</p>
                    <span v-if="row.is_expired" class="text-readable-red">{{ label[8] }}</span>
                </div>
                <button v-if="!form && editable(row)" type="button" class="px-2 py-2 underline" @click="edit(row)">{{ label[7] }}</button>
            </div>
            <button v-if="!form" type="button" class="rounded-lg border border-border px-3 py-2 font-semibold" @click="edit(null)">{{ label[1] }}</button>
            <form v-else class="grid gap-3 md:grid-cols-3" @submit.prevent="save">
                <p class="text-secondary md:col-span-3">{{ label[9] }}</p>
                <label>{{ label[2] }}<input v-model.trim="form.title" class="mt-1 w-full rounded-lg border-border bg-inputBg" required maxlength="160" /></label>
                <label>{{ label[3] }}<input v-model="form.valid_from" class="mt-1 w-full rounded-lg border-border bg-inputBg" type="date" /></label>
                <label>{{ label[4] }}<input v-model="form.valid_until" class="mt-1 w-full rounded-lg border-border bg-inputBg" type="date" /></label>
                <p v-if="error" role="alert" class="text-readable-red md:col-span-3">{{ error }}</p>
                <div class="flex flex-wrap gap-2 md:col-span-3">
                    <button class="rounded-lg bg-buttonPrimary px-3 py-2 text-buttonTextPrimary disabled:opacity-50" :disabled="working || !form.title.trim()">{{ label[5] }}</button>
                    <button type="button" class="px-3 py-2" :disabled="working" @click="form = null">{{ label[6] }}</button>
                </div>
            </form>
        </div>
    </details>
</template>
