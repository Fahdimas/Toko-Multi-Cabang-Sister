<?php
/**
 * KONFIGURASI BERSAMA (dipakai Pusat dan semua Cabang)
 * Tambah/kurangi cabang cukup dengan mengubah daftar NODES di bawah.
 */
const HOST = '127.0.0.1';
const COORD_PORT = 8000;
const DATA_DIR = __DIR__ . '/data';

const NODES = [
    8001 => ['name' => 'Cabang Surabaya', 'short' => 'SBY', 'icon' => '🏙️', 'color' => '#38bdf8'],
    8002 => ['name' => 'Cabang Malang',   'short' => 'MLG', 'icon' => '🏔️', 'color' => '#a78bfa'],
    8003 => ['name' => 'Cabang Sidoarjo', 'short' => 'SDA', 'icon' => '🏭', 'color' => '#34d399'],
    8004 => ['name' => 'Cabang Gresik',   'short' => 'GSK', 'icon' => '⚓', 'color' => '#fbbf24'],
];

const PRODUCTS = ['Beras 5kg', 'Minyak Goreng 2L', 'Gula 1kg', 'Kopi Sachet', 'Susu UHT'];

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function rp($n): string
{
    return 'Rp ' . number_format((float)$n, 0, ',', '.');
}
