<?php
/**
 * PROSES PUSAT (file PHP)
 * Menerima form dari index.php, menghubungi cabang lewat API (HTTP + JSON),
 * lalu menampilkan hasilnya.
 * Jalankan: php -S 127.0.0.1:8000 -t pusat   (lalu buka http://127.0.0.1:8000)
 */
require __DIR__ . '/../config.php';

require __DIR__ . '/../auth.php';
require __DIR__ . '/coordinator.php';
require __DIR__ . '/viz.php';

$aksi = $_POST['aksi'] ?? $_GET['aksi'] ?? '';

/* ---------- wajib login + CSRF + pembatasan peran ---------- */
$user = wajib_login($_SERVER['REQUEST_URI'] ?? '');
csrf_cek();
$aksiAdmin = ['toggle', 'tambah_cabang', 'nyalakan_server', 'hapus_cabang', 'clear_log'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($aksi, $aksiAdmin, true) && $user['role'] !== 'admin') {
    header('Location: proses.php?aksi=' . ($aksi === 'clear_log' ? 'log' : 'status') . '&tipe=err&msg=' . urlencode('Hanya admin yang boleh melakukan aksi ini.'));
    exit;
}

/* ---------- aksi yang langsung redirect ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi === 'toggle') {
    $port = (int)($_POST['port'] ?? 0);
    if (isset(NODES[$port])) {
        toggle_node($port, (string)($_POST['state'] ?? 'online'));
    }
    header('Location: proses.php?aksi=status');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi === 'tambah_cabang') {
    $r = tambah_cabang((string)($_POST['nama'] ?? ''), (string)($_POST['kode'] ?? ''), (string)($_POST['ikon'] ?? ''));
    header('Location: proses.php?aksi=status&tipe=' . ($r['ok'] ? 'ok' : 'err') . '&msg=' . urlencode($r['msg']));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi === 'nyalakan_server') {
    $port = (int)($_POST['port'] ?? 0);
    if (isset(NODES[$port])) {
        $ok  = port_terbuka($port) || jalankan_node($port);
        $msg = $ok ? NODES[$port]['name'] . ' (port ' . $port . ') servernya sudah jalan.'
                   : 'Server port ' . $port . ' gagal dijalankan otomatis. Jalankan manual: ' . perintah_node($port);
    } else {
        $ok  = false;
        $msg = 'Cabang tidak dikenal.';
    }
    header('Location: proses.php?aksi=status&tipe=' . ($ok ? 'ok' : 'err') . '&msg=' . urlencode($msg));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi === 'hapus_cabang') {
    $r = hapus_cabang((int)($_POST['port'] ?? 0));
    header('Location: proses.php?aksi=status&tipe=' . ($r['ok'] ? 'ok' : 'err') . '&msg=' . urlencode($r['msg']));
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $aksi === 'clear_log') {
    clear_logs();
    header('Location: proses.php?aksi=log');
    exit;
}
if (!in_array($aksi, ['sendrecv', 'scatter', 'broadcast', 'status', 'log'], true)) {
    header('Location: index.php');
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
            $result = demo_scatter((string)($_POST['numbers'] ?? ''), (int)($_POST['acak'] ?? 0));
            break;
        case 'broadcast':
            $result = demo_broadcast(trim((string)($_POST['text'] ?? '')) ?: 'Halo semua cabang!', $user['username']);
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

/* ===================== TAMPILAN SCATTER (diperinci) ===================== */
/** Angka yang "naik" dari 0 (animasi CSS). Kalau bukan bilangan bulat, tampil biasa. */
function count_span($n): string
{
    $f = (float)$n;
    if (floor($f) == $f && abs($f) < 1000000000) {
        return '<span class="count" style="--to:' . (int)$f . '" aria-label="' . h(fmt($f)) . '"></span>';
    }
    return h(fmt($f));
}

/** Judul tiap langkah (nomor + judul + penjelasan singkat). $desc berisi HTML aman buatan sendiri. */
function sx_head(int $no, string $title, string $desc): void
{
    echo '<div class="sx-head"><span class="sx-no">' . $no . '</span><div><h3>' . h($title) . '</h3><p>' . $desc . '</p></div></div>';
}

