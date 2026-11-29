export const membershipFor = (conversation, userId) =>
    conversation?.users?.find(user => String(user.id) === String(userId))?.pivot

export const isChatMuted = (conversation, userId, now) => {
    const until = membershipFor(conversation, userId)?.muted_until
    return Boolean(until && Date.parse(until) > now)
}

export const sortChats = (conversations, userId, now) => {
    const timestamp = (conversation) => {
        const membership = membershipFor(conversation, userId)
        const value = isChatMuted(conversation, userId, now) && membership?.mute_sort_at
            ? membership.mute_sort_at
            : conversation.messages_max_created_at
        return Date.parse(value || conversation.created_at || '') || 0
    }
    return [...conversations].sort((a, b) => timestamp(b) - timestamp(a) || Number(b.id) - Number(a.id))
}
