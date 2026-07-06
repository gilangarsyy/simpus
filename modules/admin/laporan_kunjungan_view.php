<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Role Validation
requireRole(1);

$page_title = "Laporan Kunjungan";
$active_menu = "laporan";
$breadcrumbs = [
    "Pusat Pelaporan" => "laporan_index.php",
    "Laporan Kunjungan" => null
];

// Params
$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('m');
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');
$poli_filter = isset($_GET['poli_id']) ? $_GET['poli_id'] : '';

// Data Poli untuk Filter
$q_poli = mysqli_query($koneksi, "SELECT * FROM poli ORDER BY nama_poli ASC");
$poli_list = [];
while ($row = mysqli_fetch_assoc($q_poli)) {
    $poli_list[] = $row;
}

// Query Utama
$where = "WHERE MONTH(k.tgl_kunjungan) = '$bulan' AND YEAR(k.tgl_kunjungan) = '$tahun'";
if (!empty($poli_filter)) {
    $where .= " AND k.poli_id = '$poli_filter'";
}

$sql = "
    SELECT 
        k.tgl_kunjungan,
        k.nomor_antrian,
        k.jenis_pembayaran,
        p.no_rm,
        p.nama,
        p.jk,
        p.alamat,
        po.nama_poli
    FROM kunjungan k
    JOIN pasien p ON k.pasien_id = p.id
    JOIN poli po ON k.poli_id = po.id
    $where
    ORDER BY k.tgl_kunjungan DESC, k.id DESC
";

$result = mysqli_query($koneksi, $sql);
$data = [];
$stats = [
    'total' => 0,
    'bpjs' => 0,
    'umum' => 0,
    'laki' => 0,
    'perempuan' => 0
];

while ($row = mysqli_fetch_assoc($result)) {
    $data[] = $row;
    $stats['total']++;
    
    if (strtolower($row['jenis_pembayaran']) == 'bpjs') $stats['bpjs']++;
    else $stats['umum']++;
    
    if ($row['jk'] == 'L') $stats['laki']++;
    else $stats['perempuan']++;
}

// Nama Bulan
$nama_bulan_ind = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];

require_once $ROOT . '/partials/header_admin.php';
?>

<!-- Page Header & Filters -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4 gap-3 animate-slide-down">
    <div>
        <h1 class="fw-800 text-dark mb-0 ls-tight">Laporan Kunjungan Pasien</h1>
        <p class="text-secondary fw-500 mb-0">
            Periode: <span class="text-primary fw-bold"><?= $nama_bulan_ind[$bulan] ?> <?= $tahun ?></span>
        </p>
    </div>

    <div class="d-flex flex-column flex-sm-row gap-2">
        <!-- Filter Form -->
        <form method="GET" class="d-flex align-items-center gap-2 bg-white p-1 rounded-pill shadow-sm border border-light">
            <!-- Poli Filter -->
            <select name="poli_id" class="form-select form-select-sm border-0 bg-transparent fw-bold text-dark ps-3 py-2" style="width: 140px; cursor: pointer;">
                <option value="">Semua Poli</option>
                <?php foreach($poli_list as $p): ?>
                    <option value="<?= $p['id'] ?>" <?= $poli_filter == $p['id'] ? 'selected' : '' ?>>
                        <?= $p['nama_poli'] ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <div class="vr opacity-25 py-2"></div>
            <!-- Bulan -->
            <select name="bulan" class="form-select form-select-sm border-0 bg-transparent fw-bold text-dark py-2" style="width: 100px; cursor: pointer;">
                <?php foreach($nama_bulan_ind as $k => $v): ?>
                    <option value="<?= $k ?>" <?= $k == $bulan ? 'selected' : '' ?>><?= $v ?></option>
                <?php endforeach; ?>
            </select>
            <div class="vr opacity-25 py-2"></div>
            <!-- Tahun -->
            <select name="tahun" class="form-select form-select-sm border-0 bg-transparent fw-bold text-dark py-2" style="width: 80px; cursor: pointer;">
                <?php for($y = date('Y'); $y >= 2024; $y--): ?>
                    <option value="<?= $y ?>" <?= $y == $tahun ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-primary rounded-circle shadow-sm flex-shrink-0 d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                <i class="bi bi-filter"></i>
            </button>
        </form>

        <a href="laporan_kunjungan_print.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&poli_id=<?= $poli_filter ?>" target="_blank" class="btn btn-dark rounded-pill px-4 fw-bold shadow-sm d-flex align-items-center gap-2 h-100">
            <i class="bi bi-printer-fill text-warning"></i> 
            <span>Cetak PDF</span>
        </a>
        <a href="laporan_kunjungan_export.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&poli_id=<?= $poli_filter ?>" target="_blank" class="btn btn-success rounded-pill px-4 fw-bold shadow-sm d-flex align-items-center gap-2 h-100">
            <i class="bi bi-file-earmark-excel-fill"></i> 
            <span>Export Excel</span>
        </a>
    </div>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <!-- Total Kunjungan -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100 position-relative overflow-hidden bg-white">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="icon-shape rounded-3 bg-primary bg-opacity-10 text-primary p-3">
                    <i class="bi bi-people-fill fs-3"></i>
                </div>
                <div>
                    <h6 class="text-muted text-uppercase fw-bold small mb-1 ls-wider">Total Kunjungan</h6>
                    <h2 class="fw-900 text-dark mb-0"><?= number_format($stats['total']) ?></h2>
                </div>
            </div>
            <div class="position-absolute bottom-0 start-0 w-100" style="height: 4px; background: linear-gradient(90deg, var(--bs-primary) 0%, transparent 100%);"></div>
        </div>
    </div>
    
    <!-- Pasien BPJS -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100 position-relative overflow-hidden bg-white">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="icon-shape rounded-3 bg-success bg-opacity-10 text-success p-3">
                    <i class="bi bi-person-vcard-fill fs-3"></i>
                </div>
                <div>
                    <h6 class="text-muted text-uppercase fw-bold small mb-1 ls-wider">Pasien BPJS</h6>
                    <h2 class="fw-900 text-dark mb-0"><?= number_format($stats['bpjs']) ?></h2>
                </div>
            </div>
            <div class="position-absolute bottom-0 start-0 w-100" style="height: 4px; background: linear-gradient(90deg, var(--bs-success) 0%, transparent 100%);"></div>
        </div>
    </div>
    
    <!-- Pasien UMUM -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 h-100 position-relative overflow-hidden bg-white">
            <div class="card-body d-flex align-items-center gap-3 p-4">
                <div class="icon-shape rounded-3 bg-warning bg-opacity-10 text-warning p-3">
                    <i class="bi bi-wallet2 fs-3"></i>
                </div>
                <div>
                    <h6 class="text-muted text-uppercase fw-bold small mb-1 ls-wider">Pasien Umum</h6>
                    <h2 class="fw-900 text-dark mb-0"><?= number_format($stats['umum']) ?></h2>
                </div>
            </div>
            <div class="position-absolute bottom-0 start-0 w-100" style="height: 4px; background: linear-gradient(90deg, var(--bs-warning) 0%, transparent 100%);"></div>
        </div>
    </div>
