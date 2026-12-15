<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import Nav from '@/Components/Guest/Nav.vue'
import Subnav from '@/Components/Guest/Subnav.vue'
import Footer from '@/Components/Guest/Footer.vue'
import SearchableSelect from '@/Components/SearchableSelect.vue'
import { useI18n } from 'vue-i18n'
import SeoHead from '@/Components/Guest/SeoHead.vue'

const props = defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
    clubs: { type: Array, default: () => [] },
    sports: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
})

const form = ref({
    search: props.filters.search || '',
    sport_type: props.filters.sport_type || '',
    location: props.filters.location || '',
})

const { t, te, locale } = useI18n()
const initials = (name) => (name || '?').split(' ').map((part) => part[0]).join('').slice(0, 2).toUpperCase()
const page = usePage()
const selectedClub = ref(null)
const requestForm = useForm({
    club_membership_type_id: '',
    message: '',
})
const storageUrl = (path) => path?.startsWith('http') ? path : `${page.props.uploads?.url || '/storage'}/${path}`
const sportLabel = (value) => {
    if (!value) return t('Sportart offen')

    const sport = props.sports.find((sport) => sport.slug === value || sport.name === value)
    const slug = sport?.slug || value
    const key = `sports.${slug}`

    return te(key) ? t(key) : (sport?.name || value)
}

const search = () => {
    router.get(route('guest.vereine'), {
        search: form.value.search || undefined,
        sport_type: form.value.sport_type || undefined,
        location: form.value.location || undefined,
    }, {
        preserveState: true,
        replace: true,
        only: ['clubs', 'filters'],
    })
}

const intervalLabel = (interval) => ({
    monthly: t('Monat'),
    quarterly: t('Quartal'),
    yearly: t('Jahr'),
    once: t('einmalig'),
    none: t('kein Beitrag'),
}[interval] || interval)

const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatMoney = (value) => new Intl.NumberFormat(localeCode.value, {
    style: 'currency',
    currency: 'EUR',
}).format(Number(value || 0))

const openMembershipRequest = (club) => {
    if (!page.props.auth?.user) {
        router.visit(route('login'))
        return
    }

    selectedClub.value = club
    requestForm.club_membership_type_id = club.membership_types?.[0]?.id || ''
    requestForm.message = ''
}

const submitMembershipRequest = () => {
    requestForm.post(route('auth.club-membership-requests.store', selectedClub.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            selectedClub.value = null
            requestForm.reset()
        },
    })
}
</script>

