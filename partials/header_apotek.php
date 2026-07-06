<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$nama_user  = $_SESSION['nama'] ?? 'Apoteker';
$role_id    = $_SESSION['role_id'] ?? 0;
$page_title = $page_title ?? "Sistem Informasi Apotek";
$active_menu = $active_menu ?? "";

// Label role (Standardized with Poli)
function getRoleLabelApotek($id) {
    return [
        1 => "Administrator",
        2 => "Petugas Loket",  
        3 => "Petugas Poli", 
        4 => "Apoteker",
        5 => "Kasir",
        6 => "Apoteker",
    ][$id] ?? "User";
}

$role_label = getRoleLabelApotek($role_id);
$logo_path = BASE_URL . "/public/images/logo.png";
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
            --emerald-mid: #059669;
            --emerald-soft: #d1fae5;
            --white: #ffffff;
            --slate-50: #f8fafc;
            --slate-100: #f1f5f9;
            --slate-200: #e2e8f0;
            --slate-800: #1e293b;
        }

        html, body { min-height: 100vh; margin: 0; padding: 0; }
        body {
            background: #f1f5f9;
            font-family: 'Inter', 'Segoe UI', system-ui, sans-serif;
            padding-top: 90px;
            display: flex;
            flex-direction: column;
            color: var(--slate-800);
            font-size: 0.85rem;
        }

        /* REFINED HEADER */
        .app-header {
            background: var(--green-dark);
            background-image: linear-gradient(135deg, var(--green-dark) 0%, var(--green-soft) 100%);
            position: fixed; top: 0; left: 0; right: 0; z-index: 1040;
            width: 100%; height: 80px;
            border-bottom: 1.5px solid rgba(255, 255, 255, 0.08);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            display: flex; align-items: center;
        }

        .header-container { width: 100%; padding: 0 30px; display: flex; align-items: center; justify-content: space-between; }
        
        .brand-section { display: flex; align-items: center; gap: 16px; }
        .logo-container {
            width: 50px; height: 50px; background: white; border-radius: 12px;
            display: flex; align-items: center; justify-content: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }

        .brand-text { line-height: 1; }
        .brand-title { font-size: 1.2rem; font-weight: 800; color: white; margin: 0; letter-spacing: -0.2px; }
        .brand-subtitle { font-size: 0.75rem; color: var(--green-light); font-weight: 700; margin: 0; text-transform: uppercase; letter-spacing: 0.5px; opacity: 0.9; }

        /* NAV MENU */
        .nav-menu {
            display: flex; gap: 5px; list-style: none; margin: 0; padding: 0;
            background: rgba(0, 0, 0, 0.1); padding: 4px; border-radius: 30px;
        }

        .nav-link-custom {
            display: flex; align-items: center; gap: 8px; padding: 6px 16px;
            color: rgba(255,255,255,0.7); text-decoration: none; font-weight: 600; font-size: 0.75rem;
            border-radius: 20px; transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .nav-link-custom i { font-size: 0.9rem; }
        .nav-link-custom:hover { color: white; background: rgba(255, 255, 255, 0.08); }
        .nav-link-custom.active { background: white; color: var(--green-dark); box-shadow: 0 4px 10px rgba(0,0,0,0.1); }

        /* USER PROFILE */
        .user-section { display: flex; align-items: center; gap: 15px; }
        .user-profile-wrapper { display: flex; align-items: center; gap: 10px; border-right: 1px solid rgba(255,255,255,0.1); padding-right: 15px; }
        .user-avatar { width: 32px; height: 32px; background: rgba(255,255,255,0.1); color: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; }
        
        .user-info-text { line-height: 1.2; }
        .user-display-name { font-size: 0.75rem; font-weight: 700; color: white; margin: 0; }
        .user-display-role { font-size: 0.55rem; color: var(--green-light); font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; }
        
        .logout-btn {
            color: rgba(255, 255, 255, 0.5); font-size: 1.1rem; transition: all 0.2s;
            display: flex; align-items: center; justify-content: center;
        }
        .logout-btn:hover { color: #f87171; transform: translateX(2px); }

        .main-content { padding-bottom: 40px; }

        .animate-up { animation: slideUpFadeIn 0.3s ease-out forwards; }
        @keyframes slideUpFadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        @media (max-width: 992px) { .nav-menu, .user-info-text { display: none; } }
    </style>
</head>
<body>
    <header class="app-header">
        <div class="container-fluid px-5 d-flex align-items-center justify-content-between h-100">
            <div class="brand-section">
                <div class="logo-container">
                    <img src="<?= $logo_path ?>" alt="Logo" style="width: 70%; height: 70%; object-fit: contain;">
                </div>
                <div class="brand-text">
                    <h1 class="brand-title">Puskesmas</h1>
                    <p class="brand-subtitle">FARMASI</p>
                </div>
            </div>

            <ul class="nav-menu">
                <li><a href="index.php" class="nav-link-custom <?= ($active_menu == 'dashboard') ? 'active' : '' ?>"><i class="bi bi-grid-fill"></i> Dashboard</a></li>
                <li><a href="antrian.php" class="nav-link-custom <?= ($active_menu == 'antrian') ? 'active' : '' ?>"><i class="bi bi-people-fill"></i> Antrian</a></li>
                <li><a href="stok_batch.php" class="nav-link-custom <?= ($active_menu == 'obat') ? 'active' : '' ?>"><i class="bi bi-box-seam"></i> Gudang & Stok</a></li>
                <li><a href="riwayat.php" class="nav-link-custom <?= ($active_menu == 'riwayat') ? 'active' : '' ?>"><i class="bi bi-archive-fill"></i> Log</a></li>
            </ul>

            <div class="user-section">
                <div class="user-profile-wrapper">
                    <div class="user-avatar"><i class="bi bi-person-fill"></i></div>
                    <div class="user-info-text">
                        <p class="user-display-name"><?= htmlspecialchars($nama_user) ?></p>
                        <span class="user-display-role"><?= $role_label ?></span>
                    </div>
                </div>
                <a href="<?= BASE_URL ?>/logout.php" class="logout-btn" title="Keluar"><i class="bi bi-power"></i></a>
            </div>
        </div>
    </header>
    <main class="main-content">

