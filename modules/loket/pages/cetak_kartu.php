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

// AUTH: hanya role loket (2)
requireRole(2);

$nama_user   = $_SESSION['nama'] ?? 'Petugas Loket';
$page_title  = "Cetak Kartu Pasien - Puskesmas";
$active_menu = "cetak_kartu";

/* ===============================
   SEARCH PASIEN
================================ */
$keyword = trim($_GET['q'] ?? '');
$pasien  = null;
$error   = '';
$success = '';

if ($keyword !== '') {
    $keyword = mysqli_real_escape_string($koneksi, $keyword);
    
    $sql = "
        SELECT p.*, 
               DATE_FORMAT(p.tgl_lahir, '%d-%m-%Y') as tgl_lahir_formatted,
               DATE_FORMAT(p.created_at, '%d-%m-%Y') as tanggal_daftar
        FROM pasien p
        WHERE p.no_rm = ?
           OR p.no_telp = ?
           OR p.nik = ?
           OR p.nama LIKE ?
        LIMIT 1
    ";
    
    $stmt = mysqli_prepare($koneksi, $sql);
    if ($stmt) {
        $like = "%$keyword%";
        mysqli_stmt_bind_param($stmt, "ssss", $keyword, $keyword, $keyword, $like);
        
        if (mysqli_stmt_execute($stmt)) {
            $res = mysqli_stmt_get_result($stmt);
            if ($row = mysqli_fetch_assoc($res)) {
                $pasien = $row;
                $success = "Pasien ditemukan!";
            } else {
                $error = "Pasien tidak ditemukan dengan kata kunci: '" . htmlspecialchars($keyword) . "'";
            }
        } else {
            $error = "Terjadi kesalahan saat mencari pasien.";
        }
        mysqli_stmt_close($stmt);
    } else {
        $error = "Terjadi kesalahan pada query.";
    }
}

/* ===============================
   FORMAT DATA PASIEN
================================ */
$jk_text = '-';
$umur    = '-';
$tanggal_lahir = '-';

if ($pasien) {
    switch ($pasien['jk']) {
        case 'L': $jk_text = 'LAKI-LAKI'; break;
        case 'P': $jk_text = 'PEREMPUAN'; break;
        default: $jk_text = '-';
    }
    
    if (!empty($pasien['tgl_lahir']) && $pasien['tgl_lahir'] != '0000-00-00') {
        try {
            $birthDate = new DateTime($pasien['tgl_lahir']);
            $today = new DateTime();
            $diff = $today->diff($birthDate);
            $umur = $diff->y . ' TAHUN';
            
            if ($diff->m > 0) {
                $umur .= ' ' . $diff->m . ' BULAN';
            }
            
            $tanggal_lahir = $pasien['tgl_lahir_formatted'];
        } catch (Exception $e) {
            $umur = '-';
            $tanggal_lahir = '-';
        }
    }
}

/* ===============================
   DATA PUSKESMAS
================================ */
$nama_puskesmas = 'Puskesmas';
$q_pk = mysqli_query($koneksi, "SELECT nama_puskesmas FROM puskesmas LIMIT 1");
if ($pk = mysqli_fetch_assoc($q_pk)) {
    $nama_puskesmas = $pk['nama_puskesmas'];
}

/* ===============================
   QR CODE & PUBLIC URL
================================ */
$public_sakit_url = '';
$qr_api_url = '';

if ($pasien) {
    // URL halaman verifikasi publik
    $base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'];
    $public_sakit_url = BASE_URL . "/public/sakit/index.php?rm=" . urlencode($pasien['no_rm']);
    
    // QR Code API URL
    $qr_api_url = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($public_sakit_url);
}

require_once __DIR__ . '/../partials/header.php';
?>

<style>
/* ===============================
   RESET & BASE - SAMA DENGAN DATA PASIEN
================================ */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    background-color: #f8fafc;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    color: #334155;
    line-height: 1.5;
}

.main-container {
    width: 100%;
    max-width: 100%;
    padding: 0;
    margin: 0;
}

.content-wrapper {
    padding: 24px;
    width: 100%;
}

/* ===============================
   WARNA UTAMA - TEMA KESEHATAN
================================ */
:root {
    --hijau-tua: #0f766e;
    --hijau-sedang: #14b8a6;
    --hijau-muda: #5eead4;
    --hijau-sangat-muda: #ccfbf1;
    --hijau-gelap: #115e59;
    --biru-kesehatan: #0ea5e9;
    --biru-muda: #7dd3fc;
    --putih: #ffffff;
    --abu-abu: #f8fafc;
    --abu-abu-gelap: #64748b;
}

/* ===============================
   PAGE HEADER - SESUAI DATA PASIEN
================================ */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 32px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
    background: none;
    border-radius: 0;
    box-shadow: none;
    position: static;
    overflow: visible;
    padding: 0;
    margin-bottom: 24px;
}

.page-header::before,
.page-header::after {
    display: none;
}

