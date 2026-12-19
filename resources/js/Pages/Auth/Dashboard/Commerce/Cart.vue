<script setup>
import { computed, ref, watch } from 'vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import Subnav from '@/Components/Guest/Subnav.vue'
import Footer from '@/Components/Guest/Footer.vue'
import SeoHead from '@/Components/Guest/SeoHead.vue'
import { useI18n } from 'vue-i18n'
import { useDraftLeave } from '@/composables/useDraftLeave'
import checkoutCopy from '@/Components/Commerce/marketplaceCheckoutCopy.json'
import {
    applyCheckoutValidationErrors,
    checkoutFallback,
    checkoutRedirectUrl,
    createCheckoutRequestId,
    hasKnownCheckoutResponse,
    postIdempotentCheckout,
} from '@/composables/useIdempotentCheckout'

const props = defineProps({
    authUser: { type: Object, default: null },
    cart: { type: Object, default: () => ({ items: [], summary: {} }) },
    pricingCountries: { type: Array, default: () => [] },
    checkoutAddress: { type: Object, default: () => ({}) },
    profileAddress: { type: Object, default: null },
    shippingAddresses: { type: Array, default: () => [] },
    marketplaceVisuals: { type: Object, default: () => ({}) },
})

const { t, locale } = useI18n()
const couponLabels = computed(() => checkoutCopy[locale.value.split('-')[0]] || checkoutCopy.de)
const localeCode = computed(() => ({ ar: 'ar-EG', fr: 'fr-FR', en: 'en-US', de: 'de-DE' })[locale.value] || 'de-DE')
const initialAddress = props.profileAddress || props.shippingAddresses[0] || props.checkoutAddress || {}
const cartCheckoutForm = useForm({
    provider: 'bank_transfer',
    accepted_terms: false,
    shipping_country: initialAddress.country || 'DE',
    shipping_state: initialAddress.state || '',
    shipping_postal_code: initialAddress.postal_code || '',
    shipping_city: initialAddress.city || '',
    shipping_street: initialAddress.street || '',
    shipping_house_number: initialAddress.house_number || '',
    save_shipping_address: false,
    shipping_address_label: '',
    customer_type: 'consumer',
    customer_company: '',
    customer_vat_id: '',
})

const addressChoice = ref(props.profileAddress ? 'profile' : (props.shippingAddresses[0] ? `saved:${props.shippingAddresses[0].id}` : 'new'))
const checkoutError = ref('')
const checkoutProcessing = ref(false)
const checkoutRequestId = ref(createCheckoutRequestId('commerce-cart'))
const localCart = ref({
    ...props.cart,
    items: [...(props.cart?.items || [])],
    summary: { ...(props.cart?.summary || {}) },
})
const cartAction = ref(null)
const cartFeedback = ref(null)
const quoteRefreshing = ref(false)
const coupon = ref(props.cart?.summary?.coupon_code || '')
const checkoutBusy = computed(() => checkoutProcessing.value || quoteRefreshing.value || Boolean(cartAction.value))
const redirecting = ref(false)
const initialCheckout = cartCheckoutForm.data()
useDraftLeave(() => !redirecting.value && (
    coupon.value !== (props.cart?.summary?.coupon_code || '')
    || Object.keys(initialCheckout).some(key => cartCheckoutForm[key] !== initialCheckout[key])
), locale)
const couponChanged = computed(() => coupon.value.trim().toUpperCase() !== (localCart.value.summary?.coupon_code || ''))
watch(coupon, () => { cartCheckoutForm.accepted_terms = false })
watch(() => localCart.value.quote_token, () => { cartCheckoutForm.accepted_terms = false })
const cartItems = computed(() => localCart.value?.items || [])
const distinctProviderCount = computed(() => {
    const ids = new Set(
        cartItems.value
            .map(item => item.product?.provider_profile_id ?? item.product?.seller_id ?? item.product?.club_id ?? null)
            .filter(Boolean),
    )
    return ids.size
})
const unavailableItems = computed(() => cartItems.value.filter(item => item.available === false))
const cartItemCount = computed(() => cartItems.value.length)
const savedAddressOptions = computed(() => props.shippingAddresses || [])
const sideBannerUrl = computed(() => props.marketplaceVisuals.side_banner || '/images/marketplace/airmius-marketplace-side-banner.png')
const sideBannerDimensions = computed(() => props.marketplaceVisuals.dimensions?.side_banner || { width: 192, height: 1080 })
const sideBannerStyle = computed(() => ({
    backgroundImage: `linear-gradient(180deg, rgba(5, 11, 22, 0.28), rgba(5, 11, 22, 0.45)), url("${sideBannerUrl.value}")`,
    width: `${Math.max(148, Math.min(192, Number(sideBannerDimensions.value.width || 192)))}px`,
}))

