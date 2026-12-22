# Rekap Gas LPG 3 kg

Aplikasi web pembukuan untuk pengecer gas LPG 3 kg: DO dari agen, distribusi ke pelanggan, kas harian, setoran kurir, transfer, dan tabungan. Semua dicatat per bulan (periode).

Dibuat dengan Laravel 12 dan Blade. Tidak memerlukan Node.js.

## Fitur

| Menu | Isi |
|---|---|
| **Beranda** | Stok, untung bulan ini, kas, penampung, tabungan, utang pelanggan, dan DO yang harus dibayar |
| **DO Agen** | DO per pangkalan, kalender bulanan, status lunas |
| **Distribusi** | Penjualan harian ke pelanggan, satu per satu atau banyak sekaligus |
| **Keuangan** | Pengeluaran per kategori, saldo kas dan penampung per hari |
| **Transfer** | Setoran kurir, transfer ke rekening utama untuk melunasi DO, pemakaian penampung |
| **Pelanggan** | Utang lintas bulan, rekap per bulan, dan riwayat tiap pelanggan |
| **Analisis Periode** | Untung/rugi dan rincian pengeluaran, dibandingkan antarbulan |
| **Tabungan** | Tabungan masuk dan keluar |
| **Periode** | Buat, ubah, dan tutup bulan; Export Excel ada di halaman detailnya |
| **Master Data** | Pangkalan, pelanggan, dan kurir |

Di menu akun (kanan atas) ada **Mode Desktop**, **Ganti Password**, dan **Backup Database**.

## Instalasi

Kebutuhan:

- PHP 8.2 atau lebih baru, dengan ekstensi `pdo_mysql`, `mbstring`, `xml`, `zip`, `gd`, dan `calendar`
- Composer
- MySQL atau MariaDB (dipakai dengan MariaDB 10.4)

### 1. Ambil kode dan pasang paket

```bash
git clone https://github.com/hiarief/lpg-melon.git
cd lpg-melon
composer install
```

### 2. Buat file `.env`

```bash
cp .env.example .env
php artisan key:generate
```

