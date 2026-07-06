<?php
/**
 * Modular Sidebar Component
 * Integrated with Exclusive Cutout Design
 */
$sidebar_logo = BASE_URL . "/public/images/logo.png";
?>
<!-- Sidebar -->
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-logo">
            <img src="<?= BASE_URL ?>/public/images/logo.png" alt="Logo" style="width: 85%; height: 85%; object-fit: contain;">
        </div>
        <div class="brand-text-exclusive">
            <h5>SIMPUS SEKBAN</h5>
            <small>Executive Suite</small>
        </div>
    </div>

    <ul class="nav-menu-modular">
        <li class="<?= $active_menu == 'dashboard' ? 'active' : '' ?>">
            <a href="<?= BASE_URL ?>/modules/admin/index.php" class="nav-link-modular <?= $active_menu == 'dashboard' ? 'active' : '' ?>">
                <i class="bi bi-grid-1x2-fill"></i>
                <span class="menu-text">Dashboards</span>
            </a>
        </li>
        <li class="<?= $active_menu == 'petugas' ? 'active' : '' ?>">
            <a href="<?= BASE_URL ?>/modules/admin/user_manage.php" class="nav-link-modular <?= $active_menu == 'petugas' ? 'active' : '' ?>">
                <i class="bi bi-shield-lock-fill"></i>
                <span class="menu-text">Petugas & Akses</span>
            </a>
        </li>
        <li class="<?= $active_menu == 'poli' ? 'active' : '' ?>">
            <a href="<?= BASE_URL ?>/modules/admin/poli_manage.php" class="nav-link-modular <?= $active_menu == 'poli' ? 'active' : '' ?>">
                <i class="bi bi-hospital-fill"></i>
                <span class="menu-text">Unit Layanan</span>
            </a>
        </li>
        <li class="<?= $active_menu == 'tarif' ? 'active' : '' ?>">
            <a href="<?= BASE_URL ?>/modules/admin/tarif_manage.php" class="nav-link-modular <?= $active_menu == 'tarif' ? 'active' : '' ?>">
                <i class="bi bi-cash-stack"></i>
                <span class="menu-text">Master Tarif</span>
            </a>
        </li>
        <li class="<?= $active_menu == 'laporan' ? 'active' : '' ?>">
            <a href="<?= BASE_URL ?>/modules/admin/laporan_index.php" class="nav-link-modular <?= $active_menu == 'laporan' ? 'active' : '' ?>">
                <i class="bi bi-file-earmark-bar-graph-fill"></i>
                <span class="menu-text">Pelaporan SP2TP</span>
            </a>
        </li>
        <li class="<?= $active_menu == 'audit' ? 'active' : '' ?>">
            <a href="<?= BASE_URL ?>/modules/admin/activity_log.php" class="nav-link-modular <?= $active_menu == 'audit' ? 'active' : '' ?>">
                <i class="bi bi-eye-fill"></i>
                <span class="menu-text">Audit Trail</span>
            </a>
        </li>
        <li class="<?= $active_menu == 'settings' ? 'active' : '' ?>">
            <a href="<?= BASE_URL ?>/modules/admin/settings.php" class="nav-link-modular <?= $active_menu == 'settings' ? 'active' : '' ?>">
                <i class="bi bi-gear-wide-connected"></i>
                <span class="menu-text">Setelan Sistem</span>
            </a>
        </li>
    </ul>

    <div class="sidebar-footer p-4">
        <a href="<?= BASE_URL ?>/logout.php" class="btn btn-emerald-soft w-100 rounded-pill py-3 fw-800 text-white d-flex align-items-center justify-content-center gap-2" style="background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.1);">
            <i class="bi bi-power"></i>
            <span class="menu-text">Log Out</span>
        </a>
    </div>
</aside>



