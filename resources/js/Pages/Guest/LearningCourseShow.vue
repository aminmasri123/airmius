<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch, onMounted, nextTick } from 'vue'
import { roomText } from '@/support/learningRoom'
import Nav from '@/Components/Guest/Nav.vue'
import PublicGuestForm from '@/Components/Guest/PublicGuestForm.vue'
import Subnav from '@/Components/Guest/Subnav.vue'
import Footer from '@/Components/Guest/Footer.vue'
import SeoHead from '@/Components/Guest/SeoHead.vue'
import { useI18n } from 'vue-i18n'
import learningContentLocalization from '@/i18n/learningContentLocalization.json'
import LearningAssessmentAnswers from '@/Components/Learning/LearningAssessmentAnswers.vue'
import LearningAssignmentResponse from '@/Components/Learning/LearningAssignmentResponse.vue'
import {assessmentText} from '@/support/learningAssessment'
import { learningText, resumeLearningLesson } from '@/support/learningExperience'

const props = defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
    course: { type: Object, required: true },
    enrollment: { type: Object, default: null },
    canUseLearningRoom: Boolean,
    leftEnrollmentId: Number,
    accessRevoked: Boolean,
    myReview: { type: Object, default: null },
    translations: { type: Array, default: () => [] },
    seo: { type: Object, default: () => ({}) },
})

const page = usePage()
const { t, locale } = useI18n()
const room = key => roomText(locale.value, key)
const assignmentDrafts = new Map()
const ex = key => learningText(locale.value,key)
const ax=key=>assessmentText(locale.value,key)
const enrolling = ref(false)
const tutorPhotoFailed = ref(false)
const tutorPhotoUrl = computed(() => props.course.tutor?.profile_photo_thumb || props.course.tutor?.profile_photo_url || null)
const localizationCopy = computed(() => learningContentLocalization[locale.value] || learningContentLocalization.de)
const lx = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll(`{${name}}`, String(value)),
    localizationCopy.value[key] || learningContentLocalization.de[key] || key,
)
const allLessons = computed(() => props.course.sections?.flatMap((section) => section.lessons || []) || [])
const inRoom = computed(() => Boolean(props.canUseLearningRoom || props.enrollment) && !props.accessRevoked)
const planOpen = ref(typeof window === 'undefined' || window.matchMedia('(min-width: 1024px)').matches)
const pending = lesson => (lesson.assignments || []).filter(a => !a.submission || a.submission.status === 'needs_revision').length
const available = lesson => !lesson.locked && !lesson.drip_locked
const resume = () => resumeLearningLesson(allLessons.value)
const firstLesson = computed(() => allLessons.value[0] || null)
const selectedLesson = ref((inRoom.value && resume()) || firstLesson.value)
const position = computed(() => allLessons.value.findIndex(l => l.id === selectedLesson.value?.id))
const previous = computed(() => allLessons.value.slice(0, position.value).reverse().find(available))
const following = computed(() => allLessons.value.slice(position.value + 1).find(available))
const drafts = new Map()
const previewLessons = computed(() => allLessons.value.filter(l => l.is_preview && !l.locked && !l.drip_locked))
const openLesson = async lesson => {
    if (!lesson || !available(lesson) || lessonCompleting.value) return
    if (inRoom.value && !window.matchMedia('(min-width: 1024px)').matches) planOpen.value = false
    selectedLesson.value = lesson
    await nextTick()
    const panel = document.getElementById('learning-room')
    panel?.focus({ preventScroll: true })
    panel?.scrollIntoView({ block: 'start' })
}
onMounted(() => {
    const requested = Number(new URLSearchParams(window.location.search).get('lesson'))
    if (window.location.hash === '#learning-room' || requested) {
        openLesson(allLessons.value.find(l=>l.id===requested && !l.locked && !l.drip_locked) || resume())
    }
})
const isAuthed = computed(() => Boolean(page.props.auth?.user))
const canUseLearningRoom = computed(() => props.canUseLearningRoom || (isAuthed.value && (props.enrollment || page.props.auth?.user?.id === props.course.tutor?.id)))
// Drip-locked lessons must stay closed even when the learner already has course access.
// This keeps the web client aligned with the API's access checks and the mobile flow.
const canOpenSelectedLesson = computed(() => (canUseLearningRoom.value || Boolean(selectedLesson.value?.is_preview)) && !selectedLesson.value?.locked && !selectedLesson.value?.drip_locked)
const canTrackSelectedLesson = computed(() => canUseLearningRoom.value && Boolean(props.enrollment) && Boolean(selectedLesson.value))
const isPaidCourse = computed(() => !props.course.is_free)
const completionRequirements = computed(() => {
    const requirements = props.course.completion_requirements
    if (!requirements) return []

    return ['lessons', 'quizzes', 'assignments']
        .map((key) => requirements[key])
        .filter((item) => item && Number(item.total || 0) > 0)
})
const ctaLabel = computed(() => {
    if (props.leftEnrollmentId) return ex('resume')
    if (canUseLearningRoom.value) return t('guest.learning.cta.room')
    if (isPaidCourse.value && props.course.purchase_url) return t('guest.learning.cta.buy')
    if (isPaidCourse.value) return t('guest.learning.cta.paid')
    return t('guest.learning.cta.free')
})

watch(firstLesson, (lesson) => {
    if (!selectedLesson.value && lesson) selectedLesson.value = lesson
})

watch(tutorPhotoUrl, () => {
    tutorPhotoFailed.value = false
})

watch(allLessons, (lessons) => {
    if (!selectedLesson.value) {
        selectedLesson.value = lessons[0] || null
        return
    }

    const freshLesson = lessons.find((lesson) => lesson.id === selectedLesson.value.id)
    selectedLesson.value = freshLesson || resume() || lessons[0] || null
})

const noteForm = useForm({ body: '' })
const commentForm = useForm({ body: '' })
const lessonCompleting = ref(false)
const completionNotice = ref(null)
const completionBadges = ref([])
const quizAnswers = ref({})
const lastProgressSync = ref({})
const reviewForm = useForm({
    rating: props.myReview?.rating || 5,
    body: props.myReview?.body || '',
})

