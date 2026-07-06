<?php
// config.php

// --- 1. DETEKSI LINGKUNGAN (ENVIRONMENT) ---
$is_localhost = (
    $_SERVER['SERVER_NAME'] === 'localhost' || 
    $_SERVER['SERVER_ADDR'] === '127.0.0.1'
);

if ($is_localhost) {
    // Config untuk Laptop (Lokal)
    $host     = "localhost";
    $username = "root";
    $password = "";
    $dbname   = "puskesmas";
    
    define('BASE_URL', 'http://localhost/puskesmas');
    
    // Aktifkan error reporting untuk lokal (membantu debugging)
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    // Config untuk Hosting (Produksi Hostinger)
    $host     = "localhost"; 
    $username = "u719107617_pkmsekban";
    $password = "@gilangg_KEL1";
    $dbname   = "u719107617_puskesmassekba";

    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
    define('BASE_URL', $protocol . $_SERVER['SERVER_NAME']);
    
    // MATIKAN error display di production untuk keamanan
    error_reporting(E_ALL);
    ini_set('display_errors', 0); // Jangan tampilkan error ke layar
    ini_set('log_errors', 1);     // Simpan error ke file log
    // Error akan tersimpan di error log hosting (biasanya cPanel > Error Log)
}

// --- 2. BUAT KONEKSI (SETELAH VARIABEL DISET) ---
$koneksi = mysqli_connect($host, $username, $password, $dbname);

if (!$koneksi) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}

// Set charset dan timezone
mysqli_set_charset($koneksi, "utf8mb4");
date_default_timezone_set('Asia/Jayapura');

// Sinkronisasi timezone MySQL dengan PHP (Wajib agar DATE(NOW()) sesuai)
$now = new DateTime();
$mins = $now->getOffset() / 60;
$sgn = ($mins < 0 ? -1 : 1);
$mins = abs($mins);
$hrs = floor($mins / 60);
$mins -= $hrs * 60;
$offset = sprintf('%+03d:%02d', $hrs * $sgn, $mins);
mysqli_query($koneksi, "SET time_zone='$offset'");

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => false, // true kalau HTTPS
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Opsional: Include common functions
function sanitize_input($data) {
    global $koneksi;
    return mysqli_real_escape_string($koneksi, trim($data));
}

function redirect($url) {
    header("Location: " . $url);
    exit();
}

function is_logged_in() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Database constants
define('TABLE_PASIEN', 'pasien');
define('TABLE_KUNJUNGAN', 'kunjungan');
define('TABLE_POLI', 'poli');
define('TABLE_USERS', 'users');
define('TABLE_ROLES', 'roles');
define('TABLE_REKAM_MEDIS', 'rekam_medis');

/**
 * Helper escape output HTML
 */
function e($value, $default = '') {
    if ($value === null || $value === '') {
        return htmlspecialchars((string)$default, ENT_QUOTES, 'UTF-8');
    }
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka ke Rupiah
 */
function format_rupiah($angka) {
    return "Rp " . number_format($angka, 0, ',', '.');
}
