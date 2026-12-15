<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, reactive, ref, watch } from 'vue'
import MailHistoryPager from '@/Components/Admin/MailCenter/MailHistoryPager.vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })

const { t, te, locale } = useI18n({ useScope: 'global' })
const { t: deliveryText } = useI18n({
    useScope: 'local',
    messages: {
        de: { queued: 'In Warteschlange', scheduled: 'Geplant', cancelled: 'Abgebrochen', lastAttempt: 'Letzter Versuch' },
        en: { queued: 'Queued', scheduled: 'Scheduled', cancelled: 'Cancelled', lastAttempt: 'Last attempt' },
        fr: { queued: 'En attente', scheduled: 'Planifié', cancelled: 'Annulé', lastAttempt: 'Dernière tentative' },
        ar: { queued: 'في قائمة الانتظار', scheduled: 'مجدول', cancelled: 'ملغى', lastAttempt: 'آخر محاولة' },
    },
})
const deliveryStatuses = ['sent', 'failed', 'skipped', 'resolved', 'queued', 'scheduled', 'cancelled']
const localeCode = computed(() => String(locale.value || 'de').replace('_', '-'))
const tx = (key, fallback, params) => te(key) ? t(key, params) : fallback
const formatNumber = (value) => new Intl.NumberFormat(localeCode.value).format(Number(value || 0))
const formatDate = (value) => {
    if (!value) return '-'

    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return value

    return new Intl.DateTimeFormat(localeCode.value, { dateStyle: 'medium', timeStyle: 'short' }).format(date)
}
const categoryLabel = (category) => tx(`mail_center.categories.${category}`, category)
const paginationLabel = (label) => String(label || '')
    .replace(/<[^>]*>/g, '')
    .replace(/&laquo;/g, '«')
    .replace(/&raquo;/g, '»')
    .replace(/&amp;/g, '&')

const props = defineProps({
    deliveries: {
        type: Object,
        required: true,
    },
    summary: {
        type: Object,
        default: () => ({}),
    },
    queue: {
        type: Object,
        default: () => ({}),
    },
    senders: {
        type: Array,
        default: () => [],
    },
    preferences: {
        type: Object,
        default: () => ({}),
    },
    canManageSecrets: {
        type: Boolean,
        default: false,
    },
    audit_pagination: { type: Object, default: null },
    audit_categories: { type: Array, default: () => [] },
    audits: {
        type: Array,
        default: () => [],
    },
    categories: {
        type: Array,
        default: () => [],
    },
    types: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
})

const filterForm = useForm({
    status: props.filters.status || '',
    type: props.filters.type || '',
})

const preferenceForm = useForm({
    invoice_primary_category: props.preferences.invoice_primary_category || 'system',
    invoice_fallback_category: props.preferences.invoice_fallback_category || 'billing',
    disabled_categories: props.preferences.disabled_categories || [],
})

const deliveryRows = computed(() => props.deliveries.data || [])
const recentFailedJobs = computed(() => props.queue.recent_failed_jobs || [])
const queueJobTypes = computed(() => props.queue.job_types || [])
const recentQueueJobs = computed(() => props.queue.recent_jobs || [])
const resendCategories = reactive({})
const senderForms = reactive(Object.fromEntries(props.senders.map((sender) => [
    sender.category,
    {
        from_address: sender.address || '',
        from_name: sender.name || '',
        host: sender.host || '',
        port: sender.port || '',
        username: sender.username || '',
        scheme: sender.scheme || '',
        active: !sender.disabled,
        new_password: '',
    },
])))

const queueSearch = ref(props.queue.queue_name || '')
const tooLong = computed(() => Array.from(queueSearch.value.trim()).length > 120)
watch(() => props.queue.queue_name, value => { queueSearch.value = value || '' })

