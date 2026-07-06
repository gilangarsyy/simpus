<?php
session_start();

$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(6);

$page_title = 'Dashboard Perawat';
$active_menu = 'dashboard_perawat';

$today_start = date('Y-m-d 00:00:00');
$today_end = date('Y-m-d 00:00:00', strtotime('+1 day'));

function column_exists(mysqli $koneksi, string $table, string $column): bool
{
    $sql = "
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ";
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'ss', $table, $column);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    $exists = mysqli_stmt_num_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    return $exists;
}

function hitung_umur(?string $tgl_lahir): string
{
    if (!$tgl_lahir || $tgl_lahir === '0000-00-00') {
        return '-';
    }
    try {
        $birth = new DateTime($tgl_lahir);
        $today = new DateTime();
        $diff = $birth->diff($today);
        return $diff->y . ' th';
    } catch (Exception $e) {
        return '-';
    }
}

$menunggu_skrining = 0;
$sudah_skrining = 0;
$ke_poli = 0;
$terlama_menit = 0;
$skrining_diproses = 0;

$stmt = mysqli_prepare(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM kunjungan
     WHERE status = 'menunggu_skrining'
       AND tgl_kunjungan >= ? AND tgl_kunjungan < ?"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $today_start, $today_end);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $menunggu_skrining = (int)($row['total'] ?? 0);
    mysqli_stmt_close($stmt);
}

$stmt = mysqli_prepare(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM kunjungan
     WHERE status <> 'menunggu_skrining'
       AND tgl_kunjungan >= ? AND tgl_kunjungan < ?"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $today_start, $today_end);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $sudah_skrining = (int)($row['total'] ?? 0);
    mysqli_stmt_close($stmt);
}

$has_hasil_skrining = column_exists($koneksi, 'kunjungan', 'hasil_skrining');
$expr_ke_poli = $has_hasil_skrining
    ? "(status IN ('antri','menunggu_poli') OR hasil_skrining = 'poli')"
    : "status IN ('antri','menunggu_poli')";

$stmt = mysqli_prepare(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM kunjungan
     WHERE {$expr_ke_poli}
       AND tgl_kunjungan >= ? AND tgl_kunjungan < ?"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $today_start, $today_end);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $ke_poli = (int)($row['total'] ?? 0);
    mysqli_stmt_close($stmt);
}

$stmt = mysqli_prepare(
    $koneksi,
    "SELECT MIN(tgl_kunjungan) AS earliest
     FROM kunjungan
     WHERE status = 'menunggu_skrining'
       AND tgl_kunjungan >= ? AND tgl_kunjungan < ?"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $today_start, $today_end);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if (!empty($row['earliest'])) {
        $terlama_menit = (int)floor((time() - strtotime($row['earliest'])) / 60);
    }
    mysqli_stmt_close($stmt);
}

$stmt = mysqli_prepare(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM kunjungan
     WHERE status = 'skrining_diproses'
       AND tgl_kunjungan >= ? AND tgl_kunjungan < ?"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $today_start, $today_end);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    $skrining_diproses = (int)($row['total'] ?? 0);
    mysqli_stmt_close($stmt);
}

$preview = [];
$stmt = mysqli_prepare(
    $koneksi,
    "SELECT k.tgl_kunjungan, p.nama AS nama_pasien, p.tgl_lahir, k.keluhan
     FROM kunjungan k
     JOIN pasien p ON p.id = k.pasien_id
     WHERE k.status = 'menunggu_skrining'
       AND k.tgl_kunjungan >= ? AND k.tgl_kunjungan < ?
     ORDER BY k.tgl_kunjungan ASC
     LIMIT 5"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $today_start, $today_end);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $preview[] = $row;
    }
    mysqli_stmt_close($stmt);
}

require_once $ROOT . '/modules/loket/partials/header.php';
?>

