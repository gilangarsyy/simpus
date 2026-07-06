<?php
session_start();

$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(3);

$poli_id = (int)($_SESSION['poli_id'] ?? 0);
if ($poli_id !== 1) {
    echo "<div class='container text-center mt-5'><h5 class='text-danger'>Akses ditolak: Bukan Poli Umum</h5></div>";
    exit;
}

$nama_user = $_SESSION['nama'] ?? 'Petugas Poli';
$page_title = "Dashboard Poli Umum";
$active_menu = "dashboard_poli";
$poli_name = 'Poli Umum';

$poli_icon_map = [
    1 => BASE_URL . '/public/images/umum.png',
    2 => BASE_URL . '/public/images/tooth.png',
    3 => BASE_URL . '/public/images/kia.png',
    4 => BASE_URL . '/public/images/mtbs.png',
    5 => BASE_URL . '/public/images/imunisasi.png',
    6 => BASE_URL . '/public/images/gizi.png',
    7 => BASE_URL . '/public/images/lansia.png'
];
$poli_icon = $poli_icon_map[$poli_id] ?? BASE_URL . '/public/images/logo.png';

$today = date('Y-m-d');
$month_start = date('Y-m-01');
$month_end = date('Y-m-t');

$stats = [
    'total_kunjungan' => 0,
    'menunggu' => 0,
    'proses' => 0,
    'selesai' => 0,
    'kunjungan_bulan' => 0,
    'pemeriksaan_hari' => 0,
    'resep_hari' => 0,
    'rujukan_hari' => 0
];

$stmt = mysqli_prepare($koneksi, "
    SELECT
        COUNT(*) AS total_kunjungan,
        SUM(CASE WHEN status = 'menunggu_poli' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN status IN ('antri','dipanggil','periksa') THEN 1 ELSE 0 END) AS proses,
        SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) AS selesai
    FROM kunjungan
    WHERE poli_id = ?
      AND DATE(tgl_kunjungan) = ?
");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'is', $poli_id, $today);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($row) {
        $stats['total_kunjungan'] = (int)($row['total_kunjungan'] ?? 0);
        $stats['menunggu'] = (int)($row['menunggu'] ?? 0);
        $stats['proses'] = (int)($row['proses'] ?? 0);
        $stats['selesai'] = (int)($row['selesai'] ?? 0);
    }
    mysqli_stmt_close($stmt);
}

$stmt = mysqli_prepare($koneksi, "
    SELECT COUNT(*) AS total_kunjungan
    FROM kunjungan
    WHERE poli_id = ?
      AND DATE(tgl_kunjungan) BETWEEN ? AND ?
");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'iss', $poli_id, $month_start, $month_end);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($row) {
        $stats['kunjungan_bulan'] = (int)($row['total_kunjungan'] ?? 0);
    }
    mysqli_stmt_close($stmt);
}

$rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';
$has_rekam_table = false;
$stmt = mysqli_prepare(
    $koneksi,
    "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 's', $rekam_table);
    mysqli_stmt_execute($stmt);
    $has_rekam_table = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
    mysqli_stmt_close($stmt);
}

if ($has_rekam_table) {
    $stmt = mysqli_prepare($koneksi, "
        SELECT
            COUNT(*) AS total_pemeriksaan,
            SUM(CASE WHEN resep IS NOT NULL AND TRIM(resep) <> '' THEN 1 ELSE 0 END) AS total_resep,
            SUM(CASE WHEN rujukan IS NOT NULL AND TRIM(rujukan) <> '' THEN 1 ELSE 0 END) AS total_rujukan
        FROM $rekam_table
        WHERE poli_id = ?
          AND DATE(COALESCE(updated_at, created_at)) = ?
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'is', $poli_id, $today);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($row) {
            $stats['pemeriksaan_hari'] = (int)($row['total_pemeriksaan'] ?? 0);
            $stats['resep_hari'] = (int)($row['total_resep'] ?? 0);
            $stats['rujukan_hari'] = (int)($row['total_rujukan'] ?? 0);
        }
        mysqli_stmt_close($stmt);
    }
}

