<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
    attachmentExtension,
    attachmentKind,
    defaultAttachmentTitle,
} from '@/support/learningAttachments'

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    uploading: {
        type: Boolean,
        default: false,
    },
    disabled: {
        type: Boolean,
        default: false,
    },
    error: {
        type: String,
        default: '',
    },
    uploadLabel: {
        type: String,
        default: 'Material hochladen',
    },
    uploadingLabel: {
        type: String,
        default: 'Material wird hochgeladen...',
    },
})

const emit = defineEmits(['update:modelValue', 'upload'])
const { t } = useI18n()

const externalTitle = ref('')
const externalUrl = ref('')
const externalError = ref('')

const updateName = (index, value) => {
    const next = props.modelValue.map((item, idx) => (idx === index ? { ...item, name: value } : item))
    emit('update:modelValue', next)
}

const removeItem = (index) => {
    emit('update:modelValue', props.modelValue.filter((_, idx) => idx !== index))
}

const addExternalLink = () => {
    externalError.value = ''
    const url = externalUrl.value.trim()
    if (!/^https?:\/\/\S+$/i.test(url)) {
        externalError.value = t('Bitte gib eine gültige URL (https://...) ein.')
        return
    }

    const base = url.split(/[?#]/)[0].split('/').pop() || ''
    const name = externalTitle.value.trim() || defaultAttachmentTitle(base)
    emit('update:modelValue', [
        ...props.modelValue,
        { name, url, mime_type: '' },
    ])
    externalTitle.value = ''
    externalUrl.value = ''
}

const iconFor = (item) => {
    const kind = attachmentKind(item)
    if (kind === 'pdf') return 'las la-file-pdf text-readable-red'
    if (kind === 'audio') return 'las la-volume-up text-readable-accent'
    if (kind === 'video') return 'las la-video text-readable-accent'
    return 'las la-file-alt text-secondary'
}
</script>

<template>
    <div class="grid gap-2.5">
        <div v-if="modelValue.length" class="grid gap-2">
            <div
                v-for="(item, index) in modelValue"
                :key="`${item.url}-${index}`"
                class="flex items-start gap-3 rounded-lg border border-border bg-bg p-2.5"
            >
                <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-md border border-border bg-card">
                    <img
                        v-if="attachmentKind(item) === 'image'"
                        :src="item.url"
                        :alt="item.name || t('Kursbild')"
                        loading="lazy"
                        class="h-full w-full object-cover"
                    >
                    <i v-else class="text-2xl" :class="iconFor(item)" aria-hidden="true"></i>
                </div>
                <div class="min-w-0 flex-1 grid gap-1">
                    <input
                        type="text"
                        :value="item.name"
                        maxlength="200"
                        :disabled="disabled"
                        class="w-full rounded-md border-border bg-inputBg px-2.5 py-1.5 text-sm text-primary"
                        :aria-label="t('Titel oder Dateiname')"
                        :placeholder="attachmentKind(item) === 'image' ? t('Bildtitel optional (z. B. Startposition)') : t('Titel / Dateiname (z. B. Trainingsplan PDF)')"
                        @input="updateName(index, $event.target.value)"
                    >
                    <div class="flex flex-wrap items-center gap-2 text-xs text-secondary">
                        <span v-if="attachmentExtension(item)" class="rounded border border-border bg-card px-1.5 py-0.5 text-[10px] font-bold uppercase">
                            {{ attachmentExtension(item) }}
                        </span>
                        <a
                            :href="item.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="font-semibold text-readable-accent hover:underline"
                        >
                            {{ t('Öffnen') }}
                        </a>
                        <button
                            type="button"
                            :disabled="disabled"
                            class="ms-auto font-semibold text-readable-red hover:underline disabled:opacity-50"
                            @click="removeItem(index)"
                        >
                            {{ t('Entfernen') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <label class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-border bg-bg px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
            <i class="las la-paperclip" aria-hidden="true"></i>
            {{ uploadLabel }}
            <input
                type="file"
                multiple
                accept=".png,.jpg,.jpeg,.gif,.webp,.pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.csv,.txt,.mp4,.webm,.mov,.m4v,.mkv,.avi,.mp3,.wav,.ogg,.m4a"
                :disabled="uploading || disabled"
                class="sr-only"
                @change="$emit('upload', $event)"
            >
        </label>

        <details class="rounded-lg border border-border bg-bg/60 px-3 py-2 text-xs">
            <summary class="cursor-pointer font-semibold text-secondary">
                {{ t('Externen Link hinzufügen (optional)') }}
            </summary>
            <div class="mt-2 grid gap-2">
                <input
                    v-model="externalTitle"
                    type="text"
                    maxlength="200"
                    :disabled="disabled"
                    class="rounded-md border-border bg-inputBg px-2.5 py-1.5 text-sm text-primary"
                    :placeholder="t('Titel (z. B. Arbeitsblatt PDF)')"
                >
                <input
                    v-model="externalUrl"
                    type="url"
                    maxlength="1000"
                    :disabled="disabled"
                    class="rounded-md border-border bg-inputBg px-2.5 py-1.5 text-sm text-primary"
                    :placeholder="t('https://...')"
                >
                <p v-if="externalError" role="alert" class="text-xs text-readable-red">{{ externalError }}</p>
                <button
                    type="button"
                    :disabled="disabled || !externalUrl.trim()"
                    class="rounded-md border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted disabled:opacity-50"
                    @click="addExternalLink"
                >
                    {{ t('Link hinzufügen') }}
                </button>
            </div>
        </details>

        <p v-if="uploading" class="text-xs text-secondary">{{ uploadingLabel }}</p>
        <p v-if="error" role="alert" class="text-xs text-readable-red">{{ error }}</p>
    </div>
</template>
