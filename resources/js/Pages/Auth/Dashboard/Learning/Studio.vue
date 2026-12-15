<script setup>
import CourseSteps from '@/Components/Learning/CourseSteps.vue'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref, watch, onBeforeUnmount, onMounted, nextTick } from 'vue'
import studioCopy from '@/i18n/studioWorkspace.json'
import { useI18n } from 'vue-i18n'
import { majorToCents } from '@/utils/currency'
import { confirmDialog } from '@/services/dialogService'
import learningContentLocalization from '@/i18n/learningContentLocalization.json'
import LearningCertificateLogoField from '@/Components/Learning/LearningCertificateLogoField.vue'
import LearningDeleteDialog from '@/Components/Learning/LearningDeleteDialog.vue'
import deletionCopy from '../../../../../data/learning-deletion-copy.json'
import LearningAssessmentEditor from '@/Components/Learning/LearningAssessmentEditor.vue'
import LearningQuizReview from '@/Components/Learning/LearningQuizReview.vue'
import LearningAnswersSummary from '@/Components/Learning/LearningAnswersSummary.vue'
import { assessmentText, newAssessmentQuestion, editableAssessmentQuestions, assessmentEditorError } from '@/support/learningAssessment'

defineOptions({ layout: AppLayout })

const { t, locale } = useI18n()
const ax = key => assessmentText(locale.value,key)
const quizEditing = ref(null), assignmentEditing = ref(null)
const quizImageBusy = ref(false), assignmentImageBusy = ref(false)
const deletionLabels = computed(() => deletionCopy[locale.value] || deletionCopy.en)
const deleteTarget = ref(null)
const deleting = ref(false)
const deleteLearningContent = target => {
    if (deleting.value) return
    deleting.value = true
    const name = target.kind === 'course' ? 'auth.learning.studio.courses.destroy' : 'auth.learning.studio.sections.destroy'
    const params = target.kind === 'course' ? target.id : [target.courseId, target.id]
    router.delete(route(name, params), {
        data: { confirmation: 'DELETE' },
        preserveScroll: target.kind !== 'course',
        onSuccess: () => { deleteTarget.value = null },
        onFinish: () => { deleting.value = false },
    })
}
const courseCertificateUploading = ref(false)
const certificateUploading = computed(() => courseCertificateUploading.value)
const localizationCopy = computed(() => learningContentLocalization[locale.value] || learningContentLocalization.de)
const lx = (key, values = {}) => Object.entries(values).reduce(
    (text, [name, value]) => text.replaceAll(`{${name}}`, String(value)),
    localizationCopy.value[key] || learningContentLocalization.de[key] || key,
)
const learningStudioTranslationAliases = {
    learning_studio_ui: 'guest.welcome.benefits.cards.athletes.learning_studio_ui',
    learning_studio_form: 'guest.welcome.benefits.cards.athletes.learning_studio_form',
}
const tx = (key, fallback, values = {}) => {
    const translated = t(key, values)
    if (translated !== key) return translated

    const [scope, ...segments] = key.split('.')
    const alias = learningStudioTranslationAliases[scope]
    if (!alias) return fallback

    const aliasedKey = `${alias}.${segments.join('.')}`
    const aliasedTranslation = t(aliasedKey, values)
    return aliasedTranslation === aliasedKey ? fallback : aliasedTranslation
}

const props = defineProps({
    canCreateCourses: Boolean,
    createMode: Boolean,
    canCopyInClub: Boolean,
    creatorLabels: { type: Object, default: () => ({}) },
    courses: { type: Array, default: () => [] },
    selectedCourse: { type: Object, default: null },
    supportedLocales: { type: Array, default: () => ['de', 'en', 'fr', 'ar'] },
    filters: { type: Object, default: () => ({}) },
})

const page = usePage()
const ui = computed(() => studioCopy[locale.value] || studioCopy.de)
const search = ref('')
const statusFilter = ref('')
const creating = ref(props.createMode)
const detailStep = ref(2)
const guided = computed(() => props.selectedCourse?.status === 'draft')
const currentStep = computed(() => activePanel.value === 'details' ? detailStep.value : 1)
const copyForm = useForm({ title: '' })
const copying = ref(false)
function duplicate() {
    if (copyForm.processing || !props.selectedCourse || (dirty.value && !window.confirm(ui.value.leave))) return
    copyForm.post(route('auth.learning.studio.courses.duplicate', props.selectedCourse.id), {
        preserveState: 'errors',
    })
}
function goToStep(index) {
    if (courseForm.processing || assetUploading.value || certificateUploading.value) return
    if (index !== 1) detailStep.value = index
    selectPanel(index === 1 ? 'structure' : 'details')
}
const dragged = ref(null)
function dropLesson(section, target) {
    const source = dragged.value
    dragged.value = null
    if (!source || section.id !== source.section) return
    const list = [...section.lessons].sort((a,b) => a.position - b.position)
    moveLesson(section, source.lesson, list.indexOf(target) - list.indexOf(source.lesson))
}
const queryParams = computed(() => new URL(page.url, 'https://studio.local').searchParams)
const inEditor = computed(() => props.selectedCourse && ['course', 'panel', 'submission', 'assignment'].some(key => queryParams.value.has(key)))
const filteredCourses = computed(() => props.courses.filter(course =>
    (!statusFilter.value || course.status === statusFilter.value) &&
    [course.title, course.subtitle, course.sport_type].join(' ').toLocaleLowerCase().includes(search.value.trim().toLocaleLowerCase())
))
const panels = computed(() => [
    ['structure', tx('learning_studio_ui.panel_structure', 'Struktur'), 'las la-list'],
    ['details', tx('learning_studio_ui.panel_details', 'Kursdaten'), 'las la-sliders-h'],
    ['sales', tx('learning_studio_ui.panel_sales', 'Landingpage'), 'las la-bullhorn'],
    ['quiz', tx('learning_studio_ui.panel_quiz', 'Quiz'), 'las la-question-circle'],
    ['assignments', tx('learning_studio_ui.panel_assignments', 'Aufgaben'), 'las la-clipboard-check'],
    ['students', tx('learning_studio_ui.panel_students', 'Teilnehmer'), 'las la-users'],
    ['questions', tx('learning_studio_ui.panel_questions', 'Fragen'), 'las la-comments'],
])
const activePanel = ref(panels.value.find(([key]) => key === queryParams.value.get('panel'))?.[0] || 'structure')
const editorTop = ref(null)
const checklist = ref(null)
const dirty = computed(() => [newCourseForm, courseForm, sectionForm, lessonForm, couponForm, enrollmentForm, quizForm, assignmentForm].some(form => form.isDirty))
function warnOnExit(event) {
    if (!dirty.value) return
    event.preventDefault()
    event.returnValue = true
}
let stopGuard
onMounted(() => {
    window.addEventListener('beforeunload', warnOnExit)
    stopGuard = router.on('before', event => {
        if (event.detail.visit.method === 'get' && dirty.value && !window.confirm(ui.value.leave)) event.preventDefault()
    })
})
onBeforeUnmount(() => {
    stopGuard?.()
    window.removeEventListener('beforeunload', warnOnExit)
})
async function showCreation() {
    creating.value = true
    await nextTick()
    newCourseTitleInput.value?.focus()
    newCoursePanel.value?.scrollIntoView({ block: 'start' })
}
function closeCreation() {
    if (newCourseForm.processing || certificateUploading.value || (newCourseForm.isDirty && !window.confirm(ui.value.leave))) return
    newCourseForm.reset()
    newCourseForm.clearErrors()
    if (props.createMode) {
        clearDraft()
        router.get(route('auth.learning.studio.index'))
    } else creating.value = false
}
async function selectPanel(key, target) {
    if (target && key === 'details') {
        detailStep.value = ['status', 'public'].includes(target) ? 3 : ['cover', 'description'].includes(target) ? 0 : 2
    }
    activePanel.value = key
    if (checklist.value) checklist.value.open = false
    await nextTick()
    const field = target && document.getElementById('studio-' + target)
    const destination = field || editorTop.value
    destination?.focus({ preventScroll: true })
    destination?.scrollIntoView({ block: 'start' })
}
function jumpToCheck(key) {
    if (key === 'lessons' && !props.selectedCourse.sections.length) key = 'structure'
    selectPanel(({ structure: 'structure', lessons: 'structure', completion: 'quiz' })[key] || 'details', key)
}
function moveTab(event, index) {
    const delta = { ArrowDown: 1, ArrowUp: -1, Home: -index, End: panels.value.length - 1 - index }[event.key]
    if (delta === undefined) return
    event.preventDefault()
    const key = panels.value[(index + delta + panels.value.length) % panels.value.length][0]
    activePanel.value = key
    document.getElementById('learning-studio-tab-' + key)?.focus()
}
const editingLesson = ref(null)
const replyForms = ref({})
const uploadState = ref({ key: '', error: '' })
const assetUploading = ref(false)
const newCoursePanel = ref(null)
const newCourseTitleInput = ref(null)
const languageName = (value) => lx(value)
const courseVariantLocales = (course) => new Set(
    (course?.translations || course?.translation_variants || []).map((variant) => variant.locale || variant.language),
)

const courseCategories = computed(() => [
    ['training', tx('learning_studio.categories.training', 'Training')],
    ['nutrition', tx('learning_studio.categories.nutrition', 'Ernährung')],
    ['mindset', tx('learning_studio.categories.mindset', 'Mindset')],
    ['tactics', tx('learning_studio.categories.tactics', 'Taktik')],
    ['rehab', tx('learning_studio.categories.rehab', 'Reha & Prävention')],
    ['coaching', tx('learning_studio.categories.coaching', 'Coaching')],
    ['club_management', tx('learning_studio.categories.club_management', 'Vereinsführung')],
])

const levels = computed(() => [
    ['beginner', tx('learning_studio.levels.beginner', 'Einsteiger')],
    ['intermediate', tx('learning_studio.levels.intermediate', 'Fortgeschritten')],
    ['advanced', tx('learning_studio.levels.advanced', 'Ambitioniert')],
    ['pro', tx('learning_studio.levels.pro', 'Profi')],
])

const offerTypes = computed(() => [
    ['course', tx('learning_studio.offer_types.course', 'Kurs')],
    ['block', tx('learning_studio.offer_types.block', 'Block')],
    ['single_session', tx('learning_studio.offer_types.single_session', 'Einzeltermin')],
    ['multi_pass', tx('learning_studio.offer_types.multi_pass', 'Mehrfachkarte')],
    ['camp', tx('learning_studio.offer_types.camp', 'Feriencamp')],
    ['training_camp', tx('learning_studio.offer_types.training_camp', 'Trainingslager')],
])
const offerTypeLabel = (value) => offerTypes.value.find(([key]) => key === value)?.[1] || value || tx('learning_studio.offer_types.course', 'Kurs')

const lessonTypes = computed(() => [
    ['lesson', tx('learning_studio.lesson_types.lesson', 'Lektion')],
    ['video', tx('learning_studio.lesson_types.video', 'Video')],
    ['exercise', tx('learning_studio.lesson_types.exercise', 'Übung')],
    ['assignment', tx('learning_studio.lesson_types.assignment', 'Aufgabe')],
    ['live_session', tx('learning_studio.lesson_types.live_session', 'Live-Session')],
])

const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatMoney = (cents, currency = 'EUR') => new Intl.NumberFormat(localeCode.value, {
    style: 'currency',
    currency,
}).format(Number(cents || 0) / 100)

const formatMinutes = (minutes) => {
    const value = Number(minutes || 0)
    if (value < 60) return `${value} ${tx('learning_studio.units.minutes', 'Min.')}`
    return `${Math.floor(value / 60)} ${tx('learning_studio.units.hours', 'Std.')} ${value % 60} ${tx('learning_studio.units.minutes', 'Min.')}`
}

const datetimeLocalValue = (value) => value ? String(value).slice(0, 16) : ''

const formatPercent = (part, total) => {
    const base = Number(total || 0)
    if (!base) return '0%'

    return `${Math.round((Number(part || 0) / base) * 100)}%`
}

