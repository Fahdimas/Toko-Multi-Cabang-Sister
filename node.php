<?php
/**
 * NODE / CABANG TOKO
 * Satu file ini dipakai oleh SEMUA cabang. Identitas cabang ditentukan oleh PORT.
 *
 * Jalankan:  php -S 127.0.0.1:8001 node.php
 *            php -S 127.0.0.1:8002 node.php   (dst)
 *
 * Satu file, dua wajah:
 *  1) API  : request POST berisi JSON dari Pusat  -> dibalas JSON
 *  2) WEB  : dibuka di browser (http://127.0.0.1:8001) -> halaman cabang
 *            berisi CRUD barang/stok dan tombol matikan/nyalakan cabang
 */
require __DIR__ . '/config.php';
require __DIR__ . '/auth.php';

$port = (int)($_SERVER['SERVER_PORT'] ?? 0);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

/* pakai CSS yang sama dengan Pusat */
if ($path === '/style.css') {
    header('Content-Type: text/css; charset=utf-8');
    readfile(__DIR__ . '/pusat/style.css');
    exit;
}

/* Tiga jenis request:
 *  1) REST CRUD   : /api/produk[/nama]  (GET, POST, PUT, DELETE) untuk pengguna yang login (sesi/cookie)
 *  2) API Pusat   : POST JSON ke "/" dengan header X-Api-Token (antar-node)
 *  3) Halaman web : selain itu */
$isRest = $path === '/api/produk' || strpos((string)$path, '/api/produk/') === 0;
$isApi  = !$isRest && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;

if ($isApi || $isRest) {
    header('Content-Type: application/json; charset=utf-8');
}

if (!isset(NODES[$port])) {
    if ($isApi) {
        reply(500, ['error' => "Port $port belum didaftarkan di config.php"]);
    }
    die("Port $port belum didaftarkan di config.php");
}
$me = NODES[$port];

if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0777, true);
}
$statusFile = DATA_DIR . "/status_$port.txt";
$logFile    = DATA_DIR . "/log_$port.json";
$isDown     = is_file($statusFile) && trim((string)file_get_contents($statusFile)) === 'down';

