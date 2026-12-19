<script setup>
import TeamRoleOffers from '@/Components/Teams/TeamRoleOffers.vue'
import TeamCashBoxPanel from '@/Components/Teams/TeamCashBoxPanel.vue'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import ClubWorkspaceNav from '@/Components/Auth/ClubWorkspaceNav.vue'
import ClubFinanceWorkspace from '@/Components/ClubMemberships/ClubFinanceWorkspace.vue'
import AppEmptyState from '@/Components/UI/AppEmptyState.vue'
import ImageCropModal from '@/Components/ImageCropModal.vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    teamProfile: Object,
    posts: { type: Array, default: () => [] },
    sports: { type: Array, default: () => [] },
    sportYearPeriods: { type: Array, default: () => [] },
    viewer: Object,
})

const page = usePage()
const storageUrl = (path) => path?.startsWith('http') ? path : `${page.props.uploads?.url || '/storage'}/${path}`
const { t, te, locale, messages } = useI18n({ useScope: 'global' })
const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const initials = (name) => (name || '?').split(' ').slice(0, 2).map((part) => part.charAt(0)).join('').toUpperCase()
const formatDate = (value) => new Intl.DateTimeFormat(localeCode.value, { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(value))
const tAuto = (value, params = {}) => {
    const source = String(value ?? '').trim()
    if (!source || locale.value === 'de') return source
    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]
    return te(source) ? t(source, params) : source
}
const sportLabel = (value) => {
    if (!value) return tAuto('Team')

    const key = `sports.${value}`

    return te(key) ? t(key) : value
}
const requestJoin = () => router.post(route('auth.teams.join-requests.store', props.teamProfile.id), {}, { preserveScroll: true })
const logoInput = ref(null)
const coverInput = ref(null)
const imageForm = useForm({
    logo: null,
    cover_image: null,
})
const showEditModal = ref(false)
const previewPublic = ref(false)
const isPublicView = computed(() => Boolean(props.viewer?.is_public_view) || (Boolean(props.viewer?.can_manage) && previewPublic.value))
const visiblePosts = computed(() => isPublicView.value
    ? props.posts.filter((post) => post.visibility === 'public')
    : props.posts)
const editForm = useForm({
    name: props.teamProfile?.name || '',
    sport_type: props.teamProfile?.sport_type || '',
    description: props.teamProfile?.description || '',
    visibility: props.teamProfile?.visibility || 'club',
    join_mode: props.teamProfile?.join_mode || 'inherit_club',
    sport_year_period_id: props.teamProfile?.sport_year_period_id ?? '',
})

const openEditModal = () => {
    editForm.name = props.teamProfile?.name || ''
    editForm.sport_type = props.teamProfile?.sport_type || ''
    editForm.description = props.teamProfile?.description || ''
    editForm.visibility = props.teamProfile?.visibility || 'club'
    editForm.join_mode = props.teamProfile?.join_mode || 'inherit_club'
    editForm.sport_year_period_id = props.teamProfile?.sport_year_period_id ?? ''
    editForm.clearErrors()
    showEditModal.value = true
}

const submitEditProfile = () => {
    editForm
        .transform((data) => ({
            ...data,
            sport_year_period_id: data.sport_year_period_id === '' ? null : Number(data.sport_year_period_id),
        }))
        .put(route('auth.teams.update', props.teamProfile.id), {
            preserveScroll: true,
            onSuccess: () => {
                showEditModal.value = false
            },
        })
}

const attendanceStats = ref(props.teamProfile.attendance_stats)
const attendanceDays = ref('')
const attendanceLoading = ref(false)
const attendanceError = ref('')
const profileLabels = {
    de: { period: 'Zeitraum', all: 'Gesamt', days: 'Tage', seasonPeriod: 'Saison', logo: 'Teamlogo ändern', error: 'Trainingsbeteiligung konnte nicht geladen werden.', appointments: 'Alle Termine verwalten', season: 'Saisonplanung', competition: 'Wettkampfplanung' },
    en: { period: 'Period', all: 'All time', days: 'days', seasonPeriod: 'Season', logo: 'Change team logo', error: 'Could not load training attendance.', appointments: 'Manage all appointments', season: 'Season planning', competition: 'Competition planning' },
    fr: { period: 'Période', all: 'Tout', days: 'jours', seasonPeriod: 'Saison', logo: 'Modifier le logo de l’équipe', error: 'Impossible de charger les présences.', appointments: 'Gérer tous les rendez-vous', season: 'Planification de la saison', competition: 'Planification des compétitions' },
    ar: { period: 'الفترة', all: 'الكل', days: 'أيام', seasonPeriod: 'الموسم', logo: 'تغيير شعار الفريق', error: 'تعذّر تحميل الحضور.', appointments: 'إدارة جميع المواعيد', season: 'تخطيط الموسم', competition: 'تخطيط المنافسات' },
}
const profileText = computed(() => profileLabels[locale.value] || profileLabels.en)
const attendancePeriodOptions = computed(() => [
    { value: '', label: profileText.value.all },
    { value: 7, label: `7 ${profileText.value.days}` },
    { value: 30, label: `30 ${profileText.value.days}` },
    { value: 90, label: `90 ${profileText.value.days}` },
    { value: 365, label: profileText.value.seasonPeriod },
])
const selectAttendanceDays = (value) => {
    if (attendanceLoading.value || attendanceDays.value === value) return
    attendanceDays.value = value
    loadAttendance()
}