const uploadLearningAsset = async (purpose, file, onUploaded) => {
    if (!props.selectedCourse || !file || assetUploading.value || (purpose !== 'cover' && lessonForm.processing)) return false

    const courseId = props.selectedCourse.id
    const lessonId = editingLesson.value?.id
    assetUploading.value = true

    uploadState.value = { key: purpose, error: '' }
    const payload = new FormData()
    payload.append('purpose', purpose)
    payload.append('file', file)

    try {
        const response = await window.axios.post(route('auth.learning.studio.uploads.store', props.selectedCourse.id), payload, {
            headers: { 'Content-Type': 'multipart/form-data' },
        })
        if (props.selectedCourse?.id === courseId && (purpose === 'cover' || editingLesson.value?.id === lessonId)) onUploaded(response.data)
    } catch (error) {
        uploadState.value = {
            key: purpose,
            error: error?.response?.data?.message || tx('learning_studio.upload_failed', 'Upload fehlgeschlagen.'),
        }
        return false
    } finally {
        assetUploading.value = false
    }

    uploadState.value = { key: '', error: '' }
    return true
}

const uploadCourseCover = (event) => {
    uploadLearningAsset('cover', event.target.files?.[0], (asset) => {
        courseForm.cover_image = asset.url
    })
    event.target.value = ''
}

const uploadLessonVideo = (event) => {
    uploadLearningAsset('lesson_video', event.target.files?.[0], (asset) => {
        lessonForm.video_url = asset.url
    })
    event.target.value = ''
}

const uploadLessonAttachment = async (event) => {
    const files = Array.from(event.target.files || [])
    const courseId = props.selectedCourse?.id, lessonId = editingLesson.value?.id
    for (const file of files) {
        if (props.selectedCourse?.id !== courseId || editingLesson.value?.id !== lessonId) break
        const uploaded = await uploadLearningAsset('lesson_attachment', file, (asset) => {
            lessonForm.attachments_text = [lessonForm.attachments_text, asset.url].filter(Boolean).join('\n')
        })
        if (!uploaded) break
    }
    event.target.value = ''
}

const statusLabel = (status) => ({
    draft: tx('learning_studio_form.draft', 'Entwurf'),
    review: tx('learning_studio_form.review', 'Zur Prüfung'),
    published: tx('learning_studio_form.published', 'Veröffentlicht'),
    archived: tx('learning_studio_form.archived', 'Archiviert'),
}[status] || status)

const qualityStatusLabel = (status) => ({
    pending: tx('learning_studio_ui.quality_pending', 'Ausstehend'),
    approved: tx('learning_studio_ui.quality_approved', 'Freigegeben'),
    changes_requested: tx('learning_studio_ui.quality_rejected', 'Überarbeitung nötig'),
    rejected: tx('learning_studio_ui.rejected', 'Abgelehnt'),
}[status] || status)

const enrollmentStatusLabel = (status) => ({
    active: tx('learning_studio_ui.enrollment_active', 'Aktiv'),
    completed: tx('learning_studio_ui.enrollment_completed', 'Abgeschlossen'),
    revoked: tx('learning_studio_ui.enrollment_revoked', 'Deaktiviert'),
}[status] || status)

const questionStatusLabel = (status) => ({
    open: tx('learning_studio_ui.question_open', 'Offen'),
    answered: tx('learning_studio_ui.answered', 'Beantwortet'),
    resolved: tx('learning_studio_ui.resolved', 'Erledigt'),
}[status] || status)

const newCourseForm = useForm({
    title: '',
    subtitle: '',
    description: '',
    category: 'training',
    offer_type: 'course',
    sport_type: '',
    level: 'beginner',
    language: 'de',
    cover_image: '',
    status: 'draft',
    is_public: false,
    is_free: true,
    price: '',
    capacity: '',
    registration_deadline_at: '',
    starts_at: '',
    ends_at: '',
    learning_goals_text: '',
    requirements_text: '',
    target_groups_text: '',
    sales_points_text: '',
    faq_items_text: '',
    guarantee_text: '',
    certificate_logo_url: '',
    certificate_signature_name: '',
    certificate_footer_text: '',
    tags_text: '',
    translation_of_id: '',
})

const courseForm = useForm({
    title: '',
    subtitle: '',
    description: '',
    category: 'training',
    offer_type: 'course',
    sport_type: '',
    level: 'beginner',
    language: 'de',
    cover_image: '',
    status: 'draft',
    is_public: false,
    is_free: true,
    price: '',
    capacity: '',
    registration_deadline_at: '',
    starts_at: '',
    ends_at: '',
    learning_goals_text: '',
    requirements_text: '',
    target_groups_text: '',
    sales_points_text: '',
    faq_items_text: '',
    guarantee_text: '',
    certificate_logo_url: '',
    certificate_signature_name: '',
    certificate_footer_text: '',
    tags_text: '',
})

const sectionForm = useForm({
    title: '',
    description: '',
})

const lessonForm = useForm({
    learning_course_section_id: '',
    title: '',
    type: 'lesson',
    summary: '',
    content: '',
    video_url: '',
    attachments_text: '',
    duration_minutes: '',
    position: '',
    is_preview: false,
    unlock_after_days: 0,
})

const quizForm = useForm({
    questions: [newAssessmentQuestion()],
    learning_lesson_id: '',
    title: '',
    description: '',
    pass_percent: 70,
    question: '',
    options_text: '',
    correct_options_text: '',
    explanation: '',
})

const couponForm = useForm({
    code: '',
    discount_type: 'percent',
    discount_value: 10,
    max_redemptions: '',
    expires_at: '',
    is_active: true,
})

const assignmentForm = useForm({
    grading_mode: 'manual', pass_percent: 70,
    questions: [newAssessmentQuestion('long_text')],
    learning_lesson_id: '',
    title: '',
    instructions: '',
    points: 100,
    due_after_days: '',
    is_required: true,
})

const enrollmentForm = useForm({ email: '' })
const gradingForms = ref({})

const fillCourseForm = () => {
    if (!props.selectedCourse) return

    courseForm.defaults({
        title: props.selectedCourse.title || '',
        subtitle: props.selectedCourse.subtitle || '',
        description: props.selectedCourse.description || '',
        category: props.selectedCourse.category || 'training',
        offer_type: props.selectedCourse.offer_type || 'course',
        sport_type: props.selectedCourse.sport_type || '',
        level: props.selectedCourse.level || 'beginner',
        language: props.selectedCourse.language || 'de',
        cover_image: props.selectedCourse.cover_image || '',
        status: props.selectedCourse.status || 'draft',
        is_public: Boolean(props.selectedCourse.is_public),
        is_free: Boolean(props.selectedCourse.is_free),
        price: props.selectedCourse.price_cents ? String(Number(props.selectedCourse.price_cents) / 100).replace('.', ',') : '',
        capacity: props.selectedCourse.capacity || '',
        registration_deadline_at: datetimeLocalValue(props.selectedCourse.registration_deadline_at),
        starts_at: datetimeLocalValue(props.selectedCourse.starts_at),
        ends_at: datetimeLocalValue(props.selectedCourse.ends_at),
        learning_goals_text: props.selectedCourse.learning_goals_text || '',
        requirements_text: props.selectedCourse.requirements_text || '',
        target_groups_text: props.selectedCourse.target_groups_text || '',
        sales_points_text: props.selectedCourse.sales_points_text || '',
        faq_items_text: props.selectedCourse.faq_items_text || '',
        guarantee_text: props.selectedCourse.guarantee_text || '',
        certificate_logo_url: props.selectedCourse.certificate_logo_url || '',
        certificate_signature_name: props.selectedCourse.certificate_signature_name || '',
        certificate_footer_text: props.selectedCourse.certificate_footer_text || '',
        tags_text: props.selectedCourse.tags_text || '',
    })
    courseForm.reset()
}

watch(() => props.selectedCourse?.id, () => {
    fillCourseForm()
    editingLesson.value = null
    quizEditing.value = null
    assignmentEditing.value = null
    quizForm.reset()
    assignmentForm.reset()
    const forms = {}
    ;(props.selectedCourse?.assignments || []).forEach((assignment) => {
        ;(assignment.submissions || []).forEach((submission) => {
            forms[String(submission.id)] = {
                status: submission.status || 'passed',
                score: submission.score ?? '',
                feedback: submission.feedback || '',
            }
        })
    })
    gradingForms.value = forms
}, { immediate: true })

const allLessons = computed(() => (props.selectedCourse?.sections || []).flatMap((section) => section.lessons || []))


const payloadWithPrice = (form) => ({
    title: form.title,
    subtitle: form.subtitle,
    description: form.description,
    category: form.category,
    offer_type: form.offer_type,
    sport_type: form.sport_type,
    level: form.level,
    language: form.language,
    cover_image: form.cover_image,
    status: form.status,
    is_public: form.is_public,
    is_free: form.is_free,
    price_cents: form.is_free ? 0 : majorToCents(form.price),
    capacity: form.capacity || null,
    registration_deadline_at: form.registration_deadline_at || null,
    starts_at: form.starts_at || null,
    ends_at: form.ends_at || null,
    learning_goals_text: form.learning_goals_text,
    requirements_text: form.requirements_text,
    target_groups_text: form.target_groups_text,
    sales_points_text: form.sales_points_text,
    faq_items_text: form.faq_items_text,
    guarantee_text: form.guarantee_text,
    certificate_logo_url: form.certificate_logo_url,
    certificate_signature_name: form.certificate_signature_name,
    certificate_footer_text: form.certificate_footer_text,
    tags_text: form.tags_text,
    translation_of_id: form.translation_of_id || null,
})

const filterByLanguage = (language) => {
    router.get(route('auth.learning.studio.index'), {
        ...(language ? { language } : {}),

    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        only: ['courses', 'selectedCourse', 'filters', 'canCopyInClub'],
    })
}

const startTranslation = (course, targetLocale) => {
    if (dirty.value && !window.confirm(ui.value.leave)) return
    newCourseForm.reset()
    Object.assign(newCourseForm, {
        title: '',
        subtitle: '',
        description: '',
        category: course.category || 'training',
        offer_type: course.offer_type || 'course',
        sport_type: course.sport_type || '',
        level: course.level || 'beginner',
        language: targetLocale,
        cover_image: course.cover_image || '',
        status: 'draft',
        is_public: false,
        is_free: Boolean(course.is_free),
        price: course.price_cents ? String(Number(course.price_cents) / 100).replace('.', ',') : '',
        capacity: course.capacity || '',
        registration_deadline_at: datetimeLocalValue(course.registration_deadline_at),
        starts_at: datetimeLocalValue(course.starts_at),
        ends_at: datetimeLocalValue(course.ends_at),
        learning_goals_text: '',
        requirements_text: '',
        target_groups_text: '',
        sales_points_text: '',
        faq_items_text: '',
        guarantee_text: '',
        certificate_logo_url: course.certificate_logo_url || '',
        certificate_signature_name: course.certificate_signature_name || '',
        certificate_footer_text: '',
        tags_text: '',
        translation_of_id: course.id,
    })
    showCreation()
}

// Only the initial form is cached. Existing courses always use their server state.
const cached = ref(false)
const previewCover = ref('')
function refreshCover() {
    const url = newCourseForm.cover_image?.trim()
    previewCover.value = /^https:\/\//i.test(url) ? url : ''
}
const draftFields = ['title', 'subtitle', 'category', 'offer_type', 'level', 'language', 'sport_type',
    'description', 'learning_goals_text', 'target_groups_text', 'cover_image']
const draftKey = props.createMode && page.props.auth?.user?.id
    ? 'studio:new:' + page.props.auth.user.id : null
let restoring = false
function clearDraft() {
    if (!draftKey) return
    try { sessionStorage.removeItem(draftKey) } catch { /* Storage may be disabled. */ }
    cached.value = false
}
onMounted(() => {
    if (!props.createMode) return
    newCourseTitleInput.value?.focus()
    if (!draftKey) return
    restoring = true
    try {
        const saved = JSON.parse(sessionStorage.getItem(draftKey))
        if (saved?.expires > Date.now()) {
            for (const field of draftFields) {
                if (typeof saved.fields[field] === 'string') newCourseForm[field] = saved.fields[field]
            }
            refreshCover()
            cached.value = true
        } else clearDraft()
    } catch { clearDraft() }
    finally { restoring = false }
})
watch(() => draftFields.map(field => newCourseForm[field]), () => {
    if (restoring || !draftKey || !creating.value) return
    const fields = Object.fromEntries(draftFields.map(field => [field, newCourseForm[field]]))
    try {
        sessionStorage.setItem(draftKey, JSON.stringify({ fields, expires: Date.now() + 86400000 }))
        cached.value = true
    } catch { cached.value = false }
}, { flush: 'sync' })

