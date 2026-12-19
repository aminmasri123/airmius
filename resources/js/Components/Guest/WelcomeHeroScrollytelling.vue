<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    heroCopy: {
        type: Object,
        required: true,
    },
    heroPrimaryCta: {
        type: String,
        required: true,
    },
    heroPrimaryCtaLabel: {
        type: String,
        required: true,
    },
    heroTrustItems: {
        type: Array,
        default: () => [],
    },
    tabs: {
        type: Array,
        default: () => [],
    },
    activeTab: {
        type: String,
        default: 'sportler',
    },
    audienceMedia: {
        type: Object,
        required: true,
    },
    mockupCards: {
        type: Array,
        default: () => [],
    },
    mockupStats: {
        type: Array,
        default: () => [],
    },
    motionEnabled: {
        type: Boolean,
        default: true,
    },
    motionPaused: {
        type: Boolean,
        default: false,
    },
})

const emit = defineEmits([
    'toggle-motion',
    'primary-cta-click',
    'secondary-cta-click',
    'select-tab',
    'jump-to-benefits',
])

const { t } = useI18n()

const trackRef = ref(null)
const progress = ref(0)
const stagePinState = ref('before') // 'before' | 'pinned' | 'after'
let rafId = null

const clamp = (val, min = 0, max = 1) => Math.min(max, Math.max(min, val))
const range = (val, start, end) => {
    if (end <= start) return val >= end ? 1 : 0
    return clamp((val - start) / (end - start), 0, 1)
}
const smoothstep = (x) => x * x * (3 - 2 * x)

const isInteractiveScroll = computed(() => props.motionEnabled && !props.motionPaused)

const updateProgress = () => {
    rafId = null
    if (!trackRef.value || typeof window === 'undefined') return
    if (!isInteractiveScroll.value) {
        progress.value = 0
        return
    }

    const rect = trackRef.value.getBoundingClientRect()
    const vh = window.innerHeight || 1
    const totalScrollable = Math.max(1, rect.height - vh)
    const scrolled = -rect.top
    progress.value = clamp(scrolled / totalScrollable, 0, 1)

    if (rect.top >= 0) {
        stagePinState.value = 'before'
    } else if (rect.bottom <= vh) {
        stagePinState.value = 'after'
    } else {
        stagePinState.value = 'pinned'
    }
}

const onScroll = () => {
    if (rafId !== null) return
    rafId = window.requestAnimationFrame(updateProgress)
}

onMounted(() => {
    updateProgress()
    window.addEventListener('scroll', onScroll, { passive: true })
    window.addEventListener('resize', onScroll, { passive: true })
})

onBeforeUnmount(() => {
    if (rafId !== null) {
        window.cancelAnimationFrame(rafId)
    }
    window.removeEventListener('scroll', onScroll)
    window.removeEventListener('resize', onScroll)
})

const stagePositionClass = computed(() => {
    if (!isInteractiveScroll.value) {
        return 'relative py-20 sm:py-28'
    }
    if (stagePinState.value === 'pinned') {
        return 'fixed inset-x-0 top-0 h-[100dvh] z-20'
    }
    if (stagePinState.value === 'after') {
        return 'absolute inset-x-0 bottom-0 h-[100dvh]'
    }
    return 'absolute inset-x-0 top-0 h-[100dvh]'
})

const activePhaseIndex = computed(() => {
    if (progress.value < 0.34) return 0
    if (progress.value < 0.68) return 1
    return 2
})

// Background cinematic zoom & parallax
const bgStyle = computed(() => {
    if (!isInteractiveScroll.value) return {}
    const p = progress.value
    const scale = 1.04 + p * 0.14
    const translateY = p * -32
    return {
        transform: `translate3d(0, ${translateY.toFixed(1)}px, 0) scale(${scale.toFixed(3)})`,
    }
})

// Phase 1: Intro Hero (0.00 -> 0.36)
const phase1Style = computed(() => {
    if (!isInteractiveScroll.value) return {}
    const fadeOut = smoothstep(range(progress.value, 0.16, 0.36))
    const opacity = 1 - fadeOut
    const translateY = fadeOut * -44
    const scale = 1 - fadeOut * 0.05
    return {
        opacity: opacity.toFixed(3),
        transform: `translate3d(0, ${translateY.toFixed(1)}px, 0) scale(${scale.toFixed(3)})`,
        pointerEvents: opacity > 0.15 ? 'auto' : 'none',
    }
})

