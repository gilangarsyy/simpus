<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Auth Check (Apotek = 5, Admin = 1)
if (!isset($_SESSION['role_id']) || ($_SESSION['role_id'] != 5 && $_SESSION['role_id'] != 1)) {
    header("Location: ../../index.php");
    exit;
}

$page_title = "Dashboard Farmasi";
$active_menu = "dashboard";
$today = date('Y-m-d');

// 1. Stats Antrian
$q_pending = "SELECT COUNT(*) FROM kunjungan k 
              JOIN resep_poli rp ON k.id = rp.kunjungan_id 
              WHERE DATE(k.tgl_kunjungan) = '$today' 
              AND k.sudah_ambil_obat = 0 
              AND (k.status = 'lunas' OR k.jenis_pembayaran = 'bpjs')";
$count_pending = mysqli_fetch_row(mysqli_query($koneksi, $q_pending))[0] ?? 0;

$q_selesai = "SELECT COUNT(*) FROM kunjungan k WHERE DATE(k.tgl_kunjungan) = '$today' AND k.sudah_ambil_obat = 1";
$count_selesai = mysqli_fetch_row(mysqli_query($koneksi, $q_selesai))[0] ?? 0;

// 2. Stok Kritis
$q_kritis = "SELECT COUNT(*) FROM obat WHERE stok < stok_minimal AND status = 'aktif'";
$count_kritis = mysqli_fetch_row(mysqli_query($koneksi, $q_kritis))[0] ?? 0;

// 3. Near Expiry
$q_expired = "SELECT COUNT(DISTINCT obat_id) FROM inventaris_farmasi WHERE expiry_date <= DATE_ADD('$today', INTERVAL 90 DAY) AND current_stock > 0";
$count_expired = mysqli_fetch_row(mysqli_query($koneksi, $q_expired))[0] ?? 0;

// 4. Live Queues
$list_ready = mysqli_query($koneksi, "SELECT k.nomor_antrian, p.nama, pol.nama_poli FROM kunjungan k JOIN pasien p ON k.pasien_id = p.id JOIN poli pol ON k.poli_id = pol.id WHERE DATE(k.tgl_kunjungan) = '$today' AND k.sudah_ambil_obat = 0 AND k.resep_siap = 1 ORDER BY k.nomor_antrian ASC LIMIT 5");
$list_process = mysqli_query($koneksi, "SELECT k.nomor_antrian, p.nama FROM kunjungan k JOIN pasien p ON k.pasien_id = p.id WHERE DATE(k.tgl_kunjungan) = '$today' AND k.sudah_ambil_obat = 0 AND k.resep_siap = 0 AND (k.status = 'lunas' OR k.jenis_pembayaran = 'bpjs') ORDER BY k.nomor_antrian ASC LIMIT 5");

require_once $ROOT . '/partials/header_apotek.php';
?>

