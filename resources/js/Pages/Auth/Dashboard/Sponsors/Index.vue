<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import SponsorListPager from './SponsorListPager.vue'
import { Head, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useTheme } from '@/services/useTheme'
import { useI18n } from 'vue-i18n'
import sponsorsAdminLocalization from '@/i18n/sponsorsAdminLocalization.json'

defineOptions({ layout: AppLayout })

const props = defineProps({
    sponsors: Object,
    canReview: { type: Boolean, default: false },
    partnershipRequests: { type: Array, default: () => [] },
    partnershipPagination: Object,
    stats: {
        type: Object,
        default: () => ({
            total: 0,
            platform: 0,
            outfit_subscription: 0,
            club: 0,
        }),
    },
    filters: {
        type: Object,
        default: () => ({
            scope: 'all',
        }),
    },
})

const { t, locale, mergeLocaleMessage } = useI18n({ useScope: 'global' })
Object.entries(sponsorsAdminLocalization).forEach(([language, messages]) => {
    mergeLocaleMessage(language, { sponsors_admin: messages })
})
const localeCode = computed(() => String(locale.value || 'de').replace('_', '-'))
const scopes = computed(() => [
    { key: 'all', label: t('sponsors_admin.scope_all'), hint: t('sponsors_admin.scope_all_hint') },
    { key: 'platform', label: t('sponsors_admin.scope_platform'), hint: t('sponsors_admin.scope_platform_hint') },
    { key: 'outfit_subscription', label: t('sponsors_admin.scope_outfit'), hint: t('sponsors_admin.scope_outfit_hint') },
    { key: 'club', label: t('sponsors_admin.scope_club'), hint: t('sponsors_admin.scope_club_hint') },
])

const activeScope = ref(props.filters.scope || 'all')
const search = ref(props.filters.q || '')
const partnershipSearch = ref(props.filters.partnership_query || '')
const searching = ref(false)
const reviewTarget = ref(null)
const reviewNote = ref('')
const reviewBusy = ref(false)
const reviewError = ref('')
const reviewLabels = {
    name: 'Markenname', legal_name: 'Rechtlicher Unternehmensname', country_code: 'Land',
    registration_number: 'Registernummer', vat_id: 'USt-IdNr.', contact_name: 'Ansprechperson',
    email: 'E-Mail', website: 'Website', logo: 'Logo', logo_light: 'Logo für helles Design',
    logo_dark: 'Logo für dunkles Design',
}
const reviewValue = value => String(value ?? '').trim() || '–'
const isReviewLogo = field => ['logo', 'logo_light', 'logo_dark'].includes(field)
const reviewImageUrl = value => {
    const source = String(value ?? '').trim()
    if (!source || source.includes('..') || source.includes('?') || source.includes('#')) return ''
    if (/^https?:\/\//i.test(source)) return source
    if (source.startsWith('/')) return source
    return `/storage/${source.startsWith('storage/') ? source.slice(8) : source}`
}
const openReview = sponsor => { reviewTarget.value = sponsor; reviewNote.value = ''; reviewError.value = '' }
const submitReview = decision => {
    if (!reviewTarget.value || reviewBusy.value) return
    if (decision === 'rejected' && !reviewNote.value.trim()) {
        reviewError.value = 'Bitte begründe die Ablehnung.'
        return
    }
    reviewBusy.value = true
    reviewError.value = ''
    router.post(route('sponsors.review', reviewTarget.value.id), { decision, note: reviewNote.value.trim() }, {
        preserveScroll: true,
        onSuccess: () => { reviewTarget.value = null },
        onError: errors => { reviewError.value = Object.values(errors)[0] || 'Prüfung fehlgeschlagen.' },
        onFinish: () => { reviewBusy.value = false },
    })
}
onMounted(() => {
    if (props.filters.sponsor_id) {
        const sponsor = props.sponsors?.data?.find(row => Number(row.id) === Number(props.filters.sponsor_id))
        if (sponsor) openReview(sponsor)
    }
})
const partnershipDecisionTarget = ref(null)
const partnershipDecisionApprove = ref(true)
const partnershipDecisionNote = ref('')
const decisionBusy = ref(false)
const decisionError = ref('')
const partnershipHelpOpen = ref(false)
const deleteTarget = ref(null)
const deleteConfirmation = ref('')
const { isDark } = useTheme()
let searchTimer = null


const filteredSponsors = computed(() => props.sponsors?.data || [])

const sponsorStats = computed(() => ({
    total: props.stats.total || 0,
    platform: props.stats.platform || 0,
    outfit_subscription: props.stats.outfit_subscription || 0,
    club: props.stats.club || 0,
}))

function sponsorScope(sponsor) {
    return sponsor.scope || (sponsor.club_id ? 'club' : 'platform')
}

const scopeLabel = (sponsor) => ({
    platform: t('sponsors_admin.scope_platform'),
    outfit_subscription: t('sponsors_admin.scope_outfit'),
    club: sponsor.club ? `${sponsor.club.name} · #${sponsor.club.id}` : t('sponsors_admin.scope_club'),
}[sponsorScope(sponsor)] || t('sponsors_admin.scope_platform'))

const scopeBadgeClass = (sponsor) => ({
    platform: 'bg-air-blue/10 text-readable-accent',
    outfit_subscription: 'bg-accent/10 text-accent',
    club: 'bg-success/10 text-readable-emerald',
}[sponsorScope(sponsor)] || 'bg-air-blue/10 text-readable-accent')

const listQuery = () => ({
    scope: props.filters.scope !== 'all' ? props.filters.scope : undefined,
    q: props.filters.q || undefined,
    page: props.sponsors.current_page > 1 ? props.sponsors.current_page : undefined,
    partnerships_page: props.partnershipPagination?.current_page > 1 ? props.partnershipPagination.current_page : undefined,
    partnership_query: props.filters.partnership_query || undefined,
    partnership_id: props.filters.partnership_id || undefined,
    sponsor_id: props.filters.sponsor_id || undefined,
})

const openCreate = () => router.get(route('sponsors.create'), listQuery())

const visitLists = (partnershipPage, sponsorPage) => {
    clearTimeout(searchTimer)
    searching.value = true
    router.get(route('sponsors.index'), {
        scope: activeScope.value === 'all' ? undefined : activeScope.value,
        q: search.value.trim() || undefined,
        page: sponsorPage > 1 ? sponsorPage : undefined,
        partnerships_page: partnershipPage > 1 ? partnershipPage : undefined,
        partnership_query: partnershipSearch.value.trim() || undefined,
        partnership_id: props.filters.partnership_id || undefined,
    }, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
        only: ['sponsors', 'filters', 'partnershipPagination', 'partnershipRequests', 'canReview'],
        onFinish: () => { searching.value = false },
    })
}

