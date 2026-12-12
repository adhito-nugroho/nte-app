<?php
require_once 'config.php';
$db = getDB();

ensure_target_kabupaten_table();

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$kab_filter   = isset($_GET['kab_id']) ? (int) $_GET['kab_id'] : 0;
$kat_filter   = isset($_GET['kat_id']) ? (int) $_GET['kat_id'] : 0;
// mode: 'kabupaten' = target resmi per kab (target_kabupaten), 'penyuluh' = target per penyuluh (target_nte)
$mode = (($_GET['mode'] ?? 'kabupaten') === 'penyuluh') ? 'penyuluh' : 'kabupaten';
$pageTitle = $mode === 'penyuluh' ? 'Capaian vs Target Penyuluh' : 'Capaian vs Target Kabupaten';

// ─── Daftar filter ────────────────────────────────────────────────────────────
$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$kab_rows       = $kabupaten_list ? $kabupaten_list->fetch_all(MYSQLI_ASSOC) : [];

$kat_list = $db->query("SELECT id, nama_kategori FROM kategori_produk ORDER BY nama_kategori");
$kat_rows = $kat_list ? $kat_list->fetch_all(MYSQLI_ASSOC) : [];

$tahun_list = $db->query("
    SELECT DISTINCT y FROM (
        SELECT DISTINCT CAST(tahun AS UNSIGNED) y FROM data_nte
        UNION
        SELECT DISTINCT tahun y FROM target_nte
        UNION
        SELECT DISTINCT tahun y FROM target_kabupaten
    ) t ORDER BY y DESC
");
$tahun_rows = $tahun_list ? $tahun_list->fetch_all(MYSQLI_ASSOC) : [];

// ─── WHERE conditions ─────────────────────────────────────────────────────────
$kab_cond_d = $kab_filter ? "AND d.kabupaten_id = $kab_filter" : "";
$kab_cond_p = $kab_filter ? "AND p.kabupaten_id = $kab_filter" : "";
$kat_cond_d = $kat_filter ? "AND COALESCE(jp.kategori_id, d.kategori_id) = $kat_filter" : "";
$kat_cond_t = $kat_filter ? "AND COALESCE(jp2.kategori_id, 0) = $kat_filter" : "";

// ─── Semua kabupaten dengan target & capaian ────────────────────────────────
// Gabung data_nte (capaian) + target_nte (target) per kabupaten per komoditas.
// Komoditas (jenis_produk) dijadikan baris; kabupaten dijadikan kolom.

// Daftar kabupaten yang punya target atau capaian di tahun ini
$kab_active_q = $db->query("
    SELECT DISTINCT k.id, k.nama_kabupaten
    FROM kabupaten k
    WHERE k.id IN (
        SELECT DISTINCT p.kabupaten_id FROM target_nte t
        JOIN penyuluh p ON t.penyuluh_id = p.id
        WHERE t.tahun = $tahun_filter
        UNION
        SELECT DISTINCT d.kabupaten_id FROM data_nte d
        WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter
    )
    " . ($kab_filter ? "AND k.id = $kab_filter" : "") . "
    ORDER BY k.nama_kabupaten
");
$kab_active = $kab_active_q ? $kab_active_q->fetch_all(MYSQLI_ASSOC) : [];

// ─── Realisasi (capaian) per kabupaten per jenis produk ──────────────────────
$real_q = $db->query("
    SELECT
        k.id  AS kab_id,
        k.nama_kabupaten,
        COALESCE(jp.id, 0) AS produk_id,
        COALESCE(jp.nama_produk, kp2.nama_kategori, 'Lainnya') AS nama_produk,
        COALESCE(jp.kategori_id, d.kategori_id) AS produk_kat_id,
        kp2.nama_kategori,
        SUM(d.nte_kth) AS realisasi
    FROM data_nte d
    JOIN kabupaten k ON d.kabupaten_id = k.id
    LEFT JOIN jenis_produk jp ON d.jenis_produk_id = jp.id
    LEFT JOIN kategori_produk kp2 ON COALESCE(jp.kategori_id, d.kategori_id) = kp2.id
    WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter
      $kab_cond_d $kat_cond_d
    GROUP BY k.id, k.nama_kabupaten, jp.id, jp.nama_produk, COALESCE(jp.kategori_id, d.kategori_id), kp2.nama_kategori
");

// ─── Target per kabupaten per jenis produk ───────────────────────────────────
if ($mode === 'kabupaten') {
    // Mode target resmi kabupaten: baca dari target_kabupaten
    // Komoditas dicocokkan ke realisasi lewat nama (case-insensitive)
    $kab_cond_tk = $kab_filter ? "AND tk.kabupaten_id = $kab_filter" : "";
    $target_q = $db->query("
        SELECT
            tk.kabupaten_id AS kab_id,
            k.nama_kabupaten,
            0 AS produk_id,
            tk.komoditas AS nama_produk,
            NULL AS produk_kat_id,
            NULL AS nama_kategori,
            tk.target_nte AS target
        FROM target_kabupaten tk
        JOIN kabupaten k ON tk.kabupaten_id = k.id
        WHERE tk.tahun = $tahun_filter
          $kab_cond_tk
        ORDER BY tk.urutan, tk.komoditas
    ");
} else {
    // Mode target penyuluh: baca dari target_nte (perilaku lama)
    $target_q = $db->query("
        SELECT
            k.id  AS kab_id,
            k.nama_kabupaten,
            COALESCE(jp2.id, 0) AS produk_id,
            COALESCE(jp2.nama_produk, 'Semua Produk') AS nama_produk,
            jp2.kategori_id AS produk_kat_id,
            kp2.nama_kategori,
            SUM(t.target_nte) AS target
        FROM target_nte t
        JOIN penyuluh p ON t.penyuluh_id = p.id
        JOIN kabupaten k ON p.kabupaten_id = k.id
        LEFT JOIN jenis_produk jp2 ON t.jenis_produk_id = jp2.id
        LEFT JOIN kategori_produk kp2 ON jp2.kategori_id = kp2.id
        WHERE t.tahun = $tahun_filter
          $kab_cond_p $kat_cond_t
        GROUP BY k.id, k.nama_kabupaten, jp2.id, jp2.nama_produk, jp2.kategori_id, kp2.nama_kategori
    ");
}

// ─── Susun data ke matrix [produk][kab] ──────────────────────────────────────
$realisasi_matrix = []; // [produk_key][kab_id] = nilai
$target_matrix    = [];
$produk_map       = []; // produk_key => nama_produk
$produk_kat_map   = []; // produk_key => nama_kategori

// Kelompokkan nama produk target maupun realisasi ke satu komoditas baku.
// Tujuannya agar baris target (mis. "Tanaman Pangan Hasil Agroforestry")
// menyatu dengan baris realisasi (mis. "tanaman pangan") dalam satu baris.
function canonical_komoditas(?string $nama, ?int $kategori_id = null): array {
    $raw = trim((string) $nama);
    $n = mb_strtolower(preg_replace('/\s+/u', ' ', $raw));

    $labels = [
        'log'                         => 'Log',
        'hijauan makanan ternak'      => 'Hijauan Makanan Ternak',
        'agroforestry tanaman pangan' => 'Agroforestry Tanaman Pangan',
        'kerajinan bambu'             => 'Kerajinan Bambu',
        'pembibitan'                  => 'Pembibitan',
        'baglog jamur'                => 'Baglog Jamur',
        'jamur segar'                 => 'Jamur Segar',
        'ternak'                      => 'Ternak',
        'tanaman hias'                => 'Tanaman Hias',
        'pupuk organik'               => 'Pupuk Organik',
        'buah'                        => 'Buah',
        'wisata alam'                 => 'Wisata Alam',
        'madu'                        => 'Madu',
        'padi'                        => 'Padi',
        'nira'                        => 'Nira',
        'olahan siwalan'              => 'Olahan Siwalan',
    ];

    // Urutan penting: aturan yang lebih spesifik didahulukan
    // (mis. "baglog" sebelum "jamur", "hijauan" sebelum "ternak").
    $rules = [
        ['baglog', 'baglog jamur'],
        ['jamur', 'jamur segar'],
        ['hijauan', 'hijauan makanan ternak'],
        ['hmt', 'hijauan makanan ternak'],
        ['agroforestry', 'agroforestry tanaman pangan'],
        ['tanaman pangan', 'agroforestry tanaman pangan'],
        ['jagung', 'agroforestry tanaman pangan'],
        ['padi', 'padi'],
        ['pembibitan', 'pembibitan'],
        ['bibit', 'pembibitan'],
        ['mangrove', 'pembibitan'],
        ['nira', 'nira'],
        ['gula', 'olahan siwalan'],
        ['siwalan', 'nira'],
        ['madu', 'madu'],
        ['lebah', 'madu'],
        ['ternak', 'ternak'],
        ['kambing', 'ternak'],
        ['sapi', 'ternak'],
        ['pupuk', 'pupuk organik'],
        ['kandang', 'pupuk organik'],
        ['buah', 'buah'],
        ['biji', 'buah'],
        ['wisata', 'wisata alam'],
        ['tiket', 'wisata alam'],
        ['jasa lainnya', 'wisata alam'],
        ['tanaman hias', 'tanaman hias'],
        ['hias', 'tanaman hias'],
        ['bambu', 'kerajinan bambu'],
        ['rotan', 'kerajinan bambu'],
        ['nipah', 'kerajinan bambu'],
        ['sagu', 'kerajinan bambu'],
        ['aren', 'nira'],
        ['kayu', 'log'],
        ['jati', 'log'],
        ['joglo', 'log'],
        ['meja', 'log'],
        ['lemari', 'log'],
        ['pintu', 'log'],
    ];

    foreach ($rules as [$needle, $key]) {
        if ($n !== '' && str_contains($n, $needle)) {
            return [$key, $labels[$key], true];
        }
    }

    // Cadangan: cocokkan lewat kategori produk.
    $byKat = [
        2 => 'tanaman hias', 3 => 'log', 4 => 'hijauan makanan ternak', 5 => 'ternak',
        7 => 'agroforestry tanaman pangan', 8 => 'buah', 9 => 'kerajinan bambu',
        10 => 'kerajinan bambu', 11 => 'jamur segar', 12 => 'nira', 13 => 'wisata alam',
        15 => 'madu', 17 => 'pupuk organik', 21 => 'log', 25 => 'ternak', 26 => 'nira',
        27 => 'hijauan makanan ternak', 28 => 'pembibitan', 29 => 'padi',
    ];
    if ($kategori_id && isset($byKat[$kategori_id])) {
        $key = $byKat[$kategori_id];
        return [$key, $labels[$key], true];
    }

    return [$n !== '' ? $n : 'lainnya', $raw !== '' ? $raw : 'Lainnya', false];
}

if ($real_q) {
    while ($r = $real_q->fetch_assoc()) {
        [$pk, $label, $standard] = canonical_komoditas($r['nama_produk'], isset($r['produk_kat_id']) ? (int) $r['produk_kat_id'] : null);
        $kid = (int) $r['kab_id'];
        $realisasi_matrix[$pk][$kid] = ($realisasi_matrix[$pk][$kid] ?? 0) + (float) $r['realisasi'];
        if (!isset($produk_map[$pk])) {
            $produk_map[$pk] = $label;
            $produk_kat_map[$pk] = $standard ? '' : ($r['nama_kategori'] ?? '');
        }
    }
}

if ($target_q) {
    while ($r = $target_q->fetch_assoc()) {
        [$pk, $label, $standard] = canonical_komoditas($r['nama_produk'], isset($r['produk_kat_id']) ? (int) $r['produk_kat_id'] : null);
        $kid = (int) $r['kab_id'];
        $target_matrix[$pk][$kid] = ($target_matrix[$pk][$kid] ?? 0) + (float) $r['target'];
        if (!isset($produk_map[$pk])) {
            $produk_map[$pk] = $label;
            $produk_kat_map[$pk] = $standard ? '' : ($r['nama_kategori'] ?? '');
        }
    }
}

// Sort produk berdasarkan nama
ksort($produk_map);

// ─── Grand Total per kabupaten ────────────────────────────────────────────────
$grand_real = [];
$grand_tgt  = [];
foreach ($kab_active as $kab) {
    $kid = (int)$kab['id'];
    $grand_real[$kid] = 0;
    $grand_tgt[$kid]  = 0;
}
foreach ($produk_map as $pk => $pnama) {
    foreach ($kab_active as $kab) {
        $kid = (int)$kab['id'];
        $grand_real[$kid] += $realisasi_matrix[$pk][$kid] ?? 0;
        $grand_tgt[$kid]  += $target_matrix[$pk][$kid] ?? 0;
    }
}

// ─── Summary cards ───────────────────────────────────────────────────────────
$total_target   = array_sum($grand_tgt);
$total_realisasi = array_sum($grand_real);
$pct_total = $total_target > 0 ? ($total_realisasi / $total_target) * 100 : 0;
$total_kab_punya_target = count(array_filter($grand_tgt, fn($v) => $v > 0));

// ─── Data untuk chart capaian vs target per kabupaten ────────────────────────
$chart_kab_labels  = [];
$chart_kab_target  = [];
$chart_kab_real    = [];
foreach ($kab_active as $kab) {
    $kid = (int)$kab['id'];
    $chart_kab_labels[] = $kab['nama_kabupaten'];
    $chart_kab_target[] = round(($grand_tgt[$kid] ?? 0) / 1e6, 2);  // dalam juta
    $chart_kab_real[]   = round(($grand_real[$kid] ?? 0) / 1e6, 2);
}

// ─── Data untuk chart capaian per komoditas — diurutkan, top 10 + "Lainnya" ───
// Kumpulkan dulu semua komoditas beserta total gabungan (target + capaian).
$chart_kom_raw = [];
foreach ($produk_map as $pk => $pnama) {
    $r_sum = array_sum($realisasi_matrix[$pk] ?? []);
    $t_sum = array_sum($target_matrix[$pk] ?? []);
    if ($r_sum <= 0 && $t_sum <= 0) continue;   // sembunyikan yang nol
    $chart_kom_raw[] = [
        'label'  => $pnama,
        'target' => $t_sum,
        'real'   => $r_sum,
        'total'  => $t_sum + $r_sum,             // kunci urutan
    ];
}
// Urutkan terbesar dulu (berdasar total target+capaian)
usort($chart_kom_raw, fn($a, $b) => $b['total'] <=> $a['total']);

// Ambil Top 10; sisanya masuk "Lainnya"
$CHART_KOM_TOP = 10;
$chart_kom_labels = [];
$chart_kom_target = [];
$chart_kom_real   = [];
if (count($chart_kom_raw) <= $CHART_KOM_TOP) {
    foreach ($chart_kom_raw as $item) {
        $chart_kom_labels[] = $item['label'];
        $chart_kom_target[] = round($item['target'] / 1e6, 2);
        $chart_kom_real[]   = round($item['real']   / 1e6, 2);
    }
    $chart_kom_has_more = false;
} else {
    $top  = array_slice($chart_kom_raw, 0, $CHART_KOM_TOP);
    $rest = array_slice($chart_kom_raw, $CHART_KOM_TOP);
    foreach ($top as $item) {
        $chart_kom_labels[] = $item['label'];
        $chart_kom_target[] = round($item['target'] / 1e6, 2);
        $chart_kom_real[]   = round($item['real']   / 1e6, 2);
    }
    $lain_tgt = array_sum(array_column($rest, 'target'));
    $lain_rl  = array_sum(array_column($rest, 'real'));
    $chart_kom_labels[] = 'Lainnya (' . count($rest) . ' komoditas)';
    $chart_kom_target[] = round($lain_tgt / 1e6, 2);
    $chart_kom_real[]   = round($lain_rl  / 1e6, 2);
    $chart_kom_has_more = true;
}
// Data "semua" untuk tombol Tampilkan Semua
$chart_kom_all_labels = [];
$chart_kom_all_target = [];
$chart_kom_all_real   = [];
foreach ($chart_kom_raw as $item) {
    $chart_kom_all_labels[] = $item['label'];
    $chart_kom_all_target[] = round($item['target'] / 1e6, 2);
    $chart_kom_all_real[]   = round($item['real']   / 1e6, 2);
}

// ─── Data per penyuluh (khusus mode penyuluh) ────────────────────────────────
$penyuluh_rows = [];
$penyuluh_komoditas = [];
$chart_p_labels = [];
$chart_p_target = [];
$chart_p_real   = [];
$penyuluh_punya_target = 0;
$penyuluh_punya_realisasi = 0;
$total_penyuluh_tampil = 0;

if ($mode === 'penyuluh') {
    $kat_cond_tgt = '';
    $kat_cond_rl  = '';
    if ($kat_filter) {
        $kat_cond_tgt = "AND COALESCE(jp.kategori_id, 0) = $kat_filter";
        $kat_cond_rl  = "AND COALESCE(jp.kategori_id, d.kategori_id) = $kat_filter";
    }

    $p_q = $db->query("
        SELECT
            p.id,
            p.nama_penyuluh,
            p.aktif,
            k.nama_kabupaten,
            COALESCE(tg.target, 0) AS target,
            COALESCE(rl.realisasi, 0) AS realisasi,
            COALESCE(rl.trx, 0) AS trx
        FROM penyuluh p
        JOIN kabupaten k ON k.id = p.kabupaten_id
        LEFT JOIN (
            SELECT t.penyuluh_id, SUM(t.target_nte) AS target
            FROM target_nte t
            LEFT JOIN jenis_produk jp ON t.jenis_produk_id = jp.id
            WHERE t.tahun = $tahun_filter
              $kat_cond_tgt
            GROUP BY t.penyuluh_id
        ) tg ON tg.penyuluh_id = p.id
        LEFT JOIN (
            SELECT d.penyuluh_id, SUM(d.nte_kth) AS realisasi, COUNT(*) AS trx
            FROM data_nte d
            LEFT JOIN jenis_produk jp ON d.jenis_produk_id = jp.id
            WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter
              $kat_cond_rl
            GROUP BY d.penyuluh_id
        ) rl ON rl.penyuluh_id = p.id
        WHERE p.aktif = 1
          $kab_cond_p
          AND (COALESCE(tg.target, 0) > 0 OR COALESCE(rl.realisasi, 0) > 0)
        ORDER BY realisasi DESC, target DESC, p.nama_penyuluh
    ");
    $penyuluh_rows = $p_q ? $p_q->fetch_all(MYSQLI_ASSOC) : [];
    $total_penyuluh_tampil = count($penyuluh_rows);
    foreach ($penyuluh_rows as $pr) {
        if ((float) $pr['target'] > 0) {
            $penyuluh_punya_target++;
        }
        if ((float) $pr['realisasi'] > 0) {
            $penyuluh_punya_realisasi++;
        }
    }

    // Chart: top 12 penyuluh by max(target, realisasi)
    $chart_p_src = $penyuluh_rows;
    usort($chart_p_src, function ($a, $b) {
        $ma = max((float) $a['target'], (float) $a['realisasi']);
        $mb = max((float) $b['target'], (float) $b['realisasi']);
        return $mb <=> $ma;
    });
    $chart_p_src = array_slice($chart_p_src, 0, 12);
    foreach ($chart_p_src as $pr) {
        $nama = $pr['nama_penyuluh'];
        if (mb_strlen($nama) > 22) {
            $nama = mb_substr($nama, 0, 20) . '…';
        }
        $chart_p_labels[] = $nama;
        $chart_p_target[] = round(((float) $pr['target']) / 1e6, 2);
        $chart_p_real[]   = round(((float) $pr['realisasi']) / 1e6, 2);
    }

    // Detail capaian per penyuluh per komoditas (canonical)
    $pt_q = $db->query("
        SELECT
            t.penyuluh_id,
            COALESCE(jp.nama_produk, 'Semua Produk') AS nama_produk,
            jp.kategori_id AS produk_kat_id,
            SUM(t.target_nte) AS target
        FROM target_nte t
        JOIN penyuluh p ON t.penyuluh_id = p.id
        LEFT JOIN jenis_produk jp ON t.jenis_produk_id = jp.id
        WHERE t.tahun = $tahun_filter
          $kab_cond_p $kat_cond_tgt
        GROUP BY t.penyuluh_id, jp.id, jp.nama_produk, jp.kategori_id
    ");
    if ($pt_q) {
        while ($r = $pt_q->fetch_assoc()) {
            $pid = (int) $r['penyuluh_id'];
            [$pk, $label] = canonical_komoditas($r['nama_produk'], isset($r['produk_kat_id']) ? (int) $r['produk_kat_id'] : null);
            if (!isset($penyuluh_komoditas[$pid][$pk])) {
                $penyuluh_komoditas[$pid][$pk] = ['nama' => $label, 'target' => 0.0, 'realisasi' => 0.0];
            }
            $penyuluh_komoditas[$pid][$pk]['target'] += (float) $r['target'];
        }
    }
    $pr_q = $db->query("
        SELECT
            d.penyuluh_id,
            COALESCE(jp.nama_produk, kp.nama_kategori, 'Lainnya') AS nama_produk,
            COALESCE(jp.kategori_id, d.kategori_id) AS produk_kat_id,
            SUM(d.nte_kth) AS realisasi
        FROM data_nte d
        JOIN penyuluh p ON d.penyuluh_id = p.id
        LEFT JOIN jenis_produk jp ON d.jenis_produk_id = jp.id
        LEFT JOIN kategori_produk kp ON COALESCE(jp.kategori_id, d.kategori_id) = kp.id
        WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter
          $kab_cond_p $kat_cond_rl
        GROUP BY d.penyuluh_id, jp.id, jp.nama_produk, COALESCE(jp.kategori_id, d.kategori_id), kp.nama_kategori
    ");
    if ($pr_q) {
        while ($r = $pr_q->fetch_assoc()) {
            $pid = (int) $r['penyuluh_id'];
            [$pk, $label] = canonical_komoditas($r['nama_produk'], isset($r['produk_kat_id']) ? (int) $r['produk_kat_id'] : null);
            if (!isset($penyuluh_komoditas[$pid][$pk])) {
                $penyuluh_komoditas[$pid][$pk] = ['nama' => $label, 'target' => 0.0, 'realisasi' => 0.0];
            }
            $penyuluh_komoditas[$pid][$pk]['realisasi'] += (float) $r['realisasi'];
        }
    }
    // Urutkan komoditas tiap penyuluh: yang punya target dulu, lalu nama
    foreach ($penyuluh_komoditas as $pid => &$komList) {
        uasort($komList, function ($a, $b) {
            $ta = (float) $a['target'] > 0 ? 0 : 1;
            $tb = (float) $b['target'] > 0 ? 0 : 1;
            if ($ta !== $tb) return $ta <=> $tb;
            return strcasecmp($a['nama'], $b['nama']);
        });
    }
    unset($komList);
}

// ─── Konstanta threshold capaian ─────────────────────────────────────────────
// Ubah nilai di sini untuk menyesuaikan aturan warna di seluruh halaman.
const PCT_HIJAU  = 90;   // ≥ nilai ini → hijau (tercapai)
const PCT_KUNING = 50;   // ≥ nilai ini → kuning (perlu perhatian)
                          // < PCT_KUNING → merah (jauh di bawah target)

// ─── Formatter Rupiah terpusat ────────────────────────────────────────────────
// $plain=false  → kembalikan HTML (untuk tabel; nol = '<span class="text-muted">–</span>')
// $plain=true   → kembalikan teks biasa (untuk Grand Total row, tooltip, dll.)
function fmt_rp(float $v, bool $plain = false): string {
    if ($v == 0) return $plain ? '–' : '<span class="text-muted">–</span>';
    $abs = abs($v);
    if ($abs >= 1_000_000_000) $str = 'Rp ' . number_format($abs / 1_000_000_000, 2, ',', '.') . ' M';
    elseif ($abs >= 1_000_000) $str = 'Rp ' . number_format($abs / 1_000_000,     1, ',', '.') . ' Jt';
    else                        $str = 'Rp ' . number_format($abs,                  0, ',', '.');
    if ($v < 0) $str = '-' . $str;
    return $plain ? $str : htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

// Formatter selisih dengan tanda + / – dan warna merah/hijau.
function fmt_selisih(float $sls, bool $has_data): string {
    if (!$has_data) return '<span class="text-muted">–</span>';
    if ($sls == 0)  return '<span style="color:#718096">Rp 0</span>';
    $abs = abs($sls);
    if ($abs >= 1_000_000_000) $str = 'Rp ' . number_format($abs / 1_000_000_000, 2, ',', '.') . ' M';
    elseif ($abs >= 1_000_000) $str = 'Rp ' . number_format($abs / 1_000_000,     1, ',', '.') . ' Jt';
    else                        $str = 'Rp ' . number_format($abs,                  0, ',', '.');
    if ($sls > 0) return '<span style="color:#1e6f5c;font-weight:600">+' . $str . '</span>';
    return '<span style="color:#dc3545;font-weight:600">-' . $str . '</span>';
}

// Warna Bootstrap badge untuk persentase.
function pct_color(float $pct): string {
    if ($pct >= PCT_HIJAU)  return 'success';
    if ($pct >= PCT_KUNING) return 'warning';
    return 'danger';
}

// Warna hex untuk progress bar.
function pct_bar_color(float $pct): string {
    if ($pct >= PCT_HIJAU)  return '#1e6f5c';
    if ($pct >= PCT_KUNING) return '#ffc107';
    return '#dc3545';
}

// Badge persentase terpusat — menangani kasus tanpa target.
// Kembalikan HTML siap render.
function render_pct_badge(float $real, float $tgt): string {
    if ($tgt == 0 && $real == 0) {
        return '<span class="text-muted" style="font-size:11px">–</span>';
    }
    if ($tgt == 0 && $real > 0) {
        return '<span class="badge" style="background:#e2e8f0;color:#4a5568;font-size:10px;padding:2px 6px;font-weight:600">Tanpa target</span>';
    }
    $pct = ($real / $tgt) * 100;
    $pc  = pct_color($pct);
    $pp  = min(100, $pct);
    return '<div style="display:flex;flex-direction:column;align-items:center;gap:3px">'
        . '<span class="badge bg-' . $pc . '" style="font-size:10px;padding:2px 5px">'
        . number_format($pct, 1, ',', '.') . '%'
        . '</span>'
        . '<div class="progress" style="width:52px;height:4px;border-radius:2px">'
        . '<div class="progress-bar bg-' . $pc . '" style="width:' . $pp . '%"></div>'
        . '</div></div>';
}

// ─── Export Excel ──────────────────────────────────────────────────────────────
if (($_GET['export'] ?? '') === 'excel') {
    if (!class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
        die('<div class="alert alert-warning m-4">PhpSpreadsheet tidak terinstall. Jalankan: <code>composer require phpoffice/phpspreadsheet</code></div>');
    }

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    // ── Styles helper ──────────────────────────────────────────────────────────
    $styleHeader = [
        'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 11],
        'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF1E6F5C']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                        'wrapText'   => true],
        'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                         'color'       => ['argb' => 'FF175A4A']]],
    ];
    $styleSubHeader = [
        'font'      => ['bold' => true, 'color' => ['argb' => 'FF4A5568'], 'size' => 10],
        'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFF8FAFC']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
        'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                         'color'       => ['argb' => 'FFE2E8F0']]],
    ];
    $styleTotalRow = [
        'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF'], 'size' => 10],
        'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FF175A4A']],
        'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
        'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                         'color'       => ['argb' => 'FF1E6F5C']]],
    ];
    $styleBorderThin = [
        'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                       'color'       => ['argb' => 'FFE2E8F0']]],
    ];
    $fmtRupiah = '#,##0';

    // Judul & filter (dipakai semua mode)
    $judul = 'Laporan Capaian vs Target NTE — ' . ($mode === 'penyuluh' ? 'Target Penyuluh' : 'Target Kabupaten') . ' — Tahun ' . $tahun_filter;
    $filterInfo = 'Periode: Tahun ' . $tahun_filter;
    if ($kab_filter) {
        $knm = '';
        foreach ($kab_rows as $kr) { if ((int)$kr['id'] === $kab_filter) { $knm = $kr['nama_kabupaten']; break; } }
        $filterInfo .= ' | Kabupaten: ' . $knm;
    }
    if ($kat_filter) {
        $ktnm = '';
        foreach ($kat_rows as $kr) { if ((int)$kr['id'] === $kat_filter) { $ktnm = $kr['nama_kategori']; break; } }
        $filterInfo .= ' | Kategori: ' . $ktnm;
    }
    $filterInfo .= ' | Dicetak: ' . date('d/m/Y H:i');

    $styleHeaderBlue = $styleHeader;
    $styleHeaderBlue['fill']['startColor']['argb'] = 'FF2B6CB0';
    $styleHeaderBlue['borders']['allBorders']['color']['argb'] = 'FF1A4F8A';
    $styleTotalBlue = $styleTotalRow;
    $styleTotalBlue['fill']['startColor']['argb'] = 'FF1A4F8A';
    $styleTotalBlue['borders']['allBorders']['color']['argb'] = 'FF2B6CB0';

    if ($mode === 'penyuluh') {
        // ── Mode penyuluh: Detail per penyuluh × komoditas ────────────────────
        $sheet->setTitle('Detail per Komoditas');
        $hdrStyle = $styleHeaderBlue;
        $totStyle = $styleTotalBlue;

        $sheet->setCellValue('A1', $judul);
        $sheet->getStyle('A1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['argb' => 'FF2B6CB0']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->mergeCells('A1:I1');
        $sheet->setCellValue('A2', $filterInfo);
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 10, 'color' => ['argb' => 'FF718096'], 'italic' => true],
        ]);
        $sheet->mergeCells('A2:I2');

        $headersP = ['No', 'Penyuluh', 'Kabupaten', 'Komoditas', 'Target (Rp)', 'Capaian (Rp)', 'Selisih (Rp)', 'Capaian (%)', 'Status'];
        foreach ($headersP as $ci => $hdr) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci + 1);
            $sheet->setCellValue($col . '4', $hdr);
            $sheet->getStyle($col . '4')->applyFromArray($hdrStyle);
        }
        $sheet->freezePane('A5');
        $sheet->getRowDimension(4)->setRowHeight(26);

        $row = 5;
        $noP = 0;
        $gt_tgt_all = 0;
        $gt_real_all = 0;
        foreach ($penyuluh_rows as $pr) {
            $noP++;
            $pid = (int) $pr['id'];
            $komItems = $penyuluh_komoditas[$pid] ?? [];
            $kabNama = mb_convert_case($pr['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8');

            if (empty($komItems)) {
                $fillZ = ($noP % 2 === 0) ? 'FFFAFBFC' : 'FFFFFFFF';
                $sheet->setCellValue('A' . $row, $noP);
                $sheet->setCellValue('B' . $row, $pr['nama_penyuluh']);
                $sheet->setCellValue('C' . $row, $kabNama);
                $sheet->setCellValue('D' . $row, '(tidak ada detail komoditas)');
                $sheet->setCellValue('E' . $row, (float) $pr['target'] > 0 ? (float) $pr['target'] : '');
                $sheet->setCellValue('F' . $row, (float) $pr['realisasi'] > 0 ? (float) $pr['realisasi'] : '');
                $sheet->setCellValue('G' . $row, '');
                $sheet->setCellValue('H' . $row, '');
                $sheet->setCellValue('I' . $row, '');
                foreach (['E', 'F'] as $c) {
                    $sheet->getStyle($c . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
                }
                $sheet->getStyle('A' . $row . ':I' . $row)->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setARGB($fillZ);
                $sheet->getStyle('A' . $row . ':I' . $row)->applyFromArray($styleBorderThin);
                $row++;
                $gt_tgt_all  += (float) $pr['target'];
                $gt_real_all += (float) $pr['realisasi'];
                continue;
            }

            $firstKom = true;
            foreach ($komItems as $km) {
                $kt = (float) $km['target'];
                $kr = (float) $km['realisasi'];
                $ks = $kr - $kt;
                $kpct = $kt > 0 ? ($kr / $kt) * 100 : ($kr > 0 ? 999 : 0);
                if ($kt <= 0) {
                    $status = $kr > 0 ? 'Tanpa target' : '–';
                    $statusColor = 'FF718096';
                } elseif ($kr >= $kt) {
                    $status = 'Sesuai target';
                    $statusColor = 'FF1E6F5C';
                } else {
                    $status = 'Belum sesuai';
                    $statusColor = 'FFB91C1C';
                }

                $fillZ = ($noP % 2 === 0) ? 'FFFAFBFC' : 'FFFFFFFF';
                $sheet->setCellValue('A' . $row, $firstKom ? $noP : '');
                $sheet->setCellValue('B' . $row, $firstKom ? $pr['nama_penyuluh'] : '');
                $sheet->setCellValue('C' . $row, $firstKom ? $kabNama : '');
                $sheet->setCellValue('D' . $row, $km['nama']);
                $sheet->setCellValue('E' . $row, $kt > 0 ? $kt : '');
                $sheet->setCellValue('F' . $row, $kr > 0 ? $kr : '');
                $sheet->setCellValue('G' . $row, ($kt > 0 || $kr > 0) ? $ks : '');
                $sheet->setCellValue('H' . $row, $kt > 0 ? ($kpct >= 999 ? 999 : round($kpct, 1)) : '');
                $sheet->setCellValue('I' . $row, $status);

                foreach (['E', 'F', 'G'] as $c) {
                    $sheet->getStyle($c . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
                    $sheet->getStyle($c . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
                }
                if ($kt > 0) {
                    $sheet->getStyle('H' . $row)->getNumberFormat()->setFormatCode('0.0"%"');
                }
                $sheet->getStyle('H' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('I' . $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle('I' . $row)->getFont()->getColor()->setARGB($statusColor);
                $sheet->getStyle('I' . $row)->getFont()->setBold(true);
                if ($firstKom) {
                    $sheet->getStyle('B' . $row)->getFont()->setBold(true);
                }
                $sheet->getStyle('A' . $row . ':I' . $row)->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setARGB($fillZ);
                $sheet->getStyle('A' . $row . ':I' . $row)->applyFromArray($styleBorderThin);

                $row++;
                $firstKom = false;
            }

            // Subtotal per penyuluh
            $pt = (float) $pr['target'];
            $prl = (float) $pr['realisasi'];
            $ps = $prl - $pt;
            $ppct = $pt > 0 ? ($prl / $pt) * 100 : ($prl > 0 ? 999 : 0);
            $sheet->setCellValue('A' . $row, '');
            $sheet->setCellValue('B' . $row, '');
            $sheet->setCellValue('C' . $row, '');
            $sheet->setCellValue('D' . $row, 'Subtotal ' . $pr['nama_penyuluh']);
            $sheet->setCellValue('E' . $row, $pt > 0 ? $pt : '');
            $sheet->setCellValue('F' . $row, $prl > 0 ? $prl : '');
            $sheet->setCellValue('G' . $row, ($pt > 0 || $prl > 0) ? $ps : '');
            $sheet->setCellValue('H' . $row, $pt > 0 ? ($ppct >= 999 ? 999 : round($ppct, 1)) : '');
            $sheet->setCellValue('I' . $row, '');
            foreach (['E', 'F', 'G'] as $c) {
                $sheet->getStyle($c . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
            }
            if ($pt > 0) {
                $sheet->getStyle('H' . $row)->getNumberFormat()->setFormatCode('0.0"%"');
            }
            $sheet->getStyle('A' . $row . ':I' . $row)->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['argb' => 'FF2B6CB0']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                           'startColor' => ['argb' => 'FFEBF8FF']],
                'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                               'color' => ['argb' => 'FFBEE3F8']]],
            ]);
            $row++;

            $gt_tgt_all  += $pt;
            $gt_real_all += $prl;
        }

        $final_pct = $gt_tgt_all > 0 ? ($gt_real_all / $gt_tgt_all) * 100 : 0;
        $sheet->setCellValue('A' . $row, '');
        $sheet->setCellValue('B' . $row, '');
        $sheet->setCellValue('C' . $row, '');
        $sheet->setCellValue('D' . $row, 'GRAND TOTAL');
        $sheet->setCellValue('E' . $row, $gt_tgt_all);
        $sheet->setCellValue('F' . $row, $gt_real_all);
        $sheet->setCellValue('G' . $row, $gt_real_all - $gt_tgt_all);
        $sheet->setCellValue('H' . $row, round($final_pct, 1));
        $sheet->setCellValue('I' . $row, '');
        foreach (['E', 'F', 'G'] as $c) {
            $sheet->getStyle($c . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
        }
        $sheet->getStyle('H' . $row)->getNumberFormat()->setFormatCode('0.0"%"');
        $sheet->getStyle('A' . $row . ':I' . $row)->applyFromArray($totStyle);

        $sheet->getColumnDimension('A')->setWidth(5);
        $sheet->getColumnDimension('B')->setWidth(32);
        $sheet->getColumnDimension('C')->setWidth(16);
        $sheet->getColumnDimension('D')->setWidth(28);
        foreach (['E', 'F', 'G'] as $c) $sheet->getColumnDimension($c)->setWidth(16);
        $sheet->getColumnDimension('H')->setWidth(12);
        $sheet->getColumnDimension('I')->setWidth(14);

        // Sheet 2: Ringkasan per penyuluh
        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Ringkasan per Penyuluh');
        $sheet2->setCellValue('A1', $judul);
        $sheet2->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 13, 'color' => ['argb' => 'FF2B6CB0']],
        ]);
        $sheet2->mergeCells('A1:J1');
        $sheet2->setCellValue('A2', $filterInfo);
        $sheet2->getStyle('A2')->applyFromArray([
            'font' => ['size' => 10, 'color' => ['argb' => 'FF718096'], 'italic' => true],
        ]);
        $sheet2->mergeCells('A2:J2');

        $headers2 = ['No', 'Penyuluh', 'Kabupaten', 'Target (Rp)', 'Capaian (Rp)', 'Selisih (Rp)', 'Capaian (%)', 'Sesuai', 'Belum', 'Status'];
        foreach ($headers2 as $ci => $hdr) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci + 1);
            $sheet2->setCellValue($col . '4', $hdr);
            $sheet2->getStyle($col . '4')->applyFromArray($hdrStyle);
        }
        $sheet2->getRowDimension(4)->setRowHeight(26);
        $sheet2->freezePane('A5');

        $r2 = 5; $no2 = 1;
        foreach ($penyuluh_rows as $pr) {
            $pid = (int) $pr['id'];
            $tgt = (float) $pr['target'];
            $real = (float) $pr['realisasi'];
            $sls = $real - $tgt;
            $pct2 = $tgt > 0 ? ($real / $tgt) * 100 : ($real > 0 ? 999 : 0);
            $nSesuai = 0; $nBelum = 0;
            foreach ($penyuluh_komoditas[$pid] ?? [] as $km) {
                $kt = (float) $km['target'];
                $kr = (float) $km['realisasi'];
                if ($kt <= 0) continue;
                if ($kr >= $kt) $nSesuai++; else $nBelum++;
            }
            if ($tgt <= 0 && $real > 0) {
                $status = 'Tanpa target';
                $statusColor = 'FF718096';
            } elseif ($tgt > 0 && $real >= $tgt) {
                $status = 'Sesuai target';
                $statusColor = 'FF1E6F5C';
            } elseif ($tgt > 0) {
                $status = 'Belum sesuai';
                $statusColor = 'FFB91C1C';
            } else {
                $status = '–';
                $statusColor = 'FF718096';
            }

            $fillZ = ($no2 % 2 === 0) ? 'FFFAFBFC' : 'FFFFFFFF';
            $sheet2->setCellValue('A' . $r2, $no2);
            $sheet2->setCellValue('B' . $r2, $pr['nama_penyuluh']);
            $sheet2->setCellValue('C' . $r2, mb_convert_case($pr['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8'));
            $sheet2->setCellValue('D' . $r2, $tgt > 0 ? $tgt : '');
            $sheet2->setCellValue('E' . $r2, $real > 0 ? $real : '');
            $sheet2->setCellValue('F' . $r2, ($tgt > 0 || $real > 0) ? $sls : '');
            $sheet2->setCellValue('G' . $r2, $tgt > 0 ? ($pct2 >= 999 ? 999 : round($pct2, 1)) : '');
            $sheet2->setCellValue('H' . $r2, $nSesuai);
            $sheet2->setCellValue('I' . $r2, $nBelum);
            $sheet2->setCellValue('J' . $r2, $status);

            foreach (['D', 'E', 'F'] as $c) {
                $sheet2->getStyle($c . $r2)->getNumberFormat()->setFormatCode($fmtRupiah);
                $sheet2->getStyle($c . $r2)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            }
            if ($tgt > 0) {
                $sheet2->getStyle('G' . $r2)->getNumberFormat()->setFormatCode('0.0"%"');
            }
            $sheet2->getStyle('G' . $r2)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle('H' . $r2)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle('I' . $r2)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle('J' . $r2)->getFont()->getColor()->setARGB($statusColor);
            $sheet2->getStyle('J' . $r2)->getFont()->setBold(true);
            $sheet2->getStyle('A' . $r2 . ':J' . $r2)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB($fillZ);
            $sheet2->getStyle('A' . $r2 . ':J' . $r2)->applyFromArray($styleBorderThin);
            $r2++; $no2++;
        }

        $sheet2->setCellValue('A' . $r2, '');
        $sheet2->setCellValue('B' . $r2, 'GRAND TOTAL');
        $sheet2->setCellValue('C' . $r2, '');
        $sheet2->setCellValue('D' . $r2, $gt_tgt_all);
        $sheet2->setCellValue('E' . $r2, $gt_real_all);
        $sheet2->setCellValue('F' . $r2, $gt_real_all - $gt_tgt_all);
        $sheet2->setCellValue('G' . $r2, round($final_pct, 1));
        $sheet2->setCellValue('H' . $r2, '');
        $sheet2->setCellValue('I' . $r2, '');
        $sheet2->setCellValue('J' . $r2, '');
        foreach (['D', 'E', 'F'] as $c) {
            $sheet2->getStyle($c . $r2)->getNumberFormat()->setFormatCode($fmtRupiah);
        }
        $sheet2->getStyle('G' . $r2)->getNumberFormat()->setFormatCode('0.0"%"');
        $sheet2->getStyle('A' . $r2 . ':J' . $r2)->applyFromArray($totStyle);

        $sheet2->getColumnDimension('A')->setWidth(5);
        $sheet2->getColumnDimension('B')->setWidth(32);
        $sheet2->getColumnDimension('C')->setWidth(16);
        foreach (['D', 'E', 'F'] as $c) $sheet2->getColumnDimension($c)->setWidth(16);
        $sheet2->getColumnDimension('G')->setWidth(12);
        $sheet2->getColumnDimension('H')->setWidth(10);
        $sheet2->getColumnDimension('I')->setWidth(10);
        $sheet2->getColumnDimension('J')->setWidth(14);

        $spreadsheet->setActiveSheetIndex(0);
        $fname = 'Capaian-Target-Penyuluh-' . $tahun_filter;
        if ($kab_filter) $fname .= '-Kab' . $kab_filter;
        if ($kat_filter) $fname .= '-Kat' . $kat_filter;
        $fname .= '.xlsx';

    } else {
        // ── Mode kabupaten: Matrix Komoditas × Kabupaten ──────────────────────
        $sheet->setTitle('Target Kabupaten');

        $row = 1;
        $sheet->setCellValue('A' . $row, $judul);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['argb' => 'FF1E6F5C']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT],
        ]);

        $nKab    = count($kab_active);
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(1 + $nKab * 3 + 3);
        $sheet->mergeCells('A' . $row . ':' . $lastCol . $row);
        $row++;

        $sheet->setCellValue('A' . $row, $filterInfo);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font'      => ['size' => 10, 'color' => ['argb' => 'FF718096'], 'italic' => true],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->mergeCells('A' . $row . ':' . $lastCol . $row);
        $row++;
        $row++;

        $headerRow1 = $row;
        $sheet->setCellValue('A' . $row, 'Komoditas');
        $sheet->mergeCells('A' . $row . ':A' . ($row + 1));
        $colIdx = 2;
        foreach ($kab_active as $kab) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
            $colLetterEnd = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 2);
            $sheet->setCellValue($colLetter . $row, $kab['nama_kabupaten']);
            $sheet->mergeCells($colLetter . $row . ':' . $colLetterEnd . $row);
            $sheet->getStyle($colLetter . $row)->applyFromArray($styleHeader);
            $colIdx += 3;
        }
        $colLetterTotal = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
        $colLetterTotalEnd = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 2);
        $sheet->setCellValue($colLetterTotal . $row, 'TOTAL');
        $sheet->mergeCells($colLetterTotal . $row . ':' . $colLetterTotalEnd . $row);
        $sheet->getStyle($colLetterTotal . $row)->applyFromArray($styleHeader);
        $sheet->getStyle('A' . $row)->applyFromArray($styleHeader);
        $row++;

        $headerRow2 = $row;
        $colIdx = 2;
        foreach ($kab_active as $kab) {
            foreach (['Target (Rp)', 'Capaian (Rp)', 'Capaian (%)'] as $sub) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
                $sheet->setCellValue($colLetter . $row, $sub);
                $sheet->getStyle($colLetter . $row)->applyFromArray($styleSubHeader);
                $colIdx++;
            }
        }
        foreach (['Target (Rp)', 'Capaian (Rp)', 'Capaian (%)'] as $sub) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
            $sheet->setCellValue($colLetter . $row, $sub);
            $sheet->getStyle($colLetter . $row)->applyFromArray($styleSubHeader);
            $colIdx++;
        }
        $sheet->getStyle('A' . $row)->applyFromArray($styleSubHeader);
        $row++;

        $sheet->freezePane('B' . $row);

        $r = 0;
        foreach ($produk_map as $pk => $pnama) {
            $baris_real_total = 0;
            $baris_tgt_total  = 0;
            foreach ($kab_active as $kab) {
                $kid = (int)$kab['id'];
                $baris_real_total += $realisasi_matrix[$pk][$kid] ?? 0;
                $baris_tgt_total  += $target_matrix[$pk][$kid]  ?? 0;
            }
            if ($baris_real_total == 0 && $baris_tgt_total == 0) continue;

            $sheet->setCellValue('A' . $row, $pnama);
            $sheet->getStyle('A' . $row)->applyFromArray([
                'font'      => ['bold' => true, 'size' => 10],
                'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle('A' . $row)->applyFromArray($styleBorderThin);

            $fillColor = ($r % 2 === 0) ? 'FFFFFFFF' : 'FFFAFBFC';
            $sheet->getStyle('A' . $row . ':' . $lastCol . $row)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB($fillColor);

            $colIdx = 2;
            foreach ($kab_active as $kab) {
                $kid  = (int)$kab['id'];
                $real = $realisasi_matrix[$pk][$kid] ?? 0;
                $tgt  = $target_matrix[$pk][$kid]  ?? 0;
                $pct  = $tgt > 0 ? ($real / $tgt) * 100 : ($real > 0 ? 999 : 0);

                $cT = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
                $cR = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
                $cP = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 2);

                $sheet->setCellValue($cT . $row, $tgt > 0 ? $tgt : '');
                $sheet->setCellValue($cR . $row, $real > 0 ? $real : '');
                $sheet->setCellValue($cP . $row, ($tgt > 0 || $real > 0) ? ($pct >= 999 ? 999 : round($pct, 1)) : '');

                if ($tgt > 0)  $sheet->getStyle($cT . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
                if ($real > 0) $sheet->getStyle($cR . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
                if ($tgt > 0 || $real > 0) {
                    $sheet->getStyle($cP . $row)->getNumberFormat()->setFormatCode('0.0"%"');
                }

                $sheet->getStyle($cT . $row . ':' . $cP . $row)->applyFromArray([
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT],
                    'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                                     'color'       => ['argb' => 'FFE2E8F0']]],
                ]);
                $colIdx += 3;
            }

            $baris_pct = $baris_tgt_total > 0 ? ($baris_real_total / $baris_tgt_total) * 100 : ($baris_real_total > 0 ? 999 : 0);
            $cT = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
            $cR = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
            $cP = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 2);
            $sheet->setCellValue($cT . $row, $baris_tgt_total > 0 ? $baris_tgt_total : '');
            $sheet->setCellValue($cR . $row, $baris_real_total > 0 ? $baris_real_total : '');
            $sheet->setCellValue($cP . $row, ($baris_tgt_total > 0 || $baris_real_total > 0) ? ($baris_pct >= 999 ? 999 : round($baris_pct, 1)) : '');
            $sheet->getStyle($cT . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
            $sheet->getStyle($cR . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
            $sheet->getStyle($cP . $row)->getNumberFormat()->setFormatCode('0.0"%"');
            $sheet->getStyle($cT . $row . ':' . $cP . $row)->applyFromArray([
                'font'      => ['bold' => true],
                'fill'      => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                                'startColor' => ['argb' => 'FFF0FAF6']],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT],
                'borders'   => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                                                 'color'       => ['argb' => 'FFE2E8F0']]],
            ]);

            $row++;
            $r++;
        }

        $sheet->setCellValue('A' . $row, 'GRAND TOTAL');
        $sheet->getStyle('A' . $row)->applyFromArray($styleTotalRow);

        $gt_tgt_all = 0; $gt_real_all = 0;
        $colIdx = 2;
        foreach ($kab_active as $kab) {
            $kid = (int)$kab['id'];
            $gt  = $grand_tgt[$kid]  ?? 0;
            $gr  = $grand_real[$kid] ?? 0;
            $gt_tgt_all  += $gt;
            $gt_real_all += $gr;
            $gp = $gt > 0 ? ($gr / $gt) * 100 : ($gr > 0 ? 999 : 0);

            $cT = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
            $cR = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
            $cP = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 2);
            $sheet->setCellValue($cT . $row, $gt > 0 ? $gt : '');
            $sheet->setCellValue($cR . $row, $gr > 0 ? $gr : '');
            $sheet->setCellValue($cP . $row, ($gt > 0 || $gr > 0) ? ($gp >= 999 ? 999 : round($gp, 1)) : '');
            $sheet->getStyle($cT . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
            $sheet->getStyle($cR . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
            $sheet->getStyle($cP . $row)->getNumberFormat()->setFormatCode('0.0"%"');
            $sheet->getStyle($cT . $row . ':' . $cP . $row)->applyFromArray($styleTotalRow);
            $colIdx += 3;
        }
        $final_pct = $gt_tgt_all > 0 ? ($gt_real_all / $gt_tgt_all) * 100 : 0;
        $cT = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx);
        $cR = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 1);
        $cP = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colIdx + 2);
        $sheet->setCellValue($cT . $row, $gt_tgt_all);
        $sheet->setCellValue($cR . $row, $gt_real_all);
        $sheet->setCellValue($cP . $row, round($final_pct, 1));
        $sheet->getStyle($cT . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
        $sheet->getStyle($cR . $row)->getNumberFormat()->setFormatCode($fmtRupiah);
        $sheet->getStyle($cP . $row)->getNumberFormat()->setFormatCode('0.0"%"');
        $sheet->getStyle($cT . $row . ':' . $cP . $row)->applyFromArray($styleTotalRow);

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Ringkasan per Kabupaten');

        $sheet2->setCellValue('A1', $judul);
        $sheet2->getStyle('A1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13, 'color' => ['argb' => 'FF1E6F5C']],
        ]);
        $sheet2->mergeCells('A1:G1');
        $sheet2->setCellValue('A2', $filterInfo);
        $sheet2->getStyle('A2')->applyFromArray([
            'font' => ['size' => 10, 'color' => ['argb' => 'FF718096'], 'italic' => true],
        ]);
        $sheet2->mergeCells('A2:G2');

        $headers2 = ['No', 'Kabupaten', 'Target NTE (Rp)', 'Realisasi NTE (Rp)', 'Selisih (Rp)', 'Capaian (%)', 'Status'];
        foreach ($headers2 as $ci => $hdr) {
            $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci + 1);
            $sheet2->setCellValue($col . '4', $hdr);
            $sheet2->getStyle($col . '4')->applyFromArray($styleHeader);
        }

        $r2 = 5; $no2 = 1;
        foreach ($kab_active as $kab) {
            $kid  = (int)$kab['id'];
            $tgt  = $grand_tgt[$kid]  ?? 0;
            $real = $grand_real[$kid] ?? 0;
            $sls  = $real - $tgt;
            $pct2 = $tgt > 0 ? ($real / $tgt) * 100 : ($real > 0 ? 999 : 0);
            $status = $pct2 >= 100 ? 'Tercapai' : ($pct2 >= 75 ? 'Hampir Tercapai' : ($pct2 >= 50 ? 'Perlu Perhatian' : 'Di Bawah Target'));

            $fillZ = ($no2 % 2 === 0) ? 'FFFAFBFC' : 'FFFFFFFF';
            $sheet2->setCellValue('A' . $r2, $no2);
            $sheet2->setCellValue('B' . $r2, $kab['nama_kabupaten']);
            $sheet2->setCellValue('C' . $r2, $tgt > 0 ? $tgt : '');
            $sheet2->setCellValue('D' . $r2, $real > 0 ? $real : '');
            $sheet2->setCellValue('E' . $r2, ($tgt > 0 || $real > 0) ? $sls : '');
            $sheet2->setCellValue('F' . $r2, ($tgt > 0 || $real > 0) ? ($pct2 >= 999 ? 999 : round($pct2, 1)) : '');
            $sheet2->setCellValue('G' . $r2, $status);

            foreach (['C', 'D', 'E'] as $c) {
                $sheet2->getStyle($c . $r2)->getNumberFormat()->setFormatCode($fmtRupiah);
                $sheet2->getStyle($c . $r2)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);
            }
            $sheet2->getStyle('F' . $r2)->getNumberFormat()->setFormatCode('0.0"%"');
            $sheet2->getStyle('F' . $r2)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet2->getStyle('A' . $r2 . ':G' . $r2)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB($fillZ);
            $sheet2->getStyle('A' . $r2 . ':G' . $r2)->applyFromArray($styleBorderThin);

            $statusColor = match($status) {
                'Tercapai'        => 'FF1E6F5C',
                'Hampir Tercapai' => 'FF0E7490',
                'Perlu Perhatian' => 'FFB45309',
                default           => 'FFB91C1C',
            };
            $sheet2->getStyle('G' . $r2)->getFont()->getColor()->setARGB($statusColor);
            $sheet2->getStyle('G' . $r2)->getFont()->setBold(true);

            $r2++; $no2++;
        }

        $sheet2->setCellValue('A' . $r2, '');
        $sheet2->setCellValue('B' . $r2, 'GRAND TOTAL');
        $sheet2->setCellValue('C' . $r2, $total_target);
        $sheet2->setCellValue('D' . $r2, $total_realisasi);
        $sheet2->setCellValue('E' . $r2, $total_realisasi - $total_target);
        $sheet2->setCellValue('F' . $r2, round($final_pct ?? ($total_target > 0 ? ($total_realisasi / $total_target * 100) : 0), 1));
        $sheet2->setCellValue('G' . $r2, '');
        foreach (['C', 'D', 'E'] as $c) {
            $sheet2->getStyle($c . $r2)->getNumberFormat()->setFormatCode($fmtRupiah);
        }
        $sheet2->getStyle('F' . $r2)->getNumberFormat()->setFormatCode('0.0"%"');
        $sheet2->getStyle('A' . $r2 . ':G' . $r2)->applyFromArray($styleTotalRow);

        $sheet->getColumnDimension('A')->setWidth(28);
        for ($ci = 2; $ci <= 1 + $nKab * 3 + 3; $ci++) {
            $cl = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($ci);
            $isPercent = ($ci - 2) % 3 === 2;
            $sheet->getColumnDimension($cl)->setWidth($isPercent ? 10 : 18);
        }
        $sheet->getRowDimension($headerRow1)->setRowHeight(28);
        $sheet->getRowDimension($headerRow2)->setRowHeight(22);

        $sheet2->getColumnDimension('A')->setWidth(5);
        $sheet2->getColumnDimension('B')->setWidth(26);
        foreach (['C', 'D', 'E'] as $c) $sheet2->getColumnDimension($c)->setWidth(22);
        $sheet2->getColumnDimension('F')->setWidth(13);
        $sheet2->getColumnDimension('G')->setWidth(20);
        $sheet2->getRowDimension(4)->setRowHeight(26);

        $spreadsheet->setActiveSheetIndex(0);
        $fname = 'Capaian-Target-NTE-' . $tahun_filter;
        if ($kab_filter) $fname .= '-Kab' . $kab_filter;
        if ($kat_filter) $fname .= '-Kat' . $kat_filter;
        $fname .= '.xlsx';
    }

    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . addcslashes($fname, '\\"') . '"; filename*=UTF-8\'\'' . rawurlencode($fname));
    header('Cache-Control: max-age=0');
    header('X-Content-Type-Options: nosniff');

    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
    exit;
}

