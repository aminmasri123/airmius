<!-- Components/Layouts/AppLayout.vue -->
<script setup>
import Sidebar from '@/Components/Auth/Sidebar.vue'
import AdminTwoFactorNotice from '@/Components/Auth/AdminTwoFactorNotice.vue'
import AppMobileBottomNav from '@/Components/Auth/Layouts/AppMobileBottomNav.vue'
import AppMobileSearchOverlay from '@/Components/Auth/Layouts/AppMobileSearchOverlay.vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import UserCard from '@/Components/Auth/UserCard.vue'
import { ref, computed, onMounted, onUnmounted, provide, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAirmiusShellNavigation } from '@/composables/useAirmiusShellNavigation'
import { createPartialReloader } from '@/services/partialReload'

const props = defineProps({
    title: String,
    viewportLocked: {
        type: Boolean,
        default: false,
    },
})

const page = usePage()
const { workspace } = useAirmiusShellNavigation()
const { t, te, locale } = useI18n()
const workspaceTitle = computed(() => workspace.value.translated ? t(workspace.value.label) : workspace.value.label)
const showMobileBottomNav = computed(() => ![
    'Auth/Dashboard/Training/Index',
    'Auth/Dashboard/Training/LogCreate',
].includes(page.component))
const localeCode = computed(() => ({
    de: 'de-DE',
    en: 'en-US',
    fr: 'fr-FR',
    ar: 'ar-EG',
}[locale.value] || 'de-DE'))
const permissionDeniedMessage = computed(() => te('global_feedback.permission_denied') ? t('global_feedback.permission_denied') : 'Du hast dafür keine Berechtigung.')
const feedbackText = (key, fallback, params = {}) => te(key) ? t(key, params) : fallback
const defaultBackendPermissionMessages = new Set([
    'Forbidden',
    'This action is forbidden.',
    'This action is unauthorized.',
])

const componentTitles = {
    'Auth/Dashboard/Index': 'Dashboard',
    'Auth/Dashboard/Workspaces/Index': 'Arbeitsbereiche',
    'Auth/Dashboard/ClubCockpit/Index': 'Vereins-Cockpit',
    'Auth/Dashboard/Feed/Index': 'Feed',
    'Auth/Dashboard/Files/Index': 'Dateien',
    'Auth/Dashboard/Events/Index': 'Events',
    'Auth/Dashboard/Training/Index': 'Trainingspläne',
    'Auth/Dashboard/Training/LogCreate': 'Training dokumentieren',
    'Auth/Dashboard/Nutrition/Index': 'Ernährung',
    'Auth/Dashboard/SportMap/Index': 'Sportkarte',
    'Auth/Dashboard/Friends/Index': 'Freunde',
    'Auth/Dashboard/Rides/Index': 'Fahrgemeinschaften',
    'Auth/Dashboard/Notifications/Index': 'Benachrichtigungen',
    'Auth/Dashboard/Settings/Index': 'Einstellungen',
    'Auth/Dashboard/Learning/MyCourses': 'Meine Kurse',
    'Auth/Dashboard/Learning/Studio': 'Lernplattform',
    'Auth/Dashboard/Commerce/Index': 'Commerce',
    'Auth/Dashboard/Commerce/Cart': 'Warenkorb',
    'Auth/Dashboard/Commerce/BankTransfer': 'Überweisung',
    'Auth/Dashboard/OutfitSubscriptions/Index': 'Outfit-Abo',
    'Auth/Dashboard/Badges/UserIndex': 'Meine Badges',
    'Auth/Dashboard/Badges/Index': 'Badges verwalten',
    'Auth/Dashboard/Blogs/Index': 'Blogs',
    'Auth/Dashboard/Blogs/Categories': 'Blog-Kategorien',
    'Auth/Dashboard/ClubMemberships/Index': 'Mitglieder & Finanzen',
    'Auth/Dashboard/Teams/Index': 'Vereine & Teams',
    'Auth/Dashboard/Users/Index': 'Nutzerverwaltung',
    'Auth/Dashboard/Users/Create': 'Neuen Nutzer erstellen',
    'Auth/Dashboard/Users/Edit': 'Nutzer bearbeiten',
    'Auth/Dashboard/RolesPermissions/Index': 'Rollen & Rechte',
    'Auth/Dashboard/GamificationRules/Index': 'Gamification',
    'Auth/Dashboard/Sports/Index': 'Sportarten verwalten',
    'Auth/Dashboard/Sponsors/Index': 'Sponsoren',
    'Auth/Dashboard/SponsorApplications/Create': 'Sponsor werden',
    'Auth/Dashboard/Admin/TrainerApplications/Index': 'Anträge prüfen',
    'Auth/Dashboard/MediaGuidelines/Index': 'Bildmaße',
    'Auth/Dashboard/Admin/Subscriptions/Index': 'Abo-Verwaltung',
    'Auth/Dashboard/Admin/Clubs/Index': 'Vereinsverwaltung',
    'Auth/Dashboard/Admin/SubscriptionInvoices/Index': 'Abo-Rechnungen',
    'Auth/Dashboard/Admin/ClubVerifications/Index': 'Vereinsprüfung',
    'Auth/Dashboard/Admin/MailCenter/Index': 'Mail-Zentrale',
    'Auth/Dashboard/Admin/ProviderCosts/Index': 'Provider-Kosten',
    'Auth/Dashboard/Admin/Settings/Index': 'Systemeinstellungen',
    'Auth/Dashboard/Admin/Payments/Index': 'Zahlungen',
    'Auth/Dashboard/Admin/Invoices/Index': 'Rechnungen',
    'Auth/Dashboard/Admin/OperatingContracts/Index': 'Betriebskosten & Verträge',
    'Auth/Dashboard/Admin/Commerce/Index': 'Admin Commerce',
    'Auth/Dashboard/Admin/OutfitSubscriptions/Index': 'Admin Outfit-Abos',
    'Auth/Dashboard/Admin/Moderation/Index': 'Moderation',
    'Auth/Dashboard/Admin/Operations/Index': 'Operations Center',
}

