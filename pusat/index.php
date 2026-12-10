<?php
require __DIR__ . '/../config.php';
require __DIR__ . '/coordinator.php';
require __DIR__ . '/viz.php';
require __DIR__ . '/../auth.php';
$user = wajib_login($_SERVER['REQUEST_URI'] ?? '');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Toko Multi-Cabang Terdistribusi</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<?php bar_user($user); ?>
<input type="checkbox" id="tema" class="tema-cb" aria-label="Ganti tema terang/gelap"><label for="tema" class="tema-btn" title="Ganti tema terang / gelap">&#127763; Tema</label>
<div class="bg-blob b1"></div><div class="bg-blob b2"></div><div class="bg-blob b3"></div>

<div class="wrap">

    <header class="hero">
        <div>
            <span class="eyebrow">Sistem Terdistribusi &middot; HTML + PHP</span>
            <h1>Toko Multi-Cabang <span class="grad">Terdistribusi</span></h1>
            <p>Halaman ini (<code>index.php</code>) hanya berisi form. Semua form dikirim ke <code>proses.php</code> yang menghubungi <?= count(NODES) ?> cabang.</p>
            <div class="hero-chips"><span>🏢 1 Pusat</span><span>🏙️ <?= count(NODES) ?> Cabang</span><span>🔗 HTTP + JSON</span><span>📡 Send/Recv · Scatter · Broadcast</span></div>
        </div>
        <div class="hero-net" aria-hidden="true">
            <?php hero_svg(); ?>
        </div>
    </header>

    <nav class="tabs">
        <span class="group">Halaman lain</span>
        <a href="proses.php?aksi=status">&#128268; Status Cabang</a>
        <a href="proses.php?aksi=log">&#128220; Log Cabang</a>
        <span class="group">Halaman cabang</span>
        <?php foreach (NODES as $p => $n): ?>
        <a href="<?= h(node_url($p)) ?>" target="_blank"><?= $n['icon'] ?> <?= h(substr($n['name'], 7)) ?></a>
        <?php endforeach; ?>
        <a href="proses.php?aksi=status#tambah" class="tab-add">&#10133; Tambah cabang</a>
    </nav>

    <!-- ============ 1. SEND / RECV ============ -->
    <main class="card">
        <h2><span class="step-no">1</span> &#128232; Send / Recv (Point-to-Point)</h2>
        <div class="concept">
            <div><span class="tag">Konsep</span><p><code>MPI_Send</code> dan <code>MPI_Recv</code>: satu proses mengirim, satu proses lain menerima.</p></div>
            <div><span class="tag toko">Di toko ini</span><p>Pusat menanyakan stok ke <b>satu</b> cabang, lalu cabang itu membalas.</p></div>
        </div>
        <?php
        $contohSR = [];
        $k = 0;
        foreach (NODES as $p => $_) {
            $on = ($k++ === 0);
            $contohSR[] = ['port' => $p, 'active' => $on, 'ok' => true, 'out' => 'stok Beras 5kg?', 'in' => '87 pcs', 'sum' => '87 pcs'];
        }
        flow_viz('sr', [
            '✍️ 1. Pusat menyusun pertanyaan: “Berapa stok Beras 5kg?”',
            '📨 2. SEND: pertanyaan dikirim ke SATU cabang saja',
            '🔎 3. Cabang memeriksa stok di datanya sendiri',
            '📦 4. RECV: cabang membalas, Pusat menerima jawaban',
            '✅ 5. Pusat tahu jawabannya: 87 pcs',
        ], $contohSR, ['split' => '❓', 'total' => '87 pcs'],
        ['#a5b4fc' => 'paket = pertanyaan (Send, Pusat ➜ 1 cabang)', '#38bdf8' => 'paket warna = jawaban (Recv, cabang ➜ Pusat)', 'berulang tiap 10 detik · arahkan kursor ke animasi untuk menjeda']); ?>
        <p class="form-hint">Contoh di atas: Pusat bertanya ke satu cabang saja. Cabang lain tidak dihubungi (itu bedanya dengan Broadcast).</p>
        <form method="post" action="proses.php" class="form"><?= csrf_field() ?>
            <input type="hidden" name="aksi" value="sendrecv">
            <label>Cabang tujuan
                <select name="port">
                    <?php foreach (NODES as $p => $n): ?>
                    <option value="<?= $p ?>"><?= h($n['name']) ?> (:<?= $p ?>)</option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Nama barang
                <input type="text" name="item" list="daftar-barang" value="Beras 5kg" maxlength="40" required>
                <datalist id="daftar-barang">
                    <option value="Beras 5kg"><option value="Minyak Goreng 2L"><option value="Gula 1kg">
                    <option value="Kopi Sachet"><option value="Susu UHT">
                </datalist>
            </label>
            <button class="btn" type="submit">&#128232; Kirim permintaan</button>
        </form>
    </main>

    <!-- ============ 2. SCATTER ============ -->
    <main class="card" style="margin-top:18px">
        <h2><span class="step-no">2</span> &#129513; Scatter</h2>
        <div class="concept">
            <div><span class="tag">Konsep</span><p><code>MPI_Scatter</code>: data dipecah jadi potongan, tiap proses dapat potongan yang <b>berbeda</b>.</p></div>
            <div><span class="tag toko">Di toko ini</span><p>Transaksi penjualan hari ini dibagi <b>rata</b> ke semua cabang, tiap cabang menjumlahkan bagiannya, Pusat mengumpulkan jadi total omzet.</p></div>
        </div>
        <?php sx_viz(contoh_scatter()); ?>
        <p class="form-hint">Contoh di atas: 8 transaksi dibagi ke <?= count(NODES) ?> cabang. Tiap angka = nilai 1 transaksi (ribu Rupiah, 120 = Rp 120.000).</p>
        <form method="post" action="proses.php" class="form"><?= csrf_field() ?>
            <input type="hidden" name="aksi" value="scatter">
            <label class="wide">Nilai transaksi hari ini (ribu Rupiah, pisahkan koma)
                <textarea name="numbers" rows="2">120, 340, 90, 410, 275, 180, 60, 520</textarea>
            </label>
            <label>Atau buat transaksi acak (4 sampai 60)
                <input type="number" name="acak" min="4" max="60" placeholder="contoh: 20">
            </label>
            <button class="btn" type="submit">&#129513; Jalankan Scatter</button>
        </form>
    </main>

    <!-- ============ 3. BROADCAST ============ -->
    <main class="card" style="margin-top:18px">
        <h2><span class="step-no">3</span> &#128226; Broadcast</h2>
        <div class="concept">
            <div><span class="tag">Konsep</span><p><code>MPI_Bcast</code>: satu proses mengirim <b>pesan yang sama</b> ke semua proses lain.</p></div>
            <div><span class="tag toko">Di toko ini</span><p>Pusat mengirim pengumuman ke <b>seluruh</b> cabang, tiap cabang membalas ACK.</p></div>
        </div>
        <?php
        $contohBC = [];
        foreach (NODES as $p => $_) {
            $contohBC[] = ['port' => $p, 'active' => true, 'ok' => true, 'out' => '📢 Pengumuman', 'in' => 'ACK ✓', 'sum' => '✓ ACK'];
        }
        flow_viz('bc', [
            '✍️ 1. Pusat menulis satu pengumuman',
            '📢 2. BROADCAST: pesan yang SAMA dikirim ke semua cabang',
            '💾 3. Tiap cabang menyimpan pesan ke log-nya',
            '📬 4. Tiap cabang membalas ACK (tanda terima)',
            '✅ 5. Pusat menghitung ACK: ' . count(NODES) . ' dari ' . count(NODES) . ' cabang',
        ], $contohBC, ['split' => '📢', 'total' => 'ACK ' . count(NODES) . '/' . count(NODES)],
        ['#a5b4fc' => 'paket 📢 = pesan yang sama untuk semua (Broadcast)', '#34d399' => 'paket ACK = tanda terima (cabang ➜ Pusat)', 'berulang tiap 10 detik · arahkan kursor ke animasi untuk menjeda']); ?>
        <p class="form-hint">Beda dengan Scatter: di sini semua cabang menerima isi pesan yang <b>identik</b>, bukan potongan yang berbeda.</p>
        <form method="post" action="proses.php" class="form"><?= csrf_field() ?>
            <input type="hidden" name="aksi" value="broadcast">
            <label class="wide">Isi pengumuman
                <input type="text" name="text" value="Toko tutup lebih awal jam 18.00 hari ini" maxlength="120">
            </label>
            <button class="btn" type="submit">&#128226; Broadcast ke semua</button>
        </form>
    </main>

    <footer>HTML (index.html) + PHP (proses.php) &middot; tanpa framework &middot; tanpa JavaScript (animasi dan tema terang/gelap murni CSS)</footer>
</div>
</body>
</html>