<?php
require_once 'config.php';
$pageTitle = 'Import Target Kabupaten';
$db = getDB();

ensure_target_kabupaten_table();

$msg = '';
$msgType = '';
$preview = null;
$importedRows = 0;
$tahun = (int) date('Y');

// Normalisasi nama kabupaten agar "Kab. Bojonegoro" cocok dengan "BOJONEGORO".
function normalize_kabupaten_header(string $value): string {
    $value = strtolower(trim($value));
    $value = str_replace(['kabupaten', 'kab.', 'kab', 'kota'], ' ', $value);
    return preg_replace('/[^a-z0-9]+/', '', $value);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_target'])) {
    $tahun = (int) ($_POST['tahun'] ?? 0);
    $replace = isset($_POST['replace']);
    $file = $_FILES['file_target'];
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));

    if ($tahun < 2000 || $tahun > 2100) {
        $msg = 'Tahun target tidak valid.';
        $msgType = 'danger';
    } elseif (!in_array($ext, ['xlsx', 'xls'], true)) {
        $msg = 'Format file tidak valid. Upload file Excel .xlsx atau .xls.';
        $msgType = 'danger';
    } elseif (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = 'Upload file gagal. Kode error: ' . (int) $file['error'];
        $msgType = 'danger';
    } elseif (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
        $msg = 'PhpSpreadsheet tidak tersedia. Jalankan composer install terlebih dahulu.';
        $msgType = 'danger';
    } else {
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('target_kab_', true) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $tmpPath)) {
            $msg = 'Gagal menyimpan file upload sementara.';
            $msgType = 'danger';
        } else {
            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpPath);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, true, false);

                // Peta kabupaten: nama ternormalisasi => [id, nama]
                $kabMap = [];
                $kabRes = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
                while ($k = $kabRes->fetch_assoc()) {
                    $kabMap[normalize_kabupaten_header($k['nama_kabupaten'])] = [
                        'id' => (int) $k['id'],
                        'nama' => $k['nama_kabupaten'],
                    ];
                }

                // Cari baris header: baris yang memuat sel "Komoditas".
                $headerRowIdx = null;
                $komCol = null;
                foreach ($rows as $ri => $row) {
                    foreach ($row as $ci => $cell) {
                        if (normalize_import_header($cell) === 'komoditas') {
                            $headerRowIdx = $ri;
                            $komCol = $ci;
                            break 2;
                        }
                    }
                    if ($ri > 25) {
                        break;
                    }
                }
                if ($headerRowIdx === null) {
                    throw new RuntimeException('Kolom "Komoditas" tidak ditemukan. Pastikan file memiliki baris header berisi "Komoditas" dan nama kabupaten.');
                }

                $header = $rows[$headerRowIdx];
                $kabCols = [];   // index kolom => [id, nama]
                $totalCol = null;
                foreach ($header as $ci => $cell) {
                    if ($ci <= $komCol) {
                        continue;
                    }
                    $norm = normalize_import_header($cell);
                    if ($norm === '' || $norm === 'no' || $norm === 'nomor') {
                        continue;
                    }
                    if ($norm === 'total' || $norm === 'jumlah' || $norm === 'grandtotal') {
                        $totalCol = $ci;
                        continue;
                    }
                    $key = normalize_kabupaten_header($cell);
                    if (isset($kabMap[$key])) {
                        $kabCols[$ci] = $kabMap[$key];
                    }
                }
                if (empty($kabCols)) {
                    $found = array_filter(array_map(fn($c) => trim((string) $c), $header));
                    throw new RuntimeException('Kolom kabupaten tidak dikenali. Header terbaca: ' . implode(', ', $found) . '. Nama kolom harus sesuai nama kabupaten di master data.');
                }

                // Kolom nomor urut (opsional) tepat sebelum kolom Komoditas.
                $noCol = null;
                if ($komCol > 0) {
                    $normPrev = normalize_import_header($header[$komCol - 1] ?? '');
                    if ($normPrev === 'no' || $normPrev === 'nomor') {
                        $noCol = $komCol - 1;
                    }
                }

                $parsed = [];
                $urutan = 0;
                foreach (array_slice($rows, $headerRowIdx + 1) as $row) {
                    $komoditas = trim((string) ($row[$komCol] ?? ''));
                    if ($komoditas === '') {
                        continue;
                    }
                    $normKom = normalize_import_header($komoditas);
                    if (in_array($normKom, ['total', 'jumlah', 'grandtotal'], true)) {
                        continue;
                    }

                    $urutan++;
                    if ($noCol !== null) {
                        $noVal = (int) parse_localized_number($row[$noCol] ?? 0);
                        if ($noVal > 0) {
                            $urutan = $noVal;
                        }
                    }

                    $values = [];
                    $barisTotal = 0;
                    foreach ($kabCols as $ci => $kab) {
                        $val = parse_localized_number($row[$ci] ?? 0);
                        if ($val < 0) {
                            $val = 0;
                        }
                        $barisTotal += $val;
                        $values[$kab['id']] = $val;
                    }

                    // Abaikan baris yang seluruh nilainya kosong/nol.
                    if ($barisTotal <= 0) {
                        continue;
                    }

                    $parsed[] = [
                        'komoditas' => $komoditas,
                        'urutan'    => $urutan,
                        'values'    => $values,
                    ];
                }

                if (empty($parsed)) {
                    throw new RuntimeException('Tidak ada baris data target yang bisa diimport.');
                }

                // Simpan ke database.
                $db->begin_transaction();
                try {
                    if ($replace) {
                        $del = $db->prepare("DELETE FROM target_kabupaten WHERE tahun = ?");
                        $del->bind_param('i', $tahun);
                        $del->execute();
                        $del->close();
                    }

                    $stmt = $db->prepare("
                        INSERT INTO target_kabupaten (kabupaten_id, komoditas, tahun, target_nte, urutan)
                        VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE
                            target_nte = VALUES(target_nte),
                            urutan = VALUES(urutan),
                            updated_at = NOW()
                    ");
                    foreach ($parsed as $item) {
                        foreach ($item['values'] as $kabId => $val) {
                            if ($val <= 0) {
                                continue;
                            }
                            $kom = $item['komoditas'];
                            $urt = $item['urutan'];
                            $v = (float) $val;
                            $stmt->bind_param('isidi', $kabId, $kom, $tahun, $v, $urt);
                            $stmt->execute();
                            $importedRows++;
                        }
                    }
                    $stmt->close();
                    $db->commit();
                } catch (Throwable $e) {
                    $db->rollback();
                    throw $e;
                }

                $msg = 'Import berhasil: ' . count($parsed) . ' komoditas, ' . count($kabCols) . ' kabupaten, '
                    . $importedRows . ' sel target tersimpan untuk tahun ' . $tahun . '.';
                $msgType = 'success';
                $preview = [
                    'kab_cols' => $kabCols,
                    'rows' => $parsed,
                ];
            } catch (Throwable $e) {
                $msg = 'Import gagal: ' . $e->getMessage();
                $msgType = 'danger';
            } finally {
                if (is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
        }
    }
}