<style>
    .letter-spacing-1 { letter-spacing: 0.5px; }
    .fw-800 { font-weight: 700; }
    .fw-900 { font-weight: 800; }
    .hover-success:hover { color: #198754 !important; }
    .card-hub { border-radius: 16px; border: none; box-shadow: 0 5px 20px rgba(0,0,0,0.03); }
    .bg-emerald { background-color: #10b981; }
    .text-emerald { color: #10b981; }
    .animate-up { animation: slideUp 0.5s ease-out forwards; }
    @keyframes slideUp { from { opacity: 0; transform: translateY(15px); } to { opacity: 1; transform: translateY(0); } }
</style>

<div class="container py-5">
    
    <div class="d-flex justify-content-between align-items-center mb-5 animate-up">
        <div>
            <h4 class="fw-bold text-dark mb-1 text-uppercase letter-spacing-1">Ringkasan Operasional</h4>
            <p class="text-muted small mb-0">Selamat datang kembali, monitor performa farmasi hari ini.</p>
        </div>
        <div class="d-flex gap-2">
             <a href="../../display_antrian_apotik.php" target="_blank" class="btn btn-light border btn-sm rounded-pill px-3 fw-bold">Monitor TV</a>
             <a href="antrian.php" class="btn btn-emerald btn-sm rounded-pill px-3 fw-bold shadow-sm">Layani Pasien</a>
        </div>
    </div>

    <!-- METRICS -->
    <div class="row g-4 mb-5 animate-up" style="animation-delay: 0.1s;">
        <div class="col-md-3">
            <div class="card card-hub p-3 bg-white border-start border-4 border-warning">
                <div class="small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.7rem;">Antrian Menunggu</div>
                <div class="h3 fw-bold mb-0"><?= $count_pending ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-hub p-3 bg-white border-start border-4 border-success">
                <div class="small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.7rem;">Selesai Dilayani</div>
                <div class="h3 fw-bold mb-0 text-success"><?= $count_selesai ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-hub p-3 bg-white border-start border-4 border-danger">
                <div class="small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.7rem;">Obat Stok Kritis</div>
                <div class="h3 fw-bold mb-0 text-danger"><?= $count_kritis ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-hub p-3 bg-white border-start border-4 border-info">
                <div class="small fw-bold text-muted text-uppercase mb-1" style="font-size: 0.7rem;">Mendekati Expired</div>
                <div class="h3 fw-bold mb-0 text-info"><?= $count_expired ?></div>
            </div>
        </div>
    </div>

    <div class="row g-5 animate-up" style="animation-delay: 0.2s;">
        <!-- LIVE TRAFFIC -->
        <div class="col-lg-8">
            <div class="card card-hub overflow-hidden mb-4">
                <div class="card-header bg-emerald text-white p-4 border-0 d-flex justify-content-between">
                    <h5 class="fw-800 mb-0">SIAP DISERAHKAN</h5>
                    <span class="badge bg-white text-emerald fw-900 rounded-pill px-3">LIVE</span>
                </div>
                <div class="p-0 table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="bg-light">
                            <tr class="small fw-bold text-muted text-uppercase">
                                <th class="ps-4">No. Antrian</th>
                                <th class="py-3">Pasien</th>
                                <th class="text-center">Asal Unit</th>
                                <th class="text-end pe-4">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(mysqli_num_rows($list_ready) > 0): while($r = mysqli_fetch_assoc($list_ready)): ?>
                                <tr>
                                    <td class="ps-4"><span class="badge bg-success bg-opacity-10 text-success fs-5 fw-900 px-3 py-2 rounded-3"><?= $r['nomor_antrian'] ?></span></td>
                                    <td class="py-4">
                                        <div class="fw-800 text-dark"><?= strtoupper($r['nama']) ?></div>
                                        <small class="text-success small fw-bold"><i class="bi bi-patch-check"></i> Racikan Selesai</small>
                                    </td>
                                    <td class="text-center"><span class="badge bg-light text-dark border px-3"><?= strtoupper($r['nama_poli']) ?></span></td>
                                    <td class="text-end pe-4"><a href="antrian.php" class="btn btn-sm btn-emerald rounded-pill px-3 fw-bold">Panggil</a></td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr><td colspan="4" class="text-center py-5 text-muted small fw-bold">Belum ada pasien siap serah.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- QUICK HUB -->
        <div class="col-lg-4">
            <div class="card card-hub p-4 bg-white mb-4">
                <h6 class="fw-800 text-dark mb-4 text-uppercase border-bottom pb-2">Pintu Pintas Farmasi</h6>
                <div class="d-grid gap-3">
                    <a href="stok_batch.php?tab=penerimaan" class="btn btn-light border-2 text-start p-3 rounded-4 d-flex align-items-center gap-3">
                        <div class="p-2 bg-emerald rounded-3 text-white"><i class="bi bi-box-arrow-in-down fs-4"></i></div>
                        <div>
                            <div class="fw-800 text-dark">Terima Barang</div>
                            <small class="text-muted">Input stok baru hari ini</small>
                        </div>
                    </a>
                    <a href="stok_batch.php?tab=rak" class="btn btn-light border-2 text-start p-3 rounded-4 d-flex align-items-center gap-3">
                        <div class="p-2 bg-primary rounded-3 text-white"><i class="bi bi-layers fs-4"></i></div>
                        <div>
                            <div class="fw-800 text-dark">Cek Stok Rak</div>
                            <small class="text-muted">Pantau sisa obat apotek</small>
                        </div>
                    </a>
                    <a href="master_obat.php" class="btn btn-light border-2 text-start p-3 rounded-4 d-flex align-items-center gap-3">
                        <div class="p-2 bg-dark rounded-3 text-white"><i class="bi bi-gear fs-4"></i></div>
                        <div>
                            <div class="fw-800 text-dark">Katalog Master</div>
                            <small class="text-muted">Setting nama & harga obat</small>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>

</div>

<?php require_once $ROOT . '/partials/footer_apotek.php'; ?>



