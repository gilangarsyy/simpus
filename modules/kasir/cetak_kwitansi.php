<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Role kasir (4)
requireRole(4);

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    die("ID Pembayaran tidak valid.");
}

// Fetch detail pembayaran
$sql = "
    SELECT pem.*, k.jenis_pembayaran, p.no_rm, p.nama AS nama_pasien, po.nama_poli,
           u.nama AS nama_kasir
    FROM pembayaran pem
    JOIN kunjungan k ON k.id = pem.kunjungan_id
    JOIN pasien p ON p.id = k.pasien_id
    LEFT JOIN poli po ON po.id = k.poli_id
    LEFT JOIN users u ON u.id = " . (int)($_SESSION['user_id'] ?? 0) . "
    WHERE pem.id = ?
";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$pembayaran = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

// Fetch PKM Info
$q_pkm = mysqli_query($koneksi, "SELECT * FROM puskesmas LIMIT 1");
$pkm = mysqli_fetch_assoc($q_pkm);

$nama_pkm = $pkm['nama_puskesmas'] ?? 'PUSKESMAS SEKBAN';
$kabupaten = $pkm['kabupaten'] ?? 'KABUPATEN SEKBAN';
$alamat_pkm = $pkm['alamat'] ?? 'Desa Sekban, Kec. Sekban Jaya';
$telepon_pkm = $pkm['telepon'] ?? '(021) 123456';
$email_pkm = $pkm['email'] ?? 'pusk.sekban@fakemail.com';

if (!$pembayaran) {
    die("Data pembayaran tidak ditemukan.");
}

// Fetch rincian obat jika ada
// Fetch rincian obat jika ada
$sql_obat = "
    SELECT o.nama_obat, rpi.qty, o.harga, (rpi.qty * o.harga) as subtotal
    FROM resep_poli rp
    JOIN resep_poli_item rpi ON rpi.resep_poli_id = rp.id
    JOIN obat o ON o.id_obat = rpi.obat_id
    WHERE rp.kunjungan_id = ?
      AND rpi.is_luar = 0
";
$stmt = mysqli_prepare($koneksi, $sql_obat);
mysqli_stmt_bind_param($stmt, 'i', $pembayaran['kunjungan_id']);
mysqli_stmt_execute($stmt);
$result_obat = mysqli_stmt_get_result($stmt);
$obat_items = [];
while($row = mysqli_fetch_assoc($result_obat)) {
    $obat_items[] = $row;
}
mysqli_stmt_close($stmt);

// Fetch Procedure Costs
$biaya_tindakan = 0;
$q_tindakan = mysqli_query($koneksi, "SELECT biaya_tindakan FROM rekam_medis WHERE kunjungan_id = " . (int)$pembayaran['kunjungan_id']);
if ($row_t = mysqli_fetch_assoc($q_tindakan)) {
    $biaya_tindakan = (float)$row_t['biaya_tindakan'];
}

// Fetch Admin & Consul Fees (Snapshot or Current)
// Since we don't store snapshots yet, use current logic or stored if available
$biaya_admin = (float)($pembayaran['biaya_admin'] ?? $pkm['biaya_administrasi'] ?? 0);
$biaya_konsul = (float)($pembayaran['biaya_konsultasi'] ?? $kunjungan['biaya_konsultasi'] ?? $pkm['biaya_konsultasi'] ?? 0);

