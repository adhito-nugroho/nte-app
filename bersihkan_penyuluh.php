<?php
require_once 'config.php';
$pageTitle = 'Bersihkan Penyuluh';
$db = getDB();

$msg = ''; $msgType = '';

/**
 * Ambil seluruh penyuluh beserta statistik realisasi & target.
 * Flag in_wilayah menandai kabupaten yang masuk wilayah kerja CDK.
 */
function bersih_load_penyuluh(mysqli $db): array {
    $rows = [];
    $res = $db->query("
        SELECT p.id, p.nama_penyuluh, p.kabupaten_id, p.aktif, p.created_at,
               k.nama_kabupaten,
               (SELECT COUNT(*) FROM data_nte d WHERE d.penyuluh_id = p.id) AS jml_realisasi,
               (SELECT COALESCE(SUM(d.nte_kth), 0) FROM data_nte d WHERE d.penyuluh_id = p.id) AS total_nte,
               (SELECT COUNT(*) FROM target_nte t WHERE t.penyuluh_id = p.id) AS jml_target
        FROM penyuluh p
        JOIN kabupaten k ON k.id = p.kabupaten_id
        ORDER BY k.nama_kabupaten, p.nama_penyuluh
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $r['id']             = (int) $r['id'];
            $r['kabupaten_id']   = (int) $r['kabupaten_id'];
            $r['jml_realisasi']  = (int) $r['jml_realisasi'];
            $r['jml_target']     = (int) $r['jml_target'];
            $r['total_nte']      = (float) $r['total_nte'];
            $r['in_wilayah']     = is_kabupaten_cdk((string) $r['nama_kabupaten']);
            $rows[] = $r;
        }
    }
    return $rows;
}

/** Penyuluh yang jadi kandidat pembersihan. */
function bersih_kandidat(array $rows): array {
    return array_values(array_filter($rows, static function (array $r): bool {
        return !$r['in_wilayah'] || $r['jml_realisasi'] === 0;
    }));
}

