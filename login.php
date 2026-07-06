<?php
require_once __DIR__ . '/app/config/database.php';

$error_message = '';
$poli_options = [];

// Load poli list for dropdown (sorted by kode_antrian), exclude Apotek.
$poli_query = mysqli_query($koneksi, "SELECT id, nama_poli FROM poli WHERE nama_poli <> 'Apotek' ORDER BY kode_antrian ASC");
if ($poli_query) {
    while ($row = mysqli_fetch_assoc($poli_query)) {
        $poli_options[] = $row;
    }
}

function redirect_by_role($role_id, $poli_id)
{
    if ($role_id == 2) {
        header("Location: " . BASE_URL . "/modules/loket/pages/index.php");
        exit;
    }

    if ($role_id == 3) {
        $poli_id = (int)$poli_id;
        if ($poli_id === 2) {
            header("Location: " . BASE_URL . "/modules/poli_gigi/pages/index.php");
        } elseif ($poli_id === 3) {
            header("Location: " . BASE_URL . "/modules/poli_kia&kb/pages/index.php");
        } elseif ($poli_id === 4) {
            header("Location: " . BASE_URL . "/modules/poli_mtbs/pages/index.php");
        } elseif ($poli_id === 5) {
            header("Location: " . BASE_URL . "/modules/poli_imunisasi/pages/index.php");
        } elseif ($poli_id === 6) {
            header("Location: " . BASE_URL . "/modules/poli_gizi/pages/index.php");
        } elseif ($poli_id === 7) {
            header("Location: " . BASE_URL . "/modules/poli_lansia/pages/index.php");
        } else {
            header("Location: " . BASE_URL . "/modules/poli_umum/pages/index.php");
        }
        exit;
    }

    if ($role_id == 4) {
        header("Location: " . BASE_URL . "/modules/kasir/index.php");
        exit;
    }

    if ($role_id == 5) {
        header("Location: " . BASE_URL . "/modules/apotik/index.php");
        exit;
    }

    if ($role_id == 6) {
        header("Location: " . BASE_URL . "/modules/perawat/pages/perawat_dashboard.php");
        exit;
    }

    header("Location: " . BASE_URL . "/modules/admin/index.php");
    exit;
}

// Jika sudah login, langsung ke dashboard sesuai role.
if (isset($_SESSION['user_id'], $_SESSION['role_id'])) {
    redirect_by_role((int)$_SESSION['role_id'], (int)($_SESSION['poli_id'] ?? 0));
}

// Logic Sapaan Waktu (Selamat Pagi/Siang/Sore/Malam)
$hour = (int)date('G');
$greeting = "Selamat Datang"; // Default
if ($hour >= 5 && $hour < 11) {
    $greeting = "Selamat Pagi";
} elseif ($hour >= 11 && $hour < 15) {
    $greeting = "Selamat Siang";
} elseif ($hour >= 15 && $hour < 18) {
    $greeting = "Selamat Sore";
} else {
    $greeting = "Selamat Malam";
}

// Proses login.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role_login = trim($_POST['role_login'] ?? '');
    $poli_id_login = (int)($_POST['poli_id'] ?? 0);

    if ($username === '' || $password === '') {
        $error_message = "Username dan password wajib diisi.";
    } else {
        $role_map = [
            'admin' => 1,
            'loket' => 2,
            'poli' => 3,
            'kasir' => 4,
            'apotek' => 5,
            'perawat' => 6
        ];
        $role_selected = $role_map[$role_login] ?? 0;

        if ($role_selected === 0) {
            $error_message = "Role login wajib dipilih.";
        } elseif ($role_selected === 3 && $poli_id_login <= 0) {
            $error_message = "Pilih poli untuk akun poli.";
        }

        if ($error_message === '') {
            $sql = "SELECT id, nama, username, password, role_id, poli_id
                    FROM users
                    WHERE username = ?
                    LIMIT 1";
            $stmt = mysqli_prepare($koneksi, $sql);
            mysqli_stmt_bind_param($stmt, "s", $username);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($result);

            if ($user && $password === $user['password']) {
                if ((int)$user['role_id'] !== (int)$role_selected) {
                    $error_message = "Role tidak sesuai dengan akun.";
                } elseif ((int)$user['role_id'] === 3 && (int)$user['poli_id'] !== (int)$poli_id_login) {
                    $error_message = "Poli tidak sesuai dengan akun.";
                } else {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['nama'] = $user['nama'];
                    $_SESSION['role_id'] = $user['role_id'];
                    $_SESSION['poli_id'] = $user['poli_id'] ?? null;

                    // Log Activity
                    require_once __DIR__ . '/app/helpers/log.php';
                    logActivity('LOGIN_SUCCESS', "User {$user['nama']} logged in as Role ID {$user['role_id']}");

                    redirect_by_role((int)$user['role_id'], (int)($user['poli_id'] ?? 0));
                }
            } else {
                $error_message = "Username atau password salah.";
            }
        }
    }
}
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Login - Sistem Informasi Puskesmas Sekban</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<!-- Google Fonts -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<style>
:root {
    --primary-green: #10b981; /* Emerald 500 - Refined Form Green */
    --primary-dark: #059669;  /* Emerald 600 */
    --primary-light: #34d399; /* Emerald 400 */
    --accent-cyan: #06b6d4;
    --accent-emerald: #10b981;
    --bg-mint: #f0fdfa;
    --bg-gradient-start: #ecfdf5;
    --bg-gradient-end: #f0f9ff;
    --text-dark: #064e3b;     /* Deeper Green for Text */
    --text-muted: #6b7280;
    --glass-bg: rgba(255, 255, 255, 0.88);
    --shadow-color: rgba(16, 185, 129, 0.12);
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    height: 100%;
    overflow: hidden; /* Kunci scroll di HTML */
}

