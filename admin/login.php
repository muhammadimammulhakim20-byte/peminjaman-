<?php
require __DIR__ . '/../includes/functions.php';

if (is_admin()) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    $st = db()->prepare('SELECT id, username, password_hash FROM admin WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    $adm = $st->fetch();

    if ($adm && password_verify($password, $adm['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int)$adm['id'];
        $_SESSION['admin_user'] = $adm['username'];
        header('Location: index.php');
        exit;
    }

    usleep(600000); // perlambat tebak-tebakan password
    $error = 'Username atau password salah.';
}

page_start('Login Admin', '../', '<a href="../index.php">Halaman Peminjaman</a>');
?>
<div class="login-box">
  <div class="card">
    <h1>Login Admin</h1>
    <p>Masuk untuk mengelola data peminjaman.</p>

    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" required autofocus value="<?= e($username) ?>">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required>
      </div>
      <button class="btn btn-block" type="submit">Masuk</button>
    </form>
  </div>
</div>
<?php page_end();
