<script setup>
import CountrySelect from '@/Components/CountrySelect.vue'
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
defineOptions({ layout: AppLayout })
const props = defineProps({ product: Object, warehouses: Array, shipments: Array })
const shipping = useForm({ item: null, shipping_status: 'shipped', shipping_carrier: '', tracking_number: '', tracking_url: '' })
const editShipment = item => {
    shipping.clearErrors()
    shipping.item = item.id
    shipping.shipping_status = item.shipping_status === 'open' || !item.shipping_status ? 'shipped' : item.shipping_status
    shipping.shipping_carrier = item.shipping_carrier || ''
    shipping.tracking_number = item.tracking_number || ''
    shipping.tracking_url = item.tracking_url || ''
}
const ship = (item) => shipping.patch(route('auth.commerce.my-products.shipments', { product: props.product.id, item, ...(props.product.is_club_shop_product ? { club_id: props.product.club_id, club_shop: 1 } : {}) }), { onSuccess: () => shipping.reset() })
const countries = (value) => value.split(/[\s,;]+/).map(x => x.trim().toUpperCase()).filter(Boolean)
const rowFrom = (row = {}) => ({
    commerce_warehouse_id: row.commerce_warehouse_id || null,
    warehouse_name: row.warehouse?.name || '', warehouse_type: row.warehouse?.type || 'warehouse',
    country_code: row.warehouse?.country_code || row.country_code || 'DE',
    delivery: (row.warehouse?.delivery_countries || [row.country_code || 'DE']).join(', '),
    variant_key: row.variant_key || '', stock_quantity: row.stock_quantity || 0,
    reserved_quantity: row.reserved_quantity || 0, lead_time_days: row.lead_time_days ?? 2,
})
const form = useForm({
    inventories: (props.product.inventories || []).filter(x => x.is_active).map(rowFrom),
    shipping_rules: (props.product.shipping_rules || []).map(x => ({ ...x, delivery: x.countries.join(', ') })),
})
const selectWarehouse = (row) => {
    const warehouse = props.warehouses.find(x => x.id === Number(row.commerce_warehouse_id))
    if (warehouse) Object.assign(row, { warehouse_name: warehouse.name, warehouse_type: warehouse.type, country_code: warehouse.country_code, delivery: (warehouse.delivery_countries || [warehouse.country_code]).join(', ') })
}
const save = () => form.transform(data => ({
    inventories: data.inventories.map(row => ({ ...row, delivery_countries: countries(row.delivery) })),
    shipping_rules: data.shipping_rules.map(row => ({ name: row.name, amount_cents: Number(row.amount_cents), countries: countries(row.delivery) })),
})).put(route('auth.commerce.my-products.logistics.update', { product: props.product.id, ...(props.product.is_club_shop_product ? { club_id: props.product.club_id, club_shop: 1 } : {}) }))
</script>
<template>
    <Head title="Bestand und Versand" />
    <main class="mx-auto max-w-5xl space-y-6 p-4 text-primary">
        <Link :href="route('auth.commerce.index')" class="text-readable-accent">← Zurück zu meinen Produkten</Link>
        <h1 class="text-2xl font-bold">Bestand und Versand · {{ product.title }}</h1>
        <p>Bestände werden je Standort geführt. Mehrere Lieferländer greifen auf denselben Bestand zu. Standortänderungen gelten für alle Artikel dieses Standorts.</p>
        <form class="space-y-6" @submit.prevent="save">
            <section class="space-y-4 rounded-xl border border-border bg-card p-4">
                <h2 class="text-lg font-semibold">Lager und Filialen</h2>
                <fieldset v-for="(row, index) in form.inventories" :key="index" class="grid gap-3 rounded-lg border border-border p-3 sm:grid-cols-2">
                    <legend>Bestand {{ index + 1 }}</legend>
                    <label>Standort auswählen<select v-model="row.commerce_warehouse_id" class="block w-full bg-inputBg" @change="selectWarehouse(row)"><option :value="null">Neuen Standort anlegen</option><option v-for="warehouse in warehouses" :key="warehouse.id" :value="warehouse.id">{{ warehouse.name }} ({{ warehouse.country_code }})</option></select></label>
                    <label>Name<input v-model="row.warehouse_name" required maxlength="120" class="block w-full bg-inputBg"></label>
                    <label>Standorttyp<select v-model="row.warehouse_type" class="block w-full bg-inputBg"><option value="warehouse">Lager</option><option value="branch">Filiale</option></select></label>
                    <div><span>Standortland</span><CountrySelect v-model="row.country_code" label="Standortland" required /></div>
                    <label>Lieferländer (z. B. DE, FR, AT)<input v-model="row.delivery" required class="block w-full bg-inputBg"></label>
                    <label>Artikel / Variante<select v-model="row.variant_key" class="block w-full bg-inputBg"><option v-if="!product.variants?.length" value="">Gesamter Artikel</option><option v-else disabled value="">Variante auswählen</option><option v-for="variant in product.variants" :key="variant.key" :value="variant.key">{{ variant.attributes.map(x => x.value).join(' / ') }} · {{ variant.sku }}</option></select></label>
                    <label>Physischer Bestand<input v-model.number="row.stock_quantity" type="number" required :min="row.reserved_quantity" class="block w-full bg-inputBg"><span class="text-sm text-secondary">Reserviert: {{ row.reserved_quantity }} · Verfügbar: {{ Math.max(0, row.stock_quantity - row.reserved_quantity) }}</span></label>
                    <label>Lieferzeit (Tage)<input v-model.number="row.lead_time_days" type="number" min="0" max="365" class="block w-full bg-inputBg"></label>
                    <button type="button" class="text-readable-red" @click="form.inventories.splice(index, 1)">Bestandszeile entfernen</button>
                </fieldset>
                <button type="button" class="rounded border border-border px-3 py-2" @click="form.inventories.push(rowFrom())">+ Standort / Variante hinzufügen</button>
            </section>
            <section class="space-y-4 rounded-xl border border-border bg-card p-4">
                <h2 class="text-lg font-semibold">Versandpreise für diesen Artikel ({{ product.currency }})</h2>
                <p class="text-sm text-secondary">Ländergruppen wie Europa legst du mit konkreten Ländercodes fest. Kleinere Gruppen haben Vorrang. Bei eigenen Regeln sind nur die aufgeführten Länder erlaubt. Ohne Regeln gelten die Standardtarife. Der Preis gilt pro Artikelposition, unabhängig von der Stückzahl.</p>
                <div v-for="(rule, index) in form.shipping_rules" :key="index" class="grid gap-3 rounded border border-border p-3 sm:grid-cols-3">
                    <label>Name<input v-model="rule.name" required class="block w-full bg-inputBg" placeholder="Europa"></label>
                    <label>Länder<input v-model="rule.delivery" required class="block w-full bg-inputBg" placeholder="DE, FR, AT, BE"></label>
                    <label>Preis in Cent<input v-model.number="rule.amount_cents" type="number" min="0" required class="block w-full bg-inputBg"></label>
                    <button type="button" class="text-readable-red" @click="form.shipping_rules.splice(index, 1)">Regel entfernen</button>
                </div>
                <button type="button" class="rounded border border-border px-3 py-2" @click="form.shipping_rules.push({ name: '', delivery: '', amount_cents: 0 })">+ Versandregel</button>
            </section>
            <p v-for="(error, key) in form.errors" :key="key" role="alert" class="text-readable-red">{{ error }}</p>
            <p v-if="form.recentlySuccessful" role="status">Gespeichert.</p>
            <button :disabled="form.processing" class="rounded-lg bg-buttonPrimary px-5 py-3 text-buttonTextPrimary">{{ form.processing ? 'Wird gespeichert …' : 'Bestand und Versand speichern' }}</button>
        </form>
        <section class="space-y-3 rounded-xl border border-border bg-card p-4">
            <h2 class="text-lg font-semibold">Manueller Versand · bezahlte Artikel</h2>
            <p>Etikett beim Paketdienst kaufen und Versand hier erfassen. Jede Bestellposition bleibt ihrem Standort zugeordnet.</p>
            <article v-for="item in shipments" :key="item.id" class="rounded border border-border p-3">
                <p>Bestellung #{{ item.commerce_order_id }} · {{ item.quantity }} × {{ item.title }} · {{ item.shipping_status }}</p>
                <p>{{ item.recipient }} · {{ Object.values(item.shipping_address || {}).filter(Boolean).join(', ') }}</p>
                <p v-if="item.tracking_number">{{ item.shipping_carrier }} · {{ item.tracking_number }}</p>
                <button type="button" class="text-readable-accent" :disabled="shipping.processing" @click="editShipment(item)">Versand bearbeiten</button>
                <form v-if="shipping.item === item.id" class="mt-3 grid gap-3" @submit.prevent="ship(item.id)">
                    <label>Status<select v-model="shipping.shipping_status" class="block bg-inputBg"><option value="prepared" :disabled="['shipped', 'delivered'].includes(item.shipping_status)">Vorbereitet</option><option value="shipped" :disabled="item.shipping_status === 'delivered'">Versendet</option><option value="delivered">Zugestellt</option></select></label>
                    <label>Paketdienst<input v-model="shipping.shipping_carrier" required class="block w-full bg-inputBg"></label>
                    <label>Trackingnummer<input v-model="shipping.tracking_number" class="block w-full bg-inputBg"></label>
                    <label>Tracking-Link (optional)<input v-model="shipping.tracking_url" type="url" class="block w-full bg-inputBg"></label>
                    <p v-for="(error, key) in shipping.errors" :key="key" role="alert" class="text-readable-red">{{ error }}</p>
                    <button :disabled="shipping.processing" class="rounded bg-buttonPrimary p-3 text-buttonTextPrimary">Versand speichern</button>
                </form>
            </article>
            <p v-if="!shipments?.length">Keine bezahlten Lieferungen vorhanden.</p>
        </section>
    </main>
</template>
