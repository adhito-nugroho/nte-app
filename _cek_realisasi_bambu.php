<?php
require_once 'config.php';
$db = getDB();
header('Content-Type: text/plain; charset=utf-8');

echo "=== jenis_produk yang mengandung 'bambu' atau 'kerajinan' (server) ===\n";
$r = $db->query("SELECT id, nama_produk, kategori_id FROM jenis_produk WHERE LOWER(nama_produk) LIKE '%bambu%' OR LOWER(nama_produk) LIKE '%kerajinan%' ORDER BY nama_produk");
while($row = $r->fetch_assoc()) echo $row['id'].' | '.$row['nama_produk'].' | kat:'.$row['kategori_id']."\n";

echo "\n=== data_nte: realisasi per jenis_produk (bambu/kerajinan) ===\n";
$r = $db->query("
    SELECT jp.id, jp.nama_produk,
           COUNT(*) AS jml_transaksi,
           COUNT(DISTINCT d.penyuluh_id) AS jml_penyuluh,
           SUM(d.nte_kth) AS total_nte,
           MIN(d.tahun) AS tahun_min,
           MAX(d.tahun) AS tahun_max
    FROM data_nte d
    JOIN jenis_produk jp ON d.jenis_produk_id = jp.id
    WHERE LOWER(jp.nama_produk) LIKE '%bambu%' OR LOWER(jp.nama_produk) LIKE '%kerajinan%'
    GROUP BY jp.id, jp.nama_produk
    ORDER BY jp.nama_produk
");
while($row = $r->fetch_assoc())
    echo $row['id'].' | '.$row['nama_produk']
        .' | transaksi:'.$row['jml_transaksi']
        .' | penyuluh:'.$row['jml_penyuluh']
        .' | Rp'.number_format($row['total_nte'],0,',','.')
        .' | tahun:'.$row['tahun_min'].'-'.$row['tahun_max']."\n";

echo "\n=== Apakah ada data_nte dengan nama lama via teks bebas? (cek kategori_id) ===\n";
$r = $db->query("
    SELECT kp.nama_kategori, COUNT(*) AS c, SUM(d.nte_kth) AS total
    FROM data_nte d
    LEFT JOIN kategori_produk kp ON d.kategori_id = kp.id
    WHERE d.jenis_produk_id IS NULL
    GROUP BY kp.id, kp.nama_kategori
    ORDER BY kp.nama_kategori
");
while($row = $r->fetch_assoc())
    echo ($row['nama_kategori'] ?? 'NULL').' | c:'.$row['c'].' | Rp'.number_format($row['total'],0,',','.')."\n";

@unlink(__FILE__);
echo "\nFile dihapus.\n";