$recent = [];
if ($has_rekam_table) {
    $stmt = mysqli_prepare($koneksi, "
        SELECT
            rm.id,
            rm.diagnosa,
            rm.created_at,
            rm.updated_at,
            k.nomor_antrian,
            p.nama,
            p.no_rm
        FROM $rekam_table rm
        JOIN kunjungan k ON k.id = rm.kunjungan_id
        JOIN pasien p ON p.id = rm.pasien_id
        WHERE rm.poli_id = ?
        ORDER BY COALESCE(rm.updated_at, rm.created_at) DESC
        LIMIT 6
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $poli_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $recent[] = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

$antrian_list = [];
$stmt = mysqli_prepare($koneksi, "
    SELECT k.nomor_antrian, k.status, k.tgl_kunjungan, p.nama
    FROM kunjungan k
    JOIN pasien p ON p.id = k.pasien_id
    WHERE k.poli_id = ?
      AND DATE(k.tgl_kunjungan) = ?
      AND k.status IN ('antri', 'dipanggil', 'periksa')
    ORDER BY FIELD(k.status, 'dipanggil', 'periksa', 'antri'), k.tgl_kunjungan ASC
    LIMIT 8
");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'is', $poli_id, $today);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $antrian_list[] = $row;
    }
    mysqli_stmt_close($stmt);
}

$status_badges = [
    'antri' => ['label' => 'Menunggu', 'class' => 'bg-secondary'],
    'dipanggil' => ['label' => 'Dipanggil', 'class' => 'bg-info'],
    'periksa' => ['label' => 'Periksa', 'class' => 'bg-warning text-dark']
];

$labels = [];
$values = [];
for ($i = 6; $i >= 0; $i--) {
    $tanggal = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('d M', strtotime($tanggal));

    $stmt = mysqli_prepare($koneksi, "
        SELECT COUNT(*) AS total
        FROM kunjungan
        WHERE poli_id = ?
          AND DATE(tgl_kunjungan) = ?
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'is', $poli_id, $tanggal);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        $values[] = (int)($row['total'] ?? 0);
        mysqli_stmt_close($stmt);
    } else {
        $values[] = 0;
    }
}

require_once $ROOT . '/partials/header_poli.php';
?>

<style>
:root {
    --puskesmas-green: #059669;
    --puskesmas-dark: #065f46;
}

.card-stat {
    background: #ffffff;
    border-left: 5px solid var(--puskesmas-green);
    border-radius: 14px;
    padding: 18px 20px;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
    height: 100%;
}
.card-stat .stat-label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.9rem;
    color: #4b5563;
    font-weight: 600;
}
.card-stat .stat-value {
    font-size: 1.8rem;
    font-weight: 700;
    color: #111827;
    margin-top: 6px;
}
.card-stat .stat-desc {
    margin-top: 8px;
    font-size: 0.85rem;
    color: #6b7280;
    display: flex;
    align-items: center;
    gap: 6px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    margin-top: 5px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e5e7eb;
}

.page-header h1 {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 4px;
    color: var(--puskesmas-dark);
}
.page-header p {
    margin: 0;
    color: #6b7280;
    font-size: 0.95rem;
}

.poli-header-icon {
    width: 38px;
    height: 38px;
    object-fit: contain;
}

.chart-card {
    background: #ffffff;
    border-radius: 14px;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
    padding: 16px;
}

.summary-card {
    background: #ffffff;
    border-radius: 14px;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.08);
    padding: 16px;
    height: 100%;
}

.summary-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 0;
    border-bottom: 1px dashed #e5e7eb;
}

.summary-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}

.summary-label {
    display: flex;
    align-items: center;
    gap: 8px;
    color: #374151;
    font-weight: 600;
    font-size: 0.9rem;
}

.summary-label i {
    width: 24px;
    height: 24px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    background: #ecfdf3;
    color: #047857;
    font-size: 0.85rem;
}