body {
    height: 100%;
    overflow: hidden; /* Kunci scroll di body juga */
    margin: 0;
    padding: 0;
    width: 100%;
}

body {
    min-height: 100vh;
    height: 100vh;
    font-family: 'Plus Jakarta Sans', 'Poppins', sans-serif;
    color: var(--text-dark);
    padding: 10px; /* Kurangi padding */
    background: #0f766e;
    background: linear-gradient(135deg, #0f766e 0%, #0d9488 50%, #14b8a6 100%);
    background-attachment: fixed;
    background-size: cover;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
}

/* Responsive Adjustments */
@media (max-width: 768px) {
    body {
        padding: 5px;
        align-items: center;
    }

    .login-container {
        flex-direction: column;
        max-width: 96%;
        max-height: 96vh;
        margin: 0;
        border-radius: 16px;
    }

    .login-left {
        padding: 20px;
        border-radius: 16px 16px 0 0;
    }

    .login-card {
        padding: 15px 18px;
        border-radius: 0 0 16px 16px;
        border-left: none;
        border-top: none;
        overflow-y: hidden;
        max-height: none;
    }

    .logo-large {
        width: 55px;
        height: 55px;
        margin-bottom: 10px;
    }

    .welcome-title {
        font-size: 1.2rem;
        white-space: normal;
        animation: fadeInUp 0.8s ease forwards;
        border-right: none;
        width: 100%;
        text-align: center;
    }

    .welcome-subtitle {
        font-size: 0.75rem;
    }

    .login-title {
        font-size: 1.1rem;
    }

    .login-subtitle {
        font-size: 0.75rem;
        margin-bottom: 8px;
    }

    .status-badge {
        font-size: 0.6rem;
        padding: 3px 8px;
        margin-bottom: 6px;
    }
    
    .form-group {
        margin-bottom: 6px;
    }
    
    .form-label {
        font-size: 0.75rem;
        margin-bottom: 4px;
    }
    
    .form-control, .form-select {
        padding: 9px 12px;
        font-size: 0.875rem;
    }
}

@media (max-width: 480px) {
    .login-container {
        max-width: 98%;
        max-height: 98vh;
    }
    
    .login-left {
        padding: 15px;
    }
    
    .login-card {
        padding: 12px 15px;
    }
}

/* Static background */
body::before {
    content: "";
    position: absolute;
    width: 600px;
    height: 600px;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.05) 0%, transparent 70%);
    top: -200px;
    right: -200px;
    border-radius: 50%;
    filter: blur(60px);
}

body::after {
    content: "";
    position: absolute;
    width: 500px;
    height: 500px;
    background: radial-gradient(circle, rgba(255, 255, 255, 0.04) 0%, transparent 70%);
    bottom: -150px;
    left: -150px;
    border-radius: 50%;
    filter: blur(50px);
}

/* Medical pattern overlay */
.medical-pattern {
    position: absolute;
    inset: 0;
    background-image: 
        url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M30 20v20M20 30h20' stroke='%23ffffff' stroke-width='2' stroke-linecap='round' opacity='0.05'/%3E%3C/svg%3E");
    background-size: 80px 80px;
    pointer-events: none;
    opacity: 0.4;
}