Buka `.env`, lalu ganti bagian database. Bawaannya SQLite, yang tidak didukung halaman Keuangan dan Backup.

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=lpg_rekap
DB_USERNAME=root
DB_PASSWORD=isi_password
```

> **Memasang di komputer lain untuk data yang sudah ada?** Isi dengan alamat server database yang sekarang, lalu langsung ke langkah 5. Lewati langkah 3 dan 4.

### 3. Siapkan database baru

```sql
CREATE DATABASE lpg_rekap CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
php artisan migrate
```

> **Jangan pernah** menjalankan `migrate:fresh`, `migrate:refresh`, atau `db:wipe` pada database yang berisi data. Semua isinya akan terhapus.

### 4. Buat akun pertama

Jalankan `php artisan tinker`, lalu ketik perintah ini dengan data Anda sendiri:

```php
App\Models\User::create(['name' => 'Admin', 'username' => 'admin', 'email' => 'admin@example.com', 'password' => 'ganti-password-ini']);
```

Login memakai **username**, bukan email. Jangan memakai `php artisan db:seed`, karena belum mengisi username sehingga gagal.

### 5. Jalankan

```bash
php artisan serve
```

Buka http://localhost:8000. Untuk database baru, isi dulu pangkalan, pelanggan, dan kurir di **Master Data**, lalu buat periode pertama.

Kalau aplikasi dibuka lewat internet, ubah `APP_ENV=production` dan `APP_DEBUG=false` di `.env`.

## Alur kerja bulanan

```
Penjualan → kas kurir → rekening penampung → rekening utama → DO agen lunas
```

### Awal bulan: buat periode

**Periode → + Buat Baru.** Stok, kas, penampung, dan tabungan awal terisi dari akhir bulan sebelumnya. Cocokkan dengan keadaan sebenarnya, lalu periksa harga modal per tabung.

DO bulan lalu yang belum lunas ditampilkan di form dan tetap bisa dibayar dari Transfer. Isi bagian *DO Belum Lunas dari Bulan Lalu* hanya untuk utang yang belum tercatat di aplikasi.

### Harian

1. **DO Agen → + Input DO** setiap tabung datang.
2. **Distribusi → + Input Bulk** untuk penjualan hari itu. Harga terisi otomatis dan bisa diubah. Pilih status Lunas, Tunda, atau Sebagian. Pelanggan baru bisa didaftarkan langsung dari form.
3. **Keuangan → + Input Bulk** untuk bensin, makan, dan pengeluaran lain.
4. **Transfer → Setoran** saat kurir menyetor ke penampung. Biaya admin diisi terpisah.

### Berkala: bayar DO

**Transfer → Transfer.** Isi nominal dan pilih DO yang dilunasi. Status DO berubah otomatis, dan kelebihan nominalnya masuk Tabungan.

### Akhir bulan

1. Catat gaji, sewa ruko, dan kontrak pangkalan di **Keuangan**. Yang bertanggal 1–10 dihitung sebagai biaya bulan sebelumnya.
2. Periksa hasilnya di **Analisis Periode**.
3. Klik **Backup Database**.
4. Tutup bulan di **Periode**. Periode yang sudah ditutup tidak bisa dibuka kembali.

## Aturan perhitungan

- **Harga jual awal:** Rp 18.500 per tabung, Rp 18.000 untuk pelanggan yang terhubung ke pangkalan. Rumah, Bocor, dan Sopir memakai harga modal.
- **Untung/rugi** = penjualan − modal − biaya usaha − kontrak pangkalan − tabung bocor. Penjualan yang belum dibayar tetap dihitung. Pengeluaran Rumah dan Tabungan adalah pengambilan pribadi, bukan kerugian.
- **Kas** = kas awal + pembayaran pelanggan − pengeluaran − setoran kurir − biaya admin.
- **Penampung** = saldo awal + setoran kurir − transfer − pemakaian penampung.
- **Stok** = stok awal + DO bulan ini − distribusi. DO carry-over tidak menambah stok.
- **Utang pelanggan:** pembayaran yang melebihi nilai pembelian dipakai melunasi utang yang lebih lama. Rumah dan Bocor tidak dihitung sebagai utang.
- **Carry-over:** DO utang bulan lalu dikenali dari tulisan `Carry-over` di catatannya. Jangan menghapus tulisan itu.

### Kontrak pangkalan

Jenis dan tarif kontrak diatur di **Master Data → Pangkalan**. Pembayarannya dicatat sebagai pengeluaran di Keuangan. Lembar "Kontrak Pangkalan" di Export Excel selalu bertuliskan "Belum Lunas", jadi jangan dijadikan acuan.

## Backup dan pemulihan

**Menu akun → Backup Database** mengunduh seluruh database sebagai file `.sql.gz`. Tidak ada backup otomatis, jadi lakukan rutin dan simpan salinannya di luar komputer. File ini berisi data pelanggan dan tidak dienkripsi.

Pemulihan **menimpa** semua data di database tujuan. Impor filenya lewat phpMyAdmin, atau lewat terminal (Git Bash atau Linux):

```bash
gzip -dc backup-rekap-gas-TANGGAL.sql.gz | mysql -h HOST -u USER -p --default-character-set=utf8mb4 NAMA_DATABASE
```

## Untuk pengembang

```bash
composer dev       # server lokal
composer test      # semua tes, memakai SQLite di memori (tidak menyentuh data asli)
vendor/bin/pint    # gaya kode
```

Jalankan tes setiap kali mengubah rumus. `tests/Feature/MoneyFormulaTest.php` menjaga saldo, untung/rugi, pelunasan DO, dan utang dengan angka hitungan manual.

Penjelasan arsitektur dan kesepakatan kode ada di [CLAUDE.md](CLAUDE.md).