// Logic Check: If BPJS, these are 0
if (strtolower($pembayaran['jenis_pembayaran'] ?? '') === 'bpjs' || strtoupper($pembayaran['metode_bayar'] ?? '') === 'BPJS') {
    $biaya_admin = 0;
    $biaya_konsul = 0;
    $biaya_tindakan = 0; // Usually covered
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Kwitansi Pembayaran - <?= htmlspecialchars($pembayaran['no_rm']) ?></title>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=JetBrains+Mono:wght@400;500&display=swap');

        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            font-size: 11px;
            color: #1e293b;
            margin: 0;
            padding: 20px;
            background: #f1f5f9;
            display: flex;
            justify-content: center;
        }

        .receipt-container {
            width: 80mm;
            background: #fff;
            padding: 20px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.05);
            border-radius: 4px;
            position: relative;
            overflow: hidden;
        }

        /* Watermark LUNAS */
        .watermark {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-25deg);
            font-size: 60px;
            font-weight: 900;
            color: rgba(5, 150, 105, 0.08);
            text-transform: uppercase;
            letter-spacing: 15px;
            pointer-events: none;
            z-index: 0;
            border: 10px double rgba(5, 150, 105, 0.08);
            padding: 10px 40px;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 15px;
        }
        .header h3 { margin: 0; font-size: 12px; color: #64748b; font-weight: 600; text-transform: uppercase; }
        .header h2 { margin: 4px 0; font-size: 16px; color: #0f172a; font-weight: 800; }
        .header p { margin: 2px 0; font-size: 9px; color: #64748b; line-height: 1.4; }

        .receipt-title {
            text-align: center;
            font-weight: 800;
            font-size: 14px;
            margin: 15px 0;
            padding: 8px;
            background: #f8fafc;
            border-radius: 6px;
            color: #0f172a;
            letter-spacing: 1px;
        }

        .info-section {
            display: grid;
            grid-template-columns: 1fr;
            gap: 4px;
            margin-bottom: 20px;
        }
        .info-row {
            display: flex;
            justify-content: space-between;
            font-family: 'JetBrains Mono', monospace;
            font-size: 10px;
        }
        .info-label { color: #64748b; }
        .info-value { color: #0f172a; font-weight: 500; }

        .table-title {
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .table-title::after { content: ''; flex: 1; height: 1px; background: #f1f5f9; }

        .items-table {
            width: 100%;
            margin-bottom: 20px;
            border-collapse: collapse;
        }
        .items-table th {
            text-align: left;
            padding: 8px 0;
            border-bottom: 1px solid #0f172a;
            font-size: 9px;
            color: #0f172a;
        }
        .items-table td {
            padding: 10px 0;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: top;
        }
        .item-name { font-weight: 600; color: #0f172a; display: block; }
        .item-sub { font-size: 9px; color: #94a3b8; }
        .item-price { font-family: 'JetBrains Mono', monospace; text-align: right; font-weight: 600; }

        .summary-section {
            background: #f8fafc;
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
        }
        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
            font-size: 10px;
        }
        .summary-total {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 2px dashed #cbd5e1;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .total-label { font-weight: 800; font-size: 11px; color: #0f172a; }
        .total-amount { font-family: 'JetBrains Mono', monospace; font-size: 16px; font-weight: 800; color: #059669; }

        .signature-section {
            margin-top: 30px;
            display: flex;
            justify-content: flex-end;
            text-align: center;
        }
        .signature-box { width: 45%; }
        .sig-date { font-size: 9px; color: #64748b; margin-bottom: 40px; }
        .sig-name { font-weight: 700; border-top: 1px solid #1e293b; padding-top: 4px; font-size: 10px; }

        .footer-note {
            text-align: center;
            margin-top: 30px;
            font-style: italic;
            color: #94a3b8;
            font-size: 9px;
        }

        .paid-stamp {
            position: absolute;
            top: 105px;
            right: 20px;
            border: 3px solid #059669;
            color: #059669;
            font-weight: 900;
            padding: 4px 12px;
            border-radius: 4px;
            transform: rotate(-12deg);
            text-transform: uppercase;
            font-size: 14px;
            background: white;
            box-shadow: 2px 2px 0 rgba(5, 150, 105, 0.1);
        }

        @media print {
            body { background: none; padding: 0; }
            .receipt-container { 
                width: 80mm; 
                box-shadow: none; 
                padding: 10mm 5mm;
                border: none;
            }
            .no-print { display: none !important; }
            @page { size: 80mm auto; margin: 0; }
        }
    </style>
</head>
<body onload="window.print()">
    <div class="receipt-container">
        <div class="watermark">LUNAS</div>
        <div class="paid-stamp">LUNAS</div>
        
        <div class="header">
            <h2><?= e($pkm['nama_puskesmas'] ?? 'PUSKESMAS SEKBAN') ?></h2>
            <p><?= e($pkm['alamat'] ?? 'Jl. Yos Sudarso, Kampung Sekban, Fakfak') ?></p>
            <p>Telp: <?= e($pkm['telepon'] ?? '-') ?> | Email: <?= e($pkm['email'] ?? '-') ?></p>
        </div>

        <div class="receipt-title">KWITANSI PEMBAYARAN</div>

        <div class="info-section">
            <div class="info-row">
                <span class="info-label">No. Transaksi</span>
                <span class="info-value">#PAY-<?= str_pad($pembayaran['id'], 5, '0', STR_PAD_LEFT) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">No. Rekam Medis</span>
                <span class="info-value"><?= e($pembayaran['no_rm'] ?? '-') ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Nama Pasien</span>
                <span class="info-value"><?= e($pembayaran['nama_pasien'] ?? '-') ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Unit Layanan</span>
                <span class="info-value"><?= e($pembayaran['nama_poli'] ?? '-') ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Metode Bayar</span>
                <span class="info-value"><?= e($pembayaran['metode_bayar'] ?? 'Tunai') ?></span>
            </div>
        </div>

        <div class="table-title">Daftar Biaya & Tindakan</div>
        <table class="items-table">
            <thead>
                <tr>
                    <th>Deskripsi</th>
                    <th style="text-align: right;">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($biaya_admin > 0): ?>
                <tr>
                    <td><span class="item-name">Biaya Administrasi</span><span class="item-sub">Registrasi & Admin</span></td>
                    <td class="item-price"><?= format_rupiah($biaya_admin) ?></td>
                </tr>
                <?php endif; ?>
                
                <?php if ($biaya_konsul > 0): ?>
                <tr>
                    <td><span class="item-name">Jasa Konsultasi Dokter</span><span class="item-sub">Pemeriksaan Dokter Poli</span></td>
                    <td class="item-price"><?= format_rupiah($biaya_konsul) ?></td>
                </tr>
                <?php endif; ?>

                <?php if ($biaya_tindakan > 0): ?>
                <tr>
                    <td><span class="item-name">Tindakan Medis</span><span class="item-sub">Prosedur & Penanganan</span></td>
                    <td class="item-price"><?= format_rupiah($biaya_tindakan) ?></td>
                </tr>
                <?php endif; ?>

                <?php foreach ($obat_items as $item): ?>
                <tr>
                    <td>
                        <span class="item-name"><?= e($item['nama_obat']) ?></span>
                        <span class="item-sub"><?= $item['qty'] ?> Unit x <?= format_rupiah($item['harga']) ?></span>
                    </td>
                    <td class="item-price"><?= format_rupiah($item['subtotal']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="summary-section">
            <div class="summary-total">
                <span class="total-label">TOTAL PEMBAYARAN</span>
                <span class="total-amount"><?= format_rupiah($pembayaran['total_bayar']) ?></span>
            </div>
        </div>

        <div class="signature-section">
            <div class="signature-box">
                <div class="sig-date">Papua Barat, <?= date('d/m/Y') ?></div>
                <div class="sig-name"><?= e($pembayaran['nama_kasir'] ?? 'Petugas Kasir') ?></div>
                <div style="font-size: 8px; color: #94a3b8; margin-top: 2px;">NIP. ....................</div>
            </div>
        </div>

        <div class="footer-note">
            <p>Terima kasih atas kunjungan Anda.</p>
            <p>Bukti ini sah sebagai alat pembayaran yang valid.</p>
            <p style="margin-top: 10px; font-family: 'JetBrains Mono'; font-weight: bold; font-size: 8px; color: #cbd5e1;">Puskesmas Digital System - Powered by Sekban</p>
        </div>
    </div>

    <div class="no-print" style="position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); display: flex; gap: 10px;">
        <button onclick="window.print()" style="background: #059669; color: white; border: none; padding: 12px 24px; border-radius: 8px; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(5,150,105,0.3);">Cetak Ulang</button>
        <button onclick="window.close()" style="background: #ffffff; color: #64748b; border: 1px solid #e2e8f0; padding: 12px 24px; border-radius: 8px; font-weight: 600; cursor: pointer;">Tutup</button>
    </div>
</body>
</html>



