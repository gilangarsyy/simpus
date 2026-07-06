<?php
session_start();

$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(6);

$page_title = 'Form Skrining';
$active_menu = 'skrining_perawat';

function hitung_umur(?string $tgl_lahir): string
{
    if (!$tgl_lahir || $tgl_lahir === '0000-00-00') {
        return '-';
    }

    try {
        $birth = new DateTime($tgl_lahir);
        $today = new DateTime();
        if ($birth > $today) {
            return '-';
        }
        $diff = $birth->diff($today);
        return $diff->y . ' th';
    } catch (Exception $e) {
        return '-';
    }
}

$kunjungan_id = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kunjungan_id = isset($_POST['kunjungan_id']) ? (int)$_POST['kunjungan_id'] : 0;
} else {
    $kunjungan_id = isset($_GET['kunjungan_id']) ? (int)$_GET['kunjungan_id'] : 0;
}
$errors = [];
$success = '';
$identitas = null;
$poli_list = [];

if ($kunjungan_id <= 0) {
    $errors[] = 'Kunjungan tidak valid.';
}

if ($kunjungan_id > 0) {
$sql = "SELECT k.id, k.tgl_kunjungan, k.jenis_pembayaran, k.keluhan,
                   p.no_rm, p.nama AS nama_pasien, p.tgl_lahir, p.jk
            FROM kunjungan k
            JOIN pasien p ON p.id = k.pasien_id
            WHERE k.id = ?
            LIMIT 1";
    $stmt = mysqli_prepare($koneksi, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $kunjungan_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $identitas = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);
    }

    if (!$identitas) {
        $errors[] = 'Data kunjungan tidak ditemukan.';
    }
}

