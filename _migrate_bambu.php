<?php
// Migration sekali pakai — hapus file ini setelah dijalankan.
// Jalankan: buka URL /nte-app/_migrate_bambu.php di browser server.
require_once 'config.php';
$db = getDB();

$results = [];
$db->begin_transaction();
try {
    // 1. Rename di jenis_produk
    $db->query("UPDATE jenis_produk SET nama_produk = 'Bambu Batang' WHERE id = 10 AND nama_produk = 'Kerajinan berbahan bambu'");
    $results[] = 'jenis_produk affected: ' . $db->affected_rows;

    // 2. Rename di target_kabupaten (semua tahun)
    $db->query("UPDATE target_kabupaten SET komoditas = 'Bambu Batang' WHERE LOWER(TRIM(komoditas)) IN ('kerajinan bambu','kerajinan berbahan bambu')");
    $results[] = 'target_kabupaten affected: ' . $db->affected_rows;

    $db->commit();
    $results[] = 'STATUS: OK';
} catch (Exception $e) {
    $db->rollback();
    $results[] = 'STATUS: ERROR — ' . $e->getMessage();
}

// Verifikasi hasil
$r = $db->query("SELECT id, nama_produk FROM jenis_produk WHERE id = 10");
$row = $r->fetch_assoc();
$results[] = 'jenis_produk id=10 sekarang: ' . ($row['nama_produk'] ?? 'tidak ditemukan');

$r = $db->query("SELECT COUNT(*) AS c FROM target_kabupaten WHERE komoditas = 'Bambu Batang'");
$results[] = 'target_kabupaten Bambu Batang: ' . $r->fetch_assoc()['c'] . ' baris';

// Hapus diri sendiri setelah selesai
@unlink(__FILE__);
$results[] = 'File migration telah dihapus otomatis.';

// Output
header('Content-Type: text/plain; charset=utf-8');
echo implode("\n", $results) . "\n";