// Phase 2: 3D Smartphone Showcase (0.28 -> 0.72)
const phase2Style = computed(() => {
    if (!isInteractiveScroll.value) return {}
    const enter = smoothstep(range(progress.value, 0.26, 0.44))
    const exit = smoothstep(range(progress.value, 0.60, 0.74))
    const opacity = enter * (1 - exit)
    const translateY = (1 - enter) * 64 - exit * 48
    return {
        opacity: opacity.toFixed(3),
        transform: `translate3d(0, ${translateY.toFixed(1)}px, 0)`,
        pointerEvents: opacity > 0.15 ? 'auto' : 'none',
    }
})

// 3D Phone tilt that straightens as you scroll through Phase 2
const phone3dStyle = computed(() => {
    if (!isInteractiveScroll.value) return {}
    const enter = smoothstep(range(progress.value, 0.26, 0.50))
    const exit = smoothstep(range(progress.value, 0.58, 0.74))
    const rotateX = (1 - enter) * 22 - exit * 10
    const rotateY = (1 - enter) * -14 + exit * 8
    const scale = 0.88 + enter * 0.12 - exit * 0.06
    return {
        transform: `perspective(1200px) rotateX(${rotateX.toFixed(1)}deg) rotateY(${rotateY.toFixed(1)}deg) scale(${scale.toFixed(3)})`,
    }
})

// Phase 3: Interactive Audience Spotlight (0.64 -> 1.00)
const phase3Style = computed(() => {
    if (!isInteractiveScroll.value) return {}
    const enter = smoothstep(range(progress.value, 0.64, 0.82))
    const translateY = (1 - enter) * 56
    const scale = 0.94 + enter * 0.06
    return {
        opacity: enter.toFixed(3),
        transform: `translate3d(0, ${translateY.toFixed(1)}px, 0) scale(${scale.toFixed(3)})`,
        pointerEvents: enter > 0.15 ? 'auto' : 'none',
    }
})

const currentAudience = computed(() => {
    return props.audienceMedia[props.activeTab] || props.audienceMedia.sportler || {
        image: '/img/landing/runner-focus.webp',
        accentClass: 'from-air-blue/80 via-air-blue/25 to-transparent',
        badgeClass: 'bg-air-blue text-on-accent',
        icon: 'las la-running',
    }
})

const currentTabLabel = computed(() => {
    const found = props.tabs.find((item) => item.key === props.activeTab)
    return found ? t(found.labelKey) : ''
})

const currentTabDescription = computed(() => {
    const found = props.tabs.find((item) => item.key === props.activeTab)
    return found?.descriptionKey ? t(found.descriptionKey) : props.heroCopy.subtitle
})

const handleTabClick = (key) => {
    emit('select-tab', key)
}

const handleExploreRole = () => {
    emit('jump-to-benefits', props.activeTab)
}
</script>

