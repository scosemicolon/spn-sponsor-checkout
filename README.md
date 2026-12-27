# SPN Sponsor Checkout and Sponsor Form

## SPN Sponsor Form 1.0

The verified current standalone buyer form is published in `standalone-form/`. It matches the live form at `https://spn-sponsors.pages.dev` and includes:

- Advertisement package: USD 300 per month, required main video and optional extra video.
- Logo package: USD 200 per month, one required logo choice and an optional extra image.
- Package-aware uploads that hide, disable and clear unrelated creative fields.
- Two looping placement examples cut from a real SPN broadcast.
- Responsive desktop and mobile layouts.

Serve `standalone-form/` as a static site. The form is presentation/review-only until the SPN team connects it to a server-side database and payment workflow. `docs/SPN-DATABASE-CAPACITY-INTEGRATION-PROMPT.md` is the implementation handoff for database-backed month availability, configurable monthly capacity and atomic reservations.

The existing files described below remain the older Checkout v1.1 starter. They are preserved for release history and must not be connected to Sponsor Form 1.0 without updating their package IDs, prices, creative rules and server-side validation to match the new form.

## Checkout v1.1 starter

Public handoff for the Super Phoenix Network team. Version 1.1 combines the approved SPN sponsor design with the complete Stripe Checkout, signed webhook and six-placement inventory backend.

The package offers one $500-per-month recurring sponsorship plan. It is deliberately shipped without live credentials, runtime data or customer uploads.

## Files

- `public/index.html`, `public/styles.css` and `public/script.js` — the branded responsive sponsor form and client-side creative checks.
- `public/assets/` — the supplied SPN phoenix and wordmark artwork used by the form.
- `create-checkout-session.php` — validates the campaign request and creates a Stripe Checkout Session.
- `stripe-webhook.php` — verifies Stripe's signature and handles successful Checkout events.
- `campaign-store.php` — concurrency-safe SQLite reservations, six-slot monthly capacity and private upload handling.
- `availability.php` — read-only 12-month availability feed for the form.
- `spn-config.example.php` — documented private upload, database and approved-public-media paths.
- `success.html` — customer-facing payment confirmation page.
- `.env.example` — credential and Price ID placeholders; never put real secrets in the HTML.
- `composer.json` — installs the official Stripe PHP SDK.

## Developer setup

1. Copy `public/index.html` and `success.html` into the web root.
2. Copy the PHP files, `composer.json` and `.env.example` into a server-side application directory.
3. Run `composer install --no-dev --optimize-autoloader`.
4. Copy `.env.example` to `.env`, set restrictive permissions and enter Stripe test-mode values.
5. Copy `spn-config.example.php` to `spn-config.php`. Set `upload_root` and `database_path` to writable directories outside the public web root. Verify the PHP service user can create, read, rename and delete there.
6. Create one recurring Stripe Price for the $500 monthly sponsorship and set its ID as `STRIPE_SPONSOR_PRICE_ID`.
7. Register the HTTPS webhook in Stripe Workbench and subscribe to `checkout.session.completed` and `checkout.session.async_payment_succeeded`.
8. Add malware scanning before staff review. After approval, copy only reviewed media into `approved_public_root`; never execute uploaded files.
9. Add an authenticated admin action that changes a paid campaign from `booked` to `live`, and later to `cancelled` when its run ends. The exact SQL example is at the bottom of `campaign-store.php`.
10. Confirm `ffprobe_path` points to an executable FFprobe binary for server-side duration, resolution and aspect-ratio validation.
11. Test successful, cancelled, duplicate, expired, simultaneous-sixth/seventh and webhook-retry cases before inserting live-mode credentials.

## Sponsor creative contract

- A transparent logo or full logo is required. Each accepts PNG or GIF and must be at least 400 by 400 pixels.
- The primary video and extra video are optional. Each accepts MP4 or WEBM, must be 5 to 60 seconds long, at least 720p, and either 16:9 or 4:3.
- Up to six optional banners or wallpapers accept PNG or JPG.
- One optional extra image accepts PNG, JPG or GIF.
- Browser checks improve the experience; the PHP endpoint independently validates every submitted file before creating Stripe Checkout.

## How availability works

- The public form reads `availability.php`, which reports pending holds, paid bookings, live campaigns and remaining capacity for the next 12 months.
- `create-checkout-session.php` opens a SQLite `BEGIN IMMEDIATE` transaction before reserving a placement. Six active records are allowed per month; a simultaneous seventh request receives a fully-booked response.
- A pending placement is held for 30 minutes and the Stripe Checkout Session uses the same expiry.
- A verified paid webhook changes `pending` to `booked` and records the Stripe event exactly once.
- Staff publish approved artwork through a private admin control that changes `booked` to `live`. Both booked and live campaigns consume one of the six places.

This SQLite connector is appropriate for one PHP server. If Super Phoenix later runs multiple application servers, move the same schema and transaction rules to managed MySQL or PostgreSQL and store media in private object storage. File bodies must not be put in Stripe metadata. The webhook, not the browser redirect, is the payment authority.

## Upgrading from v1.0.0

Version 1.1 changes the package from the earlier image/video one-time campaign schema to one recurring sponsor plan. Use a fresh database for a new installation. If v1.0.0 already has real campaign records, migrate them deliberately before deploying this schema rather than replacing the database file.
