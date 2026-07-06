<?php
session_start();
// Log Activity before destroy
require_once __DIR__ . '/app/helpers/log.php';
if(isset($_SESSION['user_id'])) {
   logActivity('LOGOUT', "User {$_SESSION['nama']} logged out");
}

session_unset();
session_destroy();

// Include config for BASE_URL
require_once __DIR__ . '/app/config/database.php';

header("Location: " . BASE_URL . "/login.php");
exit;


