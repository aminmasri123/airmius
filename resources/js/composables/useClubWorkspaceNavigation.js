import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePermissions } from '@/composables/usePermissions'
import { useI18n } from 'vue-i18n'

export const useClubWorkspaceNavigation = () => {
    const page = usePage()
    const { can } = usePermissions()
    const { t } = useI18n()
    const hasClubMembership = computed(() => Boolean(page.props.workspaceContext?.clubs?.length || page.props.auth?.user?.clubs?.length || page.props.auth?.user?.club_count))
    const activeClubId = computed(() => (
        page.props.workspaceContext?.current?.id
        ?? page.props.workspaceContext?.clubs?.[0]?.id
        ?? page.props.auth?.user?.clubs?.[0]?.id
        ?? null
    ))
    const canManageClubWorkspace = computed(() => Boolean(can('club-memberships.view') || can('club-cockpit.view')))

    const items = computed(() => [
        page.props.workAutomationAvailable
            ? { key: 'automation', label: t('shell.items.work_automation'), href: route('auth.work-automation.index'), icon: 'las la-cogs', activePaths: ['/club-work-automation'] }
            : null,
        activeClubId.value && (canManageClubWorkspace.value || hasClubMembership.value)
            ? {
                key: 'organization',
                label: canManageClubWorkspace.value ? 'Vereinsverwaltung' : 'Mein Verein',
                href: canManageClubWorkspace.value
                    ? route('auth.clubs.administration', activeClubId.value)
                    : `${route('auth.clubs.show', activeClubId.value)}?tab=organization`,
                icon: canManageClubWorkspace.value ? 'las la-building' : 'las la-landmark',
                activePaths: canManageClubWorkspace.value ? [`/clubs/${activeClubId.value}/administration`] : ['/clubs'],
            }
            : null,
        can('club-cockpit.view')
            ? {
                key: 'cockpit',
                label: 'Vereins-Cockpit',
                href: route('auth.club-cockpit.index'),
                icon: 'las la-tachometer-alt',
                activePaths: ['/club-cockpit'],
            }
            : null,
        can('club-cockpit.view') || hasClubMembership.value
            ? {
                key: 'todos',
                label: 'To-dos',
                href: `${route('auth.club-cockpit.index')}?panel=tasks`,
                icon: 'las la-tasks',
                activePaths: ['/club-cockpit'],
            }
            : null,
        can('club-cockpit.view')
            ? {
                key: 'calendar',
                label: 'Kalender',
                href: `${route('auth.club-cockpit.index')}?panel=calendar`,
                icon: 'las la-calendar-alt',
                activePaths: ['/club-cockpit'],
            }
            : null,
        can('team.index')
            ? {
                key: 'structure',
                label: 'Vereine & Teams',
                href: route('auth.teams.index'),
                icon: 'las la-sitemap',
                activePaths: ['/teams', '/clubs'],
            }
            : null,
        can('club-cockpit.view') || can('trainer-cockpit.view')
            ? { key: 'planning', label: 'Saison & Wettkampf', href: route('auth.planning.index'), icon: 'las la-trophy', activePaths: ['/planning'] }
            : null,
        can('club-cockpit.view') || hasClubMembership.value
            ? { key: 'shifts', label: 'Helfer & Schichten', href: route('auth.club-staff-scheduling.index'), icon: 'las la-hands-helping', activePaths: ['/club-staff-scheduling'] }
            : null,
        { key: 'family-calendar', label: t('shell.items.family_calendar'), href: route('auth.family-calendar.index'), icon: 'las la-calendar-check', activePaths: ['/family-calendar'] },
        can('club-memberships.view')
            ? {
                key: 'memberships',
                label: 'Mitglieder',
                href: route('auth.club-memberships.index'),
                icon: 'las la-id-card',
                activePaths: ['/club-memberships'],
            }
            : null,
        page.props.clubFinanceAvailable
            ? {
                key: 'finance',
                label: 'Finanzen',
                href: route('auth.club-finance.index'),
                icon: 'las la-university',
                activePaths: ['/club-finance'],
            }
            : null,
        can('club-memberships.view')
            ? {
                key: 'inventory',
                label: 'Inventar & Ausleihe',
                href: route('auth.club-inventory.index'),
                icon: 'las la-boxes',
                activePaths: ['/club-inventory'],
            }
            : null,
    ].filter(Boolean))

    const hasItems = computed(() => items.value.length > 0)

    return { items, hasItems }
}
