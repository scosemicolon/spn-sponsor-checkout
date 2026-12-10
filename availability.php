<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

try {
    require __DIR__ . '/campaign-store.php';
    echo json_encode(['months' => spn_availability(spn_db())], JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    error_log('SPN availability error: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['message' => 'Campaign availability is temporarily unavailable.']);
}
