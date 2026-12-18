<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps({
    modelValue: { type: String, default: '' },
    sports: { type: Array, default: () => [] },
    placeholder: { type: String, default: '' },
    searchPlaceholder: { type: String, default: '' },
    emptyText: { type: String, default: '' },
    ariaLabel: { type: String, default: '' },
    id: { type: String, default: '' },
    name: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    required: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue', 'change'])
const { t, te, locale, messages } = useI18n()
const tAuto = (source) => messages.value?.[locale.value]?.auto?.[source] || (te(source) ? t(source) : source)

const rootEl = ref(null)
const isOpen = ref(false)
const searchQuery = ref('')

const resolvedPlaceholder = computed(() => props.placeholder || tAuto('Sportart auswählen …'))
const resolvedSearchPlaceholder = computed(() => props.searchPlaceholder || tAuto('Sportart suchen …'))
const resolvedEmptyText = computed(() => props.emptyText || tAuto('Keine Sportart gefunden.'))

const filteredSports = computed(() => {
    const query = searchQuery.value.trim().toLowerCase()
    if (!query) return props.sports
    return props.sports.filter((sport) => {
        const label = typeof sport === 'string' ? sport : sport?.name
        const category = typeof sport === 'string' ? '' : sport?.category
        const slug = typeof sport === 'string' ? '' : sport?.slug
        return String(label || '').toLowerCase().includes(query)
            || String(category || '').toLowerCase().includes(query)
            || String(slug || '').toLowerCase().includes(query)
    })
})

const sportLabel = (sport) => (typeof sport === 'string' ? sport : sport?.name || '')
const sportKey = (sport, index) => (typeof sport === 'string' ? `${sport}-${index}` : sport?.id ?? sport?.slug ?? index)
const sportCategory = (sport) => (typeof sport === 'string' ? '' : sport?.category || '')

const toggleDropdown = () => {
    if (props.disabled) return
    isOpen.value = !isOpen.value
    if (isOpen.value) {
        searchQuery.value = ''
    }
}

const closeDropdown = () => {
    isOpen.value = false
    searchQuery.value = ''
}

const selectSport = (sport) => {
    const value = sportLabel(sport)
    emit('update:modelValue', value)
    emit('change', value, sport)
    closeDropdown()
}

const clearSelection = () => {
    if (props.disabled) return
    emit('update:modelValue', '')
    emit('change', '', null)
    searchQuery.value = ''
}

const handleClickOutside = (event) => {
    if (isOpen.value && rootEl.value && !rootEl.value.contains(event.target)) {
        closeDropdown()
    }
}

onMounted(() => document.addEventListener('mousedown', handleClickOutside))
onBeforeUnmount(() => document.removeEventListener('mousedown', handleClickOutside))
</script>

<template>
    <div ref="rootEl" class="relative w-full" @keydown.esc="closeDropdown">
        <input
            v-if="name || required"
            type="hidden"
            :name="name || undefined"
            :value="modelValue"
            :required="required"
        />
        <div
            class="flex items-center gap-1 rounded-lg border border-border bg-inputBg text-sm text-primary transition focus-within:border-link"
            :class="[
                compact ? 'px-2.5 py-1.5' : 'px-3 py-2',
                disabled ? 'opacity-60 cursor-not-allowed' : '',
            ]"
        >
            <button
                :id="id || undefined"
                type="button"
                class="flex min-w-0 flex-1 items-center justify-between text-start"
                :class="disabled ? 'cursor-not-allowed' : ''"
                :disabled="disabled"
                :aria-expanded="isOpen"
                :aria-label="ariaLabel || undefined"
                aria-haspopup="listbox"
                @click="toggleDropdown"
            >
                <span class="truncate" :class="modelValue ? 'text-primary' : 'text-secondary'">
                    {{ modelValue || resolvedPlaceholder }}
                </span>
                <i
                    class="las la-angle-down ms-2 shrink-0 text-xs text-secondary transition"
                    :class="{ 'rotate-180': isOpen }"
                    aria-hidden="true"
                ></i>
            </button>
            <button
                v-if="modelValue && !disabled"
                type="button"
                class="shrink-0 rounded p-0.5 text-secondary hover:text-primary"
                :aria-label="tAuto('Auswahl entfernen')"
                @click.stop="clearSelection"
            >
                <i class="las la-times text-xs" aria-hidden="true"></i>
            </button>
        </div>

        <div
            v-if="isOpen"
            class="absolute z-40 mt-1 w-full rounded-lg border border-border bg-card shadow-xl"
        >
            <div class="border-b border-border p-2">
                <input
                    v-model="searchQuery"
                    type="search"
                    class="w-full rounded-md border border-border bg-inputBg px-2.5 py-1.5 text-sm text-primary placeholder:text-secondary focus:border-link focus:outline-none"
                    :placeholder="resolvedSearchPlaceholder"
                    autofocus
                />
            </div>
            <ul class="max-h-56 overflow-y-auto py-1" role="listbox">
                <li v-if="filteredSports.length === 0" class="px-3 py-2 text-xs text-secondary">
                    {{ resolvedEmptyText }}
                </li>
                <li
                    v-for="(sport, index) in filteredSports"
                    :key="sportKey(sport, index)"
                    role="option"
                    :aria-selected="modelValue === sportLabel(sport)"
                >
                    <button
                        type="button"
                        class="flex w-full items-center justify-between px-3 py-2 text-start text-sm transition hover:bg-inputBg"
                        :class="modelValue === sportLabel(sport) ? 'bg-buttonPrimary/10 font-semibold text-link' : 'text-primary'"
                        @click="selectSport(sport)"
                    >
                        <span class="truncate">{{ sportLabel(sport) }}</span>
                        <span v-if="sportCategory(sport)" class="ms-2 shrink-0 text-[11px] text-secondary">
                            {{ sportCategory(sport) }}
                        </span>
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
