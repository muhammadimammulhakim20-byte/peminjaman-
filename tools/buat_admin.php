<?php
/*
 * Membuat / mengganti password akun admin lewat terminal (bukan lewat browser).
 *
 * Pemakaian:  php buat_admin.php <username>
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya bisa dijalankan dari terminal.');
}

require __DIR__ . '/../includes/functions.php';

$username = isset($argv[1]) ? trim($argv[1]) : '';
if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
    fwrite(STDERR, "Pemakaian: php buat_admin.php <username>\nUsername 3-50 karakter (huruf, angka, _ . -).\n");
    exit(1);
}

function baca_password($prompt) {
    echo $prompt;
    $hide = DIRECTORY_SEPARATOR === '/' && function_exists('shell_exec');
    if ($hide) { @shell_exec('stty -echo'); }
    $line = fgets(STDIN);
    if ($hide) { @shell_exec('stty echo'); }
    echo "\n";
    return $line === false ? '' : rtrim($line, "\r\n");
}

$pw1 = baca_password('Password baru (min. 8 karakter): ');
if (strlen($pw1) < 8) {
    fwrite(STDERR, "Password terlalu pendek.\n");
    exit(1);
}
$pw2 = baca_password('Ulangi password: ');
if ($pw1 !== $pw2) {
    fwrite(STDERR, "Password tidak sama.\n");
    exit(1);
}

$hash = password_hash($pw1, PASSWORD_DEFAULT);
$st = db()->prepare(
    'INSERT INTO admin (username, password_hash) VALUES (?, ?)
     ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)'
);
$st->execute([$username, $hash]);

echo "Akun admin '$username' siap dipakai.\n";
