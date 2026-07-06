<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Role Validation: Admin Only
requireRole(1);

$page_title = "Laporan LPLPO";
$active_menu = "laporan";
$breadcrumbs = [
    "Pusat Pelaporan" => "laporan_index.php",
    "Laporan LPLPO" => null
];

// Params
$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('m');
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');

// Helper Tanggal Indo
$nama_bulan_arr = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];

// 1. Ambil Data Obat (Current Stock)
$q_obat = mysqli_query($koneksi, "
    SELECT id_obat, nama_obat, satuan, stok, harga 
    FROM obat 
    ORDER BY nama_obat ASC
");

// 2. Ambil Data Pemakaian Bulan Ini (Dari Resep)
// Query: Sum quantity dari detail_resep_item, filter by month/year of detail_resep.tanggal_resep
$q_pakai = mysqli_query($koneksi, "
    SELECT 
        dri.obat_id, 
        SUM(dri.qty) as total_pakai
    FROM detail_resep_item dri
    JOIN detail_resep dr ON dri.detail_resep_id = dr.id
    WHERE MONTH(dr.tanggal_resep) = '$bulan' 
      AND YEAR(dr.tanggal_resep) = '$tahun'
      AND dri.is_luar = 0
    GROUP BY dri.obat_id
");

$pemakaian_map = [];
while ($row = mysqli_fetch_assoc($q_pakai)) {
    $pemakaian_map[$row['obat_id']] = $row['total_pakai'];
}

$data_lplpo = [];
while ($obat = mysqli_fetch_assoc($q_obat)) {
    $id = $obat['id_obat'];
    $stok_akhir = $obat['stok']; // Sisa Stok saat ini (Realtime)
    
    // Pemakaian bulan ini
    $pemakaian = isset($pemakaian_map[$id]) ? $pemakaian_map[$id] : 0;
    
    // Logic Estimasi:
    // Sisa Stok = Stok Awal + Penerimaan - Pemakaian
    // Karena Penerimaan = 0 (belum ada fitur), maka:
    // Stok Awal = Sisa Stok + Pemakaian
    $penerimaan = 0;
    $stok_awal = $stok_akhir + $pemakaian;
    $persediaan = $stok_awal + $penerimaan;

    $data_lplpo[] = [
        'nama_obat' => $obat['nama_obat'],
        'satuan' => $obat['satuan'],
        'stok_awal' => $stok_awal,
        'penerimaan' => $penerimaan,
        'persediaan' => $persediaan,
        'pemakaian' => $pemakaian,
        'sisa_stok' => $stok_akhir
    ];
}

require_once $ROOT . '/partials/header_admin.php';
?>

<!-- Page Header & Filters -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4 gap-3 animate-slide-down">
    <div>
        <h1 class="fw-800 text-dark mb-0 ls-tight">Laporan LPLPO</h1>
        <p class="text-secondary fw-500 mb-0">
            Logistik Farmasi Periode: <span class="text-primary fw-bold"><?= $nama_bulan_arr[$bulan] ?> <?= $tahun ?></span>
        </p>
    </div>

    <div class="d-flex flex-column flex-sm-row gap-2">
        <!-- Filter Form -->
        <form method="GET" class="d-flex align-items-center gap-2 bg-white p-1 rounded-pill shadow-sm border border-light">
            <!-- Bulan -->
            <select name="bulan" class="form-select form-select-sm border-0 bg-transparent fw-bold text-dark py-2 ps-3" style="width: 120px; cursor: pointer;">
                <?php foreach($nama_bulan_arr as $k => $v): ?>
                    <option value="<?= $k ?>" <?= $k == $bulan ? 'selected' : '' ?>><?= $v ?></option>
                <?php endforeach; ?>
            </select>
            <div class="vr opacity-25 py-2"></div>
            <!-- Tahun -->
            <select name="tahun" class="form-select form-select-sm border-0 bg-transparent fw-bold text-dark py-2 pe-3" style="width: 90px; cursor: pointer;">
                <?php for($y = date('Y'); $y >= 2024; $y--): ?>
                    <option value="<?= $y ?>" <?= $y == $tahun ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-primary rounded-circle shadow-sm flex-shrink-0 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                <i class="bi bi-filter"></i>
            </button>
        </form>

        <a href="laporan_lplpo_print.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn btn-dark rounded-pill px-4 fw-bold shadow-sm d-flex align-items-center gap-2 h-100">
            <i class="bi bi-printer-fill text-warning"></i> 
            <span>Cetak PDF</span>
        </a>
        <a href="laporan_lplpo_export.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn btn-success rounded-pill px-4 fw-bold shadow-sm d-flex align-items-center gap-2 h-100">
            <i class="bi bi-file-earmark-excel-fill"></i> 
            <span>Export Excel</span>
        </a>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <!-- Total Item Obat -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100 position-relative overflow-hidden bg-white">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="icon-shape rounded-3 bg-indigo-100 text-indigo-600 p-3" style="background-color: #e0e7ff; color: #4f46e5;">
                    <i class="bi bi-capsule fs-3"></i>
                </div>
                <div>
                    <h6 class="text-muted text-uppercase fw-bold small mb-1 ls-wider">Total Item Obat</h6>
                    <h2 class="fw-900 text-dark mb-0"><?= count($data_lplpo) ?></h2>
                </div>
            </div>
            <div class="position-absolute bottom-0 start-0 w-100" style="height: 4px; background: linear-gradient(90deg, #4f46e5 0%, transparent 100%);"></div>
        </div>
    </div>
    
    <!-- Total Pemakaian -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100 position-relative overflow-hidden bg-white">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="icon-shape rounded-3 bg-orange-100 text-orange-600 p-3" style="background-color: #ffedd5; color: #ea580c;">
                    <i class="bi bi-box-seam fs-3"></i>
                </div>
                <div>
                    <h6 class="text-muted text-uppercase fw-bold small mb-1 ls-wider">Total Pemakaian</h6>
                    <h2 class="fw-900 text-dark mb-0">
                        <?php 
                            $total_pakai = array_sum(array_column($data_lplpo, 'pemakaian'));
                            echo number_format($total_pakai);
                        ?>
                    </h2>
                </div>
            </div>
            <div class="position-absolute bottom-0 start-0 w-100" style="height: 4px; background: linear-gradient(90deg, #ea580c 0%, transparent 100%);"></div>
        </div>
    </div>
    
    <!-- Total Stok -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100 position-relative overflow-hidden bg-white">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="icon-shape rounded-3 bg-teal-100 text-teal-600 p-3" style="background-color: #ccfbf1; color: #0d9488;">
                    <i class="bi bi-database-check fs-3"></i>
                </div>
                <div>
                    <h6 class="text-muted text-uppercase fw-bold small mb-1 ls-wider">Sisa Stok Akhir</h6>
                    <h2 class="fw-900 text-dark mb-0">
                        <?php 
                            $total_stok = array_sum(array_column($data_lplpo, 'sisa_stok'));
                            echo number_format($total_stok);
                        ?>
                    </h2>
                </div>
            </div>
            <div class="position-absolute bottom-0 start-0 w-100" style="height: 4px; background: linear-gradient(90deg, #0d9488 0%, transparent 100%);"></div>
        </div>
    </div>
</div>

<!-- LPLPO Table -->
<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <div class="table-responsive custom-scroll" style="max-height: 600px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light" style="position: sticky; top: 0; z-index: 10;">
                    <tr class="text-secondary fw-bold text-uppercase shadow-sm" style="font-size: 0.75rem; letter-spacing: 0.5px;">
                        <th class="ps-4 py-3 bg-light text-center" style="width: 5%;">No</th>
                        <th class="py-3 bg-light" style="width: 25%;">Nama Obat</th>
                        <th class="py-3 bg-light text-center" style="width: 10%;">Satuan</th>
                        <th class="py-3 bg-light text-center" style="width: 10%;">Stok Awal</th>
                        <th class="py-3 bg-light text-center" style="width: 10%;">Penerimaan</th>
                        <th class="py-3 bg-light text-center" style="width: 10%;">Persediaan</th>
                        <th class="py-3 bg-light text-center" style="width: 10%;">Pemakaian</th>
                        <th class="pe-4 py-3 bg-light text-center bg-primary bg-opacity-10 text-primary" style="width: 10%;">Sisa Stok</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($data_lplpo)): ?>
                        <tr>
                            <td colspan="8" class="text-center py-5">
                                <div class="d-flex flex-column align-items-center justify-content-center">
                                    <i class="bi bi-capsule text-secondary opacity-25" style="font-size: 3rem;"></i>
                                    <p class="text-secondary fw-bold mt-3">Belum ada data obat.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $no=1; foreach($data_lplpo as $row): ?>
                            <tr>
                                <td class="ps-4 text-center fw-bold text-secondary"><?= $no++ ?></td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($row['nama_obat']) ?></div>
                                </td>
                                <td class="text-center text-muted small"><?= htmlspecialchars($row['satuan']) ?></td>
                                <td class="text-center fw-semibold text-secondary"><?= number_format($row['stok_awal']) ?></td>
                                <td class="text-center text-muted"><?= number_format($row['penerimaan']) ?></td>
                                <td class="text-center fw-bold text-dark"><?= number_format($row['persediaan']) ?></td>
                                <td class="text-center">
                                    <?php if ($row['pemakaian'] > 0): ?>
                                        <span class="badge bg-warning text-dark rounded-pill px-2"><?= number_format($row['pemakaian']) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted opacity-50">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="pe-4 text-center fw-900 text-primary bg-primary bg-opacity-10">
                                    <?= number_format($row['sisa_stok']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



