import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import { usePermissions } from '@/composables/usePermissions'
import { matchesNavigation } from '@/support/navigationMatch'

const PLATFORM_ROLES = ['super_admin', 'admin', 'system_admin', 'platform_engineer', 'security_admin']
const CLUB_ROLES = ['club_owner', 'club_admin', 'club_manager', 'academy_manager', 'financial_controller', 'media_manager']
const SPONSOR_ROLES = ['sponsor', 'sponsor_manager']
const OPERATION_PERMISSIONS = [
    'users.view', 'roles.manage', 'blog.view', 'blog.manage', 'payments.view',
    'invoices.view', 'subscriptions.manage', 'outfit-subscriptions.manage',
    'sponsors.view', 'admin.moderation.view', 'admin.settings.view', 'system.manage',
    'analytics.view', 'support.tickets', 'admin.operations.view',
]
const DEFAULT_FOOTER_NAVIGATION = ['training', 'teams', 'feed', 'nutrition', 'profile']

export const useAirmiusShellNavigation = (notificationsAvailable = null) => {
    const page = usePage()
    const { can, hasAny, hasAnyRole } = usePermissions()

    const configuredModules = computed(() => page.props.auth?.user?.navigation_modules?.enabled)
    const hasConfiguredModules = computed(() => Array.isArray(configuredModules.value))
    const enabledModules = computed(() => (hasConfiguredModules.value ? configuredModules.value : []))
    const moduleEnabled = (module) => enabledModules.value.includes(module)
    const isPlatform = computed(() => hasAnyRole(PLATFORM_ROLES))
    const isCoach = computed(() => hasConfiguredModules.value
        ? moduleEnabled('coach')
        : (!isPlatform.value && can('trainer-cockpit.view')))
    const isClub = computed(() => hasConfiguredModules.value
        ? moduleEnabled('club')
        : (!isPlatform.value && (hasAnyRole(CLUB_ROLES) || can('club-cockpit.view'))))
    const hasClubMembership = computed(() => Boolean(page.props.workspaceContext?.clubs?.length || page.props.auth?.user?.clubs?.length || page.props.auth?.user?.club_count))
    const activeClubId = computed(() => (
        page.props.workspaceContext?.current?.id
        ?? page.props.workspaceContext?.clubs?.[0]?.id
        ?? page.props.auth?.user?.clubs?.[0]?.id
        ?? null
    ))
    const canManageClubWorkspace = computed(() => Boolean(isClub.value || can('club-memberships.view') || can('club-cockpit.view')))
    const isSponsor = computed(() => !isPlatform.value && (hasAnyRole(SPONSOR_ROLES) || can('sponsor.workspace.view')))
    const isAthlete = computed(() => Boolean(page.props.auth?.user))
    const workspaceCount = computed(() => [isCoach.value, isClub.value, isSponsor.value].filter(Boolean).length)
    const canOperate = computed(() => hasAny(OPERATION_PERMISSIONS))
    const showStudio = computed(() => isPlatform.value && canOperate.value)
    const learningPaths = computed(() => showStudio.value && matchesNavigation(page.url, ['/learning/studio']) ? [] : ['/learning'])

    const item = (key, labelKey, icon, href, activePaths = [], badge = null, activeQuery = {}) => ({
        key,
        label: labelKey,
        icon,
        href,
        activePaths,
        activeQuery,
        badge,
        active: matchesNavigation(page.url, [href, ...activePaths], activeQuery),
    })

    const roleHome = computed(() => {
        if (isPlatform.value) return route('auth.dashboard')
        if (workspaceCount.value > 1) return route('auth.workspaces.index')
        if (isClub.value) return route('auth.club-cockpit.index')
        if (isCoach.value) return route('auth.trainer-cockpit.index')
        if (isSponsor.value) return route('auth.sponsor-workspace.index')

        return route('auth.feed.index')
    })

    const planHome = computed(() => {
        if (isAthlete.value || isCoach.value) return route('auth.training.index')

        return route('auth.events.index')
    })

    const organizationHome = computed(() => {
        if (isPlatform.value && can('users.view')) return route('members.index')
        if (isClub.value) return route('auth.club-cockpit.index')
        if (isSponsor.value) return route('auth.sponsor-workspace.index')

        return route('auth.teams.index')
    })

    const operationsHome = computed(() => {
        if (can('admin.operations.view')) return route('admin.operations.index')
        if (can('users.view')) return route('members.index')
        if (can('roles.manage')) return route('roles-permissions.index')
        if (can('admin.moderation.view')) return route('admin.moderation.index')
        if (can('subscriptions.manage')) return route('admin.commerce.index')
        if (can('outfit-subscriptions.manage')) return route('admin.outfit-subscriptions.index')
        if (can('blog.view')) return route('blogs.index')
        if (can('sponsors.view')) return route('sponsors.index')
        if (can('analytics.view')) return route('admin.product-analytics.index')
        if (can('admin.settings.view')) return route('admin.settings.index')

        return roleHome.value
    })

    const workspace = computed(() => {
        const currentClub = page.props.workspaceContext?.current

        if (currentClub?.type === 'club') return { label: currentClub.name, icon: 'las la-building', tone: 'club', translated: false }
        if (isPlatform.value) return { label: 'shell.workspace.platform', icon: 'las la-shield-alt', tone: 'platform', translated: true }
        if (workspaceCount.value > 1) return { label: 'shell.workspace.multiple', icon: 'las la-layer-group', tone: 'multiple', translated: true }
        if (isClub.value) return { label: 'shell.workspace.club', icon: 'las la-building', tone: 'club', translated: true }
        if (isCoach.value) return { label: 'shell.workspace.coach', icon: 'las la-chalkboard-teacher', tone: 'coach', translated: true }
        if (isSponsor.value) return { label: 'shell.workspace.sponsor', icon: 'las la-handshake', tone: 'sponsor', translated: true }

        return { label: 'shell.workspace.athlete', icon: 'las la-running', tone: 'athlete', translated: true }
    })

    const primarySpaces = computed(() => [
        item('today', 'shell.spaces.today', 'las la-sun', roleHome.value, ['/dashboard', '/workspaces', '/club-cockpit', '/trainer-cockpit', '/sponsor-cockpit', '/support']),
        item('plan', 'shell.spaces.plan', 'las la-calendar-alt', planHome.value, ['/training', '/events', '/nutrition', '/sport-map', '/planning', '/family-calendar']),
        item('community', 'shell.spaces.community', 'las la-comments', route('auth.feed.index'), ['/feed', '/conversations', '/friends', '/challenges', '/sport-matching', '/rides']),
        item('organization', 'shell.spaces.organization', 'las la-sitemap', organizationHome.value, ['/teams', '/clubs', '/club-memberships', '/club-work-automation', '/files']),
        item('discover', 'shell.spaces.discover', 'las la-compass', route('guest.marketplace'), ['/marketplace', ...learningPaths.value, '/blog', '/outfit-subscriptions', '/abos']),
        isPlatform.value && canOperate.value
            ? item('operations', 'shell.spaces.operations', 'las la-shield-alt', operationsHome.value, ['/admin', '/learning/studio'])
            : null,
    ].filter(Boolean))

    const footerDestination = (key) => {
        const destinations = {
            training: () => item('training', 'shell.items.training', 'las la-dumbbell', route('auth.training.index'), ['/training']),
            teams: () => item('teams', 'shell.items.teams', 'las la-users', route('auth.teams.index'), ['/teams', '/clubs']),
            feed: () => item('feed', 'shell.items.feed', 'las la-newspaper', route('auth.feed.index'), ['/feed']),
            nutrition: () => item('nutrition', 'shell.items.nutrition', 'las la-apple-alt', route('auth.nutrition.index'), ['/nutrition'], null, { tab: null }),
            profile: () => item('profile', 'shell.items.profile', 'las la-user', route('profile.show'), ['/user/profile']),
            events: () => item('events', 'shell.items.events', 'las la-calendar-check', route('auth.events.index'), ['/events']),
            drink: () => item('drink', 'shell.items.drink', 'las la-tint', `${route('auth.nutrition.index')}?tab=water`, ['/nutrition'], null, { tab: 'water' }),
            courses: () => item('courses', 'shell.items.courses', 'las la-graduation-cap', route('auth.learning.my-courses.index'), learningPaths.value),
            sport_map: () => item('sport_map', 'Sportkarte', 'las la-map-marked-alt', route('auth.sport-map.index'), ['/sport-map']),
            messages: () => can('chat.view') ? item('messages', 'shell.items.messages', 'las la-comments', route('auth.conversations.index'), ['/conversations']) : null,
            sport_matching: () => item('sport_matching', 'shell.items.matching', 'las la-random', route('auth.sport-matching.index'), ['/sport-matching']),
            carpool: () => can('rides.view') ? item('carpool', 'shell.items.rides', 'las la-car', route('auth.rides.index'), ['/rides']) : null,
            files: () => can('file.index') ? item('files', 'shell.items.files', 'las la-folder', route('auth.files.index'), ['/files']) : null,
            marketplace: () => item('marketplace', 'shell.items.marketplace', 'las la-shopping-bag', route('guest.marketplace'), ['/marketplace']),
            settings: () => item('settings', 'shell.items.settings', 'las la-cog', route('auth.settings'), ['/settings']),
            workspaces: () => workspaceCount.value > 1 || isPlatform.value
                ? item('workspaces', 'shell.workspace.multiple', 'las la-layer-group', route('auth.workspaces.index'), ['/workspaces'])
                : null,
            coach_cockpit: () => isCoach.value
                ? item('coach_cockpit', 'Trainer-Cockpit', 'las la-chalkboard-teacher', route('auth.trainer-cockpit.index'), ['/trainer-cockpit'])
                : null,
            club_cockpit: () => isClub.value && can('club-cockpit.view')
                ? item('club_cockpit', 'shell.items.club_cockpit', 'las la-building', route('auth.club-cockpit.index'), ['/club-cockpit'], null, { panel: null })
                : null,
            club_todos: () => isClub.value || hasClubMembership.value
                ? item('club_todos', 'shell.items.club_todos', 'las la-tasks', `${route('auth.club-cockpit.index')}?panel=tasks${page.props.workspaceContext?.current?.id ? '' : '&task_scope=all'}`, ['/club-cockpit'], null, { panel: 'tasks' })
                : null,
            club_calendar: () => isClub.value && can('club-cockpit.view')
                ? item('club_calendar', 'shell.items.club_calendar', 'las la-calendar-alt', `${route('auth.club-cockpit.index')}?panel=calendar`, ['/club-cockpit'], null, { panel: 'calendar' })
                : null,
            sponsors: () => isSponsor.value
                ? item('sponsors', 'shell.items.sponsors', 'las la-handshake', route('auth.sponsor-workspace.index'), ['/sponsor-cockpit'])
                : item('sponsors', 'shell.items.sponsors', 'las la-handshake', route('guest.sponsors'), ['/sponsoren']),
        }

        return destinations[key]?.() || null
    }

    const footerNavigationItems = computed(() => {
        const configured = page.props.auth?.user?.app_footer_navigation
        const selected = Array.isArray(configured) ? configured : DEFAULT_FOOTER_NAVIGATION
        const keys = [...new Set(selected)]
        const orderedKeys = isSponsor.value
            ? ['sponsors', ...keys.filter((key) => key !== 'sponsors')]
            : keys
        const resolved = orderedKeys.map(footerDestination).filter(Boolean).slice(0, 5)

        for (const fallback of DEFAULT_FOOTER_NAVIGATION) {
            if (resolved.length >= 3) break
            if (resolved.some((destination) => destination.key === fallback)) continue

            const destination = footerDestination(fallback)
            if (destination) resolved.push(destination)
        }

        return resolved
    })

    const unreadNotifications = computed(() => {
        const actor = page.props.auth?.user?.id
        const center = page.props.notificationCenter
        if (!actor || center?.actor_id !== actor || notificationsAvailable?.value === false) return 0
        return center.unread_count || 0
    })
    const unreadChats = computed(() => page.props.unreadChatsCount || 0)
    const pendingFriends = computed(() => page.props.friendCenter?.pending_received_count || 0)

    const groups = computed(() => {
        const result = [
            {
                key: 'plan',
                label: 'shell.groups.sport',
                icon: 'las la-running',
                items: [
                    isCoach.value ? item('coach_cockpit', 'Trainer-Cockpit', 'las la-chalkboard-teacher', route('auth.trainer-cockpit.index'), ['/trainer-cockpit']) : null,
                    (isAthlete.value || isCoach.value) ? item('training', 'shell.items.training', 'las la-dumbbell', route('auth.training.index'), ['/training']) : null,
                    can('event.index') ? item('events', 'shell.items.events', 'las la-calendar-check', route('auth.events.index'), ['/events']) : null,
                    (isClub.value || isCoach.value) ? item('planning', 'shell.items.planning', 'las la-trophy', route('auth.planning.index'), ['/planning']) : null,
                    isAthlete.value ? item('nutrition', 'shell.items.nutrition', 'las la-apple-alt', route('auth.nutrition.index'), ['/nutrition']) : null,
                    isAthlete.value ? item('routes', 'shell.items.routes', 'las la-route', route('auth.sport-map.index'), ['/sport-map']) : null,
                ].filter(Boolean),
            },
            {
                key: 'community',
                label: 'shell.groups.community',
                icon: 'las la-comments',
                items: [
                    item('feed', 'shell.items.feed', 'las la-newspaper', route('auth.feed.index'), ['/feed']),
                    can('chat.view') ? item('messages', 'shell.items.messages', 'las la-comments', route('auth.conversations.index'), ['/conversations'], unreadChats.value || null) : null,
                    isAthlete.value && can('friends.view') ? item('friends', 'shell.items.friends', 'las la-user-friends', route('auth.friends.index'), ['/friends'], pendingFriends.value || null) : null,
                    isAthlete.value ? item('matching', 'shell.items.matching', 'las la-random', route('auth.sport-matching.index'), ['/sport-matching']) : null,
                    isAthlete.value && can('rides.view') ? item('rides', 'shell.items.rides', 'las la-car', route('auth.rides.index'), ['/rides']) : null,
                ].filter(Boolean),
            },
            {
                key: 'organization',
                label: 'shell.groups.club',
                icon: 'las la-users',
                items: [
                    isClub.value && can('club-cockpit.view') ? item('club-cockpit', 'shell.items.club_cockpit', 'las la-tachometer-alt', route('auth.club-cockpit.index'), ['/club-cockpit'], null, { panel: null }) : null,
                    activeClubId.value && (canManageClubWorkspace.value || hasClubMembership.value)
                        ? item(
                            'club-organization',
                            canManageClubWorkspace.value ? 'Vereinsverwaltung' : 'Mein Verein',
                            canManageClubWorkspace.value ? 'las la-building' : 'las la-landmark',
                            canManageClubWorkspace.value
                                ? route('auth.clubs.administration', activeClubId.value)
                                : `${route('auth.clubs.show', activeClubId.value)}?tab=organization`,
                            canManageClubWorkspace.value ? [`/clubs/${activeClubId.value}/administration`] : ['/clubs'],
                        )
                        : null,
                    (isClub.value || hasClubMembership.value) ? item('club-todos', 'shell.items.club_todos', 'las la-tasks', `${route('auth.club-cockpit.index')}?panel=tasks${page.props.workspaceContext?.current?.id ? '' : '&task_scope=all'}`, ['/club-cockpit'], null, { panel: 'tasks' }) : null,
                    isClub.value && can('club-cockpit.view') ? item('club-calendar', 'shell.items.club_calendar', 'las la-calendar-alt', `${route('auth.club-cockpit.index')}?panel=calendar`, ['/club-cockpit'], null, { panel: 'calendar' }) : null,
                    (isCoach.value || isClub.value || hasClubMembership.value) && can('team.index') ? item('teams', 'shell.items.teams', 'las la-users', route('auth.teams.index'), ['/teams']) : null,
                    isClub.value && can('club-memberships.view') ? item('members', 'shell.items.members', 'las la-id-card', route('auth.club-memberships.index'), ['/club-memberships'], null, { tab: [null, 'members', 'prospects', 'requests', 'rules', 'surveys', 'audit'] }) : null,
                    page.props.clubFinanceAvailable ? item('club-finance', 'Finanzen', 'las la-university', `${route('auth.club-memberships.index')}?tab=payments`, ['/club-memberships'], null, { tab: ['payments', 'cashbook', 'bank', 'invoices', 'schedule', 'exports'] }) : null,
                    item('family-calendar', 'shell.items.family_calendar', 'las la-calendar-alt', route('auth.family-calendar.index'), ['/family-calendar']),
                    page.props.workAutomationAvailable ? item('work-automation', 'shell.items.work_automation', 'las la-cogs', route('auth.work-automation.index'), ['/club-work-automation']) : null,
                    can('file.index') ? item('files', 'shell.items.files', 'las la-folder-open', route('auth.files.index'), ['/files']) : null,
                ].filter(Boolean),
            },
            {
                key: 'operations',
                label: 'shell.groups.management',
                icon: 'las la-user-shield',
                items: [
                    isSponsor.value ? item('sponsor-cockpit', 'shell.items.sponsor', 'las la-handshake', route('auth.sponsor-workspace.index'), ['/sponsor-cockpit']) : null,
                ].filter(Boolean),
            },
            {
                key: 'discover',
                label: 'shell.groups.discover',
                icon: 'las la-compass',
                items: [
                    isAthlete.value ? item('club-discovery', 'guest.subnav.clubs', 'las la-building', route('guest.vereine'), ['/vereine']) : null,
                    item('challenges', 'shell.items.challenges', 'las la-flag-checkered', route('auth.challenges.index'), ['/challenges']),
                    item('marketplace', 'shell.items.marketplace', 'las la-shopping-bag', route('guest.marketplace'), ['/marketplace']),
                    item('jobs', 'shell.items.jobs', 'las la-briefcase', `${route('guest.jobs')}?type=professional`, ['/jobs'], null, { type: 'professional' }),
                    item('volunteer', 'shell.items.volunteer', 'las la-hands-helping', `${route('guest.jobs')}?type=volunteer`, ['/jobs'], null, { type: 'volunteer' }),
                    item('courses', 'shell.items.courses', 'las la-graduation-cap', route('auth.learning.my-courses.index'), learningPaths.value),
                    item('blog', 'shell.items.blog', 'las la-pen-nib', route('guest.blog.index'), ['/blog']),
                    !isSponsor.value ? item('become-sponsor', 'Sponsor-Antrag', 'las la-handshake', route('auth.sponsor-applications.create'), ['/sponsor-werden']) : null,
                ].filter(Boolean),
            },
            {
                key: 'today',
                label: 'shell.groups.account',
                icon: 'las la-user-circle',
                items: [
                    can('notifications.view') ? item('notifications', 'shell.items.notifications', 'las la-bell', route('auth.notifications.index'), ['/notifications'], unreadNotifications.value || null) : null,
                    isAthlete.value ? item('outfit', 'shell.items.outfit', 'las la-tshirt', route('auth.outfit-subscriptions.index'), ['/outfit-subscriptions']) : null,
                    item('plans', 'shell.items.plans', 'las la-rocket', route('guest.pricing'), ['/abos']),
                    item('settings', 'shell.items.settings', 'las la-cog', route('auth.settings'), ['/settings']),
                    item('support', 'shell.items.support', 'las la-headset', route('auth.support.index'), ['/support']),
                    item('guest-page', 'shell.items.guest_page', 'las la-globe', route('welcome'), ['/welcome']),
                ].filter(Boolean),
            },
        ]

        if (canOperate.value) {
            const operations = result.find((group) => group.key === 'operations')
            operations.items.push(
                    can('admin.operations.view') ? item('operations-overview', 'shell.items.operations', 'las la-stream', route('admin.operations.index'), ['/admin/operations']) : null,
                    can('system.manage') ? item('club-administration', 'guest.sports.clubs', 'las la-building', route('admin.clubs.index'), ['/admin/clubs']) : null,
                    can('system.manage')
                        ? item('club-verifications', 'Vereinsprüfung', 'las la-clipboard-check', route('admin.club-verifications.index'), ['/admin/club-verifications'])
                        : (can('admin.moderation.view')
                            ? item('club-name-claims', 'Namensansprüche', 'las la-flag', `${route('admin.club-verifications.index')}?tab=claims`, ['/admin/club-verifications'])
                            : null),
                    can('system.manage') ? item('trainer-applications', 'Traineranträge', 'las la-chalkboard-teacher', route('admin.trainer-applications.index'), ['/admin/trainer-applications']) : null,
                    can('system.manage') ? item('sponsor-applications', 'Sponsor-Anträge', 'las la-handshake', route('admin.sponsor-applications.index'), ['/admin/sponsor-applications']) : null,
                    can('users.view') ? item('users', 'shell.items.users', 'las la-users-cog', route('members.index'), ['/admin/users', '/admin/members']) : null,
                    can('roles.manage') ? item('roles', 'shell.items.roles', 'las la-user-shield', route('roles-permissions.index'), ['/admin/roles']) : null,
                    can('admin.moderation.view') ? item('moderation', 'shell.items.moderation', 'las la-user-check', route('admin.moderation.index'), ['/admin/moderation']) : null,
                    can('subscriptions.manage') ? item('commerce', 'shell.items.commerce', 'las la-chart-line', route('admin.commerce.index'), ['/admin/commerce', '/admin/payments', '/admin/invoices']) : null,
                    can('subscriptions.manage') ? item('subscription-management', 'shell.items.subscription_management', 'las la-credit-card', route('admin.subscriptions.index'), ['/admin/subscriptions', '/admin/subscription-invoices']) : null,
                    can('outfit-subscriptions.manage') ? item('outfit-management', 'Admin Outfit-Abos', 'las la-tshirt', route('admin.outfit-subscriptions.index'), ['/admin/outfit-subscriptions', '/admin/outfit-deliveries']) : null,
                    can('blog.view') ? item('content', 'shell.items.content', 'las la-pen-nib', route('blogs.index'), ['/admin/blogs']) : null,
                    showStudio.value ? item('tutor-studio', 'Tutor-Studio öffnen', 'las la-chalkboard-teacher', route('auth.learning.studio.index'), ['/learning/studio']) : null,
                    can('sponsors.view') ? item('sponsors', 'shell.items.sponsors', 'las la-handshake', route('sponsors.index'), ['/admin/sponsors']) : null,
                    can('analytics.view') ? item('analytics', 'shell.items.analytics', 'las la-chart-bar', route('admin.product-analytics.index'), ['/admin/product-analytics']) : null,
                    can('admin.settings.view') ? item('admin-settings', 'shell.items.system', 'las la-cog', route('admin.settings.index'), ['/admin/settings']) : null,
            )
            operations.items = operations.items.filter(Boolean)
        }

        return result.filter((group) => group.items.length)
    })

    // The logo always points home. Only add an overview row for a separate landing page.
    const showOverview = computed(() => !groups.value.some(group =>
        group.items.some(entry => entry.href === roleHome.value),
    ))

    return {
        groups,
        showOverview,
        primarySpaces,
        footerNavigationItems,
        footerDestination,
        roleHome,
        workspace,
        isPlatform,
        isCoach,
        isClub,
        isSponsor,
        isAthlete,
    }
}
