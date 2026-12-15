<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import axios from 'axios'
import Modal from '@/Components/Modal.vue'

const labels = {
    de: {
        title: 'Kursqualität prüfen',
        search: 'Kurse suchen',
        searchButton: 'Suchen',
        empty: 'Keine Kurse gefunden',
        review: 'Zur Prüfung',
        draft: 'Entwurf',
        published: 'Veröffentlicht',
        archived: 'Archiviert',
        pending: 'Ausstehend',
        approved: 'Freigegeben',
        changes_requested: 'Überarbeitung nötig',
        rejected: 'Abgelehnt',
        quality: 'Qualitätsstatus',
        publication: 'Veröffentlichung',
        note: 'Prüfnotiz',
        featured: 'Hervorheben',
        action: 'Prüfen',
        cancel: 'Abbrechen',
        save: 'Speichern',
        saving: 'Wird gespeichert …',
        saved: 'Qualitätsstatus gespeichert.',
        previous: 'Vorherige Seite',
        next: 'Nächste Seite',
        retry: 'Erneut versuchen',
        error: 'Anfrage fehlgeschlagen. Bitte erneut versuchen.',
        denied: 'Kein Zugriff',
        hint: 'Die Entscheidung ändert die Veröffentlichung nicht. Die Kursleitung kann die Notiz lesen.',
    },
    en: {
        title: 'Course quality review',
        search: 'Search courses',
        searchButton: 'Search',
        empty: 'No courses found',
        review: 'In review',
        draft: 'Draft',
        published: 'Published',
        archived: 'Archived',
        pending: 'Pending',
        approved: 'Approved',
        changes_requested: 'Changes requested',
        rejected: 'Rejected',
        quality: 'Quality status',
        publication: 'Publication',
        note: 'Review note',
        featured: 'Featured',
        action: 'Review',
        cancel: 'Cancel',
        save: 'Save',
        saving: 'Saving...',
        saved: 'Course quality status saved.',
        previous: 'Previous page',
        next: 'Next page',
        retry: 'Retry',
        error: 'Could not complete the request. Please try again.',
        denied: 'Access denied',
        hint: 'This decision does not change publication. The instructor can read the note.',
    },
    fr: {
        title: 'Évaluer la qualité des cours',
        search: 'Rechercher des cours',
        searchButton: 'Rechercher',
        empty: 'Aucun cours trouvé',
        review: 'En cours de vérification',
        draft: 'Brouillon',
        published: 'Publié',
        archived: 'Archivé',
        pending: 'En attente',
        approved: 'Approuvé',
        changes_requested: 'Modifications demandées',
        rejected: 'Refusé',
        quality: 'État de la qualité',
        publication: 'Publication',
        note: 'Note de vérification',
        featured: 'Mettre en avant',
        action: 'Vérifier',
        cancel: 'Annuler',
        save: 'Enregistrer',
        saving: 'Enregistrement…',
        saved: 'État de la qualité enregistré.',
        previous: 'Page précédente',
        next: 'Page suivante',
        retry: 'Réessayer',
        error: 'Échec de la demande. Veuillez réessayer.',
        denied: 'Accès refusé',
        hint: 'La décision ne modifie pas la publication. Le responsable du cours peut lire la note.',
    },
    ar: {
        title: 'مراجعة جودة الدورات',
        search: 'البحث عن الدورات',
        searchButton: 'بحث',
        empty: 'لم يتم العثور على دورات',
        review: 'قيد المراجعة',
        draft: 'مسودة',
        published: 'منشور',
        archived: 'مؤرشف',
        pending: 'قيد الانتظار',
        approved: 'تمت الموافقة',
        changes_requested: 'مطلوب تعديلات',
        rejected: 'مرفوض',
        quality: 'حالة الجودة',
        publication: 'النشر',
        note: 'ملاحظة المراجعة',
        featured: 'تمييز الدورة',
        action: 'مراجعة',
        cancel: 'إلغاء',
        save: 'حفظ',
        saving: 'جارٍ الحفظ…',
        saved: 'تم حفظ حالة الجودة.',
        previous: 'الصفحة السابقة',
        next: 'الصفحة التالية',
        retry: 'إعادة المحاولة',
        error: 'تعذّر إكمال الطلب. حاول مرة أخرى.',
        denied: 'الوصول مرفوض',
        hint: 'لا يغيّر هذا القرار حالة النشر. يمكن للمدرّب قراءة الملاحظة.',
    },
}
const { locale } = useI18n()
const copy = computed(() => labels[locale.value] || labels.en)
const states = ['pending', 'approved', 'changes_requested', 'rejected']
const search = ref('')
const query = ref('')
const results = ref(null)
const page = ref(1)
const busy = ref(false)
const failed = ref(false)
const denied = ref(false)
const saved = ref(false)
const review = ref(null)
const saving = ref(false)
const saveError = ref('')
const action = 'rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary disabled:opacity-50'
const secondary = 'rounded-lg border border-border px-4 py-2 font-semibold text-primary disabled:opacity-50'

function lostAccess(error) {
    if (![401, 403].includes(error.response?.status)) return false
    results.value = null
    review.value = null
    saved.value = false
    denied.value = true
    return true
}

async function load(number = 1, term = query.value) {
    if (busy.value || denied.value) return
    busy.value = true
    results.value = null
    failed.value = false
    page.value = number
    query.value = term
    try {
        const { data } = await axios.get('/api/v1/admin/learning/courses', { params: { q: term, page: number } })
        if (!Array.isArray(data?.data)) throw new Error()
        results.value = data
    } catch (error) {
        failed.value = !lostAccess(error)
    } finally {
        busy.value = false
    }
}

