import { ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { workspaceTransition } from '@/support/clubWorkspace'

export function useClubSwitch() {
    const page = usePage()
    const switching = ref(false)

    function switchClub(id, done) {
        if (switching.value) return
        const data = workspaceTransition(page.url)
        const scoped = Boolean(data.workspace_page)
        router.visit(id == null ? route('auth.workspaces.club.clear') : route('auth.workspaces.club.select', id), {
            method: id == null ? 'delete' : 'post',
            data,
            preserveState: scoped ? 'errors' : true,
            preserveScroll: !scoped,
            ...(scoped ? {} : { only: ['workspaceContext', 'auth', 'flash'] }),
            onStart: () => { switching.value = true },
            onSuccess: () => done?.(),
            onFinish: () => { switching.value = false },
        })
    }

    function changeClub(event, previousId) {
        const field = event.target
        const nextId = Number(field.value)
        // Keep the displayed selection in sync with the current panel until navigation succeeds.
        field.value = previousId == null ? '' : String(previousId)
        if (nextId > 0 && nextId !== Number(previousId)) switchClub(nextId)
    }

    const chooseClub = ({
        de: 'Verein auswählen',
        en: 'Choose a club',
        fr: 'Choisir un club',
        ar: 'اختر نادياً',
    })[page.props.locale] ?? 'Choose a club'

    return { switching, switchClub, changeClub, chooseClub }
}
