export function ticketChanges(ticket) {
    const { form } = ticket
    const changes = {}
    const canSetStatus = ['resolved', 'closed'].includes(form.status) ? ticket.can_resolve : ticket.can_edit
    if (!ticket.withdrawn_at && canSetStatus && form.status !== ticket.status) changes.status = form.status
    if (ticket.can_assign && form.assigned_to !== (ticket.assignee?.id ?? null)) changes.assigned_to = form.assigned_to
    if (ticket.can_edit) {
        if (form.priority !== ticket.priority) changes.priority = form.priority
        if (form.admin_note !== (ticket.admin_note ?? '')) changes.admin_note = form.admin_note
        if (form.escalated !== Boolean(ticket.escalated_at)) changes.escalated = form.escalated
    }
    return changes
}
