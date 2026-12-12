<?php
require_once 'config.php';
$pageTitle = 'Target Kabupaten';
$db = getDB();

// Pastikan tabel target kabupaten sudah ada & terisi data awal.
ensure_target_kabupaten_table();

// ─── Handle POST ─────────────────────────────────────────────────────────────
$msg = ''; $msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Simpan satu baris (tambah atau update via upsert)
    if ($action === 'upsert') {
        $kabId     = (int)($_POST['kabupaten_id'] ?? 0);
        $komoditas = trim($_POST['komoditas'] ?? '');
        $tahun     = (int)($_POST['tahun'] ?? 0);
        $target    = (int)parse_localized_number($_POST['target_nte'] ?? '0');
        $urutan    = (int)($_POST['urutan'] ?? 0);

        if (!$kabId || !$komoditas || !$tahun || $target < 0) {
            $msg = 'Kabupaten, komoditas, tahun, dan target wajib diisi.';
            $msgType = 'danger';
        } else {
            $stmt = $db->prepare("
                INSERT INTO target_kabupaten (kabupaten_id, komoditas, tahun, target_nte, urutan)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE target_nte = VALUES(target_nte), urutan = VALUES(urutan), updated_at = NOW()
            ");
            $stmt->bind_param('isiii', $kabId, $komoditas, $tahun, $target, $urutan);
            $stmt->execute();
            $msg = 'Target berhasil disimpan.'; $msgType = 'success';
        }
    }

    // Hapus satu baris
    if ($action === 'delete') {
        $delId = (int)($_POST['del_id'] ?? 0);
        if ($delId > 0) {
            $stmt = $db->prepare("DELETE FROM target_kabupaten WHERE id = ?");
            $stmt->bind_param('i', $delId);
            $stmt->execute();
            $msg = 'Baris berhasil dihapus.'; $msgType = 'success';
        }
    }

    // Simpan semua baris yang diedit sekaligus (bulk save dari tabel)
    if ($action === 'bulk_save') {
        $ids     = $_POST['ids']     ?? [];
        $targets = $_POST['targets'] ?? [];
        $saved   = 0;
        $stmt = $db->prepare("UPDATE target_kabupaten SET target_nte = ?, updated_at = NOW() WHERE id = ?");
        foreach ($ids as $i => $rid) {
            $rid = (int)$rid;
            $val = (int)parse_localized_number($targets[$i] ?? '0');
            if ($rid < 1 || $val < 0) continue;
            $stmt->bind_param('ii', $val, $rid);
            $stmt->execute();
            $saved++;
        }
        $stmt->close();
        $msg = "$saved baris target berhasil diperbarui."; $msgType = 'success';
    }
}

// ─── Filter ──────────────────────────────────────────────────────────────────
$filter_tahun = isset($_GET['tahun']) ? (int)$_GET['tahun'] : (int)date('Y');

