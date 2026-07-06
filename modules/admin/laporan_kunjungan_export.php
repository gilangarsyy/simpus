<?php
session_start();
require_once dirname(__DIR__, 2) . '/app/config/database.php';
require_once dirname(__DIR__, 2) . '/app/helpers/auth.php';

requireRole(1);

// Filter Params
$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('m');
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');
$poli_filter = isset($_GET['poli_id']) ? $_GET['poli_id'] : '';

// Headers untuk Download Excel
$filename = "Laporan_Kunjungan_" . date('Y-m-d') . ".xls";
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// Query Data (Copy from View)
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

// Nama Bulan
$nama_bulan_ind = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];
?>
<!DOCTYPE html>
<html>
<head>
    <style>
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid black; padding: 5px; }
        th { background-color: #f2f2f2; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
    </style>
</head>
<body>
    <h3 style="text-align:center;">LAPORAN KUNJUNGAN PASIEN</h3>
    <p style="text-align:center;">Periode: <?= $nama_bulan_ind[$bulan] . ' ' . $tahun ?></p>
    
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Tanggal</th>
                <th>No Antrian</th>
                <th>No RM</th>
                <th>Nama Pasien</th>
                <th>L/P</th>
                <th>Alamat</th>
                <th>Poli Tujuan</th>
                <th>Metode Bayar</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no=1;
            while($d = mysqli_fetch_assoc($result)): 
            ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= date('d/m/Y', strtotime($d['tgl_kunjungan'])) ?></td>
                <td><?= $d['nomor_antrian'] ?></td>
                <td style="mso-number-format:'\@';"><?= $d['no_rm'] ?></td> <!-- Force text format for RM -->
                <td><?= htmlspecialchars($d['nama']) ?></td>
                <td class="text-center"><?= $d['jk'] ?></td>
                <td><?= htmlspecialchars($d['alamat']) ?></td>
                <td><?= htmlspecialchars($d['nama_poli']) ?></td>
                <td><?= strtoupper($d['jenis_pembayaran']) ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
</body>
</html>