const dynamicPageTitle = computed(() => {
    const props = page.props || {}

    return props.profileUser?.name
        || props.teamProfile?.name
        || props.clubProfile?.name
        || props.event?.title
        || props.product?.title
        || props.item?.title
        || props.log?.title
        || props.award?.badge?.name
        || null
})

const pageTitle = computed(() => {
    return props.title
        || dynamicPageTitle.value
        || componentTitles[page.component]
        || 'Airmius'
})
const translatedPageTitle = computed(() => {
    const title = pageTitle.value

    return te(title) ? t(title) : title
})

const notificationOpen = ref(false)
const notificationBox = ref(null)
const searchOpen = ref(false)
const searchTerm = ref('')
const searchResults = ref([])
const searchLoading = ref(false)
const searchError = ref('')
const currentStatus = ref(page.props.auth?.user?.status || 'online')
const sidebarOpen = ref(false)
const sidebarButton = ref(null)
const topbar = ref(null)
const compactNavigation = ref(false)
let navigationObserver
let desktopMenu
// Media queries use the browser's initial font size. Follow the actual root
// size too, so increasing text alone cannot leave the content behind the rail.
function fitNavigation() {
    const rem = parseFloat(getComputedStyle(document.documentElement).fontSize)
    compactNavigation.value = rem > 16 && window.innerWidth < 48 * rem
    if (!compactNavigation.value && desktopMenu?.matches) sidebarOpen.value = false
}

watch(sidebarOpen, (open) => {
    if (!open && !searchOpen.value && (!desktopMenu?.matches || compactNavigation.value)) {
        sidebarButton.value?.focus({ preventScroll: true })
    }
}, { flush: 'post' })
const isRtl = computed(() => page.props.direction === 'rtl')
const markingAllNotificationsRead = ref(false)
const notificationRealtimeReady = ref(false)
const notificationSuspended = ref(typeof navigator !== 'undefined' && navigator.onLine === false)
const notificationActor = computed(() => page.props.auth?.user?.id)
const searchActorHeaders = computed(() => ({ 'X-Airmius-Search-Actor': String(notificationActor.value) }))
const inNotificationCenter = computed(() => page.component === 'Auth/Dashboard/Notifications/Index')
const notificationActorMatches = computed(() => Boolean(notificationActor.value)
    && page.props.notificationCenter?.actor_id === notificationActor.value
    && (!inNotificationCenter.value || page.props.notifications?.actor_id === notificationActor.value))
const notificationsAvailable = computed(() => !notificationSuspended.value && notificationActorMatches.value)
let notificationGeneration = 0
let lastNotificationRefresh = Date.now()
let boundRealtimeUser = null
let stopNotificationNavigation = null
let resumeTimer = null
const captureNotificationContext = () => {
    const generation = notificationGeneration
    const url = page.url
    return () => generation === notificationGeneration && notificationsAvailable.value && url === page.url
}
provide('notificationView', { notificationsAvailable, captureNotificationContext, markingAllNotificationsRead })
const feedbackMessages = ref([])

let notificationInterval = null
let notificationChannel = null
let chatCountChannel = null
let realtimeConnection = null
let realtimeStateHandler = null
let statusChannel = null
let markOfflineOnUnload = null
let searchTimeout = null
let searchController = null
let searchSessionChannel = null
let feedbackId = 0
const feedbackTimers = new Map()
let stopInertiaSuccess = null
let stopInertiaError = null
let stopInertiaInvalid = null
let stopInertiaException = null
const recentFeedback = new Map()
const shownFlashIds = new Set()
const notificationReloader = createPartialReloader({
    page,
    only: () => [
        'notificationCenter',
        'unreadChatsCount',
        'friendCenter',
        ...(inNotificationCenter.value ? ['notifications'] : []),
    ],
    onSuccess: () => {
        lastNotificationRefresh = Date.now()
        if (!notificationActorMatches.value) {
            closeNotifications()
            closeSearch()
            // A different tab can have replaced the cookie. Only a full visit
            // may replace the account and all its props together.
            const reportedActor = page.props.notificationCenter?.actor_id
            if (inNotificationCenter.value && reportedActor && reportedActor !== notificationActor.value && navigator.onLine) {
                window.location.reload()
            }
            return
        }
        notificationSuspended.value = false
    },
})
const eventReloader = createPartialReloader({
    only: ['events', 'calendarEvents', 'eventStats', 'nextEvent', 'calendar'],
    minInterval: 1200,
})

const unreadCount = computed(() => notificationsAvailable.value ? page.props.notificationCenter.unread_count : 0)
const unreadChatsCount = computed(() => page.props.unreadChatsCount || 0)
const latestNotifications = computed(() => notificationsAvailable.value ? page.props.notificationCenter.latest : [])

const statusOptions = [
    { value: 'online', label: 'status.online' },
    { value: 'offline', label: 'status.offline' },
    { value: 'training', label: 'status.training' },
    { value: 'work', label: 'status.work' },
]

