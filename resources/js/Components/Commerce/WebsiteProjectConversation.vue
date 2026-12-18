<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'
import { useWebsiteProjectCopy } from '@/composables/useWebsiteProjectCopy'
import { confirmDialog } from '@/composables/useConfirmDialog'

const w = useWebsiteProjectCopy()
const props = defineProps({ projectId: { type: Number, required: true } })
const project = ref(null), messages = ref([]), busy = ref(false), error = ref(''), body = ref(''), page = ref(1), lastPage = ref(1)
const confirmIdentity = ref(false), notice = ref(''), invalidSelection = ref(false), fileError = ref('')
const files = ref([]), fileInput = ref(null), editing = ref(false), form = ref({}), links = ref('')
const emit = defineEmits(['changed'])
const session = usePage()
const isDraft = computed(() => project.value?.status === 'draft')
const canManageFiles = computed(() => isDraft.value && project.value?.can_manage_draft_files === true)
const pendingFiles = computed(() => files.value.length > 0 || invalidSelection.value)
let retryKey = null, retryBody = null, context = 0
const statuses = { draft: 'Entwurf', new: 'Anfrage eingegangen', contacted: 'In Klärung', quoted: 'Angebot erstellt', in_progress: 'In Umsetzung', done: 'Abgeschlossen', cancelled: 'Storniert' }
const requestTypes = { website: 'Website', campaign: 'Kampagne', social_media: 'Social Media', print: 'Printmaterial', logo_branding: 'Logo & Branding', video: 'Video', photo: 'Foto', other: 'Sonstiges' }
const deliverableLabels = { strategy: 'Konzept & Strategie', copy: 'Texte', design: 'Design', banner: 'Banner', social_post: 'Social-Post', print_file: 'Druckdatei', logo: 'Logo', photo: 'Fotos', video: 'Video', landing_page: 'Landingpage', other: 'Sonstiges' }
const channelLabels = { website: 'Website', app: 'App', instagram: 'Instagram', facebook: 'Facebook', linkedin: 'LinkedIn', tiktok: 'TikTok', youtube: 'YouTube', email: 'E-Mail', print: 'Print', outdoor: 'Außenwerbung', other: 'Sonstiges' }
const contactLabels = { app: 'Nachrichten im Projektraum', email: 'E-Mail', phone: 'Telefon' }
const fileFormats = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'docx', 'pptx', 'xlsx', 'zip']
const acceptedFiles = fileFormats.map(extension => '.' + extension).join(',')
const formatList = fileFormats.join(', ').toUpperCase()
const date = value => value ? new Date(value).toLocaleString() : ''
const safeLink = value => { try { return ['https:', 'http:'].includes(new URL(value).protocol) } catch { return false } }
function clearFiles() {
    files.value = []
    if (fileInput.value) fileInput.value.value = ''
    invalidSelection.value = false
    retryKey = null
    retryBody = null
}
function clearInput() {
    clearFiles()
    body.value = ''
    editing.value = false
    form.value = {}
    links.value = ''
}
function clearProject() {
    clearInput()
    project.value = null
    messages.value = []
    page.value = lastPage.value = 1
}
async function run(action, fallback, forFiles = false) {
    if (busy.value) return
    const token = context
    busy.value = true; error.value = ''; fileError.value = ''; notice.value = ''; confirmIdentity.value = false
    try {
        await action(token)
    } catch (failure) {
        if (token !== context) return
        if (failure.response?.status === 409 && failure.response.data?.code === 'draft_files_changed') {
            await refresh(token)
            if (token === context && isDraft.value) {
                fileError.value = w('Die gespeicherten Dateien haben sich geändert. Prüfe sie bitte erneut, bevor du die Anfrage absendest.')
            }
            return
        }
        confirmIdentity.value = failure.response?.data?.code === 'admin_step_up_required'
        if (!confirmIdentity.value && [401, 403, 404].includes(failure.response?.status)) clearProject()
        const message = Object.values(failure.response?.data?.errors || {}).flat().join(' ') || failure.response?.data?.message || w(fallback)
        if (forFiles && project.value && !confirmIdentity.value) fileError.value = message
        else error.value = message
    } finally {
        if (token === context) busy.value = false
    }
}
async function refresh(token, more = false) {
    try {
        const next = more ? page.value + 1 : 1
        const { data } = await axios.get(route('auth.commerce.website-project.show', props.projectId), { params: { page: next } })
        if (token !== context) return
        if (Number(data.data.id) !== props.projectId) throw new Error('Project mismatch')
        const accessChanged = project.value && ['status', 'can_manage_draft_files', 'can_comment', 'can_edit']
            .some(field => project.value[field] !== data.data[field])
        if (accessChanged) clearInput()
        if (more && (accessChanged || project.value?.draft_files_revision !== data.data.draft_files_revision)) {
            messages.value = []
            return refresh(token)
        }
        project.value = data.data
        messages.value = more ? [...messages.value, ...data.messages.data] : data.messages.data
        page.value = next; lastPage.value = data.messages.last_page
        // A filename alone cannot identify a previous upload.
        if (canManageFiles.value && retryKey && data.messages.data.some(entry =>
            entry.kind === 'draft_files' && entry.request_key === retryKey)) {
            clearFiles()
            notice.value = w('Dateien im Entwurf gespeichert.')
        }
    } catch {
        if (token !== context) return
        clearProject()
        error.value = w('Das Projekt konnte nicht geladen werden. Bitte aktualisieren.')
    }
}
function load(more = false) {
    return run(token => refresh(token, more))
}
function loadContext() {
    context++
    busy.value = false
    clearProject()
    load()
}
function send() {
    const draft = isDraft.value
    const text = draft ? '' : body.value.trim()
    if (invalidSelection.value || (!text && !files.value.length)) return
    if (draft ? !canManageFiles.value : !project.value?.can_comment) return
    return run(async token => {
        if (text !== retryBody) { retryKey = crypto.randomUUID(); retryBody = text }
        const payload = new FormData()
        if (draft) payload.append('draft_files', '1')
        else payload.append('body', text)
        payload.append('request_key', retryKey)
        files.value.forEach(file => payload.append('files[]', file))
        const response = await axios.post(route('auth.commerce.website-project.messages', props.projectId), payload)
        if (token !== context) return
        if (draft && response.data?.ok !== true) throw new Error('Unconfirmed draft upload')
        body.value = ''
        clearFiles()
        if (draft) notice.value = w('Dateien im Entwurf gespeichert.')
        await refresh(token)
    }, draft ? 'Speichern nicht bestätigt. Bitte versuche es mit derselben Auswahl erneut.' : 'Nachricht nicht bestätigt. Bitte erneut senden; Wiederholungen werden nicht doppelt gespeichert.', draft)
}
function discardFiles() {
    // A previous upload might have succeeded even if its response was lost.
    const verify = isDraft.value && retryKey
    clearFiles()
    error.value = ''
    fileError.value = ''
    notice.value = ''
    if (verify) load()
}
function selectFiles(event) {
    const chosen = [...event.target.files]
    error.value = ''; fileError.value = ''; notice.value = ''
    if (chosen.length > 5 || chosen.some(file => file.size > 10 * 1024 * 1024)) {
        clearFiles()
        invalidSelection.value = true
        return
    }
    invalidSelection.value = false
    files.value = chosen; retryBody = null; retryKey = null
}
async function removeFile(file) {
    if (!canManageFiles.value || busy.value || !(await confirmDialog(w('Diese Datei aus dem Entwurf entfernen?') + '\n' + file.name))) return
    return run(async token => {
        const response = await axios.delete(route('auth.commerce.website-project.draft-attachments.destroy', { websiteRequest: props.projectId, attachment: file.id }))
        if (token !== context) return
        if (response.data?.ok !== true) throw new Error('Unconfirmed removal')
        notice.value = w('Datei entfernt.')
        await refresh(token)
    }, 'Die Datei konnte nicht entfernt werden. Bitte versuche es erneut.', true)
}
function edit() {
    form.value = Object.fromEntries(['project_title', 'domain', 'goals', 'target_audience', 'notes'].map(key => [key, project.value[key] || '']))
    links.value = (project.value.inspiration_urls || []).join('\n'); editing.value = true
}
function change(action, payload = {}) {
    if (payload.status === 'new') {
        if (!isDraft.value || !project.value.can_edit || pendingFiles.value || editing.value) return
        const revision = project.value.draft_files_revision
        if (typeof revision === 'string') payload = { ...payload, draft_files_revision: revision }
    }
    return run(async token => {
        const url = route(`auth.commerce.website-project.${action}`, props.projectId)
        if (action === 'update') await axios.patch(url, payload)
        else await axios.post(url, payload)
        if (token !== context) return
        editing.value = false
        await refresh(token)
        if (token === context) emit('changed')
    }, 'Speichern fehlgeschlagen. Bitte erneut versuchen.')
}
function save() {
    change('update', { ...form.value, inspiration_urls: links.value.split('\n').map(v => v.trim()).filter(Boolean) })
}
async function withdraw() {
    if (await confirmDialog(w('Anfrage wirklich zurückziehen? Der Verlauf bleibt erhalten.'))) change('withdraw')
}
onMounted(loadContext)
watch([() => props.projectId, () => session.props.auth?.user?.id], loadContext, { flush: 'sync' })
onUnmounted(() => { context++ })
</script>

