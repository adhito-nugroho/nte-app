<?php
require_once 'config.php';
$db = getDB();
header('Content-Type: text/plain; charset=utf-8');

echo "=== Semua target_nte milik Dian Anggraeni ===\n";
$r = $db->query("
    SELECT t.id, t.penyuluh_id, p.nama_penyuluh,
           t.jenis_produk_id, jp.nama_produk AS jp_nama,
           t.tahun, t.target_nte, t.keterangan
    FROM target_nte t
    JOIN penyuluh p ON t.penyuluh_id = p.id
    LEFT JOIN jenis_produk jp ON t.jenis_produk_id = jp.id
    WHERE p.nama_penyuluh LIKE '%Dian Anggraeni%'
    ORDER BY t.tahun, jp.nama_produk
");
while($row = $r->fetch_assoc())
    echo $row['id']
        .' | jp_id:'.($row['jenis_produk_id'] ?? 'NULL')
        .' | '.($row['jp_nama'] ?? 'NULL')
        .' | '.$row['tahun']
        .' | Rp'.number_format($row['target_nte'],0,',','.')
        .' | ket:'.($row['keterangan'] ?? '')."\n";

echo "\n=== jenis_produk id yang ada di target Dian Anggraeni ===\n";
$r = $db->query("
    SELECT DISTINCT jp.id, jp.nama_produk, jp.kategori_id, kp.nama_kategori
    FROM target_nte t
    JOIN penyuluh p ON t.penyuluh_id = p.id
    LEFT JOIN jenis_produk jp ON t.jenis_produk_id = jp.id
    LEFT JOIN kategori_produk kp ON jp.kategori_id = kp.id
    WHERE p.nama_penyuluh LIKE '%Dian Anggraeni%' AND t.jenis_produk_id IS NOT NULL
    ORDER BY jp.nama_produk
");
while($row = $r->fetch_assoc())
    echo $row['id'].' | '.$row['nama_produk'].' | kat:'.$row['kategori_id'].' | '.$row['nama_kategori']."\n";

@unlink(__FILE__);
echo "\nFile dihapus.\n";
