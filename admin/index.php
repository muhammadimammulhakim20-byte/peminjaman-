<?php
require __DIR__ . '/../includes/functions.php';
admin_required();

/* ---------- Ubah status peminjaman ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $id     = filter_var($_POST['id'] ?? '', FILTER_VALIDATE_INT);
    $status = isset($_POST['status']) && is_string($_POST['status']) ? $_POST['status'] : '';

    if ($id !== false && ($status === 'Dipinjam' || $status === 'Dikembalikan')) {
        $kembali = $status === 'Dikembalikan' ? date('Y-m-d H:i:s') : null;
        $st = db()->prepare('UPDATE peminjaman SET status = ?, tanggal_kembali = ? WHERE id = ?');
        $st->execute([$status, $kembali, $id]);
        flash_set('ok', 'Status peminjaman #' . $id . ' diubah menjadi ' . $status . '.');
    } else {
        flash_set('error', 'Permintaan tidak valid.');
    }

    $ret = [];
    parse_str(isset($_POST['return']) && is_string($_POST['return']) ? $_POST['return'] : '', $ret);
    $back = clean_query($ret);
    header('Location: index.php' . ($back ? '?' . http_build_query($back) : ''));
    exit;
}

/* ---------- Data ---------- */
$filters = clean_query($_GET);
unset($filters['page']);
list($whereSql, $params) = filter_peminjaman($filters);

$perPage = 25;
$page    = isset($_GET['page']) && ctype_digit((string)$_GET['page']) ? max(1, (int)$_GET['page']) : 1;

$st = db()->prepare("SELECT COUNT(*) FROM peminjaman p $whereSql");
$st->execute($params);
$total      = (int)$st->fetchColumn();
$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;

$st = db()->prepare(
    "SELECT p.*
     FROM peminjaman p
     $whereSql
     ORDER BY p.tanggal_pinjam DESC, p.id DESC
     LIMIT " . (int)$perPage . " OFFSET " . (int)$offset
);
$st->execute($params);
$rows     = $st->fetchAll();
$itemsMap = items_for(array_column($rows, 'id'));

$stat = db()->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status = 'Dipinjam'), 0) AS dipinjam,
            COALESCE(SUM(status = 'Dikembalikan'), 0) AS kembali
     FROM peminjaman"
)->fetch();
$st = db()->prepare("SELECT COUNT(*) FROM peminjaman WHERE status = 'Dipinjam' AND batas_kembali IS NOT NULL AND batas_kembali < ?");
$st->execute([date('Y-m-d H:i:s')]);
$telat = (int)$st->fetchColumn();

function page_url($filters, $n) {
    $p = $filters;
    if ($n > 1) { $p['page'] = $n; }
    return 'index.php' . ($p ? '?' . http_build_query($p) : '');
}

$returnQs = http_build_query($filters + ($page > 1 ? ['page' => $page] : []));
$exportQs = http_build_query($filters);

page_start('Dashboard Admin', '../', nav_admin('data'), true);
?>
<section class="hero">
  <h1>Dashboard Admin</h1>
  <p>Kelola status peminjaman dan unduh rekap data.</p>
</section>

<?= flash_show() ?>

<div class="stats stats-4">
  <div class="stat"><b><?= (int)$stat['total'] ?></b><span>Total peminjaman</span></div>
  <div class="stat s-warn"><b><?= (int)$stat['dipinjam'] ?></b><span>Sedang dipinjam</span></div>
  <div class="stat s-bad"><b><?= $telat ?></b><span><a href="index.php?status=Terlambat">Terlambat dikembalikan</a></span></div>
  <div class="stat s-ok"><b><?= (int)$stat['kembali'] ?></b><span>Sudah dikembalikan</span></div>
</div>

