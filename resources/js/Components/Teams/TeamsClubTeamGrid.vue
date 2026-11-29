<script setup>
import TeamRoleOffers from '@/Components/Teams/TeamRoleOffers.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    club: { type: Object, required: true },
    user: { type: Object, default: null },
    teamRoles: { type: Array, default: () => [] },
    inviteNotices: { type: Object, default: () => ({}) },
    joinRequestNotices: { type: Object, default: () => ({}) },
    processingJoinTeamIds: { type: Object, default: () => new Set() },
    processingJoinRequestIds: { type: Object, default: () => new Set() },
    teamInsights: { type: Object, default: () => ({}) },
    teamInsightsLoading: { type: Object, default: () => new Set() },
    initials: { type: Function, required: true },
    teamRoleLabel: { type: Function, required: true },
    updateTeamMemberRole: { type: Function, required: true },
    removeTeamMember: { type: Function, required: true },
    deleteTeam: { type: Function, required: true },
    requestJoinTeam: { type: Function, required: true },
    approveJoinRequest: { type: Function, required: true },
    declineJoinRequest: { type: Function, required: true },
    inviteFormFor: { type: Function, required: true },
    teamMemberFormFor: { type: Function, required: true },
    availableTeamMemberOptions: { type: Function, required: true },
    loadTeamInsights: { type: Function, required: true },
    inviteUser: { type: Function, required: true },
    addTeamMember: { type: Function, required: true },
})

const { locale } = useI18n()

const copy = {
    de: {
        open: 'Team-Alltag',
        loading: 'Wird geladen...',
        nextEvent: 'Nächstes Event',
        noEvent: 'Kein Event geplant',
        response: 'Rückmeldung',
        attendance: 'Zusagequote',
        missing: 'Fehlend',
        actions: 'Nächste Aktionen',
        reliability: 'Verlässlichkeit',
        noMissing: 'Alle haben geantwortet.',
        error: 'Team-Alltag konnte nicht geladen werden.',
        actionLabels: {
            invite_members: 'Mitglieder einladen',
            assign_coach: 'Trainerrolle vergeben',
            schedule_event: 'Termin planen',
            remind_missing_responses: 'Fehlende Rückmeldungen erinnern',
            check_availability: 'Verfügbarkeit prüfen',
            review_open_fees: 'Offene Beiträge prüfen',
            team_routine_stable: 'Teamroutine ist stabil',
        },
    },
    en: {
        open: 'Team routine',
        loading: 'Loading...',
        nextEvent: 'Next event',
        noEvent: 'No event planned',
        response: 'Responses',
        attendance: 'Attendance',
        missing: 'Missing',
        actions: 'Next actions',
        reliability: 'Reliability',
        noMissing: 'Everyone has responded.',
        error: 'Team routine could not be loaded.',
        actionLabels: {
            invite_members: 'Invite members',
            assign_coach: 'Assign coach role',
            schedule_event: 'Schedule an event',
            remind_missing_responses: 'Remind missing responses',
            check_availability: 'Check availability',
            review_open_fees: 'Review open fees',
            team_routine_stable: 'Team routine is stable',
        },
    },
    fr: {
        open: 'Routine équipe',
        loading: 'Chargement...',
        nextEvent: 'Prochain événement',
        noEvent: 'Aucun événement prévu',
        response: 'Réponses',
        attendance: 'Présence',
        missing: 'Manquants',
        actions: 'Actions suivantes',
        reliability: 'Fiabilité',
        noMissing: 'Tout le monde a répondu.',
        error: "La routine d'équipe n'a pas pu être chargée.",
        actionLabels: {
            invite_members: 'Inviter des membres',
            assign_coach: 'Attribuer le rôle coach',
            schedule_event: 'Planifier un événement',
            remind_missing_responses: 'Relancer les réponses manquantes',
            check_availability: 'Vérifier la disponibilité',
            review_open_fees: 'Vérifier les cotisations ouvertes',
            team_routine_stable: "La routine d'équipe est stable",
        },
    },
    ar: {
        open: 'روتين الفريق',
        loading: 'جارٍ التحميل...',
        nextEvent: 'الحدث التالي',
        noEvent: 'لا يوجد حدث مخطط',
        response: 'الردود',
        attendance: 'نسبة الحضور',
        missing: 'لم يردوا',
        actions: 'الإجراءات التالية',
        reliability: 'الموثوقية',
        noMissing: 'أجاب الجميع.',
        error: 'تعذر تحميل روتين الفريق.',
        actionLabels: {
            invite_members: 'دعوة الأعضاء',
            assign_coach: 'تعيين دور المدرب',
            schedule_event: 'تخطيط حدث',
            remind_missing_responses: 'تذكير بالردود الناقصة',
            check_availability: 'فحص التوفر',
            review_open_fees: 'مراجعة الرسوم المفتوحة',
            team_routine_stable: 'روتين الفريق مستقر',
        },
    },
}

