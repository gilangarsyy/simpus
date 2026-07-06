<?php
session_start();

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// CHANGE: Admin Role
requireRole(1);

function fetch_all($koneksi, $sql, $types = '', ...$params) {
    try {
        $stmt = mysqli_prepare($koneksi, $sql);
    } catch (mysqli_sql_exception $e) { return []; }
    if (!$stmt) return [];
    if ($types !== '' && !empty($params)) mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result) while ($row = mysqli_fetch_assoc($result)) $rows[] = $row;
    mysqli_stmt_close($stmt);
    return $rows;
}

function fetch_one($koneksi, $sql, $types = '', ...$params) {
    $rows = fetch_all($koneksi, $sql, $types, ...$params);
    return $rows[0] ?? null;
}

function fetch_scalar($koneksi, $sql, $types = '', ...$params) {
    $row = fetch_one($koneksi, $sql, $types, ...$params);
    return $row ? array_values($row)[0] : null;
}


$start_date = $_GET['start'] ?? date('Y-m-d');
$end_date = $_GET['end'] ?? date('Y-m-d');

// Data Logic
$date_col = 'tanggal_bayar'; // Assuming fixed columns for official report
$total_col = 'total_bayar';

$pembayaran_total = (float)(fetch_scalar($koneksi, "SELECT SUM({$total_col}) FROM pembayaran WHERE DATE({$date_col}) BETWEEN ? AND ?", 'ss', $start_date, $end_date) ?? 0);
$jumlah_transaksi = (int)(fetch_scalar($koneksi, "SELECT COUNT(*) FROM pembayaran WHERE DATE({$date_col}) BETWEEN ? AND ?", 'ss', $start_date, $end_date) ?? 0);

$breakdown = fetch_one($koneksi, "SELECT SUM(biaya_admin) as t_admin, SUM(biaya_konsultasi) as t_konsul, SUM(biaya_obat) as t_obat FROM pembayaran WHERE DATE({$date_col}) BETWEEN ? AND ?", 'ss', $start_date, $end_date);

$ringkasan_jenis = fetch_all($koneksi, "SELECT k.jenis_pembayaran, COUNT(pb.id) AS total_transaksi, SUM(pb.{$total_col}) AS total_bayar FROM pembayaran pb JOIN kunjungan k ON k.id = pb.kunjungan_id WHERE DATE(pb.{$date_col}) BETWEEN ? AND ? GROUP BY k.jenis_pembayaran", 'ss', $start_date, $end_date);

$top_obat = fetch_all($koneksi, "SELECT o.nama_obat, SUM(rpi.qty) as total_qty, SUM(rpi.qty * o.harga) as nominal FROM resep_poli_item rpi JOIN resep_poli rp ON rp.id = rpi.resep_poli_id JOIN obat o ON o.id_obat = rpi.obat_id WHERE DATE(rp.created_at) BETWEEN ? AND ? GROUP BY o.id_obat ORDER BY total_qty DESC LIMIT 10", 'ss', $start_date, $end_date);

// Fetch PKM Info
$q_pkm = mysqli_query($koneksi, "SELECT * FROM puskesmas LIMIT 1");
$pkm = mysqli_fetch_assoc($q_pkm);

