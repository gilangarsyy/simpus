<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Mencatat aktivitas user ke database untuk keperluan Audit Trail
 * 
 * @param string $action Nama aksi (e.g., 'LOGIN_SUCCESS', 'VIEW_PASIEN')
 * @param string|array $details Detail tambahan (opsional) - bisa string atau array
 * @return bool True jika berhasil, False jika gagal
 */
function logActivity($action, $details = null) {
    global $koneksi;

    if (!$koneksi) {
        // Fallback jika koneksi global belum tersedia
         require_once dirname(__DIR__, 2) . '/app/config/database.php';
    }

    $user_id    = $_SESSION['user_id'] ?? null;
    $user_name  = $_SESSION['nama'] ?? 'Guest';
    $role       = $_SESSION['role_id'] ?? null; // Simpan role ID asli
    
    // Mapping nama role manual jika diperlukan, atau simpan ID saja
    // Untuk simplifikasi, kita simpan role ID atau nama jika ada di session
    // Asumsi session role_id adalah 1 (Admin), 2 (Dokter), dst.
    
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? null;

    if (is_array($details) || is_object($details)) {
        $details = json_encode($details);
    }

    $query = "INSERT INTO activity_logs (user_id, user_name, role, action, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)";
    
    if ($stmt = mysqli_prepare($koneksi, $query)) {
        mysqli_stmt_bind_param($stmt, "issssss", $user_id, $user_name, $role, $action, $details, $ip_address, $user_agent);
        $result = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $result;
    }

    return false;
}
?>