if ($identitas) {
    $today = date('Y-m-d');
    $poli_query = mysqli_query($koneksi, "
        SELECT p.id, p.nama_poli, p.kode_antrian, p.kuota_harian,
               (SELECT COUNT(*) FROM kunjungan k WHERE k.poli_id = p.id AND DATE(k.tgl_kunjungan) = '$today' AND k.status != 'dibatalkan') as terpakai
        FROM poli p 
        WHERE p.id != 8 
        ORDER BY p.nama_poli ASC
    ");
    if ($poli_query) {
        while ($row = mysqli_fetch_assoc($poli_query)) {
            $row['sisa'] = $row['kuota_harian'] > 0 ? ($row['kuota_harian'] - $row['terpakai']) : null;
            $poli_list[] = $row;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $keluhan = trim($_POST['keluhan_utama'] ?? '');
    $hasil_skrining = $_POST['hasil_skrining'] ?? '';
    $poli_tujuan_akhir = isset($_POST['poli_tujuan_akhir']) ? (int)$_POST['poli_tujuan_akhir'] : 0;

    $allowed_hasil = ['poli', 'observasi', 'rujukan', 'pulang'];
    if ($keluhan === '') {
        $errors[] = 'Keluhan utama wajib diisi.';
    }
    if (!in_array($hasil_skrining, $allowed_hasil, true)) {
        $errors[] = 'Hasil skrining wajib dipilih.';
    }

    if ($hasil_skrining === 'poli' && $poli_tujuan_akhir <= 0) {
        $errors[] = 'Poli tujuan akhir wajib dipilih.';
    }

    if (empty($errors)) {
        $screened_by = (int)($_SESSION['user_id'] ?? 0);
        $screened_at = date('Y-m-d H:i:s');
        $status_update = 'menunggu_skrining';
        $poli_id_update = null;
        $nomor_antrian = null;

        if ($hasil_skrining === 'poli') {
            $status_update = 'menunggu_poli';
            $poli_id_update = $poli_tujuan_akhir;
            $row_kode = null;

            $stmt_kode = mysqli_prepare($koneksi, "SELECT kode_antrian FROM poli WHERE id = ? LIMIT 1");
            if ($stmt_kode) {
                mysqli_stmt_bind_param($stmt_kode, 'i', $poli_id_update);
                mysqli_stmt_execute($stmt_kode);
                $result_kode = mysqli_stmt_get_result($stmt_kode);
                $row_kode = $result_kode ? mysqli_fetch_assoc($result_kode) : null;
                mysqli_stmt_close($stmt_kode);
            }

            $kode_antrian = $row_kode['kode_antrian'] ?? '';
            if ($kode_antrian === '') {
                $errors[] = 'Kode antrian poli tidak ditemukan.';
            } else {
                $stmt_max = mysqli_prepare(
                    $koneksi,
                    "SELECT MAX(CAST(SUBSTRING(nomor_antrian, LENGTH(?) + 2) AS UNSIGNED)) AS max_no
                     FROM kunjungan
                     WHERE poli_id = ?
                       AND DATE(tgl_kunjungan) = CURDATE()
                       AND nomor_antrian IS NOT NULL
                       AND nomor_antrian LIKE CONCAT(?, '-%')"
                );
                if ($stmt_max) {
                    mysqli_stmt_bind_param($stmt_max, 'sis', $kode_antrian, $poli_id_update, $kode_antrian);
                    mysqli_stmt_execute($stmt_max);
                    $result_max = mysqli_stmt_get_result($stmt_max);
                    $row_max = $result_max ? mysqli_fetch_assoc($result_max) : null;
                    mysqli_stmt_close($stmt_max);
                    $next_no = (int)($row_max['max_no'] ?? 0) + 1;
                    $nomor_antrian = $kode_antrian . '-' . str_pad((string)$next_no, 3, '0', STR_PAD_LEFT);
                } else {
                    $errors[] = 'Gagal menyiapkan nomor antrian.';
                }
            }
        } elseif ($hasil_skrining === 'observasi') {
            $status_update = 'observasi';
        } elseif ($hasil_skrining === 'rujukan') {
            $status_update = 'rujukan';
        } elseif ($hasil_skrining === 'pulang') {
            $status_update = 'selesai';
        }

        if (empty($errors)) {
            mysqli_begin_transaction($koneksi);
            $has_hasil = false;
            $has_screened_at = false;
            $has_screened_by = false;

            $check_hasil = mysqli_query($koneksi, "SHOW COLUMNS FROM kunjungan LIKE 'hasil_skrining'");
            if ($check_hasil && mysqli_num_rows($check_hasil) > 0) {
                $has_hasil = true;
            }
            $check_at = mysqli_query($koneksi, "SHOW COLUMNS FROM kunjungan LIKE 'screened_at'");
            if ($check_at && mysqli_num_rows($check_at) > 0) {
                $has_screened_at = true;
            }
            $check_by = mysqli_query($koneksi, "SHOW COLUMNS FROM kunjungan LIKE 'screened_by'");
            if ($check_by && mysqli_num_rows($check_by) > 0) {
                $has_screened_by = true;
            }

            $fields = [];
            $types = '';
            $params = [];

            $fields[] = 'status = ?';
            $types .= 's';
            $params[] = $status_update;

            $fields[] = 'poli_id = ?';
            $types .= 'i';
            $params[] = $poli_id_update;

            $fields[] = 'nomor_antrian = ?';
            $types .= 's';
            $params[] = $nomor_antrian;

            if ($has_hasil) {
                $fields[] = 'hasil_skrining = ?';
                $types .= 's';
                $params[] = $hasil_skrining;
            }
            if ($has_screened_at) {
                $fields[] = 'screened_at = ?';
                $types .= 's';
                $params[] = $screened_at;
            }
            if ($has_screened_by) {
                $fields[] = 'screened_by = ?';
                $types .= 'i';
                $params[] = $screened_by;
            }

            $types .= 'i';
            $params[] = $kunjungan_id;

            $sql_update = "UPDATE kunjungan SET " . implode(', ', $fields) . " WHERE id = ?";
            $stmt_update = mysqli_prepare($koneksi, $sql_update);
            if ($stmt_update) {
                mysqli_stmt_bind_param($stmt_update, $types, ...$params);
                $exec_ok = mysqli_stmt_execute($stmt_update);
                mysqli_stmt_close($stmt_update);
            } else {
                $exec_ok = false;
            }

            if ($exec_ok) {
                mysqli_commit($koneksi);
                $_SESSION['skrining_success'] = 'Skrining berhasil disimpan.';
                if ($hasil_skrining === 'poli' && $nomor_antrian !== null) {
                    $_SESSION['open_struk_kunjungan_id'] = $kunjungan_id;
                }
                header('Location: perawat_skrining.php');
                exit;
            }

            mysqli_rollback($koneksi);
            $errors[] = 'Gagal menyimpan hasil skrining.';
        }
    }
}

$poli_key = '';
$poli_label = 'Tentukan Poli Tujuan';

require_once $ROOT . '/modules/loket/partials/header.php';
?>

<style>
    :root {
        --puskesmas-green: #059669;
        --puskesmas-dark: #065f46;
        --gray-100: #f3f4f6;
        --gray-200: #e5e7eb;
        --gray-600: #4b5563;
        --gray-900: #0f172a;
    }

    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        padding-bottom: 16px;
        border-bottom: 1px solid var(--gray-200);
    }

    .page-title {
        font-weight: 700;
        color: var(--gray-900);
        margin: 0;
    }



    .page-subtitle {
        color: var(--gray-600);
        font-size: 0.95rem;
        margin: 4px 0 0;
    }

    /* PREMIUM CARD DESIGN */
    .premium-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid var(--gray-200);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        padding: 24px;
        margin-bottom: 24px;
        transition: box-shadow 0.3s ease;
    }

    .premium-card:hover {
        box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
    }

    .card-title-premium {
        font-size: 1rem;
        font-weight: 700;
        color: var(--gray-900);
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .card-title-premium i {
        color: var(--puskesmas-green);
    }

    /* IDENTITY SECTION */
    .identity-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        gap: 20px;
    }

    .identity-item {
        display: flex;
        flex-direction: column;
    }

    .info-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        font-weight: 700;
        margin-bottom: 4px;
    }

    .info-value {
        font-weight: 600;
        color: var(--gray-900);
        font-size: 0.95rem;
    }

    /* MODERN FORM CONTROLS */
    .form-label {
        font-weight: 600;
        color: #334155;
        font-size: 0.875rem;
        margin-bottom: 8px;
    }

    .premium-input {
        border: 1.5px solid #e2e8f0 !important;
        border-radius: 10px !important;
        padding: 10px 14px !important;
        font-size: 0.9rem !important;
        transition: all 0.2s ease !important;
    }

    .premium-input:focus {
        border-color: var(--puskesmas-green) !important;
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1) !important;
        background-color: #fff !important;
    }

    .btn-premium-save {
        background: linear-gradient(135deg, var(--puskesmas-green), var(--puskesmas-dark));
        color: white;
        border: none;
        border-radius: 10px;
        padding: 10px 24px;
        font-weight: 600;
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.2);
        transition: all 0.2s ease;
    }

    .btn-premium-save:hover {
        transform: translateY(-1px);
        box-shadow: 0 6px 16px rgba(5, 150, 105, 0.3);
        color: white;
    }

    .btn-premium-cancel {
        border-radius: 10px;
        padding: 10px 24px;
        font-weight: 600;
        color: #64748b;
        border: 1.5px solid #e2e8f0;
        transition: all 0.2s ease;
    }

    .btn-premium-cancel:hover {
        background-color: #f8fafc;
        border-color: #cbd5e1;
        color: #334155;
    }

    /* DYNAMIC SECTIONS ANIMATION */
    .section-animate {
        animation: fadeIn 0.4s ease-out;
    }

    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .skrining-sub-section {
        border-top: 1px solid #f1f5f9;
        margin-top: 20px;
        padding-top: 20px;
    }

    /* CUSTOM PREMIUM DROPDOWN */
    .premium-select-wrapper {
        position: relative;
        width: 100%;
    }

    .premium-select-trigger {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 14px;
        font-size: 0.9rem;
        font-weight: 500;
        color: #334155;
        background-color: #f8fafc;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.2s ease;
        user-select: none;
    }

    .premium-select-trigger:hover {
        border-color: #cbd5e1;
        background-color: #f1f5f9;
    }

    .premium-select-wrapper.active .premium-select-trigger {
        border-color: var(--puskesmas-green);
        background-color: #fff;
        box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.1);
    }

    .premium-select-trigger .chevron {
        font-size: 0.8rem;
        transition: transform 0.3s ease;
        color: #94a3b8;
    }

    .premium-select-wrapper.active .premium-select-trigger .chevron {
        transform: rotate(180deg);
        color: var(--puskesmas-green);
    }

    .premium-select-menu {
        position: absolute;
        top: calc(100% + 8px);
        left: 0;
        right: 0;
        background: white;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 12px 30px -5px rgba(0, 0, 0, 0.15), 0 8px 12px -6px rgba(0, 0, 0, 0.1);
        z-index: 9999; /* Enormous z-index to stay on top */
        overflow: hidden;
        opacity: 0;
        visibility: hidden;
        transform: translateY(-10px);
        transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
    }

    /* Support for opening upwards if space is limited below */
    .premium-select-wrapper.drop-up .premium-select-menu {
        top: auto;
        bottom: calc(100% + 8px);
        transform: translateY(10px);
    }

    .premium-select-wrapper.active.drop-up .premium-select-menu {
        transform: translateY(0);
    }

    .premium-select-wrapper.active .premium-select-menu {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }

    .premium-select-options {
        max-height: 200px; /* More compact max-height as requested */
        overflow-y: auto;
        padding: 6px;
    }

    .premium-select-option {
        padding: 10px 12px;
        font-size: 0.85rem;
        font-weight: 500;
        color: #475569;
        border-radius: 8px;
        cursor: pointer;
        transition: all 0.15s ease;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .premium-select-option:hover {
        background-color: #f1f5f9;
        color: var(--puskesmas-green);
    }

    .premium-select-option.selected {
        background-color: #ecfdf5;
        color: var(--puskesmas-dark);
    }

    /* Custom scrollbar for dropdown - make it slightly more visible but clean */
    .premium-select-options::-webkit-scrollbar {
        width: 6px;
    }
    .premium-select-options::-webkit-scrollbar-track {
        background: #f8fafc;
        border-radius: 0 12px 12px 0;
    }
    .premium-select-options::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 10px;
        border: 1px solid #f8fafc;
    }
    .premium-select-options::-webkit-scrollbar-thumb:hover {
        background: #94a3b8;
    }

    /* Patient Identity Card */
    .patient-identity-card {
        display: flex;
        gap: 24px;
        align-items: flex-start;
    }

    .patient-identity-avatar {
        width: 80px;
        height: 80px;
        border-radius: 16px;
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 2rem;
        font-weight: 700;
        flex-shrink: 0;
        box-shadow: 0 8px 20px rgba(5, 150, 105, 0.3);
    }

    .patient-identity-content {
        flex: 1;
        min-width: 0;
    }

    .patient-identity-header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        margin-bottom: 16px;
        gap: 16px;
    }

    .patient-identity-name {
        font-size: 1.5rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 12px;
        line-height: 1.2;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .patient-identity-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 16px;
        font-size: 0.9rem;
        color: #64748b;
        margin-bottom: 16px;
    }

    .patient-identity-meta-item {
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .patient-identity-meta-item i {
        color: #94a3b8;
    }

    .patient-identity-payment {
        font-size: 0.7rem;
        padding: 4px 10px;
        border-radius: 999px;
        font-weight: 600;
        white-space: nowrap;
        align-self: flex-start;
    }

    .payment-badge-bpjs {
        background: #dbeafe;
        color: #1e40af;
        border: 1px solid #bfdbfe;
    }

    .payment-badge-umum {
        background: #d1fae5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .patient-identity-keluhan {
        background: #f0fdf4;
        border-left: 4px solid #10b981;
        padding: 16px;
        border-radius: 10px;
        margin-bottom: 16px;
    }

    .patient-identity-keluhan-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #059669;
        font-weight: 700;
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .patient-identity-keluhan-text {
        color: #0f172a;
        font-size: 1rem;
        line-height: 1.6;
        font-weight: 500;
    }

    .patient-identity-info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 16px;
    }

    .patient-identity-info-item {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .patient-identity-info-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #94a3b8;
        font-weight: 600;
    }

    .patient-identity-info-value {
        font-size: 0.95rem;
        font-weight: 600;
        color: #334155;
    }

    @media (max-width: 768px) {
        .patient-identity-card {
            flex-direction: column;
        }

        .patient-identity-header {
            flex-direction: column;
        }
    }
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <div class="page-header">
                <div>
                    <h1 class="h4 page-title">
                        <i class="bi bi-clipboard2-pulse me-2"></i>Form Skrining Perawat
                    </h1>
                    <div class="page-subtitle">Isi skrining dasar pasien</div>
                </div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <?php foreach ($errors as $err): ?>
                        <div><?= htmlspecialchars($err) ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <?= htmlspecialchars($success) ?>
                </div>
            <?php endif; ?>

            <?php if ($identitas): ?>
                <?php
                function get_initials_form($name) {
                    if (empty($name)) return 'P';
                    $words = explode(' ', trim($name));
                    $initials = '';
                    foreach (array_slice($words, 0, 2) as $w) {
                        if (!empty($w)) $initials .= strtoupper($w[0]);
                    }
                    return $initials ?: 'P';
                }
                $payment_class = strtolower($identitas['jenis_pembayaran']) === 'bpjs' ? 'payment-badge-bpjs' : 'payment-badge-umum';
                ?>
                <div class="premium-card">
                    <h5 class="card-title-premium">
                        <i class="bi bi-person-badge"></i> Identitas Pasien
                    </h5>
                    
                    <div class="patient-identity-card">
                        <div class="patient-identity-avatar">
                            <?= get_initials_form($identitas['nama_pasien'] ?? '') ?>
                        </div>
                        
                        <div class="patient-identity-content">
                            <div class="patient-identity-name">
                                <?= htmlspecialchars($identitas['nama_pasien'] ?? '-') ?>
                                <div class="patient-identity-payment <?= $payment_class ?>">
                                    <?= strtoupper(htmlspecialchars($identitas['jenis_pembayaran'] ?? '-')) ?>
                                </div>
                            </div>
                            
                            <div class="patient-identity-meta">
                                <span class="patient-identity-meta-item">
                                    <i class="bi bi-credit-card-2-front"></i>
                                    <?= htmlspecialchars($identitas['no_rm'] ?? '-') ?>
                                </span>
                                <span class="patient-identity-meta-item">
                                    <i class="bi bi-calendar-event"></i>
                                    <?= htmlspecialchars(hitung_umur($identitas['tgl_lahir'] ?? null)) ?>
                                </span>
                                <span class="patient-identity-meta-item">
                                    <i class="bi bi-gender-<?= $identitas['jk'] == 'L' ? 'male' : 'female' ?>"></i>
                                    <?= $identitas['jk'] == 'L' ? 'Laki-laki' : 'Perempuan' ?>
                                </span>
                            </div>

                            <div class="patient-identity-keluhan">
                                <div class="patient-identity-keluhan-label">
                                    <i class="bi bi-chat-left-text"></i>
                                    Keluhan Pendaftaran
                                </div>
                                <div class="patient-identity-keluhan-text">
                                    <?= htmlspecialchars($identitas['keluhan'] ?? 'Tidak ada keluhan') ?>
                                </div>
                            </div>

                            <div class="patient-identity-info-grid">
                                <div class="patient-identity-info-item">
                                    <span class="patient-identity-info-label">Waktu Pendaftaran</span>
                                    <span class="patient-identity-info-value">
                                        <i class="bi bi-clock me-1"></i>
                                        <?= !empty($identitas['tgl_kunjungan']) ? htmlspecialchars(date('d/m/Y H:i', strtotime($identitas['tgl_kunjungan']))) : '-' ?>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <form method="post" action="save_skrining.php" id="skriningForm" data-poli-key="<?= htmlspecialchars($poli_key) ?>">
                    <div class="premium-card">
                        <h5 class="card-title-premium">
                            <i class="bi bi-clipboard-pulse"></i> Skrining Dasar
                        </h5>
                        <input type="hidden" name="kunjungan_id" value="<?= (int)$kunjungan_id ?>">
                        <div class="mb-4">
                            <label class="form-label">Keluhan Utama <span class="text-danger">*</span></label>
                            <?php
                            $keluhan_utama = $_POST['keluhan_utama'] ?? ($identitas['keluhan'] ?? '');
                            ?>
                            <textarea class="form-control premium-input" name="keluhan_utama" rows="3" required placeholder="Jelaskan keluhan utama pasien..."><?= htmlspecialchars($keluhan_utama) ?></textarea>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Alergi Obat (opsional)</label>
                            <input type="text" class="form-control premium-input" name="alergi_obat" value="<?= htmlspecialchars($_POST['alergi_obat'] ?? '') ?>" placeholder="Contoh: amoksisilin, parasetamol">
                        </div>

                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label">Hasil Skrining <span class="text-danger">*</span></label>
                                <?php $hasil_skrining = $_POST['hasil_skrining'] ?? ''; ?>
                                <div class="premium-select-wrapper" id="hasilSkriningWrapper">
                                    <input type="hidden" name="hasil_skrining" id="hasilSkrining" value="<?= htmlspecialchars($hasil_skrining) ?>" required>
                                    <div class="premium-select-trigger">
                                        <span class="trigger-text">-- Pilih Hasil Skrining --</span>
                                        <i class="bi bi-chevron-down chevron"></i>
                                    </div>
                                    <div class="premium-select-menu">
                                        <div class="premium-select-options">
                                            <div class="premium-select-option" data-value="poli" <?= $hasil_skrining === 'poli' ? 'data-selected="true"' : '' ?>>
                                                <span class="option-icon"><i class="bi bi-hospital"></i></span> Lanjut Ke Poli
                                            </div>
                                            <div class="premium-select-option" data-value="observasi" <?= $hasil_skrining === 'observasi' ? 'data-selected="true"' : '' ?>>
                                                <span class="option-icon"><i class="bi bi-eye"></i></span> Observasi
                                            </div>
                                            <div class="premium-select-option" data-value="rujukan" <?= $hasil_skrining === 'rujukan' ? 'data-selected="true"' : '' ?>>
                                                <span class="option-icon"><i class="bi bi-box-arrow-right"></i></span> Rujukan
                                            </div>
                                            <div class="premium-select-option" data-value="pulang" <?= $hasil_skrining === 'pulang' ? 'data-selected="true"' : '' ?>>
                                                <span class="option-icon"><i class="bi bi-house"></i></span> Pulang
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-7" id="poliTujuanAkhirWrap">
                                <label class="form-label">Tujuan Poli</label>
                                <?php $poli_tujuan_akhir = $_POST['poli_tujuan_akhir'] ?? ''; ?>
                                <div class="premium-select-wrapper" id="poliTujuanAkhirWrapper">
                                    <input type="hidden" name="poli_tujuan_akhir" id="poliTujuanAkhir" value="<?= htmlspecialchars($poli_tujuan_akhir) ?>">
                                    <div class="premium-select-trigger">
                                        <span class="trigger-text">-- Pilih Poli Tujuan --</span>
                                        <i class="bi bi-chevron-down chevron"></i>
                                    </div>
                                    <div class="premium-select-menu">
                                        <div class="premium-select-options">
                                            <?php foreach ($poli_list as $poli): ?>
                                                <?php
                                                $selected = ((string)$poli_tujuan_akhir === (string)$poli['id']);
                                                $poli_key_option = '';
                                                $poli_name = strtolower((string)($poli['nama_poli'] ?? ''));
                                                if (strpos($poli_name, 'umum') !== false) {
                                                    $poli_key_option = 'umum';
                                                } elseif (strpos($poli_name, 'gigi') !== false) {
                                                    $poli_key_option = 'gigi';
                                                } elseif (strpos($poli_name, 'kia') !== false || strpos($poli_name, 'kb') !== false) {
                                                    $poli_key_option = 'kia_kb';
                                                } elseif (strpos($poli_name, 'mtbs') !== false) {
                                                    $poli_key_option = 'mtbs';
                                                } elseif (strpos($poli_name, 'imunisasi') !== false) {
                                                    $poli_key_option = 'imunisasi';
                                                } elseif (strpos($poli_name, 'gizi') !== false) {
                                                    $poli_key_option = 'gizi';
                                                } elseif (strpos($poli_name, 'lansia') !== false) {
                                                    $poli_key_option = 'lansia';
                                                }
                                                ?>
                                                <div class="premium-select-option d-flex justify-content-between align-items-center" 
                                                     data-value="<?= (int)$poli['id'] ?>" 
                                                     data-key="<?= htmlspecialchars($poli_key_option) ?>"
                                                     <?= $selected ? 'data-selected="true"' : '' ?>
                                                     <?= ($poli['sisa'] !== null && $poli['sisa'] <= 0) ? 'style="opacity: 0.6; cursor: not-allowed;"' : '' ?>>
                                                    <span><?= htmlspecialchars($poli['nama_poli']) ?></span>
                                                    <?php if ($poli['kuota_harian'] > 0): ?>
                                                        <span class="badge rounded-pill <?= $poli['sisa'] <= 0 ? 'bg-danger' : 'bg-slate-100 text-slate-600' ?>" style="font-size: 0.65rem;">
                                                            <?= $poli['sisa'] <= 0 ? 'PENUH' : 'Sisa: ' . $poli['sisa'] ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div id="skriningPoliSection" class="skrining-sub-section">
                            <h6 class="card-title-premium mb-4">
                                <i class="bi bi-hospital"></i> Skrining Khusus Poli: <span id="poliLabelText" class="text-success"><?= htmlspecialchars($poli_label) ?></span>
                            </h6>

                            <div class="row g-4">
                                <div class="col-md-12" id="vitalToggleWrap">
                                    <label class="form-label d-block">Apakah Vital Sign Perlu Diukur?</label>
                                    <?php $vital_diukur = $_POST['vital_sign_diukur'] ?? '0'; ?>
                                    <div class="form-check form-check-inline me-4">
                                        <input class="form-check-input" type="radio" name="vital_sign_diukur" id="vitalYa" value="1" <?= $vital_diukur === '1' ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-semibold" for="vitalYa">Ya, Ukur Sekarang</label>
                                    </div>
                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="vital_sign_diukur" id="vitalTidak" value="0" <?= $vital_diukur !== '1' ? 'checked' : '' ?>>
                                        <label class="form-check-label text-muted" for="vitalTidak">Tidak Perlu</label>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3 mt-1" id="vitalFields">
                                <div class="col-md-3" data-vital="suhu">
                                    <label class="form-label">Suhu Tubuh (°C)</label>
                                    <input type="number" step="0.1" class="form-control premium-input" name="suhu" value="<?= htmlspecialchars($_POST['suhu'] ?? '') ?>" placeholder="Contoh: 36.5">
                                </div>
                                <div class="col-md-3" data-vital="td">
                                    <label class="form-label">Tekanan Darah (mmHg)</label>
                                    <input type="text" class="form-control premium-input" name="tekanan_darah" placeholder="Contoh: 120/80" value="<?= htmlspecialchars($_POST['tekanan_darah'] ?? '') ?>">
                                </div>
                                <div class="col-md-3" data-vital="nadi">
                                    <label class="form-label">Nadi (x/menit)</label>
                                    <input type="number" class="form-control premium-input" name="nadi" placeholder="Contoh: 80" value="<?= htmlspecialchars($_POST['nadi'] ?? '') ?>">
                                </div>
                                <div class="col-md-3" data-vital="pernapasan">
                                    <label class="form-label">Respirasi (x/menit)</label>
                                    <input type="number" class="form-control premium-input" name="respirasi" placeholder="Contoh: 20" value="<?= htmlspecialchars($_POST['respirasi'] ?? '') ?>">
                                </div>
                                <div class="col-md-3" data-vital="bb">
                                    <label class="form-label">Berat Badan (kg)</label>
                                    <input type="number" step="0.1" class="form-control premium-input" name="berat_badan" placeholder="Contoh: 60" value="<?= htmlspecialchars($_POST['berat_badan'] ?? '') ?>">
                                </div>
                                <div class="col-md-3" data-vital="tb">
                                    <label class="form-label">Tinggi Badan (cm)</label>
                                    <input type="number" step="0.1" class="form-control premium-input" name="tinggi_badan" placeholder="Contoh: 165" value="<?= htmlspecialchars($_POST['tinggi_badan'] ?? '') ?>">
                                </div>
                                <div class="col-md-3" data-vital="spo2">
                                    <label class="form-label">SpO2 (%)</label>
                                    <input type="number" class="form-control premium-input" name="spo2" placeholder="Contoh: 98" value="<?= htmlspecialchars($_POST['spo2'] ?? '') ?>">
                                </div>
                            </div>

                            <!-- KHUSUS POLI UMUM -->
                            <div class="row g-3 mt-3 d-none section-animate" data-poli-section="umum">
                                <div class="col-md-12">
                                    <label class="form-label d-block">Kondisi Umum</label>
                                    <?php $kondisi_buruk = $_POST['kondisi_umum_buruk'] ?? ''; ?>
                                    <div class="form-check form-switch bg-light p-3 rounded-3 border">
                                        <input class="form-check-input ms-0 me-3" type="checkbox" name="kondisi_umum_buruk" id="kondisiBuruk" value="Ya" <?= $kondisi_buruk === 'Ya' ? 'checked' : '' ?>>
                                        <label class="form-check-label fw-semibold text-danger" for="kondisiBuruk">Tandai Jika Kondisi Umum Pasien Buruk</label>
                                    </div>
                                </div>
                            </div>

                            <!-- KHUSUS POLI GIGI -->
                            <div class="row g-3 mt-3 d-none section-animate" data-poli-section="gigi">
                                <div class="col-12">
                                    <div class="alert alert-warning border-warning border-opacity-25 bg-warning bg-opacity-10 d-flex align-items-center gap-3 rounded-4 mb-0">
                                        <i class="bi bi-exclamation-triangle-fill fs-4 text-warning"></i>
                                        <div class="small">
                                            <strong class="d-block mb-1">SOP Poli Gigi:</strong>
                                            Pengukuran <b>Tekanan Darah</b> dan <b>Nadi</b> sangat dianjurkan untuk mendeteksi risiko komplikasi sebelum tindakan dental (pencabutan/anestesi).
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Lokasi Gigi</label>
                                    <?php $lokasi = $_POST['lokasi_gigi'] ?? ''; ?>
                                    <div class="premium-select-wrapper">
                                        <input type="hidden" name="lokasi_gigi" value="<?= htmlspecialchars($lokasi) ?>">
                                        <div class="premium-select-trigger">
                                            <span class="trigger-text">-- Pilih Lokasi --</span>
                                            <i class="bi bi-chevron-down chevron"></i>
                                        </div>
                                        <div class="premium-select-menu">
                                            <div class="premium-select-options">
                                                <div class="premium-select-option" data-value="">-- Pilih Lokasi --</div>
                                                <div class="premium-select-option" data-value="Atas" <?= $lokasi === 'Atas' ? 'data-selected="true"' : '' ?>>Atas</div>
                                                <div class="premium-select-option" data-value="Bawah" <?= $lokasi === 'Bawah' ? 'data-selected="true"' : '' ?>>Bawah</div>
                                                <div class="premium-select-option" data-value="Kanan" <?= $lokasi === 'Kanan' ? 'data-selected="true"' : '' ?>>Kanan</div>
                                                <div class="premium-select-option" data-value="Kiri" <?= $lokasi === 'Kiri' ? 'data-selected="true"' : '' ?>>Kiri</div>
                                                <div class="premium-select-option" data-value="Depan" <?= $lokasi === 'Depan' ? 'data-selected="true"' : '' ?>>Depan</div>
                                                <div class="premium-select-option" data-value="Belakang" <?= $lokasi === 'Belakang' ? 'data-selected="true"' : '' ?>>Belakang</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- KHUSUS IMUNISASI -->
                            <div class="row g-3 mt-3 d-none section-animate" data-poli-section="imunisasi">
                                <div class="col-md-4">
                                    <label class="form-label">Jenis Imunisasi</label>
                                    <?php $jenis_imunisasi = $_POST['jenis_imunisasi'] ?? ''; ?>
                                    <div class="premium-select-wrapper">
                                        <input type="hidden" name="jenis_imunisasi" value="<?= htmlspecialchars($jenis_imunisasi) ?>">
                                        <div class="premium-select-trigger">
                                            <span class="trigger-text">-- Pilih Jenis --</span>
                                            <i class="bi bi-chevron-down chevron"></i>
                                        </div>
                                        <div class="premium-select-menu">
                                            <div class="premium-select-options">
                                                <div class="premium-select-option" data-value="">-- Pilih Jenis --</div>
                                                <?php foreach (['BCG', 'Polio', 'DPT', 'Campak', 'Hepatitis B', 'Hib'] as $opsi): ?>
                                                    <div class="premium-select-option" data-value="<?= $opsi ?>" <?= $jenis_imunisasi === $opsi ? 'data-selected="true"' : '' ?>><?= $opsi ?></div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Riwayat Imunisasi</label>
                                    <textarea class="form-control premium-input" name="riwayat_imunisasi" rows="2" placeholder="Sebutkan riwayat imunisasi sebelumnya..."><?= htmlspecialchars($_POST['riwayat_imunisasi'] ?? '') ?></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">KIPI (Kejadian Ikutan)</label>
                                    <textarea class="form-control premium-input" name="kipi" rows="2" placeholder="Sebutkan jika ada reaksi pasca imunisasi..."><?= htmlspecialchars($_POST['kipi'] ?? '') ?></textarea>
                                </div>
                            </div>

                            <!-- KHUSUS KIA/KB -->
                            <div class="row g-3 mt-3 d-none section-animate" data-poli-section="kia_kb">
                                <div class="col-md-4">
                                    <label class="form-label">Status Kehamilan / KB</label>
                                    <?php $status_kehamilan_kb = $_POST['status_kehamilan_kb'] ?? ''; ?>
                                    <div class="premium-select-wrapper">
                                        <input type="hidden" name="status_kehamilan_kb" value="<?= htmlspecialchars($status_kehamilan_kb) ?>">
                                        <div class="premium-select-trigger">
                                            <span class="trigger-text">-- Pilih Status --</span>
                                            <i class="bi bi-chevron-down chevron"></i>
                                        </div>
                                        <div class="premium-select-menu">
                                            <div class="premium-select-options">
                                                <div class="premium-select-option" data-value="">-- Pilih Status --</div>
                                                <div class="premium-select-option" data-value="Hamil" <?= $status_kehamilan_kb === 'Hamil' ? 'data-selected="true"' : '' ?>>?? Hamil</div>
                                                <div class="premium-select-option" data-value="Tidak Hamil" <?= $status_kehamilan_kb === 'Tidak Hamil' ? 'data-selected="true"' : '' ?>>????? Tidak Hamil</div>
                                                <div class="premium-select-option" data-value="KB" <?= $status_kehamilan_kb === 'KB' ? 'data-selected="true"' : '' ?>>?? KB</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Usia Kehamilan</label>
                                    <input type="text" class="form-control premium-input" name="usia_kehamilan" value="<?= htmlspecialchars($_POST['usia_kehamilan'] ?? '') ?>" placeholder="Contoh: 20 minggu">
                                </div>
                            </div>

                            <!-- KHUSUS MTBS -->
                            <div class="row g-3 mt-3 d-none section-animate" data-poli-section="mtbs">
                                <div class="col-md-4">
                                    <label class="form-label">Umur Anak</label>
                                    <?php $umur_anak = $_POST['umur_anak'] ?? ''; ?>
                                    <div class="premium-select-wrapper">
                                        <input type="hidden" name="umur_anak" value="<?= htmlspecialchars($umur_anak) ?>">
                                        <div class="premium-select-trigger">
                                            <span class="trigger-text">-- Pilih Kategori Umur --</span>
                                            <i class="bi bi-chevron-down chevron"></i>
                                        </div>
                                        <div class="premium-select-menu">
                                            <div class="premium-select-options">
                                                <div class="premium-select-option" data-value="">-- Pilih Kategori Umur --</div>
                                                <div class="premium-select-option" data-value="0-2 bulan" <?= $umur_anak === '0-2 bulan' ? 'data-selected="true"' : '' ?>>?? 0-2 bulan</div>
                                                <div class="premium-select-option" data-value="3-11 bulan" <?= $umur_anak === '3-11 bulan' ? 'data-selected="true"' : '' ?>>?? 3-11 bulan</div>
                                                <div class="premium-select-option" data-value="1-5 tahun" <?= $umur_anak === '1-5 tahun' ? 'data-selected="true"' : '' ?>>?? 1-5 tahun</div>
                                                <div class="premium-select-option" data-value=">5 tahun" <?= $umur_anak === '>5 tahun' ? 'data-selected="true"' : '' ?>>?? &gt;5 tahun</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Status Gizi (MTBS)</label>
                                    <?php $status_gizi = $_POST['status_gizi'] ?? ''; ?>
                                    <div class="premium-select-wrapper">
                                        <input type="hidden" name="status_gizi" value="<?= htmlspecialchars($status_gizi) ?>">
                                        <div class="premium-select-trigger">
                                            <span class="trigger-text">-- Pilih Status Gizi --</span>
                                            <i class="bi bi-chevron-down chevron"></i>
                                        </div>
                                        <div class="premium-select-menu">
                                            <div class="premium-select-options">
                                                <div class="premium-select-option" data-value="">-- Pilih Status Gizi --</div>
                                                <div class="premium-select-option" data-value="Baik" <?= $status_gizi === 'Baik' ? 'data-selected="true"' : '' ?>>?? Baik</div>
                                                <div class="premium-select-option" data-value="Kurang" <?= $status_gizi === 'Kurang' ? 'data-selected="true"' : '' ?>>?? Kurang</div>
                                                <div class="premium-select-option" data-value="Buruk" <?= $status_gizi === 'Buruk' ? 'data-selected="true"' : '' ?>>?? Buruk</div>
                                                <div class="premium-select-option" data-value="Lebih" <?= $status_gizi === 'Lebih' ? 'data-selected="true"' : '' ?>>?? Lebih</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-12 mt-3">
                                    <label class="form-label d-block">Tanda Bahaya Umum</label>
                                    <?php
                                    $tanda_bahaya = $_POST['tanda_bahaya'] ?? [];
                                    if (!is_array($tanda_bahaya)) {
                                        $tanda_bahaya = [];
                                    }
                                    $opsi_bahaya = ['Demam', 'Sesak', 'Diare', 'Kejang', 'Letargis', 'Tidak Bisa Minum'];
                                    ?>
                                    <div class="d-flex flex-wrap gap-3">
                                        <?php foreach ($opsi_bahaya as $opsi): ?>
                                            <div class="form-check bg-light border p-2 px-3 rounded-pill">
                                                <input class="form-check-input" type="checkbox" name="tanda_bahaya[]" value="<?= htmlspecialchars($opsi) ?>" id="bahaya<?= htmlspecialchars($opsi) ?>" <?= in_array($opsi, $tanda_bahaya, true) ? 'checked' : '' ?>>
                                                <label class="form-check-label fw-medium" for="bahaya<?= htmlspecialchars($opsi) ?>">
                                                    <?= htmlspecialchars($opsi) ?>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>

                            <!-- KHUSUS GIZI -->
                            <div class="row g-3 mt-3 d-none section-animate" data-poli-section="gizi">
                                <div class="col-md-4">
                                    <label class="form-label">Status Gizi</label>
                                    <?php $status_gizi = $_POST['status_gizi'] ?? ''; ?>
                                    <div class="premium-select-wrapper">
                                        <input type="hidden" name="status_gizi" value="<?= htmlspecialchars($status_gizi) ?>">
                                        <div class="premium-select-trigger">
                                            <span class="trigger-text">-- Pilih Status Gizi --</span>
                                            <i class="bi bi-chevron-down chevron"></i>
                                        </div>
                                        <div class="premium-select-menu">
                                            <div class="premium-select-options">
                                                <div class="premium-select-option" data-value="">-- Pilih Status Gizi --</div>
                                                <div class="premium-select-option" data-value="Baik" <?= $status_gizi === 'Baik' ? 'data-selected="true"' : '' ?>>?? Baik</div>
                                                <div class="premium-select-option" data-value="Kurang" <?= $status_gizi === 'Kurang' ? 'data-selected="true"' : '' ?>>?? Kurang</div>
                                                <div class="premium-select-option" data-value="Buruk" <?= $status_gizi === 'Buruk' ? 'data-selected="true"' : '' ?>>?? Buruk</div>
                                                <div class="premium-select-option" data-value="Lebih" <?= $status_gizi === 'Lebih' ? 'data-selected="true"' : '' ?>>?? Lebih</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label">Rencana Diet</label>
                                    <textarea class="form-control premium-input" name="rencana_diet" rows="2" placeholder="Jelaskan rencana diet pasien..."><?= htmlspecialchars($_POST['rencana_diet'] ?? '') ?></textarea>
                                </div>
                            </div>

                            <!-- KHUSUS LANSIA -->
                            <div class="row g-3 mt-3 d-none section-animate" data-poli-section="lansia">
                                <div class="col-md-6">
                                    <label class="form-label">Penyakit Penyerta</label>
                                    <textarea class="form-control premium-input" name="penyakit_penyerta" rows="2" placeholder="Daftar penyakit penyerta..."><?= htmlspecialchars($_POST['penyakit_penyerta'] ?? '') ?></textarea>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Risiko Jatuh</label>
                                    <?php $risiko_jatuh = $_POST['risiko_jatuh'] ?? ''; ?>
                                    <div class="premium-select-wrapper">
                                        <input type="hidden" name="risiko_jatuh" value="<?= htmlspecialchars($risiko_jatuh) ?>">
                                        <div class="premium-select-trigger">
                                            <span class="trigger-text">-- Pilih Tingkat Risiko --</span>
                                            <i class="bi bi-chevron-down chevron"></i>
                                        </div>
                                        <div class="premium-select-menu">
                                            <div class="premium-select-options">
                                                <div class="premium-select-option" data-value="">-- Pilih Tingkat Risiko --</div>
                                                <div class="premium-select-option" data-value="Rendah" <?= $risiko_jatuh === 'Rendah' ? 'data-selected="true"' : '' ?>>?? Rendah</div>
                                                <div class="premium-select-option" data-value="Sedang" <?= $risiko_jatuh === 'Sedang' ? 'data-selected="true"' : '' ?>>?? Sedang</div>
                                                <div class="premium-select-option" data-value="Tinggi" <?= $risiko_jatuh === 'Tinggi' ? 'data-selected="true"' : '' ?>>?? Tinggi</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-3 mt-5">
                            <a href="perawat_skrining.php" class="btn btn-premium-cancel">
                                <i class="bi bi-arrow-left me-1"></i> Kembali
                            </a>
                            <button type="submit" class="btn btn-premium-save">
                                <i class="bi bi-check2-circle me-1"></i> Simpan Hasil Skrining
                            </button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    // CUSTOM PREMIUM DROPDOWN LOGIC
    document.querySelectorAll('.premium-select-wrapper').forEach(wrapper => {
        const trigger = wrapper.querySelector('.premium-select-trigger');
        const hiddenInput = wrapper.querySelector('input[type="hidden"]');
        const options = wrapper.querySelectorAll('.premium-select-option');
        const triggerText = trigger.querySelector('.trigger-text');

        // Initial setup - if there's a pre-selected value
        const initialSelected = wrapper.querySelector('.premium-select-option[data-selected="true"]');
        if (initialSelected) {
            triggerText.innerHTML = initialSelected.innerHTML;
            initialSelected.classList.add('selected');
        }

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            
            // Smart Positioning - Detect if we should open upwards
            const rect = trigger.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom;
            const spaceAbove = rect.top;
            const menuHeight = 250; // Max height approximation

            if (spaceBelow < menuHeight && spaceAbove > spaceBelow) {
                wrapper.classList.add('drop-up');
            } else {
                wrapper.classList.remove('drop-up');
            }

            // Close other dropdowns
            document.querySelectorAll('.premium-select-wrapper').forEach(other => {
                if (other !== wrapper) other.classList.remove('active');
            });
            wrapper.classList.toggle('active');
        });

        options.forEach(option => {
            option.addEventListener('click', () => {
                const value = option.dataset.value;
                const label = option.innerHTML;

                // Update hidden input
                hiddenInput.value = value;
                
                // Update trigger text
                triggerText.innerHTML = label;

                // Update selected state
                options.forEach(opt => opt.classList.remove('selected'));
                option.classList.add('selected');

                // Close dropdown
                wrapper.classList.remove('active');

                // Trigger change event on hidden input
                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    });

    // Close all dropdowns when clicking outside
    document.addEventListener('click', () => {
        document.querySelectorAll('.premium-select-wrapper').forEach(wrapper => {
            wrapper.classList.remove('active');
        });
    });

    const formEl = document.getElementById('skriningForm');
    let poliKey = formEl ? formEl.dataset.poliKey : '';
    const hasilSkrining = document.getElementById('hasilSkrining');
    const poliTujuanAkhirWrap = document.getElementById('poliTujuanAkhirWrap');
    const poliTujuanAkhir = document.getElementById('poliTujuanAkhir');
    const poliLabelText = document.getElementById('poliLabelText');
    const vitalToggleWrap = document.getElementById('vitalToggleWrap');
    const vitalFields = document.getElementById('vitalFields');
    const vitalYes = document.getElementById('vitalYa');
    const vitalNo = document.getElementById('vitalTidak');
    const poliSections = document.querySelectorAll('[data-poli-section]');

    const poliVitalMap = {
        umum: ['suhu', 'td', 'nadi', 'pernapasan', 'bb', 'tb', 'spo2'],
        gigi: ['suhu', 'td', 'nadi', 'pernapasan'],
        lansia: ['suhu', 'td', 'nadi', 'pernapasan', 'bb', 'tb', 'spo2'],
        kia_kb: ['suhu', 'td', 'nadi', 'pernapasan', 'bb', 'tb', 'spo2'],
        mtbs: ['suhu', 'bb', 'tb'],
        gizi: ['bb', 'tb']
    };

    function togglePoliTujuan() {
        if (!hasilSkrining || !poliTujuanAkhirWrap) return;
        const showPoli = hasilSkrining.value === 'poli';
        poliTujuanAkhirWrap.style.display = showPoli ? '' : 'none';
        if (poliTujuanAkhir) {
            if (!showPoli) {
                poliTujuanAkhir.value = '';
                const wrapper = document.getElementById('poliTujuanAkhirWrapper');
                if (wrapper) {
                    wrapper.querySelector('.trigger-text').innerHTML = '-- Pilih Poli Tujuan --';
                    wrapper.querySelectorAll('.premium-select-option').forEach(opt => opt.classList.remove('selected'));
                }
                updatePoliKey();
            }
        }
    }

    function updatePoliKey() {
        if (!poliTujuanAkhir) return;
        const val = poliTujuanAkhir.value;
        const wrapper = document.getElementById('poliTujuanAkhirWrapper');
        if (!wrapper) return;

        const selectedOption = wrapper.querySelector(`.premium-select-option[data-value="${val}"]`);
        const newKey = selectedOption ? selectedOption.dataset.key || '' : '';
        const label = selectedOption ? selectedOption.textContent.trim() : 'Tentukan Poli Tujuan';

        poliKey = newKey;
        if (formEl) {
            formEl.dataset.poliKey = newKey;
        }
        if (poliLabelText) {
            poliLabelText.textContent = label;
        }
    }

    function toggleSections() {
        let anySectionVisible = false;
        poliSections.forEach(section => {
            const key = section.dataset.poliSection;
            const visible = key === poliKey;
            section.classList.toggle('d-none', !visible);
            if (visible) {
                anySectionVisible = true;
            }
        });
        const skriningPoliSection = document.getElementById('skriningPoliSection');
        if (skriningPoliSection) {
            skriningPoliSection.classList.toggle('d-none', !anySectionVisible && !poliVitalMap[poliKey]);
        }
    }

    function toggleVitalFields() {
        if (!vitalToggleWrap || !vitalFields) return;
        const activeFields = poliVitalMap[poliKey] || [];
        const showToggle = activeFields.length > 0;
        
        vitalToggleWrap.classList.toggle('d-none', !showToggle);
        vitalFields.classList.toggle('d-none', !showToggle);

        if (!showToggle) return;

        const isYes = vitalYes && vitalYes.checked;
        vitalFields.classList.toggle('d-none', !isYes);
        
        vitalFields.querySelectorAll('[data-vital]').forEach(field => {
            const type = field.getAttribute('data-vital');
            const shouldShow = activeFields.includes(type);
            field.classList.toggle('d-none', !shouldShow);
        });
    }

    if (hasilSkrining) {
        hasilSkrining.addEventListener('change', togglePoliTujuan);
        togglePoliTujuan();
    }

    if (poliTujuanAkhir) {
        poliTujuanAkhir.addEventListener('change', function() {
            updatePoliKey();
            toggleSections();
            toggleVitalFields();
        });
        updatePoliKey();
    }

    if (vitalYes && vitalNo) {
        vitalYes.addEventListener('change', toggleVitalFields);
        vitalNo.addEventListener('change', toggleVitalFields);
    }

    updatePoliKey();
    toggleSections();
    toggleVitalFields();
</script>

<?php require_once $ROOT . '/modules/loket/partials/footer.php'; ?>



