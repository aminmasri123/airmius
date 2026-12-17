<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { Head, Link, usePage, useRemember } from '@inertiajs/vue3'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import challengeArabicLocalization from '@/i18n/challengeArabicLocalization.json'
import { useI18n } from 'vue-i18n'
import { confirmDialog } from '@/services/dialogService'
import { confirmationMissing, pendingSubmission, submissionRetryHint } from '@/utils/pendingSubmission'
import { formTextLimits } from '@/utils/formTextLimits'
import { useDraftLeave } from '@/composables/useDraftLeave'

defineOptions({ layout: AppLayout })

const props = defineProps({ initialInviteeId: { type: Number, default: null } })
const viewerId = usePage().props.auth?.user?.id
const { t, te, locale, mergeLocaleMessage } = useI18n({ useScope: 'global' })
// During sign-in the page can mount before the account's catalog finishes loading.
watch(locale, language => {
    if (language !== 'ar') return
    mergeLocaleMessage('ar', { challenges: {
        ...challengeArabicLocalization,
        filters: {},
        fields: { ...challengeArabicLocalization.fields, status: 'الحالة' },
        states: { ...challengeArabicLocalization.states, draft: 'مسودة' },
        actions: { ...challengeArabicLocalization.actions, edit: 'تعديل', delete: 'حذف' },
    } })
}, { immediate: true, flush: 'sync' })
const tx = (key, fallback) => te(key) ? t(key) : fallback

const progressMessages = {
    "de": {
        "title": "Fortschritt erfassen",
        "manual": "Teilnehmer tragen ihren Fortschritt selbst ein.",
        "existing": "Die bisherige Erfassungsart bleibt für diese Challenge erhalten."
    },
    "en": {
        "title": "Track progress",
        "manual": "Participants enter their own progress.",
        "existing": "This challenge keeps its existing tracking method."
    },
    "fr": {
        "title": "Suivi de la progression",
        "manual": "Les participants saisissent eux-mêmes leur progression.",
        "existing": "Cette activité conserve son mode de suivi actuel."
    },
    "ar": {
        "title": "تسجيل التقدم",
        "manual": "يسجّل المشاركون تقدّمهم بأنفسهم.",
        "existing": "يحتفظ هذا التحدي بطريقة التسجيل الحالية."
    }
}
const progressCopy = computed(() => progressMessages[locale.value.split('-')[0]] ?? progressMessages.en)

const loading = ref(true)
const saving = ref(false)
const error = ref('')
const challenges = ref([])
const notificationTarget = new URLSearchParams(window.location.search)
const targetChallenge = Number(notificationTarget.get('challenge_id'))
const targetComment = Number(notificationTarget.get('comment_id'))
const meta = ref({ sports: [], friends: [], clubs: [], teams: [], can_create_public: false })
const showCreate = ref(false)
const staleDraft = ref(false)
const reloadingDraft = ref(false)
const steps = ['basics', 'goal', 'schedule', 'audience']
const step = ref(0)
const furthestStep = ref(0)
const editor = ref(null)

const vTextLimit = formTextLimits(locale, () => feedback.value.title)

function goToStep(next) {
    if (saving.value || (next > step.value && !editor.value.reportValidity())) return
    if (next < step.value && !editor.value.checkValidity()) furthestStep.value = step.value
    step.value = next
    furthestStep.value = Math.max(next, furthestStep.value)
}

function submitStep() {
    if (saving.value) return
    if (step.value < steps.length - 1) goToStep(step.value + 1)
    else createChallenge()
}

const initialInviteApplied = ref(false)
const navigation = useRemember(reactive({ filter: 'public', page: 1, dates: {} }), 'Challenges:' + viewerId)
const listTranslations = {
    de: ['Vorherige Seite', 'Nächste Seite', 'Seite', 'Erneut versuchen', 'Kommentar senden'],
    en: ['Previous page', 'Next page', 'Page', 'Retry', 'Send comment'],
    fr: ['Page précédente', 'Page suivante', 'Page', 'Réessayer', 'Envoyer le commentaire'],
    ar: ['الصفحة السابقة', 'الصفحة التالية', 'الصفحة', 'إعادة المحاولة', 'إرسال التعليق'],
}
const listLabels = computed(() => listTranslations[locale.value.split('-')[0]] ?? listTranslations.en)
const listFailed = ref(false)
const filters = ref(null)
let listRequest = 0
const filter = computed({ get: () => navigation.filter, set: value => { navigation.filter = value } })
const expanded = ref(null)
const details = reactive({})
const createAttempt = pendingSubmission()
const createUnconfirmed = ref(false)
const commentAttempts = new Map()
const commentUnconfirmed = reactive({})
const retryHint = computed(() => submissionRetryHint(locale.value))

// Inserting the notice pushes the retry action behind the bottom navigation.
// Reveal it only when the notice appears, never on a background refresh.
const vRevealRetry = {
    mounted(notice) {
        notice.scrollIntoView({ block: 'center', behavior: 'instant' })
    },
}

const comments = reactive({})
const commentLists = {}
async function showLatestComment(id) {
    await nextTick()
    const list = commentLists[id]
    if (list) list.scrollTop = list.scrollHeight
}
const commentDrafts = reactive({})
const commenting = reactive({})
const dates = navigation.dates
const amounts = reactive({})
const checking = reactive({})
const checkinErrors = reactive({})
const refreshNeeded = reactive({})
const refreshLabel = computed(() => ({
    de: 'Fortschritt neu laden', en: 'Reload progress', fr: 'Actualiser la progression', ar: 'تحديث التقدم',
}[locale.value.split('-')[0]] || 'Reload progress'))
const savedMessage = computed(() => ({
    de: 'Gespeichert. Der Fortschritt konnte nicht geladen werden.',
    fr: 'Enregistré. Impossible de charger la progression.',
    ar: 'تم الحفظ. تعذّر تحميل التقدم.',
}[locale.value.split('-')[0]] || 'Saved. Progress could not be loaded.'))
const checkinLabels = {
    de: ['Datum', 'Speichern', 'Teilnahme beenden', 'Nur deine Teilnahme endet. Deine bisherigen Einträge bleiben erhalten.', 'Abbrechen'],
    en: ['Date', 'Save', 'Leave challenge', 'Only your participation ends. Your entries are retained.', 'Cancel'],
    fr: ['Date', 'Enregistrer', 'Quitter le défi', 'Seule ta participation prend fin. Tes saisies sont conservées.', 'Annuler'],
    ar: ['التاريخ', 'حفظ', 'مغادرة التحدي', 'ستنتهي مشاركتك فقط وستبقى سجلاتك محفوظة.', 'إلغاء'],
}
const labels = computed(() => checkinLabels[locale.value.split('-')[0]] || checkinLabels.en)

