<?php
session_start();

$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(3);

$poli_id = (int)($_SESSION['poli_id'] ?? 0);
if ($poli_id !== 1) {
    http_response_code(403);
    echo 'Akses ditolak.';
    exit;
}

$rekam_id = (int)($_GET['id'] ?? 0);
if (!$rekam_id) {
    http_response_code(400);
    echo 'ID rekam medis tidak valid.';
    exit;
}

$rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';

// Ambil data rekam medis untuk kebutuhan cetak PDF.
$stmt = mysqli_prepare($koneksi, "
    SELECT
        rm.id,
        rm.hasil_pemeriksaan,
        rm.diagnosa,
        rm.tindakan,
        rm.resep,
        rm.rujukan,
        rm.created_at,
        rm.updated_at,
        k.nomor_antrian,
        k.tgl_kunjungan,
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
        p.nama AS nama_pasien,
        p.no_rm,
        pol.nama_poli
    FROM $rekam_table rm
    JOIN kunjungan k ON k.id = rm.kunjungan_id
    JOIN pasien p ON p.id = rm.pasien_id
    JOIN poli pol ON pol.id = k.poli_id
    WHERE rm.id = ?
      AND rm.poli_id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "ii", $rekam_id, $poli_id);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    http_response_code(404);
    echo 'Data rekam medis tidak ditemukan.';
    exit;
}

$puskesmas = [];
$stmt = mysqli_prepare($koneksi, "SELECT * FROM puskesmas ORDER BY id ASC LIMIT 1");
if ($stmt) {
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    if ($row) {
        $puskesmas = $row;
    }
    mysqli_stmt_close($stmt);
}

$autoload = $ROOT . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    http_response_code(500);
    echo 'Autoload vendor tidak ditemukan. Jalankan composer install.';
    exit;
}
require_once $autoload;

if (!class_exists(\Dompdf\Dompdf::class)) {
    http_response_code(500);
    echo 'Library PDF belum terpasang.';
    exit;
}

$format_date = function ($value) {
    if (!$value) {
        return '-';
    }
    $time = strtotime($value);
    if (!$time) {
        return $value;
    }
    return date('d/m/Y H:i', $time);
};

$format_number = function ($value, $decimals) {
    if ($value === null || $value === '') {
        return '-';
    }
    if (!is_numeric($value)) {
        return $value;
    }
    return number_format((float)$value, $decimals, ',', '.');
};

$escape = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};

$format_text = function ($value) use ($escape) {
    $text = trim((string)$value);
    if ($text === '') {
        return '-';
    }
    return nl2br($escape($text));
};

$clean_value = function ($value) {
    $text = trim((string)$value);
    if ($text === '' || $text === '-') {
        return '';
    }
    return $text;
};

$nama_puskesmas = $clean_value($puskesmas['nama_puskesmas'] ?? '') ?: 'Puskesmas';
$alamat = $clean_value($puskesmas['alamat'] ?? '');
$kecamatan = $clean_value($puskesmas['kecamatan'] ?? '');
$kabupaten = $clean_value($puskesmas['kabupaten'] ?? '');
$provinsi = $clean_value($puskesmas['provinsi'] ?? '');
$kode_pos = $clean_value($puskesmas['kode_pos'] ?? '');
$telepon = $clean_value($puskesmas['telepon'] ?? '');
$email = $clean_value($puskesmas['email'] ?? '');

$logo_path = $ROOT . '/public/images/logo.png';
$logo_data = '';
if (file_exists($logo_path)) {
    $image_data = file_get_contents($logo_path);
    if ($image_data !== false) {
        $logo_data = 'data:image/png;base64,' . base64_encode($image_data);
    }
}

$logo_kab_path = $ROOT . '/public/images/fakfak.png';
$logo_kab_data = '';
if (file_exists($logo_kab_path)) {
    $image_data = file_get_contents($logo_kab_path);
    if ($image_data !== false) {
        $logo_kab_data = 'data:image/png;base64,' . base64_encode($image_data);
    }
}

$identity_lines = [];
if ($alamat !== '') {
    $identity_lines[] = $escape($alamat);
}
$region = trim(implode(', ', array_filter([$kecamatan, $kabupaten, $provinsi])));
if ($region !== '') {
    $identity_lines[] = $escape($region);
}
$contact_parts = [];
if ($telepon !== '') {
    $contact_parts[] = 'Telp: ' . $escape($telepon);
}
if ($email !== '') {
    $contact_parts[] = 'Email: ' . $escape($email);
}
if ($kode_pos !== '') {
    $contact_parts[] = 'Kode Pos: ' . $escape($kode_pos);
}
if ($contact_parts) {
    $identity_lines[] = implode(' | ', $contact_parts);
}
$identity_html = $identity_lines ? implode('<br>', $identity_lines) : $escape('-');

$suhu = $format_number($data['suhu'] ?? null, 1);
$td = ($data['tekanan_sistol'] !== null && $data['tekanan_diastol'] !== null)
    ? ((int)$data['tekanan_sistol'] . '/' . (int)$data['tekanan_diastol'] . ' mmHg')
    : '-';
$nadi = $data['nadi'] ? ((int)$data['nadi'] . ' x/mnt') : '-';
$bb = $format_number($data['berat_badan'] ?? null, 1);
$tb = $format_number($data['tinggi_badan'] ?? null, 1);
$spo2 = $data['spo2'] ? ((int)$data['spo2'] . '%') : '-';
$status_kehamilan = trim((string)($data['status_kehamilan'] ?? ''));

