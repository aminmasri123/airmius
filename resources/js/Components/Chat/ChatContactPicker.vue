<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    conversationId: { type: Number, default: null },
    selected: { type: Array, required: true },
    disabled: Boolean,
})
const emit = defineEmits(['toggle'])
const { t } = useI18n()
const search = ref('')
const contacts = ref([])
const page = ref(1)
const lastPage = ref(1)
const pending = ref(true)
const failed = ref(false)
let timer
let request

function cancel() {
    clearTimeout(timer)
    request?.abort()
}

function load(target = 1, delay = 0) {
    cancel()
    request = new AbortController()
    const { signal } = request
    pending.value = true
    failed.value = false
    page.value = target
    contacts.value = []
    timer = setTimeout(async () => {
        try {
            const { data } = await window.axios.get(route('auth.friends.index'), {
                params: {
                    choices: 'chat', page: target,
                    q: search.value.trim() || undefined,
                    conversation_id: props.conversationId || undefined,
                },
                headers: { Accept: 'application/json' },
                signal,
            })
            if (signal.aborted) return
            if (!Array.isArray(data?.data?.friends) || data?.meta?.current_page !== target || !(data.meta.last_page >= 1)) {
                failed.value = true
                return
            }
            lastPage.value = data.meta.last_page
            if (target > lastPage.value) return load(Math.max(1, lastPage.value))
            contacts.value = data.data.friends
        } catch {
            if (!signal.aborted) failed.value = true
        } finally {
            if (!signal.aborted) pending.value = false
        }
    }, delay)
}

watch(search, () => load(1, 260))
watch(() => props.conversationId, () => load(), { immediate: true })
onBeforeUnmount(cancel)
</script>

<template>
    <div class="flex min-h-52 flex-1 flex-col gap-2 p-2" :aria-busy="pending">
        <input
            v-model="search"
            type="search"
            maxlength="120"
            autocomplete="off"
            class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-primary placeholder-secondary"
            :aria-label="t('chat.ui.contact_search')"
            :placeholder="t('chat.ui.contact_search')"
            @keydown.enter.prevent
        />
        <div class="min-h-16 overflow-y-auto custom-scrollbar">
            <p v-if="pending" role="status" class="p-3 text-center text-sm text-secondary">{{ t('chat.ui.contacts_loading') }}</p>
            <button v-else-if="failed" type="button" class="w-full rounded-lg border border-border p-3 text-sm text-primary" @click="load(page)">
                {{ t('chat.ui.retry_contacts') }}
            </button>
            <p v-else-if="!contacts.length" role="status" class="p-3 text-center text-sm text-secondary">{{ t('chat.ui.no_more_people') }}</p>
            <button
                v-for="member in contacts"
                :key="member.id"
                type="button"
                class="mb-2 flex w-full items-center gap-3 rounded-lg border p-3 text-start text-sm font-medium text-primary transition"
                :class="selected.includes(member.id) ? 'border-primary bg-inputBg' : 'border-border hover:bg-inputBg'"
                :aria-pressed="selected.includes(member.id)"
                :disabled="disabled"
                @click="emit('toggle', member.id)"
            >
                <span class="min-w-0 flex-1 [overflow-wrap:anywhere]" dir="auto">{{ member.name }}</span>
                <i class="las shrink-0 text-xl" :class="selected.includes(member.id) ? 'la-check-circle text-readable-emerald' : 'la-circle text-secondary'" aria-hidden="true"></i>
            </button>
        </div>
        <div v-if="lastPage > 1 && !failed && !pending" class="flex items-center justify-between gap-2 text-sm text-primary">
            <button type="button" class="size-11 rounded-lg border border-border disabled:opacity-50" :aria-label="t('chat.ui.previous_contacts')" :disabled="page <= 1" @click="load(page - 1)">
                <i class="las la-angle-left rtl:rotate-180" aria-hidden="true"></i>
            </button>
            <span dir="ltr" aria-live="polite">{{ page }} / {{ lastPage }}</span>
            <button type="button" class="size-11 rounded-lg border border-border disabled:opacity-50" :aria-label="t('chat.ui.next_contacts')" :disabled="page >= lastPage" @click="load(page + 1)">
                <i class="las la-angle-right rtl:rotate-180" aria-hidden="true"></i>
            </button>
        </div>
    </div>
</template>
