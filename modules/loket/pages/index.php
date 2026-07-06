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
$page_title  = "Dashboard Loket";
$active_menu = "dashboard_loket";

$today = date('Y-m-d');

// ===============================
// 1. Statistik Harian
// ===============================
$total_pasien_baru = 0;
$total_kunjungan = 0;
$total_antrian_ulang = 0;

// Pasien baru hari ini
$sql = "SELECT COUNT(*) AS total FROM pasien WHERE DATE(created_at) = ?";
$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, "s", $today);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if ($row = mysqli_fetch_assoc($result)) {
    $total_pasien_baru = $row['total'];
}

// Total kunjungan hari ini
$sql = "SELECT COUNT(*) AS total FROM kunjungan WHERE DATE(tgl_kunjungan) = ?";
$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, "s", $today);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if ($row = mysqli_fetch_assoc($result)) {
    $total_kunjungan = $row['total'];
}

// Total antrian ulang (status 'terlewat')
$sql = "SELECT COUNT(*) AS total FROM kunjungan 
        WHERE DATE(tgl_kunjungan) = ? AND status = 'terlewat'";
$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, "s", $today);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
if ($row = mysqli_fetch_assoc($result)) {
    $total_antrian_ulang = $row['total'];
}

// ===============================
// 2. Antrian per Poli
// ===============================
$antrian_poli = [];
$sql = "
    SELECT 
        p.nama_poli,
        COUNT(k.id) AS total
    FROM poli p
    LEFT JOIN kunjungan k 
        ON k.poli_id = p.id
       AND DATE(k.tgl_kunjungan) = '$today'
       AND k.status = 'antri'
    WHERE status_layanan IN ('aktif','belum_hadir','tutup')
    GROUP BY p.id, p.nama_poli
    ORDER BY p.kode_antrian ASC
";
$res = mysqli_query($koneksi, $sql);
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $antrian_poli[] = $row;
    }
}

// ===============================
// 3. Kunjungan 7 Hari Terakhir (Chart)
// ===============================
$labels = [];
$values = [];

for ($i = 6; $i >= 0; $i--) {
    $tanggal = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('d M', strtotime($tanggal));

    $sql = "SELECT COUNT(*) AS total FROM kunjungan WHERE DATE(tgl_kunjungan) = ?";
    $stmt = mysqli_prepare($koneksi, $sql);
    mysqli_stmt_bind_param($stmt, "s", $tanggal);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $total = 0;
    if ($row = mysqli_fetch_assoc($result)) {
        $total = $row['total'];
    }
    $values[] = $total;
}

// ===============================
// 5. QUICK SEARCH PASIEN
// ===============================
$search_keyword    = trim($_GET['q'] ?? '');
$search_pasien     = null;
$search_last_visit = null;
$search_error      = "";

if ($search_keyword !== "") {
    // cari berdasarkan no_rm, barcode_value, no_telp, atau nama
    $sql = "
        SELECT *
        FROM pasien
        WHERE no_rm = ?
           OR barcode_value = ?
           OR no_telp = ?
           OR nama LIKE ?
        LIMIT 1
    ";
    $stmt = mysqli_prepare($koneksi, $sql);
    $like = "%" . mysqli_real_escape_string($koneksi, $search_keyword) . "%";
    mysqli_stmt_bind_param($stmt, "ssss", 
        $search_keyword,
        $search_keyword,
        $search_keyword,
        $like
    );
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    if ($row = mysqli_fetch_assoc($result)) {
        $search_pasien = $row;

        // kunjungan terakhir pasien ini
        $sqlLast = "
            SELECT k.tgl_kunjungan, po.nama_poli
            FROM kunjungan k
            JOIN poli po ON po.id = k.poli_id
            WHERE k.pasien_id = ?
            ORDER BY k.tgl_kunjungan DESC
            LIMIT 1
        ";
        $stmtLast = mysqli_prepare($koneksi, $sqlLast);
        mysqli_stmt_bind_param($stmtLast, "i", $search_pasien['id']);
        mysqli_stmt_execute($stmtLast);
        $resultLast = mysqli_stmt_get_result($stmtLast);
        if ($rowLast = mysqli_fetch_assoc($resultLast)) {
            $search_last_visit = $rowLast;
        }
    } else {
        $search_error = "Pasien tidak ditemukan. Coba cek No RM / Nama / No HP.";
    }
}

require_once __DIR__ . '/../partials/header.php';
?>


<style>
:root {
    --puskesmas-green: #059669;
    --puskesmas-light: #d1fae5;
    --puskesmas-dark: #065f46;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 28px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e5e7eb;
}

