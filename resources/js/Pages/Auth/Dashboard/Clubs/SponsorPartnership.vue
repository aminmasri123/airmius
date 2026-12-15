<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ layout: AppLayout })
const props = defineProps({ club: Object, partnership: Object })
const { locale } = useI18n({ useScope: 'global' })
const copy = {
    de: { title: 'Partnerschaftsanfrage', from: 'Sponsor', club: 'Verein', period: 'Zeitraum', package: 'Paket', rights: 'Rechte und Leistungen', terms: 'Vereinbarung und Nachricht', status: 'Status', pending: 'Vereinsfreigabe ausstehend', active: 'Angenommen', rejected: 'Abgelehnt', withdrawn: 'Zurückgezogen', ended: 'Beendet', note: 'Antwort an den Sponsor (optional)', approve: 'Annehmen', reject: 'Ablehnen', submit: 'Entscheidung bestätigen', saving: 'Wird gespeichert …', back: 'Zu offenen Anfragen', empty: 'Nicht angegeben', choose: 'Entscheidung wählen' },
    en: { title: 'Partnership request', from: 'Sponsor', club: 'Club', period: 'Period', package: 'Package', rights: 'Rights and benefits', terms: 'Agreement and message', status: 'Status', pending: 'Awaiting club approval', active: 'Accepted', rejected: 'Rejected', withdrawn: 'Withdrawn', ended: 'Ended', note: 'Reply to sponsor (optional)', approve: 'Accept', reject: 'Decline', submit: 'Confirm decision', saving: 'Saving …', back: 'Back to open requests', empty: 'Not specified', choose: 'Choose a decision' },
    fr: { title: 'Demande de partenariat', from: 'Sponsor', club: 'Club', period: 'Période', package: 'Offre', rights: 'Droits et prestations', terms: 'Accord et message', status: 'Statut', pending: 'Approbation du club en attente', active: 'Acceptée', rejected: 'Refusée', withdrawn: 'Retirée', ended: 'Terminée', note: 'Réponse au sponsor (facultatif)', approve: 'Accepter', reject: 'Refuser', submit: 'Confirmer la décision', saving: 'Enregistrement …', back: 'Retour aux demandes en attente', empty: 'Non renseigné', choose: 'Choisir une décision' },
    ar: { title: 'طلب شراكة', from: 'الراعي', club: 'النادي', period: 'الفترة', package: 'الباقة', rights: 'الحقوق والخدمات', terms: 'الاتفاق والرسالة', status: 'الحالة', pending: 'بانتظار موافقة النادي', active: 'مقبول', rejected: 'مرفوض', withdrawn: 'مسحوب', ended: 'منتهي', note: 'الرد على الراعي (اختياري)', approve: 'قبول', reject: 'رفض', submit: 'تأكيد القرار', saving: 'جارٍ الحفظ …', back: 'العودة إلى الطلبات المفتوحة', empty: 'غير محدد', choose: 'اختر قراراً' },
}
const text = computed(() => copy[String(locale.value).split(/[-_]/)[0]] || copy.de)
const replyLabel = computed(() => ({
    de: 'Antwort an den Sponsor',
    en: 'Reply to sponsor',
    fr: 'Réponse au sponsor',
    ar: 'الرد على الراعي',
}[String(locale.value).split(/[-_]/)[0]] || 'Antwort an den Sponsor'))
const extra = computed(() => ({
    de: ['Verlängerungsfrist', 'Kündigungsfrist in Tagen', 'Vertragsversion'],
    en: ['Renewal deadline', 'Notice period in days', 'Contract version'],
    fr: ['Date limite de renouvellement', 'Préavis en jours', 'Version du contrat'],
    ar: ['الموعد النهائي للتجديد', 'مهلة الإشعار بالأيام', 'نسخة العقد'],
}[String(locale.value).split(/[-_]/)[0]] || ['Verlängerungsfrist', 'Kündigungsfrist in Tagen', 'Vertragsversion']))
const form = useForm({ decision: '', note: '' })
const status = computed(() => ({ pending_club_review: text.value.pending, active: text.value.active, rejected: text.value.rejected, withdrawn: text.value.withdrawn, ended: text.value.ended }[props.partnership.status] || props.partnership.status))
const submit = () => form.post(route('auth.club-sponsor-partnerships.decide', [props.club.id, props.partnership.id]), { preserveScroll: true })
</script>

