<?php
ob_start(); // LINE 1 - BEGIN OUTPUT BUFFERING
session_start();

$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/barcode/barcode.php';


/* ===============================
   ROLE LOKET
================================ */
requireRole(2);

$nama_user   = $_SESSION['nama'] ?? 'Petugas Loket';
$page_title  = "Loket Pendaftaran Puskesmas";
$active_menu = "pendaftaran";


/* ===============================
   DEFAULT VARIABLE
================================ */
$info    = '';
$error   = '';
$pasien  = null;
$tab = $_POST['tab'] ?? $_GET['tab'] ?? 'lama';

if (!empty($_GET['reset'])) {
    unset($_SESSION['search_results'], $_SESSION['search_keyword'], $_SESSION['selected_pasien_id']);
    $pasien = null;
    $tab = 'lama';
    header("Location: loket.php");
    exit;
}

// Persistensi Pasien Terpilih
if (isset($_SESSION['selected_pasien_id'])) {
    $spid = (int)$_SESSION['selected_pasien_id'];
    $q_persist = mysqli_query($koneksi, "SELECT * FROM pasien WHERE id = $spid");
    if ($q_persist && mysqli_num_rows($q_persist) > 0) {
        $pasien = mysqli_fetch_assoc($q_persist);
    } else {
        unset($_SESSION['selected_pasien_id']);
    }
}


/* ===============================
   GENERATE NO RM - FIXED VERSION
================================ */
function generateNoRM(mysqli $koneksi): string
{
    do {
        $q = mysqli_query(
            $koneksi,
            "SELECT MAX(CAST(SUBSTRING(no_rm, 3) AS UNSIGNED)) AS max_rm FROM pasien WHERE no_rm IS NOT NULL"
        );
        $row = mysqli_fetch_assoc($q);
        
        $next = ((int)($row['max_rm'] ?? 0)) + 1;
        $no_rm = 'RM' . str_pad($next, 4, '0', STR_PAD_LEFT);

        // cek apakah sudah ada
        $cek = mysqli_query(
            $koneksi,
            "SELECT 1 FROM pasien WHERE no_rm = '$no_rm' LIMIT 1"
        );

    } while (mysqli_num_rows($cek) > 0);

    return $no_rm;
}

/**
 * Helper untuk inisial nama
 */
function get_initials($name) {
    if (empty($name)) return 'P';
    $words = explode(' ', trim($name));
    $initials = '';
    foreach (array_slice($words, 0, 2) as $w) {
        if (!empty($w)) $initials .= strtoupper($w[0][0] ?? $w[0]);
    }
    return $initials ?: 'P';
}

/* ===============================
   PASIEN BARU - FIXED
================================ */
if (isset($_POST['action']) && $_POST['action'] === 'baru') {

    /* ===============================
       AMBIL DATA POST
    ================================ */
    $nama           = trim($_POST['nama'] ?? '');
    $nik            = trim($_POST['nik'] ?? '');
    $no_bpjs        = trim($_POST['no_bpjs'] ?? '');
    $tl             = $_POST['tgl_lahir'] ?? null;
    $jk             = $_POST['jk'] ?? null;
    $alamat         = trim($_POST['alamat'] ?? '');
    $nama_wali      = trim($_POST['nama_wali'] ?? '');
    $no_telp        = trim($_POST['no_telp'] ?? '');
    $gol_darah      = trim($_POST['gol_darah'] ?? '');

    /* ===============================
       VALIDASI
    ================================ */
    if ($nama === '') {
        $error = 'Nama wajib diisi.';
        $tab = 'baru';
    } elseif ($nik === '') {
        $error = 'NIK wajib diisi.';
        $tab = 'baru';
    } elseif (!ctype_digit($nik) || strlen($nik) !== 16) {
        $error = 'NIK harus 16 digit angka.';
        $tab = 'baru';
    } else {
        /* ===============================
           NORMALISASI NULL (WAJIB)
        ================================ */
        $nik_val            = $nik;
        $no_bpjs_val        = $no_bpjs !== '' ? $no_bpjs : null;
        $alamat_val         = $alamat !== '' ? $alamat : null;
        $nama_wali_val      = $nama_wali !== '' ? $nama_wali : null;
        $no_telp_val        = $no_telp !== '' ? $no_telp : null;
        $gol_darah_val      = $gol_darah !== '' ? $gol_darah : null;
        $jk_val             = $jk !== '' ? $jk : null;
        $tl_val             = $tl !== '' ? $tl : null;

        /* ===============================
           GENERATE NO RM (WAJIB DI SINI)
        ================================ */
        $no_rm = generateNoRM($koneksi);

        if (!$no_rm) {
            $error = 'Gagal generate No. RM';
            $tab = 'baru';
        } else {
            /* ===============================
               GENERATE BARCODE FILE (FINAL)
            ================================ */

            $barcode_file = $no_rm . '.png';
            $barcode_dir = $ROOT . '/storage/barcode_images';
            $barcode_path = $barcode_dir . '/' . $barcode_file;

            if (!is_dir($barcode_dir)) {
                mkdir($barcode_dir, 0777, true);
            }

            barcode($barcode_path, $no_rm);
            $barcode_generated = file_exists($barcode_path);

            /* ===============================
               INSERT DATABASE (SESUAI DB)
            ================================ */
            $columns = [
                'no_rm',
                'nik',
                'no_bpjs',
                'nama',
                'tgl_lahir',
                'jk',
                'alamat',
                'nama_wali',
                'no_telp',
                'gol_darah'
            ];
            $values = [
                $no_rm,
                $nik_val,
                $no_bpjs_val,
                $nama,
                $tl_val,
                $jk_val,
                $alamat_val,
                $nama_wali_val,
                $no_telp_val,
                $gol_darah_val
            ];

            $columns[] = 'barcode_value';
            $columns[] = 'barcode_image';
            $values[] = $no_rm;
            $values[] = $barcode_file;

            $placeholders = implode(', ', array_fill(0, count($values), '?'));
            $sql = "
                INSERT INTO pasien (
                    " . implode(', ', $columns) . ",
                    is_card_printed, status_pasien, created_at
                ) VALUES (
                    {$placeholders},
                    0, 'active', NOW()
                )
            ";

            $stmt = mysqli_prepare($koneksi, $sql);

            if ($stmt) {
                $types = str_repeat('s', count($values));
                mysqli_stmt_bind_param($stmt, $types, ...$values);

                if (mysqli_stmt_execute($stmt)) {
                    /* ===============================
                       AMBIL DATA PASIEN BARU
                    ================================ */
                    $pasien_id = mysqli_insert_id($koneksi);
                    $q = mysqli_query($koneksi, "SELECT * FROM pasien WHERE id = $pasien_id");
                    $pasien = mysqli_fetch_assoc($q);
                    $_SESSION['selected_pasien_id'] = $pasien_id; // Simpan ke session

                    $info = "✅ Pasien baru berhasil didaftarkan.<br>
                             <strong>No. RM: $no_rm</strong><br>
                             <small>Nama: $nama</small>";

                    $tab = 'lama';
                } else {
                    $error = '❌ Gagal menyimpan pasien: ' . mysqli_error($koneksi);
                    $tab = 'baru';
                }
            } else {
                $error = '❌ Gagal mempersiapkan query: ' . mysqli_error($koneksi);
                $tab = 'baru';
            }
        }
    }
}

