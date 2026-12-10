# Penjelasan Proyek (versi MPI: Send/Recv, Scatter, Broadcast)

## Gambaran besar
- **Pusat** (port 8000) = proses "root" / rank 0. Dia yang mengatur komunikasi.
- **4 Cabang** (port 8001-8004) = proses "worker" / rank 1-4. Semua pakai file yang sama, `node.php`.
- Komunikasi antar-proses pakai **HTTP + JSON** lewat stream socket bawaan PHP (tanpa cURL), dengan kunci rahasia `X-Api-Token`. Jadi ini *simulasi konsep* MPI, bukan library MPI asli (seperti mpi4py / OpenMPI).

Ada 2 file utama: **`pusat/index.php`** (form HTML, tampilan awal) dan **`pusat/proses.php`** (menerima form dan menampilkan hasil). Semua halaman butuh login (lihat README).

Cara baca alur: Browser login lalu buka `index.php` -> isi form -> submit ke `pusat/proses.php` -> fungsi di `coordinator.php` -> kirim request ke `node.php` cabang -> cabang balas JSON.

## 1. Send / Recv (point-to-point)
- **Konsep MPI:** `MPI_Send` dan `MPI_Recv`. Satu proses kirim, satu proses lain terima. Cuma 2 pihak yang terlibat.
- **Di proyek:** Pusat tanya stok sebuah produk ke **satu** cabang pilihan, cabang balas jumlah stoknya.
- **Kode:** `demo_sendrecv()` di `coordinator.php` memanggil `call_node()` (1 tujuan). Di `node.php`, aksi `stock` yang menjawab.
  - SEND = request keluar dari Pusat.
  - RECV = jawaban JSON yang diterima Pusat (`qty`).
- **Ciri khas buat dijelasin:** ada pengirim dan penerima yang jelas, dan cabang lain tidak ikut.

## 2. Scatter
- **Konsep MPI:** `MPI_Scatter`. Root memecah satu kumpulan data jadi potongan-potongan sama besar, tiap proses dapat **potongan yang berbeda**.
- **Di proyek:** 12 angka penjualan dibagi ke 4 cabang (masing-masing 3 angka). Tiap cabang menghitung subtotal potongannya sendiri.
- **Kode:** `demo_scatter()`:
  1. `array_chunk()` memecah data jadi potongan.
  2. `call_nodes()` kirim tiap potongan ke cabang yang berbeda **secara paralel** (`stream_select`).
  3. Cabang menjalankan aksi `compute` (hitung sum/min/max).
  4. Pusat menjumlahkan semua subtotal, lalu dibandingkan dengan jumlah langsung sebagai pengecekan.
- **Soal "Gather":** langkah 4 (mengumpulkan hasil balik ke Pusat) memang pasangan alami Scatter di MPI, dan perlu supaya hasilnya kelihatan. Tapi tab-nya sekarang berjudul **Scatter** saja. Kalau dosen tanya, jawab: scatter = membagi data, hasil dikembalikan lewat balasan tiap cabang.
- **Beda dengan Broadcast:** di sini datanya **berbeda-beda** per cabang.

## 3. Broadcast
- **Konsep MPI:** `MPI_Bcast`. Root mengirim **pesan yang sama persis** ke semua proses.
- **Di proyek:** Pusat kirim satu pengumuman ke seluruh cabang. Tiap cabang menyimpannya di log dan membalas ACK.
- **Kode:** `demo_broadcast()` membuat satu `msg_id`, lalu `call_nodes()` mengirim ke semua port sekaligus. Di `node.php`, aksi `message` menyimpan pesan ke `data/log_<port>.json` dan membalas `ack`.
- **Catatan:** tidak ada retry. Kalau cabang mati (tombol "Matikan"), pesannya tidak sampai ke cabang itu, dan itu terlihat di trace (GAGAL) dan di Log Cabang.
- **Beda dengan Scatter:** di sini isinya **sama** untuk semua cabang.

## Ringkasan perbedaan
| | Send/Recv | Scatter | Broadcast |
|---|---|---|---|
| Jumlah tujuan | 1 | semua | semua |
| Isi data | pertanyaan 1 cabang | potongan **berbeda** | pesan **sama** |
| Arah balasan | 1 jawaban | subtotal tiap cabang | ACK tiap cabang |

## Halaman Cabang (tampilan konsumen)
Buka langsung port cabang di browser, misalnya `http://127.0.0.1:8002` untuk Malang.
- **CRUD barang:** Create (tambah barang), Read (tabel barang), Update (ubah stok/harga, tambah stok), Delete (hapus). Disimpan di `data/produk_<port>.json`.
- **Matikan/Nyalakan sendiri:** cabang bisa menonaktifkan dirinya. Saat mati, request dari Pusat ditolak (503), jadi Send/Recv, Scatter, dan Broadcast gagal ke cabang itu.
- **Aktivitas dari Pusat:** riwayat pertanyaan stok, potongan Scatter, dan pesan Broadcast yang diterima cabang itu.
- **Kaitannya dengan MPI:** stok yang dijawab di Send/Recv adalah data dari CRUD ini. Jadi tambah stok di cabang, lalu tanya dari Pusat, angkanya ikut berubah.
- **Kenapa satu file bisa dua wajah:** `node.php` memeriksa jenis request. POST berisi JSON dari Pusat dibalas JSON (API), selain itu dari browser ditampilkan sebagai halaman web.

## Fitur pendukung (bukan topik MPI)
- **Halaman Status Cabang** (`proses.php?aksi=status`) + tombol Matikan/Nyalakan: untuk simulasi node gagal (`set_status` di `node.php`).
- **Halaman Log Cabang** (`proses.php?aksi=log`): menampilkan pesan yang benar-benar diterima tiap cabang.
- **`config.php`:** daftar cabang dan produk. `NODES_AWAL` = 4 cabang bawaan, ditambah cabang tambahan dari `data/cabang_tambahan.json`.
- **Tambah cabang** (`proses.php?aksi=status`, bagian bawah): isi nama kota, `tambah_cabang()` di `coordinator.php` memilih port kosong berikutnya (8005, 8006, ...), menyimpan ke `data/cabang_tambahan.json`, lalu menjalankan `php -S 127.0.0.1:<port> node.php` di latar belakang. Cabang baru otomatis ikut di Send/Recv, Scatter (data dibagi ke semua cabang), Broadcast, Status, dan Log. Cabang tambahan bisa dihapus (servernya dihentikan lewat aksi `shutdown` di `node.php`); 4 cabang bawaan tidak bisa dihapus.
- Kalau server tidak bisa dijalankan otomatis (mis. `exec` dimatikan di php.ini), cabang tetap terdaftar dan Status menampilkan perintah manual yang harus dijalankan.
