<script setup>
import CountrySelect from '@/Components/CountrySelect.vue'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import AppLoadingState from '@/Components/UI/AppLoadingState.vue'
import SportSelect from '@/Components/UI/SportSelect.vue'
import Modal from '@/Components/Modal.vue'
import ClubAccessManager from '@/Components/ClubMemberships/ClubAccessManager.vue'
import ClubGovernanceSection from '@/Components/Clubs/ClubGovernanceSection.vue'
import ClubMasterDataChangeRequestsPanel from '@/Components/Clubs/ClubMasterDataChangeRequestsPanel.vue'
import ClubMetadataSection from '@/Components/Clubs/ClubMetadataSection.vue'
import ClubPolicyDocumentsSection from '@/Components/Clubs/ClubPolicyDocumentsSection.vue'
import ClubYearPeriodsSection from '@/Components/Clubs/ClubYearPeriodsSection.vue'
import TeamsClubJobsSection from '@/Components/Teams/TeamsClubJobsSection.vue'
import TeamsJobModal from '@/Components/Teams/TeamsJobModal.vue'
import { useTeamsJobs } from '@/composables/useTeamsJobs'
import organizationTranslations from '@/i18n/clubOrganizationLocalization.json'
import { confirmDialog } from '@/services/dialogService'
import { Link, router, usePage } from '@inertiajs/vue3'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    clubProfile: { type: Object, required: true },
    viewer: { type: Object, required: true },
    administrationMembers: { type: Array, default: () => [] },
    sports: { type: Array, default: () => [] },
    canViewAuditLogs: { type: Boolean, default: false },
    auditLogs: { type: Array, default: () => [] },
    clubJobsWorkspace: { type: Object, default: null },
})

const page = usePage()
const jobsNotice = ref(null)
const setJobsNotice = (type, message) => {
    jobsNotice.value = type ? { type, message } : null
}

const openJobDeleteConfirm = async ({ title, description, route: routeName, params, successMessage, errorMessage }) => {
    const confirmed = await confirmDialog({
        title,
        message: description,
        confirmText: 'Löschen',
        cancelText: 'Abbrechen',
        tone: 'danger',
    })
    if (!confirmed) return
    router.delete(route(routeName, params), {
        preserveScroll: true,
        onSuccess: () => setJobsNotice('success', successMessage),
        onError: () => setJobsNotice('error', errorMessage),
    })
}

const {
    closeJobModal,
    deleteJob,
    editJob,
    editingJobId,
    isSubmittingJob,
    jobFormFor,
    jobModalNotice,
    openJobModal,
    selectedJobClub,
    showJobModal,
    submitJob,
} = useTeamsJobs({
    openDeleteModal: openJobDeleteConfirm,
    setActionNotice: setJobsNotice,
})

const { t, te, locale, messages } = useI18n()
const tAuto = (source) => messages.value?.[locale.value]?.auto?.[source] || (te(source) ? t(source) : source)
const organizationText = computed(() => organizationTranslations[locale.value] || organizationTranslations.de)
const ot = (key) => organizationText.value[key] || organizationTranslations.de[key] || key

const canManageWorkspace = computed(() => Boolean(props.viewer?.can_manage || props.viewer?.can_view_metadata || props.viewer?.can_view_finance))
const canManageAccess = computed(() => Boolean(props.viewer?.can_manage))
const canViewYearPeriods = computed(() => Boolean(props.viewer?.is_member || props.viewer?.can_manage))
const canViewMasterData = computed(() => Boolean(props.viewer?.can_manage || props.viewer?.can_view_metadata || props.viewer?.can_view_finance))
const canViewAudit = computed(() => Boolean(props.canViewAuditLogs))

const auditSearch = ref('')
const auditCategory = ref('all')

const auditCategoryFor = (type) => {
    const value = String(type || '')
    if (/^club\.(invoice|payment|donation|sepa|funding_program|procurement|finance|bank_transaction|contribution_rule|deletion\.financial)/.test(value)) {
        return 'finance'
    }
    if (/^club\.(member|membership_|role_|permission_delegation|recruiting)/.test(value)) {
        return 'members'
    }
    if (/^club\.(organization|governance|year_period|policy_document|custom_field|category|number_range|metadata_subject|legal_master_data|contact_master_data|master_data_change|branding|platform)/.test(value)) {
        return 'organization'
    }
    if (/^club\.(event|team|competition|season_plan|sport_year|service_hour|inventory|learning)/.test(value)) {
        return 'sport'
    }
    return 'other'
}

const filteredAuditLogs = computed(() => {
    const q = auditSearch.value.trim().toLowerCase()
    return (props.auditLogs || []).filter((entry) => {
        if (auditCategory.value !== 'all' && auditCategoryFor(entry.type) !== auditCategory.value) {
            return false
        }
        if (!q) return true
        const haystack = [
            entry.label,
            entry.type,
            entry.actor?.name,
            entry.actor?.email,
        ].filter(Boolean).join(' ').toLowerCase()
        return haystack.includes(q)
    })
})

const formatAuditDateTime = (value) => {
    if (!value) return '—'
    try {
        return new Date(value).toLocaleString(locale.value || 'de-DE', {
            dateStyle: 'medium',
            timeStyle: 'short',
        })
    } catch {
        return value
    }
}

