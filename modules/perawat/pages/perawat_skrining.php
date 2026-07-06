<?php
session_start();

$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(6);

$page_title = 'Skrining Perawat';
$active_menu = 'skrining_perawat';

// RESET ANTRIAN HARIAN
$stmt_reset = mysqli_prepare(
    $koneksi,
    "UPDATE kunjungan
     SET status = 'selesai'
     WHERE status = 'menunggu_skrining'
       AND DATE(tgl_kunjungan) < CURDATE()"
);
if ($stmt_reset) {
    mysqli_stmt_execute($stmt_reset);
    mysqli_stmt_close($stmt_reset);
}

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

function format_status(?string $status): string
{
    $map = [
        'menunggu_skrining' => 'Menunggu Skrining',
        'antri' => 'Antri',
        'menunggu_poli' => 'Menunggu Poli',
        'observasi' => 'Observasi',
        'rujukan' => 'Rujukan',
        'selesai' => 'Selesai'
    ];
    return $map[$status ?? ''] ?? ($status ?? '-');
}

$rows = [];
$sql = "SELECT k.id, k.tgl_kunjungan,
               DATE_FORMAT(k.tgl_kunjungan, '%H:%i') AS waktu_daftar,
               UNIX_TIMESTAMP(k.tgl_kunjungan) AS waktu_ts,
               k.jenis_pembayaran, k.status,
               p.nama AS nama_pasien, p.no_rm, p.tgl_lahir, p.jk,
               k.keluhan AS keluhan_awal
        FROM kunjungan k
        JOIN pasien p ON p.id = k.pasien_id
        WHERE k.status = 'menunggu_skrining'
          AND k.nomor_antrian IS NULL
        ORDER BY k.tgl_kunjungan ASC, k.id ASC";