/* ===============================
   PASIEN LAMA - SCAN / SEARCH
================================ */
if (isset($_POST['action']) && $_POST['action'] === 'scan') {
    $keyword = trim($_POST['keyword'] ?? '');

    // AUTO-RESET LOGIC: Jika mencari lagi, buang data pasien lama dari session
    unset($_SESSION['selected_pasien_id']);
    $pasien = null;

    if ($keyword !== '') {
        // ===============================
        // NORMALISASI INPUT RM
        // ===============================
        $raw = strtoupper($keyword);

        if (preg_match('/^\d+$/', $raw)) {
            $rm = 'RM' . str_pad($raw, 4, '0', STR_PAD_LEFT);
        } elseif (preg_match('/^RM(\d+)$/', $raw, $m)) {
            $rm = 'RM' . str_pad($m[1], 4, '0', STR_PAD_LEFT);
        } else {
            $rm = $raw;
        }

        $like = "%$keyword%";

        $stmt = mysqli_prepare($koneksi, "
            SELECT *
            FROM pasien
            WHERE status_pasien = 'active'
              AND (
                    no_rm = ?
                 OR barcode_value = ?
                 OR nik = ?
                 OR no_bpjs = ?
                 OR no_telp = ?
                 OR nama LIKE ?
                 OR nama_wali LIKE ?
              )
            ORDER BY
                CASE 
                    WHEN no_rm = ? THEN 1
                    WHEN barcode_value = ? THEN 2
                    ELSE 3
                END,
                CAST(SUBSTRING(no_rm, 3) AS UNSIGNED) ASC
            LIMIT 10
        ");

        if ($stmt) {
            mysqli_stmt_bind_param(
                $stmt,
                'sssssssss',
                $rm,        // exact RM
                $rm,        // barcode exact
                $keyword,   // nik
                $keyword,   // bpjs
                $keyword,   // telp
                $like,      // nama
                $like,      // wali
                $rm,        // priority RM
                $rm         // priority barcode
            );

            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            $results = [];
            while ($row = mysqli_fetch_assoc($result)) {
                $results[] = $row;
            }

            if (count($results) === 1) {
                $pasien = $results[0];
                $_SESSION['selected_pasien_id'] = $pasien['id']; // Simpan ke session
                unset($_SESSION['search_results'], $_SESSION['search_keyword']);
            } elseif (count($results) > 1) {
                $_SESSION['search_results'] = $results;
                $_SESSION['search_keyword'] = $keyword;
            } else {
                $error = 'Pasien tidak ditemukan atau sudah dinonaktifkan.';
            }
        } else {
            $error = 'Gagal mempersiapkan pencarian.';
        }
    } else {
        $error = 'Masukkan kata kunci pencarian.';
    }
}

/* ===============================
   PASIEN LAMA - SELECT PASIEN
================================ */
if (isset($_POST['action']) && $_POST['action'] === 'select_pasien') {
    $pasien_id = (int)($_POST['pasien_id'] ?? 0);
    
        if ($pasien_id) {
            $q = mysqli_query($koneksi, "SELECT * FROM pasien WHERE id = $pasien_id");
            $pasien = mysqli_fetch_assoc($q);
            $_SESSION['selected_pasien_id'] = $pasien_id; // Simpan ke session
            
            if (!$pasien) {
            $error = 'Pasien tidak ditemukan.';
        }
        
        unset($_SESSION['search_results']);
        unset($_SESSION['search_keyword']);
    }
}

/* ===============================
   BUAT KUNJUNGAN
================================ */
if (isset($_POST['action']) && $_POST['action'] === 'kunjungan') {
    $pasien_id = (int)($_POST['pasien_id'] ?? 0);
    $bayar     = $_POST['jenis_pembayaran'] ?? 'umum';
    $keluhan   = trim($_POST['keluhan'] ?? '');
    $bpjs_verified = isset($_POST['bpjs_verified']) && $_POST['bpjs_verified'] === '1';

    if (!in_array($bayar, ['umum', 'bpjs'], true)) {
        $bayar = 'umum';
    }

    if ($pasien_id) {
        if ($bayar === 'bpjs' && !$bpjs_verified) {
            $error = 'BPJS harus diverifikasi terlebih dahulu.';
        } else {
            $stmt = mysqli_prepare($koneksi, 
                "INSERT INTO kunjungan 
                (pasien_id, jenis_pembayaran, keluhan, nomor_antrian, status, tgl_kunjungan) 
                 VALUES (?, ?, ?, NULL, 'menunggu_skrining', NOW())");
            
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "iss", $pasien_id, $bayar, $keluhan);

                if (mysqli_stmt_execute($stmt)) {
                    $info = 'Data kunjungan terkirim ke perawat untuk skrining.';
                    
                    // AUTO-RESET: Kembali ke mode scan setelah berhasil daftar
                    unset($_SESSION['selected_pasien_id'], $_SESSION['search_results'], $_SESSION['search_keyword']);
                    $pasien = null;
                    $tab = 'lama';
                } else {
                    $error = 'Gagal menyimpan kunjungan: ' . mysqli_stmt_error($stmt);
                }
            } else {
                $error = 'Gagal mempersiapkan query kunjungan.';
            }
        }
    } else {
        $error = 'Data pasien tidak valid.';
    }
}

/* ===============================
   REACTIVATE QUEUE (SKIPPER)
   =============================== */
/* ===============================
   REACTIVATE QUEUE (SKIPPER)
   =============================== */
if (isset($_POST['action']) && $_POST['action'] === 'reactivate_queue') {
    $kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
    $ROOT = dirname(__DIR__, 3); // Ensure ROOT is available if not already

    if ($kunjungan_id) {
        mysqli_begin_transaction($koneksi);
        $ok = true;
        try {
            // 1. Ambil data kunjungan lama & Poli
            $q_old = mysqli_query($koneksi, "
                SELECT k.*, p.kode_antrian, p.nama_poli 
                FROM kunjungan k 
                JOIN poli p ON p.id = k.poli_id 
                WHERE k.id = $kunjungan_id FOR UPDATE
            ");
            $old_data = mysqli_fetch_assoc($q_old);

            if (!$old_data) {
                throw new Exception("Data kunjungan tidak ditemukan.");
            }
            
            // CEK STATUS (Double Submit Protection)
            if ($old_data['status'] !== 'terlewat') {
                throw new Exception("Status antrian tidak valid (Mungkin sudah diaktifkan sebelumnya).");
            }

            $poli_id = $old_data['poli_id'];
            $kode = $old_data['kode_antrian'];
            $today = date('Y-m-d');

            // 2. Generate Nomor Antrian Baru (Logic sama dengan Nurse)
            $stmt_max = mysqli_prepare($koneksi, "
                SELECT MAX(CAST(SUBSTRING(nomor_antrian, LENGTH(?) + 2) AS UNSIGNED)) AS max_no
                FROM kunjungan
                WHERE poli_id = ?
                  AND DATE(tgl_kunjungan) = ?
                  AND nomor_antrian IS NOT NULL
                  AND nomor_antrian LIKE CONCAT(?, '-%')
                FOR UPDATE
            ");
            mysqli_stmt_bind_param($stmt_max, 'siss', $kode, $poli_id, $today, $kode);
            mysqli_stmt_execute($stmt_max);
            $row_max = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_max));
            
            $next = ((int)($row_max['max_no'] ?? 0)) + 1;
            $new_antrian = $kode . '-' . str_pad((string)$next, 3, '0', STR_PAD_LEFT);


            // 3. Insert Kunjungan Baru (Copy data screening yg lama)
            // Kita copy semua field relevan dari $old_data
            $stmt_ins = mysqli_prepare($koneksi, "
                INSERT INTO kunjungan (
                    pasien_id, poli_id, nomor_antrian, status, tgl_kunjungan,
                    keluhan, jenis_pembayaran,
                    suhu, tekanan_sistol, tekanan_diastol, nadi, pernapasan, 
                    berat_badan, tinggi_badan, spo2, status_kehamilan,
                    screened_by, screened_at, hasil_skrining
                ) VALUES (
                    ?, ?, ?, 'antri', NOW(),
                    ?, ?,
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?
                )
            ");
            
            mysqli_stmt_bind_param($stmt_ins, "iisssssssssssssss", 
                $old_data['pasien_id'],
                $old_data['poli_id'],
                $new_antrian,
                // status 'antri' is hardcoded in query
                $old_data['keluhan'],
                $old_data['jenis_pembayaran'],
                $old_data['suhu'],
                $old_data['tekanan_sistol'],
                $old_data['tekanan_diastol'],
                $old_data['nadi'],
                $old_data['pernapasan'],
                $old_data['berat_badan'],
                $old_data['tinggi_badan'],
                $old_data['spo2'],
                $old_data['status_kehamilan'],
                $old_data['screened_by'],
                $old_data['screened_at'],
                $old_data['hasil_skrining']
            );
            
            if (!mysqli_stmt_execute($stmt_ins)) {
                throw new Exception("Gagal membuat antrian baru: " . mysqli_error($koneksi));
            }
            $new_kunjungan_id = mysqli_insert_id($koneksi);


            // 4. Update Status Lama -> 'dibatalkan'
            mysqli_query($koneksi, "UPDATE kunjungan SET status = 'dibatalkan' WHERE id = $kunjungan_id");


            // 5. Duplikasi Data Rekam Medis (Jika Ada)
            // Cek apakah tabel rekam_medis ada
            $rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';
            $check_table = mysqli_query($koneksi, "SHOW TABLES LIKE '$rekam_table'");
            
            if (mysqli_num_rows($check_table) > 0) {
                // Copy record rekam medis dari kunjungan lama ke baru
                $cols_q = mysqli_query($koneksi, "SHOW COLUMNS FROM $rekam_table");
                $cols = [];
                while($c = mysqli_fetch_assoc($cols_q)) {
                    if ($c['Field'] != 'id' && $c['Field'] != 'kunjungan_id' && $c['Field'] != 'created_at' && $c['Field'] != 'updated_at') {
                        $cols[] = $c['Field'];
                    }
                }
                
                if (!empty($cols)) {
                    $col_str = implode(',', $cols);
                    $sql_copy_rm = "
                        INSERT INTO $rekam_table (kunjungan_id, created_at, $col_str)
                        SELECT $new_kunjungan_id, NOW(), $col_str
                        FROM $rekam_table
                        WHERE kunjungan_id = $kunjungan_id
                    ";
                    mysqli_query($koneksi, $sql_copy_rm);
                }
            }

            mysqli_commit($koneksi);
            
            // TRIGGER CETAK STRUK
            $_SESSION['open_struk_kunjungan_id'] = $new_kunjungan_id;
            
            $info = "✅ Antrian berhasil diaktifkan kembali!<br>
                     <strong>Antrian Baru: $new_antrian</strong><br>
                     Struk antrian telah dicetak.<br>
                     Silakan arahkan pasien ke <strong>{$old_data['nama_poli']}</strong>.";
            $tab = 'lama';

        } catch (Exception $e) {
            mysqli_rollback($koneksi);
            $error = 'Gagal memproses antrian: ' . $e->getMessage();
        }
    }
}

/* ===============================
   CETAK KARTU PASIEN
================================ */
if (isset($_POST['action']) && $_POST['action'] === 'cetak_kartu') {
    $pasien_id = (int)($_POST['pasien_id'] ?? 0);
    
    if ($pasien_id) {
        // Update status cetak kartu
        mysqli_query($koneksi, 
            "UPDATE pasien SET is_card_printed = 1, card_printed_at = NOW() 
             WHERE id = $pasien_id");
        
        // Redirect ke halaman cetak
        header("Location: cetak_kartu.php?id=$pasien_id&autoPrint=1");
        exit;
    }
}

require_once $ROOT . '/modules/loket/partials/header.php';
?>

<style>
/* (KEEP ALL YOUR CSS STYLES AS IS - NO CHANGES) */
:root {
    --puskesmas-green: #059669;
    --puskesmas-light: #d1fae5;
    --puskesmas-dark: #065f46;
    --green-soft: #10b981;
    --green-light: #34d399;
    --green-dark: #065f46;
    --gray-50: #f9fafb;
    --gray-100: #f3f4f6;
    --gray-200: #e5e7eb;
    --gray-300: #d1d5db;
    --gray-400: #9ca3af;
    --gray-500: #6b7280;
    --gray-600: #4b5563;
    --gray-700: #374151;
    --gray-800: #1f2937;
    --gray-900: #111827;
}

body {
    background: linear-gradient(135deg, #f0fdf4 0%, #f8fafc 100%);
    min-height: 100vh;
}

/* Blur Effect for Struk Modal */
.modal-backdrop.show {
    backdrop-filter: blur(5px);
    -webkit-backdrop-filter: blur(5px);
    background-color: rgba(0, 0, 0, 0.5);
}

/* Header konsisten dengan dashboard */
.card-panel {
    background: white;
    border-radius: 20px; /* Lebih rounded */
    padding: 28px;
    /* Efek Floating & Shadow Halus */
    box-shadow: 
        0 10px 30px -5px rgba(0, 0, 0, 0.05),
        0 4px 12px -2px rgba(0, 0, 0, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.6);
    margin-bottom: 24px;
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    /* Glass feel dikit kalau background halaman berwarna */
    position: relative;
    overflow: hidden;
}

.card-panel:hover {
    transform: translateY(-5px);
    box-shadow: 
        0 20px 40px -5px rgba(5, 150, 105, 0.08),
        0 10px 20px -5px rgba(0, 0, 0, 0.04);
}

/* Aksen garis di atas card biar makin cakep */
.card-panel::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(90deg, var(--puskesmas-green), var(--green-light));
    opacity: 0.8;
}

.card-panel.no-accent::before {
    content: none;
    display: none;
}

/* Table konsisten dengan dashboard */
.table-card {
    background: white;
    border-radius: 16px;
    box-shadow: 0 6px 20px rgba(0,0,0,0.08);
    overflow: hidden;
    margin-bottom: 24px;
}

.is-invalid {
    border-color: #ef4444 !important;
    background-color: #fef2f2 !important;
    box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.1) !important;
}

.table-card .card-header {
    background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--green-dark) 100%);
    color: white;
    padding: 18px 24px;
    border-bottom: none;
}