const iconFor = (type) => ({
      'chat.message': 'las la-comment-dots',
      'chat.request': 'las la-comment-dots',
      'post.comment': 'las la-comments',
      'event.comment': 'las la-calendar-check',
      'event.cancelled': 'las la-calendar-times',
      'post.like': 'las la-heart',
    'friend.invite': 'las la-user-plus',
    'friend.accepted': 'las la-user-check',
    'team.invite': 'las la-users',
    'team.trainer_mentioned': 'las la-chalkboard-teacher',
    'team.member_removed': 'las la-user-minus',
    'club.member_removed': 'las la-user-times',
    'club.member_left': 'las la-door-open',
    'team.member_left': 'las la-door-open',
    'club.membership_request_created': 'las la-user-plus',
    'club.membership_request_withdrawn': 'las la-user-minus',
    'club.member_removal_objection': 'las la-exclamation-circle',
    'guardian.consent_requested': 'las la-user-shield',
    'profile.recommendation_received': 'las la-star',
    'profile.trainer_mentioned': 'las la-chalkboard-teacher',
    'user.followed': 'las la-user-plus',
    'commerce.order.created': 'las la-shopping-bag',
    'commerce.order.awaiting_transfer': 'las la-university',
    'commerce.order.issue_reported': 'las la-exclamation-circle',
    'commerce.order.issue_replied': 'las la-comments',
    'commerce.order.paid': 'las la-receipt',
    'commerce.order.shipping_updated': 'las la-shipping-fast',
    'invoice.created': 'las la-file-invoice',
    'invoice.status_updated': 'las la-file-invoice-dollar',
    'subscription.updated': 'las la-credit-card',
    'club.subscription.updated': 'las la-credit-card',
    'admin.ai_token.problem': 'las la-key',
    'admin.ai_token.expiring': 'las la-key',
}[type] || 'las la-bell')

const formatNotificationDate = (value) => {
    if (!value) return ''

    return new Intl.DateTimeFormat(localeCode.value, {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(value))
}

const closeNotifications = () => {
    notificationOpen.value = false
}

const markAllNotificationsAsRead = () => {
    if (!unreadCount.value || markingAllNotificationsRead.value) return

    markingAllNotificationsRead.value = true
    const isCurrent = captureNotificationContext()
    router.post(route('auth.notifications.read-all'), { actor_id: notificationActor.value }, {
        preserveScroll: true,
        preserveState: true,
        only: [
            'notificationCenter',
            'auth',
            ...(page.component === 'Auth/Dashboard/Notifications/Index' ? ['notifications'] : []),
        ],
        onFinish: () => {
            if (isCurrent()) markingAllNotificationsRead.value = false
        },
    })
}

const toggleNotifications = () => {
    if (!notificationsAvailable.value) {
        if (navigator.onLine) window.location.assign(route('auth.notifications.index'))
        return
    }
    notificationOpen.value = !notificationOpen.value
    if (notificationOpen.value) refreshNotifications()
}

const closeNotificationOnOutsideClick = (event) => {
    if (!notificationOpen.value || !notificationBox.value) return

    if (!notificationBox.value.contains(event.target)) {
        closeNotifications()
    }
}

const markAsRead = (notification) => {
    if (!notificationsAvailable.value || notification.read) return

    router.post(route('auth.notifications.read', notification.id), {}, {
        preserveScroll: true,
        preserveState: true,
        only: ['notificationCenter', 'auth', ...(page.component === 'Auth/Dashboard/Notifications/Index' ? ['notifications'] : [])],
    })
}

const openNotification = (notification) => {
    if (!notificationsAvailable.value) return
    const target = notification.data?.action_url || notification.data?.url
    closeNotifications()

    if (!target) {
        markAsRead(notification)
        return
    }

    if (notification.read) {
        router.visit(target)
        return
    }

    const isCurrent = captureNotificationContext()
    router.post(route('auth.notifications.read', notification.id), {}, {
        preserveScroll: true,
        preserveState: true,
        only: ['notificationCenter', 'auth', ...(inNotificationCenter.value ? ['notifications'] : [])],
        onSuccess: () => { if (isCurrent()) router.visit(target) },
    })
}

const refreshNotifications = () => {
    if (!navigator.onLine || document.hidden) return
    notificationReloader.refresh()
}

const suspendNotifications = () => {
    notificationGeneration++
    notificationSuspended.value = true
    notificationReloader.cancel({ abort: true })
    markingAllNotificationsRead.value = false
    closeNotifications()
    closeSearch()
}
const restoreNotifications = event => {
    if (event.type === 'pageshow' && !event.persisted) return
    suspendNotifications()
    window.clearTimeout(resumeTimer)
    // Let Inertia restore the history entry and its page number first.
    resumeTimer = window.setTimeout(refreshNotifications, 0)
}

const setStatus = (status) => {
    currentStatus.value = status
    window.axios.put(route('auth.user.status.update'), { status }).catch(() => { })
}

const closeSearch = () => {
    searchController?.abort()
    searchController = null
    window.clearTimeout(searchTimeout)
    searchOpen.value = false
    searchTerm.value = ''
    searchResults.value = []
    searchLoading.value = false
    searchError.value = ''
}

const openSearch = () => {
    if (!notificationActor.value) return
    notificationOpen.value = false
    sidebarOpen.value = false
    searchOpen.value = true
}

const recoverSearchSession = () => {
    closeSearch()
    // The full page and all account-bound links need the same fresh session.
    if (navigator.onLine) window.location.reload()
}

const handleGlobalShortcut = (event) => {
    if (event.key === 'Escape' && sidebarOpen.value) {
        event.preventDefault()
        sidebarOpen.value = false
        return
    }
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault()
        openSearch()
    }
}