require_once 'header.php';
?>

<?php if ($mode === 'penyuluh'): ?>
<style>
  .cvtp-hero {
    background: linear-gradient(135deg, #1a365d 0%, #2b6cb0 55%, #3182ce 100%);
    border-radius: 14px;
    padding: 22px 24px;
    color: #fff;
    margin-bottom: 1.25rem;
    position: relative;
    overflow: hidden;
  }
  .cvtp-hero::after {
    content: '';
    position: absolute;
    right: -20px; top: -30px;
    width: 160px; height: 160px;
    border-radius: 50%;
    background: rgba(255,255,255,.08);
  }
  .cvtp-hero::before {
    content: '';
    position: absolute;
    right: 60px; bottom: -40px;
    width: 100px; height: 100px;
    border-radius: 50%;
    background: rgba(255,255,255,.06);
  }
  .cvtp-hero-kicker {
    font-size: 11px; font-weight: 700; letter-spacing: .08em;
    text-transform: uppercase; opacity: .85; margin-bottom: 6px;
  }
  .cvtp-hero h5 { color: #fff; font-weight: 700; margin: 0 0 6px; position: relative; z-index: 1; }
  .cvtp-hero p { color: rgba(255,255,255,.88); font-size: 13px; margin: 0; max-width: 560px; position: relative; z-index: 1; }
  .cvtp-hero .cvtp-actions { position: relative; z-index: 1; }
  .cvtp-stat .stat-card { border-top: 3px solid #2b6cb0; }
  .cvtp-avatar {
    width: 34px; height: 34px; border-radius: 10px;
    background: #ebf8ff; color: #2b6cb0;
    display: inline-flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 12px; flex-shrink: 0;
  }
  .cvtp-rank {
    width: 26px; height: 26px; border-radius: 50%;
    display: inline-flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 700; background: #edf2f7; color: #4a5568;
  }
  .cvtp-rank.top { background: #2b6cb0; color: #fff; }
  .cvtp-row-main { cursor: pointer; }
  .cvtp-row-main:hover { background: #f7fafc !important; }
  .cvtp-chevron { transition: transform .2s; color: #a0aec0; font-size: 12px; }
  .cvtp-chevron.open { transform: rotate(90deg); color: #2b6cb0; }
  .cvtp-kom-row td { background: #f8fafc; font-size: 12.5px; }
  .cvtp-status-ok { background:#e8f5f1; color:#1e6f5c; }
  .cvtp-status-no { background:#fde8e8; color:#c53030; }
  .cvtp-status-na { background:#edf2f7; color:#718096; }
  [x-cloak] { display: none !important; }
</style>
<div class="cvtp-hero d-flex flex-wrap justify-content-between align-items-start gap-3">
  <div>
    <div class="cvtp-hero-kicker"><i class="bi bi-people-fill me-1"></i>Laporan per penyuluh</div>
    <h5>Capaian vs Target Penyuluh</h5>
    <p>Bandingkan realisasi NTE tiap penyuluh dengan target per komoditas — lihat mana yang sudah sesuai target dan mana yang belum.</p>
  </div>
  <div class="cvtp-actions d-flex align-items-center gap-2 flex-wrap">
    <span class="badge bg-white text-primary" style="font-size:11px;color:#2b6cb0!important">
      <i class="bi bi-bullseye me-1"></i>Sumber: Target Penyuluh · <?= (int) $tahun_filter ?>
    </span>
    <a href="target.php" class="btn btn-sm btn-light">
      <i class="bi bi-pencil-square me-1"></i>Kelola Target
    </a>
    <a href="laporan_realisasi_penyuluh.php?tahun=<?= $tahun_filter ?><?= $kab_filter ? '&kab_id=' . $kab_filter : '' ?>"
       class="btn btn-sm btn-outline-light">
      <i class="bi bi-person-lines-fill me-1"></i>Realisasi per Penyuluh
    </a>
  </div>
</div>
<?php else: ?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
  <div>
    <h5 class="mb-1 fw-700" style="color:#1a202c">Capaian vs Target Kabupaten</h5>
    <p class="text-muted mb-0" style="font-size:13px">
      Membandingkan realisasi dengan target resmi per kabupaten per komoditas.
    </p>
  </div>
  <div class="d-flex align-items-center gap-2">
    <span class="badge bg-success" style="font-size:11px">
      <i class="bi bi-geo-alt-fill me-1"></i>
      Sumber target: Target Kabupaten
    </span>
    <a href="target_kabupaten.php" class="btn btn-outline-success btn-sm">
      <i class="bi bi-pencil-square me-1"></i>Kelola Target Kabupaten
    </a>
  </div>
</div>
<?php endif; ?>

<!-- Filter bar -->
<div class="card mb-4">
  <div class="card-body py-3">
    <form method="GET" class="row g-2 align-items-end">
      <input type="hidden" name="mode" value="<?= h($mode) ?>">
      <div class="col-6 col-md-2">
        <label class="form-label mb-1" style="font-size:12px;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:.4px">Tahun</label>
        <select name="tahun" class="form-select form-select-sm">
          <?php if (empty($tahun_rows)): ?>
            <option value="<?= date('Y') ?>"><?= date('Y') ?></option>
          <?php else: foreach ($tahun_rows as $ty): ?>
            <option value="<?= (int)$ty['y'] ?>" <?= ((int)$ty['y'] === $tahun_filter) ? 'selected' : '' ?>>
              <?= (int)$ty['y'] ?>
            </option>
          <?php endforeach; endif; ?>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label mb-1" style="font-size:12px;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:.4px">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php foreach ($kab_rows as $k): ?>
            <option value="<?= (int)$k['id'] ?>" <?= ((int)$k['id'] === $kab_filter) ? 'selected' : '' ?>>
              <?= h($k['nama_kabupaten']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if ($mode === 'penyuluh'): ?>
      <div class="col-6 col-md-3">
        <label class="form-label mb-1" style="font-size:12px;font-weight:600;color:#718096;text-transform:uppercase;letter-spacing:.4px">Kategori</label>
        <select name="kat_id" class="form-select form-select-sm">
          <option value="">Semua Kategori</option>
          <?php foreach ($kat_rows as $k): ?>
            <option value="<?= (int)$k['id'] ?>" <?= ((int)$k['id'] === $kat_filter) ? 'selected' : '' ?>>
              <?= h($k['nama_kategori']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="col-6 col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
          <i class="bi bi-funnel-fill me-1"></i>Terapkan
        </button>
        <a href="?export=excel&tahun=<?= $tahun_filter ?>&kab_id=<?= $kab_filter ?>&kat_id=<?= $kat_filter ?>&mode=<?= $mode ?>"
           class="btn btn-outline-success btn-sm flex-shrink-0"
           title="Unduh laporan Excel sesuai filter aktif"
           aria-label="Unduh Excel">
          <i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel
        </a>
      </div>
      <!-- Toggle mode target -->
      <div class="col-12 col-md-auto ms-md-auto d-flex align-items-end">
        <div class="btn-group btn-group-sm" role="group" aria-label="Mode target">
          <a href="?tahun=<?= $tahun_filter ?>&kab_id=<?= $kab_filter ?>&kat_id=0&mode=kabupaten"
             class="btn <?= $mode === 'kabupaten' ? 'btn-success' : 'btn-outline-success' ?>"
             title="Gunakan target resmi per kabupaten dari dokumen rekap">
            <i class="bi bi-geo-alt-fill me-1"></i>Target Kabupaten
          </a>
          <a href="?tahun=<?= $tahun_filter ?>&kab_id=<?= $kab_filter ?>&kat_id=<?= $kat_filter ?>&mode=penyuluh"
             class="btn <?= $mode === 'penyuluh' ? 'btn-success' : 'btn-outline-success' ?>"
             title="Gunakan target yang diinput per penyuluh">
            <i class="bi bi-people-fill me-1"></i>Target Penyuluh
          </a>
        </div>
      </div>
    </form>
    <?php if ($mode === 'kabupaten'): ?>
    <div class="mt-2 d-flex align-items-center gap-2" style="font-size:12px;color:#718096">
      <i class="bi bi-info-circle text-success"></i>
      Menampilkan target resmi per kabupaten per komoditas.
      <a href="target_kabupaten.php?tahun=<?= $tahun_filter ?>" class="ms-1" style="font-size:12px">
        <i class="bi bi-pencil-square me-1"></i>Kelola target kabupaten
      </a>
    </div>
    <?php else: ?>
    <div class="mt-2 d-flex align-items-center gap-2 flex-wrap" style="font-size:12px;color:#718096">
      <i class="bi bi-info-circle text-primary"></i>
      Fokus halaman ini: <strong style="color:#2b6cb0">capaian tiap penyuluh per komoditas</strong> dibanding targetnya.
      <a href="target.php" class="ms-1" style="font-size:12px">
        <i class="bi bi-pencil-square me-1"></i>Kelola target penyuluh
      </a>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4 <?= $mode === 'penyuluh' ? 'cvtp-stat' : '' ?>" style="align-items:stretch">
  <div class="col-6 col-md-3 d-flex">
    <div class="stat-card w-100">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="stat-label">Total Target <?= $mode === 'penyuluh' ? 'Penyuluh' : 'Kabupaten' ?></div>
          <div class="stat-value" style="font-size:1.1rem"><?= $total_target > 0 ? fmt_rp($total_target, true) : 'Rp 0' ?></div>
        </div>
        <div class="stat-icon" style="background:<?= $mode === 'penyuluh' ? '#ebf8ff' : '#e8f5f1' ?>">
          <i class="bi bi-bullseye <?= $mode === 'penyuluh' ? 'text-primary' : 'text-success' ?>"></i>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3 d-flex">
    <div class="stat-card w-100">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="stat-label">Total Capaian NTE</div>
          <div class="stat-value" style="font-size:1.1rem"><?= $total_realisasi > 0 ? fmt_rp($total_realisasi, true) : 'Rp 0' ?></div>
        </div>
        <div class="stat-icon" style="background:<?= $mode === 'penyuluh' ? '#ebf8ff' : '#e8f5f1' ?>">
          <i class="bi bi-graph-up-arrow <?= $mode === 'penyuluh' ? 'text-primary' : 'text-success' ?>"></i>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3 d-flex">
    <div class="stat-card w-100">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="stat-label">Persentase Capaian</div>
          <?php $pct_cls = pct_color($pct_total); ?>
          <div class="stat-value text-<?= $pct_cls ?>" style="font-size:1.3rem"><?= number_format($pct_total, 1, ',', '.') ?>%</div>
        </div>
        <div class="stat-icon" style="background:<?= $pct_total >= PCT_HIJAU ? '#e8f5f1' : ($pct_total >= PCT_KUNING ? '#fff3cd' : '#f8d7da') ?>">
          <i class="bi bi-pie-chart-fill text-<?= $pct_cls ?>"></i>
        </div>
      </div>
      <div class="mt-2">
        <div class="progress" style="height:5px;border-radius:4px">
          <div class="progress-bar bg-<?= $pct_cls ?>" style="width:<?= min(100, $pct_total) ?>%"></div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3 d-flex">
    <div class="stat-card w-100">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <?php if ($mode === 'penyuluh'): ?>
          <div class="stat-label">Penyuluh Aktif</div>
          <div class="stat-value"><?= $penyuluh_punya_realisasi ?> <span style="font-size:14px;color:#718096;font-weight:500">/ <?= $total_penyuluh_tampil ?></span></div>
          <div style="font-size:11px;color:#718096;margin-top:2px"><?= $penyuluh_punya_target ?> punya target</div>
          <?php else: ?>
          <div class="stat-label">Kabupaten Punya Target</div>
          <div class="stat-value"><?= $total_kab_punya_target ?></div>
          <?php endif; ?>
        </div>
        <div class="stat-icon" style="background:<?= $mode === 'penyuluh' ? '#ebf8ff' : '#e8f5f1' ?>">
          <i class="bi <?= $mode === 'penyuluh' ? 'bi-people-fill text-primary' : 'bi-geo-alt-fill text-success' ?>"></i>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if (empty($kab_active)): ?>
<div class="alert alert-info">
  <i class="bi bi-info-circle-fill me-2"></i>
  Belum ada data target maupun capaian untuk tahun <strong><?= $tahun_filter ?></strong>
  <?= $kab_filter ? 'di kabupaten yang dipilih' : '' ?>.
  Silakan import data atau tambahkan target terlebih dahulu.
</div>
<?php else: ?>

<!-- Charts -->
<div class="row g-4 mb-4">
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-header py-3 d-flex align-items-center gap-2" style="background:#fff;border-bottom:1px solid #f0f0f0">
        <?php if ($mode === 'penyuluh'): ?>
        <i class="bi bi-people text-primary me-1"></i>
        <strong style="font-size:14px">Capaian vs Target per Penyuluh</strong>
        <span class="badge ms-1" style="font-size:10px;background:#ebf8ff;color:#2b6cb0">Top <?= count($chart_p_labels) ?></span>
        <?php else: ?>
        <i class="bi bi-bar-chart-grouped text-success me-1"></i>
        <strong style="font-size:14px">Capaian vs Target per Kabupaten</strong>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <div id="chartKabWrap">
          <canvas id="chartKab"></canvas>
        </div>
        <?php if ($mode === 'penyuluh' && empty($chart_p_labels)): ?>
        <p class="text-muted text-center mb-0 py-4" style="font-size:13px">Belum ada data penyuluh untuk filter ini.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-header py-3 d-flex align-items-center gap-2" style="background:#fff;border-bottom:1px solid #f0f0f0">
        <i class="bi bi-bar-chart <?= $mode === 'penyuluh' ? 'text-primary' : 'text-success' ?> me-1"></i>
        <strong style="font-size:14px">Capaian vs Target per Komoditas</strong>
        <?php if ($chart_kom_has_more): ?>
        <button id="btnKomAll" type="button"
                class="btn btn-outline-secondary btn-sm ms-auto py-0 px-2"
                style="font-size:11px;line-height:1.8"
                aria-label="Tampilkan semua komoditas">
          <i class="bi bi-arrows-expand me-1"></i>Tampilkan semua
        </button>
        <?php endif; ?>
      </div>
      <div class="card-body" style="overflow-x:auto">
        <div id="chartKomWrap">
          <canvas id="chartKom"></canvas>
        </div>
      </div>
    </div>
  </div>
</div>

<?php if ($mode === 'penyuluh'): ?>
<!-- ─── Tabel utama: per Penyuluh + detail komoditas ─────────────────────── -->
<div class="card mb-4" x-data="{ openId: null }">
  <div class="card-header py-3 d-flex flex-wrap align-items-center gap-2" style="background:#fff;border-bottom:1px solid #f0f0f0">
    <i class="bi bi-person-lines-fill text-primary me-1"></i>
    <strong style="font-size:14px">Detail Capaian per Penyuluh per Komoditas</strong>
    <span class="badge" style="font-size:10px;background:#ebf8ff;color:#2b6cb0">Klik baris untuk buka detail</span>
    <div class="ms-auto d-flex align-items-center gap-3 flex-wrap" style="font-size:11px;color:#718096">
      <span><span class="badge cvtp-status-ok" style="font-size:10px;padding:2px 6px;font-weight:600">Sesuai target</span></span>
      <span><span class="badge cvtp-status-no" style="font-size:10px;padding:2px 6px;font-weight:600">Belum sesuai</span></span>
      <span><span class="badge cvtp-status-na" style="font-size:10px;padding:2px 6px;font-weight:600">Tanpa target</span></span>
      <a href="?export=excel&tahun=<?= $tahun_filter ?>&kab_id=<?= $kab_filter ?>&kat_id=<?= $kat_filter ?>&mode=penyuluh"
         class="btn btn-outline-success btn-sm py-0 px-2"
         style="font-size:11px;line-height:1.8"
         title="Unduh Excel detail per penyuluh per komoditas"
         aria-label="Unduh Excel">
        <i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel
      </a>
    </div>
  </div>
  <div class="card-body p-0">
    <?php if (empty($penyuluh_rows)): ?>
    <p class="text-muted text-center py-5 mb-0" style="font-size:13px">Belum ada penyuluh dengan target atau realisasi pada filter ini.</p>
    <?php else: ?>
    <div style="overflow:auto;max-height:640px">
      <table class="table mb-0" style="font-size:13px">
        <thead style="position:sticky;top:0;z-index:2;background:#f8fafc">
          <tr>
            <th style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid #e2e8f0;width:48px">#</th>
            <th style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid #e2e8f0">Penyuluh / Komoditas</th>
            <th style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid #e2e8f0">Kabupaten</th>
            <th class="text-end" style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid #e2e8f0">Target</th>
            <th class="text-end" style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid #e2e8f0">Capaian</th>
            <th class="text-end" style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid #e2e8f0">Selisih</th>
            <th style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 12px;border-bottom:2px solid #e2e8f0;min-width:130px">Status / Progres</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($penyuluh_rows as $i => $pr):
            $pid  = (int) $pr['id'];
            $tgt  = (float) $pr['target'];
            $real = (float) $pr['realisasi'];
            $sls  = $real - $tgt;
            $pct  = $tgt > 0 ? ($real / $tgt) * 100 : ($real > 0 ? 999 : 0);
            $inisial = mb_strtoupper(mb_substr(trim($pr['nama_penyuluh']), 0, 1));
            $komItems = $penyuluh_komoditas[$pid] ?? [];
            $nKom = count($komItems);
            $nSesuai = 0; $nBelum = 0;
            foreach ($komItems as $km) {
                $kt = (float) $km['target'];
                $kr = (float) $km['realisasi'];
                if ($kt <= 0) continue;
                if ($kr >= $kt) $nSesuai++; else $nBelum++;
            }
          ?>
          <tr class="cvtp-row-main"
              @click="openId = openId === <?= $pid ?> ? null : <?= $pid ?>"
              :style="openId === <?= $pid ?> ? 'background:#ebf8ff' : ''"
              role="button"
              :aria-expanded="openId === <?= $pid ?> ? 'true' : 'false'">
            <td style="padding:10px 12px">
              <span class="cvtp-rank <?= $i < 3 ? 'top' : '' ?>"><?= $i + 1 ?></span>
            </td>
            <td style="padding:10px 12px">
              <div class="d-flex align-items-center gap-2">
                <i class="bi bi-chevron-right cvtp-chevron" :class="{ open: openId === <?= $pid ?> }"></i>
                <span class="cvtp-avatar"><?= h($inisial) ?></span>
                <div class="min-w-0">
                  <div style="font-weight:600;color:#2d3748;line-height:1.3"><?= h($pr['nama_penyuluh']) ?></div>
                  <div style="font-size:11px;color:#a0aec0">
                    <?= (int) $pr['trx'] ?> transaksi · <?= $nKom ?> komoditas
                    <?php if ($nKom > 0): ?>
                    · <span style="color:#1e6f5c"><?= $nSesuai ?> sesuai</span><?php if ($nBelum): ?>, <span style="color:#c53030"><?= $nBelum ?> belum</span><?php endif; ?>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
            </td>
            <td style="padding:10px 12px;color:#4a5568"><?= h(mb_convert_case($pr['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8')) ?></td>
            <td class="text-end" style="padding:10px 12px;white-space:nowrap;color:#4a5568;font-weight:500"><?= fmt_rp($tgt) ?></td>
            <td class="text-end" style="padding:10px 12px;white-space:nowrap;font-weight:600;color:<?= $real > 0 ? '#2b6cb0' : '#a0aec0' ?>"><?= fmt_rp($real) ?></td>
            <td class="text-end" style="padding:10px 12px;white-space:nowrap"><?= fmt_selisih($sls, $tgt > 0 || $real > 0) ?></td>
            <td style="padding:10px 12px">
              <div class="d-flex align-items-center gap-2">
                <div class="flex-grow-1">
                  <div class="progress" style="height:8px;border-radius:4px;background:#f0f4f8">
                    <div class="progress-bar" style="width:<?= min(100, $pct) ?>%;background:<?= pct_bar_color($pct) ?>;border-radius:4px"></div>
                  </div>
                </div>
                <span style="font-size:12px;font-weight:700;color:<?= pct_bar_color($pct) ?>;min-width:42px;text-align:right">
                  <?= $tgt == 0 && $real == 0 ? '–' : ($tgt == 0 ? '–' : number_format(min($pct, 999), 1, ',', '.') . '%') ?>
                </span>
              </div>
            </td>
          </tr>
          <tr x-show="openId === <?= $pid ?>" x-cloak style="display:none">
            <td colspan="7" style="padding:0;border-bottom:2px solid #bee3f8">
              <?php if (empty($komItems)): ?>
              <p class="text-muted mb-0 px-4 py-3" style="font-size:12px">Tidak ada detail komoditas untuk penyuluh ini.</p>
              <?php else: ?>
              <table class="table table-sm mb-0" style="font-size:12.5px">
                <thead>
                  <tr style="background:#edf2f7">
                    <th style="padding:8px 12px 8px 52px;font-size:10px;font-weight:700;color:#718096;text-transform:uppercase;border:0;width:40%">Komoditas</th>
                    <th class="text-end" style="padding:8px 12px;font-size:10px;font-weight:700;color:#718096;text-transform:uppercase;border:0">Target</th>
                    <th class="text-end" style="padding:8px 12px;font-size:10px;font-weight:700;color:#718096;text-transform:uppercase;border:0">Capaian</th>
                    <th class="text-end" style="padding:8px 12px;font-size:10px;font-weight:700;color:#718096;text-transform:uppercase;border:0">Selisih</th>
                    <th class="text-center" style="padding:8px 12px;font-size:10px;font-weight:700;color:#718096;text-transform:uppercase;border:0;min-width:120px">Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($komItems as $km):
                    $kt = (float) $km['target'];
                    $kr = (float) $km['realisasi'];
                    $ks = $kr - $kt;
                    $kpct = $kt > 0 ? ($kr / $kt) * 100 : ($kr > 0 ? 999 : 0);
                    if ($kt <= 0) {
                        $statusLabel = 'Tanpa target';
                        $statusCls = 'cvtp-status-na';
                    } elseif ($kr >= $kt) {
                        $statusLabel = 'Sesuai target';
                        $statusCls = 'cvtp-status-ok';
                    } else {
                        $statusLabel = 'Belum sesuai';
                        $statusCls = 'cvtp-status-no';
                    }
                  ?>
                  <tr class="cvtp-kom-row">
                    <td style="padding:8px 12px 8px 52px;border-color:#e2e8f0">
                      <div style="font-weight:600;color:#2d3748"><?= h($km['nama']) ?></div>
                      <?php if ($kt > 0): ?>
                      <div style="font-size:11px;color:#a0aec0;margin-top:2px">
                        <?= number_format(min($kpct, 999), 1, ',', '.') ?>% dari target
                      </div>
                      <?php endif; ?>
                    </td>
                    <td class="text-end" style="padding:8px 12px;border-color:#e2e8f0;white-space:nowrap;color:#4a5568"><?= fmt_rp($kt) ?></td>
                    <td class="text-end" style="padding:8px 12px;border-color:#e2e8f0;white-space:nowrap;font-weight:600;color:<?= $kr > 0 ? '#2b6cb0' : '#a0aec0' ?>"><?= fmt_rp($kr) ?></td>
                    <td class="text-end" style="padding:8px 12px;border-color:#e2e8f0;white-space:nowrap"><?= fmt_selisih($ks, $kt > 0 || $kr > 0) ?></td>
                    <td class="text-center" style="padding:8px 12px;border-color:#e2e8f0">
                      <span class="badge <?= $statusCls ?>" style="font-size:10px;padding:3px 8px;font-weight:600"><?= $statusLabel ?></span>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($mode === 'kabupaten'): ?>
<!-- ─── Tabel Matrix: Komoditas × Kabupaten ─────────────────────────────── -->
<div class="card mb-4" x-data="{ hideEmpty: true }">
  <div class="card-header py-3 d-flex flex-wrap align-items-center gap-2" style="background:#fff;border-bottom:1px solid #f0f0f0">
    <i class="bi bi-table text-success me-1"></i>
    <strong style="font-size:14px">Rincian Capaian vs Target per Komoditas per Kabupaten</strong>
    <span class="ms-2 badge bg-success" style="font-size:10px">Target Kabupaten</span>
    <div class="ms-auto d-flex align-items-center gap-3 flex-wrap">
      <!-- Toggle sembunyikan komoditas tanpa data -->
      <label class="d-flex align-items-center gap-2 mb-0" style="cursor:pointer;font-size:12px;color:#4a5568;user-select:none"
             title="Sembunyikan baris yang tidak memiliki target maupun capaian">
        <div @click="hideEmpty = !hideEmpty"
             :style="hideEmpty
               ? 'background:#1e6f5c;border-color:#1e6f5c'
               : 'background:#e2e8f0;border-color:#cbd5e0'"
             style="width:34px;height:18px;border-radius:9px;border:1.5px solid;display:flex;align-items:center;transition:background .2s;flex-shrink:0;cursor:pointer">
          <div :style="hideEmpty ? 'transform:translateX(16px)' : 'transform:translateX(1px)'"
               style="width:14px;height:14px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.2);transition:transform .2s"></div>
        </div>
        <span x-text="hideEmpty ? 'Hanya ada data' : 'Semua komoditas'"></span>
      </label>
      <span style="font-size:11px;color:#718096">
        <span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#e8f5f1;border:1px solid #1e6f5c;margin-right:4px"></span>Target
        &nbsp;
        <span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#1e6f5c;margin-right:4px"></span>Capaian
      </span>
      <a href="?export=excel&tahun=<?= $tahun_filter ?>&kab_id=<?= $kab_filter ?>&kat_id=<?= $kat_filter ?>&mode=<?= $mode ?>"
         class="btn btn-outline-success btn-sm py-0 px-2"
         style="font-size:11px;line-height:1.8"
         title="Unduh laporan Excel sesuai filter aktif"
         aria-label="Unduh Excel">
        <i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel
      </a>
    </div>
  </div>
  <div class="card-body p-0">
    <div style="overflow:auto;max-height:600px">
      <table class="table table-hover mb-0" id="tabelMatrix" style="font-size:13px;min-width:700px">
        <thead style="position:sticky;top:0;z-index:3">
          <tr>
            <th rowspan="2" class="align-middle"
                style="font-size:12px;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.3px;
                       padding:10px 14px;border-bottom:2px solid #e2e8f0;min-width:160px;
                       position:sticky;left:0;top:0;background:#f8fafc;z-index:5">
              Komoditas
            </th>
            <?php foreach ($kab_active as $kab): ?>
            <th colspan="3" class="text-center"
                style="font-size:11px;font-weight:700;color:#4a5568;text-transform:uppercase;letter-spacing:.3px;
                       padding:8px 6px;border-bottom:1px solid #e2e8f0;min-width:200px;
                       background:#f8fafc;z-index:3">
              <?= h(mb_convert_case($kab['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8')) ?>
            </th>
            <?php endforeach; ?>
            <th colspan="3" class="text-center"
                style="font-size:11px;font-weight:700;color:#fff;background:#1e6f5c;
                       padding:8px 6px;border-bottom:1px solid #175a4a;min-width:200px;z-index:3">
              Total
            </th>
          </tr>
          <tr>
            <?php foreach ($kab_active as $kab): ?>
            <th class="text-end"
                style="font-size:10px;color:#718096;padding:6px 6px;border-bottom:2px solid #e2e8f0;
                       min-width:90px;background:#f8fafc;z-index:3">Target</th>
            <th class="text-end"
                style="font-size:10px;color:#718096;padding:6px 6px;border-bottom:2px solid #e2e8f0;
                       min-width:90px;background:#f8fafc;z-index:3">Capaian</th>
            <th class="text-center"
                style="font-size:10px;color:#718096;padding:6px 6px;border-bottom:2px solid #e2e8f0;
                       min-width:68px;background:#f8fafc;z-index:3">Capaian %</th>
            <?php endforeach; ?>
            <th class="text-end"
                style="font-size:10px;color:#e2e8f0;background:#1e6f5c;
                       padding:6px 6px;border-bottom:2px solid #175a4a;min-width:90px;z-index:3">Target</th>
            <th class="text-end"
                style="font-size:10px;color:#e2e8f0;background:#1e6f5c;
                       padding:6px 6px;border-bottom:2px solid #175a4a;min-width:90px;z-index:3">Capaian</th>
            <th class="text-center"
                style="font-size:10px;color:#e2e8f0;background:#1e6f5c;
                       padding:6px 6px;border-bottom:2px solid #175a4a;min-width:68px;z-index:3">Capaian %</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $row_no = 0;
          foreach ($produk_map as $pk => $pnama):
            $baris_real_total = 0;
            $baris_tgt_total  = 0;
            foreach ($kab_active as $kab) {
                $kid = (int)$kab['id'];
                $baris_real_total += $realisasi_matrix[$pk][$kid] ?? 0;
                $baris_tgt_total  += $target_matrix[$pk][$kid] ?? 0;
            }
            $has_any = $baris_real_total > 0 || $baris_tgt_total > 0;
            $row_no++;
            $show_kat = $produk_kat_map[$pk] !== '' &&
                        strtolower(trim($produk_kat_map[$pk])) !== strtolower(trim($pnama));
          ?>
          <tr style="<?= ($row_no % 2 == 0) ? 'background:#fafbfc' : '' ?>"
              x-show="<?= $has_any ? 'true' : '!hideEmpty' ?>">
            <td style="position:sticky;left:0;background:<?= ($row_no % 2 == 0) ? '#fafbfc' : '#fff' ?>;z-index:1;padding:9px 14px;border-bottom:1px solid #f0f0f0">
              <div style="font-weight:600;color:#2d3748"><?= h($pnama) ?></div>
              <?php if ($show_kat): ?>
              <div style="font-size:11px;color:#a0aec0"><?= h($produk_kat_map[$pk]) ?></div>
              <?php endif; ?>
            </td>
            <?php foreach ($kab_active as $kab):
              $kid  = (int)$kab['id'];
              $real = $realisasi_matrix[$pk][$kid] ?? 0;
              $tgt  = $target_matrix[$pk][$kid] ?? 0;
            ?>
            <td class="text-end" style="padding:9px 6px;border-bottom:1px solid #f0f0f0;color:#4a5568;white-space:nowrap">
              <?= fmt_rp($tgt) ?>
            </td>
            <td class="text-end" style="padding:9px 6px;border-bottom:1px solid #f0f0f0;white-space:nowrap;<?= $real > 0 ? 'color:#1e6f5c;font-weight:600' : '' ?>">
              <?= fmt_rp($real) ?>
            </td>
            <td class="text-center" style="padding:9px 6px;border-bottom:1px solid #f0f0f0">
              <?= render_pct_badge($real, $tgt) ?>
            </td>
            <?php endforeach; ?>
            <td class="text-end" style="padding:9px 6px;border-bottom:1px solid #e2e8f0;background:#f0faf6;color:#2d3748;font-weight:600;white-space:nowrap">
              <?= fmt_rp($baris_tgt_total) ?>
            </td>
            <td class="text-end" style="padding:9px 6px;border-bottom:1px solid #e2e8f0;background:#f0faf6;color:#1e6f5c;font-weight:700;white-space:nowrap">
              <?= fmt_rp($baris_real_total) ?>
            </td>
            <td class="text-center" style="padding:9px 6px;border-bottom:1px solid #e2e8f0;background:#f0faf6">
              <?= render_pct_badge($baris_real_total, $baris_tgt_total) ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="background:#0f3d31">
            <td style="padding:10px 14px;font-weight:700;color:#fff;font-size:13px;position:sticky;left:0;background:#0f3d31;z-index:1">
              <i class="bi bi-sigma me-1"></i> Total Keseluruhan
            </td>
            <?php
            $gt_tgt_all  = 0;
            $gt_real_all = 0;
            foreach ($kab_active as $kab):
                $kid = (int)$kab['id'];
                $gt  = $grand_tgt[$kid]  ?? 0;
                $gr  = $grand_real[$kid] ?? 0;
                $gt_tgt_all  += $gt;
                $gt_real_all += $gr;
            ?>
            <td class="text-end" style="padding:10px 6px;color:#fff;opacity:.75;font-weight:600;white-space:nowrap">
              <?= fmt_rp($gt, true) ?>
            </td>
            <td class="text-end" style="padding:10px 6px;color:#fff;font-weight:700;white-space:nowrap">
              <?= fmt_rp($gr, true) ?>
            </td>
            <td class="text-center" style="padding:10px 6px">
              <?= render_pct_badge($gr, $gt) ?>
            </td>
            <?php endforeach; ?>
            <?php
                $final_pct = $gt_tgt_all > 0 ? ($gt_real_all / $gt_tgt_all) * 100 : 0;
            ?>
            <td class="text-end" style="padding:10px 6px;color:#fff;opacity:.75;font-weight:700;white-space:nowrap;background:#083028">
              <?= fmt_rp($gt_tgt_all, true) ?>
            </td>
            <td class="text-end" style="padding:10px 6px;color:#fff;font-weight:700;white-space:nowrap;background:#083028">
              <?= fmt_rp($gt_real_all, true) ?>
            </td>
            <td class="text-center" style="padding:10px 6px;background:#083028">
              <?= render_pct_badge($gt_real_all, $gt_tgt_all) ?>
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<!-- ─── Tabel Ringkasan per Kabupaten ───────────────────────────────────── -->
<div class="card mb-4">
  <div class="card-header py-3 d-flex flex-wrap align-items-center gap-3" style="background:#fff;border-bottom:1px solid #f0f0f0">
    <strong style="font-size:14px">
      <i class="bi bi-geo-alt-fill text-success me-2"></i>
      Ringkasan Capaian per Kabupaten
    </strong>
    <!-- Legenda threshold (satu tempat — ubah nilai PCT_HIJAU / PCT_KUNING di atas untuk ubah warna) -->
    <div class="ms-auto d-flex align-items-center gap-3 flex-wrap" style="font-size:11px;color:#718096">
      <span><span style="display:inline-block;width:10px;height:5px;border-radius:2px;background:#1e6f5c;margin-right:4px"></span>≥ <?= PCT_HIJAU ?>% — Tercapai</span>
      <span><span style="display:inline-block;width:10px;height:5px;border-radius:2px;background:#ffc107;margin-right:4px"></span><?= PCT_KUNING ?>–<?= PCT_HIJAU - 1 ?>% — Perlu perhatian</span>
      <span><span style="display:inline-block;width:10px;height:5px;border-radius:2px;background:#dc3545;margin-right:4px"></span>< <?= PCT_KUNING ?>% — Di bawah target</span>
    </div>
  </div>
  <div class="card-body p-0">
    <table class="table table-hover mb-0" style="font-size:13px">
      <thead>
        <tr style="background:#f8fafc">
          <th style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 16px;border-bottom:2px solid #e2e8f0">No</th>
          <th style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 14px;border-bottom:2px solid #e2e8f0">Kabupaten</th>
          <th class="text-end" style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 14px;border-bottom:2px solid #e2e8f0">Target NTE</th>
          <th class="text-end" style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 14px;border-bottom:2px solid #e2e8f0">Realisasi NTE</th>
          <th class="text-end" style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 14px;border-bottom:2px solid #e2e8f0">Selisih</th>
          <th style="font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;padding:10px 14px;border-bottom:2px solid #e2e8f0;min-width:160px">Progres</th>
        </tr>
      </thead>
      <tbody>
        <?php $no = 0; foreach ($kab_active as $kab):
          $kid  = (int)$kab['id'];
          $tgt  = $grand_tgt[$kid]  ?? 0;
          $real = $grand_real[$kid] ?? 0;
          $sls  = $real - $tgt;
          $pct  = $tgt > 0 ? ($real / $tgt) * 100 : ($real > 0 ? 999 : 0);
          $no++;
        ?>
        <tr>
          <td style="padding:11px 16px;color:#a0aec0"><?= $no ?></td>
          <td style="padding:11px 14px">
            <a href="?tahun=<?= $tahun_filter ?>&kab_id=<?= $kid ?>&kat_id=<?= $kat_filter ?>&mode=<?= $mode ?>"
               style="font-weight:600;color:#2d3748;text-decoration:none">
              <?= h(mb_convert_case($kab['nama_kabupaten'], MB_CASE_TITLE, 'UTF-8')) ?>
            </a>
          </td>
          <td class="text-end" style="padding:11px 14px;color:#4a5568;font-weight:500;white-space:nowrap">
            <?= fmt_rp($tgt) ?>
          </td>
          <td class="text-end" style="padding:11px 14px;font-weight:600;white-space:nowrap;color:<?= $real > 0 ? '#1e6f5c' : '#a0aec0' ?>">
            <?= fmt_rp($real) ?>
          </td>
          <td class="text-end" style="padding:11px 14px;white-space:nowrap">
            <?= fmt_selisih($sls, $tgt > 0 || $real > 0) ?>
          </td>
          <td style="padding:11px 14px">
            <div class="d-flex align-items-center gap-2">
              <div class="flex-grow-1">
                <div class="progress" style="height:8px;border-radius:4px;background:#f0f4f8">
                  <div class="progress-bar" style="width:<?= min(100, $pct) ?>%;background:<?= pct_bar_color($pct) ?>;border-radius:4px"></div>
                </div>
                <?php if ($real == 0): ?>
                <div style="font-size:11px;color:#a0aec0;margin-top:3px">Belum ada realisasi</div>
                <?php endif; ?>
              </div>
              <span style="font-size:12px;font-weight:700;color:<?= pct_bar_color($pct) ?>;min-width:42px;text-align:right">
                <?= $tgt == 0 && $real == 0 ? '–' : ($tgt == 0 ? '<span style="color:#718096;font-size:11px">–</span>' : number_format($pct, 1, ',', '.') . '%') ?>
              </span>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr style="background:#0f3d31">
          <td colspan="2" style="padding:10px 16px;font-weight:700;color:#fff">Total Keseluruhan</td>
          <td class="text-end" style="padding:10px 14px;color:#fff;opacity:.75;font-weight:600;white-space:nowrap">
            <?= fmt_rp($total_target, true) ?>
          </td>
          <td class="text-end" style="padding:10px 14px;color:#fff;font-weight:700;white-space:nowrap">
            <?= fmt_rp($total_realisasi, true) ?>
          </td>
          <td class="text-end" style="padding:10px 14px;font-weight:700;white-space:nowrap">
            <?= fmt_selisih($total_realisasi - $total_target, true) ?>
          </td>
          <td style="padding:10px 14px">
            <div class="d-flex align-items-center gap-2">
              <div class="flex-grow-1">
                <div class="progress" style="height:8px;border-radius:4px;background:rgba(255,255,255,.2)">
                  <div class="progress-bar bg-white" style="width:<?= min(100, $pct_total) ?>%;border-radius:4px"></div>
                </div>
              </div>
              <span style="font-size:13px;font-weight:700;color:#fff;min-width:48px;text-align:right">
                <?= number_format($pct_total, 1, ',', '.') ?>%
              </span>
            </div>
          </td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>
<?php endif; // end mode kabupaten tables ?>

<?php endif; // end if kab_active not empty ?>

<?php
$extraJS = '
<script>
(function() {
  // ── Formatter Rupiah terpusat (mirror dari PHP fmt_rp) ──────────────────────
  function fmtRp(v) {
    if (v === 0 || v === null) return "–";
    var abs = Math.abs(v);
    var str;
    if (abs >= 1e9)      str = "Rp " + (abs / 1e9).toLocaleString("id-ID", {minimumFractionDigits:2, maximumFractionDigits:2}) + " M";
    else if (abs >= 1e6) str = "Rp " + (abs / 1e6).toLocaleString("id-ID", {minimumFractionDigits:1, maximumFractionDigits:1}) + " Jt";
    else                 str = "Rp " + abs.toLocaleString("id-ID");
    return v < 0 ? "-" + str : str;
  }

  const isPenyuluh = ' . ($mode === 'penyuluh' ? 'true' : 'false') . ';
  const kabelLabels  = isPenyuluh
    ? ' . json_encode($chart_p_labels) . '
    : ' . json_encode($chart_kab_labels) . ';
  const kabelTarget  = isPenyuluh
    ? ' . json_encode($chart_p_target) . '
    : ' . json_encode($chart_kab_target) . ';
  const kabelReal    = isPenyuluh
    ? ' . json_encode($chart_p_real) . '
    : ' . json_encode($chart_kab_real) . ';

  // Data chart komoditas: top-10 (default) dan semua
  const komTop = {
    labels: ' . json_encode($chart_kom_labels) . ',
    target: ' . json_encode($chart_kom_target) . ',
    real:   ' . json_encode($chart_kom_real) . ',
  };
  const komAll = {
    labels: ' . json_encode($chart_kom_all_labels) . ',
    target: ' . json_encode($chart_kom_all_target) . ',
    real:   ' . json_encode($chart_kom_all_real) . ',
  };
  const hasMore = ' . ($chart_kom_has_more ? 'true' : 'false') . ';

  const primary  = isPenyuluh ? "#2b6cb0" : "#1e6f5c";
  const accent   = isPenyuluh ? "#63b3ed" : "#29a882";
  const faint    = isPenyuluh ? "rgba(43,108,176,0.18)" : "rgba(30,111,92,0.18)";

  const tooltipFn = function(context) {
    const v = (context.parsed.x ?? context.parsed.y) * 1e6;
    return context.dataset.label + ": " + fmtRp(v);
  };
  const axisFn = function(v) { return fmtRp(v * 1e6); };

  // ── Chart 1: per Penyuluh (mode penyuluh) atau per Kabupaten ────────────────
  const ctxKab  = document.getElementById("chartKab");
  const wrapKab = document.getElementById("chartKabWrap");
  if (ctxKab && wrapKab && kabelLabels.length) {
    var kabH = Math.max(220, kabelLabels.length * (isPenyuluh ? 40 : 52));
    wrapKab.style.height   = kabH + "px";
    wrapKab.style.position = "relative";
    new Chart(ctxKab, {
      type: "bar",
      data: {
        labels: kabelLabels,
        datasets: [
          { label: "Target",  data: kabelTarget, backgroundColor: faint,   borderColor: primary, borderWidth: 1.5, borderRadius: 4 },
          { label: "Capaian", data: kabelReal,   backgroundColor: primary, borderColor: primary, borderWidth: 0,   borderRadius: 4 },
        ]
      },
      options: {
        indexAxis: "y", responsive: true, maintainAspectRatio: false,
        layout: { padding: { right: 8 } },
        plugins: {
          legend: { position: "top", labels: { font: {size:12}, boxWidth:12, padding:14 } },
          tooltip: { callbacks: { label: tooltipFn } }
        },
        scales: {
          x: {
            beginAtZero: true,
            ticks: { callback: axisFn, font:{size:11}, maxRotation: 0 },
            grid: { color: "#f0f4f8" }
          },
          y: {
            ticks: { font:{size:12}, crossAlign: "far" },
            grid: { display:false }
          }
        }
      }
    });
  }

  // ── Chart 2: Capaian vs Target per Komoditas ────────────────────────────────
  const ctxKom = document.getElementById("chartKom");
  const wrapKom = document.getElementById("chartKomWrap");
  if (!ctxKom || !komTop.labels.length) return;

  function buildKomDatasets(d) {
    return [
      { label: "Target",  data: d.target, backgroundColor: faint,  borderColor: primary, borderWidth: 1.5, borderRadius: 4 },
      { label: "Capaian", data: d.real,   backgroundColor: accent, borderColor: accent,  borderWidth: 0,   borderRadius: 4 },
    ];
  }

  function setKomHeight(nLabels) {
    var h = Math.max(220, nLabels * 36);
    wrapKom.style.height = h + "px";
    wrapKom.style.position = "relative";
  }

  // Set tinggi awal
  setKomHeight(komTop.labels.length);

  const komChart = new Chart(ctxKom, {
    type: "bar",
    data: { labels: komTop.labels, datasets: buildKomDatasets(komTop) },
    options: {
      indexAxis: "y", responsive: true, maintainAspectRatio: false,
      plugins: {
        legend: { position: "top", labels: { font: {size:12}, boxWidth:12, padding:14 } },
        tooltip: { callbacks: { label: tooltipFn } }
      },
      scales: {
        x: { beginAtZero: true, ticks: { callback: axisFn, font:{size:11} }, grid: { color: "#f0f4f8" } },
        y: { ticks: { font:{size:12} }, grid: { display:false } }
      }
    }
  });

  // Tombol "Tampilkan semua" / "Tampilkan Top 10"
  var showingAll = false;
  var btnAll = document.getElementById("btnKomAll");
  if (btnAll && hasMore) {
    btnAll.addEventListener("click", function() {
      showingAll = !showingAll;
      var d = showingAll ? komAll : komTop;
      setKomHeight(d.labels.length);
      komChart.data.labels   = d.labels;
      komChart.data.datasets = buildKomDatasets(d);
      komChart.update();
      komChart.resize();
      btnAll.innerHTML = showingAll
        ? "<i class=\"bi bi-arrows-collapse me-1\"></i>Tampilkan Top 10"
        : "<i class=\"bi bi-arrows-expand me-1\"></i>Tampilkan semua";
      btnAll.setAttribute("aria-label", showingAll ? "Tampilkan Top 10 komoditas" : "Tampilkan semua komoditas");
    });
  }

})();
</script>
';
require_once 'footer.php';
?>
