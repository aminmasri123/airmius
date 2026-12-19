<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3'
import { computed, nextTick, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import Nav from '@/Components/Guest/Nav.vue'
import Subnav from '@/Components/Guest/Subnav.vue'
import Footer from '@/Components/Guest/Footer.vue'
import SeoHead from '@/Components/Guest/SeoHead.vue'
import WelcomeShowcase from '@/Components/Guest/WelcomeShowcase.vue'
import { useScrollReveal } from '@/composables/useScrollReveal'
import { canTrackMarketingEvent } from '@/services/privacyConsent'
import { readLocalPreference, writeLocalPreference } from '@/services/localPreferences'

const props = defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
})

const { t } = useI18n()
const page = usePage()
const landingRoot = ref(null)

const {
    motionEnabled,
    motionPaused,
    revealReady,
    scrollProgress,
    toggleMotion,
} = useScrollReveal(landingRoot)

const safeRoute = (name, fallback = '') => {
    try {
        return route().has(name) ? route(name) : fallback
    } catch (error) {
        return fallback
    }
}

onMounted(() => {
    const queryVariant = new URLSearchParams(window.location.search).get('hero_variant')
    const storedVariant = readLocalPreference('airmius_hero_variant')
    const resolvedVariant = (queryVariant === 'A' || queryVariant === 'B')
        ? queryVariant
        : (storedVariant === 'A' || storedVariant === 'B')
            ? storedVariant
            : (Math.random() < 0.5 ? 'A' : 'B')

    heroVariant.value = resolvedVariant
    writeLocalPreference('airmius_hero_variant', resolvedVariant)
    trackLandingEvent('landing_view', { hero_variant: resolvedVariant, section: 'hero' })
})

// ========================
// STATE
// ========================
const activeTab = ref('sportler')

const trackLandingEvent = (eventName, payload = {}) => {
    if (typeof window === 'undefined') {
        return
    }

    if (!canTrackMarketingEvent(page.props)) {
        return
    }

    if (window.dataLayer && typeof window.dataLayer.push === 'function') {
        window.dataLayer.push({ event: 'landing_event', event_name: eventName, ...payload })
        return
    }

    if (window.gtag && typeof window.gtag === 'function') {
        window.gtag('event', eventName, payload)
    }
}

const heroPrimaryCta = computed(() => {
    return props.canRegister ? safeRoute('register', '/register') : safeRoute('login', '/login')
})
const heroPrimaryCtaLabel = computed(() => (props.canRegister ? heroCopy.value.primaryCta : t('Anmelden')))
const canonicalUrl = computed(() => typeof window !== 'undefined' ? `${window.location.origin}/` : '/')
const pageSchema = computed(() => {
    const applicationSchema = {
        '@type': 'SoftwareApplication',
        name: 'Airmius',
        description: t('guest.welcome.seo.description'),
        applicationCategory: 'BusinessApplication',
        operatingSystem: 'Web',
        url: typeof window !== 'undefined' ? window.location.origin : undefined,
    }

    const organizationSchema = {
        '@type': 'Organization',
        name: 'Airmius',
        url: typeof window !== 'undefined' ? `${window.location.origin}/` : undefined,
        logo: typeof window !== 'undefined' ? `${window.location.origin}/img/logo/Airmius-Logo-Light.png` : undefined,
    }

    const faqSchema = {
        '@type': 'FAQPage',
        mainEntity: faqItems.value.map((faq) => ({
            '@type': 'Question',
            name: faq.question,
            acceptedAnswer: {
                '@type': 'Answer',
                text: faq.answer,
            },
        })),
    }

    return {
        '@context': 'https://schema.org',
        '@graph': [applicationSchema, organizationSchema, faqSchema],
    }
})
const contactSubmitRoute = computed(() => safeRoute('contact.store', safeRoute('kontakt.store', '/kontakt-und-melden')))

const tabs = [
    { key: 'sportler', labelKey: 'guest.welcome.audiences.athletes' },
    { key: 'trainer', labelKey: 'guest.welcome.audiences.coaches' },
    { key: 'vereine', labelKey: 'guest.welcome.audiences.clubs' },
    { key: 'sponsoren', labelKey: 'guest.welcome.audiences.sponsors' },
]

const audienceMedia = {
    sportler: {
        image: '/img/landing/runner-focus.webp',
        accentClass: 'from-air-blue/80 via-air-blue/25 to-transparent',
        badgeClass: 'bg-air-blue text-on-accent',
        icon: 'las la-running',
    },
    trainer: {
        image: '/img/landing/coach-tactics.webp',
        accentClass: 'from-air-green/80 via-air-green/25 to-transparent',
        badgeClass: 'bg-air-green text-slate-950',
        icon: 'las la-clipboard-list',
    },
    vereine: {
        image: '/img/landing/club-community.webp',
        accentClass: 'from-air-orange/80 via-air-orange/25 to-transparent',
        badgeClass: 'bg-air-orange text-slate-950',
        icon: 'las la-landmark',
    },
    sponsoren: {
        image: '/img/landing/indoor-sports.webp',
        accentClass: 'from-violet-600/80 via-violet-500/25 to-transparent',
        badgeClass: 'bg-violet-500 text-white',
        icon: 'las la-handshake',
    },
}

const activeAudienceMedia = computed(() => audienceMedia[activeTab.value] || audienceMedia.sportler)
const activeTabMeta = computed(() => tabs.find((tab) => tab.key === activeTab.value) || tabs[0])

const sportsGallery = [
    {
        key: 'track',
        image: '/img/landing/runner-focus.webp',
        labelKey: 'guest.welcome.sports.items.fitness',
        icon: 'las la-running',
    },
    {
        key: 'pitch',
        image: '/img/landing/team-training.webp',
        labelKey: 'guest.welcome.sports.items.football',
        icon: 'las la-futbol',
    },
    {
        key: 'arena',
        image: '/img/landing/indoor-sports.webp',
        labelKey: 'guest.welcome.sports.items.volleyball',
        icon: 'las la-volleyball-ball',
    },
]

const heroTrustItems = [
    {
        key: 'start',
        icon: 'las la-bolt',
        titleKey: 'guest.welcome.hero.trust.start.title',
        textKey: 'guest.welcome.hero.trust.start.text',
    },
    {
        key: 'privacy',
        icon: 'las la-shield-alt',
        titleKey: 'guest.welcome.hero.trust.privacy.title',
        textKey: 'guest.welcome.hero.trust.privacy.text',
    },
    {
        key: 'central',
        icon: 'las la-layer-group',
        titleKey: 'guest.welcome.hero.trust.central.title',
        textKey: 'guest.welcome.hero.trust.central.text',
    },
]

const proofPoints = computed(() => [
    {
        value: t('guest.welcome.problem.proof.app.value'),
        label: t('guest.welcome.problem.proof.app.label'),
    },
    {
        value: t('guest.welcome.problem.proof.roles.value'),
        label: t('guest.welcome.problem.proof.roles.label'),
    },
    {
        value: t('guest.welcome.problem.proof.chaos.value'),
        label: t('guest.welcome.problem.proof.chaos.label'),
    },
])

const problemCards = [
    {
        key: 'communication',
        icon: 'las la-comment-dots',
        titleKey: 'guest.welcome.problem.cards.communication.title',
        textKey: 'guest.welcome.problem.cards.communication.text',
        solutionKey: 'guest.welcome.problem.cards.communication.solution',
    },
    {
        key: 'time',
        icon: 'las la-clock',
        titleKey: 'guest.welcome.problem.cards.time.title',
        textKey: 'guest.welcome.problem.cards.time.text',
        solutionKey: 'guest.welcome.problem.cards.time.solution',
    },
    {
        key: 'overview',
        icon: 'las la-eye-slash',
        titleKey: 'guest.welcome.problem.cards.overview.title',
        textKey: 'guest.welcome.problem.cards.overview.text',
        solutionKey: 'guest.welcome.problem.cards.overview.solution',
    },
]

const mockupCards = [
    {
        key: 'chat',
        icon: 'las la-comment',
        bgClass: 'bg-air-blue/10',
        borderClass: 'border-air-blue/25',
        iconBgClass: 'bg-air-blue/20',
        iconTextClass: 'text-readable-accent',
        titleKey: 'guest.welcome.mockup.chat.title',
        textKey: 'guest.welcome.mockup.chat.text',
    },
    {
        key: 'game',
        icon: 'las la-calendar',
        bgClass: 'bg-air-green/10',
        borderClass: 'border-air-green/25',
        iconBgClass: 'bg-air-green/20',
        iconTextClass: 'text-readable-emerald',
        titleKey: 'guest.welcome.mockup.game.title',
        textKey: 'guest.welcome.mockup.game.text',
    },
    {
        key: 'stats',
        icon: 'las la-chart-bar',
        bgClass: 'bg-air-orange/10',
        borderClass: 'border-air-orange/25',
        iconBgClass: 'bg-air-orange/20',
        iconTextClass: 'text-readable-orange',
        titleKey: 'guest.welcome.mockup.stats.title',
        textKey: 'guest.welcome.mockup.stats.text',
    },
]