const changeScope = scope => {
    activeScope.value = scope
    visitLists(props.partnershipPagination?.current_page, 1)
}

watch([search, partnershipSearch], () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => visitLists(
        partnershipSearch.value.trim() === props.filters.partnership_query ? props.partnershipPagination?.current_page : 1,
        search.value.trim() === props.filters.q ? props.sponsors.current_page : 1,
    ), 350)
})


onBeforeUnmount(() => {
    clearTimeout(searchTimer)
})

const visitPage = (url) => {
    if (!url) return

    router.visit(url, {
        preserveScroll: true,
        preserveState: true,
        only: ['sponsors', 'filters', 'partnershipPagination', 'partnershipRequests', 'canReview'],
    })
}

const edit = sponsor => router.get(route('sponsors.edit', sponsor.id), listQuery())

const openDeleteModal = (sponsor) => {
    deleteTarget.value = sponsor
    deleteConfirmation.value = ''
}

const closeDeleteModal = () => {
    deleteTarget.value = null
    deleteConfirmation.value = ''
}

const confirmDelete = () => {
    if (!deleteTarget.value || deleteConfirmation.value !== 'delete') return

    router.delete(route('sponsors.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: closeDeleteModal,
    })
}

const sponsorLogoUrl = (sponsor) => isDark.value
    ? (sponsor.logo_dark_url || sponsor.logo_light_url || sponsor.logo_url || sponsor.logo)
    : (sponsor.logo_light_url || sponsor.logo_dark_url || sponsor.logo_url || sponsor.logo)

