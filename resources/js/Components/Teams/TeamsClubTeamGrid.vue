<script setup>
import TeamRoleOffers from '@/Components/Teams/TeamRoleOffers.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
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

const broadcastOpen = ref({})
const broadcastForms = ref({})
const broadcastNotices = ref({})
const broadcastSending = ref({})
const externalInviting = ref({})

const broadcastFormFor = (team) => {
    broadcastForms.value[team.id] ??= {
        subject: '',
        body: '',
        include_internal: true,
        include_external: true,
    }
    return broadcastForms.value[team.id]
}

const selectedExternalMemberMissingEmail = (team) => {
    const form = props.teamMemberFormFor(team)
    if (form.member_type !== 'external' || !form.user_id) {
        return false
    }
    const selected = props.availableTeamMemberOptions(team).find((option) => option.key === form.user_id)
    if (!selected) {
        return false
    }
    const missing = !selected.email
    if (missing && form.send_invitation) {
        form.send_invitation = false
    }
    return missing
}

const inviteExternalRosterMember = (team, member) => {
    const key = `${team.id}:${member.id}`
    if (externalInviting.value[key]) return
    externalInviting.value[key] = true
    broadcastNotices.value[team.id] = null

    router.post(route('auth.teams.external-members.invite', [team.id, member.id]), {}, {
        preserveScroll: true,
        onSuccess: () => {
            broadcastNotices.value[team.id] = {
                type: 'success',
                text: labels.value.inviteSent.replace('{name}', member.name),
            }
        },
        onError: (errors) => {
            broadcastNotices.value[team.id] = {
                type: 'error',
                text: errors.email || Object.values(errors)[0] || labels.value.inviteFailed,
            }
        },
        onFinish: () => {
            externalInviting.value[key] = false
        },
    })
}