const mockupStats = [
    { key: 'players', value: '24', labelKey: 'guest.welcome.mockup.numbers.players' },
    { key: 'accepted', value: '18', labelKey: 'guest.welcome.mockup.numbers.accepted' },
    { key: 'declined', value: '3', labelKey: 'guest.welcome.mockup.numbers.declined' },
]

const benefitCards = {
    sportler: [
        ['las la-grip-lines', 'guest.welcome.benefits.cards.athletes.all.title', 'guest.welcome.benefits.cards.athletes.all.text'],
        ['las la-comment', 'guest.welcome.benefits.cards.athletes.chat.title', 'guest.welcome.benefits.cards.athletes.chat.text'],
        ['las la-mouse-pointer', 'guest.welcome.benefits.cards.athletes.rsvp.title', 'guest.welcome.benefits.cards.athletes.rsvp.text'],
        ['las la-chart-bar', 'guest.welcome.benefits.cards.athletes.stats.title', 'guest.welcome.benefits.cards.athletes.stats.text'],
        ['las la-bolt', 'guest.welcome.benefits.cards.athletes.motivation.title', 'guest.welcome.benefits.cards.athletes.motivation.text'],
        ['las la-mobile', 'guest.welcome.benefits.cards.athletes.available.title', 'guest.welcome.benefits.cards.athletes.available.text'],
        ['las la-car', 'guest.welcome.benefits.cards.athletes.rides.title', 'guest.welcome.benefits.cards.athletes.rides.text'],
        ['las la-users', 'guest.welcome.benefits.cards.athletes.buddy.title', 'guest.welcome.benefits.cards.athletes.buddy.text'],
    ],
    trainer: [
        ['las la-clock', 'guest.welcome.benefits.cards.coaches.time.title', 'guest.welcome.benefits.cards.coaches.time.text'],
        ['las la-tasks', 'guest.welcome.benefits.cards.coaches.lists.title', 'guest.welcome.benefits.cards.coaches.lists.text'],
        ['las la-user-check', 'guest.welcome.benefits.cards.coaches.attendance.title', 'guest.welcome.benefits.cards.coaches.attendance.text'],
        ['las la-users', 'guest.welcome.benefits.cards.coaches.teams.title', 'guest.welcome.benefits.cards.coaches.teams.text'],
        ['las la-calendar-plus', 'guest.welcome.benefits.cards.coaches.planning.title', 'guest.welcome.benefits.cards.coaches.planning.text'],
        ['las la-eye', 'guest.welcome.benefits.cards.coaches.participants.title', 'guest.welcome.benefits.cards.coaches.participants.text'],
        ['las la-bullhorn', 'guest.welcome.benefits.cards.coaches.communication.title', 'guest.welcome.benefits.cards.coaches.communication.text'],
        ['las la-chart-line', 'guest.welcome.benefits.cards.coaches.analytics.title', 'guest.welcome.benefits.cards.coaches.analytics.text'],
    ],
    vereine: [
        ['las la-laptop', 'guest.welcome.benefits.cards.clubs.digital.title', 'guest.welcome.benefits.cards.clubs.digital.text'],
        ['las la-building', 'guest.welcome.benefits.cards.clubs.admin.title', 'guest.welcome.benefits.cards.clubs.admin.text'],
        ['las la-sitemap', 'guest.welcome.benefits.cards.clubs.structure.title', 'guest.welcome.benefits.cards.clubs.structure.text'],
        ['las la-wallet', 'guest.welcome.benefits.cards.clubs.fees.title', 'guest.welcome.benefits.cards.clubs.fees.text'],
        ['las la-handshake', 'guest.welcome.benefits.cards.clubs.sponsors.title', 'guest.welcome.benefits.cards.clubs.sponsors.text'],
        ['las la-calendar-plus', 'guest.welcome.benefits.cards.clubs.events.title', 'guest.welcome.benefits.cards.clubs.events.text'],
    ],
    sponsoren: [
        ['las la-search-location', 'guest.welcome.benefits.cards.sponsors.discovery.title', 'guest.welcome.benefits.cards.sponsors.discovery.text'],
        ['las la-bullseye', 'guest.welcome.benefits.cards.sponsors.audience.title', 'guest.welcome.benefits.cards.sponsors.audience.text'],
        ['las la-handshake', 'guest.welcome.benefits.cards.sponsors.partnerships.title', 'guest.welcome.benefits.cards.sponsors.partnerships.text'],
        ['las la-photo-video', 'guest.welcome.benefits.cards.sponsors.assets.title', 'guest.welcome.benefits.cards.sponsors.assets.text'],
        ['las la-chart-line', 'guest.welcome.benefits.cards.sponsors.impact.title', 'guest.welcome.benefits.cards.sponsors.impact.text'],
        ['las la-file-contract', 'guest.welcome.benefits.cards.sponsors.documents.title', 'guest.welcome.benefits.cards.sponsors.documents.text'],
    ],
}

const featureCards = [
    ['las la-comments', 'air-blue', 'guest.welcome.features.cards.chat.title', 'guest.welcome.features.cards.chat.text'],
    ['las la-dumbbell', 'air-green', 'guest.welcome.features.cards.training.title', 'guest.welcome.features.cards.training.text'],
    ['las la-calendar', 'air-orange', 'guest.welcome.features.cards.calendar.title', 'guest.welcome.features.cards.calendar.text'],
    ['las la-users', 'air-blue', 'guest.welcome.features.cards.team.title', 'guest.welcome.features.cards.team.text'],
    ['las la-chart-bar', 'air-green', 'guest.welcome.features.cards.analytics.title', 'guest.welcome.features.cards.analytics.text'],
    ['las la-clipboard', 'air-orange', 'guest.welcome.features.cards.attendance.title', 'guest.welcome.features.cards.attendance.text'],
]

const sportChips = [
    ['football', '⚽', 'guest.welcome.sports.items.football'],
    ['basketball', '🏀', 'guest.welcome.sports.items.basketball'],
    ['fitness', '🏋️', 'guest.welcome.sports.items.fitness'],
    ['tennis', '🎾', 'guest.welcome.sports.items.tennis'],
    ['volleyball', '🏐', 'guest.welcome.sports.items.volleyball'],
    ['swimming', '🏊', 'guest.welcome.sports.items.swimming'],
    ['gymnastics', '🤸', 'guest.welcome.sports.items.gymnastics'],
    ['cycling', '🚴', 'guest.welcome.sports.items.cycling'],
    ['martial', '🥋', 'guest.welcome.sports.items.martial'],
    ['more', '+', 'guest.welcome.sports.items.more'],
]

const aboutCards = [
    ['las la-rocket', 'air-blue', 'guest.welcome.about.vision.title', 'guest.welcome.about.vision.text'],
    ['las la-crosshairs', 'air-green', 'guest.welcome.about.mission.title', 'guest.welcome.about.mission.text'],
]

const aboutBadges = [
    ['las la-shield-alt', 'air-blue', 'guest.welcome.about.badges.privacy.title', 'guest.welcome.about.badges.privacy.text'],
    ['las la-flag', 'air-orange', 'guest.welcome.about.badges.germany.title', 'guest.welcome.about.badges.germany.text'],
    ['las la-heart', 'air-green', 'guest.welcome.about.badges.heart.title', 'guest.welcome.about.badges.heart.text'],
]

const blogCards = [
    ['las la-brain', 'air-blue', 'guest.welcome.blog.cards.training.category', 'guest.welcome.blog.cards.training.title', 'guest.welcome.blog.cards.training.text', '/img/landing/coach-tactics.webp'],
    ['las la-fire', 'air-green', 'guest.welcome.blog.cards.motivation.category', 'guest.welcome.blog.cards.motivation.title', 'guest.welcome.blog.cards.motivation.text', '/img/landing/runner-focus.webp'],
    ['las la-laptop-code', 'air-orange', 'guest.welcome.blog.cards.digital.category', 'guest.welcome.blog.cards.digital.title', 'guest.welcome.blog.cards.digital.text', '/img/landing/club-community.webp'],
]

// Inertia Form für Validation + Loading State
const form = useForm({
    name: '',
    email: '',
    message: '',
})
const heroVariant = ref('A')
const heroCopy = computed(() => {
    if (heroVariant.value === 'B') {
        return {
            badge: t('guest.welcome.hero.variant_b.badge'),
            title: t('guest.welcome.hero.variant_b.title'),
            highlight: t('guest.welcome.hero.variant_b.highlight'),
            subtitle: t('guest.welcome.hero.variant_b.subtitle'),
            primaryCta: t('guest.welcome.hero.variant_b.primary_cta'),
            secondaryCta: t('guest.welcome.hero.variant_b.secondary_cta'),
        }
    }

    return {
        badge: t('guest.welcome.hero.variant_a.badge'),
        title: t('guest.welcome.hero.variant_a.title'),
        highlight: t('guest.welcome.hero.variant_a.highlight'),
        subtitle: t('guest.welcome.hero.variant_a.subtitle'),
        primaryCta: t('guest.welcome.hero.variant_a.primary_cta'),
        secondaryCta: t('guest.welcome.hero.variant_a.secondary_cta'),
    }
})
const nameInputRef = ref(null)
const emailInputRef = ref(null)
const messageInputRef = ref(null)
const formSuccess = ref(false)