.header-title {
    display: flex;
    flex-direction: column;
}

.page-title {
    font-size: 1.75rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 12px;
    background: none;
    color: #1e293b;
    padding: 0;
}

.page-subtitle {
    color: #64748b;
    font-size: 0.95rem;
    opacity: 1;
    position: static;
    z-index: auto;
}

/* ===============================
   SEARCH SECTION - SESUAI DATA PASIEN
================================ */
.search-section {
    background: white;
    border-radius: 10px;
    padding: 24px;
    margin-bottom: 24px;
    border: 1px solid #e2e8f0;
    box-shadow: none;
}

.search-title {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.search-title i {
    color: var(--hijau-tua);
    font-size: 1.1rem;
}

.search-title {
    font-size: 1.1rem;
    color: #1e293b;
    margin: 0;
    font-weight: 600;
}

/* ===============================
   FORM STYLING - SESUAI DATA PASIEN
================================ */
.form-control-lg {
    padding: 12px 16px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.95rem;
    transition: all 0.2s;
    width: 100%;
    background: white;
}

.form-control-lg:focus {
    outline: none;
    border-color: var(--hijau-sedang);
    box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
}

.btn-search {
    padding: 12px 24px;
    background: var(--hijau-tua);
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.95rem;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: auto;
    width: 100%;
}

.btn-search:hover {
    background: var(--hijau-gelap);
    transform: translateY(-1px);
    color: white;
}

/* ===============================
   ALERTS - SESUAI DATA PASIEN
================================ */
.alert-custom {
    border-radius: 8px;
    padding: 16px;
    margin-top: 16px;
    border: 1px solid;
    border-left: 4px solid;
}

.alert-success {
    background: #f0fdf4;
    border-color: #bbf7d0;
    border-left-color: #22c55e;
    color: #166534;
}

.alert-warning {
    background: #fffbeb;
    border-color: #fde68a;
    border-left-color: #f59e0b;
    color: #92400e;
}

/* ===============================
   CONTENT CARDS - SESUAI DATA PASIEN
================================ */
.content-card {
    background: white;
    border-radius: 10px;
    padding: 24px;
    border: 1px solid #e2e8f0;
    height: 100%;
    box-shadow: none;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}

.card-title {
    font-size: 1.1rem;
    color: #1e293b;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    font-weight: 600;
}

/* ===============================
   PATIENT DATA GRID - SESUAI DATA PASIEN
================================ */
.patient-data {
    display: flex;
    flex-direction: column;
    gap: 0;
}

.data-row {
    display: flex;
    padding: 12px 0;
    border-bottom: 1px solid #f1f5f9;
    margin-bottom: 0;
}

.data-label {
    width: 180px;
    font-weight: 600;
    color: #475569;
    font-size: 0.9rem;
    display: flex;
    align-items: center;
    gap: 8px;
}

.data-value {
    flex: 1;
    font-weight: 500;
    color: #334155;
    font-size: 0.95rem;
}

.rm-badge {
    background: var(--hijau-sangat-muda);
    color: var(--hijau-tua);
    padding: 6px 12px;
    border-radius: 6px;
    font-weight: 600;
    font-size: 0.85rem;
    border: 1px solid var(--hijau-muda);
}

/* ===============================
   KARTU PREVIEW - DESAIN MODERN TEMA KESEHATAN
================================ */
.kartu-container {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    align-items: flex-start;
    gap: 30px;
    min-height: 400px;
    padding: 30px;
    background: #f8fafc;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    margin-bottom: 24px;
}

.kartu-pasien {
    width: 90mm;
    height: 57mm;
    background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%);
    border-radius: 12px;
    position: relative;
    overflow: hidden;
    font-family: 'Segoe UI', 'Arial', sans-serif;
    box-shadow: 0 8px 25px rgba(15, 118, 110, 0.15);
    border: 2px solid var(--hijau-sedang);
    padding: 0;
    display: flex;
    flex-direction: column;
}

/* HEADER KARTU */
.kartu-header {
    background: linear-gradient(135deg, var(--hijau-tua) 0%, var(--hijau-gelap) 100%);
    padding: 12px 15px;
    color: white;
    text-align: center;
    border-radius: 10px 10px 0 0;
}

.kartu-header h4 {
    font-size: 14px;
    font-weight: 700;
    margin: 0;
    letter-spacing: 0.8px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    text-shadow: 0 1px 2px rgba(0,0,0,0.2);
}

.kartu-header h4 i {
    font-size: 18px;
}

/* BODY KARTU */
.kartu-body {
    padding: 15px;
    flex: 1;
    display: flex;
    flex-direction: column;
}

.kartu-row {
    display: flex;
    margin-bottom: 8px;
    font-size: 12px;
    align-items: flex-start;
}

.kartu-row .label {
    width: 75px;
    font-weight: 600;
    color: var(--hijau-tua);
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
}