// Tahun tersedia
$tahun_rows = $db->query("
    SELECT DISTINCT tahun FROM target_kabupaten
    UNION SELECT DISTINCT CAST(tahun AS UNSIGNED) FROM data_nte
    ORDER BY tahun DESC
")->fetch_all(MYSQLI_ASSOC);

$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$kab_rows = $kabupaten_list->fetch_all(MYSQLI_ASSOC);

// ─── Data tabel: target per komoditas × kabupaten ────────────────────────────
// Ambil semua baris target untuk tahun filter
$tgt_rows_q = $db->query("
    SELECT tk.id, tk.kabupaten_id, tk.komoditas, tk.tahun, tk.target_nte, tk.urutan,
           k.nama_kabupaten
    FROM target_kabupaten tk
    JOIN kabupaten k ON tk.kabupaten_id = k.id
    WHERE tk.tahun = $filter_tahun
    ORDER BY tk.urutan, tk.komoditas, k.nama_kabupaten
");
$tgt_rows = $tgt_rows_q ? $tgt_rows_q->fetch_all(MYSQLI_ASSOC) : [];

// Susun matrix: komoditas → kab_id → {id, target}
$matrix   = [];   // [komoditas][kab_id] = ['id'=>, 'target'=>]
$kom_list = [];   // komoditas → urutan
foreach ($tgt_rows as $r) {
    $kom = $r['komoditas'];
    $kid = (int)$r['kabupaten_id'];
    $matrix[$kom][$kid] = ['id' => (int)$r['id'], 'target' => (float)$r['target_nte']];
    if (!isset($kom_list[$kom])) $kom_list[$kom] = (int)$r['urutan'];
}
// Urutkan berdasar urutan lalu nama
asort($kom_list);

// Grand total per kabupaten
$grand_total = [];
foreach ($kab_rows as $k) $grand_total[(int)$k['id']] = 0;
foreach ($matrix as $kom => $kabData) {
    foreach ($kabData as $kid => $cell) {
        $grand_total[$kid] = ($grand_total[$kid] ?? 0) + $cell['target'];
    }
}

// ─── Daftar komoditas unik (dari semua tahun, untuk autocomplete) ─────────────
$all_kom = $db->query("SELECT DISTINCT komoditas FROM target_kabupaten ORDER BY komoditas");
$kom_autocomplete = $all_kom ? array_column($all_kom->fetch_all(MYSQLI_ASSOC), 'komoditas') : [];

// ─── Export Excel (matriks komoditas × kabupaten) ────────────────────────────
if (($_GET['export'] ?? '') === 'excel') {
    if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
        die('PhpSpreadsheet tidak tersedia. Jalankan composer install terlebih dahulu.');
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Target Kabupaten ' . $filter_tahun);

    $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(2 + count($kab_rows));
    $sheet->mergeCells('A1:' . $lastCol . '1');
    $sheet->setCellValue('A1', 'Target NTE per Komoditas per Kabupaten — Tahun ' . $filter_tahun);
    $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A1:' . $lastCol . '1')
        ->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FF1E6F5C');
    $sheet->getRowDimension(1)->setRowHeight(26);

    $sheet->mergeCells('A2:' . $lastCol . '2');
    $sheet->setCellValue('A2', APP_BRAND_ORG . ' | Diunduh: ' . date('d-m-Y H:i'));
    $sheet->getStyle('A2')->getFont()->setItalic(true)->setSize(9);

    $headerRow = 3;
    $headers = ['Komoditas'];
    foreach ($kab_rows as $k) {
        $headers[] = mb_convert_case($k['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8');
    }
    $headers[] = 'Total';
    $sheet->fromArray($headers, null, 'A' . $headerRow);
    $sheet->getStyle('A' . $headerRow . ':' . $lastCol . $headerRow)->getFont()->setBold(true)
        ->getColor()->setARGB('FFFFFFFF');
    $sheet->getStyle('A' . $headerRow . ':' . $lastCol . $headerRow)
        ->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FF2F855A');
    $sheet->getStyle('A' . $headerRow . ':' . $lastCol . $headerRow)
        ->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);

    $rowNo = $headerRow + 1;
    foreach (array_keys($kom_list) as $kom) {
        $sheet->setCellValueExplicit('A' . $rowNo, (string) $kom, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $col = 2;
        $barisTotal = 0;
        foreach ($kab_rows as $k) {
            $val = $matrix[$kom][(int) $k['id']]['target'] ?? 0;
            $barisTotal += $val;
            $sheet->setCellValueExplicit(
                \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo,
                $val,
                \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
            );
            $sheet->getStyle(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo)
                ->getNumberFormat()->setFormatCode('#,##0');
            $col++;
        }
        $sheet->setCellValueExplicit(
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo,
            $barisTotal,
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
        );
        $sheet->getStyle(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo)
            ->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle('A' . $rowNo . ':' . $lastCol . $rowNo)
            ->getBorders()->getAllBorders()->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
        $rowNo++;
    }

    $sheet->setCellValue('A' . $rowNo, 'TOTAL');
    $sheet->getStyle('A' . $rowNo)->getFont()->setBold(true);
    $col = 2;
    $grandAll = 0;
    foreach ($kab_rows as $k) {
        $gt = $grand_total[(int) $k['id']] ?? 0;
        $grandAll += $gt;
        $sheet->setCellValueExplicit(
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo,
            $gt,
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
        );
        $sheet->getStyle(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo)
            ->getNumberFormat()->setFormatCode('#,##0');
        $col++;
    }
    $sheet->setCellValueExplicit(
        \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo,
        $grandAll,
        \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC
    );
    $sheet->getStyle(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col) . $rowNo)
        ->getNumberFormat()->setFormatCode('#,##0');
    $sheet->getStyle('A' . $rowNo . ':' . $lastCol . $rowNo)->getFont()->setBold(true);
    $sheet->getStyle('A' . $rowNo . ':' . $lastCol . $rowNo)
        ->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
        ->getStartColor()->setARGB('FFF0FAF6');

    foreach ($sheet->getColumnDimensions() as $dim) {
        $dim->setAutoSize(false);
    }
    $sheet->getColumnDimension('A')->setWidth(32);
    foreach (range(2, 2 + count($kab_rows)) as $ci) {
        $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci))->setWidth(18);
    }
    $sheet->freezePane('B' . ($headerRow + 1));

    $fname = 'Target-Kabupaten-NTE-' . $filter_tahun . '.xlsx';
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . addcslashes($fname, '\\"') . '"; filename*=UTF-8\'\'' . rawurlencode($fname));
    header('Cache-Control: max-age=0');
    header('X-Content-Type-Options: nosniff');
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
    exit;
}

