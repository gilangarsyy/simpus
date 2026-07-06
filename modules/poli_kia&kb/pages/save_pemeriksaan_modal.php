<?php
session_start();

$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(3);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Metode tidak diizinkan.'
    ]);
    exit;
}

$poli_id = (int)($_SESSION['poli_id'] ?? 0);
if ($poli_id !== 3) {
    echo json_encode([
        'success' => false,
        'message' => 'Akses ditolak.'
    ]);
    exit;
}

$kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
$hasil = trim($_POST['hasil_pemeriksaan'] ?? '');
$diagnosa = trim($_POST['diagnosa'] ?? '');
$tindakan = trim($_POST['tindakan'] ?? '');
$resep = trim($_POST['resep'] ?? '');
$rujukan = trim($_POST['rujukan'] ?? '');

if (!$kunjungan_id) {
    echo json_encode([
        'success' => false,
        'message' => 'Kunjungan tidak valid.'
    ]);
    exit;
}

if ($hasil === '' && $diagnosa === '' && $tindakan === '' && $resep === '' && $rujukan === '') {
    echo json_encode([
        'success' => false,
        'message' => 'Minimal isi salah satu field pemeriksaan.'
    ]);
    exit;
}

$table_name = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';
$has_table = false;
$stmt = mysqli_prepare(
    $koneksi,
    "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "s", $table_name);
    mysqli_stmt_execute($stmt);
    $has_table = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
    mysqli_stmt_close($stmt);
}

if (!$has_table) {
    echo json_encode([
        'success' => false,
        'message' => 'Tabel rekam_medis belum tersedia.'
    ]);
    exit;
}

$stmt = mysqli_prepare($koneksi, "
    SELECT id, pasien_id
    FROM kunjungan
    WHERE id = ?
      AND poli_id = ?
      AND DATE(tgl_kunjungan) = CURDATE()
      AND status IN ('antri', 'dipanggil', 'periksa')
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
mysqli_stmt_execute($stmt);
$kunjungan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$kunjungan) {
    echo json_encode([
        'success' => false,
        'message' => 'Kunjungan tidak ditemukan atau bukan antrian aktif.'
    ]);
    exit;
}

$stmt = mysqli_prepare($koneksi, "
    SELECT id
    FROM $table_name
    WHERE kunjungan_id = ?
      AND poli_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
mysqli_stmt_execute($stmt);
$existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if ($existing) {
    $stmt = mysqli_prepare($koneksi, "
        UPDATE $table_name
        SET hasil_pemeriksaan = ?,
            diagnosa = ?,
            tindakan = ?,
            resep = ?,
            rujukan = ?,
            updated_at = NOW()
        WHERE kunjungan_id = ?
          AND poli_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param(
        $stmt,
        "sssssii",
        $hasil,
        $diagnosa,
        $tindakan,
        $resep,
        $rujukan,
        $kunjungan_id,
        $poli_id
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
} else {
    $stmt = mysqli_prepare($koneksi, "
        INSERT INTO $table_name
            (kunjungan_id, pasien_id, poli_id, hasil_pemeriksaan, diagnosa, tindakan, resep, rujukan, created_at)
        VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    mysqli_stmt_bind_param(
        $stmt,
        "iiisssss",
        $kunjungan_id,
        $kunjungan['pasien_id'],
        $poli_id,
        $hasil,
        $diagnosa,
        $tindakan,
        $resep,
        $rujukan
    );
    $ok = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

if (!$ok) {
    echo json_encode([
        'success' => false,
        'message' => 'Gagal menyimpan pemeriksaan.'
    ]);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'Pemeriksaan tersimpan.'
]);





