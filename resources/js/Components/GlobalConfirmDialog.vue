<script setup>
import ConfirmActionModal from '@/Components/ConfirmActionModal.vue'
import { confirmDialogState, resolveConfirmDialog } from '@/composables/useConfirmDialog'
</script>

<template>
    <ConfirmActionModal
        :show="confirmDialogState.show"
        :title="confirmDialogState.title"
        :message="confirmDialogState.message"
        :confirm-label="confirmDialogState.confirmLabel"
        :cancel-label="confirmDialogState.cancelLabel"
        :danger="confirmDialogState.danger"
        @cancel="resolveConfirmDialog(false)"
        @confirm="resolveConfirmDialog(true)"
    />
</template>
