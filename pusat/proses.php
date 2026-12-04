<?php
/**
 * PROSES PUSAT (file PHP)
 * Menerima form dari index.html, menghubungi cabang lewat API (HTTP + JSON),
 * lalu menampilkan hasilnya.
 * Jalankan: php -S 127.0.0.1:8000 -t pusat   (lalu buka http://127.0.0.1:8000)
 */
require __DIR__ . '/../config.php';

if (!function_exists('curl_init')) {
    die('<h2>Ekstensi cURL belum aktif.</h2><p>Aktifkan <code>extension=curl</code> di php.ini lalu jalankan ulang.</p>');
}
require __DIR__ . '/coordinator.php';

$aksi = $_POST['aksi'] ?? $_GET['aksi'] ?? '';

/* ---------- aksi yang langsung redirect ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi === 'toggle') {
    $port = (int)($_POST['port'] ?? 0);
    if (isset(NODES[$port])) {
        toggle_node($port, (string)($_POST['state'] ?? 'online'));
    }
    header('Location: proses.php?aksi=status');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi === 'clear_log') {
    clear_logs();
    header('Location: proses.php?aksi=log');
    exit;
}
if (!in_array($aksi, ['sendrecv', 'scatter', 'broadcast', 'status', 'log'], true)) {
    header('Location: index.html');
    exit;
}

/* ---------- jalankan demo ---------- */
$result = null;
$judul  = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    switch ($aksi) {
        case 'sendrecv':
            $port = (int)($_POST['port'] ?? 0);
            $item = (string)($_POST['item'] ?? '');
            $item = trim($item);
            if (isset(NODES[$port]) && $item !== '') {
                $result = demo_sendrecv($port, $item);
            }
            break;
        case 'scatter':
            $result = demo_scatter((string)($_POST['numbers'] ?? ''));
            break;
        case 'broadcast':
            $result = demo_broadcast(trim((string)($_POST['text'] ?? '')) ?: 'Halo semua cabang!');
            break;
    }
}
$judul = ['sendrecv' => '📨 Hasil Send / Recv', 'scatter' => '🧩 Hasil Scatter', 'broadcast' => '📢 Hasil Broadcast',
          'status' => '🔌 Status Cabang', 'log' => '📜 Log Cabang'][$aksi];

/* ===================== FUNGSI TAMPILAN ===================== */
function render_trace(array $trace): void
{
    $label = ['ok' => 'OK', 'fail' => 'GAGAL', 'skip' => 'SKIP', 'retry' => 'RETRY'];
    echo '<ol class="trace">';
    foreach ($trace as $i => $t) {
        $st = $t['status'];
        echo '<li class="tr ' . h($st) . '" style="animation-delay:' . ($i * 60) . 'ms">';
        echo '<span class="n">' . ($i + 1) . '</span>';
        echo '<div class="route"><b>' . h($t['from']) . '</b><i>➜</i><b>' . h($t['to']) . '</b></div>';
        echo '<div class="lbl">' . h($t['label']) . '</div>';
        echo '<div class="meta">';
        if ($t['ms'] !== null) {
            echo '<span class="ms">' . h($t['ms']) . ' ms</span>';
        }
        echo '<span class="chip ' . h($st) . '">' . h($label[$st] ?? $st) . '</span>';
        echo '</div></li>';
    }
    echo '</ol>';
}

