<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, router, usePage } from '@inertiajs/vue3'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const props = defineProps({
    applications: {
        type: Array,
        default: () => [],
    },
    applicationType: { type: String, default: 'trainer' },
})

const page = usePage()
const { t, te, locale, messages } = useI18n({ useScope: 'global' })
const notice = ref(null)
const forms = reactive(Object.fromEntries(props.applications.map((application) => [application.id, {
    review_notes: application.review_notes || '',
    processing: false,
}])))

const tAuto = (value) => {
    const source = String(value || '').trim()
    if (!source || locale.value === 'de') return source

    const dictionary = messages.value?.[locale.value]?.auto || {}
    if (dictionary[source]) return dictionary[source]

    return te(source) ? t(source) : source
}

const pendingCount = computed(() => props.applications.filter((application) => application.status === 'pending').length)
const focusedId = computed(() => new URLSearchParams(page.url.split('?')[1] || '').get('application_id'))
const filter = ref(focusedId.value || !pendingCount.value ? 'all' : 'pending')
const filters = computed(() => [
    { key: 'all', label: tAuto('Alle'), count: props.applications.length },
    { key: 'pending', label: tAuto('Offen'), count: pendingCount.value },
    { key: 'reviewed', label: tAuto('Bearbeitet'), count: props.applications.length - pendingCount.value },
])
const visibleApplications = computed(() => props.applications.filter((application) =>
    filter.value === 'all' || (filter.value === 'pending' ? application.status === 'pending' : application.status !== 'pending'),
))

const statusLabel = (status) => ({
    pending: tAuto('Wartet auf Prüfung'),
    approved: tAuto('Freigegeben'),
    rejected: tAuto('Abgelehnt'),
    withdrawn: tAuto('Zurückgezogen'),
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
    if (application.status !== 'pending' || form.processing) return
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

    <div class="mx-auto w-full min-w-0 max-w-7xl space-y-5">
        <section class="surface-card p-5">
            <div class="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                <div>
                    <h1 class="text-2xl font-semibold text-primary">{{ applicationType === 'sponsor' ? tAuto('Sponsor-Anträge') : tAuto('Traineranträge') }}</h1>
                    <p class="mt-1 text-sm text-secondary">
                        {{ applicationType === 'sponsor' ? tAuto('Sponsorzugänge werden erst nach erfolgreicher Prüfung freigeschaltet.') : tAuto('Trainerzugänge sind sofort aktiv und werden hier nachträglich geprüft.') }}
                    </p>
                </div>
                <span class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-semibold text-primary">
                    {{ pendingCount }} {{ tAuto('offen') }}
                </span>
            </div>
        </section>

        <div v-if="applications.length" class="flex flex-wrap gap-2">
            <button v-for="option in filters" :key="option.key" type="button" :aria-pressed="filter === option.key"
                class="inline-flex min-h-11 items-center gap-2 rounded-xl border px-3 text-sm font-semibold"
                :class="filter === option.key ? 'border-air-blue bg-air-blue/10 text-primary' : 'border-border bg-card text-secondary'"
                @click="filter = option.key">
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
                class="min-w-0 rounded-2xl border border-border bg-card p-4 sm:p-5"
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
                                    {{ applicationType === 'sponsor' ? (application.application_data?.company_name || '-') : (application.application_data?.sports || '-') }}
                                    <span v-if="applicationType === 'sponsor' && application.application_data?.website">
                                        · {{ application.application_data.website }}
                                    </span>
                                    <span v-else-if="application.application_data?.specialties">
                                        · {{ application.application_data.specialties }}
                                    </span>
                                </dd>
                            </div>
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
                    <div v-else-if="application.review_notes" class="min-w-0 rounded-xl border border-border bg-bg p-4 text-sm">
                        <p class="font-semibold text-primary">{{ tAuto('Prüfnotiz') }}</p>
                        <p class="mt-2 whitespace-pre-wrap break-words text-secondary">{{ application.review_notes }}</p>
                    </div>
                </div>
            </article>
        </section>

        <section v-else class="surface-card p-8 text-center text-sm text-secondary">
            {{ applications.length ? tAuto('Keine Einträge') : applicationType === 'sponsor' ? tAuto('Keine Sponsor-Anträge vorhanden.') : tAuto('Keine Traineranträge vorhanden.') }}
        </section>
    </div>
</template>
