<?php
/*
 * Endpoint pengecekan keterlambatan otomatis. Dipanggil diam-diam oleh assets/app.js
 * setiap ada halaman yang dibuka (dan tiap 60 detik selama halaman admin terbuka).
 * Aman dipanggil berulang: tiap peminjaman hanya diingatkan sekali dan ada jeda minimal.
 */
define('NO_SESSION', true);
require __DIR__ . '/includes/functions.php';
require __DIR__ . '/includes/pengingat.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo '{"ok":false}';
    exit;
}

ignore_user_abort(true);
@set_time_limit(120);

try {
    $r = jalankan_pengingat_otomatis();
    echo json_encode(['ok' => true, 'ran' => $r !== null]);
} catch (Throwable $t) {
    error_log('pengingat_auto: ' . $t->getMessage());
    echo '{"ok":false}';
}
