<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$nama_user = $_SESSION['nama'] ?? 'Kasir';
$role_id = $_SESSION['role_id'] ?? 0;
$page_title = $page_title ?? 'Sistem Informasi Puskesmas';
$active_menu = $active_menu ?? 'dashboard';

function getRoleLabelKasir($id)
{
    return [
        1 => 'Administrator',
        2 => 'Petugas Loket',
        3 => 'Petugas Poli',
        4 => 'Kasir',
        5 => 'Apoteker',
        6 => 'Perawat',
    ][$id] ?? 'User';
}

$role_label = getRoleLabelKasir($role_id);
$logo_path = BASE_URL . '/public/images/logo.png';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($page_title) ?> - Puskesmas</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

    <style>
        :root {
            --green-dark: #0B3B2E;
            --green-soft: #145C49;
            --green-light: #1ABC9C;
            --text-light: #e8f5f0;
            --text-lighter: #d1fae5;
        }

        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
        }

        body {
            background: linear-gradient(135deg, #f0fdf4 0%, #f8fafc 100%);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            min-height: 100vh;
            padding-top: 80px;
            display: flex;
            flex-direction: column;
        }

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

        .app-header.scrolled {
            box-shadow: 0 8px 25px rgba(11, 59, 46, 0.35);
        }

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
            border: 1px solid transparent;
            position: relative;
            z-index: 2;
        }

        .nav-link-custom:hover {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
            border-color: rgba(255, 255, 255, 0.3);
        }

        .nav-link-custom.active {
            background: white;
            color: var(--green-dark);
            border-color: var(--green-light);
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            position: relative;
        }

        .nav-link-custom.active::after {
            content: '';
            position: absolute;
            bottom: -4px;
            left: 50%;
            transform: translateX(-50%);
            width: 20px;
            height: 3px;
            background: var(--green-light);
            border-radius: 3px;
            z-index: 3;
        }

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
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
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
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
            border-color: white;
        }

        .mobile-menu-btn {
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
            border-radius: 8px;
            padding: 8px 12px;
            color: white;
            display: none;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 2;
        }

        .mobile-menu-btn:hover {
            background: rgba(255, 255, 255, 0.25);
            border-color: rgba(255, 255, 255, 0.5);
        }

        .main-content {
            padding-top: 24px;
            min-height: calc(100vh - 80px);
            position: relative;
            width: 100%;
            flex: 1 0 auto;
        }

        /* Menghapus efek layar terbelah / gradient atas */
        .main-content::before {
            display: none;
        }

        .main-container {
            width: 100%;
            max-width: 100%;
            padding: 0 !important;
            margin: 0;
        }

        .content-wrapper {
            width: 100%;
            padding: 24px 10px 40px !important;
        }

        @media (max-width: 992px) {
            body {
                padding-top: 70px;
            }

            .app-header {
                height: 70px;
            }

            .header-container {
                padding: 0 16px;
            }

            .nav-section {
                display: none;
            }

            .mobile-menu-btn {
                display: block;
            }

            .brand-title {
                font-size: 1.1rem;
            }

            .logo-container {
                width: 44px;
                height: 44px;
            }
        }

        @media (max-width: 768px) {
            body {
                padding-top: 65px;
            }

            .app-header {
                height: 65px;
            }

            .header-container {
                padding: 0 12px;
            }

            .brand-section {
                gap: 12px;
            }

            .user-name {
                font-size: 0.9rem;
            }

            .logout-btn span {
                display: none;
            }

            .logout-btn {
                padding: 8px;
            }

            #mobileNav {
                position: fixed;
                top: 65px;
                left: 0;
                right: 0;
                background: linear-gradient(90deg, var(--green-dark), var(--green-soft));
                z-index: 1029;
                box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15);
            }
        }

        @media (max-width: 480px) {
            body {
                padding-top: 60px;
            }

            .app-header {
                height: 60px;
            }

            .brand-title {
                font-size: 1rem;
            }

            .brand-subtitle {
                font-size: 0.7rem;
            }

            .logo-container {
                width: 40px;
                height: 40px;
            }
        }

        @keyframes fadeInDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        html {
            scroll-behavior: smooth;
            scroll-padding-top: 90px;
        }

        /* Gaya Badge Tanggal Global Kasir */
        .badge-date {
            background: #ffffff !important;
            color: #065f46 !important;
            border: 1px solid #e5e7eb !important;
            font-weight: 700 !important;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05) !important;
            display: inline-flex;
            align-items: center;
        }
        .badge-date i {
            color: #059669;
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
                            <img src="<?= $logo_path ?>" alt="Logo Puskesmas" style="width: 100%; height: 100%; object-fit: contain; border-radius: 10px;">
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
                            <li class="nav-item">
                                <a class="nav-link-custom <?= ($active_menu === 'dashboard') ? 'active' : '' ?>" href="index.php">
                                    <i class="bi bi-speedometer2"></i>
                                    <span>Dashboard</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link-custom <?= ($active_menu === 'pembayaran') ? 'active' : '' ?>" href="pembayaran_pasien.php">
                                    <i class="bi bi-cash-coin"></i>
                                    <span>Pembayaran</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link-custom <?= ($active_menu === 'riwayat') ? 'active' : '' ?>" href="riwayat.php">
                                    <i class="bi bi-journal-text"></i>
                                    <span>Riwayat</span>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link-custom <?= ($active_menu === 'laporan') ? 'active' : '' ?>" href="laporan.php">
                                    <i class="bi bi-bar-chart"></i>
                                    <span>Laporan</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="col-lg-3 col-md-4 col-sm-12">
                    <div class="user-section">
                        <div class="user-info">
                            <p class="user-name"><?= htmlspecialchars($nama_user) ?></p>
                            <span class="user-role"><?= $role_label ?></span>
                        </div>
                        <a href="<?= BASE_URL ?>/logout.php" class="logout-btn">
                            <i class="bi bi-box-arrow-right"></i>
                            <span>Keluar</span>
                        </a>

                        <button class="mobile-menu-btn" type="button" data-bs-toggle="collapse" data-bs-target="#mobileNav" aria-expanded="false" aria-controls="mobileNav">
                            <i class="bi bi-list"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div class="collapse d-md-none" id="mobileNav">
            <div class="container-fluid py-3" style="background: rgba(11, 59, 46, 0.95); border-top: 1px solid rgba(255, 255, 255, 0.15); backdrop-filter: blur(10px);">
                <div class="row">
                    <div class="col-12">
                        <div class="d-flex flex-column gap-2">
                            <a class="nav-link-custom <?= ($active_menu === 'dashboard') ? 'active' : '' ?>" href="index.php">
                                <i class="bi bi-speedometer2"></i>
                                <span>Dashboard</span>
                            </a>
                            <a class="nav-link-custom <?= ($active_menu === 'pembayaran') ? 'active' : '' ?>" href="pembayaran_pasien.php">
                                <i class="bi bi-cash-coin"></i>
                                <span>Pembayaran</span>
                            </a>
                            <a class="nav-link-custom <?= ($active_menu === 'riwayat') ? 'active' : '' ?>" href="riwayat.php">
                                <i class="bi bi-journal-text"></i>
                                <span>Riwayat</span>
                            </a>
                            <a class="nav-link-custom <?= ($active_menu === 'laporan') ? 'active' : '' ?>" href="laporan.php">
                                <i class="bi bi-bar-chart"></i>
                                <span>Laporan</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <main class="main-content">
        <div class="container-fluid" style="padding-left: 24px; padding-right: 24px;">

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const header = document.getElementById('mainHeader');
        window.addEventListener('scroll', function() {
            const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
            if (scrollTop > 10) {
                header.classList.add('scrolled');
            } else {
                header.classList.remove('scrolled');
            }
        });

        const mobileNavLinks = document.querySelectorAll('#mobileNav .nav-link-custom');
        mobileNavLinks.forEach(link => {
            link.addEventListener('click', function() {
                const mobileNav = document.getElementById('mobileNav');
                if (mobileNav.classList.contains('show')) {
                    const collapse = new bootstrap.Collapse(mobileNav);
                    collapse.hide();
                }
            });
        });
    });
    </script>