const today = new Date().toISOString().slice(0, 10)
const inThirtyDays = new Date(Date.now() + 29 * 86400000).toISOString().slice(0, 10)
const form = reactive({
    id: null,
    title: '', description: '', sport_id: '', visibility: 'invite_only', club_id: '', team_id: '',
    metric: 'steps', target_value: 10000, unit: t('challenges.units.steps'), frequency: 'daily', checkin_slots: ['anytime'], verification: 'manual',
    starts_on: today, ends_on: inThirtyDays, status: 'published', invitee_ids: [],
})

const original = ref(JSON.stringify(form))
const confirmLeave = useDraftLeave(() => showCreate.value && !createUnconfirmed.value
    && JSON.stringify(form) !== original.value, locale)
function openEditor() {
    original.value = JSON.stringify(form)
    showCreate.value = true
}

const metricLabels = computed(() => Object.fromEntries(['steps', 'distance_meters', 'duration_minutes', 'sessions', 'repetitions', 'calories', 'custom'].map((key) => [key, t(`challenges.metrics.${key}`)])))
const frequencyLabels = computed(() => Object.fromEntries(['daily', 'weekly', 'once'].map((key) => [key, t(`challenges.frequencies.${key}`)])))
const visibilityLabels = computed(() => Object.fromEntries(['public', 'official', 'club', 'team', 'invite_only'].map((key) => [key, t(`challenges.visibilities.${key}`)])))
const stateLabels = computed(() => Object.fromEntries(['draft', 'active', 'upcoming', 'finished', 'cancelled'].map((key) => [key, tx(`challenges.states.${key}`, key === 'draft' ? 'Entwurf' : key)])))
const unitDefaults = computed(() => ({ steps: t('challenges.units.steps'), distance_meters: 'm', duration_minutes: t('challenges.units.minutes'), sessions: t('challenges.units.sessions'), repetitions: t('challenges.units.repetitions'), calories: 'kcal', custom: '' }))
const filterOptions = computed(() => ['public', 'mine', 'invited', 'club_team'].map((key) => [key, t(`challenges.filters.${key}`)]))

const visibleChallenges = computed(() => challenges.value.filter((item) => {
    if (item.id === targetChallenge) return true
    if (filter.value === 'public') return ['public', 'official'].includes(item.visibility) && item.status !== 'draft'
    if (filter.value === 'mine') return Number(item.creator?.id) === Number(viewerId)
    if (filter.value === 'invited') return Number(item.creator?.id) !== Number(viewerId) && ['pending', 'accepted'].includes(item.my_participation?.status)
    return ['club', 'team'].includes(item.visibility) && !['pending', 'accepted'].includes(item.my_participation?.status) && Number(item.creator?.id) !== Number(viewerId)
}))
const creatableClubs = computed(() => (meta.value.clubs || []).filter((item) => item.can_create))
const creatableTeams = computed(() => (meta.value.teams || []).filter((item) => item.can_create))
const visibilityOptions = computed(() => ['invite_only', ...(creatableClubs.value.length ? ['club'] : []), ...(creatableTeams.value.length ? ['team'] : []), ...(meta.value.can_create_public === true ? ['public'] : []), ...(meta.value.can_create_official === true ? ['official'] : [])])

const feedback = computed(() => ({
    de: {
        401: 'Bitte melde dich erneut an.',
        403: 'Du hast für diese Aktion keine Berechtigung.',
        404: 'Diese Challenge ist nicht mehr verfügbar.',
        409: 'Die Challenge wurde inzwischen geändert. Dein Entwurf bleibt geöffnet.',
        422: 'Bitte prüfe deine Eingaben und ob die Challenge noch aktiv ist.',
        429: 'Bitte warte einen Moment und versuche es erneut.',
        offline: 'Keine Verbindung. Prüfe dein Netzwerk und versuche es erneut.',
        failed: 'Der Dienst ist gerade nicht verfügbar. Versuche es später erneut.',
        discard: 'Entwurf verwerfen und aktuelle Fassung laden',
        saving: 'Entwurf wird gespeichert …',
        title: 'Bitte gib einen Titel ein.',
    },
    en: {
        401: 'Please sign in again.',
        403: 'You do not have permission for this action.',
        404: 'This challenge is no longer available.',
        409: 'This challenge has changed. Your draft is still open.',
        422: 'Check your entries and whether the challenge is still active.',
        429: 'Please wait a moment and try again.',
        offline: 'No connection. Check your network and try again.',
        failed: 'The service is unavailable. Try again later.',
        discard: 'Discard draft and load latest version',
        saving: 'Saving draft …',
        title: 'Enter a title.',
    },
    fr: {
        401: 'Reconnecte-toi.',
        403: 'Tu n’as pas accès à cette action.',
        404: 'Ce défi n’est plus disponible.',
        409: 'Ce défi a été modifié. Ton brouillon reste ouvert.',
        422: 'Vérifie tes données et si le défi est toujours actif.',
        429: 'Patiente un instant puis réessaie.',
        offline: 'Pas de connexion. Vérifie ton réseau puis réessaie.',
        failed: 'Le service est indisponible. Réessaie plus tard.',
        discard: 'Abandonner le brouillon et charger la dernière version',
        saving: 'Enregistrement du brouillon …',
        title: 'Saisis un titre.',
    },
    ar: {
        401: 'يرجى تسجيل الدخول مجددًا.',
        403: 'ليس لديك إذن لتنفيذ هذا الإجراء.',
        404: 'هذا التحدي لم يعد متاحًا.',
        409: 'تم تعديل هذا التحدي. لا تزال مسودتك مفتوحة.',
        422: 'تحقق من بياناتك ومن أن التحدي لا يزال نشطًا.',
        429: 'انتظر قليلًا ثم حاول مجددًا.',
        offline: 'لا يوجد اتصال. تحقّق من الشبكة وحاول مجددًا.',
        failed: 'الخدمة غير متاحة حاليًا. حاول مجددًا لاحقًا.',
        discard: 'تجاهل المسودة وتحميل أحدث إصدار',
        saving: 'جارٍ حفظ المسودة …',
        title: 'أدخل عنوانًا.',
    },
}[locale.value.split('-')[0]]))
const apiError = exception => {
    const status = exception?.response?.status
    const message = feedback.value
    if (!message) return t('challenges.errors.action_failed')
    return message[status] || (status ? message.failed : message.offline)
}

