<?php
session_start();

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Hanya role kasir.
requireRole(4);

$nama_user = $_SESSION['nama'] ?? 'Kasir';
// Set Page Title agar muncul di Tab Browser (dipakai di header_kasir.php)
$page_title = 'Dashboard Kasir';
$active_menu = 'dashboard';

$today = date('Y-m-d');
$missing_sources = [];

// Helper functions (Tetap sama)
function fetch_scalar($koneksi, $sql, $types = '', ...$params) {
    try {
        $stmt = mysqli_prepare($koneksi, $sql);
        if (!$stmt) return null;
        if ($types !== '' && !empty($params)) mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $row = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
        return $row ? array_values($row)[0] : null;
    } catch (Exception $e) { return null; }
}

function fetch_all($koneksi, $sql, $types = '', ...$params) {
    try {
        $stmt = mysqli_prepare($koneksi, $sql);
        if (!$stmt) return [];
        if ($types !== '' && !empty($params)) mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $rows = [];
        if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
        mysqli_stmt_close($stmt);
        return $rows;
    } catch (Exception $e) { return []; }
}

function format_datetime($value) {
    return $value ? date('d/m/Y H:i', strtotime($value)) : '-';
}


function table_exists($koneksi, $table) {
    $count = fetch_scalar($koneksi, "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?", 's', $table);
    return (int)($count ?? 0) > 0;
}

function column_exists($koneksi, $table, $column) {
    $count = fetch_scalar($koneksi, "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?", 'ss', $table, $column);
    return (int)($count ?? 0) > 0;
}

function pick_first_table($koneksi, array $candidates) {
    foreach ($candidates as $table) if (table_exists($koneksi, $table)) return $table;
    return null;
}

function pick_first_column($koneksi, $table, array $candidates) {
    foreach ($candidates as $column) if (column_exists($koneksi, $table, $column)) return $column;
    return null;
}

// ===============================
// DATA FETCHING (Logic tetap sama)
// ===============================

// 1. Antrian Menunggu Bayar (Main Queue)
$antrian_menunggu = [];
if (table_exists($koneksi, 'kunjungan') && table_exists($koneksi, 'pasien')) {
    $antrian_menunggu = fetch_all(
        $koneksi,
        "SELECT k.id, k.nomor_antrian, k.jenis_pembayaran, k.tgl_kunjungan,
                p.nama, p.no_rm, po.nama_poli
         FROM kunjungan k
         JOIN pasien p ON p.id = k.pasien_id
         LEFT JOIN poli po ON po.id = k.poli_id
         WHERE k.status = 'menunggu_bayar'
           AND DATE(k.tgl_kunjungan) = ?
         ORDER BY k.tgl_kunjungan ASC
         LIMIT 20",
        's',
        $today
    );
}

// 2. Transaksi Hari Ini (Stats)
$pembayaran_table = pick_first_table($koneksi, ['pembayaran', 'pembayaran_pasien', 'transaksi']);
$transaksi_selesai = 0;
$total_pemasukan = 0;

if ($pembayaran_table) {
    $date_col = pick_first_column($koneksi, $pembayaran_table, ['tanggal_bayar', 'tgl_bayar', 'created_at']);
    $total_col = pick_first_column($koneksi, $pembayaran_table, ['total_bayar', 'total_pembayaran', 'total', 'grand_total', 'nominal']);
    
    if ($date_col) {
        $transaksi_selesai = (int)fetch_scalar($koneksi, "SELECT COUNT(*) FROM {$pembayaran_table} WHERE DATE({$date_col}) = ?", 's', $today);
        if ($total_col) {
            $total_pemasukan = (float)fetch_scalar($koneksi, "SELECT COALESCE(SUM({$total_col}), 0) FROM {$pembayaran_table} WHERE DATE({$date_col}) = ?", 's', $today);
        }
    }
}