<template>
    <SeoHead
        :title="$t('Vereine finden')"
        :description="$t('Finde Sportvereine nach Sportart, Standort und Teamangeboten. Entdecke Vereine auf Airmius und vernetze dich digital.')"
    />

    <div class="min-h-screen bg-bg text-primary">
        <Nav :canLogin="canLogin" :canRegister="canRegister" />
        <Subnav />

        <main id="main-content" class="px-4 pb-16 pt-36 md:pb-24 md:pt-44" tabindex="-1">
            <section class="mx-auto max-w-6xl">
                <p class="text-sm font-semibold uppercase tracking-wider text-readable-accent">{{ $t('Vereine') }}</p>
                <div class="mt-3 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <h1 class="max-w-3xl font-heading text-4xl font-900 leading-tight sm:text-5xl">
                        {{ $t('Finde Vereine nach Sportart und Standort.') }}
                    </h1>
                    <Link
                        :href="page.props.auth?.user ? route('auth.teams.index') : (canRegister ? route('register') : route('login'))"
                        class="inline-flex w-fit items-center justify-center rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover"
                    >
                        {{ $t('Verein registrieren') }}
                    </Link>
                </div>

                <form class="mt-8 grid gap-3 rounded-xl border border-border bg-card p-4 md:grid-cols-4" @submit.prevent="search">
                    <input v-model="form.search" class="rounded-lg border-border bg-inputBg text-primary" :aria-label="$t('Verein')" :placeholder="$t('Verein')" />
                    <SearchableSelect v-model="form.sport_type" :options="sports" value-key="slug" translation-prefix="sports" category-translation-prefix="sport_categories" :aria-label="$t('Sportart suchen')" :placeholder="$t('Sportart suchen')" />
                    <input v-model="form.location" class="rounded-lg border-border bg-inputBg text-primary" :aria-label="$t('Stadt, PLZ oder Land')" :placeholder="$t('Stadt, PLZ oder Land')" />
                    <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary">{{ $t('Suchen') }}</button>
                </form>
            </section>

            <section class="mx-auto mt-10 grid max-w-6xl gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article v-for="club in clubs" :key="club.id" class="surface-card p-5">
                    <div class="flex items-start gap-3">
                        <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-inputBg font-bold">
                            <img v-if="club.logo" :src="storageUrl(club.logo)" :alt="club.name" loading="lazy" decoding="async" class="h-full w-full object-cover">
                            <span v-else>{{ initials(club.name) }}</span>
                        </div>
                        <div class="min-w-0">
                            <div class="flex min-w-0 items-center gap-2">
                                <Link :href="club.detail_url" class="min-w-0 break-words text-lg font-bold text-primary hover:text-readable-accent hover:underline">{{ club.name }}</Link>
                                <span v-if="club.is_official" class="shrink-0 rounded-full bg-success/10 px-2 py-0.5 text-xs font-semibold text-readable-emerald">{{ $t('Offiziell') }}</span>
                            </div>
                            <p class="text-sm text-secondary">{{ sportLabel(club.sport_type) }}</p>
                            <p class="mt-1 text-xs text-secondary">
                                <Link v-if="club.city_url" :href="club.city_url" class="hover:text-readable-accent hover:underline">{{ club.postal_code }} {{ club.city }}</Link>
                                <span v-else>{{ club.postal_code }} {{ club.city }}</span>
                                · {{ club.country || $t('Land offen') }}
                            </p>
                        </div>
                    </div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                        <span class="text-sm text-secondary">{{ club.teams_count }} {{ $t('Teams') }}</span>
                        <div class="flex flex-wrap gap-2">
                            <Link v-if="page.props.auth?.user && club.open_profile" :href="route('auth.clubs.show', club.id)" class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover">
                                {{ $t('Profil') }}
                            </Link>
                            <button
                                v-else-if="club.membership_requests_enabled"
                                type="button"
                                class="rounded-lg bg-buttonPrimary px-3 py-2 text-sm font-semibold text-buttonTextPrimary"
                                @click="openMembershipRequest(club)"
                            >
                                {{ $t('Mitgliedschaft anfragen') }}
                            </button>
                            <Link :href="club.detail_url" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-muted">
                                {{ $t('Ansehen') }}
                            </Link>
                        </div>
                    </div>
                </article>

                <div v-if="!clubs.length" class="surface-card p-8 text-center text-sm text-secondary md:col-span-2 xl:col-span-3">
                    {{ $t('Keine Vereine zu diesen Suchkriterien gefunden') }}
                </div>
            </section>
        </main>

        <div v-if="selectedClub" class="fixed inset-0 z-[80] flex items-center justify-center bg-black/60 px-4">
            <form class="w-full max-w-lg rounded-lg border border-border bg-card p-5 shadow-2xl" @submit.prevent="submitMembershipRequest">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ $t('Mitgliedsantrag') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ selectedClub.name }}</h2>
                    </div>
                    <button type="button" class="rounded-lg p-2 text-secondary hover:bg-muted" :aria-label="$t('Schließen')" :title="$t('Schließen')" @click="selectedClub = null">
                        <i class="las la-times text-xl"></i>
                    </button>
                </div>

                <div class="mt-4 space-y-3">
                    <label class="block">
                        <span class="text-sm font-semibold text-primary">{{ $t('Mitgliedschaftstyp') }}</span>
                                    <select v-model="requestForm.club_membership_type_id" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :aria-label="$t('Mitgliedschaft')">
                            <option value="">{{ $t('Allgemeine Anfrage') }}</option>
                            <option v-for="type in selectedClub.membership_types" :key="type.id" :value="type.id">
                                {{ type.name }}
                                <template v-if="type.amount !== null && type.amount !== undefined">
                                    - {{ formatMoney(type.amount) }} / {{ intervalLabel(type.billing_interval) }}
                                </template>
                            </option>
                        </select>
                    </label>

                    <div v-if="selectedClub.membership_types?.length" class="rounded-lg border border-border bg-bg p-3 text-sm text-secondary">
                        <p v-for="type in selectedClub.membership_types" :key="type.id" class="py-1">
                            <span class="font-semibold text-primary">{{ type.name }}:</span>
                            <span v-if="type.amount !== null && type.amount !== undefined">{{ formatMoney(type.amount) }} / {{ intervalLabel(type.billing_interval) }}</span>
                            <span v-else>{{ $t('Beitrag nach Rücksprache') }}</span>
                        </p>
                    </div>

                    <label class="block">
                        <span class="text-sm font-semibold text-primary">{{ $t('Nachricht') }}</span>
                        <textarea v-model="requestForm.message" rows="4" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :aria-label="$t('Nachricht')" :placeholder="$t('Warum möchtest du Mitglied werden?')"></textarea>
                    </label>
                </div>

                <button type="submit" class="mt-5 w-full rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-semibold text-buttonTextPrimary" :disabled="requestForm.processing">
                    {{ $t('Anfrage senden') }}
                </button>
            </form>
        </div>

        <Footer />
    </div>
</template>