function selectSection(section, page = 1) {
    const turningPage = navigation.page !== page && filter.value === section
    filter.value = section
    navigation.page = page
    expanded.value = null
    challenges.value = []
    meta.value.has_more = false
    load()
    if (turningPage) {
        filters.value?.querySelector('[aria-pressed="true"]')?.focus({ preventScroll: true })
        filters.value?.scrollIntoView({ block: 'nearest' })
    }
}

async function load() {
    const request = ++listRequest
    loading.value = true
    listFailed.value = false
    error.value = ''
    try {
        const response = await window.axios.get('/api/v1/challenges', {
            params: { section: filter.value, page: navigation.page || 1 },
        })
        if (request !== listRequest) return
        challenges.value = response.data.data || []
        meta.value = response.data.meta || meta.value
        if (!challenges.value.length && navigation.page > 1) {
            navigation.page = 1
            return load()
        }
        if (!initialInviteApplied.value && props.initialInviteeId && meta.value.friends?.some((friend) => Number(friend.id) === Number(props.initialInviteeId))) {
            form.invitee_ids = [Number(props.initialInviteeId)]
            if (!showCreate.value) openEditor()
            initialInviteApplied.value = true
        }
    } catch (exception) {
        if (request !== listRequest) return
        listFailed.value = true
        error.value = apiError(exception)
    } finally {
        if (request === listRequest) loading.value = false
    }
}

function resetForm() {
    staleDraft.value = false
    delete form.edit_version
    createAttempt.clear()
    createUnconfirmed.value = false
    step.value = 0
    furthestStep.value = 0
    Object.assign(form, { id: null, title: '', description: '', sport_id: '', visibility: 'invite_only', club_id: '', team_id: '', metric: 'steps', target_value: 10000, unit: t('challenges.units.steps'), frequency: 'daily', checkin_slots: ['anytime'], verification: 'manual', starts_on: today, ends_on: inThirtyDays, status: 'published', invitee_ids: [] })
}

function closeEditor() {
    if (saving.value || !confirmLeave()) return
    showCreate.value = false
    if (createUnconfirmed.value) selectSection('mine')
    resetForm()
}

function editChallenge(challenge, replaceStale = false) {
    if (saving.value || createUnconfirmed.value || (!replaceStale && !confirmLeave())) return
    step.value = 0
    furthestStep.value = 0
    staleDraft.value = false
    error.value = ''
    Object.assign(form, {
        id: challenge.id,
        edit_version: challenge.edit_version,
        title: challenge.title || '',
        description: challenge.description || '',
        sport_id: challenge.sport?.id || '',
        visibility: challenge.visibility || 'invite_only',
        club_id: challenge.club?.id || '',
        team_id: challenge.team?.id || '',
        metric: challenge.metric || 'steps',
        target_value: challenge.target_value || 1,
        unit: challenge.unit || '',
        frequency: challenge.frequency || 'daily',
        checkin_slots: challenge.checkin_slots?.length ? [...challenge.checkin_slots] : ['anytime'],
        verification: challenge.verification || 'manual',
        starts_on: challenge.starts_on || today,
        ends_on: challenge.ends_on || inThirtyDays,
        status: challenge.status || 'published',
        invitee_ids: (challenge.participants || []).filter((item) => item.status === 'pending').map((item) => Number(item.user?.id)).filter(Boolean),
    })
    openEditor()
}

async function reloadDraft() {
    if (reloadingDraft.value || !staleDraft.value) return
    const id = form.id
    reloadingDraft.value = true
    try {
        const { data } = await window.axios.get(`/api/v1/challenges/${id}`)
        if (form.id !== id || !staleDraft.value) return
        if (!data.data.can_edit) {
            error.value = feedback.value[403]
            return
        }
        challenges.value = challenges.value.map(item => item.id === id ? data.data : item)
        editChallenge(data.data, true)
    } catch (exception) {
        if (form.id === id && staleDraft.value) error.value = apiError(exception)
    } finally {
        reloadingDraft.value = false
    }
}

function metricChanged() {
    form.unit = unitDefaults.value[form.metric]
    if (form.metric === 'steps') form.target_value = 10000
    else if (form.metric === 'duration_minutes') form.target_value = 30
    else if (form.metric === 'distance_meters') form.target_value = 5000
    else form.target_value = 1
}

async function createChallenge() {
    if (saving.value || staleDraft.value) return
    saving.value = true
    error.value = ''
    try {
        const payload = {
            ...form,
            sport_id: form.sport_id || null,
            club_id: form.visibility === 'club' ? Number(form.club_id) : null,
            team_id: form.visibility === 'team' ? Number(form.team_id) : null,
            checkin_slots: form.frequency === 'daily' && form.checkin_slots.length ? form.checkin_slots : ['anytime'],
            invitee_ids: form.invitee_ids.map(Number),
        }
        if (form.id) await window.axios.put(`/api/v1/challenges/${form.id}`, payload, { formFeedback: false })
        else await window.axios.post('/api/v1/challenges', payload, {
            formFeedback: false,
            headers: { 'Idempotency-Key': createAttempt.forPayload(payload) },
        })
        filter.value = 'mine'
        navigation.page = 1
        expanded.value = null
        challenges.value = []
        showCreate.value = false
        resetForm()
        await load()
    } catch (exception) {
        staleDraft.value = !!form.id && exception?.response?.status === 409
        createUnconfirmed.value = !form.id && confirmationMissing(exception)
        if (!createUnconfirmed.value) error.value = apiError(exception)
    } finally {
        saving.value = false
    }
}