const labels = computed(() => copy[locale.value] || copy.de)
const insightFor = (team) => props.teamInsights[team.id] || null
const isLoadingInsights = (team) => props.teamInsightsLoading.has(team.id)
const percent = (value) => `${Number(value || 0).toLocaleString(locale.value)}%`
const actionLabel = (key) => labels.value.actionLabels[key] || key
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div
            v-for="team in club.teams"
            :key="team.id"
            class="space-y-4 rounded-xl border border-border bg-bg p-4"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-bold">
                        {{ initials(team.name) }}
                    </div>

                    <div class="min-w-0">
                        <Link
                            :href="route('auth.teams.show', team.id)"
                            class="font-semibold text-primary hover:underline"
                        >
                            {{ team.name }}
                        </Link>

                        <p class="text-xs text-secondary">
                            {{ $t('teams_workspace.ui.member_count', { count: team.users?.length || 0 }) }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <span class="rounded-full bg-muted px-2 py-1 text-xs text-secondary">
                        {{ $t('teams_workspace.ui.active') }}
                    </span>

                    <button
                        v-if="team.can_delete"
                        type="button"
                        class="rounded bg-error px-2 py-1 text-xs font-semibold text-white hover:opacity-90"
                        @click="deleteTeam(team)"
                    >
                        {{ $t('teams_workspace.ui.delete') }}
                    </button>
                </div>
            </div>

            <TeamRoleOffers :offers="team.role_offers || []" :show-hint="team.can_update_member_roles" />
            <div class="space-y-2">
                <div
                    v-for="member in team.users"
                    :key="member.id"
                    class="flex items-center gap-3 rounded-lg p-2 hover:bg-muted"
                >
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold">
                        {{ initials(member.name) }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-primary">
                            {{ member.name }}
                        </p>

                        <p class="text-xs text-secondary">
                            {{ member.pivot.role }}
                        </p>
                    </div>

                    <select
                        v-if="team.can_update_member_roles"
                        :value="member.pivot.role"
                        class="rounded border border-border bg-card px-2 py-1 text-xs text-primary"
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
                        @click="removeTeamMember(team, member)"
                    >
                        {{ member.id === user?.id ? $t('teams_workspace.ui.leave_team') : $t('teams_workspace.ui.remove_member') }}
                    </button>
                </div>
            </div>

            <form
                v-if="team.can_manage"
                class="grid gap-2 border-t border-border pt-3 sm:grid-cols-[minmax(0,1fr)_10rem_auto]"
                @submit.prevent="addTeamMember(team)"
            >
                <select
                    v-model="teamMemberFormFor(team).user_id"
                    class="min-w-0 rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                >
                    <option value="">{{ $t('teams_workspace.ui.choose_member') }}</option>
                    <option
                        v-for="member in availableTeamMemberOptions(team)"
                        :key="member.id"
                        :value="member.id"
                    >
                        {{ member.name }} · {{ member.email }}
                    </option>
                </select>

                <select
                    v-model="teamMemberFormFor(team).role"
                    class="rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                >
                    <option
                        v-for="role in teamRoles"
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
                    {{ $t('teams_workspace.ui.add_member') }}
                </button>
            </form>

            <section class="rounded-lg border border-border bg-card p-3">
                <button
                    type="button"
                    class="flex w-full items-center justify-between gap-3 rounded-lg border border-border bg-inputBg px-3 py-2 text-start text-sm font-bold text-primary hover:border-borderHover"
                    :disabled="isLoadingInsights(team)"
                    @click="loadTeamInsights(team)"
                >
                    <span>{{ labels.open }}</span>
                    <span class="text-xs text-secondary">
                        {{ isLoadingInsights(team) ? labels.loading : $t('teams_workspace.ui.api') }}
                    </span>
                </button>

                <div v-if="insightFor(team)?.error" class="mt-3 rounded-lg border border-error/30 bg-error/10 p-3 text-sm text-readable-red">
                    {{ insightFor(team).error || labels.error }}
                </div>

                <div v-else-if="insightFor(team)" class="mt-3 space-y-3">
                    <div class="rounded-lg bg-bg p-3">
                        <p class="text-xs font-bold uppercase text-secondary">{{ labels.nextEvent }}</p>
                        <p class="mt-1 font-semibold text-primary">
                            {{ insightFor(team).events?.next?.title || labels.noEvent }}
                        </p>

                        <div v-if="insightFor(team).events?.next?.participation" class="mt-3 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded bg-inputBg p-2">
                                <p class="font-bold text-primary">{{ percent(insightFor(team).events.next.participation.response_rate) }}</p>
                                <p class="text-[11px] text-secondary">{{ labels.response }}</p>
                            </div>
                            <div class="rounded bg-inputBg p-2">
                                <p class="font-bold text-primary">{{ percent(insightFor(team).events.next.participation.attendance_rate) }}</p>
                                <p class="text-[11px] text-secondary">{{ labels.attendance }}</p>
                            </div>
                            <div class="rounded bg-inputBg p-2">
                                <p class="font-bold text-primary">{{ insightFor(team).events.next.participation.missing }}</p>
                                <p class="text-[11px] text-secondary">{{ labels.missing }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg bg-bg p-3">
                            <p class="text-xs font-bold uppercase text-secondary">{{ labels.actions }}</p>
                            <div class="mt-2 space-y-2">
                                <div
                                    v-for="action in insightFor(team).team_actions || []"
                                    :key="action.key"
                                    class="flex items-center justify-between gap-2 rounded bg-inputBg px-2 py-2 text-xs"
                                >
                                    <span class="font-semibold text-primary">{{ actionLabel(action.key) }}</span>
                                    <span v-if="action.count" class="rounded-full bg-muted px-2 py-0.5 text-secondary">{{ action.count }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="rounded-lg bg-bg p-3">
                            <p class="text-xs font-bold uppercase text-secondary">{{ labels.reliability }}</p>
                            <div v-if="insightFor(team).participation?.missing_responses?.length" class="mt-2 flex flex-wrap gap-2">
                                <span
                                    v-for="member in insightFor(team).participation.missing_responses.slice(0, 6)"
                                    :key="member.id"
                                    class="rounded-full bg-inputBg px-2 py-1 text-xs font-semibold text-secondary"
                                >
                                    {{ member.name }}
                                </span>
                            </div>
                            <p v-else class="mt-2 text-xs text-secondary">{{ labels.noMissing }}</p>
                        </div>
                    </div>
                </div>
            </section>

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
                    {{ processingJoinTeamIds.has(team.id) ? $t('teams_workspace.ui.sending') : $t('teams_workspace.ui.request_join') }}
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
                    {{ $t('teams_workspace.ui.pending_join') }}
                </p>

                <div v-if="team.pending_join_requests?.length" class="space-y-2">
                    <p class="text-xs font-semibold uppercase text-secondary">
                        {{ $t('teams_workspace.ui.open_requests') }}
                    </p>

                    <div
                        v-for="request in team.pending_join_requests"
                        :key="request.id"
                        class="flex flex-col gap-2 rounded border border-border bg-bg p-2 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p class="truncate text-sm font-semibold text-primary">
                                {{ request.user?.name || $t('teams_workspace.ui.member_fallback') }}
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
                                {{ $t('teams_workspace.ui.accept') }}
                            </button>
                            <button
                                type="button"
                                class="rounded border border-border px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted"
                                :disabled="processingJoinRequestIds.has(request.id)"
                                :class="{ 'opacity-60': processingJoinRequestIds.has(request.id) }"
                                @click="declineJoinRequest(request)"
                            >
                                {{ $t('teams_workspace.ui.decline') }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <form
                v-if="team.can_manage"
                class="flex flex-col gap-2 sm:flex-row"
                @submit.prevent="inviteUser(team)"
            >
                <input
                    v-model="inviteFormFor(team).email"
                    type="email"
                    :placeholder="$t('teams_workspace.ui.email')"
                    class="min-w-0 flex-1 rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                >

                <button
                    class="rounded bg-buttonPrimary px-3 py-2 text-sm text-buttonTextPrimary disabled:opacity-50"
                    :disabled="club.subscription_capabilities?.member_invitation_remaining_today === 0"
                >
                    {{ $t('teams_workspace.ui.invite') }}
                </button>
            </form>

            <p
                v-if="club.subscription_capabilities?.member_invitation_daily_limit"
                class="text-xs text-secondary"
            >
                {{ $t('teams_workspace.ui.free_limit', {
                    remaining: club.subscription_capabilities.member_invitation_remaining_today,
                    limit: club.subscription_capabilities.member_invitation_daily_limit,
                }) }}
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
        </div>
    </div>
</template>
