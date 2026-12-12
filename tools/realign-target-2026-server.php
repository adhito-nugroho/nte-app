<?php
// ================================================================
// Selaraskan target penyuluh 2026 di DATABASE SERVER (live).
//
// Dijalankan oleh import-target-server.bat / run-realign-target.bat.
// Membaca data dari target_penyuluh_2026.json (93 baris, 18 penyuluh).
//
// Sifat:
// - HANYA mengubah target_nte tahun 2026.
// - Semua baris target 2026 lama dihapus, lalu diisi 93 baris baru.
// - Penyuluh dicocokkan berdasarkan NAMA (id berbeda antar server/lokal).
// - Jenis produk dicocokkan berdasarkan nama + kategori; dibuat bila belum ada.
// - Backup target 2026 dibuat sebelum perubahan.
// - Transaksi: bila hasil verifikasi tidak sesuai, rollback otomatis.
//
// Pemakaian:
//   php realign-target-2026-server.php [--dry-run] [--config=PATH]
// ================================================================
error_reporting(E_ALL);
ini_set('display_errors', '1');

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

const EXPECTED_ROWS = 93;
const EXPECTED_PENYULUH = 18;
const EXPECTED_TOTAL = 153471498055.0;
const TARGET_YEAR = 2026;

function fail(string $msg): void
{
    fwrite(STDERR, "[ERROR] $msg\n");
    exit(1);
}

function info(string $msg): void
{
    echo $msg . "\n";
}

function norm_nama(string $s): string
{
    $s = strtolower($s);
    $s = preg_replace('/\b(s\.?\s*p\.?|sp|s\.?\s*hut\.?|s\.?\s*h\.?|s\.?\s*m\.?|sst)\b/u', ' ', $s);
    $s = preg_replace('/[^a-z0-9]+/u', '', (string) $s);
    return $s ?: '';
}

function nama_skor(string $lokal, string $server): int
{
    if ($lokal === '' || $server === '') {
        return 0;
    }
    if ($lokal === $server) {
        return 100;
    }
    $min = min(strlen($lokal), strlen($server));
    if ($min >= 6 && (strpos($lokal, $server) === 0 || strpos($server, $lokal) === 0)) {
        return 90;
    }
    similar_text($lokal, $server, $pct);
    return $pct >= 88 ? (int) round($pct) : 0;
}

function dump_target_2026(mysqli $db): string
{
    $dir = 'C:\\laragon\\backups';
    if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
        $dir = sys_get_temp_dir();
    }
    $file = $dir . DIRECTORY_SEPARATOR . 'server_target_2026_before_realign_' . date('Ymd_His') . '.sql';
    $fp = fopen($file, 'w');
    if (!$fp) {
        fail("Tidak bisa menulis backup: $file");
    }

    fwrite($fp, "-- Backup target_nte tahun 2026 di server\n");
    fwrite($fp, "-- Dibuat: " . date('Y-m-d H:i:s') . "\n");
    fwrite($fp, 'USE `' . DB_NAME . "`;\n\n");
    fwrite($fp, "START TRANSACTION;\n");
    fwrite($fp, "DELETE FROM target_nte WHERE tahun = " . TARGET_YEAR . ";\n\n");

    $res = $db->query('SELECT * FROM target_nte WHERE tahun = ' . TARGET_YEAR);
    $n = 0;
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $vals = [];
            foreach ($r as $v) {
                $vals[] = $v === null ? 'NULL' : "'" . $db->real_escape_string((string) $v) . "'";
            }
            fwrite($fp, 'INSERT INTO `target_nte` (`' . implode('`,`', array_keys($r)) . '`) VALUES (' . implode(',', $vals) . ");\n");
            $n++;
        }
    }

    fwrite($fp, "\nCOMMIT;\n");
    fclose($fp);

    info('Backup ' . $n . ' baris target 2026 -> ' . $file);
    return $file;
}

// ------------------------------------------------------------------
// 1. Muat config & data
// ------------------------------------------------------------------
$dryRun = in_array('--dry-run', $argv, true);

$configArg = null;
foreach ($argv as $i => $arg) {
    if ($arg === '--config' && isset($argv[$i + 1])) {
        $configArg = $argv[$i + 1];
    } elseif (strpos($arg, '--config=') === 0) {
        $configArg = substr($arg, 9);
    }
}

