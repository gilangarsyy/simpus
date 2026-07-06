<?php
session_start();

$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(6);

$kunjungan_id = (int)($_GET['id'] ?? 0);
if (!$kunjungan_id) {
    http_response_code(400);
    echo 'ID kunjungan tidak valid.';
    exit;
}

$stmt = mysqli_prepare($koneksi, "
    SELECT
        k.id,
        k.tgl_kunjungan,
        k.screened_at,
        k.keluhan,
        k.jenis_pembayaran,
        k.suhu,
        k.tekanan_sistol,
        k.tekanan_diastol,
        k.nadi,
        k.pernapasan,
        k.berat_badan,
        k.tinggi_badan,
        k.spo2,
        k.status_kehamilan,
        k.hasil_skrining,
        p.nama AS nama_pasien,
        p.no_rm,
        p.tgl_lahir,
        p.jk,
        pol.nama_poli
    FROM kunjungan k
    JOIN pasien p ON p.id = k.pasien_id
    LEFT JOIN poli pol ON pol.id = k.poli_id
    WHERE k.id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, 'i', $kunjungan_id);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    http_response_code(404);
    echo 'Data skrining tidak ditemukan.';
    exit;
}

$puskesmas = [];
$puskesmas_check = mysqli_query($koneksi, "SHOW TABLES LIKE 'puskesmas'");
if ($puskesmas_check && mysqli_num_rows($puskesmas_check) > 0) {
    $stmt = mysqli_prepare($koneksi, "SELECT * FROM puskesmas ORDER BY id ASC LIMIT 1");
    if ($stmt) {
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        if ($row) {
            $puskesmas = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

function format_text(?string $value): string
{
    $value = trim((string)$value);
    return $value !== '' ? $value : '-';
}

$tanggal = $data['screened_at'] ?? $data['tgl_kunjungan'] ?? '';
$tanggal = $tanggal !== '' ? date('d/m/Y H:i', strtotime($tanggal)) : '-';
$jk = ($data['jk'] ?? '') === 'L' ? 'Laki-laki' : (($data['jk'] ?? '') === 'P' ? 'Perempuan' : '-');
$td = ($data['tekanan_sistol'] ?? '') !== '' && ($data['tekanan_diastol'] ?? '') !== ''
    ? $data['tekanan_sistol'] . '/' . $data['tekanan_diastol']
    : '-';
$auto_print = ($_GET['print'] ?? '') === '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Cetak Skrining</title>
    <style>
        body { font-family: "Times New Roman", serif; color: #111827; margin: 24px; }
        .header { text-align: center; margin-bottom: 12px; display: grid; grid-template-columns: 90px 1fr 90px; align-items: center; column-gap: 12px; }
        .logo { width: 70px; height: 70px; object-fit: contain; }
        .header-center { text-align: center; }
        .title { font-size: 18px; font-weight: bold; margin: 2px 0; text-transform: uppercase; }
        .subtitle { font-size: 12px; color: #374151; }
        .divider { border-top: 2px solid #111827; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 6px 8px; font-size: 12px; vertical-align: top; }
        .section-title { margin-top: 14px; font-weight: bold; font-size: 13px; text-transform: uppercase; }
        .box { border: 1px solid #111827; padding: 8px; margin-top: 6px; }
        .sign-row { margin-top: 100px; display: flex; justify-content: space-between; }
        .sign-box { width: 45%; text-align: center; font-size: 12px; }
        .sign-line { margin-top: 58px; border-top: 1px solid #000000; width: 40%;  margin-left: auto; margin-right: auto; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="header">
        <div>
            <img class="logo" src="<?= BASE_URL ?>/public/images/logo.png" alt="Logo Puskesmas">
        </div>
        <div class="header-center">
            <div class="gov-name" style="font-size: 11px; font-weight: bold; text-transform: uppercase;">PEMERINTAH <?= strtoupper($puskesmas['kabupaten'] ?? '') ?></div>
            <div class="dept-name" style="font-size: 11px; font-weight: bold; text-transform: uppercase;">DINAS KESEHATAN</div>
            <div class="title" style="margin-top: 5px;"><?= strtoupper($puskesmas['nama_puskesmas'] ?? 'PUSKESMAS SEKBAN') ?></div>
            <div class="subtitle" style="font-size: 10px; margin-top: 3px;"><?= $puskesmas['alamat'] ?? '' ?></div>
            <div class="subtitle" style="font-size: 10px;">Email: <?= $puskesmas['email'] ?? '' ?> | Telp: <?= $puskesmas['telepon'] ?? '' ?></div>
            <div class="title" style="font-size: 14px; margin-top: 10px; text-decoration: underline;">FORMULIR SKRINING PASIEN</div>
        </div>
        <div>
            <img class="logo" src="<?= BASE_URL ?>/public/images/fakfak.png" alt="Logo Kabupaten">
        </div>
    </div>
    <div class="divider"></div>

    <div class="section-title">Identitas</div>
    <div class="box">
        <table>
            <tr><th style="width: 25%;">Nama Pasien</th><td><?= htmlspecialchars($data['nama_pasien'] ?? '-') ?></td></tr>
            <tr><th>No. RM</th><td><?= htmlspecialchars($data['no_rm'] ?? '-') ?></td></tr>
            <tr><th>Jenis Kelamin</th><td><?= htmlspecialchars($jk) ?></td></tr>
            <tr><th>Waktu Skrining</th><td><?= htmlspecialchars($tanggal) ?></td></tr>
            <tr><th>Pembayaran</th><td><?= htmlspecialchars(strtoupper($data['jenis_pembayaran'] ?? '-')) ?></td></tr>
        </table>
    </div>

    <div class="section-title">Keluhan</div>
    <div class="box"><?= htmlspecialchars(format_text($data['keluhan'] ?? '')) ?></div>

    <div class="section-title">Hasil Skrining</div>
    <div class="box">
        <table>
            <tr><th style="width: 25%;">Hasil</th><td><?= htmlspecialchars(format_text($data['hasil_skrining'] ?? '')) ?></td></tr>
            <tr><th>Poli Tujuan</th><td><?= htmlspecialchars(format_text($data['nama_poli'] ?? '')) ?></td></tr>
        </table>
    </div>

    <div class="section-title">Vital Sign</div>
    <div class="box">
        <table>
            <tr><th style="width: 25%;">Suhu</th><td><?= htmlspecialchars(format_text($data['suhu'] ?? '')) ?></td></tr>
            <tr><th>Tekanan Darah</th><td><?= htmlspecialchars($td) ?></td></tr>
            <tr><th>Nadi</th><td><?= htmlspecialchars(format_text($data['nadi'] ?? '')) ?></td></tr>
            <tr><th>Respirasi</th><td><?= htmlspecialchars(format_text($data['pernapasan'] ?? '')) ?></td></tr>
            <tr><th>Berat Badan</th><td><?= htmlspecialchars(format_text($data['berat_badan'] ?? '')) ?></td></tr>
            <tr><th>Tinggi Badan</th><td><?= htmlspecialchars(format_text($data['tinggi_badan'] ?? '')) ?></td></tr>
            <tr><th>SpO2</th><td><?= htmlspecialchars(format_text($data['spo2'] ?? '')) ?></td></tr>
            <tr><th>Status Kehamilan</th><td><?= htmlspecialchars(format_text($data['status_kehamilan'] ?? '')) ?></td></tr>
        </table>
    </div>

    <div class="sign-row">
        <div class="sign-box">
            Petugas Skrining<br>
            <div class="sign-line"></div>
        </div>
        <div class="sign-box">
            Pasien / Wali<br>
            <div class="sign-line"></div>
        </div>
    </div>

    <?php if (!$auto_print): ?>
    <div class="no-print" style="margin-top: 16px;">
        <button onclick="window.print()">Cetak / Simpan PDF</button>
    </div>
    <?php endif; ?>

    <?php if ($auto_print): ?>
    <script>
        window.addEventListener('load', function() {
            window.print();
        });
        window.addEventListener('afterprint', function() {
            if (window.parent && window.parent !== window) {
                window.parent.postMessage('close-skrining-pdf', '*');
            }
        });
    </script>
    <?php endif; ?>
</body>
</html>