/* ---------- fungsi bantu ---------- */
function reply(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_log(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $arr = json_decode((string)file_get_contents($file), true);
    return is_array($arr) ? $arr : [];
}

function write_log(string $file, array $entry): void
{
    $fp = fopen($file, 'c+');
    if (!$fp) {
        return;
    }
    flock($fp, LOCK_EX);
    $arr = json_decode((string)stream_get_contents($fp), true);
    if (!is_array($arr)) {
        $arr = [];
    }
    array_unshift($arr, $entry);
    $arr = array_slice($arr, 0, 30);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($arr, JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
}

/* ---------- data barang cabang (disimpan di data/produk_<port>.json) ---------- */
function produk_file(int $port): string
{
    return DATA_DIR . "/produk_$port.json";
}

function save_produk(int $port, array $produk): void
{
    file_put_contents(produk_file($port), json_encode($produk, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/** Baca barang cabang. Kalau belum ada file-nya, dibuat dulu dari daftar PRODUCTS di config.php. */
function load_produk(int $port): array
{
    $f = produk_file($port);
    if (is_file($f)) {
        $a = json_decode((string)file_get_contents($f), true);
        if (is_array($a)) {
            return $a;
        }
    }
    $a = [];
    mt_srand($port * 31);
    foreach (PRODUCTS as $p) {
        $a[$p] = ['stok' => mt_rand(5, 120), 'harga' => 0];
    }
    mt_srand($port * 17);
    foreach (PRODUCTS as $p) {
        $a[$p]['harga'] = mt_rand(8, 60) * 1000;
    }
    save_produk($port, $a);
    return $a;
}

function catat(string $logFile, string $type, string $text, string $msgId = '-', string $from = 'Pusat'): void
{
    write_log($logFile, [
        'time'   => date('H:i:s'),
        'msg_id' => $msgId,
        'type'   => $type,
        'text'   => $text,
        'from'   => $from,
    ]);
}

/* ---------- CRUD barang: SEMUA perubahan lewat ubah_produk() (satu kunci file, atomik) ---------- */
function ubah_produk(int $port, callable $fn)
{
    load_produk($port);                       // pastikan file ada (isi awal)
    return ubah_json(produk_file($port), $fn);
}

/** Setiap fungsi crud_* mengembalikan [bool berhasil, string pesan]. Dipakai bersama oleh form web dan REST. */
function crud_tambah(int $port, string $nama, int $stok, int $harga, string $oleh): array
{
    $nama = trim($nama);
    if ($nama === '') {
        return [false, 'Nama barang wajib diisi.'];
    }
    if (strlen($nama) > 40) {
        return [false, 'Nama barang maksimal 40 karakter.'];
    }
    $r = ubah_produk($port, function (array &$p) use ($nama, $stok, $harga) {
        if (isset($p[$nama])) {
            return [false, "Barang \"$nama\" sudah ada. Gunakan Simpan / Tambah stok."];
        }
        $p[$nama] = ['stok' => max(0, $stok), 'harga' => max(0, $harga)];
        return [true, "Barang \"$nama\" ditambahkan."];
    });
    if ($r[0]) {
        catat(DATA_DIR . "/log_$port.json", 'crud', "$oleh menambah barang \"$nama\" (stok $stok)", '-', $oleh);
    }
    return $r;
}

function crud_simpan(int $port, string $nama, ?int $stok, ?int $harga, string $oleh): array
{
    $r = ubah_produk($port, function (array &$p) use ($nama, $stok, $harga) {
        if (!isset($p[$nama])) {
            return [false, 'Barang tidak ditemukan.'];
        }
        if ($stok !== null) {
            $p[$nama]['stok'] = max(0, $stok);
        }
        if ($harga !== null) {
            $p[$nama]['harga'] = max(0, $harga);
        }
        return [true, "Barang \"$nama\" diperbarui."];
    });
    if ($r[0]) {
        catat(DATA_DIR . "/log_$port.json", 'crud', "$oleh mengubah barang \"$nama\"", '-', $oleh);
    }
    return $r;
}

function crud_tambah_stok(int $port, string $nama, int $jumlah, string $oleh): array
{
    if ($jumlah <= 0) {
        return [false, 'Isi jumlah stok yang valid (lebih dari 0).'];
    }
    $r = ubah_produk($port, function (array &$p) use ($nama, $jumlah) {
        if (!isset($p[$nama])) {
            return [false, 'Barang tidak ditemukan.'];
        }
        $p[$nama]['stok'] = (int)$p[$nama]['stok'] + $jumlah;     // dibaca dan ditulis di bawah kunci yang sama
        return [true, "Stok \"$nama\" ditambah $jumlah (sekarang {$p[$nama]['stok']})."];
    });
    if ($r[0]) {
        catat(DATA_DIR . "/log_$port.json", 'crud', "$oleh menambah stok \"$nama\" +$jumlah", '-', $oleh);
    }
    return $r;
}

function crud_hapus(int $port, string $nama, string $oleh): array
{
    $r = ubah_produk($port, function (array &$p) use ($nama) {
        if (!isset($p[$nama])) {
            return [false, 'Barang tidak ditemukan.'];
        }
        unset($p[$nama]);
        return [true, "Barang \"$nama\" dihapus."];
    });
    if ($r[0]) {
        catat(DATA_DIR . "/log_$port.json", 'crud', "$oleh menghapus barang \"$nama\"", '-', $oleh);
    }
    return $r;
}

/* =====================================================================
 *  BAGIAN 1: API UNTUK PUSAT  (request JSON -> balasan JSON)
 * ===================================================================== */
/* =====================================================================
 *  BAGIAN 0: REST API CRUD  (/api/produk) - butuh login; tulis butuh peran admin
 * ===================================================================== */
if ($isRest) {
    header('Content-Type: application/json; charset=utf-8');
    $u = user_sekarang();
    if (!$u) {
        reply(401, ['error' => 'Belum login. Masuk dulu di ' . url_login()]);
    }
    $metode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $nama   = rawurldecode((string)substr((string)$path, strlen('/api/produk/')));
    $nama   = ($path === '/api/produk') ? '' : $nama;
    $body   = json_decode((string)file_get_contents('php://input'), true);
    $body   = is_array($body) ? $body : [];
    $oleh   = $u['username'];

    if ($metode === 'GET') {
        $produk = load_produk($port);
        if ($nama === '') {
            reply(200, ['cabang' => $me['name'], 'jumlah' => count($produk), 'produk' => $produk]);
        }
        isset($produk[$nama]) ? reply(200, ['nama' => $nama] + $produk[$nama]) : reply(404, ['error' => 'Barang tidak ditemukan']);
    }
    if ($u['role'] !== 'admin') {
        reply(403, ['error' => 'Hanya admin yang boleh mengubah data']);
    }
    $hasilJson = function (array $r, int $okCode) {
        reply($r[0] ? $okCode : (strpos($r[1], 'tidak ditemukan') !== false ? 404 : 400), ($r[0] ? ['ok' => true] : ['error' => $r[1]]) + ['pesan' => $r[1]]);
    };
    if ($metode === 'POST' && $nama === '') {
        $hasilJson(crud_tambah($port, (string)($body['nama'] ?? ''), (int)($body['stok'] ?? 0), (int)($body['harga'] ?? 0), $oleh), 201);
    }
    if ($metode === 'PUT' && $nama !== '') {
        if (isset($body['tambah_stok'])) {
            $hasilJson(crud_tambah_stok($port, $nama, (int)$body['tambah_stok'], $oleh), 200);
        }
        $hasilJson(crud_simpan($port, $nama, isset($body['stok']) ? (int)$body['stok'] : null, isset($body['harga']) ? (int)$body['harga'] : null, $oleh), 200);
    }
    if ($metode === 'DELETE' && $nama !== '') {
        $hasilJson(crud_hapus($port, $nama, $oleh), 200);
    }
    reply(405, ['error' => 'Metode/alamat tidak didukung. Pakai GET|POST /api/produk, PUT|DELETE /api/produk/{nama}']);
}

if ($isApi) {
    /* API antar-node: wajib membawa kunci rahasia dari Pusat */
    if (!hash_equals(api_token(), (string)($_SERVER['HTTP_X_API_TOKEN'] ?? ''))) {
        reply(401, ['error' => 'Token API tidak valid']);
    }
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = [];
    }
    $action = $input['action'] ?? 'ping';
    $base   = ['node' => $me['name'], 'port' => $port];

    /* perintah admin (tetap jalan walau cabang "mati") */
    if ($action === 'set_status') {
        $s = ($input['status'] ?? 'up') === 'down' ? 'down' : 'up';
        file_put_contents($statusFile, $s);
        reply(200, $base + ['ok' => true, 'status' => $s]);
    }
    if ($action === 'get_log') {
        reply(200, $base + ['log' => read_log($logFile)]);
    }
    if ($action === 'clear_log') {
        @unlink($logFile);
        reply(200, $base + ['ok' => true]);
    }

    /* hanya untuk cabang tambahan: Pusat meminta server ini berhenti (saat cabang dihapus) */
    if ($action === 'shutdown') {
        if ($port <= 8004) {
            reply(403, $base + ['error' => 'Cabang bawaan tidak bisa dihentikan dari Pusat']);
        }
        http_response_code(200);
        echo json_encode($base + ['ok' => true, 'status' => 'berhenti'], JSON_UNESCAPED_UNICODE);
        @flush();
        usleep(150000);
        if (function_exists('posix_kill')) {
            posix_kill(getmypid(), 15);
        } elseif (stripos(PHP_OS_FAMILY, 'Windows') === 0) {
            @exec('taskkill /F /PID ' . getmypid());
        }
        exit;
    }

    /* cabang mati: semua perintah normal ditolak */
    if ($isDown) {
        reply(503, $base + ['error' => 'Cabang sedang mati']);
    }

    switch ($action) {

        case 'ping':
            reply(200, $base + ['ok' => true, 'time' => date('H:i:s')]);

        // MPI Send/Recv: Pusat tanya stok, cabang membalas (data dari CRUD cabang)
        case 'stock':
            $item   = (string)($input['item'] ?? '');
            $produk = load_produk($port);
            if (!isset($produk[$item])) {
                catat($logFile, 'sendrecv', "Pusat menanyakan stok \"$item\", tapi barang tidak ada di cabang ini");
                reply(404, $base + ['error' => 'Produk tidak ditemukan']);
            }
            $qty = (int)$produk[$item]['stok'];
            catat($logFile, 'sendrecv', "Pusat menanyakan stok \"$item\", dijawab $qty pcs");
            reply(200, $base + ['ok' => true, 'item' => $item, 'qty' => $qty, 'harga' => (int)$produk[$item]['harga']]);

        // MPI Scatter: cabang menghitung potongan data yang diterima
        case 'compute':
            $nums = array_map('floatval', (array)($input['numbers'] ?? []));
            if (count($nums) === 0) {
                reply(400, $base + ['error' => 'Data kosong']);
            }
            usleep(150000); // pura-pura "bekerja" 0,15 detik
            catat($logFile, 'scatter', 'Menerima potongan [' . implode(', ', $nums) . '], subtotal = ' . array_sum($nums));
            reply(200, $base + [
                'ok'    => true,
                'count' => count($nums),
                'sum'   => array_sum($nums),
                'min'   => min($nums),
                'max'   => max($nums),
            ]);

        // MPI Broadcast: terima pesan dari Pusat, simpan ke log, balas ACK
        case 'message':
            $msgId = (string)($input['msg_id'] ?? '');
            $dup   = false;
            foreach (read_log($logFile) as $e) {
                if (($e['msg_id'] ?? '') === $msgId) {
                    $dup = true;
                    break;
                }
            }
            if (!$dup) {
                write_log($logFile, [
                    'time'   => date('H:i:s'),
                    'msg_id' => $msgId,
                    'type'   => $input['type'] ?? 'broadcast',
                    'text'   => $input['text'] ?? '',
                    'from'   => $input['from'] ?? 'Pusat',
                ]);
            }
            reply(200, $base + ['ok' => true, 'ack' => true, 'msg_id' => $msgId, 'duplicate' => $dup]);

        default:
            reply(400, $base + ['error' => "Aksi '$action' tidak dikenal"]);
    }
}

/* =====================================================================
 *  BAGIAN 2: HALAMAN WEB CABANG  (dibuka di browser)
 * ===================================================================== */
function balik(string $pesan): void
{
    header('Location: /?msg=' . urlencode($pesan));
    exit;
}

/* halaman web: wajib login (sesi dari Pusat berlaku di semua port) */
$user    = wajib_login("http://" . HOST . ":$port" . ($_SERVER['REQUEST_URI'] ?? '/'));
$isAdmin = $user['role'] === 'admin';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    csrf_cek();
    if (!$isAdmin) {
        balik('Hanya admin yang boleh mengubah data. Anda login sebagai user biasa.');
    }
    $aksi  = (string)($_POST['aksi'] ?? '');
    $nama  = (string)($_POST['nama'] ?? '');
    $oleh  = $user['username'];

    switch ($aksi) {
        case 'tambah':                         // CREATE
            balik(crud_tambah($port, $nama, (int)($_POST['stok'] ?? 0), (int)($_POST['harga'] ?? 0), $oleh)[1]);

        case 'simpan':                         // UPDATE (stok & harga)
            balik(crud_simpan($port, $nama, (int)($_POST['stok'] ?? 0), (int)($_POST['harga'] ?? 0), $oleh)[1]);

        case 'tambah_stok':                    // UPDATE (tambah stok)
            balik(crud_tambah_stok($port, $nama, (int)($_POST['jumlah'] ?? 0), $oleh)[1]);

        case 'hapus':                          // DELETE
            balik(crud_hapus($port, $nama, $oleh)[1]);

        case 'toggle_self':                    // cabang mematikan / menyalakan dirinya sendiri
            file_put_contents($statusFile, $isDown ? 'up' : 'down');
            catat($logFile, 'crud', "$oleh " . ($isDown ? 'menyalakan' : 'mematikan') . ' cabang ini', '-', $oleh);
            balik($isDown ? 'Cabang dinyalakan.' : 'Cabang dimatikan. Pusat tidak bisa menghubungi cabang ini.');

        case 'hapus_log':
            @unlink($logFile);
            balik('Riwayat aktivitas dibersihkan.');
    }
    balik('Aksi tidak dikenal.');
}

$produk = load_produk($port);
$log    = read_log($logFile);
$msg    = (string)($_GET['msg'] ?? '');
$totalStok = 0;
$maxStok   = 1;
foreach ($produk as $p) {
    $totalStok += (int)$p['stok'];
    $maxStok    = max($maxStok, (int)$p['stok']);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($me['name']) ?> - Toko Terdistribusi</title>
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<?php bar_user($user); ?>
<input type="checkbox" id="tema" class="tema-cb" aria-label="Ganti tema terang/gelap"><label for="tema" class="tema-btn" title="Ganti tema terang / gelap">&#127763; Tema</label>
<div class="bg-blob b1"></div><div class="bg-blob b2"></div><div class="bg-blob b3"></div>

<div class="wrap">

    <header class="hero">
        <div>
            <span class="eyebrow">Halaman Cabang &middot; port <?= $port ?></span>
            <h1><?= $me['icon'] ?> <span class="grad"><?= h($me['name']) ?></span></h1>
            <p>Kelola barang dan stok cabang ini. Pusat membaca data ini lewat API (Send/Recv), dan mengirim pesan ke cabang ini lewat Scatter dan Broadcast.</p>
        </div>
        <div class="hero-stat">
            <div class="big"><?= angka_naik(count($produk)) ?><small> jenis</small></div>
            <div><?= angka_naik($totalStok) ?> pcs total stok</div>
        </div>
    </header>

    <?php if ($msg !== ''): ?>
        <div class="flash"><?= h($msg) ?></div>
    <?php endif; ?>
    <?php if (!$isAdmin): ?>
        <div class="flash err">Anda login sebagai <b>user</b>: hanya bisa melihat. Perubahan data khusus admin.</div>
    <?php endif; ?>

    <!-- ============ STATUS CABANG (bisa dimatikan sendiri) ============ -->
    <div class="banner <?= $isDown ? 'down' : 'up' ?>">
        <div>
            <b><?= $isDown ? '⛔ Cabang ini sedang MATI' : '✅ Cabang ini ONLINE' ?></b><br>
            <small class="muted">
                <?= $isDown
                    ? 'Pusat tidak bisa menghubungi cabang ini (Send/Recv, Scatter, dan Broadcast gagal ke sini).'
                    : 'Pusat bisa menghubungi cabang ini.' ?>
            </small>
        </div>
        <form method="post" action="/"><?= csrf_field() ?>
            <input type="hidden" name="aksi" value="toggle_self">
            <button class="btn <?= $isDown ? '' : 'btn-danger' ?>" type="submit"><?= $isDown ? '⏻ Nyalakan cabang' : '⏻ Matikan cabang' ?></button>
        </form>
    </div>

    <!-- ============ CRUD BARANG ============ -->
    <main class="card">
        <h2>📦 Barang &amp; Stok</h2>

        <form method="post" action="/" class="add"><?= csrf_field() ?>
            <input type="hidden" name="aksi" value="tambah">
            <input type="text" name="nama" placeholder="Nama barang baru" maxlength="40" required>
            <input type="number" name="stok" placeholder="Stok" min="0" value="0">
            <input type="number" name="harga" placeholder="Harga (Rp)" min="0" value="0">
            <button class="btn" type="submit">➕ Tambah barang</button>
        </form>

        <div class="scroll-x">
        <table class="tbl">
            <tr><th>Barang</th><th>Stok &amp; Harga</th><th>Tambah stok</th><th></th></tr>
            <?php if (!$produk): ?>
                <tr><td colspan="4" class="muted">Belum ada barang. Tambahkan lewat form di atas.</td></tr>
            <?php endif; ?>
            <?php foreach ($produk as $nama => $p): $nama = (string)$nama; ?>
                <tr>
                    <td><b><?= h($nama) ?></b><br><small class="muted"><?= h(rp($p['harga'])) ?></small>
                        <div class="meter <?= (int)$p['stok'] <= 10 ? 'low' : '' ?>" style="--c:<?= h($me['color']) ?>" title="Stok relatif terhadap barang terbanyak"><i style="width:<?= max(3, (int)round((int)$p['stok'] / $maxStok * 100)) ?>%"></i></div></td>
                    <td>
                        <form method="post" action="/"><?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="simpan">
                            <input type="hidden" name="nama" value="<?= h($nama) ?>">
                            <input type="number" name="stok" min="0" value="<?= (int)$p['stok'] ?>" title="Stok">
                            <input type="number" name="harga" min="0" value="<?= (int)$p['harga'] ?>" title="Harga">
                            <button class="btn-mini" type="submit">💾 Simpan</button>
                        </form>
                        <?php if ((int)$p['stok'] <= 10): ?><span class="low"> ⚠ stok menipis</span><?php endif; ?>
                    </td>
                    <td>
                        <form method="post" action="/"><?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="tambah_stok">
                            <input type="hidden" name="nama" value="<?= h($nama) ?>">
                            <input type="number" name="jumlah" min="1" placeholder="+ jumlah">
                            <button class="btn-mini" type="submit">➕ Tambah</button>
                        </form>
                    </td>
                    <td>
                        <form method="post" action="/"><?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="hapus">
                            <input type="hidden" name="nama" value="<?= h($nama) ?>">
                            <button class="btn-mini" type="submit">🗑️ Hapus</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
        </div>
    </main>

    <!-- ============ AKTIVITAS DARI PUSAT ============ -->
    <main class="card" style="margin-top:18px">
        <h2>📥 Aktivitas dari Pusat</h2>
        <p class="muted">Yang benar-benar diterima cabang ini: pertanyaan stok (Send/Recv), potongan data (Scatter), dan pengumuman (Broadcast). <a href="/">Muat ulang</a></p>
        <?php if ($log): ?>
            <form method="post" action="/" class="form"><?= csrf_field() ?>
                <input type="hidden" name="aksi" value="hapus_log">
                <button class="btn ghost" type="submit">🗑️ Bersihkan riwayat</button>
            </form>
        <?php endif; ?>
        <div class="logs" style="display:block">
            <?php if (!$log): ?>
                <div class="log-empty">Belum ada aktivitas dari Pusat</div>
            <?php else: foreach ($log as $e): ?>
                <div class="log-item">
                    <div><span class="chip <?= h($e['type']) ?>"><?= h($e['type']) ?></span> <small><?= h($e['time']) ?> · <?= h($e['msg_id']) ?></small></div>
                    <div><?= h($e['text']) ?></div>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </main>

    <footer>Halaman cabang (PHP native) &middot; Pusat: <a href="http://<?= HOST ?>:<?= COORD_PORT ?>/">http://<?= HOST ?>:<?= COORD_PORT ?></a></footer>
</div>
</body>
</html>