$configCandidates = array_filter([
    getenv('NTE_CONFIG') ?: null,
    $configArg,
    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php',
    __DIR__ . DIRECTORY_SEPARATOR . 'config.php',
]);
$configPath = null;
foreach ($configCandidates as $candidate) {
    if (is_file($candidate)) {
        $configPath = $candidate;
        break;
    }
}
if ($configPath === null) {
    fail('config.php tidak ditemukan. Jalankan dari folder aplikasi atau pakai --config=PATH.');
}
require $configPath;

$jsonCandidates = array_filter([
    getenv('NTE_TARGET_JSON') ?: null,
    __DIR__ . DIRECTORY_SEPARATOR . '_target_penyuluh_2026.json',
    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'target_penyuluh_2026.json',
    __DIR__ . DIRECTORY_SEPARATOR . 'sql' . DIRECTORY_SEPARATOR . 'target_penyuluh_2026.json',
]);
$jsonPath = null;
foreach ($jsonCandidates as $candidate) {
    if (is_file($candidate)) {
        $jsonPath = $candidate;
        break;
    }
}
if ($jsonPath === null) {
    fail('File target_penyuluh_2026.json tidak ditemukan.');
}
$payload = json_decode((string) file_get_contents($jsonPath), true);
if (!is_array($payload) || empty($payload['items']) || !is_array($payload['items'])) {
    fail('Isi target_penyuluh_2026.json tidak valid.');
}
$items = $payload['items'];
if (count($items) !== EXPECTED_ROWS) {
    fail('JSON harus berisi ' . EXPECTED_ROWS . ' baris, ditemukan ' . count($items) . '.');
}
$sumJson = 0.0;
foreach ($items as $item) {
    $sumJson += (float) ($item['target'] ?? 0);
}
if (abs($sumJson - EXPECTED_TOTAL) > 0.5) {
    fail('Total target di JSON tidak sesuai: ' . number_format($sumJson, 0, ',', '.'));
}

info('Config : ' . $configPath);
info('Data   : ' . $jsonPath);
info('Target : ' . count($items) . ' baris, Rp ' . number_format($sumJson, 0, ',', '.'));
info('Database: ' . DB_NAME . ' | mode: ' . ($dryRun ? 'DRY RUN (tanpa perubahan)' : 'EKSEKUSI'));
info('');

$db = getDB();
$db->set_charset('utf8mb4');

// ------------------------------------------------------------------
// 2. Pastikan skema target_nte mendukung volume/satuan/keterangan
// ------------------------------------------------------------------
$cols = [];
$res = $db->query('SHOW COLUMNS FROM target_nte');
if (!$res) {
    fail('Tabel target_nte tidak dapat dibaca: ' . $db->error);
}
while ($c = $res->fetch_assoc()) {
    $cols[] = $c['Field'];
}
foreach (['penyuluh_id', 'jenis_produk_id', 'tahun', 'target_nte'] as $need) {
    if (!in_array($need, $cols, true)) {
        fail("Kolom '$need' tidak ada di target_nte server.");
    }
}
$alter = [];
if (!in_array('target_jumlah_produksi', $cols, true)) {
    $alter[] = 'ADD COLUMN target_jumlah_produksi DECIMAL(18,4) NULL DEFAULT NULL';
}
if (!in_array('satuan_produksi', $cols, true)) {
    $alter[] = 'ADD COLUMN satuan_produksi VARCHAR(50) NULL DEFAULT NULL';
}
if (!in_array('keterangan', $cols, true)) {
    $alter[] = 'ADD COLUMN keterangan TEXT NULL DEFAULT NULL';
}
if ($alter) {
    if ($dryRun) {
        info('[dry-run] Akan menambah kolom: ' . implode(', ', $alter));
    } elseif (!$db->query('ALTER TABLE target_nte ' . implode(', ', $alter))) {
        fail('Gagal menambah kolom target_nte: ' . $db->error);
    } else {
        info('+ kolom target_nte ditambahkan.');
    }
}

// ------------------------------------------------------------------
// 3. Cocokkan penyuluh berdasarkan nama
// ------------------------------------------------------------------
$serverAll = [];
$res = $db->query('SELECT id, nama_penyuluh FROM penyuluh');
if (!$res) {
    fail('Tabel penyuluh tidak dapat dibaca: ' . $db->error);
}
while ($r = $res->fetch_assoc()) {
    $serverAll[] = $r;
}

