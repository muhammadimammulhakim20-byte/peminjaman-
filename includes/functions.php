<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/config_fitur.php';

// Endpoint tertentu (mis. pengingat_auto.php) tidak perlu sesi: define('NO_SESSION', true) sebelum require.
if (!defined('NO_SESSION') && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ---------- Database ---------- */
function db() {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $ex) {
            error_log('DB error: ' . $ex->getMessage());
            http_response_code(500);
            exit('Tidak dapat terhubung ke database. Periksa pengaturan di includes/config.php.');
        }
        cek_skema($pdo);
    }
    return $pdo;
}

// Pastikan database sudah di-upgrade ke versi 2 (pesan jelas, bukan error 500 yang membingungkan)
function cek_skema(PDO $pdo) {
    try {
        $pdo->query('SELECT pengguna_id, email, batas_kembali, pengingat_at FROM peminjaman LIMIT 1');
        $pdo->query('SELECT peminjaman_id, barang_id, jumlah FROM peminjaman_item LIMIT 1');
        $pdo->query('SELECT id, username FROM pengguna LIMIT 1');
        $pdo->query('SELECT k, v FROM pengaturan LIMIT 1');
    } catch (PDOException $ex) {
        error_log('Skema database belum versi 2: ' . $ex->getMessage());
        http_response_code(500);
        exit('Database belum di-upgrade ke versi baru. Import file upgrade.sql terlebih dahulu (lihat PANDUAN_UPDATE.md).');
    }
}

/* ---------- Helper umum ---------- */
function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function str_len($s) {
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function tgl($dt) {
    if (!$dt) {
        return '-';
    }
    $t = strtotime($dt);
    $b = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('d', $t) . ' ' . $b[(int)date('n', $t)] . ' ' . date('Y, H:i', $t);
}

function tgl_saja($d) {
    if (!$d) {
        return '-';
    }
    $t = strtotime($d);
    $b = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('d', $t) . ' ' . $b[(int)date('n', $t)] . ' ' . date('Y', $t);
}

function jam_fmt($t) {
    return $t ? substr((string)$t, 0, 5) : '';
}

function wa_link($phone, $text = '') {
    $d = preg_replace('/\D+/', '', (string)$phone);
    if ($d === '') {
        return '';
    }
    if (substr($d, 0, 1) === '0') {
        $d = '62' . substr($d, 1);
    }
    return 'https://wa.me/' . $d . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}

/* ---------- CSRF & flash ---------- */
function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check() {
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.');
    }
}