// ─── Hapus seluruh komoditas (semua kabupaten) via GET ───────────────────────
if (isset($_GET['action']) && $_GET['action'] === 'delete_komoditas') {
    $delKom   = trim($_GET['komoditas'] ?? '');
    $delTahun = (int)($_GET['tahun'] ?? 0);
    if ($delKom && $delTahun) {
        $stmt = $db->prepare("DELETE FROM target_kabupaten WHERE komoditas = ? AND tahun = ?");
        $stmt->bind_param('si', $delKom, $delTahun);
        $stmt->execute();
        $n = $db->affected_rows;
        header('Location: target_kabupaten.php?tahun=' . $delTahun . '&msg=' . urlencode("$n baris komoditas \"$delKom\" dihapus.") . '&msgtype=success');
        exit;
    }
}

// Tampilkan pesan dari redirect
if (!$msg && isset($_GET['msg'])) {
    $msg = $_GET['msg'];
    $msgType = $_GET['msgtype'] ?? 'info';
}

require_once 'header.php';
?>

<?php if ($msg): ?>
<div class="alert alert-<?= $msgType ?> alert-dismissible fade show">
  <i class="bi bi-<?= $msgType === 'success' ? 'check-circle-fill' : 'x-circle-fill' ?> me-2"></i>
  <?= h($msg) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Filter + Tombol Tambah -->
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
  <div>
    <h5 class="mb-1 fw-700" style="color:#1a202c">Target NTE Kabupaten</h5>
    <p class="text-muted mb-0" style="font-size:13px">Target resmi per kabupaten per komoditas. Terpisah dari target per penyuluh.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambah">
      <i class="bi bi-plus-lg me-1"></i>Tambah Baris
    </button>
    <a href="import_target_kabupaten.php" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-file-earmark-arrow-up me-1"></i>Import Target Kabupaten
    </a>
    <a href="target_kabupaten.php?export=excel&amp;tahun=<?= $filter_tahun ?>" class="btn btn-outline-success btn-sm">
      <i class="bi bi-file-earmark-excel me-1"></i>Download Excel
    </a>
    <a href="dashboard_target_kab.php?tahun=<?= $filter_tahun ?>&amp;mode=kabupaten" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-bullseye me-1"></i>Capaian vs Target Kabupaten
    </a>
  </div>
</div>

