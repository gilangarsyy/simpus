<?php
$detail_kunjungan = $detail_kunjungan ?? $data_kunjungan ?? null;
$poli_id = $poli_id ?? (int)($_SESSION['poli_id'] ?? 0);

$detail_waktu = '-';
if (!empty($detail_kunjungan['tgl_kunjungan'])) {
    $detail_waktu = date('d/m/Y H:i', strtotime($detail_kunjungan['tgl_kunjungan']));
}

$suhu = $detail_kunjungan['suhu'] ?? null;
$td_sistol = $detail_kunjungan['tekanan_sistol'] ?? null;
$td_diastol = $detail_kunjungan['tekanan_diastol'] ?? null;
$nadi = $detail_kunjungan['nadi'] ?? null;
$pernapasan = $detail_kunjungan['pernapasan'] ?? null;
$berat_badan = $detail_kunjungan['berat_badan'] ?? null;
$tinggi_badan = $detail_kunjungan['tinggi_badan'] ?? null;
$spo2 = $detail_kunjungan['spo2'] ?? null;
$status_kehamilan = $detail_kunjungan['status_kehamilan'] ?? null;
$hasil_skrining = $detail_kunjungan['hasil_skrining'] ?? null;
$screened_at = $detail_kunjungan['screened_at'] ?? null;
$poli_tujuan_awal = $detail_kunjungan['poli_tujuan_awal'] ?? '-';
$jenis_kelamin = $detail_kunjungan['jk'] ?? '-';
$tgl_lahir = $detail_kunjungan['tgl_lahir'] ?? null;

if (!function_exists('format_umur_modal')) {
    function format_umur_modal(?string $tgl_lahir): string
    {
        if (!$tgl_lahir || $tgl_lahir === '0000-00-00') {
            return '-';
        }
        try {
            $birth = new DateTime($tgl_lahir);
            $today = new DateTime();
            $diff = $birth->diff($today);
            return $diff->y . ' th';
        } catch (Exception $e) {
            return '-';
        }
    }
}

$kunjungan_id_modal = (int)($detail_kunjungan['kunjungan_id'] ?? ($kunjungan_id_aktif ?? 0));
$is_antrian_aktif = !empty($detail_kunjungan) && $kunjungan_id_modal > 0;
$allow_pemeriksaan_form = ((int)($poli_id ?? 0) > 0);
$pemeriksaan_modal_endpoint = 'save_pemeriksaan_modal.php';

$has_screening = $suhu !== null || $td_sistol !== null || $td_diastol !== null
    || $nadi !== null || $pernapasan !== null || $berat_badan !== null
    || $tinggi_badan !== null || $spo2 !== null || !empty($status_kehamilan);

$screening_items = [
    [
        'label' => 'Suhu',
        'value' => $suhu !== null ? number_format((float)$suhu, 1, ',', '.') . ' C' : '-',
        'icon' => 'fas fa-thermometer-half',
        'color' => '#e74c3c'
    ],
    [
        'label' => 'TD',
        'value' => ($td_sistol !== null && $td_diastol !== null)
            ? (int)$td_sistol . '/' . (int)$td_diastol . ' mmHg'
            : '-',
        'icon' => 'fas fa-heartbeat',
        'color' => '#c0392b'
    ],
    [
        'label' => 'Nadi',
        'value' => $nadi !== null ? (int)$nadi . ' x/mnt' : '-',
        'icon' => 'fas fa-heart',
        'color' => '#e74c3c'
    ],
    [
        'label' => 'BB',
        'value' => $berat_badan !== null ? number_format((float)$berat_badan, 1, ',', '.') . ' kg' : '-',
        'icon' => 'fas fa-weight',
        'color' => '#27ae60'
    ],
    [
        'label' => 'TB',
        'value' => $tinggi_badan !== null ? number_format((float)$tinggi_badan, 1, ',', '.') . ' cm' : '-',
        'icon' => 'fas fa-ruler-vertical',
        'color' => '#27ae60'
    ],
    [
        'label' => 'SpO2',
        'value' => $spo2 !== null ? (int)$spo2 . '%' : '-',
        'icon' => 'fas fa-wind',
        'color' => '#3498db'
    ]
];
$hasil_skrining_label = '-';
if ($hasil_skrining === 'poli') {
    $hasil_skrining_label = 'Diteruskan ke Poli';
} elseif ($hasil_skrining === 'observasi') {
    $hasil_skrining_label = 'Observasi';
} elseif ($hasil_skrining === 'rujukan') {
    $hasil_skrining_label = 'Rujukan';
} elseif ($hasil_skrining === 'pulang') {
    $hasil_skrining_label = 'Pulang';
}

