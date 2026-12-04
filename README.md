# Toko Multi-Cabang Terdistribusi
Tugas Sistem Terdistribusi - PHP native + HTML (tanpa framework, tanpa JavaScript).

## Kebutuhan
- PHP 7.4 atau lebih baru, dengan ekstensi **cURL** aktif
  - Windows (XAMPP/manual): buka `php.ini`, hapus tanda `;` di depan `extension=curl`
  - Cek: `php -m` harus memuat `curl`
- Tidak perlu Apache/MySQL/Composer.

## Cara menjalankan
**Windows**: klik dua kali `start.bat` (pastikan `php` ada di PATH; kalau pakai XAMPP, tambahkan `C:\xampp\php` ke PATH).
Browser otomatis terbuka ke http://127.0.0.1:8000

**Linux / Mac**: `bash start.sh` lalu buka http://127.0.0.1:8000 (Ctrl+C untuk berhenti)

**Manual** (5 terminal terpisah, dari folder proyek):
```
php -S 127.0.0.1:8001 node.php
php -S 127.0.0.1:8002 node.php
php -S 127.0.0.1:8003 node.php
php -S 127.0.0.1:8004 node.php
php -S 127.0.0.1:8000 -t pusat
```

## Arsitektur
```
Browser --(form di index.html)--> PUSAT :8000 (pusat/proses.php + coordinator.php)
                              |  API: HTTP POST + JSON (cURL, paralel dg curl_multi)
         +----------+---------+---------+
     CABANG:8001  :8002     :8003     :8004     (node.php, 1 file untuk semua cabang)
```
Setiap cabang punya **dua wajah** (satu file `node.php`):
- **API** untuk Pusat: menerima request JSON (POST), membalas JSON.
- **Halaman web** untuk konsumen/cabang: buka http://127.0.0.1:8001 (dst. 8002-8004) di browser.
  Isinya CRUD barang (tambah, ubah stok/harga, tambah stok, hapus), tombol **Matikan/Nyalakan cabang** sendiri,
  dan riwayat aktivitas dari Pusat (Send/Recv, Scatter, Broadcast).
  Data barang disimpan di `data/produk_<port>.json`.

## 2 file utama (HTML + PHP)
| File | Isi |
|---|---|
| `pusat/index.html` | Halaman **HTML** statis: 3 form (Send/Recv, Scatter, Broadcast) |
| `pusat/proses.php` | Halaman **PHP**: menerima form, menghubungi cabang, menampilkan hasil (+ halaman Status & Log) |

(`pusat/coordinator.php` dan `node.php` adalah logika pendukung, `style.css` untuk tampilan. `node.php` juga menampilkan halaman cabang.)

## 3 topik MPI dan letak kodenya
| Topik | Fungsi di `pusat/coordinator.php` | Aksi di `node.php` |
|---|---|---|
| Send/Recv (point-to-point) | `demo_sendrecv()` | `stock` |
| Scatter (hasilnya dikumpulkan balik di Pusat) | `demo_scatter()` | `compute` |
| Broadcast | `demo_broadcast()` | `message` |

Catatan: MPI di sini adalah **simulasi konsep** MPI memakai HTTP antar-proses, bukan library MPI asli.
Penjelasan lengkap tiap topik ada di `PENJELASAN.md`.

## Skenario demo saat presentasi
0. Buka halaman cabang (mis. http://127.0.0.1:8002), tambah barang baru atau tambah stok.
1. Form **Send/Recv** di `index.html`: pilih cabang + nama barang, stok yang tampil = data dari halaman cabang tadi (hanya 1 cabang yang dihubungi).
2. Form **Scatter**: 12 angka dibagi ke 4 cabang, tiap cabang menghitung subtotal, hasilnya dikumpulkan dan dicek cocok.
3. Form **Broadcast**: kirim pesan yang sama ke semua cabang, buka halaman **Log Cabang** untuk bukti pesan sampai.
   Matikan cabang dari **halamannya sendiri** (atau lewat halaman **Status Cabang** di Pusat) lalu broadcast lagi: cabang itu tidak menerima pesan (tanpa retry).

## Masalah umum
- Halaman cabang malah menampilkan JSON (`{"node":...,"ok":true}`): masih ada server **lama** di port itu. Jalankan ulang `start.bat` (sudah otomatis menutup server lama), lalu Ctrl+F5. Tes: `http://127.0.0.1:8001/style.css` harus menampilkan CSS.
- "Ekstensi cURL belum aktif": aktifkan `extension=curl` di php.ini.
- Semua cabang tampil "tidak terjangkau": server node belum jalan atau port bentrok. Ubah port di `config.php` dan skrip start.
- Folder `data/` menyimpan log dan status cabang; aman dihapus isinya.

## Animasi (semua CSS murni, tanpa JavaScript)
- **Send/Recv, Scatter, Broadcast**: tiap konsep punya animasi alur 10 detik (paket data, cabang bekerja, balasan/ACK). Di halaman hasil, animasi memakai data asli (cabang yang mati tampil merah).
- **Semua halaman**: hero masuk bertahap, orbit + denyut jaringan, bar progres scroll, kartu muncul saat di-scroll, tombol berdenyut, transisi antar halaman.
- **Status**: kartu muncul bertahap, radar online, meter respon. **Log**: indikator LIVE + hitung mundur refresh. **Cabang**: angka stok naik, meter stok per barang, baris tabel bertahap, banner menyala/bergaris saat mati.
- Mengikuti pengaturan `prefers-reduced-motion` (animasi dimatikan bila diminta sistem).

## Tambah cabang
Buka **Status Cabang** > bagian *Tambah cabang baru* (atau tombol "Tambah cabang" di menu). Server cabang baru langsung dijalankan di port berikutnya. `start.sh` / `start.bat` otomatis ikut menjalankan cabang tambahan saat dijalankan ulang (daftar dibaca dari `daftar_port.php`).
Form utama sekarang `pusat/index.php` (supaya daftar cabang dinamis); `pusat/index.html` hanya mengalihkan ke sana.

## Tema terang / gelap
Tombol **Tema** di pojok kanan bawah setiap halaman. Bawaannya mengikuti pengaturan sistem; tombol membaliknya untuk halaman itu (CSS murni, tanpa JavaScript, jadi pilihan tidak diingat antar-halaman).
Arahkan kursor ke animasi alur untuk menjeda.