watch(inRoom, active => {
    drafts.clear()
    noteForm.reset().clearErrors()
    commentForm.reset().clearErrors()
    assignmentDrafts.clear()
    if (active) openLesson(resume() || firstLesson.value)
})
watch(() => selectedLesson.value?.id, (id, oldId) => {
    completionNotice.value = null
    if (oldId && inRoom.value) drafts.set(oldId, { note: noteForm.body, question: commentForm.body })
    noteForm.clearErrors()
    commentForm.clearErrors()
    noteForm.body = drafts.get(id)?.note ?? ''
    commentForm.body = drafts.get(id)?.question ?? ''
})
const formatMinutes = (minutes) => {
    const value = Number(minutes || 0)
    if (value < 60) return `${value} Min.`
    return `${Math.floor(value / 60)} Std. ${value % 60} Min.`
}

const formatDateTime = (value, includeTime = true) => {
    if (!value) return ''
    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return ''
    const language = { ar: 'ar', fr: 'fr-FR', en: 'en-US' }[locale.value] || 'de-DE'
    return new Intl.DateTimeFormat(language, {
        day: '2-digit', month: '2-digit', year: 'numeric',
        ...(includeTime ? { hour: '2-digit', minute: '2-digit' } : {}),
    }).format(date)
}

const enroll = () => {
    if (canUseLearningRoom.value) return openLesson(resume())
    if (props.leftEnrollmentId) {
        if (window.confirm(ex('resume_hint'))) router.put(route('auth.learning.enrollments.participation',props.leftEnrollmentId),{action:'resume'},{preserveScroll:true, onStart: () => { enrolling.value = true }, onFinish: () => { enrolling.value = false }})
        return
    }

    if (isPaidCourse.value) {
        if (props.course.purchase_url) {
            router.visit(props.course.purchase_url)
        }

        return
    }

    if (!isAuthed.value) {
        router.visit(route('login', { redirect: route('guest.learning.courses.show', props.course.id, false) }))
        return
    }

    router.post(route('auth.learning.courses.enroll', props.course.id), {}, {
        preserveScroll: true,
        onStart: () => { enrolling.value = true },
        onFinish: () => { enrolling.value = false },
    })
}

const submitLessonText = (form, action, field) => {
    const id = selectedLesson.value?.id
    const text = form.body
    if (!id || !canUseLearningRoom.value || !canOpenSelectedLesson.value ||
        noteForm.processing || commentForm.processing || !text.trim()) return

    form.post(route(action, [props.course.id, id]), {
        preserveScroll: true,
        onSuccess: () => {
            if (selectedLesson.value?.id === id && form.body === text) form.reset()
            const draft = drafts.get(id)
            if (draft?.[field] === text) draft[field] = ''
        },
        onError: () => {
            if (selectedLesson.value?.id !== id) form.clearErrors()
        },
    })
}
const submitNote = () => submitLessonText(noteForm, 'auth.learning.lessons.notes.store', 'note')
const submitComment = () => submitLessonText(commentForm, 'auth.learning.lessons.comments.store', 'question')

const completeLesson = async () => {
    if (!selectedLesson.value || !canTrackSelectedLesson.value || selectedLesson.value.completed) return

    lessonCompleting.value = true
    completionNotice.value = null
    try {
        const response = await window.axios.put(
            route('auth.learning.lessons.complete', [props.course.id, selectedLesson.value.id]),
            {},
            { headers: { Accept: 'application/json' } },
        )
        const data = response.data?.data || {}
        selectedLesson.value.completed = true
        if (props.enrollment) {
            props.enrollment.progress_percent = data.progress_percent ?? props.enrollment.progress_percent
            props.enrollment.completed_at = data.completed_at ?? props.enrollment.completed_at
            props.enrollment.certificate = data.certificate ?? props.enrollment.certificate
        }
        if (data.completion_requirements) {
            props.course.completion_requirements = data.completion_requirements
        }
        completionBadges.value = data.new_badges || []
        completionNotice.value = {
            type: 'success',
            message: response.data?.message || t('Lektion abgeschlossen'),
        }
    } catch (error) {
        completionNotice.value = {
            type: 'error',
            message: error.response?.data?.message || t('Die Lektion konnte nicht abgeschlossen werden.'),
        }
    } finally {
        lessonCompleting.value = false
    }
}

const formatSeconds = (seconds) => {
    const value = Math.max(0, Number(seconds || 0))
    const minutes = Math.floor(value / 60)
    const rest = Math.floor(value % 60)

    return `${minutes}:${String(rest).padStart(2, '0')}`
}

const isVideoUrl = (url) => /\.(mp4|webm|ogg)(\?.*)?$/i.test(String(url || ''))

const trackVideoProgress = (event) => {
    if (!selectedLesson.value || !canTrackSelectedLesson.value) return

    const seconds = Math.floor(event.target.currentTime || 0)
    const lessonId = String(selectedLesson.value.id)

    if (seconds < 5 || seconds - (lastProgressSync.value[lessonId] || 0) < 10) return

    lastProgressSync.value = {
        ...lastProgressSync.value,
        [lessonId]: seconds,
    }

    const tracked = selectedLesson.value
    window.axios.put(route('auth.learning.lessons.progress.update', [props.course.id, tracked.id]), {
        watch_seconds: seconds,
    }).then((response) => {
        tracked.watch_seconds = response.data.watch_seconds
        tracked.watch_percent = response.data.watch_percent
        if (response.data.completed) tracked.completed = true
    }).catch(() => {})
}

const finishVideoProgress = (event) => {
    if (!selectedLesson.value || !canTrackSelectedLesson.value) return

    const seconds = Math.floor(event.target.currentTime || 0)
    const tracked = selectedLesson.value
    window.axios.put(route('auth.learning.lessons.progress.update', [props.course.id, tracked.id]), {
        watch_seconds: seconds,
    }).then((response) => {
        tracked.watch_seconds = response.data.watch_seconds
        tracked.watch_percent = response.data.watch_percent
        if (response.data.completed) tracked.completed = true
    }).catch(() => {})
}

