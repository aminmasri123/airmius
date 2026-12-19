<script setup>
import { Link } from '@inertiajs/vue3'
import Nav from '@/Components/Guest/Nav.vue'
import Subnav from '@/Components/Guest/Subnav.vue'
import Footer from '@/Components/Guest/Footer.vue'
import SeoHead from '@/Components/Guest/SeoHead.vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineProps({
    order: { type: Object, required: true },
    bank: { type: Object, required: true },
    epcQrPayload: { type: String, default: null },
})

const copiedKey = ref('')
const copyValue = async (key, value) => {
    if (!value || !navigator?.clipboard?.writeText) return
    try {
        await navigator.clipboard.writeText(String(value))
        copiedKey.value = key
        setTimeout(() => {
            if (copiedKey.value === key) copiedKey.value = ''
        }, 2500)
    } catch {
        // Ignore clipboard errors in restricted environments
    }
}

const { locale } = useI18n()
const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const formatMoney = (cents, currency = 'EUR') => new Intl.NumberFormat(localeCode.value, {
    style: 'currency',
    currency: currency || 'EUR',
}).format(Number(cents || 0) / 100)
</script>

<template>
    <SeoHead
        :title="$t('Überweisung')"
        :description="$t('guest.order_pages.payment_description')"
        :canonical="false"
        noindex
    />

    <div class="min-h-screen bg-bg text-primary">
        <Nav :canLogin="true" :canRegister="true" />
        <Subnav />

        <main id="main-content" class="px-4 pb-24 pt-36 md:pb-12 md:pt-44" tabindex="-1">
            <div class="mx-auto max-w-3xl space-y-6">
                <section class="surface-card p-6">
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ $t("Überweisung") }}</p>
                    <h1 class="mt-1 text-2xl font-bold text-primary">{{ order.title }}</h1>
                    <p class="mt-2 text-sm text-secondary">{{ $t("Bitte überweise den Betrag mit exakt diesem Verwendungszweck.") }}</p>
                </section>

                <section class="surface-card p-6">
                    <div class="sr-only" aria-live="polite">
                        {{ copiedKey ? $t('In die Zwischenablage kopiert') : '' }}
                    </div>
                    <dl class="grid gap-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                            <dt class="text-secondary">{{ $t("Betrag") }}</dt>
                            <dd class="flex items-center gap-2 font-semibold text-primary">
                                <span>{{ order.amount }}</span>
                                <button type="button" class="rounded border border-border px-2 py-0.5 text-xs font-medium text-secondary hover:bg-muted" @click="copyValue('amount', order.amount)">
                                    {{ copiedKey === 'amount' ? $t('Kopiert') : $t('Kopieren') }}
                                </button>
                            </dd>
                        </div>
                        <div v-if="order.pricing" class="grid gap-2 rounded-lg border border-border bg-bg p-3">
                            <div class="flex justify-between gap-4">
                                <dt class="text-secondary">{{ $t("Netto") }}</dt>
                                <dd class="font-semibold text-primary">{{ formatMoney(order.pricing.net_cents, order.pricing.currency) }}</dd>
                            </div>
                            <div class="flex justify-between gap-4">
                                <dt class="text-secondary">{{ order.pricing.tax_label }} ({{ order.pricing.tax_rate }}%)</dt>
                                <dd class="font-semibold text-primary">{{ formatMoney(order.pricing.tax_cents, order.pricing.currency) }}</dd>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                            <dt class="text-secondary">{{ $t("Verwendungszweck") }}</dt>
                            <dd class="flex items-center gap-2 font-semibold text-primary">
                                <span>{{ order.payment_reference }}</span>
                                <button type="button" class="rounded border border-border px-2 py-0.5 text-xs font-medium text-secondary hover:bg-muted" @click="copyValue('reference', order.payment_reference)">
                                    {{ copiedKey === 'reference' ? $t('Kopiert') : $t('Kopieren') }}
                                </button>
                            </dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <dt class="text-secondary">{{ $t("Fällig bis") }}</dt>
                            <dd class="font-semibold text-primary">{{ order.due_at }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <dt class="text-secondary">{{ $t("Kontoinhaber") }}</dt>
                            <dd class="font-semibold text-primary">{{ bank.bank_account_holder }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 border-b border-border pb-3">
                            <dt class="text-secondary">{{ $t("Bank") }}</dt>
                            <dd class="font-semibold text-primary">{{ bank.bank_name || '-' }}</dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                            <dt class="text-secondary">{{ $t("IBAN") }}</dt>
                            <dd class="flex items-center gap-2 font-semibold text-primary">
                                <span>{{ bank.iban }}</span>
                                <button type="button" class="rounded border border-border px-2 py-0.5 text-xs font-medium text-secondary hover:bg-muted" @click="copyValue('iban', bank.iban)">
                                    {{ copiedKey === 'iban' ? $t('Kopiert') : $t('Kopieren') }}
                                </button>
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <dt class="text-secondary">{{ $t("BIC") }}</dt>
                            <dd class="flex items-center gap-2 font-semibold text-primary">
                                <span>{{ bank.bic || '-' }}</span>
                                <button v-if="bank.bic" type="button" class="rounded border border-border px-2 py-0.5 text-xs font-medium text-secondary hover:bg-muted" @click="copyValue('bic', bank.bic)">
                                    {{ copiedKey === 'bic' ? $t('Kopiert') : $t('Kopieren') }}
                                </button>
                            </dd>
                        </div>
                    </dl>
                </section>

                <section v-if="epcQrPayload" class="surface-card p-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ $t("SEPA / GiroCode (EPC069-12)") }}</p>
                            <p class="mt-1 text-sm text-secondary">{{ $t("Nutze die SEPA-Überweisungsdaten für deine Banking-App.") }}</p>
                        </div>
                        <button type="button" class="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted" @click="copyValue('epc', epcQrPayload)">
                            {{ copiedKey === 'epc' ? $t('Kopiert') : $t('SEPA-Daten kopieren') }}
                        </button>
                    </div>
                </section>

                <Link :href="route('guest.marketplace')" class="inline-flex rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
                    {{ $t("Zurück zum Marketplace") }}
                </Link>
            </div>
        </main>

        <Footer />
    </div>
</template>