const createCourse = () => {
    if (newCourseForm.processing || certificateUploading.value) return
    newCourseForm
        .transform(() => payloadWithPrice(newCourseForm))
        .post(route('auth.learning.studio.courses.store'), {
            preserveScroll: false,
            onSuccess: () => { creating.value = false; clearDraft(); newCourseForm.reset(); activePanel.value = 'structure' },
        })
}

const updateCourse = (advance = false) => {
    if (!props.selectedCourse || courseForm.processing || certificateUploading.value || assetUploading.value) return
    if (guided.value && detailStep.value !== 3) {
        courseForm.status = props.selectedCourse.status
        courseForm.is_public = Boolean(props.selectedCourse.is_public)
    }
    courseForm
        .transform(() => payloadWithPrice(courseForm))
        .put(route('auth.learning.studio.courses.update', props.selectedCourse.id), {
            preserveScroll: true,
            onSuccess: () => {
                if (advance) nextTick(() => goToStep(detailStep.value === 0 ? 1 : 3))
            },
            onError: errors => {
                if (!guided.value) return
                const field = Object.keys(errors)[0]
                detailStep.value = ['title', 'subtitle', 'cover_image', 'category', 'level', 'language', 'sport_type', 'description', 'offer_type'].includes(field)
                    ? 0 : ['status', 'is_public'].includes(field) ? 3 : 2
            },
        })
}

const createSection = () => {
    if (!props.selectedCourse) return
    sectionForm.post(route('auth.learning.studio.sections.store', props.selectedCourse.id), {
        preserveScroll: true,
        onSuccess: () => sectionForm.reset(),
    })
}

const resetLessonForm = () => {
    if (assetUploading.value) return
    editingLesson.value = null
    lessonForm.defaults({
        learning_course_section_id: props.selectedCourse?.sections?.[0]?.id || '',
        title: '',
        type: 'lesson',
        summary: '',
        content: '',
        video_url: '',
        attachments_text: '',
        duration_minutes: '',
        position: '',
        is_preview: false,
        unlock_after_days: 0,
    })
    lessonForm.reset()
}

watch(() => props.selectedCourse?.sections?.[0]?.id, resetLessonForm, { immediate: true })

const editLesson = (lesson) => {
    if (assetUploading.value) return
    editingLesson.value = lesson
    lessonForm.defaults({
        learning_course_section_id: lesson.learning_course_section_id || '',
        title: lesson.title || '',
        type: lesson.type || 'lesson',
        summary: lesson.summary || '',
        content: lesson.content || '',
        video_url: lesson.video_url || '',
        attachments_text: (lesson.attachments || []).map((item) => item.url || item).join('\n'),
        duration_minutes: lesson.duration_minutes || '',
        position: lesson.position || '',
        is_preview: Boolean(lesson.is_preview),
        unlock_after_days: lesson.unlock_after_days || 0,
    })
    lessonForm.reset()
    selectPanel('structure', 'lessons')
}

const submitLesson = () => {
    if (assetUploading.value) return
    if (!props.selectedCourse) return

    const url = editingLesson.value
        ? route('auth.learning.studio.lessons.update', [props.selectedCourse.id, editingLesson.value.id])
        : route('auth.learning.studio.lessons.store', props.selectedCourse.id)

    const options = {
        preserveScroll: true,
        onSuccess: resetLessonForm,
    }

    editingLesson.value ? lessonForm.put(url, options) : lessonForm.post(url, options)
}

const moveLesson = (section, lesson, direction) => {
    if (!props.selectedCourse) return

    const lessons = [...(section.lessons || [])].sort((a, b) => (a.position || 0) - (b.position || 0))
    const index = lessons.findIndex((item) => item.id === lesson.id)
    const targetIndex = index + direction

    if (index < 0 || targetIndex < 0 || targetIndex >= lessons.length) return

    const reordered = [...lessons]
    const moved = reordered.splice(index, 1)[0]
    reordered.splice(targetIndex, 0, moved)

    router.put(route('auth.learning.studio.lessons.reorder', props.selectedCourse.id), {
        lessons: reordered.map((item, itemIndex) => ({ id: item.id, position: itemIndex + 1 })),
    }, { preserveScroll: true })
}

const deleteLesson = async (lesson) => {
    if (!props.selectedCourse) return

    const confirmed = await confirmDialog({
        title: 'Lektion löschen',
        message: `Soll die Lektion "${lesson.title}" wirklich gelöscht werden?`,
        confirmLabel: 'Löschen',
        danger: true,
    })

    if (!confirmed) return

    router.delete(route('auth.learning.studio.lessons.destroy', [props.selectedCourse.id, lesson.id]), { preserveScroll: true })
}

const createQuiz = () => {
    if (!props.selectedCourse) return
    if (quizImageBusy.value || quizForm.processing) return
    const problem = assessmentEditorError(quizForm.questions,true)
    if (problem) { quizForm.setError('questions',ax(problem)); return }
    const name = quizEditing.value ? 'auth.learning.studio.quizzes.update' : 'auth.learning.studio.quizzes.store'
    quizForm[quizEditing.value ? 'put' : 'post'](route(name,quizEditing.value ? [props.selectedCourse.id,quizEditing.value.id] : props.selectedCourse.id), {
        preserveScroll: true,
        onSuccess: () => { quizForm.reset(); ;quizEditing.value=null },
    })
}
const editQuiz = quiz => {
    if (quizImageBusy.value || quizForm.processing) return
    quizEditing.value=quiz
    Object.assign(quizForm,{title:quiz.title,description:quiz.description||'',pass_percent:quiz.pass_percent,learning_lesson_id:quiz.learning_lesson_id||'',questions:editableAssessmentQuestions(quiz.questions)})
    quizForm.clearErrors()
}
const gradeQuiz = (quiz,attempt,payload) => router.put(route('auth.learning.studio.quiz-attempts.update',[props.selectedCourse.id,quiz.id,attempt.id]),payload,{preserveScroll:true})

const deleteQuiz = async (quiz) => {
    if (!props.selectedCourse) return

    const confirmed = await confirmDialog({
        title: 'Quiz löschen',
        message: `Soll das Quiz "${quiz.title}" wirklich gelöscht werden?`,
        confirmLabel: 'Löschen',
        danger: true,
    })

    if (!confirmed) return

    router.delete(route('auth.learning.studio.quizzes.destroy', [props.selectedCourse.id, quiz.id]), { preserveScroll: true })
}

const createCoupon = () => {
    if (!props.selectedCourse) return
    couponForm.post(route('auth.learning.studio.coupons.store', props.selectedCourse.id), {
        preserveScroll: true,
        onSuccess: () => couponForm.reset('code', 'discount_value', 'max_redemptions', 'expires_at'),
    })
}

const createAssignment = () => {
    if (!props.selectedCourse) return
    if (assignmentImageBusy.value || assignmentForm.processing) return
    const problem=assessmentEditorError(assignmentForm.questions,assignmentForm.grading_mode==='automatic')
    if(assignmentForm.grading_mode==='automatic' && assignmentForm.questions.some(q=>q.question_type==='long_text')) {assignmentForm.setError('questions',ax('automatic_fixed_only'));return}
    if(problem){assignmentForm.setError('questions',ax(problem));return}
    const name=assignmentEditing.value?'auth.learning.studio.assignments.update':'auth.learning.studio.assignments.store'
    assignmentForm[assignmentEditing.value?'put':'post'](route(name,assignmentEditing.value?[props.selectedCourse.id,assignmentEditing.value.id]:props.selectedCourse.id), {
        preserveScroll: true,
        onSuccess: () => {assignmentForm.reset();assignmentEditing.value=null},
    })
}
const editAssignment = assignment => {
    if(assignmentImageBusy.value||assignmentForm.processing)return
    assignmentEditing.value=assignment
    Object.assign(assignmentForm,{grading_mode:assignment.grading_mode||'manual',pass_percent:assignment.pass_percent??70,title:assignment.title,instructions:assignment.instructions||'',points:assignment.points,due_after_days:assignment.due_after_days??'',is_required:assignment.is_required,learning_lesson_id:assignment.learning_lesson_id||'',questions:editableAssessmentQuestions(assignment.questions)})
    assignmentForm.clearErrors()
}

const grantEnrollment = () => {
    if (!props.selectedCourse) return
    enrollmentForm.post(route('auth.learning.studio.enrollments.store', props.selectedCourse.id), {
        preserveScroll: true,
        onSuccess: () => enrollmentForm.reset(),
    })
}

const revokeEnrollment = async (enrollment) => {
    if (!props.selectedCourse) return

    const confirmed = await confirmDialog({
        title: 'Zugang deaktivieren',
        message: `Soll ${enrollment.user?.name || 'dieser Person'} der Zugang zum Kurs „${props.selectedCourse.title}“ wirklich entzogen werden?`,
        confirmLabel: 'Deaktivieren',
        danger: true,
    })

    if (!confirmed) return

    router.put(route('auth.learning.studio.enrollments.revoke', [props.selectedCourse.id, enrollment.id]), {}, { preserveScroll: true })
}

const gradeSubmission = (submission) => {
    if (!props.selectedCourse) return
    const form = gradingForms.value[String(submission.id)] || { status: 'passed', score: submission.score ?? '', feedback: submission.feedback || '' }
    router.put(route('auth.learning.studio.assignment-submissions.update', [props.selectedCourse.id, submission.id]), form, { preserveScroll: true })
}

const updateQuestionStatus = (question, status) => {
    if (!props.selectedCourse) return

    router.put(route('auth.learning.studio.comments.update', [props.selectedCourse.id, question.id]), {
        status,
    }, { preserveScroll: true })
}

const submitQuestionReply = (question) => {
    if (!props.selectedCourse) return

    router.post(route('auth.learning.studio.comments.replies.store', [props.selectedCourse.id, question.id]), {
        body: replyForms.value[String(question.id)] || '',
    }, {
        preserveScroll: true,
        onSuccess: () => {
            replyForms.value = {
                ...replyForms.value,
                [String(question.id)]: '',
            }
        },
    })
}
onMounted(async () => {
    const query = new URLSearchParams(window.location.search)
    const submission = query.get('submission'), assignment = query.get('assignment')
    if (submission || assignment) { activePanel.value='assignments'; await nextTick(); document.getElementById(submission ? `submission-${submission}` : `assignment-${assignment}`)?.scrollIntoView({block:'center'}) }
})
</script>

