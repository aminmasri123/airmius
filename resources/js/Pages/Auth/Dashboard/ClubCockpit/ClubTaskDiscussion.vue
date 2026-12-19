<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineProps({
    task: { type: Object, required: true },
    saving: Boolean,
    formatDateTime: { type: Function, required: true },
})

const { t } = useI18n()
const draft = defineModel({ type: String })
const emit = defineEmits(['detach', 'attach', 'submit', 'edit-comment', 'delete-comment'])

const editingCommentId = ref(null)
const editingCommentBody = ref('')

function startEditComment(comment) {
    editingCommentId.value = comment.id
    editingCommentBody.value = comment.body || ''
}

function cancelEditComment() {
    editingCommentId.value = null
    editingCommentBody.value = ''
}

function submitEditComment(comment) {
    const body = editingCommentBody.value.trim()
    if (!body) return
    emit('edit-comment', { comment, body })
    cancelEditComment()
}
</script>

<template>
    <div class="mt-3 space-y-2.5">
        <div class="flex flex-wrap gap-1.5">
            <span v-for="file in task.attachments || []" :key="file.id" class="inline-flex max-w-full items-center gap-1">
                <a :href="route('auth.files.preview', file.id)" target="_blank" rel="noopener noreferrer" class="inline-flex min-w-0 items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs font-bold text-primary transition hover:border-borderHover">
                    <i aria-hidden="true" class="las la-paperclip text-readable-accent"></i>
                    <span class="truncate max-w-[14rem]">{{ file.display_name || file.path }}</span>
                </a>
                <button v-if="file.can_detach ?? task.can_update" type="button" class="h-8 w-8 shrink-0 rounded-lg border border-border bg-card text-secondary transition hover:text-readable-red disabled:opacity-50" :disabled="saving" :aria-label="t('clubTaskEditor.detach') + ' – ' + file.display_name" :title="t('clubTaskEditor.detach')" @click="emit('detach', file)">
                    <i aria-hidden="true" class="las la-unlink"></i>
                </button>
            </span>
            <a v-for="link in task.attachment_links || []" :key="link.url" :href="link.url" target="_blank" rel="noopener noreferrer" class="inline-flex max-w-full items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs font-bold text-primary transition hover:border-borderHover">
                <i aria-hidden="true" class="las la-link text-readable-accent"></i>
                <span class="truncate max-w-[14rem]">{{ link.title || link.url }}</span>
            </a>
            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-dashed border-border bg-card/60 px-2.5 py-1.5 text-xs font-bold text-secondary transition hover:border-borderHover hover:text-primary focus-within:ring-2 focus-within:ring-focus">
                <i aria-hidden="true" class="las la-paperclip"></i>
                {{ t('Anhang') }}
                <input type="file" class="sr-only" multiple :disabled="saving" @change="emit('attach', $event)" />
            </label>
        </div>
        <div class="space-y-2">
            <div v-for="comment in task.comments || []" :key="comment.id" class="rounded-xl border border-border/60 bg-card px-3 py-2 text-sm">
                <div class="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
                    <strong class="break-words text-xs font-bold text-primary">{{ comment.user?.name || t('Unbekannt') }}</strong>
                    <div class="flex items-center gap-2">
                        <time v-if="comment.created_at" :datetime="comment.created_at" class="text-[11px] text-secondary">{{ formatDateTime(comment.created_at) }}</time>
                        <button v-if="comment.can_edit && editingCommentId !== comment.id" type="button" :disabled="saving" class="text-[11px] font-bold text-secondary hover:text-primary" @click="startEditComment(comment)">
                            {{ t('Bearbeiten') }}
                        </button>
                        <button v-if="comment.can_delete" type="button" :disabled="saving" class="text-[11px] font-bold text-readable-red hover:underline" @click="emit('delete-comment', comment)">
                            {{ t('Löschen') }}
                        </button>
                    </div>
                </div>
                <form v-if="editingCommentId === comment.id" class="mt-2 flex gap-2" @submit.prevent="submitEditComment(comment)">
                    <input v-model="editingCommentBody" maxlength="5000" :disabled="saving" class="min-w-0 flex-1 rounded-lg border-border bg-inputBg text-sm text-primary" />
                    <button type="submit" :disabled="saving || !editingCommentBody.trim()" class="min-h-9 rounded-lg bg-buttonPrimary px-3 text-xs font-bold text-buttonTextPrimary">{{ t('Speichern') }}</button>
                    <button type="button" :disabled="saving" class="min-h-9 rounded-lg border border-border px-2.5 text-xs font-bold text-secondary" @click="cancelEditComment">{{ t('Abbrechen') }}</button>
                </form>
                <p v-else class="mt-1 whitespace-pre-wrap break-words text-sm text-secondary">{{ comment.body }}</p>
            </div>
            <form class="flex gap-2" @submit.prevent="emit('submit')">
                <input v-model="draft" maxlength="5000" :disabled="saving" :aria-label="t('Kommentar schreiben')" class="min-w-0 flex-1 rounded-xl border-border bg-card px-3 text-sm text-primary" :placeholder="t('Kommentar schreiben')" />
                <button class="min-h-10 rounded-xl bg-buttonPrimary px-3.5 text-sm font-bold text-buttonTextPrimary transition hover:opacity-95 disabled:opacity-50" :disabled="saving || !draft?.trim()" :aria-label="t('clubTaskEditor.comment')">
                    <i aria-hidden="true" class="las la-paper-plane"></i>
                </button>
            </form>
        </div>
    </div>
</template>
