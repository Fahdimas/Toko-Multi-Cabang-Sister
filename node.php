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

$port = (int)($_SERVER['SERVER_PORT'] ?? 0);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

/* pakai CSS yang sama dengan Pusat */
if ($path === '/style.css') {
    header('Content-Type: text/css; charset=utf-8');
    readfile(__DIR__ . '/pusat/style.css');
    exit;
}

/* API = POST dengan Content-Type JSON (dikirim Pusat lewat cURL). Selain itu = halaman web. */
$isApi = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;

if ($isApi) {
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

function catat(string $logFile, string $type, string $text, string $msgId = '-'): void
{
    write_log($logFile, [
        'time'   => date('H:i:s'),
        'msg_id' => $msgId,
        'type'   => $type,
        'text'   => $text,
        'from'   => 'Pusat',
    ]);
}

/* =====================================================================
 *  BAGIAN 1: API UNTUK PUSAT  (request JSON -> balasan JSON)
 * ===================================================================== */
if ($isApi) {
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

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $aksi   = (string)($_POST['aksi'] ?? '');
    $produk = load_produk($port);

    switch ($aksi) {
        case 'tambah':                         // CREATE
            $nama  = trim((string)($_POST['nama'] ?? ''));
            $stok  = max(0, (int)($_POST['stok'] ?? 0));
            $harga = max(0, (int)($_POST['harga'] ?? 0));
            if ($nama === '') {
                balik('Nama barang wajib diisi.');
            }
            if (strlen($nama) > 40) {
                balik('Nama barang maksimal 40 karakter.');
            }
            if (isset($produk[$nama])) {
                balik("Barang \"$nama\" sudah ada. Gunakan Simpan / Tambah stok.");
            }
            $produk[$nama] = ['stok' => $stok, 'harga' => $harga];
            save_produk($port, $produk);
            balik("Barang \"$nama\" ditambahkan.");

        case 'simpan':                         // UPDATE (stok & harga)
            $nama = (string)($_POST['nama'] ?? '');
            if (isset($produk[$nama])) {
                $produk[$nama]['stok']  = max(0, (int)($_POST['stok'] ?? 0));
                $produk[$nama]['harga'] = max(0, (int)($_POST['harga'] ?? 0));
                save_produk($port, $produk);
                balik("Barang \"$nama\" diperbarui.");
            }
            balik('Barang tidak ditemukan.');

        case 'tambah_stok':                    // UPDATE (tambah stok)
            $nama   = (string)($_POST['nama'] ?? '');
            $jumlah = (int)($_POST['jumlah'] ?? 0);
            if (isset($produk[$nama]) && $jumlah > 0) {
                $produk[$nama]['stok'] = (int)$produk[$nama]['stok'] + $jumlah;
                save_produk($port, $produk);
                balik("Stok \"$nama\" ditambah $jumlah (sekarang {$produk[$nama]['stok']}).");
            }
            balik('Isi jumlah stok yang valid (lebih dari 0).');

        case 'hapus':                          // DELETE
            $nama = (string)($_POST['nama'] ?? '');
            if (isset($produk[$nama])) {
                unset($produk[$nama]);
                save_produk($port, $produk);
                balik("Barang \"$nama\" dihapus.");
            }
            balik('Barang tidak ditemukan.');

        case 'toggle_self':                    // cabang mematikan / menyalakan dirinya sendiri
            file_put_contents($statusFile, $isDown ? 'up' : 'down');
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
foreach ($produk as $p) {
    $totalStok += (int)$p['stok'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($me['name']) ?> - Toko Terdistribusi</title>
    <link rel="stylesheet" href="/style.css">
    <style>
        .tbl { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .tbl th { text-align: left; font-size: .8rem; color: var(--muted); text-transform: uppercase; letter-spacing: .06em; padding: 8px; }
        .tbl td { padding: 8px; border-top: 1px solid var(--card-b); vertical-align: middle; }
        .tbl input[type=number], .add input { width: 100px; padding: 7px 9px; border-radius: 10px; border: 1px solid var(--card-b); background: rgba(255,255,255,.07); color: var(--text); font: inherit; }
        .add input[type=text] { width: 190px; }
        .tbl form { display: inline-flex; gap: 6px; align-items: center; margin: 0; }
        .add { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-top: 14px; }
        .flash { margin: 0 0 16px; padding: 10px 14px; border-radius: 12px; background: rgba(52,211,153,.12); border: 1px solid rgba(52,211,153,.4); }
        .banner { padding: 12px 16px; border-radius: 14px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
        .banner.up { background: rgba(52,211,153,.12); border: 1px solid rgba(52,211,153,.4); }
        .banner.down { background: rgba(248,113,113,.12); border: 1px solid rgba(248,113,113,.45); }
        .btn-danger { background: linear-gradient(135deg, #ef4444, #f97316); }
        .low { color: var(--fail); font-weight: 700; }
        .scroll-x { overflow-x: auto; }
    </style>
</head>
<body>
<div class="bg-blob b1"></div><div class="bg-blob b2"></div><div class="bg-blob b3"></div>

<div class="wrap">

    <header class="hero">
        <div>
            <span class="eyebrow">Halaman Cabang &middot; port <?= $port ?></span>
            <h1><?= $me['icon'] ?> <span class="grad"><?= h($me['name']) ?></span></h1>
            <p>Kelola barang dan stok cabang ini. Pusat membaca data ini lewat API (Send/Recv), dan mengirim pesan ke cabang ini lewat Scatter dan Broadcast.</p>
        </div>
        <div class="hero-stat">
            <div class="big"><?= count($produk) ?><small> jenis</small></div>
            <div><?= $totalStok ?> pcs total stok</div>
        </div>
    </header>

    <?php if ($msg !== ''): ?>
        <div class="flash"><?= h($msg) ?></div>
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
        <form method="post" action="/">
            <input type="hidden" name="aksi" value="toggle_self">
            <button class="btn <?= $isDown ? '' : 'btn-danger' ?>" type="submit"><?= $isDown ? '⏻ Nyalakan cabang' : '⏻ Matikan cabang' ?></button>
        </form>
    </div>

    <!-- ============ CRUD BARANG ============ -->
    <main class="card">
        <h2>📦 Barang &amp; Stok</h2>

        <form method="post" action="/" class="add">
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
                    <td><b><?= h($nama) ?></b><br><small class="muted"><?= h(rp($p['harga'])) ?></small></td>
                    <td>
                        <form method="post" action="/">
                            <input type="hidden" name="aksi" value="simpan">
                            <input type="hidden" name="nama" value="<?= h($nama) ?>">
                            <input type="number" name="stok" min="0" value="<?= (int)$p['stok'] ?>" title="Stok">
                            <input type="number" name="harga" min="0" value="<?= (int)$p['harga'] ?>" title="Harga">
                            <button class="btn-mini" type="submit">💾 Simpan</button>
                        </form>
                        <?php if ((int)$p['stok'] <= 10): ?><span class="low"> ⚠ stok menipis</span><?php endif; ?>
                    </td>
                    <td>
                        <form method="post" action="/">
                            <input type="hidden" name="aksi" value="tambah_stok">
                            <input type="hidden" name="nama" value="<?= h($nama) ?>">
                            <input type="number" name="jumlah" min="1" placeholder="+ jumlah">
                            <button class="btn-mini" type="submit">➕ Tambah</button>
                        </form>
                    </td>
                    <td>
                        <form method="post" action="/">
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
            <form method="post" action="/" class="form">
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
