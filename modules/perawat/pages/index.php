<?php
session_start();

$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/helpers/auth.php';

requireRole(6);

header('Location: perawat_dashboard.php');
exit;