const isCanceledRequest = (error) => error?.code === 'ERR_CANCELED' || error?.name === 'CanceledError'

const runSearch = async () => {
    const term = searchTerm.value.trim()

    if (!searchOpen.value || term.length < 2) {
        searchResults.value = []
        searchLoading.value = false
        return
    }

    searchController?.abort()
    const controller = new AbortController()
    searchController = controller
    searchLoading.value = true
    searchError.value = ''

    try {
        const response = await window.axios.get(route('auth.search'), {
            params: { q: term },
            signal: controller.signal,
            headers: { ...searchActorHeaders.value, 'X-Locale': locale.value },
        })
        if (searchController === controller && searchTerm.value.trim() === term) {
            searchResults.value = response.data.results || []
        }
    } catch (requestError) {
        if (!isCanceledRequest(requestError) && searchController === controller) {
            searchResults.value = []
            const response = requestError.response
            if (response?.data?.code === 'search_actor_changed') return recoverSearchSession()
            const queryError = response?.status === 422 ? response.data?.errors?.q?.[0] : ''
            searchError.value = queryError || t('search.error')
        }
    } finally {
        if (searchController === controller && !controller.signal.aborted) {
            searchController = null
            searchLoading.value = false
        }
    }
}

const requestJoin = (result) => {
    if (!searchOpen.value || !searchResults.value.includes(result) || !result.join_url) return

    router.post(result.join_url, {}, {
        headers: searchActorHeaders.value,
        preserveScroll: true,
        onSuccess: closeSearch,
    })
}

const removeFeedback = (id) => {
    feedbackMessages.value = feedbackMessages.value.filter((message) => message.id !== id)

    if (feedbackTimers.has(id)) {
        window.clearTimeout(feedbackTimers.get(id))
        feedbackTimers.delete(id)
    }
}

const addFeedback = (type, message, flashId = null, title = null) => {
    const text = String(message || '').trim()

    if (!text) return

    if (flashId) {
        const flashKey = `${type}:${flashId}`

        if (shownFlashIds.has(flashKey)) return

        shownFlashIds.add(flashKey)
    }

    const signature = `${type}:${text}`
    const now = Date.now()
    const recentUntil = recentFeedback.get(signature) || 0

    if (!flashId && recentUntil > now) return

    if (!flashId) {
        recentFeedback.set(signature, now + 12000)
    }

    recentFeedback.forEach((until, key) => {
        if (until <= now) {
            recentFeedback.delete(key)
        }
    })

    const existing = feedbackMessages.value.find((item) => item.type === type && item.message === text)

    if (existing) {
        feedbackMessages.value = [
            existing,
            ...feedbackMessages.value.filter((item) => item.id !== existing.id),
        ]

        if (feedbackTimers.has(existing.id)) {
            window.clearTimeout(feedbackTimers.get(existing.id))
        }

        feedbackTimers.set(existing.id, window.setTimeout(() => removeFeedback(existing.id), type === 'error' ? 7000 : 4500))
        return
    }

    const id = ++feedbackId
    feedbackMessages.value.unshift({
        id,
        type,
        message: text,
        title,
    })

    if (feedbackMessages.value.length > 4) {
        feedbackMessages.value.slice(4).forEach((item) => removeFeedback(item.id))
    }

    feedbackTimers.set(id, window.setTimeout(() => removeFeedback(id), type === 'error' ? 7000 : 4500))
}

const normalizeFeedbackMessage = (message) => {
    const text = String(message || '').trim()

    if (defaultBackendPermissionMessages.has(text)) {
        return permissionDeniedMessage.value
    }

    return text
}

const firstErrorMessage = (errors) => {
    const values = Object.values(errors || {}).flat()
    const first = values.map(normalizeFeedbackMessage).find((value) => value)

    return first || feedbackText('global_feedback.validation', 'Aktion konnte nicht abgeschlossen werden. Bitte prüfe deine Eingaben.')
}

const showFlashFeedback = (flash = {}) => {
    if (flash.success) {
        addFeedback('success', flash.success, flash.id, flash.success_title)
    }

    if (flash.error) {
        addFeedback('error', flash.error, flash.id)
    }

    if (flash.message) {
        addFeedback('info', flash.message, flash.id)
    }
}

const httpErrorMessage = (status) => {
    if (status === 401) return feedbackText('global_feedback.session_expired', 'Deine Sitzung ist abgelaufen. Bitte melde dich erneut an.')
    if (status === 403) return permissionDeniedMessage.value
    if (status === 404) return feedbackText('global_feedback.not_found', 'Der angeforderte Inhalt wurde nicht gefunden.')
    if (status === 419) return feedbackText('global_feedback.session_reload', 'Die Sitzung ist abgelaufen. Bitte lade die Seite neu und versuche es erneut.')
    if (status === 422) return feedbackText('global_feedback.validation', 'Bitte prüfe die Eingaben.')
    if (status >= 500) return feedbackText('global_feedback.server', 'Serverfehler. Bitte versuche es gleich erneut.')

    return feedbackText('global_feedback.action_failed', 'Aktion konnte nicht abgeschlossen werden.')
}

