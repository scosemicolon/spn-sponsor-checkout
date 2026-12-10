# SPN Stripe Checkout starter

Public handoff for the Super Phoenix Network team. See the handoff issue for the `@Super-Phoenix` mention and the v1.0.0 release for the downloadable ZIP.

This package connects the SPN sponsor campaign form to Stripe-hosted Checkout. It is deliberately shipped without live credentials.

## Files

- `public/index.html` — the branded sponsor form with all CSS and browser JavaScript inline.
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
6. Create one-time Stripe Prices for the $100 image campaign and $200 video campaign.
7. Register the HTTPS webhook in Stripe Workbench and subscribe to `checkout.session.completed` and `checkout.session.async_payment_succeeded`.
8. Add malware scanning before staff review. After approval, copy only reviewed media into `approved_public_root`; never execute uploaded files.
9. Add an authenticated admin action that changes a paid campaign from `booked` to `live`, and later to `cancelled` when its run ends. The exact SQL example is at the bottom of `campaign-store.php`.
10. Test successful, cancelled, duplicate, expired, simultaneous-sixth/seventh and webhook-retry cases before inserting live-mode credentials.

## How availability works

- The public form reads `availability.php`, which reports pending holds, paid bookings, live campaigns and remaining capacity for the next 12 months.
- `create-checkout-session.php` opens a SQLite `BEGIN IMMEDIATE` transaction before reserving a placement. Six active records are allowed per month; a simultaneous seventh request receives a fully-booked response.
- A pending placement is held for 30 minutes and the Stripe Checkout Session uses the same expiry.
- A verified paid webhook changes `pending` to `booked` and records the Stripe event exactly once.
- Staff publish approved artwork through a private admin control that changes `booked` to `live`. Both booked and live campaigns consume one of the six places.

This SQLite connector is appropriate for one PHP server. If Super Phoenix later runs multiple application servers, move the same schema and transaction rules to managed MySQL or PostgreSQL and store media in private object storage. File bodies must not be put in Stripe metadata. The webhook—not the browser redirect—is the payment authority.