const transferForm = ref({
    user_id: '',
    target_team_id: '',
    role: 'Player',
    effective_on: new Date().toISOString().slice(0, 10),
})
const transferSubmitting = ref(false)
const transferBusyId = ref(null)
const transferError = ref('')
const transferNotice = ref('')

const submitTransferRequest = async () => {
    if (!transferForm.value.target_team_id || transferSubmitting.value) return
    transferSubmitting.value = true
    transferError.value = ''
    transferNotice.value = ''
    try {
        await window.axios.post(`/api/v1/teams/${transferForm.value.target_team_id}/transfer-requests`, {
            source_team_id: props.teamProfile.id,
            user_id: transferForm.value.user_id || undefined,
            role: transferForm.value.role,
            effective_on: transferForm.value.effective_on || undefined,
        })
        transferNotice.value = tAuto('Transfer-Antrag wurde erstellt.')
        transferForm.value.user_id = ''
        transferForm.value.target_team_id = ''
        router.reload({ only: ['teamProfile'] })
    } catch (error) {
        transferError.value = error.response?.data?.message || tAuto('Transfer-Antrag konnte nicht erstellt werden.')
    } finally {
        transferSubmitting.value = false
    }
}

const decideTransferRequest = async (transferId, action) => {
    if (transferBusyId.value) return
    transferBusyId.value = transferId
    transferError.value = ''
    transferNotice.value = ''
    try {
        await window.axios.post(`/api/v1/team-transfer-requests/${transferId}/${action}`)
        transferNotice.value = action === 'approve'
            ? tAuto('Transfer wurde genehmigt und angewendet.')
            : tAuto('Transfer-Antrag wurde abgelehnt.')
        router.reload({ only: ['teamProfile'] })
    } catch (error) {
        transferError.value = error.response?.data?.message || tAuto('Transfer-Aktion konnte nicht ausgeführt werden.')
    } finally {
        transferBusyId.value = null
    }
}

watch(() => props.teamProfile, (profile) => {
    attendanceStats.value = profile.attendance_stats
    attendanceDays.value = ''
    attendanceError.value = ''
})
const loadAttendance = async () => {
    const profile = props.teamProfile
    attendanceError.value = ''
    attendanceLoading.value = true
    try {
        const { data } = await window.axios.get(route('auth.teams.attendance-stats', profile.id), {
            params: attendanceDays.value ? { days: attendanceDays.value } : {},
        })
        if (profile === props.teamProfile) attendanceStats.value = data.data
    } catch {
        if (profile !== props.teamProfile) return
        attendanceStats.value = null
        attendanceError.value = profileText.value.error
    } finally {
        attendanceLoading.value = false
    }
}

const logoCropOpen = ref(false)
const logoCropFile = ref(null)

const submitImageUpload = (field, file, onDone = null) => {
    if (!file) {
        return
    }

    imageForm.logo = field === 'logo' ? file : null
    imageForm.cover_image = field === 'cover_image' ? file : null
    imageForm.post(route('auth.teams.images.update', props.teamProfile.id), {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            imageForm.reset()
            if (logoInput.value) logoInput.value.value = null
            if (coverInput.value) coverInput.value.value = null
            if (typeof onDone === 'function') onDone()
        },
    })
}

const uploadImage = (field, event) => {
    const file = event.target.files?.[0] || null

    if (!file) {
        return
    }

    if (field === 'logo') {
        logoCropFile.value = file
        logoCropOpen.value = true
        if (logoInput.value) logoInput.value.value = null
        return
    }

    submitImageUpload(field, file)
}

const closeLogoCrop = () => {
    logoCropOpen.value = false
    logoCropFile.value = null
    if (logoInput.value) logoInput.value.value = null
}

const confirmLogoCrop = ({ file }) => {
    submitImageUpload('logo', file, () => {
        closeLogoCrop()
    })
}
</script>

