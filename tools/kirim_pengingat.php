<?php
/*
 * OPSIONAL: kirim pengingat keterlambatan lewat terminal / jadwal terjadwal.
 * Pengingat sebenarnya sudah berjalan otomatis selama ada halaman website yang dibuka.
 * Skrip ini berguna bila kamu ingin pengiriman tetap jalan walau tidak ada yang membuka website.
 *
 * Windows (Task Scheduler, tiap 5 menit):  C:\xampp\php\php.exe C:\xampp\htdocs\peminjaman\tools\kirim_pengingat.php
 * Debian (crontab -e):                      *\/5 * * * * /usr/bin/php /var/www/html/peminjaman/tools/kirim_pengingat.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya bisa dijalankan dari terminal.');
}

define('NO_SESSION', true);
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/pengingat.php';

if (setting_get('pengingat_aktif', '1') !== '1') {
    echo "Pengingat otomatis sedang dinonaktifkan di halaman admin.\n";
    exit(0);
}

$h = jalankan_pengingat(50);
echo date('Y-m-d H:i:s') . ' | terkirim: ' . $h['terkirim'] . ' | gagal: ' . $h['gagal'] . "\n";
