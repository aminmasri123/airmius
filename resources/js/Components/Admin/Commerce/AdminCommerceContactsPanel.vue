<script setup>
import axios from 'axios'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const { t } = useI18n()
const label = key => t('commerce.catalogReview.' + key)
const states = ['new', 'in_progress', 'approved', 'completed']
const search = ref('')
const status = ref('')
const rows = ref([])
const page = ref(null)
const busy = ref(false)
const error = ref('')
const draft = ref(null)
let filters = {}
let disposed = false
const abort = new AbortController()

onBeforeUnmount(() => {
    disposed = true
    abort.abort()
})

const fail = (failure, fallback) => {
    const code = failure.response?.status
    if ([401, 403, 404, 409, 419].includes(code)) {
        rows.value = []
        draft.value = null
        error.value = [404, 409].includes(code) ? 'changed' : 'denied'
    } else {
        error.value = fallback
    }
}

async function load(target = 1, apply = false) {
    if (busy.value || disposed || draft.value) return
    if (apply) filters = {
        public_contact_requests_search: search.value.trim(),
        public_contact_requests_status: status.value,
    }
    busy.value = true
    rows.value = []
    error.value = ''
    try {
        const { data } = await axios.get(route('admin.commerce.contacts.index'), {
            signal: abort.signal,
            params: { ...filters, public_contact_requests_page: target },
            headers: { Accept: 'application/json' },
        })
        if (!Array.isArray(data.data) || !data.pagination) throw new Error()
        page.value = data.pagination
        rows.value = data.data
        search.value = page.value.search
        status.value = page.value.status
    } catch (failure) {
        fail(failure, 'loadError')
    } finally {
        busy.value = false
    }
}

function edit(row) {
    error.value = ''
    draft.value = { id: row.id, status: row.status, notes: row.internal_notes || '', revision: row.revision }
}

async function save() {
    if (busy.value || !draft.value) return
    busy.value = true
    error.value = ''
    const { id, status, notes, revision } = draft.value
    try {
        const { data } = await axios.patch(route('admin.commerce.contacts.update', id), {
            status, internal_notes: notes.trim() || null, revision,
        }, { headers: { Accept: 'application/json' } })
        if (data.data?.id !== id) throw new Error()
        draft.value = null
    } catch (failure) {
        fail(failure, 'failed')
        return
    } finally {
        busy.value = false
    }
    await load(page.value.current_page)
}

onMounted(() => load())
</script>

<template>
    <section class="surface-card min-w-0 space-y-4 p-4 sm:p-5" data-admin-list="public_contact_requests" :aria-busy="busy">
        <h2 class="text-lg font-semibold text-primary">{{ label('contacts') }}</h2>
        <form class="flex flex-wrap gap-2" @submit.prevent="load(1, true)">
            <input v-model="search" type="search" maxlength="200" class="min-w-0 flex-1 basis-52 rounded-lg border-border bg-inputBg text-sm text-primary"
                :aria-label="label('search')" :placeholder="label('search')" :disabled="busy || !!draft">
            <select v-model="status" :disabled="busy || !!draft" :aria-label="t('Status')" class="max-w-full rounded-lg border-border bg-inputBg text-sm text-primary">
                <option value="">{{ label('all') }}</option>
                <option v-for="state in states" :key="state" :value="state">{{ label(state) }}</option>
            </select>
            <button type="submit" class="rounded-lg bg-buttonPrimary px-4 py-2 text-sm text-buttonTextPrimary disabled:opacity-50" :disabled="busy || !!draft">{{ label('searchButton') }}</button>
        </form>
        <p v-if="busy" role="status">{{ label('loading') }}</p>
        <div v-if="error && !draft" role="alert" class="flex flex-wrap items-center gap-3 text-readable-red">
            {{ label(error) }}
            <button type="button" class="rounded-lg border border-border px-3 py-2 text-primary" @click="load(page?.current_page)">{{ label('retry') }}</button>
        </div>
        <template v-if="page && (!error || draft)">
            <div class="flex flex-wrap items-center gap-3 text-sm text-secondary">
                <span aria-live="polite">{{ label('total') }} · {{ page.total }}</span>
                <template v-if="page.last_page > 1">
                    <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="busy || !!draft || page.current_page <= 1" @click="load(page.current_page - 1)">{{ t('files.back') }}</button>
                    <span dir="ltr">{{ page.current_page }} / {{ page.last_page }}</span>
                    <button type="button" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" :disabled="busy || !!draft || page.current_page >= page.last_page" @click="load(page.current_page + 1)">{{ t('files.next') }}</button>
                </template>
            </div>
            <p v-if="!rows.length && !busy" role="status">{{ label('empty') }}</p>
            <article v-for="row in rows" :key="row.id" class="min-w-0 space-y-2 rounded-lg border border-border p-3 text-sm text-primary [overflow-wrap:anywhere]">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold" dir="auto">{{ row.subject || row.name }}</h3>
                    <span class="rounded-full bg-muted px-3 py-1">{{ label(row.status) }}</span>
                </div>
                <p class="text-secondary"><bdi>{{ row.name }}</bdi> · <bdi>{{ row.email }}</bdi> · <bdi>{{ row.created_at?.slice(0, 10) }}</bdi></p>
                <p class="whitespace-pre-wrap" dir="auto">{{ row.message }}</p>
                <form v-if="draft?.id === row.id" class="space-y-3" @submit.prevent="save">
                    <label class="block">{{ t('Status') }}
                        <select v-model="draft.status" class="mt-1 block max-w-full rounded-lg border-border bg-inputBg text-sm" :disabled="busy">
                            <option v-for="state in states" :key="state" :value="state">{{ label(state) }}</option>
                        </select>
                    </label>
                    <label class="block">{{ label('note') }}
                        <textarea v-model="draft.notes" rows="4" maxlength="2000" dir="auto" class="mt-1 block w-full rounded-lg border-border bg-inputBg text-sm" :disabled="busy"></textarea>
                    </label>
                    <p v-if="error" role="alert" class="text-readable-red">{{ label(error) }}</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="submit" :disabled="busy" class="rounded-lg bg-buttonPrimary px-4 py-2 text-buttonTextPrimary">{{ label('save') }}</button>
                        <button type="button" :disabled="busy" class="rounded-lg border border-border px-3 py-2" @click="draft = null; error = ''">{{ label('cancel') }}</button>
                    </div>
                </form>
                <template v-else>
                    <p v-if="row.internal_notes" class="whitespace-pre-wrap rounded-lg bg-muted p-3">{{ label('note') }} · <bdi>{{ row.internal_notes }}</bdi></p>
                    <button type="button" :disabled="busy || !!draft" class="rounded-lg border border-border px-3 py-2 disabled:opacity-50" @click="edit(row)">{{ label('edit') }}</button>
                </template>
            </article>
        </template>
    </section>
</template>
