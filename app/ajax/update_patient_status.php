<?php
session_start();

header('Content-Type: application/json');

/*
|--------------------------------------------------------------------------
| ROOT PROJECT
|--------------------------------------------------------------------------
*/
$ROOT = dirname(__DIR__, 2);

// KONEKSI DB
require_once $ROOT . '/app/config/database.php';

// AUTH
require_once $ROOT . '/app/helpers/auth.php';

// HANYA LOKET
requireRole(2);


// Set header JSON
header('Content-Type: application/json');

// Cek otentikasi
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized - Silakan login kembali']);
    exit;
}

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Log the request
error_log("=== UPDATE PATIENT STATUS REQUEST ===");
error_log("POST data: " . print_r($_POST, true));

// Validasi input
$id = intval($_POST['id'] ?? 0);
$status = trim($_POST['status'] ?? '');

error_log("ID: $id, Status: $status");

// Validasi
if ($id <= 0) {
    echo json_encode(['success' => false, 'message' => 'ID pasien tidak valid']);
    exit;
}

if (!in_array($status, ['active', 'inactive'])) {
    echo json_encode(['success' => false, 'message' => 'Status tidak valid. Harus: active atau inactive']);
    exit;
}

// Cek koneksi database
if (!$koneksi) {
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal']);
    exit;
}

// Cek apakah pasien ada
$check_sql = "SELECT id, nama, no_rm, status_pasien FROM pasien WHERE id = ?";
$check_stmt = mysqli_prepare($koneksi, $check_sql);

if (!$check_stmt) {
    echo json_encode(['success' => false, 'message' => 'Gagal menyiapkan query: ' . mysqli_error($koneksi)]);
    exit;
}

mysqli_stmt_bind_param($check_stmt, "i", $id);
mysqli_stmt_execute($check_stmt);
$result = mysqli_stmt_get_result($check_stmt);

if (mysqli_num_rows($result) == 0) {
    echo json_encode(['success' => false, 'message' => 'Pasien tidak ditemukan']);
    exit;
}

$pasien = mysqli_fetch_assoc($result);
error_log("Patient found: " . print_r($pasien, true));

// Update status_pasien
$sql = "UPDATE pasien SET status_pasien = ?, updated_at = NOW() WHERE id = ?";
error_log("Update SQL: $sql");

$stmt = mysqli_prepare($koneksi, $sql);

if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Gagal menyiapkan update query: ' . mysqli_error($koneksi)]);
    exit;
}

mysqli_stmt_bind_param($stmt, "si", $status, $id);
$execute_result = mysqli_stmt_execute($stmt);

if ($execute_result) {
    $affected_rows = mysqli_stmt_affected_rows($stmt);
    error_log("Update successful. Affected rows: $affected_rows");
    
    // Verifikasi update
    $verify_sql = "SELECT status_pasien FROM pasien WHERE id = ?";
    $verify_stmt = mysqli_prepare($koneksi, $verify_sql);
    mysqli_stmt_bind_param($verify_stmt, "i", $id);
    mysqli_stmt_execute($verify_stmt);
    mysqli_stmt_bind_result($verify_stmt, $new_status);
    mysqli_stmt_fetch($verify_stmt);
    mysqli_stmt_close($verify_stmt);
    
    error_log("Verified new status: $new_status");
    
    echo json_encode([
        'success' => true, 
        'message' => 'Status berhasil diubah',
        'status' => $new_status,
        'status_text' => $new_status === 'active' ? 'AKTIF' : 'NONAKTIF',
        'affected_rows' => $affected_rows
    ]);
} else {
    $error_msg = mysqli_error($koneksi);
    error_log("Update failed: $error_msg");
    echo json_encode([
        'success' => false, 
        'message' => 'Gagal mengubah status: ' . $error_msg
    ]);
}

mysqli_stmt_close($stmt);

error_log("=== UPDATE PROCESS COMPLETED ===\n");
?>
