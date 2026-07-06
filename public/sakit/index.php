<?php
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';

$no_rm = $_GET['rm'] ?? '';

if (empty($no_rm)) {
    die("Nomor Rekam Medis diperlukan untuk verifikasi.");
}

// Fetch Pasien
$sql_pasien = "SELECT id, nama, no_rm, jk, tgl_lahir FROM pasien WHERE no_rm = ? LIMIT 1";
$stmt_p = mysqli_prepare($koneksi, $sql_pasien);
mysqli_stmt_bind_param($stmt_p, 's', $no_rm);
mysqli_stmt_execute($stmt_p);
$pasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_p));
mysqli_stmt_close($stmt_p);

if (!$pasien) {
    die("Data pasien tidak ditemukan.");
}

// Fetch Surat Sakit
$sql_surat = "SELECT sk.*, pk.nama_puskesmas 
              FROM surat_keterangan_sakit sk
              CROSS JOIN (SELECT nama_puskesmas FROM puskesmas LIMIT 1) pk
              WHERE sk.pasien_id = ? 
              ORDER BY sk.created_at DESC";
$stmt_s = mysqli_prepare($koneksi, $sql_surat);
mysqli_stmt_bind_param($stmt_s, 'i', $pasien['id']);
mysqli_stmt_execute($stmt_s);
$result_surat = mysqli_stmt_get_result($stmt_s);
$surat_list = [];
while ($row = mysqli_fetch_assoc($result_surat)) {
    $surat_list[] = $row;
}
mysqli_stmt_close($stmt_s);

// Helper function format tanggal
function format_tgl($d) {
    if (!$d) return '-';
    $months = [1=>'Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $ts = strtotime($d);
    return date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Surat Sakit - <?= htmlspecialchars($pasien['nama']) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0f766e;
            --primary-light: #f0fdfa;
            --accent-color: #10b981;
            --bg-color: #f8fafc;
            --card-shadow: 0 10px 25px rgba(0,0,0,0.05);
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-color);
            color: #334155;
            padding-bottom: 50px;
        }

        .premium-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #115e59 100%);
            padding: 40px 0 80px;
            color: white;
            text-align: center;
            border-bottom-left-radius: 40px;
            border-bottom-right-radius: 40px;
            box-shadow: 0 10px 30px rgba(15, 118, 110, 0.2);
        }

        .header-icon {
            font-size: 3rem;
            margin-bottom: 15px;
            display: inline-block;
            background: rgba(255,255,255,0.1);
            width: 80px;
            height: 80px;
            line-height: 80px;
            border-radius: 24px;
            backdrop-filter: blur(10px);
        }

        .content-container {
            margin-top: -50px;
            padding: 0 20px;
        }

        .profile-card {
            background: white;
            border-radius: 24px;
            padding: 25px;
            box-shadow: var(--card-shadow);
            border: 1px solid rgba(255,255,255,0.8);
            margin-bottom: 25px;
        }

        .profile-avatar {
            width: 60px;
            height: 60px;
            background: var(--primary-light);
            color: var(--primary-color);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            font-weight: 700;
        }

        .rm-badge {
            background: #e2e8f0;
            color: #475569;
            padding: 4px 12px;
            border-radius: 99px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .surat-card {
            background: white;
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 15px;
            border: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            gap: 20px;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px rgba(0,0,0,0.02);
        }

        .surat-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.04);
            border-color: var(--primary-light);
        }

        .surat-icon {
            width: 50px;
            height: 50px;
            border-radius: 14px;
            background: #f1f5f9;
            color: #64748b;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }

        .surat-card.active .surat-icon {
            background: var(--primary-light);
            color: var(--primary-color);
        }

        .surat-info {
            flex-grow: 1;
        }

        .surat-title {
            font-weight: 700;
            font-size: 1rem;
            margin-bottom: 2px;
            color: #1e293b;
        }

        .surat-date {
            font-size: 0.85rem;
            color: #64748b;
        }

        .btn-download {
            background: var(--primary-color);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            text-decoration: none;
        }

        .btn-download:hover {
            background: #115e59;
            color: white;
            transform: scale(1.05);
        }

        .footer-note {
            text-align: center;
            margin-top: 40px;
            font-size: 0.8rem;
            color: #94a3b8;
        }

        @media (max-width: 576px) {
            .surat-card {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            .btn-download {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

    <header class="premium-header">
        <div class="container">
            <div class="header-icon">
                <i class="bi bi-shield-check"></i>
            </div>
            <h1 class="h4 fw-bold mb-1">Verifikasi Digital</h1>
            <p class="small opacity-75 mb-0">Puskesmas Sekban Fakfak</p>
        </div>
    </header>

    <main class="container content-container">
        <!-- Pasien Profile -->
        <div class="profile-card">
            <div class="d-flex align-items-center gap-3">
                <div class="profile-avatar">
                    <?= strtoupper(substr($pasien['nama'], 0, 1)) ?>
                </div>
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <h2 class="h5 fw-bold mb-0"><?= htmlspecialchars($pasien['nama']) ?></h2>
                        <span class="rm-badge"><?= htmlspecialchars($pasien['no_rm']) ?></span>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-person-check me-1"></i> Identitas Terverifikasi
                    </div>
                </div>
            </div>
        </div>

        <h5 class="fw-bold mb-3 px-2">Daftar Surat Keterangan Sakit</h5>

        <?php if (empty($surat_list)): ?>
            <div class="text-center py-5 bg-white rounded-4 shadow-sm">
                <i class="bi bi-file-earmark-x fs-1 text-muted mb-3 d-block"></i>
                <p class="text-muted">Tidak ada surat keterangan sakit yang ditemukan.</p>
            </div>
        <?php else: ?>
            <?php foreach ($surat_list as $surat): ?>
                <div class="surat-card active">
                    <div class="surat-icon">
                        <i class="bi bi-file-earmark-medical-fill"></i>
                    </div>
                    <div class="surat-info">
                        <div class="surat-title">Surat Keterangan Sakit</div>
                        <div class="surat-date">
                            <i class="bi bi-calendar-event me-1"></i> <?= format_tgl($surat['tgl_mulai']) ?> s/d <?= format_tgl($surat['tgl_selesai']) ?>
                        </div>
                        <div class="mt-1 small text-muted">
                            <i class="bi bi-hospital me-1"></i> <?= htmlspecialchars($surat['nama_puskesmas'] ?? 'Puskesmas Sekban') ?>
                        </div>
                    </div>
                    <a href="download.php?uuid=<?= $surat['uuid'] ?>" class="btn-download">
                        <i class="bi bi-download"></i> Unduh PDF
                    </a>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="footer-note">
            <p>&copy; <?= date('Y') ?> Puskesmas Sekban. Seluruh hak cipta dilindungi.<br>
            Jl. Sekban, Kab. Fakfak, Papua Barat</p>
        </div>
    </main>

</body>
</html>
