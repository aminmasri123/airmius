// A direct link is authoritative for this view, never for permission checks.
export function resolveWorkspaceClubId(clubs, params, workspace) {
    const id = params.has('club_id') ? params.get('club_id') : workspace?.current?.id
    if (id == null) return clubs[0]?.id ?? null
    return clubs.find(club => String(club.id) === String(id))?.id ?? null
}

const pages = new Set([
    '/club-cockpit', '/club-memberships', '/club-inventory', '/club-staff-scheduling',
    '/club-work-automation', '/planning', '/teams',
])

export function workspaceTransition(url) {
    const { pathname, searchParams } = new URL(url, 'https://local.invalid')
    if (!pages.has(pathname)) return {}
    const data = { workspace_page: pathname.slice(1) }
    // Record identifiers and filters must never be copied into another club.
    for (const key of ['panel', 'tab', 'finance_view']) {
        const value = searchParams.get(key)
        if (value && /^[a-z_-]{1,48}$/.test(value)) data[key] = value
    }
    return data
}
