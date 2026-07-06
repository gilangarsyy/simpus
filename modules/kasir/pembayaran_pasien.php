<?php
session_start();

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// Hanya role kasir.
requireRole(4);

$active_menu = 'pembayaran';
$today = date('Y-m-d');
$success_message = '';
$error_message = '';
$search_rm = trim($_GET['rm'] ?? '');
$payment_success = false;
$payment_id = null;
$payment_total = 0;

function fetch_all($koneksi, $sql, $types = '', ...$params)
{
    try {
        $stmt = mysqli_prepare($koneksi, $sql);
    } catch (mysqli_sql_exception $e) {
        return [];
    }
    if (!$stmt) {
        return [];
    }

    if ($types !== '' && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    mysqli_stmt_close($stmt);

    return $rows;
}

function fetch_one($koneksi, $sql, $types = '', ...$params)
{
    $rows = fetch_all($koneksi, $sql, $types, ...$params);
    return $rows[0] ?? null;
}

function fetch_scalar($koneksi, $sql, $types = '', ...$params)
{
    $row = fetch_one($koneksi, $sql, $types, ...$params);
    if (!$row) {
        return null;
    }
    return array_values($row)[0];
}


function format_datetime($value)
{
    if (!$value) {
        return '-';
    }
    return date('d/m/Y H:i', strtotime($value));
}

function table_exists($koneksi, $table)
{
    $count = fetch_scalar(
        $koneksi,
        "SELECT COUNT(*) AS total
         FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?",
        's',
        $table
    );
    return (int)($count ?? 0) > 0;
}

function column_exists($koneksi, $table, $column)
{
    $count = fetch_scalar(
        $koneksi,
        "SELECT COUNT(*) AS total
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name = ?",
        'ss',
        $table,
        $column
    );
    return (int)($count ?? 0) > 0;
}

function pick_first_column($koneksi, $table, array $candidates)
{
    foreach ($candidates as $column) {
        if (column_exists($koneksi, $table, $column)) {
            return $column;
        }
    }
    return null;
}

$rekam_table = table_exists($koneksi, 'rekam_medis') ? 'rekam_medis' : null;
$biaya_pemeriksaan_col = $rekam_table
    ? pick_first_column($koneksi, $rekam_table, ['biaya_pemeriksaan', 'biaya_periksa', 'tarif_pemeriksaan'])
    : null;
$biaya_tindakan_col = $rekam_table
    ? pick_first_column($koneksi, $rekam_table, ['biaya_tindakan', 'tarif_tindakan'])
    : null;
$biaya_admin_col = $rekam_table
    ? pick_first_column($koneksi, $rekam_table, ['biaya_admin', 'biaya_administrasi', 'administrasi'])
    : null;

$admin_fee = 0;
$consultation_fee = 0;
if (table_exists($koneksi, 'puskesmas')) {
    $admin_col = pick_first_column($koneksi, 'puskesmas', ['biaya_admin', 'biaya_administrasi', 'administrasi']);
    if ($admin_col) {
        $admin_fee = (float)(fetch_scalar(
            $koneksi,
            "SELECT {$admin_col} AS total FROM puskesmas LIMIT 1"
        ) ?? 0);
    }
    
    // Fetch consultation fee
    $consultation_fee = (float)(fetch_scalar(
        $koneksi,
        "SELECT biaya_konsultasi FROM puskesmas LIMIT 1"
    ) ?? 10000);
}

$pembayaran_has_metode = column_exists($koneksi, 'pembayaran', 'metode_bayar');
$has_apotek_resep = table_exists($koneksi, 'apotek_resep');
$apotek_has_status_kasir = $has_apotek_resep && column_exists($koneksi, 'apotek_resep', 'status_kasir');
$has_resep_poli = table_exists($koneksi, 'resep_poli');
$has_resep_poli_item = table_exists($koneksi, 'resep_poli_item');
$has_obat = table_exists($koneksi, 'obat');
$use_resep_poli = $has_resep_poli && $has_resep_poli_item && $has_obat;

// Initialize payment success variables
$payment_success = false;
$payment_id = null;
$payment_total = 0;


function get_billing_detail($koneksi, $kunjungan_id, $rekam_table, $biaya_pemeriksaan_col, $biaya_tindakan_col, $biaya_admin_col, $admin_fee, $consultation_fee, $use_resep_poli)
{
    $select_pemeriksaan = "0 AS biaya_pemeriksaan";
    $select_tindakan = "0 AS biaya_tindakan";
    $select_admin = "0 AS biaya_admin";
    $join_rekam = "";
    
    // SISTEM REAL-TIME: Hitung harga obat dari resep_poli_item (harga real dari database)
    // Support BPJS: Bedakan formularium (gratis) vs non-formularium (bayar)
    $select_biaya_obat = $use_resep_poli
        ? "COALESCE(SUM(CASE WHEN rpi.is_luar = 0 THEN rpi.qty * o.harga ELSE 0 END), 0) AS biaya_obat,
           COALESCE(SUM(CASE WHEN rpi.is_luar = 0 AND o.is_formularium_bpjs = 0 THEN rpi.qty * o.harga ELSE 0 END), 0) AS biaya_obat_non_formularium"
        : "0 AS biaya_obat, 0 AS biaya_obat_non_formularium";
    
    $join_resep = $use_resep_poli
        ? "LEFT JOIN resep_poli rp ON rp.kunjungan_id = k.id
           LEFT JOIN resep_poli_item rpi ON rpi.resep_poli_id = rp.id
           LEFT JOIN obat o ON o.id_obat = rpi.obat_id"
        : "";

    $sql = "
        SELECT k.id, k.jenis_pembayaran, k.status,
               p.no_rm, p.nama, po.nama_poli,
               COALESCE(rm.biaya_tindakan, 0) AS biaya_tindakan,
               {$select_pemeriksaan},
               {$select_admin},
               {$select_biaya_obat},
               COALESCE(k.biaya_konsultasi, {$consultation_fee}) AS biaya_konsultasi
        FROM kunjungan k
        JOIN pasien p ON p.id = k.pasien_id
        LEFT JOIN poli po ON po.id = k.poli_id
        LEFT JOIN rekam_medis rm ON rm.kunjungan_id = k.id
        {$join_resep}
        {$join_rekam}
        WHERE k.id = ?
        GROUP BY k.id, k.jenis_pembayaran, k.status, p.no_rm, p.nama, po.nama_poli, rm.biaya_tindakan";

    return fetch_one($koneksi, $sql, 'i', $kunjungan_id);
}

// Proses simpan pembayaran dengan transaksi database.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'simpan_pembayaran') {
    $kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
    $metode_bayar = strtoupper(trim($_POST['metode_bayar'] ?? ''));
    $uang_bayar = (float)($_POST['uang_bayar'] ?? 0);

    if ($kunjungan_id <= 0) {
        $error_message = 'Kunjungan tidak valid.';
    } else {
        $detail = get_billing_detail(
            $koneksi,
            $kunjungan_id,
            $rekam_table,
            $biaya_pemeriksaan_col,
            $biaya_tindakan_col,
            $biaya_admin_col,
            $admin_fee,
            $consultation_fee,
            $use_resep_poli
        );

        if (!$detail) {
            $error_message = 'Data kunjungan tidak ditemukan.';
        } elseif ($detail['status'] !== 'menunggu_bayar') {
            $error_message = 'Kunjungan sudah dibayar atau tidak valid.';
        } else {
            $jenis_pasien = strtolower($detail['jenis_pembayaran'] ?? '');
            $allowed_metode = ['TUNAI', 'BPJS', 'GRATIS'];
            if (!in_array($metode_bayar, $allowed_metode, true)) {
                $error_message = 'Metode pembayaran tidak valid.';
            } elseif ($jenis_pasien === 'bpjs' && $metode_bayar !== 'BPJS') {
                $error_message = 'Pasien BPJS wajib menggunakan metode BPJS.';
            } elseif ($jenis_pasien !== 'bpjs' && $metode_bayar === 'BPJS') {
                $error_message = 'Metode BPJS hanya untuk pasien BPJS.';
            } else {
                $total_tagihan = 0;
                if ($jenis_pasien !== 'bpjs' && $metode_bayar !== 'GRATIS') {
                    // SISTEM REAL-TIME: Untuk pasien UMUM
                    // Total = Admin + Konsultasi + Tindakan + SEMUA Obat (harga real dari database)
                    $total_tagihan = $admin_fee + (float)($detail['biaya_konsultasi'] ?? 0) + (float)($detail['biaya_tindakan'] ?? 0) + (float)($detail['biaya_obat'] ?? 0);
                } elseif ($jenis_pasien === 'bpjs') {
                    // Untuk pasien BPJS: HANYA obat non-formularium
                    // Admin + Konsultasi + Tindakan + Obat formularium = GRATIS (ditanggung BPJS)
                    $total_tagihan = (float)($detail['biaya_obat_non_formularium'] ?? 0);
                }

                if ($total_tagihan > 0 && $uang_bayar < $total_tagihan) {
                    $error_message = 'Uang dibayar kurang dari total tagihan.';
                } else {
                    mysqli_begin_transaction($koneksi);

                    $stmt = mysqli_prepare(
                        $koneksi,
                        "SELECT id FROM pembayaran WHERE kunjungan_id = ? LIMIT 1"
                    );
                    mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
                    mysqli_stmt_execute($stmt);
                    $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                    mysqli_stmt_close($stmt);

                    if ($existing) {
                        mysqli_rollback($koneksi);
                        $error_message = 'Pembayaran untuk kunjungan ini sudah tercatat.';
                    } else {
                        // Check if premium columns exist for detailed reporting
                        $has_premium_cols = column_exists($koneksi, 'pembayaran', 'biaya_admin');
                        
                        $biaya_admin_val = $admin_fee;
                        $biaya_konsul_val = (float)($detail['biaya_konsultasi'] ?? 0);
                        $biaya_obat_val = (float)($detail['biaya_obat'] ?? 0);

                        if ($pembayaran_has_metode) {
                            $sql_insert = $has_premium_cols
                                ? "INSERT INTO pembayaran (kunjungan_id, total_bayar, metode_bayar, tanggal_bayar, biaya_admin, biaya_konsultasi, biaya_obat)
                                   VALUES (?, ?, ?, NOW(), ?, ?, ?)"
                                : "INSERT INTO pembayaran (kunjungan_id, total_bayar, metode_bayar, tanggal_bayar)
                                   VALUES (?, ?, ?, NOW())";
                            
                            $stmt = mysqli_prepare($koneksi, $sql_insert);
                            if ($has_premium_cols) {
                                mysqli_stmt_bind_param($stmt, "ididdd", $kunjungan_id, $total_tagihan, $metode_bayar, $biaya_admin_val, $biaya_konsul_val, $biaya_obat_val);
                            } else {
                                mysqli_stmt_bind_param($stmt, "ids", $kunjungan_id, $total_tagihan, $metode_bayar);
                            }
                        } else {
                            $sql_insert = $has_premium_cols
                                ? "INSERT INTO pembayaran (kunjungan_id, total_bayar, tanggal_bayar, biaya_admin, biaya_konsultasi, biaya_obat)
                                   VALUES (?, ?, NOW(), ?, ?, ?)"
                                : "INSERT INTO pembayaran (kunjungan_id, total_bayar, tanggal_bayar)
                                   VALUES (?, ?, NOW())";

                            $stmt = mysqli_prepare($koneksi, $sql_insert);
                            if ($has_premium_cols) {
                                mysqli_stmt_bind_param($stmt, "idddd", $kunjungan_id, $total_tagihan, $biaya_admin_val, $biaya_konsul_val, $biaya_obat_val);
                            } else {
                                mysqli_stmt_bind_param($stmt, "id", $kunjungan_id, $total_tagihan);
                            }
                        }
                        $insert_ok = mysqli_stmt_execute($stmt);
                        // CAPTURE ID IMMEDIATELY AFTER INSERT
                        $temp_payment_id = 0;
                        if ($insert_ok) {
                            $temp_payment_id = mysqli_insert_id($koneksi);
                        }
                        mysqli_stmt_close($stmt);

                        $stmt = mysqli_prepare(
                            $koneksi,
                            "UPDATE kunjungan SET status = 'lunas' WHERE id = ? LIMIT 1"
                        );
                        mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
                        $update_ok = mysqli_stmt_execute($stmt);
                        mysqli_stmt_close($stmt);

                        $apotek_ok = true;
                        if ($apotek_has_status_kasir) {
                            $stmt = mysqli_prepare(
                                $koneksi,
                                "UPDATE apotek_resep
                                 SET status_kasir = 'lunas'
                                 WHERE kunjungan_id = ?"
                            );
                            mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
                            $apotek_ok = mysqli_stmt_execute($stmt);
                            mysqli_stmt_close($stmt);
                        }

                        if ($insert_ok && $update_ok && $apotek_ok) {
                            $payment_id = $temp_payment_id; // Use captured ID
                            mysqli_commit($koneksi);
                            
                            // Set flag sukses dengan payment ID
                            $payment_success = true;
                            $payment_total = $total_tagihan;
                            
                        } else {
                            mysqli_rollback($koneksi);
                            $error_message = 'Gagal menyimpan pembayaran.';
                        }
                    }
                }
            }
        }
    }
}