/* Login container - Split Screen */
.login-container {
    width: 100%;
    max-width: 900px; /* Lebih lebar agar proporsional */
    max-height: 90vh;
    height: auto;
    position: relative;
    z-index: 10;
    animation: slideUp 0.8s ease-out;
    display: flex;
    border-radius: 20px;
    overflow: hidden;
    margin: 0;
    box-shadow: 0 20px 40px -12px rgba(0, 0, 0, 0.4);
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Clean Container Border */
.login-container::before {
    content: "";
    position: absolute;
    inset: -1px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 24px;
    z-index: -1;
}

/* Left Side - Illustration */
.login-left {
    flex: 1;
    background: linear-gradient(135deg, rgba(15, 118, 110, 0.95), rgba(13, 148, 136, 0.95)),
                url(BASE_URL . '/public/images/puskesmas.jpeg');
    background-size: cover;
    background-position: center;
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 30px;
    border-top-left-radius: 20px;
    border-bottom-left-radius: 20px;
    color: white;
}

.login-left::before {
    content: "";
    position: absolute;
    inset: 0;
    background: 
        radial-gradient(circle at 30% 50%, rgba(255, 255, 255, 0.1) 0%, transparent 50%),
        radial-gradient(circle at 70% 70%, rgba(255, 255, 255, 0.08) 0%, transparent 50%);
}

.left-content {
    position: relative;
    z-index: 1;
    text-align: center;
}

.logo-large {
    width: 90px;
    height: 90px;
    margin: 0 auto 20px;
    background: rgba(255, 255, 255, 0.15);
    backdrop-filter: blur(10px);
    border-radius: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 15px 30px rgba(0, 0, 0, 0.2);
    position: relative;
    transition: transform 0.3s ease;
}

.logo-large:hover {
    transform: scale(1.05) rotate(2deg);
    box-shadow: 
        0 25px 50px rgba(0, 0, 0, 0.3),
        0 0 0 3px rgba(255, 255, 255, 0.4) inset;
}

.logo-large img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 30px;
    position: relative;
    z-index: 1;
}

.medical-icon {
    position: absolute;
    bottom: -10px;
    right: -10px;
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, #ef4444, #dc2626);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 20px;
    font-weight: bold;
    box-shadow: 0 8px 20px rgba(239, 68, 68, 0.4);
    border: 4px solid rgba(255, 255, 255, 0.3);
    z-index: 10;
}

.welcome-text {
    margin-bottom: 20px;
}

.welcome-title {
    font-size: 1.6rem;
    font-weight: 800;
    margin-bottom: 10px;
    line-height: 1.2;
    overflow: hidden;
    border-right: 3px solid rgba(255, 255, 255, 0.8);
    white-space: nowrap;
    animation: typing 3s steps(15) 0.5s forwards, blink 0.75s step-end infinite;
    width: 0;
}

@keyframes typing {
    from { width: 0; }
    to { width: 100%; }
}

@keyframes blink {
    50% { border-color: transparent; }
}

.welcome-title.typed {
    border-right: none;
    width: 100%;
}

.welcome-subtitle {
    font-size: 0.9rem;
    opacity: 0.9;
    font-weight: 400;
}

.features-list {
    display: none; /* Sembunyikan di semua device */
}

.feature-item {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
    font-size: 0.88rem;
    opacity: 0;
    animation: fadeInUp 0.6s ease forwards;
}

.feature-item:nth-child(1) { animation-delay: 1.5s; }
.feature-item:nth-child(2) { animation-delay: 1.8s; }
.feature-item:nth-child(3) { animation-delay: 2.1s; }

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 0.95;
        transform: translateY(0);
    }
}

.feature-item i {
    width: 32px;
    height: 32px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    transition: all 0.3s ease;
}

.feature-item:hover i {
    background: rgba(255, 255, 255, 0.3);
    transform: scale(1.1) rotate(5deg);
}

/* Right Side - Form */
.login-card {
    flex: 1;
    background: rgba(255, 255, 255, 0.85);
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
    border-left: 1px solid rgba(255, 255, 255, 0.4);
    box-shadow: inset 0 0 40px rgba(255, 255, 255, 0.3);
    padding: 25px 30px; /* Padding normal */
    display: flex;
    flex-direction: column;
    justify-content: center;
    position: relative;
    border-top-right-radius: 20px;
    border-bottom-right-radius: 20px;
}

/* Header section */
.login-header {
    text-align: center;
    margin-bottom: 12px;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 14px;
    background: linear-gradient(135deg, rgba(13, 148, 136, 0.1), rgba(6, 182, 212, 0.1));
    border: 1px solid rgba(13, 148, 136, 0.2);
    border-radius: 50px;
    color: var(--primary-dark);
    font-size: 0.65rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 12px;
}

.status-badge i {
    font-size: 0.85rem;
}

/* Title */
.login-title {
    font-size: 1.5rem; /* Ukuran normal bagus */
    font-weight: 800;
    color: var(--text-dark);
    margin-bottom: 6px;
    line-height: 1.2;
}

.login-subtitle {
    font-size: 0.9rem;
    color: var(--text-muted);
    font-weight: 400;
}

/* Form styling */
.form-group {
    margin-bottom: 8px; /* Cukup rapat */
    position: relative;
}

#poliBox {
    min-height: 86px;
}

#poliBox.d-none {
    display: block !important;
    visibility: hidden;
    pointer-events: none;
}