function flash_set($type, $msg) {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function flash_show() {
    if (empty($_SESSION['flash'])) {
        return '';
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return '<div class="alert alert-' . e($f['type']) . '">' . e($f['msg']) . '</div>';
}

/* ---------- Pengaturan (tabel pengaturan) ---------- */
function setting_get($k, $default = '') {
    $st = db()->prepare('SELECT v FROM pengaturan WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}

function setting_set($k, $v) {
    $st = db()->prepare('SELECT COUNT(*) FROM pengaturan WHERE k = ?');
    $st->execute([$k]);
    if ((int)$st->fetchColumn() > 0) {
        db()->prepare('UPDATE pengaturan SET v = ? WHERE k = ?')->execute([(string)$v, $k]);
    } else {
        db()->prepare('INSERT INTO pengaturan (k, v) VALUES (?, ?)')->execute([$k, (string)$v]);
    }
}

/* ---------- Auth admin ---------- */
function is_admin() {
    return !empty($_SESSION['admin_id']);
}

function admin_required() {
    if (!is_admin()) {
        header('Location: login.php');
        exit;
    }
}

/* ---------- Auth user (peminjam) ---------- */
function is_user() {
    return !empty($_SESSION['user_id']);
}

function user_required() {
    if (!is_user()) {
        header('Location: login.php');
        exit;
    }
}

function current_user() {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (is_user()) {
            $st = db()->prepare('SELECT id, username, nama, kelas, no_telepon, email FROM pengguna WHERE id = ?');
            $st->execute([(int)$_SESSION['user_id']]);
            $u = $st->fetch() ?: null;
            if ($u === null) {
                unset($_SESSION['user_id']); // akun sudah dihapus admin
            }
        }
    }
    return $u;
}

/** Peminjaman khusus jurusan TKJ: kelas harus memuat "TKJ" (huruf besar/kecil bebas) */
function kelas_tkj($kelas) {
    return stripos((string)$kelas, 'TKJ') !== false;
}

/**
 * Validasi data akun pengguna. Mengembalikan data bersih; pesan kesalahan ditambahkan ke $err.
 * $perluPassword = true  : password wajib (daftar / tambah oleh admin)
 */
function validasi_pengguna(array $in, array &$err, $perluPassword = true) {
    $g = function ($k) use ($in) {
        return isset($in[$k]) && is_string($in[$k]) ? trim($in[$k]) : '';
    };
    $d = [
        'username'   => $g('username'),
        'nama'       => $g('nama'),
        'kelas'      => $g('kelas'),
        'no_telepon' => $g('no_telepon'),
        'email'      => $g('email'),
        'password'   => isset($in['password']) && is_string($in['password']) ? $in['password'] : '',
    ];
    $pw2 = isset($in['password2']) && is_string($in['password2']) ? $in['password2'] : $d['password'];

    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $d['username'])) {
        $err[] = 'Username 3–50 karakter: huruf, angka, titik, strip, atau underscore.';
    } else {
        $st = db()->prepare('SELECT COUNT(*) FROM pengguna WHERE username = ?');
        $st->execute([$d['username']]);
        if ((int)$st->fetchColumn() > 0) {
            $err[] = 'Username sudah dipakai, silakan pilih yang lain.';
        }
    }
    if ($perluPassword) {
        if (strlen($d['password']) < MIN_PASSWORD_USER) {
            $err[] = 'Password minimal ' . MIN_PASSWORD_USER . ' karakter.';
        } elseif (strlen($d['password']) > 72) {
            $err[] = 'Password maksimal 72 karakter.';
        } elseif ($d['password'] !== $pw2) {
            $err[] = 'Ulangi password tidak sama.';
        }
    }
    $len = str_len($d['nama']);
    if ($len < 2 || $len > 100) {
        $err[] = 'Nama harus 2–100 karakter.';
    }
    $len = str_len($d['kelas']);
    if ($len < 1 || $len > 30) {
        $err[] = 'Kelas wajib diisi (maksimal 30 karakter).';
    }
    elseif (!kelas_tkj($d['kelas'])) {
        $err[] = 'Peminjaman alat khusus jurusan TKJ. Tulis kelas yang memuat TKJ, contoh: XI TKJ 1.';
    }
    if (!preg_match('/^\+?[0-9][0-9\s\-]{7,18}$/', $d['no_telepon'])) {
        $err[] = 'No telepon tidak valid (8–20 digit, contoh: 081234567890).';
    }
    if ($d['email'] === '' || strlen($d['email']) > 120 || !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) {
        $err[] = 'Alamat email tidak valid.';
    }
    return $d;
}

/* ---------- Data peminjaman ---------- */
function is_terlambat(array $r) {
    return $r['status'] === 'Dipinjam' && !empty($r['batas_kembali']) && strtotime($r['batas_kembali']) < time();
}

// Ambil daftar barang untuk banyak peminjaman sekaligus: [peminjaman_id => [['nama'=>..,'jumlah'=>..], ...]]
function items_for(array $ids) {
    $out = [];
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return $out;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare(
        "SELECT i.peminjaman_id, b.nama, i.jumlah
         FROM peminjaman_item i JOIN barang b ON b.id = i.barang_id
         WHERE i.peminjaman_id IN ($in) ORDER BY i.id"
    );
    $st->execute($ids);
    foreach ($st->fetchAll() as $r) {
        $out[(int)$r['peminjaman_id']][] = ['nama' => $r['nama'], 'jumlah' => (int)$r['jumlah']];
    }
    return $out;
}

function items_teks(array $items, $sep = ', ') {
    $p = [];
    foreach ($items as $it) {
        $p[] = $it['nama'] . ' (' . $it['jumlah'] . ')';
    }
    return implode($sep, $p);
}

function items_total(array $items) {
    $n = 0;
    foreach ($items as $it) {
        $n += $it['jumlah'];
    }
    return $n;
}

/* ---------- Filter data peminjaman (dipakai user, admin, ekspor) ---------- */
function clean_query(array $src) {
    $out = [];
    foreach (['status', 'q', 'dari', 'sampai', 'page'] as $k) {
        if (isset($src[$k]) && is_string($src[$k]) && trim($src[$k]) !== '') {
            $out[$k] = trim($src[$k]);
        }
    }
    return $out;
}

function filter_peminjaman(array $src) {
    $where  = [];
    $params = [];

    $status = isset($src['status']) && is_string($src['status']) ? $src['status'] : '';
    if ($status === 'Dipinjam' || $status === 'Dikembalikan') {
        $where[]           = 'p.status = :status';
        $params[':status'] = $status;
    } elseif ($status === 'Terlambat') {
        $where[]        = "(p.status = 'Dipinjam' AND p.batas_kembali IS NOT NULL AND p.batas_kembali < :now)";
        $params[':now'] = date('Y-m-d H:i:s');
    }

    $q = isset($src['q']) && is_string($src['q']) ? trim($src['q']) : '';
    if ($q !== '') {
        $where[] = '(p.nama LIKE :q1 OR p.kelas LIKE :q2 OR p.guru_mapel LIKE :q3 OR p.ruangan LIKE :q4 OR p.email LIKE :q5'
                 . ' OR EXISTS (SELECT 1 FROM peminjaman_item i JOIN barang b ON b.id = i.barang_id'
                 . ' WHERE i.peminjaman_id = p.id AND b.nama LIKE :q6))';
        for ($i = 1; $i <= 6; $i++) {
            $params[':q' . $i] = '%' . $q . '%';
        }
    }

    foreach (['dari' => '>=', 'sampai' => '<='] as $key => $op) {
        $v = isset($src[$key]) && is_string($src[$key]) ? trim($src[$key]) : '';
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            $where[]            = 'p.tanggal_pinjam ' . $op . ' :' . $key;
            $params[':' . $key] = $v . ($key === 'dari' ? ' 00:00:00' : ' 23:59:59');
        }
    }

    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

/* ---------- Upload foto dokumentasi ---------- */
function simpan_foto(array $f, &$err) {
    if (!isset($f['error']) || is_array($f['error'])) {
        $err = 'Berkas foto tidak valid.';
        return null;
    }
    if ($f['error'] === UPLOAD_ERR_NO_FILE) {
        $err = 'Foto dokumentasi wajib diunggah.';
        return null;
    }
    if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
        $err = 'Ukuran foto terlalu besar (maksimal 5 MB).';
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        $err = 'Foto gagal diunggah. Silakan coba lagi.';
        return null;
    }
    if ($f['size'] > MAX_UPLOAD_BYTES) {
        $err = 'Ukuran foto terlalu besar (maksimal 5 MB).';
        return null;
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        $err = 'Berkas foto tidak valid.';
        return null;
    }

    $info = @getimagesize($f['tmp_name']);
    $map  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
    if (defined('IMAGETYPE_WEBP')) {
        $map[IMAGETYPE_WEBP] = 'webp';
    }
    if ($info === false || !isset($map[$info[2]])) {
        $err = 'Dokumentasi harus berupa gambar JPG, PNG, atau WEBP.';
        return null;
    }

    if (!is_dir(UPLOAD_DIR) || !is_writable(UPLOAD_DIR)) {
        error_log('Folder uploads tidak dapat ditulis: ' . UPLOAD_DIR);
        $err = 'Folder penyimpanan foto belum bisa ditulis server. Hubungi admin.';
        return null;
    }

    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $map[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], UPLOAD_DIR . $name)) {
        $err = 'Foto gagal disimpan di server.';
        return null;
    }
    return $name;
}