const installGlobalFeedback = () => {
    showFlashFeedback(page.props.flash || {})

    stopInertiaSuccess = router.on('success', (event) => {
        showFlashFeedback(event.detail.page.props.flash || {})
    })

    stopInertiaError = router.on('error', (event) => {
        if (event.formFeedbackHandled) return
        addFeedback('error', firstErrorMessage(event.detail.errors || {}))
    })

    stopInertiaInvalid = router.on('invalid', (event) => {
        if (event.detail.response?.data?.code === 'search_actor_changed') {
            event.preventDefault()
            return recoverSearchSession()
        }
        if (event.formFeedbackHandled) return
        event.preventDefault()
        addFeedback('error', httpErrorMessage(event.detail.response?.status))
    })

    stopInertiaException = router.on('exception', (event) => {
        if (event.formFeedbackHandled) return
        event.preventDefault()
        addFeedback('error', 'Unerwarteter Fehler. Bitte versuche es erneut.')
    })
}

const uninstallGlobalFeedback = () => {
    stopInertiaSuccess?.()
    stopInertiaError?.()
    stopInertiaInvalid?.()
    stopInertiaException?.()

    feedbackTimers.forEach((timer) => window.clearTimeout(timer))
    feedbackTimers.clear()
    recentFeedback.clear()
    shownFlashIds.clear()
}

const bindRealtime = () => {
    if (!window.Echo || !page.props.auth?.user?.realtime) return
    boundRealtimeUser = page.props.auth.user
    const user = boundRealtimeUser
    const active = () => boundRealtimeUser === user && notificationActor.value === user.id

    realtimeConnection = window.Echo.connector?.pusher?.connection || null
    if (realtimeConnection) {
        realtimeStateHandler = ({ current }) => {
            if (active() && current !== 'connected') notificationRealtimeReady.value = false
        }
        realtimeConnection.bind('state_change', realtimeStateHandler)
    }

    const activeChannel = page.props.auth.user.realtime.notification_channel
    notificationChannel = window.Echo
        .private(activeChannel)
        .subscribed(() => {
            if (!active()) return
            notificationRealtimeReady.value = true
            refreshNotifications()
        })
        .error(() => {
            if (active()) notificationRealtimeReady.value = false
        })
        .listen('.notification.created', () => {
            // A replayed event can already be counted outside the five-item preview.
            if (active()) refreshNotifications()
        })

    // Muted chats still update the unread count without creating a notification.
    chatCountChannel = window.Echo.private(`chat.user.${page.props.auth.user.id}`)
        .listen('.chat.conversation.updated', refreshNotifications)

    statusChannel = window.Echo
        .private(`users.status.${page.props.auth.user.id}`)
        .listen('.user.status.updated', (event) => {
            if (!active()) return
            if (Number(event.user?.id) === Number(page.props.auth?.user?.id)) {
                currentStatus.value = event.user.status
            }

            window.dispatchEvent(new CustomEvent('airmius:user-status-updated', {
                detail: event.user,
            }))
        })

    const eventChannels = [
        ...(page.props.auth.user.realtime.team_event_channels || []),
        ...(page.props.auth.user.realtime.club_event_channels || []),
        'events.public',
    ]

    eventChannels.forEach((channel) => {
        const subscription = channel === 'events.public'
            ? window.Echo.channel(channel)
            : window.Echo.private(channel)

        subscription.listen('.event.updated', () => {
            if (active() && window.location.pathname.startsWith('/events')) {
                eventReloader.refresh()
            }
        })
    })
}

const unbindRealtime = () => {
    const user = boundRealtimeUser
    boundRealtimeUser = null
    notificationRealtimeReady.value = false
    if (!window.Echo || !user?.realtime) return

    chatCountChannel?.stopListening('.chat.conversation.updated', refreshNotifications)
    chatCountChannel = null

    if (realtimeConnection && realtimeStateHandler) {
        realtimeConnection.unbind('state_change', realtimeStateHandler)
    }
    realtimeConnection = null
    realtimeStateHandler = null

    if (notificationChannel) {
        window.Echo.leave(user.realtime.notification_channel)
        notificationChannel = null
    }

    if (statusChannel) {
        window.Echo.leave(`users.status.${user.id}`)
        statusChannel = null
    }

    const eventChannels = [
        ...(user.realtime.team_event_channels || []),
        ...(user.realtime.club_event_channels || []),
        'events.public',
    ]

    eventChannels.forEach((channel) => {
        window.Echo.leave(channel)
    })
}

onMounted(() => {
    // Close old results immediately, even when the previous tab has a request
    // in flight. Storage-restricted tabs still have the server-side check.
    try {
        if (window.BroadcastChannel) {
            searchSessionChannel = new BroadcastChannel('airmius.search.account')
            searchSessionChannel.onmessage = event => {
                if (event.data !== notificationActor.value) closeSearch()
            }
            searchSessionChannel.postMessage(notificationActor.value)
        }
    } catch { /* Optional cross-tab notification. */ }
    desktopMenu = window.matchMedia('(min-width: 48rem)')
    desktopMenu.addEventListener('change', fitNavigation)
    fitNavigation()
    if (typeof ResizeObserver !== 'undefined') {
        navigationObserver = new ResizeObserver(fitNavigation)
        navigationObserver.observe(topbar.value)
    }
    installGlobalFeedback()

    setStatus(currentStatus.value === 'offline' ? 'online' : currentStatus.value)

    bindRealtime()

    markOfflineOnUnload = () => {
        if (!notificationActorMatches.value) return
        window.axios.put(route('auth.user.status.update'), { status: 'offline' }).catch(() => { })
    }

    window.addEventListener('beforeunload', markOfflineOnUnload)
    document.addEventListener('keydown', handleGlobalShortcut)
    document.addEventListener('pointerdown', closeNotificationOnOutsideClick)

    // A read on another device need not trigger a creation event.
    notificationInterval = window.setInterval(() => {
        if (!notificationRealtimeReady.value || notificationSuspended.value ||
            ((inNotificationCenter.value || notificationOpen.value) && Date.now() - lastNotificationRefresh >= 30000)) {
            refreshNotifications()
        }
    }, 5000)
    stopNotificationNavigation = router.on('before', event => {
        if (!event.detail.visit.async) notificationReloader.cancel({ abort: true })
    })
    document.addEventListener('visibilitychange', refreshNotifications)
    window.addEventListener('focus', refreshNotifications)
    window.addEventListener('offline', suspendNotifications)
    window.addEventListener('online', refreshNotifications)
    window.addEventListener('pagehide', suspendNotifications)
    window.addEventListener('pageshow', restoreNotifications)
    window.addEventListener('popstate', restoreNotifications)
})

