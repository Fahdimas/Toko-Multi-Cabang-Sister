<?php
/**
 * NODE / CABANG TOKO
 * Satu file ini dipakai oleh SEMUA cabang. Identitas cabang ditentukan oleh PORT.
 *
 * Jalankan:  php -S 127.0.0.1:8001 node.php
 *            php -S 127.0.0.1:8002 node.php   (dst)
 *
 * Node ini adalah sebuah API: menerima JSON (POST) dan membalas JSON.
 */
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

$port = (int)($_SERVER['SERVER_PORT'] ?? 0);
if (!isset(NODES[$port])) {
    reply(500, ['error' => "Port $port belum didaftarkan di config.php"]);
}
$me = NODES[$port];

if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0777, true);
}
$statusFile = DATA_DIR . "/status_$port.txt";
$logFile    = DATA_DIR . "/log_$port.json";

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
$action = $input['action'] ?? 'ping';
$base   = ['node' => $me['name'], 'port' => $port];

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

/* ---------- perintah admin (tetap jalan walau cabang "mati") ---------- */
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

/* ---------- simulasi cabang mati ---------- */
$isDown = is_file($statusFile) && trim((string)file_get_contents($statusFile)) === 'down';
if ($isDown) {
    reply(503, $base + ['error' => 'Cabang sedang mati (simulasi)']);
}

/* ---------- perintah normal ---------- */
switch ($action) {

    case 'ping':
        reply(200, $base + ['ok' => true, 'time' => date('H:i:s')]);

    // MPI Send/Recv: pusat minta stok, cabang membalas
    case 'stock':
        mt_srand($port * 31);
        $stock = [];
        foreach (PRODUCTS as $p) {
            $stock[$p] = mt_rand(5, 120);
        }
        $item = $input['item'] ?? '';
        if (!isset($stock[$item])) {
            reply(404, $base + ['error' => 'Produk tidak ditemukan']);
        }
        reply(200, $base + ['ok' => true, 'item' => $item, 'qty' => $stock[$item]]);

    // MPI Scatter-Gather: cabang menghitung potongan data yang diterima
    case 'compute':
        $nums = array_map('floatval', (array)($input['numbers'] ?? []));
        if (count($nums) === 0) {
            reply(400, $base + ['error' => 'Data kosong']);
        }
        usleep(150000); // pura-pura "bekerja" 0,15 detik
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
