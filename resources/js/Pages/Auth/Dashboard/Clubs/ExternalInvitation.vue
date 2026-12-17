<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const props = defineProps({
    token: { type: String, required: true },
    state: { type: String, required: true },
    invitation: { type: Object, default: null },
})

const { locale, messages, t, te } = useI18n({ useScope: 'global' })
const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const tAuto = (value, params = {}) => {
    const source = String(value ?? '').trim()
    if (!source || locale.value === 'de') return source
    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]
    return te(source) ? t(source, params) : source
}

const processing = ref(null)

const roleLabel = computed(() => ({
    owner: tAuto('Owner'),
    admin: tAuto('Verein-Admin'),
    manager: tAuto('Manager'),
    academy_manager: tAuto('Akademie-Manager'),
    financial_controller: tAuto('Kassierer'),
    trainer: tAuto('Trainer'),
    member: tAuto('Mitglied'),
}[props.invitation?.role] || props.invitation?.role || tAuto('Mitglied')))

const expiresLabel = computed(() => {
    if (!props.invitation?.expires_at) return null
    return new Intl.DateTimeFormat(localeCode.value, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(props.invitation.expires_at))
})

const clubLocation = computed(() => [
    props.invitation?.club_sport_type,
    [props.invitation?.club_city, props.invitation?.club_country].filter(Boolean).join(', '),
].filter(Boolean).join(' · '))

const statusNotice = computed(() => ({
    unavailable: {
        title: tAuto('Einladung nicht mehr verfügbar'),
        body: tAuto('Diese Einladung wurde bereits angenommen, abgelehnt oder vom Verein zurückgezogen.'),
        tone: 'border-border bg-inputBg text-primary',
    },
    wrong_account: {
        title: tAuto('Anderes Konto erforderlich'),
        body: tAuto('Diese Einladung wurde für eine andere E-Mail-Adresse ausgestellt. Bitte melde dich mit dem eingeladenen Konto an.'),
        tone: 'border-warning/40 bg-warning/10 text-readable-amber',
    },
    declined: {
        title: tAuto('Einladung abgelehnt'),
        body: tAuto('Du hast diese Vereinseinladung bereits abgelehnt.'),
        tone: 'border-border bg-inputBg text-primary',
    },
    expired: {
        title: tAuto('Einladung abgelaufen'),
        body: tAuto('Die Gültigkeit dieser Einladung ist abgelaufen. Bitte wende dich an den Verein für eine neue Einladung.'),
        tone: 'border-warning/40 bg-warning/10 text-readable-amber',
    },
    already_member: {
        title: tAuto('Du bist bereits Mitglied'),
        body: tAuto('Dein Konto ist bereits mit diesem Verein verknüpft. Eine erneute Annahme ist nicht erforderlich.'),
        tone: 'border-success/40 bg-success/10 text-readable-emerald',
    },
}[props.state] || null))

const acceptInvitation = () => {
    if (processing.value) return
    processing.value = 'accept'
    router.post(route('auth.club-member-invitations.accept.store', props.token), {}, {
        onFinish: () => { processing.value = null },
    })
}

const declineInvitation = () => {
    if (processing.value) return
    processing.value = 'decline'
    router.post(route('auth.club-member-invitations.decline', props.token), {}, {
        onFinish: () => { processing.value = null },
    })
}
</script>

<template>
    <Head :title="tAuto('Vereinseinladung')" />

    <div class="mx-auto max-w-2xl space-y-6">
        <div class="flex items-center justify-between gap-3">
            <Link
                :href="route('auth.notifications.index')"
                class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
            >
                <i class="las la-arrow-left rtl:rotate-180" aria-hidden="true"></i>
                <span>{{ tAuto('Zurück zu Benachrichtigungen') }}</span>
            </Link>
        </div>

        <section v-if="state === 'pending' && invitation" class="surface-card space-y-5 p-6">
            <div class="flex items-start gap-4">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-buttonPrimary text-buttonTextPrimary">
                    <i class="las la-building text-2xl" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">
                        {{ tAuto('Vereinseinladung') }}
                    </p>
                    <h1 class="mt-1 text-xl font-bold text-primary [overflow-wrap:anywhere]">
                        {{ invitation.club_name }}
                    </h1>
                    <p v-if="clubLocation" class="mt-0.5 text-sm text-secondary">
                        {{ clubLocation }}
                    </p>
                </div>
            </div>

            <p class="text-sm leading-6 text-secondary">
                {{ tAuto('Dieser Verein möchte deinen externen Mitgliedsdatensatz mit deinem Airmius-Konto verknüpfen. Prüfe die Angaben und entscheide, ob du die Einladung annehmen oder ablehnen möchtest.') }}
            </p>

            <dl class="grid gap-3 rounded-xl border border-border bg-bg p-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Verein') }}</dt>
                    <dd class="mt-0.5 font-semibold text-primary">{{ invitation.club_name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Zugewiesene Rolle') }}</dt>
                    <dd class="mt-0.5 font-semibold text-primary">{{ roleLabel }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Eingeladene E-Mail') }}</dt>
                    <dd class="mt-0.5 break-all text-primary">{{ invitation.email }}</dd>
                </div>
                <div v-if="expiresLabel">
                    <dt class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tAuto('Gültig bis') }}</dt>
                    <dd class="mt-0.5 text-primary">{{ expiresLabel }}</dd>
                </div>
            </dl>

            <div class="flex flex-col-reverse gap-3 border-t border-border pt-4 sm:flex-row sm:justify-end">
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-error/40 px-4 py-2.5 text-sm font-semibold text-readable-red transition hover:bg-error/10 disabled:opacity-50"
                    :disabled="Boolean(processing)"
                    @click="declineInvitation"
                >
                    <i class="las la-times" aria-hidden="true"></i>
                    <span>{{ processing === 'decline' ? tAuto('Wird abgelehnt …') : tAuto('Einladung ablehnen') }}</span>
                </button>

                <button
                    type="button"
                    class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-5 py-2.5 text-sm font-semibold text-buttonTextPrimary transition hover:bg-buttonPrimaryHover disabled:opacity-50"
                    :disabled="Boolean(processing)"
                    @click="acceptInvitation"
                >
                    <i class="las la-check" aria-hidden="true"></i>
                    <span>{{ processing === 'accept' ? tAuto('Wird verknüpft …') : tAuto('Einladung annehmen') }}</span>
                </button>
            </div>
        </section>

        <section v-else class="surface-card space-y-4 p-6">
            <div v-if="statusNotice" class="rounded-xl border p-4" :class="statusNotice.tone">
                <h1 class="text-lg font-bold">{{ statusNotice.title }}</h1>
                <p class="mt-1 text-sm leading-6 opacity-90">{{ statusNotice.body }}</p>
            </div>

            <div class="flex flex-wrap gap-3">
                <Link
                    v-if="invitation?.club_url && state === 'already_member'"
                    :href="invitation.club_url"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                >
                    <i class="las la-building" aria-hidden="true"></i>
                    <span>{{ tAuto('Zum Verein') }}</span>
                </Link>
                <Link
                    :href="route('auth.notifications.index')"
                    class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-inputBg"
                >
                    <span>{{ tAuto('Zu den Benachrichtigungen') }}</span>
                </Link>
            </div>
        </section>
    </div>
</template>
