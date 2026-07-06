<?php
require_once __DIR__ . '/app/config/database.php';

$poli_filter = 3;
$poli_param = "&poli_id=" . $poli_filter;

$poli_status_layanan = 'belum_hadir';
if ($poli_filter > 0) {
    $stmt = mysqli_prepare($koneksi, "SELECT status_layanan FROM poli WHERE id = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $poli_filter);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($row && isset($row['status_layanan'])) {
            $poli_status_layanan = $row['status_layanan'];
        }
    }
}

$status_map = [
    'aktif' => ['label' => 'POLI BUKA', 'desc' => 'Pelayanan sedang berjalan'],
    'belum_hadir' => ['label' => 'BELUM HADIR', 'desc' => 'Dokter belum hadir. Pelayanan belum dimulai'],
    'tutup' => ['label' => 'POLI TUTUP', 'desc' => 'Pelayanan ditutup sementara']
];
$status_label = $status_map[$poli_status_layanan]['label'] ?? 'STATUS POLI';
$status_desc = $status_map[$poli_status_layanan]['desc'] ?? '';
$status_class = 'status-waiting';
if ($poli_status_layanan === 'aktif') {
    $status_class = 'status-open';
} elseif ($poli_status_layanan === 'tutup') {
    $status_class = 'status-closed';
}
$show_queue = $poli_status_layanan === 'aktif';
$show_status_info = $poli_status_layanan !== 'aktif';
$status_info_title = $poli_status_layanan === 'tutup' ? 'Poli Tutup' : 'Dokter Belum Hadir';
$status_info_desc = $poli_status_layanan === 'tutup'
    ? 'Pelayanan ditutup sementara. Silakan menunggu jadwal berikutnya.'
    : 'Pelayanan belum dimulai. Silakan menunggu panggilan dari petugas.';
$status_info_icon = $poli_status_layanan === 'tutup' ? 'bi bi-x-octagon' : 'bi bi-hourglass-split';
$allow_next_list = $poli_status_layanan !== 'tutup';

$poli_theme_map = [
    1 => ['label' => 'Poli Umum', 'icon' => '✚', 'primary' => '#0f766e', 'accent' => '#f59e0b', 'panel' => '#f0fdfa', 'mode' => 'default'],
    2 => ['label' => 'Poli Gigi', 'icon' => '🦷', 'primary' => '#0ea5e9', 'accent' => '#22d3ee', 'panel' => '#ecfeff', 'mode' => 'default'],
    3 => ['label' => 'Poli KIA & KB', 'icon' => '👶', 'primary' => '#ec4899', 'accent' => '#fb7185', 'panel' => '#fff1f2', 'mode' => 'default'],
    4 => ['label' => 'Poli MTBS', 'icon' => '🧸', 'primary' => '#6366f1', 'accent' => '#a855f7', 'panel' => '#eef2ff', 'mode' => 'default'],
    5 => ['label' => 'Poli Imunisasi', 'icon' => '💉', 'primary' => '#10b981', 'accent' => '#84cc16', 'panel' => '#ecfdf5', 'mode' => 'default'],
    6 => ['label' => 'Poli Gizi', 'icon' => '🥦', 'primary' => '#16a34a', 'accent' => '#facc15', 'panel' => '#f0fdf4', 'mode' => 'default'],
    7 => ['label' => 'Poli Lansia', 'icon' => '🫶', 'primary' => '#f97316', 'accent' => '#fde047', 'panel' => '#fff7ed', 'mode' => 'lansia']
];
$current_mode = $poli_theme_map[$poli_filter]['mode'] ?? 'default';
$theme = $poli_theme_map[$poli_filter] ?? ['label' => 'Puskesmas Sekban', 'icon' => 'P', 'primary' => '#0d9488', 'accent' => '#f59e0b', 'panel' => '#f0fdfa'];
$use_tts = true;

/*
|--------------------------------------------------------------------------
| DISPLAY ANTRIAN (ROOT + AUDIO QUEUE)
|--------------------------------------------------------------------------
| - Tidak pakai session
| - Tidak pakai auth
| - Mengambil antrian dari audio_queue
| - Menampilkan ringkas antrian per poli
*/

