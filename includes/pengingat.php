<?php
/*
 * Pengingat keterlambatan pengembalian.
 * Aturan: pesan dikirim SEKALI per peminjaman ketika status masih "Dipinjam" dan jam selesai sudah lewat.
 * Admin tetap bisa mengirim ulang secara manual.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/whatsapp.php';

function durasi_telat($batas) {
    $s = max(0, time() - strtotime($batas));
    $h = (int)floor($s / 86400);
    $j = (int)floor(($s % 86400) / 3600);
    $m = (int)floor(($s % 3600) / 60);
    $p = [];
    if ($h > 0) { $p[] = $h . ' hari'; }
    if ($j > 0) { $p[] = $j . ' jam'; }
    if ($m > 0 || !$p) { $p[] = $m . ' menit'; }
    return implode(' ', $p);
}

function pesan_pengingat(array $r, array $items) {
    $subject = 'Pengingat: batas waktu peminjaman alat sudah lewat';
    $daftar = '';
    $n = 1;
    foreach ($items as $it) {
        $daftar .= '   ' . $n++ . '. ' . $it['nama'] . ' (jumlah: ' . $it['jumlah'] . ")\n";
    }
    $body = 'Halo ' . $r['nama'] . ' (' . $r['kelas'] . "),\n\n"
          . 'Ini adalah pengingat otomatis dari ' . APP_NAME . ".\n\n"
          . "Batas waktu pengembalian alat yang kamu pinjam SUDAH LEWAT.\n\n"
          . '- Batas kembali : ' . tgl($r['batas_kembali']) . " WIB\n"
          . '- Terlambat     : ' . durasi_telat($r['batas_kembali']) . "\n"
          . '- Ruangan       : ' . $r['ruangan'] . "\n"
          . '- Guru mapel    : ' . $r['guru_mapel'] . "\n"
          . "- Barang yang dipinjam:\n" . ($daftar !== '' ? $daftar : "   -\n") . "\n"
          . "Mohon segera kembalikan barang ke teknisi/admin.\n"
          . "Jika barang sudah dikembalikan, abaikan pesan ini dan minta admin memperbarui statusnya.\n\n"
          . "Terima kasih.\n" . APP_NAME . "\n";
    return [$subject, $body];
}

// Teks WhatsApp yang dikirim otomatis oleh sistem
function pesan_wa_otomatis(array $r, array $items) {
    $daftar = '';
    $n = 1;
    foreach ($items as $it) {
        $daftar .= $n++ . '. ' . $it['nama'] . ' (' . $it['jumlah'] . ")\n";
    }
    return '*Pengingat Peminjaman Alat*' . "\n\n"
         . 'Halo ' . $r['nama'] . ' (' . $r['kelas'] . "),\n"
         . "batas waktu pengembalian alat yang kamu pinjam *sudah lewat*.\n\n"
         . 'Batas kembali: ' . tgl($r['batas_kembali']) . " WIB\n"
         . 'Terlambat: ' . durasi_telat($r['batas_kembali']) . "\n"
         . 'Ruangan: ' . $r['ruangan'] . "\n"
         . "Barang:\n" . ($daftar !== '' ? $daftar : "-\n") . "\n"
         . "Mohon segera dikembalikan ke teknisi/admin. Jika sudah dikembalikan, abaikan pesan ini.\n\n"
         . APP_NAME;
}

// Teks singkat untuk tombol WhatsApp (dikirim manual oleh admin)
function pesan_wa(array $r, array $items) {
    return 'Halo ' . $r['nama'] . ', ini pengingat dari admin lab. Batas peminjaman '
         . ($items ? items_teks($items) : 'alat')
         . ' sudah lewat (' . tgl($r['batas_kembali']) . '). Mohon segera dikembalikan. Terima kasih.';
}

/**
 * Kirim pengingat untuk satu peminjaman.
 * $paksa = false : hanya jika belum pernah diingatkan (dipakai proses otomatis)
 * $paksa = true  : kirim (ulang) walau sudah pernah (tombol admin)
 * @return array [bool berhasil, string keterangan]
 */