</div>

<!-- Data Table -->
<div class="card border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="card-body p-0">
        <div class="table-responsive custom-scroll" style="max-height: 600px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light" style="position: sticky; top: 0; z-index: 10;">
                    <tr class="text-secondary fw-bold text-uppercase shadow-sm" style="font-size: 0.75rem; letter-spacing: 0.5px;">
                        <th class="ps-4 py-3 bg-light" style="width: 5%;">No</th>
                        <th class="py-3 bg-light" style="width: 15%;">Waktu Kunjungan</th>
                        <th class="py-3 bg-light" style="width: 25%;">Pasien</th>
                        <th class="py-3 bg-light text-center" style="width: 5%;">L/P</th>
                        <th class="py-3 bg-light" style="width: 25%;">Alamat</th>
                        <th class="py-3 bg-light" style="width: 15%;">Poli Tujuan</th>
                        <th class="pe-4 py-3 text-end bg-light" style="width: 10%;">Metode Bayar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($data)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <div class="d-flex flex-column align-items-center justify-content-center">
                                    <i class="bi bi-inbox-fill text-secondary opacity-25" style="font-size: 3rem;"></i>
                                    <p class="text-secondary fw-bold mt-3">Tidak ada data kunjungan untuk periode ini.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $no=1; foreach($data as $d): ?>
                            <tr>
                                <td class="ps-4 fw-bold text-secondary"><?= $no++ ?></td>
                                <td>
                                    <div class="d-flex flex-column">
                                        <span class="fw-bold text-dark"><?= date('d/m/Y', strtotime($d['tgl_kunjungan'])) ?></span>
                                        <span class="small text-secondary badge bg-light text-dark border mt-1 w-auto" style="width: fit-content;">
                                            Antrian: <?= $d['nomor_antrian'] ?>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?= htmlspecialchars($d['nama']) ?></div>
                                    <div class="small text-muted font-monospace"><i class="bi bi-card-heading me-1"></i><?= $d['no_rm'] ?></div>
                                </td>
                                <td class="text-center">
                                    <?php if($d['jk'] == 'L'): ?>
                                        <span class="badge rounded-circle bg-primary bg-opacity-10 text-primary p-2" title="Laki-laki" style="width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center;">L</span>
                                    <?php else: ?>
                                        <span class="badge rounded-circle bg-danger bg-opacity-10 text-danger p-2" title="Perempuan" style="width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center;">P</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="text-secondary small" style="line-height: 1.4;">
                                        <?= htmlspecialchars($d['alamat']) ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-info bg-opacity-10 text-info border border-info rounded-pill px-3 py-2">
                                        <?= htmlspecialchars($d['nama_poli'] ?? '-') ?>
                                    </span>
                                </td>
                                <td class="pe-4 text-end">
                                    <?php 
                                    $bayar = strtolower($d['jenis_pembayaran'] ?? ''); 
                                    if($bayar == 'bpjs'): 
                                    ?>
                                        <span class="badge bg-success bg-opacity-75 rounded-pill px-3 py-2 shadow-sm">
                                            <i class="bi bi-person-vcard-fill me-1"></i> BPJS
                                        </span>
                                    <?php elseif($bayar == 'umum'): ?>
                                        <span class="badge bg-warning text-dark rounded-pill px-3 py-2 shadow-sm">
                                            <i class="bi bi-cash-stack me-1"></i> UMUM
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary rounded-pill px-3">
                                            <?= strtoupper($bayar ?: 'N/A') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot class="bg-light shadow-sm" style="position: sticky; bottom: 0; z-index: 10;">
                    <tr class="fw-bold text-secondary">
                        <td colspan="6" class="text-end py-3 text-uppercase small letter-spacing-1 ps-4 border-top-0">Total Kunjungan</td>
                        <td class="text-end pe-4 py-3 fs-5 text-primary border-top-0"><?= number_format($stats['total']) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



