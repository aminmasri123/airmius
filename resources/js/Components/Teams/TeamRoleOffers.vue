<script setup>
import { ref, computed } from 'vue'
import { router } from '@inertiajs/vue3'
import { useI18n } from 'vue-i18n'
import copy from '@/../data/team-role-offers-copy.json'
const props = defineProps({ offers: { type: Array, default: () => [] }, showHint: Boolean })
const { locale } = useI18n()
const text = computed(() => copy[locale.value?.split('-')[0]] || copy.en)
const busy = ref(false)
const error = ref('')
const respond = (offer, decision) => {
    if (busy.value) return
    busy.value = true
    error.value = ''
    router.post(route('auth.team-role-offers.respond', [offer.id, decision]), {}, {
        preserveScroll: true,
        onError: () => { error.value = text.value.failed },
        onFinish: () => { busy.value = false },
    })
}
</script>

<template>
    <section v-if="offers.length || showHint" class="rounded-lg border border-border bg-card p-4 text-primary">
        <div class="flex items-center justify-between gap-2">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-secondary">{{ text.title }}</h3>
            <span v-if="offers.length" class="rounded-full bg-buttonPrimary/15 px-2 py-0.5 text-xs font-semibold text-primary">{{ offers.length }}</span>
        </div>
        <p class="mt-1 text-xs text-secondary">{{ text.hint }}</p>
        <p v-if="error" role="alert" class="mt-2 text-xs text-readable-red">{{ error }}</p>
        <article v-for="offer in offers" :key="offer.id" class="mt-3 rounded-lg border border-border bg-inputBg p-3">
            <p class="text-sm font-semibold text-primary">{{ offer.recipient_name }} · {{ (Array.isArray(offer.roles) && offer.roles.length ? offer.roles : [offer.role]).map((r) => text[r] || r).join(' · ') }}</p>
            <p class="mt-0.5 text-xs text-secondary">{{ text.active }}: {{ text[offer.previous_role] || offer.previous_role }}</p>
            <p class="mt-0.5 text-xs text-secondary">{{ text.pending }}</p>
            <p class="mt-0.5 text-[11px] text-secondary">{{ text.expires }}: {{ new Date(offer.expires_at).toLocaleDateString(locale) }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button v-if="offer.can_respond" :disabled="busy" class="rounded-lg bg-buttonPrimary px-3 py-1.5 text-xs font-semibold text-buttonTextPrimary hover:bg-buttonPrimaryHover disabled:opacity-60" @click="respond(offer, 'accept')">{{ text.accept }}</button>
                <button v-if="offer.can_respond" :disabled="busy" class="rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted disabled:opacity-60" @click="respond(offer, 'decline')">{{ text.decline }}</button>
                <button v-if="offer.can_cancel" :disabled="busy" class="rounded-lg border border-border bg-card px-3 py-1.5 text-xs font-semibold text-primary hover:bg-muted disabled:opacity-60" @click="respond(offer, 'cancel')">{{ text.cancel }}</button>
            </div>
        </article>
    </section>
</template>