<style>
    :root {
        --puskesmas-green: #10b981;
        --puskesmas-dark: #059669;
        --puskesmas-light: #d1fae5;
        --puskesmas-bg: #f0fdf4;
        --gray-100: #f8fafc;
        --gray-200: #e2e8f0;
        --gray-300: #cbd5e1;
        --gray-400: #94a3b8;
        --gray-600: #475569;
        --gray-700: #334155;
        --gray-900: #0f172a;
        --danger: #ef4444;
        --warning: #f59e0b;
        --info: #3b82f6;
    }

    body {
        background: var(--puskesmas-bg);
        font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    }

    .dashboard-container {
        padding: 20px 16px;
    }

    /* Header Section */
    .header-section {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 32px;
        margin-top: 20px;
        padding-bottom: 20px;
        border-bottom: 1px solid #e5e7eb;
    }

    .header-title {
        font-size: 1.3rem;
        font-weight: 700;
        margin-bottom: 4px;
        line-height: 1.1;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #0f172a;
    }

    .header-subtitle {
        font-size: 1rem;
        color: var(--gray-600);
        margin-bottom: 0;
    }

    .date-time-display {
        background: transparent;
        backdrop-filter: none;
        border-radius: 0;
        padding: 0;
        margin-top: 8px;
    }

    .time-display {
        font-size: 2rem;
        font-weight: 700;
        font-family: 'SF Mono', 'Courier New', monospace;
        margin-bottom: 8px;
        color: var(--gray-900);
    }

    .date-display {
        font-size: 1rem;
        color: var(--gray-600);
        display: flex;
        align-items: center;
        gap: 8px;
    }

    /* Stats Cards */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 16px;
        margin-bottom: 24px;
    }

    .stat-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        border: 1px solid var(--gray-200);
        transition: transform 0.2s, box-shadow 0.2s;
        display: flex;
        align-items: center;
        gap: 14px;
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
    }

    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.5rem;
        flex: 0 0 auto;
    }

    .stat-content {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .stat-icon.waiting {
        background: var(--warning);
        color: white;
    }

    .stat-icon.processed {
        background: var(--info);
        color: white;
    }

    .stat-icon.to-poly {
        background: var(--puskesmas-green);
        color: white;
    }

    .stat-icon.in-progress {
        background: var(--puskesmas-dark);
        color: white;
    }

    .stat-value {
        font-size: 2rem;
        font-weight: 700;
        color: var(--gray-900);
        line-height: 1;
    }

    .stat-label {
        font-size: 0.875rem;
        color: var(--gray-600);
        margin-top: 4px;
    }

    /* Queue Section */
    .queue-section {
        background: white;
        border-radius: 16px;
        padding: 24px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
        border: 1px solid var(--gray-200);
        margin-bottom: 24px;
    }

    .section-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .section-title {
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
    }

    .badge-waiting {
        background: var(--warning);
        color: white;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.875rem;
        font-weight: 600;
    }

    .queue-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }

    .queue-table thead th {
        background: var(--gray-100);
        color: var(--gray-700);
        font-weight: 600;
        padding: 16px;
        text-align: left;
        border-bottom: 2px solid var(--gray-200);
        font-size: 0.875rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .queue-table tbody tr {
        transition: background-color 0.2s;
    }

    .queue-table tbody tr:hover {
        background: var(--puskesmas-bg);
    }

    .queue-table tbody td {
        padding: 16px;
        border-bottom: 1px solid var(--gray-200);
        color: var(--gray-700);
    }

    .queue-table tbody tr:last-child td {
        border-bottom: none;
    }

    .patient-name {
        font-weight: 600;
        color: var(--gray-900);
    }

    .register-time {
        font-family: 'SF Mono', 'Courier New', monospace;
        font-weight: 600;
        color: var(--puskesmas-dark);
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 48px 24px;
        border-radius: 12px;
        background: var(--gray-100);
        border: 2px dashed var(--gray-300);
        margin: 24px 0;
    }

    .empty-icon {
        font-size: 3rem;
        color: var(--gray-400);
        margin-bottom: 16px;
    }

    .empty-title {
        font-size: 1.25rem;
        font-weight: 600;
        color: var(--gray-700);
        margin-bottom: 8px;
    }

    .empty-text {
        color: var(--gray-600);
        font-size: 0.875rem;
    }

    /* Action Button */
    .action-section {
        text-align: center;
        margin-top: 24px;
    }

    .btn-start-screening {
        background: linear-gradient(135deg, var(--puskesmas-green), var(--puskesmas-dark));
        color: white;
        border: none;
        border-radius: 12px;
        padding: 16px 32px;
        font-size: 1.125rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 12px;
        cursor: pointer;
        transition: all 0.3s ease;
        box-shadow: 0 4px 16px rgba(5, 150, 105, 0.25);
    }

    .btn-start-screening:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 20px rgba(5, 150, 105, 0.35);
        color: white;
    }

    /* Warning Message */
    .warning-message {
        background: #fffbeb;
        border: 1px solid #fde68a;
        border-radius: 8px;
        padding: 16px;
        margin-top: 20px;
        display: flex;
        align-items: center;
        gap: 12px;
        color: #92400e;
    }

    .warning-icon {
        font-size: 1.25rem;
        color: #f59e0b;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .dashboard-container {
            padding: 16px 12px;
        }

        .header-section {
            padding: 0;
        }

        .stats-grid {
            grid-template-columns: 1fr;
        }

        .queue-section {
            padding: 20px 16px;
        }

        .queue-table {
            display: block;
            overflow-x: auto;
        }

        .time-display {
            font-size: 1.75rem;
        }

        .btn-start-screening {
            width: 100%;
            justify-content: center;
        }
    }
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <div class="dashboard-container">
                <!-- Header dengan Informasi Hari Ini -->
                <div class="header-section">
                    <div>
                        <h1 class="header-title">
                            <i class="bi bi-speedometer2 me-2"></i>Dashboard Perawat
                        </h1>
                        <div class="header-subtitle">
                            <i class="bi bi-calendar3 me-2"></i><?= date('l, d F Y') ?>
                        </div>
                    </div>
                    <div class="date-time-display">
                        <div class="time-display" id="dashboardClock">
                            <i class="bi bi-clock me-2"></i><?= date('H:i') ?>
                        </div>
                    </div>
                </div>

                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon waiting">
                            <i class="bi bi-person-plus"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value" id="val-menunggu"><?= $menunggu_skrining ?></div>
                            <div class="stat-label">Menunggu Skrining</div>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon processed">
                            <i class="bi bi-check-circle"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value" id="val-sudah"><?= $sudah_skrining ?></div>
                            <div class="stat-label">Sudah Diskrining</div>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon to-poly">
                            <i class="bi bi-hospital"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value" id="val-poli"><?= $ke_poli ?></div>
                            <div class="stat-label">Ke Poli</div>
                        </div>
                    </div>

                    <div class="stat-card">
                        <div class="stat-icon in-progress">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value" id="val-proses"><?= $skrining_diproses ?></div>
                            <div class="stat-label">Dalam Proses</div>
                        </div>
                    </div>
                </div>

                <!-- Antrian Prioritas -->
                <div class="queue-section">
                    <div class="section-header">
                        <h2 class="section-title">Antrian Prioritas</h2>
                        <div class="badge-waiting">
                            <i class="bi bi-people me-1"></i><?= $menunggu_skrining ?> menunggu
                        </div>
                    </div>

                        <div class="table-responsive" id="queueTableContainer">
                            <?php if (count($preview) === 0): ?>
                                <div class="empty-state">
                                    <div class="empty-icon">
                                        <i class="bi bi-heart-pulse"></i>
                                    </div>
                                    <h3 class="empty-title">Belum ada pasien yang menunggu skrining</h3>
                                    <p class="empty-text">Semua pasien sudah diproses hari ini</p>
                                </div>
                            <?php else: ?>
                                <table class="queue-table">
                                    <thead>
                                        <tr>
                                            <th>Waktu Daftar</th>
                                            <th>Nama Pasien</th>
                                            <th>Umur</th>
                                            <th>Keluhan</th>
                                        </tr>
                                    </thead>
                                    <tbody id="queueBody">
                                        <?php foreach ($preview as $row): ?>
                                            <tr>
                                                <td>
                                                    <span class="register-time">
                                                        <?= date('H:i', strtotime($row['tgl_kunjungan'])) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <span class="patient-name">
                                                        <?= htmlspecialchars($row['nama_pasien'] ?? '-') ?>
                                                    </span>
                                                </td>
                                                <td><?= hitung_umur($row['tgl_lahir'] ?? null) ?></td>
                                                <td><?= htmlspecialchars($row['keluhan'] ?? '-') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            <?php endif; ?>
                        </div>

                    <div class="action-section">
                        <a href="perawat_skrining.php" class="btn-start-screening">
                            <i class="bi bi-clipboard2-check"></i>
                            Mulai Skrining
                        </a>
                        
                        <div class="warning-message">
                            <div class="warning-icon">
                                <i class="bi bi-exclamation-circle"></i>
                            </div>
                            <div>
                                <strong>Penting:</strong> Pastikan identitas pasien sesuai sebelum melakukan skrining.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function updateClock() {
    const now = new Date();
    const timeString = now.toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        hour12: false
    });
    const el = document.getElementById('dashboardClock');
    if (el) {
        el.innerHTML = '<i class="bi bi-clock me-2"></i>' + timeString;
    }
}