.card-stat {
    background: white;
    border-left: 6px solid var(--puskesmas-green);
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    transition: transform .3s ease, box-shadow .3s ease;
    height: 100%;
}
.card-stat:hover {
    transform: translateY(-5px);
    box-shadow: 0 12px 28px rgba(0,0,0,0.15);
}
.stat-label { 
    font-size: 0.9rem; 
    color: #6b7280; 
    font-weight: 600; 
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.stat-value { 
    font-size: 2.2rem; 
    font-weight: 700; 
    color: var(--puskesmas-dark); 
    line-height: 1;
    margin-bottom: 8px;
}
.stat-desc { 
    font-size: 0.8rem; 
    color: #9ca3af;
    display: flex;
    align-items: center;
    gap: 4px;
}

.search-card {
    background: white;
    border-radius: 16px;
    box-shadow: 0 6px 20px rgba(0,0,0,0.08);
    padding: 20px;
    transition: transform .3s ease, box-shadow .3s ease;
    margin-bottom: 24px;
}
.search-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(0,0,0,0.12);
}
.search-input {
    border-radius: 12px !important;
    height: 52px !important;
    padding-left: 20px;
    border: 2px solid #e5e7eb;
    font-size: 0.95rem;
    transition: all 0.3s ease;
}
.search-input:focus {
    border-color: var(--puskesmas-green);
    box-shadow: 0 0 0 4px rgba(5, 150, 105, 0.15);
    outline: none;
}
.btn-search {
    height: 52px !important;
    border-radius: 12px !important;
    background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--puskesmas-dark) 100%);
    border: none;
    font-weight: 600;
    font-size: 0.95rem;
    transition: all 0.3s ease;
}
.btn-search:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(5, 150, 105, 0.3);
}

.quick-btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--puskesmas-dark) 100%);
    color: white;
    padding: 14px 28px;
    border-radius: 12px;
    font-weight: 600;
    text-decoration: none;
    box-shadow: 0 8px 24px rgba(5, 150, 105, 0.25);
    transition: all 0.3s ease;
}
.quick-btn:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 32px rgba(5, 150, 105, 0.35);
    color: white;
}

.chart-container {
    background: white;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 6px 20px rgba(0,0,0,0.08);
    transition: transform .3s ease, box-shadow .3s ease;
}
.chart-container:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(0,0,0,0.12);
}