function node_color(int $p): string
{
    return NODES[$p]['color'] ?? '#94a3b8';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($judul) ?> - Toko Terdistribusi</title>
    <link rel="stylesheet" href="style.css">
    <?php if ($aksi === 'log'): ?>
        <meta http-equiv="refresh" content="3">
    <?php endif; ?>
</head>
<body>
<div class="bg-blob b1"></div><div class="bg-blob b2"></div><div class="bg-blob b3"></div>

<div class="wrap">
    <nav class="tabs">
        <a href="index.html">⬅ Kembali ke form (index.html)</a>
        <a href="proses.php?aksi=status" class="<?= $aksi === 'status' ? 'active' : '' ?>">🔌 Status Cabang</a>
        <a href="proses.php?aksi=log" class="<?= $aksi === 'log' ? 'active' : '' ?>">📜 Log Cabang</a>
        <span class="group">Halaman cabang</span>
        <?php foreach (NODES as $p => $n): ?>
            <a href="<?= h(node_url($p)) ?>" target="_blank"><?= $n['icon'] ?> <?= h($n['short']) ?></a>
        <?php endforeach; ?>
    </nav>

    <main class="card">
        <h2><?= h($judul) ?></h2>

<?php /* ===================== SEND / RECV ===================== */ if ($aksi === 'sendrecv'): ?>
        <?php if (!$result): ?>
            <div class="alert">Data form tidak valid. Kembali ke <a href="index.html">index.html</a> dan coba lagi.</div>
        <?php else: ?>
            <div class="result">
                <?php if ($result['ok']): ?>
                    <div class="answer" style="--c:<?= node_color($result['port']) ?>">
                        <small><?= h(nname($result['port'])) ?> menjawab</small>
                        <div class="num"><?= h($result['qty']) ?> <span>pcs</span></div>
                        <small>stok <?= h($result['item']) ?></small>
                    </div>
                <?php else: ?>
                    <div class="alert">Gagal: <?= h($result['err']) ?>. Cek halaman Status Cabang, atau pastikan nama barangnya ada di cabang itu.</div>
                <?php endif; ?>
                <?php render_trace($result['trace']); ?>
            </div>
        <?php endif; ?>

<?php /* ===================== SCATTER ===================== */ elseif ($aksi === 'scatter'): ?>
        <div class="result">
        <?php if (!$result || isset($result['error'])): ?>
            <div class="alert"><?= h($result['error'] ?? 'Data form tidak valid.') ?></div>
        <?php else: ?>
            <div class="chunks">
                <?php foreach ($result['rows'] as $r): ?>
                    <div class="chunk" style="--c:<?= node_color($r['port']) ?>">
                        <div class="chunk-h"><?= NODES[$r['port']]['icon'] ?> <?= h(NODES[$r['port']]['short']) ?></div>
                        <div class="chunk-d">[<?= h(implode(', ', $r['chunk'])) ?>]</div>
                        <div class="chunk-s"><?= $r['sum'] === null ? '❌ gagal' : 'Σ = ' . h($r['sum']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="answer">
                <small>Hasil di Pusat <?= $result['complete'] ? '' : '(TIDAK LENGKAP)' ?></small>
                <div class="num"><?= h($result['total']) ?></div>
                <small>Pengecekan: jumlah langsung = <?= h($result['expected']) ?>
                    <?= $result['complete'] ? '✅ cocok' : '⚠️ ada cabang gagal' ?></small>
            </div>
            <?php render_trace($result['trace']); ?>
        <?php endif; ?>
        </div>

<?php /* ===================== BROADCAST ===================== */ elseif ($aksi === 'broadcast'): ?>
        <div class="result">
            <div class="answer">
                <small>Pesan <?= h($result['msg_id']) ?> diterima oleh</small>
                <div class="num"><?= $result['delivered'] ?><span>/ <?= $result['total'] ?> cabang</span></div>
            </div>
            <?php render_trace($result['trace']); ?>
            <p class="muted">Bukti pesan sampai bisa dilihat di <a href="proses.php?aksi=log">Log Cabang</a>.</p>
        </div>

<?php /* ===================== STATUS ===================== */ elseif ($aksi === 'status'): $status = node_status_all(); ?>
        <p class="muted">Matikan salah satu cabang untuk melihat apa yang terjadi saat Send/Recv, Scatter, atau Broadcast dijalankan.</p>
        <section class="nodes">
            <?php foreach (NODES as $p => $n):
                $s = $status[$p]; $st = $s['state']; ?>
                <div class="node <?= h($st) ?>" style="--c:<?= h($n['color']) ?>">
                    <div class="node-top"><span class="node-ico"><?= $n['icon'] ?></span><span class="dot"></span></div>
                    <div class="node-name"><?= h($n['name']) ?></div>
                    <div class="node-sub">
                        port <?= $p ?> ·
                        <?php if ($st === 'online'): ?>online · <?= h($s['ms']) ?> ms
                        <?php elseif ($st === 'simulated'): ?>mati (simulasi)
                        <?php else: ?>tidak terjangkau<?php endif; ?>
                    </div>
                    <div class="hint"><a href="<?= h(node_url($p)) ?>" target="_blank">Buka halaman cabang ↗</a></div>
                    <?php if ($st !== 'offline'): ?>
                        <form method="post" action="proses.php">
                            <input type="hidden" name="aksi" value="toggle">
                            <input type="hidden" name="port" value="<?= $p ?>">
                            <input type="hidden" name="state" value="<?= h($st) ?>">
                            <button class="btn-mini" type="submit"><?= $st === 'online' ? '⏻ Matikan' : '⏻ Nyalakan' ?></button>
                        </form>
                    <?php else: ?>
                        <div class="hint">Server node tidak jalan</div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>

<?php /* ===================== LOG ===================== */ elseif ($aksi === 'log'): $logs = fetch_logs(); ?>
        <p class="muted">Pesan yang benar-benar diterima tiap cabang. Halaman refresh otomatis tiap 3 detik.</p>
        <form method="post" action="proses.php" class="form">
            <input type="hidden" name="aksi" value="clear_log">
            <button class="btn ghost" type="submit">🗑️ Bersihkan semua log</button>
        </form>
        <div class="logs">
            <?php foreach (NODES as $p => $n): $entries = $logs[$p]['data']['log'] ?? null; ?>
                <div class="log-col" style="--c:<?= h($n['color']) ?>">
                    <div class="log-h"><?= $n['icon'] ?> <?= h($n['name']) ?></div>
                    <?php if ($entries === null): ?>
                        <div class="log-empty">Server tidak terjangkau</div>
                    <?php elseif (!$entries): ?>
                        <div class="log-empty">Belum ada pesan</div>
                    <?php else: foreach ($entries as $e): ?>
                        <div class="log-item">
                            <div><span class="chip <?= h($e['type']) ?>"><?= h($e['type']) ?></span> <small><?= h($e['time']) ?> · <?= h($e['msg_id']) ?></small></div>
                            <div><?= h($e['text']) ?></div>
                        </div>
                    <?php endforeach; endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
<?php endif; ?>

    </main>
</div>
</body>
</html>
