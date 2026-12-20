<?php
$root = getenv('SPN_TEST_ROOT');
if (!$root) throw new RuntimeException('SPN_TEST_ROOT is required.');
return [
    'upload_root' => $root . '/uploads',
    'database_path' => $root . '/data/spn.sqlite',
    'approved_public_root' => $root . '/approved',
    'approved_public_url' => 'https://example.test/sponsor-media',
    'monthly_capacity' => 6,
    'reservation_minutes' => 30,
    'max_image_bytes' => 15 * 1024 * 1024,
    'max_video_bytes' => 250 * 1024 * 1024,
    'ffprobe_path' => '/usr/bin/false',
];
