<?php
declare(strict_types=1);

namespace Stripe { class Event { public string $id; } }
namespace Stripe\Checkout { class Session { public object $metadata; public string $payment_intent; public int $amount_total; public string $currency; } }

namespace {
    $root = sys_get_temp_dir() . '/spn-webhook-' . bin2hex(random_bytes(6));
    putenv('SPN_TEST_ROOT=' . $root);
    putenv('SPN_CONFIG_PATH=' . __DIR__ . '/test-config.php');
    require dirname(__DIR__) . '/campaign-store.php';

    $campaign = spn_reserve_campaign('00000000-0000-4000-8000-000000000099', spn_months()[0]['value']);
    $event = new \Stripe\Event();
    $event->id = 'evt_test_v11';
    $session = new \Stripe\Checkout\Session();
    $session->metadata = (object)['campaign_reference' => $campaign['id']];
    $session->payment_intent = 'pi_test_v11';
    $session->amount_total = 50000;
    $session->currency = 'usd';

    spn_record_paid_event($event, $session);
    spn_record_paid_event($event, $session);
    $row = spn_db()->query("SELECT status, amount_total, currency FROM campaigns LIMIT 1")->fetch();
    $events = (int)spn_db()->query('SELECT COUNT(*) FROM stripe_events')->fetchColumn();
    if ($row['status'] !== 'booked' || (int)$row['amount_total'] !== 50000 || $row['currency'] !== 'usd' || $events !== 1) {
        throw new RuntimeException('Paid webhook persistence or idempotency failed.');
    }
    echo "webhook-store: ok\n";
}