const formatMoney = (cents, currency = 'EUR') => new Intl.NumberFormat(localeCode.value, {
    style: 'currency',
    currency: currency || 'EUR',
}).format(Number(cents || 0) / 100)

const applyAddress = (address) => {
    if (!address) {
        return
    }

    cartCheckoutForm.shipping_country = address.country || 'DE'
    cartCheckoutForm.shipping_state = address.state || ''
    cartCheckoutForm.shipping_postal_code = address.postal_code || ''
    cartCheckoutForm.shipping_city = address.city || ''
    cartCheckoutForm.shipping_street = address.street || ''
    cartCheckoutForm.shipping_house_number = address.house_number || ''
}

watch(addressChoice, (choice) => {
    if (choice === 'profile') {
        applyAddress(props.profileAddress)
        refreshQuote()
        return
    }

    if (choice.startsWith('saved:')) {
        applyAddress(savedAddressOptions.value.find((address) => String(address.id) === choice.slice(6)))
        refreshQuote()
        return
    }

    cartCheckoutForm.save_shipping_address = false
})

const refreshQuote = async () => {
    if (quoteRefreshing.value || checkoutProcessing.value) return

    quoteRefreshing.value = true
    cartFeedback.value = null
    try {
        const response = await window.axios.get(route('auth.commerce.cart.index'), {
            headers: { Accept: 'application/json' },
            params: {
                coupon_code: coupon.value.trim() || undefined,
                shipping_country: cartCheckoutForm.shipping_country,
                shipping_state: cartCheckoutForm.shipping_state,
                shipping_postal_code: cartCheckoutForm.shipping_postal_code,
                shipping_city: cartCheckoutForm.shipping_city,
                customer_type: cartCheckoutForm.customer_type,
                customer_company: cartCheckoutForm.customer_company,
                customer_vat_id: cartCheckoutForm.customer_vat_id,
            },
        })
        const nextCart = response.data?.data?.cart
        if (nextCart) {
            localCart.value = nextCart
            checkoutError.value = ''
        }
    } catch (error) {
        cartFeedback.value = {
            type: 'error',
            message: error.response?.data?.message || Object.values(error.response?.data?.errors || {}).flat().find(Boolean) || t('Preis konnte nicht aktualisiert werden.'),
        }
    } finally {
        quoteRefreshing.value = false
    }
}

const updateCartItem = async (item, quantity) => {
    const stock = Number(item.product?.stock_quantity ?? Infinity)
    const nextQuantity = Math.min(Math.max(1, Number(quantity || 1)), stock)
    if (checkoutBusy.value) return
    cartAction.value = `update:${item.id}`
    cartFeedback.value = null
    try {
        const response = await window.axios.put(route('auth.commerce.cart.items.update', item.id), { quantity: nextQuantity }, { headers: { Accept: 'application/json' } })
        localCart.value = response.data?.data || localCart.value
        cartFeedback.value = { type: 'success', message: response.data?.message }
        if (coupon.value.trim()) await refreshQuote()
    } catch (error) {
        cartFeedback.value = { type: 'error', message: error.response?.data?.message || Object.values(error.response?.data?.errors || {}).flat().find(Boolean) || t('Menge konnte nicht aktualisiert werden.') }
    } finally {
        cartAction.value = null
    }
}

