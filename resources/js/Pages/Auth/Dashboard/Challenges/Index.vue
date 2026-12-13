<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { Head, Link, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import challengeArabicLocalization from '@/i18n/challengeArabicLocalization.json'
import { useI18n } from 'vue-i18n'
import { confirmDialog } from '@/services/dialogService'

defineOptions({ layout: AppLayout })

const props = defineProps({ initialInviteeId: { type: Number, default: null } })
const viewerId = usePage().props.auth?.user?.id
const { t, te, locale, mergeLocaleMessage } = useI18n({ useScope: 'global' })
mergeLocaleMessage('ar', { challenges: challengeArabicLocalization })
mergeLocaleMessage('ar', { challenges: { fields: { status: 'الحالة' }, states: { draft: 'مسودة' }, actions: { delete: 'حذف' } } })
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
const meta = ref({ sports: [], friends: [], clubs: [], teams: [], can_create_public: false })
const showCreate = ref(false)
const steps = ['basics', 'goal', 'schedule', 'audience']
const step = ref(0)
const furthestStep = ref(0)
const editor = ref(null)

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
const filter = ref('public')
const expanded = ref(null)
const details = reactive({})
const comments = reactive({})
const commentDrafts = reactive({})
const dates = reactive({})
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

const metricLabels = computed(() => Object.fromEntries(['steps', 'distance_meters', 'duration_minutes', 'sessions', 'repetitions', 'calories', 'custom'].map((key) => [key, t(`challenges.metrics.${key}`)])))
const frequencyLabels = computed(() => Object.fromEntries(['daily', 'weekly', 'once'].map((key) => [key, t(`challenges.frequencies.${key}`)])))
const visibilityLabels = computed(() => Object.fromEntries(['public', 'official', 'club', 'team', 'invite_only'].map((key) => [key, t(`challenges.visibilities.${key}`)])))
const stateLabels = computed(() => Object.fromEntries(['draft', 'active', 'upcoming', 'finished', 'cancelled'].map((key) => [key, tx(`challenges.states.${key}`, key === 'draft' ? 'Entwurf' : key)])))
const unitDefaults = computed(() => ({ steps: t('challenges.units.steps'), distance_meters: 'm', duration_minutes: t('challenges.units.minutes'), sessions: t('challenges.units.sessions'), repetitions: t('challenges.units.repetitions'), calories: 'kcal', custom: '' }))
const filterOptions = computed(() => ['public', 'mine', 'invited', 'club_team'].map((key) => [key, t(`challenges.filters.${key}`)]))

const visibleChallenges = computed(() => challenges.value.filter((item) => {
    if (filter.value === 'public') return ['public', 'official'].includes(item.visibility) && item.status !== 'draft'
    if (filter.value === 'mine') return Number(item.creator?.id) === Number(viewerId)
    if (filter.value === 'invited') return Number(item.creator?.id) !== Number(viewerId) && ['pending', 'accepted'].includes(item.my_participation?.status)
    return ['club', 'team'].includes(item.visibility) && !['pending', 'accepted'].includes(item.my_participation?.status) && Number(item.creator?.id) !== Number(viewerId)
}))
const creatableClubs = computed(() => (meta.value.clubs || []).filter((item) => item.can_create))
const creatableTeams = computed(() => (meta.value.teams || []).filter((item) => item.can_create))
const visibilityOptions = computed(() => ['invite_only', ...(creatableClubs.value.length ? ['club'] : []), ...(creatableTeams.value.length ? ['team'] : []), ...(meta.value.can_create_public === true ? ['public'] : []), ...(meta.value.can_create_official === true ? ['official'] : [])])

const apiError = (exception) => {
    const errors = exception?.response?.data?.errors
    if (errors) return Object.values(errors).flat().join(' ')
    return exception?.response?.data?.message || t('challenges.errors.action_failed')
}

async function load() {
    loading.value = true
    error.value = ''
    try {
        const response = await window.axios.get('/api/v1/challenges')
        challenges.value = response.data.data || []
        meta.value = response.data.meta || meta.value
        if (!initialInviteApplied.value && props.initialInviteeId && meta.value.friends?.some((friend) => Number(friend.id) === Number(props.initialInviteeId))) {
            form.invitee_ids = [Number(props.initialInviteeId)]
            showCreate.value = true
            initialInviteApplied.value = true
        }
    } catch (exception) {
        error.value = apiError(exception)
    } finally {
        loading.value = false
    }
}

function resetForm() {
    step.value = 0
    furthestStep.value = 0
    Object.assign(form, { id: null, title: '', description: '', sport_id: '', visibility: 'invite_only', club_id: '', team_id: '', metric: 'steps', target_value: 10000, unit: t('challenges.units.steps'), frequency: 'daily', checkin_slots: ['anytime'], verification: 'manual', starts_on: today, ends_on: inThirtyDays, status: 'published', invitee_ids: [] })
}

function editChallenge(challenge) {
    step.value = 0
    furthestStep.value = 0
    Object.assign(form, {
        id: challenge.id,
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
    showCreate.value = true
}

function metricChanged() {
    form.unit = unitDefaults.value[form.metric]
    if (form.metric === 'steps') form.target_value = 10000
    else if (form.metric === 'duration_minutes') form.target_value = 30
    else if (form.metric === 'distance_meters') form.target_value = 5000
    else form.target_value = 1
}

async function createChallenge() {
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
        if (form.id) await window.axios.put(`/api/v1/challenges/${form.id}`, payload)
        else await window.axios.post('/api/v1/challenges', payload)
        filter.value = 'mine'
        showCreate.value = false
        resetForm()
        await load()
    } catch (exception) {
        error.value = apiError(exception)
    } finally {
        saving.value = false
    }
}

async function action(challenge, method, path, payload = {}) {
    error.value = ''
    try {
        await window.axios({ method, url: `/api/v1/challenges/${challenge.id}${path}`, data: payload })
        await load()
        if (method === 'delete') {
            expanded.value = null
            return
        }
        if (expanded.value === challenge.id) await openDetails(challenge, true)
    } catch (exception) {
        error.value = apiError(exception)
    }
}

async function openDetails(challenge, force = false) {
    if (expanded.value === challenge.id && !force) {
        expanded.value = null
        return
    }
    expanded.value = challenge.id
    try {
        const response = await window.axios.get(`/api/v1/challenges/${challenge.id}`)
        details[challenge.id] = response.data.data
        comments[challenge.id] = response.data.data.comments || []
    } catch (exception) {
        error.value = apiError(exception)
    }
}

const selectedDate = c => dates[c.id] || c.checkin_today || today
function entry(c, slot) {
    let day = selectedDate(c)
    if (c.frequency === 'once') day = c.starts_on
    if (c.frequency === 'weekly' && day) {
        const date = new Date(day + 'T00:00:00Z')
        date.setUTCDate(date.getUTCDate() - (date.getUTCDay() + 7 - (c.week_start || 1)) % 7)
        day = date.toISOString().slice(0, 10)
        if (day < c.starts_on) day = c.starts_on
    }
    return c.my_checkins?.find(item => item.date === day && (item.slot || 'anytime') === slot)
}
async function checkin(c, slot, form) {
    const day = selectedDate(c)
    if (day < c.starts_on || day > (c.checkin_today || today)) return
    await action(c, 'put', '/check-ins/' + day, {
        slot, completed: !!form, value: form ? Number(new FormData(form).get('amount')) : null,
    })
}
async function leave(c) {
    if (await confirmDialog({ title: labels.value[2], message: labels.value[3], confirmLabel: labels.value[2], cancelLabel: labels.value[4], danger: true })) {
        await action(c, 'put', '/invitation', { status: 'declined' })
    }
}

async function addComment(challenge) {
    const content = String(commentDrafts[challenge.id] || '').trim()
    if (!content) return
    try {
        const response = await window.axios.post(`/api/v1/challenges/${challenge.id}/comments`, { content })
        comments[challenge.id] = [...(comments[challenge.id] || []), response.data.data]
        challenge.comments_count = Number(challenge.comments_count || 0) + 1
        if (details[challenge.id]) {
            details[challenge.id].comments_count = challenge.comments_count
        }
        commentDrafts[challenge.id] = ''
    } catch (exception) {
        error.value = apiError(exception)
    }
}

const dateLocale = computed(() => ({ de: 'de-DE', en: 'en-US', fr: 'fr-FR', ar: 'ar' }[locale.value] || 'de-DE'))
const formatDate = (date) => new Intl.DateTimeFormat(dateLocale.value, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(`${date}T12:00:00`))
const formatTime = (date) => new Intl.DateTimeFormat(dateLocale.value, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }).format(new Date(date))

onMounted(load)
</script>

<template>
    <Head :title="t('challenges.title')" />
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
        <section class="overflow-hidden rounded-[30px] border border-air-blue/20 bg-card shadow-sm">
            <div class="bg-gradient-to-br from-air-blue/15 via-card to-air-green/10 p-6 sm:p-9">
                <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <p class="text-xs font-black uppercase tracking-[0.2em] text-readable-accent">{{ t('challenges.eyebrow') }}</p>
                        <h1 class="mt-2 text-4xl font-black tracking-tight text-primary">{{ t('challenges.title') }}</h1>
                        <p class="mt-3 max-w-2xl text-sm leading-6 text-secondary">{{ t('challenges.intro') }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Link :href="route('auth.badges.index')" class="inline-flex items-center justify-center gap-2 rounded-2xl border border-border bg-card px-5 py-3 font-black text-primary hover:border-air-blue">
                            <i class="las la-medal"></i>{{ tx('challenges.actions.my_badges', 'Meine Badges') }}
                        </Link>
                        <button class="inline-flex items-center justify-center gap-2 rounded-2xl bg-air-blue px-5 py-3 font-black text-on-accent shadow-lg shadow-air-blue/20" :disabled="saving" @click="resetForm(); showCreate = !showCreate">
                            <i class="las" :class="showCreate ? 'la-times' : 'la-plus'"></i>{{ showCreate ? t('challenges.actions.close') : t('challenges.actions.create') }}
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <p v-if="error" class="rounded-2xl border border-red-300 bg-red-50 p-4 text-sm font-semibold text-readable-red">{{ error }}</p>

        <form ref="editor" v-if="showCreate" class="rounded-[28px] border border-border bg-card p-5 shadow-sm sm:p-7" @submit.prevent="submitStep">
            <h2 class="text-xl font-black text-primary">{{ form.id ? tx('challenges.actions.edit', 'Bearbeiten') : t('challenges.form.title') }}</h2>
            <nav :aria-label="t('challenges.form.title')" class="mt-5 grid grid-cols-2 gap-2 sm:grid-cols-4">
                <button v-for="(key, index) in steps" :key="key" type="button" :disabled="saving || index > furthestStep"
                    :aria-current="index === step ? 'step' : undefined"
                    class="flex min-h-11 items-center gap-2 rounded-xl border px-3 py-2 text-start text-sm font-bold disabled:opacity-60"
                    :class="index === step ? 'border-air-blue bg-air-blue/10 text-primary' : 'border-border text-secondary'"
                    @click="goToStep(index)">
                    <span>{{ index + 1 }}</span>{{ t('challenges.wizard.' + key) }}
                </button>
            </nav>
            <div v-if="step === 0" class="mt-6 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-bold text-secondary sm:col-span-2">{{ t('challenges.fields.title') }}<input v-model="form.title" required maxlength="140" :placeholder="t('challenges.form.title_placeholder')" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary sm:col-span-2">{{ t('challenges.fields.description') }}<textarea v-model="form.description" rows="3" maxlength="3000" :placeholder="t('challenges.form.description_placeholder')" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"></textarea></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.sport') }}<select v-model="form.sport_id" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option value="">{{ t('challenges.form.all_sports') }}</option><option v-for="sport in meta.sports" :key="sport.id" :value="sport.id">{{ sport.name }}</option></select></label>
            </div>
            <div v-if="step === 1" class="mt-6 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.metric') }}<select v-model="form.metric" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" @change="metricChanged"><option v-for="(label, key) in metricLabels" :key="key" :value="key">{{ label }}</option></select></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.target') }}<input v-model.number="form.target_value" type="number" min="0.01" step="0.01" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.unit') }}<input v-model="form.unit" maxlength="24" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <dl class="text-sm">
                    <dt class="font-bold text-secondary">{{ progressCopy.title }}</dt>
                    <dd class="mt-2 text-primary">{{ form.verification === 'manual' ? progressCopy.manual : progressCopy.existing }}</dd>
                </dl>
            </div>
            <div v-if="step === 2" class="mt-6 grid gap-4 sm:grid-cols-2">
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.start') }}<input v-model="form.starts_on" type="date" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.end') }}<input v-model="form.ends_on" :min="form.starts_on" type="date" required class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary" /></label>
                <label class="text-sm font-bold text-secondary">{{ t('challenges.fields.frequency') }}<select v-model="form.frequency" class="mt-2 w-full rounded-xl border-border bg-inputBg text-primary"><option v-for="(label, key) in frequencyLabels" :key="key" :value="key">{{ label }}</option></select></label>
                <fieldset v-if="form.frequency === 'daily'" class="text-sm font-bold text-secondary">
                    <legend>{{ tx('challenges.fields.checkin_slots', 'Check-in-Zeitfenster') }}</legend>
                    <div class="mt-2 grid grid-cols-2 gap-2">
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
                            <i class="las la-check text-base"></i>
                        </span>
                        <span class="min-w-0 break-words">{{ friend.name }}</span>
                    </label>
                </div>
            </div>
            <div class="mt-6 flex justify-between gap-3 border-t border-border pt-4">
                <button type="button" :disabled="saving" class="rounded-xl border border-border px-4 py-3 font-semibold text-secondary"
                    @click="step ? goToStep(step - 1) : (showCreate = false)">{{ step ? t('challenges.wizard.back') : t('challenges.actions.close') }}</button>
                <button type="submit" :disabled="saving" class="rounded-xl bg-air-blue px-5 py-3 font-bold text-on-accent disabled:opacity-50">
                    {{ step < steps.length - 1 ? t('challenges.wizard.next') : saving ? t('challenges.actions.publishing') : form.status === 'draft' ? tx('challenges.states.draft', 'Entwurf') : t('challenges.actions.publish') }}
                </button>
            </div>
        </form>

        <div class="flex gap-2 overflow-x-auto pb-1">
            <button v-for="item in filterOptions" :key="item[0]" class="whitespace-nowrap rounded-full border px-4 py-2 text-sm font-bold" :class="filter === item[0] ? 'border-air-blue bg-air-blue text-on-accent' : 'border-border bg-card text-secondary'" @click="filter = item[0]">{{ item[1] }}</button>
        </div>

        <div v-if="loading" class="rounded-2xl border border-border bg-card p-8 text-center text-secondary">{{ t('challenges.loading') }}</div>
        <div v-else-if="!visibleChallenges.length" class="rounded-2xl border border-dashed border-border bg-card p-10 text-center"><i class="las la-flag-checkered text-4xl text-readable-accent"></i><p class="mt-3 font-bold text-primary">{{ t('challenges.empty') }}</p></div>

        <div class="grid gap-5 lg:grid-cols-2">
            <article v-for="challenge in visibleChallenges" :key="challenge.id" class="overflow-hidden rounded-[26px] border border-border bg-card shadow-sm">
                <div class="p-5 sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div><div class="flex flex-wrap gap-2"><span class="rounded-full bg-air-blue/10 px-2.5 py-1 text-xs font-black text-readable-accent">{{ visibilityLabels[challenge.visibility] }}</span><span class="rounded-full bg-inputBg px-2.5 py-1 text-xs font-bold text-secondary">{{ stateLabels[challenge.state] }}</span></div><h2 class="mt-3 text-xl font-black text-primary">{{ challenge.title }}</h2><p class="mt-1 text-xs text-secondary">{{ t('challenges.created_by', { name: challenge.creator?.name }) }} · {{ formatDate(challenge.starts_on) }}–{{ formatDate(challenge.ends_on) }}</p></div>
                        <span class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-air-green/10 text-2xl text-readable-emerald"><i class="las la-flag-checkered"></i></span>
                    </div>
                    <p v-if="challenge.description" class="mt-4 line-clamp-3 text-sm leading-6 text-secondary">{{ challenge.description }}</p>
                    <div class="mt-4 rounded-2xl bg-inputBg p-4"><p class="text-xs font-bold uppercase tracking-wide text-secondary">{{ t('challenges.goal_heading', { frequency: frequencyLabels[challenge.frequency] }) }}</p><p class="mt-1 text-2xl font-black text-primary">{{ challenge.target_value }} {{ challenge.unit }}</p></div>

                    <div v-if="challenge.my_participation?.status === 'accepted'" class="mt-4">
                        <div class="flex items-center justify-between text-xs font-bold text-secondary"><span>{{ t('challenges.my_progress') }}</span><span>{{ challenge.progress.completed }}/{{ challenge.progress.total }} · {{ challenge.progress.percentage }}%</span></div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-inputBg"><div class="h-full rounded-full bg-air-green transition-all" :style="{ width: `${challenge.progress.percentage}%` }"></div></div>
                    </div>

                    <div v-if="challenge.my_participation?.status === 'pending'" class="mt-5 flex gap-2"><button class="flex-1 rounded-xl bg-air-green px-4 py-2.5 font-black text-white" @click="action(challenge, 'put', '/invitation', { status: 'accepted' })">{{ t('challenges.actions.accept') }}</button><button class="rounded-xl border border-border px-4 py-2.5 font-bold text-secondary" @click="action(challenge, 'put', '/invitation', { status: 'declined' })">{{ t('challenges.actions.decline') }}</button></div>
                    <button v-else-if="challenge.can_join" class="mt-5 w-full rounded-xl bg-air-blue px-4 py-2.5 font-black text-on-accent" @click="action(challenge, 'post', '/join')">{{ t('challenges.actions.join') }}</button>

                    <div v-if="challenge.can_checkin" class="mt-5 grid gap-3 rounded-2xl border border-border p-4">
                        <label class="grid gap-1 text-sm font-bold">{{ labels[0] }}
                            <input type="date" required :min="challenge.starts_on" :max="challenge.checkin_today || today" :value="selectedDate(challenge)"
                                class="min-w-0 w-full rounded-xl border-border bg-card text-primary" @change="dates[challenge.id] = $event.target.value" />
                        </label>
                        <form v-for="slot in challenge.checkin_slots || ['anytime']" :key="[slot,selectedDate(challenge),entry(challenge,slot)?.value].join(':')"
                            class="flex flex-wrap items-end gap-2" @submit.prevent="checkin(challenge, slot, $event.currentTarget)">
                            <label class="grid min-w-0 flex-auto gap-1 text-sm">
                                <span>{{ slot === 'anytime' ? challenge.unit : t('challenges.checkin_slots.' + slot) + ' · ' + challenge.unit }}
                                    <strong v-if="entry(challenge, slot)?.completed" class="text-readable-emerald">✓ {{ t('challenges.completed') }}</strong>
                                </span>
                                <input name="amount" type="number" required min="0" max="999999999" step="any" :value="entry(challenge, slot)?.value ?? ''"
                                    :placeholder="t('challenges.value_placeholder', { unit: challenge.unit })" class="w-full min-w-0 rounded-xl border-border bg-card text-primary" />
                            </label>
                            <button class="rounded-xl bg-air-blue px-3 py-2 font-bold text-on-accent">{{ labels[1] }}</button>
                            <button v-if="entry(challenge, slot)?.completed || entry(challenge, slot)?.value != null" type="button" class="rounded-xl border border-border p-2" :aria-label="t('challenges.actions.remove_checkin')" @click="checkin(challenge, slot)"><i class="las la-undo"></i></button>
                        </form>
                    </div>
                    <button v-if="challenge.my_participation?.status === 'accepted' && challenge.status === 'published'" class="mt-3 text-sm font-semibold text-readable-red" @click="leave(challenge)">{{ labels[2] }}</button>

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4"><span class="text-xs font-bold text-secondary"><i class="las la-users"></i> {{ challenge.participants_count }} · <i class="las la-comments"></i> {{ challenge.comments_count }}</span><div class="flex flex-wrap gap-3"><button v-if="challenge.can_edit" class="text-sm font-black text-readable-accent" @click="editChallenge(challenge)">{{ tx('challenges.actions.edit', 'Bearbeiten') }}</button><button class="text-sm font-black text-readable-accent" @click="openDetails(challenge)">{{ expanded === challenge.id ? t('challenges.actions.less') : t('challenges.actions.details') }}</button></div></div>
                </div>

                <div v-if="expanded === challenge.id" class="border-t border-border bg-inputBg/40 p-5 sm:p-6">
                    <h3 class="font-black text-primary">{{ t('challenges.participants') }}</h3><div class="mt-2 flex flex-wrap gap-2"><span v-for="participant in details[challenge.id]?.participants || challenge.participants" :key="participant.id" class="rounded-full bg-card px-3 py-1.5 text-xs font-bold text-secondary">{{ participant.user?.name }} · {{ t(`challenges.participant_states.${participant.status}`) }}</span></div>
                    <h3 class="mt-5 font-black text-primary">{{ t('challenges.comments') }}</h3>
                    <div class="mt-3 max-h-64 space-y-3 overflow-y-auto"><div v-for="comment in comments[challenge.id] || []" :key="comment.id" class="rounded-2xl bg-card p-3"><div class="flex justify-between gap-3"><p class="text-sm font-black text-primary">{{ comment.user?.name }}</p><span class="text-[11px] text-secondary">{{ formatTime(comment.created_at) }}</span></div><p class="mt-1 text-sm text-secondary">{{ comment.content }}</p></div><p v-if="!(comments[challenge.id] || []).length" class="text-sm text-secondary">{{ t('challenges.no_comments') }}</p></div>
                    <form v-if="challenge.can_comment" class="mt-3 flex gap-2" @submit.prevent="addComment(challenge)"><input v-model="commentDrafts[challenge.id]" maxlength="1500" :placeholder="t('challenges.comment_placeholder')" class="min-w-0 flex-1 rounded-xl border-border bg-card text-sm text-primary" /><button class="rounded-xl bg-air-blue px-4 font-black text-on-accent"><i class="las la-paper-plane"></i></button></form>
                    <div class="mt-5 flex flex-wrap gap-3"><button v-if="challenge.can_cancel && challenge.status !== 'cancelled'" class="text-xs font-bold text-readable-red" @click="action(challenge, 'post', '/cancel')">{{ t('challenges.actions.cancel') }}</button><button v-if="challenge.can_delete" class="text-xs font-bold text-readable-red" @click="action(challenge, 'delete', '')">{{ tx('challenges.actions.delete', 'Löschen') }}</button></div>
                </div>
            </article>
        </div>
    </div>
</template>
