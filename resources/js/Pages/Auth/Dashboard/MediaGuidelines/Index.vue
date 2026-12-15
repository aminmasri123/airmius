<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const { t, locale } = useI18n({ useScope: 'global' })
const localeCode = computed(() => String(locale.value || 'de').replace('_', '-'))
const formatNumber = (value) => new Intl.NumberFormat(localeCode.value).format(Number(value || 0))

const props = defineProps({
    guidelines: { type: Array, default: () => [] },
    loginSlider: { type: Array, default: () => [] },
    visuals: { type: Array, default: () => [] },
    canManage: { type: Boolean, default: false },
})

const page = usePage()
const search = ref('')
const selectedCategory = ref('all')
const visualFeedback = ref(null)
const uploadVersion = ref(0)

const visualForm = useForm({
    login_slider_sources: props.loginSlider.length ? props.loginSlider.map((slide) => slide.source || '') : [''],
    login_slider_uploads: [],
    sources: Object.fromEntries(props.visuals.map((visual) => [visual.key, visual.source || ''])),
    uploads: {},
})

const categories = computed(() => [
    'all',
    ...new Set(props.guidelines.map((item) => item.category)),
])

const filteredGuidelines = computed(() => {
    const term = search.value.trim().toLowerCase()

    return props.guidelines.filter((item) => {
        const matchesCategory = selectedCategory.value === 'all' || item.category === selectedCategory.value
        const matchesSearch = !term || [
            item.category,
            item.name,
            item.dimensions,
            item.ratio,
            item.formats,
            item.note,
        ].some((value) => String(value || '').toLowerCase().includes(term))

        return matchesCategory && matchesSearch
    })
})

const visualKeys = computed(() => new Set(['login_slider', ...props.visuals.map((visual) => visual.key)]))
const manageableVisuals = computed(() => props.visuals.filter((visual) => selectedCategory.value === 'all' || visual.category === selectedCategory.value))
const showLoginSlider = computed(() => selectedCategory.value === 'all' || selectedCategory.value === 'Login')
const flashMessage = computed(() => page.props.flash?.success || page.props.flash?.error || null)
const flashType = computed(() => page.props.flash?.error ? 'error' : 'success')

const sliderUploadError = computed(() => Object.entries(visualForm.errors)
    .find(([key]) => key === 'login_slider_uploads' || key.startsWith('login_slider_uploads.'))?.[1])

const sourcePreview = (source) => {
    if (!source) return ''
    if (source.startsWith('http') || source.startsWith('/')) return source

    const uploadsUrl = page.props.uploads?.url || '/uploads'
    return `${uploadsUrl.replace(/\/$/, '')}/${source.replace(/^\//, '')}`
}

const addLoginSlide = () => {
    visualForm.login_slider_sources.push('')
}

const removeLoginSlide = (index) => {
    if (visualForm.login_slider_sources.length <= 1) {
        visualForm.login_slider_sources = ['']
        return
    }

    visualForm.login_slider_sources.splice(index, 1)
}

const setLoginSliderUploads = (event) => {
    visualForm.login_slider_uploads = Array.from(event.target.files || [])
}

const setVisualUpload = (key, event) => {
    visualForm.uploads[key] = event.target.files?.[0] || null
}

const updateVisuals = () => {
    visualFeedback.value = null

    visualForm.post(route('admin.media-guidelines.visuals.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: ({ props: saved }) => {
            visualForm.login_slider_sources = saved.loginSlider.map(slide => slide.source || '')
            visualForm.sources = Object.fromEntries(saved.visuals.map(visual => [visual.key, visual.source || '']))
            uploadVersion.value++
            visualFeedback.value = { type: 'success', message: t('media_guidelines.feedback.saved') }
            visualForm.uploads = {}
            visualForm.login_slider_uploads = []
        },
        onError: () => {
            visualFeedback.value = { type: 'error', message: t('media_guidelines.feedback.failed') }
        },
    })
}

const actionLabel = (item) => item.visual_keys?.some((key) => visualKeys.value.has(key))
    ? t('media_guidelines.action.editable')
    : (item.edit_hint || t('media_guidelines.action.content'))
</script>

