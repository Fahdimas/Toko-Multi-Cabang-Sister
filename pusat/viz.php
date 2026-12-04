<?php
/**
 * KERANGKA ANIMASI ALUR (dipakai index.php dan proses.php).
 * Hanya membuat HTML; animasinya sendiri ada di style.css (CSS murni).
 */

/** Angka rapi: 120.0 -> 120, 1234.5 -> 1.234,5 */
function fmt($n): string
{
    $s = number_format((float)$n, 2, ',', '.');
    return rtrim(rtrim($s, '0'), ',');
}

/** Animasi alur Scatter: Pusat -> cabang (kirim), cabang menghitung, cabang -> Pusat (kumpulkan). */
function sx_viz(array $result): void
{
    $rows = $result['rows'];
    $n    = count($rows);
    echo '<div class="sx-stage">';
    echo '<div class="sx-caption">'
        . '<span class="c1">&#9986;&#65039; 1. Pusat memecah ' . (int)$result['count'] . ' transaksi menjadi ' . $n . ' potongan</span>'
        . '<span class="c2">&#128230; 2. SCATTER: tiap cabang dikirimi potongan yang BERBEDA</span>'
        . '<span class="c3">&#9881;&#65039; 3. Semua cabang menghitung subtotal bersamaan (paralel)</span>'
        . '<span class="c4">&#128236; 4. GATHER: subtotal dikirim balik ke Pusat</span>'
        . '<span class="c5">&#9989; 5. Pusat menjumlahkan semua subtotal = hasil akhir</span>'
        . '</div>';
    echo '<div class="sx-grid">';
    echo '<div class="sx-root" style="grid-row:1 / span ' . $n . '"><span class="ico">&#127970;</span><b>PUSAT</b><small>rank 0 &middot; root</small>'
        . '<div class="sx-split">&#9986;&#65039;</div><div class="sx-total">&Sigma; ' . h(fmt($result['total'])) . '</div></div>';
    foreach ($rows as $i => $row) {
        $nd  = NODES[$row['port']];
        $cls = !$row['used'] ? 'idle' : ($row['sum'] === null ? 'bad' : 'good');
        $dl  = number_format($i * 0.15, 2, '.', '') . 's';
        $st  = '--c:' . h($nd['color']) . ';--dl:' . $dl . ';grid-row:' . ($i + 1);
        echo '<div class="sx-track ' . $cls . '" style="' . $st . '"><div class="rail">';
        if ($row['used']) {
            echo '<span class="pk out">[' . h(implode(', ', array_map('fmt', $row['chunk']))) . ']</span>';
            echo '<span class="pk in">' . ($row['sum'] === null ? '&#10006; gagal' : '&Sigma; ' . h(fmt($row['sum']))) . '</span>';
        }
        echo '</div></div>';
        echo '<div class="sx-node ' . $cls . '" style="' . $st . '">';
        echo '<span class="ico">' . $nd['icon'] . '</span><div class="who"><b>' . h($nd['short']) . '</b><small>rank ' . ($i + 1) . ' &middot; :' . (int)$row['port'] . '</small></div>';
        if ($row['used']) {
            echo '<span class="slot"><span class="gear"><i>&#9881;&#65039;</i></span>'
                . '<span class="sx-sum">' . ($row['sum'] === null ? '&#10006;' : '&Sigma; ' . h(fmt($row['sum']))) . '</span></span>';
        }
        echo '</div>';
    }
    echo '</div>';
    echo '<div class="sx-prog"><i></i></div>';
    echo '<div class="sx-legend"><span style="--k:#818cf8">paket = potongan data (Scatter, Pusat &#10140; cabang)</span><span style="--k:#34d399">paket &Sigma; = subtotal (Gather, cabang &#10140; Pusat)</span><span>berulang tiap 10 detik &middot; arahkan kursor ke animasi untuk menjeda</span></div>';
    echo '</div>';
}

