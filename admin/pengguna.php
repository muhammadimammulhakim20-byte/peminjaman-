<?php
require __DIR__ . '/../includes/functions.php';
admin_required();

$errors = [];
$old = ['username' => '', 'nama' => '', 'kelas' => '', 'no_telepon' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = isset($_POST['aksi']) && is_string($_POST['aksi']) ? $_POST['aksi'] : '';
    $id   = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);

    if ($aksi === 'tambah') {
        $d = validasi_pengguna($_POST, $errors, true);
        foreach ($old as $k => $unused) {
            $old[$k] = $d[$k];
        }
        if (!$errors) {
            try {
                db()->prepare(
                    'INSERT INTO pengguna (username, password_hash, nama, kelas, no_telepon, email, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $d['username'], password_hash($d['password'], PASSWORD_DEFAULT),
                    $d['nama'], $d['kelas'], $d['no_telepon'], $d['email'], date('Y-m-d H:i:s'),
                ]);
                flash_set('ok', 'Pengguna "' . $d['username'] . '" berhasil ditambahkan.');
                header('Location: pengguna.php');
                exit;
            } catch (PDOException $ex) {
                error_log('Tambah pengguna gagal: ' . $ex->getMessage());
                $errors[] = 'Pengguna gagal ditambahkan.';
            }
        }
    } elseif ($aksi === 'reset' && $id !== false) {
        $pw = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
        if (strlen($pw) < MIN_PASSWORD_USER || strlen($pw) > 72) {
            flash_set('error', 'Password baru harus ' . MIN_PASSWORD_USER . '–72 karakter.');
        } else {
            db()->prepare('UPDATE pengguna SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $id]);
            flash_set('ok', 'Password pengguna #' . $id . ' berhasil diganti.');
        }
        header('Location: pengguna.php');
        exit;
    } elseif ($aksi === 'hapus' && $id !== false) {
        // Riwayat peminjaman tetap tersimpan, hanya tautan ke akunnya dilepas
        db()->prepare('UPDATE peminjaman SET pengguna_id = NULL WHERE pengguna_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM pengguna WHERE id = ?')->execute([$id]);
        flash_set('ok', 'Pengguna #' . $id . ' dihapus (riwayat peminjamannya tetap ada).');
        header('Location: pengguna.php');
        exit;
    } else {
        flash_set('error', 'Permintaan tidak valid.');
        header('Location: pengguna.php');
        exit;
    }
}

$q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
if ($q !== '') {
    $st = db()->prepare(
        "SELECT u.*, (SELECT COUNT(*) FROM peminjaman p WHERE p.pengguna_id = u.id) AS jml
         FROM pengguna u WHERE u.username LIKE ? OR u.nama LIKE ? OR u.kelas LIKE ? OR u.email LIKE ?
         ORDER BY u.nama LIMIT 500"
    );
    $st->execute(['%' . $q . '%', '%' . $q . '%', '%' . $q . '%', '%' . $q . '%']);
} else {
    $st = db()->query(
        "SELECT u.*, (SELECT COUNT(*) FROM peminjaman p WHERE p.pengguna_id = u.id) AS jml
         FROM pengguna u ORDER BY u.nama LIMIT 500"
    );
}
$users = $st->fetchAll();

page_start('Pengguna', '../', nav_admin('pengguna'), true);
?>
<section class="hero">
  <h1>Pengguna (Peminjam)</h1>
  <p>Akun yang bisa masuk ke halaman peminjaman.
     Pendaftaran mandiri: <strong><?= USER_REGISTRASI ? 'dibuka' : 'ditutup' ?></strong> (diatur di <code>includes/config_fitur.php</code>).</p>
</section>

<?= flash_show() ?>

<div class="grid2">
  <section class="card">
    <h2>Tambah Pengguna</h2>
    <?php if ($errors): ?>
      <div class="alert alert-error">Periksa kembali isian:
        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="aksi" value="tambah">
      <div class="field"><label for="nama">Nama lengkap</label>
        <input type="text" id="nama" name="nama" maxlength="100" required value="<?= e($old['nama']) ?>"></div>
      <div class="row2">
        <div class="field"><label for="kelas">Kelas</label>
          <input type="text" id="kelas" name="kelas" maxlength="30" required value="<?= e($old['kelas']) ?>"></div>
        <div class="field"><label for="no_telepon">No Telepon</label>
          <input type="tel" id="no_telepon" name="no_telepon" maxlength="20" required value="<?= e($old['no_telepon']) ?>"></div>
      </div>
      <div class="field"><label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="120" required value="<?= e($old['email']) ?>"></div>
      <div class="row2">
        <div class="field"><label for="username">Username</label>
          <input type="text" id="username" name="username" maxlength="50" required value="<?= e($old['username']) ?>"></div>
        <div class="field"><label for="password">Password (min. <?= (int)MIN_PASSWORD_USER ?>)</label>
          <input type="password" id="password" name="password" minlength="<?= (int)MIN_PASSWORD_USER ?>" maxlength="72" required></div>
      </div>
      <button class="btn btn-block" type="submit">Tambah Pengguna</button>
    </form>
  </section>

  <section class="card">
    <h2>Cari Pengguna</h2>
    <form class="searchbar" method="get" action="pengguna.php" style="margin-bottom:0">
      <input type="search" name="q" placeholder="Nama, username, kelas, email" value="<?= e($q) ?>">
      <button class="btn btn-ghost" type="submit">Cari</button>
    </form>
    <p class="hint">Total ditampilkan: <?= count($users) ?> pengguna.</p>
  </section>
</div>

<section class="card">
  <div class="table-wrap">
    <table>
      <thead><tr><th>Pengguna</th><th>Kontak</th><th>Peminjaman</th><th>Ganti password</th><th>Hapus</th></tr></thead>
      <tbody>
      <?php if (!$users): ?>
        <tr><td colspan="5" class="empty">Belum ada pengguna.</td></tr>
      <?php endif; ?>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><strong><?= e($u['nama']) ?></strong><small><?= e($u['username']) ?> · <?= e($u['kelas']) ?></small></td>
          <td><?= e($u['email']) ?><small><?= e($u['no_telepon']) ?></small></td>
          <td><?= (int)$u['jml'] ?>×</td>
          <td>
            <form class="mini-form" method="post">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="reset"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <input type="password" name="password" placeholder="Password baru" minlength="<?= (int)MIN_PASSWORD_USER ?>" maxlength="72" required aria-label="Password baru untuk <?= e($u['username']) ?>">
              <button class="btn btn-sm" type="submit">Ganti</button>
            </form>
          </td>
          <td>
            <form class="mini-form" method="post" onsubmit="return confirm('Hapus pengguna <?= e(addslashes($u['username'])) ?>? Riwayat peminjamannya tetap tersimpan.');">
              <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
              <button class="btn btn-sm btn-bad" type="submit">Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_end();