$bojoId = null;
$res = $db->query("SELECT id FROM kabupaten WHERE UPPER(TRIM(nama_kabupaten)) = 'BOJONEGORO' LIMIT 1");
if ($res && ($r = $res->fetch_assoc())) {
    $bojoId = (int) $r['id'];
}

$localNames = [];
foreach ($items as $item) {
    $localNames[(string) $item['penyuluh']] = true;
}
$localNames = array_keys($localNames);

$penyuluhMap = [];
$usedIds = [];
$notes = [];
foreach ($localNames as $localName) {
    $ln = norm_nama($localName);
    $cands = [];
    foreach ($serverAll as $s) {
        $sid = (int) $s['id'];
        if (in_array($sid, $usedIds, true)) {
            continue;
        }
        $score = nama_skor($ln, norm_nama((string) $s['nama_penyuluh']));
        if ($score > 0) {
            $cands[] = ['row' => $s, 'score' => $score];
        }
    }
    usort($cands, static function ($a, $b) {
        if ($a['score'] !== $b['score']) {
            return $b['score'] <=> $a['score'];
        }
        return (int) $a['row']['id'] <=> (int) $b['row']['id'];
    });

    if (!$cands) {
        // Sofyan ada di file usulan tetapi di sebagian server masih bernama lain
        // atau belum ada. Buat baru hanya untuk nama ini.
        if ($ln === 'sofyan') {
            if ($dryRun) {
                info('[dry-run] Penyuluh Sofyan belum ada; akan dibuat di BOJONEGORO.');
                $penyuluhMap[$localName] = -1;
                continue;
            }
            if ($bojoId === null) {
                fail('Kabupaten BOJONEGORO tidak ditemukan; tidak bisa membuat penyuluh Sofyan.');
            }
            $stmt = $db->prepare("INSERT INTO penyuluh (nama_penyuluh, kabupaten_id, aktif) VALUES ('Sofyan', ?, 1)");
            $stmt->bind_param('i', $bojoId);
            if (!$stmt->execute()) {
                fail('Gagal membuat penyuluh Sofyan: ' . $stmt->error);
            }
            $newId = (int) $db->insert_id;
            $stmt->close();
            $serverAll[] = ['id' => $newId, 'nama_penyuluh' => 'Sofyan'];
            $penyuluhMap[$localName] = $newId;
            $usedIds[] = $newId;
            info("+ penyuluh #$newId Sofyan (BOJONEGORO)");
            continue;
        }
        fail("Penyuluh tidak ditemukan di server: '$localName'. Tidak ada perubahan.");
    }

    $chosen = $cands[0]['row'];
    $cid = (int) $chosen['id'];
    $penyuluhMap[$localName] = $cid;
    $usedIds[] = $cid;
    $notes[] = $localName . ' -> #' . $cid . ' ' . $chosen['nama_penyuluh'];
}
info('Pemetaan penyuluh:');
foreach ($notes as $note) {
    info('  ' . $note);
}
info('');

// ------------------------------------------------------------------
// 4. Siapkan kategori & jenis produk
// ------------------------------------------------------------------
$katByName = [];
$res = $db->query('SELECT id, nama_kategori FROM kategori_produk');
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $key = mb_strtolower(trim((string) $r['nama_kategori']));
        if ($key !== '' && !isset($katByName[$key])) {
            $katByName[$key] = (int) $r['id'];
        }
    }
}

$prodByKey = [];
$res = $db->query('SELECT id, nama_produk, kategori_id FROM jenis_produk');
if ($res) {
    while ($r = $res->fetch_assoc()) {
        $key = mb_strtolower(trim((string) $r['nama_produk'])) . '|' . (int) $r['kategori_id'];
        if (!isset($prodByKey[$key])) {
            $prodByKey[$key] = (int) $r['id'];
        }
    }
}