// 3. Pasien Belum Bayar Count
$pasien_belum_bayar = 0;
if (table_exists($koneksi, 'kunjungan')) {
    $col = pick_first_column($koneksi, 'kunjungan', ['tgl_kunjungan', 'tanggal_kunjungan']);
    if ($col) {
        $pasien_belum_bayar = (int)fetch_scalar($koneksi, "SELECT COUNT(*) FROM kunjungan WHERE status = 'menunggu_bayar' AND DATE({$col}) = ?", 's', $today);
    }
}

// 4. Transaksi Terakhir
$transaksi_terakhir = [];
if ($pembayaran_table && $date_col) {
    $transaksi_terakhir = fetch_all(
        $koneksi,
        "SELECT pb.id, pb.{$total_col} as total_bayar, pb.{$date_col} as tanggal_bayar,
                k.nomor_antrian, p.nama
         FROM {$pembayaran_table} pb
         LEFT JOIN kunjungan k ON k.id = pb.kunjungan_id
         LEFT JOIN pasien p ON p.id = k.pasien_id
         WHERE DATE(pb.{$date_col}) = ?
         ORDER BY pb.{$date_col} DESC
         LIMIT 5",
        's',
        $today
    );
}

$today_label = date('d F Y');

// INCLUDE HEADER (PENTING: Jangan dihapus!)
require_once $ROOT . '/partials/header_kasir.php';
?>