/**
 * Animasi alur Send/Recv dan Broadcast (kerangka sama dengan Scatter, satu putaran 10 detik).
 * $kind  : 'sr' (Send/Recv) atau 'bc' (Broadcast)
 * $caps  : 5 teks keterangan (HTML aman buatan sendiri)
 * $rows  : tiap cabang: port, active (ikut berkomunikasi?), ok (berhasil?), out, in, sum
 * $root  : ['split' => ikon di Pusat, 'total' => teks hasil akhir, 'bad' => bool]
 */
function flow_viz(string $kind, array $caps, array $rows, array $root, array $legend): void
{
    $n = count($rows);
    echo '<div class="sx-stage ' . h($kind) . '"><div class="sx-caption">';
    foreach ($caps as $i => $cap) {
        echo '<span class="c' . ($i + 1) . '">' . $cap . '</span>';
    }
    echo '</div><div class="sx-grid">';
    echo '<div class="sx-root" style="grid-row:1 / span ' . $n . '"><span class="ico">&#127970;</span><b>PUSAT</b><small>rank 0</small>'
        . '<div class="sx-split">' . $root['split'] . '</div><div class="sx-total' . (!empty($root['bad']) ? ' bad' : '') . '">' . h($root['total']) . '</div></div>';
    $gear = $kind === 'bc' ? '&#128190;' : '&#128270;';
    foreach ($rows as $i => $row) {
        $nd  = NODES[$row['port']];
        $cls = !$row['active'] ? 'idle' : ($row['ok'] ? 'good' : 'bad');
        $dl  = $kind === 'bc' ? number_format($i * 0.15, 2, '.', '') . 's' : '0.00s';
        $st  = '--c:' . h($nd['color']) . ';--dl:' . $dl . ';grid-row:' . ($i + 1);
        echo '<div class="sx-track ' . $cls . '" style="' . $st . '"><div class="rail">';
        if ($row['active']) {
            echo '<span class="pk out">' . h($row['out']) . '</span><span class="pk in">' . h($row['in']) . '</span>';
        }
        echo '</div></div>';
        echo '<div class="sx-node ' . $cls . '" style="' . $st . '"><span class="ico">' . $nd['icon'] . '</span><div class="who"><b>' . h($nd['short']) . '</b><small>rank ' . ($i + 1) . ' &middot; :' . (int)$row['port'] . '</small></div>';
        if ($row['active']) {
            echo '<span class="slot"><span class="gear"><i>' . $gear . '</i></span><span class="sx-sum">' . h($row['sum']) . '</span></span>';
        }
        echo '</div>';
    }
    echo '</div><div class="sx-prog"><i></i></div><div class="sx-legend">';
    foreach ($legend as $k => $t) {
        echo '<span' . (is_string($k) ? ' style="--k:' . h($k) . '"' : '') . '>' . $t . '</span>';
    }
    echo '</div></div>';
}

/**
 * Gambar jaringan Pusat dan semua cabang di bagian atas (SVG + animasi SMIL/CSS).
 * Jumlah cabang mengikuti NODES, jadi cabang baru otomatis ikut tergambar.
 */
