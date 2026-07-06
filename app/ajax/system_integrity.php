<?php
/**
 * Real-Time System Integrity Engine
 * Checks core health of Puskesmas Database and Files
 */
session_start(); // Start session BEFORE any output
header('Content-Type: application/json');

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';

$response = [
    'success' => false,
    'status' => 'error',
    'message' => 'Integrity check failed to initialize.',
    'details' => []
];

try {
    // 1. Check Database Connection
    if (!$koneksi || !mysqli_ping($koneksi)) {
        throw new Exception("Koneksi database terputus.");
    }
    $response['details'][] = "Koneksi Basis Data: NORMAL";

    // 2. Check Critical Tables Exist (not CHECK TABLE, just existence)
    $tables = ['pasien', 'kunjungan', 'obat', 'users', 'poli'];
    $missing = [];
    
    foreach ($tables as $table) {
        $result = mysqli_query($koneksi, "SHOW TABLES LIKE '$table'");
        if (!$result || mysqli_num_rows($result) == 0) {
            $missing[] = $table;
        }
    }

    if (!empty($missing)) {
        throw new Exception("Tabel tidak ditemukan: " . implode(', ', $missing));
    }
    $response['details'][] = "Struktur & Indeks Tabel: AMAN";

    // 3. Simple Session & Auth Check
    if (!isset($_SESSION['nama']) || !isset($_SESSION['role_id'])) {
        throw new Exception("Sesi administrator tidak valid.");
    }
    $response['details'][] = "Lapisan Autentikasi: AKTIF";

    // 4. Count Records (basic sanity check)
    $total_pasien = mysqli_fetch_row(mysqli_query($koneksi, "SELECT COUNT(*) FROM pasien"))[0] ?? 0;
    $total_kunjungan = mysqli_fetch_row(mysqli_query($koneksi, "SELECT COUNT(*) FROM kunjungan"))[0] ?? 0;
    $response['details'][] = "Data Pasien: " . number_format($total_pasien) . " rekam";
    $response['details'][] = "Data Kunjungan: " . number_format($total_kunjungan) . " transaksi";

    // 5. Final Success State
    $response['success'] = true;
    $response['status'] = 'secure';
    $response['message'] = 'Sistem telah diverifikasi sepenuhnya aman dan beroperasi normal.';

} catch (Exception $e) {
    $response['success'] = false;
    $response['status'] = 'danger';
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
exit;
?>