<template>
    <section
        id="hero"
        ref="trackRef"
        class="scrolly-hero relative isolate bg-[#060c18] text-white"
        :class="isInteractiveScroll ? 'scrolly-hero--interactive' : 'scrolly-hero--static'"
    >
        <!-- STICKY CINEMA STAGE -->
        <div
            :class="[
                'scrolly-hero__stage w-full overflow-hidden',
                stagePositionClass,
            ]"
        >
            <!-- CINEMATIC BACKGROUND -->
            <div class="absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
                <img
                    src="/img/landing/hero-stadium.webp"
                    alt=""
                    width="2048"
                    height="1152"
                    fetchpriority="high"
                    decoding="async"
                    class="h-full w-full object-cover object-center opacity-50 transition-transform duration-100 ease-out will-change-transform"
                    :style="bgStyle"
                >
                <div class="absolute inset-0 bg-gradient-to-b from-[#060c18]/85 via-[#071124]/70 to-[#060c18]"></div>
                <div class="scrolly-hero__orb scrolly-hero__orb--blue"></div>
                <div class="scrolly-hero__orb scrolly-hero__orb--green"></div>
                <div class="scrolly-hero__grid"></div>
            </div>

            <!-- TOP BAR: Motion Toggle & Phase Indicator -->
            <div
                v-if="isInteractiveScroll"
                class="pointer-events-none absolute inset-x-0 top-16 sm:top-20 z-30 mx-auto flex max-w-7xl items-center justify-between px-4 sm:px-6"
            >
                <div class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-slate-950/60 px-3 py-1.5 backdrop-blur-md">
                    <span
                        v-for="idx in 3"
                        :key="idx"
                        class="h-1.5 rounded-full transition-all duration-300"
                        :class="activePhaseIndex === idx - 1 ? 'w-6 bg-air-blue' : 'w-1.5 bg-white/30'"
                    ></span>
                </div>

                <button
                    v-if="motionEnabled"
                    type="button"
                    class="pointer-events-auto inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-slate-950/60 px-3 py-1.5 text-xs font-medium text-white/80 backdrop-blur-md transition hover:border-air-blue/60 hover:text-white"
                    :aria-pressed="motionPaused"
                    @click="emit('toggle-motion')"
                >
                    <i :class="['las', motionPaused ? 'la-play' : 'la-pause']" aria-hidden="true"></i>
                    <span class="sr-only">{{ motionPaused ? 'Play' : 'Pause' }}</span>
                </button>
            </div>

            <!-- STAGE CONTAINER -->
            <div
                :class="[
                    'relative z-10 mx-auto max-w-7xl px-4 sm:px-6',
                    isInteractiveScroll ? 'h-full' : 'space-y-16',
                ]"
            >
                <!-- PHASE 1: KINO-EINSTIEG (ABOVE THE FOLD) -->
                <div
                    :class="[
                        'flex flex-col items-center justify-center text-center',
                        isInteractiveScroll ? 'absolute inset-0 px-4 pt-20 pb-14 will-change-transform' : '',
                    ]"
                    :style="phase1Style"
                >
                    <div class="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/10 px-4 py-1.5 text-xs font-semibold text-emerald-300 backdrop-blur-md shadow-lg shadow-emerald-950/30">
                        <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        {{ heroCopy.badge }}
                    </div>

                    <h1
                        id="hero-title"
                        class="mt-5 font-heading font-900 text-4xl sm:text-6xl lg:text-7xl leading-[1.05] tracking-tight text-white max-w-4xl"
                    >
                        {{ heroCopy.title }}
                        <span class="block mt-1 bg-gradient-to-r from-sky-400 via-emerald-300 to-amber-300 bg-clip-text text-transparent">
                            {{ heroCopy.highlight }}
                        </span>
                    </h1>

                    <p
                        id="hero-subtitle"
                        class="mt-4 sm:mt-6 text-slate-300 text-base sm:text-xl max-w-2xl leading-relaxed"
                    >
                        {{ heroCopy.subtitle }}
                    </p>

                    <!-- CTAs -->
                    <div class="mt-7 sm:mt-9 flex w-full max-w-md sm:max-w-none flex-col sm:flex-row items-center justify-center gap-3">
                        <a
                            :href="heroPrimaryCta"
                            :aria-label="heroPrimaryCtaLabel"
                            @click="emit('primary-cta-click')"
                            class="w-full sm:w-auto rounded-full bg-air-blue px-8 py-3.5 text-center font-bold text-white shadow-lg shadow-sky-500/30 transition hover:bg-sky-400 hover:-translate-y-0.5"
                        >
                            {{ heroPrimaryCtaLabel }}
                        </a>
                        <button
                            type="button"
                            @click="emit('secondary-cta-click')"
                            class="w-full sm:w-auto rounded-full border border-white/20 bg-slate-900/75 px-8 py-3.5 text-center font-semibold text-white backdrop-blur-md transition hover:border-white/40 hover:bg-slate-800/85 hover:-translate-y-0.5"
                        >
                            {{ heroCopy.secondaryCta }}
                        </button>
                    </div>

                    <!-- Trust Strip -->
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs sm:text-sm text-slate-300/90">
                        <span v-for="item in heroTrustItems" :key="item.key" class="inline-flex items-center gap-1.5">
                            <i class="las la-check-circle text-emerald-400" aria-hidden="true"></i>
                            {{ t(item.titleKey) }}
                        </span>
                    </div>

                    <!-- Scroll Cue -->
                    <div
                        v-if="isInteractiveScroll"
                        class="mt-8 sm:mt-10 flex flex-col items-center gap-1.5 text-[11px] font-medium uppercase tracking-[0.2em] text-slate-400"
                        aria-hidden="true"
                    >
                        <span>{{ t('guest.welcome.hero.scroll_cue') }}</span>
                        <span class="flex h-7 w-4 items-start justify-center rounded-full border border-white/25 p-1">
                            <span class="h-1.5 w-1 rounded-full bg-sky-400 animate-bounce"></span>
                        </span>
                    </div>
                </div>

                <!-- PHASE 2: 3D SMARTPHONE SHOWCASE & LIVE CARDS -->
                <div
                    :class="[
                        'flex items-center justify-center',
                        isInteractiveScroll ? 'absolute inset-0 px-4 pt-20 pb-10 will-change-transform' : '',
                    ]"
                    :style="phase2Style"
                >
                    <div class="grid w-full max-w-5xl grid-cols-1 lg:grid-cols-12 items-center gap-6 lg:gap-10">
                        <!-- Narrative Column -->
                        <div class="lg:col-span-5 text-center lg:text-start">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-sky-400/30 bg-sky-500/15 px-3 py-1 text-[11px] font-semibold uppercase tracking-wider text-sky-300">
                                <span class="h-1.5 w-1.5 rounded-full bg-sky-400"></span>
                                Airmius Live
                            </span>
                            <h2 class="mt-3 font-heading font-800 text-2xl sm:text-4xl leading-tight text-white">
                                {{ heroCopy.highlight }}
                            </h2>
                            <p class="mt-2.5 text-sm sm:text-base text-slate-300 max-w-md mx-auto lg:mx-0">
                                {{ heroCopy.subtitle }}
                            </p>

                            <!-- Live Stats -->
                            <div class="mt-5 grid grid-cols-3 gap-2 max-w-sm mx-auto lg:mx-0">
                                <div
                                    v-for="(stat, idx) in mockupStats"
                                    :key="stat.key"
                                    class="rounded-2xl border border-white/15 bg-slate-900/80 p-2.5 text-center backdrop-blur-md shadow-lg shadow-black/30"
                                >
                                    <div
                                        :class="[
                                            'text-lg sm:text-2xl font-heading font-800',
                                            idx === 0 ? 'text-sky-400' : idx === 1 ? 'text-emerald-400' : 'text-amber-300',
                                        ]"
                                    >
                                        {{ stat.value }}
                                    </div>
                                    <div class="text-[10px] sm:text-xs text-slate-300 truncate">{{ t(stat.labelKey) }}</div>
                                </div>
                            </div>
                        </div>

                        <!-- 3D Smartphone Mockup -->
                        <div class="lg:col-span-7 flex justify-center">
                            <div
                                class="scrolly-phone relative w-full max-w-[310px] sm:max-w-[360px] rounded-[2.25rem] border border-white/20 bg-slate-950/90 p-3 shadow-2xl shadow-sky-950/60 backdrop-blur-xl will-change-transform"
                                :style="phone3dStyle"
                            >
                                <!-- Phone Notch / Top Bar -->
                                <div class="mx-auto mb-2.5 h-1.5 w-16 rounded-full bg-white/20" aria-hidden="true"></div>

                                <!-- Phone Screen Photo -->
                                <div class="relative overflow-hidden rounded-2xl border border-white/10">
                                    <img
                                        src="/img/landing/team-training.webp"
                                        :alt="heroCopy.highlight"
                                        width="2048"
                                        height="1152"
                                        decoding="async"
                                        class="h-32 sm:h-40 w-full object-cover"
                                    >
                                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/20 to-transparent" aria-hidden="true"></div>
                                    <div class="absolute top-2.5 left-2.5 right-2.5 flex items-center justify-between">
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-950/75 px-2.5 py-1 text-[10px] font-semibold text-white backdrop-blur-md">
                                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                                            Airmius App
                                        </span>
                                        <span class="rounded-full bg-white/15 px-2 py-0.5 text-[10px] font-medium text-white backdrop-blur-md">
                                            Live
                                        </span>
                                    </div>
                                </div>

                                <!-- Live Activity Cards inside Phone -->
                                <div class="mt-3 space-y-2">
                                    <div
                                        v-for="(card, index) in mockupCards.slice(0, 3)"
                                        :key="card.key"
                                        class="flex items-center gap-2.5 rounded-xl border border-white/10 bg-white/[0.06] p-2.5 backdrop-blur-md"
                                        :class="index === 2 ? 'hidden sm:flex' : 'flex'"
                                    >
                                        <div :class="card.iconBgClass" class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg">
                                            <i :class="[card.icon, card.iconTextClass, 'text-base']" aria-hidden="true"></i>
                                        </div>
                                        <div class="min-w-0 text-start">
                                            <div class="text-[11px] text-slate-400 truncate">{{ t(card.titleKey) }}</div>
                                            <div class="text-xs sm:text-sm font-semibold text-white truncate">{{ t(card.textKey) }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PHASE 3: INTERACTIVE AUDIENCE SPOTLIGHT (4 ROLLEN) -->
                <div
                    :class="[
                        'flex items-center justify-center',
                        isInteractiveScroll ? 'absolute inset-0 px-4 pt-20 pb-10 will-change-transform' : '',
                    ]"
                    :style="phase3Style"
                >
                    <div class="w-full max-w-5xl rounded-3xl border border-white/15 bg-slate-950/75 p-4 sm:p-7 backdrop-blur-xl shadow-2xl shadow-black/50">
                        <!-- Audience Switcher Pills -->
                        <div
                            class="flex flex-wrap items-center justify-center gap-2"
                            role="tablist"
                            :aria-label="t('guest.welcome.hero.audience_label')"
                        >
                            <button
                                v-for="tab in tabs"
                                :key="tab.key"
                                type="button"
                                role="tab"
                                :aria-selected="activeTab === tab.key"
                                @click="handleTabClick(tab.key)"
                                class="rounded-full px-4 py-2 text-xs sm:text-sm font-semibold transition"
                                :class="activeTab === tab.key
                                    ? 'bg-air-blue text-white shadow-lg shadow-sky-500/30'
                                    : 'border border-white/15 bg-slate-900/80 text-slate-300 hover:bg-slate-800/90 hover:text-white'"
                            >
                                {{ t(tab.labelKey) }}
                            </button>
                        </div>

                        <!-- Spotlight Visual + Action -->
                        <div class="mt-5 grid grid-cols-1 md:grid-cols-12 items-center gap-5">
                            <div class="md:col-span-7 relative overflow-hidden rounded-2xl border border-white/10">
                                <img
                                    :src="currentAudience.image"
                                    :alt="currentTabLabel"
                                    width="1280"
                                    height="720"
                                    decoding="async"
                                    class="h-44 sm:h-60 w-full object-cover transition-all duration-500"
                                >
                                <div
                                    class="absolute inset-0 bg-gradient-to-t from-slate-950/85 via-slate-950/20 to-transparent"
                                    aria-hidden="true"
                                ></div>
                                <div class="absolute bottom-3 left-3 inline-flex items-center gap-2 rounded-full bg-slate-950/80 px-3 py-1 text-xs font-semibold text-white backdrop-blur-md">
                                    <i :class="[currentAudience.icon, 'text-sky-400']" aria-hidden="true"></i>
                                    {{ currentTabLabel }}
                                </div>
                            </div>

                            <div class="md:col-span-5 text-center md:text-start">
                                <h3 class="font-heading font-800 text-2xl sm:text-3xl text-white">
                                    {{ currentTabLabel }}
                                </h3>
                                <p class="mt-2 text-sm sm:text-base text-slate-300 leading-relaxed">
                                    {{ currentTabDescription }}
                                </p>
                                <div class="mt-5 flex flex-col sm:flex-row md:flex-col gap-2.5">
                                    <a
                                        :href="heroPrimaryCta"
                                        @click="emit('primary-cta-click')"
                                        class="rounded-full bg-air-blue px-6 py-3 text-center text-sm font-bold text-white shadow-lg shadow-sky-500/25 transition hover:bg-sky-400"
                                    >
                                        {{ heroPrimaryCtaLabel }}
                                    </a>
                                    <button
                                        type="button"
                                        @click="handleExploreRole"
                                        class="rounded-full border border-white/20 bg-slate-900/80 px-6 py-3 text-center text-sm font-semibold text-white transition hover:border-white/40 hover:bg-slate-800/90"
                                    >
                                        {{ heroCopy.secondaryCta }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Smooth bottom fade into light page below -->
            <div
                class="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-bg to-transparent z-20"
                aria-hidden="true"
            ></div>
        </div>
    </section>
</template>

<style scoped>
.scrolly-hero--interactive {
    height: 270vh;
}

@media (min-width: 1024px) {
    .scrolly-hero--interactive {
        height: 260vh;
    }
}

.scrolly-hero__orb {
    position: absolute;
    border-radius: 9999px;
    filter: blur(88px);
    opacity: 0.42;
    pointer-events: none;
}

.scrolly-hero__orb--blue {
    width: 24rem;
    height: 24rem;
    top: -6rem;
    left: -4rem;
    background: radial-gradient(circle, rgba(14, 165, 233, 0.7), transparent 70%);
}

.scrolly-hero__orb--green {
    width: 22rem;
    height: 22rem;
    bottom: -4rem;
    right: -4rem;
    background: radial-gradient(circle, rgba(34, 197, 94, 0.55), transparent 70%);
}

.scrolly-hero__grid {
    position: absolute;
    inset: 0;
    background-image:
        linear-gradient(to right, rgba(255, 255, 255, 0.04) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(255, 255, 255, 0.04) 1px, transparent 1px);
    background-size: 48px 48px;
    mask-image: radial-gradient(circle at 50% 45%, black 30%, transparent 80%);
}

.scrolly-phone {
    box-shadow:
        0 28px 70px -18px rgba(0, 0, 0, 0.8),
        0 0 0 1px rgba(255, 255, 255, 0.08),
        0 0 48px -12px rgba(14, 165, 233, 0.35);
}
</style>
