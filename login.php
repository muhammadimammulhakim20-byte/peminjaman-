<?php
require __DIR__ . '/includes/functions.php';

if (is_user() && current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    $st = db()->prepare('SELECT id, password_hash FROM pengguna WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    $u = $st->fetch();

    if ($u && password_verify($password, $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$u['id'];
        header('Location: index.php');
        exit;
    }

    usleep(600000); // perlambat tebak-tebakan password
    $error = 'Username atau password salah.';
}

page_start('Masuk', '', '<a href="beranda.html">Beranda</a><a href="daftar.php">Daftar</a>');
?>
<div class="login-box">
  <div class="card">
    <h1>Masuk untuk <span data-rough="underline">Meminjam</span></h1>
    <p>Masukkan username dan password kamu terlebih dahulu.</p>

    <?= flash_show() ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" required autofocus maxlength="50" value="<?= e($username) ?>">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required maxlength="72">
      </div>
      <button class="btn btn-block" type="submit">Masuk</button>
    </form>

    <?php if (USER_REGISTRASI): ?>
      <p class="hint center" style="margin-top:16px">Belum punya akun? <a href="daftar.php">Daftar di sini</a></p>
    <?php else: ?>
      <p class="hint center" style="margin-top:16px">Belum punya akun? Minta akun kepada admin/teknisi.</p>
    <?php endif; ?>
  </div>
</div>
<?php page_end();