function hero_svg(): void
{
    $cx = 180; $cy = 128; $rx = 150; $ry = 88;
    $n  = count(NODES);
    $pos = [];
    $i = 0;
    foreach (NODES as $port => $nd) {
        $deg = -90 + 360 * $i / $n + ($n === 4 ? 45 : 0);
        $pos[$port] = [round($cx + $rx * cos(deg2rad($deg))), round($cy + $ry * sin(deg2rad($deg)))];
        $i++;
    }
    echo '<svg viewBox="0 0 360 270" xmlns="http://www.w3.org/2000/svg"><g fill="none">';
    foreach ($pos as [$x, $y]) {
        echo '<line class="net-line" x1="' . $cx . '" y1="' . $cy . '" x2="' . $x . '" y2="' . $y . '"/>';
    }
    echo '</g><circle class="net-ring" cx="' . $cx . '" cy="' . $cy . '" r="30" style="transform-origin:' . $cx . 'px ' . $cy . 'px"/>'
        . '<circle class="net-ring r2" cx="' . $cx . '" cy="' . $cy . '" r="30" style="transform-origin:' . $cx . 'px ' . $cy . 'px"/>';
    $i = 0;
    foreach (NODES as $port => $nd) {   // paket Pusat -> cabang, lalu balasan cabang -> Pusat
        [$x, $y] = $pos[$port];
        $b1 = number_format($i * 0.3, 1, '.', '') . 's';
        $b2 = number_format(1.3 + $i * 0.3, 1, '.', '') . 's';
        $d  = number_format(fmod(2.2 + $i * 0.3, 2.6), 1, '.', '') . 's';
        $c  = h($nd['color']);
        echo '<circle r="5" fill="' . $c . '" opacity="0"><animateMotion dur="2.6s" begin="' . $b1 . '" repeatCount="indefinite" path="M' . $cx . ',' . $cy . ' L' . $x . ',' . $y . '"/>'
            . '<animate attributeName="opacity" values="0;1;1;0" keyTimes="0;.1;.85;1" dur="2.6s" begin="' . $b1 . '" repeatCount="indefinite"/></circle>';
        echo '<circle r="3.5" class="net-back" opacity="0"><animateMotion dur="2.6s" begin="' . $b2 . '" repeatCount="indefinite" path="M' . $x . ',' . $y . ' L' . $cx . ',' . $cy . '"/>'
            . '<animate attributeName="opacity" values="0;1;1;0" keyTimes="0;.1;.85;1" dur="2.6s" begin="' . $b2 . '" repeatCount="indefinite"/></circle>';
        echo '<circle class="node-ping" style="--d:' . $d . '" cx="' . $x . '" cy="' . $y . '" r="22" stroke="' . $c . '"/>';
        $i++;
    }
    echo '<g><circle cx="' . $cx . '" cy="' . $cy . '" r="30" fill="#4f46e5" stroke="#a5b4fc" stroke-width="2"/>'
        . '<text x="' . $cx . '" y="' . ($cy + 6) . '" font-size="22" text-anchor="middle">&#127970;</text>'
        . '<text class="net-lbl" x="' . $cx . '" y="' . ($cy + 46) . '">PUSAT</text></g>';
    foreach (NODES as $port => $nd) {
        [$x, $y] = $pos[$port];
        echo '<g class="net-node"><circle class="net-nodebg" cx="' . $x . '" cy="' . $y . '" r="22" stroke="' . h($nd['color']) . '" stroke-width="2.5"/>'
            . '<text x="' . $x . '" y="' . ($y + 7) . '" font-size="19" text-anchor="middle">' . h($nd['icon']) . '</text>'
            . '<text class="net-lbl" x="' . $x . '" y="' . ($y + 36) . '">' . h($nd['short']) . '</text></g>';
    }
    echo '</svg>';
}

/** Contoh Scatter untuk index.php: 8 transaksi dibagi ke semua cabang (dihitung lokal, tanpa kirim ke cabang). */
function contoh_scatter(): array
{
    $nums   = [120, 340, 90, 410, 275, 180, 60, 520];
    $chunks = split_even($nums, count(NODES));
    $rows = []; $off = 0; $total = 0;
    foreach (array_keys(NODES) as $i => $p) {
        $c = $chunks[$i];
        $sum = $c ? array_sum($c) : null;
        $rows[] = ['rank' => $i + 1, 'port' => $p, 'chunk' => $c, 'from' => $off + 1, 'to' => $off + count($c), 'used' => count($c) > 0, 'sum' => $sum, 'min' => null, 'max' => null, 'ms' => null];
        $off += count($c);
        $total += (int)$sum;
    }
    return ['rows' => $rows, 'total' => $total, 'count' => count($nums)];
}
