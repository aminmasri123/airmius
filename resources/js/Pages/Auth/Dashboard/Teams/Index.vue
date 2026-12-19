<script setup>
import TeamRoleOffers from '@/Components/Teams/TeamRoleOffers.vue'
import CountrySelect from "@/Components/CountrySelect.vue"
import AppLayout from "@/Components/Auth/Layouts/AppLayout.vue"
import ClubMetadataSubjectEditor from "@/Components/Clubs/ClubMetadataSubjectEditor.vue"
import AppEmptyState from "@/Components/UI/AppEmptyState.vue"
import Modal from "@/Components/Modal.vue"
import ImageCropModal from "@/Components/ImageCropModal.vue"
import SearchableSelect from "@/Components/SearchableSelect.vue"
import { useTeamsWorkspace } from "@/composables/useTeamsWorkspace"
import { useClubSwitch } from "@/composables/useClubSwitch"
import { usePermissions } from "@/composables/usePermissions"
import { communicationLabel } from "@/Pages/Auth/Dashboard/Clubs/communicationLabels"
import teamLifecycleLocalization from "@/i18n/teamLifecycleLocalization.json"
import { Head, Link, router } from "@inertiajs/vue3"
import { useI18n } from "vue-i18n"
import { computed, onMounted, ref, watch } from "vue"

defineOptions({ layout: AppLayout })

const props = defineProps({
    clubs: Array,
    sports: { type: Array, default: () => [] },
    clubRoles: { type: Array, default: () => ["owner", "admin", "manager", "member"] },
    teamRoles: { type: Array, default: () => ["Coach", "Captain", "Player"] },
    filters: { type: Object, default: () => ({}) },
    receivedInvitations: { type: Array, default: () => [] },
    startClubOnboarding: { type: Boolean, default: false },
})

const { can } = usePermissions()
const { t, te, locale, messages, mergeLocaleMessage } = useI18n({ useScope: 'global' })
Object.entries(teamLifecycleLocalization).forEach(([language, copy]) => {
    mergeLocaleMessage(language, { team_lifecycle: copy })
})
const tl = (key, values = {}) => t(`team_lifecycle.${key}`, values)
const tAuto = (value, params = {}) => {
    const source = String(value ?? '').trim()
    if (!source || locale.value === 'de') return source

    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]

    return te(source) ? t(source, params) : source
}

const teamMediaUrl = (path) => {
    if (!path) return null
    const value = String(path)
    if (value.startsWith('http') || value.startsWith('/')) return value
    const base = String(page.props.uploads?.url || '/storage').replace(/\/+$/, '')
    return `${base}/${value.replace(/^\/+/, '')}`
}

const teamImageBusyKey = ref('')
const teamImageError = ref({})
const teamImageNotice = ref({})
const teamLogoCropOpen = ref(false)
const teamLogoCropFile = ref(null)
const teamLogoCropTarget = ref(null)

const submitTeamImage = (team, field, file, onDone = null) => {
    if (!team || !file) return
    const key = `${team.id}:${field}`
    teamImageBusyKey.value = key
    teamImageError.value = { ...teamImageError.value, [team.id]: '' }
    teamImageNotice.value = { ...teamImageNotice.value, [team.id]: '' }
    router.post(
        route('auth.teams.images.update', team.id),
        { [field]: file },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                teamImageNotice.value = {
                    ...teamImageNotice.value,
                    [team.id]: field === 'logo'
                        ? tAuto('Teamlogo wurde aktualisiert.')
                        : tAuto('Titelbild wurde aktualisiert.'),
                }
            },
            onError: (errors) => {
                teamImageError.value = {
                    ...teamImageError.value,
                    [team.id]: errors[field] || tAuto('Bild konnte nicht hochgeladen werden.'),
                }
            },
            onFinish: () => {
                teamImageBusyKey.value = ''
                if (typeof onDone === 'function') onDone()
            },
        },
    )
}

const uploadTeamImage = (team, field, event) => {
    const file = event.target?.files?.[0]
    if (!file) return
    if (event.target) event.target.value = ''
    if (field === 'logo') {
        teamLogoCropTarget.value = team
        teamLogoCropFile.value = file
        teamLogoCropOpen.value = true
        return
    }
    submitTeamImage(team, field, file)
}

const closeTeamLogoCrop = () => {
    teamLogoCropOpen.value = false
    teamLogoCropFile.value = null
    teamLogoCropTarget.value = null
}

const confirmTeamLogoCrop = ({ file }) => {
    const team = teamLogoCropTarget.value
    submitTeamImage(team, 'logo', file, () => {
        closeTeamLogoCrop()
    })
}

const {
    page,
    user,
    tx,
    showClubModal,
    showNameClaimModal,
    clubNameTaken,
    nameClaimForm,
    openNameClaimModal,
    closeNameClaimModal,
    submitNameClaim,
    showTeamModal,
    showFilterModal,
    showDeleteModal,
    selectedClub,
    openClubId,
    editingClubId,
    actionNotice,
    clubModalNotice,
    deleteTarget,
    deleteConfirmation,
    deleting,
    deleteError,
    deleteReason,
    errors,
    clubCreateStep,
    clubCreateSteps,
    filtersForm,
    defaultClubForm,
    clubForm,
    inviteForms,
    teamMemberForms,
    inviteNotices,
    joinRequestNotices,
    teamForms,
    teamEditForms,
    teamEditFormFor,
    editingTeamIds,
    editTeam,
    cancelTeamEdit,
    updateTeam,
    clubEditForms,
    clubEditTabs,
    sponsorForms,
    editingSponsorIds,
    processingJoinTeamIds,
    processingJoinRequestIds,
    teamInsights,
    teamInsightsLoading,
    initials,
    sportLabel,
    clubRoleLabel,
    clubRoleList,
    teamRoleLabel,
    toggleClub,
    clubEditTabItems,
    activeClubEditTab,
    setClubEditTab,
    openClubModal,
    closeClubModal,
    nextClubStep,
    prevClubStep,
    resetClubForm,
    openTeamModal,
    closeTeamModal,
    teamFormFor,
    inviteFormFor,
    teamMemberFormFor,
    availableTeamMemberOptions,
    loadTeamInsights,
    setActionNotice,
    setInviteNotice,
    setJoinRequestNotice,
    clubForTeam,
    decrementInvitationLimit,
    openDeleteModal,
    closeDeleteModal,
    closeJobModal,
    deleteJob,
    editJob,
    editingJobId,
    isSubmittingJob,
    jobFormFor,
    jobModalNotice,
    openJobModal,
    resetJobForm,
    selectedJobClub,
    showJobModal,
    submitJob,
    confirmDelete,
    createClub,
    applyFilters,
    resetFilters,
    createTeam,
    inviteUser,
    addTeamMember,
    acceptInvitation,
    declineInvitation,
    requestJoinTeam,
    approveJoinRequest,
    declineJoinRequest,
    updateClubMemberRole,
    clubEditFormFor,
    editClub,
    cancelClubEdit,
    updateClub,
    emptySponsorForm,
    sponsorFormFor,
    resetSponsorForm,
    editSponsor,
    submitSponsor,
    deleteSponsor,
    sponsorLogoUrl,
    updateTeamMemberRole,
    removeTeamMember,
    deleteTeam,
} = useTeamsWorkspace({ props, t, te })

const { switching: switchingClub, switchClub } = useClubSwitch()
const clubVerificationLabel = (status) => ({
    verified: tAuto('Verifiziert'),
    pending_verification: tAuto('Prüfung offen'),
    rejected: tAuto('Abgelehnt'),
}[status] || tAuto('Prüfung offen'))
const clubVerificationBadgeClass = (status) => ({
    verified: 'bg-success/15 text-readable-emerald',
    pending_verification: 'bg-warning/15 text-readable-amber',
    rejected: 'bg-error/15 text-readable-red',
}[status] || 'bg-muted text-secondary')
const onClaimProofChange = (event) => {
    nameClaimForm.proof = event.target?.files?.[0] || null
}

const workspaceClub = computed(() => {
    const params = new URLSearchParams(page.url.split('?')[1])
    return params.has('club_id') ? params.get('club_id') : page.props.workspaceContext?.current?.id
})
const visibleClubs = computed(() => {
    const clubs = props.clubs ?? []
    return workspaceClub.value == null ? clubs : clubs.filter(club => String(club.id) === String(workspaceClub.value))
})
const primaryCreatableClub = computed(() => (
    visibleClubs.value.find(club => club.can_edit_teams && club.subscription_capabilities?.can_create_team !== false)
    ?? visibleClubs.value.find(club => club.can_edit_teams)
    ?? null
))

const teamSearch = ref('')
const onlyMyTeams = ref(false)
const filteredClubs = computed(() => {
    const query = teamSearch.value.trim().toLowerCase()
    return visibleClubs.value.map(club => {
        const clubMatches = !query || String(club.name || '').toLowerCase().includes(query)
        const teams = (club.teams || []).filter(team => {
            if (onlyMyTeams.value && !team.viewer_is_member && !team.can_manage) return false
            if (!query) return true
            return clubMatches
                || String(team.name || '').toLowerCase().includes(query)
                || String(team.sport_year_period?.name || '').toLowerCase().includes(query)
        })
        return { ...club, teams }
    }).filter(club => !query && !onlyMyTeams.value ? true : (club.teams.length > 0 || (clubMatchesQuery(club, query) && !onlyMyTeams.value)))
})
const clubMatchesQuery = (club, query) => Boolean(query && String(club.name || '').toLowerCase().includes(query))
const totalVisibleTeams = computed(() => filteredClubs.value.reduce((sum, club) => sum + (club.teams?.length || 0), 0))

watch(() => visibleClubs.value[0]?.id, id => {
    if (!id) {
        openClubId.value = null
        return
    }
    if (!visibleClubs.value.some(club => club.id === openClubId.value)) {
        openClubId.value = id
    }
}, { immediate: true })

const activeTeamTabs = ref({})
const teamTabFor = (team) => activeTeamTabs.value[team.id] || 'roster'
const selectTeamTab = (team, tab) => {
    activeTeamTabs.value[team.id] = tab
    if (tab === 'competition' && !teamInsights.value[team.id]) loadTeamInsights(team)
}
const teamTabItems = (team) => [
    { key: 'roster', label: tl('tabs.roster'), count: (team.users?.length || 0) + (team.external_members?.length || 0) },
    { key: 'invitations', label: tl('tabs.invitations'), count: team.pending_join_requests?.length || 0 },
    ...(team.viewer_is_member || team.can_manage ? [{ key: 'appointments', label: tl('tabs.appointments') }] : []),
    ...(team.can_view_competition_insights ? [{ key: 'competition', label: tl('tabs.competition'), count: teamInsights.value[team.id]?.events?.upcoming ?? null }] : []),
]
const formatTeamPercent = (value) => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 1 }).format(Number(value || 0))
const formatTeamDate = (value) => value
    ? new Intl.DateTimeFormat(locale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : '—'
const formatSportYearDate = (value) => {
    if (!value) return '—'
    const isoDateMatch = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/)
    const parsed = isoDateMatch
        ? new Date(Number(isoDateMatch[1]), Number(isoDateMatch[2]) - 1, Number(isoDateMatch[3]))
        : new Date(value)
    if (Number.isNaN(parsed.getTime())) return String(value)

    return new Intl.DateTimeFormat(locale.value, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    }).format(parsed)
}
const formatSportYearPeriodOption = (period) => {
    if (!period) return ''
    const range = [period.starts_on, period.ends_on].filter(Boolean).map(formatSportYearDate).join('–')
    return range ? `${period.name} · ${range}` : period.name
}
const competitionPriorityClass = (priority) => ({
    high: 'border-error/30 bg-error/10 text-readable-red',
    medium: 'border-warning/30 bg-warning/10 text-readable-amber',
    low: 'border-success/30 bg-success/10 text-readable-emerald',
}[priority] || 'border-border bg-muted text-secondary')

onMounted(() => {
    if (props.startClubOnboarding && can('club.create')) {
        openClubModal()
    }
})
</script>

