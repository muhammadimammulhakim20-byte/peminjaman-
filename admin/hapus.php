<?php
/*
 * Hapus data peminjaman (PERMANEN). Pengaman:
 *  - hanya data berstatus "Dikembalikan" yang bisa dihapus (barang yang masih dipinjam tidak pernah ikut terhapus)
 *  - pembersihan massal: pratinjau jumlah dulu, wajib centang "sudah ekspor" dan mengetik HAPUS
 *  - foto dokumentasi ikut dihapus dari folder uploads (hanya nama file yang dibuat sistem)
 */
require __DIR__ . '/../includes/functions.php';
admin_required();

// Hapus peminjaman berdasarkan id; hanya yang berstatus Dikembalikan. Mengembalikan [jumlah data, jumlah foto].
function hapus_peminjaman(array $ids) {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids) {
        return [0, 0];
    }
    $pdo   = db();
    $fotos = [];
    $n     = 0;

    $pdo->beginTransaction();
    try {
        foreach (array_chunk($ids, 200) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));

            // ambil hanya yang memang sudah dikembalikan (cek ulang di sini, bukan hanya di layar)
            $st = $pdo->prepare("SELECT id, dokumentasi FROM peminjaman WHERE status = 'Dikembalikan' AND id IN ($in)");
            $st->execute($chunk);
            $ok = $st->fetchAll();
            if (!$ok) {
                continue;
            }
            $okIds = array_map('intval', array_column($ok, 'id'));
            foreach ($ok as $r) {
                if (!empty($r['dokumentasi'])) {
                    $fotos[] = $r['dokumentasi'];
                }
            }
            $in2 = implode(',', array_fill(0, count($okIds), '?'));
            $pdo->prepare("DELETE FROM peminjaman_item WHERE peminjaman_id IN ($in2)")->execute($okIds);
            $d = $pdo->prepare("DELETE FROM peminjaman WHERE status = 'Dikembalikan' AND id IN ($in2)");
            $d->execute($okIds);
            $n += $d->rowCount();
        }
        $pdo->commit();
    } catch (Throwable $t) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $t;
    }

    // Hapus file foto SETELAH data berhasil dihapus. Hanya nama file bentuk buatan sistem (cegah path traversal).
    $nf = 0;
    foreach ($fotos as $f) {
        if (preg_match('/^\d{8}_\d{6}_[a-f0-9]{12}\.(jpg|png|webp)$/', $f)) {
            $path = UPLOAD_DIR . $f;
            if (is_file($path) && @unlink($path)) {
                $nf++;
            }
        }
    }
    return [$n, $nf];
}

