<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'
import ReviewNavigation from '../ReviewNavigation.vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const props = defineProps({
    applications: Object,
    query: String,
    filter: String,
    counts: Object,
    applicationType: { type: String, default: 'trainer' },
})

const page = usePage()
const { t, te, locale, messages } = useI18n({ useScope: 'global' })
const { t: reviewLabel } = useI18n({
    useScope: 'local',
    messages: {
        de: { trainerReview: 'Der Trainerzugang wird erst nach Freigabe aktiviert.', experience: 'Erfahrung', certification: 'Qualifikation', interests: 'Interessen', goals: 'Ziele', approved: 'Freigegeben', rejected: 'Abgelehnt', withdrawn: 'Zurückgezogen', revokeRole: 'Trainerrolle entziehen', revokeReason: 'Begründung für den Entzug (erforderlich)', approveReopen: 'Nachträglich freigeben', approveNote: 'Optional bei nachträglicher Freigabe' },
        en: { trainerReview: 'Trainer access starts only after approval.', experience: 'Experience', certification: 'Qualifications', interests: 'Interests', goals: 'Goals', approved: 'Approved', rejected: 'Rejected', withdrawn: 'Withdrawn', revokeRole: 'Revoke trainer role', revokeReason: 'Reason for revocation (required)', approveReopen: 'Approve anyway', approveNote: 'Optional note for approval' },
        fr: { trainerReview: 'L’accès entraîneur est activé après approbation.', experience: 'Expérience', certification: 'Qualifications', interests: 'Intérêts', goals: 'Objectifs', approved: 'Approuvé', rejected: 'Refusé', withdrawn: 'Retiré', revokeRole: 'Retirer le rôle d’entraîneur', revokeReason: 'Motif du retrait (obligatoire)', approveReopen: 'Approuver finalement', approveNote: 'Note facultative pour l’approbation' },
        ar: { trainerReview: 'يُفعّل وصول المدرب بعد الموافقة فقط.', experience: 'الخبرة', certification: 'المؤهلات', interests: 'الاهتمامات', goals: 'الأهداف', approved: 'مقبول', rejected: 'مرفوض', withdrawn: 'مسحوب', revokeRole: 'سحب دور المدرب', revokeReason: 'سبب السحب (مطلوب)', approveReopen: 'الموافقة لاحقاً', approveNote: 'ملاحظة اختيارية للموافقة' },
    },
})
const detailFields = computed(() => props.applicationType === 'sponsor' ? ['interests', 'goals'] : ['experience', 'certification'])
const detailValue = value => Array.isArray(value) ? value.join(', ') : value
const notice = ref(null)
const forms = reactive({})
watch(() => props.applications.data, applications => {
    for (const application of applications) {
        forms[application.id] ??= { review_notes: application.review_notes || '', processing: false }
    }
}, { immediate: true })

const tAuto = (value) => {
    const source = String(value || '').trim()
    if (!source || locale.value === 'de') return source

    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]

    return te(source) ? t(source) : source
}

const pendingCount = computed(() => props.counts.pending)
const focusedId = computed(() => new URLSearchParams(page.url.split('?')[1] || '').get('application_id'))
const filters = computed(() => [
    { key: 'all', label: tAuto('Alle'), count: props.counts.all },
    { key: 'pending', label: tAuto('Offen'), count: pendingCount.value },
    { key: 'reviewed', label: tAuto('Bearbeitet'), count: props.counts.reviewed },
    ...['approved', 'rejected', ...(props.applicationType === 'sponsor' ? ['withdrawn'] : [])]
        .map(key => ({ key, label: reviewLabel(key), count: props.counts[key] })),
])
const apply = (query, status = props.filter) => router.get(
    route(`admin.${props.applicationType === 'sponsor' ? 'sponsor' : 'trainer'}-applications.index`),
    { query: query || undefined, status: query === null ? undefined : status },
)
const visibleApplications = computed(() => props.applications.data)

const statusLabel = (status) => ({
    pending: tAuto('Wartet auf Prüfung'),
    approved: reviewLabel('approved'),
    rejected: reviewLabel('rejected'),
    withdrawn: reviewLabel('withdrawn'),
}[status] || status)

const statusClass = (status) => ({
    pending: 'border-warning/30 bg-warning/10 text-readable-amber',
    approved: 'border-success/30 bg-success/10 text-readable-emerald',
    rejected: 'border-error/30 bg-error/10 text-readable-red',
    withdrawn: 'border-border bg-muted text-secondary',
}[status] || 'border-border bg-muted text-secondary')

