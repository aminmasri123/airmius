<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { confirmDialog } from '@/services/dialogService'
import { communicationLabel } from './communicationLabels'

defineOptions({ layout: AppLayout })
const props = defineProps({ club: Object, sections: Array, targets: Array, newsletter: Boolean, aiDrafts: Boolean })
const { locale } = useI18n()
const label = key => communicationLabel(locale.value, key)
const section = ref(props.sections[0])
const poll = computed(() => section.value === 'surveys')
const targets = computed(() => props.targets.filter(row => row[section.value]))
const createLabel = computed(() => label(poll.value ? 'newPoll' : 'newMessage'))
const items = ref([])
const form = ref(null)
const busy = ref(false)
const error = ref('')
const serverState = ref('')
const base = () => route('api.v1.clubs.' + section.value + '.index', props.club.id)
const audience = row => row.team?.name || label('all')
const localTime = value => new Date(value).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' })
const inputTime = value => {
    if (!value) return ''
    const date = new Date(value)
    return new Date(+date - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
}
const canPublish = computed(() => targets.value.find(row => row.id === form.value?.target)?.publish)
const editable = item => item.can_edit && (poll.value ? item.status === 'open' && !item.votes :
    ['draft', 'in_review'].includes(item.publication_status) || (item.publication_status === 'scheduled' && item.can_publish))
const state = item => poll.value
    ? item.closes_at && new Date(item.closes_at) <= new Date() ? 'closed' : item.status
    : item.publication_status
const status = item => label(state(item))
const submitText = computed(() => {
    if (!form.value) return ''
    if (poll.value) return label(form.value.id ? 'save' : 'create')
    return label({ draft: 'saveDraft', schedule: 'plan', now: 'publish' }[form.value.mode])
})

const aiOpen = ref(false)
const aiNotes = ref('')
const aiTone = ref('friendly')
const aiPreview = ref(null)
const aiError = ref('')
const aiBusy = ref(false)
const titleField = ref(null)
let aiRequest

function closeAssistant() {
    aiRequest?.abort()
    aiRequest = null
    aiBusy.value = false
    aiPreview.value = null
    aiError.value = ''
    aiOpen.value = false
}
onBeforeUnmount(closeAssistant)

async function suggest() {
    const purpose = aiNotes.value.trim()
    const target = targets.value.find(row => row.id === form.value?.target)
    if (!props.aiDrafts || !aiOpen.value || aiBusy.value || !purpose || !target || poll.value) return
    const controller = new AbortController()
    aiRequest = controller
    aiBusy.value = true
    aiError.value = ''
    try {
        const { data } = await window.axios.post('/api/v1/ai/communication-drafts', {
            type: 'message', club_id: props.club.id, team_id: target.id || null,
            audience: target.name || label('all'), locale: locale.value, channel: 'in_app',
            purpose, tone: aiTone.value,
            source_context: [
                { label: 'Club name', reference: 'current-club-name', excerpt: props.club.name },
                { label: label('aiNotes'), reference: 'user-provided-announcement-brief', excerpt: purpose },
            ],
        }, { signal: controller.signal, timeout: 100000, formFeedback: false })
        if (aiRequest !== controller) return
        const draft = data?.data
        const resolve = text => typeof text === 'string'
            ? text.trim().replace(/\[(?:Vereinsname|Club name)\]|\((?:Vereinsname|Club name)\)/gi, () => props.club.name) : ''
        const title = resolve(draft?.subject)
        const body = resolve(draft?.body)
        if (!title || !body || title.length > 160 || body.length > 10000) throw new Error()
        const notes = [draft.assumptions, draft.warnings].flat().filter(note => typeof note === 'string' && note.trim())
        aiPreview.value = { title, body, notes }
    } catch (e) {
        if (aiRequest !== controller) return
        const status = e.response?.status
        aiError.value = label(status === 429 ? 'aiLimit' : [401, 403, 419].includes(status) ? 'denied' : 'aiError')
    } finally {
        if (aiRequest === controller) {
            aiRequest = null
            aiBusy.value = false
        }
    }
}

function applySuggestion() {
    if (!aiPreview.value || !form.value) return
    Object.assign(form.value, { title: aiPreview.value.title, body: aiPreview.value.body, mode: 'draft' })
    closeAssistant()
    nextTick(() => titleField.value?.focus())
}

async function request(write) {
    if (busy.value) return
    busy.value = true
    error.value = ''
    try {
        if (write) {
            await write()
            form.value = null
        }
        const { data } = await window.axios.get(base(), { headers: { Accept: 'application/json' } })
        items.value = data.data
        serverState.value = 'ready'
    } catch (e) {
        const code = e.response?.status
        if ([401, 403, 404, 409, 419].includes(code)) {
            items.value = []
            serverState.value = 'stale'
        }
        error.value = [401, 403, 419].includes(code) ? label('denied')
            : Object.values(e.response?.data?.errors || {}).flat()[0] || label('failed')
    } finally {
        busy.value = false
    }
}
function select(next) {
    if (busy.value || form.value || next === section.value) return
    section.value = next
    items.value = []
    serverState.value = ''
    request()
}
function compose(item = {}) {
    closeAssistant()
    aiNotes.value = ''
    aiTone.value = 'friendly'
    error.value = ''
    form.value = {
        id: item.id, target: item.id ? item.team_id ?? 0 : targets.value[0].id,
        title: item.title ?? item.question ?? '', body: item.body ?? item.description ?? '',
        options: item.options?.map(option => option.label) ?? ['', ''],
        mode: item.publication_status === 'scheduled' && item.can_publish ? 'schedule' : 'draft',
        content_type: item.content_type ?? 'message',
        when: inputTime(poll.value ? item.closes_at : item.published_at), quorum: item.quorum ?? '',
    }
}
function save() {
    if (aiOpen.value) return
    const draft = form.value
    const to = draft.target ? { audience_type: 'team', team_id: draft.target } : { audience_type: 'all_members' }
    const when = (poll.value || draft.mode === 'schedule') && draft.when ? new Date(draft.when) : null
    if (when && !(+when > Date.now())) {
        error.value = label('future')
        return
    }
    const options = draft.options.map(o => o.trim())
    if (poll.value && new Set(options.map(o => o.toLowerCase())).size !== options.length) {
        error.value = label('distinct')
        return
    }
    const data = poll.value ? {
        ...to, question: draft.title.trim(), description: draft.body.trim(), options,
        closes_at: when?.toISOString() ?? null, quorum: draft.quorum === '' ? null : draft.quorum,
    } : {
        ...to, title: draft.title.trim(), body: draft.body.trim(), content_type: draft.content_type,
        publication_mode: canPublish.value ? draft.mode : 'draft', publish_at: when?.toISOString() ?? null,
    }
    request(() => draft.id ? window.axios.put(base() + '/' + draft.id, data) : window.axios.post(base(), data))
}
async function action(item, name, data = {}) {
    if (name !== 'read' && name !== 'vote') {
        const ok = await confirmDialog({
            title: label(name), confirmLabel: label('confirm'),
            message: (item.title || item.question) + ' · ' + audience(item),
        })
        if (!ok) return
    }
    const url = base() + '/' + item.id
    request(() => name === 'delete' ? window.axios.delete(url) : window.axios.post(url + '/' + name, data))
}
onMounted(() => request())
</script>

<template>
    <Head :title="label('title') + ' · ' + club.name" />
    <section class="mx-auto max-w-4xl space-y-4 text-primary [overflow-wrap:anywhere]">
        <Link :href="route('auth.teams.index')" class="text-sm font-bold text-readable-accent hover:underline">
            <i class="las la-arrow-left rtl:rotate-180" aria-hidden="true"></i> {{ label('back') }}
        </Link>
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold text-secondary">{{ club.name }}</p>
                <h1 class="text-2xl font-bold">{{ label('title') }}</h1>
            </div>
            <Link v-if="newsletter" :href="route('auth.clubs.newsletter.show', club.id)" class="control">
                <i class="las la-envelope" aria-hidden="true"></i> {{ label('newsletter') }}
            </Link>
        </header>
        <div class="flex flex-wrap items-center gap-2">
            <button v-for="name in sections" :key="name" type="button" class="control"
                :aria-pressed="name === section" :disabled="busy || !!form" @click="select(name)">
                <i class="las" :class="name === 'surveys' ? 'la-poll' : 'la-bullhorn'" aria-hidden="true"></i>
                {{ label(name) }}
            </button>
            <button type="button" class="control ms-auto" :aria-label="label('refresh')" :title="label('refresh')"
                :disabled="busy" @click="request()"><i class="las la-sync text-lg" aria-hidden="true"></i></button>
            <button v-if="!form && targets.length" class="control primary" :disabled="busy || serverState !== 'ready'" @click="compose()">
                <i class="las la-plus" aria-hidden="true"></i> {{ createLabel }}
            </button>
        </div>

        <form v-if="form" class="panel" @submit.prevent="save">
            <fieldset :disabled="busy" class="grid min-w-0 gap-4">
                <legend class="mb-3 text-lg font-bold">{{ form.id ? label('edit') : createLabel }}</legend>
                <div v-if="!poll && aiDrafts" class="min-w-0">
                    <button class="control" type="button" :aria-expanded="aiOpen" @click="aiOpen ? closeAssistant() : aiOpen = true">
                        <i class="las la-magic" aria-hidden="true"></i> {{ label('aiAction') }}
                    </button>
                    <div v-if="aiOpen" class="mt-3 grid min-w-0 gap-3 rounded-xl border border-border p-3" @keydown.esc.prevent.stop="closeAssistant">
                        <template v-if="!aiPreview">
                            <p class="text-sm text-secondary">{{ label('aiHint') }}</p>
                            <label>{{ label('aiNotes') }}
                                <textarea v-model="aiNotes" :disabled="aiBusy" rows="3" maxlength="600" />
                            </label>
                            <label>{{ label('aiTone') }}
                                <select v-model="aiTone" :disabled="aiBusy">
                                    <option v-for="tone in ['friendly', 'formal', 'concise']" :key="tone" :value="tone">{{ label(tone) }}</option>
                                </select>
                            </label>
                            <p v-if="aiError" role="alert">{{ aiError }}</p>
                        </template>
                        <section v-else class="min-w-0 space-y-2" aria-live="polite">
                            <h3 class="font-bold">{{ label('aiReview') }}</h3>
                            <p class="font-semibold">{{ aiPreview.title }}</p>
                            <p class="whitespace-pre-wrap">{{ aiPreview.body }}</p>
                            <p v-for="(note, i) in aiPreview.notes" :key="i" class="text-sm text-secondary">{{ note }}</p>
                            <p class="text-sm font-bold">{{ label('aiReplace') }}</p>
                        </section>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="control" @click="closeAssistant">{{ label(aiPreview ? 'aiDismiss' : 'cancel') }}</button>
                            <button v-if="aiPreview" type="button" class="control primary" @click="applySuggestion">{{ label('aiApply') }}</button>
                            <button v-else type="button" class="control primary" :disabled="!aiNotes.trim() || aiBusy" @click="suggest">
                                <span aria-live="polite">{{ label(aiBusy ? 'aiBusy' : 'aiGenerate') }}</span>
                            </button>
                        </div>
                    </div>
                </div>
                <label>{{ label(poll ? 'question' : 'subject') }}
                    <input ref="titleField" v-model="form.title" required :maxlength="poll ? 255 : 160" />
                </label>
                <label>{{ label(poll ? 'description' : 'body') }}
                    <textarea v-model="form.body" :required="!poll" :rows="poll ? 2 : 5" :maxlength="poll ? 2000 : 10000" />
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label>{{ label('audience') }}
                        <select v-model="form.target" required @change="closeAssistant(); form.mode = 'draft'">
                            <option v-for="target in targets" :key="target.id" :value="target.id">{{ target.name || label('all') }}</option>
                        </select>
                    </label>
                    <label v-if="!poll && canPublish">{{ label('mode') }}
                        <select v-model="form.mode">
                            <option v-for="mode in ['draft', 'schedule', 'now']" :key="mode" :value="mode">{{ label(mode) }}</option>
                        </select>
                    </label>
                    <label v-if="poll">{{ label('quorum') }}<input v-model="form.quorum" type="number" min="1" max="100" /></label>
                    <label v-if="poll || form.mode === 'schedule'">{{ label(poll ? 'until' : 'when') }}
                        <input v-model="form.when" type="datetime-local" :required="!poll" />
                    </label>
                </div>
                <template v-if="poll">
                    <div v-for="(_, index) in form.options" :key="index" class="flex items-end gap-2">
                        <label class="flex-1">{{ label('option') }} {{ index + 1 }}
                            <input v-model="form.options[index]" required maxlength="255" />
                        </label>
                        <button v-if="form.options.length > 2" class="control" type="button" :aria-label="label('remove') + ' ' + (index + 1)"
                            @click="form.options.splice(index, 1)"><i aria-hidden="true" class="las la-times"></i></button>
                    </div>
                    <button v-if="form.options.length < 6" type="button" class="control justify-self-start" @click="form.options.push('')">
                        + {{ label('add') }}
                    </button>
                </template>
                <div class="flex flex-wrap justify-end gap-2">
                    <button class="control" type="button" @click="closeAssistant(); form = null; error = ''">{{ label('cancel') }}</button>
                    <button class="control primary" type="submit" :disabled="aiOpen">{{ submitText }}</button>
                </div>
            </fieldset>
        </form>
        <p v-if="error" role="alert" class="panel text-sm font-bold">{{ error }}</p>
        <p v-if="busy" role="status" class="text-sm text-secondary">{{ label('loading') }}</p>
        <p v-else-if="!items.length && !error && !form" class="panel text-center text-secondary">{{ label('empty') }}</p>
        <div v-if="!form" class="space-y-4" :aria-busy="busy">
            <article v-for="item in items" :key="item.id" class="panel space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-secondary">
                    <span>{{ audience(item) }}</span>
                    <span class="rounded-full bg-muted px-3 py-1 font-bold text-primary">{{ status(item) }}</span>
                </div>
                <h2 class="text-xl font-bold">{{ item.title || item.question }}</h2>
                <p v-if="item.body || item.description" class="whitespace-pre-wrap">{{ item.body || item.description }}</p>
                <template v-if="poll">
                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-secondary">
                        <span>{{ label('votes') }} · {{ item.votes }}</span>
                        <span>{{ label('eligible') }} · {{ item.eligible_voters }}</span>
                        <span v-if="item.quorum">{{ label(item.quorum_reached ? 'reached' : 'pending') }} · {{ item.quorum }}%</span>
                        <span v-if="item.closes_at">{{ localTime(item.closes_at) }}</span>
                    </div>
                    <div class="grid gap-2">
                        <button v-for="option in item.options" :key="option.id" class="control text-start"
                            :aria-pressed="item.my_option_id === option.id"
                            :disabled="busy || !item.can_vote || state(item) === 'closed'"
                            @click="action(item, 'vote', { option_id: option.id })">
                            <i v-if="item.my_option_id === option.id" class="las la-check-circle" aria-hidden="true"></i>
                            <span v-if="item.my_option_id === option.id" class="sr-only">{{ label('yourVote') }}</span>
                            {{ option.label }}
                            <span class="ms-auto">{{ option.votes }}</span>
                        </button>
                    </div>
                </template>
                <div v-else class="flex flex-wrap items-center gap-3 text-sm text-secondary">
                    <span v-if="item.published_at">{{ localTime(item.published_at) }}</span>
                    <span v-if="item.can_manage && item.publication_status === 'published'">{{ label('reads') }} · {{ item.read_count }}</span>
                    <span v-if="item.read_by_me"><i class="las la-check-double" aria-hidden="true"></i> {{ label('seen') }}</span>
                </div>
                <fieldset :disabled="busy" class="flex min-w-0 flex-wrap gap-2 empty:hidden">
                    <button v-if="item.can_acknowledge && !item.read_by_me" class="control" @click="action(item, 'read')">{{ label('read') }}</button>
                    <button v-if="editable(item) && state(item) !== 'closed'" class="control" @click="compose(item)">{{ label('edit') }}</button>
                    <button v-if="item.can_publish && ['draft', 'scheduled', 'in_review'].includes(state(item))"
                        class="control primary" @click="action(item, 'publish')">{{ label('publish') }}</button>
                    <button v-if="item.can_publish && ['scheduled', 'published'].includes(state(item))"
                        class="control" @click="action(item, 'withdraw')">{{ label('withdraw') }}</button>
                    <button v-if="item.can_close && state(item) === 'open'" class="control" @click="action(item, 'close')">{{ label('close') }}</button>
                    <button v-if="item.can_delete && !item.votes" class="control" @click="action(item, 'delete')">{{ label('delete') }}</button>
                </fieldset>
            </article>
        </div>
    </section>
</template>

<style scoped>
.panel { @apply rounded-2xl border border-border bg-card p-4 sm:p-6; }
.control { @apply inline-flex min-h-11 items-center gap-2 rounded-xl border border-border bg-card px-3 py-2 text-sm font-bold text-primary; }
.control.primary, .control[aria-pressed="true"] { @apply border-slate-800 bg-slate-800 text-white dark:border-sky-300 dark:bg-sky-300 dark:text-slate-950; }
.control:enabled:hover { @apply shadow-sm ring-2 ring-sky-500; }
.control:disabled { cursor: default; opacity: .6; }
label { @apply grid min-w-0 gap-1 text-sm font-semibold; }
input, textarea, select { @apply min-h-11 w-full min-w-0 rounded-xl border border-border bg-card px-3 py-2 text-base text-primary; }
</style>
