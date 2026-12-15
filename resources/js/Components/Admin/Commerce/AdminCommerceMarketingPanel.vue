<script setup>
import AdminListControls from '@/Components/Admin/AdminListControls.vue'
import { useI18n } from 'vue-i18n'
import { nextTick, ref } from 'vue'

const { t } = useI18n()
const label = key => t('commerce.catalogReview.' + key)
const activity = value => label(value === '1' ? 'active' : 'inactive')
const addonName = ref(null)
const openAddon = async (item) => {
    props.editAddon(item)
    await nextTick()
    addonName.value?.focus()
}

const props = defineProps({
    couponForm: {
        type: Object,
        required: true,
    },
    addonForm: {
        type: Object,
        required: true,
    },
    coupons: {
        type: Array,
        default: () => [],
    },
    addons: {
        type: Array,
        default: () => [],
    },
    moneyInputAttrs: {
        type: Object,
        required: true,
    },
    formatMoney: {
        type: Function,
        required: true,
    },
    storeCoupon: {
        type: Function,
        required: true,
    },
    editingCoupon: { type: Object, default: null },
    deletingCoupon: { type: Object, required: true },
    editCoupon: { type: Function, required: true },
    cancelCouponEdit: { type: Function, required: true },
    deleteCoupon: { type: Function, required: true },
    editingAddon: { type: Object, default: null },
    editAddon: { type: Function, required: true },
    cancelAddonEdit: { type: Function, required: true },
    storeAddon: {
        type: Function,
        required: true,
    },
})

const couponCodeInput = ref(null)

const openCouponEditor = async (coupon) => {
    props.editCoupon(coupon)
    await nextTick()
    couponCodeInput.value?.focus()
}
</script>