.kartu-row .value {
    flex: 1;
    color: #1e293b;
    font-weight: 500;
    font-size: 12px;
    padding-left: 5px;
    word-break: break-word;
}

/* SEPARATOR */
.kartu-separator {
    height: 1px;
    background: linear-gradient(to right, transparent, var(--hijau-muda), transparent);
    margin: 4px 0 16px;
    width: 100%;
}


/* BARCODE SECTION */
.kartu-barcode {
    position: absolute;
    right: 10px;
    bottom: 35px; /* Posisi di tengah antara separator dan footer */
    padding: 2px 4px;
    background: white;
    border-radius: 3px;
    box-shadow: 0 1px 4px rgba(0,0,0,0.08);
    display: flex;
    flex-direction: column;
    align-items: center;
    border: 1px solid #e2e8f0;
    z-index: 20;
}

.kartu-barcode img {
    height: 24px; /* Dikecilkan dari 34px ke 24px */
    width: auto;
    display: block;
    opacity: 1;
}

/* KARTU BELAKANG - PREMIUM UNIFIED */
.kartu-back {
    background: linear-gradient(135deg, var(--hijau-tua) 0%, var(--hijau-gelap) 100%) !important;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: white;
    text-align: center;
    padding: 0;
    border: 2px solid var(--hijau-sedang) !important;
    position: relative;
    overflow: hidden;
}

/* Identical Header for Back Side to make them harmonious */
.kartu-back .back-header {
    width: 100%;
    padding: 12px 15px;
    background: rgba(255, 255, 255, 0.1);
    backdrop-filter: blur(5px);
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.kartu-back .back-header h4 {
    font-size: 14px; /* Sama dengan header depan */
    font-weight: 700;
    margin: 0;
    letter-spacing: 0.8px; /* Sama dengan header depan */
    text-shadow: 0 1px 2px rgba(0,0,0,0.2);
}

.kartu-back .qr-section {
    flex: 1;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 10px 20px;
    gap: 8px;
}

.kartu-back .qr-container {
    background: white;
    padding: 8px;
    border-radius: 12px;
    box-shadow: 0 8px 30px rgba(0,0,0,0.3);
    border: 3px solid var(--hijau-muda);
}

.kartu-back .qr-container img {
    width: 70px;
    height: 70px;
    display: block;
}

.kartu-back .back-text {
    font-size: 14px;
    font-weight: 800;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: #ffffff;
    text-shadow: 0 1px 3px rgba(0,0,0,0.3);
}

.kartu-back .back-subtext {
    font-size: 9px;
    opacity: 0.9;
    color: #ecfdf5;
    max-width: 90%;
    line-height: 1.2;
}

.kartu-back .back-footer {
    width: 100%;
    padding: 10px 15px;
    background: var(--hijau-sangat-muda);
    color: var(--hijau-tua);
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 1px;
    text-align: center;
}

/* QR CODE SECTION */
.kartu-qr {
    position: absolute;
    left: 15px;
    bottom: 25px;
    padding: 5px;
    background: white;
    border-radius: 4px;
    border: 1px solid var(--hijau-muda);
    box-shadow: 0 2px 5px rgba(0,0,0,0.05);
    z-index: 20;
}

.kartu-qr img {
    height: 45px;
    width: 45px;
    display: block;
}

.qr-label {
    font-size: 7px;
    text-align: center;
    color: var(--hijau-tua);
    font-weight: 700;
    margin-top: 2px;
    display: block;
}

/* FOOTER KARTU */
.kartu-footer {
    padding: 10px 15px;
    background: var(--hijau-sangat-muda);
    border-top: 1px solid var(--hijau-muda);
    border-radius: 0 0 10px 10px;
    text-align: center;
}

.kartu-note {
    display: block;
    text-align: center;
    font-size: 9px;
    color: var(--hijau-gelap);
    margin: 0;
    font-style: italic;
    line-height: 1.3;
    font-weight: 600; /* Tambah weight agar lebih jelas */
}

/* LOGO/ICON KARTU - HIDDEN */
.kartu-icon {
    display: none; /* Disembunyikan */
}

/* ===============================
   PRINT CONTROLS - SESUAI DATA PASIEN
================================ */
.print-controls {
    margin-top: 24px;
    text-align: center;
    padding-top: 20px;
    border-top: 1px solid #e2e8f0;
}

.btn-print {
    padding: 12px 28px;
    background: linear-gradient(135deg, var(--hijau-tua) 0%, var(--hijau-gelap) 100%);
    color: white;
    border: none;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.95rem;
    cursor: pointer;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    box-shadow: 0 4px 12px rgba(15, 118, 110, 0.2);
}

.btn-print:hover {
    background: linear-gradient(135deg, var(--hijau-gelap) 0%, var(--hijau-tua) 100%);
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(15, 118, 110, 0.3);
    color: white;
}

/* ===============================
   EMPTY STATE - SESUAI DATA PASIEN
================================ */
.empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 60px 24px;
    text-align: center;
    background: white;
    border-radius: 10px;
    border: 1px solid #e2e8f0;
}

