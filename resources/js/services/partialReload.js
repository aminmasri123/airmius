import { router } from '@inertiajs/vue3'

/**
 * Coalesces bursty realtime updates into one small Inertia request.
 * Hidden tabs defer work until they become visible again.
 */
export const createPartialReloader = ({ only, minInterval = 750, onSuccess = null, page = null }) => {
    let timer = null
    let inFlight = false
    let queued = false
    let lastStartedAt = 0
    let activeRequest = 0
    let cancelToken = null

    const run = () => {
        timer = null

        if (typeof document !== 'undefined' && document.hidden) {
            queued = true
            return
        }

        if (inFlight) {
            queued = true
            return
        }

        inFlight = true
        const request = ++activeRequest
        queued = false
        lastStartedAt = Date.now()
        const startedAt = page?.url
        const component = page?.component

        router.reload({
            only: typeof only === 'function' ? only() : only,
            preserveScroll: true,
            preserveState: true,
            onBeforeUpdate: response => {
                // Inertia accepts late partial responses on the same path even
                // when the user has since changed the filters or page number.
                // Keep the new address for background data, never for redirects.
                if (!page || page.url === startedAt || page.component !== component ||
                    response.component !== component) return
                const target = new URL(response.url, window.location.href)
                if (target.origin === window.location.origin && target.pathname === window.location.pathname) {
                    response.url = page.url
                }
            },
            onCancelToken: token => { if (request === activeRequest) cancelToken = token },
            onSuccess: page => { if (request === activeRequest) onSuccess?.(page) },
            onFinish: () => {
                if (request !== activeRequest) return
                cancelToken = null
                inFlight = false

                if (queued) refresh()
            },
        })
    }

    const refresh = () => {
        if (timer) {
            queued = true
            return
        }

        const wait = Math.max(0, minInterval - (Date.now() - lastStartedAt))

        if (wait > 0) {
            queued = true
            timer = window.setTimeout(run, wait)
            return
        }

        run()
    }

    const cancel = ({ abort = false } = {}) => {
        if (timer) window.clearTimeout(timer)
        timer = null
        queued = false
        if (abort && inFlight) {
            activeRequest++
            inFlight = false
            cancelToken?.cancel()
            cancelToken = null
        }
    }

    return { refresh, cancel }
}
