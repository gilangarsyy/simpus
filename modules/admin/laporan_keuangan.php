<?php
session_start();

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Changed Role to 1 (Admin)
requireRole(1);

$active_menu = 'laporan';
$page_title = 'Laporan Keuangan Puskesmas';

// --- HELPER FUNCTIONS ---
function fetch_all($koneksi, $sql, $types = '', ...$params)
{
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '' && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function fetch_scalar($koneksi, $sql, $types = '', ...$params)
{
    $rows = fetch_all($koneksi, $sql, $types, ...$params);
    if (!$rows) {
        return null;
    }
    return array_values($rows[0])[0];
}

function fetch_one($koneksi, $sql, $types = '', ...$params)
{
    $rows = fetch_all($koneksi, $sql, $types, ...$params);
    return $rows[0] ?? null;
}


function table_exists($koneksi, $table)
{
    $count = fetch_scalar(
        $koneksi,
        "SELECT COUNT(*) AS total
         FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?",
        's',
        $table
    );
    return (int)($count ?? 0) > 0;
}

function column_exists($koneksi, $table, $column)
{
    $count = fetch_scalar(
        $koneksi,
        "SELECT COUNT(*) AS total
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name = ?",
        'ss',
        $table,
        $column
    );
    return (int)($count ?? 0) > 0;
}

function pick_first_column($koneksi, $table, array $candidates)
{
    foreach ($candidates as $column) {
        if (column_exists($koneksi, $table, $column)) {
            return $column;
        }
    }
    return null;
}

$today = date('Y-m-d');
$start_date = $_GET['start'] ?? $today;
$end_date = $_GET['end'] ?? $today;
$warning = '';

$pembayaran_total = 0;
$jumlah_transaksi = 0;
$revenue_breakdown = ['admin' => 0, 'konsul' => 0, 'obat' => 0];
$ringkasan_jenis = [];
$top_obat = [];
$harian = [];

if (table_exists($koneksi, 'pembayaran')) {
    $date_col = pick_first_column($koneksi, 'pembayaran', ['tanggal_bayar', 'tgl_bayar', 'created_at', 'tanggal']);
    $total_col = pick_first_column($koneksi, 'pembayaran', ['total_bayar', 'total_pembayaran', 'total', 'grand_total']);
    $has_breakdown = column_exists($koneksi, 'pembayaran', 'biaya_admin');

    if ($date_col && $total_col) {
        $pembayaran_total = (float)(fetch_scalar(
            $koneksi,
            "SELECT COALESCE(SUM({$total_col}), 0) AS total
             FROM pembayaran
             WHERE DATE({$date_col}) BETWEEN ? AND ?",
            'ss',
            $start_date,
            $end_date
        ) ?? 0);

        $jumlah_transaksi = (int)(fetch_scalar(
            $koneksi,
            "SELECT COUNT(*) AS total
             FROM pembayaran
             WHERE DATE({$date_col}) BETWEEN ? AND ?",
            'ss',
            $start_date,
            $end_date
        ) ?? 0);

        if ($has_breakdown) {
            $breakdown_row = fetch_one(
                $koneksi,
                "SELECT SUM(biaya_admin) as t_admin, SUM(biaya_konsultasi) as t_konsul, SUM(biaya_obat) as t_obat
                 FROM pembayaran
                 WHERE DATE({$date_col}) BETWEEN ? AND ?",
                'ss',
                $start_date,
                $end_date
            );
            if ($breakdown_row) {
                $revenue_breakdown['admin'] = (float)$breakdown_row['t_admin'];
                $revenue_breakdown['konsul'] = (float)$breakdown_row['t_konsul'];
                $revenue_breakdown['obat'] = (float)$breakdown_row['t_obat'];
            }
        }

        // Ringkasan Jenis (BPJS/UMUM)
        if (table_exists($koneksi, 'kunjungan')) {
            $ringkasan_jenis = fetch_all(
                $koneksi,
                "SELECT k.jenis_pembayaran,
                        COUNT(pb.id) AS total_transaksi,
                        COALESCE(SUM(pb.{$total_col}), 0) AS total_bayar
                 FROM pembayaran pb
                 LEFT JOIN kunjungan k ON k.id = pb.kunjungan_id
                 WHERE DATE(pb.{$date_col}) BETWEEN ? AND ?
                 GROUP BY k.jenis_pembayaran
                 ORDER BY total_transaksi DESC",
                'ss',
                $start_date,
                $end_date
            );
        }

        // Tren Harian
        $harian = fetch_all(
            $koneksi,
            "SELECT DATE({$date_col}) as tgl, COUNT(*) as jml, SUM({$total_col}) as nominal
             FROM pembayaran
             WHERE DATE({$date_col}) BETWEEN ? AND ?
             GROUP BY DATE({$date_col})
             ORDER BY tgl ASC",
            'ss',
            $start_date,
            $end_date
        );
    } else {
        $warning = 'Kolom pembayaran belum lengkap untuk laporan.';
    }
} else {
    $warning = 'Tabel pembayaran belum tersedia.';
}

// Top 5 Obat
if (table_exists($koneksi, 'resep_poli') && table_exists($koneksi, 'resep_poli_item') && table_exists($koneksi, 'obat')) {
    $top_obat = fetch_all(
        $koneksi,
        "SELECT o.nama_obat, SUM(rpi.qty) as total_qty, SUM(rpi.qty * o.harga) as nominal
         FROM resep_poli_item rpi
         JOIN resep_poli rp ON rp.id = rpi.resep_poli_id
         JOIN obat o ON o.id_obat = rpi.obat_id
         WHERE DATE(rp.created_at) BETWEEN ? AND ?
         GROUP BY o.id_obat
         ORDER BY total_qty DESC
         LIMIT 5",
        'ss',
        $start_date,
        $end_date
    );
}
?>

<!-- Use Header Admin instead of Kasir -->
<?php require_once $ROOT . '/partials/header_admin.php'; ?>

<style>
    :root {
        --primary: #059669;
        --secondary: #065f46;
        --accent: #10b981;
        --bg-soft: #f8fafc;
        --border-soft: #e5e7eb;
    }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 32px;
        margin-top: 20px;
        padding-bottom: 20px;
        border-bottom: 1px solid var(--border-soft);
    }
    .page-header h1 {
        font-size: 1.4rem;
        font-weight: 800;
        color: #0f172a;
        margin-bottom: 0;
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .page-header p {
        margin: 4px 0 0 0;
        color: #64748b;
        font-size: 0.95rem;
    }

    /* Stat Cards */
    .row-stats { margin-bottom: 32px; }
    .card-stat {
        background: #ffffff;
        border-radius: 16px;
        padding: 24px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        border: 1px solid var(--border-soft);
        position: relative;
        overflow: hidden;
        transition: transform 0.2s;
    }
    .card-stat:hover { transform: translateY(-4px); }
    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        margin-bottom: 16px;
    }
    .icon-revenue { background: #ecfdf5; color: #059669; }
    .icon-count { background: #eff6ff; color: #2563eb; }
    .icon-avg { background: #fef2f2; color: #dc2626; }

    .stat-label { font-size: 0.875rem; color: #64748b; font-weight: 600; margin-bottom: 4px; }
    .stat-value { font-size: 1.75rem; font-weight: 800; color: #0f172a; letter-spacing: -0.02em; }

    /* Breakdown Section */
    .section-title {
        font-size: 1.1rem;
        font-weight: 700;
        margin-bottom: 20px;
        color: #1e293b;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .breakdown-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid var(--border-soft);
        padding: 24px;
        height: 100%;
    }
    .breakdown-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 12px 0;
        border-bottom: 1px dashed var(--border-soft);
    }
    .breakdown-item:last-child { border-bottom: none; }
    .bd-label { display: flex; align-items: center; gap: 10px; color: #475569; font-weight: 500; }
    .bd-value { font-weight: 700; color: #0f172a; }

    /* Top Products Table */
    .table-custom {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }
    .table-custom th {
        background: #f8fafc;
        padding: 12px 16px;
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
        border-bottom: 2px solid #e2e8f0;
    }
    .table-custom td {
        padding: 16px;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.9rem;
    }

    /* Print Styles */
    @media print {
        .filter-bar, .page-header .btn, .partials-header, .sidebar, .no-print { display: none !important; }
        .main-container { padding: 0 !important; margin: 0 !important; }
        .card-stat, .breakdown-card { border: 1px solid #ccc !important; box-shadow: none !important; }
        .page-header { border-bottom: 2px solid #000; margin-bottom: 40px; }
        body { background: white !important; }
    }

    .btn-print {
        padding: 10px 20px;
        border-radius: 10px;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: all 0.2s;
    }
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <!-- PAGE HEADER -->
            <div class="page-header">
                <div>
                    <!-- Back Button to Reporting Center -->
                    <a href="laporan_index.php" class="btn btn-sm btn-outline-secondary mb-2 no-print"><i class="bi bi-arrow-left"></i> Kembali ke Pusat Pelaporan</a>
                    <h1><i class="bi bi-file-earmark-bar-graph text-success"></i> Laporan Keuangan Puskesmas</h1>
                    <p>Periode: <strong><?= date('d M Y', strtotime($start_date)) ?></strong> s/d <strong><?= date('d M Y', strtotime($end_date)) ?></strong></p>
                </div>
                <div class="d-flex gap-2 no-print">
                    <a href="cetak_laporan_keuangan.php?start=<?= $start_date ?>&end=<?= $end_date ?>" target="_blank" class="btn btn-outline-success btn-print">
                        <i class="bi bi-printer"></i> Cetak Laporan Resmi
                    </a>
                </div>
            </div>

            <?php if ($warning): ?>
                <div class="alert alert-warning small border-0 shadow-sm"><?= htmlspecialchars($warning) ?></div>
            <?php endif; ?>

            <!-- FILTER BAR -->
            <div class="card border-0 shadow-sm mb-4 no-print" style="border-radius: 16px;">
                <div class="card-body p-4">
                    <form class="row g-3 align-items-end" method="get">
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Dari Tanggal</label>
                            <input type="date" name="start" class="form-control" value="<?= htmlspecialchars($start_date) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-muted">Sampai Tanggal</label>
                            <input type="date" name="end" class="form-control" value="<?= htmlspecialchars($end_date) ?>">
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-success w-100" style="height: 42px; border-radius: 10px; font-weight: 600;">
                                <i class="bi bi-search me-2"></i> Tampilkan Data
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- SUMMARY STATS -->
            <div class="row g-4 row-stats">
                <div class="col-md-4">
                    <div class="card-stat">
                        <div class="stat-icon icon-revenue"><i class="bi bi-wallet2"></i></div>
                        <div class="stat-label">Total Pendapatan kotor</div>
                        <div class="stat-value text-success"><?= format_rupiah($pembayaran_total) ?></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card-stat">
                        <div class="stat-icon icon-count"><i class="bi bi-people"></i></div>
                        <div class="stat-label">Volume Transaksi</div>
                        <div class="stat-value"><?= number_format($jumlah_transaksi) ?> <small class="text-muted fs-6" style="font-weight: 400;">Pasien</small></div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card-stat">
                        <div class="stat-icon icon-avg"><i class="bi bi-graph-up-arrow"></i></div>
                        <div class="stat-label">Rata-rata per Transaksi</div>
                        <div class="stat-value"><?= format_rupiah($jumlah_transaksi > 0 ? $pembayaran_total / $jumlah_transaksi : 0) ?></div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <!-- BREAKDOWN REVENUE -->
                <div class="col-lg-6">
                    <div class="breakdown-card">
                        <h4 class="section-title"><i class="bi bi-pie-chart text-primary"></i> Komposisi Pendapatan</h4>
                        <div class="breakdown-item">
                            <div class="bd-label"><i class="bi bi-person-badge text-muted"></i> Biaya Administrasi</div>
                            <div class="bd-value"><?= format_rupiah($revenue_breakdown['admin']) ?></div>
                        </div>
                        <div class="breakdown-item">
                            <div class="bd-label"><i class="bi bi-chat-quote text-muted"></i> Jasa Konsultasi</div>
                            <div class="bd-value"><?= format_rupiah($revenue_breakdown['konsul']) ?></div>
                        </div>
                        <div class="breakdown-item">
                            <div class="bd-label"><i class="bi bi-capsule text-muted"></i> Biaya Obat-obatan</div>
                            <div class="bd-value"><?= format_rupiah($revenue_breakdown['obat']) ?></div>
                        </div>
                        
                        <h4 class="section-title mt-4 pt-2"><i class="bi bi-credit-card text-primary"></i> Metode Pembayaran</h4>
                        <?php if($ringkasan_jenis): foreach($ringkasan_jenis as $j): ?>
                            <div class="breakdown-item">
                                <div class="bd-label">
                                    <span class="badge rounded-pill <?= strtolower($j['jenis_pembayaran']) == 'bpjs' ? 'bg-success' : 'bg-primary' ?> px-3" style="font-size: 0.7rem;">
                                        <?= strtoupper($j['jenis_pembayaran']) ?>
                                    </span>
                                    <span class="text-muted small"><?= $j['total_transaksi'] ?> Transaksi</span>
                                </div>
                                <div class="bd-value"><?= format_rupiah($j['total_bayar']) ?></div>
                            </div>
                        <?php endforeach; else: ?>
                            <div class="text-muted small py-3">Tidak ada data pembayaran.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- TOP MEDICINES -->
                <div class="col-lg-6">
                    <div class="breakdown-card">
                        <h4 class="section-title"><i class="bi bi-trophy text-warning"></i> Top 5 Obat Terlaris</h4>
                        <div class="table-responsive">
                            <table class="table table-custom table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Nama Obat</th>
                                        <th class="text-center">Qty</th>
                                        <th class="text-end">Nominal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if($top_obat): foreach($top_obat as $o): ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($o['nama_obat']) ?></td>
                                        <td class="text-center"><span class="badge bg-light text-dark border"><?= $o['total_qty'] ?></span></td>
                                        <td class="text-end fw-bold text-primary"><?= format_rupiah($o['nominal']) ?></td>
                                    </tr>
                                    <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="3" class="text-center py-4 text-muted">Belum ada data resep terbayar.</td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- DAILY TREND TABLE -->
            <div class="breakdown-card mb-4">
                <h4 class="section-title"><i class="bi bi-calendar-check text-success"></i> Tren Transaksi Harian</h4>
                <div class="table-responsive">
                    <table class="table table-custom table-striped">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th class="text-center">Jumlah Transaksi</th>
                                <th class="text-end">Total Pendapatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($harian): foreach($harian as $h): ?>
                            <tr>
                                <td><?= date('d/m/Y', strtotime($h['tgl'])) ?></td>
                                <td class="text-center"><?= $h['jml'] ?></td>
                                <td class="text-end fw-bold"><?= format_rupiah($h['nominal']) ?></td>
                            </tr>
                            <?php endforeach; else: ?>
                            <tr>
                                <td colspan="3" class="text-center py-3 text-muted">Pilih cakupan tanggal untuk melihat tren.</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>