.empty-state i {
    font-size: 3rem;
    color: #cbd5e1;
    margin-bottom: 16px;
}

.empty-state h4 {
    color: #1e293b;
    margin-bottom: 8px;
    font-size: 1.2rem;
}

.empty-state p {
    color: #64748b;
    margin-bottom: 24px;
    max-width: 400px;
    line-height: 1.5;
}

/* ===============================
   Barcode Not Found Warning
================================ */
.barcode-warning {
    background: #fef3c7;
    border: 1px solid #fde68a;
    color: #92400e;
    padding: 10px;
    border-radius: 6px;
    font-size: 12px;
    margin-top: 10px;
    text-align: center;
}

/* ===============================
   MAIN CONTAINER - SAMA DENGAN DATA PASIEN
 ================================ */
.main-container {
    width: 100%;
    max-width: 100%;
    padding: 0;
    margin: 0;
}

.content-wrapper {
    padding: 24px;
    width: 100%;
}
/* ===============================
   RESPONSIVE - SAMA DENGAN DATA PASIEN
================================ */
@media (max-width: 1024px) {
    .content-wrapper {
        padding: 20px;
    }
    
    .search-section, .content-card {
        padding: 20px;
    }
    
    .patient-data {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .content-wrapper {
        padding: 16px;
    }
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }
    
    .card-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }
    
    .data-row {
        flex-direction: column;
        gap: 4px;
    }
    
    .data-label {
        width: 100%;
    }
    
    .kartu-container {
        min-height: 350px;
    }
    
    .kartu-pasien {
        transform: scale(0.95);
    }
}

@media (max-width: 480px) {
    .page-title {
        font-size: 1.5rem;
    }
    
    .search-section, .content-card {
        padding: 16px;
    }
    
    .kartu-pasien {
        width: 100%;
        max-width: 90mm;
        height: auto;
        min-height: 57mm;
        transform: scale(0.9);
    }
    
    .kartu-container {
        min-height: 300px;
        padding: 10px;
    }
}

/* ===============================
   PRINT STYLES - OPTIMIZED
================================ */
@media print {
    /* Hide elements */
    .no-print {
        display: none !important;
    }
    
    /* Ensure colors print correctly */
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
    }
    
    /* Page settings */
    @page {
        margin: 10mm;
        size: A4 portrait;
    }
    
    /* Body */
    body {
        background: white !important;
        margin: 0;
        padding: 0;
    }
    
    /* Container */
    .main-container,
    .content-wrapper {
        max-width: 100% !important;
        padding: 0 !important;
        margin: 0 !important;
    }
    
    /* Kartu container */
    .kartu-container {
        background: white !important;
        border: none !important;
        padding: 10mm !important;
        min-height: auto !important;
        display: flex !important;
        flex-wrap: wrap !important;
        gap: 10mm !important;
        justify-content: center !important;
    }
    
    /* Kartu pasien - pastikan ukuran tetap */
    .kartu-pasien {
        width: 90mm !important;
        height: 57mm !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        margin: 0 !important;
        flex-shrink: 0 !important;
    }
    
    /* Kartu belakang - page break */
    .kartu-back {
        page-break-before: auto !important;
        margin-top: 0 !important;
    }
    
    /* Pastikan barcode tidak terpotong */
    .kartu-barcode {
        position: absolute !important;
        right: 10px !important;
        bottom: 35px !important;
        max-width: calc(100% - 20px) !important;
    }
    
    /* Pastikan QR tidak terpotong */
    .kartu-qr {
        position: absolute !important;
        left: 15px !important;
        bottom: 25px !important;
        max-width: 60px !important;
    }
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

.search-section,
.content-card {
    border-radius: var(--loket-surface-radius);
    border: 1px solid var(--loket-border);
    box-shadow: var(--loket-surface-shadow);
}

