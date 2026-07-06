<?php
session_start();
require_once __DIR__ . '/../../../app/config/database.php';



/* ===============================
   AUTH LOKET
================================ */
if (!isset($_SESSION['user_id']) || ($_SESSION['role_id'] ?? 0) != 2) {
    header("Location: " . BASE_URL . "/login.php");
    exit;
}


$page_title  = "Riwayat Pelayanan Loket";
$active_menu = "riwayat";


/* ===============================
   FILTER POLI
================================ */
$filter_date = $_GET['tanggal'] ?? '';
$kategori = $_GET['kategori'] ?? 'kunjungan_baru';

// ===============================
// PAGINATION CONFIG
// ===============================
$perPage = 50;

$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $perPage;


/* ===============================
   GET RIWAYAT LOKET BERDASARKAN KATEGORI
================================ */
$riwayat_rows = [];
$totalData = 0;

if ($kategori === 'pasien_baru') {
    $where = "WHERE 1=1";
    if ($filter_date) {
        $where .= " AND DATE(p.created_at) = '" . mysqli_real_escape_string($koneksi, $filter_date) . "'";
    }

    $countSql = "SELECT COUNT(*) AS total FROM pasien p $where";
    $countResult = mysqli_query($koneksi, $countSql);
    $totalData = (int)mysqli_fetch_assoc($countResult)['total'];
    $totalPages = ceil($totalData / $perPage);

    $sql = "
        SELECT p.id, p.nama AS nama_pasien, p.no_rm, p.created_at
        FROM pasien p
        $where
        ORDER BY p.created_at DESC
        LIMIT $perPage OFFSET $offset
    ";
    $result = mysqli_query($koneksi, $sql);
    while ($r = mysqli_fetch_assoc($result)) {
        $riwayat_rows[] = [
            'nama_pasien' => $r['nama_pasien'] ?? '',
            'no_rm' => $r['no_rm'] ?? '',
            'nomor_antrian' => '',
            'status' => 'pasien_baru',
            'tgl_kunjungan' => $r['created_at'] ?? null
        ];
    }
} elseif ($kategori === 'antrian_ulang') {
    $where = "WHERE k.status = 'terlewat' AND k.nomor_antrian IS NOT NULL";
    if ($filter_date) {
        $where .= " AND DATE(k.tgl_kunjungan) = '" . mysqli_real_escape_string($koneksi, $filter_date) . "'";
    }

    $countSql = "
        SELECT COUNT(*) AS total
        FROM kunjungan k
        LEFT JOIN pasien p ON k.pasien_id = p.id
        $where
    ";
    $countResult = mysqli_query($koneksi, $countSql);
    $totalData = (int)mysqli_fetch_assoc($countResult)['total'];
    $totalPages = ceil($totalData / $perPage);

    $sql = "
        SELECT k.tgl_kunjungan, k.nomor_antrian, p.nama AS nama_pasien, p.no_rm
        FROM kunjungan k
        LEFT JOIN pasien p ON k.pasien_id = p.id
        $where
        ORDER BY k.tgl_kunjungan DESC
        LIMIT $perPage OFFSET $offset
    ";
    $result = mysqli_query($koneksi, $sql);
    while ($r = mysqli_fetch_assoc($result)) {
        $riwayat_rows[] = [
            'nama_pasien' => $r['nama_pasien'] ?? '',
            'no_rm' => $r['no_rm'] ?? '',
            'nomor_antrian' => $r['nomor_antrian'] ?? '',
            'status' => 'antrian_ulang',
            'tgl_kunjungan' => $r['tgl_kunjungan'] ?? null
        ];
    }
} else {
    $where = "WHERE 1=1";
    if ($filter_date) {
        $where .= " AND DATE(k.tgl_kunjungan) = '" . mysqli_real_escape_string($koneksi, $filter_date) . "'";
    }

    $countSql = "
        SELECT COUNT(*) AS total
        FROM kunjungan k
        LEFT JOIN pasien p ON k.pasien_id = p.id
        $where
    ";
    $countResult = mysqli_query($koneksi, $countSql);
    $totalData = (int)mysqli_fetch_assoc($countResult)['total'];
    $totalPages = ceil($totalData / $perPage);

    $sql = "
        SELECT k.tgl_kunjungan, k.nomor_antrian, p.nama AS nama_pasien, p.no_rm
        FROM kunjungan k
        LEFT JOIN pasien p ON k.pasien_id = p.id
        $where
        ORDER BY k.tgl_kunjungan DESC
        LIMIT $perPage OFFSET $offset
    ";
    $result = mysqli_query($koneksi, $sql);
    while ($r = mysqli_fetch_assoc($result)) {
        $riwayat_rows[] = [
            'nama_pasien' => $r['nama_pasien'] ?? '',
            'no_rm' => $r['no_rm'] ?? '',
            'nomor_antrian' => $r['nomor_antrian'] ?? '',
            'status' => 'kunjungan_baru',
            'tgl_kunjungan' => $r['tgl_kunjungan'] ?? null
        ];
    }
}