$produkMap = [];
$newKat = 0;
$newProd = 0;
foreach ($items as $item) {
    $produkNama = trim((string) ($item['produk'] ?? ''));
    $kategoriNama = trim((string) ($item['kategori'] ?? ''));
    if ($produkNama === '' || $kategoriNama === '') {
        fail('Ada baris JSON tanpa nama produk/kategori.');
    }
    $katKey = mb_strtolower($kategoriNama);
    if (!isset($katByName[$katKey])) {
        if ($dryRun) {
            info("[dry-run] + kategori '$kategoriNama'");
            $katByName[$katKey] = -1;
        } else {
            $stmt = $db->prepare('INSERT INTO kategori_produk (nama_kategori) VALUES (?)');
            $stmt->bind_param('s', $kategoriNama);
            if (!$stmt->execute()) {
                fail("Gagal menambah kategori '$kategoriNama': " . $stmt->error);
            }
            $katByName[$katKey] = (int) $db->insert_id;
            $stmt->close();
            $newKat++;
            info("+ kategori #{$katByName[$katKey]} $kategoriNama");
        }
    }
    $katId = $katByName[$katKey];

    $prodKey = mb_strtolower($produkNama) . '|' . $katId;
    if (!isset($prodByKey[$prodKey])) {
        if ($dryRun) {
            info("[dry-run] + produk '$produkNama' (kategori $kategoriNama)");
            $prodByKey[$prodKey] = -1;
        } else {
            $stmt = $db->prepare('INSERT INTO jenis_produk (nama_produk, kategori_id) VALUES (?, ?)');
            $stmt->bind_param('si', $produkNama, $katId);
            if (!$stmt->execute()) {
                fail("Gagal menambah produk '$produkNama': " . $stmt->error);
            }
            $prodByKey[$prodKey] = (int) $db->insert_id;
            $stmt->close();
            $newProd++;
            info("+ produk #{$prodByKey[$prodKey]} $produkNama (kategori $kategoriNama)");
        }
    }
    $produkMap[$produkNama] = (int) $prodByKey[$prodKey];
}

// ------------------------------------------------------------------
// 5. Ringkasan kondisi sekarang
// ------------------------------------------------------------------
$res = $db->query('SELECT COUNT(*) AS jml, COALESCE(SUM(target_nte),0) AS total FROM target_nte WHERE tahun = ' . TARGET_YEAR);
$now = $res ? $res->fetch_assoc() : ['jml' => 0, 'total' => 0];
info('Target 2026 saat ini: ' . $now['jml'] . ' baris, Rp ' . number_format((float) $now['total'], 0, ',', '.'));
if ($dryRun) {
    info('');
    info('DRY RUN selesai. Tidak ada data yang diubah.');
    exit(0);
}

// ------------------------------------------------------------------
// 6. Backup lalu ganti seluruh target 2026
// ------------------------------------------------------------------
$backupFile = dump_target_2026($db);

