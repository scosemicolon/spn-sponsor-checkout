<?php
declare(strict_types=1);

$root = sys_get_temp_dir() . '/spn-capacity-' . bin2hex(random_bytes(6));
putenv('SPN_TEST_ROOT=' . $root);
putenv('SPN_CONFIG_PATH=' . __DIR__ . '/test-config.php');
require dirname(__DIR__) . '/campaign-store.php';

$month = spn_months()[0]['value'];
for ($slot = 1; $slot <= 6; $slot++) {
    $campaign = spn_reserve_campaign(sprintf('00000000-0000-4000-8000-%012d', $slot), $month);
    if ($campaign['status'] !== 'pending') throw new RuntimeException('Expected pending reservation.');
}

try {
    spn_reserve_campaign('00000000-0000-4000-8000-000000000007', $month);
    throw new RuntimeException('The seventh placement was incorrectly accepted.');
} catch (SpnCapacityFull $expected) {
    // Expected.
}

$availability = spn_availability(spn_db())[0];
if ($availability['available'] !== 0 || $availability['pending'] !== 6) {
    throw new RuntimeException('Availability did not report six held placements.');
}

spn_cancel_reservation((string)spn_db()->query("SELECT id FROM campaigns ORDER BY created_at, id LIMIT 1")->fetchColumn());
$availability = spn_availability(spn_db())[0];
if ($availability['available'] !== 1 || $availability['pending'] !== 5) {
    throw new RuntimeException('Cancelled placement did not release capacity.');
}

echo "capacity: ok\n";