require_once __DIR__ . '/../partials/header.php';
?>

<style>
/* ===============================
   RESET & BASE - SAMA DENGAN DATA PASIEN
================================ */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background-color: #f8fafc;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    color: #334155;
    line-height: 1.5;
}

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
   WARNA UTAMA - SAMA DENGAN DATA PASIEN
================================ */
:root {
    --hijau-tua: #0f766e;
    --hijau-sedang: #14b8a6;
    --hijau-muda: #5eead4;
    --hijau-sangat-muda: #ccfbf1;
    --hijau-gelap: #115e59;
    --biru-tua: #1d4ed8;
    --biru-muda: #60a5fa;
    --kuning-tua: #d97706;
    --kuning-muda: #fbbf24;
    --merah-tua: #dc2626;
    --merah-muda: #fca5a5;
}

/* ===============================
   STATUS BADGE - RIWAYAT
================================ */
.status-badge {
    padding: 6px 14px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: capitalize;
    display: inline-block;
}

/* selesai */
.status-selesai {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #86efac;
}

/* lewat / batal */
.status-lewat {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.status-pasien_baru {
    background: #e0f2fe;
    color: #0369a1;
    border: 1px solid #bae6fd;
}

.status-kunjungan_baru {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #86efac;
}

.status-antrian_ulang {
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fde68a;
}



/* ===============================
   TABLE RIWAYAT LOKET
================================ */

.td-limit {
    max-width: 180px;        
    white-space: nowrap;     
    overflow: hidden;        
    text-overflow: ellipsis; 
}

.table-section {
    background: white;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    padding: 24px;
}

.table-header {
    margin-bottom: 16px;
}

.table-header h3 {
    font-size: 1.1rem;
    font-weight: 700;
    color: #1e293b;
    display: flex;
    align-items: center;
    gap: 10px;
}
.table-container {
    overflow-x: auto;
    max-height: 420px;      
    overflow-y: auto;       
}

.table-scroll {
    max-height: 520px;        /* batas tinggi */
    overflow-y: auto;         /* scroll ke bawah */
    border-radius: 12px;
}

/* scrollbar lebih halus (opsional) */
.table-scroll::-webkit-scrollbar {
    width: 8px;
}
.table-scroll::-webkit-scrollbar-thumb {
    background: #cbd5e1;
    border-radius: 6px;
}
.table-scroll::-webkit-scrollbar-thumb:hover {
    background: #94a3b8;
}


.patient-table {
    width: 100%;
    border-collapse: collapse;
}

.patient-table thead th {
    background: #f8fafc;
    text-align: left;
    font-size: 0.8rem;
    font-weight: 700;
    color: #475569;
    padding: 12px 14px;
    border-bottom: 1px solid #e2e8f0;
    position: sticky;
    top: 0;
    z-index: 2;
}

.patient-table tbody td {
    padding: 12px 14px;
    font-size: 0.9rem;
    color: #334155;
    border-bottom: 1px solid #f1f5f9;
}

.patient-table tbody tr:hover {
    background: #f8fafc;
}

.patient-table tbody tr:last-child td {
    border-bottom: none;
}

.text-center {
    text-align: center;
}

.text-muted {
    color: #94a3b8;
}


/* ===============================
   PAGE HEADER - SESUAI DATA PASIEN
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
    display: flex;
    align-items: center;
    gap: 12px;
}

.header-title p {
    color: #64748b;
    font-size: 0.95rem;
}

/* ===============================
   STATS GRID - SAMA DENGAN DATA PASIEN
================================ */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    gap: 20px;
    margin-bottom: 32px;
}

