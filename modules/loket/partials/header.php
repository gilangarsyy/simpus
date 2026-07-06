<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$nama_user  = $_SESSION['nama'] ?? 'Petugas Loket';
$role_id    = $_SESSION['role_id'] ?? 0;
$page_title = $page_title ?? "Sistem Informasi Puskesmas";
$active_menu = $active_menu ?? "";

// Label role
function getRoleLabel($id)
{
   return [
        1 => "Administrator",
        2 => "Petugas Loket",  
        3 => "Petugas Poli", 
        4 => "Kasir",
        5 => "Apoteker",
        6 => "Perawat",
    ][$id] ?? "User";
}

$role_label = getRoleLabel($role_id);

// Logo
$logo_path = BASE_URL . "/public/images/logo.png";
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($page_title) ?> - Puskesmas</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    
    <!-- Chart.js & SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --green-dark: #0B3B2E;
            --green-soft: #145C49;
            --green-light: #1ABC9C;
            --white: #ffffff;
            --text-light: #e8f5f0;
            --text-lighter: #d1fae5;
        }

        /* RESET UNTUK STICKY HEADER & FOOTER */
        html, body {
            min-height: 100vh;
            margin: 0;
            padding: 0;
        }

        body {
            background: linear-gradient(135deg, #f0fdf4 0%, #f8fafc 100%);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            padding-top: 80px; /* RUANG UNTUK HEADER STICKY */
            display: flex;
            flex-direction: column;
        }

        /* HEADER DENGAN GRADIENT HIJAU - FIXED */
        .app-header {
            background: linear-gradient(90deg, var(--green-dark), var(--green-soft));
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1030;
            width: 100%;
            padding: 0;
            height: 80px;
            border-bottom: 2px solid rgba(255, 255, 255, 0.15);
            box-shadow: 0 6px 20px rgba(11, 59, 46, 0.25);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            display: flex;
            align-items: center;
            animation: fadeInDown 0.3s ease-out;
        }

        /* Efek scroll shadow */
        .app-header.scrolled {
            box-shadow: 0 8px 25px rgba(11, 59, 46, 0.35);
        }

        /* Efek garis highlight hijau muda */
        .app-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--green-light), #34d399);
            border-radius: 0 0 3px 3px;
            z-index: 1;
            pointer-events: none;
        }

        .header-container {
            width: 100%;
            padding: 0 32px;
            position: relative;
            z-index: 2;
            background: inherit;
            height: 100%;
            display: flex;
            align-items: center;
        }

        /* LOGO BRAND */
        .brand-section {
            display: flex;
            align-items: center;
            gap: 16px;
            height: 100%;
        }

        .logo-container {
            width: 50px;
            height: 50px;
            background: white;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            border: 2px solid var(--green-light);
            position: relative;
            z-index: 2;
        }

        .logo-icon {
            font-size: 24px;
            color: var(--green-dark);
        }

        .brand-text {
            display: flex;
            flex-direction: column;
        }

        .brand-title {
            font-size: 1.2rem;
            font-weight: 700;
            color: white;
            margin: 0;
            line-height: 1.2;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
        }

        .brand-subtitle {
            font-size: 0.8rem;
            color: var(--text-lighter);
            font-weight: 500;
            margin: 0;
            opacity: 0.9;
        }

        /* NAVIGATION */
        .nav-section {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100%;
        }

        .nav-menu {
            display: flex;
            gap: 4px;
            margin: 0;
            padding: 4px;
            list-style: none;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            border: 1px solid rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 2;
        }

        .nav-link-custom {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            color: var(--text-light);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            border-radius: 8px;
            transition: all 0.3s ease;
            position: relative;
            z-index: 2;
        }

        .nav-link-custom:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            transform: translateY(-1px);
        }

        .nav-link-custom.active {
            background: white;
            color: var(--green-dark);
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }

        /* USER PROFILE */
        .user-section {
            display: flex;
            align-items: center;
            gap: 16px;
            height: 100%;
            justify-content: flex-end;
            position: relative;
            z-index: 2;
        }

        .user-info {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
        }

        .user-name {
            font-size: 0.95rem;
            font-weight: 600;
            color: white;
            margin: 0;
            line-height: 1.2;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--green-dark);
            background: white;
            padding: 2px 10px;
            border-radius: 12px;
            font-weight: 600;
            margin-top: 3px;
            border: 1px solid var(--green-light);
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.15);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.3);
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 500;
            text-decoration: none;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 2;
        }

        .logout-btn:hover {
            background: white;
            color: var(--green-dark);
        }

        /* MOBILE */
        .mobile-menu-btn {
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 8px;
            padding: 8px 12px;
            color: white;
            display: none;
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 2;
        }

        .main-content {
            padding-top: 24px;
            min-height: calc(100vh - 80px);
            position: relative;
            width: 100%;
            flex: 1 0 auto;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 992px) {
            .header-container { padding: 0 16px; }
            .nav-section { display: none; }
            .mobile-menu-btn { display: block; }
        }
    </style>