function tanggal_valid($v) {
    return is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function ids_sampai($tgl) {
    $st = db()->prepare("SELECT id FROM peminjaman WHERE status = 'Dikembalikan' AND tanggal_pinjam <= ? ORDER BY id");
    $st->execute([$tgl . ' 23:59:59']);
    return array_map('intval', array_column($st->fetchAll(), 'id'));
}

$pratinjau = null;   // data untuk layar konfirmasi
$errors    = [];
$tanggal   = date('Y-m-d');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = isset($_POST['aksi']) && is_string($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'hapus_satu') {
        $id = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
        $st = $id === false ? false : db()->prepare('SELECT status FROM peminjaman WHERE id = ?');
        $status = null;
        if ($st) {
            $st->execute([$id]);
            $status = $st->fetchColumn();
        }
        if ($status === false || $status === null) {
            flash_set('error', 'Data tidak ditemukan.');
        } elseif ($status !== 'Dikembalikan') {
            flash_set('error', 'Data #' . $id . ' belum dikembalikan, jadi tidak boleh dihapus. Ubah statusnya dulu bila memang sudah selesai.');
        } else {
            list($n, $nf) = hapus_peminjaman([$id]);
            flash_set('ok', 'Data #' . $id . ' dihapus' . ($nf > 0 ? ' beserta fotonya' : '') . '.');
        }
        $ret = [];
        parse_str(isset($_POST['return']) && is_string($_POST['return']) ? $_POST['return'] : '', $ret);
        $back = clean_query($ret);
        header('Location: index.php' . ($back ? '?' . http_build_query($back) : ''));
        exit;
    }

    if ($aksi === 'pratinjau' || $aksi === 'hapus_massal') {
        $tanggal = isset($_POST['sampai']) && is_string($_POST['sampai']) ? trim($_POST['sampai']) : '';
        if (!tanggal_valid($tanggal)) {
            $errors[] = 'Tanggal tidak valid.';
            $tanggal  = date('Y-m-d');
        } else {
            $ids = ids_sampai($tanggal);
            if (!$ids) {
                $errors[] = 'Tidak ada data berstatus Dikembalikan sampai tanggal ' . tgl_saja($tanggal) . '.';
            } elseif ($aksi === 'pratinjau') {
                $in = implode(',', array_fill(0, min(count($ids), 5000), '?'));
                $st = db()->prepare("SELECT MIN(tanggal_pinjam) AS awal, MAX(tanggal_pinjam) AS akhir,
                                            SUM(CASE WHEN dokumentasi IS NOT NULL AND dokumentasi <> '' THEN 1 ELSE 0 END) AS foto
                                     FROM peminjaman WHERE id IN ($in)");
                $st->execute(array_slice($ids, 0, 5000));
                $info = $st->fetch();
                $pratinjau = ['jumlah' => count($ids), 'awal' => $info['awal'], 'akhir' => $info['akhir'], 'foto' => (int)$info['foto']];
            } else {
                $ok1 = isset($_POST['sudah_ekspor']) && $_POST['sudah_ekspor'] === '1';
                $ok2 = isset($_POST['konfirmasi']) && is_string($_POST['konfirmasi']) && trim($_POST['konfirmasi']) === 'HAPUS';
                if (!$ok1 || !$ok2) {
                    $errors[] = 'Centang pernyataan sudah mengekspor rekap dan ketik HAPUS (huruf besar) untuk melanjutkan.';
                    $pratinjau = ['jumlah' => count($ids), 'awal' => null, 'akhir' => null, 'foto' => 0];
                    $st = db()->prepare('SELECT MIN(tanggal_pinjam) AS awal, MAX(tanggal_pinjam) AS akhir FROM peminjaman WHERE id = ? OR id = ?');
                    $st->execute([$ids[0], $ids[count($ids) - 1]]);
                    $info = $st->fetch();
                    $pratinjau['awal']  = $info['awal'];
                    $pratinjau['akhir'] = $info['akhir'];
                } else {
                    list($n, $nf) = hapus_peminjaman($ids);
                    flash_set('ok', $n . ' data peminjaman dihapus permanen (' . $nf . ' foto ikut dihapus).');
                    header('Location: index.php');
                    exit;
                }
            }
        }
    } else {
        flash_set('error', 'Permintaan tidak valid.');
        header('Location: index.php');
        exit;
    }
}

page_start('Bersihkan Data', '../', nav_admin('data'), true);
?>
<section class="hero">
  <h1>Bersihkan Data Peminjaman</h1>
  <p>Hapus data lama yang sudah direkap supaya database tidak penuh. <strong>Penghapusan bersifat permanen.</strong></p>
</section>

<?php if ($errors): ?>
  <div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div>
<?php endif; ?>

<?php if ($pratinjau): ?>
  <section class="card">
    <h2>Konfirmasi penghapusan</h2>
    <ul class="kv">
      <li><span>Data yang akan dihapus</span><b><?= (int)$pratinjau['jumlah'] ?> peminjaman</b></li>
      <li><span>Rentang tanggal pinjam</span><b><?= e(tgl($pratinjau['awal'])) ?> &ndash; <?= e(tgl($pratinjau['akhir'])) ?></b></li>
      <li><span>Syarat</span><b>hanya yang berstatus Dikembalikan, sampai <?= e(tgl_saja($tanggal)) ?></b></li>
    </ul>
    <div class="alert alert-error" style="margin-top:14px">
      Data dan foto dokumentasinya akan terhapus <strong>permanen</strong> dan tidak bisa dikembalikan.
      Peminjaman yang masih berstatus <em>Dipinjam</em> tidak akan ikut terhapus.
    </div>

    <p><a class="btn btn-ok btn-sm" href="export.php?<?= e(http_build_query(['status' => 'Dikembalikan', 'sampai' => $tanggal])) ?>">⬇ Unduh rekap (Excel) dulu</a></p>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="hapus_massal">
      <input type="hidden" name="sampai" value="<?= e($tanggal) ?>">
      <div class="field">
        <label style="font-weight:500"><input type="checkbox" name="sudah_ekspor" value="1"> Saya sudah mengunduh dan menyimpan rekap data ini</label>
      </div>
      <div class="field">
        <label for="konfirmasi">Ketik <b>HAPUS</b> untuk melanjutkan</label>
        <input type="text" id="konfirmasi" name="konfirmasi" placeholder="HAPUS" autocomplete="off">
      </div>
      <div class="actions">
        <button class="btn btn-bad" type="submit">Hapus <?= (int)$pratinjau['jumlah'] ?> data secara permanen</button>
        <a class="btn btn-ghost" href="hapus.php">Batal</a>
      </div>
    </form>
  </section>
<?php else: ?>
  <section class="card">
    <h2>Pilih data yang akan dibersihkan</h2>
    <ol class="steps">
      <li><b>Unduh rekap dulu</b> dari dashboard (tombol Ekspor Rekap) dan simpan filenya.</li>
      <li>Pilih tanggal di bawah. Semua peminjaman <b>berstatus Dikembalikan</b> yang dipinjam <b>sampai tanggal itu</b> akan dihapus.</li>
      <li>Kamu akan melihat jumlahnya dulu dan diminta konfirmasi sebelum benar-benar terhapus.</li>
    </ol>
    <form method="post" class="searchbar" style="align-items:flex-end">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="pratinjau">
      <div class="field" style="margin:0;flex:1">
        <label for="sampai">Hapus data dipinjam sampai tanggal</label>
        <input type="date" id="sampai" name="sampai" required value="<?= e($tanggal) ?>" max="<?= e(date('Y-m-d')) ?>">
      </div>
      <button class="btn" type="submit">Lihat pratinjau</button>
    </form>
    <p class="hint">Tanggal hari ini berarti semua data yang sudah dikembalikan. <a href="index.php">← Kembali ke dashboard</a></p>
  </section>
<?php endif; ?>
<?php page_end();