$html = '
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            color: #1f2937;
            margin: 32px 36px;
        }
        .header {
            border-bottom: 2px solid #0f7a60;
            padding-bottom: 10px;
            margin-bottom: 16px;
        }
        .header h1 {
            margin: 0;
            font-size: 15px;
            letter-spacing: 0.5px;
        }
        .header .clinic-name {
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            margin-top: 2px;
        }
        .header .gov-name, .header .dept-name {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .header .clinic-meta {
            font-size: 9px;
            color: #4b5563;
            line-height: 1.4;
            margin-top: 4px;
        }
        .meta {
            margin-top: 2px;
            font-size: 10px;
            color: #6b7280;
        }
        .section {
            margin-top: 14px;
        }
        .section-title {
            font-size: 11.5px;
            font-weight: bold;
            color: #0f7a60;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 4px;
            margin-bottom: 6px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td, th {
            padding: 4px 6px;
            vertical-align: top;
        }
        th {
            width: 30%;
            text-align: left;
            font-weight: 600;
            color: #6b7280;
        }
        .field-text {
            margin-top: 4px;
            white-space: pre-line;
        }
        .sign {
            margin-top: 24px;
            text-align: right;
        }
        .sign .name {
            margin-top: 40px;
            font-weight: 600;
        }
        .header-grid {
            width: 100%;
            border-collapse: collapse;
        }
        .header-grid td {
            vertical-align: middle;
        }
        .logo-cell {
            width: 70px;
        }
        .logo {
            width: 60px;
            height: 60px;
            object-fit: contain;
        }
        .header-text {
            text-align: center;
        }
        .doc-title {
            margin-top: 6px;
        }
        .clinic-line {
            margin-top: 4px;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-grid">
            <tr>
                <td class="logo-cell">' . ($logo_data !== '' ? '<img src="' . $logo_data . '" class="logo" alt="Logo">' : '') . '</td>
                <td class="header-text">
                    <div class="gov-name">PEMERINTAH ' . $escape(strtoupper($kabupaten)) . '</div>
                    <div class="dept-name">DINAS KESEHATAN</div>
                    <div class="clinic-name">' . $escape(strtoupper($nama_puskesmas)) . '</div>
                    <div class="clinic-meta">' . $identity_html . '</div>
                    <h1 class="doc-title">Rekam Medis Pasien</h1>
                    <div class="meta">Dicetak: ' . $escape(date('d/m/Y H:i')) . '</div>
                </td>
                <td class="logo-cell">' . ($logo_kab_data !== '' ? '<img src="' . $logo_kab_data . '" class="logo" alt="Logo Kabupaten">' : '') . '</td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Identitas Pasien</div>
        <table>
            <tr><th>Nama</th><td>' . $escape($data['nama_pasien'] ?? '-') . '</td></tr>
            <tr><th>No RM</th><td>' . $escape($data['no_rm'] ?? '-') . '</td></tr>
            <tr><th>Nomor Antrian</th><td>' . $escape($data['nomor_antrian'] ?? '-') . '</td></tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Informasi Kunjungan</div>
        <table>
            <tr><th>Poli</th><td>' . $escape($data['nama_poli'] ?? '-') . '</td></tr>
            <tr><th>Tanggal Kunjungan</th><td>' . $escape($format_date($data['tgl_kunjungan'] ?? null)) . '</td></tr>
            <tr><th>Pembayaran</th><td>' . $escape($data['jenis_pembayaran'] ?? '-') . '</td></tr>
            <tr><th>Keluhan</th><td><div class="field-text">' . $format_text($data['keluhan'] ?? '') . '</div></td></tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Tanda Vital</div>
        <table>
            <tr>
                <th>Suhu</th><td>' . $escape($suhu) . ' C</td>
                <th>TD</th><td>' . $escape($td) . '</td>
            </tr>
            <tr>
                <th>Nadi</th><td>' . $escape($nadi) . '</td>
                <th>SpO2</th><td>' . $escape($spo2) . '</td>
            </tr>
            <tr>
                <th>BB</th><td>' . $escape($bb) . ' kg</td>
                <th>TB</th><td>' . $escape($tb) . ' cm</td>
            </tr>
        </table>
        ' . ($status_kehamilan !== '' ? '<div class="box"><strong>Status Kehamilan:</strong> ' . $escape($status_kehamilan) . '</div>' : '') . '
    </div>

    <div class="section">
        <div class="section-title">Hasil Pemeriksaan</div>
        <div class="field-text">' . $format_text($data['hasil_pemeriksaan'] ?? '') . '</div>
    </div>

    <div class="section">
        <div class="section-title">Diagnosa</div>
        <div class="field-text">' . $format_text($data['diagnosa'] ?? '') . '</div>
    </div>

    <div class="section">
        <div class="section-title">Tindakan</div>
        <div class="field-text">' . $format_text($data['tindakan'] ?? '') . '</div>
    </div>

    <div class="section">
        <div class="section-title">Resep</div>
        <div class="field-text">' . $format_text($data['resep'] ?? '') . '</div>
    </div>

    <div class="section">
        <div class="section-title">Rujukan</div>
        <div class="field-text">' . $format_text($data['rujukan'] ?? '') . '</div>
    </div>

    <div class="sign">
        <div>Petugas Poli</div>
        <div class="name">' . $escape($_SESSION['nama'] ?? '-') . '</div>
    </div>
</body>
</html>';

$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', false);
$options->set('isHtml5ParserEnabled', true);

$dompdf = new \Dompdf\Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename = 'rekam-medis-' . preg_replace('/[^A-Za-z0-9\\-]/', '', ($data['no_rm'] ?? 'pasien')) . '-' . date('Ymd-His') . '.pdf';

if (ob_get_length()) {
    ob_end_clean();
}
$dompdf->stream($filename, ['Attachment' => true]);
exit;




