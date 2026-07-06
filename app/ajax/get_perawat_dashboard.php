<?php
session_start();
header('Content-Type: application/json');

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Cek Role (Petugas Perawat = 6)
if (!hasRole(6)) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$today_start = date('Y-m-d 00:00:00');
$today_end = date('Y-m-d 00:00:00', strtotime('+1 day'));

function get_count($koneksi, $query, $params) {
    $stmt = mysqli_prepare($koneksi, $query);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, ...$params);
        mysqli_stmt_execute($stmt);
        $res = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        return (int)($res['total'] ?? 0);
    }
    return 0;
}

// 1. STATISTIK
$stats = [
    'menunggu_skrining' => get_count($koneksi, "SELECT COUNT(*) AS total FROM kunjungan WHERE status = 'menunggu_skrining' AND tgl_kunjungan >= ? AND tgl_kunjungan < ?", ['ss', $today_start, $today_end]),
    'sudah_skrining'   => get_count($koneksi, "SELECT COUNT(*) AS total FROM kunjungan WHERE status <> 'menunggu_skrining' AND tgl_kunjungan >= ? AND tgl_kunjungan < ?", ['ss', $today_start, $today_end]),
    'ke_poli'          => get_count($koneksi, "SELECT COUNT(*) AS total FROM kunjungan WHERE (status IN ('antri','menunggu_poli') OR hasil_skrining = 'poli') AND tgl_kunjungan >= ? AND tgl_kunjungan < ?", ['ss', $today_start, $today_end]),
    'skrining_diproses' => get_count($koneksi, "SELECT COUNT(*) AS total FROM kunjungan WHERE status = 'skrining_diproses' AND tgl_kunjungan >= ? AND tgl_kunjungan < ?", ['ss', $today_start, $today_end])
];

// 2. ANTRIAN PRIORITAS (PREVIEW)
$preview = [];
$stmt = mysqli_prepare($koneksi, "
    SELECT k.tgl_kunjungan, p.nama AS nama_pasien, p.tgl_lahir, k.keluhan
    FROM kunjungan k
    JOIN pasien p ON p.id = k.pasien_id
    WHERE k.status = 'menunggu_skrining'
      AND k.tgl_kunjungan >= ? AND k.tgl_kunjungan < ?
    ORDER BY k.tgl_kunjungan ASC
    LIMIT 5
");

if ($stmt) {
    mysqli_stmt_bind_param($stmt, 'ss', $today_start, $today_end);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($res)) {
        $row['waktu'] = date('H:i', strtotime($row['tgl_kunjungan']));
        $preview[] = $row;
    }
    mysqli_stmt_close($stmt);
}

echo json_encode([
    'stats' => $stats,
    'preview' => $preview,
    'timestamp' => date('H:i:s')
]);

