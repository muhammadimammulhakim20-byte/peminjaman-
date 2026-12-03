<?php
/* Jalankan SEKALI lewat browser: http://localhost:8080/peminjaman/pasang_tema.php
 * Menambahkan satu baris ke akhir includes/functions.php (cadangan: functions.php.bak-tema).
 * File ini menghapus dirinya sendiri setelah selesai. */
header('Content-Type: text/html; charset=UTF-8');
$f = __DIR__ . '/includes/functions.php';
$hook = __DIR__ . '/includes/tema_hook.php';
function out($ok, $msg) { echo '<body style="font-family:system-ui;background:#1B1B1B;color:#fff;padding:40px;max-width:640px;margin:auto"><h2 style="color:' . ($ok ? '#4ADE80' : '#FF6B5E') . '">' . ($ok ? 'Berhasil' : 'Gagal') . '</h2><p>' . $msg . '</p></body>'; exit; }

if (!is_file($f) || !is_file($hook)) out(false, 'File includes/functions.php atau includes/tema_hook.php tidak ditemukan. Pastikan zip diekstrak ke folder peminjaman.');
$s = file_get_contents($f);
if (strpos($s, 'tema_hook.php') !== false) { @unlink(__FILE__); out(true, 'Tema sudah terpasang sebelumnya. Muat ulang halaman admin dengan Ctrl + Shift + R.'); }
if (!is_writable($f)) out(false, 'includes/functions.php tidak bisa ditulis. Tambahkan baris ini secara manual di paling bawah file itu:<br><code>require_once __DIR__ . \'/tema_hook.php\';</code>');
copy($f, $f . '.bak-tema');
$baris = "\nrequire_once __DIR__ . '/tema_hook.php'; // tema gelap otomatis\n";
$trim = rtrim($s);
if (substr($trim, -2) === '?>') {
    $s = substr($trim, 0, -2) . $baris . "?>\n";
} else {
    $s = $trim . "\n" . $baris;
}
if (file_put_contents($f, $s) === false) out(false, 'Gagal menulis functions.php.');
@unlink(__FILE__);
out(true, 'Tema terpasang di semua halaman, termasuk admin. Cadangan: includes/functions.php.bak-tema. Muat ulang dengan Ctrl + Shift + R. Jika ada masalah, salin kembali file cadangan itu ke functions.php.');