<template>
    <Head :title="text.title" />
    <div class="mx-auto max-w-3xl space-y-6" :dir="String(locale).startsWith('ar') ? 'rtl' : 'ltr'">
        <Link :href="route('auth.club-sponsor-partnerships.index', club.id)" class="text-sm font-semibold text-primary underline">{{ text.back }}</Link>
        <section class="rounded-2xl border border-border bg-card p-5 shadow-sm sm:p-8">
            <p class="text-sm font-semibold text-secondary">{{ club.name }}</p>
            <h1 class="mt-1 text-2xl font-bold text-primary">{{ text.title }}</h1>
            <p class="mt-3 font-semibold text-primary">{{ text.status }}: {{ status }}</p>
            <dl class="mt-6 grid gap-5 sm:grid-cols-2">
                <div><dt class="text-sm text-secondary">{{ text.from }}</dt><dd class="font-semibold text-primary">{{ partnership.sponsor?.name || text.empty }}</dd></div>
                <div><dt class="text-sm text-secondary">{{ text.period }}</dt><dd class="text-primary"><span dir="ltr" class="inline-block">{{ partnership.starts_at || text.empty }} – {{ partnership.ends_at || text.empty }}</span></dd></div>
                <div><dt class="text-sm text-secondary">{{ extra[0] }}</dt><dd class="text-primary"><bdi>{{ partnership.renewal_deadline || text.empty }}</bdi></dd></div>
                <div><dt class="text-sm text-secondary">{{ extra[1] }}</dt><dd class="text-primary">{{ partnership.renewal_notice_days ?? text.empty }}</dd></div>
                <div><dt class="text-sm text-secondary">{{ extra[2] }}</dt><dd class="text-primary">{{ partnership.contract_version || text.empty }}</dd></div>
                <div><dt class="text-sm text-secondary">{{ text.package }}</dt><dd class="text-primary">{{ partnership.package_code || text.empty }}</dd></div>
                <div><dt class="text-sm text-secondary">{{ text.rights }}</dt><dd class="text-primary">{{ partnership.rights_package?.join(', ') || text.empty }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-sm text-secondary">{{ text.terms }}</dt><dd class="whitespace-pre-wrap break-words text-primary">{{ partnership.individual_offer_terms || text.empty }}</dd></div>
                <div v-if="partnership.response_note" class="min-w-0 sm:col-span-2">
                    <dt class="text-sm text-secondary">{{ replyLabel }}</dt>
                    <dd class="whitespace-pre-wrap break-words text-primary" dir="auto">{{ partnership.response_note }}</dd>
                </div>
            </dl>
            <form v-if="partnership.status === 'pending_club_review'" class="mt-8 space-y-4 border-t border-border pt-6" @submit.prevent="submit">
                <fieldset><legend class="mb-2 font-semibold text-primary">{{ text.choose }}</legend>
                    <div class="flex flex-wrap gap-5"><label class="flex items-center gap-2"><input v-model="form.decision" type="radio" value="approve" required>{{ text.approve }}</label><label class="flex items-center gap-2"><input v-model="form.decision" type="radio" value="reject" required>{{ text.reject }}</label></div>
                </fieldset>
                <label class="block text-sm font-semibold text-primary" for="partnership-note">{{ text.note }}</label>
                <textarea id="partnership-note" v-model="form.note" maxlength="2000" class="w-full rounded-lg border border-border bg-surface p-3 text-primary" rows="3" />
                <p v-if="form.errors.decision || form.errors.note" class="text-sm text-readable-red" role="alert">{{ form.errors.decision || form.errors.note }}</p>
                <button type="submit" :disabled="form.processing || !form.decision" class="min-h-11 rounded-lg bg-buttonPrimary px-5 font-semibold text-buttonTextPrimary disabled:opacity-50">{{ form.processing ? text.saving : text.submit }}</button>
            </form>
        </section>
    </div>
</template>
