<?php
declare(strict_types=1);

// SPN STRIPE SETUP
// 1. Run `composer install --no-dev --optimize-autoloader` on the server.
// 2. Copy .env.example to .env and replace every placeholder with test-mode values.
// 3. Keep STRIPE_SECRET_KEY server-side. Never place it in index.html or browser JavaScript.
// 4. Create two one-time Stripe Prices: $100 USD for image and $200 USD for video.
// 5. Replace loadEnvironment() with your host's secret manager if one is available.

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

function cleanText(string $key, int $max = 500): string
{
    $value = trim((string)($_POST[$key] ?? ''));
    return mb_substr($value, 0, $max);
}

loadEnvironment(__DIR__ . '/.env');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(405, ['message' => 'Method not allowed.']);

$requiredConfig = ['STRIPE_SECRET_KEY', 'STRIPE_IMAGE_PRICE_ID', 'STRIPE_VIDEO_PRICE_ID', 'SPN_PUBLIC_URL'];
foreach ($requiredConfig as $name) {
    if (!getenv($name) || str_contains((string)getenv($name), 'REPLACE')) {
        error_log("SPN Stripe configuration is missing: {$name}");
        respond(503, ['message' => 'Secure checkout is not available right now.']);
    }
}

$name = cleanText('name', 120);
$email = filter_var(cleanText('email', 254), FILTER_VALIDATE_EMAIL);
$organization = cleanText('organization', 160);
$website = filter_var(cleanText('website', 500), FILTER_VALIDATE_URL);
$destination = filter_var(cleanText('destination', 500), FILTER_VALIDATE_URL);
$month = cleanText('month', 7);
$format = cleanText('format', 10);
$notes = cleanText('notes', 2000);
$requestId = cleanText('request_id', 36);

if (!$name || !$email || !$organization || !$website || !$destination || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || !in_array($format, ['image', 'video'], true) || !$notes || !preg_match('/^[0-9a-f-]{36}$/i', $requestId)) {
    respond(422, ['message' => 'Please complete every required campaign field.']);
}

// Creative files are stored in the private upload_root configured in spn-config.php. They are
// never sent to Stripe. Add malware scanning before review, then copy only approved files into
// the separately configured public media directory. Never put file bodies in Stripe metadata.
$activeUpload = $format === 'image' ? 'images' : 'videos';
$fileCount = isset($_FILES[$activeUpload]['name']) && is_array($_FILES[$activeUpload]['name'])
    ? count(array_filter($_FILES[$activeUpload]['name'], static fn($value) => $value !== ''))
    : 0;
if ($fileCount > 6) respond(422, ['message' => 'Choose no more than six creative files.']);

$priceId = getenv($format === 'image' ? 'STRIPE_IMAGE_PRICE_ID' : 'STRIPE_VIDEO_PRICE_ID');
$publicUrl = rtrim((string)getenv('SPN_PUBLIC_URL'), '/');
$campaign = null;

try {
    // BEGIN IMMEDIATE in spn_reserve_campaign serializes competing requests so the sixth
    // placement can be reserved but a seventh request for the same month is rejected.
    $campaign = spn_reserve_campaign($requestId, $month, $format);
    $savedFiles = spn_store_uploads($campaign, $_FILES);
    $stripe = new \Stripe\StripeClient((string)getenv('STRIPE_SECRET_KEY'));
    $session = $stripe->checkout->sessions->create([
        'mode' => 'payment',
        'payment_method_types' => ['card'],
        'line_items' => [['price' => $priceId, 'quantity' => 1]],
        'customer_email' => $email,
        'success_url' => $publicUrl . '/success.html?session_id={CHECKOUT_SESSION_ID}',
        'cancel_url' => $publicUrl . '/?checkout=cancelled',
        // Match Stripe's session lifetime to the local capacity hold.
        'expires_at' => time() + ((int)spn_config()['reservation_minutes'] * 60),
        'metadata' => [
            // Keep metadata short and non-sensitive. Use this ID to find the full server-side record.
            'campaign_reference' => $campaign['id'],
            'campaign_month' => $month,
            'campaign_format' => $format,
            'organization' => mb_substr($organization, 0, 100),
            'creative_count' => (string)count($savedFiles),
        ],
    ], [
        // Prevent accidental duplicate sessions when a browser retries the same request.
        'idempotency_key' => 'spn_' . hash('sha256', $requestId),
    ]);

    spn_attach_checkout($campaign['id'], $session->id);
    respond(200, ['url' => $session->url]);
} catch (SpnCapacityFull $error) {
    respond(409, ['message' => 'That campaign month is fully booked. Please choose another month.']);
} catch (InvalidArgumentException $error) {
    if (is_array($campaign)) spn_cancel_reservation($campaign['id']);
    respond(422, ['message' => $error->getMessage()]);
} catch (\Throwable $error) {
    if (is_array($campaign)) spn_cancel_reservation($campaign['id']);
    error_log('SPN Stripe Checkout error: ' . $error->getMessage());
    respond(502, ['message' => 'Secure checkout could not be opened. Please try again.']);
}
