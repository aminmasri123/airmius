# Club deletion lifecycle

Club owners can request deletion from the Flutter club settings or the dedicated
web club settings page. Club admins and managers cannot request or cancel
deletion on behalf of an owner. The public, unauthenticated explanations are
`/verein-loeschen` and `/konto-loeschen` on the web and the corresponding pages
linked directly from the app's guest portal and its legal hub. Club and
personal-account deletion are separate.
The last club owner must transfer ownership or finish deleting the club before
deleting their personal account. Platform administration keeps its existing,
separately protected super-admin deletion workflow.
The super-admin workflow deletes immediately, but uses the same accounting/SEPA
and active-subscription blockers and operational-data purge as scheduled deletion.
The database purge is transactional; upload cleanup runs after commit and failed
cleanup remains in the retry manifest for the hourly processor.

## Request, cancellation and retention

Verified against the Laravel service, browser and mobile contract on 15 December
2026. A password or, for a linked social account, the account email authorizes
the code request. The latest successful six-digit email code expires after
15 minutes. A pending request prevents issuing a new code. The owner submits
the code with the exact German or English confirmation phrase to
`DELETE /api/v1/clubs/{club}` or the authenticated web form. HTTP 202 records
a request. The club stays usable until processing completes.

The grace period runs for 30 days. Repeating the request preserves its original
deadline. The owner can cancel until the processor removes the club.
`GET /api/v1/clubs/{club}/deletion` returns the owner status, phrase, blockers
and earliest visible date. A DELETE on that same status path cancels the request,
clears remaining challenges and revokes any existing financial archive confirmation.
A later request needs a new code and starts a fresh grace period. Club summaries
include `deletion_requested_at` for managers. `deletion_scheduled_at` can be null
while a request is pending. Clients that only check the scheduled field can miss
a pending request with no date in their overview. The dedicated status endpoint
continues to expose `requested_at` and `scheduled_at`.

The processor cancels requests after a change of owner. Processing and
cancellation lock the club row. The registered owner, active owner roles and
current board appointees receive notices after commit. Board appointments require
a current board body in the same club and an active membership there. Registered
recipients receive in-app notifications and email. Active external board members
with a distinct address receive email. A governance position grants no deletion
authority. The processor sends a reminder during the last seven days.

An active payment-provider subscription or outstanding financial review allows
a pending request but blocks scheduling and execution. For accounting and SEPA
history, the owner downloads the current financial package and confirms independent
archiving of the required original records. An incomplete export or changed
financial records require a fresh complete export and confirmation.
`ClubDeletionService` checks these conditions automatically. The older support
review flow described in earlier versions of this document has been retired.
`ClubDeletionController::requestReview` now returns status for older clients.
The processor allows at least seven further days when it lifts a recorded block.
A rescheduling notice then communicates the earliest date.

The ZIP is a handover package. Clubs remain responsible for their independent
archive. Airmius does not decide a club's tax retention periods or promise to
archive its bookkeeping. Airmius-owned invoices are retained separately according
to their applicable duties.

Operational club data and owned uploads are erased. Personal accounts, personal
sport history, other clubs, retained platform billing and support records are not
erased. Cascading database dependencies are inventoried before deletion; nullable
workspace references are deleted explicitly to avoid unscoped orphan records.
Stored files are deleted after commit through a persistent retry manifest, with
a check for remaining references to shared paths. Signed deletion recovery
records are written outside the database and checked when restoring a database
backup; they do not automatically erase resurrected data. Backup rotation is
unchanged and must be checked independently. See `docs/BACKUP_RESTORE_RUNBOOK.md`.
Private post media is cleaned from the local disk rather than the public upload disk.

## Deployment

1. Take and verify a production backup; test restoration into an isolated target.
   Review and apply all pending migrations before deploying clients.
2. Configure a private, independently retained deletion recovery ledger and
   signing key. Verify its object retention and the actual Hostinger backup
   lifetime; see the backup runbook. Confirm the finance export and support
   review permissions with isolated test roles.
3. Deploy the server and rebuilt web assets; restart queue workers.
4. Ensure the Laravel scheduler and notification queue workers are running.
   `airmius:process-club-deletions` is scheduled hourly and retries file cleanups.
5. As an unauthenticated visitor, verify both public web pages, their localized
   JSON responses, links from the footer, and the account/club process text.
   Test both direct app guest-portal links and the legal hub on the release build.
6. Release the updated mobile client separately only after its server endpoints
   are live and its guest pages have been checked on a device.

Observed on 15 October 2026: the public production site still returned 404 for
`/verein-loeschen` and showed an older `/konto-loeschen` page. The local tests
and build do not prove that production is updated. Do not mark this release
complete until the live checks in step 5 pass.

Do not run the processor as a smoke test against real data: it executes due
requests. Old mobile clients without typed confirmation receive validation errors
instead of bypassing the grace period. No production migration, Android build or
publication is performed by the implementation tests.

Verification: `ClubDeletionLifecycleTest`, `ClubFinancialClosingExportTest`,
`DeleteAccountTest`, `LegalPagesTest`, `LocalizedLegalGuestPagesTest`, deletion
recovery/restore tests, Flutter `club_deletion_test.dart` and the guest legal-hub
widget test, static Flutter analysis, and a Vite build. Production activation
and legal/AVV review are separate release gates.
