<?php
declare(strict_types=1);

// STRIPE WEBHOOK SETUP
// 1. Deploy this file over HTTPS, for example: https://your-domain.example/stripe-webhook.php
// 2. In Stripe Workbench, create a webhook endpoint for checkout.session.completed and
//    checkout.session.async_payment_succeeded. Copy its signing secret into STRIPE_WEBHOOK_SECRET.
// 3. Use Stripe CLI test events before switching to live-mode credentials.
// 4. Replace markCampaignPaid() with one atomic, idempotent database transaction.

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/campaign-store.php';

function loadEnvironment(string $path): void
{
    if (!is_file($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$name, $value] = array_map('trim', explode('=', $line, 2));
        if (getenv($name) === false) putenv($name . '=' . $value);
    }
}

function markCampaignPaid(\Stripe\Checkout\Session $session, string $eventId): void
{
    // Compatibility wrapper retained for developers reading this file. The real transaction is
    // performed by spn_record_paid_event(), which deduplicates the event and changes the held
    // campaign to booked. The browser success redirect is never treated as payment authority.
    error_log(sprintf('SPN paid checkout received: event=%s session=%s', $eventId, $session->id));
}

loadEnvironment(__DIR__ . '/.env');
$webhookSecret = (string)getenv('STRIPE_WEBHOOK_SECRET');
if ($webhookSecret === '' || str_contains($webhookSecret, 'REPLACE')) {
    error_log('SPN webhook signing secret is missing.');
    http_response_code(503);
    exit;
}

$payload = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

try {
    // Stripe requires the untouched raw request body here. Do not JSON-decode it first.
    $event = \Stripe\Webhook::constructEvent($payload, $signature, $webhookSecret);
} catch (\UnexpectedValueException | \Stripe\Exception\SignatureVerificationException $error) {
    error_log('SPN webhook rejected: ' . $error->getMessage());
    http_response_code(400);
    exit;
}

try {
    if (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
        /** @var \Stripe\Checkout\Session $session */
        $session = $event->data->object;
        if ($session->payment_status === 'paid') {
            spn_record_paid_event($event, $session);
            markCampaignPaid($session, $event->id);
        }
    }

    // Return 200 only after durable processing. Stripe retries non-2xx responses.
    http_response_code(200);
    echo 'ok';
} catch (\Throwable $error) {
    error_log('SPN webhook processing failed: ' . $error->getMessage());
    http_response_code(500);
}
