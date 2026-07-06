<?php
session_start();
header('Content-Type: application/json');

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Cek Role (Petugas Apotek) - Biasanya dicek via helper auth
// Untuk sementara kita loloskan atau cek session spesifik jika ada

$today = date('Y-m-d');

// 1. Perlu Diproses
$process = [];
$q_process = "SELECT k.id, k.nomor_antrian, p.nama, pol.nama_poli, k.jenis_pembayaran,
      (SELECT COUNT(*) FROM resep_poli_item WHERE resep_poli_id = rp.id AND is_luar = 0) as item_count,
      (SELECT COUNT(*) FROM resep_poli_item WHERE resep_poli_id = rp.id AND is_luar = 1) as external_count
      FROM kunjungan k
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      JOIN resep_poli rp ON k.id = rp.kunjungan_id
      WHERE DATE(k.tgl_kunjungan) = '$today'
      AND k.sudah_ambil_obat = 0 AND k.resep_siap = 0
      AND (k.status = 'lunas' OR k.jenis_pembayaran = 'bpjs')
      GROUP BY k.id
      HAVING (SELECT COUNT(*) FROM resep_poli_item WHERE resep_poli_id = rp.id AND is_luar = 0) > 0
      ORDER BY k.nomor_antrian ASC";
$res_process = mysqli_query($koneksi, $q_process);
while($row = mysqli_fetch_assoc($res_process)) {
    $process[] = $row;
}

// 2. Siap Serah
$ready = [];
$q_ready = "SELECT k.id, k.nomor_antrian, p.nama, p.no_rm, pol.nama_poli
      FROM kunjungan k
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      WHERE DATE(k.tgl_kunjungan) = '$today'
      AND k.sudah_ambil_obat = 0 AND k.resep_siap = 1
      ORDER BY k.nomor_antrian ASC";
$res_ready = mysqli_query($koneksi, $q_ready);
while($row = mysqli_fetch_assoc($res_ready)) {
    $ready[] = $row;
}

echo json_encode([
    'process' => $process,
    'ready' => $ready,
    'timestamp' => date('H:i:s')
]);