const submitQuiz = (quiz) => {
    if (quiz.locked || quiz.attempt?.passed) return

    router.post(route('auth.learning.quizzes.attempts.store', [props.course.id, quiz.id]), {
        answers: quizAnswers.value[String(quiz.id)] || {},
        quiz_revision: quiz.revision,
    }, { preserveScroll: true })
}

const submitReview = () => {
    reviewForm.post(route('auth.learning.reviews.store', props.course.id), { preserveScroll: true })
}

const submitAssignment = (assignment,payload) => {
    router.post(route('auth.learning.assignments.submissions.store', [props.course.id, assignment.id]), payload, {
        preserveScroll: true,
    })
}

const formatMoney = (cents, currency = 'EUR') => new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG' : (locale.value === 'fr' ? 'fr-FR' : (locale.value === 'en' ? 'en-US' : 'de-DE')), {
    style: 'currency',
    currency,
}).format(Number(cents || 0) / 100)
onMounted(async () => {
    const query = new URLSearchParams(window.location.search)
    const assignment = Number(query.get('assignment')), lesson = Number(query.get('lesson'))
    if (assignment > 0) {
        const target = allLessons.value.find(l => Number(l.id)===lesson || (l.assignments||[]).some(a=>Number(a.id)===assignment))
        if (target) { selectedLesson.value=target; await nextTick() }
        document.getElementById(`assignment-${assignment}`)?.scrollIntoView({block:'center'})
    }
})
</script>

