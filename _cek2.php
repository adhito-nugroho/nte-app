<?php
require_once 'config.php';
$db = getDB();
header('Content-Type: text/plain; charset=utf-8');

echo "=== jenis_produk (bambu/kerajinan) ===\n";
$r = $db->query("SELECT id, nama_produk FROM jenis_produk WHERE LOWER(nama_produk) LIKE '%bambu%' OR LOWER(nama_produk) LIKE '%kerajinan%' ORDER BY nama_produk");
while($row = $r->fetch_assoc()) echo $row['id'].' | '.$row['nama_produk']."\n";

echo "\n=== UPDATE: rename Kerajinan berbahan bambu -> Bambu Batang ===\n";
$db->query("UPDATE jenis_produk SET nama_produk = 'Bambu Batang' WHERE LOWER(nama_produk) = 'kerajinan berbahan bambu'");
echo "affected: " . $db->affected_rows . "\n";

echo "\n=== Verifikasi sesudah ===\n";
$r = $db->query("SELECT id, nama_produk FROM jenis_produk WHERE LOWER(nama_produk) LIKE '%bambu%' OR LOWER(nama_produk) LIKE '%kerajinan%' ORDER BY nama_produk");
while($row = $r->fetch_assoc()) echo $row['id'].' | '.$row['nama_produk']."\n";

@unlink(__FILE__);
echo "\nFile dihapus.\n";
