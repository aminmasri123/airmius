<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })
defineProps({ club: Object, requests: Object })
const { locale } = useI18n({ useScope: 'global' })
const copy = {
    de: { title: 'Offene Partnerschaftsanfragen', empty: 'Zurzeit liegen keine offenen Anfragen vor.', view: 'Anfrage prüfen', previous: 'Zurück', next: 'Weiter', back: 'Zur Vereinsübersicht' },
    en: { title: 'Open partnership requests', empty: 'There are no open requests at present.', view: 'Review request', previous: 'Previous', next: 'Next', back: 'Back to clubs' },
    fr: { title: 'Demandes de partenariat en attente', empty: 'Aucune demande en attente actuellement.', view: 'Examiner la demande', previous: 'Précédent', next: 'Suivant', back: 'Retour aux clubs' },
    ar: { title: 'طلبات الشراكة المفتوحة', empty: 'لا توجد طلبات مفتوحة حالياً.', view: 'مراجعة الطلب', previous: 'السابق', next: 'التالي', back: 'العودة إلى الأندية' },
}
const text = computed(() => copy[String(locale.value).split(/[-_]/)[0]] || copy.de)
</script>

<template>
    <Head :title="text.title" />
    <div class="mx-auto max-w-3xl space-y-6" :dir="String(locale).startsWith('ar') ? 'rtl' : 'ltr'">
        <Link :href="route('auth.teams.index')" class="text-sm font-semibold text-primary underline">{{ text.back }}</Link>
        <section class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-8">
            <p class="text-sm font-semibold text-secondary">{{ club.name }}</p>
            <h1 class="mt-1 text-2xl font-bold text-primary">{{ text.title }}</h1>
            <p v-if="!requests.data.length" class="mt-6 text-secondary">{{ text.empty }}</p>
            <ul v-else class="mt-6 divide-y divide-border">
                <li v-for="item in requests.data" :key="item.id" class="flex flex-wrap items-center justify-between gap-4 py-4">
                    <div class="min-w-0"><p class="break-words font-semibold text-primary">{{ item.sponsor?.name }}</p><p v-if="item.package_code" class="break-words text-sm text-secondary">{{ item.package_code }}</p></div>
                    <Link
                        :href="route('auth.club-sponsor-partnerships.show', [club.id, item.id])"
                        :aria-label="item.sponsor?.name ? `${text.view} – ${item.sponsor.name}` : text.view"
                        class="rounded-lg border border-border px-4 py-2 font-semibold text-primary underline"
                    >{{ text.view }}</Link>
                </li>
            </ul>
            <nav v-if="requests.prev_page_url || requests.next_page_url" class="mt-6 flex gap-4">
                <Link v-if="requests.prev_page_url" :href="requests.prev_page_url" class="underline">{{ text.previous }}</Link>
                <Link v-if="requests.next_page_url" :href="requests.next_page_url" class="underline">{{ text.next }}</Link>
            </nav>
        </section>
    </div>
</template>