const faqItems = computed(() => [
    {
        question: t('guest.welcome.faq.items.tech.question'),
        answer: t('guest.welcome.faq.items.tech.answer'),
    },
    {
        question: t('guest.welcome.faq.items.switch.question'),
        answer: t('guest.welcome.faq.items.switch.answer'),
    },
    {
        question: t('guest.welcome.faq.items.cost.question'),
        answer: t('guest.welcome.faq.items.cost.answer'),
    },
    {
        question: t('guest.welcome.faq.items.privacy.question'),
        answer: t('guest.welcome.faq.items.privacy.answer'),
    },
])

// ========================
// METHODS
// ========================

const switchTab = (tab) => {
    activeTab.value = tab
    trackLandingEvent('audience_tab_click', {
        hero_variant: heroVariant.value,
        audience: tab,
    })
}

const onTabKeydown = (event) => {
    const currentIndex = tabs.findIndex((tab) => tab.key === activeTab.value)
    if (currentIndex === -1) {
        return
    }

    const key = event.key
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(key)) {
        return
    }

    event.preventDefault()

    let nextIndex = currentIndex
    if (key === 'ArrowRight') {
        nextIndex = (currentIndex + 1) % tabs.length
    } else if (key === 'ArrowLeft') {
        nextIndex = (currentIndex - 1 + tabs.length) % tabs.length
    } else if (key === 'Home') {
        nextIndex = 0
    } else if (key === 'End') {
        nextIndex = tabs.length - 1
    }

    activeTab.value = tabs[nextIndex].key
    nextTick(() => {
        document.getElementById(`tab-${tabs[nextIndex].key}`)?.focus()
    })
}

const scrollTo = (id) => {
    const el = document.getElementById(id)
    if (!el) return

    const offset = 80
    const elementPosition = el.getBoundingClientRect().top + window.pageYOffset

    window.scrollTo({
        top: elementPosition - offset,
        behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
    })
}

const validateContactForm = () => {
    form.clearErrors()
    const trimmedName = form.name.trim()
    const trimmedEmail = form.email.trim()
    const trimmedMessage = form.message.trim()
    const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/

    if (!trimmedName) {
        form.setError('name', t('guest.welcome.contact.validation.name_required'))
    }

    if (!trimmedEmail) {
        form.setError('email', t('guest.welcome.contact.validation.email_required'))
    } else if (!emailPattern.test(trimmedEmail)) {
        form.setError('email', t('guest.welcome.contact.validation.email_invalid'))
    }

    if (!trimmedMessage) {
        form.setError('message', t('guest.welcome.contact.validation.message_required'))
    } else if (trimmedMessage.length < 8) {
        form.setError('message', t('guest.welcome.contact.validation.message_short'))
    }

    if (Object.keys(form.errors).length > 0) {
        if (form.errors.name && nameInputRef.value) {
            nextTick(() => nameInputRef.value.focus())
        } else if (form.errors.email && emailInputRef.value) {
            nextTick(() => emailInputRef.value.focus())
        } else if (form.errors.message && messageInputRef.value) {
            nextTick(() => messageInputRef.value.focus())
        }
        trackLandingEvent('contact_form_validation_error', {
            hero_variant: heroVariant.value,
            errors: Object.keys(form.errors).join(','),
        })
        return false
    }

    return true
}

const clearFieldError = (field) => {
    formSuccess.value = false
    if (!form.errors[field]) {
        return
    }

    if (typeof form.clearErrors === 'function') {
        form.clearErrors(field)
    }
}

const submitForm = () => {
    if (form.processing) {
        return
    }

    if (!validateContactForm()) {
        return
    }

    trackLandingEvent('contact_form_submit_attempt', {
        hero_variant: heroVariant.value,
        message_length: form.message.trim().length,
    })

    form.post(contactSubmitRoute.value, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            form.reset()
            form.clearErrors()
            formSuccess.value = true
            trackLandingEvent('contact_form_submit_success', {
                hero_variant: heroVariant.value,
            })
            setTimeout(() => { formSuccess.value = false }, 3000)
        },
        onError: () => {
            formSuccess.value = false
            trackLandingEvent('contact_form_submit_error', {
                hero_variant: heroVariant.value,
            })
        },
    })
}

const onHeroPrimaryCtaClick = () => {
    trackLandingEvent('hero_primary_cta_click', {
        hero_variant: heroVariant.value,
        location: 'hero',
        destination: heroPrimaryCta.value,
    })
}

const onHeroSecondaryCtaClick = () => {
    trackLandingEvent('hero_secondary_cta_click', {
        hero_variant: heroVariant.value,
        location: 'hero',
        target: 'vorteile',
    })
    scrollTo('vorteile')
}

const onBannerPrimaryCtaClick = () => {
    trackLandingEvent('cta_banner_primary_click', {
        hero_variant: heroVariant.value,
        location: 'cta_banner',
        destination: heroPrimaryCta.value,
    })
}

const onBannerSecondaryCtaClick = () => {
    trackLandingEvent('cta_banner_secondary_click', {
        hero_variant: heroVariant.value,
        location: 'cta_banner',
        target: 'funktionen',
    })
    scrollTo('funktionen')
}
</script>

