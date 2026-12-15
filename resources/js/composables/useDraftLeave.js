import { watch } from 'vue'
import { router } from '@inertiajs/vue3'

// Keep drafts local to this instance. Never copy profile fields to history or storage.
export function useDraftLeave(dirty, locale) {
    const confirmLeave = () => !dirty() || window.confirm(({
        de: 'Ungespeicherte Änderungen verwerfen?',
        fr: 'Abandonner les modifications non enregistrées ?',
        ar: 'هل تريد تجاهل التغييرات غير المحفوظة؟',
    })[locale.value.split(/[-_]/)[0]] ?? 'Discard unsaved changes?')

    watch(dirty, (changed, _, cleanup) => {
        if (!changed) return
        const warn = event => {
            if (!dirty()) return
            event.preventDefault()
            event.returnValue = true
        }
        const stop = router.on('before', event => {
            const visit = event.detail.visit
            if (visit.method === 'get' && !visit.prefetch && !visit.preserveState && !confirmLeave()) {
                event.preventDefault()
            }
        })
        window.addEventListener('beforeunload', warn)
        cleanup(() => {
            stop()
            window.removeEventListener('beforeunload', warn)
        })
    })
    return confirmLeave
}
