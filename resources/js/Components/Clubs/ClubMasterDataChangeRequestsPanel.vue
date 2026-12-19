<script setup>
import AppLoadingState from '@/Components/UI/AppLoadingState.vue'
import translations from '@/i18n/clubMasterDataChangeRequestLocalization.json'
import { formFailureText, safeFieldMessage } from '@/services/formFeedbackMessages'
import { usePage } from '@inertiajs/vue3'
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    clubId: { type: [Number, String], required: true },
})

const emit = defineEmits(['approved', 'submitted', 'rejected'])

const { locale } = useI18n({ useScope: 'global' })
const page = usePage()
const currentUserId = computed(() => Number(page.props?.auth?.user?.id || 0))
const messages = computed(() => translations[locale.value] || translations.de)

const t = (key) => {
    const parts = key.split('.')
    let value = messages.value
    let fallback = translations.de
    for (const part of parts) {
        value = value?.[part]
        fallback = fallback?.[part]
    }
    return value || fallback || key
}

const SENSITIVE_FIELD_OPTIONS = [
    { key: 'tax_number', type: 'text' },
    { key: 'tax_authority', type: 'text' },
    { key: 'vat_id', type: 'text' },
    { key: 'tax_status', type: 'select' },
    { key: 'tax_exemption_valid_until', type: 'date' },
    { key: 'registry_authority', type: 'text' },
    { key: 'registry_number', type: 'text' },
    { key: 'official_club_number', type: 'text' },
    { key: 'sepa_account_holder', type: 'text' },
    { key: 'sepa_iban', type: 'text' },
    { key: 'sepa_bic', type: 'text' },
]

const baseUrl = computed(() => `/api/v1/clubs/${encodeURIComponent(props.clubId)}/master-data-change-requests`)
const requests = ref([])
const loading = ref(true)
const submitting = ref(false)
const decidingId = ref(null)
const error = ref('')
const feedback = ref('')
const reviewNotes = reactive({})

const draftRows = ref([{ field: 'tax_number', value: '' }])

const fieldMeta = (key) => SENSITIVE_FIELD_OPTIONS.find((item) => item.key === key) || { key, type: 'text' }

const availableFieldsForRow = (rowIndex) => {
    const used = new Set(draftRows.value.filter((_, idx) => idx !== rowIndex).map((row) => row.field))
    return SENSITIVE_FIELD_OPTIONS.filter((item) => !used.has(item.key))
}

const addRow = () => {
    const used = new Set(draftRows.value.map((row) => row.field))
    const next = SENSITIVE_FIELD_OPTIONS.find((item) => !used.has(item.key))
    if (!next) return
    draftRows.value.push({ field: next.key, value: next.type === 'select' ? 'nonprofit' : '' })
}

const removeRow = (index) => {
    if (draftRows.value.length <= 1) return
    draftRows.value.splice(index, 1)
}

const apiError = (cause) => {
    const status = cause?.response?.status
    if (status === 422) {
        const firstFieldError = Object.values(cause.response.data?.errors || {}).flat()[0]
        if (firstFieldError) return safeFieldMessage(firstFieldError, locale.value)
        if (cause.response.data?.message) return safeFieldMessage(cause.response.data.message, locale.value)
    }
    return formFailureText(status, locale.value)
}

const loadRequests = async () => {
    loading.value = true
    error.value = ''
    try {
        const response = await window.axios.get(baseUrl.value, { headers: { Accept: 'application/json' } })
        requests.value = Array.isArray(response.data?.data) ? response.data.data : []
    } catch (cause) {
        error.value = apiError(cause)
    } finally {
        loading.value = false
    }
}

const submitRequest = async () => {
    error.value = ''
    feedback.value = ''

    const payload = {}
    for (const row of draftRows.value) {
        const raw = typeof row.value === 'string' ? row.value.trim() : row.value
        if (raw !== '' && raw !== null && raw !== undefined) {
            payload[row.field] = raw
        }
    }

    if (Object.keys(payload).length === 0) {
        error.value = t('emptyValueError')
        return
    }

    submitting.value = true
    try {
        const response = await window.axios.post(baseUrl.value, payload, { headers: { Accept: 'application/json' } })
        const created = response.data?.data
        feedback.value = created?.status === 'applied' ? t('submittedApplied') : t('submittedPending')
        draftRows.value = [{ field: 'tax_number', value: '' }]
        await loadRequests()
        emit('submitted', created)
    } catch (cause) {
        error.value = apiError(cause)
    } finally {
        submitting.value = false
    }
}