$select_apotek = $has_apotek_resep
    ? ", ar.status AS status_resep, ar.status_kasir AS status_kasir"
    : ", NULL AS status_resep, NULL AS status_kasir";
$join_apotek = $has_apotek_resep ? "LEFT JOIN apotek_resep ar ON ar.kunjungan_id = k.id" : "";

// Define select statements
$select_pemeriksaan = "0 AS biaya_pemeriksaan";
$select_tindakan = "0 AS biaya_tindakan";
$select_admin = "0 AS biaya_admin";
$join_rekam = "";

// SISTEM REAL-TIME: Hitung biaya obat dari resep_poli_item
$select_biaya_obat = $use_resep_poli
    ? "COALESCE(SUM(rpi.qty * o.harga), 0) AS biaya_obat,
       COALESCE(SUM(CASE WHEN o.is_formularium_bpjs = 0 THEN rpi.qty * o.harga ELSE 0 END), 0) AS biaya_obat_non_formularium"
    : "0 AS biaya_obat, 0 AS biaya_obat_non_formularium";

$join_resep = $use_resep_poli
    ? "LEFT JOIN resep_poli rp ON rp.kunjungan_id = k.id
       LEFT JOIN resep_poli_item rpi ON rpi.resep_poli_id = rp.id
       LEFT JOIN obat o ON o.id_obat = rpi.obat_id"
    : "";