const visit = (changes) => {
    const history = {
        status: props.filters.status || undefined,
        type: props.filters.type || undefined,
        page: props.deliveries.current_page,
        audit_category: props.audit_pagination?.category || undefined,
        audit_page: props.audit_pagination?.current_page,
        queue_name: props.queue.queue_name || undefined,
        jobs_page: props.queue.jobs_pagination?.current_page,
        groups_page: props.queue.groups_pagination?.current_page,
        failures_page: props.queue.failures_pagination?.current_page,
        ...changes,
    }
    const query = Object.fromEntries(Object.entries(history).filter(([key, value]) =>
        value !== undefined && value !== '' && !((key === 'page' || key.endsWith('_page')) && value === 1)
    ))
    router.get(route('admin.mail-center.index'), query, { preserveState: true, preserveScroll: true })
}
const applyFilters = () => visit({ status: filterForm.status, type: filterForm.type, page: 1 })
const applyQueue = (reset = false) => {
    if (reset) queueSearch.value = ''
    if (tooLong.value) return
    visit({ queue_name: queueSearch.value.trim(), groups_page: 1, jobs_page: 1, failures_page: 1 })
}

const clearFilters = () => {
    filterForm.status = ''
    filterForm.type = ''
    applyFilters()
}

const savePreferences = () => {
    preferenceForm.put(route('admin.mail-center.preferences.update'), {
        preserveScroll: true,
    })
}

const toggleDisabledCategory = (category, checked) => {
    const current = new Set(preferenceForm.disabled_categories || [])

    if (checked) {
        current.add(category)
    } else {
        current.delete(category)
    }

    current.delete('system')
    preferenceForm.disabled_categories = Array.from(current)
}

const pendingAction = ref('')
const feedback = reactive({ target: '', error: '' })
const selectedCategory = (delivery) => [
    resendCategories[delivery.id], delivery.fallback_category, delivery.primary_category, 'billing',
].find(value => props.categories.includes(value)) || props.categories[0] || ''

const runAction = (target, method, url, data) => {
    if (pendingAction.value) return
    pendingAction.value = target
    feedback.target = target
    feedback.error = ''
    router[method](url, data, {
        preserveScroll: true,
        onError: (errors) => {
            feedback.error = Object.values(errors).flat().find(message => typeof message === 'string') || ''
        },
        onFinish: () => { pendingAction.value = '' },
    })
}

const resendDelivery = (delivery) => {
    const category = selectedCategory(delivery)
    if (!delivery.resendable || !category) return
    runAction(delivery.id, 'post', route('admin.mail-center.resend', delivery.id), { category })
}

const resolveDelivery = (delivery) => {
    if (delivery.resolvable) runAction(delivery.id, 'put', route('admin.mail-center.resolve', delivery.id), {})
}

const saveSender = (sender) => {
    if (pendingAction.value) return
    const form = senderForms[sender.category]
    const secret = form.new_password
    form.new_password = ''
    runAction(sender.category, 'put', route('admin.mail-center.senders.update', sender.category), {
        from_address: form.from_address,
        from_name: form.from_name,
        host: form.host,
        port: form.port,
        username: form.username,
        scheme: form.scheme,
        active: Boolean(form.active),
        ...(secret.trim() ? { new_password: secret } : {}),
    })
}

const testSender = (sender) => {
    runAction(sender.category, 'post', route('admin.mail-center.senders.test', sender.category), {})
}

const statusLabel = (status) => ({
    sent: t('mail_center.status.sent'),
    failed: t('mail_center.status.failed'),
    skipped: t('mail_center.status.skipped'),
    resolved: t('mail_center.status.resolved'),
    queued: deliveryText('queued'),
    scheduled: deliveryText('scheduled'),
    cancelled: deliveryText('cancelled'),
}[status] || status || '-')

const statusClass = (status) => ({
    sent: 'border-success/30 bg-success/10 text-readable-emerald',
    failed: 'border-error/30 bg-error/10 text-readable-red',
    skipped: 'border-warning/30 bg-warning/10 text-readable-amber',
    resolved: 'border-info/30 bg-info/10 text-readable-sky',
}[status] || 'border-border bg-muted text-secondary')

const readyLabel = (sender) => {
    if (sender.resolved?.mailer === 'log') {
        return t('mail_center.sender.local_log')
    }

    return sender.ready ? t('mail_center.sender.ready') : t('mail_center.sender.incomplete')
}
</script>

