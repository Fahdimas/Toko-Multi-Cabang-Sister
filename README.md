# Toko Multi-Cabang Terdistribusi
Tugas Sistem Terdistribusi - **PHP (back end) + HTML (front end)**, tanpa framework, tanpa library/modul eksternal.

## Kebutuhan
- PHP 7.4 atau lebih baru, diuji di PHP 8.3 (hanya fitur inti PHP; **tidak perlu cURL, mbstring, Apache, MySQL, Composer**).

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
Browser --(form HTML + login)--> PUSAT :8000 (pusat/proses.php + coordinator.php)
                              |  API: HTTP POST + JSON + X-Api-Token (stream socket bawaan, paralel dg stream_select)
         +----------+---------+---------+
     CABANG:8001  :8002     :8003     :8004     (node.php, 1 file untuk semua cabang)
```
Setiap cabang punya **dua wajah** (satu file `node.php`):
- **API** untuk Pusat: menerima request JSON (POST), membalas JSON.
- **Halaman web** untuk konsumen/cabang: buka http://127.0.0.1:8001 (dst. 8002-8004) di browser.
  Isinya CRUD barang (tambah, ubah stok/harga, tambah stok, hapus), tombol **Matikan/Nyalakan cabang** sendiri,
  dan riwayat aktivitas dari Pusat (Send/Recv, Scatter, Broadcast).
  Data barang disimpan di `data/produk_<port>.json`.

## File utama (HTML + PHP)
| File | Isi |
|---|---|
| `pusat/index.php` | Halaman **HTML** (diisi PHP): 3 form (Send/Recv, Scatter, Broadcast) |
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
1. Form **Send/Recv** di `index.php` (setelah login): pilih cabang + nama barang, stok yang tampil = data dari halaman cabang tadi (hanya 1 cabang yang dihubungi).
2. Form **Scatter**: 12 angka dibagi ke 4 cabang, tiap cabang menghitung subtotal, hasilnya dikumpulkan dan dicek cocok.
3. Form **Broadcast**: kirim pesan yang sama ke semua cabang, buka halaman **Log Cabang** untuk bukti pesan sampai.
   Matikan cabang dari **halamannya sendiri** (atau lewat halaman **Status Cabang** di Pusat) lalu broadcast lagi: cabang itu tidak menerima pesan (tanpa retry).

## Masalah umum
- Halaman cabang malah menampilkan JSON (`{"node":...,"ok":true}`): masih ada server **lama** di port itu. Jalankan ulang `start.bat` (sudah otomatis menutup server lama), lalu Ctrl+F5. Tes: `http://127.0.0.1:8001/style.css` harus menampilkan CSS.
- Semua cabang tampil "tidak terjangkau": server node belum jalan atau port bentrok. Ubah port di `config.php` dan skrip start.
- Folder `data/` menyimpan log dan status cabang; aman dihapus isinya.

## Animasi (semua CSS murni, tanpa JavaScript)
- **Send/Recv, Scatter, Broadcast**: tiap konsep punya animasi alur 10 detik (paket data, cabang bekerja, balasan/ACK). Di halaman hasil, animasi memakai data asli (cabang yang mati tampil merah).
- **Semua halaman**: hero masuk bertahap, orbit + denyut jaringan, bar progres scroll, kartu muncul saat di-scroll, tombol berdenyut, transisi antar halaman.
- **Status**: kartu muncul bertahap, radar online, meter respon. **Log**: indikator LIVE + hitung mundur refresh. **Cabang**: angka stok naik, meter stok per barang, baris tabel bertahap, banner menyala/bergaris saat mati.
- Mengikuti pengaturan `prefers-reduced-motion` (animasi dimatikan bila diminta sistem).

## Tambah cabang
Buka **Status Cabang** > bagian *Tambah cabang baru* (atau tombol "Tambah cabang" di menu). Server cabang baru langsung dijalankan di port berikutnya. `start.sh` / `start.bat` otomatis ikut menjalankan cabang tambahan saat dijalankan ulang (daftar dibaca dari `daftar_port.php`).

## Tema terang / gelap
Tombol **Tema** di pojok kanan bawah setiap halaman. Bawaannya mengikuti pengaturan sistem; tombol membaliknya untuk halaman itu (CSS murni, tanpa JavaScript, jadi pilihan tidak diingat antar-halaman).
Arahkan kursor ke animasi alur untuk menjeda.



## Login, peran, dan multi-pengguna (baru)
- **Register/Login/Logout**: `pusat/register.php`, `pusat/login.php`, `pusat/logout.php` (logika di `auth.php`). Password di-hash bcrypt (`password_hash`), sesi memakai `session_*` bawaan PHP.
- **Peran**: akun pertama yang mendaftar = **admin** (boleh CRUD barang, matikan/nyalakan cabang, tambah/hapus cabang, bersihkan log). Akun berikutnya = **user** (hanya melihat + menjalankan 3 demo).
- **Satu login untuk semua port**: cookie berlaku per host (bukan per port) dan semua server memakai folder sesi yang sama `data/sessions`.
- **Aman untuk banyak pengguna bersamaan**: semua tulis data lewat `ubah_json()` (kunci file `LOCK_EX` mencakup baca-ubah-tulis, jadi tidak ada *lost update*), token CSRF di setiap form, kunci akun 5 menit setelah 5x salah password, dan setiap aksi CRUD dicatat dengan nama pelaku di log cabang.
- **Kunci API antar-node**: Pusat mengirim header `X-Api-Token` (rahasia di `data/api.key`, dibuat otomatis); cabang menolak request tanpa kunci (401).

## REST API CRUD barang (per cabang, butuh login)
Alamat dasar `http://127.0.0.1:8001` (dst). Kirim cookie sesi hasil login; tulis (POST/PUT/DELETE) khusus admin.
| Metode | Alamat | Isi (JSON) | Fungsi |
|---|---|---|---|
| GET | `/api/produk` | - | Read semua barang |
| GET | `/api/produk/{nama}` | - | Read satu barang |
| POST | `/api/produk` | `{"nama":"Teh","stok":10,"harga":5000}` | Create (201) |
| PUT | `/api/produk/{nama}` | `{"stok":25,"harga":6000}` atau `{"tambah_stok":5}` | Update |
| DELETE | `/api/produk/{nama}` | - | Delete |
Contoh: `curl -b cookie.txt -X PUT -H "Content-Type: application/json" -d '{"tambah_stok":5}' http://127.0.0.1:8001/api/produk/Beras%205kg`
Kode status: 200/201 berhasil, 400 data salah, 401 belum login, 403 bukan admin, 404 tidak ditemukan.

## Dua bahasa yang dipakai
PHP (back end: `*.php`) dan HTML (front end: form dan halaman), dengan CSS untuk tampilan. Sesuai arahan dosen, tanpa JavaScript.