/** Deretan angka berwarna. $grouped = true -> dikelompokkan per cabang. */
function sx_cells(array $rows, bool $grouped): void
{
    $k = 0;
    echo '<div class="' . ($grouped ? 'sx-groups' : 'sx-cells') . '">';
    foreach ($rows as $row) {
        $nd = NODES[$row['port']];
        if ($grouped) {
            echo '<div class="sx-group" style="--c:' . h($nd['color']) . '"><div class="sx-group-h">' . $nd['icon'] . ' ' . h($nd['short']) . ' &middot; ' . count($row['chunk']) . ' transaksi</div><div class="sx-cells">';
            if (!$row['chunk']) {
                echo '<span class="muted">(tidak kebagian)</span>';
            }
        }
        foreach ($row['chunk'] as $j => $v) {
            echo '<span class="sx-cell" style="--c:' . h($nd['color']) . ';animation-delay:' . ($k * 45) . 'ms"><small>#' . ($row['from'] + $j) . '</small>' . h(fmt($v)) . '</span>';
            $k++;
        }
        if ($grouped) {
            echo '</div></div>';
        }
    }
    echo '</div>';
}

/** Animasi Send/Recv memakai hasil asli. */
function sendrecv_viz(array $result): void
{
    $rows = [];
    foreach (NODES as $p => $_) {
        $on = ($p === $result['port']);
        $rows[] = ['port' => $p, 'active' => $on, 'ok' => $on && $result['ok'],
                   'out' => 'stok ' . $result['item'] . '?',
                   'in'  => $result['ok'] ? $result['qty'] . ' pcs' : '&#10006; gagal',
                   'sum' => $result['ok'] ? $result['qty'] . ' pcs' : '&#10006; gagal'];
    }
    foreach ($rows as &$r) {
        $r['in']  = html_entity_decode($r['in'], ENT_QUOTES, 'UTF-8');
        $r['sum'] = html_entity_decode($r['sum'], ENT_QUOTES, 'UTF-8');
    }
    unset($r);
    $name = h(nname($result['port']));
    $caps = [
        '&#9997;&#65039; 1. Pusat menyusun pertanyaan: stok ' . h($result['item']) . '?',
        '&#128232; 2. SEND: pertanyaan dikirim ke SATU cabang (' . $name . ')',
        '&#128270; 3. ' . $name . ' memeriksa stok di datanya sendiri',
        $result['ok'] ? '&#128230; 4. RECV: cabang membalas, Pusat menerima jawaban' : '&#9888;&#65039; 4. Balasan tidak datang (cabang gagal menjawab)',
        $result['ok'] ? '&#9989; 5. Pusat tahu jawabannya: ' . (int)$result['qty'] . ' pcs' : '&#10060; 5. Pusat tidak mendapat jawaban',
    ];
    flow_viz('sr', $caps, $rows,
        ['split' => '&#10067;', 'total' => $result['ok'] ? $result['qty'] . ' pcs' : '&#10006; gagal', 'bad' => !$result['ok']],
        ['#a5b4fc' => 'paket = pertanyaan (Send, Pusat &#10140; 1 cabang)', '#38bdf8' => 'paket warna = jawaban (Recv, cabang &#10140; Pusat)', 'berulang tiap 10 detik · arahkan kursor ke animasi untuk menjeda']);
}

