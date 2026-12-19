<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    show: { type: Boolean, default: false },
    file: { type: Object, default: null },
    title: { type: String, default: '' },
    shape: { type: String, default: 'circle' }, // 'circle' | 'rounded'
    outputSize: { type: Number, default: 512 },
    busy: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'confirm'])

const { locale } = useI18n()

const texts = {
    de: {
        title: 'Profilbild zuschneiden',
        hint: 'Ziehe das Bild zum Verschieben und nutze den Regler oder das Mausrad zum Zoomen.',
        zoom: 'Zoom',
        zoomOut: 'Herauszoomen',
        zoomIn: 'Hineinzoomen',
        reset: 'Zurücksetzen',
        cancel: 'Abbrechen',
        apply: 'Übernehmen',
        applying: 'Wird verarbeitet …',
        loadError: 'Das ausgewählte Bild konnte nicht geladen werden.',
        exportError: 'Das zugeschnittene Bild konnte nicht erstellt werden.',
        cropArea: 'Bildvorschau zum Verschieben und Zoomen',
    },
    en: {
        title: 'Crop profile picture',
        hint: 'Drag the image to reposition it and use the slider or scroll wheel to zoom.',
        zoom: 'Zoom',
        zoomOut: 'Zoom out',
        zoomIn: 'Zoom in',
        reset: 'Reset',
        cancel: 'Cancel',
        apply: 'Apply',
        applying: 'Processing …',
        loadError: 'The selected image could not be loaded.',
        exportError: 'The cropped image could not be created.',
        cropArea: 'Image preview for panning and zooming',
    },
    fr: {
        title: 'Recadrer la photo de profil',
        hint: 'Faites glisser l’image pour la repositionner et utilisez le curseur ou la molette pour zoomer.',
        zoom: 'Zoom',
        zoomOut: 'Dézoomer',
        zoomIn: 'Zoomer',
        reset: 'Réinitialiser',
        cancel: 'Annuler',
        apply: 'Appliquer',
        applying: 'Traitement …',
        loadError: 'Impossible de charger l’image sélectionnée.',
        exportError: 'Impossible de créer l’image recadrée.',
        cropArea: 'Aperçu de l’image pour déplacer et zoomer',
    },
    ar: {
        title: 'قص صورة الملف الشخصي',
        hint: 'اسحب الصورة لتحريكها واستخدم شريط التمرير أو عجلة الفأرة للتكبير والتصغير.',
        zoom: 'تكبير',
        zoomOut: 'تصغير',
        zoomIn: 'تكبير',
        reset: 'إعادة ضبط',
        cancel: 'إلغاء',
        apply: 'تطبيق',
        applying: 'جارٍ المعالجة …',
        loadError: 'تعذر تحميل الصورة المحددة.',
        exportError: 'تعذر إنشاء الصورة المقصوصة.',
        cropArea: 'معاينة الصورة للتحريك والتكبير',
    },
}

const lang = computed(() => String(locale.value || 'de').split('-')[0])
const tr = (key) => texts[lang.value]?.[key] || texts.de[key] || key

const VIEWPORT_SIZE = 280
const MIN_ZOOM = 1
const MAX_ZOOM = 3

const imageSrc = ref('')
const imgNaturalWidth = ref(0)
const imgNaturalHeight = ref(0)
const imgElement = ref(null)
const zoom = ref(1)
const offsetX = ref(0)
const offsetY = ref(0)
const isDragging = ref(false)
const dragStartX = ref(0)
const dragStartY = ref(0)
const dragOriginX = ref(0)
const dragOriginY = ref(0)
const localError = ref('')
const exporting = ref(false)

const activePointers = new Map()
let pinchStartDistance = 0
let pinchStartZoom = 1

let objectUrl = null

const revokeObjectUrl = () => {
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl)
        objectUrl = null
    }
}

const baseScale = computed(() => {
    if (!imgNaturalWidth.value || !imgNaturalHeight.value) return 1
    return Math.max(VIEWPORT_SIZE / imgNaturalWidth.value, VIEWPORT_SIZE / imgNaturalHeight.value)
})

const effectiveScale = computed(() => baseScale.value * zoom.value)

const renderedWidth = computed(() => imgNaturalWidth.value * effectiveScale.value)
const renderedHeight = computed(() => imgNaturalHeight.value * effectiveScale.value)