/* ---------- Kerangka halaman ---------- */
// $auto = true : halaman ini memanggil pengecekan keterlambatan secara berkala (dipakai di halaman admin)
function page_start($title, $base = '', $nav = '', $auto = false) {
    $GLOBALS['_page_base'] = $base;
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . e($title) . ' · ' . e(APP_NAME) . '</title>'
       . '<link rel="icon" type="image/png" href="' . e($base) . 'assets/logo-smkn13.png">'
       . '<meta name="theme-color" content="#1B1B1B">'
       . '<link rel="stylesheet" href="' . e($base) . 'assets/style.css">'
       . '<link rel="stylesheet" href="' . e($base) . 'assets/tema.css?v=8"></head>'
       . '<body class="tema" data-base="' . e($base) . '"' . ($auto ? ' data-auto="1"' : '') . '>'
       . '<header class="topbar"><div class="wrap topbar-in">'
       . '<a class="brand" href="' . e($base) . 'beranda.html" title="Ke beranda">'
       . '<img class="brand-logo" src="' . e($base) . 'assets/logo-smkn13.png" width="40" height="40" alt="Logo SMKN 13 Bandung">'
       . '<span>' . e(APP_NAME) . '</span></a>'
       . '<nav class="nav">' . $nav . '</nav></div></header><main class="wrap">';
}

function page_end() {
    $base = $GLOBALS['_page_base'] ?? '';
    echo '</main><footer class="foot">' . e(APP_NAME) . ' &middot; ' . date('Y') . '</footer>'
       . '<script src="' . e($base) . 'assets/app.js"></script>'
       . '<script src="' . e($base) . 'assets/tema.js?v=8" defer></script></body></html>';
}

// Menu halaman user (TIDAK ada tautan ke admin)
function nav_user($aktif = '') {
    $u = current_user();
    if (!$u) {
        return '';
    }
    return '<a href="beranda.html">Beranda</a>'
         . '<a class="' . ($aktif === 'pinjam' ? 'active' : '') . '" href="index.php">Peminjaman</a>'
         . '<form method="post" action="logout.php">' . csrf_field()
         . '<button type="submit">Keluar (' . e($u['username']) . ')</button></form>';
}

// Menu halaman admin
function nav_admin($aktif = '') {
    $a = function ($key, $href, $label) use ($aktif) {
        return '<a class="' . ($aktif === $key ? 'active' : '') . '" href="' . $href . '">' . $label . '</a>';
    };
    return $a('data', 'index.php', 'Data Peminjaman')
         . $a('pengingat', 'pengingat.php', 'Pengingat')
         . $a('pengguna', 'pengguna.php', 'Pengguna')
         . $a('email', 'email.php', 'Pengaturan Email')
         . $a('wa', 'whatsapp.php', 'Pengaturan WA')
         . '<a href="../index.php">Halaman User</a>'
         . '<form method="post" action="logout.php">' . csrf_field()
         . '<button type="submit">Keluar (' . e($_SESSION['admin_user'] ?? 'admin') . ')</button></form>';
}
