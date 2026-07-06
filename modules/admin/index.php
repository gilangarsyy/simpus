<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';
require_once $ROOT . '/app/helpers/log.php';

// Memastikan hanya Admin yang bisa akses
requireRole(1);

// Log Audit
logActivity('VIEW_DASHBOARD', 'Mengakses halaman utama dashboard admin');

$page_title = "Dashboard Utama";
$active_menu = "dashboard";

// Breadcrumbs definition
$breadcrumbs = [
    "Dashboard" => null
];

// -- DATA UNTUK LOG AKTIVITAS AKTUAL --
$today = date('Y-m-d');

// 1. Pendaftaran Aktif (Loket -> Skrining)
$count_pendaftaran = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE status = 'menunggu_skrining' AND DATE(tgl_kunjungan) = '$today'"))['total'] ?? 0;

// 2. Pasien Dalam Perawatan (Seluruh Poli)
$count_periksa = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE status IN ('antri', 'dipanggil', 'periksa') AND DATE(tgl_kunjungan) = '$today'"))['total'] ?? 0;

// 3. Antrian Apotek (Resep Pending - Sudah Lunas/BPJS tapi belum ambil obat)
$count_resep = mysqli_fetch_assoc(mysqli_query($koneksi, "
    SELECT COUNT(DISTINCT k.id) as total 
    FROM kunjungan k 
    JOIN resep_poli rp ON k.id = rp.kunjungan_id 
    JOIN resep_poli_item rpi ON rp.id = rpi.resep_poli_id
    WHERE k.sudah_ambil_obat = 0 
    AND (k.status = 'lunas' OR k.jenis_pembayaran = 'bpjs')
    AND DATE(k.tgl_kunjungan) = '$today'
    AND rpi.is_luar = 0
"))['total'] ?? 0;

// 4. Tagihan Pending (Kasir)
$count_tagihan = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE status = 'menunggu_bayar' AND DATE(tgl_kunjungan) = '$today'"))['total'] ?? 0;

// -- DATA ANALITIK STRATEGIS (TUPOKSI MANAJERIAL) --
// 1. Data LB1: 10 Besar Penyakit (Bulan Ini)
$first_day_month = date('Y-m-01');
$top_diseases = mysqli_query($koneksi, "
    SELECT diagnosa, COUNT(*) as total 
    FROM rekam_medis 
    WHERE diagnosa != '' AND DATE(created_at) >= '$first_day_month'
    GROUP BY diagnosa 
    ORDER BY total DESC 
    LIMIT 6
");

// 2. Monitoring Heatmap Beban Poli (Real-time Today)
$poly_loads = mysqli_query($koneksi, "
    SELECT pol.nama_poli, 
           COUNT(k.id) as antrian_aktif,
           (SELECT COUNT(*) FROM kunjungan WHERE poli_id = pol.id AND status = 'periksa' AND DATE(tgl_kunjungan) = '$today') as sedang_periksa
    FROM poli pol
    LEFT JOIN kunjungan k ON k.poli_id = pol.id AND k.status = 'antri' AND DATE(k.tgl_kunjungan) = '$today'
    WHERE pol.status_layanan = 'aktif'
    GROUP BY pol.id
    ORDER BY antrian_aktif DESC
");

// 3. Pengawasan Logistik Strategis (Stok Kritis)
$critical_stock = mysqli_query($koneksi, "
    SELECT id_obat, nama_obat, stok, satuan 
    FROM obat 
    WHERE stok < 20 AND status = 'aktif' 
    LIMIT 4
");

// Query untuk latest visits
$latest_visits = mysqli_query($koneksi, "
    SELECT k.*, p.nama as nama_pasien, p.no_rm, pol.nama_poli 
    FROM kunjungan k
    JOIN pasien p ON k.pasien_id = p.id
    LEFT JOIN poli pol ON k.poli_id = pol.id
    WHERE DATE(k.tgl_kunjungan) = '$today'
    ORDER BY k.id DESC 
    LIMIT 6
");

require_once $ROOT . '/partials/header_admin.php';
?>

<!-- Dashboard Hero Section -->
<div class="dashboard-hero mb-4" style="animation: slideUpFadeIn 0.6s ease-out forwards;">
    <h1 class="fw-900 text-slate-800 mb-1" style="letter-spacing: -0.5px; font-size: 1.6rem;">Denyut Operasional Puskesmas</h1>
    <p class="text-slate-500 fw-500 small">Pantau arus pasien antar unit secara real-time hari ini.</p>
</div>

<!-- Executive Operational Pulse Grid -->
<div class="row g-3 mb-5">
    <div class="col-xl-3 col-md-6" style="animation: slideUpFadeIn 0.6s ease-out 0.1s forwards; opacity: 0;">
        <div class="stat-badge" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
            <div class="fw-800 opacity-70 mb-1" style="letter-spacing: 0.8px; font-size: 0.65rem;">PENDAFTARAN</div>
            <h2 class="fw-900 mb-0" style="font-size: 1.6rem; letter-spacing: -0.5px;"><?= number_format($count_pendaftaran) ?></h2>
            <div class="small opacity-60 fw-bold mt-1" style="font-size: 0.75rem;">Sesi Skrining</div>
            <i class="bi bi-person-plus-fill"></i>
        </div>
    </div>
    <div class="col-xl-3 col-md-6" style="animation: slideUpFadeIn 0.6s ease-out 0.2s forwards; opacity: 0;">
        <div class="stat-badge" style="background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);">
            <div class="fw-800 opacity-70 mb-1" style="letter-spacing: 0.8px; font-size: 0.65rem;">UNIT LAYANAN</div>
            <h2 class="fw-900 mb-0" style="font-size: 1.6rem; letter-spacing: -0.5px;"><?= number_format($count_periksa) ?></h2>
            <div class="small opacity-60 fw-bold mt-1" style="font-size: 0.75rem;">Pasien Diperiksa</div>
            <i class="bi bi-hospital"></i>
        </div>
    </div>
    <div class="col-xl-3 col-md-6" style="animation: slideUpFadeIn 0.6s ease-out 0.3s forwards; opacity: 0;">
        <div class="stat-badge" style="background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);">
            <div class="fw-800 opacity-70 mb-1" style="letter-spacing: 0.8px; font-size: 0.65rem;">APOTEK</div>
            <h2 class="fw-900 mb-0" style="font-size: 1.6rem; letter-spacing: -0.5px;"><?= number_format($count_resep) ?></h2>
            <div class="small opacity-60 fw-bold mt-1" style="font-size: 0.75rem;">Racik Resep</div>
            <i class="bi bi-capsule-pill"></i>
        </div>
    </div>
    <div class="col-xl-3 col-md-6" style="animation: slideUpFadeIn 0.6s ease-out 0.4s forwards; opacity: 0;">
        <div class="stat-badge" style="background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);">
            <div class="fw-800 opacity-70 mb-1" style="letter-spacing: 0.8px; font-size: 0.65rem;">KASIR</div>
            <h2 class="fw-900 mb-0" style="font-size: 1.6rem; letter-spacing: -0.5px;"><?= number_format($count_tagihan) ?></h2>
            <div class="small opacity-60 fw-bold mt-1" style="font-size: 0.75rem;">Invoice Pending</div>
            <i class="bi bi-wallet2"></i>
        </div>
    </div>
</div>

<!-- Row 1: Monitoring Unit (Landscape) + Tren Penyakit -->
<div class="row g-4 mb-4">
    <!-- Monitoring Unit - Clean List Layout (8 columns) -->
    <div class="col-lg-8" style="animation: slideUpFadeIn 0.8s ease-out 0.5s forwards; opacity: 0;">
        <div class="card card-exclusive p-4 border-0 shadow-sm h-100" style="background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(10px); border-radius: 24px;">
            <div class="d-flex align-items-center justify-content-between mb-4">
                <div class="d-flex align-items-center gap-3">
                    <div class="flex-shrink-0" style="width: 48px; height: 48px; background: linear-gradient(135deg, rgba(16, 185, 129, 0.1) 0%, rgba(5, 150, 105, 0.1) 100%); border-radius: 16px; display: flex; align-items: center; justify-content: center; color: var(--emerald-mid);">
                        <i class="bi bi-activity fs-4"></i>
                    </div>
                    <div>
                        <h5 class="fw-900 mb-0 text-slate-800" style="font-size: 1.15rem; letter-spacing: -0.3px;">Monitoring Unit</h5>
                        <small class="text-slate-400 fw-700 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">Beban Antrian Live</small>
                    </div>
                </div>
                <div class="d-flex gap-2 align-items-center">
                    <div class="badge bg-emerald-100 text-emerald-700 px-3 py-2 rounded-pill fw-900" style="font-size: 0.7rem;">
                        <i class="bi bi-broadcast me-1"></i> REAL-TIME
                    </div>
                    <div id="refreshCountdown" class="text-slate-400 fw-800" style="font-size: 0.65rem;">30s</div>
                </div>
            </div>
            
            <!-- Clean Horizontal List -->
            <div class="row g-3" id="monitoringContainer">
                <?php while($p = mysqli_fetch_assoc($poly_loads)): ?>
                    <?php 
                        $load_color = '#10b981'; $bg_soft = 'rgba(16, 185, 129, 0.05)'; $status_text = 'NORMAL';
                        $alert_badge = ''; $pulse_class = '';
                        if($p['antrian_aktif'] > 5) { 
                            $load_color = '#f59e0b'; 
                            $bg_soft = 'rgba(245, 158, 11, 0.05)'; 
                            $status_text = 'SIBUK';
                            $alert_badge = '<span class="badge bg-warning text-dark px-2 py-1 rounded-pill fw-900" style="font-size: 0.55rem;">PERHATIAN</span>';
                        }
                        if($p['antrian_aktif'] > 10) { 
                            $load_color = '#ef4444'; 
                            $bg_soft = 'rgba(239, 68, 68, 0.05)'; 
                            $status_text = 'KRITIS';
                            $alert_badge = '<span class="badge bg-danger px-2 py-1 rounded-pill fw-900 pulse-alert" style="font-size: 0.55rem;">KRITIS!</span>';
                            $pulse_class = 'border-danger';
                        }
                    ?>
                    <div class="col-md-6">
                        <div class="d-flex align-items-center justify-content-between p-3 rounded-4 transition-all hover-translate-x <?= $pulse_class ?>" style="background: white; border: 1px solid #f1f5f9; box-shadow: 0 2px 4px rgba(0,0,0,0.02);">
                            <div class="d-flex align-items-center gap-3 flex-grow-1">
                                <div style="width: 10px; height: 10px; border-radius: 50%; background: <?= $load_color ?>; box-shadow: 0 0 10px <?= $load_color ?>;"></div>
                                <div class="flex-grow-1">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="text-slate-700 fw-800" style="font-size: 0.9rem;"><?= htmlspecialchars($p['nama_poli']) ?></span>
                                        <?= $alert_badge ?>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex gap-2 align-items-center">
                                <div class="px-3 py-2 rounded-3 text-center" style="background: #f8fafc; border: 1px solid #e2e8f0; min-width: 60px;">
                                    <div class="fw-900 text-slate-800" style="font-size: 1rem; line-height: 1;"><?= $p['antrian_aktif'] ?></div>
                                    <div class="text-slate-400 fw-800" style="font-size: 0.5rem; margin-top: 2px;">ANTRI</div>
                                </div>
                                <div class="px-3 py-2 rounded-3 text-center" style="background: <?= $bg_soft ?>; border: 1px solid transparent; min-width: 60px;">
                                    <div class="fw-900" style="color: <?= $load_color ?>; font-size: 1rem; line-height: 1;"><?= $p['sedang_periksa'] ?></div>
                                    <div style="color: <?= $load_color ?>; font-size: 0.5rem; font-weight: 800; margin-top: 2px; opacity: 0.7;">AKTIF</div>
                                </div>
                                <a href="<?= BASE_URL ?>/modules/admin/poli_detail.php?poli=<?= $p['nama_poli'] ?>" class="btn btn-sm btn-outline-slate rounded-pill px-3 py-2 fw-900 text-slate-600" style="font-size: 0.6rem; border-width: 2px;" title="Lihat Detail">
                                    <i class="bi bi-arrow-right-circle"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endwhile; ?>
            </div>
        </div>
    </div>

    <!-- Tren Penyakit (4 columns) -->
    <div class="col-lg-4" style="animation: slideUpFadeIn 0.8s ease-out 0.6s forwards; opacity: 0;">
        <div class="card card-exclusive p-4 border-0 shadow-sm h-100" style="background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(10px); border-radius: 24px;">
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="flex-shrink-0" style="width: 48px; height: 48px; background: linear-gradient(135deg, rgba(59, 130, 246, 0.1) 0%, rgba(37, 99, 235, 0.1) 100%); border-radius: 16px; display: flex; align-items: center; justify-content: center; color: #3b82f6;">
                    <i class="bi bi-graph-up-arrow fs-4"></i>
                </div>
                <div>
                    <h5 class="fw-900 mb-0 text-slate-800" style="font-size: 1.15rem; letter-spacing: -0.3px;">Tren Penyakit</h5>
                    <small class="text-slate-400 fw-700 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">Top 6 Diagnosis</small>
                </div>
            </div>
            <!-- Tab Switcher for Chart/List -->
            <div class="d-flex gap-2 mb-4 bg-slate-100 p-1 rounded-3" style="width: fit-content;">
                <button class="btn btn-sm fw-800 transition-all rounded-pill px-3 py-1 disease-view-btn active" data-view="chart">GRAFIK</button>
                <button class="btn btn-sm fw-800 transition-all rounded-pill px-3 py-1 disease-view-btn" data-view="list">DAFTAR</button>
            </div>

            <div id="diseaseChartContainer" style="height: 300px; position: relative;">
                <canvas id="diseasePieChart"></canvas>
            </div>

            <div class="disease-list custom-scroll" id="diseaseList" style="max-height: 380px; overflow-y: auto; display: none;">
                <?php if(mysqli_num_rows($top_diseases) > 0): ?>
                    <?php 
                    $chart_labels = []; $chart_data = [];
                    mysqli_data_seek($top_diseases, 0); 
                    ?>
                    <?php while($d = mysqli_fetch_assoc($top_diseases)): ?>
                        <?php 
                        $chart_labels[] = $d['diagnosa'];
                        $chart_data[] = (int)$d['total'];
                        ?>
                        <div class="mb-4">
                            <div class="d-flex justify-content-between align-items-end mb-2">
                                <span class="fw-800 text-slate-700 flex-grow-1 pe-3" style="font-size: 0.8rem; line-height: 1.3;"><?= htmlspecialchars($d['diagnosa']) ?></span>
                                <span class="text-slate-500 fw-900 text-end" style="font-size: 0.75rem; min-width: 60px;"><?= $d['total'] ?><span class="opacity-40 ms-1" style="font-size: 0.6rem;">KASUS</span></span>
                            </div>
                            <div class="progress" style="height: 8px; border-radius: 20px; background: #f1f5f9; overflow: visible;">
                                <div class="progress-bar shadow-sm" style="width: <?= min(100, $d['total'] * 8) ?>%; background: linear-gradient(90deg, #3b82f6, #60a5fa); border-radius: 20px; position: relative;">
                                    <div style="position: absolute; right: 0; top: -4px; width: 16px; height: 16px; background: white; border: 3px solid #3b82f6; border-radius: 50%; box-shadow: 0 2px 5px rgba(59, 130, 246, 0.3);"></div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="text-center py-5">
                        <div class="avatar-box mx-auto mb-3" style="width: 64px; height: 64px; background: #f8fafc; border-radius: 20px; color: #cbd5e1;">
                            <i class="bi bi-clipboard2-pulse fs-2"></i>
                        </div>
                        <p class="text-slate-400 fw-800 smaller text-uppercase">Data Kosong</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
/* Modern Security UI Enhancements */
@keyframes pulse-border {
    0%, 100% { border-color: #ef4444; box-shadow: 0 0 20px rgba(239, 68, 68, 0.2); }
    50% { border-color: #dc2626; box-shadow: 0 0 30px rgba(239, 68, 68, 0.4); }
}
.pulse-alert {
    animation: pulse-glow 1.5s infinite;
}
@keyframes pulse-glow {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.8; transform: scale(0.95); }
}
.border-danger {
    animation: pulse-border 2s infinite;
}

/* Sci-Fi Scanner Styles */
.scanner-container {
    position: relative;
    width: 140px;
    height: 140px;
    margin: 0 auto;
}

.scanner-radar {
    position: absolute;
    top: 0; left: 0;
    width: 100%; height: 100%;
    border-radius: 50%;
    border: 2px solid rgba(16, 185, 129, 0.2);
    overflow: hidden;
}

.scanner-radar::after {
    content: '';
    position: absolute;
    top: 50%; left: 50%;
    width: 200%; height: 200%;
    background: conic-gradient(from 0deg, rgba(16, 185, 129, 0.4), transparent 60%);
    transform-origin: top left;
    animation: rotate 2s linear infinite;
}

@keyframes rotate {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}

.scanner-icon-box {
    position: absolute;
    top: 50%; left: 50%;
    transform: translate(-50%, -50%);
    width: 80px; height: 80px;
    background: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 5;
    box-shadow: 0 0 30px rgba(16, 185, 129, 0.2);
    border: 1px solid #d1fae5;
}

@keyframes slideInUpDetail {
    from { opacity: 0; transform: translateY(15px); }
    to { opacity: 1; transform: translateY(0); }
}

.integrity-card {
    background: rgba(255, 255, 255, 0.6) !important;
    backdrop-filter: blur(8px) !important;
    border: 1px solid rgba(16, 185, 129, 0.2) !important;
    border-radius: 20px !important;
    padding: 16px !important;
    text-align: left !important;
}

.integrity-item {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 10px;
    padding: 10px 14px;
    background: white;
    border-radius: 14px;
    border: 1px solid #f1f5f9;
    box-shadow: 0 2px 4px rgba(0,0,0,0.02);
    animation: slideInUpDetail 0.4s ease-out forwards;
    opacity: 0;
}

.integrity-item i {
    font-size: 1.1rem;
    color: #10b981;
}

.integrity-item span {
    font-size: 0.9rem;
    font-weight: 700;
    color: #1e293b;
    letter-spacing: -0.2px;
}
</style>

<script>
// Auto-refresh monitoring setiap 30 detik
let refreshInterval = 30;
let countdown = refreshInterval;

function updateCountdown() {
    const countdownEl = document.getElementById('refreshCountdown');
    if (countdownEl) {
        countdownEl.textContent = countdown + 's';
        countdown--;
        
        if (countdown < 0) {
            countdown = refreshInterval;
            refreshMonitoring();
        }
    }
}

function refreshMonitoring() {
    // Reload halaman untuk update data
    window.location.reload();
}

// Jalankan countdown setiap 1 detik
setInterval(updateCountdown, 1000);

// Check untuk kondisi kritis dan tampilkan notifikasi
document.addEventListener('DOMContentLoaded', function() {
    const criticalAlerts = document.querySelectorAll('.pulse-alert');
    if (criticalAlerts.length > 0) {
        // Play sound notification jika ada kondisi kritis
        // const audio = new Audio(BASE_URL . '/public/sounds/alert.mp3');
        // audio.play().catch(e => console.log('Audio notification disabled'));
        
        console.log('⚠️ PERINGATAN: Ditemukan ' + criticalAlerts.length + ' poli dengan kondisi KRITIS!');
    }
});
</script>

<!-- Row 2: Recent Patients & Security -->
<div class="row g-4 align-items-stretch">
    <!-- 4. Pergerakan Pasien (Log Realtime) -->
    <div class="col-lg-8" style="animation: slideUpFadeIn 0.8s ease-out 0.7s forwards; opacity: 0;">
        <div class="card card-exclusive px-4 py-4 border-0 shadow-sm h-100" style="background: white; border-radius: 24px;">
            <div class="d-flex justify-content-between align-items-center mb-4 px-2">
                <div>
                    <h5 class="fw-900 mb-1 text-slate-800" style="font-size: 1.15rem; letter-spacing: -0.3px;">Pergerakan Pasien</h5>
                    <p class="text-slate-400 small mb-0 fw-700 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">Log Real-time Unit Layanan</p>
                </div>
                <a href="<?= BASE_URL ?>/modules/admin/laporan_kunjungan_view.php" class="btn btn-outline-slate rounded-pill px-4 py-2 fw-900 text-slate-600 border-2" style="font-size: 0.7rem; letter-spacing: 0.5px;">
                    LIHAT LOG LENGKAP <i class="bi bi-arrow-right-short ms-1 fs-5"></i>
                </a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" style="border-collapse: separate; border-spacing: 0 8px;">
                    <thead>
                        <tr class="text-slate-400 fw-800 border-0" style="font-size: 0.65rem; letter-spacing: 1.2px; text-transform: uppercase;">
                            <th class="ps-3 border-0">Identitas Pasien</th>
                            <th class="border-0 text-center">Metode Bayar</th>
                            <th class="border-0 text-center">Pukul</th>
                            <th class="border-0 text-end pe-3">Status Terkini</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php mysqli_data_seek($latest_visits, 0); while ($v = mysqli_fetch_assoc($latest_visits)): ?>
                            <tr class="shadow-sm-hover transition-all" style="background: #fcfdfe; border-radius: 12px;">
                                <td class="ps-3 border-0 py-3" style="border-top-left-radius: 12px; border-bottom-left-radius: 12px;">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="avatar-box" style="width: 36px; height: 36px; border-radius: 12px; font-size: 0.8rem; background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%); color: #475569; border: 0; box-shadow: none; font-weight: 800;">
                                            <?= strtoupper(substr($v['nama_pasien'], 0, 1)) ?>
                                        </div>
                                        <div>
                                            <div class="fw-900 text-slate-700" style="font-size: 0.85rem; letter-spacing: -0.2px;"><?= htmlspecialchars($v['nama_pasien']) ?></div>
                                            <div class="text-slate-400 fw-800" style="font-size: 0.65rem;">ID RM: <span class="text-emerald-600"><?= htmlspecialchars($v['no_rm']) ?></span></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="border-0 text-center py-3">
                                    <?php if(strtolower($v['jenis_pembayaran'] ?? '') == 'bpjs'): ?>
                                        <span class="badge border-0 fw-900 px-3 py-2 rounded-pill shadow-sm" style="font-size: 0.6rem; background: #059669; color: #ffffff; letter-spacing: 0.5px;">
                                            <i class="bi bi-card-checklist me-1"></i> BPJS
                                        </span>
                                    <?php elseif(strtolower($v['jenis_pembayaran'] ?? '') == 'umum'): ?>
                                        <span class="badge border-0 fw-900 px-3 py-2 rounded-pill shadow-sm" style="font-size: 0.6rem; background: #2563eb; color: #ffffff; letter-spacing: 0.5px;">
                                            <i class="bi bi-person-fill me-1"></i> UMUM
                                        </span>
                                    <?php else: ?>
                                        <span class="badge border-0 fw-900 px-3 py-2 rounded-pill shadow-sm" style="font-size: 0.6rem; background: #64748b; color: #ffffff; letter-spacing: 0.5px;">
                                            <i class="bi bi-question-circle me-1"></i> BELUM SET
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="border-0 text-center py-3">
                                    <div class="text-slate-800 fw-900" style="font-size: 0.85rem;"><?= date('H:i', strtotime($v['tgl_kunjungan'])) ?></div>
                                    <div class="text-slate-400 fw-800" style="font-size: 0.55rem;">WIB</div>
                                </td>
                                <td class="border-0 text-end pe-3 py-3" style="border-top-right-radius: 12px; border-bottom-right-radius: 12px;">
                                    <?php
                                    $status_map = [
                                        'menunggu_skrining' => ['bg' => '#10b981', 'color' => '#ffffff', 'label' => 'LOKET'],
                                        'antri'             => ['bg' => '#3b82f6', 'color' => '#ffffff', 'label' => 'ANTRE'],
                                        'dipanggil'         => ['bg' => '#8b5cf6', 'color' => '#ffffff', 'label' => 'DIPANGGIL'],
                                        'periksa'           => ['bg' => '#2563eb', 'color' => '#ffffff', 'label' => 'PERIKSA'],
                                        'menunggu_obat'     => ['bg' => '#f59e0b', 'color' => '#ffffff', 'label' => 'APOTEK'],
                                        'menunggu_bayar'    => ['bg' => '#ef4444', 'color' => '#ffffff', 'label' => 'KASIR'],
                                        'lunas'             => ['bg' => '#64748b', 'color' => '#ffffff', 'label' => 'SELESAI']
                                    ];
                                    $st = $status_map[$v['status']] ?? ['bg' => '#f1f5f9', 'color' => '#1e293b', 'label' => strtoupper($v['status'])];
                                    ?>
                                    <span class="badge rounded-pill fw-900 border-0 shadow-sm" style="background: <?= $st['bg'] ?>; color: <?= $st['color'] ?>; font-size: 0.6rem; padding: 7px 15px; letter-spacing: 0.5px;">
                                        <?= $st['label'] ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- 5. Strategic Access Control (Keamanan SIK) -->
    <div class="col-lg-4">
        <div class="card card-exclusive p-4 h-100 border-0 shadow-sm" style="background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%); border-radius: 24px; animation: slideUpFadeIn 0.8s ease-out 0.9s forwards; opacity: 0;">
            <div class="d-flex align-items-center gap-3 mb-4">
                <div class="flex-shrink-0" style="width: 48px; height: 48px; background: rgba(15, 23, 42, 0.05); border-radius: 16px; display: flex; align-items: center; justify-content: center; color: #1e293b;">
                    <i class="bi bi-shield-lock fs-4"></i>
                </div>
                <div>
                    <h5 class="fw-900 mb-0 text-slate-800" style="font-size: 1.15rem; letter-spacing: -0.3px;">Keamanan SIK</h5>
                    <small class="text-slate-400 fw-700 text-uppercase" style="font-size: 0.65rem; letter-spacing: 0.5px;">Integritas Akses Data</small>
                </div>
            </div>
            <div class="text-center py-4 d-flex flex-column align-items-center justify-content-center flex-grow-1">
                <div class="position-relative mx-auto mb-4" style="width: 100px; height: 100px;">
                    <div class="scanner-aura" style="width: 100px; height: 100px;">
                        <div class="scanner-visual" style="width: 90px; height: 90px; background: white; border: 1px solid #f1f5f9;">
                            <div class="scanner-line"></div>
                            <i class="bi bi-shield-shaded text-emerald-500 fs-1" style="position: relative; z-index: 5;"></i>
                        </div>
                    </div>
                </div>
                <p class="small fw-800 text-slate-500 px-4 mb-4" style="line-height: 1.6;">Audit real-time aktivitas petugas terhadap basis data medis pasien.</p>
            </div>
            <button id="btnIntegrity" class="btn btn-emerald w-100 rounded-pill py-3 fw-900 border-0 shadow-sm mt-auto" style="font-size: 0.8rem; background: var(--emerald-mid); color: white; letter-spacing: 0.5px;">AKTIFKAN MODAL AUDIT</button>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnIntegrity = document.getElementById('btnIntegrity');
    if (btnIntegrity) {
        btnIntegrity.addEventListener('click', function() {
            let timerInterval;
            Swal.fire({
                title: '<div class="text-slate-800 fw-900" style="font-size: 1.3rem; letter-spacing: -0.5px;">SECURITY SCAN IN PROGRESS</div>',
                html: `
                    <div style="padding: 10px 0;">
                        <div class="scanner-container mb-4">
                            <div class="scanner-radar"></div>
                            <div class="scanner-icon-box">
                                <i class="bi bi-shield-lock-fill text-emerald-500" style="font-size: 2.5rem;"></i>
                            </div>
                        </div>
                        <div class="status-box" style="background: #f8fafc; padding: 15px; border-radius: 16px; border: 1px solid #e2e8f0;">
                            <div style="font-size: 0.65rem; color: #64748b; font-weight: 800; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 6px;">Core Security Protocol</div>
                            <div id="scanStatus" style="font-size: 0.9rem; color: #10b981; font-weight: 900;">INITIALIZING SYSTEMS...</div>
                        </div>
                    </div>
                `,
                timer: 5500,
                timerProgressBar: true,
                showConfirmButton: false,
                allowOutsideClick: false,
                didOpen: () => {
                    const statusEl = document.getElementById('scanStatus');
                    const steps = [
                        'ESTABLISHING SECURE LINK...',
                        'AUDITING [PATIENT_DATA]...',
                        'AUDITING [VISIT_LOGS]...',
                        'AUDITING [PHARMACY_STOCK]...',
                        'ENCRYPTING AUDIT PACKAGE...',
                        'VALIDATING AUTH TOKENS...',
                        'FINALIZING INTEGRITY REPORT...'
                    ];
                    let stepIdx = 0;
                    timerInterval = setInterval(() => {
                        if (statusEl) {
                            statusEl.textContent = steps[Math.min(stepIdx++, steps.length - 1)];
                        }
                    }, 700);
                },
                willClose: () => {
                    clearInterval(timerInterval);
                }
            }).then(async () => {
                try {
                    const response = await fetch('<?= BASE_URL ?>/app/ajax/system_integrity.php');
                    const data = await response.json();
                    
                    if (data.success) {
                        // Success - Tampilan Premium
                        let detailsHtml = '';
                        if (data.details && data.details.length > 0) {
                            detailsHtml = '<div class="integrity-card mt-3">';
                            detailsHtml += '<div style="font-size: 0.7rem; color: #059669; font-weight: 900; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px; opacity: 0.7;">Security Audit Trace</div>';
                            data.details.forEach((detail, idx) => {
                                detailsHtml += `<div class="integrity-item" style="animation-delay: ${idx * 0.1}s">
                                    <i class="bi bi-shield-check"></i>
                                    <span>${detail}</span>
                                </div>`;
                            });
                            detailsHtml += '</div>';
                        }
                        
                        Swal.fire({
                            icon: 'success',
                            title: '<div class="text-slate-800 fw-900" style="font-size: 1.4rem; letter-spacing: -0.5px;">VERIFICATION SECURED</div>',
                            html: `
                                <div style="padding: 10px 0;">
                                    <p class="text-slate-500 fw-600 mb-0" style="font-size: 1rem;">${data.message}</p>
                                    ${detailsHtml}
                                </div>
                            `,
                            footer: '<div style="background: linear-gradient(135deg, #10b981 0%, #059669 100%); color: white; padding: 10px 24px; border-radius: 30px; font-size: 0.8rem; font-weight: 900; letter-spacing: 0.5px; box-shadow: 0 4px 15px rgba(5, 150, 105, 0.3);"><i class="bi bi-patch-check-fill me-2"></i>SISTEM 100% TERVERIFIKASI</div>',
                            confirmButtonColor: '#10b981',
                            confirmButtonText: '<span style="font-weight: 800; letter-spacing: 0.5px; text-transform: uppercase; font-size: 0.85rem;">Selesai & Tutup</span>',
                            customClass: { 
                                popup: 'swal-glass-premium',
                                confirmButton: 'rounded-pill px-5 py-3 shadow-sm transition-all'
                            }
                        });
                    } else {
                        throw new Error(data.message);
                    }
                } catch (error) {
                    Swal.fire({
                        icon: 'error',
                        title: '<span style="font-size: 1.3rem; letter-spacing: -0.5px;">PERINGATAN: PELANGGARAN!</span>',
                        html: `
                            <div style="padding: 10px 0;">
                                <div style="font-size: 0.95rem; color: #475569; font-weight: 600; line-height: 1.6;">
                                    ${error.message || 'Ditemukan kesalahan integritas kritis pada sistem!'}
                                </div>
                            </div>
                        `,
                        footer: '<div style="color: #dc2626; font-weight: 700; font-size: 0.8rem; letter-spacing: 0.3px;"><i class="bi bi-exclamation-triangle-fill me-2"></i>PROTOKOL DARURAT DIPERLUKAN</div>',
                        confirmButtonColor: '#ef4444',
                        confirmButtonText: '<span style="font-weight: 700; letter-spacing: 0.3px;">TUTUP</span>',
                        customClass: { 
                            popup: 'swal-glass-premium',
                            confirmButton: 'rounded-pill px-4 py-2 shadow-sm'
                        }
                    });
                }
            });
        });
    }
});
</script>

<style>
@keyframes scan {
    0% { top: 0; }
    100% { top: 100%; }
}
.swal-glass-premium {
    border-radius: 24px !important;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15) !important;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Logic Chart Penyakit
    const ctx = document.getElementById('diseasePieChart');
    if (ctx) {
        const labels = <?= json_encode($chart_labels ?? []) ?>;
        const data = <?= json_encode($chart_data ?? []) ?>;
        
        const myChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: [
                        '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4'
                    ],
                    borderWidth: 0,
                    hoverOffset: 15
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            padding: 20,
                            usePointStyle: true,
                            font: {
                                family: "'Plus Jakarta Sans', sans-serif",
                                size: 10,
                                weight: '700'
                            },
                            color: '#64748b'
                        }
                    },
                    tooltip: {
                        borderRadius: 12,
                        padding: 12,
                        titleFont: { size: 14, weight: 'bold' },
                        bodyFont: { size: 12 },
                        backgroundColor: 'rgba(15, 23, 42, 0.9)',
                        displayColors: true
                    }
                },
                cutout: '70%'
            }
        });

        // View Switcher
        document.querySelectorAll('.disease-view-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const view = this.dataset.view;
                document.querySelectorAll('.disease-view-btn').forEach(b => b.classList.remove('active', 'btn-primary'));
                this.classList.add('active', 'btn-primary');
                
                if (view === 'chart') {
                    document.getElementById('diseaseChartContainer').style.display = 'block';
                    document.getElementById('diseaseList').style.display = 'none';
                } else {
                    document.getElementById('diseaseChartContainer').style.display = 'none';
                    document.getElementById('diseaseList').style.display = 'block';
                }
            });
        });
        
        // Default Active Button Style
        const chartBtn = document.querySelector('.disease-view-btn[data-view="chart"]');
        if (chartBtn) chartBtn.classList.add('btn-primary');
    }
});
</script>

<style>
.disease-view-btn.active { background: white !important; color: #10b981 !important; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
.disease-view-btn { color: #94a3b8; border: none !important; }
.bg-slate-100 { background: #f1f5f9; }
</style>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