$sql_list = "
    SELECT k.id, k.nomor_antrian, k.jenis_pembayaran, k.tgl_kunjungan, k.total_tagihan,
           p.no_rm, p.nama, po.nama_poli,
           rm.biaya_tindakan,
           {$select_biaya_obat}
           {$select_apotek}
    FROM kunjungan k
    JOIN pasien p ON p.id = k.pasien_id
    LEFT JOIN poli po ON po.id = k.poli_id
    LEFT JOIN rekam_medis rm ON rm.kunjungan_id = k.id
    {$join_resep}
    {$join_apotek}
    {$join_rekam}
    WHERE k.status = 'menunggu_bayar'
      AND DATE(k.tgl_kunjungan) = ?";

$params = [$today];
$types = 's';

if ($search_rm !== '') {
    $search_val = "%$search_rm%";
    $sql_list .= " AND (p.no_rm LIKE ? OR p.nama LIKE ? OR p.nik LIKE ? OR k.nomor_antrian LIKE ?)";
    $params[] = $search_val;
    $params[] = $search_val;
    $params[] = $search_val;
    $params[] = $search_val;
    $types .= 'ssss';
}

$sql_list .= " GROUP BY k.id, k.nomor_antrian, k.jenis_pembayaran, k.tgl_kunjungan, k.total_tagihan, p.no_rm, p.nama, po.nama_poli, rm.biaya_tindakan";

if ($has_apotek_resep) {
    $sql_list .= ", ar.status, ar.status_kasir";
}

$antrian_menunggu = fetch_all($koneksi, $sql_list, $types, ...$params);

// SISTEM REAL-TIME: Hitung total tagihan dari harga obat real
$filtered_antrian = [];
foreach ($antrian_menunggu as &$row) {
    $jenis = strtolower($row['jenis_pembayaran'] ?? '');
    $total = 0;
    
    if ($jenis !== 'bpjs') {
        // Untuk UMUM: Admin + Konsultasi + Tindakan + SEMUA Obat (harga real)
        $total = $admin_fee + $consultation_fee + (float)($row['biaya_tindakan'] ?? 0) + (float)($row['biaya_obat'] ?? 0);
        $row['total_tagihan'] = $total;
        
        // FILTER: Hanya tampilkan jika ada tagihan (exclude pasien 0 rupiah)
        if ($total > 0) {
            $filtered_antrian[] = $row;
        }
    } else {
        // Untuk BPJS: HANYA obat non-formularium
        // Backend sudah hitung biaya_obat_non_formularium
        $total = (float)($row['biaya_obat_non_formularium'] ?? 0);
        
        // PERBAIKAN: Jika tidak ada field biaya_obat_non_formularium, gunakan biaya_obat
        // (karena untuk BPJS, biaya_obat sudah berisi hanya non-formularium)
        if (!isset($row['biaya_obat_non_formularium'])) {
            $total = (float)($row['biaya_obat'] ?? 0);
        }
        
        $row['total_tagihan'] = $total;
        
        // FILTER: Hanya tampilkan jika ada tagihan (exclude pasien 0 rupiah)
        if ($total > 0) {
            $filtered_antrian[] = $row;
        }
    }
}