const clampOffsets = (nextX, nextY) => {
    const maxOffsetX = Math.max(0, (renderedWidth.value - VIEWPORT_SIZE) / 2)
    const maxOffsetY = Math.max(0, (renderedHeight.value - VIEWPORT_SIZE) / 2)
    return {
        x: Math.min(maxOffsetX, Math.max(-maxOffsetX, nextX)),
        y: Math.min(maxOffsetY, Math.max(-maxOffsetY, nextY)),
    }
}

const setZoom = (nextZoom) => {
    const clampedZoom = Math.min(MAX_ZOOM, Math.max(MIN_ZOOM, Number(nextZoom) || MIN_ZOOM))
    const ratio = zoom.value > 0 ? clampedZoom / zoom.value : 1
    zoom.value = clampedZoom
    const clamped = clampOffsets(offsetX.value * ratio, offsetY.value * ratio)
    offsetX.value = clamped.x
    offsetY.value = clamped.y
}

const resetTransform = () => {
    zoom.value = 1
    offsetX.value = 0
    offsetY.value = 0
}

const loadFile = (file) => {
    revokeObjectUrl()
    localError.value = ''
    imgElement.value = null
    imgNaturalWidth.value = 0
    imgNaturalHeight.value = 0
    resetTransform()

    if (!file) {
        imageSrc.value = ''
        return
    }

    objectUrl = URL.createObjectURL(file)
    imageSrc.value = objectUrl

    const img = new Image()
    img.onload = () => {
        imgNaturalWidth.value = img.naturalWidth
        imgNaturalHeight.value = img.naturalHeight
        imgElement.value = img
        resetTransform()
    }
    img.onerror = () => {
        localError.value = tr('loadError')
    }
    img.src = objectUrl
}

watch(
    () => [props.show, props.file],
    ([show, file]) => {
        if (show && file) {
            loadFile(file)
        } else if (!show) {
            revokeObjectUrl()
            imageSrc.value = ''
            imgElement.value = null
            localError.value = ''
        }
    },
    { immediate: true },
)

const getPinchDistance = () => {
    const pts = Array.from(activePointers.values())
    if (pts.length < 2) return 0
    return Math.hypot(pts[0].x - pts[1].x, pts[0].y - pts[1].y)
}

const onPointerDown = (event) => {
    if (!imgElement.value || props.busy || exporting.value) return
    event.currentTarget?.setPointerCapture?.(event.pointerId)
    activePointers.set(event.pointerId, { x: event.clientX, y: event.clientY })

    if (activePointers.size === 2) {
        isDragging.value = false
        pinchStartDistance = getPinchDistance()
        pinchStartZoom = zoom.value
        return
    }

    isDragging.value = true
    dragStartX.value = event.clientX
    dragStartY.value = event.clientY
    dragOriginX.value = offsetX.value
    dragOriginY.value = offsetY.value
}

const onPointerMove = (event) => {
    if (!activePointers.has(event.pointerId)) return
    activePointers.set(event.pointerId, { x: event.clientX, y: event.clientY })

    if (activePointers.size === 2 && pinchStartDistance > 0) {
        const currentDistance = getPinchDistance()
        if (currentDistance > 0) {
            setZoom(pinchStartZoom * (currentDistance / pinchStartDistance))
        }
        return
    }

    if (!isDragging.value) return
    const dx = event.clientX - dragStartX.value
    const dy = event.clientY - dragStartY.value
    const clamped = clampOffsets(dragOriginX.value + dx, dragOriginY.value + dy)
    offsetX.value = clamped.x
    offsetY.value = clamped.y
}

const onPointerUp = (event) => {
    activePointers.delete(event.pointerId)
    event.currentTarget?.releasePointerCapture?.(event.pointerId)

    if (activePointers.size < 2) {
        pinchStartDistance = 0
    }
    if (activePointers.size === 1) {
        const remaining = Array.from(activePointers.values())[0]
        isDragging.value = true
        dragStartX.value = remaining.x
        dragStartY.value = remaining.y
        dragOriginX.value = offsetX.value
        dragOriginY.value = offsetY.value
        return
    }
    isDragging.value = false
}

const onDoubleClick = () => {
    if (!imgElement.value || props.busy || exporting.value) return
    if (zoom.value > 1.1) {
        resetTransform()
    } else {
        setZoom(1.75)
    }
}

