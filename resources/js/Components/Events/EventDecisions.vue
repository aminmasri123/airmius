<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    eventId: { type: Number, required: true },
    canManage: Boolean,
    cancelled: Boolean,
})
const { t } = useI18n()
const endpoint = `/api/v1/events/${props.eventId}/decisions`
const expanded = ref(false)
const creating = ref(false)
const busy = ref(false)
const error = ref('')
const polls = ref([])
const question = ref('')
const options = ref(['', ''])
const labels = computed(() => options.value.map(option => option.trim()))
const valid = computed(() => question.value.trim() && labels.value.every(Boolean)
    && new Set(labels.value.map(label => label.toLowerCase())).size === labels.value.length)

async function refresh(action) {
    if (busy.value) return
    busy.value = true
    error.value = ''
    try {
        if (action) await action()
        const { data } = await window.axios.get(endpoint)
        polls.value = data.data
    } catch (e) {
        const response = e.response
        if (response?.status === 403 || response?.status === 404) polls.value = []
        error.value = Object.values(response?.data?.errors || {}).flat()[0] || t('events.poll.failed')
    } finally {
        busy.value = false
    }
}

function toggle() {
    expanded.value = !expanded.value
    if (expanded.value) refresh()
}

function create() {
    if (!valid.value || props.cancelled) return
    refresh(async () => {
        await window.axios.post(endpoint, { question: question.value.trim(), options: labels.value })
        question.value = ''
        options.value = ['', '']
        creating.value = false
    })
}

function vote(poll, id) {
    refresh(async () => {
        try {
            await window.axios.post(`${endpoint}/${poll.id}/vote`, { option_id: id })
        } catch (e) {
            if (e.response?.data?.errors?.decision) {
                error.value = e.response.data.errors.decision[0]
                return
            }
            throw e
        }
    })
}

function closePoll(id) {
    refresh(() => window.axios.post(`${endpoint}/${id}/close`))
}
</script>

<template>
    <section class="min-w-0 rounded-lg border border-border bg-card p-5" :aria-label="t('events.poll.title')">
        <h2>
            <button type="button" class="flex w-full items-center justify-between gap-2 text-lg font-semibold text-primary"
                :aria-expanded="expanded" @click="toggle">
                {{ t('events.poll.title') }}
                <span aria-hidden="true">{{ expanded ? '−' : '+' }}</span>
            </button>
        </h2>
        <div v-if="expanded" class="mt-4 space-y-4" :aria-busy="busy">
            <div class="flex flex-wrap gap-2">
                <button v-if="canManage && !cancelled" type="button" :aria-expanded="creating" :disabled="busy"
                    class="rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary" @click="creating = !creating">
                    {{ creating ? t('events.poll.cancel') : t('events.poll.new') }}
                </button>
                <button type="button" class="rounded-lg border border-border px-4 py-2 text-primary" :disabled="busy" @click="refresh()">
                    {{ t('events.poll.refresh') }}
                </button>
            </div>
            <p v-if="error" role="alert" class="text-sm text-readable-red">{{ error }}</p>
            <form v-if="canManage && !cancelled && creating" class="space-y-3" @submit.prevent="create">
                <label class="block text-sm text-primary">
                    {{ t('events.poll.question') }}
                    <input v-model="question" maxlength="255" required :disabled="busy"
                        class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                </label>
                <div v-for="(_, index) in options" :key="index" class="flex items-end gap-2">
                    <label class="min-w-0 flex-1 text-sm text-primary">
                        {{ t('events.poll.option', { n: index + 1 }) }}
                        <input v-model="options[index]" maxlength="255" required :disabled="busy"
                            class="mt-1 block w-full rounded-lg border-border bg-inputBg text-primary">
                    </label>
                    <button v-if="options.length > 2" type="button" class="rounded-lg border border-border p-3 text-primary"
                        :aria-label="t('events.poll.remove', { n: index + 1 })" :disabled="busy" @click="options.splice(index, 1)">×</button>
                </div>
                <p v-if="labels.every(Boolean) && question.trim() && !valid" role="alert" class="text-sm text-readable-red">
                    {{ t('events.poll.distinct') }}
                </p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="rounded-lg border border-border px-4 py-2 text-primary" :disabled="busy" @click="options.push('')">
                        {{ t('events.poll.add') }}
                    </button>
                    <button class="rounded-lg bg-buttonPrimary px-4 py-2 font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="busy || !valid">
                        {{ t('events.poll.start') }}
                    </button>
                </div>
            </form>
            <p v-if="!polls.length && !busy && !error && !creating" class="text-sm text-secondary">{{ t('events.poll.empty') }}</p>
            <article v-for="poll in polls" :key="poll.id" class="space-y-2 border-t border-border pt-3 [overflow-wrap:anywhere]">
                <h3 class="font-semibold text-primary">{{ poll.question }}</h3>
                <p v-if="poll.description" class="text-sm text-secondary">{{ poll.description }}</p>
                <p v-if="cancelled || poll.status !== 'open'" class="text-sm font-semibold text-secondary">{{ t('events.poll.closed') }}</p>
                <button v-for="option in poll.options" :key="option.id" type="button"
                    class="flex w-full items-center justify-between gap-3 rounded-lg border px-3 py-2 text-start"
                    :class="poll.my_option_id === option.id ? 'border-buttonPrimary bg-buttonPrimary text-buttonTextPrimary' : 'border-border text-primary'"
                    :disabled="busy || cancelled || poll.status !== 'open' || poll.my_option_id === option.id"
                    :aria-pressed="poll.my_option_id === option.id" @click="vote(poll, option.id)">
                    <span><span v-if="poll.my_option_id === option.id" aria-hidden="true">✓ </span>{{ option.label }}</span>
                    <span class="font-semibold">{{ option.votes }}</span>
                </button>
                <button v-if="canManage && !cancelled && poll.status === 'open'" type="button" :disabled="busy"
                    class="rounded-lg border border-border px-4 py-2 text-sm text-primary" @click="closePoll(poll.id)">
                    {{ t('events.poll.close') }}
                </button>
            </article>
        </div>
    </section>
</template>