function kirim_pengingat_id($id, $paksa = false) {
    $pdo = db();
    $st = $pdo->prepare('SELECT * FROM peminjaman WHERE id = ?');
    $st->execute([(int)$id]);
    $r = $st->fetch();
    if (!$r) {
        return [false, 'data peminjaman tidak ditemukan'];
    }
    if ($r['status'] !== 'Dipinjam') {
        return [false, 'peminjaman sudah dikembalikan'];
    }
    if (empty($r['batas_kembali'])) {
        return [false, 'peminjaman ini tidak punya jam batas kembali'];
    }

    $now = date('Y-m-d H:i:s');
    if ($paksa) {
        $pdo->prepare("UPDATE peminjaman SET pengingat_at = ?, pengingat_status = 'mengirim' WHERE id = ?")->execute([$now, $r['id']]);
    } else {
        // "klaim" atomik: bila dua proses berjalan bersamaan, hanya satu yang berhasil mengirim
        $c = $pdo->prepare("UPDATE peminjaman SET pengingat_at = ?, pengingat_status = 'mengirim' WHERE id = ? AND pengingat_at IS NULL");
        $c->execute([$now, $r['id']]);
        if ($c->rowCount() !== 1) {
            return [false, 'sudah diproses sebelumnya'];
        }
    }

    $set = function ($status) use ($pdo, $r) {
        $pdo->prepare('UPDATE peminjaman SET pengingat_status = ? WHERE id = ?')->execute([substr($status, 0, 250), $r['id']]);
    };

    $items = items_for([$r['id']]);
    $its   = $items[(int)$r['id']] ?? [];
    $bagian = [];
    $adaYangBerhasil = false;

    // --- Email ---
    if (!empty($r['email']) && filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
        list($subject, $body) = pesan_pengingat($r, $its);
        list($ok, $msg) = kirim_email($r['email'], $subject, $body);
        $bagian[] = $ok ? 'Email: ' . $msg : 'Email gagal: ' . $msg;
        $adaYangBerhasil = $adaYangBerhasil || $ok;
        if (!$ok) {
            error_log('Pengingat #' . $r['id'] . ' email gagal: ' . $msg);
        }
    } else {
        $bagian[] = 'Email: tidak ada alamat';
    }

    // --- WhatsApp (bila diaktifkan di Pengaturan WA) ---
    $wa = wa_cfg();
    if ($wa['aktif']) {
        list($ok, $msg) = wa_kirim($r['no_telepon'], pesan_wa_otomatis($r, $its));
        $bagian[] = $ok ? 'WA: ' . $msg : 'WA gagal: ' . $msg;
        $adaYangBerhasil = $adaYangBerhasil || $ok;
        if (!$ok) {
            error_log('Pengingat #' . $r['id'] . ' WA gagal: ' . $msg);
        }
    }

    $ringkas = implode(' | ', $bagian);
    $set($ringkas);
    return [$adaYangBerhasil, $ringkas];
}

/**
 * Kirim pengingat ke semua peminjaman terlambat yang BELUM pernah diingatkan.
 * @return array ['terkirim' => n, 'gagal' => n]
 */
function jalankan_pengingat($batas = 20) {
    $st = db()->prepare(
        "SELECT id FROM peminjaman
         WHERE status = 'Dipinjam' AND batas_kembali IS NOT NULL AND batas_kembali < ? AND pengingat_at IS NULL
         ORDER BY batas_kembali ASC LIMIT " . (int)$batas
    );
    $st->execute([date('Y-m-d H:i:s')]);
    $hasil = ['terkirim' => 0, 'gagal' => 0];
    foreach ($st->fetchAll() as $row) {
        list($ok, $msg) = kirim_pengingat_id((int)$row['id'], false);
        if ($ok) {
            $hasil['terkirim']++;
        } elseif ($msg !== 'sudah diproses sebelumnya') {
            $hasil['gagal']++;
        }
    }
    return $hasil;
}

/**
 * Dipanggil otomatis oleh pengingat_auto.php (diping dari browser) — dibatasi jeda minimal.
 * @return array|null hasil, atau null bila dilewati (nonaktif / belum waktunya)
 */
function jalankan_pengingat_otomatis() {
    if (setting_get('pengingat_aktif', '1') !== '1') {
        return null;
    }
    $cur = db()->query("SELECT v FROM pengaturan WHERE k = 'last_auto_run'")->fetchColumn();
    if ($cur === false) {
        setting_set('last_auto_run', '0');
        $cur = '0';
    }
    $now = time();
    if ($now - (int)$cur < PENGINGAT_JEDA) {
        return null;
    }
    $lock = db()->prepare("UPDATE pengaturan SET v = ? WHERE k = 'last_auto_run' AND v = ?");
    $lock->execute([(string)$now, (string)$cur]);
    if ($lock->rowCount() !== 1) {
        return null; // proses lain sudah mengambil giliran
    }
    return jalankan_pengingat(20);
}