?>
<style>
        :root {
            --ink: #0f172a;
            --muted: #64748b;
            --surface: #ffffff;
            --accent: #0f766e;
            --bg: #f5f7fb;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 32px;
            margin-top: 20px;
            padding-bottom: 20px;
            border-bottom: 1px solid #e5e7eb;
        }
        .page-header h1 {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 4px;
            line-height: 1.1;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #0f172a;
        }
        .page-header p {
            margin: 0;
            color: #6b7280;
            font-size: 0.95rem;
        }

        .table-card {
            background: #ffffff;
            border-radius: 16px;
            box-shadow: 0 6px 20px rgba(11, 59, 46, 0.08);
            border: 1px solid #e5e7eb;
            overflow: hidden;
            height: 100%;
        }
        .table-card .card-header {
            background: linear-gradient(135deg, #059669 0%, #065f46 100%);
            color: #ffffff;
            padding: 16px 20px;
        }
        .table-card .card-header h6 {
            margin: 0;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
    .table-card .card-body {
        padding: 0;
    }
    .search-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px dashed #d1d5db;
        box-shadow: 0 6px 20px rgba(11, 59, 46, 0.08);
        padding: 20px;
        margin-bottom: 16px;
    }
    .search-input {
        border-radius: 14px !important;
        height: 52px !important;
        padding-left: 20px;
        border: 2px solid #059669;
        font-size: 0.95rem;
        background: #ffffff;
    }
    .search-input:focus {
        border-color: #059669;
        box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.15);
    }
    .btn-search {
        height: 52px;
        border-radius: 12px;
        background: linear-gradient(135deg, #059669 0%, #065f46 100%);
        border: none;
        font-weight: 600;
        padding: 0 28px;
        box-shadow: 0 8px 20px rgba(5, 150, 105, 0.25);
    }
    .search-hint {
        display: flex;
        align-items: center;
        gap: 8px;
        color: #6b7280;
        font-size: 0.9rem;
        margin-top: 12px;
    }
    .search-empty {
        text-align: center;
        color: #6b7280;
        padding: 40px 16px;
    }
    .search-empty .barcode-icon {
        width: 120px;
        height: 120px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.4);
        backdrop-filter: blur(8px);
        -webkit-backdrop-filter: blur(8px);
        border-radius: 30px;
        color: #059669;
        font-size: 3.5rem;
        margin-bottom: 24px;
        position: relative;
        overflow: hidden;
        border: 2px dashed rgba(5, 150, 105, 0.25);
        box-shadow: 0 8px 25px rgba(5, 150, 105, 0.05);
    }
    
    .search-empty .barcode-icon i {
        position: relative;
        z-index: 2;
    }
    .info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 16px;
    }
    .info-card {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e5e7eb;
        box-shadow: 0 6px 20px rgba(11, 59, 46, 0.08);
        padding: 16px 18px;
    }
    .info-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #6b7280;
        margin-bottom: 6px;
    }
    .info-value {
        font-weight: 600;
        color: #0f172a;
    }
    .tagihan-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid #e5e7eb;
        box-shadow: 0 6px 20px rgba(11, 59, 46, 0.08);
        padding: 18px;
    }
    .tagihan-row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 8px 0;
        border-bottom: 1px solid #f3f4f6;
        font-size: 0.95rem;
    }
    .tagihan-row:last-child {
        border-bottom: none;
    }
    .tagihan-total {
        font-size: 1.2rem;
        font-weight: 700;
        color: #065f46;
    }

        .table thead th {
            font-size: 0.75rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: #64748b;
            border-bottom: 1px solid #e2e8f0;
        }

        .table tbody td {
            vertical-align: middle;
        }


        .empty-state {
            color: #94a3b8;
            font-size: 0.9rem;
        }

        .field-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
        }

        .form-control[readonly] {
            background: #f8fafc;
        }

        /* PREMIUM MODAL STYLING */
        .modal-content {
            border: none;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        .modal-header {
            background: linear-gradient(135deg, #059669 0%, #064e3b 100%);
            color: white;
            border-bottom: none;
            padding: 16px 25px;
        }
        .modal-header .modal-title {
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: -0.025em;
        }
        .modal-header .btn-close {
            filter: brightness(0) invert(1);
        }
        .modal-body {
            padding: 15px 20px;
            background-color: #fbfcfd;
            max-height: calc(100vh - 300px); /* Ensure footer is always visible */
            overflow-y: auto; /* Allow scrolling inside modal body only */
        }
        .modal-section-title {
            font-size: 0.75rem;
            font-weight: 700;
            color: #065f46;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .modal-section-title::after {
            content: "";
            flex: 1;
            height: 1px;
            background: #e2e8f0;
        }
        .payment-card {
            background: white;
            border-radius: 12px;
            padding: 12px;
            border: 1px solid #eef2f6;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
            margin-bottom: 15px;
        }
        .bill-summary {
            background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
            border-radius: 12px;
            padding: 15px;
            border: 1px solid #e2e8f0;
            text-align: center;
        }
        .bill-total-label {
            font-size: 0.875rem;
            color: #64748b;
            font-weight: 500;
            margin-bottom: 4px;
        }

        /* BACKDROP BLUR & CONTENT EFFECTS */
        .modal-backdrop.show {
            background-color: rgba(0, 0, 0, 0.4) !important;
        }
        
        /* THE KEY FIX: BLUR EVERYTHING EXCEPT MODAL */
        body.modal-open .app-header,
        body.modal-open .main-container,
        body.modal-open .puskes-footer {
            filter: blur(15px);
            transition: filter 0.3s ease;
        }
        
        .app-header, .main-container, .puskes-footer {
            transition: filter 0.3s ease;
        }

        body.modal-open {
            padding-right: 0 !important;
            overflow: hidden;
        }
        /* Ensure fixed elements don't shift */
        body.modal-open .puskes-footer {
            padding-right: 0 !important;
        }
        
        .modal.fade .modal-dialog {
            transition: transform 0.3s ease-out;
            max-width: 700px; /* Custom Width: Antara Medium dan Large */
        }
        .bill-total-amount {
            font-size: 1.85rem;
            font-weight: 800;
            color: #065f46;
            letter-spacing: -0.05em;
        }
        .modal-footer {
            background-color: #f8fafc;
            border-top: 1px solid #e2e8f0;
            padding: 20px 30px;
            position: sticky;
            bottom: 0;
            z-index: 1050;
        }
        .btn-modal-save {
            background: linear-gradient(135deg, #059669 0%, #065f46 100%);
            border: none;
            border-radius: 10px;
            padding: 10px 24px;
            font-size: 0.9rem;
            font-weight: 600;
            box-shadow: 0 10px 15px -3px rgba(5, 150, 105, 0.3);
            transition: all 0.2s;
        }
        .btn-modal-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 20px 25px -5px rgba(5, 150, 105, 0.4);
        }
        .field-group {
            margin-bottom: 18px;
        }
        .premium-input {
            border-radius: 10px !important;
            padding: 8px 12px !important;
            border: 1.5px solid #e2e8f0 !important;
            font-size: 0.9rem;
            font-weight: 500;
            transition: all 0.2s;
        }
        .premium-input:focus {
            border-color: #059669 !important;
            box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.1) !important;
        }
        .premium-input[readonly] {
            background-color: #f8fafc !important;
            border-color: #f1f5f9 !important;
            color: #475569;
        }
        .currency-input-wrapper {
            position: relative;
        }
        .currency-input-wrapper i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
        }
        .currency-input-wrapper .premium-input {
            padding-left: 32px !important;
        }
    </style>
