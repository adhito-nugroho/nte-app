<?php
// Diagnostik read-only DB server untuk persiapan impor target 2026.
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$configPath = 'C:\laragon\www\website-cdk\nte-app\config.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "[ERROR] config.php server tidak ditemukan: $configPath\n");
    exit(1);
}
require $configPath;

$db = getDB();
$db->set_charset('utf8mb4');

echo "Database: " . DB_NAME . " @ " . DB_HOST . "\n\n";

echo "== Kategori produk ==\n";
$res = $db->query('SELECT id, nama_kategori FROM kategori_produk ORDER BY id');
while ($r = $res->fetch_assoc()) {
    echo "  #{$r['id']} {$r['nama_kategori']}\n";
}

echo "\n== Jenis produk ==\n";
$res = $db->query('SELECT jp.id, jp.nama_produk, jp.kategori_id, kp.nama_kategori
    FROM jenis_produk jp LEFT JOIN kategori_produk kp ON jp.kategori_id = kp.id
    ORDER BY jp.id');
while ($r = $res->fetch_assoc()) {
    echo "  #{$r['id']} [{$r['kategori_id']}] {$r['nama_produk']} - " . ($r['nama_kategori'] ?? '-') . "\n";
}

echo "\n== Penyuluh ==\n";
$res = $db->query('SELECT p.id, p.nama_penyuluh,
        (SELECT COUNT(*) FROM data_nte d WHERE d.penyuluh_id = p.id AND CAST(d.tahun AS UNSIGNED) = 2026) AS trx2026,
        (SELECT COUNT(*) FROM target_nte t WHERE t.penyuluh_id = p.id AND t.tahun = 2026) AS tgt2026
    FROM penyuluh p ORDER BY p.id');
while ($r = $res->fetch_assoc()) {
    echo "  #{$r['id']} {$r['nama_penyuluh']} | trx2026={$r['trx2026']} | target2026={$r['tgt2026']}\n";
}

echo "\n== Target 2026 yang ada di server ==\n";
$res = $db->query('SELECT t.penyuluh_id, p.nama_penyuluh, t.jenis_produk_id,
        COALESCE(jp.nama_produk, \'-\') AS nama_produk,
        COUNT(*) AS jml, SUM(t.target_nte) AS total
    FROM target_nte t
    JOIN penyuluh p ON t.penyuluh_id = p.id
    LEFT JOIN jenis_produk jp ON t.jenis_produk_id = jp.id
    WHERE t.tahun = 2026
    GROUP BY t.penyuluh_id, t.jenis_produk_id
    ORDER BY t.penyuluh_id, t.jenis_produk_id');
$n = 0;
while ($r = $res->fetch_assoc()) {
    echo "  penyuluh #{$r['penyuluh_id']} {$r['nama_penyuluh']} | produk #{$r['jenis_produk_id']} {$r['nama_produk']} | " .
        $r['jml'] . " baris, Rp " . number_format((float) $r['total'], 0, ',', '.') . "\n";
    $n++;
}
if ($n === 0) {
    echo "  (belum ada target 2026)\n";
}

echo "\n== Kolom target_nte ==\n";
$res = $db->query('SHOW COLUMNS FROM target_nte');
while ($r = $res->fetch_assoc()) {
    echo "  {$r['Field']} ({$r['Type']})" . ($r['Null'] === 'NO' ? ' NOT NULL' : '') . "\n";
}

echo "\n== Data 2026 per kategori (realisasi) ==\n";
$res = $db->query('SELECT d.kategori_id, kp.nama_kategori, COUNT(*) jml, SUM(d.nte_kth) total
    FROM data_nte d LEFT JOIN kategori_produk kp ON d.kategori_id = kp.id
    WHERE CAST(d.tahun AS UNSIGNED) = 2026
    GROUP BY d.kategori_id ORDER BY total DESC');
while ($r = $res->fetch_assoc()) {
    echo "  kategori #{$r['kategori_id']} " . ($r['nama_kategori'] ?? '-') . " | {$r['jml']} trx, Rp " .
        number_format((float) $r['total'], 0, ',', '.') . "\n";
}

echo "\nSelesai.\n";
