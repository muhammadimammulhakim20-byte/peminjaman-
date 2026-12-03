<?php
require __DIR__ . '/includes/functions.php';
user_required();
$user = current_user();
if (!$user) {            // akun sudah dihapus admin
    header('Location: login.php');
    exit;
}

$errors = [];
$hariIni = date('Y-m-d');
$old = [
    'nama' => $user['nama'], 'kelas' => $user['kelas'], 'no_telepon' => $user['no_telepon'],
    'email' => $user['email'], 'guru_mapel' => '', 'ruangan' => '',
    'tanggal_pakai' => $hariIni, 'jam_mulai' => date('H:i', (int)(floor(time() / 300) * 300)), 'jam_selesai' => '',
];
$itemRows = [['barang_id' => '', 'jumlah' => '1']];

$barangList = db()->query('SELECT id, nama FROM barang ORDER BY nama')->fetchAll();
$barangOk = [];
foreach ($barangList as $b) {
    $barangOk[(int)$b['id']] = true;
}

function opsi_barang(array $list, $dipilih = '') {
    $h = '<option value="">— Pilih barang —</option>';
    foreach ($list as $b) {
        $h .= '<option value="' . (int)$b['id'] . '"' . ((string)$b['id'] === (string)$dipilih ? ' selected' : '') . '>' . e($b['nama']) . '</option>';
    }
    return $h;
}

