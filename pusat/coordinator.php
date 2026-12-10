<?php
/**
 * LOGIKA PUSAT (COORDINATOR)
 * Berisi 3 demo: Send/Recv (point-to-point), Scatter-Gather, dan Broadcast.
 * Komunikasi ke cabang memakai API (HTTP + JSON) lewat stream socket bawaan PHP (tanpa cURL).
 */

/* ===================== KOMUNIKASI API ===================== */

function node_url(int $port): string
{
    return 'http://' . HOST . ':' . $port . '/';
}

/**
 * Kirim request ke BANYAK node sekaligus (paralel) memakai stream socket bawaan PHP
 * (stream_socket_client + stream_select), tanpa ekstensi cURL.
 * $jobs = [ port => payload(array) ]
 * Hasil = [ port => ['ok','http','data','ms','err'] ]
 */
function call_nodes(array $jobs, float $timeout = 2.0): array
{
    $token = api_token();
    $t0    = microtime(true);
    $conn  = [];   // id resource => ['port','fp','buf']
    $out   = [];

    foreach ($jobs as $port => $payload) {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $req  = "POST / HTTP/1.1\r\nHost: " . HOST . ':' . $port . "\r\n"
              . "Content-Type: application/json\r\nX-Api-Token: $token\r\n"
              . 'Content-Length: ' . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body;
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client('tcp://' . HOST . ':' . $port, $errno, $errstr, 0.8);
        if (!$fp) {
            $out[$port] = ['ok' => false, 'http' => 0, 'data' => null, 'ms' => round((microtime(true) - $t0) * 1000), 'err' => $errstr ?: 'koneksi ditolak'];
            continue;
        }
        fwrite($fp, $req);              // request kecil, ditulis sebelum mode non-blocking
        stream_set_blocking($fp, false);
        $conn[(int)$fp] = ['port' => $port, 'fp' => $fp, 'buf' => ''];
    }

    while ($conn) {
        $sisa = $timeout - (microtime(true) - $t0);
        if ($sisa <= 0) {
            break;
        }
        $read = array_column($conn, 'fp');
        $w = $e = null;
        if (@stream_select($read, $w, $e, 0, (int)min(200000, $sisa * 1000000)) === false) {
            break;
        }
        foreach ($read as $fp) {
            $id    = (int)$fp;
            $chunk = fread($fp, 65536);
            if ($chunk !== false && $chunk !== '') {
                $conn[$id]['buf'] .= $chunk;
            }
            if (feof($fp)) {
                $out[$conn[$id]['port']] = parse_http_response($conn[$id]['buf'], round((microtime(true) - $t0) * 1000));
                fclose($fp);
                unset($conn[$id]);
            }
        }
    }
    foreach ($conn as $c) {      // sisa = timeout
        fclose($c['fp']);
        $out[$c['port']] = ['ok' => false, 'http' => 0, 'data' => null, 'ms' => round($timeout * 1000), 'err' => 'timeout'];
    }

    $urut = [];
    foreach (array_keys($jobs) as $port) {
        $urut[$port] = $out[$port];
    }
    return $urut;
}

/** Urai balasan HTTP mentah menjadi ['ok','http','data','ms','err']. */
function parse_http_response(string $raw, $ms): array
{
    $gagal = ['ok' => false, 'http' => 0, 'data' => null, 'ms' => $ms, 'err' => 'balasan tidak valid'];
    $pos = strpos($raw, "\r\n\r\n");
    if ($pos === false || !preg_match('#^HTTP/\d\.\d (\d{3})#', $raw, $m)) {
        return $gagal;
    }
    $head = substr($raw, 0, $pos);
    $body = substr($raw, $pos + 4);
    if (stripos($head, 'transfer-encoding: chunked') !== false) {
        $dec = '';
        while ($body !== '' && ($p = strpos($body, "\r\n")) !== false) {
            $len = hexdec(substr($body, 0, $p));
            if ($len === 0) {
                break;
            }
            $dec .= substr($body, $p + 2, $len);
            $body = substr($body, $p + 2 + $len + 2);
        }
        $body = $dec;
    }
    $http = (int)$m[1];
    $data = json_decode($body, true);
    return ['ok' => ($http === 200 && is_array($data)), 'http' => $http, 'data' => is_array($data) ? $data : null, 'ms' => $ms, 'err' => ''];
}