$tahun_options = range((int) date('Y') - 2, (int) date('Y') + 2);
$kab_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten")->fetch_all(MYSQLI_ASSOC);

require_once 'header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
  <div>
    <h5 class="mb-1 fw-700" style="color:#1a202c">Import Target Kabupaten</h5>
    <p class="text-muted mb-0" style="font-size:13px">
      Upload rekap target per komoditas per kabupaten. Ini <strong>terpisah</strong> dari target per penyuluh.
    </p>
  </div>
  <div class="d-flex gap-2">
    <a href="target_kabupaten.php" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i>Daftar Target Kabupaten
    </a>
    <a href="import_target.php" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-people me-1"></i>Import Target Penyuluh
    </a>
  </div>
</div>

<?php if ($msg): ?>
<div class="alert alert-<?= $msgType ?> alert-dismissible fade show">
  <i class="bi bi-<?= $msgType === 'success' ? 'check-circle-fill' : 'x-circle-fill' ?> me-2"></i>
  <?= h($msg) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-4">
    <div class="card">
      <div class="card-header py-3">
        <strong style="font-size:14px"><i class="bi bi-file-earmark-arrow-up me-1 text-success"></i>Upload File Target Kabupaten</strong>
      </div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
          <div class="mb-3">
            <label class="form-label fw-semibold" style="font-size:13px">Tahun Target <span class="text-danger">*</span></label>
            <select name="tahun" class="form-select form-select-sm" required>
              <?php foreach ($tahun_options as $y): ?>
              <option value="<?= $y ?>" <?= $y === (int) date('Y') ? 'selected' : '' ?>><?= $y ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold" style="font-size:13px">File Excel <span class="text-danger">*</span></label>
            <input type="file" name="file_target" class="form-control form-control-sm" accept=".xlsx,.xls" required>
            <div class="form-text" style="font-size:11px">
              Format: baris header berisi <strong>Komoditas</strong> dan nama kabupaten
              (mis. Kab. Bojonegoro, Kab. Tuban), lalu baris berikutnya berisi nilai target.
            </div>
          </div>
          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="replace" id="replace" checked>
            <label class="form-check-label" for="replace" style="font-size:12px">
              Ganti seluruh target tahun ini sebelum import
            </label>
          </div>
          <button type="submit" class="btn btn-success btn-sm w-100">
            <i class="bi bi-upload me-1"></i>Import Target Kabupaten
          </button>
        </form>
      </div>
    </div>

    <div class="card mt-3">
      <div class="card-body">
        <div class="mb-2" style="font-size:12px;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.4px">Kabupaten dikenali</div>
        <div class="d-flex flex-wrap gap-1">
          <?php foreach ($kab_list as $k): ?>
          <span class="badge bg-light text-dark border" style="font-size:11px"><?= h($k['nama_kabupaten']) ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-8">
    <?php if ($preview): ?>
    <div class="card">
      <div class="card-header py-3 d-flex justify-content-between align-items-center">
        <strong style="font-size:14px"><i class="bi bi-table me-1 text-success"></i>Hasil Import — Tahun <?= $tahun ?></strong>
        <span class="badge bg-success" style="font-size:11px"><?= count($preview['rows']) ?> komoditas</span>
      </div>
      <div class="card-body p-0">
        <div style="overflow-x:auto">
          <table class="table table-sm table-hover mb-0" style="font-size:12px">
            <thead>
              <tr style="background:#f8fafc">
                <th class="ps-3" style="min-width:180px">Komoditas</th>
                <?php foreach ($preview['kab_cols'] as $kab): ?>
                <th class="text-end"><?= h(mb_convert_case($kab['nama'], MB_CASE_TITLE, 'UTF-8')) ?></th>
                <?php endforeach; ?>
                <th class="text-end">Total</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($preview['rows'] as $item):
                $total = array_sum($item['values']);
              ?>
              <tr>
                <td class="ps-3 fw-semibold"><?= h($item['komoditas']) ?></td>
                <?php foreach ($preview['kab_cols'] as $kab): ?>
                <td class="text-end tabular-nums">
                  <?= number_format($item['values'][$kab['id']] ?? 0, 0, ',', '.') ?>
                </td>
                <?php endforeach; ?>
                <td class="text-end fw-semibold tabular-nums"><?= number_format($total, 0, ',', '.') ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php else: ?>
    <div class="card h-100">
      <div class="card-body d-flex flex-column justify-content-center align-items-center text-center" style="min-height:320px">
        <div style="width:64px;height:64px;border-radius:50%;background:#e8f5f1;display:flex;align-items:center;justify-content:center;margin-bottom:14px">
          <i class="bi bi-file-earmark-spreadsheet text-success" style="font-size:28px"></i>
        </div>
        <h6 class="mb-1" style="color:#2d3748">Belum ada file yang diimport</h6>
        <p class="text-muted mb-0" style="font-size:13px;max-width:420px">
          Pilih tahun, unggah file rekap komoditas per kabupaten, lalu klik
          <strong>Import Target Kabupaten</strong>. Hasil import akan tampil di sini untuk diperiksa.
        </p>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once 'footer.php'; ?>
