<?php
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/pengingat.php';
admin_required();

/* ---------- Aksi ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = isset($_POST['aksi']) && is_string($_POST['aksi']) ? $_POST['aksi'] : '';
    $dest = 'pengingat.php';

    if ($aksi === 'kirim') {
        @set_time_limit(60);
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
        if ($id === false) {
            flash_set('error', 'Permintaan tidak valid.');
        } else {
            list($ok, $msg) = kirim_pengingat_id($id, true);
            flash_set($ok ? 'ok' : 'error', 'Pesan untuk peminjaman #' . $id . ': ' . $msg . '.');
        }
        // kembali ke dashboard bila dipicu dari sana
        if (isset($_POST['return']) && is_string($_POST['return'])) {
            $ret = [];
            parse_str($_POST['return'], $ret);
            $back = clean_query($ret);
            $dest = 'index.php' . ($back ? '?' . http_build_query($back) : '');
        }
    } elseif ($aksi === 'semua') {
        @set_time_limit(180);
        $h = jalankan_pengingat(50);
        flash_set($h['gagal'] > 0 ? 'error' : 'ok', 'Selesai: ' . $h['terkirim'] . ' pesan diproses, ' . $h['gagal'] . ' gagal/tanpa tujuan.');
    } elseif ($aksi === 'toggle') {
        $baru = setting_get('pengingat_aktif', '1') === '1' ? '0' : '1';
        setting_set('pengingat_aktif', $baru);
        flash_set('ok', 'Pengingat otomatis ' . ($baru === '1' ? 'DIAKTIFKAN.' : 'DINONAKTIFKAN.'));
    } elseif ($aksi === 'uji') {
        $to = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
        list($ok, $msg) = kirim_email(
            $to,
            'Uji email - ' . APP_NAME,
            "Halo,\n\nIni email uji dari " . APP_NAME . ".\nJika kamu membaca ini, pengiriman email berfungsi.\n\nWaktu: " . date('d-m-Y H:i:s') . "\n"
        );
        flash_set($ok ? 'ok' : 'error', 'Email uji: ' . $msg . '.');
    } else {
        flash_set('error', 'Permintaan tidak valid.');
    }

    header('Location: ' . $dest);
    exit;
}

/* ---------- Data ---------- */
$aktif   = setting_get('pengingat_aktif', '1') === '1';
$lastRun = (int)setting_get('last_auto_run', '0');

$st = db()->prepare(
    "SELECT * FROM peminjaman
     WHERE status = 'Dipinjam' AND batas_kembali IS NOT NULL AND batas_kembali < ?
     ORDER BY batas_kembali ASC LIMIT 200"
);
$st->execute([date('Y-m-d H:i:s')]);
$rows     = $st->fetchAll();
$itemsMap = items_for(array_column($rows, 'id'));
$belum    = 0;
foreach ($rows as $r) {
    if ($r['pengingat_at'] === null) {
        $belum++;
    }
}

$mc = mail_cfg();
$wc = wa_cfg();
$modeLabel = ['log' => 'Uji coba (dicatat ke log, belum dikirim)', 'smtp' => 'SMTP', 'mail' => 'Fungsi mail() PHP'];

page_start('Pengingat', '../', nav_admin('pengingat'), true);
?>
<section class="hero">
  <h1>Pengingat Keterlambatan</h1>
  <p>Pesan email<?= $wc['aktif'] ? ' dan WhatsApp' : '' ?> otomatis dikirim ke peminjam begitu melewati jam selesai dan belum dikembalikan.</p>
</section>

<?= flash_show() ?>

<?php if ($mc['mode'] === 'log'): ?>
  <div class="alert alert-error">
    <strong>Mode uji coba.</strong> Email belum benar-benar dikirim, hanya dicatat di <code>includes/mail.log</code>.
    Untuk mengirim sungguhan, isi akun pengirim di halaman <a href="email.php">Pengaturan Email</a>.
  </div>
<?php endif; ?>