</head>

<body>
    <header class="app-header" id="mainHeader">
        <div class="container-fluid header-container">
            <div class="row align-items-center w-100">
                <div class="col-lg-3 col-md-4">
                    <div class="brand-section">
                        <div class="logo-container">
                            <?php if ($logo_path): ?>
                                <img src="<?= $logo_path ?>" alt="Logo" style="width: 100%; height: 100%; object-fit: contain; border-radius: 10px;">
                            <?php else: ?>
                                <i class="bi bi-hospital logo-icon"></i>
                            <?php endif; ?>
                        </div>
                        <div class="brand-text">
                            <h1 class="brand-title">Puskesmas</h1>
                            <p class="brand-subtitle">Sistem Informasi Kesehatan</p>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6 col-md-4 d-none d-md-block">
                    <div class="nav-section">
                        <ul class="nav-menu">
                            <?php if ($role_id == 2): ?>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu === 'dashboard_loket') ? 'active' : '' ?>" href="index.php">
                                        <i class="bi bi-speedometer2"></i> <span>Dashboard</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu == 'pendaftaran') ? 'active' : '' ?>" href="loket.php">
                                        <i class="bi bi-clipboard-plus"></i> <span>Pendaftaran</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu === 'data_pasien') ? 'active' : '' ?>" href="data_pasien.php">
                                        <i class="bi bi-people"></i> <span>Data Pasien</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu === 'cetak_kartu') ? 'active' : '' ?>" href="cetak_kartu.php">
                                        <i class="bi bi-printer"></i> <span>Cetak Kartu</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu === 'riwayat') ? 'active' : '' ?>" href="riwayat.php">
                                        <i class="bi bi-clock-history"></i> <span>Riwayat</span>
                                    </a>
                                </li>
                            <?php elseif ($role_id == 6): ?>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu === 'dashboard_perawat') ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/perawat/pages/perawat_dashboard.php">
                                        <i class="bi bi-speedometer2"></i> <span>Dashboard</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu === 'skrining_perawat') ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/perawat/pages/perawat_skrining.php">
                                        <i class="bi bi-clipboard2-pulse"></i> <span>Skrining</span>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link-custom <?= ($active_menu === 'riwayat_perawat') ? 'active' : '' ?>" href="<?= BASE_URL ?>/modules/perawat/pages/perawat_riwayat.php">
                                        <i class="bi bi-clock-history"></i> <span>Riwayat</span>
                                    </a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>

                <div class="col-lg-3 col-md-4">
                    <div class="user-section">
                        <div class="user-info d-none d-lg-block">
                            <p class="user-name"><?= htmlspecialchars($nama_user) ?></p>
                            <span class="user-role"><?= $role_label ?></span>
                        </div>
                        <a href="<?= BASE_URL ?>/logout.php" class="logout-btn">
                            <i class="bi bi-box-arrow-right"></i> <span>Keluar</span>
                        </a>
                        <button class="mobile-menu-btn" type="button" data-bs-toggle="collapse" data-bs-target="#mobileNav">
                            <i class="bi bi-list"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MOBILE NAVIGATION -->
        <div class="collapse d-md-none" id="mobileNav" style="position: absolute; top: 80px; width: 100%; background: var(--green-dark); z-index: 1000;">
            <div class="p-3 d-flex flex-column gap-2">
                <?php if ($role_id == 2): ?>
                    <a class="nav-link-custom" href="index.php">Dashboard</a>
                    <a class="nav-link-custom" href="loket.php">Pendaftaran</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="main-content">
        <div class="container-fluid" style="padding-left: 24px; padding-right: 24px;">

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const header = document.getElementById('mainHeader');
    window.addEventListener('scroll', function() {
        if (window.scrollY > 10) {
            header.classList.add('scrolled');
        } else {
            header.classList.remove('scrolled');
        }
    });
});
</script>