/** Animasi Broadcast memakai hasil asli (ACK per cabang). */
function broadcast_viz(array $result): void
{
    $rows = [];
    foreach ($result['rows'] as $r) {
        $rows[] = ['port' => $r['port'], 'active' => true, 'ok' => $r['ok'],
                   'out' => "\u{1F4E2} " . $result['text'], 'in' => $r['ok'] ? "ACK \u{2713}" : "\u{2716} tanpa ACK",
                   'sum' => $r['ok'] ? "\u{2713} ACK" : "\u{2716}"];
    }
    $all = $result['delivered'] === $result['total'];
    $caps = [
        '&#9997;&#65039; 1. Pusat menulis satu pengumuman',
        '&#128226; 2. BROADCAST: pesan yang SAMA dikirim ke semua cabang',
        '&#128190; 3. Tiap cabang menyimpan pesan ke log-nya',
        $all ? '&#128236; 4. Tiap cabang membalas ACK (tanda terima)' : '&#128236; 4. Cabang yang hidup membalas ACK, yang mati diam saja',
        ($all ? '&#9989; ' : '&#9888;&#65039; ') . '5. Pusat menghitung ACK: ' . (int)$result['delivered'] . ' dari ' . (int)$result['total'] . ' cabang',
    ];
    flow_viz('bc', $caps, $rows,
        ['split' => '&#128226;', 'total' => 'ACK ' . $result['delivered'] . '/' . $result['total'], 'bad' => !$all],
        ['#a5b4fc' => 'paket &#128226; = pesan yang sama untuk semua (Broadcast)', '#34d399' => 'paket ACK = tanda terima (cabang &#10140; Pusat)', 'berulang tiap 10 detik · arahkan kursor ke animasi untuk menjeda']);
}