const formatAmount = (amount) => {
    if (amount === null || amount === undefined || amount === '') return '-'

    return new Intl.NumberFormat(localeCode.value, {
        style: 'currency',
        currency: 'EUR',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(Number(amount))
}

const formatDate = (value) => {
    if (!value) return '-'

    return new Intl.DateTimeFormat(localeCode.value, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    }).format(new Date(value))
}

const formatNumber = (value) => new Intl.NumberFormat(localeCode.value).format(Number(value || 0))

const verificationLabel = (status) => t(`sponsors_admin.verification_${status || 'pending_review'}`)

const verificationTone = (status) => ({
    verified: 'bg-success/10 text-readable-emerald',
    rejected: 'bg-error/10 text-readable-red',
    pending_review: 'bg-warning/10 text-readable-amber',
}[status] || 'bg-warning/10 text-readable-amber')

const openPartnershipDecision = (request, approve) => {
    partnershipDecisionTarget.value = request
    partnershipDecisionApprove.value = approve
    partnershipDecisionNote.value = ''
    decisionError.value = ''
}

const decidePartnership = () => {
    if (!partnershipDecisionTarget.value || decisionBusy.value) return
    decisionBusy.value = true
    decisionError.value = ''
    router.post(route('sponsors.partnerships.decision', partnershipDecisionTarget.value.id), {
        decision: partnershipDecisionApprove.value ? 'approve' : 'reject',
        note: partnershipDecisionNote.value,
    }, {
        preserveScroll: true,
        onSuccess: () => { partnershipDecisionTarget.value = null },
        onError: errors => { decisionError.value = Object.values(errors)[0] || t('sponsors_admin.save_failed') },
        onFinish: () => { decisionBusy.value = false },
    })
}

const paginationLabel = (label) => String(label || '')
    .replace(/<[^>]*>/g, '')
    .replace(/&laquo;/g, '«')
    .replace(/&raquo;/g, '»')
    .replace(/&amp;/g, '&')
</script>

<template>
    <Head :title="t('sponsors_admin.page_title')" />

    <div class="space-y-5">
        <section class="rounded-lg border border-border bg-card p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <p class="text-sm font-semibold uppercase tracking-wider text-readable-accent">{{ t('sponsors_admin.eyebrow') }}</p>
                    <h1 class="mt-1 text-2xl font-bold text-primary">{{ t('sponsors_admin.title') }}</h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-secondary">
                        {{ t('sponsors_admin.intro') }}
                    </p>
                </div>

                <button
                    type="button"
                    class="inline-flex items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary transition hover:bg-primary/90"
                    @click="openCreate()"
                >
                    <i class="las la-plus text-lg"></i>
                    {{ t('sponsors_admin.create') }}
                </button>
            </div>

            <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-lg border border-border bg-inputBg p-4">
                    <p class="text-xs font-semibold uppercase text-secondary">{{ t('sponsors_admin.stats_total') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(sponsorStats.total) }}</p>
                </div>
                <div class="rounded-lg border border-border bg-inputBg p-4">
                    <p class="text-xs font-semibold uppercase text-secondary">{{ t('sponsors_admin.stats_platform') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(sponsorStats.platform) }}</p>
                </div>
                <div class="rounded-lg border border-border bg-inputBg p-4">
                    <p class="text-xs font-semibold uppercase text-secondary">{{ t('sponsors_admin.stats_outfit') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(sponsorStats.outfit_subscription) }}</p>
                </div>
                <div class="rounded-lg border border-border bg-inputBg p-4">
                    <p class="text-xs font-semibold uppercase text-secondary">{{ t('sponsors_admin.stats_clubs') }}</p>
                    <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(sponsorStats.club) }}</p>
                </div>
            </div>
        </section>

        <section v-if="partnershipRequests.length || partnershipSearch || filters.partnership_query" class="rounded-lg border border-warning/40 bg-card p-5">
            <p class="text-xs font-bold uppercase tracking-wide text-readable-amber">{{ t('sponsors_admin.partnerships') }}</p>
            <div class="mt-1 flex items-center gap-2">
                <h2 class="text-xl font-bold text-primary">{{ t('sponsors_admin.requests') }}</h2>
                <button
                    type="button"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-border text-readable-accent hover:bg-inputBg"
                    :aria-label="t('sponsors_admin.request_help')"
                    :aria-expanded="partnershipHelpOpen"
                    aria-controls="club-partnership-help"
                    @click="partnershipHelpOpen = !partnershipHelpOpen"
                ><i class="las la-question-circle text-lg"></i></button>
            </div>
            <div v-if="partnershipHelpOpen" id="club-partnership-help" class="mt-3 rounded-lg border border-warning/35 bg-warning/10 p-4 text-sm leading-6 text-secondary">
                <p class="font-bold text-primary">{{ t('sponsors_admin.request_help') }}</p>
                <p class="mt-1">{{ t('sponsors_admin.request_info') }}</p>
            </div>
            <input v-model="partnershipSearch" type="search" maxlength="120" class="mt-3 w-full rounded-lg border-border bg-inputBg text-primary lg:max-w-md"
                :placeholder="t('sponsors_admin.partnership_search')" :aria-label="t('sponsors_admin.partnership_search')">
            <SponsorListPager :page="partnershipPagination" :busy="searching" :label="t('sponsors_admin.requests')"
                @change="visitLists($event, sponsors.current_page)" />
            <div class="mt-4 grid gap-3 lg:grid-cols-2">
                <article v-for="request in partnershipRequests" :key="request.id" class="min-w-0 rounded-lg border border-border bg-inputBg p-4 [overflow-wrap:anywhere]">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-bold text-primary">{{ request.sponsor?.name }} → {{ request.club?.name }} · #{{ request.club?.id }}</p>
                            <p class="mt-1 text-xs text-secondary">{{ formatDate(request.starts_at) }} – {{ formatDate(request.ends_at) }} · {{ request.package_code || t('sponsors_admin.individual') }}</p>
                        </div>
                        <span class="rounded-full bg-warning/10 px-2 py-1 text-xs font-bold text-readable-amber">{{ t('sponsors_admin.pending') }}</span>
                    </div>
                    <div v-if="request.rights_package?.length" class="mt-3 flex flex-wrap gap-1.5"><span v-for="right in request.rights_package" :key="right" class="rounded-full border border-border bg-card px-2 py-1 text-xs text-secondary">{{ right }}</span></div>
                    <p v-if="request.individual_offer_terms" class="mt-3 text-sm leading-6 text-secondary">{{ request.individual_offer_terms }}</p>
                    <dl class="mt-2 text-sm text-secondary">
                        <div v-if="request.contract_version"><dt class="font-semibold">{{ t('sponsors_admin.contract_version') }}</dt><dd>{{ request.contract_version }}</dd></div>
                        <div v-if="request.budget_cents != null"><dt class="font-semibold">{{ t('sponsors_admin.budget') }}</dt><dd>{{ formatAmount(request.budget_cents / 100) }}</dd></div>
                        <div v-if="request.renewal_deadline"><dt class="font-semibold">{{ t('sponsors_admin.renewal_deadline') }}</dt><dd>{{ formatDate(request.renewal_deadline) }}</dd></div>
                        <div v-if="request.renewal_notice_days != null"><dt class="font-semibold">{{ t('sponsors_admin.notice_days') }}</dt><dd>{{ request.renewal_notice_days }}</dd></div>
                    </dl>
                    <div v-if="request.can_respond !== false" class="mt-4 flex flex-wrap gap-2">
                        <button type="button" class="min-h-10 flex-1 rounded-lg border border-error/40 px-3 text-sm font-bold text-readable-red" @click="openPartnershipDecision(request, false)">{{ t('sponsors_admin.decline') }}</button>
                        <button type="button" class="min-h-10 flex-1 rounded-lg bg-buttonPrimary px-3 text-sm font-bold text-buttonTextPrimary" @click="openPartnershipDecision(request, true)">{{ t('sponsors_admin.accept') }}</button>
                    </div>
                </article>
            </div>
        </section>

        <section class="rounded-lg border border-border bg-card p-3">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex flex-wrap gap-2">
                <button
                    v-for="scope in scopes"
                    :key="scope.key"
                    type="button"
                    class="rounded-md px-4 py-2 text-left text-sm font-semibold transition"
                    :class="activeScope === scope.key ? 'bg-buttonPrimary text-buttonTextPrimary' : 'text-secondary hover:bg-secondary/10 hover:text-primary'"
                    @click="changeScope(scope.key)"
                >
                    {{ scope.label }}
                    <span class="ml-2 rounded-full bg-secondary/20 px-2 py-0.5 text-xs">
                        {{ formatNumber(scope.key === 'all' ? sponsorStats.total : sponsorStats[scope.key]) }}
                    </span>
                </button>
                </div>
                <input
                    v-model="search"
                    type="search"
                    maxlength="120"
                    class="w-full rounded-lg border-border bg-inputBg text-primary lg:max-w-xs"
                    :placeholder="t('sponsors_admin.search_placeholder')"
                    :aria-label="t('sponsors_admin.search_placeholder')"
                >
            </div>
        </section>

        <section class="grid gap-4 xl:grid-cols-3">
            <article
                v-for="sponsor in filteredSponsors"
                :key="sponsor.id"
                class="flex min-h-56 min-w-0 flex-col justify-between rounded-lg border border-border bg-card p-4 [overflow-wrap:anywhere]"
            >
                <div class="flex flex-col items-start justify-between gap-3 sm:flex-row">
                    <div class="flex min-w-0 max-w-full items-center gap-3">
                        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg border border-border bg-inputBg p-2">
                            <img
                                v-if="sponsorLogoUrl(sponsor)"
                                :src="sponsorLogoUrl(sponsor)"
                                :alt="sponsor.name"
                                class="max-h-full max-w-full object-contain"
                            >
                            <span v-else class="text-sm font-bold text-primary">{{ sponsor.name?.slice(0, 2)?.toUpperCase() }}</span>
                        </div>
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-semibold text-primary">{{ sponsor.name }}</h2>
                            <p class="truncate text-sm text-secondary">{{ sponsor.contact_name || sponsor.email || t('sponsors_admin.contact_fallback') }}</p>
                        </div>
                    </div>

                    <div class="flex max-w-full flex-col items-start gap-1 sm:max-w-[50%] sm:items-end">
                        <span :class="['rounded-full px-2 py-1 text-xs font-semibold', scopeBadgeClass(sponsor)]">{{ scopeLabel(sponsor) }}</span>
                        <span :class="['rounded-full px-2 py-1 text-xs font-semibold', verificationTone(sponsor.verification_status)]">{{ verificationLabel(sponsor.verification_status) }}</span>
                    </div>
                </div>

                <div class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-lg bg-inputBg p-3">
                        <p class="text-xs uppercase text-secondary">{{ t('sponsors_admin.budget') }}</p>
                        <p class="mt-1 font-semibold text-primary">{{ formatAmount(sponsor.amount) }}</p>
                    </div>
                    <div class="rounded-lg bg-inputBg p-3">
                        <p class="text-xs uppercase text-secondary">{{ t('sponsors_admin.duration') }}</p>
                        <p class="mt-1 font-semibold text-primary">{{ formatDate(sponsor.starts_at) }} – {{ formatDate(sponsor.ends_at) }}</p>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap gap-2">
                    <button v-if="sponsor.verification_status === 'pending_review'" type="button" class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-secondary/10" @click="openReview(sponsor)">Änderungen prüfen</button>
                    <a
                        v-if="sponsor.website"
                        :href="sponsor.website"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-secondary/10"
                    >
                        <i class="las la-external-link-alt"></i>
                        {{ t('sponsors_admin.website') }}
                    </a>
                    <button class="rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-secondary/10" @click="edit(sponsor)">
                        {{ t('Bearbeiten') }}
                    </button>
                    <button class="rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red hover:bg-error/10" @click="openDeleteModal(sponsor)">
                        {{ t('Löschen') }}
                    </button>
                </div>
            </article>

            <div v-if="filteredSponsors.length === 0" class="rounded-lg border border-dashed border-border bg-card p-8 text-center xl:col-span-3">
                <p class="text-lg font-semibold text-primary">{{ t('sponsors_admin.empty_title') }}</p>
                <p class="mt-2 text-sm text-secondary">{{ t('sponsors_admin.empty_body') }}</p>
                <button
                    type="button"
                    class="mt-4 rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary"
                    @click="openCreate()"
                >
                    {{ t('sponsors_admin.create') }}
                </button>
            </div>
        </section>

        <div v-if="sponsors?.links?.length > 3" class="flex flex-col gap-3 rounded-lg border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-secondary">
                {{ t('sponsors_admin.pagination', { from: sponsors.from, to: sponsors.to, total: sponsors.total }) }}
            </p>
            <div class="flex flex-wrap gap-1">
                <button
                    v-for="link in sponsors.links"
                    :key="link.label"
                    type="button"
                    :disabled="!link.url"
                    class="min-w-10 rounded border border-border px-3 py-2 text-sm transition disabled:cursor-not-allowed disabled:opacity-50"
                    :class="link.active ? 'bg-primary text-buttonTextPrimary' : 'bg-card text-primary hover:bg-secondary/20'"
                    @click="visitPage(link.url)"
                >
                    {{ paginationLabel(link.label) }}
                </button>
            </div>
        </div>



        <Teleport to="body">
            <div
                v-if="deleteTarget"
                class="fixed inset-0 z-[90] flex items-center justify-center bg-black/60 px-4"
                @click.self="closeDeleteModal"
            >
                <div class="w-full max-w-md rounded-lg border border-border bg-card p-5 shadow-xl">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-readable-red">{{ t('sponsors_admin.delete_title') }}</p>
                            <h2 class="mt-1 text-lg font-semibold text-primary">{{ deleteTarget.name }}</h2>
                            <p class="mt-2 text-sm leading-6 text-secondary">
                                {{ t('sponsors_admin.delete_body') }} <span class="font-semibold text-primary">delete</span>.
                            </p>
                        </div>
                        <button type="button" class="rounded-lg border border-border px-3 py-1 text-secondary hover:text-primary" @click="closeDeleteModal">
                            <i class="las la-times text-lg"></i>
                        </button>
                    </div>

                    <input
                        v-model="deleteConfirmation"
                        class="mt-4 w-full rounded-lg border-border bg-inputBg text-primary"
                        :placeholder="t('sponsors_admin.delete_placeholder')"
                        autocomplete="off"
                    >

                    <div class="mt-5 flex flex-wrap justify-end gap-2">
                        <button type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="closeDeleteModal">
                            {{ t('Abbrechen') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg bg-error px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-50"
                            :disabled="deleteConfirmation !== 'delete'"
                            @click="confirmDelete"
                        >
                            {{ t('sponsors_admin.delete_confirm') }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
        <Teleport to="body">
            <div v-if="partnershipDecisionTarget" class="fixed inset-0 z-[95] flex items-center justify-center bg-black/60 px-4" @click.self="!decisionBusy && (partnershipDecisionTarget = null)">
                <form class="max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-lg border border-border bg-card p-5 shadow-xl [overflow-wrap:anywhere]" @submit.prevent="decidePartnership">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide" :class="partnershipDecisionApprove ? 'text-readable-emerald' : 'text-readable-red'">{{ t('sponsors_admin.partnerships') }}</p>
                            <h2 class="mt-1 text-lg font-bold text-primary">{{ t(partnershipDecisionApprove ? 'sponsors_admin.accept_title' : 'sponsors_admin.decline_title') }}</h2>
                            <p class="mt-2 text-sm text-secondary">{{ partnershipDecisionTarget.sponsor?.name }} → {{ partnershipDecisionTarget.club?.name }} · #{{ partnershipDecisionTarget.club?.id }}</p>
                        </div>
                        <button :disabled="decisionBusy" type="button" class="flex h-10 w-10 items-center justify-center rounded-lg border border-border text-primary" :aria-label="t('sponsors_admin.close')" @click="partnershipDecisionTarget = null"><i class="las la-times"></i></button>
                    </div>
                    <label class="mt-4 block"><span class="mb-1.5 block text-sm font-bold text-primary">{{ t('sponsors_admin.response_note') }}</span><textarea v-model="partnershipDecisionNote" :aria-describedby="decisionError ? 'partnership-note-error' : undefined" :aria-invalid="!!decisionError" :disabled="decisionBusy" rows="4" class="w-full rounded-lg border-border bg-inputBg text-primary" /></label>
                    <p v-if="decisionError" id="partnership-note-error" class="mt-2 text-readable-red">{{ decisionError }}</p>
                    <div class="mt-5 flex flex-wrap justify-end gap-2">
                        <button :disabled="decisionBusy" type="button" class="min-h-11 rounded-lg border border-border px-4 text-sm font-bold text-primary" @click="partnershipDecisionTarget = null">{{ t('sponsors_admin.cancel') }}</button>
                        <button :disabled="decisionBusy" type="submit" class="min-h-11 rounded-lg px-5 text-sm font-bold" :class="partnershipDecisionApprove ? 'bg-buttonPrimary text-buttonTextPrimary' : 'bg-error text-white'">{{ t(partnershipDecisionApprove ? 'sponsors_admin.accept' : 'sponsors_admin.decline') }}</button>
                    </div>
                </form>
            </div>
        </Teleport>
        <Teleport to="body">
            <div v-if="reviewTarget" class="fixed inset-0 z-[100] flex items-end justify-center bg-black/65 sm:items-center sm:p-5" @click.self="reviewTarget = null">
                <section role="dialog" aria-modal="true" aria-label="Sponsorprofil prüfen" class="max-h-[95dvh] w-full overflow-y-auto rounded-t-lg border border-border bg-card p-5 shadow-xl sm:max-w-2xl sm:rounded-lg">
                    <div class="flex items-start justify-between gap-3">
                        <div><h2 class="text-xl font-bold text-primary">Sponsorprofil prüfen</h2><p class="text-sm text-secondary">{{ reviewTarget.name }} · {{ verificationLabel(reviewTarget.verification_status) }}</p></div>
                        <button type="button" class="rounded border border-border px-3 py-2 text-primary" aria-label="Schließen" @click="reviewTarget = null"><i class="las la-times" /></button>
                    </div>
                    <h3 class="mt-5 font-bold text-primary">Änderungen seit der Einreichung</h3>
                    <p v-if="!reviewTarget.review_changes?.length" class="mt-2 text-sm text-secondary">Für diese Einreichung liegt kein Vorher/Nachher-Vergleich vor. Bitte alle aktuellen Angaben prüfen.</p>
                    <div v-else class="mt-2 grid gap-2">
                        <div v-for="(change, index) in reviewTarget.review_changes" :key="index" class="rounded border border-border bg-inputBg p-3 text-sm">
                            <p class="font-bold text-primary">{{ reviewLabels[change.field] || change.field }}</p>
                            <div v-if="isReviewLogo(change.field)" class="mt-2 flex flex-wrap gap-4">
                                <div v-for="side in [{ label: 'Vorher', value: change.before }, { label: 'Jetzt', value: change.after }]" :key="side.label">
                                    <p class="mb-1 text-secondary">{{ side.label }}</p>
                                    <img v-if="reviewImageUrl(side.value)" :src="reviewImageUrl(side.value)" :alt="`${reviewLabels[change.field]} ${side.label}`" class="h-24 w-32 rounded-lg bg-white object-contain" />
                                    <p v-else class="text-secondary">{{ t('Kein Bild') }}</p>
                                </div>
                            </div>
                            <template v-else>
                                <p class="break-all text-secondary">Vorher: {{ reviewValue(change.before) }}</p>
                                <p class="break-all text-primary">Jetzt: {{ reviewValue(change.after) }}</p>
                            </template>
                        </div>
                    </div>
                    <h3 class="mt-6 font-bold text-primary">Aktuelle Unternehmensangaben</h3>
                    <dl class="mt-2 grid gap-2 sm:grid-cols-2">
                        <div v-for="(label, field) in reviewLabels" :key="field" class="min-w-0 border-b border-border py-2 text-sm">
                            <dt class="font-semibold text-secondary">{{ label }}</dt>
                            <dd v-if="isReviewLogo(field)"><img v-if="reviewImageUrl(reviewTarget.profile_fields?.[field])" :src="reviewImageUrl(reviewTarget.profile_fields?.[field])" :alt="label" class="mt-1 h-24 w-32 rounded-lg bg-white object-contain" /><span v-else class="text-secondary">{{ t('Kein Bild') }}</span></dd>
                            <dd v-else class="break-all text-primary">{{ reviewValue(reviewTarget.profile_fields?.[field]) }}</dd>
                        </div>
                    </dl>
                    <template v-if="canReview && reviewTarget.verification_status === 'pending_review'">
                        <label class="mt-5 block text-sm font-bold text-primary">Prüfnotiz<textarea v-model="reviewNote" rows="3" maxlength="2000" class="mt-1 w-full rounded border-border bg-inputBg text-primary" placeholder="Bei Ablehnung erforderlich" /></label>
                        <p v-if="reviewError" class="mt-2 text-sm text-readable-red" role="alert">{{ reviewError }}</p>
                        <div class="mt-4 flex flex-wrap justify-end gap-2">
                            <button type="button" :disabled="reviewBusy" class="rounded border border-border px-4 py-2 text-primary" @click="reviewTarget = null">Schließen</button>
                            <button type="button" :disabled="reviewBusy" class="rounded border border-error px-4 py-2 font-bold text-readable-red" @click="submitReview('rejected')">Ablehnen</button>
                            <button type="button" :disabled="reviewBusy" class="rounded bg-buttonPrimary px-4 py-2 font-bold text-buttonTextPrimary" @click="submitReview('verified')">Freigeben</button>
                        </div>
                    </template>
                </section>
            </div>
        </Teleport>
    </div>
</template>