const tabs = computed(() => [
    { key: 'structure', label: 'Struktur', icon: 'las la-sitemap' },
    { key: 'governance', label: 'Gremien', icon: 'las la-users-cog' },
    canManageAccess.value ? { key: 'access', label: 'Rollen & Zugriffe', icon: 'las la-user-shield' } : null,
    props.clubJobsWorkspace ? { key: 'jobs', label: 'Jobs & Ehrenamt', icon: 'las la-hands-helping' } : null,
    { key: 'documents', label: 'Dokumente', icon: 'las la-file-contract' },
    canViewYearPeriods.value ? { key: 'year-periods', label: 'Vereinsjahre', icon: 'las la-calendar-alt' } : null,
    canViewMasterData.value ? { key: 'masterdata', label: 'Stammdaten & Metadaten', icon: 'las la-sliders-h' } : null,
    canViewAudit.value ? { key: 'audit', label: 'Audit-Log', icon: 'las la-history' } : null,
].filter(Boolean))

const resolveInitialTab = () => {
    if (typeof window === 'undefined') return 'structure'
    const requested = new URLSearchParams(window.location.search).get('tab')
    return ['structure', 'governance', 'access', 'jobs', 'documents', 'year-periods', 'masterdata', 'audit'].includes(requested) ? requested : 'structure'
}

const activeTab = ref(resolveInitialTab())
const selectTab = (tabKey) => {
    activeTab.value = tabKey
    if (typeof window === 'undefined') return
    const url = new URL(window.location.href)
    if (tabKey === 'structure') url.searchParams.delete('tab')
    else url.searchParams.set('tab', tabKey)
    window.history.replaceState({}, '', `${url.pathname}${url.search}${url.hash}`)
}

watch(tabs, (available) => {
    if (!available.some((tab) => tab.key === activeTab.value)) {
        activeTab.value = available[0]?.key || 'structure'
    }
}, { immediate: true })

// Organization (T22-01) state
const organization = ref({
    departments: [],
    locations: [],
    training_groups: [],
    team_assignments: [],
    can_manage: false,
})
const organizationLoading = ref(true)
const organizationSaving = ref(false)
const organizationError = ref('')
const organizationSuccess = ref('')
const organizationBaseUrl = `/api/v1/clubs/${encodeURIComponent(props.clubProfile.id)}/organization`

const canEditOrganization = computed(() => organization.value.can_edit === true
    || (!Object.hasOwn(organization.value, 'can_edit') && organization.value.can_manage === true))
const canDeleteOrganization = computed(() => organization.value.can_delete === true
    || (!Object.hasOwn(organization.value, 'can_delete') && organization.value.can_manage === true))
const canEditTeamAssignments = computed(() => organization.value.can_edit_team_assignments === true
    || (!Object.hasOwn(organization.value, 'can_edit_team_assignments') && organization.value.can_manage === true))
const canCreateOrganizationItem = (type) => {
    const key = {
        departments: 'can_create_departments',
        locations: 'can_create_locations',
        'training-groups': 'can_create_training_groups',
    }[type]
    return organization.value[key] === true
        || (!Object.hasOwn(organization.value, key) && canEditOrganization.value)
}
const canEditOrganizationItem = (item) => item?.can_edit === true
    || (!Object.hasOwn(item || {}, 'can_edit') && canEditOrganization.value)
const canDeleteOrganizationItem = (item) => item?.can_delete === true
    || (!Object.hasOwn(item || {}, 'can_delete') && canDeleteOrganization.value)

const assignableDepartments = computed(() => organization.value.departments.filter((item) => item?.can_assign_teams !== false))
const assignableTrainingGroups = computed(() => organization.value.training_groups.filter((item) => item?.can_assign_teams !== false))
const editableTeamAssignments = computed(() => organization.value.team_assignments.filter((item) => item?.can_edit !== false && canEditTeamAssignments.value))

const apiErrorText = (error) => {
    const firstField = Object.values(error?.response?.data?.errors || {})[0]
    return firstField?.[0] || error?.response?.data?.message || 'Die Aktion konnte nicht ausgeführt werden.'
}

const loadOrganization = async () => {
    organizationLoading.value = true
    organizationError.value = ''
    try {
        const response = await window.axios.get(organizationBaseUrl, { headers: { Accept: 'application/json' } })
        organization.value = response.data.data
    } catch (error) {
        organizationError.value = apiErrorText(error)
    } finally {
        organizationLoading.value = false
    }
}

// Modal form state for Structure (Liste zuerst, Formular per Modal)
const structureModalOpen = ref(false)
const structureModalType = ref('departments') // 'departments' | 'locations' | 'training-groups'
const structureEditingId = ref(null)
const structureForm = ref({})

const emptyFormFor = (type) => {
    if (type === 'departments') {
        return { name: '', sport_type: '', description: '', is_public: true }
    }
    if (type === 'locations') {
        return { name: '', street: '', house_number: '', postal_code: '', city: '', country: 'Deutschland', notes: '', is_public: true }
    }
    return { name: '', club_department_id: null, club_location_id: null, sport_type: '', description: '', is_public: true }
}

const openCreateStructureModal = (type) => {
    structureModalType.value = type
    structureEditingId.value = null
    structureForm.value = emptyFormFor(type)
    organizationError.value = ''
    structureModalOpen.value = true
}

const openEditStructureModal = (type, item) => {
    structureModalType.value = type
    structureEditingId.value = item.id
    if (type === 'departments') {
        structureForm.value = {
            name: item.name || '',
            sport_type: item.sport_type || '',
            description: item.description || '',
            is_public: Boolean(item.is_public),
        }
    } else if (type === 'locations') {
        structureForm.value = {
            name: item.name || '',
            street: item.street || '',
            house_number: item.house_number || '',
            postal_code: item.postal_code || '',
            city: item.city || '',
            country: item.country || 'Deutschland',
            notes: item.notes || '',
            is_public: Boolean(item.is_public),
        }
    } else {
        structureForm.value = {
            name: item.name || '',
            club_department_id: item.club_department_id ?? null,
            club_location_id: item.club_location_id ?? null,
            sport_type: item.sport_type || '',
            description: item.description || '',
            is_public: Boolean(item.is_public),
        }
    }
    organizationError.value = ''
    structureModalOpen.value = true
}

