<?php
/**
 * AUTENTIKASI (register, login, sesi, peran, CSRF)
 * Dipakai Pusat (:8000) dan semua Cabang. Hanya fitur bawaan PHP:
 *   password_hash / password_verify (bcrypt), session_*, random_bytes, hash_equals.
 *
 * Satu login berlaku di semua port: cookie tidak memisahkan port (hanya host),
 * dan semua server memakai folder sesi yang sama (data/sessions).
 */
require_once __DIR__ . '/config.php';

function file_users(): string
{
    return DATA_DIR . '/users.json';
}

function sesi_mulai(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $dir = DATA_DIR . '/sessions';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    session_save_path($dir);
    session_name('TOKOSESS');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/** Daftar akun baru. Akun pertama otomatis menjadi admin, selanjutnya user biasa. */
function daftar_user(string $username, string $password): array
{
    $u = strtolower(trim($username));
    if (!preg_match('/^[a-z0-9_]{3,20}$/', $u)) {
        return ['ok' => false, 'msg' => 'Username 3-20 karakter: huruf, angka, atau garis bawah.'];
    }
    if (strlen($password) < 6 || strlen($password) > 72) {
        return ['ok' => false, 'msg' => 'Password minimal 6 dan maksimal 72 karakter.'];
    }
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0777, true);
    }
    return ubah_json(file_users(), function (array &$us) use ($u, $hash) {
        if (isset($us[$u])) {
            return ['ok' => false, 'msg' => 'Username sudah dipakai.'];
        }
        $role = count($us) === 0 ? 'admin' : 'user';
        $us[$u] = ['hash' => $hash, 'role' => $role, 'dibuat' => date('Y-m-d H:i:s'), 'gagal' => 0, 'kunci_sampai' => 0];
        return ['ok' => true, 'role' => $role, 'msg' => "Akun \"$u\" dibuat sebagai $role."];
    });
}

/** Cek username+password. Gagal 5x berturut-turut mengunci akun 5 menit (anti tebak password). */
function cek_login(string $username, string $password): array
{
    $u = strtolower(trim($username));
    $dummy = '$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234';
    return ubah_json(file_users(), function (array &$us) use ($u, $password, $dummy) {
        $x = $us[$u] ?? null;
        if ($x && (int)($x['kunci_sampai'] ?? 0) > time()) {
            return ['ok' => false, 'msg' => 'Terlalu banyak percobaan gagal. Coba lagi beberapa menit lagi.'];
        }
        $cocok = password_verify($password, $x['hash'] ?? $dummy) && $x !== null;
        if (!$cocok) {
            if ($x) {
                $us[$u]['gagal'] = (int)($x['gagal'] ?? 0) + 1;
                if ($us[$u]['gagal'] >= 5) {
                    $us[$u]['gagal'] = 0;
                    $us[$u]['kunci_sampai'] = time() + 300;
                }
            }
            return ['ok' => false, 'msg' => 'Username atau password salah.'];
        }
        $us[$u]['gagal'] = 0;
        return ['ok' => true, 'username' => $u];
    });
}

function login_sesi(string $username): void
{
    sesi_mulai();
    session_regenerate_id(true);        // cegah session fixation
    $_SESSION['user'] = $username;
}

function logout_sesi(): void
{
    sesi_mulai();
    $_SESSION = [];
    session_destroy();
}

/** Pengguna yang sedang login: ['username','role'] atau null. Peran dibaca dari file setiap request. */
function user_sekarang(): ?array
{
    sesi_mulai();
    $u = $_SESSION['user'] ?? null;
    if (!is_string($u)) {
        return null;
    }
    $us = json_decode((string)@file_get_contents(file_users()), true);
    if (!is_array($us) || !isset($us[$u])) {
        return null;
    }
    return ['username' => $u, 'role' => $us[$u]['role'] ?? 'user'];
}

/** Alamat halaman login di Pusat, lengkap dengan tujuan kembali. */
function url_login(string $next = ''): string
{
    return 'http://' . HOST . ':' . COORD_PORT . '/login.php' . ($next !== '' ? '?next=' . urlencode($next) : '');
}

/** Hanya izinkan tujuan kembali yang aman (path lokal atau server proyek ini). */
function next_aman(string $next): string
{
    if (preg_match('#^http://' . preg_quote(HOST, '#') . ':\d{4,5}/[^\s]*$#', $next) || preg_match('#^/[^/\\\\][^\s]*$#', $next)) {
        return $next;
    }
    return '';
}

function wajib_login(string $next = ''): array
{
    $u = user_sekarang();
    if (!$u) {
        header('Location: ' . url_login($next));
        exit;
    }
    return $u;
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    sesi_mulai();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** Panggil di awal setiap request POST dari browser. */
function csrf_cek(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
        && !hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        die('Token keamanan (CSRF) tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

/** Pita kecil di pojok kanan atas: siapa yang login + tombol keluar. */
function bar_user(array $u): void
{
    echo '<form method="post" action="http://' . HOST . ':' . COORD_PORT . '/logout.php" style="position:fixed;top:10px;right:14px;z-index:60;margin:0;'
        . 'display:flex;gap:8px;align-items:center;padding:6px 12px;border-radius:999px;background:rgba(0,0,0,.55);color:#fff;font-size:.8rem">'
        . csrf_field()
        . '<span>👤 ' . h($u['username']) . ' · <b>' . h($u['role']) . '</b></span>'
        . '<button type="submit" style="cursor:pointer;border:0;border-radius:999px;padding:4px 10px;font-size:.78rem">Keluar</button></form>';
}