<?php require_once $ROOT . '/partials/header_kasir.php'; ?>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <div class="page-header">
                <div>
                    <h1><i class="bi bi-cash-stack me-2"></i>Pembayaran Pasien</h1>
                    <p>Kelola pembayaran pasien yang menunggu bayar hari ini.</p>
                </div>
                <span class="badge badge-date px-3 py-2">
                    <i class="bi bi-calendar-event me-2"></i>Tanggal: <?= e(date('d M Y')) ?>
                </span>
            </div>

            <div class="search-card">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <i class="bi bi-search text-success"></i>
                    <strong>Cari Pasien</strong>
                </div>
                <form class="row g-2 align-items-center" method="get" id="searchForm">
                    <div class="col-lg-9">
                        <input
                            type="text"
                            name="rm"
                            id="inputRM"
                            class="form-control search-input"
                            placeholder="No. RM / NIK / Nama / BPJS / Telepon / Barcode..."
                            value="<?= e($search_rm) ?>"
                            autocomplete="off"
                            autofocus
                        >
                    </div>
                    <div class="col-lg-3 d-grid">
                        <button type="submit" class="btn btn-success btn-search" id="btnSearch">
                            <i class="bi bi-search me-1"></i> Cari
                        </button>
                    </div>
                </form>
                <div class="search-hint">
                    <i class="bi bi-info-circle"></i>
                    <span>Cari berdasarkan: No. RM, NIK, Nama, No. BPJS, atau Telepon</span>
                </div>
            </div>

    <?php if ($error_message): ?>
        <div class="alert alert-danger"><?= e($error_message) ?></div>
    <?php endif; ?>

    <?php if ($search_rm === '' && !$payment_success): ?>
        <div class="search-empty">
            <div class="barcode-icon"><i class="bi bi-upc-scan"></i></div>
            <div class="fw-semibold text-dark">Silakan cari pasien terlebih dahulu</div>
            <div class="text-muted">Masukkan No. RM, NIK, Nama, No. BPJS, atau Telepon</div>
        </div>
    <?php else: ?>
        <?php if ($payment_success): ?>
            <div class="alert alert-success border-0 shadow-sm rounded-4 p-4 mb-4">
                <div class="d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-3">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2">
                            <i class="bi bi-check-circle-fill fs-4 text-success"></i>
                        </div>
                        <div>
                            <h5 class="fw-bold mb-1">Pembayaran Berhasil!</h5>
                            <p class="mb-0 text-dark opacity-75">Transaksi berhasil disimpan.</p>
                        </div>
                    </div>
                    <?php if ($payment_id): ?>
                    <a href="cetak_kwitansi.php?id=<?= $payment_id ?>" target="_blank" class="btn btn-success fw-bold rounded-pill px-4 shadow-sm">
                        <i class="bi bi-printer-fill me-2"></i> Cetak Kwitansi
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (empty($antrian_menunggu) && !$payment_success): ?>
            <div class="search-empty">
                <div class="barcode-icon"><i class="bi bi-clipboard2-minus"></i></div>
                <h4 class="fw-bold text-dark">Data Tidak Ditemukan</h4>
                <div class="mb-3">Pasien dengan identitas "<?= e($search_rm) ?>" tidak ditemukan atau belum memiliki tagihan hari ini.</div>
                <a href="pembayaran_pasien.php" class="btn btn-outline-success rounded-pill px-4">
                    <i class="bi bi-arrow-left me-1"></i> Kembali ke Antrian
                </a>
            </div>
        <?php elseif ($antrian_menunggu): ?>
            <?php
                $row = $antrian_menunggu[0];
                $status_kasir = strtolower((string)($row['status_kasir'] ?? ''));
            ?>
            <div class="info-grid mb-4">
                <div class="info-card">
                    <div class="info-label">Nama Pasien</div>
                    <div class="info-value"><?= e($row['nama'] ?? '-') ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">No RM</div>
                    <div class="info-value"><?= e($row['no_rm'] ?? '-') ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">Poli</div>
                    <div class="info-value"><?= e($row['nama_poli'] ?? '-') ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">Jenis Pasien</div>
                    <div class="info-value"><?= e(strtoupper($row['jenis_pembayaran'] ?? '-')) ?></div>
                </div>
                <div class="info-card">
                    <div class="info-label">Status Kasir</div>
                    <div class="info-value"><?= e(strtoupper($status_kasir ?: 'menunggu')) ?></div>
                </div>
            </div>

            <div class="tagihan-card">
                <div class="fw-semibold mb-2">Rincian Tagihan</div>
                <?php if (strtolower($row['jenis_pembayaran'] ?? '') !== 'bpjs'): ?>
                <div class="tagihan-row">
                    <span>Biaya Administrasi</span>
                    <span><?= e(format_rupiah($admin_fee)) ?></span>
                </div>
                <div class="tagihan-row">
                    <span>Jasa Konsultasi Dokter</span>
                    <span><?= e(format_rupiah($consultation_fee)) ?></span>
                </div>
                <?php endif; ?>
                <div class="tagihan-row">
                    <span>Biaya Obat</span>
                    <span><?= e(format_rupiah($row['biaya_obat'] ?? 0)) ?></span>
                </div>
                <div class="tagihan-row">
                    <span>Biaya Tindakan Medis</span>
                    <span><?= e(format_rupiah($row['biaya_tindakan'] ?? 0)) ?></span>
                </div>
                <div class="tagihan-row">
                    <span class="tagihan-total">Total Tagihan</span>
                    <span class="tagihan-total"><?= e(format_rupiah($row['total_tagihan'] ?? 0)) ?></span>
                </div>
                <div class="mt-3">
                    <button
                        type="button"
                        class="btn btn-success"
                        data-bs-toggle="modal"
                        data-bs-target="#modalPembayaran"
                        data-id="<?= (int)$row['id'] ?>"
                        data-no-rm="<?= e($row['no_rm'] ?? '') ?>"
                        data-nama="<?= e($row['nama'] ?? '') ?>"
                        data-poli="<?= e($row['nama_poli'] ?? '') ?>"
                        data-jenis="<?= e(strtoupper($row['jenis_pembayaran'] ?? '')) ?>"
                        data-biaya-obat="<?= e($row['biaya_obat'] ?? 0) ?>"
                        data-biaya-obat-non-formularium="<?= e($row['biaya_obat_non_formularium'] ?? 0) ?>"
                        data-total="<?= e($row['total_tagihan'] ?? 0) ?>"
                    >
                        Bayar Sekarang
                    </button>
                </div>
            </div>
        <?php elseif ($antrian_menunggu): ?>
            <div class="table-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6><i class="bi bi-clipboard-check"></i> Daftar Pasien Menunggu Pembayaran</h6>
                    <span class="badge badge-soft" id="badge-kasir-count"><?= count($antrian_menunggu) ?> Pasien</span>
                </div>
                <div class="card-body" id="kasirQueueContainer">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>No RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Poli</th>
                                    <th>Jenis Pasien</th>
                                    <th>Status Kasir</th>
                                    <th>Total Tagihan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($antrian_menunggu as $row): ?>
                                    <?php
                                        $status_kasir = strtolower((string)($row['status_kasir'] ?? ''));
                                    ?>
                                    <tr>
                                        <td><?= e($row['no_rm'] ?? '-') ?></td>
                                        <td><?= e($row['nama'] ?? '-') ?></td>
                                        <td><?= e($row['nama_poli'] ?? '-') ?></td>
                                        <td><?= e(strtoupper($row['jenis_pembayaran'] ?? '-')) ?></td>
                                        <td><?= e(strtoupper($status_kasir ?: 'menunggu')) ?></td>
                                        <td><?= e(format_rupiah($row['total_tagihan'] ?? 0)) ?></td>
                                        <td>
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-success"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalPembayaran"
                                                data-id="<?= (int)$row['id'] ?>"
                                                data-no-rm="<?= e($row['no_rm'] ?? '') ?>"
                                                data-nama="<?= e($row['nama'] ?? '') ?>"
                                                data-poli="<?= e($row['nama_poli'] ?? '') ?>"
                                                data-jenis="<?= e(strtoupper($row['jenis_pembayaran'] ?? '')) ?>"
                                                data-biaya-obat="<?= e($row['biaya_obat'] ?? 0) ?>"
                                                data-biaya-obat-non-formularium="<?= e($row['biaya_obat_non_formularium'] ?? 0) ?>"
                                                data-biaya-tindakan="<?= e($row['biaya_tindakan'] ?? 0) ?>"
                                                data-total="<?= e($row['total_tagihan'] ?? 0) ?>"
                                            >
                                                Bayar
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php elseif (!$success_message && !$payment_success): ?>
            <div class="search-not-found text-center py-5">
                <div class="barcode-icon mb-3"><i class="bi bi-clipboard2-x"></i></div>
                <div class="fw-bold text-dark fs-5 mb-1">Data Tidak Ditemukan</div>
                <div class="mb-3">Pasien dengan identitas "<strong><?= e($search_rm) ?></strong>" tidak ditemukan atau belum memiliki tagihan hari ini.</div>
                <a href="pembayaran_pasien.php" class="btn btn-outline-warning btn-sm">
                    <i class="bi bi-arrow-left me-1"></i> Reset Pencarian
                </a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="modalPembayaran" tabindex="-1" aria-labelledby="modalPembayaranLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post" id="formPembayaran">
                <div class="modal-header">
                    <div class="d-flex align-items-center">
                        <div class="bg-white bg-opacity-25 rounded-circle p-2 me-3">
                            <i class="bi bi-wallet2 fs-4"></i>
                        </div>
                        <div>
                            <h5 class="modal-title mb-0" id="modalPembayaranLabel">Detail Pembayaran</h5>
                            <small class="text-white-50">Selesaikan transaksi pembayaran pasien</small>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="simpan_pembayaran">
                    <input type="hidden" name="kunjungan_id" id="inputKunjunganId">

                    <!-- SECTION: DATA PASIEN -->
                    <div class="modal-section-title">
                        <i class="bi bi-person-lines-fill"></i> Informasi Pasien
                    </div>
                    <div class="payment-card">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="field-label mb-2">No RM</label>
                                <input type="text" class="form-control premium-input" id="inputNoRm" readonly>
                            </div>
                            <div class="col-md-4">
                                <label class="field-label mb-2">Nama Pasien</label>
                                <input type="text" class="form-control premium-input" id="inputNama" readonly>
                            </div>
                            <div class="col-md-3">
                                <label class="field-label mb-2">Poli</label>
                                <input type="text" class="form-control premium-input" id="inputPoli" readonly>
                            </div>
                            <div class="col-md-2">
                                <label class="field-label mb-2">Jenis</label>
                                <input type="text" class="form-control premium-input" id="inputJenis" readonly>
                            </div>
                        </div>
                    </div>

                    <!-- SECTION: TAGIHAN -->
                    <div class="modal-section-title">
                        <i class="bi bi-receipt"></i> Rincian Tagihan & Pembayaran
                    </div>
                    
                    <div class="row g-4">
                        <div class="col-md-6">
                            <div class="payment-card h-100 mb-0">
                                <div class="field-group">
                                    <label class="field-label mb-2">Biaya Administrasi</label>
                                    <input type="text" class="form-control premium-input" id="inputBiayaAdmin" readonly>
                                </div>
                                <div class="field-group">
                                    <label class="field-label mb-2">Jasa Konsultasi Dokter</label>
                                    <input type="text" class="form-control premium-input" id="inputBiayaKonsultasi" readonly>
                                </div>
                                <div class="field-group">
                                    <label class="field-label mb-2">Biaya Tindakan Medis</label>
                                    <input type="text" class="form-control premium-input" id="inputBiayaTindakan" readonly>
                                </div>
                                <div class="field-group">
                                    <label class="field-label mb-2">Biaya Obat</label>
                                    <input type="text" class="form-control premium-input" id="inputBiayaObat" readonly>
                                </div>
                                
                                <!-- BPJS Breakdown (hanya tampil untuk BPJS) -->
                                <div class="field-group mb-0" id="bpjsBreakdown" style="display: none;">
                                    <div class="alert alert-info mb-0" style="font-size: 0.85rem; padding: 10px;">
                                        <strong><i class="bi bi-info-circle me-1"></i> Rincian Obat BPJS:</strong>
                                        <div class="mt-2">
                                            <div class="d-flex justify-content-between mb-1">
                                                <span>• Obat Formularium:</span>
                                                <span class="text-success fw-bold" id="biayaFormularium">Rp 0 (GRATIS)</span>
                                            </div>
                                            <div class="d-flex justify-content-between">
                                                <span>• Obat Non-Formularium:</span>
                                                <span class="text-danger fw-bold" id="biayaNonFormularium">Rp 0</span>
                                            </div>
                                        </div>
                                        <small class="text-muted d-block mt-2">
                                            <i class="bi bi-check-circle"></i> Pasien BPJS hanya bayar obat non-formularium
                                        </small>
                                    </div>
                                </div>
                                
                                <div class="field-group mb-0">
                                    <label class="field-label mb-2">Metode Pembayaran</label>
                                    <select class="form-select premium-input" name="metode_bayar" id="inputMetode">
                                        <option value="TUNAI">💰 Tunai / Cash</option>
                                        <option value="BPJS">🏥 BPJS Kesehatan</option>
                                        <option value="GRATIS">🎁 Gratis / Subsidi</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="bill-summary h-100">
                                <div class="bill-total-label">JUMLAH YANG HARUS DIBAYAR</div>
                                <div class="bill-total-amount" id="displayTotalTagihan">Rp 0</div>
                                <input type="hidden" name="total_tagihan" id="inputTotalTagihan">
                                
                                <div class="mt-4 pt-3 border-top">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label class="field-label mb-2 d-block text-start">Uang yang Diterima</label>
                                            <div class="currency-input-wrapper">
                                                <i>Rp</i>
                                                <input type="number" class="form-control premium-input shadow-sm" step="1" min="0" name="uang_bayar" id="inputUangBayar" required placeholder="0">
                                            </div>
                                        </div>
                                        <div class="col-12">
                                            <div class="d-flex justify-content-between align-items-center mt-2 bg-white rounded-3 p-2 border">
                                                <span class="field-label">Kembalian</span>
                                                <span class="fw-bold text-primary fs-5" id="inputKembalian">Rp 0</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link text-muted text-decoration-none me-auto" data-bs-dismiss="modal">Batalkan</button>
                    <button type="submit" class="btn btn-success btn-modal-save">
                        <i class="bi bi-check2-circle me-2"></i> Konfirmasi & Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- MODAL SUKSES PEMBAYARAN -->
