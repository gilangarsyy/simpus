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
$poli_filter = isset($_GET['poli_id']) ? $_GET['poli_id'] : '';

// Helper Tanggal Indo
$nama_bulan_ind = [
    '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
    '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
    '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember'
];
$nama_bulan = $nama_bulan_ind[$bulan] ?? 'Bulan Tidak Valid';

// Info Poli for Title
$nama_poli_header = "SEMUA POLI";
if (!empty($poli_filter)) {
    $q_p = mysqli_query($koneksi, "SELECT nama_poli FROM poli WHERE id = '$poli_filter'");
    $d_p = mysqli_fetch_assoc($q_p);
    if ($d_p) {
        $nama_poli_header = strtoupper($d_p['nama_poli']);
    }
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
    ORDER BY k.tgl_kunjungan ASC, k.id ASC
";

$result = mysqli_query($koneksi, $sql);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Kunjungan - <?= $nama_bulan ?> <?= $tahun ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            background: white; 
            font-family: "Times New Roman", Times, serif; 
            font-size: 11pt;
            color: #000;
        }
        .header-kop {
            border-bottom: 3px double #000;
            margin-bottom: 15px;
            padding-bottom: 10px;
        }
        .table-print {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .table-print th, .table-print td {
            border: 1px solid #000;
            padding: 4px 6px;
            font-size: 10pt;
            vertical-align: middle;
        }
        .table-print th {
            background-color: #f0f0f0 !important;
            font-weight: bold;
            text-align: center;
            text-transform: uppercase;
        }
        @media print {
            @page { size: 297mm 210mm; margin: 1cm; } /* Standard A4 Landscape */
            body { -webkit-print-color-adjust: exact; margin: 0; }
            .no-print { display: none !important; }
            .badge-print { 
                border: 1px solid #000; padding: 1px 4px; border-radius: 4px; font-size: 8pt; 
            }
        }
    </style>
</head>
<body onload="window.print()">

    <!-- Tombol Kembali -->
    <div class="container-fluid no-print py-3 bg-light border-bottom mb-4">
        <div class="container d-flex justify-content-between align-items-center">
            <a href="laporan_kunjungan_view.php?bulan=<?= $bulan ?>&tahun=<?= $tahun ?>&poli_id=<?= $poli_filter ?>" class="btn btn-secondary btn-sm">
                &larr; Kembali
            </a>
            <button onclick="window.print()" class="btn btn-primary btn-sm">
                Cetak Laporan
            </button>
        </div>
    </div>

    <!-- Area Cetak -->
    <div class="container-fluid">
        
        <!-- KOP SURAT -->
        <?php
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
            </div>
        </div>

        <div class="text-center mb-4">
            <h5 class="fw-bold text-decoration-underline mb-0">LAPORAN KUNJUNGAN PASIEN (RAWAT JALAN)</h5>
            <p class="mb-0 fw-bold">UNIT: <?= $nama_poli_header ?></p>
            <p class="mb-0">Periode: <?= strtoupper($nama_bulan) ?> <?= $tahun ?></p>
        </div>

        <table class="table-print">
            <thead>
                <tr>
                    <th style="width: 4%;">No</th>
                    <th style="width: 10%;">Tanggal</th>
                    <th style="width: 8%;">No. RM</th>
                    <th style="width: 18%;">Nama Pasien</th>
                    <th style="width: 4%;">L/P</th>
                    <th style="width: 20%;">Alamat</th>
                    <th style="width: 12%;">Poli Tujuan</th>
                    <th style="width: 10%;">Jenis Bayar</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                if(mysqli_num_rows($result) > 0):
                    $no = 1;
                    $total_l = 0; $total_p = 0;
                    $total_bpjs = 0; $total_umum = 0;

                    while($d = mysqli_fetch_assoc($result)): 
                        if ($d['jk'] == 'L') $total_l++; else $total_p++;
                        if (strtolower($d['jenis_pembayaran']) == 'bpjs') $total_bpjs++; else $total_umum++;
                ?>
                    <tr>
                        <td class="text-center"><?= $no++ ?></td>
                        <td class="text-center"><?= date('d/m/Y', strtotime($d['tgl_kunjungan'])) ?></td>
                        <td class="text-center"><?= $d['no_rm'] ?></td>
                        <td><?= htmlspecialchars($d['nama']) ?></td>
                        <td class="text-center"><?= $d['jk'] ?></td>
                        <td>
                            <div style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 200px;">
                                <?= htmlspecialchars($d['alamat']) ?>
                            </div>
                        </td>
                        <td class="text-center"><?= htmlspecialchars($d['nama_poli']) ?></td>
                        <td class="text-center">
                            <?= strtoupper($d['jenis_pembayaran']) ?>
                        </td>
                    </tr>
                <?php 
                    endwhile;
                ?>
                    <!-- Summary Footer -->
                    <tr style="background-color: #f8f9fa;">
                        <td colspan="4" class="text-end pe-2"><strong>TOTAL: (<?= $no-1 ?> Pasien)</strong></td>
                        <td colspan="4" style="text-align: left; padding-left: 10px;">
                            <span style="margin-right: 15px;">L: <?= $total_l ?> | P: <?= $total_p ?></span>
                            <span>BPJS: <?= $total_bpjs ?> | UMUM: <?= $total_umum ?></span>
                        </td>
                    </tr>
                <?php
                else: 
                ?>
                    <tr>
                        <td colspan="8" class="text-center py-4">Tidak ada data kunjungan pada periode ini.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- TANDA TANGAN -->
        <div class="d-flex justify-content-end mt-4">
            <div class="text-center" style="width: 250px;">
                <p class="mb-5">
                    <?= ucwords(strtolower($pusk['kabupaten'] ?? '......')) ?>, <?= date('t', strtotime("$tahun-$bulan-01")) ?> <?= $nama_bulan ?> <?= $tahun ?><br>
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



