# Selaraskan Target Penyuluh 2026 (server live)

Tujuan: membuat **Target Penyuluh 2026** di database server live sama dengan
**Target Kabupaten 2026** dan sama dengan file usulan
`DAFTAR USUL NTE cdk bjn 2026 (update 25 Feb) (1).xlsx` sheet `rincian penyuluh`.

Hasil yang benar setelah proses selesai:

| Pemeriksaan | Nilai benar |
|---|---|
| Jumlah baris `target_nte` tahun 2026 | **93** |
| Jumlah penyuluh | **18** |
| Total target | **Rp153.471.498.055** |
| Target kabupaten 2026 (pembanding) | **Rp153.471.498.055** |

Rincian per kabupaten: BOJONEGORO Rp49.199.238.055, TUBAN Rp54.638.860.000,
LAMONGAN Rp44.455.900.000, GRESIK Rp5.177.500.000.

> Tahun selain 2026 **tidak disentuh**.

> **Penting:** `deploy-git.bat` hanya memperbarui **file kode** di server.
> Angka target tersimpan di tabel `target_nte` (database), jadi angka tidak
> akan berubah hanya dengan deploy kode. Deploy **tidak lagi** menanyakan
> penyelarasan setiap kali dijalankan. Bila suatu saat ingin menjalankan
> penyelarasan lagi, gunakan `import-target-server.bat` atau
> `deploy-git.bat /realign`.
>
> Penyelarasan ini menimpa seluruh target 2026 dengan data di
> `sql/target_penyuluh_2026.json`. Jadi kalau nanti target diubah lewat
> aplikasi, jangan jalankan penyelarasan lagi kecuali JSON-nya ikut
> diperbarui.

---

## Cara 1 — `import-target-server.bat` (paling cepat, disarankan)

1. Pastikan file lokal sudah lengkap (folder `sql/` dan `tools/`).
2. Klik dua kali `import-target-server.bat` (atau jalankan dari Command Prompt).
3. Masukkan password SSH akun `adit` saat diminta.
4. Skrip akan mengunggah `realign-target-2026-server.php` + data JSON ke
   server, membuat backup, lalu mengganti seluruh target 2026.
5. Di akhir harus muncul:

   ```
   Baris    : 93 (harus 93)
   Penyuluh : 18 (harus 18)
   Total    : Rp 153.471.498.055
   Selisih penyuluh - kabupaten: Rp 0 (COCOK)
   ```

Skrip ini hanya mengubah `target_nte` tahun 2026. Bila verifikasi gagal,
perubahan di-rollback otomatis. Backup disimpan di
`C:\laragon\backups\server_target_2026_before_realign_*.sql`.

---

## Sebelum mulai: backup database

Paling aman, export dulu database aplikasi dari cPanel/phpMyAdmin
(**Export → Go**), atau jalankan:

```bash
mysqldump -u USER -p NAMA_DB > backup_sebelum_realign_2026.sql
```

File SQL migrasi juga otomatis membuat cadangan khusus target 2026 ke tabel
`target_nte_2026_backup_before_realign`.

---

## Cara 2 — Import lewat halaman aplikasi

Cara ini memakai fitur import yang sudah diuji dan bisa mencocokkan ejaan nama
penyuluh (mis. `Syamsu` → `Samsu Nastain, SP`).

1. Deploy file aplikasi terbaru (minimal):
   - `dashboard_target_kab.php`
   - `import_target.php`

   Jika server live memakai Git, cukup `git pull`. Jika upload manual, unggah
   kedua file tersebut ke folder aplikasi.

2. Login sebagai admin, buka **Import Target Penyuluh**.

3. Pilih tahun **2026**, unggah file
   `DAFTAR USUL NTE cdk bjn 2026 (update 25 Feb) (1).xlsx`,
   lalu **pastikan checkbox “Ganti semua target tahun ini” tercentang**.

4. Klik **Import**. Pesan yang benar:
   **“Import target selesai. 93 target berhasil diproses.”**

5. Buka **Dashboard → target penyuluh** dan halaman
   **Capaian vs Target Penyuluh**. Total harus **Rp 153.471.498.055**.

> Peringatan: karena opsi “Ganti semua” aktif, target 2026 yang tidak ada di
> file usulan (mis. Cepi, Purwo, dll.) akan dihapus. Ini memang tujuan
> penyelarasan penuh. Backup sudah dibuat sebelum import.

---

## Cara 3 — Import SQL lewat phpMyAdmin

Gunakan cara ini jika tidak bisa login sebagai admin atau ingin langsung ke
database.

1. Buka **phpMyAdmin** pada server live, pilih database aplikasi.
2. Masuk tab **Import**, pilih file `realign_target_penyuluh_2026.sql`,
   lalu **Go**.
3. Perhatikan hasil query terakhir. Nilainya harus:

   ```
   jumlah_baris = 93
   jumlah_penyuluh = 18
   total_target = 153471498055.00
   ```

4. Jika muncul salah satu baris berikut, **jangan lanjut** — artinya master di
   server live berbeda dari master lokal:

   - `PENYULUH TIDAK DITEMUKAN`
   - `PRODUK TIDAK DITEMUKAN`

   Simpan hasilnya dan laporkan nama yang muncul. Data 2026 sudah dicadangkan
   sehingga bisa dikembalikan (lihat bagian Rollback).

### Rollback bila hasil tidak sesuai

```sql
START TRANSACTION;
DELETE FROM target_nte WHERE tahun = 2026;
INSERT INTO target_nte SELECT * FROM target_nte_2026_backup_before_realign;
COMMIT;
```

---

## Verifikasi setelah import

Jalankan di phpMyAdmin:

```sql
SELECT COUNT(*) AS jumlah_baris,
       COUNT(DISTINCT penyuluh_id) AS jumlah_penyuluh,
       SUM(target_nte) AS total_target
FROM target_nte
WHERE tahun = 2026;
```

Hasil yang diharapkan: `93 | 18 | 153471498055.00`.

Bandingkan dengan target kabupaten:

```sql
SELECT SUM(target_nte) AS total_target_kabupaten
FROM target_kabupaten
WHERE tahun = 2026;
```

Hasilnya juga `153471498055.00`.

---

## Setelah database diperbarui

Halaman `index.php` membaca langsung `SUM(target_nte)`, jadi kartu
**Total Target Penyuluh** akan langsung berubah menjadi Rp153.471.498.055.

Halaman **Capaian vs Target Penyuluh** membutuhkan file
`dashboard_target_kab.php` versi terbaru agar target dan realisasi digabung
per komoditas baku (tidak dobel) dan label kartu mengikuti mode
penyuluh/kabupaten.

Realisasi 2026 pada data saat ini: **Rp104.110.515.860 (67,83%)**.
