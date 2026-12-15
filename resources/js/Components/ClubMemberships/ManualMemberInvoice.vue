<script setup>
import labels from '@/i18n/manualMemberInvoice.json'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

defineProps({ invoiceForm: { type: Object, required: true }, today: { type: String, required: true } })
defineEmits(['create'])
const { locale } = useI18n()
const copy = computed(() => labels[locale.value] || labels.en)
const field = 'mt-1 block min-w-0 w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-sm font-normal text-primary'
</script>

<template>
    <form class="mt-4 grid min-w-0 grid-cols-1 gap-3 rounded-lg border border-border bg-bg p-4 text-sm font-semibold text-primary sm:grid-cols-2" @submit.prevent="$emit('create')">
        <label class="min-w-0">
            {{ copy.title }}
            <input v-model="invoiceForm.title" :aria-label="copy.title" :class="field" maxlength="255" required>
        </label>
        <label class="min-w-0">
            {{ copy.amount }}
            <input v-model="invoiceForm.amount" type="number" :min="invoiceForm.waived ? '0' : '0.01'" max="999999.99" step="0.01" :aria-label="copy.amount" :class="field" required>
        </label>
        <label class="min-w-0">
            {{ copy.start }}
            <input v-model="invoiceForm.billing_period_start" type="date" :aria-label="copy.start" :class="field">
        </label>
        <label class="min-w-0">
            {{ copy.end }}
            <input v-model="invoiceForm.billing_period_end" type="date" :min="invoiceForm.billing_period_start" :aria-label="copy.end" :class="field">
        </label>
        <label class="min-w-0">
            {{ copy.due }}
            <input v-model="invoiceForm.due_date" type="date" :aria-label="copy.due" :class="field" required>
        </label>
        <label class="min-w-0">
            {{ copy.description }}
            <textarea v-model="invoiceForm.description" rows="2" :aria-label="copy.description" :class="field" maxlength="2000"></textarea>
        </label>
        <label class="flex items-start gap-3 rounded-lg border border-border p-3 sm:col-span-2" :class="{ 'opacity-60': invoiceForm.mark_paid }">
            <input v-model="invoiceForm.waived" type="checkbox" class="mt-1 rounded" :disabled="invoiceForm.mark_paid">
            <span>{{ copy.waive }}
                <span class="block text-xs font-normal text-secondary">{{ copy.waiveHint }}</span>
            </span>
        </label>
        <label v-if="invoiceForm.waived" class="min-w-0 sm:col-span-2">
            {{ copy.reason }}
            <input v-model="invoiceForm.waiver_reason" :class="field" maxlength="500">
        </label>
        <label class="flex items-start gap-3 rounded-lg border p-3 sm:col-span-2" :class="[invoiceForm.mark_paid ? 'border-air-green bg-air-green/10' : 'border-border', { 'opacity-60': invoiceForm.waived }]">
            <input v-model="invoiceForm.mark_paid" type="checkbox" class="mt-1 rounded" :disabled="invoiceForm.waived">
            <span>{{ copy.paid }}
                <span class="block text-xs font-normal text-secondary">{{ copy.hint }}</span>
            </span>
        </label>
        <template v-if="invoiceForm.mark_paid">
            <label class="min-w-0">
                {{ copy.method }}
                <select v-model="invoiceForm.payment_method" :class="field" required>
                    <option v-for="method in ['cash','bank_transfer','sepa_debit']" :key="method" :value="method">{{ copy[method] }}</option>
                </select>
            </label>
            <label class="min-w-0">
                {{ copy.paidOn }}
                <input v-model="invoiceForm.paid_at" type="date" :max="today" :class="field" required>
            </label>
            <label class="min-w-0">
                {{ copy.reference }}
                <input v-model="invoiceForm.payment_reference" :class="field" maxlength="255">
            </label>
            <label class="min-w-0">
                {{ copy.note }}
                <input v-model="invoiceForm.payment_notes" :class="field" maxlength="2000">
            </label>
        </template>
        <p v-if="Object.keys(invoiceForm.errors).length" class="text-readable-red sm:col-span-2" role="alert">{{ Object.values(invoiceForm.errors)[0] }}</p>
        <div class="sm:col-span-2 sm:text-end">
            <button type="submit" class="rounded-lg bg-buttonPrimary px-5 py-3 text-buttonTextPrimary disabled:cursor-wait disabled:opacity-60" :disabled="invoiceForm.processing">
                {{ invoiceForm.processing ? copy.saving : copy.submit }}
            </button>
        </div>
    </form>
</template>
