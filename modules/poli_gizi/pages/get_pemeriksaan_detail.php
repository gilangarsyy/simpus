<?php
session_start();

$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(3);

header('Content-Type: application/json');

$rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';

$poli_id = (int)($_SESSION['poli_id'] ?? 0);
if ($poli_id !== 6) {
    echo json_encode([
        'success' => false,
        'message' => 'Akses ditolak.'
    ]);
    exit;
}

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    echo json_encode([
        'success' => false,
        'message' => 'ID pemeriksaan tidak valid.'
    ]);
    exit;
}

$stmt = mysqli_prepare($koneksi, "
    SELECT
        rm.id,
        rm.hasil_pemeriksaan,
        rm.diagnosa,
        rm.tindakan,
        rm.resep,
        rm.rujukan,
        k.nomor_antrian,
        k.tgl_kunjungan,
        k.keluhan,
        k.jenis_pembayaran,
        k.suhu,
        k.tekanan_sistol,
        k.tekanan_diastol,
        k.nadi,
        k.pernapasan,
        k.berat_badan,
        k.tinggi_badan,
        k.spo2,
        k.status_kehamilan,
        p.nama,
        p.no_rm,
        pol.nama_poli
    FROM $rekam_table rm
    JOIN kunjungan k ON k.id = rm.kunjungan_id
    JOIN pasien p ON p.id = rm.pasien_id
    JOIN poli pol ON pol.id = k.poli_id
    WHERE rm.id = ?
      AND rm.poli_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $id, $poli_id);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    echo json_encode([
        'success' => false,
        'message' => 'Data pemeriksaan tidak ditemukan.'
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'data' => $data
]);