// Update jam setiap detik
setInterval(updateClock, 1000);
updateClock();

/**
 * REAL-TIME POLLING DASHBOARD
 */
async function pollDashboard() {
    try {
        const response = await fetch('../../../app/ajax/get_perawat_dashboard.php');
        if (!response.ok) return;
        
        const data = await response.json();
        
        // 1. Update Stats
        document.getElementById('val-menunggu').textContent = data.stats.menunggu_skrining;
        document.getElementById('val-sudah').textContent = data.stats.sudah_skrining;
        document.getElementById('val-poli').textContent = data.stats.ke_poli;
        document.getElementById('val-proses').textContent = data.stats.skrining_diproses;
        
        // Update badge "menunggu" di header
        const badgeWaiting = document.querySelector('.badge-waiting');
        if (badgeWaiting) {
            badgeWaiting.innerHTML = `<i class="bi bi-people me-1"></i>${data.stats.menunggu_skrining} menunggu`;
        }

        // 2. Update Table Preview
        const container = document.getElementById('queueTableContainer');
        if (data.preview.length === 0) {
            container.innerHTML = `
                <div class="empty-state">
                    <div class="empty-icon"><i class="bi bi-heart-pulse"></i></div>
                    <h3 class="empty-title">Belum ada pasien yang menunggu skrining</h3>
                    <p class="empty-text">Semua pasien sudah diproses hari ini</p>
                </div>
            `;
        } else {
            let tableHtml = `
                <table class="queue-table">
                    <thead>
                        <tr>
                            <th>Waktu Daftar</th>
                            <th>Nama Pasien</th>
                            <th>Umur</th>
                            <th>Keluhan</th>
                        </tr>
                    </thead>
                    <tbody id="queueBody">
            `;
            
            data.preview.forEach(row => {
                tableHtml += `
                    <tr>
                        <td><span class="register-time">${row.waktu}</span></td>
                        <td><span class="patient-name">${row.nama_pasien || '-'}</span></td>
                        <td>${hitungUmur(row.tgl_lahir)}</td>
                        <td>${row.keluhan || '-'}</td>
                    </tr>
                `;
            });
            
            tableHtml += `</tbody></table>`;
            container.innerHTML = tableHtml;
        }
    } catch (err) {
        console.error('Polling error:', err);
    }
}

// Helper function hitung umur di JS
function hitungUmur(tglLahir) {
    if (!tglLahir || tglLahir === '0000-00-00') return '-';
    const birth = new Date(tglLahir);
    const today = new Date();
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) {
        age--;
    }
    return age + ' th';
}

// Jalankan polling setiap 5 detik
setInterval(pollDashboard, 5000);

// Efek hover untuk stat cards
document.querySelectorAll('.stat-card').forEach(card => {
    card.addEventListener('mouseenter', function() {
        this.style.transform = 'translateY(-4px)';
        this.style.boxShadow = '0 8px 24px rgba(0, 0, 0, 0.12)';
    });
    
    card.addEventListener('mouseleave', function() {
        this.style.transform = 'translateY(0)';
        this.style.boxShadow = '0 2px 8px rgba(0, 0, 0, 0.04)';
    });
});
</script>

<?php require_once $ROOT . '/modules/loket/partials/footer.php'; ?>



