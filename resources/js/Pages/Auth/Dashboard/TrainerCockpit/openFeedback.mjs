export async function openFeedback(id, replying, reply, nextTick, focus) {
    if (reply.processing) return
    if (replying.value !== id) {
        reply.reset()
        reply.clearErrors()
        replying.value = id
    }
    await nextTick()
    if (replying.value === id) focus(id)
}