const acting = reactive({})
const actionLabels = {
    de: ['Die Challenge endet für alle. Bisherige Einträge bleiben erhalten.', 'Die Challenge und alle zugehörigen Einträge werden endgültig gelöscht.', 'Bitte wähle ein Datum innerhalb der Challenge bis einschließlich heute.'],
    en: ['The challenge ends for everyone. Existing entries are kept.', 'The challenge and all its entries will be permanently deleted.', 'Choose a date during the challenge up to and including today.'],
    fr: ['Le défi prend fin pour tous. Les saisies sont conservées.', 'Le défi et toutes ses saisies seront supprimés définitivement.', 'Choisis une date du défi jusqu’à aujourd’hui inclus.'],
    ar: ['ينتهي التحدي للجميع وتبقى السجلات السابقة.', 'سيُحذف التحدي وجميع سجلاته نهائيًا.', 'اختر تاريخًا ضمن فترة التحدي لا يتجاوز اليوم.'],
}
const confirmCopy = computed(() => actionLabels[locale.value.split('-')[0]] || actionLabels.en)

async function action(challenge, method, path, payload = {}) {
    const id = challenge.id
    if (acting[id] || checking[id]) return
    acting[id] = true
    error.value = ''
    try {
        if (path === '/cancel' || method === 'delete') {
            const deleting = method === 'delete'
            const label = t(deleting ? 'challenges.actions.delete' : 'challenges.actions.cancel')
            if (!await confirmDialog({ title: label, message: confirmCopy.value[deleting ? 1 : 0], confirmLabel: label, cancelLabel: labels.value[4], danger: true })) return
        }
        await window.axios({ method, url: `/api/v1/challenges/${id}${path}`, data: payload })
        await load()
        if (expanded.value !== id) return
        const current = challenges.value.find(item => item.id === id)
        if (!current) expanded.value = null
        else await openDetails(current, true)
    } catch (exception) {
        if ([403, 404, 422].includes(exception?.response?.status)) await load()
        error.value = apiError(exception)
    } finally {
        acting[id] = false
    }
}

let detailRequest = 0
const reading = ref(null)
async function openDetails(challenge, force = false) {
    const request = ++detailRequest
    const id = challenge.id
    if (expanded.value === id && !force) {
        expanded.value = null
        reading.value = null
        return
    }
    expanded.value = id
    reading.value = id
    delete details[id]
    delete comments[id]
    try {
        const response = await window.axios.get(`/api/v1/challenges/${id}`, { params: { comment_id: id === targetChallenge ? targetComment : undefined } })
        if (request !== detailRequest || expanded.value !== id) return
        const data = response.data.data
        Object.assign(challenge, data)
        details[id] = data
        comments[id] = data.comments || []
    } catch (exception) {
        if (request !== detailRequest || expanded.value !== id) return
        expanded.value = null
        if ([403, 404].includes(exception?.response?.status)) await load()
        error.value = apiError(exception)
    } finally {
        if (request === detailRequest) {
            reading.value = null
            await showLatestComment(id)
        }
    }
}

const selectedDate = c => dates[c.id] ?? c.checkin_today ?? today
const validDate = c => !!selectedDate(c) && selectedDate(c) >= c.starts_on && selectedDate(c) <= (c.checkin_today || today) && (!c.ends_on || selectedDate(c) <= c.ends_on)
function periodDate(c) {
    let day = selectedDate(c)
    if (c.frequency === 'once') day = c.starts_on
    if (c.frequency === 'weekly' && day) {
        const date = new Date(day + 'T00:00:00Z')
        date.setUTCDate(date.getUTCDate() - (date.getUTCDay() + 7 - (c.week_start || 1)) % 7)
        day = date.toISOString().slice(0, 10)
        if (day < c.starts_on) day = c.starts_on
    }
    return day
}
const amountKey = (c, slot) => [c.id, periodDate(c), slot].join(':')
const entry = (c, slot) => c.my_checkins?.find(item => item.date === periodDate(c) && (item.slot || 'anytime') === slot)
async function checkin(c, slot, form) {
    const day = selectedDate(c)
    if (acting[c.id] || checking[c.id] || refreshNeeded[c.id] || !validDate(c)) return
    const value = form ? Number(new FormData(form).get('amount')) : null
    const key = amountKey(c, slot)
    checking[c.id] = true
    checkinErrors[c.id] = ''
    try {
        await window.axios.put(`/api/v1/challenges/${c.id}/check-ins/${day}`, { slot, completed: !!form, value })
        delete amounts[key]
    } catch (exception) {
        checkinErrors[c.id] = apiError(exception)
        checking[c.id] = false
        return
    }
    await refreshProgress(c.id)
}

async function refreshProgress(id) {
    checking[id] = true
    checkinErrors[id] = ''
    try {
        const { data: { data } } = await window.axios.get(`/api/v1/challenges/${id}`)
        const current = challenges.value.find(item => item.id === id)
        if (current) Object.assign(current, data)
        if (expanded.value === id) {
            details[id] = data
            comments[id] = data.comments || []
        }
        refreshNeeded[id] = false
    } catch {
        refreshNeeded[id] = true
        checkinErrors[id] = savedMessage.value
    } finally {
        checking[id] = false
    }
}
async function leave(c) {
    if (await confirmDialog({ title: labels.value[2], message: labels.value[3], confirmLabel: labels.value[2], cancelLabel: labels.value[4], danger: true })) {
        await action(c, 'put', '/invitation', { status: 'declined' })
    }
}

