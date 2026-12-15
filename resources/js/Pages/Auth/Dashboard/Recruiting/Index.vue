<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import ConfirmActionModal from '@/Components/ConfirmActionModal.vue'
import { Head, Link, router } from '@inertiajs/vue3'
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const props = defineProps({
    applications: { type: Object, default: () => ({ data: [], links: [] }) },
    jobs: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    statuses: { type: Array, default: () => [] },
    stats: { type: Object, default: () => ({}) },
    retention_months: { type: Number, default: 6 },
})

const { t, locale } = useI18n()
const query = ref(props.filters.q || '')
const selectedStatus = ref(props.filters.status || '')
const selectedJob = ref(props.filters.job_id || '')
const drafts = reactive({})
const errors = reactive({})
const savingIds = reactive(new Set())
const openingChatIds = reactive(new Set())
const deleteTarget = ref(null)
const deleting = ref(false)
let searchTimer = null

const applicationItems = computed(() => props.applications?.data || [])
const statusOptions = computed(() => ['', ...props.statuses])
const dateLocale = computed(() => ({ de: 'de-DE', en: 'en-US', fr: 'fr-FR', ar: 'ar' }[locale.value] || locale.value))

const statusLabel = (status) => t(`recruiting_pipeline.status.${status || 'all'}`)
const experienceLabel = (level) => level ? t(`recruiting.experience.${level}`) : t('recruiting_pipeline.not_available')
const statusTone = (status) => ({
    new: 'border-sky-400/40 bg-sky-500/10 text-readable-sky',
    reviewing: 'border-violet-400/40 bg-violet-500/10 text-readable-violet',
    contacted: 'border-cyan-400/40 bg-cyan-500/10 text-readable-cyan',
    interview: 'border-amber-400/40 bg-amber-500/10 text-readable-amber',
    offered: 'border-emerald-400/40 bg-emerald-500/10 text-readable-emerald',
    hired: 'border-air-green/40 bg-air-green/10 text-readable-emerald',
    rejected: 'border-rose-400/40 bg-rose-500/10 text-readable-rose',
}[status] || 'border-border bg-inputBg text-secondary')

const formatDate = (value) => value
    ? new Intl.DateTimeFormat(dateLocale.value, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : t('recruiting_pipeline.not_available')

const draftFor = (application) => {
    drafts[application.id] ??= {
        status: application.status || 'new',
        internal_note: application.internal_note || '',
    }

    return drafts[application.id]
}

watch(applicationItems, (items, previous) => {
    const current = new Map(items.map(item => [item.id, item]))
    for (const before of previous) {
        const after = current.get(before.id)
        const draft = drafts[before.id]
        if (!after?.can_edit) {
            delete drafts[before.id]
            delete errors[before.id]
        } else if (draft) {
            // Refresh changed server fields without discarding unrelated edits on other cards.
            if (before.status !== after.status) draft.status = after.status
            if (before.internal_note !== after.internal_note) draft.internal_note = after.internal_note || ''
        }
    }
    if (deleteTarget.value && !current.get(deleteTarget.value.id)?.can_delete) deleteTarget.value = null
})

const reload = ({ resetPage = true } = {}) => {
    router.get(route('auth.recruiting-pipeline.index'), {
        q: query.value || undefined,
        status: selectedStatus.value || undefined,
        job_id: selectedJob.value || undefined,
        page: resetPage ? undefined : props.applications?.current_page,
    }, {
        only: ['applications', 'jobs', 'filters', 'statuses', 'stats', 'retention_months'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    })
}

watch(query, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => reload(), 350)
})
watch([selectedStatus, selectedJob], () => reload())
onBeforeUnmount(() => clearTimeout(searchTimer))

const save = (application) => {
    if (!application.can_edit || savingIds.has(application.id)) return
    delete errors[application.id]
    savingIds.add(application.id)
    router.put(route('auth.recruiting-pipeline.applications.update', application.id), { ...draftFor(application) }, {
        only: ['applications', 'stats', 'jobs'],
        preserveScroll: true,
        onSuccess: () => { delete drafts[application.id] },
        onError: (messages) => { errors[application.id] = messages.status || messages.internal_note },
        onFinish: () => savingIds.delete(application.id),
    })
}