const decide = async (item, action) => {
    error.value = ''
    feedback.value = ''
    decidingId.value = item.id
    try {
        const note = (reviewNotes[item.id] || '').trim()
        const response = await window.axios.post(
            `${baseUrl.value}/${item.id}/${action}`,
            note ? { review_note: note } : {},
            { headers: { Accept: 'application/json' } },
        )
        const updated = response.data?.data
        reviewNotes[item.id] = ''
        feedback.value = action === 'approve' ? t('approvedSuccess') : t('rejectedSuccess')
        await loadRequests()
        emit(action === 'approve' ? 'approved' : 'rejected', updated)
    } catch (cause) {
        error.value = apiError(cause)
    } finally {
        decidingId.value = null
    }
}

const isOpenStatus = (status) => status === 'pending' || status === 'conflict'
const isOwnRequest = (item) => Number(item?.requester?.id || 0) === currentUserId.value && currentUserId.value > 0

const statusBadgeClass = (status) => {
    if (status === 'approved' || status === 'applied') return 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
    if (status === 'rejected') return 'border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-300'
    if (status === 'conflict') return 'border-amber-500/40 bg-amber-500/15 text-amber-800 dark:text-amber-300'
    return 'border-sky-500/30 bg-sky-500/10 text-sky-700 dark:text-sky-300'
}

const formatDateTime = (iso) => {
    if (!iso) return ''
    try {
        return new Intl.DateTimeFormat(locale.value || 'de', {
            dateStyle: 'medium',
            timeStyle: 'short',
        }).format(new Date(iso))
    } catch {
        return iso
    }
}

onMounted(loadRequests)
</script>