const dateLabel = (value) => value
    ? new Intl.DateTimeFormat(({ en: 'en-US', fr: 'fr-FR', ar: 'ar-EG' }[locale.value] || 'de-DE'), { dateStyle: 'medium' }).format(new Date(value))
    : '-'

const submit = (application, action) => {
    const form = forms[application.id]
    const canSubmit = action === 'revoke'
        ? (props.applicationType === 'trainer' && application.status === 'approved')
        : (action === 'approve'
            ? (application.status === 'pending' || (props.applicationType === 'trainer' && application.status === 'rejected'))
            : application.status === 'pending')
    if (!canSubmit || form.processing) return
    form.processing = true
    notice.value = null

    router.put(route(`admin.${props.applicationType === 'sponsor' ? 'sponsor' : 'trainer'}-applications.${action}`, application.id), {
        review_notes: form.review_notes,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            notice.value = { type: 'success', message: page.props.flash?.success || tAuto('Änderung gespeichert.') }
        },
        onError: (errors) => {
            notice.value = { type: 'error', message: errors.review_notes || tAuto('Die Änderung konnte nicht gespeichert werden.') }
        },
        onFinish: () => {
            form.processing = false
        },
    })
}
</script>

<template>
    <Head :title="applicationType === 'sponsor' ? tAuto('Sponsor-Anträge') : tAuto('Traineranträge')" />

    <div :data-role-list="applicationType" class="mx-auto w-full min-w-0 max-w-7xl space-y-5">
        <section class="surface-card p-5">
            <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold text-primary">{{ applicationType === 'sponsor' ? tAuto('Sponsor-Anträge') : tAuto('Traineranträge') }}</h1>
                    <p class="mt-1 text-sm text-secondary">
                        {{ applicationType === 'sponsor' ? tAuto('Sponsorzugänge werden erst nach erfolgreicher Prüfung freigeschaltet.') : reviewLabel('trainerReview') }}
                    </p>
                </div>
                <span class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-semibold text-primary">
                    {{ pendingCount }} {{ tAuto('offen') }}
                </span>
            </div>
        </section>

        <ReviewNavigation :items="applications" :query="query" @search="apply" />
        <div class="flex flex-wrap gap-2">
            <button v-for="option in filters" :key="option.key" type="button" :aria-pressed="filter === option.key"
                class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm font-semibold"
                :class="filter === option.key ? 'border-air-blue bg-air-blue/10 text-primary' : 'border-border bg-card text-secondary'"
                @click="apply(query, option.key)">
                {{ option.label }} <span class="rounded-full bg-muted px-2 py-0.5 tabular-nums">{{ option.count }}</span>
            </button>
        </div>

        <div
            v-if="notice"
            :role="notice.type === 'error' ? 'alert' : 'status'"
            class="rounded-lg border px-4 py-3 text-sm"
            :class="notice.type === 'success' ? 'border-success/30 bg-success/10 text-readable-emerald' : 'border-error/30 bg-error/10 text-readable-red'"
        >
            {{ notice.message }}
        </div>

        <section v-if="visibleApplications.length" class="space-y-4">
            <article v-for="application in visibleApplications" :key="application.id"
                :data-application-id="application.id"
                class="min-w-0 rounded-2xl border border-border bg-card p-4 sm:p-5 [overflow-wrap:anywhere]"
                :class="{ 'ring-2 ring-air-blue/60': String(application.id) === focusedId }">
                <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,20rem)]">
                    <div class="min-w-0 break-words">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-lg font-semibold text-primary">{{ application.user?.name || '-' }}</h2>
                            <span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="statusClass(application.status)">
                                {{ statusLabel(application.status) }}
                            </span>
                        </div>
                        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                            <div>
                                <dt class="text-secondary">{{ tAuto('E-Mail') }}</dt>
                                <dd class="text-primary">{{ application.user?.email || '-' }}</dd>
                            </div>
                            <div>
                                <dt class="text-secondary">{{ tAuto('Beantragt am') }}</dt>
                                <dd class="text-primary">{{ dateLabel(application.requested_at) }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-secondary">{{ tAuto('Nachricht') }}</dt>
                                <dd class="whitespace-pre-wrap text-primary">{{ application.message || '-' }}</dd>
                            </div>
                            <div class="sm:col-span-2">
                                <dt class="text-secondary">{{ applicationType === 'sponsor' ? tAuto('Unternehmen & Interesse') : tAuto('Sportarten & Schwerpunkte') }}</dt>
                                <dd class="whitespace-pre-wrap text-primary">
                                    {{ applicationType === 'sponsor' ? (application.application_data?.company_name || '-') : (detailValue(application.application_data?.sports) || '-') }}
                                    <span v-if="applicationType === 'sponsor' && application.application_data?.website">
                                        · {{ application.application_data.website }}
                                    </span>
                                    <span v-else-if="application.application_data?.specialties">
                                        · {{ detailValue(application.application_data.specialties) }}
                                    </span>
                                </dd>
                            </div>
                            <template v-for="field in detailFields" :key="field">
                                <div v-if="detailValue(application.application_data?.[field])">
                                    <dt class="text-secondary">{{ reviewLabel(field) }}</dt>
                                    <dd class="whitespace-pre-wrap text-primary">{{ detailValue(application.application_data[field]) }}</dd>
                                </div>
                            </template>
                        </dl>
                    </div>

                    <div v-if="application.status === 'pending'" class="min-w-0 space-y-3 rounded-xl border border-border bg-bg p-4">
                        <label class="block">
                            <span class="mb-2 block text-sm font-semibold text-primary">{{ tAuto('Prüfnotiz') }}</span>
                            <textarea v-model="forms[application.id].review_notes" class="block min-h-24 w-full resize-y rounded-xl border border-border bg-inputBg p-3 text-sm text-primary" rows="3" :placeholder="tAuto('Optional bei Freigabe, erforderlich bei Ablehnung')"></textarea>
                        </label>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <button type="button" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="forms[application.id].processing" @click="submit(application, 'approve')">
                                {{ tAuto('Freigeben') }}
                            </button>
                            <button type="button" class="rounded-lg border border-error px-4 py-2 text-sm font-semibold text-readable-red disabled:opacity-50" :disabled="forms[application.id].processing" @click="submit(application, 'reject')">
                                {{ tAuto('Ablehnen') }}
                            </button>
                        </div>
                    </div>
                    <div v-else-if="applicationType === 'trainer' && application.status === 'approved'" class="min-w-0 space-y-3 rounded-xl border border-border bg-bg p-4">
                        <label class="block">
                            <span class="mb-2 block text-sm font-semibold text-primary">{{ tAuto('Prüfnotiz') }}</span>
                            <textarea v-model="forms[application.id].review_notes" class="block min-h-24 w-full resize-y rounded-xl border border-border bg-inputBg p-3 text-sm text-primary" rows="3" :placeholder="reviewLabel('revokeReason')"></textarea>
                        </label>
                        <button type="button" class="w-full rounded-lg border border-error px-4 py-2 text-sm font-semibold text-readable-red disabled:opacity-50" :disabled="forms[application.id].processing" @click="submit(application, 'revoke')">
                            {{ reviewLabel('revokeRole') }}
                        </button>
                    </div>
                    <div v-else-if="applicationType === 'trainer' && application.status === 'rejected'" class="min-w-0 space-y-3 rounded-xl border border-border bg-bg p-4">
                        <label class="block">
                            <span class="mb-2 block text-sm font-semibold text-primary">{{ tAuto('Prüfnotiz') }}</span>
                            <textarea v-model="forms[application.id].review_notes" class="block min-h-24 w-full resize-y rounded-xl border border-border bg-inputBg p-3 text-sm text-primary" rows="3" :placeholder="reviewLabel('approveNote')"></textarea>
                        </label>
                        <button type="button" class="w-full rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="forms[application.id].processing" @click="submit(application, 'approve')">
                            {{ reviewLabel('approveReopen') }}
                        </button>
                    </div>
                    <div v-else-if="application.review_notes" class="min-w-0 rounded-xl border border-border bg-bg p-4 text-sm">
                        <p class="font-semibold text-primary">{{ tAuto('Prüfnotiz') }}</p>
                        <p class="mt-2 whitespace-pre-wrap break-words text-secondary">{{ application.review_notes }}</p>
                    </div>
                </div>
            </article>
        </section>

        <section v-else class="surface-card p-8 text-center text-sm text-secondary">
            {{ counts.all ? tAuto('Keine Einträge') : applicationType === 'sponsor' ? tAuto('Keine Sponsor-Anträge vorhanden.') : tAuto('Keine Traineranträge vorhanden.') }}
        </section>
    </div>
</template>