const removeCartItem = async (item) => {
    if (checkoutBusy.value) return
    cartAction.value = `remove:${item.id}`
    cartFeedback.value = null
    try {
        const response = await window.axios.delete(route('auth.commerce.cart.items.destroy', item.id), { headers: { Accept: 'application/json' } })
        localCart.value = response.data?.data || localCart.value
        cartFeedback.value = { type: 'success', message: response.data?.message }
        if (coupon.value.trim() && localCart.value.items?.length) await refreshQuote()
    } catch (error) {
        cartFeedback.value = { type: 'error', message: error.response?.data?.message || t('Artikel konnte nicht entfernt werden.') }
    } finally {
        cartAction.value = null
    }
}

const checkoutCart = async () => {
    if (checkoutBusy.value || unavailableItems.value.length || couponChanged.value) return

    checkoutError.value = ''
    cartFeedback.value = null

    if (!cartCheckoutForm.accepted_terms) {
        checkoutError.value = t('Bitte akzeptiere AGB und Widerrufshinweise, bevor du die Bestellung abschickst.')
        cartCheckoutForm.setError('accepted_terms', checkoutError.value)
        return
    }

    checkoutProcessing.value = true
    cartCheckoutForm.clearErrors()

    try {
        const response = await postIdempotentCheckout(
            route('auth.commerce.cart.checkout'),
            { ...cartCheckoutForm.data(), quote_token: localCart.value.quote_token, coupon_code: localCart.value.summary?.coupon_code || undefined },
            checkoutRequestId.value,
        )
        const redirectUrl = checkoutRedirectUrl(response)

        if (redirectUrl) {
            redirecting.value = true
            window.location.assign(redirectUrl)
            return
        }

        checkoutError.value = checkoutFallback(locale.value, 'missing_redirect')
    } catch (error) {
        redirecting.value = false
        const updated = error.response?.data?.cart
        if (updated?.quote_token && error.response?.data?.errors?.quote_token) {
            localCart.value = updated
            cartCheckoutForm.accepted_terms = false
        }
        checkoutError.value = applyCheckoutValidationErrors(cartCheckoutForm, error)
            || checkoutFallback(locale.value, 'start_failed')

        if (hasKnownCheckoutResponse(error) && error.response.status === 422) {
            checkoutRequestId.value = createCheckoutRequestId('commerce-cart')
        }
    } finally {
        checkoutProcessing.value = false
    }
}
</script>