onUnmounted(() => {
    searchSessionChannel?.close()
    document.body.style.overflow = ''
    desktopMenu?.removeEventListener('change', fitNavigation)
    navigationObserver?.disconnect()
    uninstallGlobalFeedback()

    if (markOfflineOnUnload) {
        window.removeEventListener('beforeunload', markOfflineOnUnload)
    }

    document.removeEventListener('keydown', handleGlobalShortcut)
    document.removeEventListener('pointerdown', closeNotificationOnOutsideClick)
    document.removeEventListener('visibilitychange', refreshNotifications)
    window.removeEventListener('focus', refreshNotifications)
    window.removeEventListener('offline', suspendNotifications)
    window.removeEventListener('online', refreshNotifications)
    window.removeEventListener('pagehide', suspendNotifications)
    window.removeEventListener('pageshow', restoreNotifications)
    window.removeEventListener('popstate', restoreNotifications)
    window.clearTimeout(resumeTimer)
    stopNotificationNavigation?.()

    unbindRealtime()

    if (notificationInterval) {
        window.clearInterval(notificationInterval)
    }

    notificationGeneration++
    notificationReloader.cancel({ abort: true })
    eventReloader.cancel()

    if (searchTimeout) {
        window.clearTimeout(searchTimeout)
    }
    searchController?.abort()
})

watch(searchTerm, () => {
    window.clearTimeout(searchTimeout)
    searchController?.abort()
    searchController = null
    searchError.value = ''

    if (searchTerm.value.trim().length < 2) {
        searchResults.value = []
        searchLoading.value = false
        return
    }

    searchResults.value = []
    searchLoading.value = true
    searchTimeout = window.setTimeout(runSearch, 300)
})

watch([() => page.props.workspaceContext?.current?.id, () => page.url], closeSearch)

watch(notificationActor, actor => {
    suspendNotifications()
    searchSessionChannel?.postMessage(actor)
    unbindRealtime()
    if (actor) {
        bindRealtime()
        refreshNotifications()
    }
}, { flush: 'sync' })

watch([sidebarOpen, searchOpen], ([isSidebarOpen, isSearchOpen]) => {
    if (typeof document === 'undefined') return

    document.body.style.overflow = isSidebarOpen || isSearchOpen ? 'hidden' : ''
})
</script>

