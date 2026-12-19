<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link } from '@inertiajs/vue3'
import { ref } from 'vue'

defineOptions({ layout: AppLayout })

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
</script>

<template>
    <Head :title="$t('Überweisung')" />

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
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
                    <dt class="text-secondary">{{ $t("Kontoinhaber") }}</dt>
                    <dd class="flex items-center gap-2 font-semibold text-primary">
                        <span>{{ bank.bank_account_holder }}</span>
                        <button type="button" class="rounded border border-border px-2 py-0.5 text-xs font-medium text-secondary hover:bg-muted" @click="copyValue('holder', bank.bank_account_holder)">
                            {{ copiedKey === 'holder' ? $t('Kopiert') : $t('Kopieren') }}
                        </button>
                    </dd>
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

        <Link :href="route('auth.commerce.index')" class="inline-flex rounded-lg border border-border px-4 py-2 text-sm font-semibold text-primary hover:bg-muted">
            {{ $t("Zurück zum Marketplace") }}
        </Link>
    </div>
</template>

