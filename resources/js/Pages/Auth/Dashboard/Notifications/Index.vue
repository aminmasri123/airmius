<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import { computed, inject } from 'vue'

defineOptions({ layout: AppLayout })

const props = defineProps({
    notifications: {
        type: Object,
        default: () => ({ data: [], links: [] }),
    },
})

const { t, locale } = useI18n()
const page = usePage()
const { notificationsAvailable, captureNotificationContext, markingAllNotificationsRead: markingAllRead } = inject('notificationView')
const ready = computed(() => notificationsAvailable.value && props.notifications.actor_id === page.props.auth?.user?.id)
const hasUnread = computed(() => ready.value && ((page.props.notificationCenter?.unread_count ?? 0) > 0
    || props.notifications.data.some(item => !item.read)))
const checking = computed(() => ({
    de: 'Benachrichtigungen werden bei bestehender Verbindung aktualisiert.',
    en: 'Notifications will refresh when connected.',
    fr: 'Les notifications seront mises à jour dès la reconnexion.',
    ar: 'سيتم تحديث الإشعارات عند توفر الاتصال.',
})[locale.value] || 'Notifications will refresh when connected.')
const unavailable = computed(() => ({
    de: 'Dieser Link ist nicht mehr verfügbar.',
    en: 'This link is no longer available.',
    fr: 'Ce lien n’est plus disponible.',
    ar: 'لم يعد هذا الرابط متاحًا.',
})[locale.value] || 'This link is no longer available.')
const tx = (value, params = {}) => t(value, params)
const paginationLabel = (label) => String(label || '')
    .replace(/<[^>]*>/g, '')
    .replace(/&laquo;/g, '«')
    .replace(/&raquo;/g, '»')
    .replace(/&amp;/g, '&')

const formatDate = (value) => new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar' : (locale.value === 'fr' ? 'fr-FR' : (locale.value === 'en' ? 'en-US' : 'de-DE')), {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
}).format(new Date(value))

const iconFor = (type) => ({
    'chat.message': 'las la-comment-dots',
    'post.comment': 'las la-comments',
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
    'training.log.saved': 'las la-running',
    'training.feedback': 'las la-clipboard-check',
    'training.plan.changed': 'las la-calendar-check',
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
}[type] || 'las la-bell')

const markAsRead = (notification) => {
    if (!ready.value || notification.read) return

    router.post(route('auth.notifications.read', notification.id), {}, {
        preserveScroll: true,
        preserveState: true,
        only: ['notifications', 'notificationCenter', 'auth'],
    })
}

const markAsUnread = (notification) => {
    if (!ready.value || !notification.read) return

    router.post(route('auth.notifications.unread', notification.id), {}, {
        preserveScroll: true,
        preserveState: true,
        only: ['notifications', 'notificationCenter', 'auth'],
    })
}

const markAllAsRead = () => {
    if (markingAllRead.value || !hasUnread.value) return

    markingAllRead.value = true
    const isCurrent = captureNotificationContext()
    router.post(route('auth.notifications.read-all'), { actor_id: page.props.auth.user.id }, {
        preserveScroll: true,
        preserveState: true,
        only: ['notifications', 'notificationCenter', 'auth'],
        onFinish: () => {
            if (isCurrent()) markingAllRead.value = false
        },
    })
}

const deleteNotification = (notification) => {
    if (!ready.value) return
    router.delete(route('auth.notifications.destroy', notification.id), {
        preserveScroll: true,
        only: ['notifications', 'notificationCenter', 'auth', 'flash'],
    })
}

const canObjectToRemoval = (notification) => (
    ['club.member_removed', 'team.member_removed'].includes(notification.type)
    && notification.data?.club_id
)

const objectToRemoval = (notification) => {
    if (!ready.value) return
    const isCurrent = captureNotificationContext()
    router.post(route('auth.club-memberships.removal-objection', notification.data.club_id), {
        message: tx('notifications.removal_objection_message'),
    }, {
        preserveScroll: true,
        only: ['notifications', 'notificationCenter', 'auth', 'flash'],
        onSuccess: () => { if (isCurrent()) markAsRead(notification) },
    })
}

const notificationTitle = (notification) => notification.title || notification.data?.title || tx('Neue Benachrichtigung')
const notificationBody = (notification) => notification.body || notification.data?.body || notification.data?.message || null
const notificationActionUrl = (notification) => {
    const membershipRequestTypes = ['club.membership_request_created', 'club.membership_request_withdrawn']
    const clubId = notification.data?.club_id

    if (membershipRequestTypes.includes(notification.type) && clubId) {
        return `/club-memberships?tab=requests&club_id=${encodeURIComponent(clubId)}`
    }

    if (notification.type === 'club.membership_invitation' && !notification.data?.action_unavailable) {
        const token = notification.data?.invitation_token
        if (token) {
            return `/club-member-invitations/token/${encodeURIComponent(token)}`
        }
    }

    return notification.action_url || notification.url || notification.data?.action_url || notification.data?.url || null
}

