<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> - Puskesmas Executive Suite</title>
    
    <!-- External Libraries -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Premium Interactive Library -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$nama_user  = $_SESSION['nama'] ?? 'Administrator';
$role_id    = $_SESSION['role_id'] ?? 1;
$page_title = $page_title ?? "Admin Dashboard";
$active_menu = $active_menu ?? "dashboard";

// Auth Check for Admin
if ($role_id != 1) {
    header("Location: <?= BASE_URL ?>/login.php");
    exit;
}
?>
    <style>
        :root {
            --emerald-mid: #10b981;
            --emerald-deep: #064e3b;
            --emerald-soft: #f0fdf4;
            --bg-body: #f8fafc;
            --bg-content: #f8fafc; /* Synchronized with content background */
            --sidebar-w: 280px;
            --sidebar-w-collapsed: 90px;
            --radius-premium: 40px;
            --transition: all 0.4s cubic-bezier(0.25, 1, 0.5, 1);
            --shadow-lux: 0 10px 40px rgba(15, 23, 42, 0.05);
            --glass-white: rgba(255, 255, 255, 0.92);
            --slate-800: #1e293b;
            --slate-500: #64748b;
        }

        @keyframes slideUpFadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes scan-pulse {
            0% { transform: scale(1); opacity: 0.8; }
            50% { transform: scale(1.1); opacity: 0.4; }
            100% { transform: scale(1); opacity: 0.8; }
        }

        @keyframes laser-scan {
            0% { top: 0%; }
            50% { top: 100%; }
            100% { top: 0%; }
        }

        .scanner-visual {
            position: relative;
            width: 100px;
            height: 100px;
            margin: 0 auto 20px;
            background: rgba(16, 185, 129, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid rgba(16, 185, 129, 0.2);
            overflow: hidden;
            animation: scan-pulse 2s infinite ease-in-out;
        }

        .scanner-line {
            position: absolute;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(to right, transparent, #10b981, transparent);
            box-shadow: 0 0 15px #10b981;
            z-index: 10;
            animation: laser-scan 2.5s infinite linear;
        }

        /* Sci-Fi Glass Modal */
        .swal-glass-premium {
            background: rgba(255, 255, 255, 0.85) !important;
            backdrop-filter: blur(20px) !important;
            -webkit-backdrop-filter: blur(20px) !important;
            border: 1px solid rgba(255, 255, 255, 0.4) !important;
            border-radius: 40px !important;
            box-shadow: 0 25px 80px rgba(0, 0, 0, 0.15), 0 0 40px rgba(16, 185, 129, 0.1) !important;
        }

        .scanner-aura {
            position: relative;
            width: 120px;
            height: 120px;
            margin: 0 auto 25px;
            background: radial-gradient(circle, rgba(16, 185, 129, 0.1) 0%, transparent 70%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .tech-shell {
            background: rgba(15, 23, 42, 0.03);
            border: 1px solid rgba(15, 23, 42, 0.05);
            border-radius: 20px;
            padding: 15px;
            font-family: 'Courier New', monospace;
            font-size: 0.75rem;
            box-shadow: inset 0 2px 10px rgba(0,0,0,0.02);
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(to bottom, var(--emerald-mid) 0%, #02231a 100%);
            background-attachment: fixed;
            margin: 0;
            display: flex;
            height: 100vh;
            overflow: hidden;
            color: var(--slate-800);
            -webkit-font-smoothing: antialiased;
            position: relative;
        }

        /* Enhanced Sidebar */
        .sidebar {
            width: var(--sidebar-w);
            background: transparent;
            display: flex;
            flex-direction: column;
            transition: var(--transition);
            flex-shrink: 0;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 45px 35px 25px;
        }

        .sidebar-logo {
            width: 55px;
            height: 55px;
            background: rgba(255, 255, 255, 0.22);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: white;
            font-size: 1.6rem;
            border: 1px solid rgba(255, 255, 255, 0.15);
            box-shadow: 0 8px 20px rgba(0,0,0,0.08);
            transition: var(--transition);
        }

        .brand-text-exclusive {
            color: white;
            text-align: center;
        }

        .brand-text-exclusive h5 {
            font-weight: 800;
            letter-spacing: 2px;
            margin-bottom: 0px;
            font-size: 1.2rem;
        }

        .brand-text-exclusive small {
            font-weight: 700;
            opacity: 0.85;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            font-size: 0.6rem;
            color: #d1fae5;
        }

        .nav-menu-modular {
            padding: 10px 0 0 20px;
            flex-grow: 1;
            margin: 0;
            list-style: none;
        }

        .nav-link-modular {
            display: flex;
            align-items: center;
            gap: 15px;
            padding: 16px 25px;
            color: rgba(255, 255, 255, 0.75);
            text-decoration: none;
            font-weight: 600;
            font-size: 0.95rem;
            border-radius: 35px 0 0 35px;
            transition: var(--transition);
            position: relative;
        }

        .nav-link-modular i {
            font-size: 1.3rem;
            width: 30px;
            display: flex;
            justify-content: center;
            transition: var(--transition);
        }

        .nav-link-modular:hover:not(.active) {
            color: white;
            padding-left: 35px;
            background: rgba(255,255,255,0.05);
        }

        .nav-link-modular.active {
            background-color: var(--bg-content);
            color: var(--emerald-mid);
            font-weight: 800;
        }

        /* Precision Inverted Radius */
        .nav-link-modular.active::before {
            content: '';
            position: absolute;
            top: -40px;
            right: 0;
            width: 40px;
            height: 40px;
            background: transparent;
            border-radius: 50%;
            box-shadow: 20px 20px 0 0 var(--bg-content);
            pointer-events: none;
            opacity: 1;
            visibility: visible;
        }

        .nav-link-modular.active::after {
            content: '';
            position: absolute;
            bottom: -40px;
            right: 0;
            width: 40px;
            height: 40px;
            background: transparent;
            border-radius: 50%;
            box-shadow: 20px -20px 0 0 var(--bg-content);
            pointer-events: none;
            opacity: 1;
            visibility: visible;
        }

        /* Sidebar State: Collapsed Logic */
        body.sidebar-toggled .sidebar {
            width: var(--sidebar-w-collapsed);
        }

        body.sidebar-toggled .sidebar-header {
            padding: 45px 0 25px;
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        body.sidebar-toggled .sidebar-logo {
            margin: 0;
            width: 50px;
            height: 50px;
        }

        body.sidebar-toggled .brand-text-exclusive,
        body.sidebar-toggled .menu-text {
            display: none;
            opacity: 0;
        }

        body.sidebar-toggled .nav-menu-modular {
            padding-left: 0;
            margin-left: 0;
        }

        body.sidebar-toggled .nav-link-modular {
            padding: 18px 0;
            justify-content: center;
            border-radius: 40px 0 0 40px;
            margin: 5px 0;
            width: 100%;
            transition: var(--transition);
        }

        body.sidebar-toggled .sidebar-footer {
            padding: 15px !important;
            display: flex;
            justify-content: center;
        }

        body.sidebar-toggled .nav-link-modular.active {
            background-color: var(--bg-content);
            color: var(--emerald-mid);
            position: relative;
            z-index: 60;
        }

        body.sidebar-toggled .nav-link-modular.active::before {
            content: '';
            position: absolute;
            top: -40px;
            right: 0;
            width: 40px;
            height: 40px;
            background: transparent;
            border-radius: 50%;
            box-shadow: 20px 20px 0 0 var(--bg-content);
            pointer-events: none;
            opacity: 1;
            visibility: visible;
        }

        body.sidebar-toggled .nav-link-modular.active::after {
            content: '';
            position: absolute;
            bottom: -40px;
            right: 0;
            width: 40px;
            height: 40px;
            background: transparent;
            border-radius: 50%;
            box-shadow: 20px -20px 0 0 var(--bg-content);
            pointer-events: none;
            opacity: 1;
            visibility: visible;
        }

        /* Luxury Content Shell */
        .main-wrapper-modular {
            flex-grow: 1;
            background: var(--bg-content);
            margin: 0;
            border-radius: var(--radius-premium) 0 0 var(--radius-premium);
            box-shadow: var(--shadow-lux);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            position: relative;
            z-index: 50;
            transition: var(--transition);
        }

        /* Ultra Premium Header - ROCK SOLID 100PX */
        .content-header-premium {
            height: 100px !important;
            min-height: 100px !important;
            max-height: 100px !important;
            padding: 0 40px !important;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(30px) saturate(200%);
            -webkit-backdrop-filter: blur(30px) saturate(200%);
            border-bottom: 2px solid rgba(16, 185, 129, 0.1);
            position: sticky;
            top: 0;
            z-index: 1001;
            box-shadow: 0 10px 30px rgba(0,0,0,0.03);
            transition: none; /* Disable transition to prevent jumps */
        }

        .header-right-box {
            display: flex;
            align-items: center;
            gap: 25px;
        }

        /* Zen Time Widget - Minimalist Glass Pill */
        .time-pill-premium {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            padding: 8px 15px;
            background: rgba(16, 185, 129, 0.04);
            border-right: 2px solid rgba(16, 185, 129, 0.1);
            user-select: none;
        }

        #digitalClock {
            font-size: 1.25rem;
            font-weight: 800;
            color: #1e293b;
            letter-spacing: -0.5px;
            line-height: 1.1;
        }

        #digitalDate {
            font-size: 0.65rem;
            font-weight: 700;
            color: var(--emerald-mid);
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.8;
        }

        .content-header-premium::after {
            content: '';
            position: absolute;
            bottom: -3px;
            left: 0;
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--emerald-mid), #3b82f6);
            transition: width 0.6s cubic-bezier(0.22, 1, 0.36, 1);
            opacity: 0.6;
        }

        .main-wrapper-modular:hover .content-header-premium::after {
            width: 100%;
        }

        .header-left-box {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .toggle-btn-modern {
            width: 44px;
            height: 44px;
            background: #ffffff;
            border: 1px solid #eef2f6;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: #64748b;
            transition: all 0.3s ease;
            box-shadow: 0 2px 10px rgba(0,0,0,0.03);
            flex-shrink: 0;
        }

        .toggle-btn-modern:hover {
            border-color: var(--emerald-mid);
            color: var(--emerald-mid);
            background: rgba(16, 185, 129, 0.05);
            transform: scale(1.05);
        }

        /* Modular Breadcrumb Elite */
        .breadcrumb-container-premium {
            margin-bottom: 0;
            padding: 0;
        }

        .breadcrumb-modular {
            display: flex;
            align-items: center;
            gap: 8px;
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .breadcrumb-item-modular {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.8rem;
            font-weight: 700;
            color: #94a3b8;
            transition: var(--transition);
        }

        .breadcrumb-item-modular a {
            color: #94a3b8;
            text-decoration: none;
            padding: 4px 8px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .breadcrumb-item-modular a:hover {
            color: var(--emerald-mid);
            background: rgba(16, 185, 129, 0.05);
        }

        .breadcrumb-item-modular i {
            font-size: 1rem;
        }

        .breadcrumb-item-modular:not(:last-child)::after {
            content: '';
            font-family: 'bootstrap-icons';
            font-size: 0.65rem;
            opacity: 0.4;
            color: #cbd5e1;
        }

        .breadcrumb-item-modular.active {
            color: #0f172a;
            font-weight: 900;
            letter-spacing: -0.2px;
        }

        .breadcrumb-item-modular.active span {
            padding: 4px 0;
        }

        .user-block-premium {
            display: flex;
            align-items: center;
            gap: 12px;
            background: transparent;
            padding: 5px;
            border-radius: 20px;
            border: none;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.165, 0.84, 0.44, 1);
            position: relative;
        }

        .user-block-premium::after {
            display: none !important;
        }

        .user-block-premium:hover {
            transform: translateY(-1px);
            opacity: 0.85;
        }

        .avatar-box {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            border-radius: 50%; /* Changed to circular for better aesthetics */
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            font-size: 1.5rem;
            box-shadow: 0 4px 15px rgba(16, 185, 129, 0.25);
            transition: transform 0.3s ease;
        }

        .user-block-premium:hover .avatar-box {
            transform: rotate(-5deg) scale(1.05);
        }

        .user-info-text .user-name {
            font-weight: 800;
            color: #1e293b;
            font-size: 0.9rem;
            margin-bottom: 1px;
            display: block;
        }

        .user-info-text .user-role {
            font-weight: 700;
            color: #94a3b8;
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            display: block;
        }

        .scroll-content-area {
            flex-grow: 1;
            padding: 40px 60px;
            overflow-y: auto;
            background: #f8fafc; /* Enhanced contrast for white cards */
        }

        /* Inline Command Search Styling - Expandable */
        .search-pill-container {
            max-width: 450px;
            width: 450px;
            position: relative;
            z-index: 2000;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .search-pill-container.collapsed {
            width: 48px;
            max-width: 48px;
        }

        .search-input-group {
            position: relative;
            display: flex;
            align-items: center;
        }

        .search-input-group i {
            position: absolute;
            left: 15px;
            color: #94a3b8;
            font-size: 1.1rem;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            z-index: 10;
        }

        .search-pill-container.collapsed .search-input-group i {
            left: 50%;
            transform: translateX(-50%);
            color: #64748b;
            font-size: 1.2rem;
        }

        .search-pill-container.collapsed .search-input-group i:hover {
            color: var(--emerald-mid);
            transform: translateX(-50%) scale(1.1);
        }

        .search-input-inline {
            width: 100%;
            height: 48px;
            background: rgba(15, 23, 42, 0.04);
            border: 1px solid rgba(15, 23, 42, 0.05);
            border-radius: 14px;
            padding: 0 15px 0 45px;
            font-weight: 700;
            color: #1e293b;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            outline: none;
        }

        .search-pill-container.collapsed .search-input-inline {
            opacity: 0;
            width: 0;
            padding: 0;
            border-color: transparent;
            background: transparent;
            pointer-events: none;
        }

        .search-input-inline:focus {
            background: #ffffff;
            border-color: var(--emerald-mid);
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.1);
        }

        .search-input-inline:focus + i {
            color: var(--emerald-mid);
        }

        /* Dropdown Hasil Inline */
        .search-dropdown-results {
            position: absolute;
            top: calc(100% + 10px);
            left: 0;
            right: 0;
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.15);
            border: 1px solid #f1f5f9;
            max-height: 450px;
            overflow-y: auto;
            display: none;
            z-index: 2001;
            padding: 10px;
            animation: dropdownFadeUp 0.3s cubic-bezier(0.25, 1, 0.5, 1);
        }

        @keyframes dropdownFadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .search-dropdown-results.active {
            display: block;
        }

        .search-category-title {
            font-size: 0.65rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            color: #94a3b8;
            margin: 15px 10px 8px;
        }

        .search-result-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            border-radius: 12px;
            text-decoration: none;
            color: inherit;
            transition: all 0.2s ease;
        }

        .search-result-item:hover {
            background: rgba(16, 185, 129, 0.05);
            transform: translateX(3px);
        }

        .search-result-icon {
            width: 36px;
            height: 36px;
            background: #f1f5f9;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #64748b;
            font-size: 1rem;
        }

        .search-result-item:hover .search-result-icon {
            background: var(--emerald-mid);
            color: white;
        }

        .res-title {
            display: block;
            font-weight: 800;
            font-size: 0.9rem;
            color: #1e293b;
        }

        .res-subtitle {
            display: block;
            font-size: 0.7rem;
            font-weight: 600;
            color: #94a3b8;
        }

        /* Compact Luxury Stats Components */
        .stat-badge {
            padding: 22px;
            border-radius: 22px;
            color: white;
            position: relative;
            overflow: hidden;
            border: none;
            transition: var(--transition);
            box-shadow: 0 10px 25px -5px rgba(0,0,0,0.08);
            min-height: 125px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .stat-badge:hover {
            transform: translateY(-4px);
            box-shadow: 0 15px 35px -8px rgba(0,0,0,0.12);
        }

        .stat-badge i {
            position: absolute;
            right: 12px;
            bottom: 5px;
            font-size: 3.2rem;
            opacity: 0.2;
            transform: rotate(-5deg);
            transition: var(--transition);
        }

        .stat-badge:hover i {
            transform: rotate(0deg) scale(1.05);
            opacity: 0.35;
        }

        .card-exclusive {
            border-radius: 28px;
            border: 1px solid rgba(255, 255, 255, 1);
            box-shadow: 
                0 4px 6px -1px rgba(0, 0, 0, 0.05), 
                0 10px 40px -5px rgba(0, 0, 0, 0.04),
                0 20px 50px -10px rgba(0, 0, 0, 0.03);
            transition: all 0.5s cubic-bezier(0.19, 1, 0.22, 1);
            background: #ffffff;
            overflow: hidden;
        }

        .card-exclusive:hover {
            box-shadow: 0 40px 80px -15px rgba(15, 23, 42, 0.12);
            transform: translateY(-5px);
        }

        .table-custom {
            border-collapse: separate;
            border-spacing: 0 10px;
            margin-top: -10px;
        }

        .table-custom thead th {
            border: none;
            padding-bottom: 20px;
            opacity: 0.6;
        }

        .table-custom tbody tr {
            background: #ffffff;
            transition: all 0.4s ease;
            box-shadow: 0 2px 8px rgba(0,0,0,0.02);
        }

        .table-custom tbody tr td {
            padding: 18px 20px;
            border-top: 1px solid #f8fafc;
            border-bottom: 1px solid #f8fafc;
        }

        .table-custom tbody tr td:first-child {
            border-left: 1px solid #f8fafc;
            border-radius: 16px 0 0 16px;
        }

        .table-custom tbody tr td:last-child {
            border-right: 1px solid #f8fafc;
            border-radius: 0 16px 16px 0;
        }

        .table-custom tbody tr:hover {
            transform: scale(1.005) translateY(-2px);
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.06);
            border-color: rgba(16, 185, 129, 0.1);
        }

        .table-custom tbody tr:hover td {
            background: #fdfdfd;
            border-color: rgba(16, 185, 129, 0.1);
        }

        /* Fixed Height Table Container */
        .table-scroll-container {
            max-height: 480px;
            overflow-y: auto;
            padding: 5px 10px 15px 5px;
            margin-right: -10px;
        }

        .table-scroll-container::-webkit-scrollbar {
            width: 5px;
        }

        .table-scroll-container::-webkit-scrollbar-track {
            background: transparent;
        }

        .table-scroll-container::-webkit-scrollbar-thumb {
            background: rgba(16, 185, 129, 0.15);
            border-radius: 10px;
        }

        .table-scroll-container::-webkit-scrollbar-thumb:hover {
            background: rgba(16, 185, 129, 0.3);
        }

        .btn-action {
            padding: 14px 28px;
            border-radius: 20px;
            font-weight: 800;
            letter-spacing: 0.5px;
            transition: var(--transition);
        }

        .btn-action:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 25px rgba(0,0,0,0.1);
        }

        @media (max-width: 1200px) {
            .sidebar {
                position: fixed;
                left: -100%;
                top: 0;
                height: 100vh;
                background-color: var(--emerald-mid);
                box-shadow: 15px 0 50px rgba(0,0,0,0.2);
            }
            .sidebar.active {
                left: 0;
            }
            .main-wrapper-modular {
                border-radius: 0;
            }
            .content-header-premium {
                padding: 0 25px;
            }
            .scroll-content-area {
                padding: 25px;
            }
        }
        /* Search Active State - Clean Header */
        body.global-search-active .header-left-box {
            opacity: 0;
            width: 0;
            overflow: hidden;
            pointer-events: none;
            transition: all 0.3s ease;
        }

        body.global-search-active .search-pill-container {
            width: 600px;
            max-width: 80vw;
        }

    </style>
</head>
<body class="<?= ($_COOKIE['sidebar_state'] ?? '') === 'collapsed' ? 'sidebar-toggled' : '' ?>">
    <?php 
    // Include the modular sidebar
    require_once $ROOT . '/modules/admin/sidebar.php'; 
    ?>

    <!-- Main Wrapper Start -->
    <div class="main-wrapper-modular">
        <!-- Content Header / Top Bar -->
        <header class="content-header-premium">
            <div class="header-left-box">
                <button class="toggle-btn-modern" id="sidebarToggle" title="Toggle Menu">
                    <i class="bi bi-list"></i>
                </button>
                <div class="d-none d-lg-block">
                    <?php 
                        // Jika tidak didefinisikan di halaman, tampilkan Dashboard sebagai base
                        $breadcrumbs = $breadcrumbs ?? [ "Dashboard" => null ];
                        echo renderBreadcrumb($breadcrumbs);
                    ?>
                    <h4 class="fw-900 mb-0 mt-1 text-slate-800" style="font-size: 1.35rem; letter-spacing: -0.5px;"><?= htmlspecialchars($page_title) ?></h4>
                </div>
            </div>

            <div class="header-right-box">
                <!-- Inline Command Search -->
                <div class="search-pill-container collapsed d-none d-xl-block">
                    <div class="search-input-group">
                        <input type="text" id="globalSearchInput" class="search-input-inline" placeholder="Cari Petugas, Poli, atau Obat..." autocomplete="off">
                        <i class="bi bi-search"></i>
                    </div>
                    <!-- Dropdown Results -->
                    <div class="search-dropdown-results" id="searchResults">
                        <div class="text-center py-4 opacity-40">
                            <i class="bi bi-lightning-charge-fill fs-3 mb-2"></i>
                            <p class="small fw-800 mb-0">Deep Search Center</p>
                        </div>
                    </div>
                </div>
                <!-- Zen Time Widget -->
                <div class="time-pill-premium d-none d-md-flex">
                    <div id="digitalClock"><?= date('H:i:s') ?></div>
                    <div id="digitalDate"><?= date('l, d F Y') ?></div>
                </div>

                <div class="dropdown">
                    <div class="user-block-premium dropdown-toggle" id="profileDropdown" data-bs-toggle="dropdown" aria-expanded="false" style="cursor: pointer;">
                        <div class="avatar-box">
                            <i class="bi bi-person-fill"></i>
                        </div>
                        <div class="user-info-text d-none d-sm-block">
                            <span class="user-name"><?= htmlspecialchars($nama_user) ?></span>
                            <span class="user-role">System Admin</span>
                        </div>
                        <div class="ms-2 ps-2 border-start d-none d-sm-flex align-items-center" style="border-color: #f1f5f9 !important;">
                            <i class="bi bi-chevron-down text-slate-400" style="font-size: 0.8rem;"></i>
                        </div>
                    </div>
                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2" aria-labelledby="profileDropdown" style="border-radius: 20px; min-width: 200px; margin-top: 15px !important;">
                        <li>
                            <h6 class="dropdown-header fw-800 text-slate-400 small text-uppercase" style="letter-spacing: 1px;">Opsi Akun</h6>
                        </li>
                        <li>
                            <a class="dropdown-item rounded-3 py-2 px-3 fw-700 text-slate-700 transition-all" href="<?= BASE_URL ?>/modules/admin/settings.php">
                                <i class="bi bi-gear-fill me-2 text-emerald-500"></i> Setelan Sistem
                            </a>
                        </li>
                        <li><hr class="dropdown-divider opacity-10"></li>
                        <li>
                            <a class="dropdown-item rounded-3 py-2 px-3 fw-800 text-danger transition-all" href="<?= BASE_URL ?>/logout.php">
                                <i class="bi bi-box-arrow-right me-2"></i> Keluar (Logout)
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <!-- Main Scrollable Content Area -->
        <main class="scroll-content-area">

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle Search Bar Expand/Collapse
            const searchContainer = document.querySelector('.search-pill-container');
            const searchIcon = document.querySelector('.search-input-group i');
            const searchInput = document.getElementById('globalSearchInput');
            const resArea = document.getElementById('searchResults');

            if (!searchIcon) return;

            // Toggle expand/collapse on icon click
            searchIcon.addEventListener('click', function(e) {
                e.stopPropagation();
                if (searchContainer.classList.contains('collapsed')) {
                    // Expand
                    searchContainer.classList.remove('collapsed');
                    document.body.classList.add('global-search-active');
                    setTimeout(() => {
                        searchInput.focus();
                    }, 400);
                } else {
                    // Collapse
                    searchContainer.classList.add('collapsed');
                    document.body.classList.remove('global-search-active');
                    searchInput.blur();
                    resArea.classList.remove('active');
                }
            });
            // Shortcut keyboard '/' fokus ke inline search
            document.addEventListener('keydown', (e) => {
                if (e.key === '/' && !['INPUT', 'TEXTAREA'].includes(document.activeElement.tagName)) {
                    e.preventDefault();
                    if (searchContainer.classList.contains('collapsed')) {
                        searchContainer.classList.remove('collapsed');
                        document.body.classList.add('global-search-active');
                    }
                    setTimeout(() => {
                        searchInput.focus();
                    }, 400);
                }
                if (e.key === 'Escape') {
                    resArea.classList.remove('active');
                    searchInput.blur();
                    resArea.classList.remove('active');
                    searchInput.blur();
                    searchContainer.classList.add('collapsed');
                    document.body.classList.remove('global-search-active');
                }
            });
        });

        // Search Logic Inline
        let searchTimeout;
        const searchInput = document.getElementById('globalSearchInput');
        const resArea = document.getElementById('searchResults');

        searchInput.addEventListener('input', function(e) {
            const q = e.target.value;

            if (q.length < 2) {
                resArea.classList.remove('active');
                return;
            }

            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(async () => {
                resArea.classList.add('active');
                resArea.innerHTML = '<div class="text-center py-4"><div class="spinner-border spinner-border-sm text-emerald-500" role="status"></div></div>';
                
                try {
                    const response = await fetch(`<?= BASE_URL ?>/app/ajax/global_search.php?q=${encodeURIComponent(q)}`);
                    const results = await response.json();
                    
                    if (results.length === 0) {
                        resArea.innerHTML = '<div class="text-center py-4 opacity-50 small fw-bold">Tidak ditemukan.</div>';
                        return;
                    }

                    const grouped = results.reduce((acc, curr) => {
                        if (!acc[curr.category]) acc[curr.category] = [];
                        acc[curr.category].push(curr);
                        return acc;
                    }, {});

                    let html = '';
                    for (const cat in grouped) {
                        html += `<div class="search-category-title">${cat}</div>`;
                        grouped[cat].forEach(item => {
                            html += `
                                <a href="${item.url}" class="search-result-item">
                                    <div class="search-result-icon">
                                        <i class="bi ${item.icon}"></i>
                                    </div>
                                    <div class="search-result-info">
                                        <span class="res-title">${item.title}</span>
                                        <span class="res-subtitle">${item.subtitle}</span>
                                    </div>
                                </a>`;
                        });
                    }
                    resArea.innerHTML = html;
                } catch (error) {
                    resArea.innerHTML = '<div class="text-center py-3 text-danger small">Error sistem.</div>';
                }
            }, 300);
        });

        // Close dropdown when click outside
        document.addEventListener('click', (e) => {
            if (!searchContainer.contains(e.target)) {
                resArea.classList.remove('active');
                // Auto-collapse if search is empty
                if (!searchInput.value) {
                    searchContainer.classList.add('collapsed');
                    document.body.classList.remove('global-search-active');
                }
            }
        });

        // Show dropdown again on focus if has value
        searchInput.addEventListener('focus', function() {
            if (this.value.length >= 2) resArea.classList.add('active');
        });
    </script>

