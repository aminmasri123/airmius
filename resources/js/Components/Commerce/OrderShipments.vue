<script setup>
const props = defineProps({
    shipments: { type: Array, default: () => [] },
    statusLabel: { type: Function, required: true },
    orderStatus: String,
    summaryStatus: String,
})

const showStatus = status => props.orderStatus !== 'cancelled' || (status || 'open') !== 'open'
const trackingText = shipment => [shipment.shipping_carrier, shipment.tracking_number].filter(Boolean).join(' · ')
</script>

<template>
    <p v-if="summaryStatus && showStatus(summaryStatus)" class="text-xs text-secondary">Versand: {{ statusLabel(summaryStatus) }}</p>
    <ul v-if="shipments.length" class="mt-2 space-y-2 text-xs text-secondary">
        <li v-for="shipment in shipments" :key="shipment.id" class="min-w-40 [overflow-wrap:anywhere]">
            <p class="font-semibold text-primary">{{ shipment.title }}<template v-if="showStatus(shipment.shipping_status)"> · {{ statusLabel(shipment.shipping_status) }}</template></p>
            <a v-if="/^https?:\/\//i.test(shipment.tracking_url || '')" :href="shipment.tracking_url"
               class="text-readable-accent underline" target="_blank" rel="noopener noreferrer">
                {{ trackingText(shipment) || shipment.title }}
            </a>
            <span v-else>{{ trackingText(shipment) }}</span>
        </li>
    </ul>
</template>
