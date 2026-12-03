<?php
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/whatsapp.php';
admin_required();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = isset($_POST['aksi']) && is_string($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($aksi === 'simpan') {
        $cur   = wa_cfg();
        $aktif = isset($_POST['aktif']) && $_POST['aktif'] === '1';
        $token = isset($_POST['token']) && is_string($_POST['token']) ? trim($_POST['token']) : '';

        if ($token !== '' && !preg_match('/^[A-Za-z0-9_\-+=.]{8,200}$/', $token)) {
            $errors[] = 'Token tidak valid. Salin ulang token device dari dashboard layanan WhatsApp (tanpa spasi).';
        }
        $tokenAkhir = $token !== '' ? $token : $cur['token'];
        if ($aktif && $tokenAkhir === '') {
            $errors[] = 'Isi token dulu sebelum mengaktifkan pengiriman WhatsApp otomatis.';
        }
        if (!$errors) {
            if ($token !== '') {
                setting_set('wa_token', $token);
            }
            setting_set('wa_aktif', $aktif ? '1' : '0');
            flash_set('ok', 'Pengaturan WhatsApp disimpan' . ($aktif ? ' dan pengiriman otomatis AKTIF.' : ' (pengiriman otomatis nonaktif).'));
            header('Location: whatsapp.php');
            exit;
        }
    } elseif ($aksi === 'uji') {
        @set_time_limit(60);
        $nomor = isset($_POST['nomor']) && is_string($_POST['nomor']) ? trim($_POST['nomor']) : '';
        list($ok, $msg) = wa_kirim($nomor, "Ini pesan uji dari " . APP_NAME . ".\nJika kamu menerima pesan ini, pengiriman WhatsApp berfungsi.\n\nWaktu: " . date('d-m-Y H:i:s'), true);
        flash_set($ok ? 'ok' : 'error', 'WhatsApp uji: ' . $msg . '.');
        header('Location: whatsapp.php');
        exit;
    } elseif ($aksi === 'hapus_token') {
        db()->prepare("DELETE FROM pengaturan WHERE k IN ('wa_aktif', 'wa_token')")->execute();
        flash_set('ok', 'Token WhatsApp dihapus dan pengiriman otomatis dinonaktifkan.');
        header('Location: whatsapp.php');
        exit;
    } else {
        flash_set('error', 'Permintaan tidak valid.');
        header('Location: whatsapp.php');
        exit;
    }
}

$c = wa_cfg();
$aktifTampil = $errors ? (isset($_POST['aktif']) && $_POST['aktif'] === '1') : $c['aktif'];
$adaToken = $c['token'] !== '';

page_start('Pengaturan WA', '../', nav_admin('wa'), true);
?>
<section class="hero">
  <h1>Pengaturan WhatsApp</h1>
  <p>Kirim pengingat keterlambatan juga lewat WhatsApp ke nomor telepon peminjam, secara otomatis.</p>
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
      <h2>Pengiriman Otomatis</h2>
      <span class="pill <?= $c['aktif'] ? 'pill-ok' : 'pill-off' ?>"><?= $c['aktif'] ? 'Aktif' : 'Nonaktif' ?></span>
    </div>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="simpan">

      <div class="field">
        <label for="token">Token device (Fonnte)</label>
        <input type="password" id="token" name="token" maxlength="200" autocomplete="new-password"
               placeholder="<?= $adaToken ? '•••••••• (tersimpan, kosongkan jika tidak diganti)' : 'tempel token di sini' ?>">
        <div class="hint">Token tidak pernah ditampilkan lagi setelah disimpan.</div>
      </div>

      <div class="field">
        <label style="font-weight:500"><input type="checkbox" name="aktif" value="1" <?= $aktifTampil ? 'checked' : '' ?>> Kirim pengingat WhatsApp otomatis bersama email</label>
      </div>

      <button class="btn btn-block" type="submit">Simpan Pengaturan</button>
    </form>

    <?php if ($adaToken): ?>
      <form method="post" onsubmit="return confirm('Hapus token dan nonaktifkan WhatsApp otomatis?');" style="margin-top:12px">
        <?= csrf_field() ?><input type="hidden" name="aksi" value="hapus_token">
        <button class="btn btn-sm btn-bad" type="submit">Hapus token</button>
      </form>
    <?php endif; ?>
  </section>

  <div>
    <section class="card">
      <h2>Kirim WhatsApp Uji</h2>
      <p class="hint" style="margin-top:-6px">Simpan token dulu, lalu kirim ke nomor WhatsApp-mu sendiri.</p>
      <form method="post" class="searchbar" style="margin-bottom:0">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="uji">
        <input type="tel" name="nomor" placeholder="0812xxxxxxx" required maxlength="20">
        <button class="btn btn-ghost" type="submit">Kirim uji</button>
      </form>
    </section>

    <section class="card">
      <h2>Cara menyiapkan</h2>
      <ol class="steps">
        <li>Daftar di <a href="https://fonnte.com" target="_blank" rel="noopener">fonnte.com</a> (layanan pengirim WhatsApp pihak ketiga).</li>
        <li>Tambah <b>device</b> lalu <b>scan QR</b> memakai WhatsApp di HP yang nomornya akan jadi pengirim.</li>
        <li>Salin <b>token</b> device, tempel di kolom di samping, centang <b>Kirim pengingat WhatsApp otomatis</b>, lalu simpan.</li>
        <li>Coba <b>Kirim WhatsApp Uji</b> ke nomormu sendiri.</li>
      </ol>
      <div class="alert alert-error" style="margin-bottom:0">
        <b>Perlu diketahui:</b> ini layanan <b>tidak resmi</b> dari WhatsApp dan ada biaya/kuota (cek paket terbaru di situs layanan).
        Gunakan <b>nomor khusus lab</b>, bukan nomor pribadi, karena pengiriman otomatis dalam jumlah banyak bisa membuat nomor dibatasi oleh WhatsApp.
        Pesan hanya dikirim satu kali per peminjaman yang terlambat.
      </div>
    </section>
  </div>
</div>
<?php page_end();