$stmt = mysqli_prepare($koneksi, $sql);
if ($stmt) {
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    mysqli_stmt_close($stmt);
}
$total_rows = count($rows);
$page = 1;
$total_pages = 1;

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
        margin-bottom: 32px;
        margin-top: 20px;
        padding-bottom: 16px;
        border-bottom: 1px solid #e5e7eb;
    }

    .page-title {
        font-size: 1.3rem;
        font-weight: 700;
        margin-bottom: 4px;
        line-height: 1.1;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #0f172a;
    }



    .page-subtitle {
        color: var(--gray-600);
        font-size: 0.95rem;
        margin: 4px 0 0;
    }

    .card-panel { /* UI Enhancement */
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid var(--gray-200);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.06);
        padding: 22px;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .card-panel:hover { /* UI Enhancement */
        transform: translateY(-2px);
        box-shadow: 0 12px 26px rgba(15, 23, 42, 0.08);
    }

    .table thead th { /* UI Enhancement */
        background: var(--gray-100);
        color: #374151;
        font-weight: 600;
        border-bottom: 1px solid var(--gray-200);
        text-align: center;
    }

    .table tbody td {
        text-align: center;
    }

    .table tbody tr:nth-child(even) { /* UI Enhancement */
        background: #f9fafb;
    }

    .table tbody tr:hover { /* UI Enhancement */
        background: #ecfdf5;
    }

    .table tbody td:nth-child(3) { /* UI Enhancement */
        font-weight: 700;
        color: #0f172a;
    }

    .status-badge { /* UI Enhancement */
        font-size: 0.75rem;
        font-weight: 600;
        padding: 4px 10px;
        border-radius: 999px;
        background: #e5e7eb;
        color: #374151;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        position: relative;
        padding-left: 18px;
    }

    .status-badge::before { /* UI Enhancement */
        content: '';
        position: absolute;
        left: 8px;
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #9ca3af;
    }

    .btn-skrining { /* UI Enhancement */
        background: linear-gradient(135deg, var(--puskesmas-green), var(--puskesmas-dark));
        color: #fff;
        border: none;
        border-radius: 10px;
        padding: 8px 14px;
        font-weight: 600;
        box-shadow: 0 6px 16px rgba(5, 150, 105, 0.25);
        transition: transform 0.2s ease, box-shadow 0.2s ease, filter 0.2s ease;
    }

    .btn-skrining:hover { /* UI Enhancement */
        color: #fff;
        transform: translateY(-1px);
        box-shadow: 0 10px 20px rgba(5, 150, 105, 0.3);
        filter: brightness(1.04);
    }

    .skrining-badge {
        background: #ecfdf5;
        color: var(--puskesmas-green);
        border: 1px solid rgba(5, 150, 105, 0.2);
        font-weight: 600;
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 0.8rem;
        white-space: nowrap;
    }

    .skrining-empty {
        background: #f8fafc;
        border: 1px dashed var(--gray-200);
        color: var(--gray-600);
        border-radius: 12px;
        padding: 20px;
    }

    /* UI Enhancement – Empty State */
    .skrining-empty-state {
        padding: 46px 16px;
        min-height: 260px;
        border-radius: 14px;
        background: linear-gradient(180deg, #f8fafc 0%, #f0fdf4 100%);
        border: 1px dashed rgba(5, 150, 105, 0.2);
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 10px;
        animation: emptyFadeIn 0.4s ease;
    }

    .skrining-empty-state .empty-icon {
        width: 64px;
        height: 64px;
        border-radius: 16px;
        display: grid;
        place-items: center;
        background: rgba(5, 150, 105, 0.08);
        color: var(--puskesmas-green);
        font-size: 30px;
        animation: emptyPulse 2.4s ease-in-out infinite;
    }

    .skrining-empty-state .empty-title {
        font-weight: 700;
        color: var(--gray-900);
        font-size: 1rem;
    }

    .skrining-empty-state .empty-subtitle {
        color: var(--gray-600);
        font-size: 0.9rem;
        max-width: 360px;
    }

    /* Patient Card Design */
    .patient-cards-grid {
        display: grid;
        gap: 16px;
    }

    .patient-card {
        background: white;
        border: 1px solid #e5e7eb;
        border-radius: 16px;
        padding: 20px;
        transition: all 0.3s ease;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
    }

    .patient-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
        border-color: rgba(5, 150, 105, 0.3);
    }

    .patient-card-header {
        display: flex;
        align-items: flex-start;
        gap: 16px;
        margin-bottom: 16px;
    }

    .patient-avatar {
        width: 52px;
        height: 52px;
        border-radius: 14px;
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 1.25rem;
        font-weight: 700;
        flex-shrink: 0;
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25);
    }

    .patient-info {
        flex: 1;
        min-width: 0;
    }

    .patient-name {
        font-size: 1.1rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 6px;
        line-height: 1.2;
    }

    .patient-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        font-size: 0.85rem;
        color: #64748b;
    }

    .patient-meta-item {
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .patient-meta-item i {
        font-size: 0.9rem;
        color: #94a3b8;
    }

    .patient-payment-badge {
        font-size: 0.75rem;
        padding: 4px 10px;
        border-radius: 999px;
        font-weight: 600;
        margin-left: auto;
    }

    .payment-bpjs {
        background: #dbeafe;
        color: #1e40af;
        border: 1px solid #bfdbfe;
    }

    .payment-umum {
        background: #d1fae5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .patient-keluhan {
        background: #f8fafc;
        border-left: 3px solid #10b981;
        padding: 12px 14px;
        border-radius: 8px;
        margin-bottom: 16px;
    }

    .patient-keluhan-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        font-weight: 600;
        margin-bottom: 6px;
    }

    .patient-keluhan-text {
        color: #1e293b;
        font-size: 0.95rem;
        line-height: 1.5;
    }

    .patient-card-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }

    .patient-time {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 0.85rem;
        color: #64748b;
        font-weight: 600;
    }

    .patient-time i {
        color: #94a3b8;
    }

    @media (max-width: 768px) {
        .patient-card-footer {
            flex-direction: column;
            align-items: stretch;
        }

        .btn-skrining {
            width: 100%;
            justify-content: center;
        }
    }

    @keyframes emptyFadeIn {
        from { opacity: 0; transform: translateY(4px); }
        to { opacity: 1; transform: translateY(0); }
    }

    @keyframes emptyPulse {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.04); }
    }

    .skrining-controls { /* UI Enhancement */
        display: grid;
        grid-template-columns: minmax(260px, 1.2fr) minmax(200px, 0.6fr) auto;
        gap: 12px;
        align-items: center;
    }

    .skrining-controls .form-control,
    .skrining-controls .form-select {
        height: 42px;
        border-radius: 10px;
    }

    .skrining-search { /* UI Enhancement */
        min-width: 220px;
        border-radius: 10px;
        padding-left: 38px;
        background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='%239CA3AF' viewBox='0 0 24 24'><path d='M10 2a8 8 0 1 1 5.293 14.293l4.707 4.707-1.414 1.414-4.707-4.707A8 8 0 0 1 10 2zm0 2a6 6 0 1 0 .001 12.001A6 6 0 0 0 10 4z'/></svg>");
        background-repeat: no-repeat;
        background-position: 12px center;
    }

    .skrining-select {
        border-radius: 10px;
    }

    .skrining-controls .form-control:focus,
    .skrining-controls .form-select:focus { /* UI Enhancement */
        border-color: rgba(5, 150, 105, 0.5);
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.15);
    }

    .modal-header { /* UI Enhancement */
        border-bottom: 1px solid var(--gray-200);
        background: #f8fafc;
    }

    .modal-title { /* UI Enhancement */
        font-weight: 700;
        color: var(--gray-900);
    }

    .modal-body .form-control[readonly] { /* UI Enhancement */
        background: #f9fafb;
        border-color: #e5e7eb;
        font-weight: 600;
        color: #0f172a;
    }

    .modal-body .form-label { /* UI Enhancement */
        font-weight: 600;
        color: #4b5563;
    }

    .modal-body .row.g-3 { /* UI Enhancement */
        row-gap: 14px;
    }

    .modal-footer .btn { /* UI Enhancement */
        border-radius: 10px;
        padding: 8px 14px;
        font-weight: 600;
    }

    /* PREMIUM MODAL REDESIGN */
    .modal-content {
        border: none;
        border-radius: 20px;
        overflow: hidden;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    }
    .modal-header {
        background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--puskesmas-dark) 100%);
        color: white;
        border-bottom: none;
        padding: 20px 25px;
    }
    .modal-header .modal-title {
        color: white;
        font-size: 1.15rem;
        font-weight: 700;
    }
    .modal-header .btn-close {
        filter: brightness(0) invert(1);
    }
    .modal-body {
        padding: 20px 25px;
        background-color: #fbfcfd;
    }
    .modal-section-card {
        background: white;
        border-radius: 12px;
        padding: 15px;
        border: 1px solid #eef2f6;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        margin-bottom: 0;
    }
    .premium-info-label {
        font-size: 0.75rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        font-weight: 700;
        margin-bottom: 6px;
        display: block;
    }
    .premium-readonly-input {
        background-color: #f8fafc !important;
        border: 1.5px solid #e2e8f0 !important;
        border-radius: 10px !important;
        padding: 8px 12px !important;
        font-size: 0.9rem;
        font-weight: 600;
        color: #0f172a !important;
    }

    /* TRUE BLUR EFFECT */
    body.modal-open .app-header,
    body.modal-open .main-container,
    body.modal-open .puskes-footer {
        filter: blur(15px);
        transition: filter 0.3s ease;
    }
    .app-header, .main-container, .puskes-footer {
        transition: filter 0.3s ease;
    }
    
    .notif-inline {
        position: fixed;
        top: 18px;
        right: 18px;
        z-index: 1050;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: #10b981;
        color: #ffffff;
        padding: 8px 12px;
        border-radius: 999px;
        box-shadow: 0 8px 20px rgba(16, 185, 129, 0.25);
        animation: slideIn 0.3s ease;
        font-size: 0.85rem;
        font-weight: 600;
    }

    /* Removing old backdrop blur */
    body.identitas-modal-open .modal-backdrop,
    body.identitas-modal-open .modal-backdrop.show,
    body.struk-modal-open .modal-backdrop,
    body.struk-modal-open .modal-backdrop.show {
        background-color: rgba(0, 0, 0, 0.4) !important;
        backdrop-filter: none !important;
        -webkit-backdrop-filter: none !important;
        opacity: 1 !important;
    }

    .notif-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #ffffff;
        display: inline-block;
    }

    .btn-notif-close {
        border: none;
        background: rgba(255, 255, 255, 0.2);
        color: #ffffff;
        border-radius: 999px;
        padding: 2px 8px;
        font-size: 0.75rem;
        line-height: 1.2;
        cursor: pointer;
    }

    .btn-notif-close:hover {
        background: rgba(255, 255, 255, 0.35);
    }


    @media (max-width: 768px) {
        .skrining-controls {
            grid-template-columns: 1fr;
        }

        .notif-inline {
            top: 12px;
            right: 12px;
            left: 12px;
            justify-content: space-between;
        }
    }

    /* ===============================
       MODAL STRUK (SAMAKAN DENGAN LOKET)
    ================================ */
    body.struk-modal-open .modal-backdrop {
        opacity: 1 !important;
        background-color: rgba(6, 15, 20, 0.25) !important;
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
    }

    .modal {
        z-index: 1060 !important;
    }

    .modal-backdrop {
        z-index: 1050 !important;
        pointer-events: none !important;
    }

    .modal-backdrop.show {
        opacity: 0 !important;
    }

    body.struk-modal-open .modal-backdrop.show {
        opacity: 1 !important;
        background-color: rgba(6, 15, 20, 0.25) !important;
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
    }

    #strukModal,
    #strukModal .modal-dialog,
    #strukModal .modal-content {
        pointer-events: auto !important;
    }

    #strukModal .modal-dialog {
        max-width: 360px;
        margin: 1.75rem auto;
    }

    #strukModal .modal-content {
        border-radius: 10px;
        border: 1px solid #e5e7eb;
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.18);
        background: #ffffff;
        overflow: hidden;
    }

    #strukModal .modal-body {
        padding: 18px 16px;
        text-align: center;
    }

    .struk-print-area {
        font-family: "Courier New", monospace;
        color: #111827;
    }

    .struk-print-area hr {
        border: none;
        border-top: 1px dashed #9ca3af;
        margin: 8px 0;
    }

    @media print {
        body * {
            visibility: hidden !important;
        }

        .struk-print-area,
        .struk-print-area * {
            visibility: visible !important;
        }

        .struk-print-area {
            position: fixed;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%) scale(1.2);
            width: 100%;
            max-width: 80mm;
            padding: 0 !important;
            margin: 0 auto !important;
            font-size: 12px;
            line-height: 1.4;
        }

        button,
        .btn,
        .modal-footer {
            display: none !important;
        }

        .modal,
        .modal-dialog,
        .modal-content {
            all: unset !important;
        }

        .modal-backdrop {
            display: none !important;
        }

        @page {
            size: 80mm auto;
            margin: 3mm;
        }
    }
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <div class="page-header">
                <div>
                    <h1 class="h4 page-title">
                        <i class="bi bi-clipboard2-pulse me-2"></i>Skrining Perawat
                    </h1>
                    <div class="page-subtitle">Daftar pasien menunggu skrining</div>
                </div>
            </div>

            <?php if (isset($_SESSION['skrining_success'])): ?>
                <div class="notif-inline" id="notifSkrining">
                    <span class="notif-dot" aria-hidden="true"></span>
                    <span><?= htmlspecialchars($_SESSION['skrining_success']) ?></span>
                    <button type="button" class="btn-notif-close" onclick="closeNotifSkrining()">Tutup</button>
                </div>
                <?php unset($_SESSION['skrining_success']); ?>
            <?php endif; ?>
            <?php if (!empty($_GET['error'])): ?>
                <div class="alert alert-danger">
                    <?= htmlspecialchars($_GET['error']) ?>
                </div>
            <?php endif; ?>

            <div class="card-panel mb-3">
                <div class="skrining-controls">
                    <input type="text" class="form-control skrining-search" id="skriningSearch" placeholder="Cari nama / RM">
                    <select class="form-select skrining-select" id="skriningSort">
                        <option value="waktu-asc">Urutkan: Terlama</option>
                        <option value="waktu-desc">Urutkan: Terbaru</option>
                    </select>
                </div>
            </div>

             <div class="card-panel mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="mb-0">Daftar Skrining</h5>
                    <span class="badge bg-success" id="skriningCount"><?= $total_rows ?> pasien</span>
                </div>

                <?php if (count($rows) === 0): ?>
                    <div class="skrining-empty-state text-center">
                        <div class="empty-icon">
                            <i class="bi bi-clipboard2-check"></i>
                        </div>
                        <div class="empty-title">Belum ada pasien yang menunggu skrining</div>
                        <div class="empty-subtitle">Semua pasien sudah diproses. Silakan cek kembali beberapa saat lagi.</div>
                    </div>
                <?php else: ?>
                    <div class="patient-cards-grid" id="skriningCardsContainer">
                        <?php 
                        function get_initials_skrining($name) {
                            if (empty($name)) return 'P';
                            $words = explode(' ', trim($name));
                            $initials = '';
                            foreach (array_slice($words, 0, 2) as $w) {
                                if (!empty($w)) $initials .= strtoupper($w[0]);
                            }
                            return $initials ?: 'P';
                        }
                        ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $waktu_ts = (int)($row['waktu_ts'] ?? 0);
                            if ($waktu_ts <= 0) {
                                $waktu_ts = time();
                            }
                            $nama_lower = strtolower($row['nama_pasien'] ?? '');
                            $rm_lower = strtolower($row['no_rm'] ?? '');
                            $payment_class = strtolower($row['jenis_pembayaran']) === 'bpjs' ? 'payment-bpjs' : 'payment-umum';
                            ?>
                            <div class="patient-card"
                                data-nama="<?= htmlspecialchars($nama_lower) ?>"
                                data-rm="<?= htmlspecialchars($rm_lower) ?>"
                                data-waktu="<?= (int)$waktu_ts ?>">
                                
                                <div class="patient-card-header">
                                    <div class="patient-avatar">
                                        <?= get_initials_skrining($row['nama_pasien']) ?>
                                    </div>
                                    <div class="patient-info">
                                        <div class="patient-name"><?= htmlspecialchars($row['nama_pasien']) ?></div>
                                        <div class="patient-meta">
                                            <span class="patient-meta-item">
                                                <i class="bi bi-credit-card-2-front"></i>
                                                <?= htmlspecialchars($row['no_rm']) ?>
                                            </span>
                                            <span class="patient-meta-item">
                                                <i class="bi bi-calendar-event"></i>
                                                <?= hitung_umur($row['tgl_lahir']) ?>
                                            </span>
                                            <span class="patient-meta-item">
                                                <i class="bi bi-gender-<?= $row['jk'] == 'L' ? 'male' : 'female' ?>"></i>
                                                <?= $row['jk'] == 'L' ? 'Laki-laki' : 'Perempuan' ?>
                                            </span>
                                        </div>
                                    </div>
                                    <div class="patient-payment-badge <?= $payment_class ?>">
                                        <?= strtoupper(htmlspecialchars($row['jenis_pembayaran'] ?? '-')) ?>
                                    </div>
                                </div>

                                <div class="patient-keluhan">
                                    <div class="patient-keluhan-label">
                                        <i class="bi bi-chat-left-text me-1"></i>Keluhan
                                    </div>
                                    <div class="patient-keluhan-text">
                                        <?= htmlspecialchars($row['keluhan_awal'] ?? 'Tidak ada keluhan') ?>
                                    </div>
                                </div>

                                <div class="patient-card-footer">
                                    <div class="patient-time">
                                        <i class="bi bi-clock"></i>
                                        <?= !empty($row['waktu_daftar']) ? htmlspecialchars($row['waktu_daftar']) : '-' ?>
                                    </div>
                                    <?php if ($row['status'] === 'menunggu_skrining'): ?>
                                        <a href="form_skrining.php?kunjungan_id=<?= (int)$row['id'] ?>" class="btn btn-skrining">
                                            <i class="bi bi-clipboard-plus me-1"></i>Skrining
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($total_pages > 1): ?>
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <div class="text-muted small">
                                Halaman <?= $page ?> dari <?= $total_pages ?>
                            </div>
                            <div class="btn-group btn-group-sm">
                                <?php if ($page > 1): ?>
                                    <a class="btn btn-outline-secondary" href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">Sebelumnya</a>
                                <?php endif; ?>
                                <?php if ($page < $total_pages): ?>
                                    <a class="btn btn-outline-secondary" href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Berikutnya</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            </div>
        </div>
    </div>