.table-card {
    background: white;
    border-radius: 16px;
    box-shadow: 0 6px 20px rgba(0,0,0,0.08);
    transition: transform .3s ease, box-shadow .3s ease;
    overflow: hidden;
    height: 100%;
}
.table-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(0,0,0,0.12);
}
.table-card .card-header {
    background: linear-gradient(135deg, var(--puskesmas-green) 0%, var(--puskesmas-dark) 100%);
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

.animate-in {
    opacity: 0;
    transform: translateY(15px);
    animation: fadeInUp 0.5s ease-out forwards;
}
.delay-1 { animation-delay: 0.1s; }
.delay-2 { animation-delay: 0.2s; }
.delay-3 { animation-delay: 0.3s; }
.delay-4 { animation-delay: 0.4s; }

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(15px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
</style>

<div class="container-fluid" style="padding-left: 32px; padding-right: 32px; padding-top: 24px;">
    <div class="page-header animate-in">
        <div>
            <h1 class="h3 mb-2">
                <i class="bi bi-speedometer2 me-2"></i>Dashboard Loket
            </h1>
            <p class="text-muted mb-0">
                Selamat datang, <strong><?= htmlspecialchars($nama_user) ?></strong> • 
                <i class="bi bi-calendar-check ms-2 me-1"></i><?= date('d F Y') ?>
            </p>
        </div>
        <div>
            <span class="badge bg-success fs-6 px-3 py-2">
                <i class="bi bi-clock me-1"></i><?= date('H:i') ?>
            </span>
        </div>
    </div>

            <!-- QUICK SEARCH PASIEN -->
            <div class="search-card animate-in delay-1">
                <form class="row g-2" method="get" action="index.php">
                    <div class="col-md-9">
                        <input type="text"
                               name="q"
                               class="form-control search-input"
                               placeholder="🔍 Cari pasien berdasarkan No. RM / NIK / Nama / No. HP / Barcode..."
                               value="<?= htmlspecialchars($search_keyword) ?>"
                               autofocus>
                    </div>
                    <div class="col-md-3 d-grid">
                        <button type="submit" class="btn btn-success btn-search">
                            <i class="bi bi-search me-2"></i>Cari
                        </button>
                    </div>
                </form>

                <?php if ($search_error): ?>
                    <div class="alert alert-warning alert-dismissible fade show mt-3 mb-0" role="alert">
                        <i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($search_error) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($search_pasien): ?>
                    <div class="mt-3 pt-3 border-top">
                        <div class="row">
                            <div class="col-md-7 mb-3 mb-md-0">
                                <h6 class="mb-3" style="color: var(--puskesmas-dark);">
                                    <i class="bi bi-person me-2"></i>Data Pasien
                                </h6>
                                <div class="row">
                                    <div class="col-6">
                                        <div class="mb-2">
                                            <small class="text-muted d-block">No. RM</small>
                                            <strong><?= htmlspecialchars($search_pasien['no_rm']) ?></strong>
                                        </div>
                                        <div class="mb-2">
                                            <small class="text-muted d-block">Nama</small>
                                            <?= htmlspecialchars($search_pasien['nama']) ?>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="mb-2">
                                            <small class="text-muted d-block">Tgl. Lahir</small>
                                            <?= $search_pasien['tgl_lahir'] ? date('d/m/Y', strtotime($search_pasien['tgl_lahir'])) : '-' ?>
                                        </div>
                                        <div class="mb-2">
                                            <small class="text-muted d-block">No. HP</small>
                                            <?= htmlspecialchars($search_pasien['no_telp']) ?>
                                        </div>
                                    </div>
                                </div>
                                <?php if (!empty($search_pasien['alamat'])): ?>
                                    <div class="mt-2">
                                        <small class="text-muted d-block">Alamat</small>
                                        <div style="font-size: 0.9rem;">
                                            <?= nl2br(htmlspecialchars(substr($search_pasien['alamat'], 0, 100))) ?>
                                            <?= strlen($search_pasien['alamat']) > 100 ? '...' : '' ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-5">
                                <h6 class="mb-3" style="color: var(--puskesmas-dark);">
                                    <i class="bi bi-clock-history me-2"></i>Kunjungan Terakhir
                                </h6>
                                <?php if ($search_last_visit): ?>
                                    <div class="alert alert-success py-2">
                                        <div class="mb-2">
                                            <small class="text-muted d-block">Tanggal</small>
                                            <strong><?= date('d/m/Y H:i', strtotime($search_last_visit['tgl_kunjungan'])) ?></strong>
                                        </div>
                                        <div>
                                            <small class="text-muted d-block">Poli</small>
                                            <?= htmlspecialchars($search_last_visit['nama_poli']) ?>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-secondary py-2">
                                        <i class="bi bi-info-circle me-2"></i>Belum ada riwayat kunjungan
                                    </div>
                                <?php endif; ?>
                                <div class="d-flex gap-2 mt-3">
                                    <a href="loket.php?keyword=<?= urlencode($search_pasien['no_rm']) ?>" 
                                       class="btn btn-primary flex-fill">
                                        <i class="bi bi-plus-circle me-2"></i>Buat Antrian
                                    </a>
                                    <a href="detail_pasien.php?id=<?= $search_pasien['id'] ?>" 
                                       class="btn btn-outline-secondary">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- STATISTIK -->
            <div class="row g-4 mb-4">
                <div class="col-md-4">
                    <div class="card-stat animate-in delay-1">
                        <div class="stat-label">
                            <i class="bi bi-people"></i> Kunjungan Hari Ini
                        </div>
                        <div class="stat-value"><?= number_format($total_kunjungan) ?></div>
                        <div class="stat-desc">
                            <i class="bi bi-calendar"></i> <?= date('d M Y') ?>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card-stat animate-in delay-2">
                        <div class="stat-label">
                            <i class="bi bi-person-plus"></i> Pasien Baru
                        </div>
                        <div class="stat-value"><?= number_format($total_pasien_baru) ?></div>
                        <div class="stat-desc">
                            <i class="bi bi-file-earmark-plus"></i> Registrasi baru
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card-stat animate-in delay-3">
                        <div class="stat-label">
                            <i class="bi bi-arrow-repeat"></i> Antrian Ulang
                        </div>
                        <div class="stat-value"><?= number_format($total_antrian_ulang) ?></div>
                        <div class="stat-desc">
                            <i class="bi bi-x-circle"></i> Status terlewat
                        </div>
                    </div>
                </div>
            </div>

            <!-- TOMBOL AKSI CEPAT -->
            <div class="d-flex flex-wrap gap-3 mb-4 animate-in delay-2">
                <a href="loket.php?tab=baru" class="quick-btn">
                    <i class="bi bi-person-plus"></i> Pendaftaran Pasien
                </a>
                <a href="loket.php?tab=lama" class="quick-btn" style="background: linear-gradient(135deg, #3b82f6 0%, #1d4ed8 100%);">
                    <i class="bi bi-clipboard-plus"></i> Daftarkan Kunjungan
                </a>
                <a href="cetak_kartu.php" class="quick-btn" style="background: linear-gradient(135deg, #8b5cf6 0%, #7c3aed 100%);">
                    <i class="bi bi-printer"></i> Cetak Kartu
                </a>
            </div><br>

            <!-- CHART & TABEL -->
            <div class="row g-4">
                <!-- GRAFIK 7 HARI -->
                <div class="col-lg-8">
                    <div class="chart-container animate-in delay-3">
                        <h5 class="mb-3" style="color: var(--puskesmas-dark);">
                            <i class="bi bi-graph-up me-2"></i>Kunjungan 7 Hari Terakhir
                        </h5>
                        <canvas id="chart7hari"></canvas>
                    </div>
                </div>

                <!-- ANTRIAN PER POLI -->
                <div class="col-lg-4">
                    <div class="table-card animate-in delay-4">
                        <div class="card-header">
                            <h5><i class="bi bi-hospital me-2"></i>Antrian per Poli</h5>
                        </div>
                        <div class="card-body">
                            <div class="list-group list-group-flush">
                                <?php if (count($antrian_poli) > 0): ?>
                                    <?php foreach ($antrian_poli as $poli): ?>
                                        <div class="list-group-item d-flex justify-content-between align-items-center py-3">
                                            <div>
                                                <div class="fw-medium"><?= htmlspecialchars($poli['nama_poli']) ?></div>
                                            </div>
                                            <span class="badge bg-primary rounded-pill px-3 py-2">
                                                <?= $poli['total'] ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-4">
                                        <i class="bi bi-calendar-x fs-4 text-muted mb-2 d-block"></i>
                                        <p class="text-muted mb-0">Tidak ada antrian hari ini</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div><br><br>
        </div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const canvas = document.getElementById('chart7hari');
    if (!canvas) {
        console.error('Canvas chart7hari tidak ditemukan');
        return;
    }

    const ctx = canvas.getContext('2d');
    const gradient = ctx.createLinearGradient(0, 0, 0, 400);
    gradient.addColorStop(0, 'rgba(5, 150, 105, 0.3)');
    gradient.addColorStop(1, 'rgba(5, 150, 105, 0.05)');

    new Chart(canvas, {
        type: 'line',
        data: {
            labels: <?= json_encode($labels) ?>,
            datasets: [{
                label: 'Jumlah Kunjungan',
                data: <?= json_encode($values) ?>,
                borderColor: '#059669',
                backgroundColor: gradient,
                tension: 0.4,
                borderWidth: 3,
                pointRadius: 5,
                pointBackgroundColor: '#065f46',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            aspectRatio: 2.5,
            plugins: {
                legend: {
                    display: true,
                    position: 'top',
                    labels: {
                        color: '#374151',
                        font: {
                            size: 12,
                            family: "'Segoe UI', system-ui, sans-serif"
                        },
                        padding: 20
                    }
                },
                tooltip: {
                    backgroundColor: 'rgba(0, 0, 0, 0.7)',
                    titleFont: {
                        size: 12
                    },
                    bodyFont: {
                        size: 12
                    },
                    padding: 12,
                    cornerRadius: 8
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    },
                    ticks: {
                        color: '#6b7280',
                        font: {
                            size: 11
                        },
                        padding: 8
                    },
                    title: {
                        display: true,
                        text: 'Jumlah Pasien',
                        color: '#374151',
                        font: {
                            size: 12,
                            weight: '600'
                        }
                    }
                },
                x: {
                    grid: {
                        color: 'rgba(0, 0, 0, 0.02)'
                    },
                    ticks: {
                        color: '#6b7280',
                        font: {
                            size: 11
                        },
                        padding: 8
                    },
                    title: {
                        display: true,
                        text: 'Tanggal',
                        color: '#374151',
                        font: {
                            size: 12,
                            weight: '600'
                        }
                    }
                }
            },
            animation: {
                duration: 1500,
                easing: 'easeOutQuart'
            }
        }
    });

    // Auto refresh data setiap 60 detik (opsional)
    setTimeout(function() {
        window.location.reload();
    }, 60000);

    // Highlight search input on load
    const searchInput = document.querySelector('input[name="q"]');
    if (searchInput && !searchInput.value) {
        searchInput.focus();
    }
});
</script>

</div>

<?php require_once __DIR__ . '/../partials/footer.php'; ?>