<template>
    <section
        class="surface-card space-y-5 p-5"
        aria-labelledby="club-master-data-change-requests-title"
        data-testid="club-master-data-change-requests-panel"
    >
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="club-master-data-change-requests-title" class="text-lg font-semibold text-primary">
                    {{ t('title') }}
                </h2>
                <p class="mt-1 text-sm text-secondary">
                    {{ t('subtitle') }}
                </p>
            </div>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-lg border border-border bg-bg px-3 py-1.5 text-xs font-semibold text-primary hover:bg-inputBg"
                :disabled="loading"
                @click="loadRequests"
            >
                <i class="las la-sync" aria-hidden="true"></i>
                <span>{{ t('refresh') }}</span>
            </button>
        </div>

        <div
            v-if="error"
            class="rounded-lg border border-danger/30 bg-danger/10 p-3 text-sm text-readable-red"
            role="alert"
        >
            {{ error }}
        </div>

        <div
            v-if="feedback"
            class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-700 dark:text-emerald-300"
            role="status"
        >
            {{ feedback }}
        </div>

        <form class="space-y-3 rounded-xl border border-border bg-bg p-4" @submit.prevent="submitRequest">
            <h3 class="text-sm font-semibold text-primary">{{ t('newRequest') }}</h3>

            <div
                v-for="(row, index) in draftRows"
                :key="index"
                class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)_auto] sm:items-end"
            >
                <div>
                    <label class="mb-1 block text-xs font-semibold text-secondary" :for="`mdcr-field-${index}`">
                        {{ t('fieldLabel') }}
                    </label>
                    <select
                        :id="`mdcr-field-${index}`"
                        v-model="row.field"
                        class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                        @change="row.value = fieldMeta(row.field).type === 'select' ? 'nonprofit' : ''"
                    >
                        <option
                            v-for="option in availableFieldsForRow(index)"
                            :key="option.key"
                            :value="option.key"
                        >
                            {{ t(`fieldNames.${option.key}`) }}
                        </option>
                    </select>
                </div>

                <div>
                    <label class="mb-1 block text-xs font-semibold text-secondary" :for="`mdcr-value-${index}`">
                        {{ t('valueLabel') }}
                    </label>
                    <select
                        v-if="fieldMeta(row.field).type === 'select'"
                        :id="`mdcr-value-${index}`"
                        v-model="row.value"
                        class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    >
                        <option value="unknown">{{ t('taxStatus.unknown') }}</option>
                        <option value="nonprofit">{{ t('taxStatus.nonprofit') }}</option>
                        <option value="taxable">{{ t('taxStatus.taxable') }}</option>
                        <option value="mixed">{{ t('taxStatus.mixed') }}</option>
                    </select>
                    <input
                        v-else-if="fieldMeta(row.field).type === 'date'"
                        :id="`mdcr-value-${index}`"
                        v-model="row.value"
                        type="date"
                        class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    />
                    <input
                        v-else
                        :id="`mdcr-value-${index}`"
                        v-model="row.value"
                        type="text"
                        autocomplete="off"
                        :placeholder="t('valuePlaceholder')"
                        class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                    />
                </div>

                <button
                    v-if="draftRows.length > 1"
                    type="button"
                    class="rounded-lg border border-border px-3 py-2 text-xs font-semibold text-readable-red hover:bg-inputBg"
                    @click="removeRow(index)"
                >
                    {{ t('removeField') }}
                </button>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                <button
                    type="button"
                    class="text-xs font-semibold text-primary underline-offset-2 hover:underline disabled:opacity-50"
                    :disabled="draftRows.length >= SENSITIVE_FIELD_OPTIONS.length"
                    @click="addRow"
                >
                    + {{ t('addField') }}
                </button>

                <button
                    type="submit"
                    class="inline-flex items-center gap-2 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-60"
                    :disabled="submitting"
                >
                    <span>{{ submitting ? t('submitting') : t('submit') }}</span>
                </button>
            </div>
        </form>

        <div class="space-y-3">
            <h3 class="text-sm font-semibold text-primary">{{ t('listTitle') }}</h3>

            <AppLoadingState v-if="loading" :label="t('loading')" inline />

            <p v-else-if="requests.length === 0" class="rounded-lg border border-border bg-bg p-4 text-sm text-secondary">
                {{ t('empty') }}
            </p>

            <div v-else class="space-y-3">
                <article
                    v-for="item in requests"
                    :key="item.id"
                    class="rounded-xl border border-border bg-bg p-4"
                    :data-testid="`master-data-request-${item.id}`"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-primary">#{{ item.id }}</span>
                                <span
                                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                                    :class="statusBadgeClass(item.status)"
                                >
                                    {{ t(`status.${item.status}`) }}
                                </span>
                            </div>
                            <p class="text-xs text-secondary">
                                {{ t('fields') }}:
                                <span class="font-medium text-primary">
                                    {{ (item.fields || []).map((f) => t(`fieldNames.${f}`)).join(', ') }}
                                </span>
                            </p>
                        </div>

                        <span class="text-xs text-secondary">{{ formatDateTime(item.created_at) }}</span>
                    </div>

                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-secondary">
                        <span v-if="item.requester?.name">
                            {{ t('requester') }}: <strong class="text-primary">{{ item.requester.name }}</strong>
                        </span>
                        <span v-if="item.reviewer?.name">
                            {{ t('reviewer') }}: <strong class="text-primary">{{ item.reviewer.name }}</strong>
                            <template v-if="item.reviewed_at"> ({{ formatDateTime(item.reviewed_at) }})</template>
                        </span>
                    </div>

                    <p v-if="item.review_note" class="mt-2 rounded-lg bg-inputBg px-3 py-2 text-xs text-primary">
                        {{ item.review_note }}
                    </p>

                    <p v-if="item.status === 'conflict'" class="mt-2 text-xs font-medium text-amber-700 dark:text-amber-300">
                        {{ t('conflictHint') }}
                    </p>

                    <div v-if="isOpenStatus(item.status)" class="mt-3 border-t border-border pt-3">
                        <p v-if="isOwnRequest(item)" class="text-xs text-secondary">
                            {{ t('fourEyesNotice') }}
                        </p>
                        <div v-else class="space-y-2">
                            <label class="block text-xs font-semibold text-secondary" :for="`mdcr-note-${item.id}`">
                                {{ t('reviewNote') }}
                            </label>
                            <input
                                :id="`mdcr-note-${item.id}`"
                                v-model="reviewNotes[item.id]"
                                type="text"
                                :placeholder="t('reviewNotePlaceholder')"
                                class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary"
                            />
                            <div class="flex flex-wrap gap-2 pt-1">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-60"
                                    :disabled="decidingId === item.id"
                                    @click="decide(item, 'approve')"
                                >
                                    <span>{{ decidingId === item.id ? t('processing') : t('approve') }}</span>
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1.5 rounded-lg border border-rose-500/40 bg-rose-500/10 px-3.5 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-500/20 disabled:opacity-60 dark:text-rose-300"
                                    :disabled="decidingId === item.id"
                                    @click="decide(item, 'reject')"
                                >
                                    <span>{{ decidingId === item.id ? t('processing') : t('reject') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </section>
</template>