/** Kirim request ke SATU node. */
function call_node(int $port, array $payload, float $timeout = 2.0): array
{
    return call_nodes([$port => $payload], $timeout)[$port];
}

function nname(int $port): string
{
    return NODES[$port]['name'] ?? "Node $port";
}

/** Alasan gagal dalam bahasa manusia. */
function errmsg(array $r): string
{
    if ($r['http'] === 503) {
        return 'cabang mati (503)';
    }
    if ($r['http'] === 404) {
        return 'barang tidak ada di cabang itu (404)';
    }
    if ($r['http'] === 0) {
        return 'tidak ada respon / timeout';
    }
    return 'error HTTP ' . $r['http'];
}

/** Satu baris catatan alur pesan (ditampilkan sebagai timeline). */
function tr(string $from, string $to, string $label, string $status, $ms = null): array
{
    return ['from' => $from, 'to' => $to, 'label' => $label, 'status' => $status, 'ms' => $ms];
}

/** Cek status semua cabang (online / simulated / offline). */
function node_status_all(): array
{
    $jobs = [];
    foreach (NODES as $p => $_) {
        $jobs[$p] = ['action' => 'ping'];
    }
    $res = call_nodes($jobs, 1.5);
    foreach ($res as $p => $r) {
        if ($r['ok']) {
            $res[$p]['state'] = 'online';
        } elseif ($r['http'] === 503) {
            $res[$p]['state'] = 'simulated';
        } else {
            $res[$p]['state'] = 'offline';
        }
    }
    return $res;
}

/** Nyalakan/matikan cabang (simulasi). */
function toggle_node(int $port, string $currentState): bool
{
    $new = ($currentState === 'online') ? 'down' : 'up';
    return call_node($port, ['action' => 'set_status', 'status' => $new])['ok'];
}

/* ===================== KELOLA CABANG (tambah / hapus) ===================== */

/** Pilihan ikon untuk cabang baru. */
const IKON_CABANG = ['🏬', '🏪', '🏘️', '🌆', '🌴', '🌋', '🏝️', '🚉', '✈️', '🏰', '⛰️', '🌾'];
const MAKS_CABANG = 12;

/** Apakah ada server yang menjawab di port ini? */
function port_terbuka(int $port, float $timeout = 0.25): bool
{
    $fp = @fsockopen(HOST, $port, $errno, $errstr, $timeout);
    if ($fp) {
        fclose($fp);
        return true;
    }
    return false;
}

/** Perintah manual untuk menjalankan server cabang (ditampilkan bila otomatis gagal). */
function perintah_node(int $port): string
{
    return 'php -S ' . HOST . ':' . $port . ' node.php';
}

/**
 * Jalankan server cabang baru di latar belakang (php -S HOST:PORT node.php).
 * Mengembalikan true bila port sudah menjawab dalam +-2 detik.
 */