if (isset($_GET['finish'])) {
    $queue_id = (int)$_GET['finish'];
    if ($queue_id) {
        $stmt = mysqli_prepare($koneksi, "
            UPDATE audio_queue
            SET status = 'done',
                finished_at = NOW()
            WHERE id = ?
              AND status IN ('pending','playing')
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "i", $queue_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    if (isset($_GET['ajax'])) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }
}

// Ambil 1 item pending secara aman (claim -> playing)
$queue = null;
if ($poli_status_layanan === 'aktif') {
    $claim = mysqli_query($koneksi, "
        UPDATE audio_queue
        SET status = 'playing',
            started_at = NOW(),
            id = LAST_INSERT_ID(id)
        WHERE status = 'pending'"
        . ($poli_filter > 0 ? " AND poli_id = {$poli_filter}" : "") . "
        ORDER BY id ASC
        LIMIT 1
    ");

    if ($claim && mysqli_affected_rows($koneksi) > 0) {
        $q = mysqli_query($koneksi, "
            SELECT 
                q.id AS queue_id,
                q.nomor_antrian,
                q.poli_id,
                p.nama_poli
            FROM audio_queue q
            LEFT JOIN poli p ON p.id = q.poli_id
            WHERE q.id = LAST_INSERT_ID()
            LIMIT 1
        ");
        if ($q) {
            $queue = mysqli_fetch_assoc($q);
        }
    }

    if (!$queue) {
        $q = mysqli_query($koneksi, "
            SELECT 
                q.id AS queue_id,
                q.nomor_antrian,
                q.poli_id,
                p.nama_poli
            FROM audio_queue q
            LEFT JOIN poli p ON p.id = q.poli_id
            WHERE q.status = 'playing'"
            . ($poli_filter > 0 ? " AND q.poli_id = {$poli_filter}" : "") . "
            ORDER BY q.started_at ASC, q.id ASC
            LIMIT 1
        ");
        if ($q) {
            $queue = mysqli_fetch_assoc($q);
        }
    }
}

$poli_board = [];
$board_query = mysqli_query($koneksi, "
    SELECT
        p.id,
        p.nama_poli,
        k.nomor_antrian,
        k.status,
        COALESCE(m.menunggu, 0) AS menunggu
    FROM poli p
    LEFT JOIN kunjungan k
        ON k.id = (
            SELECT k2.id
            FROM kunjungan k2
            WHERE k2.poli_id = p.id
              AND DATE(k2.tgl_kunjungan) = CURDATE()
              AND k2.status IN ('dipanggil','periksa')
            ORDER BY
              (k2.status = 'dipanggil') DESC,
              k2.waktu_panggil DESC,
              k2.id DESC
            LIMIT 1
        )
    LEFT JOIN (
        SELECT poli_id, COUNT(*) AS menunggu
        FROM kunjungan
        WHERE status = 'antri'
          AND DATE(tgl_kunjungan) = CURDATE()
        GROUP BY poli_id
    ) m ON m.poli_id = p.id
    " . ($poli_filter > 0 ? "WHERE p.id = {$poli_filter}" : "") . "
    ORDER BY p.id ASC
");

if ($board_query) {
    while ($row = mysqli_fetch_assoc($board_query)) {
        $poli_board[] = $row;
    }
}


$next_queue_map = [];
$next_query = mysqli_query($koneksi, "
    SELECT poli_id, GROUP_CONCAT(nomor_antrian ORDER BY id ASC SEPARATOR ',') AS nomor_list
    FROM kunjungan
    WHERE status = 'antri'
      AND DATE(tgl_kunjungan) = CURDATE()
      " . ($poli_filter > 0 ? "AND poli_id = {$poli_filter}" : "") . "
    GROUP BY poli_id
");
if ($next_query) {
    while ($row = mysqli_fetch_assoc($next_query)) {
        $list = array_filter(array_map('trim', explode(',', $row['nomor_list'] ?? '')));
        if (!empty($list)) {
            $next_queue_map[(int)$row['poli_id']] = array_slice($list, 0, 3);
        }
    }
}
if (!$allow_next_list) {
    $next_queue_map = [];
}

$total_kunjungan = 0;
$total_query = mysqli_query($koneksi, "
    SELECT COUNT(*) AS total
    FROM kunjungan
    WHERE DATE(tgl_kunjungan) = CURDATE()
      AND status IN ('antri','dipanggil','periksa')
      " . ($poli_filter > 0 ? "AND poli_id = {$poli_filter}" : "") . "
");
if ($total_query) {
    $total_row = mysqli_fetch_assoc($total_query);
    $total_kunjungan = (int)($total_row['total'] ?? 0);
}

$skip_notice = null;
$skip_recent = false;
$skip_message = '';
$skip_query = mysqli_query($koneksi, "
    SELECT k.nomor_antrian, k.waktu_panggil, p.nama_poli,
           TIMESTAMPDIFF(SECOND, k.waktu_panggil, NOW()) as seconds_ago
    FROM kunjungan k
    LEFT JOIN poli p ON p.id = k.poli_id
    WHERE k.status = 'terlewat'
      AND DATE(k.tgl_kunjungan) = CURDATE()
      AND k.waktu_panggil IS NOT NULL
      " . ($poli_filter > 0 ? "AND k.poli_id = {$poli_filter}" : "") . "
    ORDER BY k.waktu_panggil DESC, k.id DESC
    LIMIT 1
");
if ($skip_query) {
    $skip_notice = mysqli_fetch_assoc($skip_query);
}

if ($skip_notice && isset($skip_notice['seconds_ago'])) {
    if ($skip_notice['seconds_ago'] <= 180) { // 3 minutes
        $skip_recent = true;
        $skip_nomor = trim((string)($skip_notice['nomor_antrian'] ?? ''));
        $skip_poli = $skip_notice['nama_poli'] ?? 'poli';
        $label_nomor = $skip_nomor !== '' ? $skip_nomor : 'tidak diketahui';
        $skip_message = "MOHON PERHATIAN: Nomor antrian {$label_nomor} di {$skip_poli} telah terlewat karena tidak hadir saat dipanggil. Silakan ambil nomor antrian baru di loket pendaftaran.";
    }
}

// Get current time for display
$current_time = date('H:i:s');
$current_date = date('d/m/Y');

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json');
    // Get next 3 queues for ajax response
    $ajax_next = [];
    if ($allow_next_list) {
        $aq_next = mysqli_query($koneksi, "
            SELECT nomor_antrian
            FROM kunjungan
            WHERE status = 'antri'
              AND DATE(tgl_kunjungan) = CURDATE()
              " . ($poli_filter > 0 ? "AND poli_id = {$poli_filter}" : "") . "
            ORDER BY id ASC
            LIMIT 3
        ");
        if ($aq_next) {
            while ($rn = mysqli_fetch_assoc($aq_next)) {
                $ajax_next[] = $rn['nomor_antrian'];
            }
        }
    }
    echo json_encode([
        'queue' => $queue,
        'next_queues' => $ajax_next,
        'status' => $poli_status_layanan
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Display Antrian Puskesmas Sekban</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://code.responsivevoice.org/responsivevoice.js?key=SGM0KuxR"></script>
    <style>
    :root {
        /* Modern Color Palette (Teal & Slate) */
        --primary-bg: #0f766e; /* Deep Teal */
        --primary-surface: #ffffff;
        --secondary-surface: #f0fdfa; /* Light Teal Tint */
        
        --text-main: #111827;
        --text-muted: #6b7280;
        
        --accent-color: #f59e0b; /* Amber for highlights */
        --danger-color: #ef4444;
        
        --shadow-soft: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        --shadow-hard: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        
        --radius-card: 24px;
        --font-sans: 'Inter', system-ui, -apple-system, sans-serif;
    }

    * { margin: 0; padding: 0; box-sizing: border-box; }

    body {
        font-family: var(--font-sans);
        background-color: #f3f4f6; /* Neutral Gray Background */
        color: var(--text-main);
        height: 100vh;
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }

    body.poli-themed {
        background: linear-gradient(135deg, #f0fdfa 0%, #ccfbf1 100%); /* Subtle gradient background */
    }

    /* --- FLEXBOX LAYOUT --- */
    .container {
        display: flex;
        flex-direction: column;
        height: 100vh;
        max-height: 100vh; /* Strict height limit */
        padding: 16px;
        gap: 16px;
        max-width: 100%;
        overflow: hidden; /* Prevent scrolling */
    }

    /* --- HEADER --- */
    .header {
        flex-shrink: 0;
        background: rgba(255, 255, 255, 0.95);
        backdrop-filter: blur(12px);
        border-radius: 16px;
        padding: 0 24px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        box-shadow: var(--shadow-soft);
        border: 1px solid rgba(255,255,255,0.8);
        height: 70px; /* Slimmer header */
        position: relative;
        overflow: hidden;
    }

    /* --- NEW MARQUEE REPLACEMENT SYSTEM --- */
    .header-marquee-active {
        position: absolute;
        top: 0; left: 0; right: 0; bottom: 0;
        background: #ef4444; /* Danger Red Background */
        color: white;
        display: flex;
        align-items: center;
        z-index: 100;
        padding: 0 20px;
    }

    .marquee-tag {
        background: white;
        color: #ef4444;
        padding: 4px 12px;
        border-radius: 6px;
        font-weight: 800;
        font-size: 14px;
        margin-right: 20px;
        flex-shrink: 0;
    }

    .marquee-track {
        flex: 1;
        overflow: hidden;
        white-space: nowrap;
    }

    .marquee-content {
        display: inline-block;
        font-size: 22px;
        font-weight: 700;
        padding-left: 100%;
        animation: marquee-header 25s linear infinite;
    }

    @keyframes marquee-header {
        0% { transform: translateX(0); }
        100% { transform: translateX(-100%); }
    }

    .header-hidden .header-left,
    .header-hidden .header-right {
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
    }

    .header-left {
        display: flex;
        align-items: center;
        gap: 20px;
    }

    .brand-icon {
        width: 48px; /* Reduced from 64 */
        height: 48px;
        background: var(--poli-primary);
        color: white;
        border-radius: 12px;
        display: grid;
        place-items: center;
        font-size: 24px;
        box-shadow: 0 4px 6px -1px rgba(15, 118, 110, 0.3);
    }

    .brand-text h1 {
        font-size: 20px; /* Reduced from 28px */
        font-weight: 800;
        color: var(--text-main);
        line-height: 1.1;
        letter-spacing: -0.02em;
    }

    .brand-text p {
        font-size: 14px;
        color: var(--text-muted);
        font-weight: 500;
        margin-top: 4px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
    }

    .header-right {
        text-align: right;
    }

    .queue-status-info {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        padding: 28px;
        border-radius: 18px;
        border: 1px dashed #e2e8f0;
        background: #f8fafc;
        max-width: 520px;
    }

    .queue-status-icon {
        width: 72px;
        height: 72px;
        border-radius: 18px;
        display: grid;
        place-items: center;
        font-size: 32px;
        margin-bottom: 14px;
        background: rgba(15, 118, 110, 0.12);
        color: var(--poli-primary);
    }

    .queue-status-title {
        font-size: 26px;
        font-weight: 800;
        margin-bottom: 6px;
        color: var(--text-main);
        letter-spacing: -0.02em;
    }

    .queue-status-desc {
        font-size: 15px;
        color: var(--text-muted);
        font-weight: 600;
    }

    .queue-status-info.status-waiting {
        border-color: rgba(245, 158, 11, 0.35);
        background: #fffbeb;
    }

    .queue-status-info.status-waiting .queue-status-icon {
        background: rgba(245, 158, 11, 0.15);
        color: #b45309;
    }

    .queue-status-info.status-closed {
        border-color: rgba(239, 68, 68, 0.35);
        background: #fef2f2;
    }

    .queue-status-info.status-closed .queue-status-icon {
        background: rgba(239, 68, 68, 0.12);
        color: #b91c1c;
    }

    .clock-time {
        font-size: 36px; /* Reduced from 48px */
        font-weight: 900;
        color: var(--poli-primary);
        font-variant-numeric: tabular-nums;
        line-height: 1;
        letter-spacing: -1px;
    }

    .clock-date {
        font-size: 16px;
        color: var(--text-muted);
        font-weight: 600;
        margin-top: 4px;
    }

    /* --- MAIN CONTENT AREA --- */
    /* --- MAIN CONTENT AREA --- */
    .dashboard-grid {
        flex: 1; /* Grow to fill space */
        display: flex; /* Use flexbox instead of grid */
        flex-direction: row;
        gap: 16px;
        min-height: 0; /* Crucial for nested scroll/flex */
        overflow: hidden; /* Keep content inside */
    }

    /* LEFT SIDE: MAIN CALL */
    /* LEFT SIDE: MAIN CALL */
    .card-queue-main {
        flex: 1.8; /* 65% width approx */
        background: white;
        border-radius: 20px; /* Reduced radius */
        box-shadow: var(--shadow-hard);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        position: relative;
        overflow: hidden;
        border: 1px solid rgba(0,0,0,0.03);
        height: 100%; /* Fill height */
    }

    /* Decoration */
    .card-queue-main::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0; height: 12px;
        background: linear-gradient(90deg, var(--poli-primary) 0%, var(--poli-accent) 100%);
    }

    .queue-status-label {
        font-size: 24px;
        color: var(--text-muted);
        text-transform: uppercase;
        letter-spacing: 0.15em;
        font-weight: 600;
        margin-bottom: 2vh;
    }

    .queue-number-big {
        font-size: 160px; /* Reduced from 180px to be less overwhelming */
        font-weight: 900;
        color: var(--poli-primary);
        line-height: 1;
        letter-spacing: -0.04em;
        text-shadow: 4px 4px 0px rgba(15, 118, 110, 0.1);
        margin: 10px 0; /* Reduced margin */
    }

    .queue-counter-info {
        font-size: clamp(24px, 3vh, 32px);
        font-weight: 700;
        margin-top: 2vh;
        background: var(--secondary-surface);
        padding: 12px 32px;
        border-radius: 50px;
        color: var(--poli-primary);
    }

    /* Empty State in Main Card */
    .empty-state-visual {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        opacity: 0.6;
    }
    .empty-icon-large {
        font-size: 80px;
        margin-bottom: 24px;
        color: #d1d5db;
    }
    .empty-text-large {
        font-size: 32px;
        font-weight: 700;
        color: var(--text-muted);
    }

    /* RIGHT SIDE: SIDEBAR */
    .sidebar-stack {
        flex: 1; /* 35% width approx */
        display: flex;
        flex-direction: column;
        gap: 16px;
        height: 100%;
        min-width: 300px; /* Prevent squishing too much */
    }

    .info-card {
        background: white;
        border-radius: 18px;
        padding: 16px; /* Reduced from 24 */
        box-shadow: var(--shadow-soft);
        border: 1px solid rgba(0,0,0,0.02);
        display: flex;
        flex-direction: column;
        position: relative;
        overflow: hidden;
    }
    
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 12px; /* Reduced */
        padding-bottom: 8px;
        border-bottom: 1px solid #f3f4f6;
    }

    .card-title {
        font-size: 16px; /* Reduced */
        font-weight: 700;
        color: var(--text-main);
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .next-queue-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #f8fafc;
        padding: 10px 16px; /* Reduced */
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        transition: all 0.3s ease;
        position: relative;
    }

    .next-val { 
        font-size: 1.8rem; /* Reduced from 2.25 */
        font-weight: 800; 
        color: var(--poli-primary); 
        letter-spacing: -1px;
    }

    .est-time-box {
        margin-top: 12px;
        background: #f0fdfa;
        border: 1px solid #ccfbf1;
        border-radius: 12px;
        padding: 10px 12px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .est-icon { 
        width: 32px; /* Reduced */
        height: 32px;
        background: var(--poli-primary);
        color: white;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9rem;
    }

    .est-text div:first-child { 
        font-size: 0.65rem; 
        font-weight: 700; 
        color: var(--poli-primary); 
        text-transform: uppercase; 
        letter-spacing: 0.05em;
    }

    .est-text div:last-child { 
        font-size: 0.9rem; 
        font-weight: 700; 
        color: #0f766e; 
    }

    /* History List */
    .history-list {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .history-item {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        border-bottom: 1px solid #f3f4f6;
    }
    .history-item:last-child { border-bottom: none; }
    
    .history-time { font-family: monospace; font-size: 14px; color: var(--text-muted); background: #f3f4f6; padding: 2px 6px; border-radius: 6px; }
    .history-num { font-weight: 600; color: #9ca3af; text-decoration: line-through; }

    /* Stats Grid */
    .stats-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-top: auto;
    }

    .stat-box {
        background: #f9fafb;
        border-radius: 12px;
        padding: 16px;
        text-align: center;
    }
    .stat-val { font-size: 24px; font-weight: 800; color: var(--text-main); display: block; }
    .stat-lbl { font-size: 12px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; }

    /* Footer */
    .footer {
        flex-shrink: 0;
        background: white;
        border-radius: 16px;
        height: 60px;
        display: flex;
        align-items: center;
        justify-content: space-between; /* Structured layout */
        padding: 0 24px;
        box-shadow: var(--shadow-soft);
        border: 1px solid rgba(0,0,0,0.03);
        margin-top: auto; /* Push to bottom if space allows */
    }

    .footer-left {
        font-weight: 800;
        color: var(--poli-primary);
        font-size: 16px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .footer-center {
        color: var(--text-muted);
        font-size: 14px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .footer-right {
        font-size: 12px;
        color: #6b7280;
        background: #f3f4f6;
        padding: 6px 12px;
        border-radius: 20px;
        font-weight: 500;
    }

    /* Animation */
    @keyframes pulse-soft {
        0%, 100% { transform: scale(1); }
        50% { transform: scale(1.02); }
    }
    .pulse-anim { animation: pulse-soft 2s infinite ease-in-out; }

    /* --- RESPONSIVE --- */
    @media (max-width: 1024px) {
        .dashboard-grid { grid-template-columns: 1fr; grid-template-rows: 1fr auto; }
        .queue-number-big { font-size: 150px; }
        .sidebar-stack { flex-direction: row; }
        .info-card { flex: 1; }
    }

    /* --- MODE ADAPTIVE --- */
    body.mode-kia .sidebar-stack { display: none !important; }
    body.mode-kia .kia-content-area { display: flex !important; flex: 1; flex-direction: column; gap: 20px; min-width: 300px; }
    
    /* KIA Specific Styles */
    body.mode-kia .status-card { background: white; border-radius: 20px; padding: 20px; box-shadow: var(--shadow-soft); }
    body.mode-kia .status-title { font-size: 18px; font-weight: 700; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; }
    body.mode-kia .status-content { display: flex; flex-direction: column; gap: 12px; }

    body.mode-lansia .queue-number-big { font-size: 250px; color: #fff; text-shadow: 0 4px 10px rgba(0,0,0,0.5); }
    body.mode-lansia .card-queue-main { background: #1f2937; border: 4px solid #fbbf24; }
    body.mode-lansia .queue-status-label { color: #fef3c7; font-size: 32px; } 
    body.mode-lansia .queue-counter-info { color: #1f2937; background: #fbbf24; font-size: 36px; }
    body.mode-lansia { background: #111827; }
    </style>
</head>
<body class="<?= $poli_filter > 0 ? 'poli-themed' : '' ?> mode-<?= htmlspecialchars($current_mode) ?>"
      style="--poli-primary: <?= htmlspecialchars($theme['primary']) ?>; --poli-accent: <?= htmlspecialchars($theme['accent']) ?>; --poli-panel: <?= htmlspecialchars($theme['panel']) ?>;">
    <div class="container">
        <!-- Header -->
        <div class="header" id="headerContent">
            <?php if ($skip_recent): ?>
            <div class="header-marquee-active" id="headerMarquee">
                <span class="marquee-tag">PENGUMUMAN</span>
                <div class="marquee-track">
                    <div class="marquee-content"><?= htmlspecialchars($skip_message) ?></div>
                </div>
            </div>
            <?php endif; ?>

            <div class="header-left">
                <div class="brand-icon"><?= htmlspecialchars($theme['icon']) ?></div>
                <div class="brand-text">
                    <h1><?= htmlspecialchars($theme['label']) ?></h1>
                    <p>Sistem Antrian Digital</p>
                </div>
            </div>
            <div class="header-right">
                <div class="clock-time" id="currentTime"><?= $current_time ?></div>
                <div class="clock-date"><?= $current_date ?></div>
            </div>
        </div>
        <!-- Main Display -->
        <!-- Main Display Grid -->
        <div class="dashboard-grid">
            
            <!-- LEFT: Main Queue Status -->
            <div class="card-queue-main">
                <?php if ($show_status_info): ?>
                <div class="queue-status-info <?= htmlspecialchars($status_class) ?>" id="queueStatusInfo"
                     style="display: <?= $show_status_info ? 'flex' : 'none' ?>;">
                    <div class="queue-status-icon" id="queueStatusIcon"><i class="<?= htmlspecialchars($status_info_icon) ?>"></i></div>
                    <div class="queue-status-title" id="queueStatusTitle"><?= htmlspecialchars($status_info_title) ?></div>
                    <div class="queue-status-desc" id="queueStatusDesc"><?= htmlspecialchars($status_info_desc) ?></div>
                </div>
                <?php endif; ?>
                <div id="queueContainer" style="display: <?= $show_queue && $queue ? 'contents' : 'none' ?>;">
                    <div class="queue-status-label">Panggilan Nomor Antrian</div>
                    <div class="queue-number-big pulse-anim" id="queueNumber">
                        <?= $queue ? htmlspecialchars($queue['nomor_antrian']) : '' ?>
                    </div>
                    <div class="queue-counter-info">
                        Silakan Menuju <strong id="queuePoli"><?= $queue ? htmlspecialchars($queue['nama_poli']) : '' ?></strong>
                    </div>
                </div>
                
                <!-- Empty State -->
                <div class="empty-state-visual" id="queueEmpty" style="display: <?= $show_queue && !$queue ? 'flex' : 'none' ?>;">
                    <div class="empty-icon-large">👋</div>
                    <div class="empty-text-large">Menunggu Antrian...</div>
                    <p style="margin-top:8px; color:#9ca3af;">Belum ada panggilan saat ini</p>
                </div>
            </div>

            <!-- RIGHT: Sidebar Info Stack -->
            <div class="sidebar-stack">
                
                <!-- Card 1: Next Queue -->
                <div class="info-card" style="flex: 2;">
                    <div class="card-header">
                        <div class="card-title">
                            <i class="bi bi-person-lines-fill"></i> Antrian Berikutnya
                        </div>
                        <span class="badge-live">LIVE UPDATE</span>
                    </div>
                    
                    <style>
                        .badge-live {
                            font-size: 0.65rem;
                            font-weight: 800;
                            background: #f1f5f9;
                            color: #475569;
                            padding: 4px 10px;
                            border-radius: 6px;
                            letter-spacing: 0.05em;
                        }
                    </style>

                    <div class="next-queue-list" id="nextQueueList">
                        <?php 
                        $next_list = $poli_filter > 0 ? ($next_queue_map[$poli_filter] ?? []) : [];
                        for ($i = 0; $i < 3; $i++):
                            $n = $next_list[$i] ?? null;
                        ?>
                        <div class="next-queue-item">
                            <div class="rank-box">
                                <span class="next-label">Posisi</span>
                                <span class="next-rank">Urutan #<?= $i+1 ?></span>
                            </div>
                            <span class="next-val"><?= $n ? htmlspecialchars($n) : '-' ?></span>
                        </div>
                        <?php endfor; ?>
                    </div>

                    <div class="est-time-box">
                        <div class="est-icon"><i class="bi bi-hourglass-split"></i></div>
                        <div class="est-text">
                            <div>Estimasi Waktu Tunggu</div>
                            <div>~ 5 Menit / Pasien</div>
                        </div>
                    </div>
                </div>

                <!-- Card 2: Statistics -->
                <div class="info-card" style="flex: 0 0 auto;">
                    <div class="card-header">
                        <div class="card-title"><i>📊</i> Statistik Harian</div>
                    </div>

                    <div class="stats-grid" style="padding-top:10px;">
                        <div class="stat-box">
                            <span class="stat-val"><?= (int)($total_kunjungan ?? 0) ?></span>
                            <span class="stat-lbl">Total Antrian</span>
                        </div>
                        <div class="stat-box">
                            <span class="stat-val">1</span>
                            <span class="stat-lbl">Loket Buka</span>
                        </div>
                    </div>
                </div>
            </div>


            
            <!-- KIA Special Content Area (Visible only in KIA Mode via CSS) -->
            <div class="kia-content-area" style="display:none; flex-direction:column; gap:20px;">
                <div class="kia-video-container" style="height: 300px; background:black; border-radius:20px; overflow:hidden; box-shadow:var(--shadow-soft);">
                    <video autoplay muted loop style="width:100%; height:100%; object-fit:cover;">
                        <source src="public/video/edukasi.mp4" type="video/mp4">
                        Your browser does not support the video tag.
                    </video>
                </div>
                <div class="status-card" style="background:#fff1f2;">
                    <div class="status-title" style="color:#be185d;">Tips Kesehatan Ibu & Anak</div>
                    <div class="status-content">
                        <div style="padding:10px; background:white; border-radius:12px; display:flex; gap:10px;">
                            <span style="font-size:24px;">🤱</span>
                            <div>
                                <div style="font-weight:700; color:#9d174d;">ASI Eksklusif</div>
                                <div style="font-size:12px; color:#831843;">Berikan ASI saja hingga bayi usia 6 bulan.</div>
                            </div>
                        </div>
                        <div style="padding:10px; background:white; border-radius:12px; display:flex; gap:10px;">
                            <span style="font-size:24px;">🥗</span>
                            <div>
                                <div style="font-weight:700; color:#9d174d;">Gizi Seimbang</div>
                                <div style="font-size:12px; color:#831843;">Perbanyak sayur dan buah untuk ibu menyusui.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Re-add Next Queue for KIA here since side-panel is hidden -->
                 <?php if (!empty($current_next_list)): ?>
                <div class="status-card">
                    <div class="status-title">Giliran Berikutnya</div>
                    <div style="display:flex; gap:10px; overflow-x:auto; padding-bottom:5px;">
                        <?php foreach ($current_next_list as $next_no): ?>
                        <div style="background:#fce7f3; padding:10px 15px; border-radius:10px; font-weight:bold; color:#be185d; border:1px solid #fbcfe8;">
                            <?php echo htmlspecialchars($next_no); ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>

        </div>

        <?php if ($poli_filter === 0): ?>
        <!-- Poli Board -->
        <div class="poli-board <?= $poli_filter > 0 ? 'single-poli' : '' ?>">
            <div class="board-header">
                <div>
                    <div class="board-title"><span><?= htmlspecialchars($theme['icon']) ?> Monitor Antrian <?= htmlspecialchars($theme['label']) ?></span></div>
                    <div class="board-subtitle">Update Real-time | <?= $current_date ?></div>
                </div>
                <div class="status-value">Live</div>
            </div>
            
            <div class="board-grid">
                <?php foreach ($poli_board as $item): ?>
                    <?php
                        $status_class = '';
                        $status_text = 'Belum ada';
                        if ($item['status'] === 'dipanggil') {
                            $status_class = 'called';
                            $status_text = 'Dipanggil';
                        } elseif ($item['status'] === 'periksa') {
                            $status_class = 'checking';
                            $status_text = 'Diperiksa';
                        }
                        
                        $nomor = $item['nomor_antrian'] ?: '-';
                        $is_active = $queue && $queue['poli_id'] == $item['id'] && $queue['nomor_antrian'] == $item['nomor_antrian'];
                    ?>
                    <?php if ($poli_filter > 0): ?>
                        <?php
                            $active_nomor = $queue && $queue['nomor_antrian'] ? $queue['nomor_antrian'] : $nomor;
                        ?>
                        <div class="poli-card <?= $is_active ? 'active' : '' ?>">
                            <div class="poli-card-header">
                                <div class="poli-name"><?= htmlspecialchars($item['nama_poli']) ?></div>
                                <div class="poli-status <?= $status_class ?>"><?= $status_text ?></div>
                            </div>
                            <div class="active-callout">
                                <div class="active-callout-label">Sedang Dipanggil</div>
                                <div class="active-callout-number <?= $is_active ? 'blink' : '' ?>">
                                    <?= htmlspecialchars($active_nomor ?: '-') ?>
                                </div>
                                <div class="active-callout-sub">Silakan menuju <?= htmlspecialchars($item['nama_poli']) ?></div>
                            </div>
                            <div class="poli-info">
                                <span class="poli-label">Antrian Menunggu</span>
                                <span class="poli-count waiting"><?= (int)($item['menunggu'] ?? 0) ?></span>
                            </div>
                            <?php
                                $next_list = $next_queue_map[(int)$item['id']] ?? [];
                            ?>
                            <div class="poli-next">
                                <div>Berikutnya:</div>
                                <div class="poli-next-list">
                                    <?php if (!empty($next_list)): ?>
                                        <?php foreach ($next_list as $next): ?>
                                            <div class="poli-next-item"><?= htmlspecialchars($next) ?></div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="poli-next-item">-</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="poli-card <?= $is_active ? 'active' : '' ?>">
                            <div class="poli-card-header">
                                <div class="poli-name"><?= htmlspecialchars($item['nama_poli']) ?></div>
                                <div class="poli-status <?= $status_class ?>"><?= $status_text ?></div>
                            </div>
                            <div class="poli-number <?= $is_active ? 'blink' : '' ?>">
                                <?= htmlspecialchars($nomor) ?>
                            </div>
                            <div class="poli-info">
                                <span class="poli-label">Antrian Menunggu</span>
                                <span class="poli-count waiting"><?= (int)($item['menunggu'] ?? 0) ?></span>
                            </div>
                            <?php
                                $next_list = $next_queue_map[(int)$item['id']] ?? [];
                            ?>
                            <div class="poli-next">
                                <div>Berikutnya:</div>
                                <div class="poli-next-list">
                                    <?php if (!empty($next_list)): ?>
                                        <?php foreach ($next_list as $next): ?>
                                            <div class="poli-next-item"><?= htmlspecialchars($next) ?></div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="poli-next-item">-</div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>


        <!-- Footer -->
        <div class="footer">
            <div class="footer-left">
                <span>SIMPUS SEKBAN</span>
            </div>
            <div class="footer-center">
                <span>Sistem Antrian Digital Terintegrasi</span>
            </div>
            <div class="footer-right">
                Melayani dengan Sepenuh Hati
            </div>
        </div>
    </div>

<script>
(function () {
    const base = "<?= BASE_URL ?>/public/audio/";
    const poliQuery = <?= json_encode($poli_param) ?>;
    const audio = new Audio();
    audio.preload = "auto";
    audio.playbackRate = 2.5;
    const useTts = <?= $use_tts ? 'true' : 'false' ?>;
    const ttsSupported = typeof window !== 'undefined' && 'speechSynthesis' in window;
    const poliLabel = <?= json_encode($theme['label']) ?>;
    const poliStatus = <?= json_encode($poli_status_layanan) ?>;
    const statusInfoEl = document.getElementById("queueStatusInfo");
    const statusIconEl = document.getElementById("queueStatusIcon");
    const statusTitleEl = document.getElementById("queueStatusTitle");
    const statusDescEl = document.getElementById("queueStatusDesc");
    const statusMap = {
        tutup: {
            title: "Poli Tutup",
            desc: "Pelayanan ditutup sementara. Silakan menunggu jadwal berikutnya.",
            icon: "bi bi-x-octagon",
            cls: "status-closed"
        },
        belum_hadir: {
            title: "Dokter Belum Hadir",
            desc: "Pelayanan belum dimulai. Silakan menunggu panggilan dari petugas.",
            icon: "bi bi-hourglass-split",
            cls: "status-waiting"
        }
    };
    let currentStatus = poliStatus || "aktif";
    const initialQueue = <?= json_encode($queue) ?>;
    let isPlaying = false;
    let lastQueueId = initialQueue && initialQueue.queue_id ? initialQueue.queue_id : null;
    let currentQueueId = null;
    const queueContainer = document.getElementById("queueContainer");
    const queueNumberEl = document.getElementById("queueNumber");
    const queuePoliEl = document.getElementById("queuePoli");
    const queueEmptyEl = document.getElementById("queueEmpty");

    function setQueueUI(queue) {
        if (currentStatus !== "aktif") {
            return;
        }
        if (queue && queue.nomor_antrian) {
            // Show Active Queue
            if (queueContainer) queueContainer.style.display = "contents";
            
            // Update Text
            if (queueNumberEl) {
                queueNumberEl.textContent = queue.nomor_antrian;
                // Trigger reflow for animation restart
                queueNumberEl.classList.remove("pulse-anim");
                void queueNumberEl.offsetWidth; 
                queueNumberEl.classList.add("pulse-anim");
            }
            
            if (queuePoliEl) {
                queuePoliEl.textContent = queue.nama_poli || poliLabel || "POLI";
            }

            // Hide Empty State
            if (queueEmptyEl) queueEmptyEl.style.display = "none";
            return;
        }

        // Show Empty State
        if (queueContainer) queueContainer.style.display = "none";
        
        if (queueEmptyEl) {
            queueEmptyEl.style.display = "flex";
        }
    }


    function buildSpokenText(queue) {
        if (!queue) {
            return '';
        }
        const nomor = String(queue.nomor_antrian || '').trim();
        const poliName = queue.nama_poli || poliLabel || 'poli';
        if (!nomor) {
            return "Nomor antrian tidak tersedia, silahkan menuju " + poliName;
        }

        const letters = (nomor.match(/[A-Za-z]/g) || []).join(' ');
        const digits = (nomor.match(/\d/g) || []).join(' ').replace(/0/g, 'nol');
        const parts = [];
        if (letters) parts.push(letters + ", "); // Added comma for pause
        if (digits) parts.push(digits);
        const nomorText = parts.join(' ');
        return "Nomor antrian, " + nomorText + ", silahkan menuju " + poliName;
    }

    function playDingdong() {
        return new Promise(resolve => {
            audio.src = base + "dingdong.mp3";
            audio.onended = resolve;
            audio.onerror = resolve;
            audio.play().catch(() => resolve());
        });
    }


    function speakQueue(queue) {
        const text = buildSpokenText(queue);
        if (!text) {
            return false;
        }

        (async () => {
            await playDingdong();
            let count = 0;
            const speakOnce = () => {
                responsiveVoice.speak(text, "Indonesian Female", {
                    rate: 0.9,
                    pitch: 1,
                    onend: function () {
                        count += 1;
                        if (count < 3) {
                            setTimeout(speakOnce, 800);
                        } else {
                            playDingdong().finally(() => finishQueue(currentQueueId));
                        }
                    },
                    onerror: function () {
                        finishQueue(currentQueueId);
                    }
                });
            };
            speakOnce();
        })();
        return true;
    }


    function finishQueue(queueId) {
        if (!queueId) {
            isPlaying = false;
            return;
        }
        fetch("?finish=" + queueId + "&ajax=1" + poliQuery)
            .catch(() => {})
            .finally(() => {
                setQueueUI(null);
                isPlaying = false;
            });
    }


    function startPlayback(queue) {
        if (!queue || isPlaying) {
            return;
        }
        setQueueUI(queue);
        currentQueueId = queue.queue_id || null;
        isPlaying = true;
        
        // Always use TTS
        if (!speakQueue(queue)) {
            isPlaying = false;
        }
    }

    function applyStatus(status) {
        currentStatus = status || "aktif";
        const showQueue = currentStatus === "aktif";
        const showInfo = currentStatus !== "aktif";

        if (statusInfoEl) {
            statusInfoEl.style.display = showInfo ? "flex" : "none";
            statusInfoEl.classList.remove("status-waiting", "status-closed");
            if (showInfo) {
                const cfg = statusMap[currentStatus] || statusMap.belum_hadir;
                statusInfoEl.classList.add(cfg.cls);
                if (statusIconEl) {
                    statusIconEl.innerHTML = `<i class="${cfg.icon}"></i>`;
                }
                if (statusTitleEl) statusTitleEl.textContent = cfg.title;
                if (statusDescEl) statusDescEl.textContent = cfg.desc;
            }
        }

        if (!showQueue) {
            if (queueContainer) queueContainer.style.display = "none";
            if (queueEmptyEl) queueEmptyEl.style.display = "none";
            if (audio) {
                audio.pause();
                audio.currentTime = 0;
            }
            isPlaying = false;
        }
    }

    function pollQueue() {
        fetch("?ajax=1" + poliQuery)
            .then(res => res.json())
            .then(res => {
                 const queue = res && res.queue ? res.queue : null;
                const status = res && res.status ? res.status : currentStatus;
                applyStatus(status);
                
                // Update Next Queue List Live
                const nextListEl = document.getElementById('nextQueueList');
                if (nextListEl && res.next_queues) {
                    let nextHtml = '';
                    const list = status === "tutup" ? [] : (res.next_queues || []);
                    for (let i = 0; i < 3; i++) {
                        const val = list[i] || '-';
                        nextHtml += `
                            <div class="next-queue-item">
                                <div class="rank-box">
                                    <span class="next-label">Posisi</span>
                                    <span class="next-rank">Urutan #${i + 1}</span>
                                </div>
                                <span class="next-val">${val}</span>
                            </div>
                        `;
                    }
                    nextListEl.innerHTML = nextHtml;
                }

                if (isPlaying) {
                    return;
                }
                if (currentStatus !== "aktif") {
                    return;
                }
                if (!queue || !queue.queue_id) {
                    setQueueUI(null);
                    return;
                }
                if (queue.queue_id === lastQueueId) {
                    return;
                }
                lastQueueId = queue.queue_id;
                setQueueUI(queue);
                startPlayback(queue);
            })
            .catch(() => {});
    }

    applyStatus(currentStatus);

    if (currentStatus === "aktif" && initialQueue && initialQueue.queue_id) {
        setQueueUI(initialQueue);
        startPlayback(initialQueue);
    } else if (currentStatus === "aktif") {
        setQueueUI(null);
    }


    setInterval(pollQueue, 1500);
})();
</script>
<script>
(function () {
    const marqueeEl = document.getElementById("headerMarquee");
    const headerContentEl = document.getElementById("headerContent");
    if (!marqueeEl || !headerContentEl) {
        return;
    }

    headerContentEl.classList.add("header-hidden");
    const displayMs = 3 * 60 * 1000;
    setTimeout(() => {
        marqueeEl.style.display = "none";
        headerContentEl.classList.remove("header-hidden");
    }, displayMs);
})();

// --- Realtime Clock Script ---
(function() {
    const timeEl = document.getElementById('currentTime');
    if(timeEl) {
        setInterval(() => {
            const now = new Date();
            timeEl.innerText = now.toLocaleTimeString('id-ID', {
                hour: '2-digit', 
                minute: '2-digit', 
                second: '2-digit'
            }).replace(/\./g, ':');
        }, 1000);
    }
})();
</script>


</body>
</html>


