<?php
session_start();
require_once dirname(__DIR__, 2) . '/app/config/database.php';
require_once dirname(__DIR__, 2) . '/app/helpers/auth.php';

requireRole(1);

/**
 * SIMPUS SEKBAN - One Click Database Backup Utility
 * This script exports the entire database structure and data.
 */

try {
    // 1. Get all tables
    $tables = [];
    $result = mysqli_query($koneksi, "SHOW TABLES");
    while ($row = mysqli_fetch_row($result)) {
        $tables[] = $row[0];
    }

    $sql_dump = "-- SIMPUS SEKBAN DATABASE BACKUP\n";
    $sql_dump .= "-- Generated: " . date('Y-m-d H:i:s') . "\n";
    $sql_dump .= "-- --------------------------------------------------\n\n";
    $sql_dump .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
    $sql_dump .= "SET AUTOCOMMIT = 0;\n";
    $sql_dump .= "START TRANSACTION;\n";
    $sql_dump .= "SET time_zone = \"+00:00\";\n\n";

    foreach ($tables as $table) {
        // Drop table if exists
        $sql_dump .= "DROP TABLE IF EXISTS `$table`;\n";
        
        // Table structure
        $res = mysqli_query($koneksi, "SHOW CREATE TABLE `$table`");
        $row = mysqli_fetch_row($res);
        $sql_dump .= $row[1] . ";\n\n";

        // Table data
        $res = mysqli_query($koneksi, "SELECT * FROM `$table`");
        while ($row = mysqli_fetch_assoc($res)) {
            $keys = array_keys($row);
            $values = array_values($row);
            
            $escaped_values = array_map(function($val) use ($koneksi) {
                if ($val === null) return "NULL";
                return "'" . mysqli_real_escape_string($koneksi, $val) . "'";
            }, $values);
            
            $sql_dump .= "INSERT INTO `$table` (`" . implode("`, `", $keys) . "`) VALUES (" . implode(", ", $escaped_values) . ");\n";
        }
        $sql_dump .= "\n\n";
    }

    $sql_dump .= "COMMIT;\n";

    // Set Headers for Download
    $filename = "BACKUP_SIMPUS_SEKBAN_" . date('Y-m-d_His') . ".sql";
    header("Content-Type: application/octet-stream");
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo $sql_dump;
    exit;

} catch (Exception $e) {
    die("Error during backup: " . $e->getMessage());
}