<template>
    <Head :title="tx('learning_studio.page_title', 'Airmius Lernplattform')" />
    <LearningDeleteDialog :target="deleteTarget" :busy="deleting" :error="page.props.errors?.confirmation" @close="deleteTarget = null" @confirm="deleteLearningContent" />

    <div class="studio min-w-0 space-y-5 text-primary">
        <p v-if="page.props.flash?.success" role="status" class="rounded-xl bg-success/10 p-3 text-readable-emerald">{{ page.props.flash.success }}</p>
        <section v-if="!canCreateCourses" class="surface-card p-4">
            <p>{{ creatorLabels.required }}</p>
            <Link :href="route('auth.learning.creator.index')" class="font-semibold text-readable-accent underline">{{ creatorLabels.title || ui.create }}</Link>
        </section>

        <article v-if="creating && canCreateCourses" ref="newCoursePanel" class="mx-auto max-w-6xl space-y-5">
            <button type="button" class="mb-4 text-sm font-semibold text-readable-accent" @click="closeCreation">‹ {{ ui.back }}</button>
            <h1 class="text-2xl font-bold">{{ ui.new }}</h1>
            <CourseSteps :labels="ui.steps" :current="0" locked />
            <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <form class="surface-card grid gap-4 p-5 sm:p-7" @submit.prevent="createCourse">
                        <p v-if="newCourseForm.translation_of_id" class="rounded-lg border border-air-blue/30 bg-air-blue/10 px-3 py-2 text-xs leading-relaxed text-readable-accent">
                            {{ lx('translation_source', { title: courses.find((course) => course.id === newCourseForm.translation_of_id)?.title || selectedCourse?.title || '' }) }}
                        </p>
                        <label class="grid min-w-0 gap-1 text-sm font-medium">
                            <span>{{ tx('learning_studio_ui.course_title', 'Kurstitel') }}</span>
                            <input ref="newCourseTitleInput" v-model="newCourseForm.title" required maxlength="255" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                        </label>
                        <div class="grid gap-4">
                        <label class="grid min-w-0 gap-1 text-sm font-medium">
                            <span>{{ tx('learning_studio_ui.course_subtitle', 'Kurzversprechen') }}</span>
                            <input v-model="newCourseForm.subtitle" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                        </label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.category', 'Kategorie') }}</span>
                                <select v-model="newCourseForm.category" :aria-label="tx('learning_studio_form.category', 'Kategorie')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="[value, label] in courseCategories" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.offer_type', 'Angebotsart') }}</span>
                                <select v-model="newCourseForm.offer_type" :aria-label="tx('learning_studio_form.offer_type', 'Angebotsart')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="[value, label] in offerTypes" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.level', 'Niveau') }}</span>
                                <select v-model="newCourseForm.level" :aria-label="tx('learning_studio_form.level', 'Niveau')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="[value, label] in levels" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ lx('content_language') }}</span>
                                <select v-model="newCourseForm.language" :aria-label="lx('content_language')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="supportedLocale in supportedLocales" :key="supportedLocale" :value="supportedLocale">{{ languageName(supportedLocale) }}</option>
                                </select>
                            </label>
                        </div>
                        <p v-if="newCourseForm.errors.language" class="text-sm text-readable-red">{{ newCourseForm.errors.language }}</p>
                        <p v-if="newCourseForm.translation_of_id" class="text-xs leading-relaxed text-secondary">{{ lx('translation_hint') }}</p>
                        <label class="grid min-w-0 gap-1 text-sm font-medium">
                            <span>{{ tx('learning_studio_ui.sport', 'Sportart, z. B. Fußball') }}</span>
                            <input v-model="newCourseForm.sport_type" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                        </label>
                        <label class="grid min-w-0 gap-1 text-sm font-medium">
                            <span>{{ tx('learning_studio_ui.course_description', 'Worum geht es in diesem Kurs?') }}</span>
                            <textarea v-model="newCourseForm.description" rows="4" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                        </label>
                        <details :open="!!newCourseForm.errors.cover_image" class="border-t border-border pt-3">
                            <summary class="cursor-pointer py-2 font-semibold">{{ ui.more }}</summary>
                            <div class="mt-2 grid gap-4">
                        <label class="grid min-w-0 gap-1 text-sm font-medium">
                            <span>{{ tx('learning_studio_ui.learning_goals', 'Lernziele, je Zeile eins') }}</span>
                            <textarea v-model="newCourseForm.learning_goals_text" rows="3" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            {{ ui.target }}
                            <textarea v-model="newCourseForm.target_groups_text" rows="2" class="rounded-lg border-border bg-inputBg"></textarea>
                        </label>
                        <label class="grid gap-1 text-sm font-medium">
                            {{ tx('learning_studio_form.cover_url', 'Cover-Bild URL') }}
                            <input v-model="newCourseForm.cover_image" type="url" maxlength="500" class="rounded-lg border-border bg-inputBg" @change="refreshCover">
                        </label>
                            </div>
                        </details>
                        </div>
                        <p v-if="cached" role="status" class="text-sm text-secondary">{{ ui.local }}</p>
                        <p v-for="(message, field) in newCourseForm.errors" :key="field" role="alert" class="text-readable-red">{{ message }}</p>
                        <button type="submit" class="min-h-12 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="newCourseForm.processing || certificateUploading">
                            {{ ui.draftNext }}
                        </button>
                    </form>
                    <aside class="surface-card overflow-hidden xl:sticky xl:top-24">
                        <div class="grid aspect-video place-items-center bg-air-blue/10 text-readable-accent">
                            <img v-if="previewCover" :src="previewCover" alt="" referrerpolicy="no-referrer" class="aspect-video w-full object-cover" @error="previewCover = ''">
                            <svg v-else viewBox="0 0 64 48" class="w-16" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 17 32 4l29 13-29 13zM14 23v12q18 12 36 0V23M4 17v20"/>
                                <circle cx="4" cy="39" r="2"/>
                            </svg>
                        </div>
                        <div class="space-y-3 p-5">
                            <p class="text-xs font-bold uppercase tracking-wide text-readable-accent">{{ ui.preview }}</p>
                            <h2 class="text-xl font-bold">{{ newCourseForm.title || ui.new }}</h2>
                            <p class="text-sm">{{ newCourseForm.subtitle }}</p>
                            <p class="text-sm text-secondary">{{ levels.find(([value]) => value === newCourseForm.level)?.[1] }} · {{ languageName(newCourseForm.language) }}</p>
                            <p class="border-t border-border pt-3 text-sm text-secondary">{{ ui.draftHint }}</p>
                        </div>
                    </aside>
            </div>
        </article>
        <section v-else-if="!inEditor" class="space-y-5">
            <header class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p class="text-sm font-bold text-readable-accent">{{ ui.studio }}</p>
                    <h1 class="mt-1 text-3xl font-bold">{{ ui.overview }} <span class="text-secondary">{{ courses.length }}</span></h1>
                </div>
                <Link v-if="canCreateCourses && creatorLabels.mine" :href="route('auth.learning.creator.index')" class="font-semibold text-readable-accent underline">{{ creatorLabels.mine }}</Link>
                <Link v-if="canCreateCourses && (courses.length || filters.language)" :href="route('auth.learning.studio.create')" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-buttonPrimary px-5 font-semibold text-buttonTextPrimary">
                    <i class="las la-plus" aria-hidden="true"></i> {{ ui.new }}
                </Link>
            </header>
            <div v-if="courses.length" class="grid grid-cols-2 gap-3">
                <p class="surface-card p-4">{{ ui.drafts }} <strong class="ms-2">{{ courses.filter(c => c.status === 'draft').length }}</strong></p>
                <p class="surface-card p-4">{{ tx('learning_studio_ui.panel_students','Teilnehmer') }} <strong class="ms-2">{{ courses.reduce((sum,c) => sum + Number(c.enrollments_count || 0), 0) }}</strong></p>
            </div>
            <article v-if="canCreateCourses && !courses.length && !filters.language" class="surface-card space-y-4 p-8 text-center">
                <i class="las la-graduation-cap text-5xl text-readable-accent" aria-hidden="true"></i>
                <h2 class="text-xl font-bold">{{ tx('learning_studio_ui.no_courses', 'Noch kein Kurs angelegt.') }}</h2>
                <p class="text-secondary">{{ ui.draftHint }}</p>
                <Link :href="route('auth.learning.studio.create')" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-buttonPrimary px-5 font-semibold text-buttonTextPrimary">
                    <i class="las la-plus" aria-hidden="true"></i>{{ ui.first }}
                </Link>
            </article>
            <article v-else class="surface-card overflow-hidden">
                <div class="grid gap-3 border-b border-border p-4 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_auto_auto]">
                    <input v-model="search" type="search" :placeholder="ui.search" :aria-label="ui.search" class="rounded-lg border-border bg-inputBg sm:col-span-2 lg:col-span-1">
                    <select v-model="statusFilter" :aria-label="ui.all" class="rounded-lg border-border bg-inputBg">
                        <option value="">{{ ui.all }}</option>
                        <option v-for="status in ['draft','review','published','archived']" :key="status" :value="status">{{ statusLabel(status) }}</option>
                    </select>
                        <select :value="filters.language || ''" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="lx('content_language')" @change="filterByLanguage($event.target.value)">
                            <option value="">{{ lx('all_languages') }}</option>
                            <option v-for="supportedLocale in supportedLocales" :key="supportedLocale" :value="supportedLocale">{{ languageName(supportedLocale) }}</option>
                        </select>
                </div>
                <div class="divide-y divide-border">
                    <Link v-for="course in filteredCourses" :key="course.id" :href="route('auth.learning.studio.index', { course: course.id, language: filters.language || undefined })"
                        class="flex flex-wrap items-center gap-4 p-5 transition hover:bg-muted focus-visible:bg-muted">
                        <div class="hidden h-14 w-14 items-center justify-center rounded-xl bg-air-blue/10 text-3xl text-readable-accent sm:flex"><i class="las la-book-open" aria-hidden="true"></i></div>
                        <div class="min-w-0 flex-1 basis-52">
                            <h2 class="text-lg font-bold">{{ course.title }}</h2>
                            <p class="mt-1 text-sm text-secondary">{{ languageName(course.language) }} · {{ offerTypeLabel(course.offer_type) }} · {{ levels.find(([key]) => key === course.level)?.[1] }} · {{ ui.lessons }} {{ course.lessons_count }}</p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-sm font-semibold" :class="course.status === 'published' ? 'bg-success/10 text-readable-emerald' : 'bg-muted text-primary'">{{ statusLabel(course.status) }}</span>
                        <span class="inline-flex min-h-11 items-center gap-2 font-semibold text-readable-accent">{{ ui.edit }} <i class="las la-arrow-right rtl:rotate-180" aria-hidden="true"></i></span>
                    </Link>
                    <div v-if="!filteredCourses.length" class="p-8 text-center" role="status">
                        <p>{{ search || statusFilter || filters.language ? ui.empty : tx('learning_studio_ui.no_courses', 'Noch kein Kurs angelegt.') }}</p>
                        <button v-if="search || statusFilter || filters.language" type="button" class="mt-3 font-semibold text-readable-accent" @click="search = ''; statusFilter = ''; filters.language && filterByLanguage('')">{{ ui.reset }}</button>
                    </div>
                </div>
            </article>
        </section>

        <section v-else-if="selectedCourse" class="min-w-0 space-y-4">
            <CourseSteps v-if="guided" :labels="ui.steps" :current="currentStep" @select="goToStep" />
            <header class="surface-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 p-5">
                    <div class="min-w-0 flex-1 basis-64">
                        <Link :href="route('auth.learning.studio.index', { language: filters.language || undefined })" class="text-sm font-semibold text-readable-accent">‹ {{ ui.overview }}</Link>
                        <h1 class="mt-2 text-2xl font-bold">{{ selectedCourse.title }}</h1>
                        <p class="mt-1 text-sm text-secondary">{{ statusLabel(selectedCourse.status) }} · {{ languageName(selectedCourse.language) }} · {{ ui.lessons }} {{ allLessons.length }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <span role="status" class="text-sm font-semibold">{{ dirty ? ui.dirty : courseForm.recentlySuccessful ? ui.save : '' }}</span>
                        <button v-if="canCreateCourses && (!selectedCourse.club_id || canCopyInClub)" type="button" :aria-expanded="copying" class="rounded-lg border border-border px-4 py-3 text-sm font-semibold"
                            @click="copying = !copying; copyForm.title = (ui.copy + ' · ' + selectedCourse.title).slice(0,255)">{{ ui.duplicate }}</button>
                        <a v-if="selectedCourse.preview_url" :href="selectedCourse.preview_url" target="_blank" rel="noopener" class="rounded-lg border border-border px-4 py-3 text-sm font-semibold">{{ tx('learning_studio_ui.view_as_student', 'Als Teilnehmer ansehen') }} ↗</a>
                        <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-3 text-sm font-semibold text-buttonTextPrimary" @click="selectPanel('details', 'status')">{{ ui.publish }}</button>
                    </div>
                </div>
                <form v-if="copying" class="flex flex-wrap items-end gap-3 border-t border-border p-5" @submit.prevent="duplicate">
                    <label class="grid flex-1 gap-1 text-sm">{{ tx('learning_studio_ui.course_title','Kurstitel') }}
                        <input v-model="copyForm.title" required maxlength="255" class="rounded-lg border-border bg-inputBg">
                    </label>
                    <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary" :disabled="copyForm.processing">{{ ui.duplicate }}</button>
                    <p v-if="copyForm.errors.title" role="alert">{{ copyForm.errors.title }}</p>
                </form>
                <details ref="checklist" class="border-t border-border">
                    <summary class="cursor-pointer p-4 font-semibold">{{ ui.check }} · {{ selectedCourse.publish_checklist?.done_count || 0 }}/{{ selectedCourse.publish_checklist?.items?.length || 0 }}
                        <progress class="ms-2 h-2 w-24 rounded-full accent-air-blue" :value="selectedCourse.publish_checklist?.done_count || 0" :max="selectedCourse.publish_checklist?.items?.length || 1" :aria-label="ui.check"></progress>
                    </summary>
                    <div class="grid gap-2 px-4 pb-4 sm:grid-cols-2 lg:grid-cols-3">
                        <button v-for="item in selectedCourse.publish_checklist?.items || []" :key="item.key" type="button" class="flex min-h-11 items-center gap-2 rounded-lg border border-border px-3 text-start text-sm hover:bg-muted" @click="jumpToCheck(item.key)">
                            <i :class="item.done ? 'las la-check-circle text-readable-emerald' : 'las la-circle text-secondary'" aria-hidden="true"></i>
                            <span class="sr-only">{{ item.done ? tx('learning_studio_ui.ready','Bereit') : tx('learning_studio_ui.still_open','Noch offen') }}</span>
                            {{ item.label }} <i class="las la-angle-right ms-auto rtl:rotate-180" aria-hidden="true"></i>
                        </button>
                    </div>
                </details>
                <details class="border-t border-border">
                    <summary class="cursor-pointer p-4 text-sm font-semibold">{{ ui.stats }} <span v-if="selectedCourse.analytics?.critical_security_events_24h" class="text-readable-red">⚠ {{ selectedCourse.analytics.critical_security_events_24h }}</span></summary>
                    <div class="grid gap-3 border-t border-border p-5 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.average', 'Durchschnitt') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.average_progress || 0 }}%</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.completions', 'Abschlüsse') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.completed_enrollments || 0 }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.open_questions', 'Offene Fragen') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.open_questions || 0 }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.rating', 'Bewertung') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.average_rating || '-' }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.sales', 'Verkäufe') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.sales_count || 0 }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.net_revenue', 'Umsatz netto') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ formatMoney(selectedCourse.analytics?.net_revenue_cents || 0, selectedCourse.currency) }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.pending_payments', 'Offene Zahlungen') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.pending_sales_count || 0 }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.refunds', 'Refund/Storno') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.cancelled_sales_count || 0 }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.security_24h', 'Security 24h') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.security_events_24h || 0 }}</p>
                        </div>
                        <div class="rounded-lg border border-border bg-bg p-3">
                            <p class="text-xs uppercase text-secondary">{{ tx('learning_studio_ui.video_block_24h', 'Video-Block 24h') }}</p>
                            <p class="mt-1 text-xl font-bold text-primary">{{ selectedCourse.analytics?.blocked_video_attempts_24h || 0 }}</p>
                        </div>
                    </div>
                        <div v-if="selectedCourse.security_events?.length" class="mt-5 rounded-lg border border-border bg-bg p-4">
                            <div class="flex items-center justify-between gap-3">
                                <p class="text-xs font-semibold uppercase text-secondary">{{ tx('learning_studio_ui.monitoring', 'Monitoring') }}</p>
                                <span v-if="selectedCourse.analytics?.critical_security_events_24h" class="rounded-full bg-error/10 px-2 py-1 text-xs font-semibold text-readable-red">
                                    {{ selectedCourse.analytics.critical_security_events_24h }} {{ tx('learning_studio_ui.critical', 'kritisch') }}
                                </span>
                            </div>
                            <div class="mt-3 grid gap-2">
                                <div v-for="event in selectedCourse.security_events" :key="event.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-3 py-2 text-xs">
                                    <span class="font-semibold text-primary">{{ event.type }}</span>
                                    <span class="text-secondary">{{ event.lesson_title || 'Kurs' }}</span>
                                    <span class="text-secondary">{{ event.user?.email || 'Unbekannt' }}</span>
                                    <span :class="event.severity === 'critical' ? 'text-readable-red' : 'text-readable-amber'" class="font-semibold">{{ event.severity }}</span>
                                </div>
                            </div>
                        </div>
                </details>
            </header>
            <div ref="editorTop" tabindex="-1" class="studio-layout grid items-start gap-4 outline-none">
                <nav class="surface-card p-2" :aria-label="ui.studio">
                    <select class="w-full rounded-lg border-border bg-inputBg" :value="activePanel" :aria-label="ui.studio" @change="selectPanel($event.target.value)">
                        <option v-for="[key, label] in panels" :key="key" :value="key">{{ label }}</option>
                    </select>
                    <div class="studio-tabs flex-col gap-1" role="tablist" aria-orientation="vertical" :aria-label="ui.studio">
                        <button v-for="(panel, index) in panels" :key="panel[0]" :id="'learning-studio-tab-' + panel[0]" type="button" role="tab"
                            :aria-selected="activePanel === panel[0]" :tabindex="activePanel === panel[0] ? 0 : -1"
                            :aria-controls="'learning-studio-panel-' + panel[0]" @keydown="moveTab($event, index)" @click="activePanel = panel[0]"
                            class="flex min-h-11 items-center gap-2 rounded-lg px-3 text-start text-sm font-semibold"
                            :class="[activePanel === panel[0] ? 'bg-buttonPrimary text-buttonTextPrimary' : 'hover:bg-muted', index === 5 && 'mt-3']">
                            <i :class="panel[2]" aria-hidden="true"></i>{{ panel[1] }}
                            <span v-if="panel[0] === 'questions' && selectedCourse.analytics?.open_questions" class="ms-auto">{{ selectedCourse.analytics.open_questions }}</span>
                        </button>
                    </div>
                </nav>
                <div class="min-w-0">
                <div v-if="guided && currentStep === 1" class="mb-3 flex justify-end">
                    <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary" @click="goToStep(2)">{{ ui.next }} · {{ ui.steps[2] }}</button>
                </div>
                <div id="learning-studio-panel-structure" v-show="activePanel === 'structure'" role="tabpanel" aria-labelledby="learning-studio-tab-structure" class="grid gap-4 2xl:grid-cols-[minmax(0,1fr)_24rem]">
                    <article class="surface-card overflow-hidden">
                        <div class="border-b border-border p-5">
                            <h2 class="text-lg font-semibold text-primary">{{ tx('learning_studio_ui.structure_title', 'Kursstruktur') }}</h2>
                            <p class="mt-1 text-sm text-secondary">{{ tx('learning_studio_ui.structure_hint', 'Kapitel, Themen und Lektionen in didaktischer Reihenfolge.') }}</p>
                        </div>
                        <div class="divide-y divide-border">
                            <div v-for="section in selectedCourse.sections" :key="section.id" class="p-5">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <p class="text-xs font-semibold uppercase text-secondary">{{ tx('learning_studio_ui.chapter', 'Kapitel') }} {{ section.position }}</p>
                                        <h3 class="mt-1 text-lg font-semibold text-primary">{{ section.title }}</h3>
                                        <p v-if="section.description" class="mt-1 text-sm text-secondary">{{ section.description }}</p>
                                    </div>
                                    <span class="rounded-full bg-bg px-3 py-1 text-xs font-semibold text-secondary">{{ section.lessons?.length || 0 }} {{ tx('learning_studio_ui.lessons', 'Lektionen') }}</span>
                                    <button type="button" :disabled="deleting" class="rounded-lg border border-error px-3 py-2 text-sm text-readable-red" @click="deleteTarget = { kind: 'section', id: section.id, courseId: selectedCourse.id, title: section.title }">{{ deletionLabels.remove_section }}</button>
                                </div>
                                <div class="mt-4 grid gap-3">
                                    <div
                                        v-for="(lesson, lessonIndex) in section.lessons"
                                        :key="lesson.id"
                                        draggable="true" @dragstart="dragged = { section: section.id, lesson }" @dragend="dragged = null"
                                        @dragover.prevent @drop.prevent="dropLesson(section, lesson)"
                                        class="grid gap-3 rounded-lg border border-border bg-bg p-3 transition hover:border-air-blue md:grid-cols-[minmax(0,1fr)_8rem_auto] md:items-center"
                                    >
                                        <button type="button" class="min-w-0 text-left" @click="editLesson(lesson)">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="rounded-full bg-card px-2 py-0.5 text-xs font-semibold text-secondary">{{ lessonTypes.find(([value]) => value === lesson.type)?.[1] || lesson.type }}</span>
                                                <span v-if="lesson.is_preview" class="rounded-full bg-success/10 px-2 py-0.5 text-xs font-semibold text-readable-emerald">{{ tx('learning_studio_ui.preview', 'Preview') }}</span>
                                                <span v-if="lesson.unlock_after_days" class="rounded-full bg-warning/10 px-2 py-0.5 text-xs font-semibold text-readable-amber">{{ tx('learning_studio_ui.unlock_day', 'Tag') }} {{ lesson.unlock_after_days }}</span>
                                            </div>
                                            <p class="mt-2 font-semibold text-primary">{{ lesson.title }}</p>
                                            <p v-if="lesson.summary" class="mt-1 line-clamp-2 text-sm text-secondary">{{ lesson.summary }}</p>
                                        </button>
                                        <p class="text-sm font-semibold text-secondary">{{ formatMinutes(lesson.duration_minutes) }}</p>
                                        <div class="flex items-center justify-end gap-1">
                                            <button type="button" :disabled="lessonIndex === 0" class="rounded border border-border px-2 py-1 text-xs text-secondary disabled:opacity-50" @click="moveLesson(section, lesson, -1)">{{ tx('learning_studio_ui.move_up', 'Hoch') }}</button>
                                            <button type="button" :disabled="lessonIndex === section.lessons.length - 1" class="rounded border border-border px-2 py-1 text-xs text-secondary disabled:opacity-50" @click="moveLesson(section, lesson, 1)">{{ tx('learning_studio_ui.move_down', 'Runter') }}</button>
                                            <button type="button" class="rounded border border-error/40 px-2 py-1 text-xs text-readable-red" @click="deleteLesson(lesson)">{{ tx('learning_studio_ui.delete', 'Löschen') }}</button>
                                        </div>
                                    </div>
                                    <p v-if="!section.lessons?.length" class="rounded-lg border border-dashed border-border bg-bg p-4 text-sm text-secondary">{{ tx('learning_studio_ui.no_lessons', 'Noch keine Lektionen in diesem Kapitel.') }}</p>
                                </div>
                            </div>
                        </div>
                    </article>

                    <aside class="space-y-4">
                        <article class="surface-card p-5">
                            <h2 class="text-base font-semibold text-primary">{{ tx('learning_studio_ui.add_chapter', 'Kapitel hinzufügen') }}</h2>
                            <form class="mt-4 grid gap-3" @submit.prevent="createSection">
                                <input id="studio-structure" v-model="sectionForm.title" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.chapter_name', 'Kapitelname')">
                                <textarea v-model="sectionForm.description" rows="3" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.short_description', 'Kurzbeschreibung')"></textarea>
                                <button class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">{{ tx('learning_studio_ui.create_chapter', 'Kapitel erstellen') }}</button>
                            </form>
                        </article>

                        <article class="surface-card p-5">
                            <h2 class="text-base font-semibold text-primary">{{ editingLesson ? tx('learning_studio_form.edit_lesson', 'Lektion bearbeiten') : tx('learning_studio_form.add_lesson', 'Lektion hinzufügen') }}</h2>
                            <form class="mt-4 grid gap-3" @submit.prevent="submitLesson">
                                <select v-model="lessonForm.learning_course_section_id" :aria-label="tx('learning_studio_form.section', 'Kapitel')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="section in selectedCourse.sections" :key="section.id" :value="section.id">{{ section.title }}</option>
                                </select>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <input id="studio-lessons" v-model="lessonForm.title" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.lesson_title', 'Lektionstitel')">
                                    <select v-model="lessonForm.type" :aria-label="tx('learning_studio_form.lesson_type', 'Lektionstyp')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                        <option v-for="[value, label] in lessonTypes" :key="value" :value="value">{{ label }}</option>
                                    </select>
                                </div>
                                <textarea v-model="lessonForm.summary" rows="2" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.lesson_summary', 'Was passiert in dieser Lektion?')"></textarea>
                                <textarea v-model="lessonForm.content" rows="7" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.lesson_content', 'Skript, Aufgaben, Hinweise, Coaching-Text')"></textarea>
                                <div class="grid gap-2">
                                    <input v-model="lessonForm.video_url" type="url" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.video_url', 'Video-URL optional')">
                                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-border bg-bg px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                                        <i class="las la-video"></i>
                                        {{ tx('learning_studio_form.upload_video', 'Video hochladen') }}
                                        <input type="file" accept=".mp4,.webm,.mov,.m4v,.mkv,.avi" :disabled="assetUploading || lessonForm.processing" class="sr-only" @change="uploadLessonVideo">
                                    </label>
                                    <p v-if="assetUploading && uploadState.key === 'lesson_video'" class="text-xs text-secondary">{{ tx('learning_studio_form.video_uploading', 'Video wird hochgeladen...') }}</p>
                                    <p v-if="uploadState.error && uploadState.key === 'lesson_video'" class="text-xs text-readable-red">{{ uploadState.error }}</p>
                                </div>
                                <div class="grid gap-2">
                                    <textarea v-model="lessonForm.attachments_text" rows="3" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.attachment_urls', 'Anhang-URLs, je Zeile eine')"></textarea>
                                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-border bg-bg px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                                        <i class="las la-paperclip"></i>
                                        {{ tx('learning_studio_form.upload_material', 'Material hochladen') }}
                                        <input type="file" multiple accept=".png,.jpg,.jpeg,.gif,.webp,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.csv,.txt,.mp4,.webm,.mov,.m4v,.mkv,.avi,.mp3,.wav,.ogg,.m4a" :disabled="assetUploading || lessonForm.processing" class="sr-only" @change="uploadLessonAttachment">
                                    </label>
                                    <p v-if="assetUploading && uploadState.key === 'lesson_attachment'" class="text-xs text-secondary">{{ tx('learning_studio_form.material_uploading', 'Material wird hochgeladen...') }}</p>
                                    <p v-if="uploadState.error && uploadState.key === 'lesson_attachment'" class="text-xs text-readable-red">{{ uploadState.error }}</p>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <input v-model="lessonForm.duration_minutes" type="number" min="0" :aria-label="tx('learning_studio_form.duration', 'Dauer in Minuten')" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.duration', 'Dauer in Minuten')">
                                    <input v-model="lessonForm.position" type="number" min="1" :aria-label="tx('learning_studio_form.position', 'Position')" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.position', 'Position')">
                                </div>
                                <input v-model="lessonForm.unlock_after_days" type="number" min="0" max="3650" :aria-label="tx('learning_studio_form.unlock_after', 'Freischalten nach Tagen ab Einschreibung')" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_form.unlock_after', 'Freischalten nach Tagen ab Einschreibung')">
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <label class="flex items-center gap-2 rounded-lg border border-border bg-bg px-3 py-2 text-sm text-secondary">
                                        <input v-model="lessonForm.is_preview" type="checkbox" class="rounded border-border bg-inputBg">
                                        {{ tx('learning_studio_form.preview_access', 'Als Preview freigeben') }}
                                    </label>
                                </div>
                                <div class="flex flex-col-reverse gap-2 sm:flex-row">
                                    <button v-if="editingLesson" type="button" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary" @click="resetLessonForm">{{ tx('learning_studio_form.new_lesson', 'Neu anlegen') }}</button>
                                    <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="lessonForm.processing || assetUploading">
                                        {{ editingLesson ? tx('learning_studio_form.save_lesson', 'Lektion speichern') : tx('learning_studio_form.create_lesson', 'Lektion erstellen') }}
                                    </button>
                                </div>
                            </form>
                        </article>
                    </aside>
                </div>

                <article id="learning-studio-panel-details" v-show="activePanel === 'details'" role="tabpanel" aria-labelledby="learning-studio-tab-details" class="surface-card p-5">
                    <h2 class="text-lg font-semibold text-primary">{{ tx('learning_studio_form.course_data_title', 'Kursdaten und Veröffentlichung') }}</h2>
                            <div class="mt-4 flex flex-wrap items-center gap-2">
                                <span class="rounded-full border border-border px-3 py-1 text-xs font-semibold uppercase text-secondary">{{ selectedCourse.language }}</span>
                                <button
                                    v-for="targetLocale in supportedLocales.filter((item) => !courseVariantLocales(selectedCourse).has(item))"
                                    :key="targetLocale"
                                    type="button"
                                    class="rounded-full border border-air-blue/40 px-3 py-1 text-xs font-semibold text-readable-accent hover:bg-air-blue/10"
                                    @click="startTranslation(selectedCourse, targetLocale)"
                                >
                                    {{ lx('create_translation') }}: {{ languageName(targetLocale) }}
                                </button>
                            </div>
                    <form class="mt-5 grid gap-4" @submit.prevent="updateCourse()">
                        <fieldset v-if="!guided || detailStep === 0" class="grid min-w-0 gap-4">
                        <div class="grid gap-3 lg:grid-cols-2">
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_ui.course_title', 'Kurstitel') }}</span>
                                <input v-model="courseForm.title" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_ui.course_subtitle', 'Kurzversprechen') }}</span>
                                <input v-model="courseForm.subtitle" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.category', 'Kategorie') }}</span>
                                <select v-model="courseForm.category" :aria-label="tx('learning_studio_form.category', 'Kategorie')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="[value, label] in courseCategories" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.offer_type', 'Angebotsart') }}</span>
                                <select v-model="courseForm.offer_type" :aria-label="tx('learning_studio_form.offer_type', 'Angebotsart')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="[value, label] in offerTypes" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_ui.sport', 'Sportart') }}</span>
                                <input v-model="courseForm.sport_type" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.level', 'Niveau') }}</span>
                                <select v-model="courseForm.level" :aria-label="tx('learning_studio_form.level', 'Niveau')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="[value, label] in levels" :key="value" :value="value">{{ label }}</option>
                                </select>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ lx('content_language') }}</span>
                                <select v-model="courseForm.language" :aria-label="lx('content_language')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option v-for="supportedLocale in supportedLocales" :key="supportedLocale" :value="supportedLocale">{{ languageName(supportedLocale) }}</option>
                                </select>
                            </label>
                            <p v-if="courseForm.errors.language" class="text-sm text-readable-red">{{ courseForm.errors.language }}</p>
                        </div>
                        <div class="grid gap-2">
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.cover_url', 'Cover-Bild URL') }}</span>
                                <input id="studio-cover" v-model="courseForm.cover_image" type="url" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-border bg-bg px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                                <i class="las la-image"></i>
                                {{ tx('learning_studio_form.upload_cover', 'Cover hochladen') }}
                                <input type="file" accept="image/*" class="sr-only" @change="uploadCourseCover">
                            </label>
                            <p v-if="uploadState.key === 'cover'" class="text-xs text-secondary">{{ tx('learning_studio_form.cover_uploading', 'Cover wird hochgeladen...') }}</p>
                            <p v-if="uploadState.error && uploadState.key === 'cover'" class="text-xs text-readable-red">{{ uploadState.error }}</p>
                        </div>
                        <label class="grid min-w-0 gap-1 text-sm font-medium">
                            <span>{{ tx('learning_studio_form.description', 'Beschreibung') }}</span>
                            <textarea id="studio-description" v-model="courseForm.description" rows="5" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                        </label>
                        </fieldset>
                        <fieldset v-if="!guided || detailStep === 2" class="grid min-w-0 gap-4">
                        <div class="grid gap-3 lg:grid-cols-4">
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.capacity', 'Kapazität') }}</span>
                                <input v-model="courseForm.capacity" type="number" min="1" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.registration_deadline', 'Anmeldeschluss') }}</span>
                                <input v-model="courseForm.registration_deadline_at" type="datetime-local" :aria-label="tx('learning_studio_form.registration_deadline', 'Anmeldeschluss')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.starts_at', 'Start') }}</span>
                                <input v-model="courseForm.starts_at" type="datetime-local" :aria-label="tx('learning_studio_form.starts_at', 'Start')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.ends_at', 'Ende') }}</span>
                                <input v-model="courseForm.ends_at" type="datetime-local" :aria-label="tx('learning_studio_form.ends_at', 'Ende')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                        </div>
                        <div class="grid gap-3 lg:grid-cols-3">
                            <textarea id="studio-goals" v-model="courseForm.learning_goals_text" rows="5" class="rounded-lg border-border bg-inputBg text-sm text-primary" placeholder="Lernziele, je Zeile eins"></textarea>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.requirements', 'Voraussetzungen, je Zeile eine') }}</span>
                                <textarea v-model="courseForm.requirements_text" rows="5" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.target_groups', 'Zielgruppen, je Zeile eine') }}</span>
                                <textarea v-model="courseForm.target_groups_text" rows="5" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                            </label>
                        </div>
                        <div class="grid gap-3 lg:grid-cols-3">
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.sales_points', 'Verkaufsargumente, je Zeile eins') }}</span>
                                <textarea id="studio-sales" v-model="courseForm.sales_points_text" rows="4" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.faq', 'FAQ: Frage | Antwort') }}</span>
                                <textarea id="studio-faq" v-model="courseForm.faq_items_text" rows="4" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.guarantee', 'Garantie / Betreuung / Rückfragen') }}</span>
                                <textarea v-model="courseForm.guarantee_text" rows="4" class="rounded-lg border-border bg-inputBg text-sm text-primary"></textarea>
                            </label>
                        </div>
                        <div class="grid gap-3 lg:grid-cols-3">
                            <LearningCertificateLogoField v-model="courseForm.certificate_logo_url" @busy="courseCertificateUploading = $event" />
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.certificate_signature', 'Signatur auf Zertifikat') }}</span>
                                <input v-model="courseForm.certificate_signature_name" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.certificate_footer', 'Zertifikat Fußzeile') }}</span>
                                <input v-model="courseForm.certificate_footer_text" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                            </label>
                        </div>
                        <label class="grid min-w-0 gap-1 text-sm font-medium">
                            <span>{{ tx('learning_studio_form.tags', 'Tags durch Komma trennen') }}</span>
                            <input v-model="courseForm.tags_text" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                        </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                            <label class="flex items-center gap-2 rounded-lg border border-border bg-bg px-3 py-2 text-sm text-secondary">
                                <input id="studio-price" v-model="courseForm.is_free" type="checkbox" class="rounded border-border bg-inputBg">
                                {{ tx('learning_studio_ui.free', 'Kostenlos') }}
                            </label>
                            <input v-if="!courseForm.is_free" v-model="courseForm.price" inputmode="decimal" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.price_euro', 'Preis in Euro')">
                            </div>
                        </fieldset>
                        <fieldset v-if="!guided || detailStep === 3" class="grid min-w-0 gap-4">
                            <section v-if="guided" class="space-y-3 rounded-xl border border-border bg-bg p-5">
                                <p class="text-sm font-bold text-readable-accent">{{ ui.preview }}</p>
                                <h3 class="text-xl font-bold">{{ courseForm.title }}</h3>
                                <p class="whitespace-pre-line">{{ courseForm.description }}</p>
                                <p>{{ languageName(courseForm.language) }} · {{ courseForm.is_free ? tx('learning_studio_ui.free','Kostenlos') : formatMoney(majorToCents(courseForm.price)) }}</p>
                                <details v-for="lesson in allLessons" :key="lesson.id" class="border-t border-border pt-2">
                                    <summary class="cursor-pointer font-semibold">{{ lesson.title }}</summary>
                                    <p class="whitespace-pre-line py-2">{{ lesson.content || lesson.summary }}</p>
                                    <div v-for="task in lesson.assignments" :key="task.id" class="mt-2 rounded-lg border border-border p-3">
                                        <strong>{{ task.title }}</strong>
                                        <p class="whitespace-pre-line">{{ task.instructions }}</p>
                                    </div>
                                </details>
                                <button type="button" class="font-semibold text-readable-accent" @click="checklist.open = true; checklist.scrollIntoView({block:'center'})">{{ ui.check }}</button>
                            </section>
                            <h3 class="font-bold">{{ ui.publish }}</h3>
                            <div class="grid gap-3 sm:grid-cols-2">
                            <label class="grid min-w-0 gap-1 text-sm font-medium">
                                <span>{{ tx('learning_studio_form.status', 'Status') }}</span>
                                <select id="studio-status" v-model="courseForm.status" :aria-label="tx('learning_studio_form.status', 'Status')" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                                    <option value="draft">{{ tx('learning_studio_form.draft', 'Entwurf') }}</option>
                                    <option value="review">{{ tx('learning_studio_form.review', 'Zur Prüfung') }}</option>
                                    <option value="published">{{ tx('learning_studio_form.published', 'Veröffentlicht') }}</option>
                                    <option value="archived">{{ tx('learning_studio_form.archived', 'Archiviert') }}</option>
                                </select>
                            </label>
                            <label class="flex items-center gap-2 rounded-lg border border-border bg-bg px-3 py-2 text-sm text-secondary">
                                <input id="studio-public" v-model="courseForm.is_public" type="checkbox" class="rounded border-border bg-inputBg">
                                {{ tx('learning_studio_form.public', 'Öffentlich sichtbar') }}
                            </label>
                            </div>
                        </fieldset>
                        <p v-for="(message, field) in courseForm.errors" :key="field" role="alert" class="text-readable-red">{{ message }}</p>
                        <button class="justify-self-start rounded-lg bg-buttonPrimary px-5 py-3 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="courseForm.processing || certificateUploading">
                            {{ tx('learning_studio_form.save_course', 'Kursdaten speichern') }}
                        </button>
                        <button v-if="guided && detailStep !== 3" type="button" class="justify-self-start rounded-lg border border-border px-5 py-3 font-semibold" :disabled="courseForm.processing || certificateUploading || assetUploading" @click="updateCourse(true)">
                            {{ detailStep === 0 ? ui.draftNext : ui.saveReview }}
                        </button>
                    </form>
                    <button type="button" :disabled="deleting || certificateUploading" class="mt-4 rounded-lg border border-error px-4 py-2 text-sm text-readable-red" @click="deleteTarget = { kind: 'course', id: selectedCourse.id, title: selectedCourse.title }">{{ deletionLabels.remove_course }}</button>
                </article>

                <article id="learning-studio-panel-sales" v-show="activePanel === 'sales'" role="tabpanel" aria-labelledby="learning-studio-tab-sales" class="surface-card overflow-hidden">
                    <div class="border-b border-border p-5">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('learning_studio_ui.sales_heading', 'Landingpage, Gutscheine und Review') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('learning_studio_ui.sales_intro', 'Alles, was Besucher vor dem Kauf brauchen: Nutzen, FAQ, Rabatte und Qualitätsstatus.') }}</p>
                    </div>
                    <div class="grid gap-5 p-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
                        <div class="grid gap-4">
                            <div class="rounded-lg border border-border bg-bg p-4">
                                <p class="text-xs font-semibold uppercase text-secondary">{{ tx('learning_studio_ui.quality_review', 'Qualitätsreview') }}</p>
                                <p class="mt-2 text-lg font-bold text-primary">{{ qualityStatusLabel(selectedCourse.quality_status || 'pending') }}</p>
                                <p v-if="selectedCourse.quality_note" class="mt-1 text-sm text-secondary">{{ selectedCourse.quality_note }}</p>
                            </div>
                            <div class="grid gap-3">
                                <div v-for="coupon in selectedCourse.coupons" :key="coupon.id" class="rounded-lg border border-border bg-bg p-4">
                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <p class="font-bold text-primary">{{ coupon.code }}</p>
                                        <span class="rounded-full bg-card px-3 py-1 text-xs font-semibold text-secondary">{{ coupon.redeemed_count || 0 }} {{ tx('learning_studio_ui.used', 'genutzt') }}</span>
                                    </div>
                                    <p class="mt-1 text-sm text-secondary">{{ coupon.discount_type === 'fixed' ? formatMoney(coupon.discount_value) : `${coupon.discount_value}%` }} {{ tx('learning_studio_ui.discount', 'Rabatt') }}</p>
                                </div>
                                <p v-if="!selectedCourse.coupons?.length" class="rounded-lg border border-dashed border-border bg-bg p-5 text-sm text-secondary">{{ tx('learning_studio_ui.no_coupons', 'Noch keine Gutscheine angelegt.') }}</p>
                            </div>
                        </div>
                        <form class="grid gap-3 rounded-lg border border-border bg-bg p-4" @submit.prevent="createCoupon">
                            <h3 class="font-semibold text-primary">{{ tx('learning_studio_ui.create_coupon', 'Gutschein anlegen') }}</h3>
                            <input v-model="couponForm.code" required maxlength="40" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.coupon_code', 'Code, z. B. TEAM20')" :aria-label="tx('learning_studio_ui.coupon_code', 'Code, z. B. TEAM20')">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <select v-model="couponForm.discount_type" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('learning_studio_ui.discount_type', 'Rabattart')">
                                    <option value="percent">{{ tx('learning_studio_ui.percent', 'Prozent') }}</option>
                                    <option value="fixed">{{ tx('learning_studio_ui.fixed_amount_cents', 'Fixbetrag in Cent') }}</option>
                                </select>
                                <input v-model="couponForm.discount_value" type="number" required min="1" :max="couponForm.discount_type === 'percent' ? 100 : 1000000" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.value', 'Wert')" :aria-label="tx('learning_studio_ui.value', 'Wert')">
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <input v-model="couponForm.max_redemptions" type="number" min="1" max="1000000" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.max_redemptions', 'Max. Nutzungen')" :aria-label="tx('learning_studio_ui.max_redemptions', 'Max. Nutzungen')">
                                <input v-model="couponForm.expires_at" type="date" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('learning_studio_ui.expires_at', 'Gültig bis')">
                            </div>
                            <label class="flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm text-secondary">
                                <input v-model="couponForm.is_active" type="checkbox" class="rounded border-border bg-inputBg" :aria-label="tx('learning_studio_ui.active', 'Aktiv')">
                                {{ tx('learning_studio_ui.active', 'Aktiv') }}
                            </label>
                            <p v-for="(message, field) in couponForm.errors" :key="field" role="alert" class="text-sm text-readable-red">{{ message }}</p>
                            <button :disabled="couponForm.processing" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50">{{ tx('learning_studio_ui.save_coupon', 'Gutschein speichern') }}</button>
                        </form>
                    </div>
                </article>

                <article id="learning-studio-panel-quiz" v-show="activePanel === 'quiz'" role="tabpanel" aria-labelledby="learning-studio-tab-quiz" class="surface-card p-5">
                    <h2 class="text-lg font-semibold text-primary">{{ tx('learning_studio_ui.quiz_heading', 'Quiz und Wissenschecks') }}</h2>
                    <div class="mt-5 grid gap-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
                        <div class="grid gap-3">
                            <div v-for="quiz in selectedCourse.quizzes" :key="quiz.id" class="rounded-lg border border-border bg-bg p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-semibold text-primary">{{ quiz.title }}</p>
                                        <p class="mt-1 text-sm text-secondary">{{ quiz.description || tx('learning_studio_ui.no_description_text', 'Kein Beschreibungstext') }}</p>
                                    </div>
                                    <span class="rounded-full bg-card px-2 py-1 text-xs font-semibold text-secondary">{{ quiz.pass_percent }}% {{ tx('learning_studio_ui.passing', 'Bestehen') }}</span>
                                </div>
                                <p class="mt-3 text-xs text-secondary">{{ quiz.questions?.length || 0 }} {{ tx('learning_studio_ui.questions', 'Fragen') }}</p>
                                <button type="button" class="mt-3 rounded-lg border border-border px-3 py-2 text-sm" @click="editQuiz(quiz)">{{ ax('edit') }}</button>
                                <LearningQuizReview v-for="attempt in (quiz.attempts||[]).filter(a=>a.review_status==='pending')" :key="attempt.id" class="mt-4" :attempt="attempt" @grade="gradeQuiz(quiz,attempt,$event)" />
                                <button type="button" class="mt-3 rounded-lg border border-error/40 px-3 py-2 text-xs font-semibold text-readable-red" @click="deleteQuiz(quiz)">
                                    {{ tx('learning_studio_ui.delete_quiz', 'Quiz löschen') }}
                                </button>
                            </div>
                            <p v-if="!selectedCourse.quizzes?.length" class="rounded-lg border border-dashed border-border bg-bg p-5 text-sm text-secondary">{{ tx('learning_studio_ui.no_quizzes', 'Noch kein Quiz angelegt.') }}</p>
                        </div>
                        <form class="grid gap-3 rounded-lg border border-border bg-bg p-4" @submit.prevent="createQuiz">
                            <h3 class="font-semibold text-primary">{{ tx('learning_studio_ui.create_quiz', 'Quiz erstellen') }}</h3>
                            <select v-model="quizForm.learning_lesson_id" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('learning_studio_ui.lesson_scope', 'Lektion zuordnen')">
                                <option value="">{{ tx('learning_studio_ui.general_course_quiz', 'Allgemeines Kursquiz') }}</option>
                                <option v-for="lesson in allLessons" :key="lesson.id" :value="lesson.id">{{ lesson.title }}</option>
                            </select>
                            <input id="studio-completion" v-model="quizForm.title" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.quiz_title', 'Quiztitel')" :aria-label="tx('learning_studio_ui.quiz_title', 'Quiztitel')">
                            <textarea v-model="quizForm.description" rows="2" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.description', 'Beschreibung')" :aria-label="tx('learning_studio_ui.description', 'Beschreibung')"></textarea>
                            <input v-model="quizForm.pass_percent" type="number" min="1" max="100" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.pass_percent', 'Bestehensgrenze in %')" :aria-label="tx('learning_studio_ui.pass_percent', 'Bestehensgrenze in %')">
                            <LearningAssessmentEditor v-model="quizForm.questions" :solutions="true" :course-id="selectedCourse.id" @busy="quizImageBusy=$event" />
                            <p v-for="(error,key) in quizForm.errors" :key="key" role="alert" class="text-sm text-readable-red">{{ error }}</p>
                            <button v-if="quizEditing" type="button" :disabled="quizImageBusy" class="rounded-lg border border-border p-2" @click="quizEditing=null;quizForm.reset()">{{ ax('cancel') }}</button>
                            <button :disabled="quizImageBusy || quizForm.processing" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50">{{ tx('learning_studio_ui.save_quiz', 'Quiz speichern') }}</button>
                        </form>
                    </div>
                </article>

                <article id="learning-studio-panel-assignments" v-show="activePanel === 'assignments'" role="tabpanel" aria-labelledby="learning-studio-tab-assignments" class="surface-card overflow-hidden">
                    <div class="border-b border-border p-5">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('learning_studio_ui.assignment_heading', 'Aufgaben und manuelle Bewertung') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('learning_studio_ui.assignment_intro', 'Teilnehmer reichen Text oder Links ein, Tutoren geben Score und Feedback zurück.') }}</p>
                    </div>
                    <div class="grid gap-5 p-5 xl:grid-cols-[minmax(0,1fr)_24rem]">
                        <div class="grid gap-4">
                            <div v-for="assignment in selectedCourse.assignments" :key="assignment.id" :id="`assignment-${assignment.id}`" class="rounded-lg border border-border bg-bg p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3">
                                    <div>
                                        <p class="font-semibold text-primary">{{ assignment.title }}</p>
                                        <button type="button" class="mt-2 rounded-lg border border-border px-3 py-2 text-sm" @click="editAssignment(assignment)">{{ ax('edit') }}</button>
                                        <p class="mt-1 text-sm text-secondary">{{ assignment.instructions || tx('learning_studio_ui.no_description', 'Keine Beschreibung') }}</p>
                                    </div>
                                    <span class="rounded-full bg-card px-3 py-1 text-xs font-semibold text-secondary">{{ assignment.points }} {{ tx('learning_studio_ui.points', 'Punkte') }}</span>
                                </div>
                                <div v-if="assignment.submissions?.length" class="mt-4 grid gap-3">
                                    <div v-for="submission in assignment.submissions" :key="submission.id" :id="`submission-${submission.id}`" class="rounded-lg border border-border bg-card p-3">
                                        <p class="text-sm font-semibold text-primary">{{ submission.user?.name || tx('learning_studio_ui.participant', 'Teilnehmer') }}</p>
                                        <p class="mt-1 text-sm text-secondary whitespace-pre-line [overflow-wrap:anywhere]">{{ submission.body }}</p>
                                        <LearningAnswersSummary :questions="submission.question_snapshot||[]" :answers="submission.answers||{}" />
                                        <a v-if="submission.attachment_url" :href="submission.attachment_url" target="_blank" rel="noopener noreferrer" class="mt-2 inline-flex text-xs font-semibold text-readable-accent">{{ tx('learning_studio_ui.open_attachment', 'Anhang öffnen') }}</a>
                                        <div class="mt-3 grid gap-2 md:grid-cols-[8rem_7rem_minmax(0,1fr)_auto]">
                                            <select v-model="gradingForms[String(submission.id)].status" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('learning_studio_ui.status', 'Status')">
                                                <option value="passed">{{ tx('learning_studio_ui.passed', 'Bestanden') }}</option>
                                                <option value="needs_revision">{{ tx('learning_studio_ui.needs_revision', 'Revision') }}</option>
                                                <option value="rejected">{{ tx('learning_studio_ui.rejected', 'Abgelehnt') }}</option>
                                            </select>
                                            <input v-model="gradingForms[String(submission.id)].score" type="number" min="0" :max="submission.grading_snapshot?.points ?? assignment.points" class="min-w-0 rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.score', 'Score')" :aria-label="tx('learning_studio_ui.score', 'Score')">
                                            <input v-model="gradingForms[String(submission.id)].feedback" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.feedback', 'Feedback')" :aria-label="tx('learning_studio_ui.feedback', 'Feedback')">
                                            <button class="rounded-lg border border-air-blue/40 px-3 py-2 text-xs font-semibold text-readable-accent" @click="gradeSubmission(submission)">{{ tx('learning_studio_ui.grade', 'Bewerten') }}</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-if="!selectedCourse.assignments?.length" class="rounded-lg border border-dashed border-border bg-bg p-5 text-sm text-secondary">{{ tx('learning_studio_ui.no_assignments', 'Noch keine Aufgaben angelegt.') }}</p>
                        </div>
                        <form class="grid gap-3 rounded-lg border border-border bg-bg p-4" @submit.prevent="createAssignment">
                            <h3 class="font-semibold text-primary">{{ tx('learning_studio_ui.create_assignment', 'Aufgabe erstellen') }}</h3>
                            <select v-model="assignmentForm.learning_lesson_id" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="tx('learning_studio_ui.lesson_scope', 'Lektion zuordnen')">
                                <option value="">{{ tx('learning_studio_ui.general_course_assignment', 'Allgemeine Kursaufgabe') }}</option>
                                <option v-for="lesson in allLessons" :key="lesson.id" :value="lesson.id">{{ lesson.title }}</option>
                            </select>
                            <input v-model="assignmentForm.title" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.assignment_title', 'Aufgabentitel')" :aria-label="tx('learning_studio_ui.assignment_title', 'Aufgabentitel')">
                            <textarea v-model="assignmentForm.instructions" rows="5" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.instructions', 'Aufgabenstellung')" :aria-label="tx('learning_studio_ui.instructions', 'Aufgabenstellung')"></textarea>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <input v-model="assignmentForm.points" type="number" min="1" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.points', 'Punkte')" :aria-label="tx('learning_studio_ui.points', 'Punkte')">
                                <input v-model="assignmentForm.due_after_days" type="number" min="0" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.due_after_days', 'Fällig nach Tagen')" :aria-label="tx('learning_studio_ui.due_after_days', 'Fällig nach Tagen')">
                            </div>
                            <label class="flex items-center gap-2 rounded-lg border border-border bg-card px-3 py-2 text-sm text-secondary">
                                <input v-model="assignmentForm.is_required" type="checkbox" class="rounded border-border bg-inputBg" :aria-label="tx('learning_studio_ui.required_assignment', 'Pflichtaufgabe')">
                                {{ tx('learning_studio_ui.required_assignment', 'Pflichtaufgabe') }}
                            </label>
                            <label class="block"><input v-model="assignmentForm.grading_mode" type="checkbox" true-value="automatic" false-value="manual" /> {{ ax('automatic') }}</label>
                            <p class="text-sm text-secondary">{{ ax('automatic_help') }}</p>
                            <label v-if="assignmentForm.grading_mode==='automatic'" class="block">{{ ax('pass_percent') }}<input v-model.number="assignmentForm.pass_percent" type="number" min="1" max="100" class="rounded border border-border bg-inputBg" /></label>
                            <LearningAssessmentEditor v-model="assignmentForm.questions" :solutions="assignmentForm.grading_mode==='automatic'" :course-id="selectedCourse.id" @busy="assignmentImageBusy=$event" />
                            <p v-for="(error,key) in assignmentForm.errors" :key="key" role="alert" class="text-sm text-readable-red">{{ error }}</p>
                            <button v-if="assignmentEditing" type="button" :disabled="assignmentImageBusy" class="rounded-lg border border-border p-2" @click="assignmentEditing=null;assignmentForm.reset()">{{ ax('cancel') }}</button>
                            <button :disabled="assignmentImageBusy || assignmentForm.processing" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50">{{ tx('learning_studio_ui.save_assignment', 'Aufgabe speichern') }}</button>
                        </form>
                    </div>
                </article>

                <article id="learning-studio-panel-students" v-show="activePanel === 'students'" role="tabpanel" aria-labelledby="learning-studio-tab-students" class="surface-card overflow-hidden">
                    <div class="border-b border-border p-5">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('learning_studio_ui.students_heading', 'Teilnehmer und Betreuung') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('learning_studio_ui.students_intro', 'Einschreibungen, Fortschritt, manuelle Freischaltung und CSV-Reporting.') }}</p>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <form class="flex min-w-0 flex-1 gap-2" @submit.prevent="grantEnrollment">
                                <input v-model="enrollmentForm.email" type="email" class="min-w-0 flex-1 rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.enrollment_email', 'E-Mail für manuellen Zugang')" :aria-label="tx('learning_studio_ui.enrollment_email', 'E-Mail für manuellen Zugang')">
                                <button class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary">{{ tx('learning_studio_ui.grant_access', 'Freischalten') }}</button>
                            </form>
                            <a :href="route('auth.learning.studio.courses.report', selectedCourse.id)" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">{{ tx('learning_studio_ui.csv_export', 'CSV Export') }}</a>
                        </div>
                    </div>
                    <div class="divide-y divide-border">
                        <div v-for="enrollment in selectedCourse.enrollments" :key="enrollment.id" class="grid gap-3 p-5 md:grid-cols-[minmax(0,1fr)_8rem_8rem_auto] md:items-center">
                            <div>
                                <p class="font-semibold text-primary">{{ enrollment.user?.name || tx('learning_studio_ui.participant', 'Teilnehmer') }}</p>
                                <p class="text-sm text-secondary">{{ enrollment.user?.email }}</p>
                                <p class="mt-1 text-xs text-secondary">
                                    {{ enrollment.completed_lessons_count || 0 }} {{ tx('learning_studio_ui.lessons_completed', 'Lektionen erledigt') }} -
                                    {{ enrollment.passed_quizzes_count || 0 }} {{ tx('learning_studio_ui.quizzes_passed', 'Quiz bestanden') }} -
                                    {{ enrollment.assignments_passed_count || 0 }} {{ tx('learning_studio_ui.assignments_passed', 'Aufgaben bestanden') }}
                                </p>
                                <p v-if="enrollment.completion_requirements" class="mt-1 text-xs text-secondary">
                                    {{ tx('learning_studio_ui.completion', 'Abschluss') }}: {{ enrollment.completion_requirements.lessons.completed }}/{{ enrollment.completion_requirements.lessons.total }} {{ tx('learning_studio_ui.lessons', 'Lektionen') }},
                                    {{ enrollment.completion_requirements.quizzes.completed }}/{{ enrollment.completion_requirements.quizzes.total }} {{ tx('learning_studio_ui.quiz', 'Quiz') }},
                                    {{ enrollment.completion_requirements.assignments.completed }}/{{ enrollment.completion_requirements.assignments.total }} {{ tx('learning_studio_ui.required_assignments', 'Pflicht-Aufgaben') }}
                                </p>
                                <p v-if="enrollment.certificate" class="mt-1 text-xs font-semibold text-readable-emerald">{{ tx('learning_studio_ui.certificate', 'Zertifikat') }} {{ enrollment.certificate.code }}</p>
                            </div>
                            <p class="text-sm font-semibold text-secondary">{{ enrollmentStatusLabel(enrollment.status) }}</p>
                            <p class="text-sm font-semibold text-primary">{{ enrollment.progress_percent }}%</p>
                            <button class="rounded-lg border border-error/40 px-3 py-2 text-xs font-semibold text-readable-red" @click="revokeEnrollment(enrollment)">{{ tx('learning_studio_ui.deactivate', 'Deaktivieren') }}</button>
                        </div>
                        <p v-if="!selectedCourse.enrollments?.length" class="p-5 text-sm text-secondary">{{ tx('learning_studio_ui.no_enrollments', 'Noch keine Teilnehmer eingeschrieben.') }}</p>
                    </div>
                </article>

                <article id="learning-studio-panel-questions" v-show="activePanel === 'questions'" role="tabpanel" aria-labelledby="learning-studio-tab-questions" class="surface-card overflow-hidden">
                    <div class="border-b border-border p-5">
                        <h2 class="text-lg font-semibold text-primary">{{ tx('learning_studio_ui.questions_heading', 'Fragen-Inbox') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ tx('learning_studio_ui.questions_intro', 'Offene Fragen aus den Lektionen mit Status für Betreuung und Nacharbeit.') }}</p>
                    </div>
                    <div class="divide-y divide-border">
                        <div v-for="question in selectedCourse.questions" :key="question.id" class="grid gap-4 p-5 lg:grid-cols-[minmax(0,1fr)_12rem]">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-bg px-2 py-1 text-xs font-semibold text-secondary">{{ question.lesson_title }}</span>
                                    <span class="rounded-full px-2 py-1 text-xs font-semibold" :class="question.status === 'resolved' ? 'bg-success/10 text-readable-emerald' : question.status === 'answered' ? 'bg-air-blue/10 text-readable-accent' : 'bg-warning/10 text-readable-amber'">
                                        {{ questionStatusLabel(question.status) }}
                                    </span>
                                </div>
                                <p class="mt-2 text-sm font-semibold text-primary">{{ question.user?.name || tx('learning_studio_ui.participant', 'Teilnehmer') }}</p>
                                <p class="mt-1 text-sm leading-relaxed text-secondary">{{ question.body }}</p>
                                <div v-if="question.replies?.length" class="mt-3 grid gap-2 border-l border-border pl-3">
                                    <div v-for="reply in question.replies" :key="reply.id" class="rounded-lg bg-bg p-3">
                                        <p class="text-xs font-semibold text-readable-accent">{{ reply.user?.name || tx('learning_studio_ui.tutor', 'Tutor') }}</p>
                                        <p class="mt-1 text-sm leading-relaxed text-secondary">{{ reply.body }}</p>
                                    </div>
                                </div>
                                <form class="mt-3 grid gap-2" @submit.prevent="submitQuestionReply(question)">
                                    <textarea v-model="replyForms[String(question.id)]" rows="3" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="tx('learning_studio_ui.reply_placeholder', 'Antwort für den Teilnehmer schreiben')" :aria-label="tx('learning_studio_ui.reply_placeholder', 'Antwort für den Teilnehmer schreiben')"></textarea>
                                    <button class="justify-self-start rounded-lg bg-buttonPrimary px-4 py-2 text-xs font-semibold text-buttonTextPrimary">
                                        {{ tx('learning_studio_ui.send_reply', 'Antwort senden') }}
                                    </button>
                                </form>
                            </div>
                            <div class="flex flex-wrap items-start gap-2 lg:justify-end">
                                <button class="rounded-lg border border-air-blue/40 px-3 py-2 text-xs font-semibold text-readable-accent" @click="updateQuestionStatus(question, 'answered')">
                                    {{ tx('learning_studio_ui.answered', 'Beantwortet') }}
                                </button>
                                <button class="rounded-lg border border-success/40 px-3 py-2 text-xs font-semibold text-readable-emerald" @click="updateQuestionStatus(question, 'resolved')">
                                    {{ tx('learning_studio_ui.resolved', 'Erledigt') }}
                                </button>
                            </div>
                        </div>
                        <p v-if="!selectedCourse.questions?.length" class="p-5 text-sm text-secondary">{{ tx('learning_studio_ui.no_questions', 'Noch keine Kursfragen vorhanden.') }}</p>
                    </div>
                </article>
                </div>
            </div>
        </section>
    </div>
</template>

<style scoped>
.studio { container-type: inline-size; overflow-wrap: anywhere; }
.studio :is(input, select, textarea, article, aside, form, section, .grid > *) { min-width: 0; max-width: 100%; }
.studio :is(input, select, textarea, [tabindex], article) { scroll-margin-block-start: 7rem; }
.studio :is(input:not([type=checkbox],[type=file]), select) { min-height: 2.75rem; }
.studio-tabs { display: none; }
@container (min-width: 68rem) {
    .studio-layout { grid-template-columns: 13rem minmax(0, 1fr); }
    .studio-layout > nav { position: sticky; top: 6rem; }
    .studio-layout > nav > select { display: none; }
    .studio-tabs { display: flex; }
}
@container (max-width: 67.99rem) {
    .studio [role=tabpanel].grid, .studio [role=tabpanel] > .grid:not(form) { grid-template-columns: minmax(0, 1fr); }
}
@container (max-width: 44rem) {
    .studio form .grid, .studio [role=tabpanel] .grid { grid-template-columns: minmax(0, 1fr); }
    .studio :is(input, select, textarea) { font-size: 1rem; }
}
</style>