/* ---------- Proses form peminjaman ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && !empty($_SERVER['CONTENT_LENGTH'])) {
        $errors[] = 'Ukuran data yang dikirim melebihi batas server. Gunakan foto dengan ukuran lebih kecil.';
    } else {
        csrf_check();

        foreach ($old as $k => $unused) {
            $v = $_POST[$k] ?? '';
            $old[$k] = is_string($v) ? trim($v) : '';
        }

        $len = str_len($old['nama']);
        if ($len < 2 || $len > 100) {
            $errors[] = 'Nama harus 2–100 karakter.';
        }
        $len = str_len($old['kelas']);
        if ($len < 1 || $len > 30) {
            $errors[] = 'Kelas wajib diisi (maksimal 30 karakter).';
        }
        elseif (!kelas_tkj($old['kelas'])) {
            $errors[] = 'Peminjaman alat khusus jurusan TKJ. Tulis kelas yang memuat TKJ, contoh: XI TKJ 1.';
        }
        if (!preg_match('/^\+?[0-9][0-9\s\-]{7,18}$/', $old['no_telepon'])) {
            $errors[] = 'No telepon tidak valid (8–20 digit, contoh: 081234567890).';
        }
        if ($old['email'] === '' || strlen($old['email']) > 120 || !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Alamat email tidak valid.';
        }
        $len = str_len($old['guru_mapel']);
        if ($len < 2 || $len > 100) {
            $errors[] = 'Nama guru mapel harus 2–100 karakter.';
        }
        $len = str_len($old['ruangan']);
        if ($len < 1 || $len > 50) {
            $errors[] = 'Ruangan wajib diisi (maksimal 50 karakter).';
        }

        /* --- Tanggal & jam --- */
        $tp = $old['tanggal_pakai'];
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $tp, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            $errors[] = 'Tanggal pemakaian tidak valid.';
        } elseif ($tp < $hariIni) {
            $errors[] = 'Tanggal pemakaian tidak boleh sebelum hari ini.';
        } elseif ($tp > date('Y-m-d', strtotime('+' . (int)MAX_HARI_KEDEPAN . ' days'))) {
            $errors[] = 'Tanggal pemakaian maksimal ' . (int)MAX_HARI_KEDEPAN . ' hari ke depan.';
        }
        $reJam = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $jamOk = true;
        if (!preg_match($reJam, $old['jam_mulai']) || !preg_match($reJam, $old['jam_selesai'])) {
            $errors[] = 'Jam mulai dan jam selesai wajib diisi (format JJ:MM).';
            $jamOk = false;
        } elseif ($old['jam_selesai'] <= $old['jam_mulai']) {
            $errors[] = 'Jam selesai harus lebih besar dari jam mulai.';
            $jamOk = false;
        }
        if ($jamOk && $tp === $hariIni && $old['jam_selesai'] <= date('H:i')) {
            $errors[] = 'Jam selesai sudah terlewat. Pilih jam yang masih berjalan.';
        }

        /* --- Daftar barang (maks. MAX_ITEM baris) --- */
        $rawB = isset($_POST['barang_id']) && is_array($_POST['barang_id']) ? array_slice($_POST['barang_id'], 0, MAX_ITEM + 10) : [];
        $rawJ = isset($_POST['jumlah']) && is_array($_POST['jumlah']) ? $_POST['jumlah'] : [];
        $itemRows = [];
        $items = [];      // barang_id => jumlah (digabung bila barang sama dipilih dua kali)
        $dipilih = 0;
        foreach ($rawB as $i => $b) {
            $b = is_string($b) ? trim($b) : '';
            $j = isset($rawJ[$i]) && is_string($rawJ[$i]) ? trim($rawJ[$i]) : '1';
            $itemRows[] = ['barang_id' => $b, 'jumlah' => $j];
            if ($b === '') {
                continue;
            }
            $dipilih++;
            $bid = filter_var($b, FILTER_VALIDATE_INT);
            $jml = filter_var($j, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]);
            if ($bid === false || !isset($barangOk[$bid])) {
                $errors[] = 'Ada barang yang tidak valid pada baris ' . ($i + 1) . '.';
            } elseif ($jml === false) {
                $errors[] = 'Jumlah pada baris ' . ($i + 1) . ' harus angka 1–50.';
            } else {
                $items[$bid] = ($items[$bid] ?? 0) + $jml;
            }
        }
        if (!$itemRows) {
            $itemRows[] = ['barang_id' => '', 'jumlah' => '1'];
        }
        if ($dipilih === 0) {
            $errors[] = 'Pilih minimal 1 barang yang dipinjam.';
        } elseif ($dipilih > MAX_ITEM) {
            $errors[] = 'Maksimal ' . (int)MAX_ITEM . ' barang dalam satu peminjaman.';
        }
        foreach ($items as $bid => $jml) {
            if ($jml > 50) {
                $errors[] = 'Total jumlah satu jenis barang maksimal 50.';
                break;
            }
        }

        /* --- Foto --- */
        $foto = null;
        if (!$errors) {
            $err = '';
            $foto = simpan_foto($_FILES['dokumentasi'] ?? [], $err);
            if ($foto === null) {
                $errors[] = $err;
            }
        }

        /* --- Simpan --- */
        if (!$errors) {
            $pdo = db();
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare(
                    'INSERT INTO peminjaman
                     (pengguna_id, nama, kelas, no_telepon, email, dokumentasi, guru_mapel, ruangan, status,
                      tanggal_pinjam, tanggal_pakai, jam_mulai, jam_selesai, batas_kembali)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Dipinjam", ?, ?, ?, ?, ?)'
                );
                $st->execute([
                    $user['id'], $old['nama'], $old['kelas'], $old['no_telepon'], $old['email'], $foto,
                    $old['guru_mapel'], $old['ruangan'], date('Y-m-d H:i:s'),
                    $tp, $old['jam_mulai'] . ':00', $old['jam_selesai'] . ':00', $tp . ' ' . $old['jam_selesai'] . ':00',
                ]);
                $pid = (int)$pdo->lastInsertId();
                $si = $pdo->prepare('INSERT INTO peminjaman_item (peminjaman_id, barang_id, jumlah) VALUES (?, ?, ?)');
                foreach ($items as $bid => $jml) {
                    $si->execute([$pid, $bid, $jml]);
                }
                $pdo->commit();

                flash_set('ok', 'Peminjaman berhasil dicatat. Kembalikan barang sebelum jam ' . $old['jam_selesai'] . '.');
                header('Location: index.php');
                exit;
            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Insert gagal: ' . $ex->getMessage());
                @unlink(UPLOAD_DIR . $foto);
                $errors[] = 'Data gagal disimpan. Silakan coba lagi atau hubungi admin.';
            }
        }
    }
}

/* ---------- Data tampilan ---------- */
$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : '';
if ($status !== 'Dipinjam' && $status !== 'Dikembalikan') {
    $status = '';
}
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

