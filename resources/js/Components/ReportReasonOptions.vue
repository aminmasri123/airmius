<script setup>
const reasons = ['insult', 'bullying', 'hate', 'sexual', 'violence', 'threat', 'image_rights', 'spam', 'other']
</script>

<template>
    <option v-for="reason in reasons" :key="reason" :value="reason">
        {{ $t(`chat.ui.report_reasons.${reason}`) }}
    </option>
</template>