<div class="card mb-4">
  <div class="card-body py-3">
    <div class="d-flex flex-wrap align-items-end gap-2">
      <form method="GET" class="d-flex align-items-end gap-2">
        <div>
          <label class="form-label mb-1" style="font-size:12px;font-weight:600;color:#718096;text-transform:uppercase">Tahun</label>
          <select name="tahun" class="form-select form-select-sm" onchange="this.form.submit()" style="width:100px">
            <?php foreach ($tahun_rows as $ty): ?>
            <option value="<?= (int)$ty['tahun'] ?>" <?= ((int)$ty['tahun'] === $filter_tahun) ? 'selected' : '' ?>>
              <?= (int)$ty['tahun'] ?>
            </option>
            <?php endforeach; ?>
            <?php if (empty($tahun_rows)): ?>
            <option value="<?= date('Y') ?>" selected><?= date('Y') ?></option>
            <?php endif; ?>
          </select>
        </div>
      </form>
      <span class="badge bg-light text-dark border align-self-center" style="font-size:11px">
        <i class="bi bi-geo-alt-fill me-1"></i>Sumber target: Target Kabupaten
      </span>
    </div>
  </div>
</div>

<?php if (empty($kom_list)): ?>
<div class="alert alert-info">
  <i class="bi bi-info-circle-fill me-2"></i>
  Belum ada data target kabupaten untuk tahun <strong><?= $filter_tahun ?></strong>.
  Klik <strong>Tambah Baris</strong> untuk mulai mengisi, atau pilih tahun lain.
</div>
<?php else: ?>

