<script setup>
import { useI18n } from 'vue-i18n'
defineProps({ status: String, incoming: Boolean, busy: Boolean })
defineEmits(['respond'])
const { t } = useI18n()
</script>

<template>
    <div class="border-t border-border p-4 [overflow-wrap:anywhere]" role="status">
        <p class="font-semibold">{{ t('chat_request.title') }}</p>
        <p>{{ t(status === 'declined' ? 'chat_request.declined' : incoming ? 'chat_request.hint' : 'chat_request.waiting') }}</p>
        <div v-if="status === 'pending' && incoming" class="mt-3 flex flex-wrap gap-3">
            <button type="button" :disabled="busy" class="min-w-0 max-w-full rounded-lg bg-buttonPrimary px-4 py-2 text-buttonTextPrimary" @click="$emit('respond', 'accepted')">{{ t('chat_request.accept') }}</button>
            <button type="button" :disabled="busy" class="min-w-0 max-w-full rounded-lg border border-border px-4 py-2" @click="$emit('respond', 'declined')">{{ t('chat_request.decline') }}</button>
        </div>
    </div>
</template>