<!-- STYLE KHUSUS DASHBOARD -->
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        --primary-color: #0d9488;
        --primary-dark: #0f766e;
        --primary-light: #f0fdfa;
        --secondary-color: #64748b;
        --success-color: #10b981;
        --warning-color: #f59e0b;
        --danger-color: #ef4444;
        --surface-color: #ffffff;
        --bg-color: #f8fafc;
        --border-color: #e2e8f0;
    }

    .dashboard-content {
        font-family: 'Plus Jakarta Sans', sans-serif;
    }

    /* CUSTOM LAYOUT OVERRIDES FOR ALIGNMENT */
    .main-container {
        padding-left: 20px;
        padding-right: 20px;
    }

    .content-wrapper {
        padding-top: 0 !important; /* Raise content up */
        padding-bottom: 40px !important;
    }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 32px;
        margin-top: 20px;
        padding-bottom: 20px;
        border-bottom: 1px solid #e5e7eb;
    }

    .page-header h1 {
        font-size: 1.3rem;
        font-weight: 700;
        margin-bottom: 4px;
        line-height: 1.1;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #0f172a;
    }

    .page-header p {
        margin: 4px 0 0;
        color: var(--secondary-color);
    }

    /* PREMIUM CARDS */
    .stat-card {
        background: var(--surface-color);
        border-radius: 16px;
        padding: 24px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        border: 1px solid var(--border-color);
        height: 100%;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05);
    }

    .stat-icon-wrapper {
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
    .icon-patients { background: #fff7ed; color: #ea580c; }
    .icon-transactions { background: #eff6ff; color: #2563eb; }

    .stat-label {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--secondary-color);
        text-transform: uppercase;
        letter-spacing: 0.025em;
    }

    .stat-value {
        font-size: 2rem;
        font-weight: 800;
        color: #0f172a;
        margin-top: 4px;
        line-height: 1;
    }

    /* HERO SECTION: ANTRIAN */
    .hero-queue-card {
        background: linear-gradient(145deg, #ffffff 0%, #f8fafc 100%);
        border-radius: 20px;
        border: 1px solid var(--border-color);
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.05), 0 10px 10px -5px rgba(0, 0, 0, 0.01);
        overflow: hidden;
        margin-bottom: 32px;
    }

    .hero-header {
        padding: 24px 32px;
        border-bottom: 1px solid var(--border-color);
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: var(--surface-color);
    }

    .pulsing-dot {
        width: 10px;
        height: 10px;
        background-color: var(--danger-color);
        border-radius: 50%;
        display: inline-block;
        margin-right: 8px;
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.7); }
        70% { box-shadow: 0 0 0 10px rgba(239, 68, 68, 0); }
        100% { box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
    }

    .hero-table-wrapper {
        padding: 0;
    }

    .table-custom {
        width: 100%;
        margin: 0;
        border-collapse: separate;
        border-spacing: 0;
    }

    .table-custom thead th {
        background: var(--bg-color);
        color: var(--secondary-color);
        font-weight: 700;
        font-size: 0.8rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        padding: 16px 32px;
        border-bottom: 1px solid var(--border-color);
    }

    .table-custom tbody td {
        padding: 20px 32px;
        border-bottom: 1px solid var(--border-color);
        vertical-align: middle;
        background: var(--surface-color);
        transition: background 0.2s;
    }

    .table-custom tbody tr:hover td {
        background: #f1f5f9;
        cursor: pointer;
    }

    .btn-action-pay {
        background: var(--primary-color);
        color: white;
        border: 0;
        padding: 10px 24px;
        border-radius: 12px;
        font-weight: 600;
        box-shadow: 0 4px 6px -1px rgba(13, 148, 136, 0.2);
        transition: all 0.2s;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-action-pay:hover {
        background: var(--primary-dark);
        transform: translateY(-1px);
        box-shadow: 0 10px 15px -3px rgba(13, 148, 136, 0.3);
        color: white;
    }

    .empty-queue-state {
        text-align: center;
        padding: 64px 32px;
        color: var(--secondary-color);
    }

    .badge-poli {
        background: var(--primary-light);
        color: var(--primary-dark);
        padding: 6px 12px;
        border-radius: 8px;
        font-weight: 700;
        font-size: 0.8rem;
    }
    
    .data-card {
        background: white;
        border-radius: 16px;
        border: 1px solid var(--border-color);
        overflow: hidden;
        height: 100%;
    }
    
    .data-header {
        padding: 20px 24px;
        border-bottom: 1px solid var(--border-color);
        font-weight: 700;
        color: #0f172a;
    }
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid dashboard-content">

            <!-- HEADER TITLE -->
            <div class="page-header">
                <div>
                    <h1><i class="bi bi-wallet2 me-2"></i>Dashboard Kasir</h1>
                    <p>Ringkasan pembayaran & antrian hari ini, <?= $today_label ?></p>
                </div>
                <div class="d-flex gap-3">
                    <button class="btn btn-outline-secondary d-flex align-items-center gap-2" onclick="location.reload()">
                        <i class="bi bi-arrow-clockwise"></i> Refresh Data
                    </button>
                    <div class="bg-white px-4 py-2 rounded-3 border d-flex align-items-center gap-2 shadow-sm">
                        <i class="bi bi-calendar-check text-primary"></i>
                        <span class="fw-bold text-dark"><?= date('H:i') ?></span>
                    </div>
                </div>
            </div>

            <!-- STATS ROW -->
            <div class="row g-4 mb-4">
                <!-- Revenue -->
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Total Pemasukan Hari Ini</div>
                                <div class="stat-value text-success"><?= format_rupiah($total_pemasukan) ?></div>
                            </div>
                            <div class="stat-icon-wrapper icon-revenue">
                                <i class="bi bi-cash-stack"></i>
                            </div>
                        </div>
                        <div class="mt-3 text-muted small">
                            <span class="text-success fw-bold"><i class="bi bi-graph-up-arrow"></i> Realtime</span> update dari transaksi lunas.
                        </div>
                    </div>
                </div>

                <!-- Transactions -->
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Transaksi Selesai</div>
                                <div class="stat-value"><?= number_format($transaksi_selesai) ?></div>
                            </div>
                            <div class="stat-icon-wrapper icon-transactions">
                                <i class="bi bi-receipt-cutoff"></i>
                            </div>
                        </div>
                        <div class="mt-3 text-muted small">
                            Total pasien berhasil bayar hari ini.
                        </div>
                    </div>
                </div>

                <!-- Pending -->
                <div class="col-md-4">
                    <div class="stat-card">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="stat-label">Sisa Antrian</div>
                                <div class="stat-value text-danger"><?= number_format($pasien_belum_bayar) ?></div>
                            </div>
                            <div class="stat-icon-wrapper icon-patients">
                                <i class="bi bi-people-fill"></i>
                            </div>
                        </div>
                        <div class="mt-3 text-muted small">
                            Pasien masih menunggu di poli/apotek/kasir.
                        </div>
                    </div>
                </div>
            </div>

            <!-- HERO: ACTIONABLE QUEUE -->
            <div class="hero-queue-card">
                <div class="hero-header">
                    <div class="d-flex align-items-center gap-3">
                        <div class="pulsing-dot"></div>
                        <h4 class="m-0 fw-bold text-dark">Antrian Pembayaran (Live)</h4>
                        <span class="badge bg-danger rounded-pill px-3"><?= count($antrian_menunggu) ?> Menunggu</span>
                    </div>
                    <div>
                        <small class="text-muted fw-semibold">Prioritas Tertinggi</small>
                    </div>
                </div>
                
                <div class="hero-table-wrapper">
                    <?php if (!empty($antrian_menunggu)): ?>
                        <div class="table-responsive">
                            <table class="table-custom">
                                <thead>
                                    <tr>
                                        <th width="15%">No. Antrian</th>
                                        <th width="30%">Nama Pasien</th>
                                        <th width="25%">Poli Asal</th>
                                        <th width="15%">Metode</th>
                                        <th width="15%">Waktu Daftar</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($antrian_menunggu as $row): ?>
                                    <tr>
                                        <td>
                                            <span class="fs-4 fw-bold font-monospace text-dark"><?= $row['nomor_antrian'] ?></span>
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark mb-1"><?= $row['nama'] ?></div>
                                            <small class="text-muted">RM: <?= $row['no_rm'] ?></small>
                                        </td>
                                        <td>
                                            <span class="badge-poli"><?= $row['nama_poli'] ?></span>
                                        </td>
                                        <td>
                                            <?php if(strtolower($row['jenis_pembayaran']) == 'bpjs'): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-3">BPJS</span>
                                            <?php else: ?>
                                                <span class="badge bg-light text-dark border rounded-pill px-3">UMUM</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-muted fw-medium">
                                            <?= date('H:i', strtotime($row['tgl_kunjungan'])) ?>
                                        </td>

                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-queue-state">
                            <img src="https://cdn-icons-png.flaticon.com/512/7486/7486744.png" alt="Relax" style="width: 80px; opacity: 0.5; margin-bottom: 16px;">
                            <h5 class="fw-bold text-muted">Tidak ada antrian menunggu bayar</h5>
                            <p class="mb-0">Semua pasien telah diproses. Kerja bagus!</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- BOTTOM: RECENT HISTORY -->
            <div class="row g-4">
                <div class="col-12">
                    <div class="data-card">
                        <div class="data-header d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-clock-history me-2"></i>5 Transaksi Terakhir</span>
                            <a href="riwayat.php" class="btn btn-sm btn-light border text-muted">Lihat Semua Riwayat</a>
                        </div>
                        <div class="p-0">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="bg-light">
                                    <tr>
                                        <th class="px-4 py-3 text-secondary border-bottom">Pasien</th>
                                        <th class="px-4 py-3 text-secondary border-bottom">Total Bayar</th>
                                        <th class="px-4 py-3 text-secondary border-bottom">Waktu</th>
                                        <th class="px-4 py-3 text-secondary border-bottom text-end">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if($transaksi_terakhir): foreach($transaksi_terakhir as $tx): ?>
                                    <tr>
                                        <td class="px-4 py-3">
                                            <div class="fw-bold text-dark"><?= $tx['nama'] ?></div>
                                            <small class="text-muted">No. Antrian: <?= $tx['nomor_antrian'] ?></small>
                                        </td>
                                        <td class="px-4 py-3 fw-bold text-dark"><?= format_rupiah($tx['total_bayar']) ?></td>
                                        <td class="px-4 py-3 text-muted"><?= date('H:i', strtotime($tx['tanggal_bayar'])) ?></td>
                                        <td class="px-4 py-3 text-end">
                                            <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">LUNAS</span>
                                        </td>
                                    </tr>
                                    <?php endforeach; else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-4 text-muted">Belum ada transaksi hari ini.</td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php require_once $ROOT . '/partials/footer_kasir.php'; ?>