.stat-card {
    background: white;
    border-radius: 10px;
    padding: 20px;
    border: 1px solid #e2e8f0;
    transition: all 0.2s ease;
}

.stat-card:hover {
    border-color: #cbd5e1;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}

.stat-content {
    display: flex;
    flex-direction: column;
    height: 100%;
}

.stat-icon {
    width: 48px;
    height: 48px;
    background: #f1f5f9;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 16px;
    font-size: 1.2rem;
}

.stat-value {
    font-size: 1.8rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 4px;
    line-height: 1;
}

.stat-label {
    font-size: 0.9rem;
    color: #64748b;
    font-weight: 500;
    margin-bottom: 8px;
}

.stat-desc {
    font-size: 0.85rem;
    color: #94a3b8;
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: auto;
}


.audio-label {
    font-weight: 600;
    color: #475569;
    font-size: 0.95rem;
}

.audio-select {
    padding: 10px 16px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.95rem;
    background: white;
    width: 100%;
}

.audio-select:focus {
    outline: none;
    border-color: var(--hijau-sedang);
    box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
}

.audio-buttons {
    display: flex;
    gap: 12px;
    margin-left: auto;
}

/* ===============================
   BUTTON STYLES
================================ */
.btn-primary {
    padding: 10px 20px;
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
    background: linear-gradient(135deg, #0f766e, #14b8a6);
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(15,118,110,.25);
}


.btn-warning {
    padding: 10px 20px;
    background: var(--kuning-tua);
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.95rem;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 8px;
}

.btn-warning:hover {
    background: #b45309;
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

.btn-reset {
    background: #f8fafc;
    border-style: dashed;
}

/* ===============================
   FILTER SECTION
================================ */
.filter-section {
    background: white;
    border-radius: 10px;
    padding: 24px;
    margin-bottom: 24px;
    border: 1px solid #e2e8f0;
        animation: fadeUp .4s ease;
}

@keyframes fadeUp {
    from {
        opacity: 0;
        transform: translateY(6px);
    }
    to {
        opacity: 1;
        transform: none;
    }
}

.filter-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
    border-bottom: 1px dashed #e2e8f0;
    padding-bottom: 12px;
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
    grid-template-columns: 1.2fr 1fr 1fr auto;
    gap: 20px;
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

.filter-select {
    padding: 13px 16px;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    font-size: 0.95rem;
    background: white;
    width: 100%;
    transition: all .2s ease;
    
}
.filter-select:not(:placeholder-shown),
.filter-select:valid {
    background: #f0fdfa;
    border-color: var(--hijau-sedang);
}

.filter-select:focus {
    outline: none;
    border-color: var(--hijau-sedang);
    box-shadow: 0 0 0 4px rgba(20, 184, 166, 0.12);
}


.filter-actions {
    display: flex;
    gap: 12px;
}

.filter-search {
    background: #f8fafc;
    border-style: dashed;
}

.filter-active {
    margin-left: auto;
    background: #ecfeff;
    color: #0f766e;
    font-size: .75rem;
    font-weight: 700;
    padding: 6px 12px;
    border-radius: 999px;
    border: 1px solid #99f6e4;
}


/* ===============================
   NO ANTRIAN STATE
================================ */
.no-antrian {
    padding: 40px 20px;
    text-align: center;
    color: #94a3b8;
}

.no-antrian i {
    font-size: 2.5rem;
    margin-bottom: 16px;
    opacity: 0.5;
}

.no-antrian h4 {
    color: #64748b;
    margin-bottom: 8px;
}


/* ===============================
   POLI ALERT (F5)
================================ */
.poli-alert{
    padding: 12px 16px;
    font-size: 0.85rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 10px;
    border-bottom: 1px solid #e5e7eb;
}

.alert-waiting{
    background: #fffbeb;
    color: #92400e;
    border-left: 6px solid #fbbf24;
}

.alert-closed{
    background: #fef2f2;
    color: #991b1b;
    border-left: 6px solid #dc2626;
}

.poli-alert i{
    font-size: 1rem;
}

/* ===============================
   HIGHLIGHT SEARCH
================================ */
.mark-search {
    background: #fef08a;       /* kuning lembut */
    padding: 1px 4px;
    border-radius: 4px;
    font-weight: 700;
}

/* ===============================
   NO ANTRIAN - CENTER LAYAR
================================ */
.no-antrian-wrapper {
    min-height: 60vh;
    display: flex;
    align-items: center;      /* tengah vertikal */
    justify-content: center;  /* tengah horizontal */
}

.no-antrian {
    text-align: center;
    color: #94a3b8;
}

.no-antrian i {
    font-size: 3rem;
    margin-bottom: 16px;
    opacity: 0.6;
}

.no-antrian h4 {
    font-size: 1.2rem;
    font-weight: 700;
    color: #64748b;
    margin-bottom: 6px;
}

.no-antrian p {
    font-size: 0.95rem;
}
.next-up-nav{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:14px;
    margin-bottom:10px;
}

.nav-btn{
    width:36px;
    height:36px;
    border-radius:50%;
    border:1px solid #99f6e4;
    background:#ecfeff;
    color:#0f766e;
    font-size:1.1rem;
    cursor:pointer;
}

.nav-btn:disabled{
    opacity:.4;
    cursor:not-allowed;
}

.next-up-number{
    font-size:2.8rem;
    font-weight:900;
    color:var(--hijau-tua);
    min-width:120px;
    text-align:center;
}

@media (max-width: 768px) {
    .filter-form {
        grid-template-columns: 1fr;
    }

    .filter-actions {
        justify-content: stretch;
    }

    .filter-actions .btn-primary,
    .filter-actions .btn-secondary {
        width: 100%;
    }
}

.pagination-wrapper {
    display: flex;
    justify-content: center;
    gap: 8px;
    margin-top: 24px;
    flex-wrap: wrap;
}

.page-btn {
    min-width: 38px;
    height: 38px;
    padding: 0 12px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #334155;
    font-weight: 600;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    transition: all .2s ease;
}

.page-btn:hover {
    background: #f1f5f9;
}

.page-btn.active {
    background: var(--hijau-tua);
    color: #fff;
    border-color: var(--hijau-tua);
}

html {
    scroll-behavior: smooth;
}

/* ===============================
   MODAL DETAIL - STATUS BADGE
================================ */
.modal-status {
    padding: 6px 14px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 700;
    display: inline-block;
}

.modal-status.selesai {
    background: #dcfce7;
    color: #166534;
    border: 1px solid #86efac;
}

.modal-status.lewat {
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fecaca;
}

.link-export {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 0.9rem;
    font-weight: 600;
    color: #059669;              /* hijau soft */
    text-decoration: none;
    transition: all .2s ease;
}

.link-export i {
    font-size: 1rem;
}

.link-export:hover {
    color: #047857;
    text-decoration: underline;
}

.link-export:hover i {
    transform: translateX(2px);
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

.filter-section,
.table-section {
    border-radius: var(--loket-surface-radius);
    border: 1px solid var(--loket-border);
    box-shadow: var(--loket-surface-shadow);
    background: #fff;
}

.table-scroll {
    border: 1px solid var(--loket-border);
    box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.6);
}

.table-fade {
    opacity: 0.5;
    transform: translateY(6px);
    transition: opacity 0.2s ease, transform 0.2s ease;
}

.table-fade.table-fade-active {
    opacity: 1;
    transform: translateY(0);
}

.table-loading {
    opacity: 0.6;
    pointer-events: none;
}

</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid animate-in">

        <!-- HEADER -->
        <div class="page-header">
            <div class="header-title">
                <h1><i class="bi bi-clock-history me-2"></i>Riwayat Loket</h1>
                        <p>Riwayat aktivitas loket: pasien baru, kunjungan baru, dan antrian ulang</p>

            </div>
        </div>


        <!-- FILTER SECTION -->
        <div class="filter-section">
            <div class="filter-header">
                <i class="bi bi-funnel"></i>
               <h3>Filter Riwayat</h3>
               <?php if(!empty($_GET['tanggal']) || !empty($_GET['kategori'])): ?>
                    <span class="filter-active">Filter aktif</span>
                <?php endif; ?>


            </div>
           <form method="GET" class="filter-form">
                <div class="filter-group">
                    <label class="filter-label">Tanggal Kunjungan</label>
                    <input type="date" name="tanggal" class="filter-select"
                        value="<?= htmlspecialchars($_GET['tanggal'] ?? '') ?>">
                </div>

                <div class="filter-group">
                    <label class="filter-label">Kategori</label>
                    <select name="kategori" class="filter-select">
                        <option value="kunjungan_baru" <?= $kategori === 'kunjungan_baru' ? 'selected' : '' ?>>
                            Kunjungan Baru
                        </option>
                        <option value="pasien_baru" <?= $kategori === 'pasien_baru' ? 'selected' : '' ?>>
                            Pasien Baru
                        </option>
                        <option value="antrian_ulang" <?= $kategori === 'antrian_ulang' ? 'selected' : '' ?>>
                            Antrian Ulang
                        </option>
                    </select>
                </div>


                <div class="filter-group">
                    <label class="filter-label">Cari Cepat</label>
                    <input type="text" id="searchInput" class="filter-select filter-search"
                         placeholder="Nama pasien / No RM / No Antrian Ulang">

                </div>

                <div class="filter-actions">
                    <a href="<?= strtok($_SERVER["REQUEST_URI"], '?') ?>"
                        class="btn-secondary btn-reset">
                            <i class="bi bi-arrow-clockwise"></i> Reset
                    </a>


                </div>
            </form>

        </div>

        <!-- === GRID ANTRIAN === -->
<div class="table-section" id="riwayat-table">

    <div class="table-header" style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
        <h3>
            <i class="bi bi-clock-history me-2"></i>
            Riwayat Aktivitas Loket
        </h3>

        <div style="display:flex;gap:14px;align-items:center;font-size:0.85rem;color:#64748b;">

    <?php
        $shownData = max(0, min($perPage, $totalData - $offset));
    ?>

    <span id="riwayatCount">
        Menampilkan <strong style="color:#1e293b;">
            <?= $shownData ?>
        </strong> / <?= $totalData ?> data
    </span>

    <a href="export_excel.php?<?= http_build_query($_GET) ?>"
        class="link-export" id="exportLink">
        <i class="bi bi-file-earmark-excel"></i>
        Export Excel
    </a>

</div>

    </div>



    <div class="table-container table-scroll">
    <table class="patient-table" id="riwayatTable">
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>No RM</th>
                    <th>Nama Pasien</th>
                    <th>Status</th>
                </tr>
            </thead>
            <?php $hasData = !empty($riwayat_rows); ?>

            <tbody id="riwayatTableBody">

                <tr id="noSearchResultRow" style="display:none;">
                    <td colspan="4" class="text-center text-muted">
                        Tidak ada hasil yang cocok dengan pencarian
                    </td>
                </tr>

                <?php if(!$hasData): ?>
                    <tr id="noDataRow">
                        <td colspan="4" class="text-center text-muted">
                            Tidak ada data riwayat
                        </td>
                    </tr>

                <?php else: ?>
                    <?php foreach($riwayat_rows as $r): ?>
                        <?php
                            $tanggal_label = $r['tgl_kunjungan'] ? date('d/m/Y H:i', strtotime($r['tgl_kunjungan'])) : '-';
                            $status_label = match($r['status']) {
                                'pasien_baru' => 'Pasien Baru',
                                'kunjungan_baru' => 'Kunjungan Baru',
                                'antrian_ulang' => 'Antrian Ulang',
                                default => ucfirst((string)$r['status'])
                            };
                        ?>
                        <tr 
                            data-search="<?= strtolower(
                                ($r['nama_pasien'] ?? '').' '.
                                ($r['no_rm'] ?? '').' '.
                                ($r['nomor_antrian'] ?? '')
                            ) ?>"
                            data-nama="<?= htmlspecialchars($r['nama_pasien'] ?? '') ?>"
                            data-rm="<?= htmlspecialchars($r['no_rm'] ?? '') ?>"
                            data-antrian="<?= htmlspecialchars($r['nomor_antrian'] ?? '') ?>"
                            data-status="<?= htmlspecialchars($r['status'] ?? '') ?>"
                            data-tanggal="<?= $tanggal_label ?>"
                            class="row-detail">


                            <td><?= $tanggal_label ?></td>
                            <td class="td-limit"
                                data-text="<?= htmlspecialchars($r['no_rm'] ?? '') ?>"
                                title="<?= htmlspecialchars($r['no_rm'] ?? '') ?>">
                                <?= htmlspecialchars($r['no_rm'] ?? '-') ?>
                            </td>


                            <td class="td-limit"
                                data-text="<?= htmlspecialchars($r['nama_pasien'] ?? '') ?>"
                                title="<?= htmlspecialchars($r['nama_pasien'] ?? '') ?>">
                                <?= htmlspecialchars($r['nama_pasien'] ?? '-') ?>
                            </td>


                            <td>
                                <span class="status-badge status-<?= $r['status'] ?>">
                                    <?= htmlspecialchars($status_label) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
    </table>
       

    </div>
     <?php if($totalPages > 1): ?>
        <div class="pagination-wrapper" id="riwayatPagination">
            <?php
            $query = $_GET;
            ?>

            <!-- Prev -->
            <?php if($page > 1): ?>
                <?php $query['page'] = $page - 1; ?>
                <a href="?<?= http_build_query($query) ?>#riwayat-table" class="page-btn">&laquo;</a>
            <?php endif; ?>

            <!-- Page Numbers -->
            <?php for($i = 1; $i <= $totalPages; $i++): ?>
                <?php
                $query['page'] = $i;
                $active = ($i === $page) ? 'active' : '';
                ?>
                <a href="?<?= http_build_query($query) ?>#riwayat-table"
                    class="page-btn <?= $active ?>">
                    <?= $i ?>
                </a>

            <?php endfor; ?>

            <!-- Next -->
            <?php if($page < $totalPages): ?>
                <?php $query['page'] = $page + 1; ?>
                <a href="?<?= http_build_query($query) ?>#riwayat-table" class="page-btn">&raquo;</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
</div>

</div>
</div>
<!-- MODAL DETAIL RIWAYAT -->
<div id="detailModal" style="display:none;
    position:fixed;
    inset:0;
    background:rgba(0,0,0,.4);
    z-index:9999;
    align-items:center;
    justify-content:center;">

    <div style="background:#fff;
        width:100%;
        max-width:480px;
        border-radius:14px;
        padding:24px;
        animation:fadeUp .3s ease;">

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;">
            <h3 style="margin:0;font-size:1.2rem;">
                <i class="bi bi-person-lines-fill"></i> Detail Pelayanan
            </h3>
            <button onclick="closeDetail()" style="border:none;background:none;font-size:1.5rem;cursor:pointer;">&times;</button>
        </div>

        <table class="patient-table">
            <tr><th>No RM</th><td id="d_rm"></td></tr>
            <tr><th>Nama Pasien</th><td id="d_nama"></td></tr>
            <tr><th>No Antrian Ulang</th><td id="d_antrian"></td></tr>
            <tr><th>Tanggal</th><td id="d_tanggal"></td></tr>
            <tr><th>Status</th><td id="d_status"></td></tr>
        </table>

        <div style="margin-top:20px;text-align:right;">
            <button class="btn-secondary" onclick="closeDetail()">
                <i class="bi bi-x-circle"></i> Tutup
            </button>
        </div>
    </div>
</div>

<script>
const applySearchFilter = () => {
    const searchInput = document.getElementById('searchInput');
    const keyword = searchInput ? searchInput.value.trim().toLowerCase() : '';
    const rows = document.querySelectorAll('.patient-table tbody tr[data-search]');
    const noDataRow = document.getElementById('noDataRow');
    const noSearchRow = document.getElementById('noSearchResultRow');

    let visibleCount = 0;

    rows.forEach(row => {
        const searchable = row.getAttribute('data-search') || '';

        row.querySelectorAll('[data-text]').forEach(el => {
            el.innerHTML = el.getAttribute('data-text');
        });

        if (!keyword) {
            row.style.display = '';
            visibleCount++;
            return;
        }

        if (searchable.includes(keyword)) {
            row.style.display = '';
            visibleCount++;

            row.querySelectorAll('[data-text]').forEach(el => {
                const text = el.getAttribute('data-text');
                const regex = new RegExp(`(${keyword})`, 'gi');
                el.innerHTML = text.replace(regex, `<span class="mark-search">$1</span>`);
            });

        } else {
            row.style.display = 'none';
        }
    });

    if (noDataRow) {
        noDataRow.style.display = '';
    }

    if (noSearchRow) {
        noSearchRow.style.display = (keyword && visibleCount === 0) ? '' : 'none';
    }
};

const animateTable = () => {
    const tableBody = document.querySelector('.patient-table tbody');
    if (!tableBody) {
        return;
    }
    tableBody.classList.add('table-fade');
    requestAnimationFrame(() => {
        tableBody.classList.add('table-fade-active');
    });
    setTimeout(() => {
        tableBody.classList.remove('table-fade');
        tableBody.classList.remove('table-fade-active');
    }, 220);
};

const applyFiltersLive = (url) => {
    const table = document.getElementById('riwayatTable');
    if (table) {
        table.classList.add('table-loading');
    }

    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(response => response.text())
        .then(html => {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            const newBody = doc.getElementById('riwayatTableBody');
            const currentBody = document.getElementById('riwayatTableBody');
            if (newBody && currentBody) {
                currentBody.innerHTML = newBody.innerHTML;
            }

            const newCount = doc.getElementById('riwayatCount');
            const currentCount = document.getElementById('riwayatCount');
            if (newCount && currentCount) {
                currentCount.innerHTML = newCount.innerHTML;
            }

            const newExport = doc.getElementById('exportLink');
            const currentExport = document.getElementById('exportLink');
            if (newExport && currentExport) {
                currentExport.setAttribute('href', newExport.getAttribute('href') || '#');
            }

            const newPagination = doc.getElementById('riwayatPagination');
            const currentPagination = document.getElementById('riwayatPagination');
            if (newPagination) {
                if (currentPagination) {
                    currentPagination.outerHTML = newPagination.outerHTML;
                } else {
                    const tableSection = document.getElementById('riwayat-table');
                    if (tableSection) {
                        tableSection.appendChild(newPagination);
                    }
                }
            } else if (currentPagination) {
                currentPagination.remove();
            }

            applySearchFilter();
            animateTable();
            window.history.replaceState({}, '', url);
        })
        .catch(() => {
            window.location.href = url;
        })
        .finally(() => {
            if (table) {
                table.classList.remove('table-loading');
            }
        });
};

document.getElementById('searchInput')?.addEventListener('keyup', function () {
    applySearchFilter();
    animateTable();
});

const filterForm = document.querySelector('.filter-form');
filterForm?.addEventListener('submit', (event) => {
    event.preventDefault();
    const params = new URLSearchParams(new FormData(filterForm));
    params.set('page', '1');
    const url = `${window.location.pathname}?${params.toString()}`;
    applyFiltersLive(url);
});

document.querySelectorAll('.filter-form .filter-select').forEach(input => {
    if (input.id === 'searchInput') {
        return;
    }
    input.addEventListener('change', () => {
        const params = new URLSearchParams(new FormData(filterForm));
        params.set('page', '1');
        const url = `${window.location.pathname}?${params.toString()}`;
        applyFiltersLive(url);
    });
});

document.addEventListener('click', (event) => {
    const link = event.target.closest('#riwayatPagination a');
    if (!link) {
        return;
    }
    event.preventDefault();
    applyFiltersLive(link.getAttribute('href'));
});
// DETAIL MODAL
document.querySelectorAll('.row-detail').forEach(row => {
    row.addEventListener('click', () => {
        document.getElementById('d_rm').innerText = row.dataset.rm;
        document.getElementById('d_nama').innerText = row.dataset.nama;
        document.getElementById('d_antrian').innerText = row.dataset.antrian || '-';
        document.getElementById('d_tanggal').innerText = row.dataset.tanggal;

        const status = row.dataset.status;
        document.getElementById('d_status').innerText =
            status === 'selesai' ? 'Selesai Dilayani' :
            status === 'lewat' ? 'Tidak Hadir' :
            status === 'pasien_baru' ? 'Pasien Baru' :
            status === 'kunjungan_baru' ? 'Kunjungan Baru' :
            status === 'antrian_ulang' ? 'Antrian Ulang' : status;

        document.getElementById('detailModal').style.display = 'flex';
    });
});

function closeDetail() {
    document.getElementById('detailModal').style.display = 'none';
}



</script>

        </div> <!-- container-fluid -->
    </div> <!-- content-wrapper -->
</div> <!-- main-container -->

<?php require_once __DIR__ . '/../partials/footer.php'; ?>




