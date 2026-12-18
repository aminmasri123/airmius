import { reactive } from 'vue'

const DANGER_PATTERN = /löschen|entfernen|delete|remove|widerrufen|stornieren|kündigen|sperren|zurücksetzen|abbrechen|beenden|verwerfen|archivieren|deaktivieren/i
const DELETE_PATTERN = /löschen|delete/i

export const confirmDialogState = reactive({
    show: false,
    title: 'Aktion bestätigen',
    message: '',
    confirmLabel: 'Bestätigen',
    cancelLabel: 'Abbrechen',
    danger: false,
})

let resolver = null

function settle(result) {
    const activeResolver = resolver
    resolver = null
    confirmDialogState.show = false

    if (activeResolver) {
        activeResolver(result)
    }
}

export function resolveConfirmDialog(confirmed) {
    settle(Boolean(confirmed))
}

export function confirmDialog(optionsOrMessage) {
    if (resolver) {
        settle(false)
    }

    const options = typeof optionsOrMessage === 'string'
        ? { message: optionsOrMessage }
        : (optionsOrMessage || {})

    const message = String(options.message ?? '')
    const isDelete = DELETE_PATTERN.test(message)
    const isDanger = options.danger ?? DANGER_PATTERN.test(message)

    confirmDialogState.title = options.title || (isDelete ? 'Eintrag löschen' : 'Aktion bestätigen')
    confirmDialogState.message = message
    confirmDialogState.confirmLabel = options.confirmLabel || (isDelete ? 'Löschen' : 'Bestätigen')
    confirmDialogState.cancelLabel = options.cancelLabel || 'Abbrechen'
    confirmDialogState.danger = Boolean(isDanger)
    confirmDialogState.show = true

    return new Promise((resolve) => {
        resolver = resolve
    })
}

export function useConfirmDialog() {
    return {
        state: confirmDialogState,
        confirmDialog,
        resolveConfirmDialog,
    }
}