$waktu_skrining_label = '-';
if (!empty($screened_at)) {
    $waktu_skrining_label = date('d/m/Y H:i', strtotime($screened_at));
}
?>

<style>
    .detail-kunjungan-modal .modal-content {
        border-radius: 12px;
        border: none;
        box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        max-height: 85vh;
        overflow: hidden;
        display: flex;
        flex-direction: column;
    }
    
    .detail-kunjungan-modal .modal-dialog {
        max-width: 680px;
        margin: 1.75rem auto;
    }
    
    .modal-header-patient {
        background: linear-gradient(135deg, #27ae60 0%, #2ecc71 100%);
        color: white;
        padding: 16px 20px 12px 20px;
        border-bottom: none;
        position: relative;
    }
    
    .patient-header-content {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        width: 100%;
        padding-top: 8px;
        padding-right: 44px;
    }
    
    .patient-main-info {
        flex: 1;
    }
    
    .patient-name {
        font-size: 1.25rem;
        font-weight: 600;
        margin-bottom: 6px;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .patient-name i {
        font-size: 1.1rem;
    }
    
    .patient-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 6px;
    }
    
    .patient-id {
        font-size: 0.85rem;
        background: rgba(255, 255, 255, 0.2);
        padding: 5px 12px;
        border-radius: 20px;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .queue-number {
        font-size: 0.85rem;
        background: rgba(255, 255, 255, 0.2);
        padding: 5px 12px;
        border-radius: 20px;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .time-display {
        font-size: 0.85rem;
        background: rgba(255, 255, 255, 0.2);
        padding: 5px 12px;
        border-radius: 20px;
        font-weight: 500;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    
    .detail-kunjungan-modal .modal-body {
        padding: 0;
        background: #f8f9fa;
        overflow-y: auto;
        flex: 1 1 auto;
        min-height: 0;
    }
    
    .info-card {
        background: white;
        margin: 10px;
        border-radius: 10px;
        padding: 16px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        border: 1px solid #e9ecef;
    }
    
    .card-title {
        font-size: 0.9rem;
        font-weight: 600;
        color: #2c3e50;
        margin-bottom: 12px;
        padding-bottom: 8px;
        border-bottom: 2px solid #27ae60;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .card-title i {
        color: #27ae60;
    }
    
    .info-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 12px;
    }
    
    .info-item {
        margin-bottom: 8px;
    }
    
    .info-label {
        font-size: 0.75rem;
        color: #7f8c8d;
        font-weight: 500;
        margin-bottom: 4px;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    
    .info-value {
        font-size: 0.9rem;
        color: #2c3e50;
        font-weight: 500;
        padding-left: 22px;
    }
    
    .keluhan-box {
        background: #f8f9fa;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        padding: 12px;
        margin-top: 8px;
    }
    
    .keluhan-text {
        font-size: 0.9rem;
        color: #2c3e50;
        line-height: 1.4;
        font-style: italic;
    }
    
    .screening-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
        margin-top: 8px;
    }
    
    .screening-item {
        background: white;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        padding: 10px;
        text-align: center;
        transition: all 0.2s;
    }
    
    .screening-item:hover {
        border-color: #27ae60;
        transform: translateY(-2px);
    }
    
    .screening-icon {
        font-size: 1.2rem;
        margin-bottom: 6px;
        display: block;
    }
    
    .screening-label {
        font-size: 0.7rem;
        color: #7f8c8d;
        font-weight: 500;
        margin-bottom: 4px;
    }
    
    .screening-value {
        font-size: 0.95rem;
        font-weight: 600;
        color: #2c3e50;
    }
    
    .kehamilan-notice {
        background: #fff8e1;
        border: 1px solid #ffd54f;
        border-radius: 8px;
        padding: 10px;
        margin-top: 12px;
        font-size: 0.85rem;
        color: #f57c00;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    
    .payment-badge {
        background: #e3f2fd;
        color: #1976d2;
        padding: 4px 10px;
        border-radius: 15px;
        font-size: 0.8rem;
        font-weight: 500;
        display: inline-block;
    }
    
    .modal-footer-compact {
        background: #f8f9fa;
        border-top: 1px solid #e9ecef;
        padding: 12px 20px;
        text-align: right;
    }

    .pemeriksaan-toast-container {
        position: fixed;
        top: 24px;
        right: 24px;
        z-index: 2000;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .pemeriksaan-toast {
        background: #0f7a60;
        color: #ffffff;
        padding: 10px 14px;
        border-radius: 8px;
        font-size: 0.9rem;
        box-shadow: 0 8px 16px rgba(0, 0, 0, 0.15);
        max-width: 320px;
    }

    .pemeriksaan-toast.error {
        background: #dc3545;
    }
    
    .btn-close-header {
        position: absolute;
        right: 15px;
        top: 15px;
        z-index: 10;
        background: rgba(255, 255, 255, 0.2);
        border: none;
        border-radius: 50%;
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        opacity: 0.9;
        transition: all 0.2s;
        padding: 0;
        cursor: pointer;
    }
    
    .btn-close-header:hover {
        opacity: 1;
        background: rgba(255, 255, 255, 0.3);
        transform: rotate(90deg);
    }
    
    .btn-close-header .close-x {
        font-size: 1rem;
        font-weight: 700;
        line-height: 1;
    }
    
    .no-data {
        text-align: center;
        padding: 40px 20px;
        color: #95a5a6;
    }
    
    /* Styling untuk badge status */
    .badge-warning {
        background: linear-gradient(135deg, #f39c12 0%, #f1c40f 100%);
        color: white;
    }
    
    .badge-info {
        background: linear-gradient(135deg, #3498db 0%, #2980b9 100%);
        color: white;
    }
    
    .badge-primary {
        background: linear-gradient(135deg, #9b59b6 0%, #8e44ad 100%);
        color: white;
    }
    
    .badge-success {
        background: linear-gradient(135deg, #27ae60 0%, #229954 100%);
        color: white;
    }
    
    .badge-secondary {
        background: linear-gradient(135deg, #95a5a6 0%, #7f8c8d 100%);
        color: white;
    }
    
    @media (max-width: 576px) {
        .detail-kunjungan-modal .modal-dialog {
            margin: 0.5rem;
            max-width: calc(100% - 1rem);
        }
        
        .screening-grid {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .info-grid {
            grid-template-columns: 1fr;
        }
        
        .patient-header-content {
            flex-direction: column;
            gap: 10px;
            padding-right: 0;
        }
    }
</style>

<div class="modal fade detail-kunjungan-modal" id="detailKunjunganModal" tabindex="-1" aria-labelledby="detailKunjunganLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <!-- Header dengan info utama pasien -->
            <div class="modal-header-patient">
                <button type="button" class="btn-close-header" data-bs-dismiss="modal" aria-label="Close">
                    <span class="close-x" aria-hidden="true">X</span>
                </button>
                
                <div class="patient-header-content">
                    <div class="patient-main-info">
                        <div class="patient-name">
                            <i class="fas fa-user-circle"></i>
                            <?= htmlspecialchars($detail_kunjungan['nama_pasien'] ?? 'N/A') ?>
                        </div>
                        <div class="patient-meta">
                            <div class="patient-id">
                                <i class="fas fa-id-card"></i> RM: <?= htmlspecialchars($detail_kunjungan['no_rm'] ?? '-') ?>
                            </div>
                            <div class="queue-number">
                                <i class="fas fa-ticket-alt"></i> Antrian: <?= htmlspecialchars($detail_kunjungan['nomor_antrian'] ?? '-') ?>
                            </div>
                            <div class="time-display">
                                <i class="far fa-clock"></i>
                                <?= htmlspecialchars($detail_waktu) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Body dengan informasi lengkap -->
            <div class="modal-body">
                <?php if (!empty($detail_kunjungan)): ?>
                    <!-- Info Kunjungan -->
                    <div class="info-card">
                        <div class="card-title">
                            <i class="fas fa-hospital"></i> Informasi Kunjungan
                        </div>
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-clinic-medical"></i> Poli
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars($detail_kunjungan['nama_poli'] ?? '-') ?>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-money-check-alt"></i> Pembayaran
                                </div>
                                <div class="info-value">
                                    <span class="payment-badge">
                                        <?= htmlspecialchars($detail_kunjungan['jenis_pembayaran'] ?? '-') ?>
                                    </span>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-id-card"></i> No. RM
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars($detail_kunjungan['no_rm'] ?? '-') ?>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-user"></i> Jenis Kelamin
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars($jenis_kelamin) ?>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-user-clock"></i> Umur
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars(format_umur_modal($tgl_lahir)) ?>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-map-signs"></i> Poli Tujuan Awal
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars($poli_tujuan_awal) ?>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="far fa-clock"></i> Waktu Pendaftaran
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars($detail_waktu) ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Ringkasan Skrining Perawat -->
                    <div class="info-card">
                        <div class="card-title">
                            <i class="fas fa-clipboard-check"></i> Skrining Perawat
                        </div>
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="far fa-clock"></i> Waktu Skrining
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars($waktu_skrining_label) ?>
                                </div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">
                                    <i class="fas fa-notes-medical"></i> Hasil Skrining
                                </div>
                                <div class="info-value">
                                    <?= htmlspecialchars($hasil_skrining_label) ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Keluhan -->
                    <div class="info-card">
                        <div class="card-title">
                            <i class="fas fa-comment-medical"></i> Keluhan Utama
                        </div>
                        <div class="keluhan-box">
                            <div class="keluhan-text">
                                <?= htmlspecialchars($detail_kunjungan['keluhan'] ?? 'Tidak ada keluhan yang dicatat') ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Vital Sign -->
                    <div class="info-card">
                        <div class="card-title">
                            <i class="fas fa-heartbeat"></i> Vital Sign
                        </div>
                        <?php if ($has_screening): ?>
                            <div class="screening-grid">
                                <?php foreach ($screening_items as $item): ?>
                                    <div class="screening-item">
                                        <i class="<?= $item['icon'] ?> screening-icon" style="color: <?= $item['color'] ?>"></i>
                                        <div class="screening-label"><?= $item['label'] ?></div>
                                        <div class="screening-value"><?= $item['value'] ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if (!empty($status_kehamilan)): ?>
                                <div class="kehamilan-notice">
                                    <i class="fas fa-baby" style="color: #f57c00"></i>
                                    <span><strong>Status Kehamilan:</strong> <?= htmlspecialchars($status_kehamilan) ?></span>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="text-center py-3" style="color: #95a5a6; font-size: 0.9rem;">
                                <i class="fas fa-clipboard-list fa-2x mb-2"></i>
                                <div>Belum ada data pemeriksaan</div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($allow_pemeriksaan_form): ?>
                        <!-- Pemeriksaan Poli -->
                        <div class="info-card">
                            <div class="card-title">
                                <i class="fas fa-stethoscope"></i> Pemeriksaan Poli
                            </div>
                            <?php if ($is_antrian_aktif): ?>
                                <div id="pemeriksaanModalAlert" class="alert d-none" role="alert"></div>
                                <form id="pemeriksaanModalForm" class="row g-3" data-endpoint="<?= htmlspecialchars($pemeriksaan_modal_endpoint) ?>">
                                    <input type="hidden" name="kunjungan_id" value="<?= (int)$kunjungan_id_modal ?>">
                                    <div class="col-12">
                                        <label class="form-label fw-semibold">Hasil Pemeriksaan</label>
                                        <textarea name="hasil_pemeriksaan" class="form-control" rows="2" placeholder="Tulis hasil pemeriksaan"></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label fw-semibold">Diagnosa</label>
                                        <textarea name="diagnosa" class="form-control" rows="2" placeholder="Tulis diagnosa"></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label fw-semibold">Tindakan</label>
                                        <textarea name="tindakan" class="form-control" rows="2" placeholder="Tulis tindakan"></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label fw-semibold">Resep</label>
                                        <textarea name="resep" class="form-control" rows="2" placeholder="Tulis resep"></textarea>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label fw-semibold">Rujukan</label>
                                        <textarea name="rujukan" class="form-control" rows="2" placeholder="Tulis rujukan (jika ada)"></textarea>
                                    </div>
                                    <div class="col-12 d-flex justify-content-between align-items-center">
                                        <button type="button"
                                                id="pemeriksaanModalPrint"
                                                class="btn btn-outline-success btn-sm"
                                                data-nama="<?= htmlspecialchars($detail_kunjungan['nama_pasien'] ?? '-') ?>"
                                                data-rm="<?= htmlspecialchars($detail_kunjungan['no_rm'] ?? '-') ?>"
                                                data-antrian="<?= htmlspecialchars($detail_kunjungan['nomor_antrian'] ?? '-') ?>"
                                                data-poli="<?= htmlspecialchars($detail_kunjungan['nama_poli'] ?? '-') ?>"
                                                data-tanggal="<?= htmlspecialchars($detail_waktu) ?>">
                                            <i class="fas fa-print me-1"></i> Cetak Resep
                                        </button>
                                        <button type="submit" id="pemeriksaanModalSubmit" class="btn btn-primary btn-sm">
                                            <i class="fas fa-save me-1"></i> Simpan Pemeriksaan
                                        </button>
                                    </div>
                                </form>
                            <?php else: ?>
                                <div class="text-muted small">
                                    Pemeriksaan hanya bisa diisi untuk antrian aktif.
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="no-data">
                        <i class="fas fa-folder-open fa-3x mb-3"></i>
                        <h6 style="color: #7f8c8d;">Data Tidak Tersedia</h6>
                        <p style="font-size: 0.9rem;">Tidak ada data kunjungan yang aktif</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Footer -->
            <div class="modal-footer-compact">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Tutup
                </button>
            </div>
        </div>
    </div>
</div>

<div id="pemeriksaanToastContainer" class="pemeriksaan-toast-container"></div>

<script>
// Animasi untuk modal
document.addEventListener('DOMContentLoaded', function() {
    var detailModal = document.getElementById('detailKunjunganModal');
    if (detailModal) {
        detailModal.addEventListener('show.bs.modal', function() {
            this.querySelector('.modal-content').style.transform = 'scale(0.95)';
            this.querySelector('.modal-content').style.opacity = '0';
        });
        
        detailModal.addEventListener('shown.bs.modal', function() {
            var content = this.querySelector('.modal-content');
            content.style.transition = 'all 0.3s ease';
            content.style.transform = 'scale(1)';
            content.style.opacity = '1';
        });
    }

    var pemeriksaanForm = document.getElementById('pemeriksaanModalForm');
    var printButton = document.getElementById('pemeriksaanModalPrint');
    var toastContainer = document.getElementById('pemeriksaanToastContainer');

    var escapeHtml = function(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    };

    var showToast = function(type, message) {
        if (!toastContainer) {
            return;
        }
        var toast = document.createElement('div');
        toast.className = 'pemeriksaan-toast' + (type === 'error' ? ' error' : '');
        toast.textContent = message;
        toastContainer.appendChild(toast);

        setTimeout(function() {
            toast.style.opacity = '0';
            toast.style.transform = 'translateY(-6px)';
            toast.style.transition = 'all 0.2s ease';
            setTimeout(function() {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 200);
        }, 2500);
    };

    var buildThermalHtml = function(data) {
        return `
            <!DOCTYPE html>
            <html lang="id">
            <head>
                <meta charset="utf-8">
                <meta name="viewport" content="width=device-width, initial-scale=1">
                <title>Cetak Resep</title>
                <style>
                    :root {
                        --text: #111827;
                        --muted: #6b7280;
                        --border: #e5e7eb;
                    }

                    * { box-sizing: border-box; }
                    body {
                        margin: 0;
                        padding: 16px;
                        font-family: "Courier New", Courier, monospace;
                        color: var(--text);
                        background: #ffffff;
                    }
                    .receipt {
                        width: 80mm;
                        max-width: 100%;
                        margin: 0 auto;
                        background: #ffffff;
                        border: 1px solid var(--border);
                        border-radius: 10px;
                        padding: 12px 12px 16px;
                    }
                    .receipt-header {
                        text-align: center;
                        margin-bottom: 10px;
                    }
                    .receipt-header h1 {
                        font-size: 14px;
                        margin: 0 0 4px;
                        letter-spacing: 0.4px;
                    }
                    .receipt-header .sub {
                        font-size: 11px;
                        color: var(--muted);
                    }
                    .divider {
                        border-top: 1px dashed var(--border);
                        margin: 10px 0;
                    }
                    .row {
                        display: flex;
                        justify-content: space-between;
                        gap: 10px;
                        font-size: 11px;
                        margin-bottom: 6px;
                    }
                    .label { color: var(--muted); }
                    .value { text-align: right; }
                    .section-title {
                        font-size: 12px;
                        font-weight: bold;
                        margin: 8px 0 6px;
                    }
                    .prewrap {
                        white-space: pre-wrap;
                        font-size: 12px;
                        line-height: 1.4;
                    }
                    @media print {
                        body { padding: 0; }
                        .receipt { width: 80mm; border: none; border-radius: 0; padding: 0; }
                        @page { size: 80mm auto; margin: 6mm; }
                    }
                </style>
            </head>
            <body>
                <div class="receipt">
                    <div class="receipt-header">
                        <h1>RESEP DOKTER</h1>
                        <div class="sub">Puskesmas - ${escapeHtml(data.poli)}</div>
                    </div>
                    <div class="divider"></div>
                    <div class="row">
                        <div class="label">Nama</div>
                        <div class="value">${escapeHtml(data.nama)}</div>
                    </div>
                    <div class="row">
                        <div class="label">No RM</div>
                        <div class="value">${escapeHtml(data.rm)}</div>
                    </div>
                    <div class="row">
                        <div class="label">Antrian</div>
                        <div class="value">${escapeHtml(data.antrian)}</div>
                    </div>
                    <div class="row">
                        <div class="label">Poli</div>
                        <div class="value">${escapeHtml(data.poli)}</div>
                    </div>
                    <div class="row">
                        <div class="label">Tanggal</div>
                        <div class="value">${escapeHtml(data.tanggal)}</div>
                    </div>
                    <div class="divider"></div>
                    <div class="section-title">Resep</div>
                    <div class="prewrap">${escapeHtml(data.resep || 'Tidak ada resep.')}</div>
                </div>
            </body>
            </html>
        `;
    };

    var openThermalPrint = function(data) {
        var printWindow = window.open('', '_blank', 'width=380,height=600');
        if (!printWindow) {
            alert('Popup diblokir. Izinkan popup untuk mencetak.');
            return;
        }
        printWindow.document.open();
        printWindow.document.write(buildThermalHtml(data));
        printWindow.document.close();
        setTimeout(function() {
            printWindow.focus();
            printWindow.print();
        }, 400);
    };

    if (pemeriksaanForm) {
        var alertBox = document.getElementById('pemeriksaanModalAlert');
        var submitBtn = document.getElementById('pemeriksaanModalSubmit');
        var defaultBtnText = submitBtn ? submitBtn.innerHTML : '';

        var cleanupModalBackdrop = function() {
            document.body.classList.remove('modal-open');
            var backdrops = document.querySelectorAll('.modal-backdrop');
            backdrops.forEach(function(backdrop) {
                backdrop.parentNode.removeChild(backdrop);
            });
        };

        var showAlert = function(type, message) {
            if (!alertBox) {
                return;
            }
            alertBox.className = 'alert alert-' + type;
            alertBox.textContent = message;
            alertBox.classList.remove('d-none');
        };

        pemeriksaanForm.addEventListener('submit', function(event) {
            event.preventDefault();

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = 'Menyimpan...';
            }

            var endpoint = pemeriksaanForm.getAttribute('data-endpoint') || 'save_pemeriksaan_modal.php';
            fetch(endpoint, {
                method: 'POST',
                body: new FormData(pemeriksaanForm),
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            })
                .then(function(response) { return response.json(); })
                .then(function(payload) {
                    if (payload && payload.success) {
                        showAlert('success', payload.message || 'Pemeriksaan tersimpan.');
                        showToast('success', payload.message || 'Pemeriksaan tersimpan.');
                        if (detailModal) {
                            var modalInstance = bootstrap.Modal.getInstance(detailModal);
                            if (!modalInstance) {
                                modalInstance = new bootstrap.Modal(detailModal);
                            }
                            detailModal.addEventListener('hidden.bs.modal', cleanupModalBackdrop, { once: true });
                            setTimeout(function() {
                                modalInstance.hide();
                            }, 400);
                        }
                    } else {
                        showAlert('danger', (payload && payload.message) ? payload.message : 'Gagal menyimpan pemeriksaan.');
                        showToast('error', (payload && payload.message) ? payload.message : 'Gagal menyimpan pemeriksaan.');
                    }
                })
                .catch(function() {
                    showAlert('danger', 'Terjadi kesalahan saat menyimpan pemeriksaan.');
                    showToast('error', 'Terjadi kesalahan saat menyimpan pemeriksaan.');
                })
                .finally(function() {
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = defaultBtnText;
                    }
                });
        });
    }

    if (printButton) {
        printButton.addEventListener('click', function() {
            var resepInput = document.querySelector('#pemeriksaanModalForm textarea[name="resep"]');
            var resepValue = resepInput ? resepInput.value.trim() : '';
            openThermalPrint({
                nama: this.getAttribute('data-nama'),
                rm: this.getAttribute('data-rm'),
                antrian: this.getAttribute('data-antrian'),
                poli: this.getAttribute('data-poli'),
                tanggal: this.getAttribute('data-tanggal'),
                resep: resepValue
            });
        });
    }
});
</script>





