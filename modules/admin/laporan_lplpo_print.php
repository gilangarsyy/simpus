<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Role Validation: Admin Only
requireRole(1);

// Params
$bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('m');
$tahun = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');

// Helper Tanggal Indo
$nama_bulan_arr = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];
$nama_bulan = $nama_bulan_arr[$bulan] ?? 'Bulan Tidak Valid';

// 1. Ambil Data Puskesmas
$q_inst = mysqli_query($koneksi, "SELECT * FROM puskesmas LIMIT 1");
$instansi = mysqli_fetch_assoc($q_inst);

// 2. Ambil Data Obat (Current Stock)
$q_obat = mysqli_query($koneksi, "
    SELECT id_obat, nama_obat, satuan, stok 
    FROM obat 
    ORDER BY nama_obat ASC
");

// 3. Ambil Data Pemakaian Bulan Ini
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
    $stok_akhir = $obat['stok'];
    $pemakaian = isset($pemakaian_map[$id]) ? $pemakaian_map[$id] : 0;
    
    // Logic Estimasi (Sama dengan View)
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
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan LPLPO - <?= $nama_bulan ?> <?= $tahun ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @page {
            size: A4 landscape;
            margin: 1cm;
        }
        body {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            background: white;
            color: black;
            -webkit-print-color-adjust: exact; 
        }
        .header-kop {
            border-bottom: 3px double black;
            padding-bottom: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }
        .header-logo {
            width: 70px;
            position: absolute;
            top: 0;
        }
        .header-logo.left { left: 0; }
        .header-logo.right { right: 0; }

        .header-text { text-align: center; width: 100%; padding: 0 80px; }
        .header-text h3 { margin: 0; font-weight: bold; text-transform: uppercase; font-size: 14pt; }
        .header-text h4 { margin: 5px 0; font-weight: bold; text-transform: uppercase; font-size: 12pt; }
        .header-text p { margin: 0; font-size: 10pt; }
        
        .report-title {
            text-align: center;
            font-weight: bold;
            font-size: 12pt;
            margin: 20px 0;
            text-decoration: underline;
            text-transform: uppercase;
        }

        .meta-table { width: 100%; margin-bottom: 15px; font-size: 11pt; }
        .meta-table td { padding: 2px 5px; vertical-align: top; }
        
        .main-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
            font-size: 10pt;
        }
        .main-table th, .main-table td {
            border: 1px solid black;
            padding: 6px 8px;
        }
        .main-table th {
            background-color: #f0f0f0;
            text-align: center;
            vertical-align: middle;
            font-weight: bold;
            text-transform: uppercase;
        }
        .main-table td.num { text-align: right; }
        .main-table td.center { text-align: center; }

        .signature-section {
            display: flex;
            justify-content: space-between;
            margin-top: 40px;
            page-break-inside: avoid;
        }
        .signature-box {
            width: 40%;
            text-align: center;
        }
        .signature-box p { margin-bottom: 70px; }
        .signature-line {
            border-bottom: 1px solid black;
            display: inline-block;
            min-width: 200px;
            font-weight: bold;
        }

        /* Print Specifics */
        @media print {
            body { margin: 0; }
            .no-print { display: none; }
        }
    </style>
</head>
<body onload="window.print()">

    <!-- Kop Surat -->
    <div class="header-kop">
        <img src="<?= BASE_URL ?>/public/images/fakfak.png" alt="Logo Pemda" class="header-logo left">
        <div class="header-text">
            <h3>PEMERINTAH KABUPATEN FAKFAK</h3>
            <h4>DINAS KESEHATAN</h4>
            <h4>UPTD PUSKESMAS <?= htmlspecialchars($instansi['nama_puskesmas'] ?? 'FAKFAK') ?></h4>
            <p><?= htmlspecialchars($instansi['alamat'] ?? 'Alamat Puskesmas') ?></p>
        </div>
        <img src="<?= BASE_URL ?>/public/images/logo.png" alt="Logo Puskesmas" class="header-logo right">
    </div>

    <!-- Judul Laporan -->
    <div class="report-title">
        LAPORAN PEMAKAIAN DAN LEMBAR PERMINTAAN OBAT (LPLPO)
    </div>

    <!-- Meta Data -->
    <table class="meta-table">
        <tr>
            <td width="15%">Puskesmas</td>
            <td width="1%">:</td>
            <td width="34%"><?= htmlspecialchars($instansi['nama_puskesmas']) ?></td>
            <td width="15%">Periode</td>
            <td width="1%">:</td>
            <td width="34%"><?= strtoupper($nama_bulan) ?> <?= $tahun ?></td>
        </tr>
        <tr>
            <td>Kabupaten</td>
            <td>:</td>
            <td>FAKFAK</td>
            <td>Provinsi</td>
            <td>:</td>
            <td>PAPUA BARAT</td>
        </tr>
    </table>

    <!-- Tabel Data -->
    <table class="main-table">
        <thead>
            <tr>
                <th width="5%">NO</th>
                <th width="30%">NAMA OBAT</th>
                <th width="10%">SATUAN</th>
                <th width="10%">STOK AWAL</th>
                <th width="10%">PENERIMAAN</th>
                <th width="10%">PERSEDIAAN</th>
                <th width="10%">PEMAKAIAN</th>
                <th width="15%">SISA STOK</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($data_lplpo)): ?>
                <tr>
                    <td colspan="8" class="center py-3">Data obat tidak ditemukan.</td>
                </tr>
            <?php else: ?>
                <?php $no=1; foreach($data_lplpo as $row): ?>
                    <tr>
                        <td class="center"><?= $no++ ?></td>
                        <td><?= htmlspecialchars($row['nama_obat']) ?></td>
                        <td class="center"><?= htmlspecialchars($row['satuan']) ?></td>
                        <td class="num"><?= number_format($row['stok_awal']) ?></td>
                        <td class="num"><?= number_format($row['penerimaan']) ?></td>
                        <td class="num font-bold"><?= number_format($row['persediaan']) ?></td>
                        <td class="num"><?= number_format($row['pemakaian']) ?></td>
                        <td class="num font-bold"><?= number_format($row['sisa_stok']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Tanda Tangan -->
    <div class="signature-section">
        <div class="signature-box">
            <p>Mengetahui,<br>Kepala Puskesmas</p>
            <span class="signature-line"><?= htmlspecialchars($instansi['kepala_puskesmas'] ?? '.........................') ?></span><br>
            NIP. <?= htmlspecialchars($instansi['nip_kepala'] ?? '.........................') ?>
        </div>
        <div class="signature-box">
            <p>Fakfak, <?= date('d') ?> <?= $nama_bulan ?> <?= $tahun ?><br>Pengelola Obat</p>
            <span class="signature-line">.........................</span><br>
            NIP. .........................
        </div>
    </div>

</body>
</html>



