<?php
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/mailer.php';
admin_required();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = isset($_POST['aksi']) && is_string($_POST['aksi']) ? $_POST['aksi'] : '';
    $g = function ($k) {
        return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : '';
    };

    if ($aksi === 'simpan') {
        $cur  = mail_cfg();
        $mode = $g('mode');
        $from = mail_bersih_header($g('from'));
        $nama = mail_bersih_header($g('from_name'));
        $host = $g('smtp_host');
        $port = filter_var($g('smtp_port'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $sec  = $g('smtp_secure');
        $user = mail_bersih_header($g('smtp_user'));
        // Google menampilkan sandi aplikasi dengan spasi (abcd efgh ...): spasi dibuang otomatis
        $pass = isset($_POST['smtp_pass']) && is_string($_POST['smtp_pass']) ? preg_replace('/\s+/', '', $_POST['smtp_pass']) : '';
        $verify = isset($_POST['smtp_verify']) ? '1' : '0';

        if ($mode !== 'log' && $mode !== 'smtp') {
            $errors[] = 'Mode pengiriman tidak valid.';
        }
        if ($from === '' || strlen($from) > 120 || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Alamat email pengirim tidak valid.';
        }
        $len = str_len($nama);
        if ($len < 1 || $len > 80) {
            $errors[] = 'Nama pengirim wajib diisi (maksimal 80 karakter).';
        }
        if (!preg_match('/^[A-Za-z0-9.\-]{3,100}$/', $host)) {
            $errors[] = 'Server SMTP tidak valid (contoh: smtp.gmail.com).';
        }
        if ($port === false) {
            $errors[] = 'Port harus angka 1–65535 (Gmail: 465).';
        }
        if ($sec !== 'ssl' && $sec !== 'tls' && $sec !== '') {
            $errors[] = 'Jenis enkripsi tidak valid.';
        }
        if (strlen($user) > 120) {
            $errors[] = 'Username SMTP terlalu panjang.';
        }
        if (strlen($pass) > 100) {
            $errors[] = 'Sandi aplikasi terlalu panjang.';
        }
        $passAkhir = $pass !== '' ? $pass : $cur['pass'];
        if ($mode === 'smtp' && ($user === '' || $passAkhir === '')) {
            $errors[] = 'Untuk mengirim sungguhan, Gmail pengirim dan sandi aplikasi wajib diisi.';
        }

        if (!$errors) {
            setting_set('mail_mode', $mode);
            setting_set('mail_from', $from);
            setting_set('mail_from_name', $nama);
            setting_set('smtp_host', $host);
            setting_set('smtp_port', (string)$port);
            setting_set('smtp_secure', $sec);
            setting_set('smtp_user', $user);
            if ($pass !== '') {          // kosong = pertahankan sandi yang sudah tersimpan
                setting_set('smtp_pass', $pass);
            }
            setting_set('smtp_verify', $verify);
            flash_set('ok', 'Pengaturan email disimpan. Coba kirim email uji untuk memastikan.');
            header('Location: email.php');
            exit;
        }
    } elseif ($aksi === 'uji') {
        @set_time_limit(60);
        list($ok, $msg) = kirim_email(
            $g('email'),
            'Uji email - ' . APP_NAME,
            "Halo,\n\nIni email uji dari " . APP_NAME . ".\nJika kamu membaca ini, pengiriman email berfungsi.\n\nWaktu: " . date('d-m-Y H:i:s') . "\n"
        );
        flash_set($ok ? 'ok' : 'error', 'Email uji: ' . $msg . '.');
        header('Location: email.php');
        exit;
    } elseif ($aksi === 'reset') {
        $k = mail_kunci();
        db()->prepare('DELETE FROM pengaturan WHERE k IN (' . implode(',', array_fill(0, count($k), '?')) . ')')->execute($k);
        flash_set('ok', 'Pengaturan dari halaman ini dihapus. Sekarang memakai nilai dari includes/config_fitur.php.');
        header('Location: email.php');
        exit;
    } else {
        flash_set('error', 'Permintaan tidak valid.');
        header('Location: email.php');
        exit;
    }
}

$c = mail_cfg();
// Bila form gagal divalidasi, tampilkan kembali isian terakhir (sandi tidak pernah ditampilkan)
$f = [
    'mode'      => isset($_POST['mode']) && $errors ? (string)$_POST['mode'] : $c['mode'],
    'from'      => $errors ? ($_POST['from'] ?? '') : $c['from'],
    'from_name' => $errors ? ($_POST['from_name'] ?? '') : $c['from_name'],
    'host'      => $errors ? ($_POST['smtp_host'] ?? '') : $c['host'],
    'port'      => $errors ? ($_POST['smtp_port'] ?? '') : $c['port'],
    'secure'    => $errors ? ($_POST['smtp_secure'] ?? '') : $c['secure'],
    'user'      => $errors ? ($_POST['smtp_user'] ?? '') : $c['user'],
    'verify'    => $errors ? isset($_POST['smtp_verify']) : $c['verify'],
];
foreach (['mode', 'from', 'from_name', 'host', 'port', 'secure', 'user'] as $k) {
    $f[$k] = is_string($f[$k]) || is_int($f[$k]) ? (string)$f[$k] : '';
}
if ($f['mode'] === 'mail') {      // 'mail' hanya bisa diatur lewat file; di halaman ini tampil sebagai uji coba
    $f['mode'] = 'log';
}
$sudahAdaSandi = $c['pass'] !== '';

page_start('Pengaturan Email', '../', nav_admin('email'), true);
?>
<section class="hero">
  <h1>Pengaturan Email</h1>
  <p>Akun Gmail pengirim untuk notifikasi keterlambatan. Cukup diisi sekali di sini. Email setiap peminjam otomatis diambil dari data mereka sendiri.</p>
</section>

<?= flash_show() ?>

<?php if ($errors): ?>
  <div class="alert alert-error">Periksa kembali isian:
    <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<div class="grid2">
  <section class="card">
    <div class="card-head">
      <h2>Akun Pengirim</h2>
      <span class="pill <?= $c['mode'] === 'smtp' ? 'pill-ok' : 'pill-bad' ?>"><?= $c['mode'] === 'smtp' ? 'Kirim sungguhan' : 'Mode uji coba' ?></span>
    </div>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">

      <div class="field">
        <label for="mode">Mode pengiriman</label>
        <select id="mode" name="mode">
          <option value="smtp" <?= $f['mode'] === 'smtp' ? 'selected' : '' ?>>Kirim sungguhan (SMTP / Gmail)</option>
          <option value="log" <?= $f['mode'] === 'log' ? 'selected' : '' ?>>Uji coba (hanya dicatat, tidak dikirim)</option>
        </select>
      </div>

      <div class="field">
        <label for="smtp_user">Gmail pengirim</label>
        <input type="email" id="smtp_user" name="smtp_user" maxlength="120" placeholder="akunlab@gmail.com" value="<?= e($f['user']) ?>">
        <div class="hint">Akun inilah yang dipakai untuk login dan mengirim.</div>
      </div>

      <div class="field">
        <label for="smtp_pass">Sandi aplikasi (16 huruf)</label>
        <input type="password" id="smtp_pass" name="smtp_pass" maxlength="120" autocomplete="new-password"
               placeholder="<?= $sudahAdaSandi ? '•••••••• (tersimpan, kosongkan jika tidak diganti)' : 'abcd efgh ijkl mnop' ?>">
        <div class="hint">
          Bukan password login Gmail. Buat di
          <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener">myaccount.google.com/apppasswords</a>.
          Spasi akan dibuang otomatis. Sandi tidak pernah ditampilkan lagi setelah disimpan.
        </div>
      </div>

      <div class="row2">
        <div class="field">
          <label for="from">Alamat pengirim (From)</label>
          <input type="email" id="from" name="from" maxlength="120" required value="<?= e($f['from']) ?>">
        </div>
        <div class="field">
          <label for="from_name">Nama pengirim</label>
          <input type="text" id="from_name" name="from_name" maxlength="80" required value="<?= e($f['from_name']) ?>">
        </div>
      </div>
      <div class="hint" style="margin:-6px 0 14px">Untuk Gmail, alamat pengirim sebaiknya sama dengan Gmail di atas.</div>

      <details class="adv">
        <summary>Pengaturan lanjutan (biarkan untuk Gmail)</summary>
        <div class="row2" style="margin-top:12px">
          <div class="field">
            <label for="smtp_host">Server SMTP</label>
            <input type="text" id="smtp_host" name="smtp_host" maxlength="100" required value="<?= e($f['host']) ?>">
          </div>
          <div class="field">
            <label for="smtp_port">Port</label>
            <input type="number" id="smtp_port" name="smtp_port" min="1" max="65535" required value="<?= e($f['port']) ?>">
          </div>
        </div>
        <div class="field">
          <label for="smtp_secure">Enkripsi</label>
          <select id="smtp_secure" name="smtp_secure">
            <option value="ssl" <?= $f['secure'] === 'ssl' ? 'selected' : '' ?>>SSL (port 465, Gmail)</option>
            <option value="tls" <?= $f['secure'] === 'tls' ? 'selected' : '' ?>>TLS / STARTTLS (port 587)</option>
            <option value="" <?= $f['secure'] === '' ? 'selected' : '' ?>>Tanpa enkripsi (hanya server lokal)</option>
          </select>
        </div>
        <div class="field">
          <label style="font-weight:500"><input type="checkbox" name="smtp_verify" value="1" <?= $f['verify'] ? 'checked' : '' ?>> Periksa sertifikat keamanan server</label>
          <div class="hint">Matikan hanya bila muncul error "certificate verify failed" di jaringan lokal.</div>
        </div>
      </details>

      <button class="btn btn-block" type="submit" style="margin-top:14px">Simpan Pengaturan</button>
    </form>
  </section>

  <div>
    <section class="card">
      <h2>Kirim Email Uji</h2>
      <p class="hint" style="margin-top:-6px">Simpan pengaturan dulu, lalu kirim ke emailmu sendiri.</p>
      <form method="post" class="searchbar" style="margin-bottom:0">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="uji">
        <input type="email" name="email" placeholder="emailkamu@gmail.com" required maxlength="120">
        <button class="btn btn-ghost" type="submit">Kirim uji</button>
      </form>
    </section>

    <section class="card">
      <h2>Status</h2>
      <ul class="kv">
        <li><span>Sumber pengaturan</span><b><?= $c['sumber'] === 'admin' ? 'Halaman ini' : 'File config_fitur.php' ?></b></li>
        <li><span>Mode</span><b><?= e($c['mode']) ?></b></li>
        <li><span>Gmail pengirim</span><b><?= $c['user'] !== '' ? e($c['user']) : '<i>belum diisi</i>' ?></b></li>
        <li><span>Sandi aplikasi</span><b><?= $sudahAdaSandi ? 'tersimpan' : '<i>belum diisi</i>' ?></b></li>
      </ul>
      <?php if ($c['sumber'] === 'admin'): ?>
        <form method="post" onsubmit="return confirm('Hapus pengaturan dari halaman ini dan kembali memakai config_fitur.php?');" style="margin-top:12px">
          <?= csrf_field() ?><input type="hidden" name="aksi" value="reset">
          <button class="btn btn-sm btn-bad" type="submit">Kembalikan ke pengaturan file</button>
        </form>
      <?php endif; ?>
      <p class="hint">Sandi aplikasi tersimpan di database. Jaga akun admin dan jangan bagikan akses database.</p>
    </section>
  </div>
</div>
<?php page_end();
