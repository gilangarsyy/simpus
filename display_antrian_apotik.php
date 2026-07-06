<?php
require_once __DIR__ . '/app/config/database.php';

$poli_filter = 8; // Virtual ID for Apotek
$poli_param = "&poli_id=" . $poli_filter;

// Fetch operational status from DB
$poli_status_layanan = 'aktif'; 
$stmt = mysqli_prepare($koneksi, "SELECT status_layanan FROM poli WHERE id = ? LIMIT 1");
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $poli_filter);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    if ($row = mysqli_fetch_assoc($res)) {
        $poli_status_layanan = $row['status_layanan'];
    }
    mysqli_stmt_close($stmt);
}

$status_map = [
    'aktif' => ['label' => 'LAYANAN APOTEK', 'desc' => 'Pengambilan obat sedang berlangsung'],
    'belum_hadir' => ['label' => 'APOTEK BELUM BUKA', 'desc' => 'Petugas belum hadir. Silakan menunggu.'],
    'tutup' => ['label' => 'APOTEK TUTUP', 'desc' => 'Layanan obat ditutup sementara']
];

$status_label = $status_map[$poli_status_layanan]['label'] ?? 'APOTEK';
$status_desc = $status_map[$poli_status_layanan]['desc'] ?? '';
$status_class = $poli_status_layanan === 'aktif' ? 'status-open' : 'status-closed';

$theme = [
    'label' => 'Loket Apotek',
    'icon' => '💊',
    'primary' => '#059669', // Emerald 600
    'accent' => '#fbbf24',  // Amber 400
    'panel' => 'rgba(255, 255, 255, 0.7)'
];

