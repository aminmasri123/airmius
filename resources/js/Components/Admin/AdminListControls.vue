<script setup>
import { router, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    list: { type: String, required: true },
    tab: { type: String, default: '' },
    csv: { type: Boolean, default: false },
    statusLabel: { type: Function, default: null },
})
const { t, te } = useI18n()
const page = usePage()
const meta = computed(() => page.props.pagination?.[props.list])
const search = ref('')
const status = ref('')
const loading = ref(false)
watch(meta, value => {
    search.value = value?.search || ''
    status.value = value?.status || ''
}, { immediate: true })
const statuses = computed(() => [...new Set([...(meta.value?.statuses || []), status.value].filter(Boolean))])
const statusName = value => {
    if (props.statusLabel) return props.statusLabel(value)
    const key = ['status.', 'commerce.status.', 'marketplace.status.', ''].map(prefix => prefix + value).find(key => te(key))
    return key ? t(key) : String(value).replaceAll('_', ' ')
}
const visit = (target, apply = false) => {
    if (loading.value || !meta.value || target < 1 || target > meta.value.last_page) return
    const url = new URL(page.url, window.location.origin)
    if (props.tab) url.searchParams.set('tab', props.tab)
    const set = (key, value) => {
        const param = props.list + '_' + key
        if (value) url.searchParams.set(param, value)
        else url.searchParams.delete(param)
    }
    if (apply) {
        set('search', search.value.trim())
        set('status', status.value)
    }
    set('page', target > 1 ? target : '')
    loading.value = true
    router.get(url.pathname + url.search, {}, {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => { loading.value = false },
    })
}
</script>

<template>
    <div v-if="meta" class="flex min-w-0 flex-wrap items-center gap-2 p-3 text-sm" :data-admin-list="list">
        <slot name="filters" :loading="loading">
        <form v-if="meta.searchable || statuses.length" class="flex min-w-0 flex-1 basis-64 flex-wrap gap-2" @submit.prevent="visit(1, true)">
            <input v-if="meta.searchable" v-model="search" type="search" maxlength="200" :placeholder="t('Suchen')" :aria-label="t('Suchen')"
                class="min-w-0 flex-1 basis-40 rounded-lg border-border bg-inputBg text-sm text-primary">
            <select v-if="statuses.length" v-model="status" :aria-label="t('Status')" class="max-w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                <option value="">{{ t('Status') }} · {{ t('Alle') }}</option>
                <option v-for="value in statuses" :key="value" :value="value">{{ statusName(value) }}</option>
            </select>
            <button type="submit" :disabled="loading" class="rounded-lg border border-border px-3 py-2 font-semibold">{{ t('Filter') }}</button>
            <button v-if="meta.search || meta.status" type="button" class="rounded-lg border border-border px-3 py-2"
                :disabled="loading" @click="search = ''; status = ''; visit(1, true)">{{ t('Alle') }}</button>
        </form>
        </slot>
        <span aria-live="polite">{{ t('Gesamt') }} · {{ meta.total }}</span>
        <template v-if="meta.last_page > 1">
            <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="loading || meta.current_page <= 1"
                @click="visit(meta.current_page - 1)">{{ t('files.back') }}</button>
            <span dir="ltr" aria-live="polite">{{ meta.current_page }} / {{ meta.last_page }}</span>
            <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="loading || meta.current_page >= meta.last_page"
                @click="visit(meta.current_page + 1)">{{ t('files.next') }}</button>
        </template>
        <a v-if="csv" :href="route('admin.commerce.export.csv', { orders_search: meta.search || undefined, orders_status: meta.status || undefined })"
            class="rounded-lg bg-buttonPrimary px-3 py-2 text-buttonTextPrimary">CSV</a>
    </div>
</template>