.table-card .card-header h5 {
    margin: 0;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 10px;
}

.table {
    margin: 0;
}

.table thead th {
    background: var(--gray-50);
    color: var(--gray-700);
    font-weight: 600;
    border-bottom: 2px solid var(--gray-200);
    padding: 14px 20px;
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.table tbody td {
    padding: 14px 20px;
    border-bottom: 1px solid var(--gray-100);
    vertical-align: middle;
    font-size: 0.9rem;
}

.table tbody tr:hover {
    background: var(--gray-50);
}

.table tbody tr:last-child td {
    border-bottom: none;
}

/* Form styles */
.form-label {
    font-weight: 600;
    color: var(--gray-700);
    margin-bottom: 8px;
    display: block;
    font-size: 0.9rem;
}

.form-control, .form-select {
    border: 2px solid var(--gray-200); /* Border sedikit lebih tebal & soft */
    border-radius: 12px;
    padding: 12px 16px; /* Lebih luas */
    font-size: 0.95rem;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    background: #f9fafb; /* Sedikit abu biar input 'pop' */
}

.form-control:focus, .form-select:focus {
    border-color: var(--puskesmas-green);
    background: white;
    box-shadow: 
        0 0 0 4px rgba(16, 185, 129, 0.15), /* Efek Glow Hijau */
        0 4px 12px rgba(16, 185, 129, 0.05);
    transform: translateY(-2px); /* Sedikit naik saat diketik */
}

.js-select-hidden {
    position: absolute;
    opacity: 0;
    pointer-events: none;
    height: 0;
    width: 0;
}

.custom-select {
    position: relative;
}

.custom-select-trigger {
    width: 100%;
    text-align: left;
    border: 1px solid var(--gray-300);
    border-radius: 8px;
    padding: 10px 36px 10px 12px;
    font-size: 0.9rem;
    background: white;
    color: var(--gray-700);
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    cursor: pointer;
    transition: all 0.3s;
}

.custom-select-trigger:focus {
    border-color: var(--puskesmas-green);
    box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1);
    outline: none;
}

.custom-select-trigger::after {
    content: "";
    position: absolute;
    right: 14px;
    top: 50%;
    width: 8px;
    height: 8px;
    border-right: 2px solid var(--gray-500);
    border-bottom: 2px solid var(--gray-500);
    transform: translateY(-60%) rotate(45deg);
    transition: transform 0.2s ease, border-color 0.2s ease;
}

.custom-select.open .custom-select-trigger::after {
    transform: translateY(-40%) rotate(-135deg);
    border-color: var(--puskesmas-green);
}

.custom-select-options {
    position: absolute;
    left: 0;
    right: 0;
    top: calc(100% + 6px);
    background: white;
    border: 1px solid var(--gray-200);
    border-radius: 12px;
    box-shadow: 0 10px 24px rgba(0,0,0,0.12);
    padding: 6px;
    z-index: 20;
    display: none;
    max-height: 260px;
    overflow-y: auto;
}

.custom-select.open .custom-select-options {
    display: block;
}

.custom-select-option {
    padding: 8px 10px;
    border-radius: 8px;
    cursor: pointer;
    color: var(--gray-700);
    transition: background 0.2s ease, color 0.2s ease;
}

.custom-select-option:hover {
    background: var(--puskesmas-light);
    color: var(--puskesmas-dark);
}

.custom-select-option.is-selected {
    background: rgba(5, 150, 105, 0.12);
    color: var(--puskesmas-dark);
    font-weight: 600;
}

.custom-select-option.is-disabled {
    color: var(--gray-400);
    cursor: not-allowed;
}

.custom-select-compact .custom-select-options {
    padding: 4px;
    max-height: 140px;
}

.custom-select-compact .custom-select-option {
    padding: 6px 8px;
    font-size: 0.85rem;
}
.form-select {
    appearance: none;
    -webkit-appearance: none;
    -moz-appearance: none;
    padding-right: 36px;
    background-image:
        linear-gradient(45deg, transparent 50%, var(--gray-500) 50%),
        linear-gradient(135deg, var(--gray-500) 50%, transparent 50%);
    background-position:
        calc(100% - 18px) calc(50% - 3px),
        calc(100% - 12px) calc(50% - 3px);
    background-size: 6px 6px, 6px 6px;
    background-repeat: no-repeat;
}

.form-control:focus, .form-select:focus {
    border-color: var(--puskesmas-green);
    box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1);
    outline: none;
}

.form-select:focus {
    background-image:
        linear-gradient(45deg, transparent 50%, var(--puskesmas-green) 50%),
        linear-gradient(135deg, var(--puskesmas-green) 50%, transparent 50%);
}

.form-row {
    display: flex;
    gap: 16px;
    margin-bottom: 16px;
}

.form-row > * {
    flex: 1;
}

/* Search section */
.search-section {
    background: white;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    margin-bottom: 24px;
    border: 2px dashed var(--gray-200);
    transition: all 0.3s;
}

.search-section:hover {
    border-color: var(--puskesmas-green);
    box-shadow: 0 8px 24px rgba(5, 150, 105, 0.15);
}

.search-input {
    border-radius: 12px !important;
    height: 52px !important;
    padding-left: 20px;
    border: 2px solid var(--gray-200);
    font-size: 0.95rem;
    transition: all 0.3s;
}