<div class="modal fade" id="modalSuccess" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 16px; overflow: hidden; border: none;">
            <div class="modal-body text-center p-4" style="background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
                <!-- Success Icon -->
                <div class="mb-3">
                    <div class="success-checkmark" style="width: 70px; height: 70px; margin: 0 auto; position: relative;">
                        <div style="width: 70px; height: 70px; border-radius: 50%; background: #059669; display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 30px rgba(5, 150, 105, 0.3); animation: scaleIn 0.3s ease-out;">
                            <i class="bi bi-check-lg" style="font-size: 2.5rem; color: white; font-weight: bold;"></i>
                        </div>
                    </div>
                </div>

                <!-- Success Message -->
                <!-- Success Message -->
                <h4 class="fw-bold mb-3" style="color: #065f46;">Pembayaran Berhasil!</h4>

                <!-- Payment Summary -->
                <div class="bg-white rounded-3 p-3 mb-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-muted small">Total Dibayar:</span>
                        <span class="fw-bold fs-5 text-success" id="successTotal">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small" style="font-size: 0.8rem;">ID Pembayaran:</span>
                        <span class="badge bg-light text-dark" id="successPaymentId">#0000</span>
                    </div>
                </div>

                <!-- Action Buttons: Side by Side -->
                <div class="row g-2">
                    <div class="col-6">
                        <button type="button" class="btn btn-outline-secondary w-100" data-bs-dismiss="modal" style="border-radius: 10px; padding: 10px;">
                            Tutup
                        </button>
                    </div>
                    <div class="col-6">
                        <a href="#" id="btnPrintReceipt" target="_blank" class="btn btn-success w-100" style="border-radius: 10px; padding: 10px; font-weight: 600; box-shadow: 0 4px 12px rgba(5, 150, 105, 0.2);">
                            <i class="bi bi-printer-fill me-1"></i> Cetak
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@keyframes scaleIn {
    0% {
        transform: scale(0);
        opacity: 0;
    }
    50% {
        transform: scale(1.1);
    }
    100% {
        transform: scale(1);
        opacity: 1;
    }
}
</style>

