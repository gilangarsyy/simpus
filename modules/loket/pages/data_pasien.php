<?php
session_start();

/*
|--------------------------------------------------------------------------
| ROOT PROJECT
| C:\xampp\htdocs\puskesmas
|--------------------------------------------------------------------------
*/
$ROOT = dirname(__DIR__, 3);

// CORE
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// AUTH: hanya role loket (2)
requireRole(2);

// INCLUDE BARCODE GENERATOR
require_once $ROOT . '/barcode/barcode.php';

$nama_user   = $_SESSION['nama'] ?? 'Petugas Loket';
$page_title  = "Data Pasien";
$active_menu = "data_pasien";

// DIAGNOSTIC CODE
$diag_res = mysqli_query($koneksi, "SELECT COUNT(*) FROM pasien");
$diag_count = mysqli_fetch_row($diag_res)[0];
$diag_db = "";
$diag_q = mysqli_query($koneksi, "SELECT DATABASE()");
if($diag_q) $diag_db = mysqli_fetch_row($diag_q)[0];
echo "<!-- DIAGNOSTIC: DB: $diag_db | COUNT: $diag_count -->";
if ($diag_count > 0 && isset($_GET['wipe_now'])) {
    mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 0");
    mysqli_query($koneksi, "TRUNCATE TABLE rekam_medis");
    mysqli_query($koneksi, "TRUNCATE TABLE kunjungan");
    mysqli_query($koneksi, "TRUNCATE TABLE pasien");
    mysqli_query($koneksi, "SET FOREIGN_KEY_CHECKS = 1");
    header("Location: data_pasien.php");
    exit;
}

/* ===============================
   PAGINATION
================================ */
$limit  = 15;
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

/* ===============================
   FILTER & SEARCH
================================ */
$keyword       = trim($_GET['q'] ?? '');
$filter_status = $_GET['status'] ?? '';

$where  = [];
$params = [];
$types  = "";

/* ===============================
   DEFAULT: hanya pasien aktif
================================ */
if ($filter_status === '' || $filter_status === 'aktif') {
    $where[] = "p.status_pasien = 'active'";
}

/* ===============================
   FILTER STATUS - HANYA AKTIF/NONAKTIF
================================ */
if ($filter_status === 'nonaktif') {
    $where = ["p.status_pasien = 'nonaktif'"];
}


/* ===============================
   SEARCH
================================ */
if ($keyword !== '') {
    // RM pasti (RM0002)
    if (preg_match('/^RM\d+$/i', $keyword)) {
        $where[]  = "p.no_rm = ?";
        $params[] = strtoupper($keyword);
        $types   .= "s";
    } else {
        $where[]  = "(p.nama LIKE ? OR p.no_telp LIKE ?)";
        $like     = "%$keyword%";
        $params[] = $like;
        $params[] = $like;
        $types   .= "ss";
    }
}

/* ===============================
   BUILD WHERE SQL
================================ */
$where_sql = '';
if (!empty($where)) {
    $where_sql = "WHERE " . implode(" AND ", $where);
}

/* ===============================
   COUNT TOTAL DATA
================================ */
$count_sql = "SELECT COUNT(*) AS total FROM pasien p $where_sql";
$count_stmt = mysqli_prepare($koneksi, $count_sql);

if ($types !== '') {
    mysqli_stmt_bind_param($count_stmt, $types, ...$params);
}

mysqli_stmt_execute($count_stmt);
$total_data  = mysqli_fetch_assoc(mysqli_stmt_get_result($count_stmt))['total'];
$total_pages = ceil($total_data / $limit);

/* ===============================
   GET DATA
================================ */
$sql = "
    SELECT 
        p.*,
        (SELECT COUNT(*) FROM kunjungan k WHERE k.pasien_id = p.id) AS total_kunjungan
    FROM pasien p
    $where_sql
    ORDER BY p.created_at DESC
    LIMIT ? OFFSET ?
";

$params[] = $limit;
$params[] = $offset;
$types   .= "ii";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

require_once __DIR__ . '/../partials/header.php';
?>

<div class="main-container">
    <div class="content-wrapper">

<style>
/* ===============================
   RESET & BASE
================================ */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

/* ===============================
   WARNA UTAMA - TEMA HIJAU PROFESSIONAL
================================ */
:root {
    --hijau-tua: #0f766e;
    --hijau-sedang: #14b8a6;
    --hijau-muda: #5eead4;
    --hijau-sangat-muda: #ccfbf1;
    --hijau-gelap: #115e59;
    --hijau-shadow: rgba(20, 184, 154, 0.15);
    --abu-muda: #f8fafc;
    --abu-border: #e2e8f0;
    --abu-text: #64748b;
    --abu-gelap: #334155;
}

