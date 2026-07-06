<?php
session_start();

$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(3);

$poli_id = (int)($_SESSION['poli_id'] ?? 0);
if ($poli_id !== 5) {
    echo "<div class='container text-center mt-5'><h5 class='text-danger'>Akses ditolak: Bukan Poli Imunisasi</h5></div>";
    exit;
}

$nama_user = $_SESSION['nama'] ?? 'Petugas Poli';
$page_title = "Riwayat Pemeriksaan";
$active_menu = "riwayat_pemeriksaan";
$poli_name = 'Poli Imunisasi';

$rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';
$has_rekam_table = false;
$stmt = mysqli_prepare(
    $koneksi,
    "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "s", $rekam_table);
    mysqli_stmt_execute($stmt);
    $has_rekam_table = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
    mysqli_stmt_close($stmt);
}

$success_message = $_SESSION['riwayat_success'] ?? null;
$error_message = $_SESSION['riwayat_error'] ?? null;
unset($_SESSION['riwayat_success'], $_SESSION['riwayat_error']);

if (!function_exists('format_umur_riwayat')) {
    function format_umur_riwayat(?string $tgl_lahir): string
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
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_rekam'])) {
    $pemeriksaan_id = (int)($_POST['rekam_id'] ?? 0);
    $hasil = trim($_POST['hasil_pemeriksaan'] ?? '');
    $diagnosa = trim($_POST['diagnosa'] ?? '');
    $tindakan = trim($_POST['tindakan'] ?? '');
    $resep = trim($_POST['resep'] ?? '');
    $rujukan = trim($_POST['rujukan'] ?? '');

    if (!$pemeriksaan_id) {
        $_SESSION['riwayat_error'] = 'Data rekam medis tidak valid.';
    } elseif ($hasil === '' && $diagnosa === '' && $tindakan === '' && $resep === '' && $rujukan === '') {
        $_SESSION['riwayat_error'] = 'Minimal isi salah satu field pemeriksaan.';
    } else {
        $stmt = mysqli_prepare($koneksi, "
            SELECT kunjungan_id
            FROM $rekam_table
            WHERE id = ?
              AND poli_id = ?
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $pemeriksaan_id, $poli_id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

            if (!$row) {
                $_SESSION['riwayat_error'] = 'Data rekam medis tidak ditemukan.';
            } else {
            $stmt = mysqli_prepare($koneksi, "
                UPDATE $rekam_table
                SET hasil_pemeriksaan = ?,
                    diagnosa = ?,
                    tindakan = ?,
                    resep = ?,
                    rujukan = ?,
                    updated_at = NOW()
                WHERE id = ?
                  AND poli_id = ?
                LIMIT 1
            ");
            mysqli_stmt_bind_param(
                $stmt,
                "sssssii",
                $hasil,
                $diagnosa,
                $tindakan,
                $resep,
                $rujukan,
                $pemeriksaan_id,
                $poli_id
            );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

            $_SESSION['riwayat_success'] = 'Riwayat pemeriksaan berhasil diperbarui.';
        }
    }

    header("Location: riwayat_pemeriksaan.php");
    exit;
}

$records = [];
$tanggal = trim($_GET['tanggal'] ?? '');
$q = trim($_GET['q'] ?? '');

if ($has_rekam_table) {
    $sql = "
        SELECT
            rm.id,
            rm.kunjungan_id,
            rm.hasil_pemeriksaan,
            rm.diagnosa,
            rm.tindakan,
            rm.resep,
            rm.rujukan,
            rm.created_at,
            rm.updated_at,
            k.tgl_kunjungan,
            k.nomor_antrian,
            k.keluhan,
            k.jenis_pembayaran,
            k.suhu,
            k.tekanan_sistol,
            k.tekanan_diastol,
            k.nadi,
            k.pernapasan,
            k.berat_badan,
            k.tinggi_badan,
            k.spo2,
            k.status_kehamilan,
            p.id AS pasien_id,
            p.nama,
            p.no_rm,
            p.tgl_lahir,
            p.jk,
                (SELECT COUNT(*) FROM resep_poli_item rpi2 JOIN resep_poli rp2 ON rpi2.resep_poli_id = rp2.id WHERE rp2.kunjungan_id = k.id AND rpi2.is_luar = 1) as external_count,
            pol.nama_poli
        FROM $rekam_table rm
        JOIN kunjungan k ON k.id = rm.kunjungan_id
        JOIN pasien p ON p.id = rm.pasien_id
        JOIN poli pol ON pol.id = k.poli_id
        WHERE rm.poli_id = ?
    ";

    $types = "i";
    $params = [$poli_id];

    if ($tanggal) {
        $date_obj = DateTime::createFromFormat('Y-m-d', $tanggal);
        if ($date_obj && $date_obj->format('Y-m-d') === $tanggal) {
            $sql .= " AND DATE(k.tgl_kunjungan) = ?";
            $types .= "s";
            $params[] = $tanggal;
        }
    }

    if ($q !== '') {
        $like = '%' . $q . '%';
        $sql .= " AND (p.nama LIKE ? OR p.no_rm LIKE ? OR k.nomor_antrian LIKE ?)";
        $types .= "sss";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= " ORDER BY k.tgl_kunjungan DESC, rm.id DESC";

    $stmt = mysqli_prepare($koneksi, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $records[] = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

require_once $ROOT . '/partials/header_poli.php';
?>

<style>
:root {
    --puskesmas-green: #059669;
    --puskesmas-dark: #065f46;
    --gray-200: #e5e7eb;
    --gray-500: #6b7280;
    --gray-600: #4b5563;
}

body.page-fade-out .main-container {
    opacity: 0;
    transform: translateY(8px);
    transition: opacity 0.2s ease, transform 0.2s ease;
}

body.page-fade-out .main-container {
    opacity: 0;
    transform: translateY(8px);
    transition: opacity 0.2s ease, transform 0.2s ease;
}

    /* Main Layout */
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
        color: var(--gray-600);
        font-size: 0.95rem;
    }

    /* Stats Cards */
    .stats-container {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 16px;
        margin-bottom: 24px;
    }

    .stat-card {
        background: white;
        border-radius: 12px;
        padding: 20px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        border: 1px solid #e5e7eb;
        transition: transform 0.2s, box-shadow 0.2s;
        display: flex;
        align-items: center;
        gap: 16px;
    }

    .stat-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 16px rgba(0, 0, 0, 0.08);
    }

    .stat-icon {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 0;
        font-size: 1.5rem;
    }

    .stat-content {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .stat-icon.primary {
        background: rgba(15, 122, 96, 0.1);
        color: #0f7a60;
    }

    .stat-icon.warning {
        background: rgba(245, 158, 11, 0.1);
        color: #f59e0b;
    }

    .stat-card .value {
        font-size: 1.8rem;
        font-weight: 700;
        color: #1f2937;
        line-height: 1;
        margin-bottom: 0;
    }

    .stat-card .label {
        font-size: 0.85rem;
        color: #6b7280;
    }

        /* Filter Section */
    .filter-section {
        background: linear-gradient(135deg, rgba(15, 122, 96, 0.08), rgba(16, 185, 129, 0.06));
        border-radius: 16px;
        padding: 18px 20px 16px;
        margin-bottom: 24px;
        border: 1px solid rgba(15, 122, 96, 0.15);
        box-shadow: 0 10px 24px rgba(15, 122, 96, 0.08);
    }

    .filter-header {
        display: flex;
        align-items: center;
        gap: 10px;
        font-weight: 700;
        color: #0f7a60;
        margin-bottom: 14px;
        font-size: 0.95rem;
    }

    .filter-header i {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(15, 122, 96, 0.15);
        color: #0f7a60;
        font-size: 1rem;
    }

    .filter-grid {
        display: grid;
        grid-template-columns: minmax(220px, 1fr) minmax(320px, 2fr) auto;
        gap: 16px;
        align-items: end;
    }

    .filter-section .form-label {
        font-size: 0.8rem;
        font-weight: 600;
        color: #374151;
        margin-bottom: 8px;
    }

    .filter-input {
        background: #ffffff;
        border-radius: 10px;
        border: 1px solid rgba(15, 122, 96, 0.15);
        padding: 10px 12px;
        font-size: 0.9rem;
        box-shadow: 0 4px 10px rgba(15, 122, 96, 0.06);
    }

    .filter-input:focus {
        border-color: #10b981;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.2);
    }

    .filter-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .btn-filter {
        border-radius: 10px;
        padding: 10px 16px;
        font-weight: 600;
        font-size: 0.9rem;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .btn-filter-primary {
        background: #0f7a60;
        border: 1px solid #0f7a60;
        color: #ffffff;
        box-shadow: 0 8px 16px rgba(15, 122, 96, 0.2);
    }

    .btn-filter-primary:hover {
        background: #0b5f49;
        color: #ffffff;
    }

    .btn-filter-outline {
        background: transparent;
        border: 1px solid rgba(15, 122, 96, 0.4);
        color: #0f7a60;
    }

    .btn-filter-outline:hover {
        background: rgba(15, 122, 96, 0.1);
        color: #0f7a60;
    }

    @media (max-width: 992px) {
        .filter-grid {
            grid-template-columns: 1fr;
        }

        .filter-actions {
            justify-content: flex-start;
        }
    }

    /* Table Improvements */
    .table-container {
        background: white;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        border: 1px solid #e5e7eb;
    }

    .table-header {
        background: #f9fafb;
        padding: 20px 24px;
        border-bottom: 1px solid #e5e7eb;
    }

    .table-header h3 {
        margin: 0;
        font-size: 1.1rem;
        color: #1f2937;
    }

    .table {
        margin: 0;
    }

    .table thead th {
        background: #f9fafb;
        color: #4b5563;
        font-weight: 600;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        padding: 16px 20px;
        border-bottom: 2px solid #e5e7eb;
        white-space: nowrap;
    }

    .table tbody td {
        padding: 16px 20px;
        vertical-align: middle;
        border-bottom: 1px solid #f3f4f6;
        color: #374151;
    }

    .table tbody tr {
        transition: background-color 0.15s;
    }

    .table tbody tr:hover {
        background-color: #f9fafb;
    }

    .history-table {
        table-layout: auto;
        width: 100%;
    }

    .history-table th,
    .history-table td {
        padding: 12px 14px;
    }

    .history-table th:nth-child(1),
    .history-table td:nth-child(1) {
        min-width: 150px;
    }

    .history-table th:nth-child(2),
    .history-table td:nth-child(2) {
        min-width: 90px;
    }

    .history-table th:nth-child(3),
    .history-table td:nth-child(3) {
        min-width: 200px;
    }

    .history-table th:nth-child(4),
    .history-table td:nth-child(4) {
        min-width: 90px;
    }

    .history-table th:nth-child(5),
    .history-table td:nth-child(5) {
        min-width: 260px;
        max-width: 360px;
    }

    .history-row {
        cursor: pointer;
    }

    .history-scroll {
        max-height: 560px;
        overflow-y: auto;
    }

    .history-table thead th {
        position: sticky;
        top: 0;
        z-index: 2;
    }
    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 60px 20px;
        color: #6b7280;
    }

    .empty-icon {
        font-size: 4rem;
        color: #d1d5db;
        margin-bottom: 16px;
    }

    .empty-state h4 {
        color: #6b7280;
        margin-bottom: 8px;
        font-weight: 600;
    }

    .empty-state p {
        max-width: 400px;
        margin: 0 auto 20px;
    }

    /* Badges */
    .badge {
        padding: 6px 12px;
        font-weight: 500;
        font-size: 0.75rem;
        border-radius: 8px;
    }

    .time-badge {
        font-weight: 700;
    }

    .badge-pill {
        border-radius: 20px;
        padding: 4px 12px;
    }

    .badge-outline-primary {
        border: 1px solid #0f7a60;
        color: #0f7a60;
        background: transparent;
    }

    .badge-outline-secondary {
        border: 1px solid #6b7280;
        color: #6b7280;
        background: transparent;
    }

    /* Action Buttons */
    .btn-group-sm .btn {
        padding: 4px 12px;
        font-size: 0.8rem;
        border-radius: 6px;
    }

    .btn-outline-primary {
        border: 1px solid #0f7a60;
        color: #0f7a60;
    }

    .btn-outline-primary:hover {
        background: #0f7a60;
        color: white;
    }

    .btn-outline-success {
        border: 1px solid #10b981;
        color: #10b981;
    }

    .btn-outline-success:hover {
        background: #10b981;
        color: white;
    }

    /* Patient Info Chip */
    .patient-chip {
        display: inline-flex;
        align-items: center;
        background: #f3f4f6;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 0.85rem;
    }

    .patient-chip i {
        margin-right: 6px;
        color: #6b7280;
    }

    /* Responsive */
    @media (max-width: 768px) {
        .page-header {
            flex-direction: column;
            align-items: flex-start;
            gap: 12px;
        }
        
        .table-header {
            padding: 16px;
        }
        
        .table thead th,
        .table tbody td {
            padding: 12px 16px;
        }
        
        .stats-container {
            grid-template-columns: 1fr;
        }
    }
</style>



            <!-- Page Header -->
            <div class="page-header">
                <div class="d-flex align-items-center gap-3">
                    <img src="<?= BASE_URL ?>/public/images/imunisasi.png" alt="Icon Poli" style="width: 38px; height: 38px; object-fit: contain;">
                    <div>
                        <h1 class="mb-0">Riwayat Pemeriksaan</h1>
                        <p class="text-muted mb-0">
                            Selamat datang, <strong><?= htmlspecialchars($nama_user) ?></strong> &middot;
                            <i class="bi bi-calendar-check ms-1 me-1"></i><?= date('d F Y') ?>
                        </p>
                    </div>
                </div>
                <div class="d-none d-md-block">
                    <div class="badge bg-white shadow-sm text-dark border px-3 py-2 fs-6 rounded-pill">
                        <i class="bi bi-clock text-success me-2"></i><?= date('H:i') ?>
                    </div>
                </div>
            </div>

            <!-- Stats Cards -->
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-icon primary">
                        <i class="bi bi-file-text"></i>
                    </div>
                    <div class="stat-content">
                        <div class="value"><?= count($records) ?></div>
                        <div class="label">Total Pemeriksaan</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon warning">
                        <i class="bi bi-calendar-check"></i>
                    </div>
                    <div class="stat-content">
                        <div class="value">
                            <?= $tanggal ? date('d/m/Y', strtotime($tanggal)) : 'Semua' ?>
                        </div>
                        <div class="label">Tanggal Filter</div>
                    </div>
                </div>
            </div>

            <!-- Messages -->
            <?php if ($success_message): ?>
                <div class="alert alert-success d-flex align-items-center alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i>
                    <div><?= htmlspecialchars($success_message) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="alert alert-danger d-flex align-items-center alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <div><?= htmlspecialchars($error_message) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!$has_rekam_table): ?>
                <div class="alert alert-warning alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    Tabel <strong>rekam_medis</strong> belum tersedia. Silakan buat tabel terlebih dahulu.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php else: ?>
                <!-- Edit Form -->
<div class="filter-section">
    <div class="filter-header">
        <i class="bi bi-funnel"></i>
        <span>Filter Data Pemeriksaan</span>
    </div>
    <form method="get" class="filter-grid">
        <div>
            <label class="form-label">Tanggal Kunjungan</label>
            <input type="date" name="tanggal" value="<?= htmlspecialchars($tanggal) ?>" class="form-control filter-input">
        </div>
        <div>
            <label class="form-label">Cari Pasien</label>
            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control filter-input" placeholder="Nama, No RM, atau Nomor Antrian...">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-filter btn-filter-primary">
                <i class="bi bi-search"></i> Terapkan
            </button>
            <a href="riwayat_pemeriksaan.php" class="btn btn-filter btn-filter-outline">
                <i class="bi bi-arrow-clockwise"></i> Reset
            </a>
        </div>
    </form>
</div>

<!-- Data Table -->
                <div class="table-container">
                    <div class="table-header">
                        <h3>Daftar Riwayat Pemeriksaan</h3>
                        <?php if ($tanggal || $q): ?>
                            <div class="text-muted small mt-1">
                                <?php if ($tanggal): ?>Filter tanggal: <?= date('d F Y', strtotime($tanggal)) ?><?php endif; ?>
                                <?php if ($q): ?> | Kata kunci: "<?= htmlspecialchars($q) ?>"<?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="table-responsive history-scroll">
                        <table class="table table-hover align-middle history-table">
                            <thead>
                                <tr>
                                    <th>Tanggal</th>
                                    <th>No RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Antrian</th>
                                    <th>Diagnosa</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($records)): ?>
                                    <tr>
                                        <td colspan="5">
                                            <div class="empty-state">
                                                <div class="empty-icon">
                                                    <i class="bi bi-file-earmark-text"></i>
                                                </div>
                                                <h4>Belum Ada Data Pemeriksaan</h4>
                                                <p>Tidak ditemukan data pemeriksaan yang sesuai dengan filter Anda.</p>
                                                <?php if ($tanggal || $q): ?>
                                                    <a href="riwayat_pemeriksaan.php" class="btn btn-outline-primary">
                                                        <i class="bi bi-arrow-clockwise me-1"></i> Tampilkan Semua Data
                                                    </a>
                                                <?php else: ?>
                                                    <div class="text-muted small">Pasien yang telah diperiksa akan muncul di sini.</div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($records as $record): ?>
                                        <?php
                                        $tanggal_pemeriksaan = $record['updated_at'] ?: $record['created_at'];
                                        $diagnosa_text = trim((string)($record['diagnosa'] ?? ''));
                                        $diagnosa_short = $diagnosa_text !== ''
                                            ? substr($diagnosa_text, 0, 80) . (strlen($diagnosa_text) > 80 ? '...' : '')
                                            : '-';
                                        $umur_pasien = format_umur_riwayat($record['tgl_lahir'] ?? null);
                                        
                                        // Status badge based on completeness
                                        $has_resep = !empty(trim($record['resep'] ?? ''));
                                        $has_rujukan = !empty(trim($record['rujukan'] ?? ''));
                                        ?>
                                        <?php
                                        $hasil_attr = htmlspecialchars($record['hasil_pemeriksaan'] ?? '', ENT_QUOTES);
                                        $hasil_attr = str_replace(["\r", "\n"], ['&#13;', '&#10;'], $hasil_attr);
                                        $diagnosa_attr = htmlspecialchars($record['diagnosa'] ?? '', ENT_QUOTES);
                                        $diagnosa_attr = str_replace(["\r", "\n"], ['&#13;', '&#10;'], $diagnosa_attr);
                                        $tindakan_attr = htmlspecialchars($record['tindakan'] ?? '', ENT_QUOTES);
                                        $tindakan_attr = str_replace(["\r", "\n"], ['&#13;', '&#10;'], $tindakan_attr);
                                        $resep_attr = htmlspecialchars($record['resep'] ?? '', ENT_QUOTES);
                                        $resep_attr = str_replace(["\r", "\n"], ['&#13;', '&#10;'], $resep_attr);
                                        $rujukan_attr = htmlspecialchars($record['rujukan'] ?? '', ENT_QUOTES);
                                        $rujukan_attr = str_replace(["\r", "\n"], ['&#13;', '&#10;'], $rujukan_attr);
                                        $keluhan_attr = htmlspecialchars($record['keluhan'] ?? '', ENT_QUOTES);
                                        $keluhan_attr = str_replace(["\r", "\n"], ['&#13;', '&#10;'], $keluhan_attr);
                                        $tanggal_attr = htmlspecialchars($tanggal_pemeriksaan ? date('d/m/Y H:i', strtotime($tanggal_pemeriksaan)) : '-', ENT_QUOTES);
                                        $umur_attr = htmlspecialchars($umur_pasien, ENT_QUOTES);
                                        ?>
                                        <tr class="history-row" role="button" tabindex="0"
                                            data-id="<?= (int)$record['id'] ?>"
                                            data-pasien-id="<?= (int)$record['pasien_id'] ?>"
                                            data-nama="<?= htmlspecialchars($record['nama'] ?? '-', ENT_QUOTES) ?>"
                                            data-rm="<?= htmlspecialchars($record['no_rm'] ?? '-', ENT_QUOTES) ?>"
                                            data-umur="<?= $umur_attr ?>"
                                            data-jk="<?= htmlspecialchars($record['jk'] ?? '-', ENT_QUOTES) ?>"
                                            data-antrian="<?= htmlspecialchars($record['nomor_antrian'] ?? '-', ENT_QUOTES) ?>"
                                            data-tanggal="<?= $tanggal_attr ?>"
                                            data-poli="<?= htmlspecialchars($record['nama_poli'] ?? '-', ENT_QUOTES) ?>"
                                            data-pembayaran="<?= htmlspecialchars($record['jenis_pembayaran'] ?? '-', ENT_QUOTES) ?>"
                                            data-keluhan="<?= $keluhan_attr ?>"
                                            data-hasil="<?= $hasil_attr ?>"
                                            data-diagnosa="<?= $diagnosa_attr ?>"
                                            data-tindakan="<?= $tindakan_attr ?>"
                                            data-resep="<?= $resep_attr ?>"
                                            data-rujukan="<?= $rujukan_attr ?>"
                                            data-suhu="<?= htmlspecialchars($record['suhu'] ?? '', ENT_QUOTES) ?>"
                                            data-td-sistol="<?= htmlspecialchars($record['tekanan_sistol'] ?? '', ENT_QUOTES) ?>"
                                            data-td-diastol="<?= htmlspecialchars($record['tekanan_diastol'] ?? '', ENT_QUOTES) ?>"
                                            data-nadi="<?= htmlspecialchars($record['nadi'] ?? '', ENT_QUOTES) ?>"
                                            data-bb="<?= htmlspecialchars($record['berat_badan'] ?? '', ENT_QUOTES) ?>"
                                            data-tb="<?= htmlspecialchars($record['tinggi_badan'] ?? '', ENT_QUOTES) ?>"
                                            data-spo2="<?= htmlspecialchars($record['spo2'] ?? '', ENT_QUOTES) ?>"
                                            data-kehamilan="<?= htmlspecialchars($record['status_kehamilan'] ?? '', ENT_QUOTES) ?>">
                                            <td>
                                                <div class="fw-semibold"><?= htmlspecialchars($tanggal_pemeriksaan ? date('d/m/Y', strtotime($tanggal_pemeriksaan)) : '-') ?></div>
                                                <div class="text-muted small"><?= htmlspecialchars($tanggal_pemeriksaan ? date('H:i', strtotime($tanggal_pemeriksaan)) : '') ?></div>
                                            </td>
                                            <td>
                                                <span class="fw-semibold"><?= htmlspecialchars($record['no_rm'] ?? '-') ?></span>
                                            </td>
                                            <td>
                                                <div class="fw-semibold"><?= htmlspecialchars($record['nama'] ?? '-') ?></div>
                                                <?php if ($has_resep || $has_rujukan): ?>
                                                    <div class="d-flex gap-1 mt-1">
                                                        <?php if ($has_resep): ?>
                                                            <span class="badge bg-success bg-opacity-10 text-success badge-pill" style="font-size: 0.7rem;">
                                                                <i class="bi bi-capsule me-1"></i>Resep
                                                            </span>
                                                            <?php if (($record['external_count'] ?? 0) > 0): ?>
                                                                <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 badge-pill" style="font-size: 0.65rem;">
                                                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>STOK LUAR
                                                                </span>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                        <?php if ($has_rujukan): ?>
                                                            <span class="badge bg-info bg-opacity-10 text-info badge-pill" style="font-size: 0.7rem;">
                                                                <i class="bi bi-hospital me-1"></i>Rujukan
                                                            </span>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-primary bg-opacity-10 text-primary"><?= htmlspecialchars($record['nomor_antrian'] ?? '-') ?></span>
                                            </td>
                                            <td>
                                                <?php if ($diagnosa_text !== ''): ?>
                                                    <div class="text-truncate" style="max-width: 300px;" title="<?= htmlspecialchars($diagnosa_text) ?>">
                                                        <?= htmlspecialchars($diagnosa_short) ?>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <?php if (!empty($records)): ?>
                        <div class="table-footer border-top bg-light p-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-muted small">
                                    Menampilkan <strong><?= count($records) ?></strong> data pemeriksaan
                                </div>
                                <?php if (count($records) > 10): ?>
                                    <nav aria-label="Page navigation">
                                        <ul class="pagination pagination-sm mb-0">
                                            <li class="page-item"><a class="page-link" href="#">←</a></li>
                                            <li class="page-item active"><a class="page-link" href="#">1</a></li>
                                            <li class="page-item"><a class="page-link" href="#">→</a></li>
                                        </ul>
                                    </nav>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var openModal = function(row) {
        var pasienId = row.dataset.pasienId || '';
        if (!pasienId) {
            return;
        }
        var target = 'rekam_medis_pasien.php?id=' + encodeURIComponent(pasienId);
        if (reduceMotion) {
            window.location.href = target;
            return;
        }
        document.body.classList.add('page-fade-out');
        setTimeout(function() {
            window.location.href = target;
        }, 200);
    };

    var rows = document.querySelectorAll('.history-row');
    rows.forEach(function(row) {
        row.addEventListener('click', function() {
            openModal(row);
        });
        row.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openModal(row);
            }
        });
    });

    
});
</script>

<?php require_once $ROOT . '/partials/footer_poli.php'; ?>




