const onWheel = (event) => {
    if (!imgElement.value || props.busy || exporting.value) return
    const delta = event.deltaY < 0 ? 0.12 : -0.12
    setZoom(zoom.value + delta)
}

const onKeyDown = (event) => {
    if (!props.show) return
    if (event.key === 'Escape' && !props.busy && !exporting.value) {
        emit('close')
        return
    }
    if (!imgElement.value) return
    const step = 10
    if (event.key === 'ArrowLeft') {
        event.preventDefault()
        const c = clampOffsets(offsetX.value - step, offsetY.value)
        offsetX.value = c.x
    } else if (event.key === 'ArrowRight') {
        event.preventDefault()
        const c = clampOffsets(offsetX.value + step, offsetY.value)
        offsetX.value = c.x
    } else if (event.key === 'ArrowUp') {
        event.preventDefault()
        const c = clampOffsets(offsetX.value, offsetY.value - step)
        offsetY.value = c.y
    } else if (event.key === 'ArrowDown') {
        event.preventDefault()
        const c = clampOffsets(offsetX.value, offsetY.value + step)
        offsetY.value = c.y
    } else if (event.key === '+' || event.key === '=') {
        event.preventDefault()
        setZoom(zoom.value + 0.15)
    } else if (event.key === '-') {
        event.preventDefault()
        setZoom(zoom.value - 0.15)
    }
}

watch(
    () => props.show,
    (show) => {
        if (typeof window === 'undefined') return
        if (show) {
            window.addEventListener('keydown', onKeyDown)
        } else {
            window.removeEventListener('keydown', onKeyDown)
        }
    },
    { immediate: true },
)

onBeforeUnmount(() => {
    revokeObjectUrl()
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', onKeyDown)
    }
})

const imageStyle = computed(() => ({
    width: `${renderedWidth.value}px`,
    height: `${renderedHeight.value}px`,
    transform: `translate(calc(-50% + ${offsetX.value}px), calc(-50% + ${offsetY.value}px))`,
}))

const confirmCrop = async () => {
    if (!imgElement.value || exporting.value || props.busy) return
    exporting.value = true
    localError.value = ''

    try {
        const size = props.outputSize
        const canvas = document.createElement('canvas')
        canvas.width = size
        canvas.height = size
        const ctx = canvas.getContext('2d')

        if (!ctx) {
            throw new Error('Canvas context unavailable')
        }

        const scaleToOutput = size / VIEWPORT_SIZE
        const drawWidth = renderedWidth.value * scaleToOutput
        const drawHeight = renderedHeight.value * scaleToOutput
        const drawX = (size - drawWidth) / 2 + offsetX.value * scaleToOutput
        const drawY = (size - drawHeight) / 2 + offsetY.value * scaleToOutput

        const originalType = props.file?.type || 'image/jpeg'
        const outputType = ['image/png', 'image/webp', 'image/jpeg'].includes(originalType)
            ? originalType
            : 'image/jpeg'

        if (outputType === 'image/jpeg') {
            ctx.fillStyle = '#ffffff'
            ctx.fillRect(0, 0, size, size)
        }

        ctx.imageSmoothingEnabled = true
        ctx.imageSmoothingQuality = 'high'
        ctx.drawImage(imgElement.value, drawX, drawY, drawWidth, drawHeight)

        const blob = await new Promise((resolve) => {
            canvas.toBlob(resolve, outputType, 0.92)
        })

        if (!blob) {
            throw new Error('Blob export failed')
        }

        const ext = outputType === 'image/png' ? 'png' : outputType === 'image/webp' ? 'webp' : 'jpg'
        const baseName = (props.file?.name || 'avatar').replace(/\.[^/.]+$/, '')
        const croppedFile = new File([blob], `${baseName}.${ext}`, {
            type: outputType,
            lastModified: Date.now(),
        })

        const previewDataUrl = canvas.toDataURL(outputType, 0.92)
        emit('confirm', { file: croppedFile, previewUrl: previewDataUrl })
    } catch {
        localError.value = tr('exportError')
    } finally {
        exporting.value = false
    }
}
</script>