<template>
    <SeoHead
        :title="t('guest.welcome.seo.title')"
        :description="t('guest.welcome.seo.description')"
        :schema="pageSchema"
        :canonical="canonicalUrl"
    />
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-4 focus:left-4 focus:z-50 focus:bg-card focus:px-4 focus:py-2 focus:rounded-lg focus:border focus:border-border">
        {{ t('guest.welcome.skip_to_content') }}
    </a>

    <div
        id="app"
        ref="landingRoot"
        class="landing-root w-full min-h-screen bg-bg text-primary overflow-x-clip"
        :class="{
            'reveal-ready': revealReady && motionEnabled && !motionPaused,
            'motion-paused': motionPaused || !motionEnabled,
        }"
    >
        <!-- SCROLL PROGRESS BAR -->
        <div class="scroll-progress-track" aria-hidden="true">
            <div class="scroll-progress-bar" :style="{ transform: `scaleX(${scrollProgress})` }"></div>
        </div>

        <!-- NAV -->
        <Nav :canLogin="canLogin" :canRegister="canRegister" />

        <!-- SUB NAV -->
        <Subnav />

        <!-- MAIN CONTENT -->
        <main id="main-content">

        <!-- HERO -->
        <section id="hero" class="landing-hero relative isolate pt-20 pb-16 sm:pt-36 sm:pb-24 px-4 min-h-[calc(100dvh-5rem)] sm:min-h-[calc(100dvh-7rem)] flex items-center">
            <!-- Cinematic Higgsfield Backdrop with Ken-Burns + Parallax -->
            <div class="landing-hero__media" aria-hidden="true" data-parallax="0.16">
                <img
                    src="/img/landing/hero-stadium.webp"
                    alt=""
                    width="2048"
                    height="1152"
                    fetchpriority="high"
                    decoding="async"
                    class="landing-hero__bg-image"
                >
                <div class="landing-hero__scrim"></div>
                <div class="landing-hero__orb landing-hero__orb--blue"></div>
                <div class="landing-hero__orb landing-hero__orb--green"></div>
            </div>

            <div class="max-w-7xl mx-auto w-full grid grid-cols-1 lg:grid-cols-12 items-center gap-10 lg:gap-12 relative z-10">
                <div class="lg:col-span-7 text-center lg:text-start landing-hero__copy">
                    <div class="flex flex-wrap items-center justify-center lg:justify-start gap-2.5 mb-6">
                        <div class="anim-fade inline-flex items-center gap-2 rounded-full border border-border bg-card/85 backdrop-blur px-4 py-1.5 text-xs font-semibold text-readable-emerald shadow-sm">
                            <span class="pulse-dot bg-air-green"></span>
                            {{ heroCopy.badge }}
                        </div>
                        <button
                            v-if="motionEnabled"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card/75 backdrop-blur px-3 py-1.5 text-xs font-medium text-secondary hover:text-primary hover:border-air-blue/50 transition"
                            :aria-pressed="motionPaused"
                            @click="toggleMotion"
                        >
                            <i :class="['las', motionPaused ? 'la-play' : 'la-pause']" aria-hidden="true"></i>
                            <span class="sr-only">{{ motionPaused ? 'Play' : 'Pause' }}</span>
                        </button>
                    </div>

                    <h1
                        id="hero-title"
                        class="anim-fade-d1 font-heading font-900 text-4xl sm:text-5xl lg:text-6xl leading-[1.08] tracking-tight text-primary"
                    >
                        {{ heroCopy.title }} <br>
                        <span class="hero-gradient-text">{{ heroCopy.highlight }}</span>
                    </h1>

                    <p
                        id="hero-subtitle"
                        class="anim-fade-d2 mt-5 text-secondary text-lg sm:text-xl max-w-xl mx-auto lg:mx-0 leading-relaxed"
                    >
                        {{ heroCopy.subtitle }}
                    </p>

                    <div class="anim-fade-d2 mt-6 flex flex-wrap justify-center lg:justify-start gap-2" :aria-label="t('guest.welcome.hero.audience_label')">
                        <button
                            v-for="tab in tabs"
                            :key="tab.key"
                            type="button"
                            class="audience-pill"
                            @click="switchTab(tab.key); scrollTo('vorteile')"
                        >
                            {{ t(tab.labelKey) }}
                        </button>
                    </div>

                    <div class="anim-fade-d3 mt-8 flex flex-col sm:flex-row gap-3 justify-center lg:justify-start">
                        <a
                            :href="heroPrimaryCta"
                            :aria-label="heroPrimaryCtaLabel"
                            @click="onHeroPrimaryCtaClick"
                            class="bg-air-blue hover:bg-blue-600 glow-blue text-on-accent font-bold px-8 py-3.5 rounded-full text-center transition hover:text-white hover:-translate-y-0.5"
                        >
                            {{ heroPrimaryCtaLabel }}
                        </a>
                        <button
                            type="button"
                            @click="onHeroSecondaryCtaClick"
                            class="border border-border bg-card/90 backdrop-blur text-primary shadow-sm hover:border-air-blue/50 hover:bg-muted font-semibold px-8 py-3.5 rounded-full text-center transition hover:-translate-y-0.5"
                        >
                            {{ heroCopy.secondaryCta }}
                        </button>
                    </div>

                    <div class="anim-fade-d4 mt-7 flex flex-wrap items-center gap-4 justify-center lg:justify-start text-sm text-secondary">
                        <span v-for="item in heroTrustItems" :key="item.key" class="flex items-center gap-1.5">
                            <i class="las la-check-circle text-readable-emerald" aria-hidden="true"></i>{{ t(item.titleKey) }}
                        </span>
                    </div>
                </div>

                <!-- Cinematic Sport Visual + Live Airmius Activity Overlay (Desktop & Mobile) -->
                <div class="lg:col-span-5 w-full max-w-xl mx-auto lg:max-w-none" data-parallax="-0.12">
                    <div class="hero-visual-stage mockup-screen float-loop">
                        <div class="hero-visual-photo-wrap">
                            <img
                                src="/img/landing/team-training.webp"
                                :alt="heroCopy.highlight"
                                width="2048"
                                height="1152"
                                decoding="async"
                                class="hero-visual-photo"
                            >
                            <div class="hero-visual-photo-overlay" aria-hidden="true"></div>
                            <div class="hero-visual-topbar">
                                <div class="flex items-center gap-1.5" aria-hidden="true">
                                    <span class="w-2.5 h-2.5 rounded-full bg-red-400/90"></span>
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-300/90"></span>
                                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-400/90"></span>
                                </div>
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-950/65 px-2.5 py-1 text-[11px] font-semibold text-white backdrop-blur-md">
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                                    Airmius Live
                                </span>
                            </div>
                        </div>

                        <div class="mt-4 space-y-2.5">
                            <div
                                v-for="(card, index) in mockupCards"
                                :key="card.key"
                                :class="[`card-item item-${index + 1}`, card.bgClass, card.borderClass, index >= 2 ? 'hidden sm:flex' : 'flex']"
                                class="border rounded-xl p-3 items-center gap-3 transition hover:scale-[1.01]"
                            >
                                <div :class="card.iconBgClass" class="w-9 h-9 shrink-0 rounded-lg flex items-center justify-center">
                                    <i :class="[card.icon, card.iconTextClass, 'text-lg']" aria-hidden="true"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs text-secondary truncate">{{ t(card.titleKey) }}</div>
                                    <div class="text-sm font-semibold text-primary truncate">{{ t(card.textKey) }}</div>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-2 pt-1 card-item item-4">
                                <div
                                    v-for="(stat, index) in mockupStats"
                                    :key="stat.key"
                                    class="rounded-xl border border-border bg-bg/75 p-2.5 text-center"
                                >
                                    <div
                                        :class="[
                                            'text-xl sm:text-2xl font-heading font-800',
                                            index === 0 ? 'text-readable-accent' : index === 1 ? 'text-readable-emerald' : 'text-readable-orange',
                                        ]"
                                    >
                                        {{ stat.value }}
                                    </div>
                                    <div class="text-[11px] text-secondary truncate">{{ t(stat.labelKey) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- PLATFORM SHOWCASE -->
        <WelcomeShowcase variant="platform" :join-url="heroPrimaryCta" :motion-paused="motionPaused" :hide-motion-toggle="true" />

        <!-- PROBLEM / LÖSUNG -->
        <section class="py-16 sm:py-24 px-4 border-t border-border/60">
            <div class="max-w-6xl mx-auto">
                <div class="text-center mb-12 sm:mb-14" data-reveal>
                    <h2 class="font-heading font-800 text-3xl sm:text-4xl">
                        {{ t('guest.welcome.problem.title_before') }}
                        <span class="text-readable-red">{{ t('guest.welcome.problem.title_bad') }}</span>
                        {{ t('guest.welcome.problem.title_middle') }}
                        <span class="text-readable-emerald">{{ t('guest.welcome.problem.title_good') }}</span>
                    </h2>
                    <p class="text-secondary mt-3 max-w-2xl mx-auto">{{ t('guest.welcome.problem.subtitle') }}</p>
                    <p class="text-secondary mt-2">{{ t('guest.welcome.problem.description') }}</p>
                </div>

                <div class="grid sm:grid-cols-3 gap-6">
                    <div
                        v-for="(card, index) in problemCards"
                        :key="card.key"
                        data-reveal
                        :data-reveal-delay="index * 90"
                        class="grad-card interactive-card rounded-2xl p-6 text-center"
                    >
                        <div class="w-14 h-14 mx-auto rounded-xl bg-red-500/10 flex items-center justify-center mb-4">
                            <i :class="[card.icon, 'text-readable-red text-3xl']" aria-hidden="true"></i>
                        </div>
                        <h3 class="font-heading font-700 text-lg mb-2">{{ t(card.titleKey) }}</h3>
                        <p class="text-sm text-secondary">{{ t(card.textKey) }}</p>
                        <div class="mt-4 pt-4 border-t border-border/60">
                            <span class="text-readable-emerald text-sm font-semibold">→ {{ t(card.solutionKey) }}</span>
                        </div>
                    </div>
                </div>

                <div class="mt-10 grid sm:grid-cols-3 gap-4">
                    <div
                        v-for="(point, index) in proofPoints"
                        :key="point.value"
                        data-reveal
                        :data-reveal-delay="index * 80"
                        class="rounded-2xl border border-border bg-card/85 px-5 py-5 text-center shadow-sm backdrop-blur transition hover:-translate-y-0.5"
                    >
                        <div class="font-heading font-800 text-2xl sm:text-3xl text-primary">{{ point.value }}</div>
                        <p class="mt-1 text-xs font-semibold text-secondary">{{ point.label }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- VORTEILE -->
        <section id="vorteile" class="py-16 sm:py-24 px-4 border-t border-border/60">
            <div class="max-w-6xl mx-auto">
                <div class="text-center mb-8 sm:mb-10 px-2" data-reveal>
                    <span class="text-readable-accent text-xs sm:text-sm font-semibold uppercase tracking-wider">{{ t('guest.nav.benefits') }}</span>
                    <h2 class="font-heading font-800 text-2xl sm:text-3xl lg:text-4xl mt-2 leading-tight">
                        {{ t('guest.welcome.benefits.title_before') }}
                        <span class="bg-gradient-to-r from-air-blue to-air-green bg-clip-text text-transparent">{{ t('guest.welcome.benefits.title_highlight') }}</span>
                    </h2>
                    <p class="text-secondary mt-3 text-sm sm:text-base max-w-xl mx-auto">{{ t('guest.welcome.benefits.subtitle') }}</p>
                </div>

                <!-- Tabs -->
                <div class="mb-8 flex justify-center px-2" data-reveal data-reveal-delay="60">
                    <div
                        class="inline-flex max-w-full overflow-x-auto bg-card border border-border rounded-full p-1 gap-1 flex-nowrap shadow-sm no-scrollbar"
                        role="tablist"
                        :aria-label="t('guest.welcome.benefits.audience_label')"
                    >
                        <button
                            v-for="tab in tabs"
                            :key="tab.key"
                            type="button"
                            role="tab"
                            :id="`tab-${tab.key}`"
                            :aria-controls="`tabpanel-${tab.key}`"
                            :aria-selected="activeTab === tab.key"
                            :tabindex="activeTab === tab.key ? 0 : -1"
                            @click="switchTab(tab.key)"
                            @keydown="onTabKeydown"
                            :class="[
                                'rounded-full px-4 sm:px-5 py-2.5 text-sm font-semibold transition-all flex items-center gap-2 whitespace-nowrap',
                                activeTab === tab.key ? 'tab-active' : 'text-secondary hover:text-primary',
                            ]"
                        >
                            {{ t(tab.labelKey) }}
                        </button>
                    </div>
                </div>

                <!-- Dynamic Higgsfield Audience Visual Banner -->
                <div class="mb-8" data-reveal data-reveal-delay="100">
                    <Transition name="audience-fade" mode="out-in">
                        <div :key="activeTab" class="audience-spotlight relative overflow-hidden rounded-3xl border border-border shadow-lg">
                            <img
                                :src="activeAudienceMedia.image"
                                :alt="t(activeTabMeta.labelKey)"
                                width="2048"
                                height="1152"
                                loading="lazy"
                                decoding="async"
                                class="audience-spotlight__img"
                            >
                            <div :class="['absolute inset-0 bg-gradient-to-t sm:bg-gradient-to-r', activeAudienceMedia.accentClass]" aria-hidden="true"></div>
                            <div class="absolute inset-0 bg-gradient-to-t from-slate-950/75 via-slate-950/20 to-transparent" aria-hidden="true"></div>
                            <div class="relative z-10 flex min-h-[190px] sm:min-h-[240px] flex-col justify-end p-6 sm:p-8 text-white">
                                <span :class="['inline-flex w-fit items-center gap-2 rounded-full px-3.5 py-1 text-xs font-bold shadow-sm', activeAudienceMedia.badgeClass]">
                                    <i :class="activeAudienceMedia.icon" aria-hidden="true"></i>
                                    {{ t(activeTabMeta.labelKey) }}
                                </span>
                                <p class="mt-3 max-w-xl text-sm sm:text-base font-medium text-white/95 drop-shadow-sm">
                                    {{ t('guest.welcome.benefits.subtitle') }}
                                </p>
                            </div>
                        </div>
                    </Transition>
                </div>

                <div
                    v-if="activeTab === 'sportler'"
                    id="tabpanel-sportler"
                    role="tabpanel"
                    aria-labelledby="tab-sportler"
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4"
                >
                    <div
                        v-for="card in benefitCards.sportler"
                        :key="card[1]"
                        class="benefit-card grad-card interactive-card rounded-xl sm:rounded-2xl p-4 sm:p-5"
                    >
                        <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-air-blue/15 flex items-center justify-center mb-2 sm:mb-3">
                            <i :class="[card[0], 'text-readable-accent text-lg sm:text-xl']" aria-hidden="true"></i>
                        </div>
                        <h4 class="font-heading font-600 text-sm mb-1 leading-tight">{{ t(card[1]) }}</h4>
                        <p class="text-xs text-secondary leading-snug">{{ t(card[2]) }}</p>
                    </div>
                    <Link
                        :href="route('register', { account: 'athlete' })"
                        class="col-span-full mt-2 inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-air-blue px-6 py-3 text-sm font-bold text-on-accent transition hover:bg-blue-600 hover:text-white"
                    >
                        <i class="las la-arrow-right" aria-hidden="true"></i>{{ t('Als Sportler starten') }}
                    </Link>
                </div>

                <div
                    v-if="activeTab === 'trainer'"
                    id="tabpanel-trainer"
                    role="tabpanel"
                    aria-labelledby="tab-trainer"
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4"
                >
                    <div
                        v-for="card in benefitCards.trainer"
                        :key="card[1]"
                        class="benefit-card grad-card interactive-card rounded-xl sm:rounded-2xl p-4 sm:p-5"
                    >
                        <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-air-green/15 flex items-center justify-center mb-2 sm:mb-3">
                            <i :class="[card[0], 'text-readable-emerald text-lg sm:text-xl']" aria-hidden="true"></i>
                        </div>
                        <h4 class="font-heading font-600 text-sm mb-1">{{ t(card[1]) }}</h4>
                        <p class="text-xs text-secondary">{{ t(card[2]) }}</p>
                    </div>
                    <Link
                        :href="route('register', { account: 'coach' })"
                        class="col-span-full mt-2 inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-air-green px-6 py-3 text-sm font-bold text-slate-950 transition hover:brightness-105"
                    >
                        <i class="las la-arrow-right" aria-hidden="true"></i>{{ t('Als Trainer starten') }}
                    </Link>
                </div>

                <div
                    v-if="activeTab === 'vereine'"
                    id="tabpanel-vereine"
                    role="tabpanel"
                    aria-labelledby="tab-vereine"
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4"
                >
                    <div
                        v-for="card in benefitCards.vereine"
                        :key="card[1]"
                        class="benefit-card grad-card interactive-card rounded-xl sm:rounded-2xl p-4 sm:p-5"
                    >
                        <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-air-orange/15 flex items-center justify-center mb-2 sm:mb-3">
                            <i :class="[card[0], 'text-readable-orange text-lg sm:text-xl']" aria-hidden="true"></i>
                        </div>
                        <h4 class="font-heading font-600 text-sm mb-1">{{ t(card[1]) }}</h4>
                        <p class="text-xs text-secondary">{{ t(card[2]) }}</p>
                    </div>
                    <Link
                        :href="route('register', { account: 'club' })"
                        class="col-span-full mt-2 inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-air-orange px-6 py-3 text-sm font-bold text-slate-950 transition hover:brightness-105"
                    >
                        <i class="las la-arrow-right" aria-hidden="true"></i>{{ t('Verein registrieren') }}
                    </Link>
                </div>

                <div
                    v-if="activeTab === 'sponsoren'"
                    id="tabpanel-sponsoren"
                    role="tabpanel"
                    aria-labelledby="tab-sponsoren"
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 sm:gap-4"
                >
                    <div
                        v-for="card in benefitCards.sponsoren"
                        :key="card[1]"
                        class="benefit-card grad-card interactive-card rounded-xl sm:rounded-2xl p-4 sm:p-5"
                    >
                        <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-lg bg-violet-500/15 flex items-center justify-center mb-2 sm:mb-3">
                            <i :class="[card[0], 'text-readable-violet text-lg sm:text-xl']" aria-hidden="true"></i>
                        </div>
                        <h4 class="font-heading font-600 text-sm mb-1">{{ t(card[1]) }}</h4>
                        <p class="text-xs text-secondary">{{ t(card[2]) }}</p>
                    </div>
                    <Link
                        :href="route('register', { account: 'sponsor' })"
                        class="col-span-full mt-2 inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-violet-500 px-6 py-3 text-sm font-bold text-white transition hover:bg-violet-600"
                    >
                        <i class="las la-arrow-right" aria-hidden="true"></i>{{ t('Als Sponsor starten') }}
                    </Link>
                </div>
            </div>
        </section>

        <!-- COMMUNITY SHOWCASE -->
        <WelcomeShowcase variant="community" :join-url="heroPrimaryCta" :motion-paused="motionPaused" :hide-motion-toggle="true" />

        <!-- FUNKTIONEN -->
        <section
            id="funktionen"
            class="py-16 sm:py-24 px-4 border-t border-border/60"
            style="background: radial-gradient(ellipse 60% 40% at 50% 100%, color-mix(in srgb, var(--accent) 10%, transparent) 0%, transparent 65%);"
        >
            <div class="max-w-6xl mx-auto">
                <div class="text-center mb-14" data-reveal>
                    <span class="text-readable-emerald text-sm font-semibold uppercase tracking-wider">{{ t('guest.nav.features') }}</span>
                    <h2 class="font-heading font-800 text-3xl sm:text-4xl mt-2">{{ t('guest.welcome.features.title') }}</h2>
                    <p class="text-secondary mt-3 max-w-xl mx-auto">{{ t('guest.welcome.features.subtitle') }}</p>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    <div
                        v-for="(card, index) in featureCards"
                        :key="card[2]"
                        data-reveal
                        :data-reveal-delay="(index % 3) * 85"
                        :class="card[1] === 'air-blue' ? 'hover:border-air-blue/40' : card[1] === 'air-green' ? 'hover:border-air-green/40' : 'hover:border-air-orange/40'"
                        class="grad-card interactive-card rounded-2xl p-6 transition group"
                    >
                        <div
                            :class="card[1] === 'air-blue' ? 'bg-air-blue/15 group-hover:glow-blue' : card[1] === 'air-green' ? 'bg-air-green/15 group-hover:glow-green' : 'bg-air-orange/15 group-hover:glow-orange'"
                            class="w-12 h-12 rounded-xl flex items-center justify-center mb-4 transition"
                        >
                            <i :class="[card[0], card[1] === 'air-blue' ? 'text-readable-accent' : card[1] === 'air-green' ? 'text-readable-emerald' : 'text-readable-orange', 'text-2xl']" aria-hidden="true"></i>
                        </div>
                        <h3 class="font-heading font-700 mb-2">{{ t(card[2]) }}</h3>
                        <p class="text-sm text-secondary">{{ t(card[3]) }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- TOOLS SHOWCASE -->
        <WelcomeShowcase variant="tools" :join-url="heroPrimaryCta" :motion-paused="motionPaused" :hide-motion-toggle="true" />

        <!-- SPORTARTEN -->
        <section id="sportarten" class="py-16 sm:py-24 px-4 border-t border-border/60">
            <div class="max-w-6xl mx-auto text-center">
                <div data-reveal>
                    <span class="text-readable-orange text-sm font-semibold uppercase tracking-wider">{{ t('guest.nav.sports') }}</span>
                    <h2 class="font-heading font-800 text-3xl sm:text-4xl mt-2">{{ t('guest.welcome.sports.title') }}</h2>
                    <p class="text-secondary mt-3 max-w-xl mx-auto">{{ t('guest.welcome.sports.subtitle') }}</p>
                </div>

                <!-- Higgsfield Editorial Multi-Sport Ribbon -->
                <div class="mt-10 grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-5">
                    <figure
                        v-for="(item, index) in sportsGallery"
                        :key="item.key"
                        data-reveal
                        :data-reveal-delay="index * 90"
                        class="sport-gallery-card group relative overflow-hidden rounded-2xl border border-border shadow-md"
                    >
                        <img
                            :src="item.image"
                            :alt="t(item.labelKey)"
                            width="2048"
                            height="1152"
                            loading="lazy"
                            decoding="async"
                            class="sport-gallery-card__img"
                        >
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/75 via-slate-950/15 to-transparent" aria-hidden="true"></div>
                        <figcaption class="absolute bottom-3 start-3 end-3 flex items-center gap-2 text-start text-sm font-heading font-700 text-white">
                            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/15 backdrop-blur-md">
                                <i :class="item.icon" aria-hidden="true"></i>
                            </span>
                            {{ t(item.labelKey) }}
                        </figcaption>
                    </figure>
                </div>

                <div class="mt-8 flex flex-wrap justify-center gap-3 sm:gap-4" data-reveal data-reveal-delay="120">
                    <div
                        v-for="(sport, index) in sportChips"
                        :key="sport[0]"
                        :class="index % 3 === 0 ? 'hover:border-air-blue/40' : index % 3 === 1 ? 'hover:border-air-green/40' : 'hover:border-air-orange/40'"
                        class="grad-card interactive-card rounded-2xl px-5 py-3.5 flex items-center gap-3 transition"
                    >
                        <span class="text-2xl sm:text-3xl" aria-hidden="true">{{ sport[1] }}</span>
                        <span :class="sport[0] === 'more' ? 'text-secondary' : 'text-primary'" class="font-heading font-600 text-sm sm:text-base">{{ t(sport[2]) }}</span>
                    </div>
                </div>
            </div>
        </section>

        <!-- ÜBER UNS -->
        <section
            id="ueber"
            class="py-16 sm:py-24 px-4 border-t border-border/60"
            style="background: radial-gradient(ellipse 50% 40% at 20% 50%, color-mix(in srgb, var(--accent-2) 9%, transparent) 0%, transparent 55%);"
        >
            <div class="max-w-5xl mx-auto">
                <div class="text-center mb-14" data-reveal>
                    <span class="text-readable-accent text-sm font-semibold uppercase tracking-wider">{{ t('guest.nav.about') }}</span>
                    <h2 class="font-heading font-800 text-3xl sm:text-4xl mt-2">{{ t('guest.welcome.about.title') }}</h2>
                </div>

                <div class="grid md:grid-cols-2 gap-8">
                    <div
                        v-for="(card, index) in aboutCards"
                        :key="card[2]"
                        data-reveal
                        :data-reveal-delay="index * 100"
                        class="grad-card interactive-card rounded-2xl p-8"
                    >
                        <div
                            :class="card[1] === 'air-blue' ? 'bg-air-blue/15' : 'bg-air-green/15'"
                            class="w-12 h-12 rounded-xl flex items-center justify-center mb-4"
                        >
                            <i :class="[card[0], card[1] === 'air-blue' ? 'text-readable-accent' : 'text-readable-emerald', 'text-2xl']" aria-hidden="true"></i>
                        </div>
                        <h3 class="font-heading font-700 text-xl mb-3">{{ t(card[2]) }}</h3>
                        <p class="text-secondary leading-relaxed">{{ t(card[3]) }}</p>
                    </div>
                </div>

                <div class="mt-8 grid sm:grid-cols-3 gap-4">
                    <div
                        v-for="(badge, index) in aboutBadges"
                        :key="badge[2]"
                        data-reveal
                        :data-reveal-delay="index * 80"
                        class="grad-card interactive-card rounded-xl p-5 text-center"
                    >
                        <div class="flex items-center justify-center gap-2 mb-2">
                            <i :class="[badge[0], badge[1] === 'air-blue' ? 'text-readable-accent' : badge[1] === 'air-green' ? 'text-readable-emerald' : 'text-readable-orange']" aria-hidden="true"></i>
                            <span class="font-heading font-600">{{ t(badge[2]) }}</span>
                        </div>
                        <p class="text-xs text-secondary">{{ t(badge[3]) }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- BLOG -->
        <section id="blog" class="py-16 sm:py-24 px-4 border-t border-border/60">
            <div class="max-w-6xl mx-auto">
                <div class="text-center mb-14" data-reveal>
                    <span class="text-readable-emerald text-sm font-semibold uppercase tracking-wider">{{ t('guest.nav.blog') }}</span>
                    <h2 class="font-heading font-800 text-3xl sm:text-4xl mt-2">{{ t('guest.welcome.blog.title') }}</h2>
                </div>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    <Link
                        v-for="(card, index) in blogCards"
                        :key="card[3]"
                        :href="safeRoute('guest.blog.index', '/blog')"
                        data-reveal
                        :data-reveal-delay="index * 90"
                        :class="card[1] === 'air-blue' ? 'hover:border-air-blue/40' : card[1] === 'air-green' ? 'hover:border-air-green/40' : 'hover:border-air-orange/40'"
                        class="grad-card interactive-card block rounded-2xl overflow-hidden group transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-air-blue"
                    >
                        <div class="relative h-48 overflow-hidden">
                            <img
                                :src="card[5]"
                                :alt="t(card[3])"
                                width="2048"
                                height="1152"
                                loading="lazy"
                                decoding="async"
                                class="h-full w-full object-cover transition duration-500 group-hover:scale-105"
                            >
                            <div class="absolute inset-0 bg-gradient-to-t from-slate-950/65 via-transparent to-transparent" aria-hidden="true"></div>
                            <span class="absolute bottom-3 start-3 inline-flex items-center gap-1.5 rounded-full bg-slate-950/75 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-white backdrop-blur-md">
                                <i :class="card[0]" aria-hidden="true"></i>
                                {{ t(card[2]) }}
                            </span>
                        </div>
                        <div class="p-5">
                            <h3 :class="card[1] === 'air-blue' ? 'group-hover:text-readable-accent' : card[1] === 'air-green' ? 'group-hover:text-readable-emerald' : 'group-hover:text-readable-orange'" class="font-heading font-700 text-base mb-2 transition">{{ t(card[3]) }}</h3>
                            <p class="text-xs sm:text-sm text-secondary leading-relaxed">{{ t(card[4]) }}</p>
                        </div>
                    </Link>
                </div>
            </div>
        </section>

        <!-- FAQ -->
        <section id="faq" class="py-16 sm:py-24 px-4 border-t border-border/60">
            <div class="max-w-3xl mx-auto">
                <div class="text-center mb-10" data-reveal>
                    <span class="text-readable-accent text-xs sm:text-sm font-semibold uppercase tracking-wider">{{ t('guest.welcome.faq.eyebrow') }}</span>
                    <h2 class="font-heading font-800 text-2xl sm:text-3xl mt-2">{{ t('guest.welcome.faq.title') }}</h2>
                    <p class="text-secondary mt-3 text-sm sm:text-base">{{ t('guest.welcome.faq.subtitle') }}</p>
                </div>
                <div class="space-y-3">
                    <details
                        v-for="(faq, index) in faqItems"
                        :key="faq.question"
                        data-reveal
                        :data-reveal-delay="index * 60"
                        class="grad-card rounded-2xl p-4 sm:p-5 transition hover:border-air-blue/40"
                    >
                        <summary class="cursor-pointer list-none text-sm sm:text-base font-heading font-600 text-primary flex justify-between items-center">
                            {{ faq.question }}
                            <span aria-hidden="true" class="ms-4 text-sm font-bold text-readable-emerald transition-transform duration-200">+</span>
                        </summary>
                        <p class="text-sm text-secondary mt-3 leading-relaxed">{{ faq.answer }}</p>
                    </details>
                </div>
            </div>
        </section>

        <!-- KONTAKT -->
        <section
            id="kontakt"
            class="py-16 sm:py-24 px-4 border-t border-border/60"
            style="background: radial-gradient(ellipse 60% 50% at 50% 0%, color-mix(in srgb, var(--accent) 10%, transparent) 0%, transparent 55%);"
        >
            <div class="max-w-3xl mx-auto" data-reveal>
                <div class="text-center mb-10">
                    <span class="text-readable-accent text-sm font-semibold uppercase tracking-wider">{{ t('guest.nav.contact') }}</span>
                    <h2 class="font-heading font-800 text-3xl sm:text-4xl mt-2">{{ t('guest.welcome.contact.title') }}</h2>
                    <p class="text-secondary mt-3">{{ t('guest.welcome.contact.subtitle') }}</p>
                </div>
                <h3 id="kontakt-form-title" class="font-heading font-700 text-lg sm:text-xl text-primary mb-2">
                    {{ t('guest.welcome.contact.form_title') }}
                </h3>
                <p id="kontakt-form-hinweis" class="text-xs text-secondary mb-3">
                    {{ t('guest.welcome.contact.form_hint') }}
                </p>
                <form
                    novalidate
                    data-feedback-success="silent"
                    @submit.prevent="submitForm"
                    class="grad-card rounded-2xl p-6 sm:p-8 space-y-5"
                    aria-labelledby="kontakt-form-title"
                    aria-describedby="kontakt-form-hinweis"
                >
                    <div class="grid sm:grid-cols-2 gap-5">
                        <div>
                            <label for="cf-name" class="block text-sm font-medium text-primary mb-1.5">{{ t('guest.welcome.contact.name_label') }}</label>
                            <input
                                id="cf-name"
                                v-model="form.name"
                                name="name"
                                autocomplete="name"
                                required
                                maxlength="100"
                                :aria-invalid="Boolean(form.errors.name)"
                                :aria-describedby="form.errors.name ? 'cf-name-help cf-name-error' : 'cf-name-help'"
                                type="text"
                                ref="nameInputRef"
                                :placeholder="t('guest.welcome.contact.name_placeholder')"
                                @input="clearFieldError('name')"
                                :class="form.errors.name ? 'border-red-500/80' : 'border-border'"
                                class="w-full bg-inputBg border rounded-xl px-4 py-3 text-sm text-primary placeholder:text-secondary focus:border-buttonPrimary transition"
                            >
                            <p id="cf-name-help" class="sr-only text-secondary text-xs mt-1">{{ t('guest.welcome.contact.name_help') }}</p>
                            <p v-if="form.errors.name" id="cf-name-error" role="alert" class="mt-1.5 text-xs font-medium text-readable-red">
                                {{ form.errors.name }}
                            </p>
                        </div>
                        <div>
                            <label for="cf-email" class="block text-sm font-medium text-primary mb-1.5">{{ t('guest.welcome.contact.email_label') }}</label>
                            <input
                                id="cf-email"
                                v-model="form.email"
                                name="email"
                                autocomplete="email"
                                required
                                maxlength="150"
                                :aria-invalid="Boolean(form.errors.email)"
                                :aria-describedby="form.errors.email ? 'cf-email-help cf-email-error' : 'cf-email-help'"
                                type="email"
                                ref="emailInputRef"
                                @input="clearFieldError('email')"
                                :placeholder="t('guest.welcome.contact.email_placeholder')"
                                :class="form.errors.email ? 'border-red-500/80' : 'border-border'"
                                class="w-full bg-inputBg border rounded-xl px-4 py-3 text-sm text-primary placeholder:text-secondary focus:border-buttonPrimary transition"
                            >
                            <p id="cf-email-help" class="sr-only text-secondary text-xs mt-1">{{ t('guest.welcome.contact.email_help') }}</p>
                            <p v-if="form.errors.email" id="cf-email-error" role="alert" class="mt-1.5 text-xs font-medium text-readable-red">
                                {{ form.errors.email }}
                            </p>
                        </div>
                    </div>
                    <div>
                        <label for="cf-msg" class="block text-sm font-medium text-primary mb-1.5">{{ t('guest.welcome.contact.message_label') }}</label>
                        <textarea
                            id="cf-msg"
                            v-model="form.message"
                            name="message"
                            required
                            rows="4"
                            maxlength="2000"
                            :aria-invalid="Boolean(form.errors.message)"
                            :aria-describedby="form.errors.message ? 'cf-msg-help cf-msg-error' : 'cf-msg-help'"
                            :placeholder="t('guest.welcome.contact.message_placeholder')"
                            ref="messageInputRef"
                            @input="clearFieldError('message')"
                            :class="form.errors.message ? 'border-red-500/80' : 'border-border'"
                            class="w-full bg-inputBg border rounded-xl px-4 py-3 text-sm text-primary placeholder:text-secondary focus:border-buttonPrimary transition resize-none"
                        ></textarea>
                        <p id="cf-msg-help" class="sr-only text-secondary text-xs mt-1">{{ t('guest.welcome.contact.message_help') }}</p>
                        <p v-if="form.errors.message" id="cf-msg-error" role="alert" class="mt-1.5 text-xs font-medium text-readable-red">
                            {{ form.errors.message }}
                        </p>
                    </div>
                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full bg-air-blue hover:bg-blue-600 disabled:opacity-50 disabled:cursor-not-allowed text-on-accent font-bold py-3.5 rounded-full transition hover:text-white"
                    >
                        <span v-if="form.processing">{{ t('guest.welcome.contact.sending') }}</span>
                        <span v-else>{{ t('guest.welcome.contact.submit') }}</span>
                    </button>
                    <div v-show="formSuccess" role="status" aria-live="polite" class="text-center text-readable-emerald text-sm font-medium py-2">
                        {{ t('guest.welcome.contact.success') }}
                    </div>
                </form>

                <!-- Quick Section Jump Links -->
                <div class="mt-8 flex justify-center gap-4">
                    <button
                        type="button"
                        @click="scrollTo('blog')"
                        :aria-label="t('guest.welcome.contact.social.blog_aria')"
                        class="w-10 h-10 rounded-full bg-card border border-border flex items-center justify-center text-secondary hover:text-primary hover:border-air-blue/50 transition"
                    >
                        <i class="las la-newspaper" aria-hidden="true"></i>
                        <span class="sr-only">{{ t('guest.welcome.contact.social.blog') }}</span>
                    </button>
                    <button
                        type="button"
                        @click="scrollTo('funktionen')"
                        :aria-label="t('guest.welcome.contact.social.features_aria')"
                        class="w-10 h-10 rounded-full bg-card border border-border flex items-center justify-center text-secondary hover:text-primary hover:border-air-blue/50 transition"
                    >
                        <i class="las la-layer-group" aria-hidden="true"></i>
                        <span class="sr-only">{{ t('guest.welcome.contact.social.features') }}</span>
                    </button>
                    <button
                        type="button"
                        @click="scrollTo('ueber')"
                        :aria-label="t('guest.welcome.contact.social.about_aria')"
                        class="w-10 h-10 rounded-full bg-card border border-border flex items-center justify-center text-secondary hover:text-primary hover:border-air-blue/50 transition"
                    >
                        <i class="las la-info-circle" aria-hidden="true"></i>
                        <span class="sr-only">{{ t('guest.welcome.contact.social.about') }}</span>
                    </button>
                    <button
                        type="button"
                        @click="scrollTo('hero')"
                        :aria-label="t('guest.welcome.contact.social.contact_aria')"
                        class="w-10 h-10 rounded-full bg-card border border-border flex items-center justify-center text-secondary hover:text-primary hover:border-air-blue/50 transition"
                    >
                        <i class="las la-arrow-up" aria-hidden="true"></i>
                        <span class="sr-only">{{ t('guest.welcome.contact.social.contact') }}</span>
                    </button>
                </div>
            </div>
        </section>

        <!-- CTA BANNER -->
        <section class="py-16 px-4 border-t border-border/60">
            <div
                data-reveal
                class="cta-banner max-w-5xl mx-auto relative overflow-hidden text-center rounded-3xl border border-border p-10 sm:p-14 shadow-xl"
            >
                <img
                    src="/img/landing/hero-stadium.webp"
                    alt=""
                    width="2048"
                    height="1152"
                    loading="lazy"
                    decoding="async"
                    aria-hidden="true"
                    class="cta-banner__bg"
                >
                <div class="cta-banner__scrim" aria-hidden="true"></div>
                <div class="relative z-10">
                    <h2 class="font-heading font-800 text-3xl sm:text-4xl text-primary">{{ t('guest.welcome.cta.title') }}</h2>
                    <p class="text-secondary mt-3 max-w-lg mx-auto">{{ t('guest.welcome.cta.subtitle') }}</p>
                    <div class="mt-8 flex flex-col sm:flex-row gap-3 justify-center">
                        <a
                            :href="heroPrimaryCta"
                            @click="onBannerPrimaryCtaClick"
                            class="bg-air-blue hover:bg-blue-600 glow-blue text-on-accent font-bold px-8 py-3.5 rounded-full transition hover:text-white hover:-translate-y-0.5"
                        >
                            {{ heroCopy.primaryCta }}
                        </a>
                        <button
                            type="button"
                            @click="onBannerSecondaryCtaClick"
                            class="border border-border bg-card/90 backdrop-blur text-primary shadow-sm hover:border-air-blue/50 hover:bg-muted font-semibold px-8 py-3.5 rounded-full transition hover:-translate-y-0.5"
                        >
                            {{ heroCopy.secondaryCta }}
                        </button>
                    </div>
                </div>
            </div>
        </section>

        </main>

        <!-- FOOTER -->
        <div class="pb-20 sm:pb-0">
            <Footer />
        </div>

        <!-- STICKY MOBILE CTA BAR -->
        <Transition name="audience-fade">
            <div
                v-if="scrollProgress > 0.08"
                class="sm:hidden fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 backdrop-blur-md px-4 py-3 shadow-lg"
            >
                <a
                    :href="heroPrimaryCta"
                    @click="onBannerPrimaryCtaClick"
                    class="flex w-full min-h-11 items-center justify-center gap-2 rounded-full bg-air-blue px-6 py-2.5 text-sm font-bold text-on-accent shadow-sm transition hover:bg-blue-600 hover:text-white"
                >
                    {{ heroPrimaryCtaLabel }}
                    <i class="las la-arrow-right" aria-hidden="true"></i>
                </a>
            </div>
        </Transition>
    </div>
</template>

<style scoped>
/* Scroll Progress Bar */
.scroll-progress-track {
    position: fixed;
    inset-inline: 0;
    top: 0;
    height: 3px;
    z-index: 60;
    pointer-events: none;
    background: transparent;
}

.scroll-progress-bar {
    height: 100%;
    width: 100%;
    transform-origin: left center;
    background: linear-gradient(90deg, var(--accent, #0ea5e9), var(--accent-2, #10b981), var(--accent-3, #f97316));
    will-change: transform;
}

:global(html[dir="rtl"]) .scroll-progress-bar {
    transform-origin: right center;
}

/* Theme-Aware Hero Stage */
.landing-hero {
    overflow: hidden;
    background: var(--bg);
}

.landing-hero__media {
    position: absolute;
    inset: -48px 0;
    z-index: -1;
    overflow: hidden;
    transform: translate3d(0, var(--parallax-y, 0px), 0);
    will-change: transform;
}

.landing-hero__bg-image {
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center 45%;
    opacity: 0.36;
    animation: heroKenBurns 26s ease-in-out infinite alternate;
    will-change: transform;
}

.landing-hero__scrim {
    position: absolute;
    inset: 0;
    background:
        linear-gradient(105deg, color-mix(in srgb, var(--bg) 96%, transparent) 0%, color-mix(in srgb, var(--bg) 88%, transparent) 48%, color-mix(in srgb, var(--bg) 62%, transparent) 100%),
        linear-gradient(180deg, color-mix(in srgb, var(--bg) 45%, transparent) 0%, transparent 35%, var(--bg) 100%);
}

:global(html[dir="rtl"]) .landing-hero__scrim {
    background:
        linear-gradient(255deg, color-mix(in srgb, var(--bg) 96%, transparent) 0%, color-mix(in srgb, var(--bg) 88%, transparent) 48%, color-mix(in srgb, var(--bg) 62%, transparent) 100%),
        linear-gradient(180deg, color-mix(in srgb, var(--bg) 45%, transparent) 0%, transparent 35%, var(--bg) 100%);
}

.landing-hero__orb {
    position: absolute;
    border-radius: 9999px;
    filter: blur(80px);
    opacity: 0.24;
    pointer-events: none;
}

.landing-hero__orb--blue {
    width: 34rem;
    height: 34rem;
    top: -8rem;
    inset-inline-start: -8rem;
    background: var(--accent, #0ea5e9);
}

.landing-hero__orb--green {
    width: 28rem;
    height: 28rem;
    bottom: -6rem;
    inset-inline-end: -6rem;
    background: var(--accent-2, #10b981);
}

.landing-hero__copy {
    max-width: 700px;
}

.hero-gradient-text {
    background: linear-gradient(110deg, var(--accent, #0ea5e9) 0%, var(--accent-2, #10b981) 60%, var(--accent-3, #f97316) 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.audience-pill {
    display: inline-flex;
    align-items: center;
    border: 1px solid color-mix(in srgb, var(--border) 85%, transparent);
    border-radius: 9999px;
    background: color-mix(in srgb, var(--card) 86%, transparent);
    color: var(--primary);
    font-size: 0.85rem;
    font-weight: 600;
    padding: 0.45rem 0.9rem;
    backdrop-filter: blur(10px);
    transition: transform 0.2s ease, border-color 0.2s ease, background-color 0.2s ease;
}

.audience-pill:hover {
    transform: translateY(-2px);
    border-color: var(--accent, #0ea5e9);
}

/* Hero Visual Card */
.hero-visual-stage {
    position: relative;
    overflow: hidden;
    padding: 1rem;
    border-radius: 1.75rem;
}

.hero-visual-photo-wrap {
    position: relative;
    border-radius: 1.15rem;
    overflow: hidden;
    aspect-ratio: 16 / 10;
}

.hero-visual-photo {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.7s cubic-bezier(0.22, 1, 0.36, 1);
}

.hero-visual-stage:hover .hero-visual-photo {
    transform: scale(1.04);
}

.hero-visual-photo-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(15, 23, 42, 0.35) 0%, transparent 45%, rgba(15, 23, 42, 0.45) 100%);
}

.hero-visual-topbar {
    position: absolute;
    top: 0.75rem;
    inset-inline: 0.75rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

/* Audience Spotlight Banner */
.audience-spotlight__img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center 35%;
    transition: transform 0.7s cubic-bezier(0.22, 1, 0.36, 1);
}

.audience-spotlight:hover .audience-spotlight__img {
    transform: scale(1.03);
}

.audience-fade-enter-active,
.audience-fade-leave-active {
    transition: opacity 0.32s ease, transform 0.38s cubic-bezier(0.22, 1, 0.36, 1);
}

.audience-fade-enter-from {
    opacity: 0;
    transform: translateY(10px) scale(0.99);
}

.audience-fade-leave-to {
    opacity: 0;
    transform: translateY(-6px) scale(0.99);
}

/* Sports Gallery Ribbon */
.sport-gallery-card {
    aspect-ratio: 16 / 10;
}

.sport-gallery-card__img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.6s cubic-bezier(0.22, 1, 0.36, 1);
}

.sport-gallery-card:hover .sport-gallery-card__img {
    transform: scale(1.06);
}

/* Interactive Cards */
.interactive-card {
    transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1), border-color 0.25s ease, box-shadow 0.32s ease;
}

.interactive-card:hover {
    transform: translateY(-4px);
}

/* CTA Banner */
.cta-banner {
    background: var(--card);
}

.cta-banner__bg {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    opacity: 0.24;
}

.cta-banner__scrim {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--bg) 86%, var(--accent) 14%),
        color-mix(in srgb, var(--bg) 82%, var(--accent-2) 12%),
        color-mix(in srgb, var(--bg) 88%, var(--accent-3) 10%)
    );
}

/* Smooth Scroll Reveal System */
@media (prefers-reduced-motion: no-preference) {
    .reveal-ready [data-reveal] {
        opacity: 0;
        transform: translate3d(0, 28px, 0);
        transition:
            opacity 0.72s cubic-bezier(0.22, 1, 0.36, 1) var(--reveal-delay, 0ms),
            transform 0.78s cubic-bezier(0.22, 1, 0.36, 1) var(--reveal-delay, 0ms);
        will-change: opacity, transform;
    }

    .reveal-ready [data-reveal].is-visible {
        opacity: 1;
        transform: translate3d(0, 0, 0);
    }
}

/* Ambient Motion */
@keyframes heroKenBurns {
    0% {
        transform: scale(1) translate3d(0, 0, 0);
    }
    100% {
        transform: scale(1.08) translate3d(-1.5%, -1%, 0);
    }
}

@keyframes floatLoop {
    0%,
    100% {
        transform: translateY(0px);
    }
    50% {
        transform: translateY(-8px);
    }
}

.float-loop {
    animation: floatLoop 7s ease-in-out infinite;
}

/* Pause / Reduced Motion Overrides */
.motion-paused .landing-hero__bg-image,
.motion-paused .float-loop,
.motion-paused .card-item {
    animation: none !important;
}

.motion-paused .landing-hero__media {
    transform: none !important;
}

.motion-paused [data-reveal] {
    opacity: 1 !important;
    transform: none !important;
    transition: none !important;
}

details[open] summary span {
    transform: rotate(45deg);
}

details summary::-webkit-details-marker {
    display: none;
}

details summary {
    list-style: none;
}

.no-scrollbar {
    scrollbar-width: none;
    -ms-overflow-style: none;
}

.no-scrollbar::-webkit-scrollbar {
    display: none;
}

@media (max-width: 639px) {
    .audience-pill {
        font-size: 0.78rem;
        padding: 0.38rem 0.72rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .landing-hero__bg-image,
    .float-loop {
        animation: none;
    }

    .landing-hero__media {
        transform: none;
    }
}
</style>