$nama_pkm = $pkm['nama_puskesmas'] ?? 'PUSKESMAS SEKBAN';
$kabupaten = $pkm['kabupaten'] ?? 'KABUPATEN FAKFAK';
$alamat_pkm = $pkm['alamat'] ?? 'Jalan Raya Utama Sekban';
$telepon_pkm = $pkm['telepon'] ?? '(021) 123456';
$email_pkm = $pkm['email'] ?? 'pusksekban@gmail.com';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Keuangan (Admin) - <?= $start_date ?></title>
    <style>
        body { font-family: 'Times New Roman', Times, serif; font-size: 11pt; color: #000; margin: 0; padding: 10mm; background: #fff; }
        .kop-surat { text-align: center; border-bottom: 3px double #000; padding-bottom: 5px; margin-bottom: 15px; position: relative; }
        .kop-surat h2 { margin: 0; font-size: 14pt; text-transform: uppercase; line-height: 1.2; }
        .kop-surat p { margin: 1px 0; font-size: 9pt; }
        
        .report-title { text-align: center; margin-bottom: 15px; }
        .report-title h3 { margin: 0; text-decoration: underline; text-transform: uppercase; font-size: 13pt; }
        .report-title p { margin: 2px 0; font-size: 10pt; }

        .table-report { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .table-report th, .table-report td { border: 1px solid #000; padding: 5px 8px; font-size: 10pt; }
        .table-report th { background: #f2f2f2; text-align: center; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .fw-bold { font-weight: bold; }

        .signature-section { margin-top: 20px; display: flex; justify-content: flex-end; }
        .signature-box { width: 220px; text-align: center; font-size: 10pt; }
        .signature-space { height: 50px; }

        @media print {
            body { padding: 0; margin: 0; }
            .no-print { display: none !important; }
            /* Hide browser headers/footers */
            @page { 
                margin: 1.5cm; 
                size: auto;   /* auto is the initial value */
            }
            header, footer { display: none !important; }
        }
    </style>
</head>
<body onload="window.print()">
    <div class="no-print" style="background: #fff3cd; padding: 10px; text-align: center; border-bottom: 1px solid #ffeeba; margin-bottom: 20px;">
        <button onclick="window.print()">Cetak Laporan</button>
        <button onclick="window.close()">Tutup</button>
    </div>

    <div class="kop-surat">
        <h2>PEMERINTAH <?= strtoupper($kabupaten) ?></h2>
        <h2>DINAS KESEHATAN</h2>
        <h2 style="font-size: 18pt; margin-top: 5px;"><?= strtoupper($nama_pkm) ?></h2>
        <p><?= $alamat_pkm ?></p>
        <p>Email: <?= $email_pkm ?> | Telp: <?= $telepon_pkm ?></p>
    </div>

    <div class="report-title">
        <h3>Laporan Keuangan Puskesmas</h3>
        <p>Periode: <?= date('d/m/Y', strtotime($start_date)) ?> s/d <?= date('d/m/Y', strtotime($end_date)) ?></p>
    </div>

    <p class="fw-bold">I. RINGKASAN PENDAPATAN</p>
    <table class="table-report">
        <thead>
            <tr>
                <th>Kategori Pendapatan</th>
                <th>Total Nominal</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Biaya Administrasi</td>
                <td class="text-right"><?= format_rupiah($breakdown['t_admin'] ?? 0) ?></td>
            </tr>
            <tr>
                <td>Jasa Konsultasi/Pemeriksaan</td>
                <td class="text-right"><?= format_rupiah($breakdown['t_konsul'] ?? 0) ?></td>
            </tr>
            <tr>
                <td>Biaya Obat-obatan</td>
                <td class="text-right"><?= format_rupiah($breakdown['t_obat'] ?? 0) ?></td>
            </tr>
            <tr class="fw-bold">
                <td style="background: #f2f2f2;">TOTAL PENDAPATAN</td>
                <td class="text-right" style="background: #f2f2f2;"><?= format_rupiah($pembayaran_total) ?></td>
            </tr>
        </tbody>
    </table>

    <p class="fw-bold" style="margin-top: 30px;">II. RINCIAN METODE PEMBAYARAN</p>
    <table class="table-report">
        <thead>
            <tr>
                <th>Metode Pembayaran</th>
                <th>Jumlah Transaksi</th>
                <th>Total Nominal</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($ringkasan_jenis as $j): ?>
            <tr>
                <td class="text-center"><?= strtoupper($j['jenis_pembayaran']) ?></td>
                <td class="text-center"><?= $j['total_transaksi'] ?></td>
                <td class="text-right"><?= format_rupiah($j['total_bayar']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <p class="fw-bold" style="margin-top: 30px;">III. DATA PENGGUNAAN OBAT (TOP <?= count($top_obat) ?>)</p>
    <table class="table-report">
        <thead>
            <tr>
                <th width="50">No</th>
                <th>Nama Obat</th>
                <th width="80">Qty</th>
                <th>Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($top_obat as $idx => $o): ?>
            <tr>
                <td class="text-center"><?= $idx + 1 ?></td>
                <td><?= htmlspecialchars($o['nama_obat']) ?></td>
                <td class="text-center"><?= $o['total_qty'] ?></td>
                <td class="text-right"><?= format_rupiah($o['nominal']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="signature-section">
        <div class="signature-box">
            <p>Dicetak pada: <?= date('d/m/Y H:i') ?></p>
            <p>Mengetahui Kepala Puskesmas,</p>
            <div class="signature-space"></div>
            <p class="fw-bold">( <?= htmlspecialchars($_SESSION['nama'] ?? 'Administrator') ?> )</p>
            <p>NIP. ............................</p>
        </div>
    </div>
</body>
</html>
