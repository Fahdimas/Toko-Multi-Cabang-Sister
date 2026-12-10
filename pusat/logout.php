<?php
require __DIR__ . '/../auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_cek();
    logout_sesi();
}
header('Location: http://' . HOST . ':' . COORD_PORT . '/login.php');
exit;
