<?php
$nama_user = $nama_user ?? 'Petugas Poli';
$use_poli_flow = $use_poli_flow ?? false;
$selesai_action_name = $selesai_action_name ?? 'selesai';
$panggil_disabled = $panggil_disabled ?? 'disabled';
$mulai_disabled = $mulai_disabled ?? 'disabled';
$tunda_disabled = $tunda_disabled ?? 'disabled';
$selesai_disabled = $selesai_disabled ?? 'disabled';
$aksi_disabled = $aksi_disabled ?? 'disabled';
?>

<style>
:root {
    --puskesmas-green: #059669;
    --puskesmas-dark: #065f46;
    --gray-50: #f9fafb;
    --gray-200: #e5e7eb;
    --gray-500: #6b7280;
    --gray-600: #4b5563;
    --gray-700: #374151;
}

.card-stat {
    background: white;
    border-left: 6px solid var(--puskesmas-green);
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    height: 100%;
    position: relative;
    overflow: hidden;
}

.card-stat::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 80px;
    height: 80px;
    background: linear-gradient(135deg, rgba(5, 150, 105, 0.1) 0%, transparent 70%);
    border-radius: 0 0 0 100%;
}

.stat-label { 
    font-size: 0.9rem; 
    color: var(--gray-600); 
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
    color: var(--gray-500);
    display: flex;
    align-items: center;
    gap: 4px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 32px;
    margin-top: 30px;
    padding-bottom: 16px;
    border-bottom: 1px solid var(--gray-200);
}

.page-header h1 {
    font-size: 1.75rem;
    font-weight: 700;
    margin-bottom: 4px;
}

