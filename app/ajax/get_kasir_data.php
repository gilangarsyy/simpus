<?php
session_start();
header('Content-Type: application/json');

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Cek Role (Kasir = 4)
if (!hasRole(4)) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$today = date('Y-m-d');

// 1. Antrian Menunggu Pembayaran
$antrian = [];
$q = "SELECT k.id, k.nomor_antrian, p.nama, p.no_rm, pol.nama_poli, k.jenis_pembayaran, k.status, k.total_tagihan,
             rm.biaya_tindakan,
             COALESCE(SUM(CASE WHEN rpi.is_luar = 0 THEN rpi.qty * o.harga ELSE 0 END), 0) AS biaya_obat,
             COALESCE(SUM(CASE WHEN rpi.is_luar = 0 AND o.is_formularium_bpjs = 0 THEN rpi.qty * o.harga ELSE 0 END), 0) AS biaya_obat_non_formularium
      FROM kunjungan k
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      LEFT JOIN rekam_medis rm ON rm.kunjungan_id = k.id
      LEFT JOIN resep_poli rp ON rp.kunjungan_id = k.id
      LEFT JOIN resep_poli_item rpi ON rpi.resep_poli_id = rp.id
      LEFT JOIN obat o ON o.id_obat = rpi.obat_id
      WHERE DATE(k.tgl_kunjungan) = '$today'
        AND k.status = 'menunggu_bayar'
      GROUP BY k.id, k.nomor_antrian, p.nama, p.no_rm, pol.nama_poli, k.jenis_pembayaran, k.status, k.total_tagihan, rm.biaya_tindakan";

$res = mysqli_query($koneksi, $q);
$res_puskesmas = mysqli_query($koneksi, "SELECT biaya_administrasi, biaya_konsultasi FROM puskesmas LIMIT 1");
$fees = mysqli_fetch_assoc($res_puskesmas);
$admin_fee = (float)($fees['biaya_administrasi'] ?? 5000);
$consultation_fee = (float)($fees['biaya_konsultasi'] ?? 10000);

while ($row = mysqli_fetch_assoc($res)) {
    // RE-CALCULATE ACCURATE TOTAL REAL-TIME
    $jenis = strtolower($row['jenis_pembayaran'] ?? '');
    if ($jenis !== 'bpjs') {
        $row['total_tagihan'] = $admin_fee + $consultation_fee + (float)($row['biaya_tindakan'] ?? 0) + (float)($row['biaya_obat'] ?? 0);
    } else {
        $row['total_tagihan'] = (float)($row['biaya_obat_non_formularium'] ?? 0);
    }
    
    $row['total_tagihan_fmt'] = 'Rp ' . number_format($row['total_tagihan'], 0, ',', '.');
    $antrian[] = $row;
}

echo json_encode([
    'antrian' => $antrian,
    'timestamp' => date('H:i:s')
]);

