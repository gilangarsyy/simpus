<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Role Validation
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

// Query Data LB1 (Sama dengan View)
$query = "
    SELECT 
        diagnosa,
        COUNT(*) as total,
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan LB1 - <?= $nama_bulan ?> <?= $tahun ?></title>
    <!-- Gunakan CSS minimalis atau Bootstrap CDN untuk print layout -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            background: white; 
            font-family: "Times New Roman", Times, serif; 
            font-size: 12pt;
            color: #000;
        }
        .header-kop {
            border-bottom: 3px double #000;
            margin-bottom: 20px;
            padding-bottom: 10px;
        }
        .logo-print {
            width: 80px;
            height: auto;
        }
        .table-print {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .table-print th, .table-print td {
            border: 1px solid #000;
            padding: 6px 8px;
            font-size: 11pt;
        }
        .table-print th {
            background-color: #f0f0f0 !important;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
        }
        .text-xs { font-size: 10pt; }
        
        @media print {
            @page { size: 210mm 297mm; margin: 1.5cm; } /* Standard A4 Portrait */
            body { -webkit-print-color-adjust: exact; margin: 0; }
            .no-print { display: none !important; }
            .badge { 
                border: none !important; 
                color: #000 !important; 
                background: none !important;
                padding: 0;
            }
        }
    </style>
</head>
<body onload="window.print()">

    <!-- Tombol Kembali (Hilang saat diprint) -->
    <div class="container-fluid no-print py-3 bg-light border-bottom mb-4">
        <div class="container d-flex justify-content-between align-items-center">
            <a href="laporan_lb1_view.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>" class="btn btn-secondary btn-sm">
                &larr; Kembali
            </a>
            <button onclick="window.print()" class="btn btn-primary btn-sm">
                Cetak Laporan
            </button>
        </div>
    </div>

    <!-- Area Cetak -->
    <div class="container">
        
        <!-- KOP SURAT -->
        <!-- KOP SURAT -->
        <?php
        // Ambil Data Puskesmas
        $q_pusk = mysqli_query($koneksi, "SELECT * FROM puskesmas LIMIT 1");
        $pusk = mysqli_fetch_assoc($q_pusk);
        ?>

        <div class="header-kop d-flex align-items-center justify-content-center gap-4 text-center position-relative">
            <!-- Logo Kabupaten (Kiri) -->
            <div style="position: absolute; left: 0; top: 50%; transform: translateY(-50%);">
                <img src="../../public/images/fakfak.png" class="logo-print" alt="Logo Fakfak" style="width: 70px; height: auto; object-fit: contain;"> 
            </div>
            
            <!-- Logo Puskesmas (Kanan) -->
            <div style="position: absolute; right: 0; top: 50%; transform: translateY(-50%);">
                <img src="../../public/images/logo.png" class="logo-print" alt="Logo Puskesmas" style="width: 70px; height: auto; object-fit: contain;"> 
            </div>

            <div style="line-height: 1.2; width: 100%; padding: 0 80px;">
                <h5 class="mb-0 text-uppercase fw-bold">PEMERINTAH KABUPATEN <?= strtoupper($pusk['kabupaten'] ?? '......') ?></h5>
                <h4 class="mb-0 text-uppercase fw-bold">DINAS KESEHATAN</h4>
                <h3 class="mb-1 text-uppercase fw-bold">UPT DINKES <?= strtoupper($pusk['nama_puskesmas'] ?? '......') ?></h3>
                <small class="d-block"><?= $pusk['alamat'] ?? 'Alamat belum diatur' ?></small>
                <small class="d-block">Email: <?= $pusk['email'] ?? '-' ?> | Telp: <?= $pusk['telepon'] ?? '-' ?></small>
            </div>
        </div>

        <div class="text-center mb-4">
            <h5 class="fw-bold text-decoration-underline mb-0">LAPORAN DATA KESAKITAN (LB1)</h5>
            <p class="mb-0">Periode: <?= strtoupper($nama_bulan) ?> <?= $tahun ?></p>
        </div>

        <table class="table-print">
            <thead>
                <tr>
                    <th style="width: 5%;">No</th>
                    <th style="width: 55%;">Jenis Penyakit (Diagnosa)</th>
                    <th style="width: 10%;">Laki-laki</th>
                    <th style="width: 10%;">Perempuan</th>
                    <th style="width: 20%;">Total Kasus</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                if(mysqli_num_rows($result) > 0):
                    $no = 1;
                    $total_l = 0; $total_p = 0; $grand_total = 0;
                    while($d = mysqli_fetch_assoc($result)): 
                        $total_l += $d['laki'];
                        $total_p += $d['perempuan'];
                        $grand_total += $d['total'];
                ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td><?= htmlspecialchars($d['diagnosa']) ?></td>
                        <td class="text-center"><?= $d['laki'] ?></td>
                        <td class="text-center"><?= $d['perempuan'] ?></td>
                        <td class="text-center fw-bold"><?= $d['total'] ?></td>
                    </tr>
                <?php 
                    endwhile;
                ?>
                    <tr style="background-color: #f8f9fa; font-weight: bold;">
                        <td colspan="2" class="text-end pe-3">TOTAL KUNJUNGAN</td>
                        <td class="text-center"><?= $total_l ?></td>
                        <td class="text-center"><?= $total_p ?></td>
                        <td class="text-center"><?= $grand_total ?></td>
                    </tr>
                <?php
                else: 
                ?>
                    <tr>
                        <td colspan="5" class="text-center py-4">Tidak ada data kesakitan pada periode ini.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- TANDA TANGAN -->
        <div class="d-flex justify-content-end mt-5 pt-4">
            <div class="text-center" style="width: 250px;">
                <p class="mb-5">
                    <?= ucwords(strtolower($pusk['kabupaten'] ?? '......')) ?>, <?= date('d') ?> <?= $nama_bulan ?> <?= $tahun ?><br>
                    Kepala UPT Puskesmas,
                </p>
                <br><br>
                <p class="fw-bold text-decoration-underline mb-0">dr. BUDI SANTOSO, M.Kes</p>
                <p class="mb-0">NIP. 19800101 200501 1 001</p>
            </div>
        </div>

    </div>

</body>
</html>



