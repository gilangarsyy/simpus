<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function requireLogin()
{
    if (!isset($_SESSION['user_id'])) {
        require_once dirname(__DIR__) . '/config/database.php';
        header("Location: " . BASE_URL . "/login.php");
        exit;
    }
}

function requireRole($role)
{
    requireLogin();

    if (!isset($_SESSION['role_id']) || $_SESSION['role_id'] != $role) {
        http_response_code(403);
        echo "<h3 style='padding:40px'>Akses ditolak</h3>";
        exit;
    }
}