const sendTeamBroadcast = (team) => {
    const form = broadcastFormFor(team)
    if (broadcastSending.value[team.id]) return
    broadcastSending.value[team.id] = true
    broadcastNotices.value[team.id] = null

    router.post(route('auth.teams.broadcast-mail.store', team.id), form, {
        preserveScroll: true,
        onSuccess: () => {
            broadcastForms.value[team.id] = {
                subject: '',
                body: '',
                include_internal: true,
                include_external: true,
            }
            broadcastOpen.value[team.id] = false
            broadcastNotices.value[team.id] = { type: 'success', text: labels.value.broadcastSent }
        },
        onError: (errors) => {
            broadcastNotices.value[team.id] = {
                type: 'error',
                text: errors.recipients || errors.subject || errors.body || Object.values(errors)[0] || labels.value.broadcastFailed,
            }
        },
        onFinish: () => {
            broadcastSending.value[team.id] = false
        },
    })
}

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
        withoutAccount: 'Ohne Konto',
        withoutAccountParen: '(ohne Konto)',
        invited: 'Eingeladen',
        reinvite: 'Erneut einladen',
        invite: 'Einladen',
        internalWithAccount: 'Intern (mit Konto)',
        externalWithoutAccount: 'Extern (ohne Konto)',
        searchMemberPlaceholder: 'Mitglied suchen (Name oder E-Mail)...',
        chooseExternalMember: 'Externes Vereinsmitglied wählen',
        addAndInvite: 'Hinzufügen & einladen',
        sendInvitation: 'Einladung senden',
        sendEmailInvitation: 'E-Mail-Einladung senden',
        channelInternal: 'Intern (App-Benachrichtigung)',
        channelEmail: 'Extern (E-Mail)',
        channelBoth: 'Intern & E-Mail',
        externalMissingEmail: 'Dieses externe Mitglied hat keine E-Mail-Adresse hinterlegt.',
        externalEmailOnlyHint: 'Für externe Mitglieder ohne Konto ist nur eine E-Mail-Einladung möglich.',
        closeTeamEmail: 'Team-E-Mail schließen',
        sendTeamEmail: 'E-Mail an Team senden',
        broadcastSubjectPlaceholder: 'Betreff der Team-E-Mail...',
        broadcastBodyPlaceholder: 'Nachricht an alle ausgewählten Kader-Mitglieder...',
        internalMembers: 'Interne Mitglieder',
        externalMembers: 'Externe Mitglieder (ohne Konto)',
        sending: 'Wird gesendet...',
        sendBroadcast: 'Rundmail senden',
        inviteSent: 'E-Mail-Einladung an {name} wurde gesendet.',
        inviteFailed: 'E-Mail-Einladung konnte nicht gesendet werden.',
        broadcastSent: 'Team-E-Mail wurde versendet.',
        broadcastFailed: 'Team-E-Mail konnte nicht gesendet werden.',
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
        withoutAccount: 'No account',
        withoutAccountParen: '(no account)',
        invited: 'Invited',
        reinvite: 'Re-invite',
        invite: 'Invite',
        internalWithAccount: 'Internal (with account)',
        externalWithoutAccount: 'External (no account)',
        searchMemberPlaceholder: 'Search member (name or email)...',
        chooseExternalMember: 'Select external club member',
        addAndInvite: 'Add & invite',
        sendInvitation: 'Send invitation',
        sendEmailInvitation: 'Send email invitation',
        channelInternal: 'Internal (app notification)',
        channelEmail: 'External (email)',
        channelBoth: 'Internal & email',
        externalMissingEmail: 'This external member has no email address on file.',
        externalEmailOnlyHint: 'Only email invitations are available for external members without an account.',
        closeTeamEmail: 'Close team email',
        sendTeamEmail: 'Send email to team',
        broadcastSubjectPlaceholder: 'Team email subject...',
        broadcastBodyPlaceholder: 'Message to all selected roster members...',
        internalMembers: 'Internal members',
        externalMembers: 'External members (no account)',
        sending: 'Sending...',
        sendBroadcast: 'Send broadcast',
        inviteSent: 'Email invitation sent to {name}.',
        inviteFailed: 'Email invitation could not be sent.',
        broadcastSent: 'Team email has been sent.',
        broadcastFailed: 'Team email could not be sent.',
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
        withoutAccount: 'Sans compte',
        withoutAccountParen: '(sans compte)',
        invited: 'Invité',
        reinvite: 'Réinviter',
        invite: 'Inviter',
        internalWithAccount: 'Interne (avec compte)',
        externalWithoutAccount: 'Externe (sans compte)',
        searchMemberPlaceholder: 'Rechercher un membre (nom ou e-mail)...',
        chooseExternalMember: 'Choisir un membre externe du club',
        addAndInvite: 'Ajouter et inviter',
        sendInvitation: 'Envoyer une invitation',
        sendEmailInvitation: 'Envoyer une invitation par e-mail',
        channelInternal: "Interne (notification d'application)",
        channelEmail: 'Externe (e-mail)',
        channelBoth: 'Interne et e-mail',
        externalMissingEmail: "Ce membre externe n'a pas d'adresse e-mail enregistrée.",
        externalEmailOnlyHint: "Seule l'invitation par e-mail est possible pour les membres externes sans compte.",
        closeTeamEmail: "Fermer l'e-mail d'équipe",
        sendTeamEmail: "Envoyer un e-mail à l'équipe",
        broadcastSubjectPlaceholder: "Objet de l'e-mail d'équipe...",
        broadcastBodyPlaceholder: "Message à tous les membres sélectionnés de l'effectif...",
        internalMembers: 'Membres internes',
        externalMembers: 'Membres externes (sans compte)',
        sending: 'Envoi...',
        sendBroadcast: "Envoyer l'e-mail",
        inviteSent: "L'invitation par e-mail a été envoyée à {name}.",
        inviteFailed: "L'invitation par e-mail n'a pas pu être envoyée.",
        broadcastSent: "L'e-mail d'équipe a été envoyé.",
        broadcastFailed: "L'e-mail d'équipe n'a pas pu être envoyé.",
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
        withoutAccount: 'بدون حساب',
        withoutAccountParen: '(بدون حساب)',
        invited: 'مدعو',
        reinvite: 'إعادة الدعوة',
        invite: 'دعوة',
        internalWithAccount: 'داخلي (بحساب)',
        externalWithoutAccount: 'خارجي (بدون حساب)',
        searchMemberPlaceholder: 'البحث عن عضو (الاسم أو البريد)...',
        chooseExternalMember: 'اختر عضواً خارجياً في النادي',
        addAndInvite: 'إضافة ودعوة',
        sendInvitation: 'إرسال دعوة',
        sendEmailInvitation: 'إرسال دعوة بالبريد الإلكتروني',
        channelInternal: 'داخلي (إشعار التطبيق)',
        channelEmail: 'خارجي (البريد الإلكتروني)',
        channelBoth: 'داخلي وبريد إلكتروني',
        externalMissingEmail: 'لا يوجد بريد إلكتروني مسجل لهذا العضو الخارجي.',
        externalEmailOnlyHint: 'الدعوة عبر البريد الإلكتروني فقط متاحة للأعضاء الخارجيين بدون حساب.',
        closeTeamEmail: 'إغلاق بريد الفريق',
        sendTeamEmail: 'إرسال بريد للفريق',
        broadcastSubjectPlaceholder: 'موضوع بريد الفريق...',
        broadcastBodyPlaceholder: 'رسالة إلى جميع أعضاء القائمة المحددين...',
        internalMembers: 'الأعضاء الداخليون',
        externalMembers: 'الأعضاء الخارجيون (بدون حساب)',
        sending: 'جارٍ الإرسال...',
        sendBroadcast: 'إرسال البريد الجماعي',
        inviteSent: 'تم إرسال دعوة البريد الإلكتروني إلى {name}.',
        inviteFailed: 'تعذر إرسال دعوة البريد الإلكتروني.',
        broadcastSent: 'تم إرسال بريد الفريق.',
        broadcastFailed: 'تعذر إرسال بريد الفريق.',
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
                            {{ $t('teams_workspace.ui.member_count', { count: (team.users?.length || 0) + (team.external_members?.length || 0) }) }}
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
                            {{ (Array.isArray(member.pivot.roles) && member.pivot.roles.length ? member.pivot.roles : (typeof member.pivot.roles === 'string' && member.pivot.roles.startsWith('[') ? JSON.parse(member.pivot.roles) : [member.pivot.role])).map((role) => teamRoleLabel(role)).join(' · ') }}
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

                <div
                    v-for="member in (team.external_members || [])"
                    :key="`external-${member.id}`"
                    class="flex items-center gap-3 rounded-lg p-2 hover:bg-muted"
                >
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold">
                        {{ initials(member.name) }}
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="truncate text-sm font-medium text-primary">
                                {{ member.name }}
                            </p>
                            <span class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-secondary">
                                {{ labels.withoutAccount }}
                            </span>
                            <span
                                v-if="member.invitation_status === 'pending'"
                                class="shrink-0 rounded-full bg-buttonPrimary/15 px-2 py-0.5 text-[11px] font-medium text-primary"
                            >
                                {{ labels.invited }}
                            </span>
                        </div>

                        <p class="truncate text-xs text-secondary">
                            {{ teamRoleLabel(member.pivot?.role || 'Player') }}<template v-if="member.email"> · {{ member.email }}</template>
                        </p>
                    </div>

                    <button
                        v-if="team.can_manage_members && member.email"
                        type="button"
                        class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary hover:bg-card disabled:opacity-50"
                        :disabled="externalInviting[`${team.id}:${member.id}`]"
                        @click="inviteExternalRosterMember(team, member)"
                    >
                        {{ member.invitation_status === 'pending' ? labels.reinvite : labels.invite }}
                    </button>

                    <span
                        v-else
                        class="rounded-full bg-muted px-2 py-1 text-xs text-secondary"
                    >
                        {{ teamRoleLabel(member.pivot?.role || 'Player') }}
                    </span>

                    <button
                        v-if="team.can_remove_members"
                        type="button"
                        class="rounded border border-border px-2 py-1 text-xs font-semibold text-primary hover:border-error/40 hover:bg-error/10 hover:text-readable-red"
                        @click="removeTeamMember(team, member, true)"
                    >
                        {{ $t('teams_workspace.ui.remove_member') }}
                    </button>
                </div>
            </div>

            <form
                v-if="team.can_manage"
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
                            {{ labels.internalWithAccount }}
                        </button>
                        <button
                            type="button"
                            class="rounded-md px-2.5 py-1 font-semibold transition"
                            :class="teamMemberFormFor(team).member_type === 'external'
                                ? 'bg-buttonPrimary text-buttonTextPrimary'
                                : 'text-secondary hover:text-primary'"
                            @click="teamMemberFormFor(team).member_type = 'external'; teamMemberFormFor(team).user_id = ''; teamMemberFormFor(team).role = 'Player'; teamMemberFormFor(team).invitation_channel = 'email'"
                        >
                            {{ labels.externalWithoutAccount }}
                        </button>
                    </div>

                    <input
                        v-model="teamMemberFormFor(team).search"
                        type="search"
                        :placeholder="labels.searchMemberPlaceholder"
                        class="min-w-[12rem] flex-1 rounded border border-border bg-inputBg px-3 py-1.5 text-xs text-primary placeholder:text-secondary"
                    >
                </div>

                <div class="grid gap-2 sm:grid-cols-[minmax(0,1fr)_10rem_auto]">
                    <select
                        v-model="teamMemberFormFor(team).user_id"
                        class="min-w-0 rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    >
                        <option value="">
                            {{ teamMemberFormFor(team).member_type === 'external'
                                ? labels.chooseExternalMember
                                : $t('teams_workspace.ui.choose_member') }}
                        </option>
                        <option
                            v-for="member in availableTeamMemberOptions(team)"
                            :key="member.key"
                            :value="member.key"
                        >
                            {{ member.name }}<template v-if="member.email"> · {{ member.email }}</template><template v-if="member.type === 'external'"> {{ labels.withoutAccountParen }}</template>
                        </option>
                    </select>

                    <select
                        v-model="teamMemberFormFor(team).role"
                        :disabled="teamMemberFormFor(team).member_type === 'external'"
                        class="rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary disabled:opacity-60"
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
                        {{ teamMemberFormFor(team).send_invitation
                            ? (teamMemberFormFor(team).member_type === 'external' ? labels.addAndInvite : labels.sendInvitation)
                            : $t('teams_workspace.ui.add_member') }}
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-3 text-xs text-secondary">
                    <label
                        class="inline-flex items-center gap-2 text-primary"
                        :class="selectedExternalMemberMissingEmail(team) ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'"
                    >
                        <input
                            v-model="teamMemberFormFor(team).send_invitation"
                            type="checkbox"
                            :disabled="selectedExternalMemberMissingEmail(team)"
                            class="rounded border-border text-buttonPrimary focus:ring-0 disabled:opacity-50"
                        >
                        <span>
                            {{ teamMemberFormFor(team).member_type === 'external'
                                ? labels.sendEmailInvitation
                                : labels.sendInvitation }}
                        </span>
                    </label>

                    <select
                        v-if="teamMemberFormFor(team).send_invitation && teamMemberFormFor(team).member_type !== 'external'"
                        v-model="teamMemberFormFor(team).invitation_channel"
                        class="rounded border border-border bg-inputBg px-2.5 py-1 text-xs text-primary"
                    >
                        <option value="internal">{{ labels.channelInternal }}</option>
                        <option value="email">{{ labels.channelEmail }}</option>
                        <option value="both">{{ labels.channelBoth }}</option>
                    </select>

                    <span
                        v-if="selectedExternalMemberMissingEmail(team)"
                        class="text-xs text-readable-red"
                    >
                        {{ labels.externalMissingEmail }}
                    </span>

                    <span
                        v-else-if="teamMemberFormFor(team).send_invitation && teamMemberFormFor(team).member_type === 'external'"
                        class="text-xs text-secondary"
                    >
                        {{ labels.externalEmailOnlyHint }}
                    </span>
                </div>
            </form>

            <section
                v-if="team.can_manage_members"
                class="space-y-2 border-t border-border pt-3"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button
                        type="button"
                        class="rounded border border-border bg-inputBg px-3 py-1.5 text-xs font-semibold text-primary hover:border-borderHover"
                        @click="broadcastOpen[team.id] = !broadcastOpen[team.id]"
                    >
                        {{ broadcastOpen[team.id] ? labels.closeTeamEmail : labels.sendTeamEmail }}
                    </button>

                    <p
                        v-if="broadcastNotices[team.id]"
                        class="text-xs font-medium"
                        :class="broadcastNotices[team.id].type === 'error' ? 'text-readable-red' : 'text-readable-green'"
                    >
                        {{ broadcastNotices[team.id].text }}
                    </p>
                </div>

                <form
                    v-if="broadcastOpen[team.id]"
                    class="space-y-2 rounded-lg border border-border bg-card p-3"
                    @submit.prevent="sendTeamBroadcast(team)"
                >
                    <input
                        v-model="broadcastFormFor(team).subject"
                        type="text"
                        required
                        maxlength="160"
                        :placeholder="labels.broadcastSubjectPlaceholder"
                        class="w-full rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary placeholder:text-secondary"
                    >

                    <textarea
                        v-model="broadcastFormFor(team).body"
                        rows="3"
                        required
                        maxlength="5000"
                        :placeholder="labels.broadcastBodyPlaceholder"
                        class="w-full rounded border border-border bg-inputBg px-3 py-2 text-sm text-primary placeholder:text-secondary"
                    />

                    <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
                        <div class="flex flex-wrap items-center gap-3 text-primary">
                            <label class="inline-flex cursor-pointer items-center gap-1.5">
                                <input
                                    v-model="broadcastFormFor(team).include_internal"
                                    type="checkbox"
                                    class="rounded border-border text-buttonPrimary focus:ring-0"
                                >
                                <span>{{ labels.internalMembers }}</span>
                            </label>
                            <label class="inline-flex cursor-pointer items-center gap-1.5">
                                <input
                                    v-model="broadcastFormFor(team).include_external"
                                    type="checkbox"
                                    class="rounded border-border text-buttonPrimary focus:ring-0"
                                >
                                <span>{{ labels.externalMembers }}</span>
                            </label>
                        </div>

                        <button
                            type="submit"
                            class="rounded bg-buttonPrimary px-3 py-1.5 text-xs font-semibold text-buttonTextPrimary disabled:opacity-50"
                            :disabled="broadcastSending[team.id] || (!broadcastFormFor(team).include_internal && !broadcastFormFor(team).include_external)"
                        >
                            {{ broadcastSending[team.id] ? labels.sending : labels.sendBroadcast }}
                        </button>
                    </div>
                </form>
            </section>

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
                    {{ processingJoinTeamIds.has(team.id)
                        ? $t('teams_workspace.ui.sending')
                        : (team.allows_direct_join ? $t('Direkt beitreten') : $t('teams_workspace.ui.request_join')) }}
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