// ── Handle POST ──────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $all = bersih_load_penyuluh($db);
    $byId = [];
    foreach ($all as $r) {
        $byId[$r['id']] = $r;
    }

    if ($action === 'delete_selected') {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array) ($_POST['ids'] ?? [])),
            static fn($id) => $id > 0
        )));
        $hapus = [];
        $dilewati = [];
        foreach ($ids as $id) {
            if (!isset($byId[$id])) {
                continue;
            }
            if ($byId[$id]['jml_realisasi'] > 0) {
                $dilewati[] = $byId[$id]['nama_penyuluh'];
                continue;
            }
            $hapus[] = $id;
        }

        if ($hapus) {
            $nHapus = 0; $nTarget = 0;
            $db->begin_transaction();
            try {
                $stmtTarget = $db->prepare('DELETE FROM target_nte WHERE penyuluh_id = ?');
                $stmtHapus  = $db->prepare('DELETE FROM penyuluh WHERE id = ?');
                foreach ($hapus as $id) {
                    $nTarget += $byId[$id]['jml_target'];
                    $stmtTarget->bind_param('i', $id);
                    $stmtTarget->execute();
                    $stmtHapus->bind_param('i', $id);
                    $stmtHapus->execute();
                    if ($stmtHapus->affected_rows > 0) {
                        $nHapus++;
                    }
                }
                $stmtTarget->close();
                $stmtHapus->close();
                $db->commit();

                $msg = '<strong>' . $nHapus . ' penyuluh</strong> tanpa realisasi berhasil dihapus.'
                    . ($nTarget > 0 ? " $nTarget baris target ikut dihapus." : '');
                $msgType = 'success';
            } catch (Throwable $e) {
                $db->rollback();
                $msg = 'Gagal menghapus: ' . h($e->getMessage());
                $msgType = 'danger';
            }
        } else {
            $msg = 'Tidak ada penyuluh yang bisa dihapus.';
            $msgType = 'warning';
        }

        if ($dilewati) {
            $msg .= '<br><span style="font-size:12px">Dilewati karena masih punya realisasi: '
                . h(implode(', ', array_slice($dilewati, 0, 10)))
                . (count($dilewati) > 10 ? ' dan ' . (count($dilewati) - 10) . ' lainnya' : '') . '.</span>';
            if ($msgType === 'success') {
                $msgType = 'warning';
            }
        }
    } elseif ($action === 'purge_outside') {
        $idsLuar = [];
        $nData = 0; $nTarget = 0;
        foreach ($all as $r) {
            if (!$r['in_wilayah']) {
                $idsLuar[] = $r['id'];
                $nData += $r['jml_realisasi'];
                $nTarget += $r['jml_target'];
            }
        }

        if (!$idsLuar) {
            $msg = 'Tidak ada penyuluh di luar wilayah CDK.';
            $msgType = 'info';
        } elseif (($_POST['purge_confirm'] ?? '') !== '1') {
            $msg = 'Konfirmasi pembersihan wilayah belum dicentang. Tidak ada data yang dihapus.';
            $msgType = 'warning';
        } else {
            $in = implode(',', array_map('intval', $idsLuar));
            $db->begin_transaction();
            try {
                $db->query("DELETE FROM target_nte WHERE penyuluh_id IN ($in)");
                $db->query("DELETE FROM data_nte WHERE penyuluh_id IN ($in)");
                $db->query("DELETE FROM penyuluh WHERE id IN ($in)");
                $nHapus = count($idsLuar);
                $db->commit();

                $detail = [];
                if ($nData > 0) {
                    $detail[] = number_format($nData, 0, ',', '.') . ' baris realisasi';
                }
                if ($nTarget > 0) {
                    $detail[] = number_format($nTarget, 0, ',', '.') . ' baris target';
                }
                $msg = '<strong>' . $nHapus . ' penyuluh</strong> di luar wilayah CDK dihapus'
                    . ($detail ? ' beserta ' . implode(' dan ', $detail) : '') . '.';
                $msgType = 'success';
            } catch (Throwable $e) {
                $db->rollback();
                $msg = 'Gagal membersihkan wilayah: ' . h($e->getMessage());
                $msgType = 'danger';
            }
        }
    }
}

// ── Data untuk tampilan ──────────────────────────────────────────────────────
$all        = bersih_load_penyuluh($db);
$kandidat   = bersih_kandidat($all);
$totalPenyuluh = count($all);

$tanpaRealisasi = 0; $luarWilayah = 0; $luarData = 0; $luarTarget = 0;
foreach ($all as $r) {
    if ($r['jml_realisasi'] === 0) {
        $tanpaRealisasi++;
    }
    if (!$r['in_wilayah']) {
        $luarWilayah++;
        $luarData += $r['jml_realisasi'];
        $luarTarget += $r['jml_target'];
    }
}

// ── Filter tampilan ──────────────────────────────────────────────────────────
$tampil     = ($_GET['tampil'] ?? 'semua');
$kab_filter = (int) ($_GET['kab_id'] ?? 0);
$search     = trim((string) ($_GET['search'] ?? ''));

$rows = $kandidat;
if ($tampil === 'tanpa_realisasi') {
    $rows = array_values(array_filter($rows, static fn(array $r) => $r['jml_realisasi'] === 0));
} elseif ($tampil === 'luar_wilayah') {
    $rows = array_values(array_filter($rows, static fn(array $r) => !$r['in_wilayah']));
}
if ($kab_filter) {
    $rows = array_values(array_filter($rows, static fn(array $r) => $r['kabupaten_id'] === $kab_filter));
}
if ($search !== '') {
    $needle = strtolower($search);
    $rows = array_values(array_filter($rows, static function (array $r) use ($needle): bool {
        return str_contains(strtolower($r['nama_penyuluh']), $needle)
            || str_contains(strtolower($r['nama_kabupaten']), $needle);
    }));
}

