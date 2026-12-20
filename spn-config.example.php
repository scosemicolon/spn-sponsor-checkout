<?php
// Copy this file to spn-config.php and edit the paths for the Super Phoenix server.
// Keep spn-config.php out of Git. The examples assume a conventional Linux web server.
return [
    // RECOMMENDED: a private directory outside the public web root. PHP must be able to
    // create, read, rename and delete folders here. Uploaded files are quarantined until
    // payment and review are complete, so visitors cannot execute or browse them directly.
    'upload_root' => '/var/www/superphoenix-private/sponsor-uploads',

    // SQLite stores reservations, paid bookings, live campaigns and processed Stripe events.
    // This must also sit outside the public web root and be writable by the PHP service user.
    'database_path' => '/var/www/superphoenix-private/data/spn-sponsors.sqlite',

    // If approved artwork must eventually be public, copy it after review into a dedicated
    // non-executable directory such as /var/www/superphoenix/public/sponsor-media.
    // Do not point upload_root there. Configure that public directory to serve files only.
    'approved_public_root' => '/var/www/superphoenix/public/sponsor-media',
    'approved_public_url' => 'https://www.example.com/sponsor-media',

    'monthly_capacity' => 6,
    'reservation_minutes' => 30,
    'max_image_bytes' => 15 * 1024 * 1024,
    'max_video_bytes' => 250 * 1024 * 1024,
    // Server-side video inspection. The executable must be available to the PHP service user.
    'ffprobe_path' => '/usr/bin/ffprobe',
];
