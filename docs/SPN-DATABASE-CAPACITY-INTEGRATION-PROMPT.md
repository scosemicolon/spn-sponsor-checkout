# SPN database and monthly sponsor-capacity integration prompt

You are the senior backend engineer responsible for turning the current Super Phoenix Network sponsor form into a production-safe booking system.

## Sources of truth

- Current buyer form: `https://spn-sponsors.pages.dev`
- Starter repository: `https://github.com/scosemicolon/spn-sponsor-checkout`
- Inspect release `v1.1.0` and the current live form before changing anything.
- The latest approved offer supersedes older prices and package names:
  - `advertisement`: USD 300 per month; required main video; optional extra video.
  - `logo`: USD 200 per month; one required logo choice; optional extra image.
- The current default capacity is six sponsors in total per calendar month across both packages, but this must be configurable without editing browser code.

## First response

Before writing code, return a concise discovery checklist and wait for the answers you cannot safely derive. Confirm:

1. hosting/runtime and deployment access;
2. one application server or multiple servers;
3. database choice: SQLite for one server, or PostgreSQL/MySQL for multiple servers;
4. Stripe test-mode account and Price IDs, if checkout is being enabled;
5. monthly capacity, initially `6`;
6. temporary reservation length, initially `30` minutes;
7. booking horizon, initially `12` months;
8. private upload location, malware-scanning route, retention and backup policy;
9. administrator authentication and approval workflow;
10. the timezone used for campaign months, defaulting to UTC.

Do not guess credentials, paths, legal terms or payment configuration. Never place secrets in browser JavaScript, source control, logs or chat.

## Required implementation

### 1. Database schema

Create versioned migrations for:

- `campaigns`: UUID, idempotency/request key, package ID, campaign month in `YYYY-MM`, status, organisation/contact fields, destination URL, notes, private creative references, hold expiry, Stripe Checkout Session ID, Payment Intent ID, amount, currency, created/updated timestamps.
- `stripe_events`: Stripe event ID as the primary key, event type and processed timestamp.
- `settings` or equivalent server configuration for `monthly_capacity`, `reservation_minutes`, `booking_horizon_months` and timezone. Secrets must remain outside the database and public web root.
- an index covering campaign month and status.

Statuses must be explicit: `pending`, `booked`, `live`, `cancelled`, `expired`, `rejected` and `refunded`. Define which statuses consume capacity. At minimum, unexpired `pending`, `booked` and `live` must consume a slot. Cancelled, expired, rejected and refunded records must not.

### 2. Server-authoritative month availability

Add a read-only availability endpoint returning the allowed future months with:

```json
{
  "value": "2027-01",
  "label": "January 2027",
  "capacity": 6,
  "reserved": 2,
  "available": 4
}
```

Generate the form's month options from this endpoint. Disable full months and show `X of Y available`. The browser is advisory only: the reservation mutation must revalidate the month, package and capacity against the database.

### 3. Atomic reservation

Create one server-side reservation transaction that:

1. validates the request and package-specific assets;
2. expires stale unpaid holds;
3. locks the relevant month or capacity row;
4. counts every slot-consuming campaign for that month;
5. returns HTTP `409` if the configured capacity has been reached;
6. otherwise inserts one `pending` hold with a bounded expiry;
7. treats a repeated request/idempotency key as the same reservation rather than a second slot.

For SQLite, use `BEGIN IMMEDIATE` on a single application server. For PostgreSQL/MySQL, use a transaction with row-level locking or an equally strong database constraint. Do not use a count-then-insert sequence outside one transaction.

### 4. Payment boundary

If Stripe is enabled, create Checkout only after the database hold succeeds and align Stripe's session expiry with the local hold expiry. Use server-side Price IDs for the USD 300 Advertisement package and USD 200 Logo package. The signed webhook—not the success page—must be the only authority that changes an unexpired hold to `booked`.

Verify the raw webhook body, deduplicate events through `stripe_events`, and update the matching campaign atomically. A duplicated webhook must not create a second campaign or consume another slot. Failed, abandoned or expired checkout must release the hold according to policy.

If Stripe is not configured, fail closed: save only an explicitly pending request if approved, do not present it as paid, and do not create a live campaign.

### 5. Creative handling

- Advertisement: required main MP4/WEBM video, 5–60 seconds, 16:9 or 4:3, minimum 720p; optional extra video with the same rules.
- Logo: require at least one approved PNG/GIF logo at minimum 400×400; optional extra PNG/JPG/GIF image.
- Enforce MIME, decoded dimensions, duration, aspect ratio, byte and file-count limits on the server.
- Store submissions in private quarantine outside the public web root under generated filenames. Never trust upload filenames and never put file bodies in Stripe metadata.
- Only authenticated staff approval may copy approved media to a non-executable public-media location or change `booked` to `live`.

### 6. Configuration

Changing the maximum from six to another number must require one server-side configuration change, not edits in several files. The availability response, reservation transaction and visible form wording must all read the same configured value. Treat any minimum-sponsor figure as a reporting target only unless SPN explicitly defines another business effect; it must not block valid bookings.

### 7. Administration, audit and recovery

Provide an authenticated admin view showing campaign, month, package, payment state, approval state, creative preview and timestamps. Record status changes in an audit log. Back up the database and private uploads consistently, prove a restore, and provide a rollback procedure that preserves reservations and processed Stripe event IDs.

## Mandatory verification

Do not claim completion until automated tests prove:

1. availability matches database counts;
2. reservations one through the configured capacity succeed and the next returns `409`;
3. two simultaneous requests for the final slot produce exactly one reservation;
4. expired, cancelled, rejected and refunded records release capacity correctly;
5. repeated request IDs and webhook events are idempotent;
6. forged webhook signatures fail and valid paid events book exactly once;
7. package names and charged amounts match the current live form;
8. hidden or inactive-package uploads cannot enter the payload;
9. private database, configuration and uploads return `403` or `404` over HTTP;
10. changing capacity updates enforcement and the public availability display together;
11. desktop and mobile form states show the correct remaining places and no horizontal overflow;
12. live HTML, CSS, JavaScript and API responses are pulled back and compared with the intended release.

## Completion evidence

Return the migration files, changed-file list, configuration-variable table with secrets redacted, API contract, transaction strategy, test commands and results, deployment paths, public URLs, backup/restore result, rollback steps and remaining blockers. Distinguish clearly between `implemented`, `test-mode verified` and `live-mode verified`. Do not switch on live payments until SPN explicitly approves that final step.
