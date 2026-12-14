<?php
require_once 'config.php';
$pageTitle = 'Realisasi per KTH';
$db = getDB();

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$kab_filter   = isset($_GET['kab_id']) ? (int) $_GET['kab_id'] : 0;
$search       = trim((string) ($_GET['search'] ?? ''));
$sort         = strtolower(trim((string) ($_GET['sort'] ?? 'nte')));
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 50;
$offset       = ($page - 1) * $perPage;

$allowed_sorts = ['nte', 'transaksi', 'nama'];
if (!in_array($sort, $allowed_sorts, true)) {
    $sort = 'nte';
}

// Data teks bebas (nama KTH) di-escape untuk klausa LIKE.
$search_esc = $db->real_escape_string($search);
$kab_cond   = $kab_filter ? "AND d.kabupaten_id = $kab_filter" : "";
$search_cond = $search !== '' ? "AND d.nama_kelompok LIKE '%$search_esc%'" : '';

// Klausa dasar: hanya transaksi yang punya nama kelompok (KTH).
$where = "WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter
            AND d.nama_kelompok IS NOT NULL
            AND TRIM(d.nama_kelompok) <> ''
            $kab_cond $search_cond";

$orderBy = match ($sort) {
    'nama'      => 'd.nama_kelompok ASC, k.nama_kabupaten ASC',
    'transaksi' => 'jumlah_transaksi DESC, total_nte DESC, d.nama_kelompok ASC',
    default     => 'total_nte DESC, jumlah_transaksi DESC, d.nama_kelompok ASC',
};

// ── Daftar KTH (satu baris per KTH per kabupaten) ────────────────────────────
$dataSql = "
    SELECT d.nama_kelompok, d.kabupaten_id, k.nama_kabupaten,
           COUNT(*) AS jumlah_transaksi,
           COALESCE(SUM(d.nte_kth), 0) AS total_nte,
           COALESCE(SUM(d.jumlah_penjualan), 0) AS total_jumlah,
           COUNT(DISTINCT d.penyuluh_id) AS jumlah_penyuluh,
           COUNT(DISTINCT d.jenis_produk_id) AS jumlah_produk,
           GROUP_CONCAT(DISTINCT p.nama_penyuluh ORDER BY p.nama_penyuluh SEPARATOR ', ') AS daftar_penyuluh
    FROM data_nte d
    JOIN kabupaten k ON k.id = d.kabupaten_id
    LEFT JOIN penyuluh p ON p.id = d.penyuluh_id
    $where
    GROUP BY d.nama_kelompok, d.kabupaten_id, k.nama_kabupaten
    ORDER BY $orderBy
";

@$db->query("SET SESSION group_concat_max_len = 100000");

$countRes = $db->query("SELECT COUNT(*) AS c FROM ($dataSql) t");
$totalRows = $countRes ? (int) $countRes->fetch_assoc()['c'] : 0;
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$kth_rows = [];
$resData = $db->query($dataSql . " LIMIT $perPage OFFSET $offset");
if ($resData) {
    $kth_rows = $resData->fetch_all(MYSQLI_ASSOC);
}