</script>

<script>
<?php if ($payment_success && $payment_id): ?>
document.addEventListener('DOMContentLoaded', function() {
    console.log('Payment Success: Auto-triggering modal');
    var modalEl = document.getElementById('modalSuccess');
    if (modalEl) {
        // Set dynamic values
        var successTotal = document.getElementById('successTotal');
        var successPaymentId = document.getElementById('successPaymentId');
        var btnPrintReceipt = document.getElementById('btnPrintReceipt');
        
        if (successTotal) successTotal.textContent = '<?= format_rupiah($payment_total) ?>';
        if (successPaymentId) successPaymentId.textContent = '#<?= str_pad($payment_id, 5, '0', STR_PAD_LEFT) ?>';
        if (btnPrintReceipt) btnPrintReceipt.href = 'cetak_kwitansi.php?id=<?= $payment_id ?>';

        // Try standard Bootstrap 5
        try {
            var bsModal = new bootstrap.Modal(modalEl);
            bsModal.show();
        } catch(e) {
            console.log('BS5 init failed, trying jQuery:', e);
            // Fallback to jQuery
            if (window.jQuery) {
                $(modalEl).modal('show');
            } else {
                // Last resort manual
                modalEl.style.display = 'block';
                modalEl.classList.add('show');
                document.body.classList.add('modal-open');
                // Ensure backdrop
                var backdrop = document.createElement('div');
                backdrop.className = 'modal-backdrop fade show';
                document.body.appendChild(backdrop);
            }
        }
    }
});
<?php endif; ?>
</script>