<!-- Tabel Matrix -->
<div class="card mb-4">
  <div class="card-header py-3 d-flex align-items-center gap-2" style="background:#fff;border-bottom:1px solid #f0f0f0">
    <i class="bi bi-table text-success me-1"></i>
    <strong style="font-size:14px">Target NTE per Komoditas per Kabupaten — <?= $filter_tahun ?></strong>
    <span class="ms-2 badge bg-light text-muted border" style="font-size:11px"><?= count($kom_list) ?> komoditas</span>
    <div class="ms-auto d-flex gap-2">
      <button type="submit" form="formBulkSave" class="btn btn-success btn-sm">
        <i class="bi bi-floppy-fill me-1"></i>Simpan Semua Perubahan
      </button>
    </div>
  </div>
  <div class="card-body p-0">
    <form id="formBulkSave" method="POST">
      <input type="hidden" name="action" value="bulk_save">
      <div style="overflow-x:auto">
        <table class="table table-hover mb-0" style="font-size:13px;min-width:600px">
          <thead style="position:sticky;top:0;z-index:3">
            <tr>
              <th style="font-size:11px;font-weight:700;color:#4a5568;text-transform:uppercase;padding:10px 14px;
                         border-bottom:2px solid #e2e8f0;min-width:180px;background:#f8fafc;
                         position:sticky;left:0;z-index:4">
                Komoditas
              </th>
              <?php foreach ($kab_rows as $k): ?>
              <th class="text-end"
                  style="font-size:11px;font-weight:700;color:#4a5568;text-transform:uppercase;padding:10px 10px;
                         border-bottom:2px solid #e2e8f0;min-width:160px;background:#f8fafc;z-index:3">
                <?= h(mb_convert_case($k['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8')) ?>
              </th>
              <?php endforeach; ?>
              <th style="font-size:11px;font-weight:700;color:#fff;background:#1e6f5c;padding:10px 10px;
                         border-bottom:2px solid #175a4a;min-width:140px;text-align:right;z-index:3">
                Total
              </th>
              <th style="font-size:11px;font-weight:700;color:#4a5568;text-transform:uppercase;padding:10px 10px;
                         border-bottom:2px solid #e2e8f0;min-width:60px;text-align:center;background:#f8fafc;z-index:3">
                Aksi
              </th>
            </tr>
          </thead>
          <tbody>
            <?php $rno = 0; foreach (array_keys($kom_list) as $kom):
              $rno++;
              $baris_total = 0;
              foreach ($kab_rows as $k) {
                  $kid = (int)$k['id'];
                  $baris_total += $matrix[$kom][$kid]['target'] ?? 0;
              }
              $bg = ($rno % 2 === 0) ? '#fafbfc' : '#fff';
            ?>
            <tr style="background:<?= $bg ?>">
              <td style="position:sticky;left:0;background:<?= $bg ?>;z-index:1;padding:9px 14px;border-bottom:1px solid #f0f0f0;font-weight:600;color:#2d3748">
                <?= h($kom) ?>
              </td>
              <?php foreach ($kab_rows as $k):
                $kid  = (int)$k['id'];
                $cell = $matrix[$kom][$kid] ?? null;
                $val  = $cell ? (int)$cell['target'] : 0;
                $cid  = $cell ? $cell['id'] : 0;
              ?>
              <td class="text-end" style="padding:6px 10px;border-bottom:1px solid #f0f0f0">
                <?php if ($cid > 0): ?>
                  <input type="hidden" name="ids[]" value="<?= $cid ?>">
                  <input type="text" name="targets[]"
                         value="<?= number_format($val, 0, ',', '.') ?>"
                         class="form-control form-control-sm text-end tgt-input"
                         style="min-width:130px;font-size:12px"
                         data-raw="<?= $val ?>"
                         aria-label="Target <?= h($kom) ?> <?= h($k['nama_kabupaten']) ?>">
                <?php else: ?>
                  <span class="text-muted" style="font-size:12px">–</span>
                  <small class="d-block" style="font-size:10px;color:#a0aec0">
                    <a href="#" class="text-muted"
                       onclick="openAddModal(<?= $k['id'] ?>, '<?= addslashes(mb_convert_case($k['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8')) ?>', '<?= addslashes($kom) ?>', <?= $filter_tahun ?>); return false;">
                      + isi
                    </a>
                  </small>
                <?php endif; ?>
              </td>
              <?php endforeach; ?>
              <td style="padding:9px 10px;border-bottom:1px solid #f0f0f0;background:#f0faf6;font-weight:700;color:#1e6f5c;text-align:right;white-space:nowrap">
                <?php if ($baris_total > 0):
                  if ($baris_total >= 1e9) echo 'Rp ' . number_format($baris_total / 1e9, 2, ',', '.') . ' M';
                  elseif ($baris_total >= 1e6) echo 'Rp ' . number_format($baris_total / 1e6, 1, ',', '.') . ' Jt';
                  else echo 'Rp ' . number_format($baris_total, 0, ',', '.');
                else: ?><span class="text-muted">–</span><?php endif; ?>
              </td>
              <td class="text-center" style="padding:9px 10px;border-bottom:1px solid #f0f0f0">
                <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1"
                        onclick="confirmDeleteKomoditas('<?= addslashes($kom) ?>', <?= $filter_tahun ?>)"
                        title="Hapus seluruh baris komoditas ini"
                        aria-label="Hapus <?= h($kom) ?>">
                  <i class="bi bi-trash3" style="font-size:11px"></i>
                </button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr style="background:#0f3d31">
              <td style="padding:10px 14px;font-weight:700;color:#fff;position:sticky;left:0;background:#0f3d31;z-index:1">
                <i class="bi bi-sigma me-1"></i> Total Keseluruhan
              </td>
              <?php $grand_all = 0; foreach ($kab_rows as $k):
                $kid = (int)$k['id'];
                $gt  = $grand_total[$kid] ?? 0;
                $grand_all += $gt;
              ?>
              <td class="text-end" style="padding:10px 10px;font-weight:700;color:#fff;white-space:nowrap">
                <?php if ($gt > 0):
                  if ($gt >= 1e9) echo 'Rp ' . number_format($gt / 1e9, 2, ',', '.') . ' M';
                  elseif ($gt >= 1e6) echo 'Rp ' . number_format($gt / 1e6, 1, ',', '.') . ' Jt';
                  else echo 'Rp ' . number_format($gt, 0, ',', '.');
                else: ?>–<?php endif; ?>
              </td>
              <?php endforeach; ?>
              <td style="padding:10px 10px;font-weight:700;color:#fff;text-align:right;background:#083028;white-space:nowrap">
                <?php
                  if ($grand_all >= 1e9) echo 'Rp ' . number_format($grand_all / 1e9, 2, ',', '.') . ' M';
                  elseif ($grand_all >= 1e6) echo 'Rp ' . number_format($grand_all / 1e6, 1, ',', '.') . ' Jt';
                  else echo 'Rp ' . number_format($grand_all, 0, ',', '.');
                ?>
              </td>
              <td style="background:#0f3d31"></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<!-- Modal Tambah Baris -->
<div class="modal fade" id="modalTambah" tabindex="-1" aria-labelledby="modalTambahLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="POST">
        <input type="hidden" name="action" value="upsert">
        <div class="modal-header">
          <h5 class="modal-title" id="modalTambahLabel"><i class="bi bi-plus-circle me-2"></i>Tambah / Ubah Target</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label fw-semibold">Kabupaten</label>
            <select name="kabupaten_id" id="modalKabId" class="form-select" required>
              <option value="">— pilih —</option>
              <?php foreach ($kab_rows as $k): ?>
              <option value="<?= $k['id'] ?>"><?= h(mb_convert_case($k['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8')) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Komoditas</label>
            <input type="text" name="komoditas" id="modalKomoditas" class="form-control"
                   list="listKomoditas" required placeholder="mis. Agroforestry Tanaman Pangan">
            <datalist id="listKomoditas">
              <?php foreach ($kom_autocomplete as $ak): ?>
              <option value="<?= h($ak) ?>">
              <?php endforeach; ?>
            </datalist>
            <div class="form-text">Gunakan nama yang sama persis dengan baris komoditas lain agar tergabung di satu baris.</div>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label fw-semibold">Tahun</label>
              <input type="number" name="tahun" id="modalTahun" class="form-control" value="<?= $filter_tahun ?>" min="2020" max="2035" required>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Urutan tampilan</label>
              <input type="number" name="urutan" class="form-control" value="0" min="0" max="99">
            </div>
          </div>
          <div class="mt-3">
            <label class="form-label fw-semibold">Target NTE (Rp)</label>
            <input type="text" name="target_nte" id="modalTarget" class="form-control" required
                   placeholder="mis. 5.061.485.000" autocomplete="off">
            <div class="form-text">Gunakan titik sebagai pemisah ribuan.</div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-floppy-fill me-1"></i>Simpan</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Form tersembunyi untuk hapus komoditas satu baris -->
<form id="formDeleteKom" method="POST" style="display:none">
  <input type="hidden" name="action" value="delete">
  <input type="hidden" name="del_id" id="delKomId">
</form>

<script>
// Format angka ribuan saat input
document.querySelectorAll('.tgt-input').forEach(function(el) {
  el.addEventListener('focus', function() {
    // Tampilkan angka mentah saat focus
    this.value = this.dataset.raw;
  });
  el.addEventListener('blur', function() {
    var raw = parseInt(this.value.replace(/\D/g, '')) || 0;
    this.dataset.raw = raw;
    this.value = raw > 0 ? raw.toLocaleString('id-ID') : '0';
  });
});

// Buka modal dari link "+ isi" di sel kosong
function openAddModal(kabId, kabNama, komoditas, tahun) {
  document.getElementById('modalKabId').value  = kabId;
  document.getElementById('modalKomoditas').value = komoditas;
  document.getElementById('modalTahun').value  = tahun;
  document.getElementById('modalTarget').value = '';
  document.getElementById('modalTambahLabel').textContent = 'Isi Target — ' + komoditas + ' (' + kabNama + ')';
  new bootstrap.Modal(document.getElementById('modalTambah')).show();
}

// Hapus seluruh komoditas (semua kabupaten di tahun itu) → kumpulkan semua id lalu submit satu per satu
function confirmDeleteKomoditas(komoditas, tahun) {
  if (!confirm('Hapus seluruh data target "' + komoditas + '" tahun ' + tahun + ' untuk semua kabupaten?')) return;
  // Kirim via fetch ke server (delete per id)
  var form = document.getElementById('formDeleteKom');
  // Ambil semua input[name=ids[]] yang ada di tabel — kita cari dari baris yang bersangkutan
  // Cara paling sederhana: reload dengan param
  window.location.href = 'target_kabupaten.php?action=delete_komoditas&komoditas=' +
    encodeURIComponent(komoditas) + '&tahun=' + tahun;
}
</script>

<?php
require_once 'footer.php';
?>