<template>
    <SeoHead
        :title="course.title"
        :description="course.subtitle || course.description || 'Airmius Lernplattform Kurs ansehen.'"
        :canonical="seo.canonical || course.show_url"
        :canonical-locale="seo.canonical_locale || course.language"
        :alternates="seo.alternates || []"
    />

    <div class="min-h-screen bg-bg text-primary">
        <Nav :canLogin="canLogin" :canRegister="canRegister" />
        <Subnav />

        <main id="main-content" class="px-4 pt-36 md:pt-44" tabindex="-1" :lang="course.language" :dir="course.content_direction">
            <section class="mx-auto max-w-7xl" :class="inRoom ? 'space-y-5' : 'grid gap-8 lg:grid-cols-[minmax(0,1fr)_24rem]'">
                <header v-if="inRoom" class="flex flex-wrap items-center gap-4">
                    <div class="min-w-0 flex-1 basis-64">
                        <Link :href="route('guest.e-learning')" class="text-sm font-semibold text-readable-orange">{{ t('Zurück zur Lernplattform') }}</Link>
                        <h1 class="mt-1 text-xl font-bold [overflow-wrap:anywhere]">{{ course.title }}</h1>
                    </div>
                    <div v-if="enrollment" class="min-w-40 grow sm:max-w-xs">
                        <div class="flex justify-between text-sm font-semibold"><span>{{ t('Fortschritt') }}</span><span>{{ enrollment.progress_percent || 0 }}%</span></div>
                        <div class="mt-2 h-2 overflow-hidden rounded-full bg-inputBg">
                            <div class="h-full bg-air-orange" :style="{ width: (enrollment.progress_percent || 0) + '%' }"></div>
                        </div>
                    </div>
                    <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-bold text-buttonTextPrimary" @click="enroll">{{ ctaLabel }}</button>
                    <button type="button" class="rounded-lg border border-border bg-card px-4 py-3 text-sm font-semibold" aria-controls="course-plan" :aria-expanded="planOpen" @click="planOpen = !planOpen">
                        <i class="las la-list-ul me-1" aria-hidden="true"></i>{{ t('Kursplan') }} {{ planOpen ? '−' : '+' }}
                    </button>
                </header>
                <div :class="inRoom ? ['grid items-start gap-5', planOpen && 'lg:grid-cols-[19rem_minmax(0,1fr)]'] : 'contents'">
                <div v-show="!inRoom || planOpen" id="course-plan" class="min-w-0" :class="inRoom && 'lg:sticky lg:top-40 lg:max-h-[calc(100dvh-11rem)] lg:overflow-y-auto'">
                    <template v-if="!inRoom">
                    <Link :href="route('guest.e-learning')" class="text-sm font-semibold text-readable-orange">{{ t('Zurück zur Lernplattform') }}</Link>
                    <div v-if="course.is_locale_fallback" class="mt-5 rounded-lg border border-air-orange/40 bg-air-orange/10 px-4 py-3 text-sm leading-relaxed text-readable-orange" role="status">
                        {{ lx('fallback_notice', { language: lx(course.language) }) }}
                    </div>
                    <div class="mt-5 overflow-hidden rounded-xl border border-border bg-card">
                        <div class="flex aspect-[16/8] items-center justify-center bg-inputBg">
                            <img v-if="course.cover_image" :src="course.cover_image" :alt="course.title" loading="eager" decoding="async" fetchpriority="high" class="h-full w-full object-cover">
                            <div v-else class="text-center">
                                <i class="las la-graduation-cap text-6xl text-readable-orange"></i>
                                <p class="mt-2 text-sm font-semibold uppercase tracking-wide text-secondary">{{ t('Lernplattform') }}</p>
                            </div>
                        </div>
                        <div class="p-6">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-air-orange/10 px-3 py-1 text-xs font-bold text-readable-orange">{{ course.category }}</span>
                                <span class="rounded-full border border-border px-3 py-1 text-xs font-semibold text-secondary">{{ course.level }}</span>
                                <span v-if="course.sport_type" class="rounded-full border border-border px-3 py-1 text-xs font-semibold text-secondary">{{ course.sport_type }}</span>
                                <span class="rounded-full border border-border px-3 py-1 text-xs font-semibold uppercase text-secondary">{{ course.language }}</span>
                            </div>
                            <h1 class="mt-4 font-heading text-3xl font-900 leading-tight sm:text-5xl">{{ course.title }}</h1>
                            <p class="mt-4 max-w-3xl text-lg leading-relaxed text-secondary">{{ course.subtitle || course.description }}</p>
                            <p v-if="course.subtitle && course.description" class="mt-4 whitespace-pre-wrap text-sm leading-relaxed text-secondary">{{ course.description }}</p>
                            <nav v-if="translations.length > 1" class="mt-4 flex flex-wrap items-center gap-2" :aria-label="lx('available_languages')">
                                <span class="text-xs font-semibold text-secondary">{{ lx('available_languages') }}:</span>
                                <Link
                                    v-for="translation in translations"
                                    :key="translation.locale"
                                    :href="translation.url"
                                    :hreflang="translation.locale"
                                    class="rounded-full border px-3 py-1 text-xs font-semibold"
                                    :class="translation.locale === course.language ? 'border-air-orange bg-air-orange/10 text-readable-orange' : 'border-border text-secondary hover:bg-muted'"
                                    :aria-current="translation.locale === course.language ? 'page' : undefined"
                                >
                                    {{ lx(translation.locale) }}
                                </Link>
                            </nav>
                            <div class="mt-6 grid gap-3 sm:grid-cols-3">
                                <div class="rounded-lg border border-border bg-bg p-3">
                                    <p class="text-xs uppercase text-secondary">{{ t('Lektionen') }}</p>
                                    <p class="mt-1 text-xl font-black text-primary">{{ course.lessons_count }}</p>
                                </div>
                                <div class="rounded-lg border border-border bg-bg p-3">
                                    <p class="text-xs uppercase text-secondary">{{ t('Kapitel') }}</p>
                                    <p class="mt-1 text-xl font-black text-primary">{{ course.sections_count }}</p>
                                </div>
                                <div class="rounded-lg border border-border bg-bg p-3">
                                    <p class="text-xs uppercase text-secondary">{{ t('Dauer') }}</p>
                                    <p class="mt-1 text-xl font-black text-primary">{{ formatMinutes(course.estimated_minutes) }}</p>
                                </div>
                            </div>
                            <div v-if="course.reviews_count" class="mt-4 flex flex-wrap items-center gap-2 text-sm text-secondary">
                                <span class="font-bold text-primary">{{ course.average_rating }} / 5</span>
                                <span class="text-readable-orange">{{ t('5 Sterne Skala') }}</span>
                                <span>{{ course.reviews_count }} Bewertungen</span>
                            </div>
                        </div>
                    </div>

                    <section class="mt-6 grid gap-6 lg:grid-cols-2">
                        <article class="surface-card p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('Das lernst du') }}</h2>
                            <ul class="mt-4 space-y-3">
                                <li v-for="goal in course.learning_goals" :key="goal" class="flex gap-2 text-sm text-secondary">
                                    <i class="las la-check mt-0.5 text-readable-orange"></i>
                                    <span>{{ goal }}</span>
                                </li>
                                <li v-if="!course.learning_goals?.length" class="text-sm text-secondary">{{ t('Der Tutor hat noch keine Lernziele hinterlegt.') }}</li>
                            </ul>
                        </article>
                        <article v-if="course.requirements?.length" class="surface-card min-w-0 p-5">
                            <h2 class="text-lg font-bold text-primary">{{ ex('requirements') }}</h2>
                            <ul class="mt-4 list-disc space-y-3 ps-5 text-sm text-secondary">
                                <li v-for="(requirement, index) in course.requirements" :key="index" class="[overflow-wrap:anywhere]">{{ requirement }}</li>
                            </ul>
                        </article>
                        <article v-if="course.sales_points?.length" class="surface-card p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('Warum dieser Kurs') }}</h2>
                            <ul class="mt-4 space-y-3">
                                <li v-for="point in course.sales_points" :key="point" class="flex gap-2 text-sm text-secondary">
                                    <i class="las la-star mt-0.5 text-readable-accent"></i>
                                    <span>{{ point }}</span>
                                </li>
                            </ul>
                        </article>
                        <article class="surface-card p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('Für wen ist der Kurs?') }}</h2>
                            <ul class="mt-4 space-y-3">
                                <li v-for="group in course.target_groups" :key="group" class="flex gap-2 text-sm text-secondary">
                                    <i class="las la-user-check mt-0.5 text-readable-orange"></i>
                                    <span>{{ group }}</span>
                                </li>
                                <li v-if="!course.target_groups?.length" class="text-sm text-secondary">{{ t('Geeignet für Sportler, Trainer und Teams mit Interesse am Thema.') }}</li>
                            </ul>
                        </article>
                    </section>

                    <section v-if="course.guarantee_text || course.faq_items?.length" class="mt-6 grid gap-6 lg:grid-cols-2">
                        <article v-if="course.guarantee_text" class="surface-card p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('Betreuung und Garantie') }}</h2>
                            <p class="mt-3 text-sm leading-relaxed text-secondary whitespace-pre-line">{{ course.guarantee_text }}</p>
                        </article>
                        <article v-if="course.faq_items?.length" class="surface-card p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('FAQ') }}</h2>
                            <div class="mt-4 grid gap-3">
                                <div v-for="item in course.faq_items" :key="item.question" class="rounded-lg border border-border bg-bg p-3">
                                    <p class="text-sm font-semibold text-primary">{{ item.question }}</p>
                                    <p class="mt-1 text-sm text-secondary">{{ item.answer }}</p>
                                </div>
                            </div>
                        </article>
                    </section>

                    <section class="mt-6 surface-card p-5">
                        <h2 class="text-lg font-bold">{{ ex('preview') }}</h2>
                        <p class="mt-2 text-sm text-secondary">{{ previewLessons.length ? ex('preview_hint') : ex('no_preview') }}</p>
                        <div class="mt-3 flex flex-wrap gap-2"><button v-for="lesson in previewLessons" :key="lesson.id" type="button" class="rounded-lg border border-air-blue px-4 py-2 font-semibold" @click="openLesson(lesson)"><i class="las la-play-circle"></i> {{ lesson.title }}</button></div>
                    </section>
                    </template>
                    <section :class="!inRoom && 'mt-6'" class="surface-card overflow-hidden">
                        <div class="border-b border-border p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('Kursplan') }}</h2>
                            <p class="mt-1 text-sm text-secondary">{{ t('Kapitel, Themen und Lektionen in Reihenfolge.') }}</p>
                        </div>
                        <div class="divide-y divide-border">
                            <details v-for="section in course.sections" :key="section.id" class="p-5" open>
                                <summary class="cursor-pointer font-bold text-primary">{{ section.title }} · {{ section.lessons?.length || 0 }} {{ ex('lessons') }}</summary>
                                <p v-if="section.description" class="mt-1 text-sm text-secondary">{{ section.description }}</p>
                                <div class="mt-4 grid grid-cols-1 gap-2">
                                    <button
                                        v-for="lesson in section.lessons"
                                        :key="lesson.id"
                                        type="button"
                                        class="flex items-center justify-between gap-3 rounded-lg border p-3 text-start transition hover:border-air-orange"
                                        :aria-current="inRoom && selectedLesson?.id === lesson.id ? 'step' : undefined"
                                        :class="inRoom && selectedLesson?.id === lesson.id ? 'border-air-orange bg-air-orange/10' : 'border-border bg-bg'"
                                        :disabled="!available(lesson) || lessonCompleting"
                                        @click="openLesson(lesson)"
                                    >
                                        <div class="min-w-0">
                                            <p class="break-words font-semibold text-primary"><span v-if="inRoom && selectedLesson?.id === lesson.id" class="me-1 text-readable-orange" aria-hidden="true">●</span>{{ lesson.title }}</p>
                                            <p class="text-xs text-secondary">{{ lesson.duration_minutes ? formatMinutes(lesson.duration_minutes) : '' }} <span v-if="inRoom && pending(lesson)">{{ lesson.duration_minutes ? ' · ' : '' }}{{ room('tasks') }} ({{ pending(lesson) }})</span></p>
                                        </div>
                                        <span v-if="lesson.completed" class="rounded-full bg-success/10 px-2 py-1 text-xs font-semibold text-readable-emerald">{{ t('Erledigt') }}</span>
                                        <time v-else-if="lesson.drip_locked" :datetime="lesson.available_at" class="rounded-full bg-warning/10 px-2 py-1 text-xs font-semibold text-readable-amber">{{ t('Ab') }} {{ formatDateTime(lesson.available_at) }}</time>
                                        <span v-else-if="!lesson.locked && (lesson.is_preview || canUseLearningRoom)" class="rounded-full bg-card px-2 py-1 text-xs font-semibold text-secondary">{{ t('Öffnen') }}</span>
                                        <i v-else class="las la-lock text-secondary"></i>
                                    </button>
                                </div>
                            </details>
                        </div>
                    </section>
                    <template v-if="!inRoom">
                    <section v-if="course.reviews?.length" class="mt-6 surface-card overflow-hidden">
                        <div class="border-b border-border p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('Bewertungen') }}</h2>
                            <p class="mt-1 text-sm text-secondary">{{ t('Echte Rückmeldungen von eingeschriebenen Teilnehmern.') }}</p>
                        </div>
                        <div class="grid gap-3 p-5 md:grid-cols-2">
                            <article v-for="review in course.reviews" :key="review.id" class="rounded-lg border border-border bg-bg p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="font-semibold text-primary">{{ review.user?.name || 'Teilnehmer' }}</p>
                                    <p class="text-sm font-bold text-readable-orange">{{ review.rating }} / 5</p>
                                </div>
                                <p v-if="review.body" class="mt-2 text-sm leading-relaxed text-secondary">{{ review.body }}</p>
                            </article>
                        </div>
                    </section>
                    </template>
                </div>
                <div class="min-w-0 space-y-5 [overflow-wrap:anywhere]" :class="!inRoom && 'lg:sticky lg:top-28 lg:self-start'">
                    <article v-if="!inRoom" class="surface-card p-5">
                        <p class="text-xs font-semibold uppercase tracking-wide text-readable-orange">{{ t('Tutor') }}</p>
                        <div class="mt-3 flex items-center gap-3">
                            <img
                                v-if="tutorPhotoUrl && !tutorPhotoFailed"
                                :src="tutorPhotoUrl"
                                :alt="course.tutor?.name || t('Tutor')"
                                loading="lazy"
                                decoding="async"
                                class="h-12 w-12 rounded-full object-cover"
                                @error="tutorPhotoFailed = true"
                            >
                            <div v-else class="flex h-12 w-12 items-center justify-center rounded-full bg-inputBg font-bold text-primary">
                                {{ course.tutor?.name?.slice(0, 2) || 'AI' }}
                            </div>
                            <div>
                                <p class="font-bold text-primary">{{ course.tutor?.name || 'Airmius Tutor' }}</p>
                                <p class="text-sm text-secondary">{{ t('Trainer / Kursleitung') }}</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="mt-5 w-full rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-bold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-60"
                            :disabled="enrolling || accessRevoked || (isPaidCourse && !canUseLearningRoom && !leftEnrollmentId && !course.purchase_url)"
                            :aria-busy="enrolling"
                            @click="enroll"
                        >
                            {{ accessRevoked ? room('revoked') : enrolling ? t('Wird eingeschrieben…') : ctaLabel }}
                        </button>
                        <p v-if="accessRevoked" class="mt-3 text-sm text-readable-red">{{ t('Dein Kurszugang wurde entzogen. Bitte wende dich an die Kursleitung.') }}</p>
                        <PublicGuestForm v-if="!isAuthed && !isPaidCourse" :key="course.id" :id="course.id" kind="course" class="mt-4" />
                        <p class="mt-3 text-xs text-secondary">
                            <span v-if="isPaidCourse && !canUseLearningRoom">
                                {{ t('guest.learning.cta.price') }} {{ formatMoney(course.price_cents, course.currency) }}.
                                <template v-if="course.purchase_url">{{ t('Nach dem Kauf wird der Kurs deinem Konto freigeschaltet.') }}</template>
                                <template v-else>{{ t('Der Kaufzugang ist noch nicht verknüpft.') }}</template>
                            </span>
                            <span v-else>
                                {{ t('Nach der Einschreibung kannst du Notizen schreiben und Fragen im Kurs posten.') }}
                            </span>
                        </p>
                    </article>
                    <article v-if="selectedLesson" id="learning-room" tabindex="-1" class="surface-card scroll-mt-44 overflow-hidden">
                        <div class="border-b border-border p-5">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ t('Lernraum') }} <span v-if="inRoom"> · {{ position + 1 }} / {{ allLessons.length }}</span></p>
                            <h2 class="mt-1 text-lg font-bold text-primary">{{ selectedLesson.title }}</h2>
                        </div>
                        <div class="p-5">
                            <p v-if="selectedLesson.summary" class="text-sm leading-relaxed text-secondary">{{ selectedLesson.summary }}</p>
                            <div v-if="canOpenSelectedLesson" class="mt-5 grid grid-cols-1 gap-4">
                                <div v-if="selectedLesson.content" class="max-w-prose whitespace-pre-line text-base leading-7 text-primary">{{ selectedLesson.content }}</div>
                                <div v-if="selectedLesson.video_url && isVideoUrl(selectedLesson.video_url)" class="overflow-hidden rounded-lg border border-border bg-black">
                                    <video :key="selectedLesson.id"
                                        class="aspect-video w-full"
                                        controls
                                        playsinline
                                        :src="selectedLesson.secure_video_url || selectedLesson.video_url"
                                        @timeupdate="trackVideoProgress"
                                        @ended="finishVideoProgress"
                                    ></video>
                                </div>
                                <a v-else-if="selectedLesson.video_url" :href="selectedLesson.video_url" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">{{ t('Video öffnen') }}</a>
                                <div v-if="canTrackSelectedLesson && selectedLesson.video_url" class="rounded-lg border border-border bg-bg p-3">
                                    <div class="flex items-center justify-between text-xs font-semibold text-secondary">
                                        <span>{{ t('Video-Fortschritt') }}</span>
                                        <span>{{ selectedLesson.watch_percent || 0 }}% - {{ formatSeconds(selectedLesson.watch_seconds) }}</span>
                                    </div>
                                    <div class="mt-2 h-2 overflow-hidden rounded-full bg-inputBg">
                                        <div class="h-full rounded-full bg-air-blue" :style="{ width: `${selectedLesson.watch_percent || 0}%` }"></div>
                                    </div>
                                    <p class="mt-2 text-xs text-secondary">{{ t('Ab 80% Watch-Time wird die Lektion automatisch abgeschlossen.') }}</p>
                                </div>
                                <div v-if="selectedLesson.attachments?.length" class="grid gap-2">
                                    <a v-for="attachment in selectedLesson.attachments" :key="attachment.url || attachment.name" :href="attachment.url" target="_blank" rel="noopener noreferrer" class="rounded-lg border border-border bg-bg px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                                        {{ attachment.name || t('Material öffnen') }}
                                    </a>
                                </div>
                                <h3 v-if="selectedLesson.assignments?.length" class="text-lg font-bold">{{ room('tasks') }} · {{ selectedLesson.assignments.length }}</h3>
                                <LearningAssignmentResponse v-for="assignment in selectedLesson.assignments || []" :key="assignment.id" :assignment="assignment" :drafts="assignmentDrafts" :can-submit="Boolean(enrollment)" @submit="submitAssignment(assignment,$event)" />
                                <button
                                    v-if="canTrackSelectedLesson"
                                    type="button"
                                    class="rounded-lg border px-4 py-2 text-sm font-semibold"
                                    :class="selectedLesson.completed ? 'border-success/30 bg-success/10 text-readable-emerald' : 'border-transparent bg-buttonPrimary text-buttonTextPrimary'"
                                    :disabled="selectedLesson.completed || lessonCompleting"
                                    :aria-busy="lessonCompleting"
                                    @click="completeLesson"
                                >
                                    {{ lessonCompleting ? t('Wird abgeschlossen…') : (selectedLesson.completed ? t('Lektion abgeschlossen') : t('Lektion abschließen')) }}
                                </button>
                                <p
                                    v-if="completionNotice"
                                    role="status"
                                    class="rounded-lg border px-3 py-2 text-sm font-semibold"
                                    :class="completionNotice.type === 'error' ? 'border-error/30 bg-error/10 text-readable-red' : 'border-success/30 bg-success/10 text-readable-emerald'"
                                >
                                    {{ completionNotice.message }}
                                </p>
                                <nav v-if="inRoom && (previous || following)" class="flex flex-wrap justify-between gap-2">
                                    <button type="button" v-if="previous" :disabled="lessonCompleting" class="rounded-lg border border-border px-4 py-3 font-semibold" @click="openLesson(previous)">{{ room('previous') }}</button>
                                    <button type="button" v-if="following" :disabled="lessonCompleting" class="ms-auto rounded-lg border border-border px-4 py-3 font-semibold" :class="selectedLesson.completed && 'bg-buttonPrimary text-buttonTextPrimary'" @click="openLesson(following)">{{ room('next') }}</button>
                                </nav>
                                <details v-if="canUseLearningRoom" class="min-w-0 border-t border-border">
                                    <summary class="cursor-pointer py-3 font-semibold">{{ t('Private Notiz zu dieser Lektion') }} · {{ selectedLesson.notes?.length || 0 }}</summary>
                                    <form class="grid min-w-0 gap-2" @submit.prevent="submitNote">
                                        <textarea v-model="noteForm.body" required maxlength="5000" rows="3" class="w-full min-w-0 rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="t('Private Notiz zu dieser Lektion')" :placeholder="t('Private Notiz zu dieser Lektion')"></textarea>
                                        <p v-if="noteForm.errors.body" role="alert" class="text-sm text-readable-red">{{ noteForm.errors.body }}</p>
                                        <button type="submit" :disabled="noteForm.processing || commentForm.processing || !noteForm.body.trim()" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted disabled:opacity-50">{{ t('Notiz speichern') }}</button>
                                    </form>
                                    <ul v-if="selectedLesson.notes?.length" class="mt-3 grid min-w-0 gap-2" aria-live="polite">
                                        <li v-for="note in selectedLesson.notes" :key="note.id" class="min-w-0 rounded-lg border border-border bg-bg p-3">
                                            <time v-if="note.created_at" :datetime="note.created_at" class="text-xs text-secondary">{{ formatDateTime(note.created_at, false) }}</time>
                                            <p dir="auto" class="whitespace-pre-wrap text-sm text-primary [overflow-wrap:anywhere]">{{ note.body }}</p>
                                        </li>
                                    </ul>
                                </details>
                                <details v-if="canUseLearningRoom" class="min-w-0 border-t border-border">
                                    <summary class="cursor-pointer py-3 font-semibold">{{ t('Fragen und Antworten') }} · {{ selectedLesson.comments?.length || 0 }}</summary>
                                    <form class="grid min-w-0 gap-2" @submit.prevent="submitComment">
                                        <textarea v-model="commentForm.body" required maxlength="3000" rows="3" class="w-full min-w-0 rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="t('Frage an den Tutor oder Kurschat')" :placeholder="t('Frage an den Tutor oder Kurschat')"></textarea>
                                        <p v-if="commentForm.errors.body" role="alert" class="text-sm text-readable-red">{{ commentForm.errors.body }}</p>
                                        <button type="submit" :disabled="noteForm.processing || commentForm.processing || !commentForm.body.trim()" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50">{{ t('Frage senden') }}</button>
                                    </form>
                                <div v-if="canUseLearningRoom && selectedLesson.comments?.length" class="grid gap-3">
                                    <p class="text-xs font-semibold uppercase text-secondary">{{ t('Fragen und Antworten') }}</p>
                                    <article v-for="comment in selectedLesson.comments" :key="comment.id" class="rounded-lg border border-border bg-bg p-3">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <p class="text-sm font-semibold text-primary">{{ comment.user?.name || 'Teilnehmer' }}</p>
                                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="comment.status === 'resolved' ? 'bg-success/10 text-readable-emerald' : comment.status === 'answered' ? 'bg-air-blue/10 text-readable-accent' : 'bg-warning/10 text-readable-amber'">
                                                {{ room(['answered', 'resolved'].includes(comment.status) ? comment.status : 'questionOpen') }}
                                            </span>
                                        </div>
                                        <p dir="auto" class="mt-2 whitespace-pre-wrap text-sm leading-relaxed text-secondary [overflow-wrap:anywhere]">{{ comment.body }}</p>
                                        <div v-if="comment.replies?.length" class="mt-3 grid gap-2 border-s border-border ps-3">
                                            <div v-for="reply in comment.replies" :key="reply.id" class="rounded-lg bg-card p-3">
                                                <p class="text-xs font-semibold text-readable-accent">{{ reply.user?.name || 'Tutor' }}</p>
                                                <p dir="auto" class="mt-1 whitespace-pre-wrap text-sm leading-relaxed text-secondary [overflow-wrap:anywhere]">{{ reply.body }}</p>
                                            </div>
                                        </div>
                                    </article>
                                </div>
                                </details>
                                <div v-if="!canUseLearningRoom" class="rounded-lg border border-border bg-bg p-4 text-sm text-secondary">
                                    {{ t('Das ist eine freigegebene Vorschau. Für Notizen und Kursfragen brauchst du Zugriff auf den Kurs.') }}
                                </div>
                            </div>
                            <div v-else-if="selectedLesson.drip_locked" class="mt-5 rounded-lg border border-warning/30 bg-warning/10 p-4 text-sm text-readable-amber">
                                {{ t('guest.learning.cta.lesson_unlock', { date: formatDateTime(selectedLesson.available_at) }) }}
                            </div>
                            <div v-else class="mt-5 rounded-lg border border-border bg-bg p-4 text-sm text-secondary">
                                {{ t('Schreibe dich ein, um Inhalte, Notizen und Kursfragen zu nutzen.') }}
                            </div>
                        </div>
                    </article>

                    <LearningAssignmentResponse v-for="assignment in (course.assignments||[]).filter(item=>!item.learning_lesson_id)" v-show="canUseLearningRoom" :key="assignment.id" :assignment="assignment" :drafts="assignmentDrafts" :can-submit="Boolean(enrollment)" @submit="submitAssignment(assignment,$event)" />

                    <article v-if="canUseLearningRoom && course.quizzes?.length" class="surface-card overflow-hidden">
                        <div class="border-b border-border p-5">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ t('Wissenscheck') }}</p>
                            <h2 class="mt-1 text-lg font-bold text-primary">{{ t('Quiz') }}</h2>
                        </div>
                        <div class="grid gap-4 p-5">
                            <form v-for="quiz in course.quizzes" :key="quiz.id" class="rounded-lg border border-border bg-bg p-4" @submit.prevent="submitQuiz(quiz)">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-semibold text-primary">{{ quiz.title }}</p>
                                        <p v-if="quiz.description" class="mt-1 text-sm text-secondary">{{ quiz.description }}</p>
                                    </div>
                                    <span v-if="quiz.attempt" class="rounded-full px-2 py-1 text-xs font-semibold" :class="quiz.attempt.passed ? 'bg-success/10 text-readable-emerald' : 'bg-warning/10 text-readable-amber'">
                                        {{ quiz.attempt.score_percent }}%
                                    </span>
                                    <span v-else-if="quiz.locked" class="rounded-full bg-warning/10 px-2 py-1 text-xs font-semibold text-readable-amber">
                                        {{ t('Ab') }} {{ formatDateTime(quiz.available_at) }}
                                    </span>
                                </div>
                                <div v-if="quiz.locked" class="mt-4 rounded-lg border border-warning/30 bg-warning/10 p-3 text-sm text-readable-amber">
                                    {{ t('Dieser Wissenscheck wird zusammen mit der Lektion freigeschaltet.') }}
                                </div>
                                <div v-else class="mt-4 grid gap-4">
                                    <LearningAssessmentAnswers :model-value="quizAnswers[String(quiz.id)]||{}" :questions="quiz.questions" @update:model-value="quizAnswers[String(quiz.id)]=$event" />
                                    <p v-if="quiz.attempt?.review_status==='pending'" role="status" class="text-readable-amber">{{ ax('pending_review') }}</p>
                                    <p v-if="quiz.attempt?.feedback" class="text-sm">{{ quiz.attempt.feedback }}</p>
                                </div>
                                <button type="submit" :disabled="quiz.locked || quiz.attempt?.passed" class="mt-4 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:cursor-not-allowed disabled:opacity-60">
                                    {{ quiz.attempt?.passed ? t('Quiz bestanden') : t('Quiz abgeben') }}
                                </button>
                            </form>
                        </div>
                    </article>

                    <article v-if="inRoom && (completionRequirements.length || enrollment?.certificate || completionBadges.length)" class="surface-card px-5 pb-5">
                        <div v-if="completionRequirements.length" class="mt-4 rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs font-semibold uppercase text-secondary">{{ t('Abschlussanforderungen') }}</p>
                            <div class="mt-3 grid gap-2">
                                <div v-for="item in completionRequirements" :key="item.label" class="flex items-center justify-between gap-3 text-sm">
                                    <span class="text-secondary">{{ item.label }}</span>
                                    <span class="font-semibold text-primary">{{ item.completed }} / {{ item.total }}</span>
                                </div>
                            </div>
                        </div>
                        <div v-if="enrollment?.certificate" class="mt-4 rounded-lg border border-success/30 bg-success/10 p-3 text-sm text-readable-emerald">
                            <p class="font-bold">{{ t('Kurs abgeschlossen') }}</p>
                            <p class="mt-1 text-xs">{{ t('guest.learning.cta.certificate') }} {{ enrollment.certificate.code }}</p>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <a v-if="enrollment.certificate.download_url" :href="enrollment.certificate.download_url" class="inline-flex rounded-lg border border-success/40 px-3 py-2 text-xs font-semibold text-readable-emerald">
                                    {{ t('Zertifikat PDF') }}
                                </a>
                                <a v-if="enrollment.certificate.verify_url" :href="enrollment.certificate.verify_url" class="inline-flex rounded-lg border border-success/40 px-3 py-2 text-xs font-semibold text-readable-emerald">
                                    {{ t('Öffentlich prüfen') }}
                                </a>
                            </div>
                        </div>
                        <div v-if="completionBadges.length" class="mt-4 rounded-lg border border-air-orange/30 bg-air-orange/10 p-3 text-sm text-primary" role="status">
                            <p class="font-bold">{{ t('Neuer Badge erhalten') }}</p>
                            <div v-for="award in completionBadges" :key="award.id" class="mt-2 flex items-start gap-2">
                                <i :class="[award.badge?.icon || 'las la-graduation-cap', 'mt-0.5 text-xl text-readable-orange']"></i>
                                <div>
                                    <p class="font-semibold">{{ award.badge?.name }}</p>
                                    <p v-if="award.badge?.description" class="mt-1 text-xs text-secondary">{{ award.badge.description }}</p>
                                </div>
                            </div>
                            <Link :href="route('auth.badges.index')" class="mt-3 inline-flex rounded-lg border border-air-orange/40 px-3 py-2 text-xs font-semibold text-readable-orange">
                                {{ t('Meine Badges öffnen') }}
                            </Link>
                        </div>
                    </article>

                    <details v-if="enrollment" class="surface-card p-5">
                        <summary class="cursor-pointer font-bold">{{ t('Kurs bewerten') }}</summary>

                        <form class="mt-4 grid gap-3" @submit.prevent="submitReview">
                            <div class="flex gap-2">
                                <button
                                    v-for="rating in [1, 2, 3, 4, 5]"
                                    :key="rating"
                                    type="button"
                                    class="rounded-lg border px-3 py-2 text-sm font-bold"
                                    :class="reviewForm.rating >= rating ? 'border-air-orange bg-air-orange/10 text-readable-orange' : 'border-border text-secondary'"
                                    @click="reviewForm.rating = rating"
                                >
                                    {{ rating }}
                                </button>
                            </div>
                            <textarea v-model="reviewForm.body" rows="3" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="t('Was hat dir geholfen?')" :placeholder="t('Was hat dir geholfen?')"></textarea>
                            <button type="submit" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                                {{ t('Bewertung speichern') }}
                            </button>
                        </form>
                    </details>
                </div>
                </div>
                <details v-if="inRoom" class="surface-card p-5">
                    <summary class="cursor-pointer font-semibold">{{ room('about') }} · {{ course.tutor?.name }}</summary>
                    <p class="mt-4 max-w-prose whitespace-pre-line leading-7">{{ course.description || course.subtitle }}</p>
                    <ul v-if="course.learning_goals?.length" class="mt-3 list-inside list-disc">
                        <li v-for="goal in course.learning_goals" :key="goal">{{ goal }}</li>
                    </ul>
                    <details v-for="item in course.faq_items || []" :key="item.question" class="mt-3">
                        <summary class="cursor-pointer font-semibold">{{ item.question }}</summary>
                        <p class="whitespace-pre-line">{{ item.answer }}</p>
                    </details>
                            <nav v-if="translations.length > 1" class="mt-4 flex flex-wrap items-center gap-2" :aria-label="lx('available_languages')">
                                <span class="text-xs font-semibold text-secondary">{{ lx('available_languages') }}:</span>
                                <Link
                                    v-for="translation in translations"
                                    :key="translation.locale"
                                    :href="translation.url"
                                    :hreflang="translation.locale"
                                    class="rounded-full border px-3 py-1 text-xs font-semibold"
                                    :class="translation.locale === course.language ? 'border-air-orange bg-air-orange/10 text-readable-orange' : 'border-border text-secondary hover:bg-muted'"
                                    :aria-current="translation.locale === course.language ? 'page' : undefined"
                                >
                                    {{ lx(translation.locale) }}
                                </Link>
                            </nav>
                    <section v-if="course.reviews?.length" class="mt-6 surface-card overflow-hidden">
                        <div class="border-b border-border p-5">
                            <h2 class="text-lg font-bold text-primary">{{ t('Bewertungen') }}</h2>
                            <p class="mt-1 text-sm text-secondary">{{ t('Echte Rückmeldungen von eingeschriebenen Teilnehmern.') }}</p>
                        </div>
                        <div class="grid gap-3 p-5 md:grid-cols-2">
                            <article v-for="review in course.reviews" :key="review.id" class="rounded-lg border border-border bg-bg p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="font-semibold text-primary">{{ review.user?.name || 'Teilnehmer' }}</p>
                                    <p class="text-sm font-bold text-readable-orange">{{ review.rating }} / 5</p>
                                </div>
                                <p v-if="review.body" class="mt-2 text-sm leading-relaxed text-secondary">{{ review.body }}</p>
                            </article>
                        </div>
                    </section>
                </details>
            </section>
        </main>

        <Footer />
    </div>
</template>