const openChat = (application) => {
    if (!application.can_open_chat || openingChatIds.has(application.id)) return
    delete errors[application.id]
    if (application.conversation_id) {
        router.visit(route('auth.conversations.index', { conversation: application.conversation_id }))
        return
    }

    openingChatIds.add(application.id)
    router.post(route('auth.recruiting-pipeline.applications.chat', application.id), {}, {
        onError: (messages) => { errors[application.id] = messages.conversation },
        onFinish: () => openingChatIds.delete(application.id),
    })
}

const confirmErase = () => {
    if (!deleteTarget.value || deleting.value) return
    deleting.value = true
    router.delete(route('auth.recruiting-pipeline.applications.destroy', deleteTarget.value.id), {
        only: ['applications', 'stats', 'jobs'],
        preserveScroll: true,
        onSuccess: () => { deleteTarget.value = null },
        onFinish: () => { deleting.value = false },
    })
}

const openPage = (link) => {
    if (!link?.url) return
    router.visit(link.url, {
        only: ['applications', 'stats'],
        preserveState: true,
        preserveScroll: true,
    })
}
</script>

<template>
    <Head :title="t('recruiting_pipeline.page_title')" />

    <div class="min-w-0 space-y-5 [overflow-wrap:anywhere]">
        <section class="surface-card overflow-hidden">
            <div class="grid gap-5 p-5 lg:grid-cols-[1fr_auto] lg:items-end">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-readable-emerald">{{ t('recruiting_pipeline.eyebrow') }}</p>
                    <h1 class="mt-2 text-2xl font-bold text-primary md:text-3xl">{{ t('recruiting_pipeline.title') }}</h1>
                    <p class="mt-2 max-w-3xl text-sm leading-6 text-secondary">{{ t('recruiting_pipeline.intro') }}</p>
                </div>
                <Link :href="route('auth.teams.index')" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-border px-4 py-2 text-sm font-bold text-primary hover:border-borderHover">
                    {{ t('recruiting_pipeline.manage_jobs') }}
                </Link>
            </div>
            <div class="border-t border-border bg-inputBg/40 px-5 py-3 text-xs leading-5 text-secondary">
                {{ t('recruiting_pipeline.retention_notice', { months: retention_months }) }}
            </div>
        </section>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <article class="surface-card p-4">
                <p class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.stats.total') }}</p>
                <p class="mt-2 text-2xl font-bold text-primary">{{ stats.total || 0 }}</p>
            </article>
            <article class="surface-card p-4">
                <p class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.stats.new') }}</p>
                <p class="mt-2 text-2xl font-bold text-readable-sky">{{ stats.new || 0 }}</p>
            </article>
            <article class="surface-card p-4">
                <p class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.stats.in_progress') }}</p>
                <p class="mt-2 text-2xl font-bold text-readable-amber">{{ (stats.reviewing || 0) + (stats.contacted || 0) + (stats.interview || 0) + (stats.offered || 0) }}</p>
            </article>
            <article class="surface-card p-4">
                <p class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.stats.hired') }}</p>
                <p class="mt-2 text-2xl font-bold text-readable-emerald">{{ stats.hired || 0 }}</p>
            </article>
        </section>

        <section class="surface-card p-4">
            <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(180px,.45fr)_minmax(220px,.6fr)]">
                <label>
                    <span class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.filters.search') }}</span>
                    <input v-model="query" type="search" maxlength="120" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('recruiting_pipeline.filters.search_placeholder')">
                </label>
                <label>
                    <span class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.filters.status') }}</span>
                    <select v-model="selectedStatus" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                        <option v-for="status in statusOptions" :key="status || 'all'" :value="status">{{ statusLabel(status) }}</option>
                    </select>
                </label>
                <label>
                    <span class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.filters.job') }}</span>
                    <select v-model="selectedJob" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                        <option value="">{{ t('recruiting_pipeline.filters.all_jobs') }}</option>
                        <option v-for="job in jobs" :key="job.id" :value="job.id">
                            {{ job.club?.name }} · {{ job.title }} ({{ job.applications_count }})
                        </option>
                    </select>
                </label>
            </div>
        </section>

        <section v-if="applicationItems.length" class="grid gap-4 xl:grid-cols-2">
            <article v-for="application in applicationItems" :key="application.id" class="surface-card flex min-w-0 flex-col p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="truncate text-lg font-bold text-primary">{{ application.name }}</p>
                        <p class="mt-1 text-xs text-secondary">{{ application.job?.club?.name }} · {{ application.job?.title }}</p>
                    </div>
                    <span class="rounded-full border px-2.5 py-1 text-xs font-bold" :class="statusTone(application.status)">{{ statusLabel(application.status) }}</span>
                </div>

                <div class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                    <a :href="`mailto:${application.email}`" class="truncate rounded-lg border border-border bg-inputBg/50 px-3 py-2 text-readable-accent">{{ application.email }}</a>
                    <a v-if="application.phone" :href="`tel:${application.phone}`" class="truncate rounded-lg border border-border bg-inputBg/50 px-3 py-2 text-readable-accent">{{ application.phone }}</a>
                    <p v-else class="rounded-lg border border-border bg-inputBg/50 px-3 py-2 text-secondary">{{ t('recruiting_pipeline.no_phone') }}</p>
                </div>
                <p class="mt-3 whitespace-pre-line rounded-lg border border-border bg-inputBg/40 p-3 text-sm leading-6 text-secondary">
                    {{ application.message || t('recruiting_pipeline.no_message') }}
                </p>
                <p class="mt-2 text-xs text-secondary">{{ t('recruiting_pipeline.submitted_at', { date: formatDate(application.submitted_at) }) }}</p>

                <section v-if="application.profile_match" class="mt-4 rounded-xl border border-air-blue/30 bg-air-blue/5 p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="text-sm font-bold text-primary">{{ t('recruiting_pipeline.match.title') }}</p>
                            <p class="mt-0.5 text-xs text-secondary">{{ t('recruiting_pipeline.match.assistive') }}</p>
                        </div>
                        <span v-if="application.profile_match.score !== null" class="rounded-full bg-air-blue/15 px-3 py-1 text-sm font-bold text-readable-accent">
                            {{ t('recruiting_pipeline.match.score', { score: application.profile_match.score }) }}
                        </span>
                    </div>
                    <div v-if="application.profile_match.dimensions?.length" class="mt-3 grid gap-2 sm:grid-cols-2">
                        <article v-for="dimension in application.profile_match.dimensions" :key="dimension.key" class="rounded-lg border border-border bg-card/60 p-2.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-primary">{{ t(`recruiting_pipeline.match.dimension.${dimension.key}`) }}</span>
                                <span :class="dimension.matched ? 'text-readable-emerald' : 'text-readable-amber'">
                                    {{ t(`recruiting_pipeline.match.${dimension.matched ? 'matched' : 'not_matched'}`) }}
                                </span>
                            </div>
                            <p class="mt-2 text-secondary">
                                {{ t('recruiting_pipeline.match.target') }}:
                                <strong class="text-primary">{{ dimension.key === 'experience' ? experienceLabel(dimension.target_value) : (dimension.target_value || t('recruiting_pipeline.not_available')) }}</strong>
                            </p>
                            <p class="mt-1 text-secondary">
                                {{ t('recruiting_pipeline.match.candidate') }}:
                                <strong class="text-primary">{{ dimension.key === 'experience' ? experienceLabel(dimension.candidate_value) : ((dimension.candidate_value || []).join(', ') || t('recruiting_pipeline.not_available')) }}</strong>
                            </p>
                        </article>
                    </div>
                </section>
                <p v-else class="mt-4 rounded-lg border border-border bg-inputBg/40 px-3 py-2 text-xs text-secondary">
                    {{ t('recruiting_pipeline.match.not_shared') }}
                </p>

                <div v-if="application.can_edit" class="mt-4 grid gap-3 sm:grid-cols-[180px_1fr]">
                    <label>
                        <span class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.field_status') }}</span>
                        <select v-model="draftFor(application).status" :disabled="savingIds.has(application.id)" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                            <option v-for="status in (application.allowed_statuses || statuses)" :key="status" :value="status">{{ statusLabel(status) }}</option>
                        </select>
                    </label>
                    <label>
                        <span class="text-xs font-bold uppercase text-secondary">{{ t('recruiting_pipeline.field_note') }}</span>
                        <textarea v-model="draftFor(application).internal_note" :disabled="savingIds.has(application.id)" rows="2" maxlength="2000" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary" :placeholder="t('recruiting_pipeline.note_placeholder')"></textarea>
                    </label>
                </div>
                <p v-if="errors[application.id]" role="alert" class="mt-2 text-sm text-readable-red">{{ errors[application.id] }}</p>

                <div v-if="application.can_open_chat || application.membership_handoff" class="mt-4 flex flex-wrap gap-2 border-t border-border pt-4">
                    <button
                        v-if="application.can_open_chat"
                        type="button"
                        class="rounded-lg border border-air-blue/40 px-3 py-2 text-sm font-bold text-readable-accent hover:bg-air-blue/10 disabled:opacity-60"
                        :disabled="openingChatIds.has(application.id) || savingIds.has(application.id)"
                        @click="openChat(application)"
                    >
                        {{ application.conversation_id ? t('recruiting_pipeline.actions.open_chat') : t('recruiting_pipeline.actions.start_chat') }}
                    </button>
                    <span
                        v-if="application.membership_handoff"
                        class="rounded-lg border border-air-green/40 bg-air-green/5 px-3 py-2 text-sm font-bold text-readable-emerald"
                    >
                        {{ t('recruiting_pipeline.actions.membership') }}
                    </span>
                </div>

                <div v-if="application.can_edit || application.can_delete" class="mt-auto flex flex-col-reverse gap-2 pt-4 sm:flex-row sm:justify-between">
                    <button v-if="application.can_delete" type="button" class="rounded-lg border border-error/40 px-3 py-2 text-sm font-bold text-readable-red hover:bg-error/10" :disabled="savingIds.has(application.id) || openingChatIds.has(application.id)" @click="deleteTarget = application">
                        {{ t('recruiting_pipeline.erase') }}
                    </button>
                    <button v-if="application.can_edit" type="button" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-bold text-buttonTextPrimary disabled:opacity-60" :disabled="savingIds.has(application.id) || openingChatIds.has(application.id)" @click="save(application)">
                        {{ savingIds.has(application.id) ? t('recruiting_pipeline.saving') : t('recruiting_pipeline.save') }}
                    </button>
                </div>
            </article>
        </section>

        <section v-else class="surface-card p-10 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-inputBg text-readable-emerald"><i class="las la-user-check text-2xl"></i></span>
            <h2 class="mt-4 text-xl font-bold text-primary">{{ t('recruiting_pipeline.empty_title') }}</h2>
            <p class="mt-2 text-sm text-secondary">{{ t('recruiting_pipeline.empty_body') }}</p>
        </section>

        <nav v-if="applicationItems.length && applications.links?.length" class="surface-card flex flex-wrap justify-center gap-2 p-3" :aria-label="t('recruiting_pipeline.pagination')">
            <button v-for="link in applications.links" :key="link.label" type="button" class="min-h-10 rounded-lg border px-3 py-2 text-sm" :class="link.active ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-primary disabled:opacity-40'" :disabled="!link.url" @click="openPage(link)" v-html="link.label"></button>
        </nav>
    </div>

    <ConfirmActionModal
        :show="Boolean(deleteTarget)"
        :title="t('recruiting_pipeline.erase_title')"
        :message="t('recruiting_pipeline.erase_message', { name: deleteTarget?.name || '' })"
        :confirm-label="t('recruiting_pipeline.erase_confirm')"
        :cancel-label="t('recruiting_pipeline.cancel')"
        :processing="deleting"
        danger
        @cancel="!deleting && (deleteTarget = null)"
        @confirm="confirmErase"
    />
</template>
