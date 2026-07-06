<?php
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

$id = intval($_GET['id'] ?? 0);

if ($id <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'ID kunjungan tidak valid'
    ]);
    exit;
}

    $sql = "
    SELECT
        k.nomor_antrian,
        k.tgl_kunjungan,
        p.nama,
        p.no_rm,
        pl.nama_poli
    FROM kunjungan k
    JOIN pasien p ON p.id = k.pasien_id
    JOIN poli pl ON pl.id = k.poli_id
    WHERE k.id = ?
    LIMIT 1
";


$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);

if ($row = mysqli_fetch_assoc($result)) {
    echo json_encode([
        'success' => true,
        'data' => [
            'nomor_antrian' => $row['nomor_antrian'],
            'nama_pasien' => $row['nama'],
            'no_rm'         => $row['no_rm'],
            'poli'          => $row['nama_poli'],
            'tanggal'       => date('d/m/Y', strtotime($row['tgl_kunjungan'])),
            'waktu'         => date('H:i', strtotime($row['tgl_kunjungan']))
        ]
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Data struk tidak ditemukan'
    ]);
}