list($whereSql, $params) = filter_peminjaman(['status' => $status, 'q' => $q]);
$st = db()->prepare(
    "SELECT p.id, p.nama, p.kelas, p.ruangan, p.status, p.tanggal_pinjam, p.tanggal_kembali,
            p.tanggal_pakai, p.jam_mulai, p.jam_selesai, p.batas_kembali
     FROM peminjaman p
     $whereSql ORDER BY p.tanggal_pinjam DESC, p.id DESC LIMIT 30"
);
$st->execute($params);
$rows  = $st->fetchAll();
$itemsMap = items_for(array_column($rows, 'id'));

$aktif = (int)db()->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'Dipinjam'")->fetchColumn();

function tab_url($s, $q) {
    $p = [];
    if ($s !== '') { $p['status'] = $s; }
    if ($q !== '') { $p['q'] = $q; }
    return 'index.php' . ($p ? '?' . http_build_query($p) : '') . '#status';
}

page_start('Peminjaman', '', nav_user('pinjam'));
?>
<section class="hero">
  <h1>Peminjaman <span data-rough="underline">Perangkat Jaringan</span></h1>
  <p>Halo, <strong><?= e($user['nama']) ?></strong>. Isi formulir untuk meminjam alat. Saat ini ada <strong><?= $aktif ?></strong> peminjaman yang belum dikembalikan.</p>
</section>

<?= flash_show() ?>

