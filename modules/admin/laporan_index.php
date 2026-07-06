<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Role Validation: Admin Only
requireRole(1);

$page_title = "Reporting Center";
$active_menu = "laporan";
$breadcrumbs = [
    "Dashboard" => "index.php",
    "Pusat Pelaporan" => null
];
require_once $ROOT . '/partials/header_admin.php';

// Default Params
$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('m');
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');

// Helper Tanggal Indo
$nama_bulan = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];
?>

<div class="dashboard-hero mb-4" style="animation: slideUpFadeIn 0.6s ease-out forwards;">
    <div class="d-flex justify-content-between align-items-end">
        <div>
            <h1 class="fw-900 text-slate-800 mb-1" style="letter-spacing: -0.5px; font-size: 1.6rem;">Pusat Pelaporan (SP2TP)</h1>
            <p class="text-slate-500 fw-500 small">Generate laporan resmi untuk Dinas Kesehatan & Internal.</p>
        </div>
        
        <!-- Period Filter -->
        <form method="GET" class="d-flex gap-2 p-2 rounded-pill bg-white shadow-sm border">
            <select name="bulan" class="form-select border-0 bg-transparent fw-bold text-slate-700 py-1" style="width: 120px;">
                <?php foreach($nama_bulan as $k => $v): ?>
                    <option value="<?= $k ?>" <?= $k == $bulan ? 'selected' : '' ?>><?= $v ?></option>
                <?php endforeach; ?>
            </select>
            <div class="vr opacity-25"></div>
            <select name="tahun" class="form-select border-0 bg-transparent fw-bold text-slate-700 py-1" style="width: 100px;">
                <?php for($y = date('Y'); $y >= 2024; $y--): ?>
                    <option value="<?= $y ?>" <?= $y == $tahun ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-emerald rounded-pill px-3 fw-bold"><i class="bi bi-filter"></i></button>
        </form>
    </div>
</div>

