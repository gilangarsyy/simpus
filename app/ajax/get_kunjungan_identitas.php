<?php
header('Content-Type: application/json');

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/auth.php';

requireRole(6);

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'ID kunjungan tidak valid'
    ]);
    exit;
}

function column_exists(mysqli $koneksi, string $table, string $column): bool
{
    $sql = "
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ";
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'ss', $table, $column);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    $exists = mysqli_stmt_num_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    return $exists;
}

function hitung_umur(?string $tgl_lahir): string
{
    if (!$tgl_lahir || $tgl_lahir === '0000-00-00') {
        return '-';
    }
    try {
        $birth = new DateTime($tgl_lahir);
        $today = new DateTime();
        if ($birth > $today) {
            return '-';
        }
        $diff = $birth->diff($today);
        return $diff->y . ' th';
    } catch (Exception $e) {
        return '-';
    }
}

$sql = "
    SELECT
        k.id,
        k.tgl_kunjungan,
        k.jenis_pembayaran,
        k.keluhan,
        p.no_rm,
        p.nama AS nama_pasien,
        p.tgl_lahir,
        p.jk,
        pol.nama_poli AS poli_tujuan
    FROM kunjungan k
    JOIN pasien p ON p.id = k.pasien_id
    LEFT JOIN poli pol ON pol.id = k.poli_id
    WHERE k.id = ?
    LIMIT 1
";

$stmt = mysqli_prepare($koneksi, $sql);
if (!$stmt) {
    echo json_encode([
        'success' => false,
        'message' => 'Gagal mempersiapkan query.'
    ]);
    exit;
}

mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$row = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($stmt);

if (!$row) {
    echo json_encode([
        'success' => false,
        'message' => 'Data pasien tidak ditemukan.'
    ]);
    exit;
}

$waktu_pendaftaran = '-';
if (!empty($row['tgl_kunjungan'])) {
    $waktu_pendaftaran = date('d/m/Y H:i', strtotime($row['tgl_kunjungan']));
}

$jk_label = '-';
if (($row['jk'] ?? '') === 'L') {
    $jk_label = 'Laki-laki';
} elseif (($row['jk'] ?? '') === 'P') {
    $jk_label = 'Perempuan';
}

echo json_encode([
    'success' => true,
    'data' => [
        'no_rm' => $row['no_rm'] ?? '-',
        'nama_pasien' => $row['nama_pasien'] ?? '-',
        'umur' => hitung_umur($row['tgl_lahir'] ?? null),
        'jenis_kelamin' => $jk_label,
        'pembayaran' => strtoupper($row['jenis_pembayaran'] ?? '-'),
        'keluhan' => $row['keluhan'] ?? '-',
        'waktu_pendaftaran' => $waktu_pendaftaran
    ]
]);

