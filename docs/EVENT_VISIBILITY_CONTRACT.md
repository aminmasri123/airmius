# Event visibility contract

This note inventories the event surfaces covered by `Event::visibleTo()` and the API/Web event views. It intentionally lives outside the main MVP checklist.

## Views

- Public view: `visibility = public`; visible to every authenticated viewer and eligible for public discovery/calendar listing.
- Club view (`visibility = organization`) is available to the creator and active members of the owning club. A prior RSVP alone gives no access to the event, comments or download after membership ends. Workspace scoping also applies to the views listed here.
- Team view: `visibility = private` with `team_id`; visible to the owner, team members, and explicitly recorded participants. Club membership alone must not reveal the team event.
- Personal view: owner-created private events without club/team context; visible to the owner and explicitly recorded participants only.

## Functional inventory

- `EventService` expands recurrences into concrete event rows. The web editor updates a single occurrence, keeping the series identifier, recurrence rule and sibling dates. Calendar export describes a single occurrence and indicates cancellations.
- `EventResponseService` locks the event before an RSVP, checks access, deadlines and capacity and handles the waiting list for both clients. When `participant_response_required` is set, declining requires a reason. Removing an existing web response is a distinct action. Web uses `currentParticipantStatus` and the API exposes `my_participation_status`.
- Calendar: web and mobile indexes return paginated list rows plus an unpaginated month window (`calendarEvents` / `calendar_events`).
- Dedicated API routes issue check-in tokens and submit check-ins. Web checks a member card against the selected event. Attendance history requires management rights. Other participants receive limited RSVP information, without personal response notes.
- Attendance: team/club staff use `EventAttendance` to constrain attendance rows to eligible team, club, or participant users.

## Known gaps

- Bulk modification of recurring events and synchronization with external calendar clients are outside the verified single-occurrence workflow.
- Public guest access is still routed through authenticated event APIs; anonymous public event discovery remains separate from this contract.
- On 14 December 2026 the earlier notes on missing series IDs and check-in endpoints were superseded by `tests/Browser/event-series-live.spec.mjs`, `tests/Browser/airmius.spec.mjs` and `routes/api.php`. The browser tests enter the card code directly. Camera hardware and contention between separate MariaDB writers still need testing.
