<?php
require __DIR__ . '/includes/functions.php';

if (is_user() && current_user()) {
    header('Location: index.php');
    exit;
}
if (!USER_REGISTRASI) {
    flash_set('error', 'Pendaftaran mandiri dinonaktifkan. Minta akun kepada admin/teknisi.');
    header('Location: login.php');
    exit;
}

$errors = [];
$old = ['username' => '', 'nama' => '', 'kelas' => '', 'no_telepon' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $d = validasi_pengguna($_POST, $errors, true);
    foreach ($old as $k => $unused) {
        $old[$k] = $d[$k];
    }

    if (!$errors) {
        try {
            $st = db()->prepare(
                'INSERT INTO pengguna (username, password_hash, nama, kelas, no_telepon, email, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $st->execute([
                $d['username'], password_hash($d['password'], PASSWORD_DEFAULT),
                $d['nama'], $d['kelas'], $d['no_telepon'], $d['email'], date('Y-m-d H:i:s'),
            ]);
            flash_set('ok', 'Akun berhasil dibuat. Silakan masuk.');
            header('Location: login.php');
            exit;
        } catch (PDOException $ex) {
            error_log('Daftar gagal: ' . $ex->getMessage());
            $errors[] = 'Akun gagal dibuat (username mungkin sudah dipakai). Silakan coba lagi.';
        }
    }
}

page_start('Daftar', '', '<a href="beranda.html">Beranda</a><a href="login.php">Masuk</a>');
?>
<div class="login-box" style="max-width:480px">
  <div class="card">
    <h1>Buat <span data-rough="highlight">Akun</span></h1>
    <p>Isi data berikut sekali saja. Data ini akan terisi otomatis saat meminjam.</p>

    <?php if ($errors): ?>
      <div class="alert alert-error">Periksa kembali isian kamu:
        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="field">
        <label for="nama">Nama lengkap</label>
        <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($old['nama']) ?>">
      </div>
      <div class="row2">
        <div class="field">
          <label for="kelas">Kelas</label>
          <input type="text" id="kelas" name="kelas" maxlength="30" placeholder="XI TKJ 1" required value="<?= e($old['kelas']) ?>">
        </div>
        <div class="field">
          <label for="no_telepon">No Telepon</label>
          <input type="tel" id="no_telepon" name="no_telepon" maxlength="20" placeholder="0812xxxxxxx" required value="<?= e($old['no_telepon']) ?>">
        </div>
      </div>
      <div class="field">
        <label for="email">Alamat email</label>
        <input type="email" id="email" name="email" maxlength="120" placeholder="nama@gmail.com" required value="<?= e($old['email']) ?>">
        <div class="hint">Pesan pengingat pengembalian akan dikirim ke email ini.</div>
      </div>
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" maxlength="50" required value="<?= e($old['username']) ?>">
        <div class="hint">Huruf, angka, titik, strip, atau underscore (minimal 3 karakter).</div>
      </div>
      <div class="row2">
        <div class="field">
          <label for="password">Password</label>
          <input type="password" id="password" name="password" minlength="<?= (int)MIN_PASSWORD_USER ?>" maxlength="72" required>
        </div>
        <div class="field">
          <label for="password2">Ulangi password</label>
          <input type="password" id="password2" name="password2" minlength="<?= (int)MIN_PASSWORD_USER ?>" maxlength="72" required>
        </div>
      </div>
      <div class="hint" style="margin:-6px 0 14px">Password minimal <?= (int)MIN_PASSWORD_USER ?> karakter (huruf atau angka).</div>
      <button class="btn btn-block" type="submit">Daftar</button>
    </form>
    <p class="hint center" style="margin-top:16px">Sudah punya akun? <a href="login.php">Masuk</a></p>
  </div>
</div>
<?php page_end();
