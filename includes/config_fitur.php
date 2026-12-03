<?php
// ====== PENGATURAN FITUR TAMBAHAN (file ini BARU, config.php tidak diubah) ======

// --- Akun user ---
define('USER_REGISTRASI', true);   // true = siswa boleh daftar sendiri di halaman Daftar. false = akun hanya dibuat admin.
define('MIN_PASSWORD_USER', 8);    // minimal karakter password user (huruf/angka bebas)

// --- Peminjaman ---
define('MAX_ITEM', 20);            // maksimal baris barang dalam satu peminjaman
define('MAX_HARI_KEDEPAN', 30);    // tanggal pemakaian boleh dipilih sampai N hari ke depan

// --- Pengiriman pesan pengingat (email) ---
// MAIL_MODE:
//   'log'  = TIDAK mengirim, hanya mencatat ke includes/mail.log (untuk uji coba)
//   'smtp' = kirim lewat akun SMTP (Gmail, hosting, dll)  <-- disarankan
//   'mail' = pakai fungsi mail() PHP (butuh sendmail/postfix terpasang di server)
define('MAIL_MODE', 'smtp');

define('MAIL_FROM', 'muhammadimammulhakim20@gmail.com');
define('MAIL_FROM_NAME', 'Admin Peminjaman Alat Jaringan');

// Isi bagian ini bila MAIL_MODE = 'smtp'
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 465);          // 465 untuk 'ssl', 587 untuk 'tls'
define('SMTP_SECURE', 'ssl');      // 'ssl' | 'tls' (STARTTLS) | '' (tanpa enkripsi, hanya untuk jaringan lokal)
define('SMTP_USER', 'muhammadimammulhakim20@gmail.com');
define('SMTP_PASS', 'pwzj oqhg mfaz asom');
define('SMTP_VERIFY_TLS', true);   // ubah ke false HANYA jika muncul error "certificate verify failed" di jaringan lokal

// Jeda minimal (detik) antar pengecekan keterlambatan otomatis
define('PENGINGAT_JEDA', 60);