async function addComment(challenge) {
    const content = String(commentDrafts[challenge.id] || '').trim()
    if (!content || commenting[challenge.id]) return
    commenting[challenge.id] = true
    error.value = ''
    try {
        const attempt = commentAttempts.get(challenge.id) ?? pendingSubmission()
        commentAttempts.set(challenge.id, attempt)
        const payload = { content }
        const response = await window.axios.post(`/api/v1/challenges/${challenge.id}/comments`, payload, {
            formFeedback: false,
            headers: { 'Idempotency-Key': attempt.forPayload(payload) },
        })
        commentAttempts.delete(challenge.id)
        delete commentUnconfirmed[challenge.id]
        commentDrafts[challenge.id] = ''
        if (response.headers?.['x-idempotent-replay'] && expanded.value === challenge.id) {
            await openDetails(challenge, true)
            return
        }
        const previous = comments[challenge.id] || []
        if (!response.data.data.id || !previous.some(item => item.id === response.data.data.id)) {
            comments[challenge.id] = [...previous, response.data.data]
            challenge.comments_count = Number(challenge.comments_count || 0) + 1
        }
        await showLatestComment(challenge.id)
        if (details[challenge.id]) {
            details[challenge.id].comments_count = challenge.comments_count
        }
    } catch (exception) {
        commentUnconfirmed[challenge.id] = confirmationMissing(exception)
        if (!commentUnconfirmed[challenge.id]) error.value = apiError(exception)
        if ([403, 404].includes(exception?.response?.status)) {
            if (expanded.value === challenge.id) expanded.value = null
            delete comments[challenge.id]
            delete details[challenge.id]
            await load()
            error.value = apiError(exception)
        }
    } finally {
        commenting[challenge.id] = false
    }
}