<script>
    const modalPembayaran = document.getElementById('modalPembayaran');
    const inputNoRm = document.getElementById('inputNoRm');
    const inputNama = document.getElementById('inputNama');
    const inputPoli = document.getElementById('inputPoli');
    const inputJenis = document.getElementById('inputJenis');
    const inputBiayaAdmin = document.getElementById('inputBiayaAdmin');
    const inputBiayaKonsultasi = document.getElementById('inputBiayaKonsultasi');
    const inputBiayaObat = document.getElementById('inputBiayaObat');
    const inputTotalTagihan = document.getElementById('inputTotalTagihan');
    const inputMetode = document.getElementById('inputMetode');
    const inputUangBayar = document.getElementById('inputUangBayar');
    const inputKembalian = document.getElementById('inputKembalian');
    const displayTotalTagihan = document.getElementById('displayTotalTagihan');
    const inputKunjunganId = document.getElementById('inputKunjunganId');

    function toNumber(value) {
        const parsed = parseFloat(value);
        return Number.isNaN(parsed) ? 0 : parsed;
    }

    function formatRupiah(value) {
        return 'Rp ' + value.toLocaleString('id-ID', { maximumFractionDigits: 0 });
    }

    function updateKembalian() {
        const totalTagihan = toNumber(inputTotalTagihan.dataset.raw || inputTotalTagihan.value);
        const uangBayar = toNumber(inputUangBayar.value);
        const kembalian = Math.max(0, uangBayar - totalTagihan);
        inputKembalian.textContent = formatRupiah(kembalian);
    }

    function applyPaymentRules(jenisPasien) {
        const metode = inputMetode.value;
        const isBpjs = jenisPasien === 'BPJS' || metode === 'BPJS';
        const isGratis = metode === 'GRATIS';
        let total = toNumber(inputTotalTagihan.dataset.total || 0);

        // EXTRA GUARD: Jika total dari dataset adalah 0 sementara breakdown ada isinya (seperti di screenshot user)
        // Maka hitung ulang manual dari komponen breakdown di JS
        if (total === 0 && !isBpjs && !isGratis) {
            const bAdmin = toNumber(inputBiayaAdmin.value.replace(/[^0-9]/g, ''));
            const bKonsul = toNumber(inputBiayaKonsultasi.value.replace(/[^0-9]/g, ''));
            const bTindakan = toNumber(inputBiayaTindakan.value.replace(/[^0-9]/g, ''));
            const bObat = toNumber(inputBiayaObat.value.replace(/[^0-9]/g, ''));
            total = bAdmin + bKonsul + bTindakan + bObat;
            console.log('JS Recalculation triggered: ', total);
        }

        if (isGratis) {
            total = 0;
        }

        inputTotalTagihan.dataset.raw = total;
        inputTotalTagihan.value = total;
        displayTotalTagihan.textContent = formatRupiah(total);

        // Enable/disable input berdasarkan total, bukan jenis pasien
        if (total > 0) {
            inputUangBayar.removeAttribute('readonly');
            inputUangBayar.disabled = false;
        } else {
            inputUangBayar.value = 0;
            inputUangBayar.setAttribute('readonly', 'readonly');
            inputUangBayar.disabled = true;
        }

        updateKembalian();
    }

    modalPembayaran.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const jenisPasien = button.getAttribute('data-jenis');
        const optionBpjs = inputMetode.querySelector('option[value="BPJS"]');

        inputKunjunganId.value = button.getAttribute('data-id');
        inputNoRm.value = button.getAttribute('data-no-rm');
        inputNama.value = button.getAttribute('data-nama');
        inputPoli.value = button.getAttribute('data-poli');
        inputJenis.value = jenisPasien;

        const biayaObat = toNumber(button.getAttribute('data-biaya-obat'));
        const biayaObatNonFormularium = toNumber(button.getAttribute('data-biaya-obat-non-formularium'));
        let biayaTindakan = toNumber(button.getAttribute('data-biaya-tindakan'));
        const totalTagihan = toNumber(button.getAttribute('data-total'));

        // Set breakdown fees
        const adminFee = <?= $admin_fee ?>;
        const consultationFee = <?= $consultation_fee ?>;
        
        // FALLBACK: Jika biaya tindakan nol tapi total tagihan besar,
        // kemungkinan data biaya_tindakan di database nol (data lama) tapi total sudah benar.
        // Kita hitung mundur: Tindakan = Total - Admin - Konsul - Obat
        if (biayaTindakan === 0 && totalTagihan > 0) {
            // Estimasi biaya tindakan dari sisa tagihan
            // Note: Ini asumsi untuk pasien UMUM atau BPJS Bayar Mandiri
            // Jika BPJS murni (gratis), totalTagihan biasanya 0, jadi logic ini aman.
            const estimatedTindakan = totalTagihan - adminFee - consultationFee - biayaObat;
            if (estimatedTindakan > 0) {
                console.log('Auto-fixing Biaya Tindakan from Total:', estimatedTindakan);
                biayaTindakan = estimatedTindakan;
            }
        }
        
        if (jenisPasien === 'BPJS') {
            inputBiayaAdmin.value = formatRupiah(0);
            inputBiayaKonsultasi.value = formatRupiah(0);
            
            // Fix: Use the actual calculated action fee (usually 0 for BPJS covered, but can be > 0 for Non-BPJS services)
            // The backend already handles the logic (returns 0 if covered, > 0 if not)
            inputBiayaTindakan.value = formatRupiah(biayaTindakan); 
            
            bpjsBreakdown.style.display = 'block';
            const formularium = biayaObat - biayaObatNonFormularium;
            biayaFormularium.textContent = formatRupiah(formularium) + ' (GRATIS)';
            biayaNonFormularium.textContent = formatRupiah(biayaObatNonFormularium);
        } else {
            inputBiayaAdmin.value = formatRupiah(adminFee);
            inputBiayaKonsultasi.value = formatRupiah(consultationFee);
            inputBiayaTindakan.value = formatRupiah(biayaTindakan);
            bpjsBreakdown.style.display = 'none';
        }
        inputBiayaObat.value = formatRupiah(biayaObat);

        inputTotalTagihan.dataset.total = totalTagihan;
        optionBpjs.disabled = jenisPasien !== 'BPJS';
        inputMetode.value = jenisPasien === 'BPJS' ? 'BPJS' : 'TUNAI';

        applyPaymentRules(jenisPasien);
    });

    inputMetode.addEventListener('change', function () {
        applyPaymentRules(inputJenis.value);
    });

    inputUangBayar.addEventListener('input', updateKembalian);

    // ========================================================
    // LOGIKA SCANNER AUTO-SUBMIT vs KETIK MANUAL
    // ========================================================
    const searchForm = document.getElementById('searchForm');
    const inputRM = document.getElementById('inputRM');
    
    let keyTimes = [];
    const SCAN_THRESHOLD = 50; // ms per karakter untuk dianggap sebagai scan

    inputRM.addEventListener('keydown', function(e) {
        const now = Date.now();
        
        // Simpan waktu penekanan tombol
        if (keyTimes.length > 20) keyTimes.shift();
        keyTimes.push(now);

        // Hitung kecepatan rata-rata
        let isScan = false;
        if (keyTimes.length > 2) {
            const duration = keyTimes[keyTimes.length - 1] - keyTimes[0];
            const avg = duration / (keyTimes.length - 1);
            isScan = avg < SCAN_THRESHOLD;
        }

        if (e.key === 'Enter') {
            if (!isScan && inputRM.value.length > 0) {
                // Jika ketik manual (lambat), cegah tombol Enter melakukan submit
                e.preventDefault();
                console.log('Ketik manual dideteksi: Tombol Enter dinonaktifkan. Silakan klik tombol Cari.');
                
                // Tambahkan feedback visual jika perlu
                inputRM.classList.add('is-invalid');
                setTimeout(() => inputRM.classList.remove('is-invalid'), 1000);
            } else {
                // Jika scan, biarkan Enter melakukan submit secara alami (atau picu manual)
                console.log('Scan barcode dideteksi: Melakukan auto-submit...');
            }
        }
    });

    // Reset kecepatan jika input kosong
    inputRM.addEventListener('input', function() {
        if (this.value === '') keyTimes = [];
    });
</script>

<script>
/**
 * REAL-TIME POLLING KASIR
 */
async function pollKasir() {
    // Hanya jalan jika tidak sedang mencari RM spesifik (agar tidak mengganggu hasil pencarian manual)
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('search_rm')) return;

    try {
        const response = await fetch('../../app/ajax/get_kasir_data.php');
        if (!response.ok) return;
        
        const data = await response.json();
        
        // 1. Update Badge Count
        const badge = document.getElementById('badge-kasir-count');
        if (badge) badge.textContent = data.antrian.length + ' Pasien';

        // 2. Update Queue Container
        const container = document.getElementById('kasirQueueContainer');
        if (container) {
            if (data.antrian.length === 0) {
                container.innerHTML = `
                    <div class="text-center py-5">
                        <div class="mb-3 text-muted" style="font-size: 2rem;"><i class="bi bi-check2-circle"></i></div>
                        <p class="text-muted small">Tidak ada antrian pembayaran saat ini.</p>
                    </div>`;
            } else {
                let html = `
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>No RM</th>
                                    <th>Nama Pasien</th>
                                    <th>Poli</th>
                                    <th>Jenis Pasien</th>
                                    <th>Status Kasir</th>
                                    <th>Total Tagihan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>`;
                
                data.antrian.forEach(row => {
                    html += `
                        <tr>
                            <td>${row.no_rm}</td>
                            <td>${row.nama}</td>
                            <td>${row.nama_poli}</td>
                            <td>${row.jenis_pembayaran.toUpperCase()}</td>
                            <td>${(row.status || 'menunggu').toUpperCase()}</td>
                            <td>${row.total_tagihan_fmt}</td>
                            <td>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-success"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalPembayaran"
                                    data-id="${row.id}"
                                    data-no-rm="${row.no_rm}"
                                    data-nama="${row.nama}"
                                    data-poli="${row.nama_poli}"
                                    data-jenis="${row.jenis_pembayaran.toUpperCase()}"
                                    data-total="${row.total_tagihan}"
                                    data-biaya-obat="${row.biaya_obat}"
                                    data-biaya-obat-non-formularium="${row.biaya_obat_non_formularium}"
                                    data-biaya-tindakan="${row.biaya_tindakan}"
                                >
                                    Bayar
                                </button>
                            </td>
                        </tr>`;
                });
                
                html += `</tbody></table></div>`;
                container.innerHTML = html;
            }
        }
        
    } catch (err) {
        console.error('Kasir Polling error:', err);
    }
}

// Jalankan polling setiap 8 detik
setInterval(pollKasir, 8000);
</script>

<?php require_once $ROOT . '/partials/footer_kasir.php'; ?>