// Daftar kabupaten yang punya kandidat (untuk dropdown filter).
$kabOptions = [];
foreach ($kandidat as $r) {
    $kabOptions[$r['kabupaten_id']] = $r['nama_kabupaten'];
}
asort($kabOptions);

require_once 'header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Bersihkan Penyuluh</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">
      Hapus penyuluh yang tidak punya realisasi (tidak muncul di Detail Transaksi) dan penyuluh di luar wilayah CDK.
      Berguna setelah import data seluruh Jawa Timur yang ikut membuat master penyuluh di luar wilayah.
    </p>
  </div>
  <a href="master_penyuluh.php" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Master Penyuluh
  </a>
</div>

<?php if ($msg): ?>
<div class="alert alert-<?= $msgType ?> alert-dismissible fade show mb-4" role="alert">
  <i class="bi bi-<?= $msgType == 'success' ? 'check-circle-fill' : ($msgType == 'danger' ? 'x-circle-fill' : 'exclamation-triangle-fill') ?> me-2"></i><?= $msg ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Ringkasan -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body py-3">
        <div class="text-uppercase" style="font-size:10.5px;letter-spacing:.04em;color:#718096;font-weight:600">Total Penyuluh</div>
        <div style="font-size:24px;font-weight:700;color:#1a202c"><?= number_format($totalPenyuluh, 0, ',', '.') ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body py-3">
        <div class="text-uppercase" style="font-size:10.5px;letter-spacing:.04em;color:#718096;font-weight:600">Tanpa Realisasi</div>
        <div style="font-size:24px;font-weight:700;color:#c53030"><?= number_format($tanpaRealisasi, 0, ',', '.') ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body py-3">
        <div class="text-uppercase" style="font-size:10.5px;letter-spacing:.04em;color:#718096;font-weight:600">Di Luar Wilayah CDK</div>
        <div style="font-size:24px;font-weight:700;color:#b7791f"><?= number_format($luarWilayah, 0, ',', '.') ?></div>
        <div class="text-muted" style="font-size:11px;">
          Wilayah: <?= h(implode(', ', cdk_wilayah_kabupaten())) ?>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Zona luar wilayah -->
<?php if ($luarWilayah > 0): ?>
<div class="card mb-4" style="border-color:#fbd38d;">
  <div class="card-body d-flex flex-wrap align-items-center gap-3">
    <div class="me-auto">
      <div class="fw-semibold" style="font-size:13.5px;color:#92400e;">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>Batasi master ke wilayah CDK saja
      </div>
      <div class="text-muted" style="font-size:12px;">
        <?= number_format($luarWilayah, 0, ',', '.') ?> penyuluh tercatat di kabupaten luar wilayah
        <?= $luarData > 0 ? 'dengan ' . number_format($luarData, 0, ',', '.') . ' baris realisasi' : '' ?>
        <?= $luarTarget > 0 ? ($luarData > 0 ? ' dan ' : 'dengan ') . number_format($luarTarget, 0, ',', '.') . ' baris target' : '' ?>
        . Menghapusnya akan ikut menghapus data realisasi &amp; target terkait.
      </div>
    </div>
    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalPurge">
      <i class="bi bi-trash3 me-1"></i>Hapus Semua di Luar Wilayah
    </button>
  </div>
</div>
<?php endif; ?>

