<?php
require_once 'config.php';
$db = getDB();
header('Content-Type: text/plain; charset=utf-8');

echo "=== target_nte dengan jenis_produk bambu/kerajinan ===\n";
$r = $db->query("
    SELECT t.id, t.penyuluh_id, p.nama_penyuluh, k.nama_kabupaten,
           t.jenis_produk_id, jp.nama_produk, t.tahun, t.target_nte
    FROM target_nte t
    JOIN penyuluh p ON t.penyuluh_id = p.id
    JOIN kabupaten k ON p.kabupaten_id = k.id
    LEFT JOIN jenis_produk jp ON t.jenis_produk_id = jp.id
    WHERE LOWER(jp.nama_produk) LIKE '%bambu%' OR LOWER(jp.nama_produk) LIKE '%kerajinan%'
    ORDER BY k.nama_kabupaten, p.nama_penyuluh
");
while($row = $r->fetch_assoc())
    echo $row['id'].' | '.$row['nama_kabupaten'].' | '.$row['nama_penyuluh']
        .' | jp_id:'.$row['jenis_produk_id'].' | '.$row['nama_produk']
        .' | '.$row['tahun'].' | Rp'.number_format($row['target_nte'],0,',','.')."\n";

echo "\n=== Semua jenis_produk bambu/kerajinan di server (untuk konfirmasi ID) ===\n";
$r = $db->query("SELECT id, nama_produk FROM jenis_produk WHERE LOWER(nama_produk) LIKE '%bambu%' OR LOWER(nama_produk) LIKE '%kerajinan%' ORDER BY nama_produk");
while($row = $r->fetch_assoc()) echo $row['id'].' | '.$row['nama_produk']."\n";

@unlink(__FILE__);
echo "\nFile dihapus.\n";
