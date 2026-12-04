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
