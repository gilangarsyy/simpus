<?php
require_once dirname(__DIR__, 2) . '/app/config/database.php';
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php'; // Include UI helper for breadcrumbs
require_once $ROOT . '/app/helpers/log.php'; // Include log helper

requireRole(1); // Superadmin Only

$page_title = "Audit Trail System";
$active_menu = "audit";

// --- Pagination Setup ---
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit = 20; // Data per page
$offset = ($page - 1) * $limit;

// Capture Filter
$filter_user = $_GET['user'] ?? '';
$filter_date_start = $_GET['start'] ?? date('Y-m-d');
$filter_date_end = $_GET['end'] ?? date('Y-m-d');

// 1. Count Total Data (for Pagination)
$count_sql = "SELECT COUNT(*) as total FROM activity_logs WHERE DATE(created_at) BETWEEN ? AND ?";
$count_params = [$filter_date_start, $filter_date_end];
$count_types = "ss";

if (!empty($filter_user)) {
    $count_sql .= " AND (user_name LIKE ? OR action LIKE ?)";
    $count_params[] = "%$filter_user%";
    $count_params[] = "%$filter_user%";
    $count_types .= "ss";
}

$stmt_count = mysqli_prepare($koneksi, $count_sql);
mysqli_stmt_bind_param($stmt_count, $count_types, ...$count_params);
mysqli_stmt_execute($stmt_count);
$total_rows = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_count))['total'];
$total_pages = ceil($total_rows / $limit);

// 2. Main Query with Limit & Offset
$sql = "SELECT * FROM activity_logs WHERE DATE(created_at) BETWEEN ? AND ?";
$params = [$filter_date_start, $filter_date_end];
$types = "ss";

if (!empty($filter_user)) {
    $sql .= " AND (user_name LIKE ? OR action LIKE ?)";
    $params[] = "%$filter_user%";
    $params[] = "%$filter_user%";
    $types .= "ss";
}

$sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
$params[] = $limit;
$params[] = $offset;
$types .= "ii";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

// Fetch Puskesmas Data for Print Header
$pusk_query = mysqli_query($koneksi, "SELECT * FROM puskesmas LIMIT 1");
$pusk = mysqli_fetch_assoc($pusk_query);

require_once dirname(__DIR__, 2) . '/partials/header_admin.php';
?>

<!-- Print Header Section -->
<div class="print-header d-none d-print-block text-center mb-4">
    <div class="d-flex align-items-center justify-content-center border-bottom border-dark border-3 pb-3 mb-4" style="border-bottom-style: double !important;">
        <div style="width: 80px;">
            <!-- CORRECTED: Logo path based on find_by_name result -->
            <img src="../../public/images/logo.png" alt="Logo" style="width: 60px;">
        </div>
        <div class="flex-grow-1">
            <h5 class="mb-0 fw-bold">PEMERINTAH KABUPATEN <?= strtoupper($pusk['kabupaten'] ?? '......') ?></h5>
            <h5 class="mb-0 fw-bold">DINAS KESEHATAN</h5>
            <?php 
                $nama_pusk = strtoupper($pusk['nama_puskesmas'] ?? '......');
                if (strpos($nama_pusk, 'PUSKESMAS') === false) {
                    $nama_pusk = 'PUSKESMAS ' . $nama_pusk;
                }
            ?>
            <h4 class="mb-1 fw-bold">UPTD <?= $nama_pusk ?></h4>
            <small class="d-block">
                <?= $pusk['alamat'] ?? 'Alamat Puskesmas' ?>, 
                Kec. <?= $pusk['kecamatan'] ?? '' ?>, 
                Telp: <?= $pusk['telepon'] ?? '-' ?>
            </small>
        </div>
        <div style="width: 80px;"></div> <!-- Spacer for centering -->
    </div>
    
    <h4 class="fw-bold mb-3 text-uppercase">LAPORAN AUDIT TRAIL SISTEM</h4>
</div>

