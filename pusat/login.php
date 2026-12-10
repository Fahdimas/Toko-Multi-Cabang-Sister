<?php
require __DIR__ . '/../auth.php';

$next = next_aman((string)($_GET['next'] ?? $_POST['next'] ?? ''));
if (user_sekarang()) {
    header('Location: ' . ($next ?: 'index.php'));
    exit;
}
$pesan = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    $r = cek_login((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''));
    if ($r['ok']) {
        login_sesi($r['username']);
        header('Location: ' . ($next ?: 'index.php'));
        exit;
    }
    $pesan = $r['msg'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk - Toko Terdistribusi</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="bg-blob b1"></div><div class="bg-blob b2"></div><div class="bg-blob b3"></div>
<div class="wrap">
    <main class="card auth-box">
        <h2>🔐 Masuk</h2>
        <?php if ($pesan !== ''): ?><div class="flash err"><?= h($pesan) ?></div><?php endif; ?>
        <form method="post" action="login.php" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= h($next) ?>">
            <label>Username <input type="text" name="username" maxlength="20" required autofocus></label>
            <label>Password <input type="password" name="password" maxlength="72" required></label>
            <button class="btn" type="submit">Masuk</button>
        </form>
        <p class="alt muted">Belum punya akun? <a href="register.php<?= $next ? '?next=' . urlencode($next) : '' ?>">Daftar di sini</a></p>
    </main>
</div>
</body>
</html>
