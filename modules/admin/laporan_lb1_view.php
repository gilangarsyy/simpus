<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Role Validation: Admin Only
requireRole(1);

$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('m');
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');

// Helper Tanggal Indo
$nama_bulan_arr = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];
$nama_bulan = $nama_bulan_arr[$bulan] ?? 'Bulan Tidak Valid';

// Query Data LB1 (Group by Diagnosa)
// Mengambil semua diagnosa, diurutkan dari yang terbanyak (Kasus Baru + Lama)
$query = "
    SELECT 
        diagnosa,
        COUNT(*) as total,
        -- Kolom status tidak ada di rekam_medis, simplified count saja
        COUNT(CASE WHEN p.jk = 'L' THEN 1 END) as laki,
        COUNT(CASE WHEN p.jk = 'P' THEN 1 END) as perempuan
    FROM rekam_medis rm
    JOIN pasien p ON rm.pasien_id = p.id
    WHERE DATE_FORMAT(rm.created_at, '%Y-%m') = '$tahun-$bulan'
      AND rm.diagnosa != ''
    GROUP BY rm.diagnosa
    ORDER BY total DESC
";

$result = mysqli_query($koneksi, $query);

$page_title = "Laporan LB1 - " . $nama_bulan . " " . $tahun;
$active_menu = "laporan";
$breadcrumbs = [
    "Pusat Pelaporan" => "laporan_index.php",
    "Laporan LB1" => null
];
require_once $ROOT . '/partials/header_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4" style="animation: slideUpFadeIn 0.6s ease-out forwards;">
    <div>
        <h1 class="fw-900 text-slate-800 mb-0" style="letter-spacing: -0.5px; font-size: 1.5rem;">Data Kesakitan (LB1)</h1>
        <p class="text-slate-500 fw-500 small">Periode: <span class="text-emerald-600 fw-800"><?= $nama_bulan ?> <?= $tahun ?></span></p>
    </div>
    
    <div class="d-flex gap-2">
        <a href="laporan_lb1_print.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn btn-emerald rounded-pill px-4 fw-800 shadow-sm d-flex align-items-center gap-2">
            <i class="bi bi-printer-fill"></i> Cetak PDF
        </a>
        <a href="laporan_lb1_export.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" target="_blank" class="btn btn-success rounded-pill px-4 fw-800 shadow-sm d-flex align-items-center gap-2">
            <i class="bi bi-file-earmark-excel-fill"></i> Export Excel
        </a>
    </div>
</div>

<div class="card card-exclusive border-0 shadow-sm" style="background: white; border-radius: 20px; animation: slideUpFadeIn 0.8s ease-out 0.2s forwards; opacity: 0;">
    <div class="card-body p-0">
        <!-- Paper Header Preview -->
        <div class="paper-header p-4 border-bottom bg-slate-50 rounded-top-4">
            <div class="d-flex align-items-center justify-content-center text-center gap-3 opacity-50">
                <i class="bi bi-file-earmark-medical fs-1 text-slate-400"></i>
                <div class="text-start">
                    <h6 class="fw-900 text-slate-700 mb-0 text-uppercase">Formulir Pelaporan SP2TP - LB1</h6>
                    <small class="fw-bold text-slate-400">LEMBAR PRATINJAU DATA</small>
                </div>
            </div>
        </div>

        <div class="table-responsive custom-scroll" style="max-height: 600px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light" style="position: sticky; top: 0; z-index: 10;">
                    <tr class="text-slate-500 fw-900 text-uppercase shadow-sm" style="font-size: 0.65rem; letter-spacing: 0.5px;">
                        <th class="ps-4 py-3 bg-light" style="width: 50px;">No</th>
                        <th class="py-3 bg-light">Jenis Penyakit (Diagnosa)</th>
                        <th class="py-3 text-center bg-light">Pasien L</th>
                        <th class="py-3 text-center bg-light">Pasien P</th>
                        <th class="py-3 text-center bg-light" style="width: 100px;">Total Kasus</th>
                        <th class="pe-4 py-3 text-end bg-light" style="width: 150px;">Persentase</th>
                    </tr>
                </thead>
                <tbody class="fw-600 text-slate-700" style="font-size: 0.85rem;">
                    <?php 
                    $no = 1;
                    $total_kunjungan_bulan_ini = 0;
                    // Hitung total dulu u/ persentase (cache data)
                    $data_cache = [];
                    while($row = mysqli_fetch_assoc($result)) {
                        $data_cache[] = $row;
                        $total_kunjungan_bulan_ini += $row['total'];
                    }
                    
                    if(count($data_cache) > 0):
                        foreach($data_cache as $d):
                            $persen = ($total_kunjungan_bulan_ini > 0) ? ($d['total'] / $total_kunjungan_bulan_ini) * 100 : 0;
                    ?>
                        <tr class="transition-all hover-bg-slate-50 border-bottom-dashed">
                            <td class="ps-4 py-3 text-slate-400 fw-bold" style="width: 50px;"><?= $no++ ?></td>
                            <td class="py-3">
                                <span class="d-block fw-800 text-slate-800"><?= htmlspecialchars($d['diagnosa']) ?></span>
                            </td>
                            <td class="text-center py-3 border-start border-end border-light" style="background: rgba(59, 130, 246, 0.05); width: 15%;">
                                <span class="badge rounded-pill px-2 py-1 user-select-none" style="background: rgba(59, 130, 246, 0.1); color: #2563eb;"><?= $d['laki'] ?></span>
                            </td>
                            <td class="text-center py-3 border-end border-light" style="background: rgba(236, 72, 153, 0.05); width: 15%;">
                                <span class="badge rounded-pill px-2 py-1 user-select-none" style="background: rgba(236, 72, 153, 0.1); color: #db2777;"><?= $d['perempuan'] ?></span>
                            </td>
                            <td class="text-center py-3 fw-900 text-slate-800" style="font-size: 1rem; width: 100px;">
                                <?= $d['total'] ?>
                            </td>
                            <td class="pe-4 py-3 text-end" style="width: 150px;">
                                <div class="d-flex align-items-center justify-content-end gap-2">
                                    <span class="small fw-bold text-slate-500"><?= number_format($persen, 1) ?>%</span>
                                    <div class="progress" style="width: 60px; height: 6px; border-radius: 10px;">
                                        <div class="progress-bar bg-emerald-400" role="progressbar" style="width: <?= $persen ?>%" aria-valuenow="<?= $persen ?>" aria-valuemin="0" aria-valuemax="100"></div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php 
                        endforeach; 
                    else:
                    ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 opacity-50">
                                <i class="bi bi-folder-x fs-1 d-block mb-2"></i>
                                <span class="fw-bold">Belum ada data kesakitan untuk periode ini.</span>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <tfoot class="bg-light shadow-sm" style="position: sticky; bottom: 0; z-index: 10;">
                    <tr class="fw-900 text-slate-700">
                        <td colspan="4" class="text-end py-3 text-uppercase small letter-spacing-1 ps-4 border-top-0">Total Kunjungan Sakit</td>
                        <td class="text-center py-3 fs-6 text-emerald-600 border-top-0"><?= number_format($total_kunjungan_bulan_ini) ?></td>
                        <td class="border-top-0"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



