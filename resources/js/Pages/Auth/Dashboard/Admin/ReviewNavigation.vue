<script setup>
import { ref, watch } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'

const props = defineProps({ items: Object, query: String })
const emit = defineEmits(['search'])
const search = ref(props.query)
watch(() => props.query, value => { search.value = value })
const { locale } = useI18n({ useScope: 'global' })
const copy = {
    de: ['Suche', 'Suchen', 'Zurücksetzen', 'Zurück', 'Weiter', 'Ergebnisseiten'],
    en: ['Search', 'Search', 'Reset', 'Previous', 'Next', 'Result pages'],
    fr: ['Recherche', 'Rechercher', 'Réinitialiser', 'Précédent', 'Suivant', 'Pages de résultats'],
    ar: ['البحث', 'بحث', 'إعادة ضبط', 'السابق', 'التالي', 'صفحات النتائج'],
}
const label = i => (copy[locale.value] || copy.en)[i]
</script>

<template>
    <div class="surface-card space-y-3 p-4">
        <form class="flex flex-wrap items-end gap-3" @submit.prevent="emit('search', search.trim())">
            <label class="min-w-0 grow basis-56 text-sm font-medium text-primary">
                {{ label(0) }}
                <input v-model="search" type="search" maxlength="120" class="input mt-1 block w-full" />
            </label>
            <slot />
            <button type="submit" class="min-h-11 rounded-lg bg-buttonPrimary px-4 font-semibold text-buttonTextPrimary">{{ label(1) }}</button>
            <button type="button" class="min-h-11 rounded-lg border border-border px-4 text-primary" @click="search = ''; emit('search', null)">{{ label(2) }}</button>
        </form>
        <nav v-if="items.last_page > 1 || items.current_page > 1" :aria-label="label(5)" class="flex flex-wrap items-center gap-3 text-sm text-primary">
            <Link v-if="items.prev_page_url" :href="items.prev_page_url" class="rounded-lg border border-border px-4 py-3">{{ label(3) }}</Link>
            <span aria-current="page">{{ items.current_page }} / {{ items.last_page }}</span>
            <Link v-if="items.next_page_url" :href="items.next_page_url" class="rounded-lg border border-border px-4 py-3">{{ label(4) }}</Link>
        </nav>
    </div>
</template>