function jalankan_node(int $port): bool
{
    $root   = dirname(__DIR__);
    $router = $root . DIRECTORY_SEPARATOR . 'node.php';
    $php    = PHP_BINARY;
    if (!function_exists('exec') && !function_exists('popen')) {
        return false;
    }
    if (stripos(PHP_OS_FAMILY, 'Windows') === 0) {
        $cmd = 'start "Cabang :' . $port . '" /B "' . $php . '" -S ' . HOST . ':' . $port . ' -t "' . $root . '" "' . $router . '" >NUL 2>&1';
        @pclose(@popen($cmd, 'r'));
    } else {
        // Penting: tutup dulu semua file/socket warisan (fd 3 ke atas). Kalau tidak, server cabang baru ikut memegang
        // socket port Pusat, sehingga Pusat tidak bisa dijalankan ulang ("Address already in use").
        $tutup = 'for ((i=3;i<256;i++)); do eval "exec $i>&-"; done; exec "$@"';
        $cmd = 'cd ' . escapeshellarg($root) . ' && nohup bash -c ' . escapeshellarg($tutup) . ' _ '
            . escapeshellarg($php) . ' -S ' . HOST . ':' . $port . ' ' . escapeshellarg($router) . ' >/dev/null 2>&1 </dev/null &';
        @exec($cmd);
    }
    for ($i = 0; $i < 20; $i++) {
        usleep(100000);
        if (port_terbuka($port)) {
            return true;
        }
    }
    return false;
}

/** Tulis ulang daftar cabang tambahan (dengan kunci file supaya aman). */
function simpan_cabang_tambahan(array $daftar): void
{
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0777, true);
    }
    file_put_contents(file_cabang_tambahan(), json_encode($daftar, JSON_UNESCAPED_UNICODE), LOCK_EX);
}

/**
 * Daftarkan cabang baru lalu jalankan servernya.
 * Hasil: ['ok' => bool, 'msg' => string, 'port' => int|null, 'started' => bool, 'cmd' => string]
 */
function tambah_cabang(string $nama, string $kode, string $ikon): array
{
    $gagal = fn(string $m) => ['ok' => false, 'msg' => $m, 'port' => null, 'started' => false, 'cmd' => ''];

    $nama = trim(preg_replace('/\s+/', ' ', $nama));
    $nama = preg_replace('/^cabang\s+/i', '', $nama);
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 .\-]{1,22}$/', $nama)) {
        return $gagal('Nama kota 2-23 karakter (huruf A-Z, angka, spasi, titik, strip).');
    }
    $nama = 'Cabang ' . ucwords(strtolower($nama));

    $kode = strtoupper(trim($kode));
    if ($kode === '') {
        $kode = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', substr($nama, 7)), 0, 3));
    }
    if (!preg_match('/^[A-Z0-9]{2,4}$/', $kode)) {
        return $gagal('Kode singkat 2-4 huruf/angka (contoh: MDN).');
    }
    if (!in_array($ikon, IKON_CABANG, true)) {
        $ikon = IKON_CABANG[0];
    }
    if (count(NODES) >= MAKS_CABANG) {
        return $gagal('Maksimal ' . MAKS_CABANG . ' cabang supaya tampilan tetap rapi.');
    }
    foreach (NODES as $n) {
        if (strtolower($n['name']) === strtolower($nama)) {
            return $gagal($nama . ' sudah ada.');
        }
        if ($n['short'] === $kode) {
            return $gagal('Kode ' . $kode . ' sudah dipakai ' . $n['name'] . '.');
        }
    }

    // cari port kosong: setelah port tertinggi, lewati yang sedang dipakai program lain
    $port = max(array_keys(NODES)) + 1;
    $coba = 0;
    while (($port === COORD_PORT || port_terbuka($port)) && $coba++ < 30) {
        $port++;
    }
    if ($coba >= 30) {
        return $gagal('Tidak menemukan port kosong.');
    }

    $tambahan        = muat_cabang_tambahan();
    $tambahan[$port] = [
        'name'  => $nama,
        'short' => $kode,
        'icon'  => $ikon,
        'color' => WARNA_CABANG[count($tambahan) % count(WARNA_CABANG)],
    ];
    simpan_cabang_tambahan($tambahan);

    $jalan = jalankan_node($port);
    return [
        'ok' => true, 'port' => $port, 'started' => $jalan, 'cmd' => perintah_node($port),
        'msg' => $nama . ' ditambahkan di port ' . $port . ($jalan ? ' dan servernya sudah jalan.' : '. Server belum jalan otomatis, jalankan manual: ' . perintah_node($port)),
    ];
}