.form-label {
    display: block;
    font-size: 0.8rem;
    font-weight: 600;
    color: var(--text-dark);
    margin-bottom: 6px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.form-label i {
    color: var(--primary-green);
    font-size: 0.95rem;
}

.form-control, .form-select {
    width: 100%;
    padding: 10px 14px; /* Padding normal */
    border: 2px solid rgba(13, 148, 136, 0.15);
    border-radius: 10px;
    background: rgba(249, 250, 251, 0.8);
    font-size: 0.9rem; /* Font normal */
    font-family: 'Poppins', sans-serif;
    color: var(--text-dark);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    outline: none;
}

.form-select option {
    font-size: 0.85rem;
    padding: 6px 10px;
}

/* Custom dropdown (portal) */
.cd-hidden {
    position: absolute !important;
    opacity: 0 !important;
    pointer-events: none !important;
    height: 0 !important;
    width: 0 !important;
    padding: 0 !important;
    margin: 0 !important;
    border: 0 !important;
}

.cd-select {
    width: 100%;
    padding: 10px 12px;
    border: 2px solid rgba(13, 148, 136, 0.15);
    border-radius: 12px;
    background: #ffffff;
    font-size: 0.9rem;
    font-family: 'Poppins', sans-serif;
    color: var(--text-dark);
    display: flex;
    align-items: center;
    justify-content: space-between;
    cursor: pointer;
    transition: all 0.2s ease;
}

.cd-select:focus,
.cd-select.is-open {
    border-color: var(--primary-green);
    box-shadow: 0 0 0 4px rgba(13, 148, 136, 0.1);
}

.cd-select-text {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.cd-arrow {
    display: inline-flex;
    width: 14px;
    height: 14px;
    align-items: center;
    justify-content: center;
    color: var(--primary-green);
    transition: transform 0.2s ease;
}

.cd-select.is-open .cd-arrow {
    transform: rotate(180deg);
}

.cd-panel {
    position: fixed;
    background: #ffffff;
    border: 1px solid rgba(13, 148, 136, 0.15);
    border-radius: 12px;
    box-shadow: 0 12px 28px rgba(13, 148, 136, 0.2);
    max-height: 240px;
    overflow-y: auto;
    z-index: 99999;
}

.cd-option {
    padding: 10px 14px;
    font-size: 0.85rem;
    color: var(--text-dark);
    cursor: pointer;
    background: #ffffff;
}

.cd-option.is-selected {
    background: #e6f6f4;
    font-weight: 600;
}

.cd-option:hover {
    background: #f0fdfa;
}

.cd-option.is-disabled {
    color: #9ca3af;
    cursor: not-allowed;
    background: #ffffff;
}

.form-control:focus, .form-select:focus {
    border-color: var(--accent-emerald);
    background: white;
    box-shadow: 
        0 0 0 4px rgba(16, 185, 129, 0.25), /* Efek Glow Hijau */
        0 4px 12px rgba(16, 185, 129, 0.15);
    transform: translateY(-2px);
}

.form-control::placeholder {
    color: #9ca3af;
}

/* Staggered Animation Keyframes */
@keyframes fadeInUpSmall {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Apply delay to form elements */
.login-card form .form-group, 
.login-card form .btn-submit {
    animation: fadeInUpSmall 0.6s cubic-bezier(0.2, 0.8, 0.2, 1) backwards;
}

.login-card form .form-group:nth-child(1) { animation-delay: 0.2s; }
.login-card form .form-group:nth-child(2) { animation-delay: 0.3s; }
.login-card form .form-group:nth-child(3) { animation-delay: 0.4s; }
.login-card form .form-group:nth-child(4) { animation-delay: 0.5s; }
.login-card form .btn-submit { animation-delay: 0.6s; }

/* Custom select dropdown styling */
.form-select {
    appearance: none;
    -webkit-appearance: none;
    -moz-appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg width='12' height='8' viewBox='0 0 12 8' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M1 1.5L6 6.5L11 1.5' stroke='%230d9488' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
    background-size: 12px;
    padding-right: 40px;
    cursor: pointer;
}

.form-select:hover {
    border-color: var(--primary-green);
    background-color: white;
}

.form-select option {
    padding: 12px 16px;
    font-size: 0.9rem;
    color: var(--text-dark);
    background: white;
    font-family: 'Poppins', sans-serif;
}

.form-select option:hover,
.form-select option:checked {
    background: linear-gradient(135deg, rgba(13, 148, 136, 0.1), rgba(6, 182, 212, 0.1));
    color: var(--primary-dark);
    font-weight: 600;
}

.form-select option:disabled {
    color: #9ca3af;
    font-style: italic;
}

/* Custom scrollbar for select dropdown (webkit browsers) */
.form-select::-webkit-scrollbar {
    width: 8px;
}

.form-select::-webkit-scrollbar-track {
    background: #f1f5f9;
    border-radius: 10px;
}

.form-select::-webkit-scrollbar-thumb {
    background: linear-gradient(135deg, var(--primary-green), var(--accent-emerald));
    border-radius: 10px;
    border: 2px solid #f1f5f9;
}

.form-select::-webkit-scrollbar-thumb:hover {
    background: linear-gradient(135deg, var(--accent-emerald), var(--accent-cyan));
}

/* Password input with icon */
.input-wrapper {
    position: relative;
}

.input-icon {
    position: absolute;
    right: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--text-muted);
    cursor: pointer;
    transition: color 0.3s;
    font-size: 1rem;
}

.input-icon:hover {
    color: var(--primary-green);
}

/* Submit button */
.btn-submit {
    width: 100%;
    padding: 12px 20px;
    background: linear-gradient(135deg, var(--primary-green) 0%, var(--accent-emerald) 100%);
    border: none;
    border-radius: 12px;
    color: white;
    font-size: 0.95rem;
    font-weight: 700;
    letter-spacing: 0.3px;
    cursor: pointer;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    box-shadow: 
        0 12px 28px rgba(13, 148, 136, 0.25),
        0 0 0 1px rgba(255, 255, 255, 0.2) inset;
    position: relative;
    overflow: hidden;
    margin-top: 8px;
}

.btn-submit::before {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(135deg, var(--accent-emerald) 0%, var(--accent-cyan) 100%);
    opacity: 0;
    transition: opacity 0.3s;
}

.btn-submit:hover {
    transform: translateY(-2px);
    box-shadow: 
        0 16px 36px rgba(13, 148, 136, 0.35),
        0 0 0 1px rgba(255, 255, 255, 0.3) inset;
}

.btn-submit:hover::before {
    opacity: 1;
}

.btn-submit:active {
    transform: translateY(0);
}

.btn-submit span {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-submit i {
    font-size: 1.1rem;
    transition: transform 0.3s;
}

.btn-submit:hover i {
    transform: translateX(4px);
}

/* Footer */
.login-footer {
    text-align: center;
    margin-top: 24px;
    padding-top: 20px;
    border-top: 1px solid rgba(13, 148, 136, 0.1);
}

.copyright {
    font-size: 0.75rem;
    color: var(--text-muted);
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
}

.copyright i {
    font-size: 0.7rem;
}

/* Alert styling */
.alert {
    border-radius: 10px;
    padding: 10px 14px;
    margin-bottom: 18px;
    border: none;
    font-size: 0.85rem;
    font-weight: 500;
}

.alert-danger {
    background: linear-gradient(135deg, rgba(239, 68, 68, 0.1), rgba(220, 38, 38, 0.1));
    color: #991b1b;
    border-left: 4px solid #ef4444;
}

/* Responsive design */
@media (max-width: 768px) {
    .login-container {
        flex-direction: column;
        height: auto;
        max-height: 95vh;
        margin: 20px;
    }
    
    .login-left {
        padding: 40px 30px;
        min-height: 300px;
    }
    
    .logo-large {
        width: 80px;
        height: 80px;
        margin-bottom: 20px;
    }
    
    .medical-icon {
        width: 32px;
        height: 32px;
        font-size: 16px;
    }
    
    .welcome-title {
        font-size: 1.5rem;
    }
    
    .welcome-subtitle {
        font-size: 0.9rem;
    }
    
    .features-list {
        display: none;
    }
    
    .login-card {
        padding: 35px 30px;
        overflow-y: auto;
        max-height: calc(95vh - 300px);
    }
    
    .login-title {
        font-size: 1.3rem;
    }
    
    body::before, body::after {
        opacity: 0.5;
    }
}

@media (max-width: 480px) {
    .login-container {
        margin: 10px;
        border-radius: 20px;
    }
    
    .login-card {
        padding: 30px 24px;
    }
    
    .form-group {
        margin-bottom: 14px;
    }
}

/* Loading animation */
@keyframes spin {
    to { transform: rotate(360deg); }
}

.btn-submit.loading {
    pointer-events: none;
    opacity: 0.7;
}

.btn-submit.loading i {
    animation: spin 1s linear infinite;
}

/* Scrollbar for login card */
.login-card::-webkit-scrollbar {
    width: 6px;
}

.login-card::-webkit-scrollbar-track {
    background: #f1f5f9;
}

.login-card::-webkit-scrollbar-thumb {
    background: var(--primary-green);
    border-radius: 10px;
}

.login-card::-webkit-scrollbar-thumb:hover {
    background: var(--primary-dark);
}

/* Caps Lock Warning */
.caps-lock-warning {
    display: none;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    padding: 6px 10px;
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.1), rgba(251, 191, 36, 0.1));
    border-left: 3px solid #f59e0b;
    border-radius: 6px;
    font-size: 0.75rem;
    color: #d97706;
    animation: shake 0.5s;
}

.caps-lock-warning.show {
    display: flex;
}

.caps-lock-warning i {
    font-size: 0.9rem;
}

@keyframes shake {
    0%, 100% { transform: translateX(0); }
    25% { transform: translateX(-5px); }
    75% { transform: translateX(5px); }
}

/* Success Animation */
.success-overlay {
    position: fixed;
    inset: 0;
    background: rgba(13, 148, 136, 0.95);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    animation: fadeIn 0.3s;
}

.success-overlay.show {
    display: flex;
}

.success-content {
    text-align: center;
    color: white;
    animation: successPop 0.6s cubic-bezier(0.68, -0.55, 0.265, 1.55);
}

.success-icon {
    width: 100px;
    height: 100px;
    margin: 0 auto 20px;
    background: rgba(255, 255, 255, 0.2);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 50px;
    animation: checkmarkDraw 0.8s ease;
}

.success-title {
    font-size: 2rem;
    font-weight: 800;
    margin-bottom: 10px;
}

.success-message {
    font-size: 1rem;
    opacity: 0.9;
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes successPop {
    0% {
        transform: scale(0) rotate(-180deg);
        opacity: 0;
    }
    100% {
        transform: scale(1) rotate(0deg);
        opacity: 1;
    }
}

@keyframes checkmarkDraw {
    0% {
        transform: scale(0) rotate(45deg);
    }
    50% {
        transform: scale(1.2) rotate(45deg);
    }
    100% {
        transform: scale(1) rotate(0deg);
    }
}

/* Confetti */
.confetti {
    position: absolute;
    width: 10px;
    height: 10px;
    background: #fbbf24;
    animation: confettiFall 3s linear forwards;
}

.confetti:nth-child(2n) { background: #34d399; }
.confetti:nth-child(3n) { background: #60a5fa; }
.confetti:nth-child(4n) { background: #f472b6; }
.confetti:nth-child(5n) { background: #a78bfa; }

@keyframes confettiFall {
    to {
        transform: translateY(100vh) rotate(720deg);
        opacity: 0;
    }
}

/* Responsive Adjustments */
@media (max-width: 768px) {
    body {
        padding: 20px 16px;
        align-items: flex-start;
    }

    .login-container {
        flex-direction: column;
        border-radius: 20px;
        margin: 0;
        max-width: 500px;
        box-shadow: 0 30px 60px rgba(0, 0, 0, 0.3);
    }

    .login-left {
        padding: 40px 24px;
        border-radius: 20px 20px 0 0;
        border-bottom: 4px solid var(--accent-emerald);
    }

    .login-card {
        padding: 30px 24px;
        border-radius: 0 0 20px 20px;
        border-left: none;
    }

    .logo-large {
        width: 80px;
        height: 80px;
        border-radius: 20px;
        margin-bottom: 16px;
    }

    .logo-large img { border-radius: 20px; }

    .welcome-title {
        font-size: 1.5rem;
        border-right: none;
        animation: none;
        width: 100%;
        white-space: normal;
    }

    .features-list { display: none; }
    
    .status-badge { margin-bottom: 12px; }
    
    .login-title { font-size: 1.3rem; }
    
    .btn-submit { padding: 14px; font-size: 1rem; }
}

</style>
</head>

<body>

<div class="medical-pattern"></div>

<!-- Liquid Blobs -->
<div class="blob blob-1"></div>
<div class="blob blob-2"></div>
<div class="blob blob-3"></div>

<!-- Success Overlay -->
<div class="success-overlay" id="successOverlay">
    <div class="success-content">
        <div class="success-icon">
            <i class="bi bi-check-lg"></i>
        </div>
        <div class="success-title">Login Berhasil!</div>
        <div class="success-message">Mengalihkan ke dashboard...</div>
    </div>
</div>

<div class="login-container">
    <!-- Left Side - Welcome Section -->
    <div class="login-left">
        <div class="left-content">
            <div class="logo-large">
                <img src="<?= BASE_URL ?>/public/images/puskesmas.jpeg" alt="Logo Puskesmas">
                <div class="medical-icon">
                    <i class="bi bi-plus-lg"></i>
                </div>
            </div>
            
            <div class="welcome-text">
                <h1 class="welcome-title"><?= $greeting ?></h1>
                <p class="welcome-subtitle">Sistem Informasi Puskesmas Sekban</p>
            </div>
            
            <div class="features-list">
                <div class="feature-item">
                    <i class="bi bi-shield-check"></i>
                    <span>Sistem Keamanan Terpadu</span>
                </div>
                <div class="feature-item">
                    <i class="bi bi-heart-pulse"></i>
                    <span>Pelayanan Kesehatan Digital</span>
                </div>
                <div class="feature-item">
                    <i class="bi bi-clock-history"></i>
                    <span>Akses 24/7 untuk Petugas</span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Right Side - Login Form -->
    <div class="login-card">
        <div class="login-header">
            <div class="status-badge">
                <i class="bi bi-shield-check"></i>
                <span>Portal Internal</span>
            </div>
            
            <h2 class="login-title">Masuk ke Sistem</h2>
            <p class="login-subtitle">Silakan masuk dengan akun Anda</p>
        </div>

        <?php if ($error_message): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-circle"></i>
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off" id="loginForm">
            
            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-person-circle"></i>
                    Username
                </label>
                <input 
                    type="text" 
                    name="username" 
                    class="form-control" 
                    placeholder="Masukkan username Anda"
                    value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-lock-fill"></i>
                    Password
                </label>
                <div class="input-wrapper">
                    <input 
                        type="password" 
                        name="password" 
                        id="passwordInput"
                        class="form-control" 
                        placeholder="Masukkan password Anda"
                        required
                    >
                    <i class="bi bi-eye-slash input-icon" id="togglePassword"></i>
                </div>
                <!-- Caps Lock Warning -->
                <div class="caps-lock-warning" id="capsLockWarning">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span>Caps Lock aktif</span>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">
                    <i class="bi bi-person-badge"></i>
                    Masuk Sebagai
                </label>
                <select name="role_login" id="roleSelect" class="form-select" required>
                    <option value="">-- Pilih Role --</option>
                    <option value="admin" <?= ($_POST['role_login'] ?? '') === 'admin' ? 'selected' : '' ?>>Administrator</option>
                    <option value="loket" <?= ($_POST['role_login'] ?? '') === 'loket' ? 'selected' : '' ?>>Petugas Loket</option>
                    <option value="poli" <?= ($_POST['role_login'] ?? '') === 'poli' ? 'selected' : '' ?>>Petugas Poli</option>
                    <option value="kasir" <?= ($_POST['role_login'] ?? '') === 'kasir' ? 'selected' : '' ?>>Kasir</option>
                    <option value="apotek" <?= ($_POST['role_login'] ?? '') === 'apotek' ? 'selected' : '' ?>>Apotek</option>
                    <option value="perawat" <?= ($_POST['role_login'] ?? '') === 'perawat' ? 'selected' : '' ?>>Perawat</option>
                </select>
            </div>

            <div class="form-group <?= ($_POST['role_login'] ?? '') === 'poli' ? '' : 'd-none' ?>" id="poliBox">
                <label class="form-label">
                    <i class="bi bi-hospital"></i>
                    Pilih Poli
                </label>
                <select name="poli_id" class="form-select">
                    <option value="">-- Pilih Poli --</option>
                    <?php foreach ($poli_options as $poli): ?>
                        <option value="<?= (int)$poli['id'] ?>" <?= (int)($_POST['poli_id'] ?? 0) === (int)$poli['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($poli['nama_poli']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn-submit">
                <span>
                    Masuk
                    <i class="bi bi-arrow-right-circle"></i>
                </span>
            </button>
        </form>

        <div class="login-footer">
            <div class="copyright">
                <i class="bi bi-c-circle"></i>
                <span><?= date('Y') ?> Puskesmas Sekban</span>
            </div>
        </div>
    </div>
</div>

<script>
// Toggle password visibility
const togglePassword = document.getElementById('togglePassword');
const passwordInput = document.getElementById('passwordInput');

togglePassword.addEventListener('click', function() {
    const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
    passwordInput.setAttribute('type', type);
    this.classList.toggle('bi-eye', type === 'text');
    this.classList.toggle('bi-eye-slash', type === 'password');
});

// Toggle poli selection
const roleSelect = document.getElementById('roleSelect');
const poliBox = document.getElementById('poliBox');

function checkPoliVisibility() {
    if (roleSelect.value === 'poli') {
        poliBox.classList.remove('d-none');
    } else {
        poliBox.classList.add('d-none');
    }
}

roleSelect.addEventListener('change', checkPoliVisibility);

// Check on load
checkPoliVisibility();

// Form submit animation
const loginForm = document.getElementById('loginForm');
const submitBtn = loginForm.querySelector('.btn-submit');

loginForm.addEventListener('submit', function() {
    submitBtn.classList.add('loading');
});

// Add smooth focus transitions
const inputs = document.querySelectorAll('.form-control, .form-select');
inputs.forEach(input => {
    input.addEventListener('focus', function() {
        this.parentElement.style.transform = 'scale(1.01)';
    });
    
    input.addEventListener('blur', function() {
        this.parentElement.style.transform = 'scale(1)';
    });
});

// Remove typing cursor after animation
setTimeout(() => {
    const welcomeTitle = document.querySelector('.welcome-title');
    if (welcomeTitle) {
        welcomeTitle.classList.add('typed');
    }
}, 4000);

// 3D Card Tilt Effect removed (animation was distracting)

// Caps Lock Detection
const capsLockWarning = document.getElementById('capsLockWarning');

if (passwordInput && capsLockWarning) {
    passwordInput.addEventListener('keyup', function(e) {
        if (e.getModifierState && e.getModifierState('CapsLock')) {
            capsLockWarning.classList.add('show');
        } else {
            capsLockWarning.classList.remove('show');
        }
    });
}

// Success Animation with Confetti
function showSuccessAnimation() {
    const overlay = document.getElementById('successOverlay');
    overlay.classList.add('show');
    
    // Create confetti
    for (let i = 0; i < 50; i++) {
        const confetti = document.createElement('div');
        confetti.className = 'confetti';
        confetti.style.left = Math.random() * 100 + '%';
        confetti.style.animationDelay = Math.random() * 0.5 + 's';
        overlay.appendChild(confetti);
    }
    
    // Remove confetti after animation
    setTimeout(() => {
        const confettiElements = overlay.querySelectorAll('.confetti');
        confettiElements.forEach(c => c.remove());
    }, 3000);
}

// Form submission - show success animation (for demo)
// Note: In production, this should only trigger on actual successful login
const loginFormEl = document.getElementById('loginForm');
if (loginFormEl) {
    loginFormEl.addEventListener('submit', function(e) {
        // Uncomment below to test success animation (will prevent actual form submission)
        // e.preventDefault();
        // showSuccessAnimation();
        // setTimeout(() => {
        //     this.submit();
        // }, 2000);
    });
}

// Custom dropdown portal (native select replacement)
(function() {
    const selects = Array.from(document.querySelectorAll('select.form-select'));
    if (!selects.length) return;

    const panel = document.createElement('div');
    panel.className = 'cd-panel';
    panel.style.display = 'none';
    document.body.appendChild(panel);

    let active = null;

    function closePanel() {
        if (!active) return;
        active.trigger.classList.remove('is-open');
        panel.style.display = 'none';
        panel.innerHTML = '';
        active = null;
    }

    function positionPanel(trigger) {
        const rect = trigger.getBoundingClientRect();
        panel.style.width = rect.width + 'px';
        panel.style.left = rect.left + 'px';
        panel.style.top = rect.bottom + 8 + 'px';

        const panelRect = panel.getBoundingClientRect();
        const overflowBottom = panelRect.bottom > window.innerHeight - 8;
        if (overflowBottom) {
            panel.style.top = rect.top - panelRect.height - 8 + 'px';
        }
    }

    function buildOptions(select, trigger) {
        panel.innerHTML = '';
        Array.from(select.options).forEach(option => {
            const item = document.createElement('div');
            item.className = 'cd-option';
            item.textContent = option.text;

            if (option.disabled) {
                item.classList.add('is-disabled');
            }
            if (option.selected) {
                item.classList.add('is-selected');
            }

            item.addEventListener('click', () => {
                if (option.disabled) return;
                select.value = option.value;
                trigger.querySelector('.cd-select-text').textContent = option.text;
                select.dispatchEvent(new Event('change', { bubbles: true }));
                closePanel();
            });
            panel.appendChild(item);
        });
    }

    function openPanel(select, trigger) {
        if (active && active.select === select) {
            closePanel();
            return;
        }
        closePanel();
        active = { select, trigger };
        trigger.classList.add('is-open');
        buildOptions(select, trigger);
        panel.style.display = 'block';
        positionPanel(trigger);
    }

    selects.forEach(select => {
        if (select.dataset.cdBound === 'true') return;
        select.dataset.cdBound = 'true';

        const trigger = document.createElement('div');
        trigger.className = 'cd-select';
        trigger.tabIndex = 0;

        const text = document.createElement('span');
        text.className = 'cd-select-text';
        const selected = select.options[select.selectedIndex];
        text.textContent = selected ? selected.text : 'Pilih...';

        const arrow = document.createElement('span');
        arrow.className = 'cd-arrow';
        arrow.innerHTML = '&#9662;';

        trigger.appendChild(text);
        trigger.appendChild(arrow);

        select.classList.add('cd-hidden');
        select.insertAdjacentElement('afterend', trigger);

        trigger.addEventListener('click', () => openPanel(select, trigger));
        trigger.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                openPanel(select, trigger);
            } else if (e.key === 'Escape') {
                closePanel();
            }
        });
    });

    document.addEventListener('click', (e) => {
        if (active && !e.target.closest('.cd-select') && !e.target.closest('.cd-panel')) {
            closePanel();
        }
    });

    window.addEventListener('resize', () => {
        if (active) positionPanel(active.trigger);
    });

    window.addEventListener('scroll', () => {
        if (active) positionPanel(active.trigger);
    }, true);
})();
</script>

</body>
</html>