<!-- Filter -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label mb-1" style="font-size:12px">Tampilkan</label>
        <select name="tampil" class="form-select form-select-sm">
          <option value="semua" <?= $tampil === 'semua' ? 'selected' : '' ?>>Semua kandidat</option>
          <option value="tanpa_realisasi" <?= $tampil === 'tanpa_realisasi' ? 'selected' : '' ?>>Tanpa realisasi</option>
          <option value="luar_wilayah" <?= $tampil === 'luar_wilayah' ? 'selected' : '' ?>>Di luar wilayah CDK</option>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label mb-1" style="font-size:12px">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php foreach ($kabOptions as $kabId => $kabNama): ?>
          <option value="<?= (int) $kabId ?>" <?= $kabId === $kab_filter ? 'selected' : '' ?>><?= h($kabNama) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label mb-1" style="font-size:12px">Cari Nama</label>
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Ketik nama penyuluh..." value="<?= h($search) ?>">
      </div>
      <div class="col-md-2">
        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-search me-1"></i>Cari</button>
      </div>
      <div class="col-md-1">
        <a href="bersihkan_penyuluh.php" class="btn btn-outline-secondary btn-sm w-100" title="Reset filter">Reset</a>
      </div>
    </form>
  </div>
</div>

<?php if (!$kandidat): ?>
<div class="card">
  <div class="card-body text-center py-5">
    <i class="bi bi-check-circle-fill text-success" style="font-size:48px;"></i>
    <div class="fw-semibold mt-2" style="font-size:14px;">Semua penyuluh sudah bersih</div>
    <p class="text-muted mb-0" style="font-size:12px;">Tidak ada penyuluh tanpa realisasi maupun di luar wilayah CDK.</p>
  </div>
</div>
<?php else: ?>
<form method="POST" id="formHapus">
  <input type="hidden" name="action" value="delete_selected">
  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <h6 class="mb-0"><i class="bi bi-person-x me-2 text-danger"></i>Daftar Kandidat</h6>
      <span class="badge bg-light text-dark border"><?= count($rows) ?> ditampilkan &bull; <?= count($kandidat) ?> kandidat</span>
    </div>
    <div class="card-body p-0">
      <?php if (!$rows): ?>
      <div class="text-center py-4 text-muted" style="font-size:12.5px;">Tidak ada kandidat yang cocok dengan filter.</div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-clean table-hover mb-0" style="font-size:13px;">
          <thead>
            <tr>
              <th style="width:42px;text-align:center;" class="ps-3">
                <input class="form-check-input" type="checkbox" id="checkAll" title="Pilih semua">
              </th>
              <th>Nama Penyuluh</th>
              <th>Kabupaten</th>
              <th style="text-align:center;">Realisasi</th>
              <th style="text-align:right;">Total NTE</th>
              <th style="text-align:center;">Target</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
              <td style="text-align:center;" class="ps-3">
                <input class="form-check-input pilih-penyuluh" type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>">
              </td>
              <td>
                <div style="font-size:13.5px;font-weight:500"><?= h($r['nama_penyuluh']) ?></div>
                <?php if (!$r['aktif']): ?>
                <span class="badge badge-belum" style="font-size:10px">Nonaktif</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $r['in_wilayah'] ? 'bg-light text-dark border' : 'bg-warning text-dark' ?>" style="font-size:10.5px">
                  <?= h($r['nama_kabupaten']) ?>
                </span>
              </td>
              <td style="text-align:center;" class="tabular-nums">
                <?php if ($r['jml_realisasi'] > 0): ?>
                  <span class="text-muted"><?= number_format($r['jml_realisasi'], 0, ',', '.') ?> baris</span>
                <?php else: ?>
                  <span class="text-danger fw-semibold">0</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;" class="tabular-nums"><?= $r['total_nte'] > 0 ? rupiah($r['total_nte']) : '-' ?></td>
              <td style="text-align:center;" class="tabular-nums"><?= $r['jml_target'] > 0 ? number_format($r['jml_target'], 0, ',', '.') : '-' ?></td>
              <td>
                <?php if (!$r['in_wilayah']): ?>
                  <span class="badge bg-warning text-dark" style="font-size:10.5px">Di luar wilayah CDK</span>
                <?php endif; ?>
                <?php if ($r['jml_realisasi'] === 0): ?>
                  <span class="badge bg-danger" style="font-size:10.5px">Tidak ada realisasi</span>
                <?php endif; ?>
                <?php if ($r['jml_target'] > 0): ?>
                  <span class="badge bg-light text-dark border" style="font-size:10.5px"><?= number_format($r['jml_target'], 0, ',', '.') ?> target ikut dihapus</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
    <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
      <small class="text-muted" style="font-size:11.5px;">
        Hanya penyuluh tanpa realisasi yang bisa dihapus dari pilihan ini. Penyuluh di luar wilayah dengan realisasi gunakan tombol di atas.
      </small>
      <button type="submit" class="btn btn-danger btn-sm" id="btnHapus" disabled
        data-confirm-text="Hapus penyuluh terpilih yang tidak punya realisasi? Tindakan ini tidak dapat dibatalkan.">
        <i class="bi bi-trash3 me-1"></i>Hapus Terpilih (<span id="nSel">0</span>)
      </button>
    </div>
  </div>