</div>


<?php require_once $ROOT . '/modules/loket/partials/modal_struk.php'; ?>

<script>
const skriningContainer = document.getElementById('skriningCardsContainer');
const skriningCards = skriningContainer ? Array.from(skriningContainer.querySelectorAll('.patient-card')) : [];
const searchInput = document.getElementById('skriningSearch');
const sortSelect = document.getElementById('skriningSort');
const countBadge = document.getElementById('skriningCount');

function getSortValue(card, key) {
    if (key === 'waktu') {
        return parseInt(card.dataset.waktu || '0', 10);
    }
    return '';
}

function applyFilterSort() {
    if (!skriningContainer) return;

    const keyword = (searchInput?.value || '').trim().toLowerCase();
    const sortValue = sortSelect?.value || 'waktu-asc';
    const [sortKey, sortDir] = sortValue.split('-');

    let filtered = skriningCards.filter(card => {
        if (!keyword) return true;
        const nama = card.dataset.nama || '';
        const rm = card.dataset.rm || '';
        return nama.includes(keyword) || rm.includes(keyword);
    });

    filtered.sort((a, b) => {
        const valA = getSortValue(a, sortKey);
        const valB = getSortValue(b, sortKey);
        if (valA === valB) return 0;
        if (sortDir === 'desc') {
            return valA < valB ? 1 : -1;
        }
        return valA > valB ? 1 : -1;
    });

    skriningContainer.innerHTML = '';
    filtered.forEach(card => skriningContainer.appendChild(card));

    if (countBadge) {
        countBadge.textContent = `${filtered.length} pasien`;
    }
}

