<?php
session_start();

require_once __DIR__ . '/../../../app/config/database.php';
require_once __DIR__ . '/../../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/* ===============================
   AUTH LOKET
================================ */
if (!isset($_SESSION['user_id']) || ($_SESSION['role_id'] ?? 0) != 2) {
    exit('Akses ditolak');
}

/* ===============================
   FILTER (AMBIL DARI URL)
================================ */
$filter_date      = $_GET['tanggal'] ?? '';
$kategori         = $_GET['kategori'] ?? 'kunjungan_baru';

$rows = [];

if ($kategori === 'pasien_baru') {
    $where = "WHERE 1=1";
    if ($filter_date) {
        $where .= " AND DATE(p.created_at) = '" . mysqli_real_escape_string($koneksi, $filter_date) . "'";
    }
    $sql = "
        SELECT 
            p.created_at AS tgl,
            p.no_rm,
            p.nama AS nama_pasien
        FROM pasien p
        $where
        ORDER BY p.created_at DESC
    ";
    $result = mysqli_query($koneksi, $sql);
    while ($r = mysqli_fetch_assoc($result)) {
        $rows[] = [
            'tanggal' => $r['tgl'],
            'no_rm' => $r['no_rm'],
            'nama_pasien' => $r['nama_pasien'],
            'nomor_antrian' => '-',
            'status' => 'pasien_baru'
        ];
    }
} else {
        $where = "WHERE 1=1";
        if ($kategori === 'antrian_ulang') {
            $where .= " AND k.status = 'terlewat' AND k.nomor_antrian IS NOT NULL";
        }
        if ($filter_date) {
            $where .= " AND DATE(k.tgl_kunjungan) = '" . mysqli_real_escape_string($koneksi, $filter_date) . "'";
        }

    $sql = "
        SELECT 
            k.tgl_kunjungan,
            p.no_rm,
            p.nama AS nama_pasien,
            k.nomor_antrian
        FROM kunjungan k
        LEFT JOIN pasien p ON k.pasien_id = p.id
        $where
        ORDER BY k.tgl_kunjungan DESC
    ";
    $result = mysqli_query($koneksi, $sql);
    while ($r = mysqli_fetch_assoc($result)) {
        $rows[] = [
            'tanggal' => $r['tgl_kunjungan'],
            'no_rm' => $r['no_rm'],
            'nama_pasien' => $r['nama_pasien'],
            'nomor_antrian' => $r['nomor_antrian'],
            'status' => $kategori === 'antrian_ulang' ? 'antrian_ulang' : 'kunjungan_baru'
        ];
    }
}

/* ===============================
   BUAT EXCEL
================================ */
$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Riwayat Loket');

/* ===============================
   HEADER KOLOM
================================ */
$headers = [
    'A1' => 'Tanggal',
    'B1' => 'No RM',
    'C1' => 'Nama Pasien',
    'D1' => 'No Antrian Ulang',
    'E1' => 'Status'
];

foreach ($headers as $cell => $text) {
    $sheet->setCellValue($cell, $text);
}

/* style header */
$sheet->getStyle('A1:E1')->getFont()->setBold(true);
$sheet->getStyle('A1:E1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

/* ===============================
   ISI DATA
================================ */
$row = 2;
foreach ($rows as $r) {
    $statusText = match ($r['status']) {
        'pasien_baru' => 'Pasien Baru',
        'kunjungan_baru' => 'Kunjungan Baru',
        'antrian_ulang' => 'Antrian Ulang',
        default => ucfirst($r['status'])
    };

    $tanggal = $r['tanggal'] ? date('d/m/Y H:i', strtotime($r['tanggal'])) : '-';
    $sheet->setCellValue('A'.$row, $tanggal);
    $sheet->setCellValue('B'.$row, $r['no_rm'] ?? '-');
    $sheet->setCellValue('C'.$row, $r['nama_pasien'] ?? '-');
    $sheet->setCellValue('D'.$row, $r['nomor_antrian'] ?? '-');
    $sheet->setCellValue('E'.$row, $statusText);

    $row++;
}

/* ===============================
   AUTO WIDTH
================================ */
foreach (range('A','E') as $col) {
    $sheet->getColumnDimension($col)->setAutoSize(true);
}

/* ===============================
   DOWNLOAD FILE
================================ */
$filename = 'riwayat_loket_' . date('Ymd_His') . '.xlsx';

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->save('php://output');
exit;