/** Hapus cabang tambahan (cabang bawaan tidak bisa dihapus). Server dihentikan bila bisa. */
function hapus_cabang(int $port): array
{
    $tambahan = muat_cabang_tambahan();
    if (!isset($tambahan[$port])) {
        return ['ok' => false, 'msg' => 'Hanya cabang tambahan yang bisa dihapus.'];
    }
    $nama = $tambahan[$port]['name'];
    call_node($port, ['action' => 'shutdown'], 1.0);   // minta server cabang berhenti sendiri
    unset($tambahan[$port]);
    simpan_cabang_tambahan($tambahan);
    foreach (['produk_%d.json', 'log_%d.json', 'status_%d.txt'] as $f) {
        @unlink(DATA_DIR . '/' . sprintf($f, $port));
    }
    return ['ok' => true, 'msg' => $nama . ' dihapus.'];
}

/* ===================== MPI 1: SEND / RECV ===================== */

function demo_sendrecv(int $port, string $item): array
{
    $r = call_node($port, ['action' => 'stock', 'item' => $item]);
    $name = nname($port);
    $trace = [tr('Pusat', $name, "SEND: \"Berapa stok $item?\"", 'ok')];
    $qty = null;
    if ($r['ok']) {
        $qty = $r['data']['qty'];
        $trace[] = tr($name, 'Pusat', "RECV: stok $item = $qty pcs", 'ok', $r['ms']);
    } else {
        $trace[] = tr($name, 'Pusat', 'RECV: gagal, ' . errmsg($r), 'fail', $r['ms']);
    }
    return ['trace' => $trace, 'ok' => $r['ok'], 'port' => $port, 'item' => $item, 'qty' => $qty, 'err' => $r['ok'] ? '' : errmsg($r)];
}

/* ===================== MPI 2: SCATTER (+ GATHER) ===================== */

/**
 * Bagi data ke sejumlah proses secara ADIL (seperti MPI_Scatterv).
 * Contoh 10 transaksi ke 4 cabang -> 3, 3, 2, 2 (bukan 3, 3, 3, 1).
 */
function split_even(array $nums, int $parts): array
{
    $n      = count($nums);
    $base   = intdiv($n, $parts);
    $extra  = $n % $parts;      // sisa dibagikan satu-satu ke cabang pertama
    $chunks = [];
    $pos    = 0;
    for ($i = 0; $i < $parts; $i++) {
        $len      = $base + ($i < $extra ? 1 : 0);
        $chunks[] = array_slice($nums, $pos, $len);
        $pos     += $len;
    }
    return $chunks;
}