const closeStructureModal = () => {
    structureModalOpen.value = false
    structureEditingId.value = null
}

const selectedTrainingGroupDepartment = computed(() => {
    if (structureModalType.value !== 'training-groups' || !structureForm.value.club_department_id) return null
    return (organization.value.departments || []).find(
        (dept) => Number(dept.id) === Number(structureForm.value.club_department_id)
    ) || null
})

const onTrainingGroupDepartmentChange = () => {
    const dept = selectedTrainingGroupDepartment.value
    if (dept?.sport_type) {
        structureForm.value.sport_type = dept.sport_type
    }
}

const structureModalTitle = computed(() => {
    const isEdit = Boolean(structureEditingId.value)
    if (structureModalType.value === 'departments') return isEdit ? 'Abteilung bearbeiten' : 'Abteilung anlegen'
    if (structureModalType.value === 'locations') return isEdit ? 'Standort bearbeiten' : 'Standort anlegen'
    return isEdit ? 'Trainingsgruppe bearbeiten' : 'Trainingsgruppe anlegen'
})

const saveStructureItem = async () => {
    organizationSaving.value = true
    organizationError.value = ''
    organizationSuccess.value = ''
    const type = structureModalType.value
    const url = structureEditingId.value
        ? `${organizationBaseUrl}/${type}/${structureEditingId.value}`
        : `${organizationBaseUrl}/${type}`
    try {
        if (structureEditingId.value) {
            await window.axios.put(url, structureForm.value, { headers: { Accept: 'application/json' } })
        } else {
            await window.axios.post(url, structureForm.value, { headers: { Accept: 'application/json' } })
        }
        closeStructureModal()
        await loadOrganization()
        organizationSuccess.value = 'Eintrag wurde gespeichert.'
    } catch (error) {
        organizationError.value = apiErrorText(error)
    } finally {
        organizationSaving.value = false
    }
}

const deleteStructureItem = async (type, item) => {
    const confirmed = await confirmDialog({
        title: `${item.name} löschen?`,
        message: 'Falls noch Teams oder Trainingsgruppen zugeordnet sind, wird das Löschen serverseitig blockiert.',
        confirmLabel: 'Löschen',
        cancelLabel: 'Abbrechen',
        tone: 'danger',
    })
    if (!confirmed) return

    organizationSaving.value = true
    organizationError.value = ''
    organizationSuccess.value = ''
    try {
        await window.axios.delete(`${organizationBaseUrl}/${type}/${item.id}`, { headers: { Accept: 'application/json' } })
        await loadOrganization()
        organizationSuccess.value = `${item.name} wurde gelöscht.`
    } catch (error) {
        organizationError.value = apiErrorText(error)
    } finally {
        organizationSaving.value = false
    }
}

const saveTeamAssignment = async (team) => {
    organizationSaving.value = true
    organizationError.value = ''
    organizationSuccess.value = ''
    try {
        await window.axios.put(`${organizationBaseUrl}/teams/${team.id}`, {
            club_department_id: team.club_department_id,
            club_location_id: team.club_location_id,
            club_training_group_id: team.club_training_group_id,
        }, { headers: { Accept: 'application/json' } })
        await loadOrganization()
        organizationSuccess.value = `Zuordnung für ${team.name} gespeichert.`
    } catch (error) {
        organizationError.value = apiErrorText(error)
    } finally {
        organizationSaving.value = false
    }
}

// Roles & Access (T22-02 .. T22-05)
const memberSearch = ref('')
const accessManagerOpen = ref(false)
const selectedMemberForAccess = ref(null)
const failedAvatarIds = ref(new Set())

const markAvatarFailed = (memberId) => {
    const next = new Set(failedAvatarIds.value)
    next.add(memberId)
    failedAvatarIds.value = next
}

const memberAvatarUrl = (member) => {
    if (!member || failedAvatarIds.value.has(member.id)) return ''
    return member.profile_photo_thumb || member.profile_photo_url || ''
}

const memberInitials = (name) => {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean)
    if (!parts.length) return '?'
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase()
    return `${parts[0][0] || ''}${parts[parts.length - 1][0] || ''}`.toUpperCase()
}

const baseRoleLabels = {
    owner: 'Inhaber',
    admin: 'Administrator',
    board: 'Vorstand',
    finance: 'Finanzen',
    treasurer: 'Kassenwart',
    trainer: 'Trainer',
    coach: 'Trainer',
    manager: 'Verwaltung',
    staff: 'Mitarbeiter',
    member: 'Mitglied',
}

const baseRoleLabel = (member) => {
    if (member?.is_owner) return tAuto('Inhaber')
    const raw = String(member?.club_role || 'member').trim().toLowerCase()
    return tAuto(baseRoleLabels[raw] || member?.club_role || 'Mitglied')
}

const assignedRolesFor = (member) => Array.isArray(member?.assigned_roles) ? member.assigned_roles : []
const visibleAssignedRoles = (member) => assignedRolesFor(member).slice(0, 3)
const hiddenAssignedRoles = (member) => assignedRolesFor(member).slice(3)

const filteredMembers = computed(() => {
    const query = memberSearch.value.trim().toLowerCase()
    if (!query) return props.administrationMembers
    return props.administrationMembers.filter((member) => (
        String(member.name || '').toLowerCase().includes(query)
        || String(member.email || '').toLowerCase().includes(query)
        || String(member.club_role || '').toLowerCase().includes(query)
        || baseRoleLabel(member).toLowerCase().includes(query)
        || assignedRolesFor(member).some((role) => String(role.name || '').toLowerCase().includes(query))
    ))
})

