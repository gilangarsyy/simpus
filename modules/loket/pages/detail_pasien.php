<?php
session_start();

/*
|--------------------------------------------------------------------------
| ROOT PROJECT
| C:\xampp\htdocs\puskesmas
|--------------------------------------------------------------------------
*/
$ROOT = dirname(__DIR__, 3);

// CORE
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

/* ===============================
   AUTH
================================ */
// AUTH: hanya role loket (2)
requireRole(2);

/* ===============================
   GET ID PASIEN
================================ */
$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: data_pasien.php");
    exit;
}

/* ===============================
   DATA PASIEN
================================ */
$stmt = mysqli_prepare($koneksi, "SELECT * FROM pasien WHERE id=? LIMIT 1");
mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);
$pasien = mysqli_stmt_get_result($stmt)->fetch_assoc();

if (!$pasien) {
    header("Location: data_pasien.php");
    exit;
}

/* ===============================
   DATA STATISTIK TAMBAHAN
================================ */
// Hitung total kunjungan
$stmt_total = mysqli_prepare($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE pasien_id=?");
mysqli_stmt_bind_param($stmt_total, "i", $id);
mysqli_stmt_execute($stmt_total);
$total_kunjungan = mysqli_stmt_get_result($stmt_total)->fetch_assoc()['total'];

// Kunjungan terakhir
$stmt_last = mysqli_prepare($koneksi, 
    "SELECT k.tgl_kunjungan, p.nama_poli 
     FROM kunjungan k 
     LEFT JOIN poli p ON k.poli_id = p.id 
     WHERE k.pasien_id = ? 
     ORDER BY k.tgl_kunjungan DESC LIMIT 1");
mysqli_stmt_bind_param($stmt_last, "i", $id);
mysqli_stmt_execute($stmt_last);
$last_visit = mysqli_stmt_get_result($stmt_last)->fetch_assoc();

/* ===============================
   UPDATE DATA PASIEN (MODAL)
================================ */
$update_errors = [];
$update_success = isset($_GET['updated']) && $_GET['updated'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_pasien') {
    $nama = trim($_POST['nama'] ?? '');
    $no_telp = trim($_POST['no_telp'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $gol_darah = trim($_POST['gol_darah'] ?? '');
    $no_bpjs = trim($_POST['no_bpjs'] ?? '');
    $nama_wali = trim($_POST['nama_wali'] ?? '');

    if ($nama === '') {
        $update_errors[] = 'Nama tidak boleh kosong.';
    }
    if ($no_telp === '') {
        $update_errors[] = 'No. Telepon tidak boleh kosong.';
    } elseif (strlen($no_telp) < 10) {
        $update_errors[] = 'No. Telepon minimal 10 digit.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $update_errors[] = 'Format email tidak valid.';
    }

    if (empty($update_errors)) {
        $stmt_update = mysqli_prepare(
            $koneksi,
            "UPDATE pasien
             SET nama = ?, no_telp = ?, email = ?, alamat = ?, gol_darah = ?, no_bpjs = ?, nama_wali = ?, updated_at = NOW()
             WHERE id = ?"
        );

        if ($stmt_update) {
            mysqli_stmt_bind_param(
                $stmt_update,
                "sssssssi",
                $nama,
                $no_telp,
                $email,
                $alamat,
                $gol_darah,
                $no_bpjs,
                $nama_wali,
                $id
            );

            if (mysqli_stmt_execute($stmt_update)) {
                header("Location: detail_pasien.php?id={$id}&updated=1");
                exit;
            }

            $update_errors[] = 'Gagal menyimpan data pasien.';
        } else {
            $update_errors[] = 'Gagal mempersiapkan pembaruan data.';
        }
    }
}

/* ===============================
   RIWAYAT KUNJUNGAN
================================ */
$riwayat = mysqli_query(
    $koneksi,
    "SELECT k.*, p.nama_poli 
     FROM kunjungan k 
     LEFT JOIN poli p ON k.poli_id = p.id
     WHERE k.pasien_id = $id
     ORDER BY k.tgl_kunjungan DESC"
);

$page_title  = "Detail Pasien - " . htmlspecialchars($pasien['nama']);
$active_menu = "data_pasien";

require_once __DIR__ . '/../partials/header.php';

// Hitung umur (aman untuk data kosong)
$tgl_lahir = null;
$umur = null;
if (!empty($pasien['tgl_lahir']) && $pasien['tgl_lahir'] !== '0000-00-00') {
    $tgl_lahir = new DateTime($pasien['tgl_lahir']);
    $today = new DateTime();
    $umur = $today->diff($tgl_lahir);
}

// Status pasien
$status_pasien = isset($pasien['status_pasien']) ? $pasien['status_pasien'] : 'active';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <style>
        .wrapper{max-width:1200px;margin:0 auto 40px; padding: 20px;}
        .card-box{
            background:#fff;
            border-radius:14px;
            padding:24px;
            box-shadow:0 6px 20px rgba(0,0,0,.06);
            margin-bottom:24px;
            border:1px solid #e5e7eb;
        }
        .section-title{
            font-size:1.1rem;
            font-weight:600;
            color:#065f46;
            margin-bottom:18px;
            padding-bottom:10px;
            border-bottom:2px solid #f3f4f6;
        }
        .sub-section-title{
            font-size:0.95rem;
            font-weight:600;
            color:#374151;
            margin:20px 0 12px;
        }
        .data-grid{
            display:grid;
            grid-template-columns:repeat(auto-fill, minmax(300px, 1fr));
            gap:16px;
        }
        .data-row{
            display:flex;
            margin-bottom:10px;
            padding-bottom:8px;
            border-bottom:1px dashed #f3f4f6;
            align-items:center;
            min-height:32px;
        }
        .data-label{
            width:160px;
            color:#6b7280;
            font-size:0.9rem;
            flex-shrink:0;
        }
        .data-value{
            font-weight:500;
            color:#111827;
            flex:1;
        }
        .data-value.highlight{
            color:#065f46;
            font-weight:600;
        }
        .data-value.nik{
            font-family:'Courier New', monospace;
            font-size:1.05rem;
            letter-spacing:0.5px;
        }
        .address-block{
            margin-top:12px;
            padding-top:12px;
            border-top:1px dashed #f3f4f6;
        }
        .address-text{
            line-height:1.6;
        }

        /* STATS BOX */
        .stats-container{
            display:grid;
            grid-template-columns:repeat(auto-fit, minmax(200px, 1fr));
            gap:16px;
            margin-bottom:24px;
        }
        .stat-box{
            background:#fff;
            border-radius:12px;
            padding:20px;
            box-shadow:0 4px 12px rgba(0,0,0,.05);
            border:1px solid #e5e7eb;
            text-align:center;
        }
        .stat-value{
            font-size:2rem;
            font-weight:700;
            color:#065f46;
            margin-bottom:4px;
        }
        .stat-label{
            color:#6b7280;
            font-size:0.9rem;
        }

        /* BUTTON */
        .btn-soft{
            border-radius:10px;
            padding:10px 18px;
            font-weight:500;
            transition:all 0.2s;
        }
        .btn-soft:hover{
            transform:translateY(-1px);
            box-shadow:0 4px 8px rgba(0,0,0,.1);
        }

        /* TABLE */
        .table-responsive{
            border-radius:10px;
            overflow:auto;
            border:1px solid #e5e7eb;
            max-height:420px;
        }
        .table{
            margin:0;
        }
        .table thead{
            background:#f9fafb;
        }
        .table th{
            font-weight:600;
            color:#374151;
            padding:14px 16px;
            border-bottom:2px solid #e5e7eb;
            white-space:nowrap;
        }
        .table td{
            padding:12px 16px;
            vertical-align:middle;
        }
        .table tbody tr{
            border-bottom:1px solid #f3f4f6;
            transition:background 0.2s;
        }
        .table tbody tr:hover{
            background:#f9fafb;
        }
        .table-fixed{
            table-layout:fixed;
            width:100%;
        }
        .col-eq{width:20%;}
        .cell-date .text-muted{font-size:0.8rem;}
        .cell-pay,
        .cell-action{
            text-align:center;
        }

        /* STATUS BADGE */
        .status-badge{
            padding:6px 12px;
            border-radius:20px;
            font-size:0.85rem;
            font-weight:500;
        }
        .bg-status-active{
            background:#d1fae5;
            color:#065f46;
        }
        .bg-status-inactive{
            background:#fee2e2;
            color:#dc2626;
        }

        /* ACTION BUTTONS */
        .action-buttons{
            display:flex;
            gap:12px;
            margin-top:20px;
            padding-top:20px;
            border-top:1px solid #e5e7eb;
        }

        /* NO DATA */
        .no-data{
            text-align:center;
            padding:40px 20px;
            color:#9ca3af;
        }
        .no-data i{
            font-size:3rem;
            margin-bottom:16px;
            opacity:0.5;
        }

        /* TOGGLE SWITCH STYLES */
        .form-switch .form-check-input {
            width: 3.5em;
            height: 1.8em;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .form-switch .form-check-input:checked {
            background-color: #28a745;
            border-color: #28a745;
        }
        .form-switch .form-check-input:focus {
            box-shadow: 0 0 0 0.25rem rgba(40, 167, 69, 0.25);
        }

        /* TOAST STYLES */
        .toast-container {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1055;
        }
        .toast {
            background-color: #fff;
            border: 1px solid rgba(0,0,0,.1);
            box-shadow: 0 0.5rem 1rem rgba(0,0,0,.15);
        }

        /* MODAL FIX */
        .modal {
            z-index: 2000 !important;
        }
        .modal-dialog,
        .modal-content {
            z-index: 2001 !important;
            position: relative;
        }
        .modal-backdrop {
            z-index: 1900 !important;
        }

        .modal-content {
            border-radius: 16px;
            border: 1px solid var(--loket-border);
            box-shadow: var(--loket-surface-shadow);
        }
        .modal-header {
            background: linear-gradient(135deg, var(--loket-green), var(--loket-dark));
            color: #fff;
            border-bottom: none;
        }
        .modal-header .modal-title {
            color: #fff;
            font-weight: 600;
        }
        .modal-header .btn-close {
            filter: invert(1);
        }
        .modal-body .form-control,
        .modal-body .form-select {
            border-radius: 12px;
            border: 1px solid var(--loket-border);
        }
        .modal-body .form-control[readonly] {
            background: #f3f4f6;
            color: #64748b;
        }
        .modal-footer {
            background: #f8fafc;
            border-top: 1px solid var(--loket-border);
        }

        /* ===============================
           LOKET THEME ALIGNMENT
        ================================ */
        :root {
            --loket-green: #059669;
            --loket-dark: #065f46;
            --loket-surface-radius: 16px;
            --loket-surface-shadow: 0 6px 20px rgba(11, 59, 46, 0.08);
            --loket-border: #e2e8f0;
        }

        body {
            background: linear-gradient(135deg, #f0fdf4 0%, #f8fafc 100%);
        }

        .card-box,
        .stat-box,
        .table-responsive {
            border-radius: var(--loket-surface-radius);
            border: 1px solid var(--loket-border);
            box-shadow: var(--loket-surface-shadow);
            background: #fff;
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- HEADER & NAVIGATION -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <a href="data_pasien.php" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center">
                    <i class="bi bi-arrow-left me-2"></i> Kembali ke Data Pasien
                </a>
            </div>
            <div class="text-end">
                <h4 class="mb-1">Detail Pasien</h4>
                <div class="text-muted">ID Pasien: <?= e($pasien['no_rm']) ?></div>
            </div>
        </div>

        <?php if ($update_success): ?>
            <div class="alert alert-success">
                <i class="bi bi-check-circle-fill me-2"></i>
                Data pasien berhasil diperbarui.
            </div>
        <?php elseif (!empty($update_errors)): ?>
            <div class="alert alert-danger">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>
                <strong>Terjadi kesalahan:</strong>
                <ul class="mb-0 mt-2">
                    <?php foreach ($update_errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- STATISTIK PASIEN -->
        <div class="stats-container">
            <div class="stat-box">
                <div class="stat-value"><?= $total_kunjungan ?></div>
                <div class="stat-label">Total Kunjungan</div>
            </div>
            <div class="stat-box">
                <div class="stat-value"><?= $umur->y ?></div>
                <div class="stat-label">Umur (Tahun)</div>
            </div>
            <div class="stat-box">
                <div class="stat-value">
                    <?= $last_visit ? date('d-m-Y', strtotime($last_visit['tgl_kunjungan'])) : '-' ?>
                </div>
                <div class="stat-label">Kunjungan Terakhir</div>
            </div>
            <div class="stat-box">
                <div class="stat-value">
                    <?php if($status_pasien == 'active'): ?>
                    <span class="status-badge bg-status-active">AKTIF</span>
                    <?php else: ?>
                    <span class="status-badge bg-status-inactive">NONAKTIF</span>
                    <?php endif; ?>
                </div>
                <div class="stat-label">Status Pasien</div>
            </div>
        </div>

        <!-- BIODATA PASIEN -->
        <div class="card-box">
            <div class="section-title">
                <i class="bi bi-person-badge me-2"></i>Biodata Pasien
            </div>

            <div class="data-grid">
                <div>
                    <div class="data-row">
                        <div class="data-label">No. Rekam Medis</div>
                        <div class="data-value highlight"><?= e($pasien['no_rm']) ?></div>
                    </div>
                    <div class="data-row">
                        <div class="data-label">NIK</div>
                        <div class="data-value nik">
                            <?= !empty($pasien['nik']) ? e($pasien['nik']) : '<span class="text-muted">-</span>' ?>
                        </div>
                    </div>
                    <div class="data-row">
                        <div class="data-label">Nama Lengkap</div>
                        <div class="data-value"><?= e($pasien['nama']) ?></div>
                    </div>
                    <div class="data-row">
                        <div class="data-label">Jenis Kelamin</div>
                        <div class="data-value">
                            <?= $pasien['jk']=='L'?'<i class="bi bi-gender-male text-primary me-1"></i> Laki-laki':'<i class="bi bi-gender-female text-danger me-1"></i> Perempuan' ?>
                        </div>
                    </div>
                    <div class="data-row">
                    <div class="data-label">Tanggal Lahir</div>
                    <div class="data-value">
                            <?php if ($tgl_lahir && $umur): ?>
                                <?= date('d-m-Y', strtotime($pasien['tgl_lahir'])) ?>
                                <span class="text-muted ms-2">(<?= $umur->y ?> tahun <?= $umur->m ?> bulan)</span>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                    </div>
                </div>
                </div>
                
                <div>
                    <div class="data-row">
                    <div class="data-label">No. Telepon</div>
                    <div class="data-value">
                            <?php if (!empty($pasien['no_telp'])): ?>
                                <i class="bi bi-telephone me-2"></i><?= e($pasien['no_telp']) ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                    </div>
                </div>
                    <div class="data-row">
                        <div class="data-label">Email</div>
                        <div class="data-value">
                            <?= !empty($pasien['email']) ? 
                                '<i class="bi bi-envelope me-2"></i>' . e($pasien['email']) : 
                                '<span class="text-muted">-</span>' ?>
                        </div>
                    </div>
                    <div class="data-row">
                        <div class="data-label">No. BPJS</div>
                        <div class="data-value">
                            <?= !empty($pasien['no_bpjs']) ? 
                                '<i class="bi bi-heart me-2"></i>' . e($pasien['no_bpjs']) : 
                                '<span class="text-muted">-</span>' ?>
                        </div>
                    </div>
                    <div class="data-row">
                        <div class="data-label">Nama Wali</div>
                        <div class="data-value">
                            <?= !empty($pasien['nama_wali']) ? 
                                '<i class="bi bi-person me-2"></i>' . e($pasien['nama_wali']) : 
                                '<span class="text-muted">-</span>' ?>
                        </div>
                    </div>
                </div>
            </div>
            <div class="address-block">
                <div class="data-row">
                    <div class="data-label">Alamat Lengkap</div>
                    <div class="data-value address-text">
                        <?= nl2br(e($pasien['alamat'])) ?>
                    </div>
                </div>
            </div>

            <!-- INFORMASI TAMBAHAN -->
            <div class="mt-4 pt-3 border-top">
                <div class="sub-section-title">Informasi Tambahan</div>
                <div class="data-grid">
                    <div>
                        <div class="data-row">
                            <div class="data-label">Golongan Darah</div>
                            <div class="data-value">
                                <?= !empty($pasien['gol_darah']) ? 
                                    '<span class="fw-bold">' . e($pasien['gol_darah']) . '</span>' : 
                                    '<span class="text-muted">-</span>' ?>
                            </div>
                        </div>
                    </div>
                    <div>
                        <div class="data-row">
                            <div class="data-label">Tanggal Pendaftaran</div>
                            <div class="data-value">
                                <?= !empty($pasien['created_at']) ? date('d-m-Y H:i', strtotime($pasien['created_at'])) : '-' ?>
                            </div>
                        </div>
                        <div class="data-row">
                            <div class="data-label">Terakhir Diperbarui</div>
                            <div class="data-value">
                                <?= !empty($pasien['updated_at']) ? date('d-m-Y H:i', strtotime($pasien['updated_at'])) : '<span class="text-muted">-</span>' ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        <!-- ACTION BUTTONS -->
        <div class="action-buttons">
            <button type="button"
               class="btn btn-primary btn-soft d-inline-flex align-items-center"
               data-bs-toggle="modal"
               data-bs-target="#modalEditPasien">
                <i class="bi bi-pencil-square me-2"></i> Edit Data Pasien
            </button>
                
                <a href="cetak_kartu.php?q=<?= urlencode($pasien['no_rm']) ?>" class="btn btn-outline-info btn-soft d-inline-flex align-items-center">
                    <i class="bi bi-printer me-2"></i> Cetak Kartu
                </a>
                
                <!-- Toggle Switch untuk Status Pasien -->
                <div class="ms-auto d-flex align-items-center">
                    <div class="form-check form-switch me-3">
                        <input class="form-check-input"
                        type="checkbox"
                        id="statusSwitch"
                        <?= $status_pasien === 'active' ? 'checked' : '' ?>
                        onchange="toggleStatus(this)">
                        <label class="form-check-label fw-medium ms-2" for="statusSwitch">
                            <?php if($status_pasien == 'active'): ?>
                            <span class="text-success">● Aktif</span>
                            <?php else: ?>
                            <span class="text-danger">● Nonaktif</span>
                            <?php endif; ?>
                        </label>
                    </div>
                </div>
            </div>
        </div>

        <!-- RIWAYAT KUNJUNGAN -->
        <div class="card-box">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="section-title mb-0">
                    <i class="bi bi-clock-history me-2"></i>Riwayat Kunjungan
                    <span class="badge bg-primary ms-2"><?= $total_kunjungan ?></span>
                </div>
                <?php if($total_kunjungan > 0): ?>
                <a href="cetak_riwayat.php?id=<?= $id ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-printer me-1"></i> Cetak Riwayat
                </a>
                <?php endif; ?>
            </div>

            <?php if(mysqli_num_rows($riwayat) > 0): ?>
            <div class="table-responsive">
                <table class="table table-sm table-fixed">
                    <colgroup>
                        <col class="col-eq">
                        <col class="col-eq">
                        <col class="col-eq">
                        <col class="col-eq">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Status Kunjungan</th>
                            <th class="text-center">Jenis Pembayaran</th>
                            <th>Keluhan</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php while($r = mysqli_fetch_assoc($riwayat)): ?>
                        <?php
                        $row_id = (int)$r['id'];
                        ?>
                        <tr>
                            <td>
                                <div class="cell-date">
                                    <div class="fw-medium"><?= date('d-m-Y', strtotime($r['tgl_kunjungan'])) ?></div>
                                    <div class="text-muted"><?= date('H:i', strtotime($r['tgl_kunjungan'])) ?></div>
                                </div>
                            </td>
                            <td>
                                <?php
                                $status_label = match ($r['status']) {
                                    'menunggu_poli' => 'Menunggu Poli',
                                    'antri' => 'Menunggu Pemeriksaan',
                                    'dipanggil' => 'Dipanggil',
                                    'periksa' => 'Periksa',
                                    'selesai' => 'Selesai',
                                    'terlewat' => 'Terlewat',
                                    default => ucfirst((string)$r['status'])
                                };
                                $status_class = match ($r['status']) {
                                    'selesai' => 'bg-success',
                                    'terlewat' => 'bg-danger',
                                    'dipanggil', 'periksa' => 'bg-primary',
                                    'menunggu_poli', 'antri' => 'bg-warning text-dark',
                                    default => 'bg-secondary'
                                };
                                ?>
                                <span class="badge <?= $status_class ?>">
                                    <?= $status_label ?>
                                </span>
                            </td>
                            <td class="cell-pay">
                                <?php
                                $payment_class = 'bg-warning';
                                if ($r['jenis_pembayaran'] === 'bpjs') {
                                    $payment_class = 'bg-info';
                                }
                                ?>
                                <span class="badge <?= $payment_class ?>">
                                    <?= strtoupper($r['jenis_pembayaran']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if(!empty($r['keluhan'])): ?>
                                    <div class="text-truncate" style="max-width:300px;" title="<?= e($r['keluhan']) ?>">
                                        <?= e($r['keluhan']) ?>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="no-data">
                    <i class="bi bi-calendar-x"></i>
                    <div class="mt-3">Belum ada riwayat kunjungan</div>
                </div>
            <?php endif; ?>
        </div>

        <!-- CATATAN PENTING -->
        <div class="card-box">
            <div class="section-title">
                <i class="bi bi-sticky me-2"></i>Catatan Penting
            </div>
            <div class="alert alert-info mb-0">
                <div class="d-flex">
                    <i class="bi bi-info-circle-fill me-3 fs-5"></i>
                    <div>
                        <div class="fw-medium mb-1">Informasi Data Pasien</div>
                        <ul class="mb-0 ps-3">
                            <li>Data pasien bersifat rahasia dan hanya boleh diakses oleh pihak yang berwenang</li>
                            <li>Pastikan informasi kontak selalu diperbarui untuk keperluan komunikasi</li>
                            <li>Riwayat kunjungan akan disimpan secara permanen untuk keperluan medis</li>
                            <li>Laporkan ketidaksesuaian data kepada administrator sistem</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php require_once __DIR__ . '/../partials/modal_edit_pasien.php'; ?>

    

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    // Variabel global
    let currentStatus = "<?= $status_pasien ?>";
    let isChanging = false;

    function toggleStatus(checkbox) {
    const newStatus = checkbox.checked ? 'active' : 'inactive';

    const confirmText = newStatus === 'inactive'
    ? 
    `PERINGATAN – NONAKTIFKAN PASIEN

    Pasien akan dinonaktifkan dari sistem.

    DAMPAK:
    • Pasien tidak dapat melakukan pendaftaran kunjungan
    • Tidak muncul pada pencarian pasien aktif
    • Riwayat kunjungan tetap tersimpan

    Lanjutkan menonaktifkan pasien ini?`
        :
    `AKTIFKAN KEMBALI PASIEN

    Pasien akan diaktifkan kembali.

    DAMPAK:
    • Pasien dapat melakukan kunjungan kembali
    • Muncul di pencarian pasien aktif

    Lanjutkan mengaktifkan pasien ini?`;


    if (!confirm(confirmText)) {
        checkbox.checked = !checkbox.checked; // batal → balik
        return;
    }

    updatePatientStatus(newStatus);
}


    // Fungsi untuk update status pasien
    function updatePatientStatus(newStatus) {
        isChanging = true;
        const switchLabel = document.querySelector('label[for="statusSwitch"]');
        const checkbox = document.getElementById('statusSwitch');
        
        // Tampilkan loading di label
        switchLabel.innerHTML = `
            <span class="spinner-border spinner-border-sm me-2" role="status"></span>
            Memproses...
        `;
        
        // Kirim request ke server
        fetch('../../../app/ajax/update_patient_status.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `id=<?= $id ?>&status=${newStatus}`
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Update UI
                currentStatus = newStatus;
                switchLabel.innerHTML = newStatus === 'active' 
                    ? '<span class="text-success">● Aktif</span>'
                    : '<span class="text-danger">● Nonaktif</span>';
                
                // Update badge di statistik
                const statusBadge = document.querySelector('.stat-box:last-child .status-badge');
                if (statusBadge) {
                    if (newStatus === 'active') {
                        statusBadge.className = 'status-badge bg-status-active';
                        statusBadge.textContent = 'AKTIF';
                    } else {
                        statusBadge.className = 'status-badge bg-status-inactive';
                        statusBadge.textContent = 'NONAKTIF';
                    }
                }
                
                // Tampilkan notifikasi sukses
                showToast('success', `Status berhasil diubah menjadi ${newStatus === 'active' ? 'AKTIF' : 'NONAKTIF'}`);
            } else {
                // Kembalikan ke status semula
                checkbox.checked = currentStatus === 'active';
                switchLabel.innerHTML = currentStatus === 'active' 
                    ? '<span class="text-success">● Aktif</span>'
                    : '<span class="text-danger">● Nonaktif</span>';
                
                showToast('danger', data.message || 'Gagal mengubah status');
            }
            isChanging = false;
        })
        .catch(error => {
            // Kembalikan ke status semula
            checkbox.checked = currentStatus === 'active';
            switchLabel.innerHTML = currentStatus === 'active' 
                ? '<span class="text-success">● Aktif</span>'
                : '<span class="text-danger">● Nonaktif</span>';
            
            showToast('danger', 'Terjadi kesalahan jaringan');
            isChanging = false;
        });
    }

    // Fungsi untuk menampilkan toast notification
    function showToast(type, message) {
        let container = document.querySelector('.toast-container');
        if (!container) {
            container = document.createElement('div');
            container.className = 'toast-container';
            document.body.appendChild(container);
        }
        
        const toastId = 'toast-' + Date.now();
        const icon = type === 'success' ? 'bi-check-circle' : 'bi-exclamation-triangle';
        const bgColor = type === 'success' ? 'success' : 'danger';
        
        const toast = document.createElement('div');
        toast.className = `toast show`;
        toast.id = toastId;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', 'assertive');
        toast.setAttribute('aria-atomic', 'true');
        
        toast.innerHTML = `
            <div class="toast-header bg-${bgColor} text-white">
                <i class="bi ${icon} me-2"></i>
                <strong class="me-auto">${type === 'success' ? 'Sukses' : 'Error'}</strong>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body">
                ${message}
            </div>
        `;
        
        container.appendChild(toast);
        
        // Auto remove setelah 5 detik
        setTimeout(() => {
            if (document.getElementById(toastId)) {
                const bsToast = bootstrap.Toast.getOrCreateInstance(toast);
                bsToast.hide();
                toast.addEventListener('hidden.bs.toast', function () {
                    toast.remove();
                });
            }
        }, 5000);
    }

    </script>
    
    <?php 
    require_once __DIR__ . '/../partials/footer.php';
    ?>
</body>
</html>



