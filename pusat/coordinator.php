<?php
/**
 * LOGIKA PUSAT (COORDINATOR)
 * Berisi 3 demo: Send/Recv (point-to-point), Scatter-Gather, dan Broadcast.
 * Komunikasi ke cabang memakai API (HTTP + JSON) lewat cURL bawaan PHP.
 */

/* ===================== KOMUNIKASI API ===================== */

function node_url(int $port): string
{
    return 'http://' . HOST . ':' . $port . '/';
}

/**
 * Kirim request ke BANYAK node sekaligus (paralel) memakai curl_multi.
 * $jobs = [ port => payload(array) ]
 * Hasil = [ port => ['ok','http','data','ms','err'] ]
 */
function call_nodes(array $jobs, float $timeout = 2.0): array
{
    $mh = curl_multi_init();
    $handles = [];
    foreach ($jobs as $port => $payload) {
        $ch = curl_init(node_url((int)$port));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER    => true,
            CURLOPT_POST              => true,
            CURLOPT_POSTFIELDS        => json_encode($payload),
            CURLOPT_HTTPHEADER        => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT_MS => 800,
            CURLOPT_TIMEOUT_MS        => (int)($timeout * 1000),
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$port] = $ch;
    }

    $running = 0;
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running > 0 && curl_multi_select($mh, 0.1) === -1) {
            usleep(1000);
        }
    } while ($running > 0 && $status === CURLM_OK);

    $out = [];
    foreach ($handles as $port => $ch) {
        $body = curl_multi_getcontent($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ms   = round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
        $err  = curl_error($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        $out[$port] = [
            'ok'   => ($http === 200 && is_array($data)),
            'http' => $http,
            'data' => is_array($data) ? $data : null,
            'ms'   => $ms,
            'err'  => $err,
        ];
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
    return $out;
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

function demo_scatter(string $raw): array
{
    $parts = preg_split('/[\s,;]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY);
    $nums  = [];
    foreach ($parts as $p) {
        if (is_numeric($p)) {
            $nums[] = (float)$p;
        }
    }
    if (count($nums) < 1) {
        return ['error' => 'Masukkan minimal 1 angka (pisahkan dengan koma).'];
    }

    $ports  = array_keys(NODES);
    $size   = (int)ceil(count($nums) / count($ports));
    $chunks = array_chunk($nums, $size);

    // SCATTER: bagi data ke cabang
    $jobs = [];
    $trace = [];
    foreach ($chunks as $i => $c) {
        $p = $ports[$i];
        $jobs[$p] = ['action' => 'compute', 'numbers' => $c];
        $trace[] = tr('Pusat', nname($p), 'SCATTER: kirim [' . implode(', ', $c) . ']', 'ok');
    }
    $res = call_nodes($jobs, 3.0);

    // GATHER: kumpulkan hasil
    $total = 0.0;
    $complete = true;
    $rows = [];
    foreach ($chunks as $i => $c) {
        $p = $ports[$i];
        $r = $res[$p];
        if ($r['ok']) {
            $sum = $r['data']['sum'];
            $total += $sum;
            $trace[] = tr(nname($p), 'Pusat', 'GATHER: subtotal = ' . $sum, 'ok', $r['ms']);
        } else {
            $sum = null;
            $complete = false;
            $trace[] = tr(nname($p), 'Pusat', 'GATHER: gagal, ' . errmsg($r), 'fail', $r['ms']);
        }
        $rows[] = ['port' => $p, 'chunk' => $c, 'sum' => $sum];
    }

    return [
        'trace' => $trace, 'rows' => $rows, 'total' => $total,
        'expected' => array_sum($nums), 'complete' => $complete, 'count' => count($nums),
    ];
}

/* ===================== MPI 3: BROADCAST ===================== */

function demo_broadcast(string $text): array
{
    $msgId = 'MSG-' . substr(md5(uniqid('', true)), 0, 6);
    $jobs = [];
    foreach (NODES as $p => $_) {
        $jobs[$p] = ['action' => 'message', 'msg_id' => $msgId, 'type' => 'broadcast', 'text' => $text, 'from' => 'Pusat'];
    }
    $res = call_nodes($jobs);

    $trace = [];
    $ok = 0;
    foreach ($res as $p => $r) {
        $trace[] = tr('Pusat', nname($p), 'BROADCAST: "' . $text . '"', 'ok');
        if ($r['ok']) {
            $ok++;
            $trace[] = tr(nname($p), 'Pusat', 'ACK diterima', 'ok', $r['ms']);
        } else {
            $trace[] = tr(nname($p), 'Pusat', 'Tidak ada ACK, ' . errmsg($r) . ' (tanpa retry)', 'fail', $r['ms']);
        }
    }
    return ['trace' => $trace, 'msg_id' => $msgId, 'delivered' => $ok, 'total' => count(NODES)];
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
