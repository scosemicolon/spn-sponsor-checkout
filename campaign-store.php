<?php
declare(strict_types=1);

final class SpnCapacityFull extends RuntimeException {}

function spn_config(): array
{
    static $config;
    if (is_array($config)) return $config;
    $path = getenv('SPN_CONFIG_PATH') ?: (__DIR__ . '/spn-config.php');
    if (!is_file($path)) throw new RuntimeException('SPN storage configuration is unavailable.');
    $config = require $path;
    foreach (['upload_root', 'database_path', 'monthly_capacity', 'reservation_minutes'] as $key) {
        if (!isset($config[$key]) || $config[$key] === '') throw new RuntimeException("Missing SPN configuration: {$key}");
    }
    return $config;
}

function spn_mkdir_private(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0750, true) && !is_dir($path)) {
        throw new RuntimeException('Unable to create private SPN storage.');
    }
}

function spn_db(): PDO
{
    static $db;
    if ($db instanceof PDO) return $db;
    $config = spn_config();
    spn_mkdir_private(dirname((string)$config['database_path']));
    spn_mkdir_private((string)$config['upload_root']);
    $db = new PDO('sqlite:' . $config['database_path'], null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    $db->exec("CREATE TABLE IF NOT EXISTS campaigns (
        id TEXT PRIMARY KEY,
        request_id TEXT NOT NULL UNIQUE,
        month TEXT NOT NULL,
        format TEXT NOT NULL CHECK(format IN ('sponsor')),
        status TEXT NOT NULL CHECK(status IN ('pending','booked','live','cancelled','refunded')),
        upload_directory TEXT NOT NULL,
        checkout_session_id TEXT UNIQUE,
        payment_intent_id TEXT,
        amount_total INTEGER,
        currency TEXT,
        created_at INTEGER NOT NULL,
        hold_expires_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL
    )");
    $db->exec('CREATE INDEX IF NOT EXISTS campaigns_month_status ON campaigns(month, status)');
    $db->exec('CREATE TABLE IF NOT EXISTS stripe_events (event_id TEXT PRIMARY KEY, processed_at INTEGER NOT NULL)');
    return $db;
}

function spn_cleanup_expired(PDO $db): void
{
    $find = $db->prepare("SELECT upload_directory FROM campaigns WHERE status='pending' AND hold_expires_at < :now");
    $find->execute([':now' => time()]);
    $expiredDirectories = $find->fetchAll(PDO::FETCH_COLUMN);
    $stmt = $db->prepare("UPDATE campaigns SET status='cancelled', updated_at=:now WHERE status='pending' AND hold_expires_at < :now");
    $stmt->execute([':now' => time()]);
    foreach ($expiredDirectories as $directory) spn_delete_upload_directory((string)$directory);
}

function spn_delete_upload_directory(string $directory): void
{
    $root = rtrim((string)spn_config()['upload_root'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($directory . DIRECTORY_SEPARATOR, $root) || !is_dir($directory)) return;
    foreach (glob($directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (is_file($file) || is_link($file)) unlink($file);
    }
    @rmdir($directory);
}

function spn_months(): array
{
    $months = [];
    $cursor = new DateTimeImmutable('first day of this month 00:00:00', new DateTimeZone('UTC'));
    for ($offset = 0; $offset < 12; $offset++) {
        $month = $cursor->modify("+{$offset} months");
        $months[] = ['value' => $month->format('Y-m'), 'label' => $month->format('F Y')];
    }
    return $months;
}

function spn_month_is_open(string $month): bool
{
    return in_array($month, array_column(spn_months(), 'value'), true);
}

function spn_availability(PDO $db): array
{
    spn_cleanup_expired($db);
    $capacity = (int)spn_config()['monthly_capacity'];
    $stmt = $db->prepare("SELECT status, COUNT(*) AS total FROM campaigns WHERE month=:month AND status IN ('pending','booked','live') GROUP BY status");
    $result = [];
    foreach (spn_months() as $month) {
        $stmt->execute([':month' => $month['value']]);
        $counts = ['pending' => 0, 'booked' => 0, 'live' => 0];
        foreach ($stmt->fetchAll() as $row) $counts[$row['status']] = (int)$row['total'];
        $used = array_sum($counts);
        $result[] = $month + $counts + ['capacity' => $capacity, 'available' => max(0, $capacity - $used)];
    }
    return $result;
}

function spn_reserve_campaign(string $requestId, string $month): array
{
    if (!spn_month_is_open($month)) throw new InvalidArgumentException('Choose one of the next 12 campaign months.');
    $db = spn_db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        spn_cleanup_expired($db);
        $existing = $db->prepare('SELECT * FROM campaigns WHERE request_id=:request_id');
        $existing->execute([':request_id' => $requestId]);
        if ($row = $existing->fetch()) {
            if ($row['status'] !== 'pending' || (int)$row['hold_expires_at'] < time()) {
                throw new InvalidArgumentException('This checkout request is no longer active. Refresh the form and try again.');
            }
            $db->commit();
            return $row;
        }
        $count = $db->prepare("SELECT COUNT(*) FROM campaigns WHERE month=:month AND status IN ('pending','booked','live')");
        $count->execute([':month' => $month]);
        if ((int)$count->fetchColumn() >= (int)spn_config()['monthly_capacity']) throw new SpnCapacityFull('That month is fully booked.');

        $id = 'spn_' . bin2hex(random_bytes(12));
        $directory = rtrim((string)spn_config()['upload_root'], DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $id;
        $now = time();
        $insert = $db->prepare("INSERT INTO campaigns (id,request_id,month,format,status,upload_directory,created_at,hold_expires_at,updated_at) VALUES (:id,:request_id,:month,:format,'pending',:directory,:created,:expires,:updated)");
        $insert->execute([
            ':id' => $id, ':request_id' => $requestId, ':month' => $month, ':format' => 'sponsor',
            ':directory' => $directory, ':created' => $now,
            ':expires' => $now + ((int)spn_config()['reservation_minutes'] * 60), ':updated' => $now,
        ]);
        $db->commit();
        return ['id' => $id, 'request_id' => $requestId, 'month' => $month, 'format' => 'sponsor', 'status' => 'pending', 'upload_directory' => $directory];
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function spn_store_uploads(array $campaign, array $files): array
{
    $singleFields = [
        'transparent_logo' => ['image/png' => 'png', 'image/gif' => 'gif'],
        'full_logo' => ['image/png' => 'png', 'image/gif' => 'gif'],
        'video' => ['video/mp4' => 'mp4', 'video/webm' => 'webm'],
        'extra_video' => ['video/mp4' => 'mp4', 'video/webm' => 'webm'],
        'extra_image' => ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif'],
    ];
    $hasLogo = spn_has_upload($files['transparent_logo'] ?? null) || spn_has_upload($files['full_logo'] ?? null);
    if (!$hasLogo) throw new InvalidArgumentException('Choose either a transparent logo or a full logo.');
    spn_mkdir_private($campaign['upload_directory']);
    $saved = [];
    foreach ($singleFields as $field => $allowed) {
        if (!spn_has_upload($files[$field] ?? null)) continue;
        $saved[] = spn_validate_and_store_file($campaign, $field, $files[$field], $allowed, str_contains($field, 'video'));
    }
    $banners = $files['banners'] ?? null;
    $names = is_array($banners['name'] ?? null) ? array_keys(array_filter($banners['name'], static fn($name) => $name !== '')) : [];
    if (count($names) > 6) throw new InvalidArgumentException('Choose no more than six banner or wallpaper files.');
    foreach ($names as $index) {
        $item = ['name' => $banners['name'][$index], 'tmp_name' => $banners['tmp_name'][$index], 'error' => $banners['error'][$index], 'size' => $banners['size'][$index]];
        $saved[] = spn_validate_and_store_file($campaign, 'banner', $item, ['image/jpeg' => 'jpg', 'image/png' => 'png'], false);
    }
    return $saved;
}

function spn_has_upload(?array $item): bool
{
    return is_array($item) && ($item['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE && ($item['name'] ?? '') !== '';
}

function spn_validate_and_store_file(array $campaign, string $field, array $item, array $allowed, bool $video): string
{
    $tmp = (string)($item['tmp_name'] ?? '');
    if (($item['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) throw new InvalidArgumentException('One of the creative files could not be uploaded.');
    $maxBytes = (int)spn_config()[$video ? 'max_video_bytes' : 'max_image_bytes'];
    if ((int)($item['size'] ?? 0) > $maxBytes) throw new InvalidArgumentException('One of the creative files is too large.');
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset($allowed[$mime])) throw new InvalidArgumentException('One of the creative file types is not permitted.');
    if (in_array($field, ['transparent_logo', 'full_logo'], true)) {
        $size = @getimagesize($tmp);
        if (!$size || $size[0] < 400 || $size[1] < 400) throw new InvalidArgumentException('Each logo must be at least 400 by 400 pixels.');
    }
    if ($video) spn_validate_video($tmp);
    $filename = sprintf('%02d-%s-%s.%s', count(glob($campaign['upload_directory'] . DIRECTORY_SEPARATOR . '*') ?: []) + 1, $field, bin2hex(random_bytes(10)), $allowed[$mime]);
    $destination = $campaign['upload_directory'] . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($tmp, $destination)) throw new RuntimeException('Creative storage failed.');
    chmod($destination, 0640);
    return $filename;
}

function spn_validate_video(string $path): void
{
    $probe = (string)(spn_config()['ffprobe_path'] ?? '');
    if ($probe === '' || !is_executable($probe)) throw new RuntimeException('Video inspection is unavailable.');
    $command = escapeshellarg($probe) . ' -v error -select_streams v:0 -show_entries stream=width,height:format=duration -of json ' . escapeshellarg($path);
    exec($command, $output, $code);
    $data = json_decode(implode("\n", $output), true);
    $stream = $data['streams'][0] ?? [];
    $width = (int)($stream['width'] ?? 0);
    $height = (int)($stream['height'] ?? 0);
    $duration = (float)($data['format']['duration'] ?? 0);
    $ratio = $height > 0 ? $width / $height : 0;
    $validRatio = abs($ratio - (16 / 9)) < 0.02 || abs($ratio - (4 / 3)) < 0.02;
    if ($code !== 0 || $duration < 5 || $duration > 60 || $height < 720 || !$validRatio) {
        throw new InvalidArgumentException('Videos must be 5 to 60 seconds, at least 720p, and either 16:9 or 4:3.');
    }
}

function spn_attach_checkout(string $campaignId, string $sessionId): void
{
    $stmt = spn_db()->prepare('UPDATE campaigns SET checkout_session_id=:session, updated_at=:now WHERE id=:id AND status=\'pending\'');
    $stmt->execute([':session' => $sessionId, ':now' => time(), ':id' => $campaignId]);
}

function spn_cancel_reservation(string $campaignId): void
{
    $db = spn_db();
    $lookup = $db->prepare("SELECT upload_directory FROM campaigns WHERE id=:id AND status='pending'");
    $lookup->execute([':id' => $campaignId]);
    $directory = $lookup->fetchColumn();
    $stmt = $db->prepare("UPDATE campaigns SET status='cancelled', updated_at=:now WHERE id=:id AND status='pending'");
    $stmt->execute([':now' => time(), ':id' => $campaignId]);
    if (is_string($directory)) spn_delete_upload_directory($directory);
}

function spn_record_paid_event(\Stripe\Event $event, \Stripe\Checkout\Session $session): void
{
    $campaignId = (string)($session->metadata->campaign_reference ?? '');
    if ($campaignId === '') throw new RuntimeException('Paid session has no campaign reference.');
    $db = spn_db();
    $db->exec('BEGIN IMMEDIATE');
    try {
        $eventInsert = $db->prepare('INSERT OR IGNORE INTO stripe_events (event_id,processed_at) VALUES (:event,:now)');
        $eventInsert->execute([':event' => $event->id, ':now' => time()]);
        if ($eventInsert->rowCount() === 0) { $db->commit(); return; }
        $update = $db->prepare("UPDATE campaigns SET status='booked', payment_intent_id=:payment, amount_total=:amount, currency=:currency, updated_at=:now WHERE id=:id AND status IN ('pending','booked')");
        $update->execute([
            ':payment' => (string)($session->payment_intent ?? ''), ':amount' => (int)($session->amount_total ?? 0),
            ':currency' => (string)($session->currency ?? ''), ':now' => time(), ':id' => $campaignId,
        ]);
        if ($update->rowCount() === 0) throw new RuntimeException('Campaign reservation was not available for payment.');
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

// ADMIN CONNECTOR EXAMPLE:
// After creative approval and publication, run an authenticated admin action that executes:
// UPDATE campaigns SET status='live', updated_at=:now WHERE id=:id AND status='booked'
// When a campaign ends or is rejected, set status='cancelled'. Never expose this write publicly.