/** Halaman hasil Scatter (dibuat ringkas: animasi + 3 langkah). */
function render_scatter(array $result): void
{
    $rows = $result['rows'];
    $N    = (int)$result['count'];
    $M    = count(NODES);
    $used = 0;
    foreach ($rows as $r) {
        if ($r['used']) {
            $used++;
        }
    }
    $match = $result['complete'] && abs($result['total'] - $result['expected']) < 0.0001;
    ?>
    <p class="sx-intro">Tiap angka = <b>nilai satu transaksi</b> (ribu Rupiah). Pusat membagi <b><?= $N ?> transaksi</b> ke <b><?= $M ?> cabang</b>,
        tiap cabang menjumlahkan bagiannya, lalu Pusat menjumlahkan hasilnya menjadi <b>total omzet</b>.</p>

    <?php sx_viz($result); ?>

    <section class="sx-sec">
        <?php sx_head(1, 'Dibagi ke cabang (Scatter)', 'Tiap cabang menerima potongan yang <b>berbeda</b>.'); ?>
        <?php sx_cells($rows, true); ?>
        <?php if ($used < $M): ?>
            <p class="sx-hint">&#9888;&#65039; Transaksi lebih sedikit dari jumlah cabang, jadi hanya <?= $used ?> cabang yang kebagian.</p>
        <?php endif; ?>
    </section>

    <section class="sx-sec">
        <?php sx_head(2, 'Tiap cabang menghitung sendiri', 'Cabang hanya tahu potongannya sendiri.'); ?>
        <div class="sx-work">
            <?php foreach ($rows as $i => $row):
                $nd  = NODES[$row['port']];
                $cls = !$row['used'] ? 'idle' : ($row['sum'] === null ? 'bad' : 'good'); ?>
                <div class="sx-w <?= $cls ?>" style="--c:<?= h($nd['color']) ?>;animation-delay:<?= $i * 110 ?>ms">
                    <div class="sx-w-h"><span><?= $nd['icon'] ?> <?= h($nd['name']) ?></span><small>:<?= (int)$row['port'] ?></small></div>
                    <?php if (!$row['used']): ?>
                        <div class="muted">Tidak kebagian data.</div>
                    <?php else: ?>
                        <div class="sx-formula"><?= h(implode(' + ', array_map('fmt', $row['chunk']))) ?> =
                            <b><?= $row['sum'] === null ? '&#10060; gagal' : h(fmt($row['sum'])) ?></b></div>
                        <?php if ($row['sum'] !== null): ?>
                            <div class="sx-bar"><i style="width:<?= $result['total'] > 0 ? max(4, round(max(0, $row['sum']) / $result['total'] * 100)) : 4 ?>%"></i></div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="sx-sec">
        <?php sx_head(3, 'Dikumpulkan di Pusat (Gather)', 'Pusat menjumlahkan semua subtotal.'); ?>
        <div class="sx-eq">
            <?php $first = true; foreach ($rows as $i => $row): if (!$row['used']) { continue; } $nd = NODES[$row['port']];
                if (!$first) { echo '<span class="op">+</span>'; } $first = false; ?>
                <span class="term" style="--c:<?= h($nd['color']) ?>;animation-delay:<?= $i * 120 ?>ms"><small><?= h($nd['short']) ?></small><?= $row['sum'] === null ? '&#10060;' : h(fmt($row['sum'])) ?></span>
            <?php endforeach; ?>
            <span class="op">=</span>
            <span class="res"><?= count_span($result['total']) ?></span>
        </div>
        <div class="sx-check">
            <?php if ($match): ?>
                <div class="ok">&#9989; Cocok dengan hitungan langsung (<?= h(fmt($result['expected'])) ?>)</div>
                <div>&#128176; Total omzet = <b><?= h(rp($result['total'] * 1000)) ?></b></div>
            <?php else: ?>
                <div class="bad">&#9888;&#65039; Tidak lengkap karena ada cabang yang gagal. Nyalakan cabang yang mati di halaman Status Cabang.</div>
            <?php endif; ?>
        </div>
    </section>

    <details class="sx-code">
        <summary>&#128232; Catatan pesan teknis (alur HTTP)</summary>
        <?php render_trace($result['trace']); ?>
    </details>
    <?php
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
        <style>@view-transition { navigation: none; }</style>
    <?php endif; ?>
</head>
<body class="<?= $aksi === 'log' ? 'live-page' : '' ?>">
<?php bar_user($user); ?>
<input type="checkbox" id="tema" class="tema-cb" aria-label="Ganti tema terang/gelap"><label for="tema" class="tema-btn" title="Ganti tema terang / gelap">&#127763; Tema</label>
<div class="bg-blob b1"></div><div class="bg-blob b2"></div><div class="bg-blob b3"></div>

<div class="wrap">
    <nav class="tabs">
        <a href="index.php">⬅ Kembali ke form (index.php)</a>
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
            <div class="alert">Data form tidak valid. Kembali ke <a href="index.php">index.php</a> dan coba lagi.</div>
        <?php else: ?>
            <div class="result">
                <?php if ($result['ok']): ?>
                    <div class="answer ok" style="--c:<?= node_color($result['port']) ?>">
                        <small><?= h(nname($result['port'])) ?> menjawab</small>
                        <div class="num"><?= count_span($result['qty']) ?> <span>pcs</span></div>
                        <small>stok <?= h($result['item']) ?></small>
                    </div>
                <?php else: ?>
                    <div class="alert">Gagal: <?= h($result['err']) ?>. Cek halaman Status Cabang, atau pastikan nama barangnya ada di cabang itu.</div>
                <?php endif; ?>
                <?php sendrecv_viz($result); ?>
                <h3 class="sx-trace-title">&#128232; Catatan pesan teknis (alur HTTP)</h3>
                <?php render_trace($result['trace']); ?>
            </div>
        <?php endif; ?>

<?php /* ===================== SCATTER ===================== */ elseif ($aksi === 'scatter'): ?>
        <div class="result">
        <?php if (!$result || isset($result['error'])): ?>
            <div class="alert"><?= h($result['error'] ?? 'Data form tidak valid.') ?></div>
        <?php else: ?>
            <?php render_scatter($result); ?>
        <?php endif; ?>
        </div>

<?php /* ===================== BROADCAST ===================== */ elseif ($aksi === 'broadcast'): ?>
        <div class="result">
            <div class="answer <?= $result['delivered'] === $result['total'] ? 'ok' : 'warn' ?>">
                <small>Pesan <?= h($result['msg_id']) ?> diterima oleh</small>
                <div class="num"><?= count_span($result['delivered']) ?><span>/ <?= $result['total'] ?> cabang</span></div>
            </div>
            <?php broadcast_viz($result); ?>
            <h3 class="sx-trace-title">&#128232; Catatan pesan teknis (alur HTTP)</h3>
            <?php render_trace($result['trace']); ?>
            <p class="muted">Bukti pesan sampai bisa dilihat di <a href="proses.php?aksi=log">Log Cabang</a>.</p>
        </div>

<?php /* ===================== STATUS ===================== */ elseif ($aksi === 'status'): $status = node_status_all(); ?>
        <?php $pesan = (string)($_GET['msg'] ?? ''); if ($pesan !== ''): ?>
            <div class="flash <?= ($_GET['tipe'] ?? '') === 'err' ? 'err' : '' ?>"><?= h($pesan) ?></div>
        <?php endif; ?>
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
                    <?php if ($st === 'online'): ?>
                        <div class="lat"><small><span>respon</span><span><?= h($s['ms']) ?> ms</span></small><div class="meter"><i style="width:<?= max(6, min(100, (int)round($s['ms'] / 2))) ?>%"></i></div></div>
                    <?php endif; ?>
                    <?php if ($st !== 'offline'): ?>
                        <div class="hint"><a href="<?= h(node_url($p)) ?>" target="_blank">Buka halaman cabang ↗</a></div>
                    <?php endif; ?>
                    <?php if ($st !== 'offline'): ?>
                        <form method="post" action="proses.php"><?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="toggle">
                            <input type="hidden" name="port" value="<?= $p ?>">
                            <input type="hidden" name="state" value="<?= h($st) ?>">
                            <button class="btn-mini" type="submit"><?= $st === 'online' ? '⏻ Matikan' : '⏻ Nyalakan' ?></button>
                        </form>
                    <?php else: ?>
                        <div class="hint">Server node tidak jalan. Klik tombol di bawah, atau jalankan manual: <code><?= h(perintah_node($p)) ?></code></div>
                        <form method="post" action="proses.php"><?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="nyalakan_server">
                            <input type="hidden" name="port" value="<?= $p ?>">
                            <button class="btn-mini" type="submit">&#9654; Jalankan server</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($p > 8004): ?>
                        <form method="post" action="proses.php"><?= csrf_field() ?>
                            <input type="hidden" name="aksi" value="hapus_cabang">
                            <input type="hidden" name="port" value="<?= $p ?>">
                            <button class="btn-mini btn-del" type="submit">&#128465;&#65039; Hapus cabang</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="addbox" id="tambah">
            <h3>&#10133; Tambah cabang baru</h3>
            <p class="muted">Cabang baru langsung dibuatkan servernya (<code>node.php</code> di port berikutnya), lalu otomatis ikut di Send/Recv, Scatter, Broadcast, dan Log.
                Maksimal <?= MAKS_CABANG ?> cabang (sekarang <?= count(NODES) ?>).</p>
            <form method="post" action="proses.php" class="form"><?= csrf_field() ?>
                <input type="hidden" name="aksi" value="tambah_cabang">
                <label>Nama kota
                    <input type="text" name="nama" placeholder="contoh: Madiun" maxlength="23" required>
                </label>
                <label>Kode singkat (boleh kosong)
                    <input type="text" name="kode" placeholder="otomatis, contoh: MAD" maxlength="4" pattern="[A-Za-z0-9]{2,4}">
                </label>
                <div class="wide">
                    <div class="label-t">Ikon cabang</div>
                    <div class="icon-pick">
                        <?php foreach (IKON_CABANG as $k => $ik): ?>
                            <label class="check"><input type="radio" name="ikon" value="<?= h($ik) ?>" <?= $k === 0 ? 'checked' : '' ?>><span><?= $ik ?></span></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button class="btn" type="submit" <?= count(NODES) >= MAKS_CABANG ? 'disabled' : '' ?>>&#10133; Tambah cabang</button>
            </form>
        </section>

<?php /* ===================== LOG ===================== */ elseif ($aksi === 'log'): $logs = fetch_logs(); ?>
        <div class="live"><span class="live-dot"></span><b>LIVE</b><span>Pesan yang benar-benar diterima tiap cabang. Halaman memuat ulang otomatis tiap 3 detik.</span><i class="live-bar"></i></div>
        <form method="post" action="proses.php" class="form"><?= csrf_field() ?>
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