.page-header p {
    margin: 0;
    color: var(--gray-600);
    font-size: 0.95rem;
}
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <div class="page-header">
                <div>
                    <h1 class="h3 mb-2">
                        <i class="bi bi-heart-pulse me-2"></i>Layanan <?= htmlspecialchars($poli_name) ?>
                    </h1>
                    <p class="text-muted mb-0">
                        Selamat datang, <strong><?= htmlspecialchars($nama_user) ?></strong> &middot;
                        <i class="bi bi-calendar-check ms-2 me-1"></i><?= date('d F Y') ?>
                    </p>
                </div>
                <div>
                    <span class="badge bg-success fs-6 px-3 py-2">
                        <i class="bi bi-clock me-1"></i><?= date('H:i') ?>
                    </span>
                </div>
            </div>

            <div class="card shadow-sm border-0 mb-3">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="mb-0 fw-bold">
                            <i class="bi bi-activity me-2"></i>Status Poli
                        </h6>
                        <span class="badge <?= $status_poli_badge ?>">
                            <?= strtoupper(str_replace('_', ' ', $status_layanan)) ?>
                        </span>
                    </div>
                    <div class="text-muted small mb-3">
                        Status ini dipakai di loket.
                    </div>
                    <form method="post" class="d-flex flex-wrap gap-2">
                        <button name="set_status" value="aktif" class="btn btn-success btn-sm" <?= $disable_status_aktif ?>>
                            <i class="bi bi-check-circle me-1"></i>Aktif
                        </button>
                        <button name="set_status" value="belum_hadir" class="btn btn-warning btn-sm" <?= $disable_status_belum ?>>
                            <i class="bi bi-clock me-1"></i>Belum Hadir
                        </button>
                        <button name="set_status" value="tutup" class="btn btn-danger btn-sm" <?= $disable_status_tutup ?>>
                            <i class="bi bi-x-circle me-1"></i>Tutup
                        </button>
                    </form>
                </div>
            </div>

            <div class="row mb-4">
                <div class="col-lg-8 mb-3">
                    <div class="card shadow-sm border-0">
                        <div class="card-body p-4 text-center">
                            <div class="mb-2 text-muted fw-semibold">
                                ANTRIAN AKTIF
                            </div>

                            <div style="font-size:64px; font-weight:800; color:#059669;">
                                <?= htmlspecialchars($aktif_nomor) ?>
                            </div>

                            <div class="mt-2 mb-3 fs-5">
                                <strong><?= htmlspecialchars($aktif_nama) ?></strong>
                            </div>

                            <span class="badge <?= $aktif_badge ?> mb-4">
                                <?= htmlspecialchars($aktif_label) ?>
                            </span>

                            <div class="d-flex justify-content-center gap-3 mt-4 flex-wrap">
                                <?php if ($use_poli_flow): ?>
                                    <?php if ($antrian_status === 'periksa'): ?>
                                        <button class="btn btn-outline-primary px-4" type="button" data-bs-toggle="modal" data-bs-target="#detailKunjunganModal" <?= $aksi_disabled ?>>
                                            <i class="bi bi-clipboard2-pulse"></i> Periksa
                                        </button>
                                        <form method="post" class="m-0">
                                            <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                            <button class="btn btn-success px-4" type="submit" name="<?= htmlspecialchars($selesai_action_name) ?>" <?= $selesai_disabled ?>>
                                                <i class="bi bi-check-circle"></i> Selesai
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="post" class="m-0">
                                            <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                            <button class="btn btn-primary px-4" type="submit" name="panggil" <?= $panggil_disabled ?>>
                                                <i class="bi bi-megaphone"></i> Panggil
                                            </button>
                                        </form>

                                        <button class="btn btn-outline-primary px-4" type="button" data-bs-toggle="modal" data-bs-target="#detailKunjunganModal" <?= $aksi_disabled ?>>
                                            <i class="bi bi-clipboard2-pulse"></i> Periksa
                                        </button>

                                        <form method="post" class="m-0">
                                            <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                            <button class="btn btn-success px-4" type="submit" name="mulai_periksa" <?= $mulai_disabled ?>>
                                                <i class="bi bi-play-fill"></i> Mulai Periksa
                                            </button>
                                        </form>

                                        <form method="post" class="m-0">
                                            <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                            <button class="btn btn-secondary px-4" type="submit" name="tunda" <?= $tunda_disabled ?>>
                                                <i class="bi bi-pause-circle"></i> Tunda
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <form method="post" class="m-0">
                                        <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                        <button class="btn btn-primary px-4" type="submit" name="panggil" <?= $panggil_disabled ?>>
                                            <i class="bi bi-megaphone"></i> Panggil
                                        </button>
                                    </form>

                                    <button class="btn btn-outline-primary px-4" type="button" data-bs-toggle="modal" data-bs-target="#detailKunjunganModal" <?= $aksi_disabled ?>>
                                        <i class="bi bi-clipboard2-pulse"></i> Periksa
                                    </button>

                                    <form method="post" class="m-0">
                                        <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                        <button class="btn btn-secondary px-4" type="submit" name="tunda" <?= $tunda_disabled ?>>
                                            <i class="bi bi-pause-circle"></i> Tunda
                                        </button>
                                    </form>

                                    <form method="post" class="m-0">
                                        <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                        <button class="btn btn-success px-4" type="submit" name="<?= htmlspecialchars($selesai_action_name) ?>" <?= $selesai_disabled ?>>
                                            <i class="bi bi-check-circle"></i> Selesai
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-4 mb-3">
                    <div class="card shadow-sm border-0 h-100">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <h6 class="mb-0 fw-bold">
                                    <i class="bi bi-list-ul me-2"></i>Antrian Menunggu
                                </h6>
                                <span class="badge bg-secondary"><?= number_format($jumlah_menunggu) ?></span>
                            </div>

                            <ul class="list-group list-group-flush">
                                <?php if (count($antrian_menunggu) > 0): ?>
                                    <?php foreach ($antrian_menunggu as $antri): ?>
                                        <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                            <div>
                                                <strong><?= htmlspecialchars($antri['nomor_antrian']) ?></strong><br>
                                                <small class="text-muted"><?= htmlspecialchars($antri['nama_pasien']) ?></small>
                                            </div>
                                            <span class="badge bg-warning text-dark">Menunggu</span>
                                        </li>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <li class="list-group-item text-center text-muted px-0">
                                        Tidak ada antrian menunggu.
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