const openAccessManager = (member) => {
    selectedMemberForAccess.value = member
    accessManagerOpen.value = true
}

const closeAccessManager = () => {
    accessManagerOpen.value = false
    router.reload({ only: ['administrationMembers'], preserveScroll: true, preserveState: true })
}

onMounted(() => {
    loadOrganization()
})
</script>

<template>
    <AppLayout :title="`${canManageWorkspace ? 'Vereinsverwaltung' : 'Mein Verein'} · ${clubProfile.name}`">
        <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6 lg:px-8">
            <!-- Clean Workspace Header -->
            <header class="surface-card p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-link">
                                {{ canManageWorkspace ? 'Vereinsverwaltung' : 'Mein Verein' }}
                            </span>
                            <span
                                v-if="clubProfile.is_official"
                                class="rounded-full bg-success/10 px-2.5 py-0.5 text-xs font-semibold text-readable-emerald"
                            >
                                {{ tAuto('Offizieller Verein') }}
                            </span>
                        </div>
                        <h1 class="mt-1 truncate text-2xl font-bold text-primary">
                            {{ clubProfile.name }}
                        </h1>
                        <p class="mt-1 text-sm text-secondary">
                            {{ canManageWorkspace
                                ? tAuto('Zentraler Arbeitsplatz für Struktur, Gremien, Rollen & Zugriffe, Richtlinien, Vereinsjahre, Metadaten und Nachweise.')
                                : tAuto('Abteilungen, Standorte, Ansprechpartner, Vereinsjahre und aktuelle Richtlinien deines Vereins.') }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Link
                            :href="route('auth.clubs.show', clubProfile.id)"
                            class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-bg px-3.5 py-2 text-sm font-semibold text-primary transition hover:bg-inputBg"
                        >
                            <i class="las la-external-link-alt" aria-hidden="true"></i>
                            <span>{{ tAuto('Vereinsprofil') }}</span>
                        </Link>
                        <Link
                            v-if="canManageAccess"
                            :href="route('auth.club-memberships.index', { club_id: clubProfile.id })"
                            class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-bg px-3.5 py-2 text-sm font-semibold text-primary transition hover:bg-inputBg"
                        >
                            <i class="las la-id-card" aria-hidden="true"></i>
                            <span>{{ tAuto('Mitglieder & Finanzen') }}</span>
                        </Link>
                        <Link
                            v-if="viewer.can_delete_club"
                            :href="route('auth.clubs.settings.deletion', clubProfile.id)"
                            class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-bg px-3.5 py-2 text-sm font-semibold text-secondary transition hover:bg-inputBg hover:text-primary"
                        >
                            <i class="las la-cog" aria-hidden="true"></i>
                            <span>{{ tAuto('Einstellungen') }}</span>
                        </Link>
                    </div>
                </div>
            </header>

            <!-- Single Clean Tab Bar -->
            <nav
                class="surface-card flex gap-2 overflow-x-auto p-2"
                :aria-label="tAuto('Bereiche der Vereinsverwaltung')"
            >
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    type="button"
                    class="inline-flex min-h-10 shrink-0 items-center gap-2 rounded-lg border px-3.5 py-2 text-sm font-semibold transition"
                    :class="activeTab === tab.key
                        ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary'
                        : 'border-transparent bg-transparent text-secondary hover:bg-inputBg hover:text-primary'"
                    :aria-current="activeTab === tab.key ? 'page' : undefined"
                    @click="selectTab(tab.key)"
                >
                    <i :class="tab.icon" aria-hidden="true"></i>
                    <span>{{ tab.label }}</span>
                </button>
            </nav>

            <!-- TAB 1: STRUKTUR (T22-01) -->
            <section v-if="activeTab === 'structure'" class="space-y-5">
                <div v-if="organizationError" class="rounded-lg border border-danger/30 bg-danger/10 p-3.5 text-sm text-readable-red" role="alert">
                    {{ organizationError }}
                </div>
                <div v-if="organizationSuccess" class="rounded-lg border border-success/30 bg-success/10 p-3.5 text-sm text-readable-emerald" role="status">
                    {{ organizationSuccess }}
                </div>

                <AppLoadingState v-if="organizationLoading" :label="tAuto('Vereinsstruktur wird geladen …')" />

                <div v-else class="grid gap-5 lg:grid-cols-3">
                    <!-- Abteilungen -->
                    <article class="surface-card flex flex-col p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-primary">{{ ot('departments') }}</h2>
                                <p class="mt-0.5 text-xs text-secondary">{{ organization.departments.length }} {{ tAuto('Einträge') }}</p>
                            </div>
                            <button
                                v-if="canCreateOrganizationItem('departments')"
                                type="button"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-buttonPrimary px-3 py-1.5 text-xs font-semibold text-buttonTextPrimary"
                                @click="openCreateStructureModal('departments')"
                            >
                                <i class="las la-plus" aria-hidden="true"></i>
                                <span>{{ tAuto('Anlegen') }}</span>
                            </button>
                        </div>

                        <div v-if="organization.departments.length" class="mt-4 space-y-2.5">
                            <div
                                v-for="item in organization.departments"
                                :key="item.id"
                                class="rounded-lg border border-border bg-bg p-3 text-sm"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-semibold text-primary">{{ item.name }}</p>
                                        <p v-if="item.sport_type" class="text-xs text-secondary">{{ item.sport_type }}</p>
                                    </div>
                                    <span class="rounded-full bg-inputBg px-2 py-0.5 text-[11px] font-medium text-secondary">
                                        {{ item.is_public ? ot('publicLabel') : ot('internal') }}
                                    </span>
                                </div>
                                <p v-if="item.description" class="mt-2 whitespace-pre-line text-xs text-secondary">{{ item.description }}</p>
                                <div v-if="canEditOrganizationItem(item) || canDeleteOrganizationItem(item)" class="mt-3 flex gap-3 border-t border-border/60 pt-2">
                                    <button v-if="canEditOrganizationItem(item)" type="button" class="text-xs font-semibold text-link hover:underline" @click="openEditStructureModal('departments', item)">
                                        {{ ot('edit') }}
                                    </button>
                                    <button v-if="canDeleteOrganizationItem(item)" type="button" class="text-xs font-semibold text-readable-red hover:underline" @click="deleteStructureItem('departments', item)">
                                        {{ ot('delete') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <p v-else class="mt-4 rounded-lg border border-dashed border-border bg-bg/50 p-4 text-center text-xs text-secondary">
                            {{ tAuto('Noch keine Abteilungen angelegt.') }}
                        </p>
                    </article>

                    <!-- Standorte -->
                    <article class="surface-card flex flex-col p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-primary">{{ ot('locations') }}</h2>
                                <p class="mt-0.5 text-xs text-secondary">{{ organization.locations.length }} {{ tAuto('Einträge') }}</p>
                            </div>
                            <button
                                v-if="canCreateOrganizationItem('locations')"
                                type="button"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-buttonPrimary px-3 py-1.5 text-xs font-semibold text-buttonTextPrimary"
                                @click="openCreateStructureModal('locations')"
                            >
                                <i class="las la-plus" aria-hidden="true"></i>
                                <span>{{ tAuto('Anlegen') }}</span>
                            </button>
                        </div>

                        <div v-if="organization.locations.length" class="mt-4 space-y-2.5">
                            <div
                                v-for="item in organization.locations"
                                :key="item.id"
                                class="rounded-lg border border-border bg-bg p-3 text-sm"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-semibold text-primary">{{ item.name }}</p>
                                        <p v-if="item.street || item.city" class="text-xs text-secondary">
                                            {{ [item.street, item.house_number].filter(Boolean).join(' ') }}<span v-if="(item.street || item.house_number) && (item.postal_code || item.city)">, </span>{{ [item.postal_code, item.city].filter(Boolean).join(' ') }}
                                        </p>
                                    </div>
                                    <span class="rounded-full bg-inputBg px-2 py-0.5 text-[11px] font-medium text-secondary">
                                        {{ item.is_public ? ot('publicLabel') : ot('internal') }}
                                    </span>
                                </div>
                                <p v-if="item.notes" class="mt-2 whitespace-pre-line text-xs text-secondary">{{ item.notes }}</p>
                                <div v-if="canEditOrganizationItem(item) || canDeleteOrganizationItem(item)" class="mt-3 flex gap-3 border-t border-border/60 pt-2">
                                    <button v-if="canEditOrganizationItem(item)" type="button" class="text-xs font-semibold text-link hover:underline" @click="openEditStructureModal('locations', item)">
                                        {{ ot('edit') }}
                                    </button>
                                    <button v-if="canDeleteOrganizationItem(item)" type="button" class="text-xs font-semibold text-readable-red hover:underline" @click="deleteStructureItem('locations', item)">
                                        {{ ot('delete') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <p v-else class="mt-4 rounded-lg border border-dashed border-border bg-bg/50 p-4 text-center text-xs text-secondary">
                            {{ tAuto('Noch keine Standorte angelegt.') }}
                        </p>
                    </article>

                    <!-- Trainingsgruppen -->
                    <article class="surface-card flex flex-col p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-semibold text-primary">{{ ot('trainingGroups') }}</h2>
                                <p class="mt-0.5 text-xs text-secondary">{{ organization.training_groups.length }} {{ tAuto('Einträge') }}</p>
                            </div>
                            <button
                                v-if="canCreateOrganizationItem('training-groups')"
                                type="button"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-buttonPrimary px-3 py-1.5 text-xs font-semibold text-buttonTextPrimary"
                                @click="openCreateStructureModal('training-groups')"
                            >
                                <i class="las la-plus" aria-hidden="true"></i>
                                <span>{{ tAuto('Anlegen') }}</span>
                            </button>
                        </div>

                        <div v-if="organization.training_groups.length" class="mt-4 space-y-2.5">
                            <div
                                v-for="item in organization.training_groups"
                                :key="item.id"
                                class="rounded-lg border border-border bg-bg p-3 text-sm"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <p class="font-semibold text-primary">{{ item.name }}</p>
                                        <p v-if="item.sport_type" class="text-xs text-secondary">{{ item.sport_type }}</p>
                                    </div>
                                    <span class="rounded-full bg-inputBg px-2 py-0.5 text-[11px] font-medium text-secondary">
                                        {{ item.is_public ? ot('publicLabel') : ot('internal') }}
                                    </span>
                                </div>
                                <p v-if="item.description" class="mt-2 whitespace-pre-line text-xs text-secondary">{{ item.description }}</p>
                                <div v-if="canEditOrganizationItem(item) || canDeleteOrganizationItem(item)" class="mt-3 flex gap-3 border-t border-border/60 pt-2">
                                    <button v-if="canEditOrganizationItem(item)" type="button" class="text-xs font-semibold text-link hover:underline" @click="openEditStructureModal('training-groups', item)">
                                        {{ ot('edit') }}
                                    </button>
                                    <button v-if="canDeleteOrganizationItem(item)" type="button" class="text-xs font-semibold text-readable-red hover:underline" @click="deleteStructureItem('training-groups', item)">
                                        {{ ot('delete') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                        <p v-else class="mt-4 rounded-lg border border-dashed border-border bg-bg/50 p-4 text-center text-xs text-secondary">
                            {{ tAuto('Noch keine Trainingsgruppen angelegt.') }}
                        </p>
                    </article>
                </div>

                <!-- Team-Zuordnungen -->
                <div v-if="!organizationLoading && editableTeamAssignments.length" class="surface-card p-5">
                    <h2 class="text-base font-semibold text-primary">{{ tAuto('Mannschaftszuordnungen') }}</h2>
                    <p class="mt-0.5 text-xs text-secondary">{{ tAuto('Ordne Teams einer Abteilung, einem Standort oder einer Trainingsgruppe zu.') }}</p>
                    <div class="mt-4 grid gap-3 md:grid-cols-2">
                        <form
                            v-for="team in editableTeamAssignments"
                            :key="team.id"
                            class="rounded-lg border border-border bg-bg p-4"
                            @submit.prevent="saveTeamAssignment(team)"
                        >
                            <p class="font-semibold text-primary">{{ team.name }}</p>
                            <div class="mt-3 grid gap-2.5 sm:grid-cols-3">
                                <select v-model="team.club_department_id" class="w-full rounded-lg border border-border bg-inputBg px-2.5 py-2 text-xs text-primary">
                                    <option :value="null">{{ tAuto('Abteilung: Keine') }}</option>
                                    <option v-for="item in assignableDepartments" :key="item.id" :value="item.id">{{ item.name }}</option>
                                </select>
                                <select v-model="team.club_location_id" class="w-full rounded-lg border border-border bg-inputBg px-2.5 py-2 text-xs text-primary">
                                    <option :value="null">{{ tAuto('Standort: Keiner') }}</option>
                                    <option v-for="item in organization.locations" :key="item.id" :value="item.id">{{ item.name }}</option>
                                </select>
                                <select v-model="team.club_training_group_id" class="w-full rounded-lg border border-border bg-inputBg px-2.5 py-2 text-xs text-primary">
                                    <option :value="null">{{ tAuto('Trainingsgruppe: Keine') }}</option>
                                    <option v-for="item in assignableTrainingGroups" :key="item.id" :value="item.id">{{ item.name }}</option>
                                </select>
                            </div>
                            <button
                                type="submit"
                                class="mt-3 rounded-lg bg-buttonPrimary px-3 py-1.5 text-xs font-semibold text-buttonTextPrimary"
                                :disabled="organizationSaving"
                            >
                                {{ tAuto('Zuordnung speichern') }}
                            </button>
                        </form>
                    </div>
                </div>
            </section>

            <!-- TAB 2: GREMIEN (T22-06) -->
            <section v-if="activeTab === 'governance'">
                <ClubGovernanceSection :club-id="clubProfile.id" />
            </section>

            <!-- TAB 3: ROLLEN & ZUGRIFFE (T22-02 .. T22-05) -->
            <section v-if="activeTab === 'access' && canManageAccess" class="surface-card p-5">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ tAuto('Rollen, Delegation & Übergabe') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ tAuto('Verwalte Einzelrechte, benutzerdefinierte Vereinsrollen, befristete Vertretungen und Übergabeprüfungen direkt pro Mitglied.') }}
                        </p>
                    </div>
                    <input
                        v-model="memberSearch"
                        type="search"
                        :placeholder="tAuto('Mitglied suchen …')"
                        class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary sm:w-64"
                    />
                </div>

                <div v-if="filteredMembers.length" class="mt-4 divide-y divide-border rounded-lg border border-border bg-bg">
                    <div
                        v-for="member in filteredMembers"
                        :key="member.id"
                        class="flex flex-col gap-3 p-3.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="flex min-w-0 items-start gap-3">
                            <img
                                v-if="memberAvatarUrl(member)"
                                :src="memberAvatarUrl(member)"
                                :alt="member.name"
                                class="h-10 w-10 shrink-0 rounded-full border border-border bg-inputBg object-cover"
                                loading="lazy"
                                @error="markAvatarFailed(member.id)"
                            />
                            <div
                                v-else
                                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-inputBg text-xs font-semibold text-primary"
                                aria-hidden="true"
                            >
                                {{ memberInitials(member.name) }}
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <p class="font-semibold text-primary">{{ member.name }}</p>
                                    <span
                                        v-if="member.is_owner"
                                        class="rounded-full bg-buttonPrimary/15 px-2 py-0.5 text-[11px] font-semibold text-link"
                                    >
                                        {{ baseRoleLabel(member) }}
                                    </span>
                                    <span
                                        v-else
                                        class="rounded-full bg-inputBg px-2 py-0.5 text-[11px] font-medium text-secondary"
                                    >
                                        {{ baseRoleLabel(member) }}
                                    </span>
                                    <span
                                        v-for="role in visibleAssignedRoles(member)"
                                        :key="`${role.id}-${role.scope_type}-${role.scope_id || 'club'}`"
                                        class="rounded-full border border-buttonPrimary/30 bg-buttonPrimary/10 px-2 py-0.5 text-[11px] font-medium text-link"
                                    >
                                        {{ role.name }}
                                    </span>
                                    <span
                                        v-if="hiddenAssignedRoles(member).length"
                                        :title="hiddenAssignedRoles(member).map((r) => r.name).join(', ')"
                                        class="rounded-full border border-border bg-inputBg px-2 py-0.5 text-[11px] font-medium text-secondary"
                                    >
                                        +{{ hiddenAssignedRoles(member).length }}
                                    </span>
                                    <span
                                        v-if="member.active_delegations_count > 0"
                                        class="rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-medium text-readable-amber"
                                    >
                                        {{ member.active_delegations_count === 1 ? tAuto('1 Vertretung') : `${member.active_delegations_count} ${tAuto('Vertretungen')}` }}
                                    </span>
                                </div>
                                <p v-if="member.email" class="mt-0.5 truncate text-xs text-secondary">{{ member.email }}</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-buttonPrimary/40 bg-buttonPrimary/10 px-3 py-2 text-xs font-semibold text-link transition hover:bg-buttonPrimary hover:text-buttonTextPrimary"
                            @click="openAccessManager(member)"
                        >
                            <i class="las la-user-shield" aria-hidden="true"></i>
                            <span>{{ tAuto('Rollen & Zugriff verwalten') }}</span>
                        </button>
                    </div>
                </div>
                <p v-else class="mt-4 rounded-lg border border-dashed border-border bg-bg/50 p-6 text-center text-sm text-secondary">
                    {{ tAuto('Keine passenden Mitglieder gefunden.') }}
                </p>

                <ClubAccessManager
                    :show="accessManagerOpen"
                    :club="clubProfile"
                    :member="selectedMemberForAccess"
                    :members="administrationMembers"
                    @close="closeAccessManager"
                />
            </section>

            <!-- TAB 4: JOBS & EHRENAMT -->
            <section v-if="activeTab === 'jobs' && clubJobsWorkspace" class="space-y-4">
                <div
                    v-if="jobsNotice"
                    class="rounded-xl border px-4 py-3 text-sm"
                    :class="jobsNotice.type === 'error'
                        ? 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300'
                        : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'"
                >
                    {{ jobsNotice.message }}
                </div>
                <TeamsClubJobsSection
                    :club="clubJobsWorkspace"
                    :open-job-modal="openJobModal"
                    :edit-job="editJob"
                    :delete-job="deleteJob"
                />
            </section>

            <!-- TAB 5: DOKUMENTE (T22-10) -->
            <section v-if="activeTab === 'documents'" class="space-y-5">
                <ClubPolicyDocumentsSection :club-id="clubProfile.id" />
            </section>

            <!-- TAB 5: VEREINSJAHRE (T22-11) -->
            <section v-if="activeTab === 'year-periods' && canViewYearPeriods" class="space-y-5">
                <ClubYearPeriodsSection :club-id="clubProfile.id" />
            </section>

            <!-- TAB 6: STAMMDATEN, METADATEN & AUDIT (T22-07, T22-08, T22-09, T22-12) -->
            <section v-if="activeTab === 'masterdata' && canViewMasterData" class="space-y-5">
                <ClubMetadataSection v-if="viewer.can_view_metadata" :club-id="clubProfile.id" />

                <ClubMasterDataChangeRequestsPanel
                    v-if="canManageAccess"
                    :club-id="clubProfile.id"
                    @approved="router.reload({ preserveScroll: true })"
                />

                <div class="surface-card p-5">
                    <h2 class="text-lg font-semibold text-primary">{{ tAuto('Stammdaten, Nummernkreise & Audit-Protokoll') }}</h2>
                    <p class="mt-1 text-sm text-secondary">
                        {{ tAuto('Direktzugriff auf Vereinsstammdaten, Änderungsanträge, Nummernkreise und das vereinsbezogene Audit-Protokoll.') }}
                    </p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <Link
                            :href="`${route('auth.clubs.show', clubProfile.id)}?tab=management`"
                            class="inline-flex items-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary"
                        >
                            <i class="las la-edit" aria-hidden="true"></i>
                            <span>{{ tAuto('Stammdaten & Änderungsanträge öffnen') }}</span>
                        </Link>
                        <Link
                            v-if="canManageAccess"
                            :href="`${route('auth.club-memberships.index', { club_id: clubProfile.id })}&tab=rules`"
                            class="inline-flex items-center gap-2 rounded-lg border border-border bg-bg px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
                        >
                            <i class="las la-hashtag" aria-hidden="true"></i>
                            <span>{{ tAuto('Nummernkreise & Regeln') }}</span>
                        </Link>
                        <button
                            v-if="canViewAudit"
                            type="button"
                            class="inline-flex items-center gap-2 rounded-lg border border-border bg-bg px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
                            @click="selectTab('audit')"
                        >
                            <i class="las la-history" aria-hidden="true"></i>
                            <span>{{ tAuto('Audit-Protokoll öffnen') }}</span>
                        </button>
                    </div>
                </div>
            </section>

            <!-- TAB 7: AUDIT-LOG -->
            <section v-if="activeTab === 'audit' && canViewAudit" class="space-y-5">
                <div class="surface-card p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h2 class="text-lg font-semibold text-primary">{{ tAuto('Audit-Protokoll') }}</h2>
                            <p class="mt-1 text-sm text-secondary">
                                {{ filteredAuditLogs.length }} {{ tAuto('Vereinsaktion(en) in den letzten 7 Tagen') }}
                            </p>
                        </div>
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center">
                            <input
                                v-model="auditSearch"
                                type="search"
                                :placeholder="tAuto('Aktion oder Akteur suchen...')"
                                :aria-label="tAuto('Audit-Log durchsuchen')"
                                class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary sm:w-60"
                            />
                            <select
                                v-model="auditCategory"
                                :aria-label="tAuto('Kategorie filtern')"
                                class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            >
                                <option value="all">{{ tAuto('Alle Bereiche') }}</option>
                                <option value="members">{{ tAuto('Mitglieder & Rollen') }}</option>
                                <option value="organization">{{ tAuto('Organisation & Stammdaten') }}</option>
                                <option value="sport">{{ tAuto('Sport, Teams & Events') }}</option>
                                <option v-if="viewer.can_view_finance" value="finance">{{ tAuto('Finanzen & Beiträge') }}</option>
                                <option value="other">{{ tAuto('Sonstige') }}</option>
                            </select>
                        </div>
                    </div>

                    <div v-if="filteredAuditLogs.length" class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-border text-sm">
                            <thead>
                                <tr class="text-start text-xs font-semibold uppercase tracking-wide text-secondary">
                                    <th class="px-3 py-2.5 text-start">{{ tAuto('Zeitpunkt') }}</th>
                                    <th class="px-3 py-2.5 text-start">{{ tAuto('Aktion') }}</th>
                                    <th class="px-3 py-2.5 text-start">{{ tAuto('Ausgeführt von') }}</th>
                                    <th class="px-3 py-2.5 text-start">{{ tAuto('Typ') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr v-for="entry in filteredAuditLogs" :key="entry.id" class="hover:bg-inputBg/50">
                                    <td class="whitespace-nowrap px-3 py-2.5 text-xs text-secondary">
                                        {{ formatAuditDateTime(entry.created_at) }}
                                    </td>
                                    <td class="px-3 py-2.5 font-medium text-primary">
                                        {{ entry.label }}
                                    </td>
                                    <td class="px-3 py-2.5 text-secondary">
                                        <span v-if="entry.actor?.name">{{ entry.actor.name }}</span>
                                        <span v-else>{{ tAuto('System') }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-xs text-secondary">
                                        {{ entry.type }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p v-else class="py-8 text-center text-sm text-secondary">
                        {{ tAuto('Keine passenden Audit-Einträge vorhanden.') }}
                    </p>
                </div>
            </section>
        </div>

        <!-- Clean Full-Width Modal for Creating/Editing Structure Items -->
        <Modal :show="structureModalOpen" max-width="lg" @close="closeStructureModal">
            <form class="space-y-4 p-6" @submit.prevent="saveStructureItem">
                <div class="flex items-center justify-between border-b border-border pb-3 pe-8">
                    <h3 class="text-lg font-semibold text-primary">{{ structureModalTitle }}</h3>
                </div>

                <div v-if="organizationError" class="rounded-lg border border-danger/30 bg-danger/10 p-3 text-sm text-readable-red" role="alert">
                    {{ organizationError }}
                </div>

                <div class="space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Name') }} *</label>
                        <input v-model="structureForm.name" type="text" required class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" />
                    </div>

                    <template v-if="structureModalType === 'departments'">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Sportart') }}</label>
                            <SportSelect v-model="structureForm.sport_type" :sports="sports" :aria-label="tAuto('Sportart')" />
                            <p v-if="selectedTrainingGroupDepartment?.sport_type" class="mt-1 text-xs text-secondary">
                                {{ tAuto('Wird automatisch von der Abteilung übernommen, kann aber bei Bedarf angepasst werden.') }}
                            </p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Beschreibung') }}</label>
                            <textarea v-model="structureForm.description" rows="3" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"></textarea>
                        </div>
                    </template>

                    <template v-else-if="structureModalType === 'locations'">
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Straße') }}</label>
                                <input v-model="structureForm.street" type="text" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Hausnummer') }}</label>
                                <input v-model="structureForm.house_number" type="text" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" />
                            </div>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('PLZ') }}</label>
                                <input v-model="structureForm.postal_code" type="text" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Ort') }}</label>
                                <input v-model="structureForm.city" type="text" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" />
                            </div>
                        </div>
                        <div>
                            <span class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Land') }}</span>
                            <CountrySelect v-model="structureForm.country" :label="tAuto('Land')" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Interne Hinweise') }}</label>
                            <textarea v-model="structureForm.notes" rows="2" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"></textarea>
                        </div>
                    </template>

                    <template v-else>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Abteilung') }}</label>
                                <select v-model="structureForm.club_department_id" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary" @change="onTrainingGroupDepartmentChange">
                                    <option :value="null">{{ tAuto('Nicht zugeordnet') }}</option>
                                    <option v-for="dept in organization.departments" :key="dept.id" :value="dept.id">{{ dept.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Standort') }}</label>
                                <select v-model="structureForm.club_location_id" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary">
                                    <option :value="null">{{ tAuto('Nicht zugeordnet') }}</option>
                                    <option v-for="loc in organization.locations" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Sportart') }}</label>
                            <SportSelect v-model="structureForm.sport_type" :sports="sports" :aria-label="tAuto('Sportart')" />
                            <p v-if="selectedTrainingGroupDepartment?.sport_type" class="mt-1 text-xs text-secondary">
                                {{ tAuto('Wird automatisch von der Abteilung übernommen, kann aber bei Bedarf angepasst werden.') }}
                            </p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-secondary">{{ tAuto('Beschreibung') }}</label>
                            <textarea v-model="structureForm.description" rows="3" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"></textarea>
                        </div>
                    </template>

                    <label class="inline-flex cursor-pointer items-center gap-2 text-sm text-primary">
                        <input v-model="structureForm.is_public" type="checkbox" class="rounded border-border" />
                        <span>{{ tAuto('Öffentlich im Vereinsprofil anzeigen') }}</span>
                    </label>
                </div>

                <div class="flex justify-end gap-2 border-t border-border pt-4">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-secondary hover:text-primary" @click="closeStructureModal">
                        {{ tAuto('Abbrechen') }}
                    </button>
                    <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary" :disabled="organizationSaving">
                        {{ organizationSaving ? tAuto('Wird gespeichert …') : tAuto('Speichern') }}
                    </button>
                </div>
            </form>
        </Modal>

        <TeamsJobModal
            :show="showJobModal"
            :selected-club="selectedJobClub"
            :editing-job-id="editingJobId"
            :job-form-for="jobFormFor"
            :job-modal-notice="jobModalNotice"
            :is-submitting-job="isSubmittingJob"
            :sports="sports"
            :errors="page.props.errors || {}"
            @close="closeJobModal"
            @submit="submitJob"
        />
    </AppLayout>
</template>