<template>
    <Head :title="t('mail_center.page_title')" />

    <div class="space-y-5">
        <section class="surface-card p-5">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ t('mail_center.eyebrow') }}</p>
                    <h1 class="mt-1 text-2xl font-bold text-primary">{{ t('mail_center.title') }}</h1>
                    <p class="mt-2 max-w-3xl text-sm text-secondary">
                        {{ t('mail_center.intro') }}
                    </p>
                </div>
                <div class="rounded-lg border border-border bg-bg px-4 py-3 text-sm text-secondary">
                    {{ t('mail_center.local_test_notice') }}
                </div>
            </div>
        </section>

        <section class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            <div class="surface-card p-4">
                <p class="text-xs font-semibold uppercase text-secondary">{{ t('mail_center.summary.total') }}</p>
                <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(summary.total) }}</p>
            </div>
            <div class="surface-card p-4">
                <p class="text-xs font-semibold uppercase text-secondary">{{ t('mail_center.summary.sent') }}</p>
                <p class="mt-2 text-2xl font-bold text-readable-emerald">{{ formatNumber(summary.sent) }}</p>
            </div>
            <div class="surface-card p-4">
                <p class="text-xs font-semibold uppercase text-secondary">{{ t('mail_center.summary.failed') }}</p>
                <p class="mt-2 text-2xl font-bold text-readable-red">{{ formatNumber(summary.failed) }}</p>
            </div>
            <div class="surface-card p-4">
                <p class="text-xs font-semibold uppercase text-secondary">{{ t('mail_center.summary.skipped') }}</p>
                <p class="mt-2 text-2xl font-bold text-readable-amber">{{ formatNumber(summary.skipped) }}</p>
            </div>
            <div class="surface-card p-4">
                <p class="text-xs font-semibold uppercase text-secondary">{{ t('mail_center.summary.resolved') }}</p>
                <p class="mt-2 text-2xl font-bold text-readable-sky">{{ formatNumber(summary.resolved) }}</p>
            </div>
        </section>

        <section class="grid gap-5 xl:grid-cols-[1.1fr_0.9fr]">
            <div class="surface-card p-5">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h2 class="text-lg font-semibold text-primary">{{ t('mail_center.sender_rules.title') }}</h2>
                        <p class="mt-1 text-sm text-secondary">
                            {{ t('mail_center.sender_rules.hint') }}
                        </p>
                    </div>
                    <form class="grid gap-3 sm:grid-cols-[1fr_1fr_auto]" @submit.prevent="savePreferences">
                        <label class="text-sm font-semibold text-primary">
                            {{ t('mail_center.sender_rules.primary') }}
                            <select v-model="preferenceForm.invoice_primary_category" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                                <option v-for="category in categories" :key="category" :value="category">{{ categoryLabel(category) }}</option>
                            </select>
                        </label>
                        <label class="text-sm font-semibold text-primary">
                            Ersatz
                            <select v-model="preferenceForm.invoice_fallback_category" class="mt-1 w-full rounded-lg border-border bg-inputBg text-primary">
                                <option value="">{{ t('mail_center.sender_rules.no_fallback') }}</option>
                                <option v-for="category in categories" :key="category" :value="category">{{ categoryLabel(category) }}</option>
                            </select>
                        </label>
                        <button
                            type="submit"
                            class="self-end rounded-lg border border-buttonPrimary bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary transition hover:brightness-110 disabled:cursor-not-allowed disabled:border-border disabled:bg-muted disabled:text-secondary disabled:hover:brightness-100"
                            :disabled="preferenceForm.processing"
                        >
                            {{ t('mail_center.actions.save') }}
                        </button>
                    </form>
                </div>

                <div class="mt-5 grid gap-3 md:grid-cols-2">
                    <div v-for="sender in senders" :key="sender.category" class="rounded-lg border border-border bg-bg p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="text-sm font-semibold text-primary">{{ categoryLabel(sender.category) }}</p>
                                <p class="mt-1 text-xs text-secondary">{{ sender.address }}</p>
                            </div>
                            <span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="sender.ready || sender.resolved?.mailer === 'log' ? 'border-success/30 bg-success/10 text-readable-emerald' : 'border-warning/30 bg-warning/10 text-readable-amber'">
                                {{ sender.disabled ? t('mail_center.sender.disabled') : readyLabel(sender) }}
                            </span>
                        </div>
                        <p class="mt-3 text-xs text-secondary">
                            {{ t('mail_center.sender.mailer') }} {{ sender.resolved?.mailer || sender.mailer || '-' }}
                        </p>
                        <div v-if="canManageSecrets" class="mt-4 space-y-3 border-t border-border pt-4">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="text-xs font-semibold text-secondary">
                                    {{ t('mail_center.fields.from_address') }}
                                    <input v-model="senderForms[sender.category].from_address" type="email" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                </label>
                                <label class="text-xs font-semibold text-secondary">
                                    {{ t('mail_center.fields.from_name') }}
                                    <input v-model="senderForms[sender.category].from_name" type="text" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                </label>
                                <label class="text-xs font-semibold text-secondary">
                                    {{ t('mail_center.fields.smtp_host') }}
                                    <input v-model="senderForms[sender.category].host" type="text" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                </label>
                                <label class="text-xs font-semibold text-secondary">
                                    Port
                                    <input v-model="senderForms[sender.category].port" type="number" min="1" max="65535" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                </label>
                                <label class="text-xs font-semibold text-secondary">
                                    {{ t('mail_center.fields.smtp_user') }}
                                    <input v-model="senderForms[sender.category].username" type="email" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                </label>
                                <label class="text-xs font-semibold text-secondary">
                                    {{ t('mail_center.fields.encryption') }}
                                    <select v-model="senderForms[sender.category].scheme" class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                                        <option value="">{{ t('mail_center.fields.default') }}</option>
                                        <option value="smtp">smtp</option>
                                        <option value="smtps">smtps</option>
                                    </select>
                                </label>
                            </div>

                            <label class="block text-xs font-semibold text-secondary">
                                {{ t('mail_center.fields.new_password') }}
                                <input
                                    v-model="senderForms[sender.category].new_password"
                                    :disabled="!!pendingAction"
                                    type="password"
                                    autocomplete="new-password"
                                    :placeholder="t('mail_center.fields.password_placeholder')"
                                    class="mt-1 w-full rounded-lg border-border bg-inputBg text-sm text-primary"
                                >
                            </label>

                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-secondary">
                                    <input v-model="senderForms[sender.category].active" type="checkbox" class="h-4 w-4 rounded border-border bg-inputBg text-readable-accent accent-buttonPrimary">
                                    {{ t('mail_center.sender.active') }}
                                </label>
                                <div class="flex gap-2">
                                    <button type="button" class="rounded-lg border border-border bg-inputBg px-3 py-2 text-xs font-semibold text-primary transition hover:bg-muted" :disabled="!!pendingAction" @click="testSender(sender)">
                                        {{ t('mail_center.actions.test_mail') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-buttonPrimary bg-buttonPrimary px-3 py-2 text-xs font-semibold text-buttonTextPrimary transition hover:brightness-110 disabled:cursor-not-allowed disabled:border-border disabled:bg-muted disabled:text-secondary disabled:hover:brightness-100"
                                        :disabled="!!pendingAction"
                                        @click="saveSender(sender)"
                                    >
                                        {{ t('mail_center.actions.save') }}
                                    </button>
                                </div>
                            </div>

                            <p v-if="feedback.target === sender.category && feedback.error" role="alert" class="text-sm text-readable-red">{{ feedback.error }}</p>
                            <p class="text-xs text-secondary">
                                {{ t('mail_center.sender.password_status', { status: sender.has_password ? t('mail_center.sender.password_set') : t('mail_center.sender.password_unset') }) }}<span v-if="sender.password_updated_at"> · {{ t('mail_center.sender.last_updated', { date: formatDate(sender.password_updated_at) }) }}</span>. {{ t('mail_center.sender.never_shown') }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div data-mail-queue class="surface-card min-w-0 p-5 [overflow-wrap:anywhere]">
                <h2 class="text-lg font-semibold text-primary">{{ t('mail_center.queue.title') }}</h2>
                <form class="mt-4 flex flex-wrap items-end gap-2" @submit.prevent="applyQueue()">
                    <label class="min-w-0 flex-1 text-sm text-secondary">
                        {{ t('mail_center.queue.queue_name') }}
                        <input type="search" v-model="queueSearch" :aria-invalid="tooLong"
                            class="mt-1 w-full min-w-0 rounded-lg border-border bg-inputBg text-primary">
                    </label>
                    <button type="submit" class="rounded-lg border border-border px-3 py-2 text-primary" :disabled="tooLong">{{ t('Suchen') }}</button>
                    <button v-if="queueSearch || queue.queue_name" type="button" class="rounded-lg px-3 py-2 text-primary"
                        @click="applyQueue(true)">{{ t('Filter zurücksetzen') }}</button>
                    <span v-if="tooLong" role="alert" class="text-readable-red">{{ Array.from(queueSearch.trim()).length }} / 120</span>
                </form>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div class="rounded-lg border border-border bg-bg p-4">
                        <p class="text-xs font-semibold uppercase text-secondary">{{ t('mail_center.queue.pending') }}</p>
                        <p class="mt-2 text-2xl font-bold text-primary">{{ formatNumber(queue.pending_jobs) }}</p>
                    </div>
                    <div class="rounded-lg border border-border bg-bg p-4">
                        <p class="text-xs font-semibold uppercase text-secondary">{{ t('mail_center.queue.failed') }}</p>
                        <p class="mt-2 text-2xl font-bold text-readable-red">{{ formatNumber(queue.failed_jobs) }}</p>
                    </div>
                </div>
                <div class="mt-4 space-y-3">
                    <MailHistoryPager data-mail-pages="groups" :label="t('mail_center.queue.type')" :meta="queue.groups_pagination"
                        @change="visit({ groups_page: $event })" />
                    <div v-if="queueJobTypes.length" class="overflow-x-auto rounded-lg border border-border bg-bg">
                        <table class="min-w-full divide-y divide-border text-sm">
                            <thead>
                                <tr class="text-left text-xs uppercase tracking-wide text-secondary">
                                    <th class="px-4 py-3">{{ t('mail_center.queue.type') }}</th>
                                    <th class="px-4 py-3">{{ t('mail_center.queue.queue_name') }}</th>
                                    <th class="px-4 py-3">{{ t('mail_center.queue.count') }}</th>
                                    <th class="px-4 py-3">{{ t('mail_center.queue.oldest') }}</th>
                                    <th class="px-4 py-3">{{ t('mail_center.queue.attempts') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                <tr v-for="(group, index) in queueJobTypes" :key="index">
                                    <td class="px-4 py-3 font-semibold text-primary">{{ group.type }}</td>
                                    <td class="px-4 py-3 text-secondary">{{ group.queue }}</td>
                                    <td class="px-4 py-3 text-primary">{{ formatNumber(group.total) }}</td>
                                    <td class="px-4 py-3 text-secondary">{{ formatDate(group.oldest_at) }}</td>
                                    <td class="px-4 py-3 text-secondary">{{ group.max_attempts }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <details v-if="recentQueueJobs.length" :open="queue.jobs_pagination?.current_page > 1" class="rounded-lg border border-border bg-bg p-4">
                        <summary class="cursor-pointer font-semibold text-primary">{{ t('mail_center.queue.recent') }}</summary>
                        <MailHistoryPager data-mail-pages="jobs" class="mt-3" :label="t('mail_center.queue.pending')" :meta="queue.jobs_pagination"
                            @change="visit({ jobs_page: $event })" />
                        <div class="mt-3 space-y-2">
                            <div v-for="job in recentQueueJobs" :key="job.id" class="flex flex-col gap-1 rounded-lg border border-border p-3 text-xs sm:flex-row sm:items-center sm:justify-between">
                                <span class="font-semibold text-primary">#{{ job.id }} · {{ job.type }}</span>
                                <span class="text-secondary">{{ job.queue }} · {{ formatDate(job.created_at) }} · {{ t('mail_center.queue.attempts') }}: {{ job.attempts }}</span>
                            </div>
                        </div>
                    </details>
                    <MailHistoryPager data-mail-pages="failures" :label="t('mail_center.queue.failed')" :meta="queue.failures_pagination"
                        @change="visit({ failures_page: $event })" />
                    <div v-if="!recentFailedJobs.length" class="rounded-lg border border-border bg-bg p-4 text-sm text-secondary">
                        {{ t('mail_center.queue.empty') }}
                    </div>
                    <div v-for="job in recentFailedJobs" :key="job.id" class="rounded-lg border border-error/20 bg-error/5 p-4">
                        <div class="flex items-center justify-between gap-3 text-xs text-secondary">
                            <span>{{ t('mail_center.queue.job') }} #{{ job.id }} · {{ job.queue }}</span>
                            <span>{{ formatDate(job.failed_at) }}</span>
                        </div>
                        <p class="mt-2 text-sm text-readable-red">{{ job.error }}</p>
                    </div>
                </div>
            </div>
        </section>

        <section v-if="canManageSecrets" data-mail-audits class="surface-card overflow-hidden">
            <div class="space-y-3 border-b border-border p-5">
                <h2 class="text-lg font-semibold text-primary">{{ t('mail_center.audit.title') }}</h2>
                <select :value="audit_pagination?.category || ''" :aria-label="t('mail_center.table.category')"
                    class="w-full max-w-sm rounded-lg border-border bg-inputBg text-primary"
                    @change="visit({ audit_category: $event.target.value, audit_page: 1 })">
                    <option value="">{{ t('Alle') }}</option>
                    <option v-for="category in audit_categories" :key="category" :value="category">{{ categoryLabel(category) }}</option>
                </select>
                <MailHistoryPager data-mail-pages="audit" :label="t('mail_center.audit.title')" :meta="audit_pagination"
                    @change="visit({ audit_page: $event })" />
                <p class="mt-1 text-sm text-secondary">
                    {{ t('mail_center.audit.hint') }}
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-bg">
                        <tr class="text-left text-xs uppercase tracking-wide text-secondary">
                            <th class="px-5 py-3">{{ t('mail_center.table.time') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.category') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.action') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.admin') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.details') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-if="!audits.length">
                            <td colspan="5" class="px-5 py-8 text-center text-secondary">{{ t('mail_center.audit.empty') }}</td>
                        </tr>
                        <tr v-for="audit in audits" :key="audit.id">
                            <td class="px-5 py-4 text-secondary">{{ formatDate(audit.created_at) }}</td>
                            <td class="px-5 py-4 text-primary">{{ categoryLabel(audit.category) }}</td>
                            <td class="px-5 py-4 text-primary">{{ audit.action }}</td>
                            <td class="px-5 py-4 text-secondary">#{{ audit.actor_id || '-' }}</td>
                            <td class="px-5 py-4 text-xs text-secondary">
                                <span v-if="audit.after?.password_changed">{{ t('mail_center.audit.password_changed') }} </span>
                                <span v-if="audit.after?.from_address">{{ t('mail_center.audit.sender') }} {{ audit.after.from_address }}</span>
                                <span v-if="audit.after?.error">{{ t('mail_center.audit.error') }} {{ audit.after.error }}</span>
                                <span v-if="!audit.after?.error && !audit.after?.from_address && !audit.after?.password_changed">-</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section data-mail-deliveries class="surface-card min-w-0 overflow-hidden">
            <div class="border-b border-border p-5">
                <div class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-primary">{{ t('mail_center.log.title') }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ t('mail_center.log.hint') }}</p>
                        <p role="status" class="mt-2 text-sm font-semibold text-primary">{{ t('Gesamt') }} · {{ formatNumber(deliveries.total) }}</p>
                    </div>
                    <form class="grid min-w-0 gap-3 sm:grid-cols-2" @submit.prevent="applyFilters">
                        <select v-model="filterForm.status" :aria-label="t('mail_center.table.status')" class="min-w-0 rounded-lg border-border bg-inputBg text-primary">
                            <option value="">{{ t('mail_center.filters.all_statuses') }}</option>
                            <option v-for="status in deliveryStatuses" :key="status" :value="status">{{ statusLabel(status) }}</option>
                        </select>
                        <select v-model="filterForm.type" :aria-label="t('mail_center.table.type')" class="min-w-0 rounded-lg border-border bg-inputBg text-primary">
                            <option value="">{{ t('mail_center.filters.all_types') }}</option>
                            <option v-for="type in types" :key="type" :value="type">{{ type }}</option>
                        </select>
                        <button type="submit" class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                            {{ t('mail_center.actions.filter') }}
                        </button>
                        <button v-if="filterForm.status || filterForm.type || filters.status || filters.type" type="button" class="rounded-lg border border-border px-4 py-2 text-sm text-primary hover:bg-muted" @click="clearFilters">
                            {{ t('Filter zurücksetzen') }}
                        </button>
                    </form>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-bg">
                        <tr class="text-left text-xs uppercase tracking-wide text-secondary">
                            <th class="px-5 py-3">{{ t('mail_center.table.status') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.type') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.recipient') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.sender') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.time') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.error') }}</th>
                            <th class="px-5 py-3">{{ t('mail_center.table.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        <tr v-if="!deliveryRows.length">
                            <td colspan="7" class="px-5 py-10 text-center text-secondary">
                                {{ filters.status || filters.type ? t('search.no_results') : t('mail_center.log.empty') }}
                            </td>
                        </tr>
                        <tr v-for="delivery in deliveryRows" :key="delivery.id" class="align-top">
                            <td class="px-5 py-4">
                                <span class="rounded-full border px-2 py-1 text-xs font-semibold" :class="statusClass(delivery.status)">
                                    {{ statusLabel(delivery.status) }}
                                </span>
                                <details class="mt-3 min-w-36 text-xs text-secondary">
                                    <summary class="cursor-pointer font-semibold text-primary">{{ t('mail_center.table.details') }}</summary>
                                    <p class="mt-2">{{ t('mail_center.queue.attempts') }} · {{ formatNumber(delivery.attempts) }}</p>
                                    <p v-if="delivery.last_attempt_at">{{ deliveryText('lastAttempt') }} · {{ formatDate(delivery.last_attempt_at) }}</p>
                                    <p v-if="delivery.scheduled_at">{{ deliveryText('scheduled') }} · {{ formatDate(delivery.scheduled_at) }}</p>
                                    <p v-if="delivery.cancelled_at">{{ deliveryText('cancelled') }} · {{ formatDate(delivery.cancelled_at) }}</p>
                                </details>
                            </td>
                            <td class="px-5 py-4 text-primary">{{ delivery.mail_type }}</td>
                            <td class="px-5 py-4">
                                <p class="font-semibold text-primary">{{ delivery.recipient.name || '-' }}</p>
                                <p class="text-xs text-secondary">{{ delivery.recipient.email || '-' }}</p>
                            </td>
                            <td class="px-5 py-4">
                                <p class="text-primary">{{ delivery.from_address || '-' }}</p>
                                <p class="text-xs text-secondary">{{ delivery.used_category || delivery.primary_category || '-' }} · {{ delivery.mailer || '-' }}</p>
                            </td>
                            <td class="px-5 py-4 text-secondary">{{ formatDate(delivery.sent_at || delivery.created_at) }}</td>
                            <td class="max-w-md px-5 py-4 text-xs text-secondary">
                                {{ delivery.error_message || '-' }}
                            </td>
                            <td class="min-w-64 px-5 py-4">
                                <div v-if="delivery.resolvable" class="flex flex-col gap-2">
                                    <div v-if="delivery.resendable" class="flex gap-2">
                                        <select :value="selectedCategory(delivery)" :disabled="!!pendingAction" :aria-label="t('mail_center.actions.resend')" @change="resendCategories[delivery.id] = $event.target.value" class="min-w-32 rounded-lg border-border bg-inputBg text-xs text-primary">
                                            <option v-for="category in categories" :key="category" :value="category">
                                                {{ categoryLabel(category) }}
                                            </option>
                                        </select>
                                        <button type="button" class="rounded-lg bg-buttonPrimary px-3 py-2 text-xs font-semibold text-buttonTextPrimary" :disabled="!!pendingAction || !selectedCategory(delivery)" @click="resendDelivery(delivery)">
                                            {{ t('mail_center.actions.resend') }}
                                        </button>
                                    </div>
                                    <button type="button" class="w-fit rounded-lg border border-border px-3 py-2 text-xs font-semibold text-primary hover:bg-muted" :disabled="!!pendingAction" @click="resolveDelivery(delivery)">
                                        {{ t('mail_center.actions.resolve') }}
                                    </button>
                                    <p v-if="feedback.target === delivery.id && feedback.error" role="alert" class="text-sm text-readable-red">{{ feedback.error }}</p>
                                </div>
                                <span v-else class="text-xs text-secondary">-</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="deliveries.last_page > 1" class="flex flex-wrap gap-2 border-t border-border p-4">
                <component
                    :is="link.url && !link.active ? Link : 'span'"
                    v-for="(link, index) in deliveries.links"
                    :key="index"
                    :href="!link.active && link.url || undefined"
                    :aria-current="link.active ? 'page' : undefined"
                    preserve-scroll
                    class="rounded-lg border px-3 py-2 text-sm"
                    :class="link.active ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-primary hover:bg-muted'"
                >
                    {{ paginationLabel(link.label) }}
                </component>
            </div>
        </section>
    </div>
</template>
