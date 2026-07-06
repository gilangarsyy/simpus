<?php
session_start();
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

/*
|--------------------------------------------------------------------------
| CHECK UPDATE - MULTI ROLE (READ ONLY)
|--------------------------------------------------------------------------
| Dipakai oleh:
| - Loket
| - Poli
| - Display Antrian
| Aman: SELECT ONLY
|--------------------------------------------------------------------------
*/

// ===============================
// VALIDASI LOGIN
// ===============================
if (!isset($_SESSION['role_id'])) {
    echo json_encode([
        'status' => 'unauthorized'
    ]);
    exit;
}

$role_id = (int) $_SESSION['role_id'];
$poli_id = (int) ($_SESSION['poli_id'] ?? 0);

$mode = $_GET['mode'] ?? '';

// ===============================
// MODE: POLI
// ===============================
if ($mode === 'poli' && $role_id === 3 && $poli_id > 0) {

    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT 
            k.id,
            k.nomor_antrian,
            k.status,
            p.nama AS nama_pasien,
            p.no_rm
         FROM kunjungan k
         JOIN pasien p ON k.pasien_id = p.id
         WHERE k.poli_id = ?
           AND k.status IN ('antri','periksa')
         ORDER BY 
           CASE WHEN k.status = 'periksa' THEN 1 ELSE 2 END,
           k.id ASC
         LIMIT 1"
    );

    mysqli_stmt_bind_param($stmt, "i", $poli_id);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $data = mysqli_fetch_assoc($res);

    echo json_encode([
        'mode'  => 'poli',
        'found' => $data ? true : false,
        'data'  => $data
    ]);
    exit;
}

// ===============================
// MODE: LOKET
// ===============================
if ($mode === 'loket' && $role_id === 2) {

    $today = date('Y-m-d');

    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT 
            k.id,
            k.nomor_antrian,
            k.status,
            pol.nama_poli,
            pol.kode_antrian
         FROM kunjungan k
         JOIN poli pol ON k.poli_id = pol.id
         WHERE DATE(k.tgl_kunjungan) = ?
           AND k.status IN ('antri','periksa')
         ORDER BY 
           pol.id ASC,
           CASE WHEN k.status = 'periksa' THEN 1 ELSE 2 END,
           k.id ASC"
    );

    mysqli_stmt_bind_param($stmt, "s", $today);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);

    $rows = [];
    while ($r = mysqli_fetch_assoc($res)) {
        $rows[] = $r;
    }

    echo json_encode([
        'mode'  => 'loket',
        'count' => count($rows),
        'data'  => $rows
    ]);
    exit;
}

// ===============================
// MODE: DISPLAY (OPSIONAL)
// ===============================
if ($mode === 'display') {

    $today = date('Y-m-d');

    $q = mysqli_query(
        $koneksi,
        "SELECT 
            pol.nama_poli,
            k.nomor_antrian,
            k.status
         FROM kunjungan k
         JOIN poli pol ON k.poli_id = pol.id
         WHERE DATE(k.tgl_kunjungan) = '$today'
           AND k.status IN ('antri','periksa')
         ORDER BY pol.id, k.id ASC"
    );

    $rows = [];
    while ($r = mysqli_fetch_assoc($q)) {
        $rows[] = $r;
    }

    echo json_encode([
        'mode' => 'display',
        'data' => $rows
    ]);
    exit;
}

// ===============================
// DEFAULT
// ===============================
echo json_encode([
    'status' => 'invalid_request'
]);