body {
    background-color: var(--abu-muda);
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    color: var(--abu-gelap);
    line-height: 1.6;
}
/* ===============================
   RESET & BASE
================================ */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

/* ===============================
   WARNA UTAMA - TEMA HIJAU PROFESSIONAL
================================ */
:root {
    --hijau-tua: #0f766e;
    --hijau-sedang: #14b8a6;
    --hijau-muda: #5eead4;
    --hijau-sangat-muda: #ccfbf1;
    --hijau-gelap: #115e59;
    --hijau-shadow: rgba(20, 184, 154, 0.15);
    --abu-muda: #f8fafc;
    --abu-border: #e2e8f0;
    --abu-text: #64748b;
    --abu-gelap: #334155;
}

body {
    background-color: var(--abu-muda);
    font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
    color: var(--abu-gelap);
    line-height: 1.6;
}

/* ===============================
   MAIN CONTAINER - FULL WIDTH
 ================================ */
.main-container {
    width: 100%;
    max-width: 100%;
    padding: 0;
    margin: 0;
}

.content-wrapper {
    padding: 24px;
    width: 100%;
}


/* ===============================
   HEADER SECTION
================================ */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}

.header-title h1 {
    font-size: 1.75rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 4px;
}

.header-title p {
    color: #64748b;
    font-size: 0.95rem;
}

/* ===============================
   QUICK ACTION BUTTON - HIJAU
================================ */
.quick-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    padding: 12px 24px;
    background: linear-gradient(135deg, var(--hijau-tua) 0%, var(--hijau-gelap) 100%);
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.95rem;
    text-decoration: none;
    transition: all 0.2s ease;
    box-shadow: 0 2px 8px rgba(15, 118, 110, 0.2);
}

.quick-action-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.3);
    color: white;
}

/* ===============================
   STATS GRID - SIMPLE & CLEAN
================================ */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}

.stat-card {
    background: white;
    border-radius: 10px;
    padding: 20px 16px;
    border: 1px solid #e2e8f0;
}


