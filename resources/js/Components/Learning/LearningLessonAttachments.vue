<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import {
    attachmentCaption,
    attachmentDisplayName,
    attachmentExtension,
    attachmentKind,
} from '@/support/learningAttachments'

const props = defineProps({
    attachments: {
        type: Array,
        default: () => [],
    },
})

const { t } = useI18n()
const lightboxImage = ref(null)

const items = computed(() =>
    (props.attachments || [])
        .filter((item) => item && item.url)
        .map((item, index) => {
            const kind = attachmentKind(item)
            const extension = attachmentExtension(item)
            return {
                key: `${item.url}-${index}`,
                url: item.url,
                kind,
                extension,
                caption: attachmentCaption(item),
                label: attachmentDisplayName(item, t('Material öffnen')),
            }
        }),
)

const openLightbox = (item) => {
    lightboxImage.value = item
}

const closeLightbox = () => {
    lightboxImage.value = null
}

const handleKeydown = (event) => {
    if (event.key === 'Escape' && lightboxImage.value) {
        closeLightbox()
    }
}

onMounted(() => window.addEventListener('keydown', handleKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', handleKeydown))
</script>

<template>
    <div v-if="items.length" class="grid gap-3">
        <template v-for="item in items" :key="item.key">
            <figure
                v-if="item.kind === 'image'"
                class="overflow-hidden rounded-lg border border-border bg-bg"
            >
                <button
                    type="button"
                    class="group relative block w-full overflow-hidden bg-inputBg text-start focus:outline-none focus-visible:ring-2 focus-visible:ring-air-blue"
                    :aria-label="item.caption ? `${item.caption} – ${t('Bild vergrößern')}` : t('Bild vergrößern')"
                    @click="openLightbox(item)"
                >
                    <img
                        :src="item.url"
                        :alt="item.caption || t('Kursbild')"
                        loading="lazy"
                        decoding="async"
                        class="max-h-[32rem] w-full object-contain transition duration-200 group-hover:scale-[1.01]"
                    >
                    <span class="pointer-events-none absolute bottom-2 end-2 inline-flex items-center gap-1 rounded-full bg-black/65 px-2.5 py-1 text-xs font-semibold text-white">
                        <i class="las la-search-plus" aria-hidden="true"></i>
                        {{ t('Vergrößern') }}
                    </span>
                </button>
                <figcaption v-if="item.caption" class="border-t border-border px-4 py-2 text-sm font-medium text-secondary">
                    {{ item.caption }}
                </figcaption>
            </figure>

            <div
                v-else-if="item.kind === 'audio'"
                class="grid gap-2 rounded-lg border border-border bg-bg p-4"
            >
                <div class="flex items-center justify-between gap-2">
                    <p class="flex min-w-0 items-center gap-2 text-sm font-semibold text-primary">
                        <i class="las la-volume-up text-lg text-readable-accent" aria-hidden="true"></i>
                        <span class="truncate">{{ item.label }}</span>
                    </p>
                    <span v-if="item.extension" class="shrink-0 rounded-full border border-border px-2 py-0.5 text-[11px] font-semibold uppercase text-secondary">
                        {{ item.extension }}
                    </span>
                </div>
                <audio controls class="w-full" :src="item.url"></audio>
            </div>

            <div
                v-else-if="item.kind === 'video'"
                class="overflow-hidden rounded-lg border border-border bg-bg"
            >
                <video controls playsinline class="aspect-video w-full bg-black" :src="item.url"></video>
                <p v-if="item.caption" class="border-t border-border px-4 py-2 text-sm font-medium text-secondary">
                    {{ item.caption }}
                </p>
            </div>

            <a
                v-else
                :href="item.url"
                target="_blank"
                rel="noopener noreferrer"
                class="flex items-center justify-between gap-3 rounded-lg border border-border bg-bg px-4 py-3 text-sm font-semibold text-primary transition hover:border-air-blue hover:bg-muted"
            >
                <span class="flex min-w-0 items-center gap-3">
                    <i
                        class="text-xl shrink-0"
                        :class="item.kind === 'pdf' ? 'las la-file-pdf text-readable-red' : 'las la-file-alt text-readable-accent'"
                        aria-hidden="true"
                    ></i>
                    <span class="truncate">{{ item.label }}</span>
                </span>
                <span class="flex shrink-0 items-center gap-2">
                    <span
                        v-if="item.extension"
                        class="rounded-full border border-border bg-card px-2 py-0.5 text-[11px] font-bold uppercase text-secondary"
                    >
                        {{ item.extension }}
                    </span>
                    <i class="las la-external-link-alt text-secondary" aria-hidden="true"></i>
                </span>
            </a>
        </template>
    </div>

    <Teleport to="body">
        <div
            v-if="lightboxImage"
            role="dialog"
            aria-modal="true"
            :aria-label="lightboxImage.caption || t('Kursbild')"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
            @click.self="closeLightbox"
        >
            <div class="relative flex max-h-[90vh] max-w-5xl flex-col overflow-hidden rounded-xl border border-border bg-card shadow-2xl">
                <div class="flex items-center justify-between gap-4 border-b border-border px-4 py-3">
                    <p class="truncate text-sm font-semibold text-primary">
                        {{ lightboxImage.caption || t('Kursbild') }}
                    </p>
                    <div class="flex shrink-0 items-center gap-2">
                        <a
                            :href="lightboxImage.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted"
                        >
                            {{ t('Original öffnen') }}
                        </a>
                        <button
                            type="button"
                            class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted"
                            @click="closeLightbox"
                        >
                            {{ t('Schließen') }}
                        </button>
                    </div>
                </div>
                <div class="overflow-auto bg-black/90 p-2">
                    <img
                        :src="lightboxImage.url"
                        :alt="lightboxImage.caption || t('Kursbild')"
                        class="mx-auto max-h-[78vh] w-auto object-contain"
                    >
                </div>
            </div>
        </div>
    </Teleport>
</template>