<div class="layout">
  <section class="card">
    <h2>Form <span data-rough="underline" data-rough-color="#FFD700">Peminjaman</span></h2>

    <?php if ($errors): ?>
      <div class="alert alert-error">Periksa kembali isian kamu:
        <ul><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data" autocomplete="off">
      <?= csrf_field() ?>

      <div class="field">
        <label for="nama">Nama</label>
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
        <label for="email">Alamat Email</label>
        <input type="email" id="email" name="email" maxlength="120" placeholder="nama@gmail.com" required value="<?= e($old['email']) ?>">
        <div class="hint">Pengingat pengembalian akan dikirim ke email ini.</div>
      </div>

      <div class="field">
        <label>Daftar Barang <span class="count" id="item-count"></span></label>
        <div id="items" data-max="<?= (int)MAX_ITEM ?>">
          <?php foreach ($itemRows as $ir): ?>
            <div class="item-row">
              <select name="barang_id[]" aria-label="Barang" required><?= opsi_barang($barangList, $ir['barang_id']) ?></select>
              <input type="number" name="jumlah[]" min="1" max="50" value="<?= e($ir['jumlah']) ?>" aria-label="Jumlah" required>
              <button type="button" class="btn-x" aria-label="Hapus baris" title="Hapus baris">&times;</button>
            </div>
          <?php endforeach; ?>
        </div>
        <template id="item-template">
          <div class="item-row">
            <select name="barang_id[]" aria-label="Barang" required><?= opsi_barang($barangList) ?></select>
            <input type="number" name="jumlah[]" min="1" max="50" value="1" aria-label="Jumlah" required>
            <button type="button" class="btn-x" aria-label="Hapus baris" title="Hapus baris">&times;</button>
          </div>
        </template>
        <button type="button" class="btn btn-ghost btn-sm" id="add-item">+ Tambah barang</button>
        <div class="hint">Maksimal <?= (int)MAX_ITEM ?> baris barang per peminjaman.</div>
      </div>

      <div class="row2">
        <div class="field">
          <label for="guru_mapel">Guru Mapel</label>
          <input type="text" id="guru_mapel" name="guru_mapel" maxlength="100" required value="<?= e($old['guru_mapel']) ?>">
        </div>
        <div class="field">
          <label for="ruangan">Ruangan</label>
          <input type="text" id="ruangan" name="ruangan" maxlength="50" placeholder="Lab TKJ 2" required value="<?= e($old['ruangan']) ?>">
        </div>
      </div>

      <div class="field">
        <label for="tanggal_pakai">Tanggal Pemakaian</label>
        <input type="date" id="tanggal_pakai" name="tanggal_pakai" required
               min="<?= e($hariIni) ?>" max="<?= e(date('Y-m-d', strtotime('+' . (int)MAX_HARI_KEDEPAN . ' days'))) ?>"
               value="<?= e($old['tanggal_pakai']) ?>">
      </div>
      <div class="row2">
        <div class="field">
          <label for="jam_mulai">Jam Mulai</label>
          <input type="time" id="jam_mulai" name="jam_mulai" required value="<?= e($old['jam_mulai']) ?>">
        </div>
        <div class="field">
          <label for="jam_selesai">Jam Selesai</label>
          <input type="time" id="jam_selesai" name="jam_selesai" required value="<?= e($old['jam_selesai']) ?>">
        </div>
      </div>
      <div class="hint" style="margin:-6px 0 14px">Jika lewat dari jam selesai dan belum dikembalikan, kamu akan menerima pesan pengingat.</div>

      <div class="field">
        <label for="dokumentasi">Dokumentasi (foto)</label>
        <input type="file" id="dokumentasi" name="dokumentasi" accept="image/jpeg,image/png,image/webp" required>
        <div class="hint">Foto barang yang dipinjam. Format JPG/PNG/WEBP, maksimal 5 MB.</div>
      </div>

      <button class="btn btn-block" type="submit">Kirim Peminjaman</button>
    </form>
  </section>

  <section class="card" id="status">
    <div class="card-head">
      <h2>Status <span data-rough="box" data-rough-delay="700">Peminjaman</span></h2>
      <div class="tabs">
        <a href="<?= e(tab_url('', $q)) ?>" class="<?= $status === '' ? 'on' : '' ?>">Semua</a>
        <a href="<?= e(tab_url('Dipinjam', $q)) ?>" class="<?= $status === 'Dipinjam' ? 'on' : '' ?>">Peminjaman</a>
        <a href="<?= e(tab_url('Dikembalikan', $q)) ?>" class="<?= $status === 'Dikembalikan' ? 'on' : '' ?>">Pengembalian</a>
      </div>
    </div>

    <form class="searchbar" method="get" action="index.php#status">
      <?php if ($status !== ''): ?><input type="hidden" name="status" value="<?= e($status) ?>"><?php endif; ?>
      <input type="search" name="q" placeholder="Cari nama, kelas, atau barang…" value="<?= e($q) ?>">
      <button class="btn btn-ghost" type="submit">Cari</button>
    </form>

    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>Peminjam</th><th>Barang</th><th>Ruangan</th><th>Waktu</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="5" class="empty">Belum ada data peminjaman.</td></tr>
        <?php endif; ?>
        <?php foreach ($rows as $r):
            $lewat = is_terlambat($r);
            $label = $lewat ? 'Terlambat' : $r['status'];
            $its   = $itemsMap[(int)$r['id']] ?? [];
        ?>
          <tr<?= $lewat ? ' class="row-late"' : '' ?>>
            <td><strong><?= e($r['nama']) ?></strong><small><?= e($r['kelas']) ?></small></td>
            <td>
              <?php if ($its): ?>
                <ul class="items">
                  <?php foreach ($its as $it): ?><li><?= e($it['nama']) ?> <b>&times;<?= (int)$it['jumlah'] ?></b></li><?php endforeach; ?>
                </ul>
              <?php else: ?>-<?php endif; ?>
            </td>
            <td><?= e($r['ruangan']) ?></td>
            <td>
              <?= e(tgl($r['tanggal_pinjam'])) ?>
              <?php if ($r['jam_mulai'] && $r['jam_selesai']): ?>
                <small>Pakai: <?= e(tgl_saja($r['tanggal_pakai'])) ?>, <?= e(jam_fmt($r['jam_mulai'])) ?>–<?= e(jam_fmt($r['jam_selesai'])) ?></small>
              <?php endif; ?>
              <?php if ($r['tanggal_kembali']): ?><small>Kembali: <?= e(tgl($r['tanggal_kembali'])) ?></small><?php endif; ?>
            </td>
            <td><span class="badge badge-<?= e($label) ?>"><?= e($label) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="hint">Menampilkan maksimal 30 data terbaru. Pengembalian dikonfirmasi oleh petugas.</p>
  </section>
</div>
<?php page_end();
