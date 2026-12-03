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
Cabang adalah API: menerima JSON, membalas JSON. Coba buka http://127.0.0.1:8001 di browser.

## 2 file utama (HTML + PHP)
| File | Isi |
|---|---|
| `pusat/index.html` | Halaman **HTML** statis: 3 form (Send/Recv, Scatter, Broadcast) |
| `pusat/proses.php` | Halaman **PHP**: menerima form, menghubungi cabang, menampilkan hasil (+ halaman Status & Log) |

(`pusat/coordinator.php` dan `node.php` adalah logika pendukung, `style.css` untuk tampilan.)

## 3 topik MPI dan letak kodenya
| Topik | Fungsi di `pusat/coordinator.php` | Aksi di `node.php` |
|---|---|---|
| Send/Recv (point-to-point) | `demo_sendrecv()` | `stock` |
| Scatter (hasilnya dikumpulkan balik di Pusat) | `demo_scatter()` | `compute` |
| Broadcast | `demo_broadcast()` | `message` |

Catatan: MPI di sini adalah **simulasi konsep** MPI memakai HTTP antar-proses, bukan library MPI asli.
Penjelasan lengkap tiap topik ada di `PENJELASAN.md`.

## Skenario demo saat presentasi
1. Form **Send/Recv** di `index.html`: pilih cabang + produk, lihat alur SEND lalu RECV (hanya 1 cabang yang dihubungi).
2. Form **Scatter**: 12 angka dibagi ke 4 cabang, tiap cabang menghitung subtotal, hasilnya dikumpulkan dan dicek cocok.
3. Form **Broadcast**: kirim pesan yang sama ke semua cabang, buka halaman **Log Cabang** untuk bukti pesan sampai.
   Coba klik "Matikan" di halaman **Status Cabang** lalu broadcast lagi: cabang itu tidak menerima pesan (tanpa retry).

## Masalah umum
- "Ekstensi cURL belum aktif": aktifkan `extension=curl` di php.ini.
- Semua cabang tampil "tidak terjangkau": server node belum jalan atau port bentrok. Ubah port di `config.php` dan skrip start.
- Folder `data/` menyimpan log dan status cabang; aman dihapus isinya.