<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            :aria-label="title || tr('title')"
            @click.self="!busy && !exporting && emit('close')"
        >
            <div class="w-full max-w-md rounded-2xl border border-border bg-card p-5 shadow-2xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold text-primary">
                            {{ title || tr('title') }}
                        </h2>
                        <p class="mt-1 text-xs text-secondary">
                            {{ tr('hint') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border text-secondary hover:bg-inputBg hover:text-primary disabled:opacity-50"
                        :aria-label="tr('cancel')"
                        :disabled="busy || exporting"
                        @click="emit('close')"
                    >
                        <i class="las la-times text-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="mt-5 flex flex-col items-center">
                    <div
                        class="relative select-none overflow-hidden border border-border bg-inputBg touch-none"
                        :class="[
                            shape === 'circle' ? 'rounded-full' : 'rounded-2xl',
                            isDragging ? 'cursor-grabbing' : 'cursor-grab',
                        ]"
                        :style="{ width: `${VIEWPORT_SIZE}px`, height: `${VIEWPORT_SIZE}px` }"
                        tabindex="0"
                        role="application"
                        :aria-label="tr('cropArea')"
                        @pointerdown="onPointerDown"
                        @pointermove="onPointerMove"
                        @pointerup="onPointerUp"
                        @pointercancel="onPointerUp"
                        @dblclick="onDoubleClick"
                        @wheel.prevent="onWheel"
                    >
                        <img
                            v-if="imageSrc && imgNaturalWidth"
                            :src="imageSrc"
                            alt=""
                            draggable="false"
                            class="pointer-events-none absolute left-1/2 top-1/2 max-w-none select-none"
                            :style="imageStyle"
                        >
                        <div
                            class="pointer-events-none absolute inset-0 transition-opacity duration-150"
                            :class="isDragging ? 'opacity-100' : 'opacity-0'"
                            aria-hidden="true"
                        >
                            <div class="absolute inset-x-0 top-1/3 h-px bg-white/35" />
                            <div class="absolute inset-x-0 top-2/3 h-px bg-white/35" />
                            <div class="absolute inset-y-0 start-1/3 w-px bg-white/35" />
                            <div class="absolute inset-y-0 start-2/3 w-px bg-white/35" />
                        </div>
                        <div
                            class="pointer-events-none absolute inset-0 ring-2 ring-inset ring-white/40"
                            :class="shape === 'circle' ? 'rounded-full' : 'rounded-2xl'"
                        />
                    </div>

                    <div class="mt-5 w-full space-y-2">
                        <div class="flex items-center justify-between text-xs font-semibold text-secondary">
                            <span>{{ tr('zoom') }}</span>
                            <span>{{ Math.round(zoom * 100) }}%</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-inputBg text-primary hover:bg-muted disabled:opacity-50"
                                :aria-label="tr('zoomOut')"
                                :disabled="zoom <= MIN_ZOOM || busy || exporting"
                                @click="setZoom(zoom - 0.15)"
                            >
                                <i class="las la-minus" aria-hidden="true"></i>
                            </button>
                            <input
                                :value="zoom"
                                type="range"
                                :min="MIN_ZOOM"
                                :max="MAX_ZOOM"
                                step="0.01"
                                :aria-label="tr('zoom')"
                                :disabled="!imgElement || busy || exporting"
                                class="h-2 w-full cursor-pointer accent-buttonPrimary"
                                @input="setZoom($event.target.value)"
                            >
                            <button
                                type="button"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-inputBg text-primary hover:bg-muted disabled:opacity-50"
                                :aria-label="tr('zoomIn')"
                                :disabled="zoom >= MAX_ZOOM || busy || exporting"
                                @click="setZoom(zoom + 0.15)"
                            >
                                <i class="las la-plus" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="flex justify-end">
                            <button
                                type="button"
                                class="text-xs font-semibold text-secondary underline decoration-border hover:text-primary disabled:opacity-50"
                                :disabled="busy || exporting"
                                @click="resetTransform"
                            >
                                {{ tr('reset') }}
                            </button>
                        </div>
                    </div>

                    <p v-if="localError" role="alert" class="mt-3 w-full text-xs text-readable-red">
                        {{ localError }}
                    </p>
                </div>

                <div class="mt-6 flex flex-col-reverse gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
                    <button
                        type="button"
                        class="min-h-11 rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted disabled:opacity-50"
                        :disabled="busy || exporting"
                        @click="emit('close')"
                    >
                        {{ tr('cancel') }}
                    </button>
                    <button
                        type="button"
                        class="min-h-11 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-50"
                        :disabled="!imgElement || busy || exporting"
                        @click="confirmCrop"
                    >
                        {{ busy || exporting ? tr('applying') : tr('apply') }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