<template>
    <Head :title="t('media_guidelines.page_title')" />

    <div class="space-y-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-sm font-semibold uppercase tracking-wider text-readable-accent">{{ t('media_guidelines.eyebrow') }}</p>
                <h1 class="mt-1 text-3xl font-bold text-primary">{{ t('media_guidelines.title') }}</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-secondary">
                    {{ t('media_guidelines.intro') }}
                </p>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row">
                <input
                    v-model="search"
                    class="rounded-lg border-border bg-inputBg text-sm text-primary"
                    :placeholder="t('media_guidelines.search_placeholder')"
                >
                <select v-model="selectedCategory" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                    <option value="all">{{ t('media_guidelines.all_areas') }}</option>
                    <option v-for="category in categories.filter((category) => category !== 'all')" :key="category" :value="category">
                        {{ category }}
                    </option>
                </select>
            </div>
        </div>

        <section class="grid gap-4 md:grid-cols-3">
            <article class="rounded-lg border border-border bg-card p-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-secondary">{{ t('media_guidelines.cards.standard_upload') }}</p>
                <p class="mt-2 text-2xl font-bold text-primary">JPG, PNG, WebP</p>
                <p class="mt-1 text-sm text-secondary">{{ t('media_guidelines.cards.standard_upload_hint') }}</p>
            </article>
            <article class="rounded-lg border border-border bg-card p-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-secondary">{{ t('media_guidelines.cards.login_slider') }}</p>
                <p class="mt-2 text-2xl font-bold text-primary">{{ t('media_guidelines.cards.one_or_more') }}</p>
                <p class="mt-1 text-sm text-secondary">{{ t('media_guidelines.cards.login_slider_hint') }}</p>
            </article>
            <article class="rounded-lg border border-border bg-card p-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-secondary">{{ t('media_guidelines.cards.global_banners') }}</p>
                <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(props.visuals.length) }}</p>
                <p class="mt-1 text-sm text-secondary">{{ t('media_guidelines.cards.global_banners_hint') }}</p>
            </article>
        </section>

        <section v-if="props.canManage" class="overflow-hidden rounded-lg border border-border bg-card">
            <div class="border-b border-border bg-inputBg/70 p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-readable-accent">{{ t('media_guidelines.editor.eyebrow') }}</p>
                        <h2 class="mt-1 text-xl font-bold text-primary">{{ t('media_guidelines.editor.title') }}</h2>
                        <p class="mt-2 max-w-3xl text-sm leading-6 text-secondary">
                            {{ t('media_guidelines.editor.intro') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50"
                        :disabled="visualForm.processing"
                        @click="updateVisuals"
                    >
                        <i class="las la-save text-lg"></i>
                        {{ t('media_guidelines.editor.save') }}
                    </button>
                </div>
            </div>

            <div
                v-if="visualFeedback || flashMessage"
                role="status"
                class="mx-5 mt-5 rounded-lg border px-4 py-3 text-sm font-semibold"
                :class="(visualFeedback?.type || flashType) === 'success'
                    ? 'border-success/30 bg-success/10 text-readable-emerald'
                    : 'border-error/30 bg-error/10 text-readable-red'"
            >
                {{ visualFeedback?.message || flashMessage }}
            </div>

            <div v-if="showLoginSlider" class="p-5">
                <div class="grid gap-5 xl:grid-cols-[22rem_minmax(0,1fr)]">
                    <div class="rounded-lg border border-border bg-inputBg p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-readable-accent">{{ t('media_guidelines.slider.eyebrow') }}</p>
                                <h3 class="mt-1 text-lg font-bold text-primary">{{ t('media_guidelines.slider.title') }}</h3>
                                <p class="mt-2 text-sm leading-6 text-secondary">
                                    {{ t('media_guidelines.slider.intro') }}
                                </p>
                            </div>
                            <span class="rounded-full bg-card px-3 py-1 text-xs font-semibold text-secondary">
                                {{ formatNumber(visualForm.login_slider_sources.filter(Boolean).length + visualForm.login_slider_uploads.length) }} {{ t('media_guidelines.images') }}
                            </span>
                        </div>

                        <div class="mt-4 rounded-lg border border-dashed border-border bg-card p-4">
                            <label class="block text-xs font-semibold uppercase text-secondary">{{ t('media_guidelines.slider.upload_multiple') }}</label>
                            <input
                                type="file"
                                multiple
                                :key="uploadVersion"
                                accept="image/jpeg,image/png,image/webp"
                                class="mt-2 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                                @change="setLoginSliderUploads"
                            >
                            <p class="mt-2 text-xs leading-5 text-secondary">
                                {{ t('media_guidelines.slider.upload_hint') }}
                            </p>
                            <p v-if="sliderUploadError" class="mt-1 text-xs text-readable-red" role="alert">{{ sliderUploadError }}</p>
                        </div>

                        <button
                            type="button"
                            class="mt-4 inline-flex items-center gap-2 rounded-lg border border-border px-3 py-2 text-sm font-semibold text-primary hover:bg-card"
                            @click="addLoginSlide"
                        >
                            <i class="las la-plus"></i>
                            {{ t('media_guidelines.slider.add_slot') }}
                        </button>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        <article
                            v-for="(source, index) in visualForm.login_slider_sources"
                            :key="`login-slide-${index}`"
                            class="rounded-lg border border-border bg-inputBg p-4 transition hover:border-borderHover"
                        >
                            <div class="relative overflow-hidden rounded-lg border border-border bg-card">
                                <img
                                    v-if="sourcePreview(source)"
                                    :src="sourcePreview(source)"
                                    :alt="t('media_guidelines.slider.image_alt', { count: index + 1 })"
                                    class="aspect-[9/16] w-full object-cover"
                                >
                                <div v-else class="flex aspect-[9/16] items-center justify-center text-secondary">
                                    <i class="las la-image text-4xl"></i>
                                </div>
                                <span class="absolute left-2 top-2 rounded-full bg-black/65 px-2 py-1 text-xs font-bold text-white">
                                    {{ index + 1 }}
                                </span>
                            </div>

                            <label class="mt-3 block text-xs font-semibold uppercase text-secondary">{{ t('media_guidelines.fields.source') }}</label>
                            <input
                                v-model="visualForm.login_slider_sources[index]"
                                class="mt-1 w-full rounded-lg border-border bg-card text-sm text-primary"
                                placeholder="/img/login/airmius-auth-team-platform.png oder login/visuals/..."
                            >
                            <p v-if="visualForm.errors[`login_slider_sources.${index}`]" class="mt-1 text-xs text-readable-red">{{ visualForm.errors[`login_slider_sources.${index}`] }}</p>

                            <button
                                type="button"
                                class="mt-3 inline-flex items-center gap-2 rounded-lg border border-error/40 px-3 py-2 text-sm font-semibold text-readable-red hover:bg-error/10"
                                @click="removeLoginSlide(index)"
                            >
                                <i class="las la-trash"></i>
                                {{ t('media_guidelines.remove') }}
                            </button>
                        </article>
                    </div>
                </div>
            </div>

            <div v-if="manageableVisuals.length" class="grid gap-4 border-t border-border p-5 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="visual in manageableVisuals"
                    :key="visual.key"
                    class="rounded-lg border border-border bg-inputBg p-4 transition hover:border-borderHover"
                >
                    <div class="overflow-hidden rounded-lg border border-border bg-card">
                        <img
                            v-if="visual.url"
                            :src="visual.url"
                            :alt="visual.label"
                            class="aspect-video w-full object-cover"
                        >
                        <div v-else class="flex aspect-video items-center justify-center text-secondary">
                            <i class="las la-image text-4xl"></i>
                        </div>
                    </div>

                    <div class="mt-3">
                        <span class="rounded-full bg-air-blue/10 px-2 py-1 text-[11px] font-semibold text-readable-accent">{{ visual.category }}</span>
                        <h3 class="mt-2 font-semibold text-primary">{{ visual.label }}</h3>
                        <p class="mt-1 text-xs leading-5 text-secondary">{{ visual.description }}</p>
                        <p class="mt-2 text-xs font-semibold text-primary">{{ visual.recommended_size }} - {{ visual.ratio }}</p>
                    </div>

                    <label class="mt-4 block text-xs font-semibold uppercase text-secondary">{{ t('media_guidelines.fields.source') }}</label>
                    <input
                        v-model="visualForm.sources[visual.key]"
                        class="mt-1 w-full rounded-lg border-border bg-card text-sm text-primary"
                        :placeholder="t('commerce.ui.marketplace_visual_placeholder')"
                    >
                    <p v-if="visualForm.errors[`sources.${visual.key}`]" class="mt-1 text-xs text-readable-red">{{ visualForm.errors[`sources.${visual.key}`] }}</p>

                    <label class="mt-3 block text-xs font-semibold uppercase text-secondary">{{ t('media_guidelines.fields.upload') }}</label>
                    <input
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        class="mt-1 w-full rounded-lg border border-border bg-card px-3 py-2 text-sm text-primary"
                        :key="uploadVersion"
                        @change="setVisualUpload(visual.key, $event)"
                    >
                    <p v-if="visualForm.errors[`uploads.${visual.key}`]" class="mt-1 text-xs text-readable-red">{{ visualForm.errors[`uploads.${visual.key}`] }}</p>
                </article>
            </div>
        </section>

        <section class="overflow-hidden rounded-lg border border-border bg-card">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-inputBg text-left text-xs font-semibold uppercase tracking-wider text-secondary">
                        <tr>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.area') }}</th>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.type') }}</th>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.recommended') }}</th>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.ratio') }}</th>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.format') }}</th>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.max') }}</th>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.note') }}</th>
                            <th class="px-4 py-3">{{ t('media_guidelines.table.editing') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-for="item in filteredGuidelines" :key="`${item.category}-${item.name}`" class="align-top">
                            <td class="whitespace-nowrap px-4 py-4">
                                <span class="rounded-full bg-air-blue/10 px-3 py-1 text-xs font-semibold text-readable-accent">
                                    {{ item.category }}
                                </span>
                            </td>
                            <td class="px-4 py-4 font-semibold text-primary">{{ item.name }}</td>
                            <td class="whitespace-nowrap px-4 py-4 font-semibold text-primary">{{ item.dimensions }}</td>
                            <td class="whitespace-nowrap px-4 py-4 text-secondary">{{ item.ratio }}</td>
                            <td class="px-4 py-4 text-secondary">{{ item.formats }}</td>
                            <td class="whitespace-nowrap px-4 py-4 text-secondary">{{ item.max_size }}</td>
                            <td class="min-w-72 px-4 py-4 leading-6 text-secondary">{{ item.note }}</td>
                            <td class="min-w-56 px-4 py-4 text-secondary">
                                {{ actionLabel(item) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="!filteredGuidelines.length" class="p-8 text-center text-sm text-secondary">
                {{ t('media_guidelines.empty') }}
            </div>
        </section>
    </div>
</template>