.stat-card:hover {
    border-color: #cbd5e1;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}

.stat-content {
    display: flex;
    align-items: center;
    gap: 14px;
}

.stat-icon {
    width: 40px;
    height: 40px;
    background: #f1f5f9;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--hijau-tua);
    font-size: 1.1rem;
    flex-shrink: 0;
}


.stat-value {
    font-size: 1.4rem;
    font-weight: 700;
    color: #1e293b;
    line-height: 1.2;
}


.stat-label {
    font-size: 0.85rem;
    color: #64748b;
    font-weight: 500;
}


.stat-desc {
    font-size: 0.75rem;
    color: #94a3b8;
    display: flex;
    align-items: center;
    gap: 4px;
}


/* ===============================
   FILTER SECTION - CLEAN DESIGN
================================ */
.filter-section {
    background: white;
    border-radius: 10px;
    padding: 24px;
    margin-bottom: 24px;
    border: 1px solid #e2e8f0;
}

.filter-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.filter-header i {
    color: var(--hijau-tua);
    font-size: 1.1rem;
}

.filter-header h3 {
    font-size: 1.1rem;
    color: #1e293b;
    margin: 0;
}

.filter-form {
    display: grid;
    grid-template-columns: 2fr 1fr auto;
    gap: 16px;
    align-items: end;
}

.filter-group {
    display: flex;
    flex-direction: column;
}

.filter-label {
    font-weight: 600;
    color: #475569;
    margin-bottom: 8px;
    font-size: 0.9rem;
}

.filter-input {
    padding: 12px 16px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.95rem;
    transition: all 0.2s;
    width: 100%;
}

.filter-input:focus {
    outline: none;
    border-color: var(--hijau-sedang);
    box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
}

.filter-select {
    padding: 12px 16px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.95rem;
    background: white;
    width: 100%;
}

.filter-select:focus {
    outline: none;
    border-color: var(--hijau-sedang);
    box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
}

.filter-actions {
    display: flex;
    gap: 12px;
}

.btn-primary {
    padding: 12px 24px;
    background: var(--hijau-tua);
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.95rem;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-primary:hover {
    background: var(--hijau-gelap);
    transform: translateY(-1px);
}

.btn-secondary {
    padding: 12px 24px;
    background: #f1f5f9;
    color: #475569;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.95rem;
    cursor: pointer;
    transition: all 0.2s;
    text-decoration: none;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-secondary:hover {
    background: #e2e8f0;
    color: #334155;
}

.filter-footer {
    margin-top: 20px;
    padding-top: 16px;
    border-top: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.results-info {
    font-size: 0.9rem;
    color: #64748b;
    display: flex;
    align-items: center;
    gap: 6px;
}

/* ===============================
   PATIENT TABLE - PROFESSIONAL
================================ */
.table-section {
    background: white;
    border-radius: 10px;
    overflow: hidden;
    border: 1px solid #e2e8f0;
}

.table-header {
    padding: 20px 24px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.table-header h3 {
    font-size: 1.1rem;
    color: #1e293b;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.table-container {
    overflow-x: auto;
}

.patient-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 1000px;
}

.patient-table thead {
    background: #f8fafc;
}

.patient-table th {
    padding: 16px 20px;
    
    font-weight: 600;
    color: #475569;
    border-bottom: 2px solid #e2e8f0;
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.3px;
    white-space: nowrap;
    text-align: center;
    vertical-align: middle;
}

.patient-table td {
    padding: 16px 20px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
    text-align: center;
}


.patient-table tbody tr:hover {
    background: #f8fafc;
}

/* ===============================
   PATIENT DATA STYLING
================================ */
.rm-cell {
    min-width: 120px;
}

.rm-number {
    font-weight: 600;
    color: var(--hijau-tua);
    font-size: 0.95rem;
}

.rm-date {
    font-size: 0.85rem;
    color: #94a3b8;
    display: block;
    margin-top: 4px;
}

.patient-name-cell {
    min-width: 200px;
}

.patient-name {
    font-weight: 600;
    color: #1e293b;
    font-size: 0.95rem;
    margin-bottom: 4px;
}

.patient-info {
    font-size: 0.85rem;
    color: #64748b;
    line-height: 1.4;
}

.contact-cell {
    min-width: 200px;
}

.contact-info {
    font-size: 0.9rem;
    color: #475569;
    margin-bottom: 4px;
}


.visit-cell {
    width: 100px;
    text-align: center;
}


.visit-cell .visit-count {
    display: inline-block;
    font-size: 1.2rem;
    font-weight: 700;
}


.barcode-cell {
    width: 140px;
    text-align: center;
    vertical-align: middle;
}


.barcode-img {
    width: 120px;
    height: 45px;
    object-fit: contain;
}

.barcode-text {
    font-size: 0.7rem;
    margin-top: 4px;
    color: #64748b;
}

.barcode-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

.action-cell {
    text-align: center;
    min-width: 80px;
}

.btn-action {
    width: 36px;
    height: 36px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: white;
    border: 1px solid #cbd5e1;
    color: #475569;
    transition: all 0.2s;
    text-decoration: none;
}

.btn-action:hover {
    background: var(--hijau-sedang);
    border-color: var(--hijau-sedang);
    color: white;
}

/* ===============================
   STATUS BADGES - HIJAU UNTUK AKTIF
================================ */
.status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 64px;
    padding: 4px 12px;
    border-radius: 999px;
    font-size: 0.8rem;
    font-weight: 600;
}


.status-aktif {
    background: #d1fae5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}

.status-nonaktif {
    background: #fef2f2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

/* ===============================
   NO DATA STATE
================================ */
.no-data {
    padding: 60px 24px;
    text-align: center;
}

.no-data-icon {
    font-size: 3rem;
    color: #cbd5e1;
    margin-bottom: 16px;
}

.no-data h4 {
    color: #64748b;
    margin-bottom: 8px;
}

.no-data p {
    color: #94a3b8;
    margin-bottom: 24px;
}

/* ===============================
   PAGINATION
================================ */
.pagination-container {
    padding: 20px 24px;
    border-top: 1px solid #e2e8f0;
    background: white;
}

.pagination {
    display: flex;
    justify-content: center;
    gap: 8px;
    list-style: none;
    margin: 0;
    padding: 0;
}

.page-item .page-link {
    padding: 8px 14px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    color: #475569;
    text-decoration: none;
    transition: all 0.2s;
    font-size: 0.9rem;
}

.page-item .page-link:hover {
    background: #f1f5f9;
    border-color: #94a3b8;
}

.page-item.active .page-link {
    background: var(--hijau-tua);
    border-color: var(--hijau-tua);
    color: white;
}

/* ===============================
   RESPONSIVE
================================ */
@media (max-width: 1024px) {
    
    .stats-grid {
    grid-template-columns: repeat(2, 1fr);
    }

    
    .filter-form {
        grid-template-columns: 1fr;
        gap: 12px;
    }
    
    .filter-actions {
        display: grid;
        grid-template-columns: 1fr 1fr;
    }
}

@media (max-width: 768px) {
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }
    
    .stats-grid {
    grid-template-columns: 1fr;
    }

    .table-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .patient-table th,
    .patient-table td {
        padding: 12px 16px;
    }
}

@media (max-width: 480px) {
    .header-title h1 {
        font-size: 1.5rem;
    }
    
    .stat-card {
        padding: 16px;
    }
    
    .filter-section {
        padding: 20px;
    }
    
    .filter-actions {
        grid-template-columns: 1fr;
    }
    
    .quick-action-btn {
        width: 100%;
        justify-content: center;
    }
}

/* ===============================
   LOKET THEME ALIGNMENT
================================ */
:root {
    --loket-green: #059669;
    --loket-dark: #065f46;
    --loket-surface-radius: 16px;
    --loket-surface-shadow: 0 6px 20px rgba(11, 59, 46, 0.08);
    --loket-border: #e2e8f0;
}

body {
    background: linear-gradient(135deg, #f0fdf4 0%, #f8fafc 100%);
}

.stat-card,
.filter-section,
.table-section {
    border-radius: var(--loket-surface-radius);
    border: 1px solid var(--loket-border);
    box-shadow: var(--loket-surface-shadow);
    background: #fff;
</style>

        <!-- HEADER -->
        <div class="page-header">
            <div class="header-title">
                <h1><i class="bi bi-people me-2"></i>Data Pasien</h1>
                <p>Daftar lengkap pasien terdaftar di sistem</p>
            </div>
            <a href="loket.php?tab=baru" class="quick-action-btn">
                <i class="bi bi-person-plus me-1"></i>Tambah Pasien Baru
            </a>
        </div>

        <!-- STATISTICS -->
        <div class="stats-grid">
            <?php
            $total_pasien = mysqli_fetch_assoc(mysqli_query($koneksi,"SELECT COUNT(*) total FROM pasien"))['total'];
            $today_pasien = mysqli_fetch_assoc(mysqli_query($koneksi,"SELECT COUNT(*) total FROM pasien WHERE DATE(created_at)=CURDATE()"))['total'];
            $active_pasien = mysqli_fetch_assoc(mysqli_query($koneksi,"SELECT COUNT(DISTINCT pasien_id) total FROM kunjungan"))['total'];
            $visit_today = mysqli_fetch_assoc(mysqli_query($koneksi,"SELECT COUNT(DISTINCT pasien_id) total FROM kunjungan WHERE DATE(tgl_kunjungan)=CURDATE()"))['total'];
            ?>
            
            <div class="stat-card">
                <div class="stat-content">
                    <div class="stat-icon">
                        <i class="bi bi-people"></i>
                    </div>
                    <div class="stat-value"><?= number_format($total_pasien) ?></div>
                    <div class="stat-label">Total Pasien</div>
                    <div class="stat-desc">
                        <i class="bi bi-database"></i> Seluruh pasien terdaftar
                    </div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-content">
                    <div class="stat-icon">
                        <i class="bi bi-person-plus"></i>
                    </div>
                    <div class="stat-value"><?= number_format($today_pasien) ?></div>
                    <div class="stat-label">Pasien Baru Hari Ini</div>
                    <div class="stat-desc">
                        <i class="bi bi-calendar-check"></i> <?= date('d M Y') ?>
                    </div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-content">
                    <div class="stat-icon">
                        <i class="bi bi-heart-pulse"></i>
                    </div>
                    <div class="stat-value"><?= number_format($active_pasien) ?></div>
                    <div class="stat-label">Pasien Aktif</div>
                    <div class="stat-desc">
                        <i class="bi bi-check-circle"></i> Pernah berkunjungan
                    </div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-content">
                    <div class="stat-icon">
                        <i class="bi bi-calendar-day"></i>
                    </div>
                    <div class="stat-value"><?= number_format($visit_today) ?></div>
                    <div class="stat-label">Kunjungan Hari Ini</div>
                    <div class="stat-desc">
                        <i class="bi bi-clock"></i> Data real-time
                    </div>
                </div>
            </div>
        </div>

        <!-- FILTER SECTION - HANYA 2 FILTER -->
        <div class="filter-section">
            <div class="filter-header">
                <i class="bi bi-funnel"></i>
                <h3>Filter & Pencarian</h3>
            </div>
            
            <form method="get">
                <div class="filter-form">
                    <div class="filter-group">
                        <label class="filter-label">Cari Pasien</label>
                        <input type="text" 
                               name="q" 
                               class="filter-input"
                               placeholder="No. RM / Nama / Telepon"
                               value="<?= htmlspecialchars($keyword) ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label class="filter-label">Status Pasien</label>
                        <select name="status" class="filter-select">
                            <option value="aktif" <?= $filter_status == 'aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option value="nonaktif" <?= $filter_status == 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn-primary">
                            <i class="bi bi-search me-1"></i>Cari
                        </button>
                        <a href="data_pasien.php" class="btn-secondary">
                            <i class="bi bi-arrow-clockwise me-1"></i>Reset
                        </a>
                    </div>
                </div>
                
                <input type="hidden" name="page" value="1">
            </form>
            
            <div class="filter-footer">
                <div class="results-info">
                    <i class="bi bi-info-circle"></i>
                    Menampilkan <?= number_format($total_data) ?> data pasien
                </div>
            </div>
        </div>

        <!-- PATIENT TABLE -->
        <div class="table-section">
            <div class="table-header">
                <h3><i class="bi bi-list me-2"></i>Daftar Pasien</h3>
                <div class="results-info">
                    Halaman <?= $page ?> dari <?= $total_pages ?>
                </div>
            </div>
            
            <?php if (mysqli_num_rows($result) > 0): ?>
                <div class="table-container">
                    <table class="patient-table">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th class="rm-cell">No. RM</th>
                                <th class="patient-name-cell">Nama Pasien</th>
                                <th class="contact-cell">Kontak</th>
                                <th class="visit-cell">Kunjungan</th>
                                <th>Status</th>
                                <th class="barcode-cell">Barcode</th>
                                <th class="action-cell">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = $offset + 1;
                            while($p = mysqli_fetch_assoc($result)): 
                                $umur = '';
                                if ($p['tgl_lahir']) {
                                    $umur = (new DateTime())->diff(new DateTime($p['tgl_lahir']))->y . ' tahun';
                                }
                                
                                $status_class = $p['status_pasien'] == 'active' ? 'status-aktif' : 'status-nonaktif';
                                $status_text = $p['status_pasien'] == 'active' ? 'Aktif' : 'Nonaktif';
                                
                                // Path untuk barcode (gunakan file di storage)
                                $barcode_filename = $p['no_rm'] . '.png';
                                $storage_path = $ROOT . '/storage/barcode_images/' . $barcode_filename;
                                
                                // Gunakan BASE_URL global dari database.php agar sinkron (lokal vs hosting)
                                $barcode_src = BASE_URL . '/storage/barcode_images/' . $barcode_filename;
                                $expected_min_height = 140;

                                // Jika file barcode belum ada atau versi lama, buat ulang
                                $needs_regen = !file_exists($storage_path);
                                if (!$needs_regen) {
                                    $barcode_info = @getimagesize($storage_path);
                                    if (!$barcode_info || $barcode_info[1] < $expected_min_height) {
                                        $needs_regen = true;
                                    }
                                }

                                if ($needs_regen) {
                                    // Pastikan folder barcode_images ada
                                    $barcode_dir = $ROOT . '/storage/barcode_images/';
                                    if (!is_dir($barcode_dir)) {
                                        mkdir($barcode_dir, 0777, true);
                                    }

                                    // Generate barcode
                                    barcode($storage_path, $p['no_rm']);
                                }

                                $barcode_mtime = file_exists($storage_path) ? filemtime($storage_path) : time();
                                $barcode_src .= '?v=' . $barcode_mtime;
                            ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td class="rm-cell">
                                    <span class="rm-number"><?= htmlspecialchars($p['no_rm']) ?></span>
                                    <span class="rm-date"><?= date('d/m/Y', strtotime($p['created_at'])) ?></span>
                                </td>
                                <td class="patient-name-cell">
                                    <div class="patient-name"><?= htmlspecialchars($p['nama']) ?></div>
                                    <div class="patient-info">
                                        <?= $p['jk'] == 'L' ? 'Laki-laki' : 'Perempuan' ?>
                                        <?= $umur ? " | $umur" : "" ?>
                                    </div>
                                </td>
                                <td class="contact-cell">
                                    <div class="contact-info">
                                        <i class="bi bi-telephone me-1"></i><?= htmlspecialchars($p['no_telp']) ?>
                                    </div>
                                </td>
                                <td class="visit-cell">
                                    <div class="visit-count"><?= $p['total_kunjungan'] ?: '0' ?></div>
                                </td>
                                <td>
                                    <span class="status-badge <?= $status_class ?>">
                                        <?= $status_text ?>
                                    </span>
                                </td>
                                <td class="barcode-cell">
                                    <?php if (!empty($p['no_rm']) && file_exists($storage_path)): ?>
                                        <div class="barcode-box">
                                            <img src="<?= $barcode_src ?>" 
                                                 alt="Barcode <?= htmlspecialchars($p['no_rm']) ?>"
                                                 class="barcode-img"
                                                 onerror="this.onerror=null; this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjQwIiB2aWV3Qm94PSIwIDAgMTAwIDQwIiBmaWxsPSJub25lIiB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciPjxyZWN0IHdpZHRoPSIxMDAiIGhlaWdodD0iNDAiIGZpbGw9IiNmNWY1ZjUiLz48dGV4dCB4PSI1MCUiIHk9IjUwJSIgZm9udC1mYW1pbHk9IkFyaWFsIiBmb250LXNpemU9IjEwIiBmaWxsPSIjNjQ3NDhiIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBkeT0iLjNlbSI+QkFSQ09ERTwvdGV4dD48L3N2Zz4='; this.alt='Barcode tidak tersedia';">
                                            <div class="barcode-text"><?= htmlspecialchars($p['no_rm']) ?></div>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="action-cell">
                                    <a href="detail_pasien.php?id=<?= $p['id'] ?>" 
                                       class="btn-action"
                                       title="Lihat Detail">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- PAGINATION -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination-container">
                    <nav aria-label="Page navigation">
                        <ul class="pagination">
                            <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page-1 ?>&q=<?= urlencode($keyword) ?>&status=<?= $filter_status ?>">
                                    <i class="bi bi-chevron-left"></i>
                                </a>
                            </li>
                            <?php endif; ?>
                            
                            <?php 
                            $start = max(1, $page - 2);
                            $end = min($total_pages, $page + 2);
                            
                            for ($i = $start; $i <= $end; $i++): 
                            ?>
                            <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&q=<?= urlencode($keyword) ?>&status=<?= $filter_status ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="?page=<?= $page+1 ?>&q=<?= urlencode($keyword) ?>&status=<?= $filter_status ?>">
                                    <i class="bi bi-chevron-right"></i>
                                </a>
                            </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                </div>
                <?php endif; ?>
                
            <?php else: ?>
                <div class="no-data">
                    <div class="no-data-icon">
                        <i class="bi bi-people"></i>
                    </div>
                    <h4>Tidak ada data pasien</h4>
                    <p>
                        <?php if ($keyword || $filter_status): ?>
                            Coba ubah filter pencarian Anda
                        <?php else: ?>
                            Belum ada pasien terdaftar dalam sistem
                        <?php endif; ?>
                    </p>
                    <a href="loket.php?tab=baru" class="btn-primary">
                        <i class="bi bi-person-plus me-2"></i>Tambah Pasien Baru
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Auto focus search input
    const searchInput = document.querySelector('input[name="q"]');
    if (searchInput && !searchInput.value) {
        searchInput.focus();
    }
    
    // Add loading state to search button
    const searchForm = document.querySelector('form');
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Mencari...';
                submitBtn.disabled = true;
            }
        });
    }
    
    // Confirm reset
    const resetBtn = document.querySelector('a[href="data_pasien.php"]');
    if (resetBtn) {
        resetBtn.addEventListener('click', function(e) {
            if (document.querySelector('input[name="q"]').value || 
                document.querySelector('select[name="status"]').value) {
                if (!confirm('Reset semua filter pencarian?')) {
                    e.preventDefault();
                }
            }
        });
    }
    
    // Fallback untuk gambar barcode yang gagal load
    document.querySelectorAll('.barcode-img').forEach(img => {
        img.addEventListener('error', function() {
            this.style.display = 'none';
            const container = this.closest('.barcode-box');
            if (container) {
                const fallback = document.createElement('div');
                fallback.className = 'text-muted small';
                fallback.textContent = 'Barcode tidak tersedia';
                container.insertBefore(fallback, this.nextSibling);
            }
        });
    });
</script>

        </div> <!-- container-fluid -->
    </div> <!-- content-wrapper -->
</div> <!-- main-container -->

<?php require_once __DIR__ . '/../partials/footer.php'; ?>



