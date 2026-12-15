<script setup>
import { reactive, ref } from 'vue'
import { router, Link } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
defineOptions({ layout: AppLayout })
const props = defineProps({ accounts: Array, items: Object, reviewPage: Object })
const { t } = useI18n({
    useScope: 'local',
    messages: {
        de: { reviews: 'Kontoprüfungen', positions: 'Verkaufspositionen', previous: 'Zurück', next: 'Weiter', own: 'Eine andere Person muss dieses Konto prüfen.', mismatch: 'Das vorbereitete Konto ist für diesen Verein nicht mehr bestätigt. Bitte die Zuordnung prüfen.' },
        en: { reviews: 'Account reviews', positions: 'Sales items', previous: 'Previous', next: 'Next', own: 'Another person must review this account.', mismatch: 'The prepared account is no longer verified for this club. Check the assigned account.' },
        fr: { reviews: 'Vérifications des comptes', positions: 'Articles vendus', previous: 'Précédent', next: 'Suivant', own: 'Une autre personne doit vérifier ce compte.', mismatch: 'Le compte prévu n’est plus vérifié pour ce club. Vérifiez le compte associé.' },
        ar: { reviews: 'مراجعة الحسابات', positions: 'عناصر المبيعات', previous: 'السابق', next: 'التالي', own: 'يجب أن يراجع شخص آخر هذا الحساب.', mismatch: 'لم يعد الحساب المحدد معتمدًا لهذا النادي. تحقّق من الحساب المرتبط.' },
    },
})
const references = reactive({})
const busy = ref(false)
const options = { preserveScroll: true, onStart: () => busy.value = true, onFinish: () => busy.value = false }
const accountFor = line => props.accounts.find(a =>
    a.club_id === line.shop_club_id && a.status === 'verified'
    && (!line.club_payout_account_id || a.id === line.club_payout_account_id))
function transfer(line, action) {
    const account = accountFor(line)
    if (busy.value || !account) return
    router.post(route('admin.club-payouts.transfer', line.id), { action, account_id: account.id, reference: references[line.id] }, options)
}
</script>
<template>
    <main class="mx-auto max-w-4xl space-y-5 p-5">
        <h1 class="text-2xl font-bold">Vereinsauszahlungen</h1>
        <section v-for="a in accounts.filter(a => a.status === 'pending')" :key="a.id" class="surface-card grid gap-2 p-4 [overflow-wrap:anywhere]">
            <h2>{{ a.club_name }} · Kontoprüfung</h2>
            <template v-if="a.can_review">
                <p>{{ a.holder }} · <bdi dir="ltr">{{ a.iban }}</bdi></p>
                <p>Prüfe anhand des Banknachweises, dass der Verein Inhaber dieser IBAN ist.</p>
                <button :disabled="busy" @click="router.put(route('admin.club-payouts.review', a.id), {status:'verified'}, options)">Kontoinhaberschaft bestätigen</button>
                <button :disabled="busy" @click="router.put(route('admin.club-payouts.review', a.id), {status:'rejected'}, options)">Ablehnen</button>
            </template>
            <p v-else>{{ t('own') }}</p>
        </section>
        <nav v-if="reviewPage?.last_page > 1" :aria-label="t('reviews')" class="flex flex-wrap items-center gap-3">
            <Link v-if="reviewPage.prev_page_url" :href="reviewPage.prev_page_url">{{ t('previous') }}</Link>
            <span aria-current="page">{{ reviewPage.current_page }} / {{ reviewPage.last_page }}</span>
            <Link v-if="reviewPage.next_page_url" :href="reviewPage.next_page_url">{{ t('next') }}</Link>
        </nav>
        <h2>Offene Verkaufspositionen</h2>
        <article v-for="line in items.data" :key="line.id" class="surface-card grid gap-2 p-4 [overflow-wrap:anywhere]">
            <strong>{{ accountFor(line)?.club_name || 'Verein ' + line.shop_club_id }} · {{ line.title }} (#{{ line.id }})</strong>
            <template v-if="line.club_payout_account_id && accountFor(line)?.iban">
                <p>Überweise {{ (line.club_payout_cents / 100).toFixed(2) }} {{ line.currency }} an {{ accountFor(line).holder }} · <bdi dir="ltr">{{ accountFor(line).iban }}</bdi>. Verwendungszweck: AIR-V-{{ line.id }}</p>
                <label>Bankreferenz der ausgeführten Überweisung <input v-model="references[line.id]"></label>
                <button :disabled="busy || !references[line.id]" @click="transfer(line,'paid')">Überweisung als ausgeführt buchen</button>
                <button :disabled="busy" @click="transfer(line,'release')">Nicht ausgeführte Überweisung verwerfen</button>
            </template>
            <p v-else-if="line.club_payout_account_id" role="status">{{ t('mismatch') }}</p>
            <button v-else :disabled="busy || !accountFor(line)" @click="transfer(line,'prepare')">Überweisung vorbereiten</button>
        </article>
        <nav v-if="items.last_page > 1" :aria-label="t('positions')" class="flex flex-wrap items-center gap-3">
            <Link v-if="items.prev_page_url" :href="items.prev_page_url">{{ t('previous') }}</Link>
            <span aria-current="page">{{ items.current_page }} / {{ items.last_page }}</span>
            <Link v-if="items.next_page_url" :href="items.next_page_url">{{ t('next') }}</Link>
        </nav>
    </main>
</template>