.search-input:focus {
    border-color: var(--puskesmas-green);
    box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.15);
    outline: none;
}

.btn-search {
    height: 52px !important;
    border-radius: 12px !important;
    background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--green-dark) 100%);
    border: none;
    font-weight: 600;
    font-size: 0.95rem;
    transition: all 0.3s;
}

.btn-search:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(5, 150, 105, 0.3);
}

/* Patient card */
.patient-card {
    background: white;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    margin-bottom: 24px;
    border: 1px solid var(--gray-200);
}

.pasien-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 24px;
    align-items: stretch;
}

.pasien-grid .patient-card,
.pasien-grid .card-panel {
    height: 100%;
    margin-bottom: 0;
}

.form-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 24px;
    align-items: stretch;
}

.form-grid > .card-panel {
    height: 100%;
}

.form-col-grid {
    display: grid;
    grid-template-rows: minmax(0, 1fr) minmax(0, 1fr);
    gap: 24px;
    height: 100%;
}

.form-col-grid .card-panel {
    height: 100%;
    margin-bottom: 0;
}

.patient-actions {
    display: flex;
    gap: 8px;
    align-items: center;
    flex-wrap: nowrap;
}

.patient-actions .btn-action {
    padding: 8px 14px;
    font-size: 0.85rem;
    border-radius: 10px;
    white-space: nowrap;
}

.patient-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--gray-200);
}

.patient-id {
    font-size: 0.85rem;
    color: var(--puskesmas-dark);
    background: var(--puskesmas-light);
    padding: 4px 12px;
    border-radius: 20px;
    display: inline-block;
    font-weight: 600;
}

/* Quick actions */
.quick-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--green-dark) 100%);
    color: white;
    padding: 14px 28px;
    border-radius: 12px;
    font-weight: 600;
    text-decoration: none;
    box-shadow: 0 8px 24px rgba(5, 150, 105, 0.25);
    transition: all 0.3s ease;
    border: none;
    cursor: pointer;
    font-size: 0.95rem;
}

.quick-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 32px rgba(5, 150, 105, 0.35);
    color: white;
}

.btn-action {
    border-radius: 8px;
    padding: 10px 20px;
    font-weight: 600;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    border: none;
    cursor: pointer;
}

.btn-primary {
    background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--green-dark) 100%);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(5, 150, 105, 0.3);
}

.btn-success {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
}

.btn-success:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(16, 185, 129, 0.3);
}

.btn-secondary {
    background: var(--gray-100);
    color: var(--gray-700);
    border: 1px solid var(--gray-300);
}

.btn-secondary:hover {
    background: var(--gray-200);
    transform: translateY(-2px);
}


/* Payment options */
.payment-options {
    display: flex;
    gap: 12px;
    margin: 16px 0;
}

.payment-option {
    flex: 1;
    background: white;
    border: 2px solid var(--gray-200);
    border-radius: 12px;
    padding: 16px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
}

.payment-option:hover {
    border-color: var(--puskesmas-green);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.payment-option.selected {
    border-color: var(--puskesmas-green);
    background: var(--puskesmas-light);
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.15);
}

.payment-icon {
    font-size: 1.2rem;
    margin-bottom: 8px;
}

.payment-label {
    font-size: 0.9rem;
    font-weight: 600;
    color: var(--gray-700);
}

/* Alerts */
.alert-message {
    border-radius: 12px;
    padding: 16px;
    margin: 16px 0;
    display: flex;
    align-items: flex-start;
    gap: 12px;
    animation: slideIn 0.3s ease;
}

.alert-success {
    background: #d1fae5;
    border-left: 4px solid var(--puskesmas-green);
    color: var(--puskesmas-dark);
}

.alert-error {
    background: #fee2e2;
    border-left: 4px solid #dc2626;
    color: #dc2626;
}

.alert-info {
    background: #dbeafe;
    border-left: 4px solid #3b82f6;
    color: #1e40af;
}

.alert-warning {
    background: #fef3c7;
    border-left: 4px solid #f59e0b;
    color: #92400e;
}

/* Info grid */
.info-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
    gap: 16px;
    margin-top: 16px;
}

.info-item {
    padding: 8px 0;
}

.info-label {
    font-size: 0.8rem;
    color: var(--gray-600);
    margin-bottom: 4px;
    font-weight: 500;
}

.info-value {
    font-weight: 500;
    color: var(--gray-900);
    font-size: 0.9rem;
}

/* Badges */
.badge {
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.75rem;
    font-weight: 600;
}

.badge-success {
    background: var(--puskesmas-light);
    color: var(--puskesmas-dark);
}

.badge-warning {
    background: #fef3c7;
    color: #92400e;
}

.badge-info {
    background: #dbeafe;
    color: #1e40af;
}

.badge-secondary {
    background: var(--gray-200);
    color: var(--gray-700);
}

/* Status badges */
.status-badge {
    padding: 4px 10px;
    border-radius: 16px;
    font-size: 0.75rem;
    font-weight: 500;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}

.status-antri {
    background: #fef3c7;
    color: #92400e;
}

.status-periksa {
    background: #dbeafe;
    color: #1e40af;
}

.status-selesai {
    background: var(--puskesmas-light);
    color: var(--puskesmas-dark);
}

/* Notification */
.notif-inline {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #ecfdf5;
    border-left: 4px solid #10b981;
    padding: 14px 20px;
    border-radius: 12px;
    margin-bottom: 24px;
    animation: slideIn 0.5s ease;
}

.notif-left {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #065f46;
}

.notif-number {
    font-family: monospace;
    font-size: 1.2rem;
    font-weight: 700;
    color: #064e3b;
}

.notif-status {
    background: #d1fae5;
    color: #065f46;
    padding: 4px 10px;
    border-radius: 16px;
    font-size: 0.75rem;
    font-weight: 600;
}