<template>
    <AppLayout :title="teamProfile.name">
        <Head :title="teamProfile.name" />

        <div class="mx-auto max-w-5xl space-y-6">
            <ClubWorkspaceNav
                v-if="!isPublicView"
                active="structure"
                :description="tAuto('Teamprofil, Zugehörigkeit, Mitglieder und sichtbare Teambeiträge.')"
            />

            <div
                v-if="isPublicView"
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-inputBg px-4 py-3 text-sm text-secondary"
            >
                <div class="flex items-center gap-2">
                    <i class="las la-globe text-base text-primary" aria-hidden="true"></i>
                    <span>
                        {{ previewPublic
                            ? tAuto('Öffentliche Vorschau aktiv: So sehen vereinsfremde Nutzer dieses Team. Mitgliederliste, Dateien und interne Beiträge sind ausgeblendet.')
                            : tAuto('Öffentliche Teamansicht: Interne Teamdaten, Mitgliederliste und Dateien sind geschützt.') }}
                    </span>
                </div>
                <button
                    v-if="viewer.can_manage && previewPublic"
                    type="button"
                    class="rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg"
                    @click="previewPublic = false"
                >
                    {{ tAuto('Zur internen Sicht') }}
                </button>
            </div>

            <section class="overflow-hidden rounded-lg border border-border bg-card">
                <div class="relative h-40 bg-gradient-to-r from-buttonPrimary to-borderHover">
                    <img v-if="teamProfile.cover_image" :src="storageUrl(teamProfile.cover_image)" :alt="teamProfile.name" width="1200" height="320" loading="eager" decoding="async" fetchpriority="high" class="h-full w-full object-cover" />
                    <button
                        v-if="viewer.can_manage && !isPublicView"
                        type="button"
                        class="absolute top-3 end-3 min-h-11 rounded-lg bg-card/90 px-3 py-2 text-sm font-semibold text-primary shadow hover:bg-card"
                        @click="coverInput?.click()"
                    >
                        <i class="las la-camera"></i> {{ tAuto('Titelbild') }}
                    </button>
                    <input ref="coverInput" type="file" accept="image/*" class="hidden" @change="uploadImage('cover_image', $event)" />
                </div>
                <div class="px-5 pb-5">
                    <div class="-mt-12 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div class="flex items-end gap-4">
                            <div class="group relative flex h-24 w-24 shrink-0 items-center justify-center overflow-hidden rounded-lg border-4 border-card bg-inputBg text-3xl font-bold text-primary">
                                <img v-if="teamProfile.logo" :src="storageUrl(teamProfile.logo)" :alt="teamProfile.name" width="96" height="96" loading="eager" decoding="async" class="h-full w-full object-cover" />
                                <span v-else>{{ initials(teamProfile.name) }}</span>
                                <button
                                    v-if="viewer.can_manage && !isPublicView"
                                    type="button"
                                    :aria-label="profileText.logo"
                                    class="absolute bottom-0 end-0 flex h-11 w-11 items-center justify-center rounded-full bg-black/65 text-white hover:bg-black/80 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-white"
                                    @click="logoInput?.click()"
                                >
                                    <i class="las la-camera text-xl"></i>
                                </button>
                                <input ref="logoInput" type="file" accept="image/*" class="hidden" @change="uploadImage('logo', $event)" />
                            </div>
                            <div class="pb-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h1 class="text-2xl font-bold leading-tight text-primary">{{ teamProfile.name }}</h1>
                                    <span
                                        v-if="viewer.can_manage && !isPublicView"
                                        class="inline-flex items-center gap-1 rounded-full border border-border bg-inputBg px-2.5 py-0.5 text-xs font-medium text-secondary"
                                    >
                                        <i :class="teamProfile.visibility === 'public' ? 'las la-globe' : 'las la-lock'" aria-hidden="true"></i>
                                        {{ teamProfile.visibility === 'public' ? tAuto('Öffentlich') : tAuto('Vereinsintern') }}
                                    </span>
                                </div>
                                <p v-if="teamProfile.club" class="mt-1 text-sm text-secondary">
                                    <span class="font-semibold text-secondary">{{ tAuto('Verein') }}:</span>
                                    <Link :href="route('auth.clubs.show', teamProfile.club.id)" class="ml-1 font-medium text-primary underline decoration-border hover:text-readable-accent">
                                        {{ teamProfile.club.name }}
                                    </Link>
                                </p>
                                <p class="mt-1 text-sm text-secondary">
                                    {{ sportLabel(teamProfile.sport_type) }}
                                    <span v-if="teamProfile.sport_year_period?.name"> · {{ teamProfile.sport_year_period.name }}</span>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                v-if="viewer.can_manage && !isPublicView"
                                type="button"
                                class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                                @click="openEditModal"
                            >
                                <i class="las la-pen"></i> {{ tAuto('Bearbeiten') }}
                            </button>
                            <button
                                v-if="viewer.can_manage && !isPublicView"
                                type="button"
                                class="rounded-lg border border-border px-4 py-2 text-sm font-medium text-primary hover:bg-inputBg"
                                @click="previewPublic = true"
                            >
                                <i class="las la-eye"></i> {{ tAuto('Öffentliche Vorschau') }}
                            </button>
                            <Link
                                v-if="!isPublicView"
                                :href="route('auth.teams.index', teamProfile.club && (viewer.is_member || viewer.can_manage) ? { club_id: teamProfile.club.id } : {})"
                                class="rounded-lg border border-border px-4 py-2 text-sm text-primary hover:bg-inputBg"
                            >
                                {{ tAuto('Teams') }}
                            </Link>
                            <button
                                v-if="!isPublicView && viewer.can_request_join"
                                class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                                @click="requestJoin"
                            >
                                {{ viewer.allows_direct_join ? tAuto('Direkt beitreten') : tAuto('Beitritt anfragen') }}
                            </button>
                            <span v-else-if="!isPublicView && viewer.has_pending_join_request" class="rounded-lg border border-border px-4 py-2 text-sm text-secondary">
                                {{ tAuto('Anfrage gesendet') }}
                            </span>
                        </div>
                    </div>
                    <p v-if="teamProfile.description" class="mt-4 whitespace-pre-line text-sm leading-6 text-secondary">
                        {{ teamProfile.description }}
                    </p>
                </div>
            </section>

            <section :class="isPublicView ? 'grid gap-4 sm:grid-cols-1' : 'grid gap-4 sm:grid-cols-3'">
                <div class="rounded-lg border border-border bg-card p-4">
                    <div class="text-2xl font-semibold text-primary">{{ teamProfile.users_count }}</div>
                    <div class="text-sm text-secondary">{{ tAuto('Mitglieder') }}</div>
                </div>
                <div v-if="!isPublicView" class="rounded-lg border border-border bg-card p-4">
                    <div class="text-2xl font-semibold text-primary">{{ teamProfile.events_count }}</div>
                    <div class="text-sm text-secondary">{{ tAuto('Events') }}</div>
                </div>
                <div v-if="!isPublicView" class="rounded-lg border border-border bg-card p-4">
                    <div class="text-2xl font-semibold text-primary">{{ teamProfile.files_count }}</div>
                    <div class="text-sm text-secondary">{{ tAuto('Dateien') }}</div>
                </div>
            </section>

            <nav v-if="!isPublicView && teamProfile.club && (viewer.is_member || viewer.can_manage)" class="flex flex-wrap gap-4 border-y border-border py-3 text-sm" aria-label="Planung">
                <Link :href="route('auth.family-calendar.index')" class="text-link"><i class="las la-calendar-check" /> {{ profileText.appointments }}</Link>
                <template v-if="viewer.can_view_planning">
                    <Link :href="`${route('auth.planning.index')}?tab=season&club_id=${teamProfile.club.id}&team_id=${teamProfile.id}`" class="text-link"><i class="las la-calendar-alt" /> {{ profileText.season }}</Link>
                    <Link :href="`${route('auth.planning.index')}?club_id=${teamProfile.club.id}&team_id=${teamProfile.id}`" class="text-link"><i class="las la-trophy" /> {{ profileText.competition }}</Link>
                </template>
            </nav>

            <section v-if="!isPublicView && teamProfile.attendance_stats" :aria-busy="attendanceLoading" class="rounded-lg border border-border bg-card p-5">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Training') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ tAuto('Trainingsbeteiligung') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tAuto('Gezählt werden nur abgeschlossene Trainingseinheiten mit bestätigter Anwesenheit. Anwesend und Verspätet zählen als Teilnahme.') }}
                        </p>
                    </div>
                    <div class="shrink-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ profileText.period }}</p>
                        <div role="group" :aria-label="profileText.period" class="mt-2 flex flex-wrap gap-2">
                            <button
                                v-for="option in attendancePeriodOptions"
                                :key="String(option.value)"
                                type="button"
                                :disabled="attendanceLoading"
                                :aria-pressed="attendanceDays === option.value"
                                class="min-h-11 rounded-lg border px-3.5 py-2 text-sm font-semibold transition focus:outline-none focus:ring-2 focus:ring-air-blue/40 disabled:opacity-60"
                                :class="attendanceDays === option.value
                                    ? 'border-air-blue bg-air-blue text-white shadow-sm'
                                    : 'border-border bg-inputBg text-primary hover:border-air-blue/60'"
                                @click="selectAttendanceDays(option.value)"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>
                    <div v-if="attendanceStats && !attendanceLoading" class="grid grid-cols-2 gap-3 text-sm lg:min-w-72">
                        <div class="rounded-lg border border-border bg-inputBg p-3">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Trainings') }}</p>
                            <p class="mt-1 text-2xl font-bold text-primary">{{ attendanceStats.trainings_total }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-inputBg p-3">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Mitglieder') }}</p>
                            <p class="mt-1 text-2xl font-bold text-primary">{{ attendanceStats.members_total }}</p>
                        </div>
                    </div>
                </div>

                <p v-if="attendanceError" role="alert" class="mt-3 text-sm text-error">{{ attendanceError }}</p>
                <div v-else-if="attendanceStats && !attendanceLoading" class="mt-5 overflow-hidden rounded-lg border border-border">
                    <div class="hidden grid-cols-[1.4fr_repeat(6,minmax(72px,1fr))] gap-3 bg-inputBg px-4 py-3 text-xs font-bold uppercase tracking-wide text-secondary lg:grid">
                        <span>{{ tAuto('Spieler') }}</span>
                        <span>{{ tAuto('Dabei') }}</span>
                        <span>{{ tAuto('Spät') }}</span>
                        <span>{{ tAuto('Entschuldigt') }}</span>
                        <span>{{ tAuto('Abwesend') }}</span>
                        <span>{{ tAuto('Nicht geprüft') }}</span>
                        <span>{{ tAuto('Quote') }}</span>
                    </div>
                    <div v-for="member in attendanceStats.members" :key="member.user_id" class="border-t border-border bg-card p-4 first:border-t-0 lg:grid lg:grid-cols-[1.4fr_repeat(6,minmax(72px,1fr))] lg:items-center lg:gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-primary">{{ member.name }}</p>
                            <p class="text-xs text-secondary">{{ member.attended }} {{ tAuto('von') }} {{ member.trainings_total }} {{ tAuto('Trainings') }}</p>
                        </div>
                        <div class="mt-3 grid grid-cols-3 gap-2 text-sm lg:contents">
                            <span class="rounded-lg bg-success/10 px-2 py-1 font-semibold text-readable-emerald lg:bg-transparent lg:p-0">{{ member.yes }}</span>
                            <span class="rounded-lg bg-air-blue/10 px-2 py-1 font-semibold text-readable-accent lg:bg-transparent lg:p-0">{{ member.late }}</span>
                            <span class="rounded-lg bg-warning/10 px-2 py-1 font-semibold text-readable-amber lg:bg-transparent lg:p-0">{{ member.excused }}</span>
                            <span class="rounded-lg bg-error/10 px-2 py-1 font-semibold text-readable-red lg:bg-transparent lg:p-0">{{ member.absent }}</span>
                            <span class="rounded-lg bg-muted px-2 py-1 font-semibold text-secondary lg:bg-transparent lg:p-0">{{ member.no_response }}</span>
                            <span class="rounded-lg border border-border px-2 py-1 font-bold text-primary lg:border-0 lg:p-0">{{ member.attendance_rate }}%</span>
                        </div>
                    </div>
                    <div v-if="!attendanceStats.members.length" class="bg-card p-4 text-sm text-secondary">
                        {{ tAuto('Noch keine Mitglieder oder Trainingseinheiten vorhanden.') }}
                    </div>
                </div>
            </section>

            <TeamCashBoxPanel
                v-if="!isPublicView"
                section-id="team-cash-box"
                :team-id="teamProfile.id"
                :team-name="teamProfile.name"
                :members="teamProfile.members || []"
                :enabled="Boolean(viewer?.has_internal_access)"
            />

            <ClubFinanceWorkspace
                v-if="!isPublicView && viewer.can_view_finance && teamProfile.club?.id"
                :club-id="teamProfile.club.id"
            />

            <div :class="isPublicView ? 'grid gap-6' : 'grid gap-6 lg:grid-cols-[1fr_320px]'">
                <section class="space-y-4">
                    <article v-for="post in visiblePosts" :key="post.id" class="rounded-lg border border-border bg-card p-4">
                        <div class="flex items-center gap-3">
                            <img :src="post.user.profile_photo_url" :alt="post.user.name" width="40" height="40" loading="lazy" decoding="async" class="h-10 w-10 rounded-full object-cover">
                            <div>
                                <Link :href="route('auth.users.show', post.user.id)" class="text-sm font-semibold text-primary hover:underline">
                                    {{ post.user.name }}
                                </Link>
                                <p class="text-xs text-secondary">{{ formatDate(post.created_at) }}</p>
                            </div>
                        </div>
                        <p class="mt-3 whitespace-pre-line text-sm leading-6 text-primary">{{ post.content }}</p>
                        <div class="mt-3 flex gap-4 text-xs text-secondary">
                            <span>{{ post.likes_count }} {{ tAuto('Likes') }}</span>
                            <span>{{ post.comments_count }} {{ tAuto('Kommentare') }}</span>
                        </div>
                    </article>
                    <div v-if="!visiblePosts.length" class="rounded-lg border border-border bg-card p-8 text-center text-sm text-secondary">
                        {{ tAuto('Noch keine sichtbaren Beiträge.') }}
                    </div>
                </section>

                <div v-if="!isPublicView" class="space-y-4">
                    <TeamRoleOffers
                        v-if="(teamProfile.role_offers || []).length"
                        id="role-offers"
                        :offers="teamProfile.role_offers || []"
                        class="scroll-mt-24"
                    />

                    <aside id="team-members" class="scroll-mt-24 rounded-lg border border-border bg-card p-4">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Mitglieder') }}</h2>
                        <div class="mt-4 space-y-3">
                            <Link v-for="member in teamProfile.members" :key="member.id" :href="route('auth.users.show', member.id)" class="flex min-w-0 items-center gap-3 rounded-lg p-2 hover:bg-inputBg focus-visible:ring-2">
                                <img :src="member.profile_photo_url" :alt="member.name" width="36" height="36" loading="lazy" decoding="async" class="h-9 w-9 rounded-full object-cover">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-primary [overflow-wrap:anywhere]" dir="auto">{{ member.name }}</p>
                                    <p class="text-xs text-secondary">{{ (Array.isArray(member.pivot?.roles) && member.pivot.roles.length ? member.pivot.roles : (typeof member.pivot?.roles === 'string' && member.pivot.roles.startsWith('[') ? JSON.parse(member.pivot.roles) : [member.pivot?.role || 'Mitglied'])).map((r) => tAuto(r)).join(' · ') }}</p>
                                </div>
                            </Link>
                            <div
                                v-for="member in (teamProfile.external_members || [])"
                                :key="`external-${member.id}`"
                                class="flex min-w-0 items-center gap-3 rounded-lg p-2"
                            >
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-inputBg text-xs font-semibold text-primary">
                                    {{ initials(member.name) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="text-sm font-medium text-primary [overflow-wrap:anywhere]" dir="auto">{{ member.name }}</p>
                                        <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-medium text-secondary">{{ tAuto('Ohne Konto') }}</span>
                                    </div>
                                    <p class="text-xs text-secondary">{{ (Array.isArray(member.pivot?.roles) && member.pivot.roles.length ? member.pivot.roles : (typeof member.pivot?.roles === 'string' && member.pivot.roles.startsWith('[') ? JSON.parse(member.pivot.roles) : [member.pivot?.role || 'Player'])).map((r) => tAuto(r)).join(' · ') }}</p>
                                </div>
                            </div>
                            <AppEmptyState
                                v-if="!(teamProfile.members.length || (teamProfile.external_members || []).length)"
                                :title="tAuto('Noch keine Mitglieder')"
                                :description="tAuto('Teammitglieder erscheinen hier, sobald sie dem Team zugeordnet wurden.')"
                                compact
                            >
                                <template #icon>
                                    <i class="las la-user-friends text-xl" aria-hidden="true"></i>
                                </template>
                            </AppEmptyState>
                        </div>
                    </aside>
                </div>
            </div>

            <section
                v-if="viewer.has_internal_access && ((teamProfile.club_teams && teamProfile.club_teams.length) || (teamProfile.pending_transfer_requests && teamProfile.pending_transfer_requests.length))"
                id="team-transfers"
                class="rounded-lg border border-border bg-card p-5"
            >
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Teamwechsel') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ tAuto('Team-Transfer') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tAuto('Wechsel sind ausschließlich zwischen Teams innerhalb desselben Vereins möglich.') }}
                        </p>
                    </div>
                </div>

                <p v-if="transferError" role="alert" class="mt-3 rounded-lg border border-error/30 bg-error/10 px-3 py-2 text-sm text-error">
                    {{ transferError }}
                </p>
                <p v-if="transferNotice" role="status" class="mt-3 rounded-lg border border-success/30 bg-success/10 px-3 py-2 text-sm text-readable-emerald">
                    {{ transferNotice }}
                </p>

                <div class="mt-4 grid gap-5 lg:grid-cols-2">
                    <form
                        v-if="teamProfile.club_teams && teamProfile.club_teams.length && (viewer.can_manage || viewer.is_member)"
                        class="rounded-lg border border-border bg-inputBg p-4"
                        @submit.prevent="submitTransferRequest"
                    >
                        <h3 class="font-bold text-primary">{{ tAuto('Transfer beantragen') }}</h3>
                        <div class="mt-3 grid gap-3">
                            <label v-if="viewer.can_manage" class="text-sm font-semibold text-primary">
                                {{ tAuto('Mitglied') }}
                                <select v-model="transferForm.user_id" required class="mt-1 min-h-11 w-full rounded-lg border border-border bg-card px-3 text-sm text-primary">
                                    <option value="">{{ tAuto('Mitglied auswählen') }}</option>
                                    <option v-for="member in teamProfile.members" :key="member.id" :value="member.id">
                                        {{ member.name }}
                                    </option>
                                </select>
                            </label>
                            <label class="text-sm font-semibold text-primary">
                                {{ tAuto('Zielteam (gleicher Verein)') }}
                                <select v-model="transferForm.target_team_id" required class="mt-1 min-h-11 w-full rounded-lg border border-border bg-card px-3 text-sm text-primary">
                                    <option value="">{{ tAuto('Zielteam auswählen') }}</option>
                                    <option v-for="clubTeam in teamProfile.club_teams" :key="clubTeam.id" :value="clubTeam.id">
                                        {{ clubTeam.name }}
                                    </option>
                                </select>
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="text-sm font-semibold text-primary">
                                    {{ tAuto('Zielrolle') }}
                                    <select v-model="transferForm.role" class="mt-1 min-h-11 w-full rounded-lg border border-border bg-card px-3 text-sm text-primary">
                                        <option value="Player">{{ tAuto('Spieler / Sportler') }}</option>
                                        <option value="Trainer">{{ tAuto('Trainer') }}</option>
                                        <option value="Co-Trainer">{{ tAuto('Co-Trainer') }}</option>
                                        <option value="Manager">{{ tAuto('Team-Manager') }}</option>
                                    </select>
                                </label>
                                <label class="text-sm font-semibold text-primary">
                                    {{ tAuto('Wirksamkeitsdatum') }}
                                    <input v-model="transferForm.effective_on" type="date" class="mt-1 min-h-11 w-full rounded-lg border border-border bg-card px-3 text-sm text-primary">
                                </label>
                            </div>
                        </div>
                        <button
                            type="submit"
                            :disabled="transferSubmitting"
                            class="mt-4 min-h-11 w-full rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-50"
                        >
                            {{ transferSubmitting ? tAuto('Wird gesendet…') : tAuto('Transfer beantragen') }}
                        </button>
                    </form>

                    <div class="rounded-lg border border-border bg-inputBg p-4">
                        <h3 class="font-bold text-primary">{{ tAuto('Offene Transfer-Anträge') }}</h3>
                        <div v-if="teamProfile.pending_transfer_requests && teamProfile.pending_transfer_requests.length" class="mt-3 space-y-3">
                            <div
                                v-for="transfer in teamProfile.pending_transfer_requests"
                                :key="transfer.id"
                                class="rounded-lg border border-border bg-card p-3"
                            >
                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-primary">{{ transfer.user_name }}</p>
                                        <p class="mt-1 text-xs text-secondary">
                                            {{ transfer.source_team_name || '—' }} → {{ transfer.target_team_name }} · {{ transfer.role }}
                                            <span v-if="transfer.effective_on"> · {{ tAuto('ab') }} {{ transfer.effective_on }}</span>
                                        </p>
                                    </div>
                                    <div v-if="transfer.can_decide" class="flex shrink-0 gap-2">
                                        <button
                                            type="button"
                                            :disabled="transferBusyId === transfer.id"
                                            class="min-h-11 rounded-lg bg-buttonPrimary px-3.5 py-2 text-xs font-bold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-50"
                                            @click="decideTransferRequest(transfer.id, 'approve')"
                                        >
                                            {{ tAuto('Genehmigen') }}
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="transferBusyId === transfer.id"
                                            class="min-h-11 rounded-lg border border-border px-3.5 py-2 text-xs font-semibold text-secondary hover:text-readable-red disabled:opacity-50"
                                            @click="decideTransferRequest(transfer.id, 'decline')"
                                        >
                                            {{ tAuto('Ablehnen') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p v-else class="mt-3 text-sm text-secondary">
                            {{ tAuto('Aktuell liegen keine offenen Transfer-Anträge für dieses Team vor.') }}
                        </p>
                    </div>
                </div>
            </section>
        </div>

        <div
            v-if="showEditModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
            :aria-label="tAuto('Team bearbeiten')"
            @click.self="showEditModal = false"
        >
            <div class="w-full max-w-lg rounded-xl border border-border bg-card p-6 shadow-xl">
                <div class="flex items-center justify-between gap-4 border-b border-border pb-3">
                    <h2 class="text-lg font-bold text-primary">{{ tAuto('Team bearbeiten') }}</h2>
                    <button
                        type="button"
                        class="rounded-lg p-1.5 text-secondary hover:bg-inputBg hover:text-primary"
                        :aria-label="tAuto('Schließen')"
                        @click="showEditModal = false"
                    >
                        <i class="las la-times text-lg"></i>
                    </button>
                </div>

                <form class="mt-4 space-y-4" @submit.prevent="submitEditProfile">
                    <div>
                        <label class="block text-sm font-medium text-primary" for="team-edit-name">{{ tAuto('Teamname') }}</label>
                        <input
                            id="team-edit-name"
                            v-model="editForm.name"
                            type="text"
                            required
                            maxlength="255"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:outline-none"
                        />
                        <p v-if="editForm.errors.name" class="mt-1 text-xs text-red-500">{{ editForm.errors.name }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary" for="team-edit-sport">{{ tAuto('Sportart') }}</label>
                        <select
                            v-if="sports.length"
                            id="team-edit-sport"
                            v-model="editForm.sport_type"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:outline-none"
                        >
                            <option value="">{{ tAuto('Auswählen') }}</option>
                            <option v-for="sport in sports" :key="sport.id" :value="sport.slug || sport.name">
                                {{ sportLabel(sport.slug || sport.name) }}
                            </option>
                        </select>
                        <input
                            v-else
                            id="team-edit-sport"
                            v-model="editForm.sport_type"
                            type="text"
                            maxlength="120"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:outline-none"
                        />
                        <p v-if="editForm.errors.sport_type" class="mt-1 text-xs text-red-500">{{ editForm.errors.sport_type }}</p>
                    </div>

                    <div v-if="sportYearPeriods.length">
                        <label class="block text-sm font-medium text-primary" for="team-edit-year">{{ tAuto('Sportjahr') }}</label>
                        <select
                            id="team-edit-year"
                            v-model="editForm.sport_year_period_id"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:outline-none"
                        >
                            <option value="">{{ tAuto('Kein Sportjahr') }}</option>
                            <option v-for="period in sportYearPeriods" :key="period.id" :value="period.id">
                                {{ period.name }}
                            </option>
                        </select>
                        <p v-if="editForm.errors.sport_year_period_id" class="mt-1 text-xs text-red-500">{{ editForm.errors.sport_year_period_id }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary" for="team-edit-description">{{ tAuto('Beschreibung') }}</label>
                        <textarea
                            id="team-edit-description"
                            v-model="editForm.description"
                            rows="4"
                            maxlength="2000"
                            :placeholder="tAuto('Kurze Vorstellung des Teams, Altersklasse oder Trainingsfokus…')"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:outline-none"
                        ></textarea>
                        <p v-if="editForm.errors.description" class="mt-1 text-xs text-red-500">{{ editForm.errors.description }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary" for="team-edit-visibility">{{ tAuto('Sichtbarkeit') }}</label>
                        <select
                            id="team-edit-visibility"
                            v-model="editForm.visibility"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:outline-none"
                        >
                            <option value="club">{{ tAuto('Vereinsintern (Standard)') }}</option>
                            <option value="public">{{ tAuto('Öffentliche Team-Visitenkarte') }}</option>
                        </select>
                        <p class="mt-1 text-xs text-secondary">
                            {{ tAuto('Auch bei öffentlicher Sicht bleiben Mitgliederliste, Dateien, Trainingsbeteiligung und interne Beiträge geschützt.') }}
                        </p>
                        <p v-if="editForm.errors.visibility" class="mt-1 text-xs text-red-500">{{ editForm.errors.visibility }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-primary" for="team-edit-join-mode">{{ tAuto('Beitritt für Vereinsmitglieder') }}</label>
                        <select
                            id="team-edit-join-mode"
                            v-model="editForm.join_mode"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary focus:border-buttonPrimary focus:outline-none"
                        >
                            <option value="inherit_club">{{ tAuto('Vereinsstandard übernehmen') }}</option>
                            <option value="approval_required">{{ tAuto('Nur nach Freigabe (Anfrage erforderlich)') }}</option>
                            <option value="direct_join">{{ tAuto('Direkt beitreten erlauben') }}</option>
                        </select>
                        <p v-if="editForm.errors.join_mode" class="mt-1 text-xs text-red-500">{{ editForm.errors.join_mode }}</p>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-border pt-4">
                        <button
                            type="button"
                            class="rounded-lg border border-border px-4 py-2 text-sm font-medium text-primary hover:bg-inputBg"
                            @click="showEditModal = false"
                        >
                            {{ tAuto('Abbrechen') }}
                        </button>
                        <button
                            type="submit"
                            :disabled="editForm.processing"
                            class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-60"
                        >
                            {{ editForm.processing ? tAuto('Speichert…') : tAuto('Speichern') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <ImageCropModal
            :show="logoCropOpen"
            :file="logoCropFile"
            :title="tAuto('Teamlogo / Profilbild')"
            shape="circle"
            :busy="imageForm.processing"
            @close="closeLogoCrop"
            @confirm="confirmLogoCrop"
        />
    </AppLayout>
</template>
