<?php
require __DIR__ . '/../auth.php';

$next = next_aman((string)($_GET['next'] ?? $_POST['next'] ?? ''));
$pesan = '';
$ok = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) {
        $pesan = 'Konfirmasi password tidak sama.';
    } else {
        $r = daftar_user((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''));
        $pesan = $r['msg'];
        $ok = $r['ok'];
        if ($ok) {
            login_sesi(strtolower(trim((string)$_POST['username'])));   // langsung masuk setelah daftar
            header('Location: ' . ($next ?: 'index.php'));
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar - Toko Terdistribusi</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="bg-blob b1"></div><div class="bg-blob b2"></div><div class="bg-blob b3"></div>
<div class="wrap">
    <main class="card auth-box">
        <h2>📝 Daftar akun</h2>
        <?php if ($pesan !== ''): ?><div class="flash err"><?= h($pesan) ?></div><?php endif; ?>
        <form method="post" action="register.php" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= h($next) ?>">
            <label>Username <input type="text" name="username" maxlength="20" placeholder="3-20 huruf/angka/_" required autofocus></label>
            <label>Password <input type="password" name="password" maxlength="72" placeholder="minimal 6 karakter" required></label>
            <label>Ulangi password <input type="password" name="password2" maxlength="72" required></label>
            <button class="btn" type="submit">Daftar</button>
        </form>
        <p class="form-hint">Akun pertama yang terdaftar otomatis menjadi <b>admin</b>; akun berikutnya berperan <b>user</b> (hanya melihat dan menjalankan demo).</p>
        <p class="alt muted">Sudah punya akun? <a href="login.php<?= $next ? '?next=' . urlencode($next) : '' ?>">Masuk</a></p>
    </main>
</div>
</body>
</html>