<template>
    <section class="min-w-0 space-y-6 rounded-xl border border-border bg-bg p-3 [overflow-wrap:anywhere] sm:p-5" :aria-busy="busy">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h3 class="text-lg font-bold">{{ project?.project_title || `${w('Agenturauftrag')} #${projectId}` }}</h3>
            <button type="button" class="rounded-lg border border-border px-4 py-2" :disabled="busy" @click="load()">{{ w('Aktualisieren') }}</button>
        </div>
        <p v-if="error" role="alert" class="text-readable-red">{{ error }}</p>
        <a v-if="confirmIdentity" :href="route('password.confirm')" target="_blank" rel="noopener" class="text-readable-accent underline">{{ w('Identität bestätigen, dann Nachricht erneut senden') }}</a>
        <template v-if="project">
            <p class="font-semibold text-readable-accent">{{ w(statuses[project.status] || project.status) }}</p>
            <p v-if="project.withdrawn_at" class="text-secondary">{{ w('Zurückgezogen') }} · {{ date(project.withdrawn_at) }}</p>
            <div class="flex flex-wrap gap-3">
                <button v-if="project.can_edit && !editing" type="button" :disabled="busy" class="rounded-lg border border-border px-4 py-2" @click="edit">{{ w('Anfrage bearbeiten') }}</button>
                <button v-if="project.can_withdraw" type="button" :disabled="busy || pendingFiles" class="rounded-lg border border-border px-4 py-2 text-readable-red disabled:opacity-50" @click="withdraw">{{ w('Anfrage zurückziehen') }}</button>
            </div>
            <p v-if="!project.can_edit && !isDraft" class="text-sm text-secondary">{{ w('Die Anfrage ist für Änderungen gesperrt. Rückfragen sind über die Kommentare möglich, solange das Projekt offen ist.') }}</p>
            <form v-if="editing" class="space-y-4 rounded-lg border border-border p-4" @submit.prevent="save">
                <label v-for="(label, key) in { project_title: 'Projekttitel', domain: 'Gewünschte Domain', goals: 'Ziele und Funktionen', target_audience: 'Zielgruppe', notes: 'Weitere Hinweise' }" :key="key" class="block">{{ w(label) }}<textarea v-model="form[key]" :maxlength="['project_title', 'domain'].includes(key) ? 255 : 2000" class="mt-2 block w-full rounded-lg border-border bg-inputBg text-primary" :disabled="busy" /></label>
                <label class="block">{{ w('Inspirationswebsites') }}<textarea v-model="links" rows="3" class="mt-2 block w-full rounded-lg border-border bg-inputBg text-primary" :disabled="busy" /></label>
                <div class="flex flex-wrap gap-3"><button :disabled="busy" class="rounded-lg border border-border px-4 py-2">{{ w('Änderungen speichern') }}</button><button type="button" :disabled="busy" @click="editing = false">{{ w('Abbrechen') }}</button></div>
            </form>
            <p class="text-sm text-secondary">{{ w('Anfrage → Rückfragen → Angebot → Umsetzung → Abschluss') }}</p>
            <p class="text-sm text-secondary">{{ w('Erstellt') }}: {{ date(project.created_at) }} · {{ w('Unverbindliche Anfrage, keine automatische kostenpflichtige Aktivierung.') }}</p>
            <dl class="grid gap-5 sm:grid-cols-2">
                <div v-for="(value, key) in (project.quote_details || {})" :key="key"><dt class="font-semibold">{{ w(key.replaceAll('_', ' ')) }}</dt><dd class="mt-2 whitespace-pre-wrap break-words text-secondary">{{ value }}</dd></div>
                <div><dt class="font-semibold">{{ w('Auftragsart') }}</dt><dd class="mt-2 text-secondary">{{ w(requestTypes[project.request_type || 'website']) }}</dd></div>
                <div v-for="(label, key) in { domain: 'Gewünschte Domain', goals: 'Ziele und Funktionen', target_audience: 'Zielgruppe', notes: 'Weitere Hinweise' }" :key="key">
                    <dt class="font-semibold">{{ w(label) }}</dt><dd class="mt-2 whitespace-pre-wrap break-words text-secondary">{{ project[key] || w('Noch nicht angegeben') }}</dd>
                </div>
                <div><dt class="font-semibold">{{ w('Gewünschte Leistungen') }}</dt><dd class="mt-2 text-secondary">{{ project.deliverables?.map(value => w(deliverableLabels[value] || value)).join(' · ') || w('Noch nicht angegeben') }}</dd></div>
                <div><dt class="font-semibold">{{ w('Geplante Kanäle') }}</dt><dd class="mt-2 text-secondary">{{ project.channels?.map(value => w(channelLabels[value] || value)).join(' · ') || w('Noch nicht angegeben') }}</dd></div>
                <div v-for="(label, key) in { budget_range: 'Budgetrahmen', desired_deadline: 'Gewünschter Fertigstellungstermin', brand_guidelines: 'Markenvorgaben' }" :key="key"><dt class="font-semibold">{{ w(label) }}</dt><dd class="mt-2 whitespace-pre-wrap break-words text-secondary">{{ project[key] || w('Noch nicht angegeben') }}</dd></div>
                <div><dt class="font-semibold">{{ w('Bevorzugter Kontaktweg') }}</dt><dd class="mt-2 text-secondary">{{ w(contactLabels[project.contact_preference] || 'Noch nicht angegeben') }}</dd></div>
            </dl>
            <div v-if="project.inspiration_urls?.length" class="space-y-3">
                <h4 class="font-semibold">{{ w('Inspirationswebsites') }}</h4>
                <template v-for="url in project.inspiration_urls" :key="url"><a v-if="safeLink(url)" :href="url" target="_blank" rel="noopener noreferrer" class="block break-all text-readable-accent underline">{{ url }}</a></template>
            </div>
            <div class="space-y-4 border-t border-border pt-6">
                <h4 class="font-semibold">{{ w(isDraft ? 'Private Entwurfsdateien' : 'Fragen und Kommentare') }}</h4>
                <p v-if="isDraft" class="text-sm text-secondary">{{ w('Bis zur Einreichung sehen nur berechtigte Projektbeteiligte die Dateien. Mit dem Absenden erhält die zuständige Verwaltung Zugriff auf alle gespeicherten Dateien.') }}</p>
                <p v-else class="text-sm text-secondary">{{ w('Sichtbar für die berechtigten Projektbeteiligten und die Administration. Neue Antworten erscheinen nach dem Aktualisieren.') }}</p>
                <form v-if="isDraft ? canManageFiles : project.can_comment" class="min-w-0 space-y-4" @submit.prevent="send">
                    <label v-if="!isDraft" class="block">{{ w('Deine Nachricht') }}<textarea v-model="body" maxlength="4000" rows="4" :disabled="busy" class="mt-2 block w-full rounded-lg border-border bg-inputBg text-primary"></textarea></label>
                    <label class="block min-w-0">{{ w(isDraft ? 'Entwurfsdateien auswählen' : 'Dateien hinzufügen') }}
                        <input ref="fileInput" type="file" :name="isDraft ? 'draft_files' : 'files'" multiple :accept="acceptedFiles" :disabled="busy || (isDraft && files.length > 0)" class="mt-2 block min-h-11 w-full min-w-0 max-w-full" @change="selectFiles">
                    </label>
                    <p :role="invalidSelection ? 'alert' : undefined" class="text-sm" :class="invalidSelection ? 'text-readable-red' : 'text-secondary'">
                        {{ w('Maximal 5 Dateien, jeweils bis 10 MB.') }} <bdi dir="ltr">{{ formatList }}</bdi>
                    </p>
                    <ul v-if="files.length" class="space-y-1">
                        <li v-for="(file, index) in files" :key="index"><bdi>{{ file.name }}</bdi></li>
                    </ul>
                    <div class="flex flex-wrap items-center gap-3">
                        <button :disabled="busy || invalidSelection || (!files.length && (isDraft || !body.trim()))" class="min-h-11 rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary disabled:opacity-50">
                            {{ w(isDraft ? 'Dateien privat speichern' : 'Nachricht senden') }}
                        </button>
                        <button v-if="pendingFiles" type="button" :disabled="busy" class="min-h-11 rounded-lg border border-border px-4 py-2" @click="discardFiles">{{ w('Auswahl verwerfen') }}</button>
                    </div>
                </form>
                <p v-if="fileError" role="alert" class="text-readable-red">{{ fileError }}</p>
                <p v-if="notice" role="status" class="font-semibold text-readable-accent">{{ notice }}</p>
                <p v-if="!isDraft && !messages.length && project.can_comment" class="text-secondary">{{ w('Noch keine Nachrichten. Stelle hier deine erste Frage.') }}</p>
                <article v-for="message in messages" :key="message.id" :data-message-kind="message.kind" class="min-w-0 space-y-2 rounded-lg border border-border p-3 sm:p-4">
                    <p class="text-sm font-semibold">{{ message.author || w('Projektteam') }} · {{ date(message.created_at) }}</p>
                    <p v-if="message.kind === 'draft_files'" class="text-sm text-secondary">{{ w(isDraft ? 'Im Entwurf gespeichert' : 'Mit der Anfrage eingereicht') }}</p>
                    <p v-else class="whitespace-pre-wrap break-words">{{ message.kind === 'status' ? `${w('Status geändert')}: ${w(statuses[message.status] || message.status)}` : message.kind === 'updated' ? w('Anfrage bearbeitet') : message.body }}</p>
                    <div v-for="file in message.attachments" :key="file.id" class="flex min-w-0 flex-wrap items-center justify-between gap-2">
                        <a :href="file.download_url" target="_blank" rel="noopener noreferrer" class="min-w-0 py-2 text-readable-accent underline"><bdi>{{ file.name }}</bdi> <bdi>({{ Math.ceil(file.size / 1024) }} KB)</bdi></a>
                        <button v-if="canManageFiles && message.kind === 'draft_files'" type="button" :disabled="busy" :aria-label="w('Datei entfernen') + ' ' + file.name"
                            class="min-h-11 rounded-lg border border-border px-3 py-2 text-readable-red" @click="removeFile(file)">{{ w('Datei entfernen') }}</button>
                    </div>
                </article>
                <button v-if="page < lastPage" type="button" :disabled="busy" class="rounded-lg border border-border px-4 py-2" @click="load(true)">{{ w('Ältere Einträge laden') }}</button>
                <div v-if="isDraft && project.can_edit" class="space-y-3 border-t border-border pt-4">
                    <p v-if="pendingFiles" role="status" class="text-sm font-semibold">{{ w('Speichere oder verwirf deine Dateiauswahl vor dem Absenden.') }}</p>
                    <p v-else-if="editing" role="status" class="text-sm font-semibold">{{ w('Speichere deine Änderungen oder brich die Bearbeitung ab.') }}</p>
                    <button type="button" :disabled="busy || pendingFiles || editing" class="min-h-11 rounded-lg bg-buttonPrimary px-4 py-3 font-semibold text-buttonTextPrimary disabled:opacity-50" @click="change('update', { status: 'new' })">{{ w('Anfrage absenden') }}</button>
                </div>
            </div>
        </template>
    </section>
</template>