function open(course) {
    saved.value = false
    saveError.value = ''
    review.value = {
        course, status: course.quality_status || 'pending', note: course.quality_note || '',
        featured: Boolean(course.featured_at),
    }
}

async function submit() {
    if (saving.value || !review.value) return
    saving.value = true
    saveError.value = ''
    const { course, status, note, featured } = review.value
    try {
        const { data } = await axios.put('/admin/learning/courses/' + course.id + '/quality', {
            quality_status: status, quality_note: note, featured,
        })
        if (data?.data?.id !== course.id || data.data.quality_status !== status) throw new Error()
        review.value = null
        saved.value = true
        await load(page.value)
    } catch (error) {
        if (lostAccess(error)) return
        saveError.value = error.response?.data?.errors?.quality_note?.[0] || copy.value.error
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <details id="learning-quality" class="surface-card p-5"
        @toggle="$event.target.open && !results && load(page)">
        <summary class="cursor-pointer text-lg font-bold text-primary">{{ copy.title }}</summary>
        <p v-if="denied" role="alert" class="mt-3 text-readable-red">{{ copy.denied }}</p>
        <form v-else class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="saved = false; load(1, search.trim())">
            <label class="min-w-0 flex-1 text-sm font-medium text-primary">
                {{ copy.search }}
                <input v-model="search" dir="auto" type="search" maxlength="120" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary" />
            </label>
            <button type="submit" :class="action" :disabled="busy">{{ copy.searchButton }}</button>
        </form>
        <p v-if="saved" role="status" class="mt-3 text-readable-emerald">{{ copy.saved }}</p>
        <div v-if="failed" class="mt-3 space-y-3">
            <p role="alert" class="text-readable-red">{{ copy.error }}</p>
            <button type="button" :class="secondary" @click="load(page)">{{ copy.retry }}</button>
        </div>
        <div v-if="busy" role="status" class="mt-3">{{ copy.search }} …</div>
        <template v-if="results">
            <p v-if="!results.data.length" role="status" class="mt-3 text-secondary">{{ copy.empty }}</p>
            <article v-for="course in results.data" :key="course.id"
                class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border p-3">
                <div class="min-w-0 space-y-1 [overflow-wrap:anywhere]">
                    <h2 class="font-bold text-primary"><bdi>{{ course.title }}</bdi></h2>
                    <p class="text-sm text-secondary"><bdi>{{ course.tutor?.name }}</bdi></p>
                    <p class="text-sm">{{ copy.publication }} · {{ copy[course.status] }}</p>
                    <p class="text-sm font-bold">{{ copy.quality }} · {{ copy[course.quality_status || 'pending'] }}</p>
                    <p v-if="course.featured_at" class="text-sm text-readable-accent">{{ copy.featured }}</p>
                </div>
                <button type="button" :class="secondary" :aria-label="copy.action + ' · ' + course.title" @click="open(course)">
                    {{ copy.action }}
                </button>
            </article>
            <div v-if="results.last_page > 1" class="mt-3 flex flex-wrap items-center gap-2">
                <button type="button" :class="secondary" :disabled="page <= 1" @click="load(page - 1)">{{ copy.previous }}</button>
                <span>{{ page }} / {{ results.last_page }}</span>
                <button type="button" :class="secondary" :disabled="!results.next_page_url" @click="load(page + 1)">{{ copy.next }}</button>
            </div>
        </template>
    </details>

    <Modal :show="Boolean(review)" :closeable="!saving" aria-labelledby="quality-title" @close="review = null">
        <form v-if="review" id="quality-form" class="space-y-4 p-5 text-primary" data-feedback-success="silent" @submit.prevent="submit">
            <h2 id="quality-title" class="pe-12 text-lg font-bold [overflow-wrap:anywhere]"><bdi>{{ review.course.title }}</bdi></h2>
            <p v-if="review.course.description" class="whitespace-pre-line text-sm [overflow-wrap:anywhere]"><bdi>{{ review.course.description }}</bdi></p>
            <p class="text-sm text-secondary">{{ copy.publication }} · {{ copy[review.course.status] }}</p>
            <label class="block font-medium">
                {{ copy.quality }}
                <select v-model="review.status" :disabled="saving" class="mt-1 block w-full rounded-lg border-border bg-inputBg">
                    <option v-for="state in states" :key="state" :value="state">{{ copy[state] }}</option>
                </select>
            </label>
            <label class="block font-medium">
                {{ copy.note }}
                <textarea v-model="review.note" dir="auto" :disabled="saving" rows="4" maxlength="5000"
                    class="mt-1 block w-full rounded-lg border-border bg-inputBg"></textarea>
            </label>
            <p class="text-sm text-secondary">{{ copy.hint }}</p>
            <label class="flex items-center gap-2">
                <input v-model="review.featured" type="checkbox" :disabled="saving" />
                {{ copy.featured }}
            </label>
            <p v-if="saveError" role="alert" class="text-readable-red">{{ saveError }}</p>
            <div class="flex flex-wrap justify-end gap-3">
                <button type="button" :class="secondary" :disabled="saving" @click="review = null">{{ copy.cancel }}</button>
                <button type="submit" :class="action" :disabled="saving">{{ saving ? copy.saving : copy.save }}</button>
            </div>
        </form>
    </Modal>
</template>
