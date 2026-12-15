<script setup>
import AdminListControls from '@/Components/Admin/AdminListControls.vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const { locale } = useI18n()
const copy = computed(() => ({
    de: { stock: 'Bestand', unlimited: 'unbegrenzt', low: 'Niedriger Bestand', available: 'Verfügbar' },
    en: { stock: 'Stock', unlimited: 'unlimited', low: 'Low stock', available: 'Available' },
    fr: { stock: 'Stock', unlimited: 'illimité', low: 'Stock faible', available: 'Disponible' },
    ar: { stock: 'المخزون', unlimited: 'غير محدود', low: 'مخزون منخفض', available: 'المتاح' },
})[locale.value.split('-')[0]] || { stock: 'Stock', unlimited: 'unlimited', low: 'Low stock', available: 'Available' })
defineProps({
    sellerReports: { type: Array, default: () => [] },
    auditLogs: { type: Array, default: () => [] },
    formatMoney: { type: Function, required: true },
})
</script>

<template>
    <section class="grid min-w-0 grid-cols-1 gap-6 xl:grid-cols-2">
        <article class="surface-card min-w-0 overflow-hidden">
            <div class="border-b border-border p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">Verkäufer</p>
                <h2 class="mt-1 text-lg font-semibold text-primary">Bestand und Angebote</h2>
                <AdminListControls list="seller_reports" tab="reports" />
            </div>
            <div class="divide-y divide-border">
                <div v-for="report in sellerReports" :key="report.product_id" class="flex min-w-0 flex-wrap items-center justify-between gap-3 p-4 [overflow-wrap:anywhere]">
                    <div class="min-w-0 flex-1 basis-44">
                        <p class="font-semibold text-primary">{{ report.title }}</p>
                        <p class="text-xs text-secondary">{{ report.seller || 'Airmius' }} - {{ report.status }}</p>
                    </div>
                    <span :class="['rounded-full px-2 py-1 text-xs font-semibold', report.low_stock ? 'bg-warning/10 text-readable-amber' : 'bg-muted text-secondary']">
                        {{ copy.stock }} {{ report.manages_stock ? report.stock_quantity : copy.unlimited }}
                        <span v-if="report.low_stock"> · {{ copy.low }}</span>
                    </span>
                    <div v-if="report.inventories?.length" class="flex min-w-0 basis-full flex-wrap gap-1">
                        <span v-for="(inventory, index) in report.inventories" :key="index" class="min-w-0 rounded-lg border border-border px-2 py-1 text-xs font-semibold text-secondary">
                            <bdi v-if="inventory.warehouse_name">{{ inventory.warehouse_name }} · </bdi>
                            {{ inventory.country_code }} · {{ copy.available }} {{ inventory.available_quantity }}
                        </span>
                    </div>
                </div>
                <p v-if="!sellerReports.length" class="p-5 text-sm text-secondary">Noch keine Verkäuferdaten.</p>
            </div>
        </article>

        <article class="surface-card overflow-hidden">
            <div class="border-b border-border p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">Audit</p>
                <h2 class="mt-1 text-lg font-semibold text-primary">Commerce-Audit-Log</h2>
                <AdminListControls list="audit_logs" tab="reports" />
            </div>
            <div class="divide-y divide-border">
                <div v-for="entry in auditLogs" :key="entry.id" class="min-w-0 p-4 [overflow-wrap:anywhere]">
                    <p class="font-semibold text-primary">{{ entry.action }}</p>
                    <p v-if="['payout.requested', 'payout.prepared', 'payout.paid'].includes(entry.action)" class="break-words text-sm text-primary">
                        <bdi>{{ entry.after?.reference || '#' + entry.auditable_id }}</bdi>
                        <span v-if="entry.after?.amount_cents != null"> · {{ formatMoney(entry.after.amount_cents, entry.after.currency) }}</span>
                    </p>
                    <p class="text-xs text-secondary">{{ entry.user?.email || 'System' }} - {{ entry.created_at }}</p>
                    <p v-if="entry.note" class="mt-1 text-xs text-secondary">{{ entry.note }}</p>
                </div>
                <p v-if="!auditLogs.length" class="p-5 text-sm text-secondary">Noch keine Audit-Einträge.</p>
            </div>
        </article>
    </section>
</template>