<template>
    <Head :title="tAuto('Teams')" />

    <div class="space-y-5">
        <!-- HEADER -->
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold text-primary">
                    {{ tAuto('Teams') }}
                </h1>

                <p class="text-sm text-secondary">
                    {{ tAuto('Mannschaften, Kader, Rollen und Beitrittsanfragen im Überblick') }}
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    v-if="can('club.create')"
                    type="button"
                    class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm font-semibold text-primary hover:bg-muted"
                    @click="openClubModal"
                >
                    <i class="las la-building" aria-hidden="true"></i>
                    <span>{{ tAuto('Verein registrieren') }}</span>
                </button>

                <button
                    v-if="can('team.store') && primaryCreatableClub"
                    type="button"
                    class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="primaryCreatableClub.subscription_capabilities?.can_create_team === false"
                    :title="primaryCreatableClub.subscription_capabilities?.can_create_team === false ? tAuto('Teamlimit des aktuellen Plans erreicht') : ''"
                    @click="openTeamModal(primaryCreatableClub)"
                >
                    <i class="las la-plus" aria-hidden="true"></i>
                    <span>{{ tAuto('Team erstellen') }}</span>
                </button>
            </div>
        </div>

        <!-- COMPACT CLUB SWITCHER (ONLY WHEN USER HAS MULTIPLE CLUBS) -->
        <section
            v-if="(props.clubs?.length || 0) > 1"
            class="surface-card space-y-2.5 p-3.5"
            :aria-label="tAuto('Deine Vereine')"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wide text-secondary">
                    {{ tAuto('Verein wählen') }} ({{ props.clubs.length }})
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
                <button
                    type="button"
                    class="inline-flex min-h-10 items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold transition"
                    :class="workspaceClub == null
                        ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                        : 'border-border bg-card text-primary hover:bg-inputBg'"
                    :aria-pressed="workspaceClub == null"
                    :disabled="switchingClub"
                    @click="switchClub(null)"
                >
                    <i class="las la-layer-group" aria-hidden="true"></i>
                    <span>{{ tAuto('Alle Vereine') }}</span>
                    <span
                        class="rounded-full px-1.5 py-0.5 text-[11px] font-bold"
                        :class="workspaceClub == null ? 'bg-white/20 text-buttonTextPrimary' : 'bg-muted text-secondary'"
                    >
                        {{ props.clubs.length }}
                    </span>
                </button>

                <button
                    v-for="club in props.clubs"
                    :key="`switcher-${club.id}`"
                    type="button"
                    class="inline-flex min-h-10 max-w-full items-center gap-2 rounded-lg border px-3 py-2 text-sm font-semibold transition"
                    :class="String(workspaceClub) === String(club.id)
                        ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                        : 'border-border bg-card text-primary hover:bg-inputBg'"
                    :aria-pressed="String(workspaceClub) === String(club.id)"
                    :disabled="switchingClub"
                    @click="switchClub(club.id)"
                >
                    <i class="las la-building shrink-0" aria-hidden="true"></i>
                    <span class="truncate">{{ club.name }}</span>
                    <span
                        class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                        :class="String(workspaceClub) === String(club.id)
                            ? 'bg-white/20 text-buttonTextPrimary'
                            : clubVerificationBadgeClass(club.verification_status)"
                    >
                        {{ clubVerificationLabel(club.verification_status) }}
                    </span>
                </button>
            </div>
        </section>

        <!-- QUICK SEARCH & FILTER BAR -->
        <section
            v-if="visibleClubs.length"
            class="surface-card flex flex-col gap-3 p-3.5 sm:flex-row sm:items-center sm:justify-between"
            :aria-label="tAuto('Teams filtern')"
        >
            <div class="relative flex-1">
                <i class="las la-search pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-secondary" aria-hidden="true"></i>
                <input
                    v-model="teamSearch"
                    type="search"
                    class="w-full rounded-lg border border-border bg-inputBg py-2 pl-9 pr-3 text-sm text-primary placeholder:text-secondary focus:border-buttonPrimary focus:outline-none"
                    :placeholder="tAuto('Team, Sportjahr oder Verein suchen...')"
                    :aria-label="tAuto('Team, Sportjahr oder Verein suchen...')"
                />
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="inline-flex min-h-10 items-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-semibold transition"
                    :class="onlyMyTeams
                        ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                        : 'border-border bg-card text-primary hover:bg-muted'"
                    :aria-pressed="onlyMyTeams"
                    @click="onlyMyTeams = !onlyMyTeams"
                >
                    <i class="las la-user-check" aria-hidden="true"></i>
                    <span>{{ tAuto('Meine Teams') }}</span>
                </button>

                <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-semibold text-secondary">
                    {{ totalVisibleTeams }} {{ tAuto('Teams') }}
                </span>

                <button
                    v-if="teamSearch || onlyMyTeams"
                    type="button"
                    class="rounded-lg border border-border px-2.5 py-2 text-xs font-semibold text-secondary hover:bg-muted hover:text-primary"
                    @click="teamSearch = ''; onlyMyTeams = false"
                >
                    {{ tAuto('Zurücksetzen') }}
                </button>
            </div>
        </section>

        <div
            v-if="actionNotice"
            class="rounded-lg border px-4 py-3 text-sm"
            :class="actionNotice.type === 'success'
                ? 'border-success/30 bg-success/10 text-readable-emerald'
                : 'border-error/30 bg-error/10 text-readable-red'"
        >
            {{ actionNotice.message }}
        </div>

        <div
            v-if="receivedInvitations.length"
            class="space-y-3 rounded-xl border border-border bg-card p-4 sm:p-5"
        >
            <div class="flex flex-col gap-1">
                <p class="text-xs font-semibold uppercase tracking-wide text-secondary">
                    {{ tAuto('Offene Team-Einladungen') }}
                </p>
                <h2 class="text-lg font-semibold text-primary">
                    {{ tAuto('Du wurdest zu einem Team eingeladen') }}
                </h2>
                <p class="text-sm text-secondary">
                    {{ tAuto('Nimm die Einladung an, um dem Team und dem zugehörigen Verein beizutreten.') }}
                </p>
            </div>

            <div class="grid gap-3 md:grid-cols-2">
                <div
                    v-for="invitation in receivedInvitations"
                    :key="invitation.id"
                    class="rounded-lg border border-border bg-bg p-4"
                >
                    <div class="flex items-start gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-bold text-primary">
                            {{ initials(invitation.team?.name) }}
                        </div>

                        <div class="min-w-0 flex-1">
                            <h3 class="truncate font-semibold text-primary">
                                {{ invitation.team?.name || tAuto('Team') }}
                            </h3>
                            <p class="mt-1 text-sm text-secondary">
                                {{ invitation.team?.club?.name || tAuto('Verein') }} - {{ tAuto('Rolle') }}: {{ teamRoleLabel(invitation.role) }}
                            </p>
                            <p v-if="invitation.inviter?.name" class="mt-1 text-xs text-secondary">
                                {{ tAuto('Eingeladen von') }} {{ invitation.inviter.name }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                        <button
                            type="button"
                            class="inline-flex flex-1 items-center justify-center rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                            @click="acceptInvitation(invitation)"
                        >
                            {{ tAuto('Annehmen') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex flex-1 items-center justify-center rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                            @click="declineInvitation(invitation)"
                        >
                            {{ tAuto('Ablehnen') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MOBILE FILTER SHORT BAR -->
        <!-- <form
            class="rounded-xl border border-border bg-card p-3 md:hidden"
            @submit.prevent="applyFilters"
        >
            <div class="flex gap-2">
                <input
                    v-model="filtersForm.search"
                    class="min-w-0 flex-1 rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                    :placeholder="$t('Verein suchen')"
                >

                <button
                    type="submit"
                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-buttonPrimary text-buttonTextPrimary"
                    :aria-label="$t('Suchen')"
                >
                    <i class="las la-search text-xl"></i>
                </button>

                <button
                    type="button"
                    class="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-border bg-inputBg text-primary"
                    @click="showFilterModal = true"
                    :aria-label="tAuto('Filter')"
                >
                    <i class="las la-sliders-h text-xl"></i>

                    <span
                        v-if="filtersForm.sport_type || filtersForm.location"
                        class="absolute -right-1 -top-1 h-3 w-3 rounded-full bg-buttonPrimary"
                    ></span>
                </button>
            </div>
        </form> -->

        <!-- DESKTOP FILTER -->
        <!-- <form
            class="hidden gap-3 rounded-xl border border-border bg-card p-4 md:grid md:grid-cols-4"
            @submit.prevent="applyFilters"
        >
            <input
                v-model="filtersForm.search"
                class="rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                :placeholder="$t('Verein suchen')"
            >

            <SearchableSelect
                v-model="filtersForm.sport_type"
                :options="sports"
                value-key="slug"
                translation-prefix="sports"
                category-translation-prefix="sport_categories"
                :placeholder="$t('Sportart suchen')"
            />

            <input
                v-model="filtersForm.location"
                class="rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                :placeholder="$t('Ort, Stadt, PLZ oder Land')"
            >

            <button
                class="rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
            >
                {{ $t('Suchen') }}
            </button>
        </form> -->

        <!-- CLUBS -->
        <p v-if="!filteredClubs.length" class="surface-card p-5 text-sm text-secondary" role="status">
            {{ ({ de: 'Keine Vereine oder Teams in diesem Arbeitsbereich.', en: 'No clubs or teams in this workspace.', fr: 'Aucun club ni aucune équipe dans cet espace.', ar: 'لا توجد أندية أو فرق في مساحة العمل هذه.' })[page.props.locale] || 'No clubs or teams in this workspace.' }}
        </p>
        <div
            v-for="club in filteredClubs"
            :key="club.id"
            class="club-team-card space-y-4 rounded-xl border border-border bg-card p-4 sm:p-5 [overflow-wrap:anywhere]"
        >
            <!-- CLUB HEADER -->
            <div
                class="flex cursor-pointer flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between"
                @click="toggleClub(club)"
            >
                <div class="flex min-w-0 items-center gap-3 sm:basis-72 sm:grow">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-bold">
                        {{ initials(club.name) }}
                    </div>

                    <div class="min-w-0">
                        <Link
                            :href="route('auth.clubs.show', club.id)"
                            class="break-words font-semibold text-primary hover:underline"
                            @click.stop
                        >
                            {{ club.name }}
                        </Link>

                        <p class="break-words text-xs text-secondary">
                            {{ sportLabel(club.sport_type) }}
                            · {{ club.city || tAuto('Ort offen') }} {{ club.postal_code || '' }}
                            · {{ club.country || user?.country || tAuto('Land offen') }}
                            · {{ club.teams.length }} {{ tAuto('Teams') }}
                        </p>
                    </div>
                </div>

                <div class="flex min-w-0 max-w-full flex-wrap items-center gap-2 sm:justify-end [&>*]:max-w-full [overflow-wrap:anywhere]">
                    <button
                        v-if="can('team.store') && club.can_edit_teams"
                        type="button"
                        class="inline-flex min-h-10 items-center gap-1.5 rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:cursor-not-allowed disabled:opacity-50"
                        :disabled="club.subscription_capabilities?.can_create_team === false"
                        :title="club.subscription_capabilities?.can_create_team === false ? tAuto('Teamlimit des aktuellen Plans erreicht') : ''"
                        @click.stop="openTeamModal(club)"
                    >
                        <i class="las la-plus" aria-hidden="true"></i>
                        <span>{{ tAuto('Team') }}</span>
                    </button>

                    <details
                        v-if="club.can_manage || club.can_view_communication || club.can_review_sponsor_partnerships || club.has_member_card"
                        class="relative"
                        @click.stop
                    >
                        <summary class="inline-flex min-h-10 cursor-pointer list-none items-center gap-1.5 rounded-lg border border-border bg-card px-3 py-2 text-sm font-semibold text-primary hover:bg-muted">
                            <i class="las la-ellipsis-h" aria-hidden="true"></i>
                            <span>{{ tAuto('Verein') }}</span>
                        </summary>
                        <div class="absolute right-0 z-20 mt-2 w-60 rounded-xl border border-border bg-card p-1.5 shadow-lg">
                            <Link
                                v-if="club.can_manage"
                                :href="route('auth.clubs.administration', club.id)"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-primary hover:bg-muted"
                            >
                                <i class="las la-building text-base text-secondary" aria-hidden="true"></i>
                                <span>{{ tAuto('Vereinsverwaltung') }}</span>
                            </Link>
                            <button
                                v-if="club.can_manage"
                                type="button"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-primary hover:bg-muted"
                                @click="editClub(club)"
                            >
                                <i class="las la-pen text-base text-secondary" aria-hidden="true"></i>
                                <span>{{ tAuto('Daten bearbeiten') }}</span>
                            </button>
                            <Link
                                v-if="club.can_view_communication"
                                :href="route('auth.clubs.communication', club.id)"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-primary hover:bg-muted"
                            >
                                <i class="las la-bullhorn text-base text-secondary" aria-hidden="true"></i>
                                <span>{{ communicationLabel(locale, 'title') }}</span>
                            </Link>
                            <Link
                                v-if="club.can_review_sponsor_partnerships"
                                :href="route('auth.club-sponsor-partnerships.index', club.id)"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-primary hover:bg-muted"
                            >
                                <i class="las la-handshake text-base text-secondary" aria-hidden="true"></i>
                                <span>{{ tAuto('Offene Partnerschaftsanfragen') }}</span>
                            </Link>
                            <Link
                                v-if="club.has_member_card"
                                :href="`${route('auth.clubs.show', club.id)}#member-card`"
                                class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm text-primary hover:bg-muted"
                            >
                                <i class="las la-id-card text-base text-secondary" aria-hidden="true"></i>
                                <span>{{ tAuto('Mitgliedskarte') }}</span>
                            </Link>
                        </div>
                    </details>

                    <button
                        type="button"
                        class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-border text-primary hover:bg-muted"
                        :aria-expanded="openClubId === club.id"
                        :aria-label="club.name + ' · ' + tAuto('Teams')"
                        @click.stop="toggleClub(club)"
                    >
                        <i class="las text-lg" :class="openClubId === club.id ? 'la-angle-up' : 'la-angle-down'" aria-hidden="true"></i>
                    </button>
                </div>
            </div>

            <!-- CLUB EDIT -->
            <form
                v-if="openClubId === club.id && editingClubId === club.id"
                class="rounded-xl border border-border bg-bg p-4 sm:p-5"
                @submit.prevent="updateClub(club)"
            >
                <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="font-semibold text-primary">{{ tAuto('Vereinsdaten bearbeiten') }}</h2>
                        <p class="text-xs text-secondary">
                            {{ tAuto('Basisdaten, Adresse und Sportart pflegen. Offizielle Prüfung läuft separat über Admin.') }}
                        </p>
                    </div>
                    <span
                        class="w-fit rounded-full px-3 py-1 text-xs font-semibold"
                        :class="club.verification_status === 'verified'
                            ? 'bg-success/10 text-readable-emerald'
                            : club.verification_status === 'rejected'
                                ? 'bg-error/10 text-readable-red'
                                : 'bg-warning/10 text-readable-amber'"
                    >
                        {{ club.verification_status === 'verified' ? tAuto('Freigegeben') : club.verification_status === 'rejected' ? tAuto('Abgelehnt') : tAuto('Wartet auf Prüfung') }}
                    </span>
                </div>

                <div class="mb-4 flex flex-wrap gap-2 border-b border-border pb-2" role="tablist" :aria-label="tAuto('Vereinsdaten-Bereiche')">
                    <button
                        v-for="tab in clubEditTabItems"
                        :key="tab.key"
                        :id="`club-edit-tab-${club.id}-${tab.key}`"
                        type="button"
                        role="tab"
                        :aria-selected="activeClubEditTab(club) === tab.key"
                        :aria-controls="`club-edit-panel-${club.id}-${tab.key}`"
                        class="rounded-lg px-3 py-2 text-sm font-semibold transition"
                        :class="activeClubEditTab(club) === tab.key ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary hover:bg-card hover:text-primary'"
                        @click="setClubEditTab(club, tab.key)"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <div :id="`club-edit-panel-${club.id}-${activeClubEditTab(club)}`" role="tabpanel" :aria-labelledby="`club-edit-tab-${club.id}-${activeClubEditTab(club)}`" class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <label v-if="activeClubEditTab(club) === 'basis'" class="block xl:col-span-2">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Vereinsname') }}</span>
                        <input v-model="clubEditFormFor(club).name" required class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </label>

                    <label v-if="activeClubEditTab(club) === 'basis'" class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Sportart') }}</span>
                        <SearchableSelect
                            v-model="clubEditFormFor(club).sport_type"
                            class="mt-1 w-full"
                            :options="sports"
                            value-key="slug"
                            translation-prefix="sports"
                            category-translation-prefix="sport_categories"
                            :placeholder="tAuto('Sportart suchen')"
                        />
                    </label>

                    <label v-if="activeClubEditTab(club) === 'sichtbarkeit'" class="flex items-start gap-3 rounded-lg border border-border bg-card p-3 text-sm text-primary">
                        <input
                            v-model="clubEditFormFor(club).is_listed"
                            type="checkbox"
                            class="mt-1 rounded border-border bg-inputBg"
                        >
                        <span>
                            <span class="block font-semibold">{{ tAuto('Verein auflisten') }}</span>
                            <span class="block text-xs text-secondary">{{ tAuto('Der Verein darf in Vereinslisten und Auswahlfeldern sichtbar sein.') }}</span>
                        </span>
                    </label>

                    <label v-if="activeClubEditTab(club) === 'sichtbarkeit'" class="flex items-start gap-3 rounded-lg border border-border bg-card p-3 text-sm text-primary">
                        <input
                            v-model="clubEditFormFor(club).teams_are_listed"
                            type="checkbox"
                            class="mt-1 rounded border-border bg-inputBg"
                        >
                        <span>
                            <span class="block font-semibold">{{ tAuto('Teams auflisten') }}</span>
                            <span class="block text-xs text-secondary">{{ tAuto('Teams dürfen außerhalb des internen Vereinsbereichs sichtbar sein.') }}</span>
                        </span>
                    </label>

                    <label v-if="activeClubEditTab(club) === 'sichtbarkeit'" class="flex items-start gap-3 rounded-lg border border-border bg-card p-3 text-sm text-primary">
                        <input
                            v-model="clubEditFormFor(club).members_can_post_to_club"
                            type="checkbox"
                            class="mt-1 rounded border-border bg-inputBg"
                        >
                        <span>
                            <span class="block font-semibold">{{ tAuto('Vereinsbeiträge erlauben') }}</span>
                            <span class="block text-xs text-secondary">{{ tAuto('Normale Mitglieder dürfen Beiträge für den Verein erstellen.') }}</span>
                        </span>
                    </label>

                    <label v-if="activeClubEditTab(club) === 'sichtbarkeit'" class="flex items-start gap-3 rounded-lg border border-border bg-card p-3 text-sm text-primary">
                        <input
                            v-model="clubEditFormFor(club).members_can_post_to_teams"
                            type="checkbox"
                            class="mt-1 rounded border-border bg-inputBg"
                        >
                        <span>
                            <span class="block font-semibold">{{ tAuto('Teambeiträge erlauben') }}</span>
                            <span class="block text-xs text-secondary">{{ tAuto('Normale Teammitglieder dürfen Beiträge für ihre Teams erstellen.') }}</span>
                        </span>
                    </label>

                    <label v-if="activeClubEditTab(club) === 'basis'" class="block xl:col-span-2">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Vereinsnummer zur Prüfung') }}</span>
                        <input
                            v-model="clubEditFormFor(club).official_club_number"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            :placeholder="tAuto('z. B. Vereinsregister- oder Verbandsnummer')"
                        >
                        <span class="mt-1 block text-xs text-secondary">
                            {{ tAuto('Neue oder geänderte Nummern werden zur Admin-Prüfung vorgemerkt.') }}
                        </span>
                    </label>

                    <label v-if="activeClubEditTab(club) === 'adresse'" class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Land') }}</span>
                        <CountrySelect v-model="clubEditFormFor(club).country" label="Land" required />
                    </label>

                    <label v-if="activeClubEditTab(club) === 'adresse'" class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Stadt') }}</span>
                        <input v-model="clubEditFormFor(club).city" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </label>

                    <label v-if="activeClubEditTab(club) === 'adresse'" class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('PLZ') }}</span>
                        <input v-model="clubEditFormFor(club).postal_code" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </label>

                    <label v-if="activeClubEditTab(club) === 'adresse'" class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Region') }}</span>
                        <input v-model="clubEditFormFor(club).state" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </label>

                    <label v-if="activeClubEditTab(club) === 'adresse'" class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Straße') }}</span>
                        <input v-model="clubEditFormFor(club).street" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </label>

                    <label v-if="activeClubEditTab(club) === 'adresse'" class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Hausnummer') }}</span>
                        <input v-model="clubEditFormFor(club).house_number" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                    </label>

                    <div v-if="activeClubEditTab(club) === 'bank'" class="rounded-lg border border-border bg-card p-3 md:col-span-2 xl:col-span-3">
                        <p class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Bankkonto für Mitglieder-Überweisungen') }}</p>
                        <p class="mt-1 text-xs text-secondary">
                            {{ tAuto('Diese Daten werden Mitgliedern bei offenen Vereinsrechnungen angezeigt.') }}
                        </p>
                        <div class="mt-3 grid gap-3 md:grid-cols-3">
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Kontoinhaber') }}</span>
                                <input
                                    v-model="clubEditFormFor(club).sepa_account_holder"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                    :placeholder="tAuto('Name laut Bankkonto')"
                                >
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('IBAN') }}</span>
                                <input
                                    v-model="clubEditFormFor(club).sepa_iban"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                    :placeholder="'DE...'"
                                >
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('BIC') }}</span>
                                <input
                                    v-model="clubEditFormFor(club).sepa_bic"
                                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                    :placeholder="'GENODE...'"
                                >
                            </label>
                        </div>
                    </div>

                    <div v-if="activeClubEditTab(club) === 'sponsoren'" class="space-y-4 rounded-lg border border-border bg-card p-3 md:col-span-2 xl:col-span-3">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                        <p class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Vereins-Sponsoren') }}</p>
                                <p class="mt-1 text-xs text-secondary">
                                    {{ tAuto('Pflege Sponsoren, die öffentlich dem Verein zugeordnet werden.') }}
                                </p>
                            </div>
                            <span class="rounded-full bg-inputBg px-3 py-1 text-xs font-semibold text-secondary">
                                {{ club.sponsors?.length || 0 }} {{ tAuto('Sponsoren') }}
                            </span>
                        </div>

                        <div v-if="club.subscription_capabilities?.sponsors === false" class="rounded-lg border border-warning/30 bg-warning/10 p-3 text-sm text-readable-amber">
                            {{ tAuto('Sponsorenverwaltung ist ab dem Club-Plan verfügbar.') }}
                        </div>

                        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Sponsorname') }}</span>
                                <input v-model="sponsorFormFor(club).name" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tAuto('Sponsorname')">
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Kontaktperson') }}</span>
                                <input v-model="sponsorFormFor(club).contact_name" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tAuto('Ansprechpartner')">
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('E-Mail') }}</span>
                                <input v-model="sponsorFormFor(club).email" type="email" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="sponsor@example.com">
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Website') }}</span>
                                <input v-model="sponsorFormFor(club).website" type="url" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="'https://...'">
                            </label>
                            <label class="block">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Budget / Betrag') }}</span>
                                <input v-model="sponsorFormFor(club).amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" placeholder="0,00">
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="block">
                                    <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Start') }}</span>
                                    <input v-model="sponsorFormFor(club).starts_at" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                </label>
                                <label class="block">
                                    <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Ende') }}</span>
                                    <input v-model="sponsorFormFor(club).ends_at" type="date" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                </label>
                            </div>
                            <label class="block md:col-span-1 xl:col-span-3">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Logo für helle Flächen') }}</span>
                                <input v-model="sponsorFormFor(club).logo_light" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tAuto('sponsors/logo-light.webp oder https://...')">
                            </label>
                            <label class="block md:col-span-1 xl:col-span-3">
                                <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Logo für dunkle Flächen') }}</span>
                                <input v-model="sponsorFormFor(club).logo_dark" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" :placeholder="tAuto('sponsors/logo-dark.webp oder https://...')">
                            </label>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-50"
                                :disabled="club.subscription_capabilities?.sponsors === false"
                                @click="submitSponsor(club)"
                            >
                                {{ editingSponsorIds[club.id] ? tAuto('Speichern') : tAuto('Erstellen') }}
                            </button>
                            <button
                                v-if="editingSponsorIds[club.id]"
                                type="button"
                                class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary"
                                @click="resetSponsorForm(club)"
                            >
                                {{ tAuto('Abbrechen') }}
                            </button>
                        </div>

                        <div class="divide-y divide-border overflow-hidden rounded-lg border border-border">
                            <div
                                v-for="sponsor in club.sponsors || []"
                                :key="sponsor.id"
                                class="flex flex-col gap-3 bg-bg p-3 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="flex min-w-0 items-center gap-3">
                                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-inputBg text-xs font-bold text-primary">
                                        <img v-if="sponsorLogoUrl(sponsor)" :src="sponsorLogoUrl(sponsor)" :alt="sponsor.name" width="40" height="40" loading="lazy" decoding="async" class="h-full w-full object-contain p-1">
                                        <span v-else>{{ sponsor.name?.slice(0, 2)?.toUpperCase() }}</span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-semibold text-primary">{{ sponsor.name }}</p>
                                        <p class="text-xs text-secondary">
                                            {{ sponsor.amount || '-' }} EUR · {{ sponsor.starts_at || '-' }} bis {{ sponsor.ends_at || '-' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" class="rounded-lg border border-border px-3 py-1 text-sm font-semibold text-primary" @click="editSponsor(club, sponsor)">
                                        {{ tAuto('Bearbeiten') }}
                                    </button>
                                    <button type="button" class="rounded-lg border border-error px-3 py-1 text-sm font-semibold text-readable-red" @click="deleteSponsor(club, sponsor)">
                                        {{ tAuto('Löschen') }}
                                    </button>
                                </div>
                            </div>
                            <div v-if="!(club.sponsors || []).length" class="bg-bg p-4 text-sm text-secondary">
                                {{ tAuto('Noch keine Sponsoren für diesen Verein vorhanden.') }}
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted" @click="cancelClubEdit">
                        {{ tAuto('Abbrechen') }}
                    </button>
                    <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">
                        {{ tAuto('Speichern') }}
                    </button>
                </div>
            </form>

            <!-- TEAMS GRID -->
            <div
                v-if="openClubId === club.id"
                class="team-card-grid grid gap-4"
            >
                <div
                    v-for="team in club.teams"
                    :key="team.id"
                    class="min-w-0 space-y-4 rounded-xl border border-border bg-bg p-4"
                >
                    <div
                        v-if="team.cover_image"
                        class="-mx-4 -mt-4 overflow-hidden rounded-t-xl border-b border-border bg-muted"
                    >
                        <img
                            :src="teamMediaUrl(team.cover_image)"
                            :alt="team.name"
                            loading="lazy"
                            decoding="async"
                            class="h-24 w-full object-cover"
                        >
                    </div>

                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="team-identity flex min-w-0 flex-1 basis-48 items-center gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full border border-border bg-muted text-xs font-bold">
                                <img
                                    v-if="team.logo"
                                    :src="teamMediaUrl(team.logo)"
                                    :alt="team.name"
                                    loading="lazy"
                                    decoding="async"
                                    class="h-full w-full object-cover"
                                >
                                <span v-else>{{ initials(team.name) }}</span>
                            </div>

                            <div class="min-w-0">
                                <Link
                                    :href="route('auth.teams.show', team.id)"
                                    class="font-semibold text-primary hover:underline"
                                >
                                    {{ team.name }}
                                </Link>

                                <p class="text-xs text-secondary">
                                    {{ (team.users?.length || 0) + (team.external_members?.length || 0) }} {{ tAuto('Mitglieder') }}
                                </p>
                                <p class="text-xs text-secondary">
                                    {{ tAuto('Sportjahr') }}: {{ team.sport_year_period?.name || tAuto('Historisch unzugeordnet') }}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-muted px-2 py-1 text-xs text-secondary">
                                {{ tAuto('Aktiv') }}
                            </span>

                            <button
                                v-if="team.can_manage"
                                type="button"
                                class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary hover:bg-muted"
                                @click="editingTeamIds.has(team.id) ? cancelTeamEdit(team) : editTeam(team)"
                            >
                                {{ editingTeamIds.has(team.id) ? tAuto('Schließen') : tAuto('Bearbeiten') }}
                            </button>

                            <button
                                v-if="team.can_delete"
                                type="button"
                                class="rounded bg-error px-2 py-1 text-xs font-semibold text-white hover:opacity-90"
                                @click="deleteTeam(team)"
                            >
                                {{ tAuto('Löschen') }}
                            </button>
                        </div>
                    </div>

                    <ClubMetadataSubjectEditor v-if="club.can_manage" :club-id="club.id" subject-type="team" :subject-id="team.id" :subject-label="team.name" />

                    <form
                        v-if="team.can_manage && editingTeamIds.has(team.id)"
                        class="grid gap-3 rounded-lg border border-border bg-card p-3"
                        @submit.prevent="updateTeam(team)"
                    >
                        <label class="grid gap-1 text-sm font-semibold text-primary">
                            {{ tAuto('Teamname') }}
                            <input
                                v-model="teamEditFormFor(team).name"
                                required
                                class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                :placeholder="tAuto('Teamname')"
                            >
                        </label>

                        <label class="grid gap-1 text-sm font-semibold text-primary">
                            {{ tAuto('Sportjahr') }}
                            <select
                                v-model="teamEditFormFor(team).sport_year_period_id"
                                class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            >
                                <option :value="null">{{ tAuto('Keine Zuordnung (Bestandsverhalten)') }}</option>
                                <option
                                    v-for="period in (club.year_periods || [])"
                                    :key="period.id"
                                    :value="period.id"
                                >
                                    {{ formatSportYearPeriodOption(period) }}
                                </option>
                            </select>
                            <span class="text-xs font-normal text-secondary">
                                {{ tAuto('Die Auswahl steuert die Saisonplanung; bestehende Termine werden nicht verändert.') }}
                            </span>
                        </label>

                        <label class="grid gap-1 text-sm font-semibold text-primary">
                            {{ tAuto('Sportart') }}
                            <select
                                v-model="teamEditFormFor(team).sport_type"
                                class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            >
                                <option value="">{{ tAuto('Sportart offen') }}</option>
                                <option
                                    v-for="sport in sports"
                                    :key="sport.slug || sport.id"
                                    :value="sport.slug || sport.name"
                                >
                                    {{ sportLabel(sport.slug || sport.name) }}
                                </option>
                            </select>
                        </label>

                        <div class="grid gap-3 rounded-lg border border-border bg-inputBg p-3 sm:grid-cols-2">
                            <label class="grid gap-1.5 text-sm font-semibold text-primary">
                                {{ tAuto('Teamlogo / Profilbild') }}
                                <span class="text-xs font-normal text-secondary">
                                    {{ tAuto('JPG, PNG oder WebP (max. 5 MB)') }}
                                </span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    :disabled="teamImageBusyKey === `${team.id}:logo`"
                                    class="min-h-11 w-full cursor-pointer rounded-lg border border-border bg-card px-3 py-2 text-xs text-primary file:mr-3 file:rounded-md file:border-0 file:bg-buttonPrimary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-buttonTextPrimary hover:file:bg-buttonPrimaryHover disabled:opacity-60"
                                    @change="uploadTeamImage(team, 'logo', $event)"
                                >
                            </label>
                            <label class="grid gap-1.5 text-sm font-semibold text-primary">
                                {{ tAuto('Titelbild (Cover)') }}
                                <span class="text-xs font-normal text-secondary">
                                    {{ tAuto('JPG, PNG oder WebP (max. 8 MB)') }}
                                </span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    :disabled="teamImageBusyKey === `${team.id}:cover_image`"
                                    class="min-h-11 w-full cursor-pointer rounded-lg border border-border bg-card px-3 py-2 text-xs text-primary file:mr-3 file:rounded-md file:border-0 file:bg-buttonPrimary file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-buttonTextPrimary hover:file:bg-buttonPrimaryHover disabled:opacity-60"
                                    @change="uploadTeamImage(team, 'cover_image', $event)"
                                >
                            </label>
                            <p v-if="teamImageError[team.id]" role="alert" class="text-xs text-error sm:col-span-2">
                                {{ teamImageError[team.id] }}
                            </p>
                            <p v-if="teamImageNotice[team.id]" role="status" class="text-xs text-readable-emerald sm:col-span-2">
                                {{ teamImageNotice[team.id] }}
                            </p>
                        </div>

                        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <button
                                type="button"
                                class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-muted"
                                @click="cancelTeamEdit(team)"
                            >
                                {{ tAuto('Abbrechen') }}
                            </button>
                            <button
                                type="submit"
                                class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                            >
                                {{ tAuto('Speichern') }}
                            </button>
                        </div>
                    </form>

                    <TeamRoleOffers :offers="team.role_offers || []" :show-hint="team.can_update_member_roles" />
                    <div
                        class="flex flex-wrap gap-1 border-b border-border pb-2"
                        role="tablist"
                        :aria-label="tl('tab_label', { name: team.name })"
                    >
                        <button
                            v-for="tab in teamTabItems(team)"
                            :key="tab.key"
                            type="button"
                            role="tab"
                            :aria-selected="teamTabFor(team) === tab.key"
                            class="inline-flex min-h-10 max-w-full flex-wrap items-center justify-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition"
                            :class="teamTabFor(team) === tab.key
                                ? 'bg-buttonPrimary text-buttonTextPrimary'
                                : 'text-secondary hover:bg-muted hover:text-primary'"
                            @click="selectTeamTab(team, tab.key)"
                        >
                            {{ tab.label }}
                            <span
                                v-if="tab.count !== null"
                                class="rounded-full px-2 py-0.5 text-xs"
                                :class="teamTabFor(team) === tab.key ? 'bg-white/20' : 'bg-muted text-secondary'"
                            >
                                {{ tab.count }}
                            </span>
                        </button>
                    </div>

                    <section v-if="teamTabFor(team) === 'roster'" class="space-y-3" role="tabpanel">
                    <div class="space-y-2">
                        <div
                            v-for="member in team.users || []"
                            :key="member.id"
                            class="roster-person grid min-w-0 grid-cols-[2rem_minmax(0,1fr)] items-center gap-x-3 gap-y-2 rounded-lg p-2 hover:bg-muted"
                        >
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold">
                                {{ initials(member.name) }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="break-words text-sm font-medium text-primary">
                                    {{ member.name }}
                                </p>

                                <p class="text-xs text-secondary">
                                    {{ teamRoleLabel(member.pivot.role) }}
                                </p>
                            </div>

                            <div class="col-start-2 flex min-w-0 flex-wrap items-center gap-2">
                                <select
                                    v-if="team.can_update_member_roles"
                                    :value="member.pivot.role"
                                    :aria-label="`${member.name}: ${tAuto('Teamrolle')}`"
                                    class="max-w-full rounded border border-border bg-card px-2 py-1 text-xs text-primary"
                                    @change="updateTeamMemberRole(team, member, $event.target.value); $event.target.value = member.pivot.role"
                                >
                                    <option
                                        v-for="role in teamRoles"
                                        :key="role"
                                        :value="role"
                                    >
                                        {{ teamRoleLabel(role) }}
                                    </option>
                                </select>

                                <span
                                    v-else
                                    class="rounded-full bg-muted px-2 py-1 text-xs text-secondary"
                                >
                                    {{ teamRoleLabel(member.pivot.role) }}
                                </span>

                                <button
                                    v-if="member.id === user?.id || team.can_remove_members"
                                    type="button"
                                    class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary hover:border-error/40 hover:bg-error/10 hover:text-readable-red"
                                    :aria-label="`${member.name}: ${member.id === user?.id ? tAuto('Team verlassen') : tAuto('Entfernen')}`"
                                    @click="removeTeamMember(team, member)"
                                >
                                    {{ member.id === user?.id ? tAuto('Team verlassen') : tAuto('Entfernen') }}
                                </button>
                                </div>
                        </div>

                        <div
                            v-for="member in team.external_members || []"
                            :key="`external-${member.id}`"
                            class="roster-person grid min-w-0 grid-cols-[2rem_minmax(0,1fr)] items-center gap-x-3 gap-y-2 rounded-lg p-2 hover:bg-muted"
                        >
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold">
                                {{ initials(member.name) }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <p class="break-words text-sm font-medium text-primary">
                                        {{ member.name }}
                                    </p>
                                    <span class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-secondary">
                                        {{ tAuto('Ohne Konto') }}
                                    </span>
                                    <span
                                        v-if="member.invitation_status === 'pending'"
                                        class="shrink-0 rounded-full bg-buttonPrimary/15 px-2 py-0.5 text-[11px] font-medium text-primary"
                                    >
                                        {{ tAuto('Eingeladen') }}
                                    </span>
                                </div>

                                <p class="truncate text-xs text-secondary">
                                    {{ teamRoleLabel(member.pivot?.role || 'Player') }}<template v-if="member.email"> · {{ member.email }}</template>
                                </p>
                            </div>

                            <div class="col-start-2 flex min-w-0 flex-wrap items-center gap-2">
                                <span class="rounded-full bg-muted px-2 py-1 text-xs text-secondary">
                                    {{ teamRoleLabel(member.pivot?.role || 'Player') }}
                                </span>

                                <button
                                    v-if="team.can_remove_members"
                                    type="button"
                                    class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary hover:border-error/40 hover:bg-error/10 hover:text-readable-red"
                                    :aria-label="`${member.name}: ${tAuto('Entfernen')}`"
                                    @click="removeTeamMember(team, member, true)"
                                >
                                    {{ tAuto('Entfernen') }}
                                </button>
                            </div>
                        </div>

                        <AppEmptyState
                            v-if="!(team.users?.length || team.external_members?.length)"
                            :title="tAuto('Noch keine Teammitglieder')"
                            :description="tAuto('Sobald Mitglieder eingeladen wurden oder dem Team beitreten, erscheinen sie hier.')"
                            compact
                        >
                            <template #icon>
                                <i class="las la-user-friends text-xl" aria-hidden="true"></i>
                            </template>
                        </AppEmptyState>
                    </div>

                    <div
                        v-if="team.can_request_join || team.viewer_pending_join_request_id || team.pending_join_requests?.length"
                        class="space-y-2 rounded-lg border border-border bg-card p-3"
                    >
                        <button
                            v-if="team.can_request_join"
                            type="button"
                            class="w-full rounded bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary"
                            :disabled="processingJoinTeamIds.has(team.id)"
                            :class="{ 'opacity-60': processingJoinTeamIds.has(team.id) }"
                            @click="requestJoinTeam(team)"
                        >
                            {{ processingJoinTeamIds.has(team.id) ? tAuto('Wird gesendet...') : tAuto('Beitritt anfragen') }}
                        </button>

                        <p
                            v-if="joinRequestNotices[team.id]"
                            class="rounded border px-3 py-2 text-xs font-semibold"
                            :class="joinRequestNotices[team.id].type === 'success'
                                ? 'border-success/30 bg-success/10 text-readable-emerald'
                                : 'border-error/30 bg-error/10 text-readable-red'"
                        >
                            {{ joinRequestNotices[team.id].message }}
                        </p>

                        <p
                            v-else-if="team.viewer_pending_join_request_id"
                            class="rounded border border-air-blue/30 bg-air-blue/10 px-3 py-2 text-xs font-semibold text-readable-accent"
                        >
                            {{ tAuto('Deine Beitrittsanfrage wartet auf Freigabe.') }}
                        </p>

                        <div v-if="team.pending_join_requests?.length" class="space-y-2">
                            <p class="text-xs font-semibold uppercase text-secondary">
                                {{ tAuto('Offene Team-Anfragen') }}
                            </p>

                            <div
                                v-for="request in team.pending_join_requests"
                                :key="request.id"
                                class="flex flex-col gap-2 rounded border border-border bg-bg p-2 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-primary">
                                        {{ request.user?.name || tAuto('Mitglied') }}
                                    </p>
                                    <p class="truncate text-xs text-secondary">
                                        {{ request.user?.email }}
                                    </p>
                                </div>

                                <div class="flex gap-2">
                                    <button
                                        type="button"
                                        class="rounded bg-buttonPrimary px-3 py-1.5 text-xs font-semibold text-buttonTextPrimary"
                                        :disabled="processingJoinRequestIds.has(request.id)"
                                        :class="{ 'opacity-60': processingJoinRequestIds.has(request.id) }"
                                        @click="approveJoinRequest(request)"
                                    >
                                        {{ tAuto('Annehmen') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded border border-border px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted"
                                        :disabled="processingJoinRequestIds.has(request.id)"
                                        :class="{ 'opacity-60': processingJoinRequestIds.has(request.id) }"
                                        @click="declineJoinRequest(request)"
                                    >
                                        {{ tAuto('Ablehnen') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <form
                        v-if="team.can_manage_members"
                        class="space-y-3 border-t border-border pt-3"
                        @submit.prevent="addTeamMember(team)"
                    >
                        <div class="flex flex-wrap items-center gap-2">
                            <div class="inline-flex rounded-lg border border-border bg-inputBg p-0.5 text-xs">
                                <button
                                    type="button"
                                    class="rounded-md px-2.5 py-1 font-semibold transition"
                                    :class="teamMemberFormFor(team).member_type !== 'external'
                                        ? 'bg-buttonPrimary text-buttonTextPrimary'
                                        : 'text-secondary hover:text-primary'"
                                    @click="teamMemberFormFor(team).member_type = 'internal'; teamMemberFormFor(team).user_id = ''; teamMemberFormFor(team).invitation_channel = 'internal'"
                                >
                                    {{ tAuto('Intern (mit Konto)') }}
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md px-2.5 py-1 font-semibold transition"
                                    :class="teamMemberFormFor(team).member_type === 'external'
                                        ? 'bg-buttonPrimary text-buttonTextPrimary'
                                        : 'text-secondary hover:text-primary'"
                                    @click="teamMemberFormFor(team).member_type = 'external'; teamMemberFormFor(team).user_id = ''; teamMemberFormFor(team).role = 'Player'; teamMemberFormFor(team).invitation_channel = 'email'"
                                >
                                    {{ tAuto('Extern (ohne Konto)') }}
                                </button>
                            </div>

                            <input
                                v-model="teamMemberFormFor(team).search"
                                type="search"
                                :placeholder="tAuto('Mitglied suchen...')"
                                :aria-label="tAuto('Mitglied suchen...')"
                                class="min-w-[12rem] flex-1 rounded border border-border bg-inputBg px-3 py-1.5 text-xs text-primary placeholder:text-secondary"
                            >
                        </div>

                        <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem_auto]">
                            <select
                                v-model="teamMemberFormFor(team).user_id"
                                :aria-label="teamMemberFormFor(team).member_type === 'external' ? tAuto('Externes Vereinsmitglied wählen') : tAuto('Vereinsmitglied wählen')"
                                class="min-w-0 rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            >
                                <option value="">
                                    {{ teamMemberFormFor(team).member_type === 'external' ? tAuto('Externes Vereinsmitglied wählen') : tAuto('Vereinsmitglied wählen') }}
                                </option>
                                <option
                                    v-for="member in availableTeamMemberOptions(team)"
                                    :key="member.key"
                                    :value="member.key"
                                >
                                    {{ member.name }}<template v-if="member.email"> · {{ member.email }}</template><template v-if="member.type === 'external'"> ({{ tAuto('Ohne Konto') }})</template>
                                </option>
                            </select>

                            <select
                                v-model="teamMemberFormFor(team).role"
                                :disabled="teamMemberFormFor(team).member_type === 'external'"
                                :aria-label="tAuto('Teamrolle')"
                                class="rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary disabled:opacity-60"
                            >
                                <option
                                    v-for="role in (team.can_update_member_roles ? teamRoles : ['Player'])"
                                    :key="role"
                                    :value="role"
                                >
                                    {{ teamRoleLabel(role) }}
                                </option>
                            </select>

                            <button
                                type="submit"
                                class="rounded bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                                :disabled="!teamMemberFormFor(team).user_id"
                            >
                                {{ tAuto('Hinzufügen') }}
                            </button>
                        </div>
                    </form>
                    </section>

                    <section v-if="teamTabFor(team) === 'invitations'" class="space-y-3" role="tabpanel">
                    <form
                        v-if="team.can_manage_members"
                        class="flex flex-col gap-2 sm:flex-row"
                        @submit.prevent="inviteUser(team)"
                    >
                        <input
                            v-model="inviteFormFor(team).email"
                            type="email"
                            :aria-label="tAuto('E-Mail')"
                            :placeholder="tAuto('E-Mail')"
                            class="min-w-0 flex-1 rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >

                        <button
                            class="rounded bg-buttonPrimary px-3 py-2 text-sm text-buttonTextPrimary disabled:opacity-50"
                            :disabled="club.subscription_capabilities?.member_invitation_remaining_today === 0"
                        >
                            {{ tAuto('Einladen') }}
                        </button>
                    </form>

                    <p
                        v-if="club.subscription_capabilities?.member_invitation_daily_limit"
                        class="text-xs text-secondary"
                    >
                        {{ tAuto('Free-Limit') }}: {{ club.subscription_capabilities.member_invitation_remaining_today }} {{ tAuto('von') }} {{ club.subscription_capabilities.member_invitation_daily_limit }} {{ tAuto('Einladungen heute übrig.') }}
                    </p>

                    <p
                        v-if="inviteNotices[team.id]"
                        class="rounded-lg border px-3 py-2 text-xs font-semibold"
                        :class="inviteNotices[team.id].type === 'success'
                            ? 'border-success/30 bg-success/10 text-readable-emerald'
                            : 'border-error/30 bg-error/10 text-readable-red'"
                    >
                        {{ inviteNotices[team.id].message }}
                    </p>
                    </section>

                    <section
                        v-if="teamTabFor(team) === 'appointments'"
                        class="space-y-3"
                        role="tabpanel"
                    >
                        <p class="text-sm text-secondary">{{ tl('appointments_description') }}</p>
                        <Link :href="route('auth.family-calendar.index')" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">
                            <i class="las la-calendar-check" /> {{ tl('tabs.appointments') }}
                        </Link>
                    </section>

                    <section
                        v-if="teamTabFor(team) === 'competition'"
                        class="space-y-4"
                        role="tabpanel"
                        :aria-label="tl('competition.title')"
                    >
                        <div>
                            <h3 class="text-base font-bold text-primary">{{ tl('competition.title') }}</h3>
                            <p class="mt-1 text-sm text-secondary">{{ tl('competition.intro') }}</p>
                        </div>

                        <div
                            v-if="teamInsightsLoading.has(team.id)"
                            class="rounded-xl border border-border bg-card p-4 text-sm text-secondary"
                            role="status"
                        >
                            {{ tl('competition.loading') }}
                        </div>

                        <div
                            v-else-if="teamInsights[team.id]?.error"
                            class="flex flex-col gap-3 rounded-xl border border-error/30 bg-error/10 p-4 sm:flex-row sm:items-center sm:justify-between"
                            role="alert"
                        >
                            <p class="text-sm font-semibold text-readable-red">{{ teamInsights[team.id].error }}</p>
                            <button
                                type="button"
                                class="rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red"
                                @click="loadTeamInsights(team, true)"
                            >
                                {{ tl('competition.retry') }}
                            </button>
                        </div>

                        <template v-else-if="teamInsights[team.id]">
                            <div class="grid grid-cols-2 gap-2 lg:grid-cols-4">
                                <div class="rounded-xl border border-border bg-card p-3">
                                    <p class="text-xs text-secondary">{{ tl('competition.members') }}</p>
                                    <p class="mt-1 text-xl font-bold text-primary">{{ teamInsights[team.id].members || 0 }}</p>
                                </div>
                                <div class="rounded-xl border border-border bg-card p-3">
                                    <p class="text-xs text-secondary">{{ tl('competition.upcoming_events') }}</p>
                                    <p class="mt-1 text-xl font-bold text-primary">{{ teamInsights[team.id].events?.upcoming || 0 }}</p>
                                </div>
                                <div class="rounded-xl border border-border bg-card p-3">
                                    <p class="text-xs text-secondary">{{ tl('competition.response_rate') }}</p>
                                    <p class="mt-1 text-xl font-bold text-primary">{{ formatTeamPercent(teamInsights[team.id].participation?.response_rate_30d) }} %</p>
                                </div>
                                <div class="rounded-xl border border-border bg-card p-3">
                                    <p class="text-xs text-secondary">{{ tl('competition.open_fees') }}</p>
                                    <p class="mt-1 text-xl font-bold text-primary">{{ teamInsights[team.id].fees?.counts?.open || 0 }}</p>
                                </div>
                            </div>

                            <div class="rounded-xl border border-border bg-card p-4">
                                <h4 class="text-sm font-bold text-primary">{{ tl('competition.next_event') }}</h4>
                                <template v-if="teamInsights[team.id].events?.next">
                                    <p class="mt-2 font-semibold text-primary">{{ teamInsights[team.id].events.next.title }}</p>
                                    <p class="text-sm text-secondary">{{ formatTeamDate(teamInsights[team.id].events.next.start_time) }}</p>
                                    <div class="mt-3 grid grid-cols-3 gap-2 text-center">
                                        <div class="rounded-lg bg-muted p-2">
                                            <p class="text-lg font-bold text-primary">{{ teamInsights[team.id].events.next.participation?.responded || 0 }}</p>
                                            <p class="text-xs text-secondary">{{ tl('competition.responded') }}</p>
                                        </div>
                                        <div class="rounded-lg bg-muted p-2">
                                            <p class="text-lg font-bold text-primary">{{ teamInsights[team.id].events.next.participation?.missing || 0 }}</p>
                                            <p class="text-xs text-secondary">{{ tl('competition.missing') }}</p>
                                        </div>
                                        <div class="rounded-lg bg-muted p-2">
                                            <p class="text-lg font-bold text-primary">{{ formatTeamPercent(teamInsights[team.id].events.next.participation?.attendance_rate) }} %</p>
                                            <p class="text-xs text-secondary">{{ tl('competition.attendance') }}</p>
                                        </div>
                                    </div>
                                </template>
                                <p v-else class="mt-2 text-sm text-secondary">{{ tl('competition.no_next_event') }}</p>
                            </div>

                            <div class="grid gap-3 lg:grid-cols-2">
                                <div class="rounded-xl border border-border bg-card p-4">
                                    <h4 class="text-sm font-bold text-primary">{{ tl('competition.missing_responses') }}</h4>
                                    <div v-if="teamInsights[team.id].participation?.missing_responses?.length" class="mt-3 flex flex-wrap gap-2">
                                        <span
                                            v-for="member in teamInsights[team.id].participation.missing_responses"
                                            :key="member.id"
                                            class="rounded-full bg-warning/10 px-3 py-1 text-xs font-semibold text-readable-amber"
                                        >
                                            {{ member.name }}
                                        </span>
                                    </div>
                                    <p v-else class="mt-2 text-sm text-secondary">{{ tl('competition.all_responded') }}</p>
                                </div>

                                <div class="rounded-xl border border-border bg-card p-4">
                                    <h4 class="text-sm font-bold text-primary">{{ tl('competition.season') }}</h4>
                                    <p class="mt-2 text-sm font-semibold text-primary">
                                        {{ teamInsights[team.id].team_organizer?.season_plan?.planning_state === 'planned'
                                            ? tl('competition.planned')
                                            : tl('competition.needs_more_events') }}
                                    </p>
                                </div>
                            </div>

                            <div class="rounded-xl border border-border bg-card p-4">
                                <h4 class="text-sm font-bold text-primary">{{ tl('competition.actions') }}</h4>
                                <div v-if="teamInsights[team.id].team_actions?.length" class="mt-3 space-y-2">
                                    <div
                                        v-for="action in teamInsights[team.id].team_actions"
                                        :key="action.key"
                                        class="flex flex-col gap-2 rounded-lg border p-3 sm:flex-row sm:items-center sm:justify-between"
                                        :class="competitionPriorityClass(action.priority)"
                                    >
                                        <span class="text-sm font-semibold">
                                            {{ tl(`competition.action.${action.key}`, { count: action.count || 0 }) }}
                                        </span>
                                        <span class="text-xs font-bold uppercase">
                                            {{ tl(`competition.priority.${action.priority}`) }}
                                        </span>
                                    </div>
                                </div>
                                <p v-else class="mt-2 text-sm text-secondary">{{ tl('competition.no_actions') }}</p>
                            </div>
                        </template>

                        <p v-else class="rounded-xl border border-border bg-card p-4 text-sm text-secondary">
                            {{ tl('competition.empty') }}
                        </p>
                    </section>
                </div>

                <AppEmptyState
                    v-if="!club.teams?.length"
                    class="md:col-span-2 xl:col-span-3"
                    :title="tAuto('Noch keine Teams')"
                    :description="tAuto('Lege das erste Team für diesen Verein an, damit Mitglieder, Trainings und Events sauber zugeordnet werden können.')"
                    compact
                >
                    <template #icon>
                        <i class="las la-users text-xl" aria-hidden="true"></i>
                    </template>
                </AppEmptyState>
            </div>

            <!-- CLUB MEMBERS -->
            <div
                v-if="openClubId === club.id"
                class="rounded-xl border border-border bg-bg p-4"
            >
                <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h2 class="font-semibold text-primary">
                            {{ tAuto('Vereinsmitglieder') }}
                        </h2>

                        <p class="text-xs text-secondary">
                            {{ tAuto('Admins und Manager pflegen Rollen; nur der aktuelle Owner überträgt die Inhaberschaft.') }}
                        </p>
                    </div>

                    <span class="rounded-full bg-muted px-3 py-1 text-xs text-secondary">
                        {{ club.users?.length || 0 }} {{ tAuto('Mitglieder') }}
                    </span>
                </div>

                <div class="grid gap-2 md:grid-cols-2">
                    <div
                        v-for="member in club.users"
                        :key="member.id"
                        class="club-person flex min-w-0 flex-wrap items-center gap-3 rounded-lg border border-border bg-card p-3"
                    >
                        <img
                            v-if="member.profile_photo_thumb"
                            :src="member.profile_photo_thumb"
                            :alt="member.name"
                            width="36"
                            height="36"
                            loading="lazy"
                            decoding="async"
                            class="h-9 w-9 shrink-0 rounded-full object-cover"
                        >

                        <div
                            v-else
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-primary"
                        >
                            {{ initials(member.name) }}
                        </div>

                        <div class="min-w-0 grow basis-36">
                            <p class="text-sm font-medium text-primary">
                                {{ member.name }}
                            </p>

                            <p v-if="club.can_manage && member.email" class="text-xs text-secondary">
                                {{ member.email }}
                            </p>
                        </div>

                        <select
                            v-if="club.can_manage && (Number(member.id) !== Number(club.owner_id) || Number(club.owner_id) === Number(user?.id))"
                            v-model="member.pivot.role"
                            :aria-label="`${member.name}: ${tAuto('Vereinsrolle')}`"
                            class="rounded border border-border bg-inputBg px-2 py-1 text-xs text-primary"
                            @change="updateClubMemberRole(club, member)"
                        >
                            <option
                                v-for="role in clubRoles.filter((role) => role !== 'owner' || Number(club.owner_id) === Number(user?.id))"
                                :key="role"
                                :value="role"
                            >
                                {{ clubRoleLabel(role) }}
                            </option>
                        </select>

                        <span
                            v-else
                            class="rounded-full bg-muted px-2 py-1 text-xs text-secondary"
                        >
                            {{ clubRoleList(member).map(clubRoleLabel).join(', ') }}
                        </span>
                    </div>

                    <AppEmptyState
                        v-if="!club.users?.length"
                        class="md:col-span-2"
                        :title="tAuto('Noch keine Vereinsmitglieder')"
                        :description="tAuto('Eingeladene oder angenommene Mitglieder erscheinen hier mit ihren Rollen.')"
                        compact
                    >
                        <template #icon>
                            <i class="las la-id-badge text-xl" aria-hidden="true"></i>
                        </template>
                    </AppEmptyState>
                </div>
            </div>

            <!-- JOBS -->
            <div
                v-if="openClubId === club.id"
                class="rounded-xl border border-border bg-bg p-4"
            >
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Engagement') }}</p>
                        <h2 class="mt-1 text-lg font-semibold text-primary">
                            {{ tAuto('Jobs & Ehrenamt') }}
                        </h2>

                        <p class="text-xs text-secondary">
                            {{ tAuto('Veröffentliche bezahlte Stellen, Ehrenamtsrollen und konkrete Aufgaben direkt auf der Jobs-Seite.') }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-muted px-3 py-1 text-xs text-secondary">
                            {{ club.jobs?.length || 0 }} {{ tAuto('Einträge') }}
                        </span>
                        <Link
                            v-if="club.can_view_recruiting ?? club.can_manage_jobs"
                            :href="route('auth.recruiting-pipeline.index')"
                            class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                        >
                            {{ t('recruiting_pipeline.page_title') }}
                        </Link>
                        <button
                            v-if="club.can_edit_jobs"
                            type="button"
                            class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary"
                            @click="openJobModal(club)"
                        >
                            {{ tAuto('Eintrag hinzufügen') }}
                        </button>
                    </div>
                </div>

                <form
                    v-if="false"
                    class="grid gap-3 rounded-lg border border-border bg-card p-4 md:grid-cols-2"
                    @submit.prevent="submitJob(club)"
                >
                    <input
                        v-model="jobFormFor(club).title"
                        required
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        :placeholder="tAuto('Titel, z.B. Jugendtrainer U15')"
                    >

                    <select
                        v-model="jobFormFor(club).type"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    >
                        <option value="volunteer">{{ tAuto('Ehrenamt') }}</option>
                        <option value="professional">{{ tAuto('Beruf / bezahlte Stelle') }}</option>
                    </select>

                    <input
                        v-model="jobFormFor(club).location"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        :placeholder="tAuto('Ort / Remote')"
                    >

                    <input
                        v-model="jobFormFor(club).workload"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        :placeholder="tAuto('Umfang, z.B. 6 Std./Woche')"
                    >

                    <input
                        v-model="jobFormFor(club).employment_type"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        :placeholder="tAuto('Art, z.B. Teilzeit, Minijob, Ehrenamt')"
                    >

                    <input
                        v-model="jobFormFor(club).contact_email"
                        type="email"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        :placeholder="tAuto('Kontakt E-Mail')"
                    >

                    <input
                        v-model="jobFormFor(club).application_url"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary md:col-span-2"
                        :placeholder="tAuto('Externer Bewerbungslink optional')"
                    >

                    <textarea
                        v-model="jobFormFor(club).description"
                        required
                        rows="4"
                        class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary md:col-span-2"
                        :placeholder="tAuto('Beschreibung, Aufgaben, Voraussetzungen')"
                    ></textarea>

                    <label class="flex items-center gap-2 text-sm text-primary">
                        <input
                            v-model="jobFormFor(club).is_published"
                            type="checkbox"
                            class="rounded border-border bg-inputBg"
                        >
                        {{ tAuto('Auf Webseite veröffentlichen') }}
                    </label>

                    <div class="flex gap-2 md:justify-end">
                        <button
                            v-if="editingJobId"
                            type="button"
                            class="rounded-lg border border-border px-4 py-2 text-sm text-primary"
                            @click="resetJobForm(club)"
                        >
                            {{ tAuto('Abbrechen') }}
                        </button>

                        <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">
                            {{ editingJobId ? tAuto('Aktualisieren') : tAuto('Stelle erstellen') }}
                        </button>
                    </div>
                </form>

                <div class="mt-4 grid gap-3 lg:grid-cols-2">
                    <article
                        v-for="job in club.jobs"
                        :key="job.id"
                        class="relative isolate min-w-0 rounded-lg border border-border bg-card p-4 [overflow-wrap:anywhere] [&_button]:relative [&_button]:z-10"
                        :class="job.is_published && 'transition hover:border-air-blue hover:shadow-sm focus-within:ring-2 focus-within:ring-air-blue'"
                    >
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0">
                                <span
                                    class="rounded-full px-2 py-1 text-xs"
                                    :class="job.type === 'volunteer'
                                        ? 'bg-air-green/15 text-readable-emerald'
                                        : 'bg-air-blue/15 text-readable-accent'"
                                >
                                    {{ job.type === 'volunteer' ? tAuto('Ehrenamt') : tAuto('Beruf') }}
                                </span>

                                <h3 class="mt-3 font-semibold text-primary">
                                    <Link
                                        v-if="job.is_published"
                                        :href="route('guest.jobs', { job_id: job.id })"
                                        class="text-readable-accent underline underline-offset-4 after:absolute after:inset-0"
                                    >
                                        {{ job.title }} <span aria-hidden="true">→</span>
                                    </Link>
                                    <template v-else>{{ job.title }}</template>
                                </h3>

                                <p class="mt-1 break-words text-xs text-secondary">
                                    {{ job.location || tAuto('Ort offen') }} · {{ job.workload || tAuto('Umfang offen') }} · {{ job.employment_type || tAuto('Art offen') }}
                                </p>
                            </div>

                            <span
                                class="rounded-full px-2 py-1 text-xs"
                                :class="job.is_published ? 'bg-air-green/15 text-readable-emerald' : 'bg-muted text-secondary'"
                            >
                                {{ job.is_published ? tAuto('Online') : tAuto('Entwurf') }}
                                <span v-if="job.audience === 'members'"> · {{ t('recruiting.audience.members') }}</span>
                            </span>
                        </div>

                        <p class="mt-3 line-clamp-3 text-sm text-secondary">
                            {{ job.description }}
                        </p>

                        <div
                            v-if="job.contact_email || job.application_url"
                            class="mt-3 flex flex-wrap gap-2 text-xs"
                        >
                            <a
                                v-if="job.contact_email"
                                :href="`mailto:${job.contact_email}`"
                                class="relative z-10 rounded-full border border-border px-3 py-1 text-secondary hover:bg-muted hover:text-primary"
                            >
                                {{ tAuto('Kontakt') }}: {{ job.contact_email }}
                            </a>
                            <a
                                v-if="job.application_url"
                                :href="job.application_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="relative z-10 rounded-full border border-air-blue/30 px-3 py-1 text-readable-accent hover:bg-air-blue/10"
                            >
                                {{ tAuto('Bewerbungslink prüfen') }}
                            </a>
                        </div>

                        <div v-if="club.can_edit_jobs || club.can_delete_jobs" class="mt-4 grid grid-cols-2 gap-2 sm:flex">
                            <button
                                v-if="club.can_edit_jobs"
                                type="button"
                                class="rounded border border-border px-3 py-2 text-sm text-primary hover:bg-muted"
                                @click="editJob(club, job)"
                            >
                                {{ tAuto('Bearbeiten') }}
                            </button>

                            <button
                                v-if="club.can_delete_jobs"
                                type="button"
                                class="rounded bg-error px-3 py-2 text-sm text-white"
                                @click="deleteJob(job)"
                            >
                                {{ tAuto('Löschen') }}
                            </button>
                        </div>
                    </article>

                    <div
                        v-if="!club.jobs?.length"
                        class="rounded-lg border border-dashed border-border bg-card p-5 text-sm text-secondary lg:col-span-2"
                    >
                        <p class="font-semibold text-primary">{{ tAuto('Noch keine Stellen veröffentlicht.') }}</p>
                        <p class="mt-1">
                            {{ tAuto('Lege den ersten Eintrag an, damit interessierte Menschen passende Jobs oder Ehrenamtsrollen finden.') }}
                        </p>
                        <button
                            v-if="club.can_edit_jobs"
                            type="button"
                            class="mt-4 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary"
                            @click="openJobModal(club)"
                        >
                            {{ tAuto('Ersten Eintrag erstellen') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MOBILE FILTER MODAL -->
    <Teleport to="body">
        <div
            v-if="showFilterModal"
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/60"
            @click.self="showFilterModal = false"
        >
            <div class="flex h-full w-full flex-col bg-card sm:h-auto sm:max-h-[90vh] sm:max-w-lg sm:rounded-2xl sm:border sm:border-border sm:shadow-xl">
                <div class="shrink-0 border-b border-border bg-card p-4">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-semibold text-primary">{{ tAuto('Filter') }}</h2>

                            <p class="mt-1 text-sm text-secondary">
                                {{ tAuto('Suche nach Vereinen, Sportart oder Ort.') }}
                            </p>
                        </div>

                        <button
                            type="button"
                            class="rounded-lg border border-border px-3 py-1 text-secondary hover:border-borderHover hover:text-primary"
                            @click="showFilterModal = false"
                        >
                            ✕
                        </button>
                    </div>
                </div>

                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                    <div>
                        <label class="block text-sm font-semibold text-primary">
                            {{ tAuto('Verein suchen') }}
                        </label>

                        <input
                            v-model="filtersForm.search"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            :placeholder="tAuto('Verein suchen')"
                        >
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-primary">
                            {{ tAuto('Sportart') }}
                        </label>

                        <SearchableSelect
                            v-model="filtersForm.sport_type"
                            class="mt-1"
                            :options="sports"
                            value-key="slug"
                            translation-prefix="sports"
                            category-translation-prefix="sport_categories"
                            :placeholder="tAuto('Sportart suchen')"
                        />
                    </div>

                    <div>
                        <label class="block text-sm font-semibold text-primary">
                            {{ tAuto('Ort') }}
                        </label>

                        <input
                            v-model="filtersForm.location"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            :placeholder="tAuto('Ort, Stadt, PLZ oder Land')"
                        >
                    </div>
                </div>

                <div class="shrink-0 border-t border-border bg-card p-4">
                    <div class="flex gap-3">
                        <button
                            type="button"
                            class="flex-1 rounded-lg border border-border px-4 py-3 font-semibold text-secondary hover:border-borderHover hover:text-primary"
                            @click="resetFilters"
                        >
                            {{ tAuto('Zurücksetzen') }}
                        </button>

                        <button
                            type="button"
                            class="flex-1 rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                            @click="applyFilters"
                        >
                            {{ tAuto('Anwenden') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- CLUB CREATE WIZARD MODAL -->
    <Teleport to="body">
        <div
            v-if="showClubModal"
            class="fixed inset-0 z-[80] flex items-center justify-center bg-black/60"
            @click.self="closeClubModal"
        >
            <div class="flex h-full w-full flex-col bg-card sm:h-auto sm:max-h-[92vh] sm:max-w-2xl sm:rounded-2xl sm:border sm:border-border sm:shadow-xl">
                <div class="shrink-0 border-b border-border bg-card p-4">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-semibold text-primary">
                                {{ tAuto('Verein registrieren') }}
                            </h2>

                            <p class="mt-1 text-sm text-secondary">
                                {{ tAuto('Schritt') }} {{ clubCreateStep }} {{ tAuto('von') }} {{ clubCreateSteps.length }}
                            </p>
                        </div>

                        <button
                            type="button"
                            class="shrink-0 rounded-lg border border-border px-3 py-1 text-secondary hover:border-borderHover hover:text-primary"
                            @click="closeClubModal"
                        >
                            ✕
                        </button>
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-2">
                        <button
                            v-for="step in clubCreateSteps"
                            :key="step.number"
                            type="button"
                            class="rounded-full px-2 py-2 text-xs font-semibold transition"
                            :class="clubCreateStep === step.number
                                ? 'bg-buttonPrimary text-buttonTextPrimary'
                                : clubCreateStep > step.number
                                    ? 'bg-air-green/15 text-readable-emerald'
                                    : 'bg-inputBg text-secondary'"
                            @click="clubCreateStep = step.number"
                        >
                            {{ step.label }}
                        </button>
                    </div>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto p-4">
                    <div
                        v-if="clubModalNotice"
                        class="mb-4 rounded-lg border border-error/30 bg-error/10 px-4 py-3 text-sm text-readable-red"
                    >
                        {{ clubModalNotice }}
                    </div>

                    <section v-if="clubCreateStep === 1" class="space-y-4">
                        <div>
                            <h3 class="text-base font-semibold text-primary">
                                {{ tAuto('Basisdaten') }}
                            </h3>

                            <p class="mt-1 text-sm text-secondary">
                                {{ tAuto('Name, Sportart und Land des Vereins. Nach dem Absenden prüft Airmius den Antrag.') }}
                            </p>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-primary">
                                {{ tAuto('Vereinsname') }}
                            </label>

                            <input
                                v-model="clubForm.name"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                                :class="clubForm.errors.name ? 'border-error' : ''"
                                :placeholder="tAuto('Vereinsname')"
                                required
                            >
                            <p v-if="clubForm.errors.name" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.name }}</p>

                            <div
                                v-if="clubNameTaken"
                                class="mt-3 space-y-2 rounded-xl border border-warning/40 bg-warning/10 p-3 text-xs text-primary"
                            >
                                <p class="font-semibold">
                                    {{ tAuto('Gehört dieser Vereinsname rechtlich eurem Verein?') }}
                                </p>
                                <p class="text-secondary">
                                    {{ tAuto('Melde einen Namensanspruch mit Begründung und optionalem Nachweis (z. B. Vereinsregisterauszug). Admins und Moderatoren prüfen den Fall.') }}
                                </p>
                                <button
                                    type="button"
                                    class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                                    @click="openNameClaimModal(clubForm.name)"
                                >
                                    <i class="las la-flag" aria-hidden="true"></i>
                                    <span>{{ tAuto('Namensanspruch melden') }}</span>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-primary">
                                {{ tAuto('Sportart') }}
                            </label>

                            <SearchableSelect
                                v-model="clubForm.sport_type"
                                class="mt-1 w-full"
                                :options="sports"
                                value-key="slug"
                                translation-prefix="sports"
                                category-translation-prefix="sport_categories"
                                :placeholder="tAuto('Sportart suchen')"
                            />
                            <p v-if="clubForm.errors.sport_type" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.sport_type }}</p>
                        </div>

                        <label
                            :class="[
                                'flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm text-primary transition',
                                clubForm.is_official ? 'border-air-blue bg-air-blue/10' : 'border-border bg-bg',
                            ]"
                        >
                            <input
                                v-model="clubForm.is_official"
                                type="checkbox"
                                class="sr-only"
                            >
                            <span
                                :class="[
                                    'mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-lg border text-sm transition',
                                    clubForm.is_official
                                        ? 'border-air-blue bg-air-blue text-on-accent'
                                        : 'border-border bg-inputBg text-transparent',
                                ]"
                            >
                                <i class="las la-check"></i>
                            </span>
                            <span>
                                <span class="block font-semibold">{{ tAuto('Offizielle Prüfung beantragen') }}</span>
                                <span class="block text-secondary">{{ tAuto('Der Verein wird erst nach Admin-Freigabe öffentlich sichtbar und als offiziell markiert.') }}</span>
                            </span>
                        </label>

                        <div v-if="clubForm.is_official">
                            <label class="block text-sm font-semibold text-primary">
                                {{ tAuto('Vereinsnummer zur Prüfung') }}
                            </label>

                            <input
                                v-model="clubForm.official_club_number"
                                class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                                :class="clubForm.errors.official_club_number ? 'border-error' : ''"
                                :placeholder="tAuto('z. B. Vereinsregister- oder Verbandsnummer')"
                            >
                            <p v-if="clubForm.errors.official_club_number" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.official_club_number }}</p>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-primary">
                                {{ tAuto('Land') }}
                            </label>

                            <CountrySelect v-model="clubForm.country" label="Land" required />
                            <p v-if="clubForm.errors.country" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.country }}</p>
                        </div>
                    </section>

                    <section v-if="clubCreateStep === 2" class="space-y-4">
                        <div>
                            <h3 class="text-base font-semibold text-primary">
                                {{ tAuto('Adresse & Bankkonto') }}
                            </h3>

                            <p class="mt-1 text-sm text-secondary">
                                {{ tAuto('Optional: Standort und Bankkonto für Mitglieder-Überweisungen eintragen.') }}
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <input v-model="clubForm.city" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.city ? 'border-error' : ''" :placeholder="tAuto('Stadt')">
                                <p v-if="clubForm.errors.city" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.city }}</p>
                            </div>
                            <div>
                                <input v-model="clubForm.postal_code" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.postal_code ? 'border-error' : ''" :placeholder="tAuto('PLZ')">
                                <p v-if="clubForm.errors.postal_code" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.postal_code }}</p>
                            </div>
                            <div>
                                <input v-model="clubForm.state" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.state ? 'border-error' : ''" :placeholder="tAuto('Region')">
                                <p v-if="clubForm.errors.state" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.state }}</p>
                            </div>
                            <div>
                                <input v-model="clubForm.street" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.street ? 'border-error' : ''" :placeholder="tAuto('Straße')">
                                <p v-if="clubForm.errors.street" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.street }}</p>
                            </div>
                            <div>
                                <input v-model="clubForm.house_number" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.house_number ? 'border-error' : ''" :placeholder="tAuto('Hausnummer')">
                                <p v-if="clubForm.errors.house_number" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.house_number }}</p>
                            </div>
                            <div class="rounded-lg border border-border bg-card p-3 sm:col-span-2">
                                <p class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Bankkonto für Vereinsrechnungen') }}</p>
                                <p class="mt-1 text-xs text-secondary">
                                    {{ tAuto('Diese Daten werden Mitgliedern angezeigt, wenn sie offene Vereinsrechnungen per Überweisung zahlen.') }}
                                </p>

                                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <input v-model="clubForm.sepa_account_holder" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.sepa_account_holder ? 'border-error' : ''" :placeholder="tAuto('Kontoinhaber')">
                                        <p v-if="clubForm.errors.sepa_account_holder" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.sepa_account_holder }}</p>
                                    </div>
                                    <div>
                                <input v-model="clubForm.sepa_iban" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.sepa_iban ? 'border-error' : ''" :placeholder="tAuto('IBAN')">
                                        <p v-if="clubForm.errors.sepa_iban" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.sepa_iban }}</p>
                                    </div>
                                    <div>
                                <input v-model="clubForm.sepa_bic" class="w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary" :class="clubForm.errors.sepa_bic ? 'border-error' : ''" :placeholder="tAuto('BIC')">
                                        <p v-if="clubForm.errors.sepa_bic" class="mt-1 text-xs text-readable-red">{{ clubForm.errors.sepa_bic }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section v-if="clubCreateStep === 3" class="space-y-4">
                        <div>
                            <h3 class="text-base font-semibold text-primary">
                                {{ tAuto('Prüfen') }}
                            </h3>

                            <p class="mt-1 text-sm text-secondary">
                                {{ tAuto('Kontrolliere die Angaben vor dem Absenden. Der Verein wird als Antrag gespeichert.') }}
                            </p>
                        </div>

                        <div class="rounded-xl border border-border bg-inputBg p-4">
                            <div class="space-y-3 text-sm">
                                <p><strong>{{ tAuto('Verein') }}:</strong> {{ clubForm.name || '-' }}</p>
                                <p><strong>{{ tAuto('Sportart') }}:</strong> {{ sportLabel(clubForm.sport_type) }}</p>
                                <p><strong>{{ tAuto('Offizielle Prüfung') }}:</strong> {{ clubForm.is_official ? tAuto('Beantragt') : tAuto('Nicht beantragt') }}</p>
                                <p v-if="clubForm.is_official"><strong>{{ tAuto('Vereinsnummer zur Prüfung') }}:</strong> {{ clubForm.official_club_number || '-' }}</p>
                                <p><strong>{{ tAuto('Status nach Absenden') }}:</strong> {{ tAuto('Wartet auf Prüfung') }}</p>
                                <p><strong>{{ tAuto('Land') }}:</strong> {{ clubForm.country || '-' }}</p>
                                <p>
                                    <strong>{{ tAuto('Adresse') }}:</strong>
                                    {{ clubForm.street || '-' }}
                                    {{ clubForm.house_number || '' }},
                                    {{ clubForm.postal_code || '' }}
                                    {{ clubForm.city || '' }}
                                </p>
                                <p><strong>{{ tAuto('Region') }}:</strong> {{ clubForm.state || '-' }}</p>
                                <p><strong>{{ tAuto('Kontoinhaber') }}:</strong> {{ clubForm.sepa_account_holder || '-' }}</p>
                                <p><strong>IBAN:</strong> {{ clubForm.sepa_iban || '-' }}</p>
                                <p><strong>BIC:</strong> {{ clubForm.sepa_bic || '-' }}</p>
                            </div>
                        </div>
                    </section>
                </div>

                <div class="shrink-0 border-t border-border bg-card p-4">
                    <div class="flex gap-3">
                        <button
                            type="button"
                            class="flex-1 rounded-lg border border-border px-4 py-3 font-semibold text-secondary hover:border-borderHover hover:text-primary disabled:opacity-50"
                            :disabled="clubCreateStep === 1"
                            @click="prevClubStep"
                        >
                            {{ tAuto('Zurück') }}
                        </button>

                        <button
                            v-if="clubCreateStep < clubCreateSteps.length"
                            type="button"
                            class="flex-1 rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                            @click="nextClubStep"
                        >
                            {{ tAuto('Weiter') }}
                        </button>

                        <button
                            v-else
                            type="button"
                            class="flex-1 rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="clubForm.processing"
                            @click="createClub"
                        >
                            {{ clubForm.processing ? tAuto('Speichert...') : tAuto('Speichern') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>

    <!-- TEAM MODAL -->
    <Modal :show="showTeamModal" @close="closeTeamModal">
        <div v-if="selectedClub" class="space-y-4">
            <h2 class="font-bold text-primary">
                {{ tAuto('Team erstellen') }}
            </h2>

            <input
                v-model="teamFormFor(selectedClub).name"
                class="w-full rounded border border-border bg-inputBg p-3 text-primary"
                :placeholder="tAuto('Teamname')"
            >

            <p v-if="errors.name" class="text-sm text-readable-red">
                {{ errors.name }}
            </p>

            <SearchableSelect
                v-model="teamFormFor(selectedClub).sport_type"
                :options="sports"
                value-key="slug"
                translation-prefix="sports"
                category-translation-prefix="sport_categories"
                :placeholder="tAuto('Sportart suchen')"
            />

            <p v-if="errors.club_id" class="text-sm text-readable-red">
                {{ errors.club_id }}
            </p>

            <p v-if="errors.sport_type" class="text-sm text-readable-red">
                {{ errors.sport_type }}
            </p>

            <label
                v-if="selectedClub.can_create_teams_globally || selectedClub.team_creation_departments?.length"
                class="grid gap-1 text-sm font-semibold text-primary"
            >
                {{ tAuto('Abteilung') }}
                <select
                    v-model="teamFormFor(selectedClub).club_department_id"
                    class="rounded border border-border bg-inputBg p-3 text-primary"
                >
                    <option v-if="selectedClub.can_create_teams_globally" :value="null">
                        {{ tAuto('Keine Zuordnung') }}
                    </option>
                    <option
                        v-for="department in (selectedClub.team_creation_departments || [])"
                        :key="department.id"
                        :value="department.id"
                    >
                        {{ department.name }}
                    </option>
                </select>
            </label>

            <p v-if="errors.club_department_id" class="text-sm text-readable-red">
                {{ errors.club_department_id }}
            </p>

            <label class="grid gap-1 text-sm font-semibold text-primary">
                {{ tAuto('Sportjahr') }}
                <select
                    v-model="teamFormFor(selectedClub).sport_year_period_id"
                    class="rounded border border-border bg-inputBg p-3 text-primary"
                >
                    <option :value="null">{{ tAuto('Keine Zuordnung') }}</option>
                    <option
                        v-for="period in (selectedClub.year_periods || [])"
                        :key="period.id"
                        :value="period.id"
                    >
                        {{ formatSportYearPeriodOption(period) }}
                    </option>
                </select>
            </label>

            <p v-if="errors.sport_year_period_id" class="text-sm text-readable-red">
                {{ errors.sport_year_period_id }}
            </p>

            <button
                @click="createTeam"
                class="w-full rounded bg-buttonPrimary py-3 text-buttonTextPrimary"
            >
                {{ tAuto('Erstellen') }}
            </button>
        </div>
    </Modal>

    <Modal :show="showJobModal" max-width="xl" @close="closeJobModal">
        <form
            v-if="selectedJobClub"
            class="space-y-5"
            @submit.prevent="submitJob(selectedJobClub)"
            aria-labelledby="job-modal-title"
        >
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-secondary">
                    {{ selectedJobClub.name }}
                </p>
                <h2 id="job-modal-title" class="mt-1 text-lg font-bold text-primary">
                    {{ editingJobId ? tAuto('Eintrag bearbeiten') : tAuto('Jobs- oder Ehrenamtsangebot erstellen') }}
                </h2>
                <p class="mt-2 text-sm text-secondary">
                    {{ tAuto('Beschreibe die Aufgabe klar genug, damit Interessierte sofort verstehen, ob sie passt und wie sie Kontakt aufnehmen können.') }}
                </p>
            </div>

            <div
                v-if="jobModalNotice"
                class="rounded-lg border px-4 py-3 text-sm"
                role="alert"
                :class="jobModalNotice.type === 'success'
                    ? 'border-success/30 bg-success/10 text-readable-emerald'
                    : 'border-error/30 bg-error/10 text-readable-red'"
            >
                {{ jobModalNotice.message }}
            </div>

            <section class="space-y-3">
                <h3 class="text-sm font-semibold text-primary">{{ tAuto('Was wird gesucht?') }}</h3>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block sm:col-span-2">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Titel') }} *</span>
                        <input
                            v-model="jobFormFor(selectedJobClub).title"
                            required
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            :placeholder="tAuto('z.B. Jugendtrainer U15')"
                        >
                        <span v-if="errors.title" class="mt-1 block text-xs text-readable-red">{{ errors.title }}</span>
                    </label>

                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Kategorie') }}</span>
                        <select
                            v-model="jobFormFor(selectedJobClub).type"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                        >
                            <option value="volunteer">{{ tAuto('Ehrenamt') }}</option>
                            <option value="professional">{{ tAuto('Beruf / bezahlte Stelle') }}</option>
                        </select>
                        <span v-if="errors.type" class="mt-1 block text-xs text-readable-red">{{ errors.type }}</span>
                    </label>

                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Art') }}</span>
                        <input
                            v-model="jobFormFor(selectedJobClub).employment_type"
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            :placeholder="tAuto('Teilzeit, Minijob, Ehrenamt')"
                        >
                        <span v-if="errors.employment_type" class="mt-1 block text-xs text-readable-red">{{ errors.employment_type }}</span>
                    </label>

                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ t('recruiting.criteria.sport') }}</span>
                        <select v-model="jobFormFor(selectedJobClub).sport_id" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary">
                            <option value="">{{ t('recruiting.criteria.no_sport') }}</option>
                            <option v-for="sport in sports" :key="sport.id" :value="sport.id">{{ sportLabel(sport.slug || sport.name) }}</option>
                        </select>
                        <span v-if="errors.sport_id" class="mt-1 block text-xs text-readable-red">{{ errors.sport_id }}</span>
                    </label>

                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ t('recruiting.criteria.minimum_experience') }}</span>
                        <select v-model="jobFormFor(selectedJobClub).minimum_experience_level" class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary">
                            <option value="">{{ t('recruiting.criteria.no_minimum') }}</option>
                            <option v-for="level in ['beginner', 'intermediate', 'advanced', 'expert', 'elite']" :key="level" :value="level">{{ t(`recruiting.experience.${level}`) }}</option>
                        </select>
                        <span v-if="errors.minimum_experience_level" class="mt-1 block text-xs text-readable-red">{{ errors.minimum_experience_level }}</span>
                    </label>
                </div>
            </section>

            <section class="space-y-3">
                <h3 class="text-sm font-semibold text-primary">{{ tAuto('Rahmen') }}</h3>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Adresse / Ort') }}</span>
                        <input
                            v-model="jobFormFor(selectedJobClub).location"
                            autocomplete="address-line1"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            :placeholder="tAuto('Sportanlage, Adresse, Stadt oder Remote')"
                        >
                        <span v-if="errors.location" class="mt-1 block text-xs text-readable-red">{{ errors.location }}</span>
                    </label>

                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Umfang') }}</span>
                        <input
                            v-model="jobFormFor(selectedJobClub).workload"
                            autocomplete="off"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            :placeholder="tAuto('z.B. 6 Std./Woche')"
                        >
                        <span v-if="errors.workload" class="mt-1 block text-xs text-readable-red">{{ errors.workload }}</span>
                    </label>
                </div>
            </section>

            <section class="space-y-3">
                <h3 class="text-sm font-semibold text-primary">{{ tAuto('Beschreibung & Kontakt') }}</h3>

                <label class="block">
                    <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Beschreibung') }} *</span>
                    <textarea
                        v-model="jobFormFor(selectedJobClub).description"
                        required
                        rows="5"
                        class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                        :placeholder="tAuto('Aufgaben, Voraussetzungen, Zeitraum und was die Person wissen sollte.')"
                    ></textarea>
                    <span v-if="errors.description" class="mt-1 block text-xs text-readable-red">{{ errors.description }}</span>
                </label>

                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Kontakt E-Mail') }}</span>
                        <input
                            v-model="jobFormFor(selectedJobClub).contact_email"
                            type="email"
                            autocomplete="email"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            placeholder="kontakt@verein.de"
                        >
                        <span v-if="errors.contact_email" class="mt-1 block text-xs text-readable-red">{{ errors.contact_email }}</span>
                    </label>

                    <label class="block">
                        <span class="text-xs font-semibold uppercase text-secondary">{{ tAuto('Externer Bewerbungslink optional') }}</span>
                        <input
                            v-model="jobFormFor(selectedJobClub).application_url"
                            type="url"
                            inputmode="url"
                            autocomplete="url"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                            :placeholder="'https://formular.verein.de'"
                        >
                        <span v-if="errors.application_url" class="mt-1 block text-xs text-readable-red">{{ errors.application_url }}</span>
                        <span class="mt-1 block text-xs text-secondary">
                            {{ tAuto('Nur ausfüllen, wenn Interessierte zusätzlich auf ein externes Formular weitergeleitet werden sollen.') }}
                        </span>
                    </label>
                </div>
            </section>

            <label class="block">
                <span class="text-xs font-semibold uppercase text-secondary">{{ t('recruiting.audience.label') }}</span>
                <select
                    v-model="jobFormFor(selectedJobClub).audience"
                    :disabled="jobFormFor(selectedJobClub).is_published && !selectedJobClub.can_publish_jobs"
                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-3 text-sm text-primary"
                >
                    <option value="public">{{ t('recruiting.audience.public') }}</option>
                    <option value="members">{{ t('recruiting.audience.members') }}</option>
                </select>
                <span v-if="errors.audience" class="mt-1 block text-xs text-readable-red">{{ errors.audience }}</span>
            </label>

            <label class="flex items-start gap-3 rounded-lg border border-border bg-bg p-3 text-sm text-primary">
                <input
                    v-model="jobFormFor(selectedJobClub).is_published"
                    type="checkbox"
                    :disabled="!selectedJobClub.can_publish_jobs"
                    class="mt-1 rounded border-border bg-inputBg"
                >
                <span>
                    <span class="block font-semibold">{{ tAuto('Auf Webseite veröffentlichen') }}</span>
                    <span class="block text-xs text-secondary">{{ tAuto('Wenn deaktiviert, bleibt der Eintrag als Entwurf im Dashboard.') }}</span>
                </span>
            </label>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button
                    type="button"
                    class="rounded-lg border border-border px-4 py-3 text-sm font-semibold text-primary hover:bg-muted"
                    @click="closeJobModal"
                >
                    {{ tAuto('Abbrechen') }}
                </button>
                <button
                    class="rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-60"
                    :disabled="isSubmittingJob"
                    :aria-busy="isSubmittingJob"
                >
                    {{ isSubmittingJob ? tAuto('Wird gespeichert…') : (editingJobId ? tAuto('Aktualisieren') : tAuto('Eintrag erstellen')) }}
                </button>
            </div>
        </form>
    </Modal>

    <Modal :show="showDeleteModal" max-width="md" @close="closeDeleteModal">
        <div v-if="deleteTarget" class="space-y-4">
            <div>
                <h2 class="text-lg font-bold text-primary">{{ deleteTarget.title }}</h2>
                <p class="mt-2 text-sm text-secondary">{{ deleteTarget.description }}</p>
            </div>

            <div class="rounded-lg border border-error/30 bg-error/10 p-3 text-sm text-readable-red">
                {{ tAuto('Bitte gib') }} <strong>{{ deleteTarget.confirmText || 'delete' }}</strong> {{ tAuto('ein, um die Aktion zu bestätigen.') }}
            </div>

            <p v-if="deleteError" id="team-action-error" role="alert" class="rounded-lg border border-error/30 bg-error/10 p-3 text-sm text-readable-red">
                {{ deleteError }}
            </p>

            <label class="block">
                <span class="text-sm font-semibold text-primary">{{ tAuto('Bestätigung') }}</span>
                <input
                    v-model="deleteConfirmation"
                    :aria-describedby="deleteError ? 'team-action-error' : undefined"
                    :disabled="deleting"
                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    :placeholder="deleteTarget.confirmText || 'delete'"
                    autocomplete="off"
                >
            </label>

            <label v-if="deleteTarget.requiresReason" class="block">
                <span class="text-sm font-semibold text-primary">{{ tAuto('Begründung') }}</span>
                <textarea
                    v-model="deleteReason"
                    rows="4"
                    class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    :placeholder="tAuto('Warum möchtest du dieses Team verlassen?')"
                ></textarea>
                <p class="mt-1 text-xs text-secondary">{{ tAuto('Die Begründung wird an die Vereinsverantwortlichen gesendet.') }}</p>
            </label>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <button
                    type="button"
                    class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted"
                    @click="closeDeleteModal"
                >
                    {{ tAuto('Abbrechen') }}
                </button>
                <button
                    type="button"
                    class="rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
                    :disabled="deleting || deleteConfirmation !== (deleteTarget.confirmText || 'delete')"
                    @click="confirmDelete"
                >
                    {{ deleteTarget.buttonLabel || tAuto('Endgültig löschen') }}
                </button>
            </div>
        </div>
    </Modal>

    <!-- CLUB NAME CLAIM MODAL -->
    <Modal :show="showNameClaimModal" max-width="2xl" @close="closeNameClaimModal">
        <form class="space-y-4 p-5 sm:p-6" @submit.prevent="submitNameClaim">
            <div class="flex items-start justify-between gap-4 border-b border-border pb-3">
                <div>
                    <h2 class="text-lg font-bold text-primary">
                        {{ tAuto('Namensanspruch für Verein melden') }}
                    </h2>
                    <p class="mt-1 text-sm text-secondary">
                        {{ tAuto('Beschreibe kurz, warum dieser Vereinsname rechtlich zu eurem Verein gehört. Admins und Moderatoren prüfen deine Meldung.') }}
                    </p>
                </div>
                <button
                    type="button"
                    class="rounded-lg p-2 text-secondary hover:bg-muted hover:text-primary"
                    :aria-label="tAuto('Schließen')"
                    @click="closeNameClaimModal"
                >
                    <i class="las la-times text-xl"></i>
                </button>
            </div>

            <div class="space-y-3">
                <div>
                    <label class="block text-sm font-medium text-primary">
                        {{ tAuto('Beanspruchter Vereinsname') }} *
                    </label>
                    <input
                        v-model="nameClaimForm.claimed_name"
                        type="text"
                        required
                        class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2.5 text-sm text-primary"
                    >
                    <p v-if="nameClaimForm.errors.claimed_name" class="mt-1 text-xs text-readable-red">
                        {{ nameClaimForm.errors.claimed_name }}
                    </p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-primary">
                        {{ tAuto('Begründung / Sachverhalt') }} *
                    </label>
                    <textarea
                        v-model="nameClaimForm.reason"
                        rows="4"
                        required
                        minlength="10"
                        :placeholder="tAuto('z. B. Wir sind der eingetragene Verein laut Vereinsregister, Vorstand/Vertretungsberechtigung liegt vor ...')"
                        class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2.5 text-sm text-primary"
                    ></textarea>
                    <p v-if="nameClaimForm.errors.reason" class="mt-1 text-xs text-readable-red">
                        {{ nameClaimForm.errors.reason }}
                    </p>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-secondary">
                            {{ tAuto('Registergericht / Behörde (optional)') }}
                        </label>
                        <input
                            v-model="nameClaimForm.registry_authority"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >
                        <p v-if="nameClaimForm.errors.registry_authority" class="mt-1 text-xs text-readable-red">
                            {{ nameClaimForm.errors.registry_authority }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-secondary">
                            {{ tAuto('Vereinsregisternummer (optional)') }}
                        </label>
                        <input
                            v-model="nameClaimForm.registry_number"
                            type="text"
                            :placeholder="tAuto('z. B. VR 1234')"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >
                        <p v-if="nameClaimForm.errors.registry_number" class="mt-1 text-xs text-readable-red">
                            {{ nameClaimForm.errors.registry_number }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-secondary">
                            {{ tAuto('Offizielle Vereinsnummer (optional)') }}
                        </label>
                        <input
                            v-model="nameClaimForm.official_club_number"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-secondary">
                            {{ tAuto('Website (optional)') }}
                        </label>
                        <input
                            v-model="nameClaimForm.website_url"
                            type="url"
                            :placeholder="'https://...'"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >
                        <p v-if="nameClaimForm.errors.website_url" class="mt-1 text-xs text-readable-red">
                            {{ nameClaimForm.errors.website_url }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-secondary">
                            {{ tAuto('Kontakt-E-Mail (optional)') }}
                        </label>
                        <input
                            v-model="nameClaimForm.contact_email"
                            type="email"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >
                        <p v-if="nameClaimForm.errors.contact_email" class="mt-1 text-xs text-readable-red">
                            {{ nameClaimForm.errors.contact_email }}
                        </p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-secondary">
                            {{ tAuto('Telefon (optional)') }}
                        </label>
                        <input
                            v-model="nameClaimForm.contact_phone"
                            type="text"
                            class="mt-1 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        >
                        <p v-if="nameClaimForm.errors.contact_phone" class="mt-1 text-xs text-readable-red">
                            {{ nameClaimForm.errors.contact_phone }}
                        </p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-medium text-secondary">
                        {{ tAuto('Nachweis hochladen (optional, PDF/JPG/PNG/WEBP, max. 8 MB)') }}
                    </label>
                    <input
                        type="file"
                        accept=".pdf,.jpg,.jpeg,.png,.webp"
                        class="mt-1 block w-full text-sm text-secondary file:mr-3 file:rounded-lg file:border file:border-border file:bg-card file:px-3 file:py-2 file:text-xs file:font-semibold file:text-primary hover:file:bg-inputBg"
                        @change="onClaimProofChange"
                    >
                    <p v-if="nameClaimForm.errors.proof" class="mt-1 text-xs text-readable-red">
                        {{ nameClaimForm.errors.proof }}
                    </p>
                </div>
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
                <button
                    type="button"
                    class="rounded-lg border border-border px-4 py-2.5 text-sm font-semibold text-primary hover:bg-muted"
                    @click="closeNameClaimModal"
                >
                    {{ tAuto('Abbrechen') }}
                </button>
                <button
                    type="submit"
                    class="rounded-lg bg-buttonPrimary px-4 py-2.5 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-50"
                    :disabled="nameClaimForm.processing"
                >
                    {{ nameClaimForm.processing ? tAuto('Wird gesendet …') : tAuto('Namensanspruch einreichen') }}
                </button>
            </div>
        </form>
    </Modal>

    <ImageCropModal
        :show="teamLogoCropOpen"
        :file="teamLogoCropFile"
        :title="tAuto('Teamlogo / Profilbild')"
        shape="circle"
        :busy="Boolean(teamLogoCropTarget && teamImageBusyKey === `${teamLogoCropTarget.id}:logo`)"
        @close="closeTeamLogoCrop"
        @confirm="confirmTeamLogoCrop"
    />
</template>

<style scoped>
/* Use the space beside the sidebar, not the overall viewport width. */
.team-card-grid {
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 26rem), 1fr));
}
.club-team-card {
    container: club-team / inline-size;
}
.club-person > * {
    max-width: 100%;
}
@container club-team (max-width: 20rem) {
    .team-identity {
        flex-direction: column;
        align-items: flex-start;
    }
    .team-identity > div:last-child {
        width: 100%;
    }
    .roster-person {
        grid-template-columns: minmax(0, 1fr);
    }
    .roster-person > div:last-child {
        grid-column: 1;
    }
}
</style>