<template>

    <Head :title="translatedPageTitle" />

    <div
        class="airmius-app-shell w-full bg-bg text-primary"
        :class="props.viewportLocked ? 'h-dvh overflow-hidden' : 'min-h-dvh'"
    >
        <a href="#main-content" class="skip-link" :inert="sidebarOpen">{{ t('Zum Hauptinhalt springen') }}</a>

        <Sidebar :open="sidebarOpen" :compact="compactNavigation" @close="sidebarOpen = false" />

        <Teleport to="body">
            <div
                v-if="feedbackMessages.length"
                class="pointer-events-none fixed inset-x-0 bottom-4 z-[90] flex flex-col gap-2 px-3 sm:left-auto sm:right-4 sm:w-[min(24rem,calc(100vw-2rem))] sm:px-0"
                role="status"
                aria-live="polite"
                aria-atomic="false"
            >
                <TransitionGroup name="airmius-feedback" tag="div" class="space-y-2">
                    <article
                        v-for="feedback in feedbackMessages"
                        :key="feedback.id"
                        class="pointer-events-auto flex items-start gap-3 rounded-2xl border bg-card/95 p-3 shadow-2xl backdrop-blur"
                        :class="{
                            'border-success/40': feedback.type === 'success',
                            'border-danger/40': feedback.type === 'error',
                            'border-air-blue/40': feedback.type === 'info',
                        }"
                    >
                        <span
                            class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl"
                            :class="{
                                'bg-success/15 text-readable-emerald': feedback.type === 'success',
                                'bg-danger/15 text-readable-red': feedback.type === 'error',
                                'bg-air-blue/15 text-readable-accent': feedback.type === 'info',
                            }"
                        >
                            <i
                                :class="[
                                    feedback.type === 'success' ? 'las la-check' : (feedback.type === 'error' ? 'las la-exclamation-circle' : 'las la-info-circle'),
                                    'text-xl'
                                ]"
                            ></i>
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-bold text-primary">
                                {{ feedback.title || (feedback.type === 'success' ? 'Gespeichert' : (feedback.type === 'error' ? 'Hinweis' : 'Info')) }}
                            </p>
                            <p class="mt-0.5 text-sm leading-5 text-secondary">{{ feedback.message }}</p>
                        </div>
                        <button
                            type="button"
                            class="rounded-lg p-1.5 text-secondary hover:bg-muted hover:text-primary"
                            aria-label="Meldung schließen"
                            @click="removeFeedback(feedback.id)"
                        >
                            <i class="las la-times text-lg"></i>
                        </button>
                    </article>
                </TransitionGroup>
            </div>
        </Teleport>

        <div
            class="flex min-w-0 flex-1 flex-col"
            :inert="sidebarOpen"
            :class="[
                !compactNavigation && (isRtl ? 'md:pr-72' : 'md:pl-72'),
                props.viewportLocked ? 'h-dvh overflow-hidden' : 'min-h-dvh',
            ]"
        >
            <!-- Topbar -->
            <header class="sticky top-0 shrink-0 border-b border-border bg-card/95 backdrop-blur" :class="notificationOpen ? 'z-50' : 'z-40'">
                <div ref="topbar" class="flex h-16 items-center justify-between px-3 sm:px-4 lg:px-6" :class="{ 'compact-topbar': compactNavigation }">

                    <!-- LINKS -->
                    <div class="flex items-center gap-2 min-w-0">

                        <!-- ☰ MOBILE MENU BUTTON -->
                        <button type="button" class="rounded-lg p-2 hover:bg-muted" :class="{ 'md:hidden': !compactNavigation }"
                            ref="sidebarButton"
                            aria-controls="app-navigation"
                            :aria-label="t('Navigation öffnen')"
                            :aria-expanded="sidebarOpen"
                            @click="sidebarOpen = !sidebarOpen">
                            <i class="las la-bars text-xl"></i>
                        </button>

                        <!-- Titel -->
                        <div class="min-w-0">
                            <p class="hidden truncate text-[10px] font-black uppercase tracking-[0.14em] text-secondary sm:block">
                                {{ workspaceTitle }}
                            </p>
                            <h1 class="truncate text-base font-semibold sm:text-lg">{{ translatedPageTitle }}</h1>
                        </div>
                    </div>

                    <!-- RECHTS -->
                    <div class="topbar-actions flex items-center gap-2 sm:gap-3">
                        <Link
                            v-if="!compactNavigation"
                            :href="route('welcome')"
                            class="hidden items-center gap-2 rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-muted lg:flex"
                        >
                            <i class="las la-external-link-alt text-lg"></i>
                            <span>{{ t('Gastseite') }}</span>
                        </Link>

                        <!-- Search Mobile -->
                        <button type="button" class="rounded-lg p-2 hover:bg-muted" :class="{ 'sm:hidden': !compactNavigation }"
                            :aria-label="t('Suche öffnen')"
                            @click="openSearch">
                            <i class="las la-search text-xl"></i>
                        </button>

                        <!-- Search Desktop -->
                        <button
                            v-if="!compactNavigation"
                            type="button"
                            class="hidden min-h-10 w-48 items-center gap-2 rounded-xl border border-border bg-inputBg px-3 text-sm text-secondary transition hover:border-air-blue/60 hover:text-primary focus-visible:ring-2 focus-visible:ring-air-blue sm:flex lg:w-72"
                            :aria-label="t('search.open_command')"
                            aria-haspopup="dialog"
                            :aria-expanded="searchOpen"
                            @click="openSearch"
                        >
                            <i class="las la-search text-lg" aria-hidden="true"></i>
                            <span class="min-w-0 flex-1 truncate text-start">{{ t('search.short') }}</span>
                            <kbd class="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-bold text-secondary">{{ t('search.shortcut') }}</kbd>
                        </button>

                        <!-- Chats -->
                        <Link href="/conversations" class="relative rounded-lg p-2 hover:bg-muted" :aria-label="t('Chats öffnen')">
                            <i class="las la-comments text-xl"></i>
                            <span
                                v-if="unreadChatsCount"
                                class="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-black"
                            >
                                {{ unreadChatsCount > 99 ? '99+' : unreadChatsCount }}
                            </span>
                        </Link>

                        <!-- Notifications -->
                        <div ref="notificationBox" class="relative">
                            <button
                                type="button"
                                class="relative rounded-lg p-2 hover:bg-muted"
                                :class="{ 'bg-muted': notificationOpen }"
                                :aria-label="t('Benachrichtigungen öffnen')"
                                :aria-expanded="notificationOpen"
                                aria-haspopup="dialog"
                                aria-controls="notification-popover"
                                @click="toggleNotifications"
                            >
                                <i class="las la-bell text-xl"></i>
                                <span
                                    v-if="unreadCount"
                                    class="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-red-500 px-1 text-[10px] font-bold leading-none text-black"
                                >
                                    {{ unreadCount > 99 ? '99+' : unreadCount }}
                                </span>
                            </button>

                            <div
                                v-if="notificationOpen && notificationsAvailable"
                                id="notification-popover"
                                class="fixed left-3 right-3 top-16 z-50 mt-0 flex max-h-[calc(100dvh-5rem)] flex-col overflow-y-auto rounded-2xl border border-border bg-card shadow-xl sm:absolute sm:ltr:left-auto sm:ltr:right-0 sm:rtl:left-0 sm:rtl:right-auto sm:top-full sm:mt-2 sm:w-[min(22rem,calc(100vw-1.5rem))] sm:rounded-xl"
                                role="dialog"
                                aria-modal="false"
                                aria-labelledby="notification-popover-title"
                            >
                                <div class="flex items-start justify-between gap-3 border-b border-border px-4 py-3">
                                    <div>
                                        <p id="notification-popover-title" class="text-sm font-semibold text-primary">{{ t('Benachrichtigungen') }}</p>
                                        <p class="text-xs text-secondary">
                                            {{ unreadCount ? t('notifications.unread_count', { count: unreadCount }) : t('Alles gelesen') }}
                                        </p>
                                    </div>

                                    <div class="flex flex-wrap justify-end gap-1">
                                        <button
                                            v-if="unreadCount"
                                            type="button"
                                            class="rounded-lg px-2 py-1 text-xs font-semibold text-readable-accent hover:bg-muted disabled:cursor-wait disabled:opacity-60"
                                            :disabled="markingAllNotificationsRead"
                                            @click="markAllNotificationsAsRead"
                                        >
                                            {{ t('notifications.mark_all_read') }}
                                        </button>

                                        <Link
                                            :href="route('auth.notifications.index')"
                                            class="rounded-lg px-2 py-1 text-xs font-semibold text-secondary hover:bg-muted hover:text-primary"
                                            @click="closeNotifications"
                                        >
                                            {{ t('Alle') }}
                                        </Link>
                                    </div>
                                </div>

                                <div v-if="latestNotifications.length" class="min-h-16 max-h-[calc(100dvh-10rem)] overflow-y-auto sm:max-h-96">
                                    <component
                                        v-for="notification in latestNotifications"
                                        :key="notification.id"
                                        :is="notification.data?.action_url || notification.data?.url ? 'a' : 'button'"
                                        :href="notification.data?.action_url || notification.data?.url || undefined"
                                        :data-notification-id="notification.id"
                                        type="button"
                                        class="flex w-full gap-3 border-b border-border px-3 py-3 text-left last:border-b-0 hover:bg-muted/60 sm:px-4"
                                        :class="[
                                            notification.read ? 'opacity-75' : '',
                                            notification.data?.action_url || notification.data?.url ? 'cursor-pointer' : 'cursor-default',
                                        ]"
                                        @click.prevent="notification.data?.action_url || notification.data?.url ? openNotification(notification) : markAsRead(notification)"
                                    >
                                        <div
                                            class="hidden h-10 w-10 shrink-0 items-center justify-center rounded-lg min-[380px]:flex"
                                            :class="notification.read ? 'bg-inputBg text-secondary' : 'bg-buttonPrimary text-buttonTextPrimary'"
                                        >
                                            <i :class="[iconFor(notification.type), 'text-lg']"></i>
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <p class="line-clamp-2 text-sm font-semibold text-primary sm:truncate">
                                                {{ notification.data?.title || t('Neue Benachrichtigung') }}
                                            </p>
                                            <p v-if="notification.data?.body" class="mt-0.5 line-clamp-2 text-xs text-secondary">
                                                {{ notification.data.body }}
                                            </p>
                                            <p class="mt-1 text-[11px] text-secondary">
                                                {{ formatNotificationDate(notification.created_at) }}
                                            </p>
                                        </div>

                                        <span
                                            v-if="notification.data?.action_url || notification.data?.url"
                                            class="flex h-9 w-9 shrink-0 items-center justify-center self-center rounded-full border border-border text-secondary"
                                        >
                                            <i class="las la-angle-right text-base"></i>
                                        </span>

                                        <span
                                            v-else-if="!notification.read"
                                            class="shrink-0 self-center rounded-full border border-border px-2.5 py-1 text-[11px] font-bold text-secondary"
                                        >
                                            {{ t('Neu') }}
                                        </span>
                                    </component>
                                </div>

                                <div v-else class="px-4 py-8 text-center">
                                    <div class="mx-auto flex h-11 w-11 items-center justify-center rounded-lg bg-muted text-secondary">
                                        <i class="las la-bell-slash text-xl"></i>
                                    </div>
                                    <p class="mt-3 text-sm font-semibold text-primary">{{ t('Keine Benachrichtigungen') }}</p>
                                    <p class="mt-1 text-xs text-secondary">{{ t('layout.notifications_empty_hint') }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- User -->
                        <div>
                            <UserCard />
                        </div>

                    </div>
                </div>
            </header>

            <AppMobileSearchOverlay
                v-if="searchOpen"
                v-model:search-term="searchTerm"
                :open="searchOpen"
                :actor-headers="searchActorHeaders"
                :search-error="searchError"
                :search-loading="searchLoading"
                :search-results="searchResults"
                @close="closeSearch"
                @session-changed="recoverSearchSession"
                @request-join="requestJoin"
                @retry="runSearch"
            />

            <!-- Content -->
            <main
                id="main-content"
                class="min-w-0 flex-1 p-3 pb-24 sm:p-4 lg:p-6"
                :class="[
                    props.viewportLocked ? 'min-h-0 overflow-hidden' : 'overflow-x-hidden',
                    showMobileBottomNav && !props.viewportLocked && 'sm:max-md:!pb-[calc(6rem+env(safe-area-inset-bottom))]',
                ]"
                tabindex="-1"
                :aria-label="translatedPageTitle"
            >
                <AdminTwoFactorNotice />
                <slot />
            </main>
        </div>

        <AppMobileBottomNav v-if="showMobileBottomNav" :inert="sidebarOpen" />
    </div>
</template>

<style scoped>
.compact-topbar {
    padding-inline: min(0.75rem, 3vw);
}
.compact-topbar .topbar-actions {
    gap: min(0.5rem, 2vw);
}
.compact-topbar :is(button[aria-controls="app-navigation"], .topbar-actions > button, .topbar-actions > a, button[aria-controls="notification-popover"]) {
    padding: min(0.5rem, 2vw);
}

.airmius-feedback-enter-active,
.airmius-feedback-leave-active {
    transition: opacity 160ms ease, transform 160ms ease;
}

.airmius-feedback-enter-from,
.airmius-feedback-leave-to {
    opacity: 0;
    transform: translateY(12px);
}
</style>