const openNotification = (notification) => {
    if (!ready.value) return
    const target = notificationActionUrl(notification)
    if (!target) return

    if (notification.read) {
        router.visit(target)
        return
    }

    const isCurrent = captureNotificationContext()
    router.post(route('auth.notifications.read', notification.id), {}, {
        preserveScroll: true,
        preserveState: true,
        only: ['notifications', 'notificationCenter', 'auth'],
        onSuccess: () => { if (isCurrent()) router.visit(target) },
    })
}

const visitPage = (url) => {
    if (!url || !ready.value) return

    router.visit(url, {
        preserveScroll: true,
        preserveState: true,
        only: ['notifications', 'notificationCenter', 'auth'],
    })
}

</script>

<template>
    <Head :title="tx('Benachrichtigungen')" />

    <div class="mx-auto max-w-4xl space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-primary">{{ tx('Benachrichtigungen') }}</h1>
                <p class="mt-1 text-sm text-secondary">{{ tx('Alles Wichtige aus Chat, Feed und Einladungen an einem Ort.') }}</p>
            </div>

            <button
                v-if="hasUnread"
                type="button"
                class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary transition hover:border-air-blue hover:text-readable-accent disabled:cursor-wait disabled:opacity-60"
                :disabled="markingAllRead"
                @click="markAllAsRead"
            >
                {{ tx('notifications.mark_all_read') }}
            </button>
        </div>

        <p v-if="!ready" class="surface-card p-5 text-secondary" role="status">{{ checking }}</p>
        <div v-else class="surface-card overflow-hidden">
            <div v-if="notifications.data.length" class="divide-y divide-border">
                <div
                    v-for="notification in notifications.data"
                    :key="notification.id"
                    :data-notification-id="notification.id"
                    class="flex gap-4 p-4 transition hover:bg-muted/60"
                    :class="notification.read ? 'opacity-75' : ''"
                >
                    <div
                        class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg"
                        :class="notification.read ? 'bg-inputBg text-secondary' : 'bg-buttonPrimary text-buttonTextPrimary'"
                    >
                        <i :class="[iconFor(notification.type), 'text-xl']"></i>
                    </div>

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0 [overflow-wrap:anywhere]">
                                <h2 class="text-sm font-semibold text-primary">
                                    {{ notificationTitle(notification) }}
                                </h2>
                                <p v-if="notificationBody(notification)" class="mt-1 whitespace-pre-line text-sm text-secondary">
                                    {{ notificationBody(notification) }}
                                </p>
                                <p class="mt-2 text-xs text-secondary">
                                    {{ formatDate(notification.created_at) }}
                                </p>
                                <p v-if="notification.data?.action_unavailable && !notificationActionUrl(notification)" class="mt-2 text-sm text-secondary">
                                    {{ unavailable }}
                                </p>
                            </div>

                            <div class="flex flex-wrap gap-2 sm:justify-end">
                                <a
                                    v-if="notificationActionUrl(notification)"
                                    :href="notificationActionUrl(notification)"
                                    class="rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-semibold text-buttonTextPrimary transition hover:bg-buttonPrimaryHover"
                                    @click.prevent="openNotification(notification)"
                                >
                                    {{ tx('Öffnen') }}
                                </a>

                                <button
                                    v-if="canObjectToRemoval(notification)"
                                    type="button"
                                    class="rounded-lg border border-warning/40 px-3 py-2 text-xs font-semibold text-readable-amber transition hover:bg-warning/10"
                                    @click="objectToRemoval(notification)"
                                >
                                    {{ tx('Widersprechen') }}
                                </button>

                                <button
                                    type="button"
                                    class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary transition hover:border-borderHover"
                                    @click="notification.read ? markAsUnread(notification) : markAsRead(notification)"
                                >
                                    {{ notification.read ? tx('notifications.unread') : tx('notifications.read') }}
                                </button>

                                <button
                                    type="button"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-border text-secondary transition hover:border-error/40 hover:bg-error/10 hover:text-readable-red"
                                    :aria-label="`${tx('notifications.label')} ${notificationTitle(notification)} ${tx('löschen')}`"
                                    :title="tx('Benachrichtigung löschen')"
                                    @click="deleteNotification(notification)"
                                >
                                    <i class="las la-times text-lg"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div v-else class="p-10 text-center">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-xl bg-muted text-secondary">
                    <i class="las la-bell-slash text-2xl"></i>
                </div>
                <h2 class="mt-4 text-lg font-semibold text-primary">{{ tx('Noch keine Benachrichtigungen') }}</h2>
                <p class="mt-1 text-sm text-secondary">{{ tx('Sobald etwas passiert, landet es hier.') }}</p>
            </div>
        </div>

        <div v-if="ready && notifications.links?.length > 3" class="flex flex-wrap justify-center gap-1">
            <button
                v-for="link in notifications.links"
                :key="link.label"
                type="button"
                :disabled="!link.url"
                class="min-w-10 rounded border border-border px-3 py-2 text-sm transition disabled:cursor-not-allowed disabled:opacity-50"
                :class="link.active ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-card text-primary hover:bg-muted'"
                @click="visitPage(link.url)"
            >
                {{ paginationLabel(link.label) }}
            </button>
        </div>
    </div>
</template>
