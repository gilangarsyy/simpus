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

// Header Excel
$filename = "Lporan_LPLPO_" . $tahun . "_" . $bulan . ".xls";
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// 1. Ambil Data Obat (Current Stock)
$q_obat = mysqli_query($koneksi, "
    SELECT id_obat, nama_obat, satuan, stok, harga 
    FROM obat 
    ORDER BY nama_obat ASC
");

// 2. Ambil Data Pemakaian Bulan Ini
$q_pakai = mysqli_query($koneksi, "
    SELECT 
        dri.obat_id, 
        SUM(dri.qty) as total_pakai
    FROM detail_resep_item dri
    JOIN detail_resep dr ON dri.detail_resep_id = dr.id
    WHERE MONTH(dr.tanggal_resep) = '$bulan' 
      AND YEAR(dr.tanggal_resep) = '$tahun'
    GROUP BY dri.obat_id
");

$pemakaian_map = [];
while ($row = mysqli_fetch_assoc($q_pakai)) {
    $pemakaian_map[$row['obat_id']] = $row['total_pakai'];
}

$data_lplpo = [];
while ($obat = mysqli_fetch_assoc($q_obat)) {
    $id = $obat['id_obat'];
    $stok_akhir = $obat['stok'];
    $pemakaian = isset($pemakaian_map[$id]) ? $pemakaian_map[$id] : 0;
    
    // Logic Estimasi LPLPO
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
    <h3 style="text-align:center;">LAPORAN PEMAKAIAN DAN LEMBAR PERMINTAAN OBAT (LPLPO)</h3>
    <p style="text-align:center;">Periode: <?= $nama_bulan_arr[$bulan] . ' ' . $tahun ?></p>
    
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Obat</th>
                <th>Satuan</th>
                <th>Stok Awal</th>
                <th>Penerimaan</th>
                <th>Persediaan</th>
                <th>Pemakaian</th>
                <th>Sisa Stok</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no=1;
            foreach($data_lplpo as $row): 
            ?>
            <tr>
                <td><?= $no++ ?></td>
                <td><?= htmlspecialchars($row['nama_obat']) ?></td>
                <td class="text-center"><?= htmlspecialchars($row['satuan']) ?></td>
                <td class="text-center"><?= $row['stok_awal'] ?></td>
                <td class="text-center"><?= $row['penerimaan'] ?></td>
                <td class="text-center"><?= $row['persediaan'] ?></td>
                <td class="text-center"><?= $row['pemakaian'] ?></td>
                <td class="text-center"><b><?= $row['sisa_stok'] ?></b></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>



