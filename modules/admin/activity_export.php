<?php
session_start();
require_once dirname(__DIR__, 2) . '/app/config/database.php';
require_once dirname(__DIR__, 2) . '/app/helpers/auth.php';

requireRole(1);

// Filter Params from Activity Log page
$filter_user = $_GET['user'] ?? '';
$filter_date_start = $_GET['start'] ?? date('Y-m-d');
$filter_date_end = $_GET['end'] ?? date('Y-m-d');

// Headers for SOP-Compliant Excel Download
$filename = "Audit_Trail_SIMPUS_SEKBAN_" . date('Y-m-d_His') . ".xls";
header("Content-Type: application/vnd.ms-excel");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

// Base Query
$sql = "SELECT * FROM activity_logs WHERE DATE(created_at) BETWEEN ? AND ?";
$params = [$filter_date_start, $filter_date_end];
$types = "ss";

if (!empty($filter_user)) {
    $sql .= " AND (user_name LIKE ? OR action LIKE ?)";
    $params[] = "%$filter_user%";
    $params[] = "%$filter_user%";
    $types .= "ss";
}

$sql .= " ORDER BY created_at DESC";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html>
<head>
    <style>
        .sop-header { text-align: center; font-family: Arial, sans-serif; margin-bottom: 20px; }
        .sop-table { border-collapse: collapse; width: 100%; font-family: Arial, sans-serif; font-size: 11px; }
        .sop-table th { background-color: #0d9488; color: white; border: 1px solid #444; padding: 10px; text-transform: uppercase; }
        .sop-table td { border: 1px solid #444; padding: 8px; vertical-align: top; }
        .text-center { text-align: center; }
        .bg-gray { background-color: #f8fafc; }
    </style>
</head>
<body>
    <div class="sop-header">
        <h2>LOG AKTIVITAS SISTEM (AUDIT TRAIL)</h2>
        <h3>PUSKESMAS SEKBAN - DIGITAL HEALTH SOLUTION</h3>
        <p>Periode: <?= date('d/m/Y', strtotime($filter_date_start)) ?> s/d <?= date('d/m/Y', strtotime($filter_date_end)) ?></p>
        <hr>
    </div>

    <table class="sop-table">
        <thead>
            <tr>
                <th width="5%">NO</th>
                <th width="15%">WAKTU (WITA/WIT)</th>
                <th width="15%">PETUGAS / USER</th>
                <th width="15%">AKSI / MODUL</th>
                <th width="40%">DETAIL AKTIVITAS</th>
                <th width="10%">ALAMAT IP</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $no = 1;
            while($d = mysqli_fetch_assoc($result)): 
                $bg = ($no % 2 == 0) ? 'bg-gray' : '';
            ?>
            <tr class="<?= $bg ?>">
                <td class="text-center"><?= $no++ ?></td>
                <td class="text-center"><?= date('d/m/Y H:i:s', strtotime($d['created_at'])) ?></td>
                <td><strong><?= htmlspecialchars($d['user_name']) ?></strong></td>
                <td><span style="color:#0d9488; font-weight:bold;"><?= htmlspecialchars($d['action']) ?></span></td>
                <td><?= htmlspecialchars($d['details']) ?></td>
                <td class="text-center"><?= htmlspecialchars($d['ip_address']) ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <div style="margin-top: 30px;">
        <p style="font-size: 10px; color: #666;">Dicetak otomatis oleh Sistem SIMPUS SEKBAN pada: <?= date('d/m/Y H:i:s') ?></p>
        <p style="font-size: 10px; color: #666;">Dokumen ini merupakan catatan autentik aktivitas sistem dan tidak untuk disebarluaskan secara ilegal.</p>
    </div>
</body>
</html>