<template>
    <section class="grid min-w-0 gap-6 xl:grid-cols-2 [&_input]:min-w-0 [&_select]:min-w-0">
        <article class="surface-card min-w-0 p-4 sm:p-5">
            <h2 class="text-lg font-semibold text-primary">{{ editingCoupon ? 'Rabattcode bearbeiten' : 'Rabattcode erstellen' }}</h2>
            <form class="mt-4 grid gap-3 md:grid-cols-2" @submit.prevent="storeCoupon">
                <input ref="couponCodeInput" v-model="couponForm.code" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="t('commerce.ui.code')">
                <input v-model="couponForm.name" class="rounded-lg border-border bg-inputBg text-sm text-primary" :placeholder="t('commerce.ui.name')">
                <select v-model="couponForm.scope" class="rounded-lg border-border bg-inputBg text-sm text-primary" :aria-label="t('auto.Gutscheinbereich')">
                    <option value="subscription">{{ t('auto.Abo') }}</option>
                    <option value="marketplace">{{ t('auto.Marketplace') }}</option>
                </select>
                <select v-model="couponForm.type" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                    <option value="percent">Prozent</option>
                    <option value="fixed">Festbetrag</option>
                </select>
                <input v-if="couponForm.type === 'percent'" v-model="couponForm.percent_off" type="number" min="1" max="100" class="rounded-lg border-border bg-inputBg text-sm text-primary" placeholder="Prozent">
                <input v-else v-model="couponForm.value_cents" v-bind="moneyInputAttrs" class="rounded-lg border-border bg-inputBg text-sm text-primary" placeholder="Betrag in EUR">
                <input v-model="couponForm.max_redemptions" type="number" min="1" class="rounded-lg border-border bg-inputBg text-sm text-primary" placeholder="Max. Nutzungen">
                <label class="grid gap-1 text-sm text-primary">
                    Gültig bis (optional)
                    <input v-model="couponForm.ends_at" type="date" class="rounded-lg border-border bg-inputBg text-sm text-primary">
                </label>
                <label class="flex items-center gap-2 text-sm text-primary">
                    <input v-model="couponForm.is_active" type="checkbox" class="rounded border-border bg-inputBg">
                    Aktiv
                </label>
                <ul v-if="couponForm.hasErrors" class="space-y-1 text-sm text-readable-red md:col-span-2" role="alert">
                    <li v-for="(error, field) in couponForm.errors" :key="field">{{ error }}</li>
                </ul>
                <div class="flex gap-2 md:col-span-2">
                    <button v-if="editingCoupon" type="button" class="rounded-lg border border-border px-4 py-2 text-sm text-primary" :disabled="couponForm.processing" @click="cancelCouponEdit">Abbrechen</button>
                    <button class="flex-1 rounded-lg bg-buttonPrimary px-4 py-2 text-sm font-semibold text-buttonTextPrimary disabled:opacity-50" :disabled="couponForm.processing || deletingCoupon.processing">Speichern</button>
                </div>
            </form>

            <AdminListControls list="coupons" tab="marketing" :status-label="activity" />
            <p v-if="!coupons.length" role="status" class="text-sm text-secondary">{{ label('empty') }}</p>
            <div class="mt-2 overflow-x-auto">
                <table class="min-w-full text-start text-sm">
                    <tbody class="divide-y divide-border">
                        <tr v-for="coupon in coupons" :key="coupon.id">
                            <td class="py-3 font-semibold text-primary">
                                {{ coupon.code }}
                                <span class="block text-xs font-normal text-secondary">
                                    {{ t(coupon.scope === 'marketplace' ? 'auto.Marketplace' : 'auto.Abo') }}
                                </span>
                            </td>
                            <td class="py-3 text-secondary">{{ coupon.type === 'percent' ? `${coupon.percent_off}%` : formatMoney(coupon.value_cents) }}</td>
                            <td class="py-3 text-secondary">{{ coupon.redeemed_count }} genutzt</td>
                            <td class="px-2 py-3 text-secondary">{{ coupon.ends_on || 'Kein Ablaufdatum' }}</td>
                            <td class="py-3 text-end" :class="coupon.is_active ? 'text-readable-emerald' : 'text-secondary'">{{ coupon.is_active ? 'Aktiv' : 'Inaktiv' }}</td>
                            <td class="py-3 ps-2">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <button type="button" class="rounded-lg border border-border px-3 py-1 text-primary" :disabled="couponForm.processing || deletingCoupon.processing" @click="openCouponEditor(coupon)">Bearbeiten</button>
                                    <button type="button" class="rounded-lg border border-error/40 px-3 py-1 text-readable-red" :disabled="couponForm.processing || deletingCoupon.processing" @click="deleteCoupon(coupon)">Löschen</button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </article>

        <article class="surface-card min-w-0 p-4 sm:p-5">
            <h2 class="text-lg font-semibold text-primary">{{ label(editingAddon ? 'editAddon' : 'createAddon') }}</h2>
            <form class="mt-4 grid gap-3 text-sm text-primary md:grid-cols-2 [&_input]:rounded-lg [&_input]:border-border [&_input]:bg-inputBg [&_label]:min-w-0" @submit.prevent="storeAddon">
                <label class="grid gap-1">{{ t('commerce.ui.name') }}
                    <input ref="addonName" v-model="addonForm.name" maxlength="255" required>
                </label>
                <label class="grid gap-1">{{ label('slug') }}
                    <input v-model="addonForm.slug" maxlength="120" dir="ltr" required>
                </label>
                <label class="grid gap-1">{{ label('monthly') }}
                    <input v-model="addonForm.monthly_price_cents" v-bind="moneyInputAttrs" pattern="[0-9]+([.,][0-9]{1,2})?" required>
                </label>
                <label class="grid gap-1">{{ label('yearly') }}
                    <input v-model="addonForm.yearly_price_cents" v-bind="moneyInputAttrs" pattern="[0-9]+([.,][0-9]{1,2})?" required>
                </label>
                <label class="grid gap-1">{{ label('target') }}
                    <input v-model="addonForm.target_actor" maxlength="30" required>
                </label>
                <label class="flex items-center gap-2">
                    <input v-model="addonForm.is_active" type="checkbox">
                    {{ label('active') }}
                </label>
                <label class="grid gap-1 md:col-span-2">{{ label('description') }}
                    <textarea v-model="addonForm.description" maxlength="2000" rows="3" class="min-w-0 rounded-lg border-border bg-inputBg"></textarea>
                </label>
                <p v-for="(error, field) in addonForm.errors" :key="field" role="alert" class="text-readable-red md:col-span-2">{{ error }}</p>
                <div class="flex flex-wrap gap-2 md:col-span-2">
                    <button v-if="editingAddon" type="button" class="rounded-lg border border-border px-3 py-2" :disabled="addonForm.processing" @click="cancelAddonEdit">{{ label('cancel') }}</button>
                    <button type="submit" class="flex-1 rounded-lg bg-buttonPrimary px-4 py-2 text-buttonTextPrimary" :disabled="addonForm.processing">{{ label('save') }}</button>
                </div>
            </form>
            <AdminListControls list="addons" tab="marketing" :status-label="activity" />
            <p v-if="!addons.length" role="status" class="text-sm text-secondary">{{ label('empty') }}</p>
            <div class="mt-2 grid gap-3">
                <div v-for="addon in addons" :key="addon.id" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border p-3 [overflow-wrap:anywhere]">
                    <div class="min-w-0">
                        <p class="font-semibold text-primary">{{ addon.name }} · {{ label(addon.is_active ? 'active' : 'inactive') }}</p>
                        <p class="text-sm text-secondary">{{ label('monthly') }} · {{ formatMoney(addon.monthly_price_cents) }}</p>
                        <p class="text-sm text-secondary">{{ label('purchases') }} · {{ addon.purchases_count }}</p>
                    </div>
                    <button type="button" class="rounded-lg border border-border px-3 py-2 text-sm text-primary" :disabled="addonForm.processing" @click="openAddon(addon)">{{ label('edit') }}</button>
                </div>
            </div>
        </article>
    </section>
</template>