.btn-notif {
    background: #10b981;
    color: white;
    padding: 6px 16px;
    border-radius: 8px;
    font-size: 0.85rem;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.btn-notif:hover {
    background: #059669;
    color: white;
    transform: translateY(-1px);
}

/* Animations */
.animate-in {
    opacity: 0;
    transform: translateY(15px);
    animation: fadeInUp 0.5s ease-out forwards;
}

.delay-1 { animation-delay: 0.1s; }
.delay-2 { animation-delay: 0.2s; }
.delay-3 { animation-delay: 0.3s; }

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* Stagger Animation untuk Card Panel */
.form-grid > .card-panel:nth-child(1) { animation-delay: 0.1s; }
.form-col-grid > .card-panel:nth-child(1) { animation-delay: 0.2s; }
.form-col-grid > .card-panel:nth-child(2) { animation-delay: 0.3s; }
.btn-action { animation-delay: 0.4s; }

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateX(20px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

/* Responsive */
@media (max-width: 768px) {
    .container-fluid {
        padding-left: 16px;
        padding-right: 16px;
    }
    
    .card-panel {
        padding: 18px;
    }
    
    .form-row {
        flex-direction: column;
        gap: 10px;
    }
    
    
    .payment-options {
        flex-direction: column;
    }
    
    .info-grid {
        grid-template-columns: 1fr;
    }
    
    .patient-header {
        flex-direction: column;
        gap: 12px;
    }

    .pasien-grid {
        grid-template-columns: 1fr;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-col-grid {
        height: auto;
    }

    .patient-actions {
        flex-wrap: wrap;
    }
    
    .notif-inline {
        flex-direction: column;
        gap: 12px;
        align-items: stretch;
    }
    
    .notif-left, .notif-right {
        width: 100%;
        justify-content: space-between;
    }
    
    .quick-btn, .btn-action {
        width: 100%;
        justify-content: center;
    }
    
    .table thead th,
    .table tbody td {
        padding: 12px 16px;
    }
}

/* HEADER PAGES - SAMA DENGAN DASHBOARD */
.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 32px;
    margin-top: 30px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e5e7eb;
}

.page-header h1 {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 4px;
}

.page-header p {
    margin: 0;
    color: #6b7280;
    font-size: 0.95rem;
}


.content-wrapper {
    padding: 24px;
    width: 100%;
}


/* Empty State Styling */
.empty-state-container {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 80px 20px;
    text-align: center;
}

.empty-state-icon {
    width: 160px;
    height: 160px;
    background: rgba(255, 255, 255, 0.4); /* Glassmorphism effect */
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
    border-radius: 40px; /* Rounded square */
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 32px;
    box-shadow: 0 10px 30px rgba(5, 150, 105, 0.08);
    border: 2px dashed rgba(5, 150, 105, 0.3); /* Viewfinder dashed border */
    position: relative;
    overflow: hidden;
}

.empty-state-icon i {
    font-size: 72px;
    color: #059669;
    z-index: 2;
    transition: transform 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
}

/* LASER SCANNING ANIMATION */
.empty-state-icon::after {
    content: '';
    position: absolute;
    top: -100%;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(to right, transparent, #10b981, #34d399, #10b981, transparent);
    box-shadow: 0 0 15px #10b981, 0 0 5px #34d399;
    z-index: 3;
    animation: scanningLaser 2.5s infinite ease-in-out;
}

@keyframes scanningLaser {
    0% { top: 0%; opacity: 0; }
    10% { opacity: 1; }
    50% { top: 100%; box-shadow: 0 0 20px #10b981; }
    90% { opacity: 1; }
    100% { top: 0%; opacity: 0; }
}

.empty-state-icon:hover i {
    transform: scale(1.1);
}

.empty-state-title {
    color: #64748b;
    font-weight: 600;
    margin-bottom: 12px;
    font-size: 1.15rem;
}

.empty-state-subtitle {
    color: #94a3b8;
    font-size: 0.95rem;
    max-width: 450px;
    margin: 0 auto;
}

/* Multiple Results Styling - NEW */
.result-item-card {
    background: white;
    border-radius: 16px;
    padding: 16px 20px;
    margin-bottom: 12px;
    border: 1px solid #f1f5f9;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 16px;
    width: 100%;
}

.result-item-card:hover {
    transform: translateX(5px);
    box-shadow: 0 10px 25px -5px rgba(5, 150, 105, 0.08);
    border-color: rgba(5, 150, 105, 0.2);
}

.result-avatar {
    width: 48px;
    height: 48px;
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.25rem;
    font-weight: 700;
    flex-shrink: 0;
    box-shadow: 0 4px 10px rgba(5, 150, 105, 0.2);
}

.result-info {
    flex-grow: 1;
    overflow: hidden;
}

.result-name-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 6px;
}

.result-name {
    font-size: 1.05rem;
    font-weight: 700;
    color: #1e293b;
    margin: 0;
}

.result-rm-badge {
    font-size: 0.75rem;
    padding: 2px 10px;
    border-radius: 20px;
    font-weight: 700;
    background: #f0fdf4;
    color: #059669;
    border: 1px solid rgba(5, 150, 105, 0.1);
}

.result-meta-grid {
    display: flex;
    flex-wrap: wrap;
    column-gap: 20px;
    row-gap: 4px;
}

.meta-item {
    font-size: 0.8rem;
    color: #64748b;
    display: flex;
    align-items: center;
    gap: 6px;
}

.meta-item i {
    color: #94a3b8;
    font-size: 0.9rem;
}

.btn-select-result {
    padding: 8px 16px;
    border-radius: 10px;
    font-weight: 600;
    font-size: 0.85rem;
    background: #059669;
    color: white;
    border: none;
    transition: all 0.2s ease;
    display: flex;
    align-items: center;
    gap: 8px;
}

.btn-select-result:hover {
    background: #065f46;
    transform: scale(1.05);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .result-item-card {
        flex-direction: column;
        align-items: flex-start;
        padding: 16px;
    }
    .result-avatar {
        width: 40px;
        height: 40px;
        font-size: 1.1rem;
    }
    .btn-select-result {
        width: 100%;
        justify-content: center;
        margin-top: 12px;
    }
}
@media (max-width: 768px) {
    .main-container {
        padding-left: 15px;
        padding-right: 15px;
        padding-top: 15px;
    }
    
    .page-header {
        margin-top: 20px;
        margin-bottom: 24px;
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
    
    .page-header h1 {
        font-size: 1.5rem;
    }
}
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid py-4 animate-in">

        <?php if ($tab !== 'baru'): ?>
        <div class="page-header">
        <div>
            <h1 class="h3 mb-2">
                <i class="bi bi-hospital me-2"></i>Loket Pendaftaran Puskesmas
            </h1>
            <p class="text-muted mb-0">
                <i class="bi bi-calendar3 me-1"></i><?= date('l, d F Y') ?> •
                <i class="bi bi-gear ms-2 me-1"></i>Sistem Pendaftaran Terpadu
            </p>
        </div>
        <!-- Kosongkan atau bisa diisi dengan tombol aksi cepat jika ada -->
    </div>         <!-- TAB NAVIGATION -->
            <div class="d-flex flex-wrap gap-3 mb-4 animate-in delay-1">
                <a href="?tab=lama"
                   class="quick-btn <?= $tab === 'lama' ? '' : 'bg-secondary' ?>" 
                   style="<?= $tab !== 'lama' ? 'background: linear-gradient(135deg, #6b7280 0%, #374151 100%);' : '' ?>">
                    <i class="bi bi-clipboard-plus me-2"></i>pendaftaran kunjungan
                </a>
                <a href="?tab=baru"
                   class="quick-btn <?= $tab === 'baru' ? '' : 'bg-secondary' ?>"
                   style="<?= $tab !== 'baru' ? 'background: linear-gradient(135deg, #6b7280 0%, #374151 100%);' : '' ?>">
                    <i class="bi bi-person-plus me-2"></i>Pendaftaran Pasien Baru
                </a>
            </div>
        <?php endif; ?>

            <!-- ALERTS -->
            <?php if ($info): ?>
                <?php 
                $hide_alert = isset($_SESSION['open_struk_kunjungan_id']) ? 'style="display:none !important;"' : '';
                ?>
                <div id="alertSuccessBox" class="alert-message alert-success animate-in delay-1" <?= $hide_alert ?>>
                    <i class="bi bi-check-circle"></i>
                    <div><?= $info ?></div>
                </div>
            <?php endif; ?>

            <?php if ($error && strpos($error, 'tidak ditemukan') === false): ?>
                <div class="alert-message alert-error animate-in delay-1">
                    <i class="bi bi-exclamation-triangle"></i>
                    <div><?= $error ?></div>
                </div>
            <?php endif; ?>
                <?php if ($tab === 'lama'): ?>
                <!-- ================= PASIEN LAMA ================= -->
                <div class="row">
                    <div class="col-12">
                            <h5 class="mb-3" style="color: var(--puskesmas-dark);">
                                <i class="bi bi-search me-2"></i>Cari Pasien 
                            </h5>
                            
                            <div class="search-section">
                                <form method="post" class="row g-2" id="formCariPasien">
                                    <input type="hidden" name="action" value="scan">
                                    
                                    <div class="col-md-10">
                                        <input type="text" 
                                               name="keyword" 
                                               class="form-control search-input"
                                               placeholder="🔍 No. RM / NIK / Nama / BPJS / Telepon / Barcode..."
                                               value="<?= isset($_SESSION['search_keyword']) ? e($_SESSION['search_keyword']) : '' ?>"
                                               autofocus>
                                    </div>
                                    <div class="col-md-2 d-grid">
                                        <button type="submit" class="btn btn-success btn-search">
                                            <i class="bi bi-search me-2"></i>Cari
                                        </button>
                                    </div>
                                </form>
                                
                                <p class="text-muted mt-3 mb-0">
                                    <i class="bi bi-info-circle me-1"></i>
                                    Cari berdasarkan: No. RM, NIK, Nama, No. BPJS, atau Telepon
                                </p>
                            </div>

                            <!-- SEARCH RESULTS (MULTIPLE) -->
                            <?php if (isset($_SESSION['search_results']) && is_array($_SESSION['search_results'])): ?>
                                <div class="card-panel mt-3">
                                    <h6 class="mb-3" style="color: var(--puskesmas-dark);">
                                        <i class="bi bi-list me-2"></i>
                                        Hasil Pencarian (<?= count($_SESSION['search_results']) ?> ditemukan)
                                    </h6>
                                    
                                    <?php foreach ($_SESSION['search_results'] as $result): ?>
                                        <div class="result-item-card animate-in">
                                            <div class="result-avatar">
                                                <?= get_initials($result['nama']) ?>
                                            </div>
                                            
                                            <div class="result-info">
                                                <div class="result-name-row">
                                                    <h6 class="result-name"><?= e($result['nama']) ?></h6>
                                                    <span class="result-rm-badge">RM: <?= e($result['no_rm']) ?></span>
                                                </div>
                                                
                                                <div class="result-meta-grid">
                                                    <?php if (!empty($result['nik'])): ?>
                                                    <div class="meta-item">
                                                        <i class="bi bi-credit-card"></i>
                                                        <span>NIK: <?= e($result['nik']) ?></span>
                                                    </div>
                                                    <?php endif; ?>

                                                    <?php if (!empty($result['no_bpjs'])): ?>
                                                    <div class="meta-item">
                                                        <i class="bi bi-heart-fill text-danger"></i>
                                                        <span>BPJS: <?= e($result['no_bpjs']) ?></span>
                                                    </div>
                                                    <?php endif; ?>

                                                    <div class="meta-item">
                                                        <i class="bi bi-gender-<?= $result['jk'] == 'L' ? 'male' : 'female' ?>"></i>
                                                        <span><?= $result['jk'] == 'L' ? 'Laki-laki' : 'Perempuan' ?></span>
                                                    </div>

                                                    <?php if (!empty($result['nama_wali'])): ?>
                                                    <div class="meta-item">
                                                        <i class="bi bi-person-heart"></i>
                                                        <span>Wali: <?= e($result['nama_wali']) ?></span>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>

                                            <form method="post" class="ms-auto">
                                                <input type="hidden" name="action" value="select_pasien">
                                                <input type="hidden" name="pasien_id" value="<?= $result['id'] ?>">
                                                <button type="submit" class="btn-select-result">
                                                    <i class="bi bi-check2"></i>
                                                    <span>Pilih</span>
                                                </button>
                                            </form>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- PASIEN DITEMUKAN -->
                            <?php if ($pasien): ?>
                                <div class="pasien-grid animate-in delay-2">
                                    <!-- SISI KIRI: PROFIL PASIEN -->
                                    <div class="patient-card">
                                        <div class="patient-header">
                                            <div>
                                                <h5 class="mb-2"><?= e($pasien['nama']) ?></h5>
                                                <div class="d-flex flex-wrap gap-2">
                                                    <span class="patient-id">
                                                        <i class="bi bi-card-text me-1"></i>No. RM: <?= e($pasien['no_rm']) ?>
                                                    </span>
                                                    <?php if (!empty($pasien['nik'])): ?>
                                                    <span class="patient-id">
                                                        <i class="bi bi-credit-card me-1"></i>NIK: <?= e($pasien['nik']) ?>
                                                    </span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($pasien['no_bpjs'])): ?>
                                                    <span class="patient-id d-flex align-items-center gap-2">
                                                        <i class="bi bi-heart-fill text-danger me-1"></i>
                                                        BPJS: <?= e($pasien['no_bpjs']) ?>
                                                    </span>
                                                    <?php endif; ?>
                                                    <?php if ($pasien['is_card_printed']): ?>
                                                    <span class="badge badge-success">
                                                        <i class="bi bi-check-circle me-1"></i>Kartu Dicetak
                                                    </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="patient-actions">
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="action" value="cetak_kartu">
                                                    <input type="hidden" name="pasien_id" value="<?= $pasien['id'] ?>">
                                                    <button type="submit" class="btn-action btn-success">
                                                        <i class="bi bi-printer me-1"></i>Cetak Kartu
                                                    </button>
                                                </form>
                                                <a href="detail_pasien.php?id=<?= $pasien['id'] ?>" 
                                                   class="btn-action btn-secondary">
                                                    <i class="bi bi-eye me-1"></i>Detail
                                                </a>
                                            </div>
                                        </div>

                                        <div class="info-grid">
                                            <div class="info-item">
                                                <div class="info-label">Jenis Kelamin</div>
                                                <div class="info-value">
                                                    <?= $pasien['jk'] == 'L' ? 'Laki-laki' : 'Perempuan' ?>
                                                </div>
                                            </div>
                                            
                                            <div class="info-item">
                                                <div class="info-label">Tanggal Lahir (Umur)</div>
                                                <div class="info-value">
                                                    <?php
                                                    if (!empty($pasien['tgl_lahir'])) {
                                                        $birthDate = new DateTime($pasien['tgl_lahir']);
                                                        $today = new DateTime('today');
                                                        $age = $birthDate->diff($today)->y;
                                                        echo date('d/m/Y', strtotime($pasien['tgl_lahir'])) . " ($age tahun)";
                                                    } else {
                                                        echo '-';
                                                    }
                                                    ?>
                                                </div>
                                            </div>
                                            
                                            <?php if (!empty($pasien['nama_wali'])): ?>
                                            <div class="info-item">
                                                <div class="info-label">Nama Wali</div>
                                                <div class="info-value">
                                                    <?= e($pasien['nama_wali']) ?>
                                                </div>
                                            </div>
                                            <?php endif; ?>
                                            
                                            <div class="info-item">
                                                <div class="info-label">No. Telepon</div>
                                                <div class="info-value">
                                                    <?= !empty($pasien['no_telp']) ? e($pasien['no_telp']) : '-' ?>
                                                </div>
                                            </div>
                                            
                                            <div class="info-item">
                                                <div class="info-label">Golongan Darah</div>
                                                <div class="info-value">
                                                    <?= !empty($pasien['gol_darah']) ? e($pasien['gol_darah']) : '-' ?>
                                                </div>
                                            </div>
                                            
                                            <?php if (!empty($pasien['catatan_khusus'])): ?>
                                            <div class="info-item">
                                                <div class="info-label">Catatan Khusus</div>
                                                <div class="info-value">
                                                    <?= e($pasien['catatan_khusus']) ?>
                                                </div>
                                            </div>
                                            <?php endif; ?>

                                            <div class="info-item">
                                                <div class="info-label">Alamat</div>
                                                <div class="info-value">
                                                    <?= !empty($pasien['alamat']) ? e($pasien['alamat']) : '-' ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                <!-- CEK ANTRIAN TERLEWAT -->
                                <?php
                                $cek_terlewat = mysqli_query($koneksi, "
                                    SELECT k.id, k.nomor_antrian, p.nama_poli 
                                    FROM kunjungan k 
                                    JOIN poli p ON p.id = k.poli_id 
                                    WHERE k.pasien_id = {$pasien['id']} 
                                      AND k.status = 'terlewat' 
                                      AND DATE(k.tgl_kunjungan) = CURDATE()
                                    LIMIT 1
                                ");
                                $data_terlewat = mysqli_fetch_assoc($cek_terlewat);
                                ?>

                                <?php if ($data_terlewat): ?>
                                    <!-- UI KHUSUS PASIEN TERLEWAT -->
                                    <!-- UI KHUSUS PASIEN TERLEWAT (Redesigned) -->
                                    <!-- UI KHUSUS PASIEN TERLEWAT (Final Touch) -->
                                    <div class="card-panel no-accent animate-in delay-3 p-4" style="height: fit-content; border: none; border-left: 6px solid #f59e0b; background: #fffcf5; box-shadow: 0 10px 30px -5px rgba(245, 158, 11, 0.15); border-radius: 16px;">
                                        <div class="d-flex align-items-center mb-4">
                                            <div class="bg-warning bg-opacity-10 p-3 rounded-circle me-3">
                                                <i class="bi bi-clock-history fs-3 text-warning"></i>
                                            </div>
                                            <div>
                                                <h5 class="fw-bold text-dark mb-1">Antrian Terlewat</h5>
                                                <p class="text-muted small mb-0">Pasien ini memiliki antrian yang sudah dipanggil namun terlewat.</p>
                                            </div>
                                        </div>

                                        <div class="bg-white rounded-4 p-3 mb-4 border d-flex align-items-center justify-content-between position-relative overflow-hidden">
                                            <div class="position-absolute top-0 start-0 h-100 bg-warning" style="width: 4px;"></div>
                                            <div>
                                                <small class="text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 1px;">NOMOR ANTRIAN</small>
                                                <div class="display-6 fw-bold text-dark" style="font-family: monospace; letter-spacing: -2px;"><?= $data_terlewat['nomor_antrian'] ?></div>
                                            </div>
                                            <div class="text-end">
                                                <small class="text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 1px;">POLI TUJUAN</small>
                                                <div class="fw-bold text-dark"><?= $data_terlewat['nama_poli'] ?></div>
                                            </div>
                                        </div>

                                        <form method="post">
                                            <input type="hidden" name="action" value="reactivate_queue">
                                            <input type="hidden" name="kunjungan_id" value="<?= $data_terlewat['id'] ?>">
                                            <button type="submit" class="btn btn-warning w-100 py-3 rounded-4 fw-bold text-dark shadow-sm position-relative overflow-hidden" 
                                                    style="background: linear-gradient(135deg, #FFC107 0%, #FFB300 100%); border: none; transition: transform 0.2s;">
                                                <span class="d-flex align-items-center justify-content-center gap-2">
                                                    <i class="bi bi-arrow-clockwise fs-5"></i> 
                                                    <span>Aktifkan & Panggil Ulang</span>
                                                </span>
                                            </button>
                                        </form>
                                        
                                        <div class="text-center mt-3">
                                            <small class="text-muted fst-italic opacity-75">*Data skrining lama tetap tersimpan</small>
                                        </div>
                                    </div>
                                <?php else: ?>

                                <!-- FORM BUAT ANTRIAN -->
                                <div class="card-panel animate-in delay-3">
                                    <h5 class="mb-3" style="color: var(--puskesmas-dark);">
                                        <i class="bi bi-clipboard-plus me-2"></i>Daftar Kunjungan
                                    </h5>

                                    <form method="post" id="formAntrian">
                                        <input type="hidden" name="action" value="kunjungan">
                                        <input type="hidden" name="pasien_id" value="<?= $pasien['id'] ?>">
                                        
                                        <!-- JENIS PEMBAYARAN -->
                                        <div class="mb-4">
                                            <label class="form-label mb-2">Jenis Pembayaran <span class="text-danger">*</span></label>
                                            <div class="payment-options" id="paymentOptions">
                                                <div class="payment-option selected" onclick="selectPayment('umum')">
                                                    <div class="payment-icon text-warning">
                                                        <i class="bi bi-cash"></i>
                                                    </div>
                                                    <div class="payment-label">Umum</div>
                                                </div>
                                                <div class="payment-option" onclick="selectPayment('bpjs')">
                                                    <div class="payment-icon text-primary">
                                                        <i class="bi bi-heart"></i>
                                                    </div>
                                                    <div class="payment-label">BPJS</div>
                                                </div>
                                            </div>
                                            <div class="form-check mt-2 d-none" id="bpjsVerifyBlock">
                                                <input class="form-check-input" type="checkbox" value="1" id="bpjs_verified" name="bpjs_verified">
                                                <label class="form-check-label" for="bpjs_verified">
                                                    BPJS sudah diverifikasi oleh petugas
                                                </label>
                                            </div>
                                            <input type="hidden" name="jenis_pembayaran" id="jenis_pembayaran" value="umum" required>
                                        </div>
                                        
                                        <!-- KELUHAN -->
                                        <div class="mb-4">
                                            <label class="form-label">Keluhan Utama <span class="text-danger">*</span></label>
                                            <textarea name="keluhan" class="form-control" 
                                                      placeholder="Sakit kepala, demam, batuk, dll..." 
                                                      rows="2" required></textarea>
                                        </div>
                                        
                                        <!-- SUBMIT -->
                                        <div class="d-flex justify-content-end">
                                            <button type="submit" class="btn-action btn-primary">
                                                <i class="bi bi-clipboard-check me-2"></i> Daftarkan Kunjungan
                                            </button>
                                        </div>
                                    </form>
                                </div>
                                </div>
                                <?php endif; ?>
                                </div>

                                <?php elseif (!isset($_SESSION['search_results'])): ?>
                                <div class="empty-state-container animate-in delay-2">
                                    <div class="empty-state-icon">
                                        <i class="bi bi-upc-scan"></i>
                                    </div>
                                    <h5 class="empty-state-title">
                                        <?= ($error && strpos($error, 'tidak ditemukan') !== false) ? 'Pasien Tidak Ditemukan' : 'Silakan cari pasien terlebih dahulu' ?>
                                    </h5>
                                    <p class="empty-state-subtitle">
                                        <?= ($error && strpos($error, 'tidak ditemukan') !== false) ? 'Pastikan No. RM atau kata kunci yang Anda masukkan sudah benar.' : 'Masukkan No. RM, NIK, Nama, No. BPJS, atau Telepon' ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($tab === 'baru'): ?>
                <!-- ================= PASIEN BARU ================= -->
                <div class="row" id="formPasienBaruSection">
                    <div class="col-12">
                        <div class="animate-in delay-1">
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <h5 class="mb-0" style="color: var(--puskesmas-dark);">
                                    <i class="bi bi-person-plus me-2"></i>Pendaftaran Pasien Baru
                                </h5>
                                <a href="?tab=lama" class="btn-action btn-secondary">
                                    <i class="bi bi-arrow-left me-1"></i>Kembali
                                </a>
                            </div>
                            
                            <form method="post" id="formPasienBaru">
                                <input type="hidden" name="action" value="baru">
                                <input type="hidden" name="tab" value="baru">

                                
                                <div class="form-grid">
                                    <!-- DATA PRIBADI -->
                                    <div class="card-panel">
                                        <h6 class="mb-3" style="color: var(--puskesmas-dark);">
                                            <i class="bi bi-person me-2"></i>Data Pribadi
                                        </h6>
                                        
                                        <div class="mb-3">
                                            <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                            <input type="text" name="nama" class="form-control" 
                                                   placeholder="Masukkan nama lengkap" required autocomplete="off">
                                        </div>
                                        
                                        <div class="form-row">
                                            <div class="mb-3">
                                            <label class="form-label">NIK (16 digit) <span class="text-danger">*</span></label>
                                                <input type="text" name="nik" class="form-control" 
                                                       placeholder="16 digit angka"
                                                       maxlength="16"
                                                       oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                                       required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Tanggal Lahir</label>
                                                <input type="date" name="tgl_lahir" class="form-control" 
                                                       max="<?= date('Y-m-d') ?>">
                                            </div>
                                        </div>
                                        
                                        <div class="form-row">
                                            <div class="mb-3">
                                                <label class="form-label">Jenis Kelamin</label>
                                                <select name="jk" class="form-select">
                                                    <option value="">-- Pilih --</option>
                                                    <option value="L">Laki-laki</option>
                                                    <option value="P">Perempuan</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Golongan Darah</label>
                                                <select name="gol_darah" class="form-select">
                                                    <option value="">-- Tidak Tahu --</option>
                                                    <option value="A">A</option>
                                                    <option value="B">B</option>
                                                    <option value="AB">AB</option>
                                                    <option value="O">O</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <div class="form-col-grid">
                                        <!-- BPJS & WALI -->
                                        <div class="card-panel">
                                            <h6 class="mb-3" style="color: var(--puskesmas-dark);">
                                                <i class="bi bi-heart me-2"></i>BPJS & Data Wali
                                            </h6>
                                            
                                            <div class="form-row">
                                                <div class="mb-3">
                                                    <label class="form-label">No. BPJS (Opsional)</label>
                                                    <input type="text" name="no_bpjs" class="form-control" 
                                                           placeholder="Nomor kartu BPJS">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Nama Wali (Opsional)</label>
                                                    <input type="text" name="nama_wali" class="form-control" 
                                                           placeholder="Nama orang tua/wali">
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- DATA KONTAK -->
                                        <div class="card-panel">
                                            <h6 class="mb-3" style="color: var(--puskesmas-dark);">
                                                <i class="bi bi-telephone me-2"></i>Data Kontak
                                            </h6>
                                            
                                            <div class="form-row">
                                                <div class="mb-3">
                                                    <label class="form-label">No. Telepon/HP</label>
                                                    <input type="tel" name="no_telp" class="form-control" 
                                                           placeholder="08xxxxxxx"
                                                           oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                                </div>
                                                <div class="mb-3">
                                                    <label class="form-label">Alamat Lengkap</label>
                                                    <textarea name="alamat" class="form-control" 
                                                              placeholder="Alamat lengkap pasien" rows="3"></textarea>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                

                                
                                <!-- SUBMIT BUTTON -->
                                <div class="d-flex justify-content-end mt-4 mb-5">
                                    <button type="submit" class="btn-action btn-primary" style="padding: 14px 32px; font-size: 1rem; border-radius: 50px; box-shadow: 0 10px 25px rgba(5, 150, 105, 0.4);">
                                        <i class="bi bi-save me-2"></i> Simpan & Daftarkan
                                    </button>
                                </div>
                            </form>
                        </div>
                        

                    </div>
                </div>
                <?php endif; ?>

                
            </div>
            

<script>
// Payment Selection
function selectPayment(type) {
    document.querySelectorAll('.payment-option').forEach(option => {
        option.classList.remove('selected');
    });
    
    const selectedOption = document.querySelector(`.payment-option[onclick*="${type}"]`);
    if (selectedOption) {
        selectedOption.classList.add('selected');
        document.getElementById('jenis_pembayaran').value = type;
    }

    const bpjsBlock = document.getElementById('bpjsVerifyBlock');
    const bpjsCheckbox = document.getElementById('bpjs_verified');
    if (bpjsBlock) {
        if (type === 'bpjs') {
            bpjsBlock.classList.remove('d-none');
        } else {
            bpjsBlock.classList.add('d-none');
            if (bpjsCheckbox) {
                bpjsCheckbox.checked = false;
            }
        }
    }
}

document.addEventListener('DOMContentLoaded', function() {
    // Custom select UI for all dropdowns
    const selectNodes = document.querySelectorAll('select.form-select');
    selectNodes.forEach((select) => {
        if (select.dataset.customized === '1') return;
        select.dataset.customized = '1';

        select.classList.add('js-select-hidden');

        const wrapper = document.createElement('div');
        wrapper.className = 'custom-select';
        if (select.name === 'gol_darah') {
            wrapper.classList.add('custom-select-compact');
        }

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'custom-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');

        const options = document.createElement('div');
        options.className = 'custom-select-options';
        options.setAttribute('role', 'listbox');

        const buildOptions = () => {
            options.innerHTML = '';
            Array.from(select.options).forEach((opt) => {
                const item = document.createElement('div');
                item.className = 'custom-select-option';
                item.textContent = opt.textContent;
                item.dataset.value = opt.value;
                if (opt.disabled) {
                    item.classList.add('is-disabled');
                }
                if (opt.selected) {
                    item.classList.add('is-selected');
                }
                if (!opt.disabled) {
                    item.addEventListener('click', () => {
                        select.value = opt.value;
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                        wrapper.classList.remove('open');
                        trigger.setAttribute('aria-expanded', 'false');
                    });
                }
                options.appendChild(item);
            });
        };

        const syncTrigger = () => {
            const selectedOption = select.options[select.selectedIndex];
            trigger.textContent = selectedOption ? selectedOption.textContent : '';
            Array.from(options.children).forEach((el) => {
                el.classList.toggle('is-selected', el.dataset.value === select.value);
            });
        };

        buildOptions();
        syncTrigger();

        trigger.addEventListener('click', () => {
            const isOpen = wrapper.classList.toggle('open');
            trigger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        select.addEventListener('change', () => {
            syncTrigger();
        });

        wrapper.appendChild(trigger);
        wrapper.appendChild(options);
        select.parentNode.insertBefore(wrapper, select.nextSibling);
    });

    document.addEventListener('click', (e) => {
        document.querySelectorAll('.custom-select.open').forEach((openSelect) => {
            if (!openSelect.contains(e.target)) {
                openSelect.classList.remove('open');
                const trigger = openSelect.querySelector('.custom-select-trigger');
                if (trigger) trigger.setAttribute('aria-expanded', 'false');
            }
        });
    });

    // Focus management based on tab
    <?php if ($tab === 'lama'): ?>
    const searchInput = document.querySelector('input[name="keyword"]');
    if (searchInput) {
        searchInput.focus();
        const searchForm = document.getElementById('formCariPasien');

        // SMART SCAN DETECTION & ENTER HANDLER
        let lastInputTime = 0;
        let rapidInputCount = 0;
        let scanTimer = null;

        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault(); 
            }
        });

        searchInput.addEventListener('input', function(e) {
            // 1. Deteksi "Paste" (scanner terkadang paste sekaligus)
            if (e.inputType === 'insertFromPaste' || (e.data && e.data.length > 1)) {
                this.form.submit();
                return;
            }

            // 2. Deteksi Kecepatan Ketik (Scanner = Sangat Cepat, Manusia = Lambat)
            const now = Date.now();
            const timeDiff = now - lastInputTime;
            
            // Jika jeda antar karakter < 60ms, anggap input dari scanner
            if (timeDiff < 60 && this.value.length > 2) {
                rapidInputCount++;
            } else {
                // Reset jika jeda lama (ketik manual)
                // Kecuali jika ini karakter pertama dari rangkaian cepat
                if (timeDiff > 200) rapidInputCount = 0;
            }
            lastInputTime = now;

            // Jika terdeteksi minimal 5 karakter cepat berturut-turut -> Auto Submit
            if (rapidInputCount >= 4) {
                if (scanTimer) clearTimeout(scanTimer);
                // Tunggu sebentar (200ms) untuk memastikan scanner selesai mengetik seluruh karakter
                scanTimer = setTimeout(() => {
                    this.form.submit();
                }, 200);
            }
        });
    }
    <?php endif; ?>
    
    <?php if ($tab === 'baru'): ?>
    const formSection = document.getElementById('formPasienBaruSection');
    if (formSection) {
        formSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        window.scrollBy(0, -80);
    }
    const namaInput = document.querySelector('input[name="nama"]');
    if (namaInput) {
        namaInput.focus();
    }
    <?php endif; ?>
    
    // NIK validation (Fixed Loop)
    const nikInput = document.querySelector('input[name="nik"]');
    if (nikInput) {
        nikInput.addEventListener('change', function() {
            if (this.value && this.value.length !== 16) {
                Swal.fire({
                    icon: 'warning',
                    title: 'NIK Tidak Valid',
                    text: 'NIK harus berjumlah 16 digit angka.',
                    confirmButtonColor: '#059669'
                });
                this.classList.add('is-invalid');
            } else {
                this.classList.remove('is-invalid');
            }
        });
    }
    
    // New patient form validation
    const newPatientForm = document.getElementById('formPasienBaru');
    if (newPatientForm) {
        newPatientForm.addEventListener('submit', function(e) {
            const nama = this.nama.value.trim();
            if (!nama) {
                Swal.fire({
                    icon: 'error',
                    title: 'Data Belum Lengkap',
                    text: 'Nama pasien wajib diisi.',
                    confirmButtonColor: '#059669'
                });
                e.preventDefault();
                return;
            }
            
            const nik = this.nik.value;
            if (nik && nik.length !== 16) {
                Swal.fire({
                    icon: 'error',
                    title: 'NIK Tidak Valid',
                    text: 'Harap periksa kembali NIK pasien (harus 16 digit).',
                    confirmButtonColor: '#d33'
                });
                e.preventDefault();
                return;
            }
            
            e.preventDefault();
            Swal.fire({
                title: 'Konfirmasi Pendaftaran',
                text: 'Daftarkan pasien baru dengan data yang telah diisi?',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#059669',
                cancelButtonColor: '#6e7881',
                confirmButtonText: 'Ya, Daftarkan!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    this.submit();
                }
            });
        });
    }
    
    // Visit form validation
    const visitForm = document.getElementById('formAntrian');
    if (visitForm) {
        visitForm.addEventListener('submit', function(e) {
            const keluhan = this.keluhan.value.trim();
            
            if (!keluhan) {
                Swal.fire({
                    icon: 'error',
                    title: 'Keluhan Kosong',
                    text: 'Harap isi keluhan pasien.',
                    confirmButtonColor: '#059669'
                });
                e.preventDefault();
                return;
            }
            
            const paymentType = this.jenis_pembayaran.value;
            
            const confirmation = `Daftarkan kunjungan pasien dengan:\n
Jenis Pembayaran: ${paymentType.toUpperCase()}
Keluhan: ${keluhan.substring(0, 50)}${keluhan.length > 50 ? '...' : ''}

Apakah data sudah benar?`;
            
            e.preventDefault();
            Swal.fire({
                title: 'Konfirmasi Kunjungan',
                html: `Daftarkan kunjungan pasien dengan:<br><br>
                       <div class="text-start" style="font-size: 0.9rem;">
                       <b>Jenis Pembayaran:</b> ${paymentType.toUpperCase()}<br>
                       <b>Keluhan:</b> ${keluhan}<br>
                       </div><br>
                       Apakah data sudah benar?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#059669',
                cancelButtonColor: '#6e7881',
                confirmButtonText: 'Ya, Daftar!',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    this.submit();
                }
            });
        });
    }
    
    // Format phone number
    document.querySelectorAll('input[name="no_telp"]').forEach(input => {
        input.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
            if (this.value.length > 0 && !this.value.startsWith('0')) {
                this.value = '0' + this.value;
            }
            if (this.value.length > 13) {
                this.value = this.value.substring(0, 13);
            }
        });
    });
    
    // Show loading on form submission
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', function() {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                const originalText = submitBtn.innerHTML;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Memproses...';
                submitBtn.disabled = true;
                
                // Restore button text after 5 seconds (in case of error)
                setTimeout(() => {
                    submitBtn.innerHTML = originalText;
                    submitBtn.disabled = false;
                }, 5000);
            }
        });
    });
});
</script>

        </div> <!-- container-fluid -->
    </div> <!-- content-wrapper -->
</div> <!-- main-container -->

<!-- MODAL STRUK (Placed outside main-container to avoid blur effect) -->
<?php require_once $ROOT . '/modules/loket/partials/modal_struk.php'; ?>

<!-- AUTO OPEN STRUK (JIKA ADA SESSION) -->
<?php if (isset($_SESSION['open_struk_kunjungan_id'])): 
    $id_struk = (int)$_SESSION['open_struk_kunjungan_id'];
    unset($_SESSION['open_struk_kunjungan_id']);
    
    $q_struk = mysqli_query($koneksi, "
        SELECT k.*, p.nama AS nama_pasien, p.no_rm, po.nama_poli 
        FROM kunjungan k 
        JOIN pasien p ON p.id = k.pasien_id 
        JOIN poli po ON po.id = k.poli_id 
        WHERE k.id = $id_struk
    ");
    $d_struk = mysqli_fetch_assoc($q_struk);
?>
    <?php if ($d_struk): ?>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const modalEl = document.getElementById('strukModal');
        if (modalEl) {
            // Populate Data
            const elNoAntrian = document.getElementById('strukNomorAntrian');
            const elNama = document.getElementById('strukNamaPasien');
            const elRM = document.getElementById('strukNoRM');
            const elPoli = document.getElementById('strukPoli');
            const elTgl = document.getElementById('strukTanggal');
            const elWaktu = document.getElementById('strukWaktu');

            if(elNoAntrian) elNoAntrian.innerText = "<?= $d_struk['nomor_antrian'] ?>";
            if(elNama) elNama.innerText = "<?= addslashes($d_struk['nama_pasien']) ?>";
            if(elRM) elRM.innerText = "<?= $d_struk['no_rm'] ?>";
            if(elPoli) elPoli.innerText = "<?= addslashes($d_struk['nama_poli']) ?>";
            
            // Waktu saat ini
            const now = new Date();
            const dateStr = now.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' }).replace(/\//g, '-');
            const timeStr = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
            
            if(elTgl) elTgl.innerText = dateStr;
            if(elWaktu) elWaktu.innerText = timeStr;

            // Open Modal via Bootstrap
            var myModal = new bootstrap.Modal(modalEl);
            myModal.show();
        }
    });
    </script>
    <?php endif; ?>
<?php endif; ?>

<?php require_once $ROOT . '/modules/loket/partials/footer.php'; ?>