.card-header {
    border-bottom: 1px solid var(--loket-border);
}
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid animate-in">
        <!-- PAGE HEADER -->
        <div class="page-header">
            <div class="header-title">
                <h1 class="page-title">
                    <i class="bi bi-printer-fill"></i> Cetak Kartu Pasien
                </h1>
                <p class="page-subtitle">Cari pasien untuk mencetak kartu identitas berobat</p>
            </div>
        </div>
        
        <!-- SEARCH SECTION -->
        <div class="search-section no-print">
            <div class="search-title">
                <i class="bi bi-search-heart"></i> Pencarian Pasien
            </div>
            
            <form method="get" class="row g-3">
                <div class="col-lg-10 col-md-9 col-sm-12">
                    <input type="text" 
                           name="q" 
                           class="form-control form-control-lg" 
                           placeholder="Masukkan No RM, Nama, No HP, atau NIK..."
                           value="<?= htmlspecialchars($keyword) ?>"
                           autocomplete="off"
                           autofocus>
                </div>
                <div class="col-lg-2 col-md-3 col-sm-12 d-grid">
                    <button type="submit" class="btn btn-search">
                        <i class="bi bi-search me-2"></i> Cari Pasien
                    </button>
                </div>
            </form>
            
            <!-- ALERTS -->
            <?php if($success && $pasien): ?>
                <div class="alert alert-success alert-custom">
                    <i class="bi bi-check-circle-fill fa-lg"></i>
                    <div>
                        <strong>Berhasil!</strong> <?= $success ?>
                        <div class="mt-2">Kartu pasien siap dicetak.</div>
                    </div>
                </div>
            <?php elseif($error): ?>
                <div class="alert alert-warning alert-custom">
                    <i class="bi bi-exclamation-triangle-fill fa-lg"></i>
                    <div>
                        <strong>Perhatian!</strong> <?= $error ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        
        <?php if($pasien): 
            // Cek apakah barcode sudah ada - path yang sama dengan data_pasien.php
            $barcode_filename = $pasien['no_rm'] . '.png';
            $barcode_storage_path = $ROOT . '/storage/barcode_images/' . $barcode_filename;
            
            // Path untuk web - dari modules/pages ke storage/barcode_images
            $barcode_web_path = '../../../storage/barcode_images/' . $barcode_filename;
            
            // Cek apakah file barcode sudah ada
            $barcode_exists = file_exists($barcode_storage_path);
            
            // Jika tidak ada, coba generate seperti di data_pasien.php
            if (!$barcode_exists) {
                // Pastikan folder barcode_images ada
                $barcode_dir = $ROOT . '/storage/barcode_images/';
                if (!is_dir($barcode_dir)) {
                    mkdir($barcode_dir, 0777, true);
                }
                
                // Include barcode generator
                require_once $ROOT . '/app/barcode/barcode.php';
                
                // Generate barcode
                barcode($barcode_storage_path, $pasien['no_rm']);
                $barcode_exists = file_exists($barcode_storage_path);
            }

            // QR Code untuk Surat Keterangan Sakit
            $no_rm_val = $pasien['no_rm'] ?? '';
            $public_sakit_url = BASE_URL . "/public/sakit/index.php?rm=" . $no_rm_val;
            $qr_api_url = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($public_sakit_url);
        ?>
        <!-- CONTENT SECTION -->
        <div class="row g-4 no-print">
            <!-- PATIENT DATA -->
            <div class="col-lg-5 col-md-12">
                <div class="content-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-person-vcard"></i> Data Pasien
                        </h3>
                        <span class="rm-badge">RM <?= htmlspecialchars($pasien['no_rm']) ?></span>
                    </div>
                    
                    <div class="patient-data">
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-person-badge"></i> No. Rekam Medis</span>
                            <span class="data-value"><?= htmlspecialchars($pasien['no_rm']) ?></span>
                        </div>
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-person"></i> Nama Lengkap</span>
                            <span class="data-value"><?= htmlspecialchars($pasien['nama']) ?></span>
                        </div>
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-gender-ambiguous"></i> Jenis Kelamin</span>
                            <span class="data-value"><?= htmlspecialchars($jk_text) ?></span>
                        </div>
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-calendar-heart"></i> Tanggal Lahir</span>
                            <span class="data-value"><?= htmlspecialchars($tanggal_lahir) ?></span>
                        </div>
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-calendar-check"></i> Umur</span>
                            <span class="data-value"><?= htmlspecialchars($umur) ?></span>
                        </div>
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-phone"></i> No. Telepon</span>
                            <span class="data-value"><?= htmlspecialchars($pasien['no_telp'] ?: '-') ?></span>
                        </div>
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-card-text"></i> NIK</span>
                            <span class="data-value"><?= htmlspecialchars($pasien['nik'] ?: '-') ?></span>
                        </div>
                        <div class="data-row">
                            <span class="data-label"><i class="bi bi-geo-alt"></i> Alamat</span>
                            <span class="data-value"><?= htmlspecialchars($pasien['alamat'] ?: '-') ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- CARD PREVIEW -->
            <div class="col-lg-7 col-md-12">
                <div class="content-card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="bi bi-card-checklist"></i> Preview Kartu
                        </h3>
                        <span class="rm-badge"><?= $barcode_exists ? 'Siap Dicetak' : 'Barcode Tidak Ditemukan' ?></span>
                    </div>
                    
                    <div class="kartu-container">
                        <div class="kartu-pasien">
                            <!-- Icon kecil di pojok kanan atas -->
                            <div class="kartu-icon">
                                <i class="bi bi-heart-pulse"></i>
                            </div>
                            
                            <!-- Header Kartu -->
                            <div class="kartu-header">
                                <h4><i class="bi bi-hospital"></i> KARTU PASIEN <?= strtoupper($nama_puskesmas) ?></h4>
                            </div>
                            
                            <!-- Body Kartu -->
                            <div class="kartu-body">
                                <div class="kartu-row">
                                    <span class="label">No. RM</span>
                                    <span class="value"><?= htmlspecialchars($pasien['no_rm']) ?></span>
                                </div>

                                <div class="kartu-row">
                                    <span class="label">Nama</span>
                                    <span class="value"><?= htmlspecialchars($pasien['nama']) ?></span>
                                </div>

                                <?php if (!empty($pasien['nik'])): ?>
                                <div class="kartu-row">
                                    <span class="label">NIK</span>
                                    <span class="value"><?= htmlspecialchars($pasien['nik']) ?></span>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Separator -->
                                <div class="kartu-separator"></div>

                                <!-- Barcode -->
                                <div class="kartu-barcode" style="margin-left: auto;">
                                    <img src="<?= $barcode_web_path ?>" 
                                        alt="Barcode <?= htmlspecialchars($pasien['no_rm']) ?>">
                                </div>
                            </div>
                            
                            <!-- Footer Kartu -->
                            <div class="kartu-footer">
                                <small class="kartu-note">
                                    <i class="bi bi-info-circle"></i> Simpan kartu ini untuk berobat kembali
                                </small>
                            </div>
                        </div>

                        <!-- KARTU PASIEN (BELAKANG) -->
                        <div class="kartu-pasien kartu-back">
                            <div class="back-header">
                                <h4 style="margin:0; font-size:11px; letter-spacing:1px; color:rgba(255,255,255,0.9)">
                                    VERIFIKASI DIGITAL
                                </h4>
                            </div>
                            <div class="qr-section">
                                <div class="qr-container" style="padding: 5px; border-radius: 10px; border-width: 2px;">
                                    <img src="<?= $qr_api_url ?>" alt="QR Surat Sakit" style="width: 70px; height: 70px;">
                                </div>
                                <div class="back-text" style="font-size: 13px;">Akses Surat Sakit Disini</div>
                                <div class="back-subtext" style="font-size: 8.5px;">Pindai kode QR untuk melihat dan mengunduh<br>surat keterangan sakit digital Anda</div>
                            </div>
                            <div class="back-footer">
                                SISTEM INFORMASI PUSKESMAS SEKBAN
                            </div>
                        </div>
                    </div>
                    
                        <!-- PRINT CONTROLS -->
                        <div class="print-controls">


                            <button onclick="cetakKartu()" class="btn-print" <?= !$barcode_exists ? 'disabled' : '' ?>>
                            <i class="bi bi-printer me-2"></i> 
                            <?= $barcode_exists ? 'Cetak Kartu Pasien' : 'Barcode Tidak Tersedia' ?>
                        </button>
                        <div class="mt-3 text-muted small">
                            <i class="bi bi-info-circle me-1"></i>
                            Kartu akan dicetak 1 salinan (ukuran: 90mm x 57mm).
                        </div>
                        <?php if (!$barcode_exists): ?>
                        <div class="mt-2 alert alert-warning">
                            <i class="bi bi-exclamation-triangle me-2"></i>
                            Barcode tidak ditemukan. Sistem mencoba membuat barcode baru.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- PRINT AREA (Hidden) - SAMA PERSIS DENGAN PREVIEW -->
        <div id="printArea" style="display: none;">
            <div class="kartu-pasien kartu-print">
                <!-- Icon kecil di pojok kanan atas -->
                <div class="kartu-icon-print">
                    <i class="bi bi-heart-pulse"></i>
                </div>
                
                <!-- Header Kartu -->
                <div class="kartu-header-print">
                    <h4><i class="bi bi-hospital"></i> KARTU PASIEN <?= strtoupper($nama_puskesmas) ?></h4>
                </div>
                
                <!-- Body Kartu -->
                <div class="kartu-body-print">
                    <div class="kartu-row-print">
                        <span class="label-print">No. RM</span>
                        <span class="value-print"><?= htmlspecialchars($pasien['no_rm']) ?></span>
                    </div>

                    <div class="kartu-row-print">
                        <span class="label-print">Nama</span>
                        <span class="value-print"><?= htmlspecialchars($pasien['nama']) ?></span>
                    </div>

                    <?php if (!empty($pasien['nik'])): ?>
                    <div class="kartu-row-print">
                        <span class="label-print">NIK</span>
                        <span class="value-print"><?= htmlspecialchars($pasien['nik']) ?></span>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Separator -->
                    <div class="kartu-separator-print"></div>

                    <!-- Barcode -->
                    <div class="kartu-barcode-print" style="margin-left: auto;">
                        <?php 
                        $print_barcode_src = $barcode_web_path;
                        ?>
                        <img src="<?= $print_barcode_src ?>" 
                            alt="Barcode <?= htmlspecialchars($pasien['no_rm']) ?>">
                    </div>

                </div>
                
                <!-- Footer Kartu -->
                <div class="kartu-footer-print">
                    <small class="kartu-note-print">
                        Simpan kartu ini untuk berobat kembali
                    </small>
                </div>
            </div>

            <!-- BACK SIDE PRINT (RE-DESIGNED) -->
            <div class="kartu-pasien kartu-back-print">
                <div class="back-header-print">
                    <h4 style="margin:0; font-size:11px; letter-spacing:1px; color:rgba(255,255,255,0.9); text-align:center;">
                        VERIFIKASI DIGITAL
                    </h4>
                </div>
                <div class="qr-section-print" style="padding: 5px 20px;">
                    <div class="qr-container-print" style="padding: 5px !important; border-width: 2px !important;">
                        <img src="<?= $qr_api_url ?>" alt="QR Surat Sakit" style="width: 70px !important; height: 70px !important;">
                    </div>
                    <div class="back-text-print" style="font-size: 13pt !important;">Akses Surat Sakit Disini</div>
                    <div class="back-subtext-print" style="font-size: 8pt !important;">Pindai kode QR untuk melihat dan mengunduh surat keterangan istirahat sakit digital Anda</div>
                </div>
                <div class="back-footer-print">
                    SISTEM INFORMASI PUSKESMAS SEKBAN
                </div>
            </div>
        </div>
        
        <?php else: ?>
        <!-- EMPTY STATE -->
        <div class="content-card">
            <div class="empty-state">
                <i class="bi bi-credit-card-2-front"></i>
                <h4>Kartu Pasien Puskesmas</h4>
                <p>Cari pasien terlebih dahulu untuk menampilkan dan mencetak kartu identitas berobat</p>
               
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
// Fungsi untuk mencetak kartu
function cetakKartu() {
    // Tampilkan loading
    const printBtn = document.querySelector('.btn-print');
    const originalHTML = printBtn.innerHTML;
    printBtn.innerHTML = '<i class="bi bi-hourglass-split me-2"></i> Mempersiapkan cetakan...';
    printBtn.disabled = true;
    
    // Ambil konten untuk print
    const printContent = document.getElementById('printArea').innerHTML;
    
    // Buat window baru untuk print setelah delay 500ms
    setTimeout(() => {
        const printWindow = window.open('', '_blank', 'width=800,height=600');
        
        printWindow.document.write(`
            <!DOCTYPE html>
            <html>
            <head>
                <title>Cetak Kartu Pasien - <?= htmlspecialchars($pasien['nama'] ?? '') ?></title>
                <style>
                    @page {
                        margin: 15mm;
                        size: A4 portrait;
                    }
                    
                    body {
                        font-family: 'Segoe UI', 'Arial', sans-serif;
                        margin: 0;
                        padding: 0;
                        background: white;
                        color: #000;
                        font-size: 12pt;
                    }
                    
                    /* GAYA KARTU UNTUK PRINT - SAMA PERSIS DENGAN PREVIEW */
                    .kartu-pasien {
                        width: 90mm;
                        height: 57mm;
                        background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%) !important;
                        border-radius: 12px;
                        border: 2px solid #14b8a6 !important;
                        box-shadow: 0 8px 25px rgba(15, 118, 110, 0.15);
                        margin: 10mm auto; /* Reduced margin */
                        padding: 0;
                        position: relative;
                        overflow: hidden;
                        font-family: 'Segoe UI', 'Arial', sans-serif;
                        display: flex;
                        flex-direction: column;
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                        page-break-inside: avoid;
                        break-inside: avoid;
                    }
                    
                    /* HEADER PRINT - SAMA PERSIS */
                    .kartu-header-print {
                        background: linear-gradient(135deg, #0f766e 0%, #115e59 100%) !important;
                        padding: 12px 15px;
                        color: white !important;
                        text-align: center;
                        border-radius: 10px 10px 0 0;
                    }
                    
                    .kartu-header-print h4 {
                        font-size: 14px;
                        font-weight: 700;
                        margin: 0;
                        letter-spacing: 0.8px;
                    }
                    
                    /* BODY PRINT - SAMA PERSIS */
                    .kartu-body-print {
                        padding: 15px;
                        flex: 1;
                        display: flex;
                        flex-direction: column;
                    }
                    
                    .kartu-row-print {
                        display: flex;
                        margin-bottom: 8px;
                        font-size: 12px;
                        align-items: flex-start;
                    }
                    
                    .kartu-row-print .label-print {
                        width: 75px;
                        font-weight: 600;
                        color: #0f766e;
                        font-size: 11px;
                        text-transform: uppercase;
                        letter-spacing: 0.3px;
                    }
                    
                    .kartu-row-print .value-print {
                        flex: 1;
                        color: #1e293b;
                        font-weight: 500;
                        font-size: 12px;
                        padding-left: 5px;
                        word-break: break-word;
                    }
                    
                    /* SEPARATOR PRINT - SAMA PERSIS */
                    .kartu-separator-print {
                        height: 1px;
                        background: linear-gradient(to right, transparent, #5eead4, transparent);
                        margin: 4px 0 16px;
                        width: 100%;
                    }
                    
                    /* BARCODE PRINT - SAMA PERSIS */
                    .kartu-barcode-print {
                        position: absolute;
                        right: 15px;
                        bottom: 35px; /* Sync with UI: 35px */
                        padding: 2px 4px;
                        background: white !important;
                        border-radius: 3px !important;
                        box-shadow: 0 1px 4px rgba(0,0,0,0.08) !important;
                        display: flex !important;
                        flex-direction: column !important;
                        align-items: center !important;
                        border: 1px solid #e2e8f0 !important;
                        z-index: 20;
                    }
                    
                    .kartu-barcode-print img {
                        height: 24px !important; /* Sync with UI: 24px */
                        width: auto !important;
                        display: block !important;
                        opacity: 1;
                    }
                    
                    .barcode-text-print {
                        font-size: 10px;
                        letter-spacing: 1px;
                        text-align: center;
                        margin-top: 2px;
                        color: #1e293b;
                        font-weight: 600;
                        font-family: monospace;
                        opacity: 0.9;
                    }
                    
                    /* FOOTER PRINT - SAMA PERSIS */
                    .kartu-footer-print {
                        padding: 10px 15px;
                        background: #ccfbf1;
                        border-top: 1px solid #5eead4;
                        border-radius: 0 0 10px 10px;
                        text-align: center;
                    }
                    
                    .kartu-note-print {
                        display: block;
                        text-align: center;
                        font-size: 9px;
                        color: #115e59;
                        margin: 0;
                        font-style: italic;
                        line-height: 1.3;
                    }
                    
                    /* ICON PRINT - DISABLED */
                    .kartu-icon-print {
                        display: none !important;
                    }

                    /* BACK SIDE PREMIUM PRINT STYLES */
                    .kartu-back-print {
                        margin: 10mm auto !important;
                        background: linear-gradient(135deg, #0f766e 0%, #115e59 100%) !important;
                        color: white !important;
                        display: flex !important;
                        flex-direction: column !important;
                        align-items: center !important;
                        justify-content: center !important;
                        text-align: center !important;
                        padding: 0 !important;
                        width: 90mm !important;
                        height: 57mm !important;
                        border-radius: 12px !important;
                        border: 2px solid #14b8a6 !important;
                        box-sizing: border-box !important;
                        -webkit-print-color-adjust: exact !important;
                        page-break-inside: avoid;
                        break-inside: avoid;
                        position: relative;
                        overflow: hidden;
                    }

                    .back-header-print {
                        width: 100%;
                        padding: 15px 0 10px;
                        background: rgba(255, 255, 255, 0.1) !important;
                        border-bottom: 1px solid rgba(255, 255, 255, 0.1) !important;
                    }

                    .qr-section-print {
                        flex: 1;
                        display: flex;
                        flex-direction: column;
                        align-items: center;
                        justify-content: center;
                        padding: 10px 20px;
                        gap: 8px;
                    }

                    .qr-container-print {
                        background: white !important;
                        padding: 8px !important;
                        border-radius: 12px !important;
                        margin-bottom: 10px !important;
                        border: 3px solid #5eead4 !important;
                        box-shadow: 0 8px 30px rgba(0,0,0,0.3) !important;
                    }

                    .qr-container-print img {
                        width: 70px !important;
                        height: 70px !important;
                        display: block !important;
                    }

                    .back-text-print {
                        font-size: 14pt !important;
                        font-weight: 800 !important;
                        text-transform: uppercase !important;
                        color: white !important;
                        letter-spacing: 1px;
                    }

                    .back-subtext-print {
                        font-size: 8.5px !important; /* Sync with UI */
                        opacity: 0.9 !important;
                        margin-top: 5px !important;
                        color: #ecfdf5 !important;
                        max-width: 90%;
                        line-height: 1.2;
                    }

                    .back-footer-print {
                        width: 100%;
                        padding: 10px 15px;
                        background: #ccfbf1 !important;
                        color: #0f766e !important;
                        font-size: 9px !important;
                        font-weight: 700 !important;
                        letter-spacing: 1px !important;
                        text-align: center !important;
                    }
                    
                    @media print {
                        body * {
                            visibility: visible !important;
                        }
                    }
                </style>
            </head>
            <body>
                ${printContent}
                <script>
                    window.onload = function() {
                        setTimeout(() => {
                            window.print();
                            setTimeout(() => {
                                window.close();
                            }, 500);
                        }, 1000);
                    };
                <\/script>
            </body>
            </html>
        `);
        
        printWindow.document.close();
        
        // Restore button state
        setTimeout(() => {
            printBtn.innerHTML = originalHTML;
            printBtn.disabled = false;
        }, 3000);
        
    }, 800);
}

// Auto focus search input
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.querySelector('input[name="q"]');
    if (searchInput && !searchInput.value) {
        searchInput.focus();
    }
});
</script>

        </div> <!-- container-fluid -->
    </div> <!-- content-wrapper -->
</div> <!-- main-container -->

<?php require_once __DIR__ . '/../partials/footer.php'; ?>