const dateLocale = computed(() => ({ de: 'de-DE', en: 'en-US', fr: 'fr-FR', ar: 'ar' }[locale.value] || 'de-DE'))
const formatDate = (date) => new Intl.DateTimeFormat(dateLocale.value, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${date}T12:00:00`))
const formatTime = (date) => new Intl.DateTimeFormat(dateLocale.value, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(date))

onMounted(async () => {
    await load()
    if (!targetChallenge) return
    const challenge = challenges.value.find(item => item.id === targetChallenge) || { id: targetChallenge }
    await openDetails(challenge, true)
    if (!details[targetChallenge]) return
    if (!challenges.value.some(item => item.id === targetChallenge)) challenges.value.unshift(challenge)
    await nextTick()
    const list = commentLists[targetChallenge]
    const index = (comments[targetChallenge] || []).findIndex(item => item.id === targetComment)
    const element = index >= 0 ? list?.children[index] : list
    element?.scrollIntoView({ block: 'center' })
    if (index >= 0) {
        element.style.outline = '2px solid currentColor'
        element.setAttribute('tabindex', '-1')
        element.focus({ preventScroll: true })
    }
})
</script>

<template>
    <Head :title="t('challenges.title')" />
    <div class="mx-auto min-w-0 max-w-7xl space-y-6 px-[min(1rem,4vw)] py-6 [overflow-wrap:anywhere] sm:px-6 lg:px-8">
        <section class="overflow-hidden rounded-[30px] border border-air-blue/20 bg-card shadow-sm">
            <div class="bg-gradient-to-br from-air-blue/15 via-card to-air-green/10 p-[min(1.5rem,5vw)] sm:p-9">
                <div class="flex flex-col gap-5 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-xs font-black uppercase tracking-[0.2em] text-readable-accent">{{ t('challenges.eyebrow') }}</p>
                        <h1 class="mt-2 text-4xl font-black tracking-tight text-primary">{{ t('challenges.title') }}</h1>
                        <p class="mt-3 max-w-2xl text-sm leading-6 text-secondary">{{ t('challenges.intro') }}</p>
                    </div>
                    <div class="flex min-w-0 flex-wrap gap-2">
                        <Link :href="route('auth.badges.index')" class="inline-flex items-center justify-center gap-2 rounded-2xl border border-border bg-card px-5 py-3 font-black text-primary hover:border-air-blue">
                            <i aria-hidden="true" class="las la-medal"></i>{{ t('Meine Badges') }}
                        </Link>
                        <button class="inline-flex items-center justify-center gap-2 rounded-2xl bg-air-blue px-5 py-3 font-black text-on-accent shadow-lg shadow-air-blue/20" :disabled="saving" @click="showCreate ? closeEditor() : openEditor()">
                            <i aria-hidden="true" class="las" :class="showCreate ? 'la-times' : 'la-plus'"></i>{{ showCreate ? t('challenges.actions.close') : t('challenges.actions.create') }}
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <p v-if="error && !staleDraft" role="alert" class="rounded-2xl border border-red-300 bg-red-50 p-4 text-sm font-semibold text-readable-red">
            {{ error }}
            <button v-if="listFailed" type="button" class="ms-2 underline" @click="load">{{ listLabels[3] }}</button>
        </p>

        <form ref="editor" v-if="showCreate" class="rounded-[28px] border border-border bg-card p-[min(1.25rem,5vw)] shadow-sm sm:p-7 [&_label]:min-w-0 [&_input]:min-w-0 [&_select]:min-w-0" @submit.prevent="submitStep">
            <h2 class="text-xl font-black text-primary">{{ form.id ? tx('challenges.actions.edit', 'Bearbeiten') : t('challenges.form.title') }}</h2>
            <fieldset :disabled="saving || createUnconfirmed" class="min-w-0">
            <nav :aria-label="t('challenges.form.title')" class="mt-5 grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-2">
                <button v-for="(key, index) in steps" :key="key" type="button" :disabled="saving || index > furthestStep"
                    :aria-current="index === step ? 'step' : undefined"
                    class="flex min-h-11 min-w-0 items-center gap-2 rounded-xl border px-3 py-2 text-start text-sm font-bold disabled:opacity-60"
                    :class="index === step ? 'border-air-blue bg-air-blue/10 text-primary' : 'border-border text-secondary'"
                    @click="goToStep(index)">
                    <span>{{ index + 1 }}</span><span class="min-w-0">{{ t('challenges.wizard.' + key) }}</span>
                </button>
            </nav>
            <div v-if="step === 0" class="mt-6 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-bold text-secondary sm:col-span-2">{{ t('challenges.fields.title') }}<input v-model="form.title" name="title" required v-text-limit="140" :placeholder="t('challenges.form.title_placeholder')" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary sm:col-span-2">{{ t('challenges.fields.description') }}<textarea v-model="form.description" name="description" rows="3" v-text-limit="3000" :placeholder="t('challenges.form.description_placeholder')" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"></textarea></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.sport') }}<select v-model="form.sport_id" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option value="">{{ t('challenges.form.all_sports') }}</option><option v-for="sport in meta.sports" :key="sport.id" :value="sport.id">{{ sport.name }}</option></select></label>
            </div>
            <div v-if="step === 1" class="mt-6 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.metric') }}<select v-model="form.metric" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" @change="metricChanged"><option v-for="(label, key) in metricLabels" :key="key" :value="key">{{ label }}</option></select></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.target') }}<input v-model.number="form.target_value" type="number" min="0.01" max="999999999" step="0.01" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.unit') }}<input v-model="form.unit" name="unit" v-text-limit="24" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <dl class="text-sm">
                    <dt class="font-bold text-secondary">{{ progressCopy.title }}</dt>
                    <dd class="mt-2 text-primary">{{ form.verification === 'manual' ? progressCopy.manual : progressCopy.existing }}</dd>
                </dl>
            </div>
            <div v-if="step === 2" class="mt-6 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.start') }}<input v-model="form.starts_on" type="date" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.end') }}<input v-model="form.ends_on" :min="form.starts_on" type="date" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.frequency') }}<select v-model="form.frequency" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option v-for="(label, key) in frequencyLabels" :key="key" :value="key">{{ label }}</option></select></label>
                <fieldset v-if="form.frequency === 'daily'" class="min-w-0 text-sm font-bold text-secondary">
                    <legend>{{ tx('challenges.fields.checkin_slots', 'Check-in-Zeitfenster') }}</legend>
                    <div class="mt-2 grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-2">
                        <label v-for="slot in ['anytime', 'morning', 'midday', 'evening']" :key="slot"
                            class="relative flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border-2 px-3 py-2 text-sm font-semibold focus-within:outline focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-current"
                            :class="form.checkin_slots.includes(slot) ? 'border-air-blue bg-air-blue text-on-accent' : 'border-border bg-inputBg text-primary'">
                            <input v-model="form.checkin_slots" :required="form.checkin_slots.length === 0" type="checkbox" :value="slot" class="sr-only" />
                            <span aria-hidden="true" class="flex h-5 w-5 shrink-0 items-center justify-center rounded border-2 border-current">
                                <svg v-if="form.checkin_slots.includes(slot)" viewBox="0 0 16 16" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3">
                                    <path d="m2 8 4 4 8-9" />
                                </svg>
                            </span>
                            {{ tx(`challenges.checkin_slots.${slot}`, slot) }}
                        </label>
                    </div>
                </fieldset>
            </div>
            <div v-if="step === 3" class="mt-6 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.visibility') }}<select v-model="form.visibility" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option v-for="item in visibilityOptions" :key="item" :value="item">{{ visibilityLabels[item] }}</option></select></label>
                <label v-if="form.visibility === 'club'" class="text-sm font-bold text-secondary">{{ t('challenges.fields.club') }}<select v-model="form.club_id" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option value="">{{ t('challenges.actions.select') }}</option><option v-for="club in creatableClubs" :key="club.id" :value="club.id">{{ club.name }}</option></select></label>
                <label v-if="form.visibility === 'team'" class="text-sm font-bold text-secondary">{{ t('challenges.fields.team') }}<select v-model="form.team_id" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option value="">{{ t('challenges.actions.select') }}</option><option v-for="team in creatableTeams" :key="team.id" :value="team.id">{{ team.name }}</option></select></label>
                <label class="text-sm font-bold text-secondary">{{ tx('challenges.fields.status', 'Status') }}<select v-model="form.status" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option value="draft">{{ tx('challenges.states.draft', 'Entwurf') }}</option><option value="published">{{ t('challenges.actions.publish') }}</option></select></label>
            </div>
            <div v-if="step === 3 && meta.friends?.length" class="mt-5">
                <p class="text-sm font-black text-primary">{{ t('challenges.form.invite_friends') }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <label
                        v-for="friend in meta.friends"
                        :key="friend.id"
                        class="flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-border px-3 py-2 text-sm text-secondary hover:bg-inputBg has-[:checked]:border-air-blue has-[:checked]:bg-air-blue/15 has-[:checked]:text-primary has-[:focus-visible]:outline has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-air-blue"
                    >
                        <input v-model="form.invitee_ids" type="checkbox" :value="Number(friend.id)" class="peer sr-only" />
                        <span
                            aria-hidden="true"
                            class="grid h-5 w-5 shrink-0 place-items-center rounded border border-secondary bg-inputBg text-transparent peer-checked:border-air-blue peer-checked:bg-air-blue peer-checked:text-on-accent"
                        >
                            <i aria-hidden="true" class="las la-check text-base"></i>
                        </span>
                        <span class="min-w-0 break-words">{{ friend.name }}</span>
                    </label>
                </div>
            </div>
            </fieldset>
            <p v-if="createUnconfirmed" v-reveal-retry role="alert" class="mt-4 rounded-xl border border-border bg-card p-3 text-sm text-primary">{{ retryHint }}</p>
            <div v-if="staleDraft" v-reveal-retry role="alert" class="mt-4 rounded-xl border border-border bg-card p-3 text-sm text-primary">
                <p>{{ error || feedback[409] }}</p>
                <button type="button" class="mt-2 min-h-11 text-start font-bold text-readable-accent underline" :disabled="reloadingDraft" @click="reloadDraft">{{ feedback.discard }}</button>
            </div>
            <div class="mt-6 flex flex-wrap justify-between gap-3 border-t border-border pt-4">
                <button type="button" :disabled="saving" class="rounded-xl border border-border px-4 py-3 font-semibold text-secondary"
                    @click="step && !createUnconfirmed ? goToStep(step - 1) : closeEditor()">{{ step && !createUnconfirmed ? t('challenges.wizard.back') : t('challenges.actions.close') }}</button>
                <button type="submit" :disabled="saving || (staleDraft && step === steps.length - 1)" class="rounded-xl bg-air-blue px-5 py-3 font-bold text-on-accent disabled:opacity-50">
                    {{ step < steps.length - 1 ? t('challenges.wizard.next') : saving ? (form.status === 'draft' ? feedback.saving : t('challenges.actions.publishing')) : createUnconfirmed ? listLabels[3] : form.status === 'draft' ? tx('challenges.states.draft', 'Entwurf') : t('challenges.actions.publish') }}
                </button>
            </div>
        </form>

        <div ref="filters" tabindex="-1" class="flex flex-wrap gap-2 pb-1">
            <button v-for="item in filterOptions" :key="item[0]" type="button" :aria-pressed="filter === item[0]" class="min-h-11 rounded-full border px-4 py-2 text-sm font-bold" :class="filter === item[0] ? 'border-air-blue bg-air-blue text-on-accent' : 'border-border bg-card text-secondary'" @click="selectSection(item[0])">{{ item[1] }}</button>
        </div>

        <div v-if="loading" class="rounded-2xl border border-border bg-card p-8 text-center text-secondary">{{ t('challenges.loading') }}</div>
        <div v-else-if="!listFailed && !visibleChallenges.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center"><i aria-hidden="true" class="las la-flag-checkered text-4xl text-readable-accent"></i><p class="mt-3 font-bold text-primary">{{ t('challenges.empty') }}</p></div>

        <div class="grid gap-5 lg:grid-cols-2">
            <article v-for="challenge in visibleChallenges" :key="challenge.id" class="min-w-0 overflow-hidden rounded-[26px] border border-border bg-card shadow-sm [overflow-wrap:anywhere]">
                <div class="p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0"><div class="flex flex-wrap gap-2"><span class="rounded-full bg-air-blue/10 px-2.5 py-1 text-xs font-black text-readable-accent">{{ visibilityLabels[challenge.visibility] }}</span><span class="rounded-full bg-inputBg px-2.5 py-1 text-xs font-bold text-secondary">{{ stateLabels[challenge.state] }}</span></div><h2 class="mt-3 text-xl font-black text-primary">{{ challenge.title }}</h2><p class="mt-1 text-xs text-secondary">{{ t('challenges.created_by', { name: challenge.creator?.name }) }} · {{ formatDate(challenge.starts_on) }}–{{ formatDate(challenge.ends_on) }}</p></div>
                        <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-air-green/10 text-2xl text-readable-emerald"><i aria-hidden="true" class="las la-flag-checkered"></i></span>
                    </div>
                    <p v-if="challenge.description" class="mt-4 line-clamp-3 text-sm leading-6 text-secondary">{{ challenge.description }}</p>
                    <div class="mt-4 rounded-2xl bg-inputBg p-4"><p class="text-xs font-bold uppercase tracking-wide text-secondary">{{ t('challenges.goal_heading', { frequency: frequencyLabels[challenge.frequency] }) }}</p><p class="mt-1 text-2xl font-black text-primary">{{ challenge.target_value }} {{ challenge.unit }}</p></div>

                    <div v-if="challenge.my_participation?.status === 'accepted'" class="mt-4">
                        <div class="flex items-center justify-between text-xs font-bold text-secondary"><span>{{ t('challenges.my_progress') }}</span><span>{{ challenge.progress.completed }}/{{ challenge.progress.total }} · {{ challenge.progress.percentage }}%</span></div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-inputBg"><div class="h-full rounded-full bg-air-green transition-all" :style="{ width: `${challenge.progress.percentage}%` }"></div></div>
                    </div>

                    <div v-if="challenge.my_participation?.status === 'pending' && ['active', 'upcoming'].includes(challenge.state)" class="mt-5 flex gap-2"><button class="flex-1 rounded-xl bg-air-green px-4 py-2.5 font-black text-white" :disabled="acting[challenge.id] || checking[challenge.id]" @click="action(challenge, 'put', '/invitation', { status: 'accepted' })">{{ t('challenges.actions.accept') }}</button><button class="rounded-xl border border-border px-4 py-2.5 font-bold text-secondary" :disabled="acting[challenge.id] || checking[challenge.id]" @click="action(challenge, 'put', '/invitation', { status: 'declined' })">{{ t('challenges.actions.decline') }}</button></div>
                    <button v-else-if="challenge.can_join" class="mt-5 w-full rounded-xl bg-air-blue px-4 py-2.5 font-black text-on-accent" :disabled="acting[challenge.id] || checking[challenge.id]" @click="action(challenge, 'post', '/join')">{{ t('challenges.actions.join') }}</button>

                    <div v-if="checkinErrors[challenge.id]" role="alert" class="mt-3 break-words text-sm text-primary">
                        {{ checkinErrors[challenge.id] }}
                        <button v-if="refreshNeeded[challenge.id]" type="button" class="block py-2 font-bold text-readable-accent" @click="refreshProgress(challenge.id)">{{ refreshLabel }}</button>
                    </div>
                    <fieldset v-if="challenge.can_checkin" :disabled="acting[challenge.id] || checking[challenge.id] || refreshNeeded[challenge.id]" :aria-busy="!!checking[challenge.id]" class="mt-5 grid min-w-0 gap-3 rounded-2xl border border-border p-4 disabled:opacity-60">
                        <label class="grid gap-1 text-sm font-bold">{{ labels[0] }}
                            <input type="date" required :min="challenge.starts_on" :max="challenge.checkin_today || today" :value="selectedDate(challenge)"
                                class="min-w-0 w-full rounded-xl border-border bg-card text-primary" @change="dates[challenge.id] = $event.target.value" :aria-invalid="!validDate(challenge)" />
                                <span v-if="!validDate(challenge)" role="alert" class="text-readable-red">{{ confirmCopy[2] }}</span>
                        </label>
                        <form v-for="slot in challenge.checkin_slots || ['anytime']" :key="[slot,selectedDate(challenge),entry(challenge,slot)?.value].join(':')"
                            class="flex flex-wrap items-end gap-2" @submit.prevent="checkin(challenge, slot, $event.currentTarget)">
                            <label class="grid min-w-0 flex-auto gap-1 text-sm">
                                <span>{{ slot === 'anytime' ? challenge.unit : t('challenges.checkin_slots.' + slot) + ' · ' + challenge.unit }}
                                    <strong v-if="entry(challenge, slot)?.completed" class="text-readable-emerald">✓ {{ t('challenges.completed') }}</strong>
                                </span>
                                <input name="amount" type="number" required min="0" max="999999999" step="0.01"
                                    :value="amounts[amountKey(challenge, slot)] ?? entry(challenge, slot)?.value ?? ''"
                                    @input="amounts[amountKey(challenge, slot)] = $event.target.value"
                                    :placeholder="t('challenges.value_placeholder', { unit: challenge.unit })" class="w-full min-w-0 rounded-xl border-border bg-card text-primary" />
                            </label>
                            <button :disabled="!validDate(challenge)" class="rounded-xl bg-air-blue px-3 py-2 font-bold text-on-accent disabled:opacity-50">{{ labels[1] }}</button>
                            <button v-if="entry(challenge, slot)?.completed || entry(challenge, slot)?.value != null" type="button" :disabled="!validDate(challenge)" class="rounded-xl border border-border p-2" :aria-label="t('challenges.actions.remove_checkin')" @click="checkin(challenge, slot)"><i aria-hidden="true" class="las la-undo"></i></button>
                        </form>
                    </fieldset>
                    <button v-if="challenge.my_participation?.status === 'accepted' && ['active', 'upcoming'].includes(challenge.state)" class="mt-3 text-sm font-semibold text-readable-red" :disabled="acting[challenge.id] || checking[challenge.id]" @click="leave(challenge)">{{ labels[2] }}</button>

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"><span class="text-xs font-bold text-secondary"><i aria-hidden="true" class="las la-users"></i><span class="sr-only">{{ t('challenges.participants') }}</span> {{ challenge.participants_count }} · <i aria-hidden="true" class="las la-comments"></i><span class="sr-only">{{ t('challenges.comments') }}</span> {{ challenge.comments_count }}</span><div class="flex flex-wrap gap-3"><button v-if="challenge.can_edit" :disabled="saving || createUnconfirmed" class="text-sm font-black text-readable-accent" @click="editChallenge(challenge)">{{ tx('challenges.actions.edit', 'Bearbeiten') }}</button><button class="text-sm font-black text-readable-accent" @click="openDetails(challenge)">{{ expanded === challenge.id ? t('challenges.actions.less') : t('challenges.actions.details') }}</button></div></div>
                </div>

                <p v-if="expanded === challenge.id && reading === challenge.id" role="status" class="p-5">{{ t('challenges.loading') }}</p>
                    <div v-else-if="expanded === challenge.id" class="border-t border-border bg-inputBg/40 p-5 sm:p-6">
                    <h3 class="font-black text-primary">{{ t('challenges.participants') }}</h3><div class="mt-2 flex flex-wrap gap-2"><span v-for="participant in details[challenge.id]?.participants || challenge.participants" :key="participant.id" class="rounded-full bg-card px-3 py-1.5 text-xs font-bold text-secondary">{{ participant.user?.name }} · {{ t(`challenges.participant_states.${participant.status}`) }}</span></div>
                    <h3 class="mt-5 font-black text-primary">{{ t('challenges.comments') }}</h3>
                    <div :ref="el => { commentLists[challenge.id] = el }" class="mt-3 max-h-64 space-y-3 overflow-y-auto"><div v-for="comment in comments[challenge.id] || []" :key="comment.id" class="rounded-2xl bg-card p-3"><div class="flex justify-between gap-3"><p class="text-sm font-black text-primary">{{ comment.user?.name }}</p><span class="text-[11px] text-secondary">{{ formatTime(comment.created_at) }}</span></div><p class="mt-1 text-sm text-secondary">{{ comment.content }}</p></div><p v-if="!(comments[challenge.id] || []).length" class="text-sm text-secondary">{{ t('challenges.no_comments') }}</p></div>
                    <p v-if="challenge.can_comment && commentUnconfirmed[challenge.id]" v-reveal-retry role="alert" class="mt-3 rounded-xl border border-border p-3 text-sm text-primary">{{ retryHint }}</p>
                    <form v-if="challenge.can_comment" class="mt-3 flex flex-wrap gap-2" @submit.prevent="addComment(challenge)">
                        <input v-model="commentDrafts[challenge.id]" maxlength="1500" :disabled="commenting[challenge.id]" :readonly="commentUnconfirmed[challenge.id]" :aria-label="t('challenges.comment_placeholder')" :placeholder="t('challenges.comment_placeholder')" class="min-w-0 flex-1 rounded-xl border-border bg-card text-sm text-primary" />
                        <button :disabled="commenting[challenge.id] || !commentDrafts[challenge.id]?.trim()" :aria-label="commentUnconfirmed[challenge.id] ? listLabels[3] : listLabels[4]" class="min-h-11 rounded-xl bg-air-blue px-4 font-black text-on-accent disabled:opacity-50"><span v-if="commentUnconfirmed[challenge.id]">{{ listLabels[3] }}</span><i v-else aria-hidden="true" class="las la-paper-plane"></i></button>
                    </form>
                    <div class="mt-5 flex flex-wrap gap-3"><button v-if="challenge.can_cancel && challenge.status !== 'cancelled'" class="text-xs font-bold text-readable-red" :disabled="acting[challenge.id] || checking[challenge.id]" @click="action(challenge, 'post', '/cancel')">{{ t('challenges.actions.cancel') }}</button><button v-if="challenge.can_delete" class="text-xs font-bold text-readable-red" :disabled="acting[challenge.id] || checking[challenge.id]" @click="action(challenge, 'delete', '')">{{ tx('challenges.actions.delete', 'Löschen') }}</button></div>
                </div>
            </article>
        </div>
        <div v-if="!loading && !listFailed && (navigation.page > 1 || meta.has_more)" class="flex flex-wrap items-center justify-center gap-3">
            <button type="button" :disabled="navigation.page <= 1" class="min-h-11 rounded-xl border border-border px-3 text-primary disabled:opacity-50" @click="selectSection(filter, navigation.page - 1)">{{ listLabels[0] }}</button>
            <span role="status" class="text-sm text-secondary">{{ listLabels[2] }} {{ navigation.page }}</span>
            <button type="button" :disabled="!meta.has_more" class="min-h-11 rounded-xl border border-border px-3 text-primary disabled:opacity-50" @click="selectSection(filter, navigation.page + 1)">{{ listLabels[1] }}</button>
        </div>
    </div>
</template>