// AJAX Handlers
if (isset($_GET['finish'])) {
    $queue_id = (int)$_GET['finish'];
    if ($queue_id) {
        $stmt = mysqli_prepare($koneksi, "UPDATE audio_queue SET status = 'done', finished_at = NOW() WHERE id = ? AND status IN ('pending','playing') LIMIT 1");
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

// Queue Processing
$queue = null;
if ($poli_status_layanan === 'aktif') {
    $claim = mysqli_query($koneksi, "UPDATE audio_queue SET status = 'playing', started_at = NOW(), id = LAST_INSERT_ID(id) WHERE status = 'pending' AND poli_id = {$poli_filter} ORDER BY id ASC LIMIT 1");
    if ($claim && mysqli_affected_rows($koneksi) > 0) {
        $q = mysqli_query($koneksi, "
            SELECT q.id AS queue_id, q.nomor_antrian, p.nama AS nama_pasien 
            FROM audio_queue q 
            JOIN kunjungan k ON k.id = q.kunjungan_id
            JOIN pasien p ON p.id = k.pasien_id
            WHERE q.id = LAST_INSERT_ID() LIMIT 1
        ");
        if ($q) $queue = mysqli_fetch_assoc($q);
    }
    if (!$queue) {
        $q = mysqli_query($koneksi, "
            SELECT q.id AS queue_id, q.nomor_antrian, p.nama AS nama_pasien 
            FROM audio_queue q 
            JOIN kunjungan k ON k.id = q.kunjungan_id
            JOIN pasien p ON p.id = k.pasien_id
            WHERE q.status = 'playing' AND q.poli_id = {$poli_filter} 
            ORDER BY q.started_at ASC, q.id ASC LIMIT 1
        ");
        if ($q) $queue = mysqli_fetch_assoc($q);
    }
}

// History
$history = [];
$h_query = mysqli_query($koneksi, "
    SELECT q.id, q.nomor_antrian, q.finished_at, p.nama AS nama_pasien 
    FROM audio_queue q 
    JOIN kunjungan k ON k.id = q.kunjungan_id
    JOIN pasien p ON p.id = k.pasien_id
    WHERE q.poli_id = {$poli_filter} AND q.status = 'done' 
    ORDER BY q.finished_at DESC LIMIT 3");
if ($h_query) while ($r = mysqli_fetch_assoc($h_query)) $history[] = $r;

// Stats
$total_resep = 0;
$t_query = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM apotek_resep WHERE DATE(updated_at) = CURDATE() AND status = 'selesai'");
if ($t_query) $total_resep = (int)mysqli_fetch_assoc($t_query)['total'];

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json');
    echo json_encode(['queue' => $queue, 'history' => $history, 'status' => $poli_status_layanan, 'total' => $total_resep]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Monitor Antrian Obat - Puskesmas Digital</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://code.responsivevoice.org/responsivevoice.js?key=SGM0KuxR"></script>
    <style>
        :root {
            --primary: #059669;
            --secondary: #fbbf24;
            --glass-bg: rgba(255, 255, 255, 0.7);
            --glass-border: rgba(255, 255, 255, 0.4);
            --text-dark: #064e3b;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Outfit', sans-serif;
            height: 100vh;
            overflow: hidden;
            background: url('public/images/display_bg.png') no-repeat center center fixed;
            background-size: cover;
            color: var(--text-dark);
        }

        .screen-overlay {
            width: 100%;
            height: 100%;
            background: rgba(240, 253, 244, 0.4);
            backdrop-filter: blur(5px);
            display: flex;
            flex-direction: column;
            padding: 30px;
        }

        /* Header Area */
        .glass-header {
            background: var(--glass-bg);
            backdrop-filter: blur(15px);
            border-radius: 24px;
            padding: 20px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid var(--glass-border);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .logo-area { display: flex; align-items: center; gap: 20px; }
        .logo-icon {
            width: 60px; height: 60px;
            background: var(--primary);
            color: white; border-radius: 18px;
            display: grid; place-items: center; font-size: 32px;
            box-shadow: 0 4px 15px rgba(5, 150, 105, 0.3);
        }
        .logo-text h1 { font-size: 28px; font-weight: 800; letter-spacing: -1px; line-height: 1; margin-bottom: 5px; }
        .logo-text span { font-size: 14px; font-weight: 600; text-transform: uppercase; color: var(--primary); letter-spacing: 2px; }

        .time-area { text-align: right; }
        #clock { font-size: 38px; font-weight: 900; color: var(--primary); line-height: 1; }
        #date { font-size: 16px; font-weight: 600; opacity: 0.7; }

        /* Main Content */
        .main-container {
            flex: 1;
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 30px;
            min-height: 0;
        }

        /* Call Section */
        .glass-card-main {
            background: var(--glass-bg);
            backdrop-filter: blur(20px);
            border-radius: 40px;
            border: 1px solid var(--glass-border);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.1);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            animation: slideInLeft 0.8s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .glass-card-main::before {
            content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 10px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
        }

        .call-status { font-size: 20px; font-weight: 700; opacity: 0.6; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 5px; }
        .queue-number {
            font-size: 72px; font-weight: 900; line-height: 1.1; color: var(--primary);
            text-shadow: 0 10px 30px rgba(5, 150, 105, 0.1);
            letter-spacing: -1px;
            transition: all 0.5s ease;
            text-align: center;
            max-width: 95%;
            word-wrap: break-word;
        }
        .call-footer {
            margin-top: 30px;
            background: var(--primary);
            padding: 10px 40px; border-radius: 999px;
            font-size: 24px; font-weight: 800; color: white;
            box-shadow: 0 5px 15px rgba(5, 150, 105, 0.3);
        }
        .small-queue-num {
            font-size: 32px; font-weight: 800; color: var(--secondary); margin-bottom: 20px;
            background: rgba(251, 191, 36, 0.1); padding: 5px 20px; border-radius: 12px;
        }

        /* Sidebar Section */
        .sidebar { display: flex; flex-direction: column; gap: 30px; }

        .glass-side-card {
            background: var(--glass-bg);
            backdrop-filter: blur(15px);
            border-radius: 32px;
            padding: 30px;
            border: 1px solid var(--glass-border);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            flex: 1;
            display: flex;
            flex-direction: column;
            animation: slideInRight 0.8s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .side-title {
            font-size: 20px; font-weight: 800; margin-bottom: 25px;
            display: flex; align-items: center; gap: 15px;
            border-bottom: 2px solid rgba(0,0,0,0.05); padding-bottom: 15px;
        }

        .history-list { display: flex; flex-direction: column; gap: 15px; }
        .history-item {
            display: flex; justify-content: space-between; align-items: center;
            padding: 15px 20px; background: rgba(255, 255, 255, 0.5);
            border-radius: 20px; border: 1px solid var(--glass-border);
            transform: scale(1); transition: transform 0.3s ease;
        }
        .history-item:hover { transform: scale(1.02); }
        .hist-num { 
            font-size: 18px; font-weight: 800; color: #64748b; line-height: 1.2; 
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 70%;
        }
        .hist-time { font-size: 14px; font-weight: 700; color: var(--primary); }

        .stat-banner {
            background: var(--primary);
            color: white; border-radius: 24px;
            padding: 25px; text-align: center;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            box-shadow: 0 8px 20px rgba(5, 150, 105, 0.2);
            margin-top: auto;
        }
        .stat-val { font-size: 56px; font-weight: 900; line-height: 1; margin-bottom: 5px; }
        .stat-lbl { font-size: 14px; font-weight: 700; text-transform: uppercase; opacity: 0.8; letter-spacing: 1px; }

        /* Ticker Area */
        .ticker-wrapper {
            margin-top: 30px;
            background: var(--text-dark);
            color: white;
            border-radius: 20px;
            height: 60px;
            display: flex;
            align-items: center;
            overflow: hidden;
            border: 2px solid var(--primary);
        }
        .ticker-label {
            background: var(--primary);
            padding: 0 25px; height: 100%;
            display: flex; align-items: center;
            font-weight: 800; font-size: 18px;
            white-space: nowrap; z-index: 2;
        }
        .ticker-content {
            flex: 1; overflow: hidden; white-space: nowrap;
        }
        .ticker-text {
            display: inline-block; padding-left: 100%;
            animation: ticker 25s linear infinite;
            font-size: 20px; font-weight: 600;
        }

        /* Status Empty/Closed States */
        .closed-state { text-align: center; }
        .closed-icon { font-size: 100px; color: #ef4444; margin-bottom: 20px; }
        .closed-title { font-size: 48px; font-weight: 900; color: #ef4444; }
        .closed-desc { font-size: 24px; font-weight: 600; opacity: 0.7; }

        @keyframes slideInLeft { from { opacity: 0; transform: translateX(-50px); } to { opacity: 1; transform: translateX(0); } }
        @keyframes slideInRight { from { opacity: 0; transform: translateX(50px); } to { opacity: 1; transform: translateX(0); } }
        @keyframes ticker { 0% { transform: translateX(0); } 100% { transform: translateX(-200%); } }
        @keyframes pulse-glow { 0% { transform: scale(1); filter: brightness(1); } 50% { transform: scale(1.02); filter: brightness(1.1); } 100% { transform: scale(1); filter: brightness(1); } }
        
        .anim-call { animation: pulse-glow 2s infinite ease-in-out; }
    </style>
</head>
<body>
    <div class="screen-overlay">
        <!-- Header -->
        <header class="glass-header">
            <div class="logo-area">
                <div class="logo-icon"><i class="bi bi-capsule-pill"></i></div>
                <div class="logo-text">
                    <h1>Apotek Sekban</h1>
                    <span>Puskesmas Digital</span>
                </div>
            </div>
            <div class="time-area">
                <div id="clock">00:00:00</div>
                <div id="date"><?= date('d F Y') ?></div>
            </div>
        </header>

        <!-- Main Content -->
        <div class="main-container">
            <!-- Panggilan Besar -->
            <div class="glass-card-main" id="callPanel">
                <?php if ($poli_status_layanan !== 'aktif'): ?>
                    <div class="closed-state">
                        <i class="bi bi-door-closed closed-icon"></i>
                        <h2 class="closed-title"><?= $status_label ?></h2>
                        <p class="closed-desc"><?= $status_desc ?></p>
                    </div>
                <?php elseif ($queue): ?>
                    <div class="call-status">PASIEN SEGERA KE LOKET:</div>
                    <div class="queue-number anim-call" id="queueNum"><?= strtoupper(htmlspecialchars($queue['nama_pasien'])) ?></div>
                    <div class="call-footer">LOKET APOTEK</div>
                <?php else: ?>
                    <div class="closed-state" style="opacity: 0.5;">
                        <i class="bi bi-megaphone closed-icon" style="color: #94a3b8"></i>
                        <h2 class="closed-title" style="color: #94a3b8">Menunggu Antrian</h2>
                        <p class="closed-desc">Antrian resep baru akan muncul di sini</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Sidebar -->
            <div class="sidebar">
                <div class="glass-side-card">
                    <div class="side-title"><i class="bi bi-clock-history text-primary"></i> Panggilan Terakhir</div>
                    <div class="history-list" id="historyList">
                        <?php foreach ($history as $h): ?>
                            <div class="history-item">
                                <div class="hist-num" title="<?= htmlspecialchars($h['nama_pasien']) ?>"><?= strtoupper(htmlspecialchars($h['nama_pasien'])) ?></div>
                                <div class="hist-time"><?= date('H:i', strtotime($h['finished_at'])) ?></div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($history)): ?>
                            <div style="text-align: center; padding: 40px; opacity: 0.4;">Belum ada riwayat</div>
                        <?php endif; ?>
                    </div>

                    <div class="stat-banner">
                        <div class="stat-val" id="totalVal"><?= $total_resep ?></div>
                        <div class="stat-lbl">Resep Selesai Hari Ini</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ticker -->
        <div class="ticker-wrapper">
            <div class="ticker-label"><i class="bi bi-info-circle-fill me-2"></i> INFORMASI KESEHATAN</div>
            <div class="ticker-content">
                <div class="ticker-text">
                    &bull; Budayakan cuci tangan pakai sabun sebelum makan &bull; Minum obat sesuai instruksi Apoteker untuk hasil maksimal &bull; Pastikan cek tanggal kedaluwarsa pada kemasan obat &bull; Simpanlah obat di tempat yang sejuk dan terhindar dari sinar matahari langsung &bull; Konsultasikan penggunaan obat Anda kepada Apoteker kami.
                </div>
            </div>
        </div>
    </div>

    <script>
    (function() {
        let isPlaying = false;
        let lastQueueId = null;
        const poliStatus = '<?= $poli_status_layanan ?>';

        function updateUI(res) {
            const panel = document.getElementById('callPanel');
            const historyList = document.getElementById('historyList');
            const totalVal = document.getElementById('totalVal');

            totalVal.innerText = res.total || 0;

            if (res.status !== 'aktif') {
                panel.innerHTML = `
                    <div class="closed-state">
                        <i class="bi bi-door-closed closed-icon"></i>
                        <h2 class="closed-title">${res.status === 'tutup' ? 'APOTEK TUTUP' : 'APOTEK BELUM BUKA'}</h2>
                        <p class="closed-desc">${res.status === 'tutup' ? 'Layanan obat ditutup sementara' : 'Petugas belum hadir. Silakan menunggu.'}</p>
                    </div>
                `;
                return;
            }

            if (res.queue) {
                panel.innerHTML = `
                    <div class="call-status">PASIEN SEGERA KE LOKET:</div>
                    <div class="queue-number anim-call">${res.queue.nama_pasien.toUpperCase()}</div>
                    <div class="call-footer">LOKET APOTEK</div>
                `;
            } else {
                panel.innerHTML = `
                    <div class="closed-state" style="opacity: 0.5;">
                        <i class="bi bi-megaphone closed-icon" style="color: #94a3b8"></i>
                        <h2 class="closed-title" style="color: #94a3b8">Menunggu Antrian</h2>
                        <p class="closed-desc">Antrian resep baru akan muncul di sini</p>
                    </div>
                `;
            }

            if (res.history && res.history.length > 0) {
                historyList.innerHTML = res.history.map(h => `
                    <div class="history-item">
                        <div class="hist-num" title="${h.nama_pasien}">${h.nama_pasien.toUpperCase()}</div>
                        <div class="hist-time">${h.finished_at.split(' ')[1].substring(0,5)}</div>
                    </div>
                `).join('');
            }
        }

        function playDingdong() {
            return new Promise(resolve => {
                const audio = new Audio("<?= BASE_URL ?>/public/audio/dingdong.mp3");
                audio.onended = resolve;
                audio.onerror = resolve;
                audio.play().catch(() => resolve());
            });
        }


        async function speak(queue) {
            if (!queue) return;
            const text = `Panggilan untuk pasien, ${queue.nama_pasien.toLowerCase()}, silakan menuju loket Apotek.`;
            
            await playDingdong();
            let count = 0;
            const speakOnce = () => {
                responsiveVoice.speak(text, "Indonesian Female", {
                    rate: 0.9,
                    pitch: 1,
                    onend: async function () {
                        count++;
                        if (count < 3) {
                            setTimeout(speakOnce, 800);
                        } else {
                            await playDingdong();
                            finish(queue.queue_id);
                        }
                    },
                    onerror: () => finish(queue.queue_id)
                });
            };
            speakOnce();
        }

        function finish(id) {
            fetch(`?finish=${id}&ajax=1`)
                .then(() => { isPlaying = false; })
                .catch(() => { isPlaying = false; });
        }

        function poll() {
            fetch('?ajax=1')
                .then(r => r.json())
                .then(res => {
                    updateUI(res);
                    if (isPlaying) return;
                    if (!res.queue || res.queue.queue_id === lastQueueId) return;

                    lastQueueId = res.queue.queue_id;
                    isPlaying = true;
                    speak(res.queue);
                });
        }

        setInterval(poll, 2500);

        // Clock & Date
        setInterval(() => {
            const now = new Date();
            document.getElementById('clock').innerText = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' }).replace(/\./g, ':');
        }, 1000);

    })();
    </script>
</body>
</html>