// ── Ringkasan keseluruhan (bukan hanya halaman aktif) ────────────────────────
$summary = $db->query("
    SELECT COUNT(DISTINCT CONCAT(d.nama_kelompok, '|', d.kabupaten_id)) AS jumlah_kth,
           COUNT(*) AS jumlah_transaksi,
           COALESCE(SUM(d.nte_kth), 0) AS total_nte,
           COUNT(DISTINCT d.penyuluh_id) AS jumlah_penyuluh
    FROM data_nte d
    $where
")->fetch_assoc();

$grand_total = (float) ($summary['total_nte'] ?? 0);
$jumlah_kth  = (int) ($summary['jumlah_kth'] ?? 0);
$jumlah_trx  = (int) ($summary['jumlah_transaksi'] ?? 0);

$tahun_list = $db->query("SELECT DISTINCT CAST(tahun AS UNSIGNED) AS tahun FROM data_nte ORDER BY tahun DESC");
$tahun_rows = $tahun_list ? $tahun_list->fetch_all(MYSQLI_ASSOC) : [];
if (!$tahun_rows) {
    $tahun_rows = [['tahun' => $tahun_filter]];
}

$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");

$queryBase = $_GET;
unset($queryBase['page']);
function kth_page_url(int $targetPage, array $queryBase): string {
    $query = $queryBase;
    $query['page'] = $targetPage;
    return 'laporan_kth.php?' . http_build_query($query);
}

require_once 'header.php';
?>

<!-- Filter -->
<div class="card mb-4">
  <div class="card-body py-2">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-md-2">
        <label class="form-label mb-1" style="font-size:12px">Tahun</label>
        <select name="tahun" class="form-select form-select-sm">
          <?php foreach ($tahun_rows as $ty): ?>
          <option value="<?= (int) $ty['tahun'] ?>" <?= (int) $ty['tahun'] === $tahun_filter ? 'selected' : '' ?>><?= (int) $ty['tahun'] ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label mb-1" style="font-size:12px">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php $kabupaten_list->data_seek(0); while ($k = $kabupaten_list->fetch_assoc()): ?>
          <option value="<?= (int) $k['id'] ?>" <?= (int) $k['id'] === $kab_filter ? 'selected' : '' ?>><?= h($k['nama_kabupaten']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label mb-1" style="font-size:12px">Cari KTH</label>
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Ketik nama kelompok tani..." value="<?= h($search) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label mb-1" style="font-size:12px">Urutkan</label>
        <select name="sort" class="form-select form-select-sm">
          <option value="nte" <?= $sort === 'nte' ? 'selected' : '' ?>>NTE terbesar</option>
          <option value="transaksi" <?= $sort === 'transaksi' ? 'selected' : '' ?>>Transaksi terbanyak</option>
          <option value="nama" <?= $sort === 'nama' ? 'selected' : '' ?>>Nama KTH (A-Z)</option>
        </select>
      </div>
      <div class="col-md-1">
        <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-search me-1"></i>Filter</button>
      </div>
      <div class="col-md-1">
        <a href="laporan_kth.php?tahun=<?= $tahun_filter ?>" class="btn btn-outline-secondary btn-sm w-100" title="Reset filter">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Ringkasan -->
<div class="row g-3 mb-3">
  <div class="col-md-6 col-xl-3">
    <div class="agg-card">
      <div class="agg-head">
        <p class="agg-title">Jumlah KTH</p>
        <span class="agg-icon"><i class="bi bi-people-fill"></i></span>
      </div>
      <p class="agg-value"><?= number_format($jumlah_kth, 0, ',', '.') ?></p>
      <div class="agg-note">Kelompok tani hutan dengan transaksi</div>
    </div>
  </div>
  <div class="col-md-6 col-xl-3">
    <div class="agg-card">
      <div class="agg-head">
        <p class="agg-title">Jumlah Transaksi</p>
        <span class="agg-icon"><i class="bi bi-receipt"></i></span>
      </div>
      <p class="agg-value"><?= number_format($jumlah_trx, 0, ',', '.') ?></p>
      <div class="agg-note">Total baris transaksi KTH</div>
    </div>
  </div>
  <div class="col-md-6 col-xl-3">
    <div class="agg-card">
      <div class="agg-head">
        <p class="agg-title">Total NTE</p>
        <span class="agg-icon"><i class="bi bi-currency-dollar"></i></span>
      </div>
      <p class="agg-value currency">Rp <?= format_tanpa_pembulatan($grand_total, 2) ?></p>
      <div class="agg-note">Akumulasi nilai transaksi KTH</div>
    </div>
  </div>
  <div class="col-md-6 col-xl-3">
    <div class="agg-card">
      <div class="agg-head">
        <p class="agg-title">Rata-rata per KTH</p>
        <span class="agg-icon"><i class="bi bi-graph-up"></i></span>
      </div>
      <p class="agg-value currency">Rp <?= format_tanpa_pembulatan($jumlah_kth > 0 ? $grand_total / $jumlah_kth : 0, 2) ?></p>
      <div class="agg-note">Total NTE &divide; jumlah KTH</div>
    </div>
  </div>
</div>

<!-- Tabel -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h6><i class="bi bi-people-fill me-2 text-success"></i>Realisasi per KTH - <?= $tahun_filter ?></h6>
    <span class="badge bg-light text-dark border"><?= number_format($totalRows, 0, ',', '.') ?> KTH</span>
  </div>
  <div class="card-body p-0">
    <?php if (!$kth_rows): ?>
    <div class="text-center py-5">
      <i class="bi bi-inbox text-muted" style="font-size:40px;"></i>
      <div class="fw-semibold mt-2" style="font-size:13.5px;">Belum ada data KTH</div>
      <p class="text-muted mb-0" style="font-size:12px;">Tidak ada transaksi dengan nama kelompok pada filter ini.</p>
    </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-clean table-hover mb-0">
        <thead>
          <tr>
            <th class="ps-3" style="width:50px">#</th>
            <th>Nama KTH</th>
            <th>Kabupaten</th>
            <th style="text-align:center">Penyuluh</th>
            <th style="text-align:center">Transaksi</th>
            <th style="text-align:center">Produk</th>
            <th style="text-align:right">Total NTE</th>
            <th style="min-width:130px">Kontribusi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($kth_rows as $i => $r):
            $nte = (float) $r['total_nte'];
            $pct = $grand_total > 0 ? ($nte / $grand_total * 100) : 0;
            $barWidth = $pct > 100 ? 100 : ($pct > 0 && $pct < 1 ? 1 : $pct);
            $rowNo = $offset + $i + 1;
            $trxUrl = 'transaksi.php?' . http_build_query([
                'kab_id'   => (int) $r['kabupaten_id'],
                'kelompok' => $r['nama_kelompok'],
            ]);
          ?>
          <tr>
            <td class="ps-3 text-muted" style="font-size:12px"><?= $rowNo ?></td>
            <td>
              <a href="<?= h($trxUrl) ?>" class="fw-semibold text-decoration-none" style="color:#2d3748" title="Lihat detail transaksi KTH ini">
                <?= h($r['nama_kelompok']) ?>
              </a>
            </td>
            <td><span class="badge bg-light text-dark border" style="font-size:10.5px"><?= h($r['nama_kabupaten']) ?></span></td>
            <td style="text-align:center;">
              <span class="badge" style="background:#ebf8ff;color:#2b6cb0;font-size:11px"
                title="<?= h($r['daftar_penyuluh'] ?? '-') ?>"><?= (int) $r['jumlah_penyuluh'] ?></span>
            </td>
            <td style="text-align:center;font-size:12.5px" class="tabular-nums"><?= number_format((int) $r['jumlah_transaksi'], 0, ',', '.') ?></td>
            <td style="text-align:center;font-size:12.5px" class="tabular-nums"><?= number_format((int) $r['jumlah_produk'], 0, ',', '.') ?></td>
            <td style="text-align:right;font-size:12.5px;font-weight:600" class="tabular-nums"><?= rupiah($nte) ?></td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <div class="flex-grow-1 bg-light rounded" style="height:6px;min-width:60px">
                  <div class="rounded" style="height:6px;width:<?= format_tanpa_pembulatan($barWidth, 1) ?>%;background:#2f855a"></div>
                </div>
                <span class="text-muted tabular-nums" style="font-size:11px;min-width:42px;text-align:right"><?= persen_tanpa_pembulatan($pct, 1) ?></span>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
    <small class="text-muted" style="font-size:11.5px;">
      Menampilkan <?= number_format($offset + 1, 0, ',', '.') ?>&ndash;<?= number_format(min($offset + $perPage, $totalRows), 0, ',', '.') ?>
      dari <?= number_format($totalRows, 0, ',', '.') ?> KTH
    </small>
    <nav aria-label="Navigasi halaman KTH">
      <ul class="pagination pagination-sm mb-0">
        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= h(kth_page_url($page - 1, $queryBase)) ?>" aria-label="Sebelumnya">&laquo;</a>
        </li>
        <?php
        $startPage = max(1, $page - 2);
        $endPage = min($totalPages, $page + 2);
        for ($p = $startPage; $p <= $endPage; $p++):
        ?>
        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
          <a class="page-link" href="<?= h(kth_page_url($p, $queryBase)) ?>"><?= $p ?></a>
        </li>
        <?php endfor; ?>
        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
          <a class="page-link" href="<?= h(kth_page_url($page + 1, $queryBase)) ?>" aria-label="Berikutnya">&raquo;</a>
        </li>
      </ul>
    </nav>
  </div>
  <?php endif; ?>
</div>

<?php require_once 'footer.php'; ?>