<template>
    <Head :title="$t('Warenkorb')" />
    <SeoHead :title="$t('Airmius Warenkorb')" :description="$t('Deine ausgewählten Marketplace-Produkte im Airmius Warenkorb.')" />

    <div class="min-h-screen bg-bg text-primary">
        <Subnav vertical />

        <aside
            class="pointer-events-none fixed left-0 top-0 z-0 hidden h-screen w-[16vw] min-w-[13rem] max-w-[18rem] overflow-hidden bg-buttonPrimary/20 bg-cover bg-center xl:block"
            :style="sideBannerStyle"
        >
            <div class="absolute inset-0 bg-buttonPrimary/10"></div>
            <div class="absolute inset-x-4 top-72 text-center text-buttonTextPrimary drop-shadow">
                <p class="font-heading text-3xl font-900 leading-none">{{ $t("AIRMIUS") }}</p>
                <p class="mt-2 text-sm font-black uppercase tracking-wide">{{ $t("Warenkorb") }}</p>
            </div>
        </aside>

        <aside
            class="pointer-events-none fixed right-0 top-0 z-0 hidden h-screen w-[16vw] min-w-[13rem] max-w-[18rem] scale-x-[-1] overflow-hidden bg-buttonPrimary/20 bg-cover bg-center xl:block"
            :style="sideBannerStyle"
        >
            <div class="absolute inset-0 bg-buttonPrimary/10"></div>
            <div class="absolute inset-x-4 top-72 text-center text-buttonTextPrimary drop-shadow">
                <p class="scale-x-[-1] font-heading text-3xl font-900 leading-none">{{ $t("AIRMIUS") }}</p>
                <p class="mt-2 scale-x-[-1] text-sm font-black uppercase tracking-wide">{{ $t("Marketplace") }}</p>
            </div>
        </aside>

        <main class="relative z-10 pb-24 pt-0 md:pb-14 xl:mx-[16vw]">
            <section class="border-b border-border bg-bg px-4 py-3 shadow-sm">
                <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 overflow-hidden rounded-lg border border-border bg-card px-5 py-3 text-primary shadow-sm">
                    <Link :href="route('guest.marketplace')" class="flex min-w-0 items-center gap-3">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-buttonPrimary text-buttonTextPrimary">
                            <i class="las la-running text-2xl"></i>
                        </div>
                        <div class="min-w-0">
                            <p class="font-heading text-lg font-900 leading-tight sm:text-2xl">{{ $t("AIRMIUS Marketplace") }}</p>
                            <p class="truncate text-xs font-semibold text-secondary sm:text-sm">
                                {{ $t("Zurück zu Sport Deals, Kursen, Camps und Services") }}
                            </p>
                        </div>
                    </Link>
                    <Link
                        :href="route('auth.commerce.cart.index')"
                        class="relative inline-flex h-11 w-11 items-center justify-center rounded-full bg-buttonPrimary text-buttonTextPrimary"
                        :aria-label="$t('Warenkorb')"
                        :title="$t('Warenkorb')"
                    >
                        <i class="las la-shopping-cart text-2xl"></i>
                        <span
                            v-if="cartItemCount"
                            class="absolute -right-1 -top-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-error px-1 text-[11px] font-black leading-none text-white ring-2 ring-card"
                        >
                            {{ cartItemCount }}
                        </span>
                    </Link>
                </div>
            </section>

            <section class="mx-auto max-w-7xl px-4 py-5">
                <div class="rounded bg-card p-5 shadow-sm">
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ $t("Marketplace") }}</p>
                    <div class="mt-1 flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                        <div>
                            <h1 class="font-heading text-3xl font-900 text-primary">{{ $t("Warenkorb") }}</h1>
                            <p class="mt-2 max-w-2xl text-sm text-secondary">
                                {{ $t("Nur die Produkte, die du in den Einkaufswagen gelegt hast, werden hier angezeigt.") }}
                            </p>
                        </div>
                        <Link :href="route('guest.marketplace')" class="inline-flex w-fit rounded bg-buttonPrimary px-4 py-3 text-sm font-black text-buttonTextPrimary">
                            {{ $t("Weiter einkaufen") }}
                        </Link>
                    </div>
                </div>
            </section>

            <section v-if="cartItems.length" class="mx-auto grid max-w-7xl gap-5 px-4 xl:grid-cols-[minmax(0,1fr)_24rem]">
                <div class="overflow-hidden rounded bg-card shadow-sm">
                    <div class="border-b border-border p-5">
                        <h2 class="text-lg font-black text-primary">{{ $t("Ausgewählte Artikel") }}</h2>
                        <p class="mt-1 text-sm text-secondary">{{ $t('{count} Artikel im Warenkorb', { count: cartItemCount }) }}</p>
                    </div>

                    <div class="divide-y divide-border">
                        <article v-for="item in unavailableItems" :key="item.id" class="flex flex-wrap items-center justify-between gap-3 p-5">
                            <p role="alert" class="break-words font-bold text-readable-red">
                                {{ item.product?.title || $t('Produkt') }} × {{ item.quantity }} · {{ $t('recruiting_pipeline.not_available') }}
                            </p>
                            <button type="button" class="rounded border border-error/40 px-3 py-2 font-bold text-readable-red" :disabled="checkoutBusy" @click="removeCartItem(item)">
                                {{ $t('Entfernen') }}
                            </button>
                        </article>
                        <article v-for="item in cartItems.filter(row => row.available !== false)" :key="item.id" class="grid gap-4 p-5 md:grid-cols-[6rem_minmax(0,1fr)_8rem_auto] md:items-center">
                            <Link :href="item.product?.show_url || route('auth.commerce.products.show', item.product?.id)" class="block overflow-hidden rounded border border-border bg-inputBg">
                                <img v-if="item.product?.image_url" :src="item.product.image_url" :alt="item.product.title" width="192" height="192" loading="lazy" decoding="async" class="aspect-square h-full w-full object-cover">
                                <div v-else class="flex aspect-square items-center justify-center">
                                    <i class="las la-store text-4xl text-readable-accent"></i>
                                </div>
                            </Link>

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full bg-muted px-2.5 py-1 text-xs font-bold uppercase text-secondary">{{ item.product?.category || $t('Produkt') }}</span>
                                    <span v-if="item.product?.sku" class="text-xs text-secondary">{{ $t('Art.-Nr.') }} {{ item.product.sku }}</span>
                                </div>
                                <Link :href="item.product?.show_url || route('auth.commerce.products.show', item.product?.id)" class="mt-2 block break-words text-base font-black text-primary hover:text-readable-accent">
                                    {{ item.product?.title }}
                                </Link>
                                <p class="mt-1 line-clamp-2 text-sm text-secondary">{{ item.product?.description }}</p>
                                <p v-if="item.product?.stock_quantity != null" class="mt-2 text-xs font-bold text-readable-emerald">{{ $t('Verfügbar:') }} {{ item.product?.stock_quantity }} {{ $t('Stück') }}</p>
                            </div>

                            <div>
                                <label class="text-xs font-bold uppercase text-secondary">{{ $t("Menge") }}</label>
                                <input
                                    :value="item.quantity"
                                    type="number"
                                    min="1"
                                    :max="item.product?.stock_quantity ?? undefined"
                                    class="mt-1 w-full rounded border-border bg-inputBg text-sm font-black text-primary"
                                    :disabled="checkoutBusy"
                                    @change="updateCartItem(item, Number($event.target.value || 1))"
                                >
                            </div>

                            <div class="flex items-center justify-between gap-3 md:block md:text-right">
                                <p class="text-lg font-black text-primary">{{ formatMoney(item.line_total_cents, item.product?.currency || localCart.summary?.currency || 'EUR') }}</p>
                                <button class="mt-0 rounded border border-error/40 px-3 py-2 text-xs font-bold text-readable-red hover:bg-error/10 disabled:opacity-50 md:mt-3" :disabled="checkoutBusy" :aria-busy="cartAction === `remove:${item.id}`" @click="removeCartItem(item)">
                                    {{ cartAction === `remove:${item.id}` ? $t('Wird entfernt...') : $t("Entfernen") }}
                                </button>
                            </div>
                        </article>
                    </div>
                </div>

                <form class="h-fit rounded bg-card p-5 shadow-sm" @submit.prevent="checkoutCart">
                    <fieldset class="min-w-0" :disabled="checkoutBusy" :aria-busy="checkoutBusy">
                    <h2 class="text-lg font-black text-primary">{{ $t("Bestellung") }}</h2>
                    <p v-if="distinctProviderCount > 1" class="mt-3 rounded-lg border border-border bg-bg px-3 py-2 text-xs text-secondary" role="note">
                        {{ $t('Dein Warenkorb enthält Artikel von mehreren Anbietern. Versandkosten, Steuern und Lieferungen werden je Anbieter transparent berechnet.') }}
                    </p>
                    <label class="mt-4 block text-sm font-semibold text-primary" for="market-coupon">{{ couponLabels.coupon }}</label>
                    <div class="mt-1 flex flex-wrap gap-2">
                        <input id="market-coupon" v-model="coupon" maxlength="80" autocomplete="off"
                            class="min-w-0 flex-1 rounded border-border bg-inputBg text-sm text-primary"
                            :disabled="checkoutProcessing || quoteRefreshing || Boolean(cartAction)" @keydown.enter.prevent="refreshQuote">
                        <button type="button" class="rounded border border-border px-3 py-2 text-sm text-primary"
                            :disabled="checkoutProcessing || quoteRefreshing || Boolean(cartAction)" @click="refreshQuote">{{ couponLabels.apply }}</button>
                    </div>
                    <p v-if="couponChanged" class="mt-1 text-sm text-secondary">{{ couponLabels.review }}</p>
                    <div class="mt-4 space-y-3 rounded border border-border bg-bg p-4 text-sm">
                        <div v-if="localCart.summary?.discount_cents" class="flex flex-wrap justify-between gap-2 text-readable-emerald">
                            <span>{{ couponLabels.discount }} · {{ localCart.summary.coupon_code }}</span>
                            <span>{{ formatMoney(localCart.summary.discount_cents, localCart.summary.currency) }}</span>
                        </div>
                        <div class="flex justify-between gap-4 text-secondary">
                            <span>{{ $t("Warenwert") }}</span>
                            <span class="font-bold text-primary">{{ formatMoney(localCart.summary?.item_gross_cents, localCart.summary?.currency) }}</span>
                        </div>
                        <div class="flex justify-between gap-4 text-secondary">
                            <span>{{ $t("Versand") }}</span>
                            <span class="font-bold text-primary">{{ formatMoney(localCart.summary?.shipping_cents, localCart.summary?.currency) }}</span>
                        </div>
                        <div class="flex justify-between gap-4 text-secondary">
                            <span>{{ $t("Steuer") }}</span>
                            <span class="font-bold text-primary">{{ formatMoney(localCart.summary?.tax_cents, localCart.summary?.currency) }}</span>
                        </div>
                        <div class="border-t border-border pt-3">
                            <div class="flex justify-between gap-4 text-base font-black text-primary">
                                <span>{{ $t("Gesamt") }}</span>
                                <span>{{ formatMoney(localCart.summary?.amount_cents, localCart.summary?.currency) }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 grid gap-3">
                        <select v-model="cartCheckoutForm.shipping_country" class="rounded border-border bg-inputBg text-sm text-primary" :disabled="quoteRefreshing" @change="refreshQuote">
                            <option v-for="country in pricingCountries" :key="country.country" :value="country.country">{{ country.label }}</option>
                        </select>
                        <select v-model="cartCheckoutForm.provider" class="rounded border-border bg-inputBg text-sm text-primary">
                            <option value="bank_transfer">{{ $t("Überweisung") }}</option>
                            <option value="stripe">{{ $t("Stripe") }}</option>
                            <option value="paypal">{{ $t("PayPal") }}</option>
                        </select>
                        <select v-model="cartCheckoutForm.customer_type" class="rounded border-border bg-inputBg text-sm text-primary" :disabled="quoteRefreshing" @change="refreshQuote">
                            <option value="consumer">{{ $t("Privatkunde") }}</option>
                            <option value="business">{{ $t("Firma / Verein") }}</option>
                        </select>
                        <input v-if="cartCheckoutForm.customer_type === 'business'" v-model="cartCheckoutForm.customer_vat_id" class="rounded border-border bg-inputBg text-sm uppercase text-primary" :placeholder="$t('USt-IdNr.')">
                        <input v-if="cartCheckoutForm.customer_type === 'business'" v-model="cartCheckoutForm.customer_company" class="rounded border-border bg-inputBg text-sm text-primary" :placeholder="$t('Firma / Verein')">
                        <button type="button" class="inline-flex items-center justify-center gap-2 rounded border border-border bg-bg px-4 py-2.5 text-sm font-black text-primary hover:border-buttonPrimary disabled:opacity-50" :disabled="quoteRefreshing" @click="refreshQuote">
                            <i class="las" :class="quoteRefreshing ? 'la-spinner la-spin' : 'la-calculator'"></i>
                            {{ quoteRefreshing ? $t('Preis wird aktualisiert...') : $t('Preis aktualisieren') }}
                        </button>
                        <div class="rounded border border-border bg-bg p-3">
                            <label class="text-xs font-bold uppercase text-secondary">{{ $t("Adresse") }}</label>
                            <select v-model="addressChoice" class="mt-2 w-full rounded border-border bg-inputBg text-sm text-primary">
                                <option v-if="profileAddress" value="profile">
                                    {{ $t('Meine Adresse') }}{{ profileAddress.summary ? ` - ${profileAddress.summary}` : '' }}
                                </option>
                                <option v-for="address in savedAddressOptions" :key="address.id" :value="`saved:${address.id}`">
                                    {{ address.label }}{{ address.summary ? ` - ${address.summary}` : '' }}
                                </option>
                                <option value="new">{{ $t("Neue Lieferadresse") }}</option>
                            </select>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-[1fr_6rem]">
                            <input v-model="cartCheckoutForm.shipping_street" class="rounded border-border bg-inputBg text-sm text-primary" :placeholder="$t('Straße')">
                            <input v-model="cartCheckoutForm.shipping_house_number" class="rounded border-border bg-inputBg text-sm text-primary" :placeholder="$t('Nr.')">
                        </div>
                        <div class="grid gap-3 sm:grid-cols-[8rem_1fr]">
                            <input v-model="cartCheckoutForm.shipping_postal_code" class="rounded border-border bg-inputBg text-sm text-primary" :placeholder="$t('PLZ')">
                            <input v-model="cartCheckoutForm.shipping_city" class="rounded border-border bg-inputBg text-sm text-primary" :placeholder="$t('Ort')">
                        </div>
                        <label class="flex items-start gap-3 rounded border border-border bg-bg p-3 text-sm text-secondary">
                            <input v-model="cartCheckoutForm.save_shipping_address" type="checkbox" class="mt-1 rounded border-border bg-inputBg">
                            <span>{{ $t("Diese Lieferadresse speichern") }}</span>
                        </label>
                        <input
                            v-if="cartCheckoutForm.save_shipping_address"
                            v-model="cartCheckoutForm.shipping_address_label"
                            class="rounded border-border bg-inputBg text-sm text-primary"
                            :placeholder="$t('Name der Lieferadresse, z. B. Zuhause')"
                        >
                    </div>

                    <label class="mt-4 flex items-start gap-3 rounded border border-border bg-bg p-3 text-sm text-secondary">
                        <input v-model="cartCheckoutForm.accepted_terms" type="checkbox" class="mt-1 rounded border-border bg-inputBg">
                        <span>
                            {{ $t("Ich akzeptiere") }}
                            <Link :href="route('terms.show')" target="_blank" rel="noopener noreferrer" class="font-semibold text-readable-accent underline underline-offset-2" @click.stop>{{ $t("AGB") }}</Link>
                            {{ $t("und") }}
                            <Link :href="route('legal.withdrawal')" target="_blank" rel="noopener noreferrer" class="font-semibold text-readable-accent underline underline-offset-2" @click.stop>{{ $t("Widerrufshinweise") }}</Link>.
                        </span>
                    </label>
                    <p v-if="cartCheckoutForm.errors.accepted_terms" class="mt-2 rounded border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-readable-red">
                        {{ cartCheckoutForm.errors.accepted_terms }}
                    </p>
                    <p v-if="cartFeedback" class="mt-2 rounded border px-3 py-2 text-sm font-semibold" :class="cartFeedback.type === 'success' ? 'border-success/30 bg-success/10 text-readable-emerald' : 'border-error/30 bg-error/10 text-readable-red'" role="status" aria-live="polite">
                        {{ cartFeedback.message }}
                    </p>
                    <p v-else-if="checkoutError" role="alert" class="mt-2 rounded border border-error/30 bg-error/10 px-3 py-2 text-sm font-semibold text-readable-red">
                        {{ checkoutError }}
                    </p>

                    <button class="mt-5 w-full rounded bg-buttonPrimary px-4 py-3 text-sm font-black text-buttonTextPrimary disabled:opacity-50" :disabled="checkoutProcessing || quoteRefreshing || Boolean(cartAction) || couponChanged || unavailableItems.length > 0">
                        {{ checkoutProcessing ? $t('Checkout wird gestartet...') : $t('Jetzt kaufen') }}
                    </button>
                    </fieldset>
                </form>
            </section>

            <section v-else class="mx-auto max-w-7xl px-4">
                <div class="grid gap-4 rounded bg-card p-10 text-center shadow-sm">
                    <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-full border border-border bg-bg">
                        <i class="las la-shopping-bag text-3xl text-readable-accent"></i>
                    </div>
                    <div>
                        <h2 class="text-xl font-black text-primary">{{ $t("Dein Warenkorb ist leer") }}</h2>
                        <p class="mt-2 text-sm text-secondary">{{ $t("Füge ein Marketplace-Produkt hinzu, dann erscheint es hier.") }}</p>
                    </div>
                    <Link :href="route('guest.marketplace')" class="mx-auto rounded bg-buttonPrimary px-4 py-3 text-sm font-black text-buttonTextPrimary">
                        {{ $t("Marketplace ansehen") }}
                    </Link>
                </div>
            </section>
        </main>

        <Footer />
    </div>
</template>
