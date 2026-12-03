<?php
// ====== PENGATURAN APLIKASI (ubah sesuai server Debian kamu) ======
define('DB_HOST', 'localhost');
define('DB_NAME', 'peminjaman_db');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_NAME', 'Peminjaman Alat Jaringan');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB per foto
define('UPLOAD_DIR', dirname(__DIR__) . '/uploads/');

date_default_timezone_set('Asia/Jakarta');