<div class="row mb-4 d-print-none">
    <div class="col-12">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h2 class="fw-bold text-slate-800 mb-1">📜 Audit Trail Log</h2>
                <p class="text-slate-500 mb-0">Rekaman aktivitas pengguna sistem untuk keamanan dan akuntabilitas.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="activity_export.php?user=<?= urlencode($filter_user) ?>&start=<?= $filter_date_start ?>&end=<?= $filter_date_end ?>" class="btn btn-emerald rounded-pill">
                    <i class="bi bi-file-earmark-excel me-2"></i> Export Excel
                </a>
                <button onclick="window.print()" class="btn btn-outline-secondary rounded-pill">
                    <i class="bi bi-printer me-2"></i> Cetak Log
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Filter Card (Hidden on Print) -->
<div class="card border-0 shadow-sm rounded-4 mb-4 d-print-none">
    <div class="card-body p-4">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-bold text-slate-500">Mulai Tanggal</label>
                <input type="date" name="start" class="form-control rounded-3" value="<?= $filter_date_start ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold text-slate-500">Sampai Tanggal</label>
                <input type="date" name="end" class="form-control rounded-3" value="<?= $filter_date_end ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold text-slate-500">Cari User / Aktivitas</label>
                <input type="text" name="user" class="form-control rounded-3" placeholder="Nama User atau Jenis Aksi..." value="<?= htmlspecialchars($filter_user) ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100 rounded-3 fw-bold">
                    <i class="bi bi-filter me-2"></i> Filter
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Data Table Container -->
<div class="card border-0 shadow-lg rounded-4 overflow-hidden print-no-shadow">
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0" style="min-width: 800px;">
                <thead class="bg-light sticky-top" style="z-index: 10;">
                    <tr>
                        <th class="px-4 py-3 text-secondary small text-uppercase">Waktu</th>
                        <th class="px-4 py-3 text-secondary small text-uppercase">User (Role)</th>
                        <th class="px-4 py-3 text-secondary small text-uppercase">IP Address</th>
                        <th class="px-4 py-3 text-secondary small text-uppercase">Aksi</th>
                        <th class="px-4 py-3 text-secondary small text-uppercase">Detail Info</th>
                    </tr>
                </thead>
                <tbody class="border-top-0">
                    <?php if(mysqli_num_rows($result) > 0): ?>
                        <?php while($row = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td class="px-4 text-nowrap">
                                    <div class="fw-bold text-dark"><?= date('H:i:s', strtotime($row['created_at'])) ?></div>
                                    <div class="small text-muted"><?= date('d M Y', strtotime($row['created_at'])) ?></div>
                                </td>
                                <td class="px-4">
                                    <div class="d-flex align-items-center">
                                        <div class="avatar-circle me-2 bg-primary-subtle text-primary fw-bold" style="width:32px;height:32px;display:flex;align-items:center;justify-content:center;border-radius:50%">
                                            <?= substr(strtoupper($row['user_name'] ?? 'G'), 0, 1) ?>
                                        </div>
                                        <div>
                                            <div class="fw-bold text-dark"><?= htmlspecialchars($row['user_name']) ?></div>
                                            <span class="badge bg-secondary-subtle text-secondary rounded-pill" style="font-size:0.65rem;">
                                                Role ID: <?= htmlspecialchars($row['role']) ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 font-monospace text-muted small">
                                    <?= htmlspecialchars($row['ip_address']) ?>
                                </td>
                                <td class="px-4">
                                    <?php 
                                        // Color coding based on action type
                                        $badgeClass = 'bg-info-subtle text-info';
                                        if (strpos($row['action'], 'DELETE') !== false) $badgeClass = 'bg-danger-subtle text-danger';
                                        if (strpos($row['action'], 'CREATE') !== false) $badgeClass = 'bg-success-subtle text-success';
                                        if (strpos($row['action'], 'LOGIN') !== false) $badgeClass = 'bg-primary-subtle text-primary';
                                        if (strpos($row['action'], 'PRINT') !== false) $badgeClass = 'bg-warning-subtle text-warning';
                                    ?>
                                    <span class="badge <?= $badgeClass ?> border border-opacity-10 rounded-2 px-2 py-1">
                                        <?= htmlspecialchars($row['action']) ?>
                                    </span>
                                </td>
                                <td class="px-4">
                                    <div class="text-wrap small text-secondary" style="max-width: 300px; font-family: monospace;">
                                        <?= htmlspecialchars(substr($row['details'], 0, 100)) ?>
                                        <?php if(strlen($row['details']) > 100) echo '...'; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <i class="bi bi-search display-4 mb-3 d-block opacity-25"></i>
                                Belum ada log aktivitas untuk periode ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Paginator Footer (Hidden on Print) -->
    <div class="card-footer bg-white border-top p-3 d-flex justify-content-between align-items-center d-print-none">
        <div class="small text-muted">
            Halaman <span class="fw-bold"><?= $page ?></span> dari <?= $total_pages ?> 
            (Total <?= number_format($total_rows) ?> data)
        </div>
        
        <?php if($total_pages > 1): ?>
        <nav aria-label="Page navigation">
            <ul class="pagination pagination-sm mb-0">
                <!-- Prev -->
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link rounded-start-pill border-0 bg-light text-secondary" 
                       href="?page=<?= $page - 1 ?>&start=<?= $filter_date_start ?>&end=<?= $filter_date_end ?>&user=<?= urlencode($filter_user) ?>">
                       <i class="bi bi-chevron-left"></i>
                    </a>
                </li>
                
                <!-- Simple numbering: show current, prev, next -->
                <?php
                $start_p = max(1, $page - 2);
                $end_p = min($total_pages, $page + 2);
                for ($i = $start_p; $i <= $end_p; $i++): 
                ?>
                    <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                        <a class="page-link border-0 <?= $i == $page ? 'bg-primary shadow-sm' : 'bg-transparent text-secondary' ?>" 
                           href="?page=<?= $i ?>&start=<?= $filter_date_start ?>&end=<?= $filter_date_end ?>&user=<?= urlencode($filter_user) ?>">
                            <?= $i ?>
                        </a>
                    </li>
                <?php endfor; ?>

                <!-- Next -->
                <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                    <a class="page-link rounded-end-pill border-0 bg-light text-secondary" 
                       href="?page=<?= $page + 1 ?>&start=<?= $filter_date_start ?>&end=<?= $filter_date_end ?>&user=<?= urlencode($filter_user) ?>">
                       <i class="bi bi-chevron-right"></i>
                    </a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
</div>

<!-- Print Signature Section -->
<div class="print-signature d-none d-print-block mt-5">
    <div class="row">
        <div class="col-4 offset-8 text-center">
            <p class="mb-5">
                <?= ucfirst($pusk['kecamatan'] ?? 'Kecamatan') ?>, <?= date('d F Y') ?><br>
                Mengetahui,<br>
                <strong>Kepala Puskesmas</strong>
            </p>
            <br><br>
            <p class="mb-0 fw-bold text-decoration-underline"><?= strtoupper($pusk['kepala_puskesmas'] ?? '.........................') ?></p>
            <p class="mb-0">NIP. <?= $pusk['nip_kapus'] ?? '.........................' ?></p>
        </div>
    </div>
</div>

<style>
    @media print {
        @page {
            size: A4 landscape; /* Landscape for log table */
            margin: 10mm;
        }

        /* Reset Body - FORCE OVERFLOW VISIBLE */
        html, body {
            overflow: visible !important;
            height: auto !important;
            width: 100% !important;
            margin: 0 !important;
            padding: 0 !important;
            background: white !important;
        }

        /* Hide UI Elements */
        #sidebar, .sidebar, 
        nav.navbar, header, 
        .btn, .d-print-none,
        form, .pagination, 
        .card-footer, 
        .page-title-row { 
            display: none !important; 
        }

        /* Reset Container */
        .container, .container-fluid, .row, .col-12 {
            max-width: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
            width: 100% !important;
        }

        /* Table Styling */
        
        /* THIS FIXES THE SCROLLBAR ISSUE: override overflow-hidden utility */
        .card, .overflow-hidden {
            border: none !important;
            box-shadow: none !important;
            overflow: visible !important; 
            height: auto !important;
        }
        
        /* Explicitly show header & signature */
        .print-header, .print-signature {
            display: block !important;
        }

        /* Force table container to expand fully */
        .table-responsive {
            overflow: visible !important;
            max-height: none !important; 
            height: auto !important;
            display: block !important;
        }

        table.table {
            width: 100% !important;
            border-collapse: collapse !important;
            font-size: 10pt;
            height: auto !important;
        }
        
        /* CLEANER HEADER (White) */
        table.table thead th {
            background-color: white !important;
            color: black !important;
            border: 1px solid black !important;
            text-align: center;
            vertical-align: middle;
            -webkit-print-color-adjust: exact; 
        }

        table.table tbody td {
            border: 1px solid black !important;
            padding: 4px 8px !important;
        }

        /* Clean badges for print */
        .badge {
            border: none !important;
            background: transparent !important;
            color: black !important;
            padding: 0 !important;
            font-weight: normal;
        }

        /* Hide elements hidden by default but needed for layout flow */
        /* Removed .d-none override as it conflicts with d-print-block */
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/partials/footer_admin.php'; ?>



