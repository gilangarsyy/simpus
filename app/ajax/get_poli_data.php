<?php
session_start();
header('Content-Type: application/json');

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Cek Role (Petugas Poli = 3)
if (!hasRole(3)) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$poli_id = (int)($_SESSION['poli_id'] ?? 0);
$today = date('Y-m-d');

// 1. Antrian Menunggu Poli
$antrian = [];
$q = "SELECT k.id, k.nomor_antrian, p.nama, p.no_rm, k.status, k.waktu_panggil
      FROM kunjungan k
      JOIN pasien p ON k.pasien_id = p.id
      WHERE k.poli_id = $poli_id
        AND DATE(k.tgl_kunjungan) = '$today'
        AND k.status IN ('menunggu_poli', 'antri')
      ORDER BY 
        CASE WHEN k.status = 'antri' THEN 0 ELSE 1 END,
        k.nomor_antrian ASC";

$res = mysqli_query($koneksi, $q);
while ($row = mysqli_fetch_assoc($res)) {
    $antrian[] = $row;
}

// 2. Info Status Layanan Poli
$q_poli = mysqli_query($koneksi, "SELECT status_layanan FROM poli WHERE id = $poli_id");
$poli_data = mysqli_fetch_assoc($q_poli);

echo json_encode([
    'antrian' => $antrian,
    'status_layanan' => $poli_data['status_layanan'] ?? 'tutup',
    'timestamp' => date('H:i:s')
]);