function demo_scatter(string $raw, int $acak = 0): array
{
    // Mode acak: Pusat "menerima" sejumlah transaksi hari ini (nilai 50 s/d 600 ribu Rupiah)
    if ($acak > 0) {
        $acak = min($acak, 60);
        $raw  = '';
        $tmp  = [];
        for ($i = 0; $i < $acak; $i++) {
            $tmp[] = mt_rand(5, 60) * 10;
        }
        $raw = implode(', ', $tmp);
    }
    $parts = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
    $nums  = [];
    foreach ($parts as $p) {
        if (is_numeric($p)) {
            $nums[] = (float)$p;
        }
    }
    if (count($nums) < 1) {
        return ['error' => 'Masukkan minimal 1 nilai transaksi (pisahkan dengan koma), atau isi kolom "transaksi acak".'];
    }
    if (count($nums) > 60) {
        $nums = array_slice($nums, 0, 60); // batasi supaya tampilan tetap rapi
    }

    $ports  = array_keys(NODES);
    $chunks = split_even($nums, count($ports));

    // LANGKAH 1-2: SPLIT di Pusat, lalu SCATTER (kirim potongan BERBEDA ke tiap cabang)
    $jobs  = [];
    $trace = [];
    foreach ($chunks as $i => $c) {
        if (count($c) === 0) {
            continue; // data lebih sedikit dari jumlah cabang -> cabang ini tidak kebagian
        }
        $p = $ports[$i];
        $jobs[$p] = ['action' => 'compute', 'numbers' => $c];
        $trace[] = tr('Pusat', nname($p), 'SCATTER: kirim [' . implode(', ', $c) . ']', 'ok');
    }
    $res = call_nodes($jobs, 3.0);

    // LANGKAH 3-4: cabang menghitung, Pusat mengumpulkan (GATHER) subtotal tiap cabang
    $total    = 0.0;
    $complete = true;
    $rows     = [];
    $offset   = 0;
    foreach ($chunks as $i => $c) {
        $p   = $ports[$i];
        $row = [
            'rank' => $i + 1, 'port' => $p, 'chunk' => $c, 'from' => $offset + 1, 'to' => $offset + count($c),
            'used' => count($c) > 0, 'sum' => null, 'min' => null, 'max' => null, 'ms' => null,
        ];
        $offset += count($c);
        if (count($c) === 0) {
            $trace[] = tr(nname($p), 'Pusat', 'Tidak kebagian transaksi (transaksi lebih sedikit dari jumlah cabang)', 'skip');
            $rows[] = $row;
            continue;
        }
        $r = $res[$p];
        $row['ms'] = $r['ms'];
        if ($r['ok']) {
            $row['sum'] = $r['data']['sum'];
            $row['min'] = $r['data']['min'] ?? null;
            $row['max'] = $r['data']['max'] ?? null;
            $total += $row['sum'];
            $trace[] = tr(nname($p), 'Pusat', 'GATHER: subtotal = ' . $row['sum'], 'ok', $r['ms']);
        } else {
            $complete = false;
            $trace[] = tr(nname($p), 'Pusat', 'GATHER: gagal, ' . errmsg($r), 'fail', $r['ms']);
        }
        $rows[] = $row;
    }

    return [
        'trace' => $trace, 'rows' => $rows, 'total' => $total, 'numbers' => $nums,
        'expected' => array_sum($nums), 'complete' => $complete, 'count' => count($nums),
    ];
}

/* ===================== MPI 3: BROADCAST ===================== */

function demo_broadcast(string $text, string $oleh = 'Pusat'): array
{
    $msgId = 'MSG-' . substr(md5(uniqid('', true)), 0, 6);
    $jobs = [];
    foreach (NODES as $p => $_) {
        $jobs[$p] = ['action' => 'message', 'msg_id' => $msgId, 'type' => 'broadcast', 'text' => $text, 'from' => $oleh];
    }
    $res = call_nodes($jobs);

    $trace = [];
    $ok = 0;
    $rows = [];
    foreach ($res as $p => $r) {
        $rows[] = ['port' => $p, 'ok' => $r['ok'], 'ms' => $r['ms']];
        $trace[] = tr('Pusat', nname($p), 'BROADCAST: "' . $text . '"', 'ok');
        if ($r['ok']) {
            $ok++;
            $trace[] = tr(nname($p), 'Pusat', 'ACK diterima', 'ok', $r['ms']);
        } else {
            $trace[] = tr(nname($p), 'Pusat', 'Tidak ada ACK, ' . errmsg($r) . ' (tanpa retry)', 'fail', $r['ms']);
        }
    }
    return ['trace' => $trace, 'msg_id' => $msgId, 'delivered' => $ok, 'total' => count(NODES), 'rows' => $rows, 'text' => $text];
}

/* ===================== MONITOR LOG ===================== */

function fetch_logs(): array
{
    $jobs = [];
    foreach (NODES as $p => $_) {
        $jobs[$p] = ['action' => 'get_log'];
    }
    return call_nodes($jobs);
}

function clear_logs(): void
{
    $jobs = [];
    foreach (NODES as $p => $_) {
        $jobs[$p] = ['action' => 'clear_log'];
    }
    call_nodes($jobs);
}