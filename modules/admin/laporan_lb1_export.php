<?php
session_start();
require_once dirname(__DIR__, 2) . '/app/config/database.php';
require_once dirname(__DIR__, 2) . '/app/helpers/auth.php';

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

// Header Excel
$filename = "Laporan_LB1_" . $tahun . "_" . $bulan . ".xls";
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// Query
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
<html>
<head>
    <style>
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid black; padding: 5px; }
        th { background-color: #f2f2f2; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    <h3 style="text-align:center;">LAPORAN DATA KESAKITAN (LB1)</h3>
    <p style="text-align:center;">Periode: <?= $nama_bulan . ' ' . $tahun ?></p>
    
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Diagnosa Penyakit</th>
                <th>Laki-laki</th>
                <th>Perempuan</th>
                <th>Total Kasus</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no=1;
            while($d = mysqli_fetch_assoc($result)): 
            ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= htmlspecialchars($d['diagnosa']) ?></td>
                <td class="text-center"><?= $d['laki'] ?></td>
                <td class="text-center"><?= $d['perempuan'] ?></td>
                <td class="text-center"><b><?= $d['total'] ?></b></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</body>
</html>



