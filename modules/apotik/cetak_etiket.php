<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';

$id = (int)($_GET['id'] ?? 0); // detail_resep_id
if ($id <= 0) die("ID Tidak Valid");

$q = "SELECT dr.*, p.nama, p.no_rm, k.nomor_antrian, pol.nama_poli
      FROM detail_resep dr
      JOIN kunjungan k ON dr.kunjungan_id = k.id
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      WHERE dr.id = $id LIMIT 1";
$res = mysqli_query($koneksi, $q);
$header = mysqli_fetch_assoc($res);

if (!$header) die("Data Tidak Ditemukan");

$q_items = "SELECT dri.*, o.nama_obat, o.satuan 
            FROM detail_resep_item dri 
            JOIN obat o ON dri.obat_id = o.id_obat 
            WHERE dri.detail_resep_id = $id";
$res_items = mysqli_query($koneksi, $q_items);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Etiket - <?= $header['no_rm'] ?></title>
    <style>
        body { font-family: 'Courier New', Courier, monospace; font-size: 10pt; margin: 0; padding: 0; }
        .etiket-container { width: 80mm; padding: 5mm; border: 1px dashed #ccc; margin-bottom: 5mm; page-break-inside: avoid; }
        .header { text-align: center; border-bottom: 1px solid #000; padding-bottom: 2mm; margin-bottom: 2mm; }
        .header h3 { margin: 0; font-size: 12pt; }
        .header p { margin: 0; font-size: 8pt; }
        .patient-info { font-size: 9pt; margin-bottom: 3mm; border-bottom: 1px dotted #ccc; padding-bottom: 2mm; }
        .dosage-area { text-align: center; font-size: 14pt; font-weight: bold; margin: 4mm 0; border: 2px solid #000; padding: 2mm; border-radius: 5mm; }
        .medicine-name { font-weight: bold; border-bottom: 1px solid #eee; padding-bottom: 1mm; }
        .footer { font-size: 8pt; text-align: right; margin-top: 2mm; font-style: italic; }
        @media print { 
            .no-print { display: none; } 
            .etiket-container { border: none; }
        }
    </style>
</head>
<body onload="window.print()">
    <div class="no-print" style="background: #fff3cd; padding: 10px; text-align: center; border-bottom: 1px solid #ffeeba;">
        <button onclick="window.print()" style="padding: 10px 20px; font-weight: bold; cursor: pointer;">CETAK SEMUA ETIKET</button>
        <button onclick="window.history.back()" style="padding: 10px 20px;">KEMBALI</button>
    </div>

    <?php while($item = mysqli_fetch_assoc($res_items)): ?>
        <div class="etiket-container">
            <div class="header">
                <h3>INSTALASI FARMASI</h3>
                <p>Puskesmas Digital Terintegrasi</p>
            </div>
            <div class="patient-info">
                <strong>No. RM: <?= $header['no_rm'] ?></strong><br>
                Nama: <?= strtoupper($header['nama']) ?><br>
                Tgl: <?= date('d/m/Y', strtotime($header['tanggal_resep'])) ?>
            </div>
            <div class="medicine-name">
                <?= strtoupper($item['nama_obat']) ?> (<?= $item['qty'] ?> <?= $item['satuan'] ?>)
            </div>
            <div class="dosage-area">
                <?= $item['aturan_pakai'] ?>
            </div>
            <div class="footer">
                Semoga Cepat Sembuh
            </div>
        </div>
    <?php endwhile; ?>
</body>
</html>