<section class="card">
  <div class="card-head">
    <h2>Data Peminjaman <small class="sub" style="display:inline">(<?= $total ?> data)</small></h2>
    <div class="actions">
      <a class="btn btn-ok btn-sm" href="export.php<?= $exportQs !== '' ? '?' . e($exportQs) : '' ?>">⬇ Ekspor Rekap (Excel)</a>
      <a class="btn btn-ghost btn-sm" href="export.php?<?= e(http_build_query($filters + ['format' => 'csv'])) ?>">CSV</a>
      <a class="btn btn-bad btn-sm" href="hapus.php">🗑 Bersihkan Data</a>
    </div>
  </div>

  <form class="filters" method="get" action="index.php">
    <div class="field">
      <label for="q">Cari</label>
      <input type="search" id="q" name="q" placeholder="Nama, kelas, barang, guru, ruangan, email" value="<?= e($filters['q'] ?? '') ?>">
    </div>
    <div class="field">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="">Semua</option>
        <option value="Dipinjam" <?= ($filters['status'] ?? '') === 'Dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
        <option value="Terlambat" <?= ($filters['status'] ?? '') === 'Terlambat' ? 'selected' : '' ?>>Terlambat</option>
        <option value="Dikembalikan" <?= ($filters['status'] ?? '') === 'Dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
      </select>
    </div>
    <div class="field">
      <label for="dari">Dari tanggal</label>
      <input type="date" id="dari" name="dari" value="<?= e($filters['dari'] ?? '') ?>">
    </div>
    <div class="field">
      <label for="sampai">Sampai tanggal</label>
      <input type="date" id="sampai" name="sampai" value="<?= e($filters['sampai'] ?? '') ?>">
    </div>
    <button class="btn" type="submit">Terapkan</button>
  </form>

  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th><th>Peminjam</th><th>Barang</th><th>Guru / Ruangan</th>
          <th>Foto</th><th>Waktu</th><th>Status</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="7" class="empty">Tidak ada data yang cocok.</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $r):
          $lewat = is_terlambat($r);
          $its   = $itemsMap[(int)$r['id']] ?? [];
      ?>
        <tr class="<?= $lewat ? 'row-late' : '' ?>">
          <td><?= (int)$r['id'] ?></td>
          <td>
            <strong><?= e($r['nama']) ?></strong>
            <small><?= e($r['kelas']) ?></small>
            <small>
              <?= e($r['no_telepon']) ?>
              <?php if (wa_link($r['no_telepon'])): ?> · <a href="<?= e(wa_link($r['no_telepon'])) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?>
            </small>
            <?php if (!empty($r['email'])): ?><small><?= e($r['email']) ?></small><?php endif; ?>
          </td>
          <td>
            <?php if ($its): ?>
              <ul class="items">
                <?php foreach ($its as $it): ?><li><?= e($it['nama']) ?> <b>&times;<?= (int)$it['jumlah'] ?></b></li><?php endforeach; ?>
              </ul>
            <?php else: ?>-<?php endif; ?>
          </td>
          <td><?= e($r['guru_mapel']) ?><small><?= e($r['ruangan']) ?></small></td>
          <td>
            <?php if ($r['dokumentasi']): ?>
              <a href="../uploads/<?= e($r['dokumentasi']) ?>" target="_blank" rel="noopener">
                <img class="thumb" src="../uploads/<?= e($r['dokumentasi']) ?>" alt="Dokumentasi #<?= (int)$r['id'] ?>" loading="lazy">
              </a>
            <?php else: ?>-<?php endif; ?>
          </td>
          <td>
            <?= e(tgl($r['tanggal_pinjam'])) ?>
            <?php if ($r['jam_mulai'] && $r['jam_selesai']): ?>
              <small>Pakai: <?= e(tgl_saja($r['tanggal_pakai'])) ?>, <?= e(jam_fmt($r['jam_mulai'])) ?>–<?= e(jam_fmt($r['jam_selesai'])) ?></small>
            <?php endif; ?>
            <?php if ($r['tanggal_kembali']): ?><small>Kembali: <?= e(tgl($r['tanggal_kembali'])) ?></small><?php endif; ?>
          </td>
          <td>
            <form class="inline-form" method="post" action="index.php">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="return" value="<?= e($returnQs) ?>">
              <select name="status" aria-label="Status peminjaman #<?= (int)$r['id'] ?>">
                <option value="Dipinjam" <?= $r['status'] === 'Dipinjam' ? 'selected' : '' ?>>Dipinjam</option>
                <option value="Dikembalikan" <?= $r['status'] === 'Dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
              </select>
              <button class="btn btn-sm" type="submit">Simpan</button>
            </form>
            <small style="margin-top:4px">
              <span class="badge badge-<?= $lewat ? 'Terlambat' : e($r['status']) ?>"><?= $lewat ? 'Terlambat ' . e(durasi_telat_singkat($r['batas_kembali'])) : e($r['status']) ?></span>
            </small>
            <?php if ($lewat): ?>
              <small>Pesan: <?= $r['pengingat_status'] ? e($r['pengingat_status']) : 'belum dikirim' ?></small>
              <form class="inline-form" method="post" action="pengingat.php" style="margin-top:4px">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="kirim">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="return" value="<?= e($returnQs) ?>">
                <button class="btn btn-sm btn-warn" type="submit"><?= $r['pengingat_at'] ? '✉ Kirim ulang' : '✉ Kirim pesan' ?></button>
              </form>
            <?php endif; ?>
            <?php if ($r['status'] === 'Dikembalikan'): ?>
              <form class="inline-form" method="post" action="hapus.php" style="margin-top:6px"
                    onsubmit="return confirm('Hapus permanen data #<?= (int)$r['id'] ?> beserta fotonya? Pastikan sudah direkap/diekspor.');">
                <?= csrf_field() ?>
                <input type="hidden" name="aksi" value="hapus_satu">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="hidden" name="return" value="<?= e($returnQs) ?>">
                <button class="btn btn-sm btn-bad" type="submit">🗑 Hapus</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <?php if ($totalPages > 1): ?>
    <div class="pager">
      <?php if ($page > 1): ?><a href="<?= e(page_url($filters, $page - 1)) ?>">‹ Sebelumnya</a><?php endif; ?>
      <?php for ($n = max(1, $page - 2); $n <= min($totalPages, $page + 2); $n++): ?>
        <?php if ($n === $page): ?><span class="cur"><?= $n ?></span>
        <?php else: ?><a href="<?= e(page_url($filters, $n)) ?>"><?= $n ?></a><?php endif; ?>
      <?php endfor; ?>
      <?php if ($page < $totalPages): ?><a href="<?= e(page_url($filters, $page + 1)) ?>">Berikutnya ›</a><?php endif; ?>
    </div>
  <?php endif; ?>
</section>
<?php page_end();

// Singkatan durasi untuk badge (mis. "2j 15m")
function durasi_telat_singkat($batas) {
    $s = max(0, time() - strtotime($batas));
    $h = (int)floor($s / 86400);
    $j = (int)floor(($s % 86400) / 3600);
    $m = (int)floor(($s % 3600) / 60);
    if ($h > 0) { return $h . 'h ' . $j . 'j'; }
    if ($j > 0) { return $j . 'j ' . $m . 'm'; }
    return $m . 'm';
}