<div class="row g-4">
    <!-- 1. Laporan LB1 (10 Besar Penyakit) -->
    <div class="col-md-4">
        <div class="card card-exclusive h-100 p-4 border-0 shadow-sm transition-all hover-translate-y" style="background: white; border-radius: 20px;">
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="icon-square flex-shrink-0" style="width: 54px; height: 54px; background: rgba(59, 130, 246, 0.1); color: #3b82f6; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="bi bi-file-earmark-medical-fill"></i>
                </div>
                <div>
                    <h5 class="fw-800 text-slate-800 mb-1">Laporan LB1</h5>
                    <p class="text-slate-400 small fw-bold mb-0 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">DATA KESAKITAN (MORBIDITAS)</p>
                </div>
            </div>
            <p class="text-slate-500 mb-4" style="line-height: 1.6; font-size: 0.9rem;">Rekapitulasi diagnosa penyakit terbanyak untuk pelaporan SP2TP Bulanan ke Dinas Kesehatan.</p>
            
            <div class="mt-auto d-flex gap-2">
                <a href="laporan_lb1_view.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="btn btn-outline-slate flex-grow-1 rounded-pill fw-800 border-2 text-start px-3">
                    <i class="bi bi-eye me-2"></i> Pratinjau
                </a>
                <a href="laporan_lb1_print.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn btn-primary rounded-pill px-3" data-bs-toggle="tooltip" title="Cetak PDF">
                    <i class="bi bi-printer-fill"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- 2. Laporan Kunjungan (Harian/Bulanan) -->
    <div class="col-md-4">
        <div class="card card-exclusive h-100 p-4 border-0 shadow-sm transition-all hover-translate-y" style="background: white; border-radius: 20px;">
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="icon-square flex-shrink-0" style="width: 54px; height: 54px; background: rgba(16, 185, 129, 0.1); color: #10b981; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="bi bi-people-fill"></i>
                </div>
                <div>
                    <h5 class="fw-800 text-slate-800 mb-1">Log Kunjungan</h5>
                    <p class="text-slate-400 small fw-bold mb-0 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">VOLUME PASIEN PER UNIT</p>
                </div>
            </div>
            <p class="text-slate-500 mb-4" style="line-height: 1.6; font-size: 0.9rem;">Statistik detail kunjungan pasien, waktu tunggu, dan distribusi beban kerja poli.</p>
            
            <div class="mt-auto d-flex gap-2">
                <a href="laporan_kunjungan_view.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="btn btn-outline-slate flex-grow-1 rounded-pill fw-800 border-2 text-start px-3">
                    <i class="bi bi-eye me-2"></i> Pratinjau
                </a>
                <a href="laporan_kunjungan_print.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn btn-primary rounded-pill px-3" data-bs-toggle="tooltip" title="Cetak PDF">
                    <i class="bi bi-printer-fill"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- 3. Laporan Logistik (LPLPO) -->
    <div class="col-md-4">
        <div class="card card-exclusive h-100 p-4 border-0 shadow-sm transition-all hover-translate-y" style="background: white; border-radius: 20px;">
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="icon-square flex-shrink-0" style="width: 54px; height: 54px; background: rgba(245, 158, 11, 0.1); color: #f59e0b; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="bi bi-box-seam-fill"></i>
                </div>
                <div>
                    <h5 class="fw-800 text-slate-800 mb-1">Laporan LPLPO</h5>
                    <p class="text-slate-400 small fw-bold mb-0 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">PEMAKAIAN OBAT & STOK</p>
                </div>
            </div>
            <p class="text-slate-500 mb-4" style="line-height: 1.6; font-size: 0.9rem;">Laporan Pemakaian dan Lembar Permintaan Obat (LPLPO) untuk instalasi farmasi.</p>
            
            <div class="mt-auto d-flex gap-2">
                <a href="laporan_lplpo_view.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="btn btn-outline-slate flex-grow-1 rounded-pill fw-800 border-2 text-start px-3">
                    <i class="bi bi-eye me-2"></i> Pratinjau
                </a>
                <a href="laporan_lplpo_print.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn btn-primary rounded-pill px-3" data-bs-toggle="tooltip" title="Cetak PDF">
                    <i class="bi bi-printer-fill"></i>
                </a>
            </div>
        </div>
    </div>

    <!-- 4. Laporan Keuangan (Admin) -->
    <div class="col-md-4">
        <div class="card card-exclusive h-100 p-4 border-0 shadow-sm transition-all hover-translate-y" style="background: white; border-radius: 20px;">
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="icon-square flex-shrink-0" style="width: 54px; height: 54px; background: rgba(99, 102, 241, 0.1); color: #6366f1; border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem;">
                    <i class="bi bi-cash-coin"></i>
                </div>
                <div>
                    <h5 class="fw-800 text-slate-800 mb-1">Laporan Keuangan</h5>
                    <p class="text-slate-400 small fw-bold mb-0 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">PENDAPATAN & TRANSAKSI</p>
                </div>
            </div>
            <p class="text-slate-500 mb-4" style="line-height: 1.6; font-size: 0.9rem;">Laporan detail pendapatan puskesmas dari biaya pendaftaran, tindakan, dan penjualan obat.</p>
            
            <div class="mt-auto d-flex gap-2">
                <a href="laporan_keuangan.php?start=<?= "$tahun-$bulan-01" ?>&end=<?= date("Y-m-t", strtotime("$tahun-$bulan-01")) ?>" class="btn btn-outline-slate flex-grow-1 rounded-pill fw-800 border-2 text-start px-3">
                    <i class="bi bi-eye me-2"></i> Pratinjau
                </a>
                <a href="cetak_laporan_keuangan.php?start=<?= "$tahun-$bulan-01" ?>&end=<?= date("Y-m-t", strtotime("$tahun-$bulan-01")) ?>" target="_blank" class="btn btn-primary rounded-pill px-3" data-bs-toggle="tooltip" title="Cetak PDF">
                    <i class="bi bi-printer-fill"></i>
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