.summary-value {
    font-size: 1.2rem;
    font-weight: 700;
    color: #111827;
}
</style>

            <div class="page-header">
                <div class="d-flex align-items-center gap-3">
                    <img src="<?= htmlspecialchars($poli_icon) ?>" alt="Icon <?= htmlspecialchars($poli_name) ?>" class="poli-header-icon">
                    <div>
                        <h1 class="mb-0">Dashboard <?= htmlspecialchars($poli_name) ?></h1>
                        <p class="text-muted">
                            Selamat datang, <strong><?= htmlspecialchars($nama_user) ?></strong> &middot;
                            <i class="bi bi-calendar-check ms-1 me-1"></i><?= date('d F Y') ?>
                        </p>
                    </div>
                </div>
                <div class="d-none d-md-block">
                    <div class="badge bg-white shadow-sm text-dark border px-3 py-1 fs-6 rounded-pill" style="font-weight: 500;">
                        <i class="bi bi-clock text-success me-2"></i><?= date('H:i') ?>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-3">
                    <div class="card-stat">
                        <div class="stat-label">
                            <i class="bi bi-people"></i> Total Kunjungan
                        </div>
                        <div class="stat-value"><?= number_format($stats['total_kunjungan']) ?></div>
                        <div class="stat-desc">
                            <i class="bi bi-calendar-check"></i> Hari ini
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card-stat">
                        <div class="stat-label">
                            <i class="bi bi-hourglass-split"></i> Menunggu
                        </div>
                        <div class="stat-value"><?= number_format($stats['menunggu']) ?></div>
                        <div class="stat-desc">
                            <i class="bi bi-person-lines-fill"></i> Belum dipanggil
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card-stat">
                        <div class="stat-label">
                            <i class="bi bi-clipboard2-pulse"></i> Sedang Proses
                        </div>
                        <div class="stat-value"><?= number_format($stats['proses']) ?></div>
                        <div class="stat-desc">
                            <i class="bi bi-activity"></i> Antri/Dipanggil/Periksa
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="card-stat">
                        <div class="stat-label">
                            <i class="bi bi-check-circle"></i> Selesai
                        </div>
                        <div class="stat-value"><?= number_format($stats['selesai']) ?></div>
                        <div class="stat-desc">
                            <i class="bi bi-clipboard-check"></i> Pemeriksaan tuntas
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-3 mt-3">
                <div class="col-lg-8">
                    <div class="chart-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="mb-0 fw-bold">
                                <i class="bi bi-graph-up me-2"></i>Tren Kunjungan 7 Hari Terakhir
                            </h6>
                            <span class="text-muted small">Poli Umum</span>
                        </div>
                        <canvas id="chartKunjungan7Hari" height="95"></canvas>
                    </div>
                </div>
                <div class="col-lg-4">
                    <div class="summary-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="mb-0 fw-bold">
                                <i class="bi bi-clipboard2-check me-2"></i>Ringkasan Pemeriksaan Hari Ini
                            </h6>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">
                                <i class="bi bi-clipboard2-pulse"></i>
                                Pemeriksaan
                            </div>
                            <div class="summary-value"><?= number_format($stats['pemeriksaan_hari']) ?></div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">
                                <i class="bi bi-capsule-pill"></i>
                                Resep
                            </div>
                            <div class="summary-value"><?= number_format($stats['resep_hari']) ?></div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">
                                <i class="bi bi-journal-arrow-up"></i>
                                Rujukan
                            </div>
                            <div class="summary-value"><?= number_format($stats['rujukan_hari']) ?></div>
                        </div>
                    </div>
                </div>
            </div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var canvas = document.getElementById('chartKunjungan7Hari');
    if (!canvas) {
        return;
    }
    var ctx = canvas.getContext('2d');
    var gradient = ctx.createLinearGradient(0, 0, 0, 320);
    gradient.addColorStop(0, 'rgba(5, 150, 105, 0.28)');
    gradient.addColorStop(1, 'rgba(5, 150, 105, 0.04)');

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($labels) ?>,
            datasets: [{
                label: 'Jumlah Kunjungan',
                data: <?= json_encode($values) ?>,
                borderColor: '#059669',
                backgroundColor: gradient,
                tension: 0.35,
                borderWidth: 3,
                pointRadius: 4,
                pointBackgroundColor: '#065f46',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    display: false
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.72)',
                    padding: 10,
                    cornerRadius: 8
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280',
                        font: { size: 11 }
                    }
                },
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.02)'
                    },
                    ticks: {
                        color: '#6b7280',
                        font: { size: 11 }
                    }
                }
            },
            animation: {
                duration: 900,
                easing: 'easeOutQuart'
            }
        }
    });
});
</script>

<?php require_once $ROOT . '/partials/footer_poli.php'; ?>





