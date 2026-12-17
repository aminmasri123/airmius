import { onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * Lightweight, WCAG-friendly scroll reveal & parallax composable.
 * - Observes `[data-reveal]` elements with IntersectionObserver and staggered delays.
 * - Updates `--scroll-progress` (0..1) and per-element `--parallax-offset` via rAF-throttled passive scroll.
 * - Strictly respects `prefers-reduced-motion: reduce` and manual `motionPaused` state.
 */
export function useScrollReveal(rootRef) {
    const motionEnabled = ref(false)
    const motionPaused = ref(false)
    const revealReady = ref(false)
    const scrollProgress = ref(0)

    let observer = null
    let mediaQuery = null
    let rafId = null

    const updateMotionPreference = () => {
        if (!mediaQuery) return
        motionEnabled.value = !mediaQuery.matches
        if (!motionEnabled.value) {
            revealAllImmediately()
            resetParallax()
        }
    }

    const revealAllImmediately = () => {
        const root = rootRef?.value
        if (!root) return
        root.querySelectorAll('[data-reveal]').forEach((el) => {
            el.classList.add('is-visible')
        })
    }

    const resetParallax = () => {
        const root = rootRef?.value
        if (!root) return
        root.querySelectorAll('[data-parallax]').forEach((el) => {
            el.style.setProperty('--parallax-y', '0px')
        })
    }

    const updateScrollEffects = () => {
        rafId = null
        if (typeof window === 'undefined') return

        const doc = document.documentElement
        const maxScroll = Math.max(1, doc.scrollHeight - window.innerHeight)
        scrollProgress.value = Math.min(1, Math.max(0, window.scrollY / maxScroll))

        if (!motionEnabled.value || motionPaused.value) {
            return
        }

        const root = rootRef?.value
        if (!root) return

        const viewportHeight = window.innerHeight || 1
        root.querySelectorAll('[data-parallax]').forEach((el) => {
            const speed = Number.parseFloat(el.getAttribute('data-parallax') || '0.12')
            const rect = el.getBoundingClientRect()
            if (rect.bottom < -120 || rect.top > viewportHeight + 120) {
                return
            }
            const centerOffset = (rect.top + rect.height / 2 - viewportHeight / 2) / viewportHeight
            const shift = Math.max(-42, Math.min(42, centerOffset * speed * -140))
            el.style.setProperty('--parallax-y', `${shift.toFixed(1)}px`)
        })
    }

    const onScroll = () => {
        if (rafId !== null) return
        rafId = window.requestAnimationFrame(updateScrollEffects)
    }

    const toggleMotion = () => {
        motionPaused.value = !motionPaused.value
        if (motionPaused.value) {
            revealAllImmediately()
            resetParallax()
        } else {
            onScroll()
        }
    }

    const observeElements = () => {
        const root = rootRef?.value
        if (!root || typeof window === 'undefined') return

        if (!('IntersectionObserver' in window) || !motionEnabled.value) {
            revealAllImmediately()
            return
        }

        observer?.disconnect()
        observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible')
                        observer?.unobserve(entry.target)
                    }
                })
            },
            {
                threshold: 0.08,
                rootMargin: '0px 0px -48px 0px',
            }
        )

        root.querySelectorAll('[data-reveal]').forEach((el) => {
            const delay = el.getAttribute('data-reveal-delay')
            if (delay) {
                el.style.setProperty('--reveal-delay', `${delay}ms`)
            }
            observer.observe(el)
        })
    }

    onMounted(() => {
        if (typeof window === 'undefined') return
        mediaQuery = window.matchMedia('(prefers-reduced-motion: reduce)')
        updateMotionPreference()
        mediaQuery.addEventListener('change', updateMotionPreference)

        observeElements()
        revealReady.value = true

        window.addEventListener('scroll', onScroll, { passive: true })
        window.addEventListener('resize', onScroll, { passive: true })
        updateScrollEffects()
    })

    onBeforeUnmount(() => {
        observer?.disconnect()
        mediaQuery?.removeEventListener('change', updateMotionPreference)
        if (typeof window !== 'undefined') {
            window.removeEventListener('scroll', onScroll)
            window.removeEventListener('resize', onScroll)
            if (rafId !== null) {
                window.cancelAnimationFrame(rafId)
            }
        }
    })

    return {
        motionEnabled,
        motionPaused,
        revealReady,
        scrollProgress,
        toggleMotion,
        observeElements,
    }
}