$db->begin_transaction();
try {
    if (!$db->query('DELETE FROM target_nte WHERE tahun = ' . TARGET_YEAR)) {
        throw new RuntimeException('DELETE target 2026 gagal: ' . $db->error);
    }
    $deleted = $db->affected_rows;

    $sqlInsert = 'INSERT INTO target_nte
        (penyuluh_id, jenis_produk_id, tahun, target_nte, target_jumlah_produksi, satuan_produksi, keterangan)
        VALUES (?, ?, ' . TARGET_YEAR . ', ?, ?, ?, ?)';
    $stmt = $db->prepare($sqlInsert);
    if (!$stmt) {
        throw new RuntimeException('Prepare INSERT gagal: ' . $db->error);
    }

    $inserted = 0;
    foreach ($items as $item) {
        $penyuluhNama = (string) $item['penyuluh'];
        $produkNama = (string) $item['produk'];
        if (!isset($penyuluhMap[$penyuluhNama])) {
            throw new RuntimeException("Penyuluh tidak terpetakan: $penyuluhNama");
        }
        if (!isset($produkMap[$produkNama])) {
            throw new RuntimeException("Produk tidak terpetakan: $produkNama");
        }
        $pid = $penyuluhMap[$penyuluhNama];
        $jid = $produkMap[$produkNama];
        $nte = (float) $item['target'];
        $volume = ($item['volume'] === null || $item['volume'] === '') ? null : (float) $item['volume'];
        $satuan = $item['satuan'] === null ? null : (string) $item['satuan'];
        $ket = $item['keterangan'] === null ? '' : (string) $item['keterangan'];
        $stmt->bind_param('iiddss', $pid, $jid, $nte, $volume, $satuan, $ket);
        if (!$stmt->execute()) {
            throw new RuntimeException("INSERT gagal ($penyuluhNama / $produkNama): " . $stmt->error);
        }
        $inserted++;
    }
    $stmt->close();

    // Verifikasi di dalam transaksi: batalkan bila tidak pas.
    $res = $db->query('SELECT COUNT(*) AS jml, COUNT(DISTINCT penyuluh_id) AS penyuluh, COALESCE(SUM(target_nte),0) AS total
        FROM target_nte WHERE tahun = ' . TARGET_YEAR);
    $v = $res ? $res->fetch_assoc() : ['jml' => 0, 'penyuluh' => 0, 'total' => 0];
    if ((int) $v['jml'] !== EXPECTED_ROWS
        || (int) $v['penyuluh'] !== EXPECTED_PENYULUH
        || abs((float) $v['total'] - EXPECTED_TOTAL) > 0.5) {
        throw new RuntimeException(
            'Verifikasi gagal: ' . $v['jml'] . ' baris, ' . $v['penyuluh'] . ' penyuluh, Rp '
            . number_format((float) $v['total'], 0, ',', '.')
        );
    }

    $db->commit();
    info('');
    info("OK: $deleted baris target 2026 lama dihapus, $inserted baris baru dimasukkan.");
    info("Master baru: $newKat kategori, $newProd jenis produk.");
} catch (Throwable $e) {
    $db->rollback();
    fail('ROLLBACK, tidak ada perubahan target: ' . $e->getMessage());
}

// ------------------------------------------------------------------
// 7. Verifikasi akhir
// ------------------------------------------------------------------
info('');
info('Verifikasi target 2026 di server:');
$res = $db->query('SELECT COUNT(*) AS jml, COUNT(DISTINCT penyuluh_id) AS penyuluh, COALESCE(SUM(target_nte),0) AS total
    FROM target_nte WHERE tahun = ' . TARGET_YEAR);
$v = $res->fetch_assoc();
$ok = ((int) $v['jml'] === EXPECTED_ROWS
    && (int) $v['penyuluh'] === EXPECTED_PENYULUH
    && abs((float) $v['total'] - EXPECTED_TOTAL) <= 0.5);
info('  Baris    : ' . $v['jml'] . ' (harus ' . EXPECTED_ROWS . ')');
info('  Penyuluh : ' . $v['penyuluh'] . ' (harus ' . EXPECTED_PENYULUH . ')');
info('  Total    : Rp ' . number_format((float) $v['total'], 0, ',', '.') . ' (harus Rp ' . number_format(EXPECTED_TOTAL, 0, ',', '.') . ')');

$res = $db->query('SELECT k.nama_kabupaten, COUNT(*) AS jml, COALESCE(SUM(t.target_nte),0) AS total
    FROM target_nte t
    JOIN penyuluh p ON t.penyuluh_id = p.id
    JOIN kabupaten k ON p.kabupaten_id = k.id
    WHERE t.tahun = ' . TARGET_YEAR . '
    GROUP BY k.id, k.nama_kabupaten ORDER BY k.nama_kabupaten');
if ($res) {
    info('');
    info('Per kabupaten:');
    while ($r = $res->fetch_assoc()) {
        info('  ' . str_pad($r['nama_kabupaten'], 13) . ' ' . str_pad($r['jml'] . ' baris', 9) . ' Rp ' . number_format((float) $r['total'], 0, ',', '.'));
    }
}

$res = $db->query("SHOW TABLES LIKE 'target_kabupaten'");
if ($res && $res->num_rows > 0) {
    $res = $db->query('SELECT COALESCE(SUM(target_nte),0) AS total FROM target_kabupaten WHERE tahun = ' . TARGET_YEAR);
    if ($res && ($r = $res->fetch_assoc())) {
        $kabTotal = (float) $r['total'];
        $selisih = (float) $v['total'] - $kabTotal;
        info('');
        info('Target kabupaten 2026: Rp ' . number_format($kabTotal, 0, ',', '.'));
        info('Selisih penyuluh - kabupaten: Rp ' . number_format($selisih, 0, ',', '.') . ($selisih === 0.0 ? ' (COCOK)' : ' (PERIKSA)'));
    }
}

info('');
if ($ok) {
    info('SELESAI: target penyuluh 2026 sudah selaras.');
    info('Backup: ' . $backupFile);
    exit(0);
}

info('PERINGATAN: hasil verifikasi tidak sesuai. Pulihkan dari backup:');
info('  ' . $backupFile);
exit(2);