</form>
<?php endif; ?>

<!-- Modal konfirmasi purge wilayah -->
<div class="modal fade" id="modalPurge" tabindex="-1" aria-labelledby="modalPurgeLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <h5 class="modal-title" id="modalPurgeLabel"><i class="bi bi-exclamation-triangle-fill text-danger me-2"></i>Hapus di luar wilayah CDK</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <form method="POST">
        <div class="modal-body pt-2">
          <input type="hidden" name="action" value="purge_outside">
          <p style="font-size:13.5px;line-height:1.55;" class="mb-2">
            Akan dihapus <strong><?= number_format($luarWilayah, 0, ',', '.') ?> penyuluh</strong>
            di luar wilayah <?= h(implode(', ', cdk_wilayah_kabupaten())) ?>.
          </p>
          <ul class="mb-3 ps-3" style="font-size:12.5px;line-height:1.6">
            <li><strong><?= number_format($luarData, 0, ',', '.') ?></strong> baris realisasi ikut dihapus</li>
            <li><strong><?= number_format($luarTarget, 0, ',', '.') ?></strong> baris target ikut dihapus</li>
            <li>Master penyuluh wilayah CDK tidak tersentuh</li>
          </ul>
          <div class="alert alert-danger py-2 mb-0" style="font-size:12px;">
            <i class="bi bi-info-circle me-1"></i>Tindakan ini permanen. Pastikan file sumber asli tetap tersimpan bila suatu saat data dibutuhkan.
          </div>
          <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" name="purge_confirm" value="1" id="purgeConfirm" required>
            <label class="form-check-label" for="purgeConfirm" style="font-size:12.5px">
              Saya mengerti dan setuju menghapus data di luar wilayah CDK.
            </label>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger"><i class="bi bi-trash3 me-1"></i>Hapus Permanen</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraJS = <<<JS
<script>
(function () {
  const boxes = Array.from(document.querySelectorAll('.pilih-penyuluh'));
  const checkAll = document.getElementById('checkAll');
  const btn = document.getElementById('btnHapus');
  const counter = document.getElementById('nSel');
  const form = document.getElementById('formHapus');

  function update() {
    const n = boxes.filter(b => b.checked).length;
    if (counter) counter.textContent = n;
    if (btn) btn.disabled = n === 0;
    if (checkAll) checkAll.checked = boxes.length > 0 && n === boxes.length;
  }

  if (checkAll) {
    checkAll.addEventListener('change', function () {
      boxes.forEach(b => { b.checked = checkAll.checked; });
      update();
    });
  }
  boxes.forEach(b => b.addEventListener('change', update));
  update();

  if (form && btn) {
    form.addEventListener('submit', function (e) {
      if (!boxes.some(b => b.checked)) {
        e.preventDefault();
        return;
      }
      if (!confirm(btn.dataset.confirmText || 'Hapus penyuluh terpilih?')) {
        e.preventDefault();
        return;
      }
      btn.disabled = true;
    });
  }
})();
</script>
JS;
require_once 'footer.php';
?>