if (searchInput) {
    searchInput.addEventListener('input', applyFilterSort);
}

if (sortSelect) {
    sortSelect.addEventListener('change', applyFilterSort);
}

applyFilterSort();

function closeNotifSkrining() {
    const notif = document.getElementById('notifSkrining');
    if (notif) {
        notif.style.display = 'none';
    }
}

setTimeout(() => {
    closeNotifSkrining();
}, 8000);

function openStrukModal(kunjunganId) {
    fetch('../../../app/ajax/get_struk_content.php?id=' + kunjunganId)
        .then(res => res.json())
        .then(res => {
            if (!res.success) {
                alert(res.message);
                return;
            }

            document.getElementById('strukNomorAntrian').innerText = res.data.nomor_antrian;
            document.getElementById('strukNamaPasien').innerText   = res.data.nama_pasien;
            document.getElementById('strukNoRM').innerText         = res.data.no_rm;
            document.getElementById('strukPoli').innerText         = res.data.poli;
            const elTanggal = document.getElementById('strukTanggal');
            const elWaktu   = document.getElementById('strukWaktu');

            if (elTanggal) elTanggal.innerText = res.data.tanggal;
            if (elWaktu)   elWaktu.innerText   = res.data.waktu;

            new bootstrap.Modal(
                document.getElementById('strukModal')
            ).show();
        })
        .catch(() => {
            alert('Gagal mengambil data struk');
        });
}

const ulangStrukId = <?= json_encode($_SESSION['open_struk_kunjungan_id'] ?? null) ?>;
if (ulangStrukId) {
    window.addEventListener('load', function() {
        openStrukModal(ulangStrukId);
    });
}

const strukModalEl = document.getElementById('strukModal');
if (strukModalEl) {
    strukModalEl.addEventListener('show.bs.modal', function() {
        document.body.classList.add('struk-modal-open');
    });
    strukModalEl.addEventListener('hidden.bs.modal', function() {
        document.body.classList.remove('struk-modal-open');
    });
}

const identitasModalEl = document.getElementById('identitasModal');
if (identitasModalEl) {
    identitasModalEl.addEventListener('show.bs.modal', function() {
        document.body.classList.add('identitas-modal-open');
    });
    identitasModalEl.addEventListener('hidden.bs.modal', function() {
        document.body.classList.remove('identitas-modal-open');
    });
}
</script>

<?php unset($_SESSION['open_struk_kunjungan_id']); ?>

<?php require_once $ROOT . '/modules/loket/partials/footer.php'; ?>



