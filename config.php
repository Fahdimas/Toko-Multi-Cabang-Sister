<?php
/**
 * KONFIGURASI BERSAMA (dipakai Pusat dan semua Cabang)
 * Tambah/kurangi cabang cukup dengan mengubah daftar NODES di bawah.
 */
const HOST = '127.0.0.1';
const COORD_PORT = 8000;
const DATA_DIR = __DIR__ . '/data';

/* 4 cabang bawaan. Cabang tambahan (dibuat lewat halaman Status Cabang) disimpan di data/cabang_tambahan.json */
const NODES_AWAL = [
    8001 => ['name' => 'Cabang Surabaya', 'short' => 'SBY', 'icon' => '🏙️', 'color' => '#38bdf8'],
    8002 => ['name' => 'Cabang Malang',   'short' => 'MLG', 'icon' => '🏔️', 'color' => '#a78bfa'],
    8003 => ['name' => 'Cabang Sidoarjo', 'short' => 'SDA', 'icon' => '🏭', 'color' => '#34d399'],
    8004 => ['name' => 'Cabang Gresik',   'short' => 'GSK', 'icon' => '⚓', 'color' => '#fbbf24'],
];

/** Warna untuk cabang tambahan (dipakai bergantian). */
const WARNA_CABANG = ['#f472b6', '#fb923c', '#2dd4bf', '#c084fc', '#f87171', '#a3e635', '#60a5fa', '#e879f9'];

function file_cabang_tambahan(): string
{
    return DATA_DIR . '/cabang_tambahan.json';
}

/** Baca cabang tambahan dari file. Bentuk sama dengan NODES_AWAL. */
function muat_cabang_tambahan(): array
{
    $f = file_cabang_tambahan();
    if (!is_file($f)) {
        return [];
    }
    $a = json_decode((string)file_get_contents($f), true);
    $out = [];
    foreach ((is_array($a) ? $a : []) as $port => $n) {
        if (is_array($n) && isset($n['name'], $n['short'], $n['icon'], $n['color']) && (int)$port > 8004) {
            $out[(int)$port] = ['name' => (string)$n['name'], 'short' => (string)$n['short'], 'icon' => (string)$n['icon'], 'color' => (string)$n['color']];
        }
    }
    ksort($out);
    return $out;
}

/** Daftar semua cabang = bawaan + tambahan. Dipakai di seluruh proyek lewat NODES. */
define('NODES', NODES_AWAL + muat_cabang_tambahan());

const PRODUCTS = ['Beras 5kg', 'Minyak Goreng 2L', 'Gula 1kg', 'Kopi Sachet', 'Susu UHT'];

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function rp($n): string
{
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}

/** Angka yang "naik" dari 0 lewat animasi CSS (lihat .count di style.css). Tanpa JavaScript. */
function angka_naik($n): string
{
    return '<span class="count" style="--to:' . (int)$n . '" aria-label="' . (int)$n . '"></span>';
}

/* ===================== UTILITAS BERSAMA (multi-pengguna) ===================== */

/**
 * Ubah file JSON secara ATOMIK: kunci file (LOCK_EX), baca, jalankan $fn(array &$data), tulis, buka kunci.
 * Seluruh proses baca-ubah-tulis terjadi di dalam satu kunci, jadi dua pengguna yang bekerja
 * bersamaan tidak saling menimpa (mencegah "lost update"). Nilai kembalian = hasil $fn.
 */
function ubah_json(string $file, callable $fn)
{
    $fp = fopen($file, 'c+');
    if (!$fp) {
        return null;
    }
    flock($fp, LOCK_EX);
    $data = json_decode((string)stream_get_contents($fp), true);
    if (!is_array($data)) {
        $data = [];
    }
    $hasil = $fn($data);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $hasil;
}

/**
 * Kunci rahasia bersama Pusat <-> Cabang (disimpan di data/api.key, dibuat otomatis).
 * Dikirim Pusat lewat header X-Api-Token; cabang menolak request API tanpa kunci ini.
 */
function api_token(): string
{
    $f = DATA_DIR . '/api.key';
    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0777, true);
    }
    if (!is_file($f)) {
        $fp = @fopen($f, 'x');          // 'x' = gagal bila sudah ada, jadi aman bila dua proses berebut membuat
        if ($fp) {
            fwrite($fp, bin2hex(random_bytes(24)));
            fclose($fp);
        }
    }
    return trim((string)@file_get_contents($f));
}