<div class="grid2">
  <section class="card">
    <div class="card-head">
      <h2>Pengingat Otomatis</h2>
      <span class="pill <?= $aktif ? 'pill-ok' : 'pill-off' ?>"><?= $aktif ? 'Aktif' : 'Nonaktif' ?></span>
    </div>
    <ul class="kv">
      <li><span>Cara kirim</span><b><?= e($modeLabel[$mc['mode']] ?? $mc['mode']) ?></b></li>
      <li><span>Pengirim</span><b><?= e($mc['from']) ?></b></li>
      <li><span>WhatsApp otomatis</span><b><?= $wc['aktif'] ? 'Aktif' : 'Nonaktif' ?> · <a href="whatsapp.php">atur</a></b></li>
      <li><span>Pengecekan terakhir</span><b><?= $lastRun > 0 ? e(tgl(date('Y-m-d H:i:s', $lastRun))) : 'belum pernah' ?></b></li>
      <li><span>Menunggu diingatkan</span><b><?= $belum ?></b></li>
    </ul>
    <p class="hint">Dicek otomatis setiap ada halaman website yang dibuka dan tiap 1 menit selama halaman admin terbuka. Tiap peminjaman hanya diingatkan sekali.</p>
    <div class="actions">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="toggle">
        <button class="btn btn-sm <?= $aktif ? 'btn-bad' : 'btn-ok' ?>" type="submit"><?= $aktif ? 'Nonaktifkan' : 'Aktifkan' ?></button>
      </form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="aksi" value="semua">
        <button class="btn btn-sm btn-warn" type="submit" <?= $belum === 0 ? 'disabled' : '' ?>>✉ Kirim ke semua yang belum diingatkan</button>
      </form>
    </div>
  </section>

  <section class="card">
    <h2>Kirim Email Uji</h2>
    <p class="hint" style="margin-top:-6px">Pastikan pengaturan email benar sebelum dipakai ke peminjam.</p>
    <form method="post" class="searchbar" style="margin-bottom:0">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="uji">
      <input type="email" name="email" placeholder="emailkamu@gmail.com" required maxlength="120">
      <button class="btn btn-ghost" type="submit">Kirim uji</button>
    </form>
  </section>
</div>

<section class="card">
  <div class="card-head"><h2>Peminjaman Terlambat <small class="sub" style="display:inline">(<?= count($rows) ?>)</small></h2></div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Peminjam</th><th>Barang</th><th>Batas kembali</th><th>Pesan</th><th>Aksi</th></tr></thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="5" class="empty">Tidak ada peminjaman yang terlambat. 🎉</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r):
          $its = $itemsMap[(int)$r['id']] ?? [];
          $wa  = wa_link($r['no_telepon'], pesan_wa($r, $its));
      ?>
        <tr class="row-late">
          <td>
            <strong><?= e($r['nama']) ?></strong><small><?= e($r['kelas']) ?> · <?= e($r['ruangan']) ?></small>
            <small><?= !empty($r['email']) ? e($r['email']) : '<i>tanpa email</i>' ?></small>
          </td>
          <td>
            <ul class="items"><?php foreach ($its as $it): ?><li><?= e($it['nama']) ?> <b>&times;<?= (int)$it['jumlah'] ?></b></li><?php endforeach; ?></ul>
          </td>
          <td><?= e(tgl($r['batas_kembali'])) ?><small>Terlambat <?= e(durasi_telat($r['batas_kembali'])) ?></small></td>
          <td>
            <?php if ($r['pengingat_at']): ?>
              <?= e($r['pengingat_status']) ?><small><?= e(tgl($r['pengingat_at'])) ?></small>
            <?php else: ?>belum dikirim<?php endif; ?>
          </td>
          <td>
            <div class="actions">
              <form method="post"><?= csrf_field() ?>
                <input type="hidden" name="aksi" value="kirim"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <button class="btn btn-sm btn-warn" type="submit"><?= $r['pengingat_at'] ? '✉ Kirim ulang' : '✉ Kirim' ?></button>
              </form>
              <?php if ($wa): ?><a class="btn btn-sm btn-ghost" href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php page_end();
