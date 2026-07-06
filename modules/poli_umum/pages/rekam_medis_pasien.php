<?php
session_start();

$ROOT = dirname(__DIR__, 3);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(3);

$poli_id = (int)($_SESSION['poli_id'] ?? 0);
if ($poli_id !== 1) {
    echo "<div class='container text-center mt-5'><h5 class='text-danger'>Akses ditolak: Bukan Poli Umum</h5></div>";
    exit;
}

$pasien_id = (int)($_GET['id'] ?? 0);
if (!$pasien_id) {
    echo "<div class='container text-center mt-5'><h5 class='text-danger'>Pasien tidak valid.</h5></div>";
    exit;
}

$rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';

if (!function_exists('format_umur_poli')) {
    function format_umur_poli(?string $tgl_lahir): string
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

if (!function_exists('table_exists_poli')) {
    function table_exists_poli(mysqli $koneksi, string $table): bool
    {
        $stmt = mysqli_prepare(
            $koneksi,
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
        );
        if (!$stmt) {
            return false;
        }
        mysqli_stmt_bind_param($stmt, 's', $table);
        mysqli_stmt_execute($stmt);
        $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
        mysqli_stmt_close($stmt);
        return $exists;
    }
}

$pasien = null;
$stmt = mysqli_prepare($koneksi, "
    SELECT id, nama, no_rm, tgl_lahir, jk
    FROM pasien
    WHERE id = ?
    LIMIT 1
");
mysqli_stmt_bind_param($stmt, "i", $pasien_id);
mysqli_stmt_execute($stmt);
$pasien = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$pasien) {
    echo "<div class='container text-center mt-5'><h5 class='text-danger'>Pasien tidak ditemukan.</h5></div>";
    exit;
}

$kunjungan_list = [];
$stmt = mysqli_prepare($koneksi, "
    SELECT
        k.id AS kunjungan_id,
        k.tgl_kunjungan,
        k.keluhan,
        k.jenis_pembayaran,
        k.hasil_skrining,
        k.suhu,
        k.tekanan_sistol,
        k.tekanan_diastol,
        k.nadi,
        k.pernapasan,
        k.berat_badan,
        k.tinggi_badan,
        k.spo2,
        k.status_kehamilan,
        pol.nama_poli,
        rm.id AS rekam_id,
        rm.hasil_pemeriksaan,
        rm.diagnosa,
        rm.tindakan,
        rm.resep,
        rm.rujukan,
        rm.created_at,
        rm.updated_at
    FROM kunjungan k
    JOIN poli pol ON pol.id = k.poli_id
    LEFT JOIN $rekam_table rm ON rm.kunjungan_id = k.id AND rm.poli_id = k.poli_id
    WHERE k.pasien_id = ?
      AND k.poli_id = ?
    ORDER BY k.tgl_kunjungan DESC, k.id DESC
");
mysqli_stmt_bind_param($stmt, "ii", $pasien_id, $poli_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $kunjungan_list[] = $row;
}
mysqli_stmt_close($stmt);

$resep_map = [];
if (
    $kunjungan_list
    && table_exists_poli($koneksi, 'resep_poli')
    && table_exists_poli($koneksi, 'resep_poli_item')
    && table_exists_poli($koneksi, 'obat')
) {
    $kunjungan_ids = array_map(
        static function ($row) {
            return (int)$row['kunjungan_id'];
        },
        $kunjungan_list
    );
    $kunjungan_ids = array_filter(array_unique($kunjungan_ids));
    if ($kunjungan_ids) {
        $id_list = implode(',', $kunjungan_ids);
        $sql = "
            SELECT rp.kunjungan_id, rp.catatan,
                   rpi.qty, rpi.aturan_pakai, rpi.is_luar, rpi.is_luar,
                   o.nama_obat, o.satuan
            FROM resep_poli rp
            LEFT JOIN resep_poli_item rpi ON rpi.resep_poli_id = rp.id
            LEFT JOIN obat o ON o.id_obat = rpi.obat_id
            WHERE rp.kunjungan_id IN ($id_list)
            ORDER BY rp.kunjungan_id DESC, rpi.id ASC
        ";
        $result = mysqli_query($koneksi, $sql);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $kid = (int)$row['kunjungan_id'];
                if (!isset($resep_map[$kid])) {
                    $resep_map[$kid] = [
                        'catatan' => $row['catatan'] ?? '',
                        'items' => []
                    ];
                }
                if (!empty($row['nama_obat'])) {
                    $resep_map[$kid]['items'][] = [
                        'nama_obat' => $row['nama_obat'],
                        'satuan' => $row['satuan'] ?? '',
                        'qty' => $row['qty'] ?? '',
                        'aturan_pakai' => $row['aturan_pakai'] ?? '',
                        'is_luar' => (int)($row['is_luar'] ?? 0),
                        'is_luar' => (int)($row['is_luar'] ?? 0)
                    ];
                }
            }
        }
    }
}

$page_title = "Rekam Medis Pasien";
$active_menu = "riwayat_pemeriksaan";

require_once $ROOT . '/partials/header_poli.php';
?>

<style>
:root {
    --puskesmas-green: #059669;
    --puskesmas-dark: #065f46;
    --gray-50: #f9fafb;
    --gray-200: #e5e7eb;
    --gray-500: #6b7280;
    --gray-700: #374151;
}

.page-transition {
    opacity: 0;
    transform: translateY(10px);
    transition: opacity 0.3s ease, transform 0.3s ease;
}

.page-transition.page-transition-active {
    opacity: 1;
    transform: translateY(0);
}

.rekam-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 1px solid #e5e7eb;
}

.rekam-header h1 {
    font-size: 1.3rem;
    font-weight: 700;
    margin-bottom: 4px;
}

.rekam-subtitle {
    color: var(--gray-500);
    font-size: 0.95rem;
}

.info-card {
    background: #ffffff;
    border-radius: 12px;
    padding: 18px;
    border: 1px solid var(--gray-200);
    box-shadow: 0 4px 14px rgba(0, 0, 0, 0.06);
}

.patient-card {
    padding: 16px 18px;
    border-left: 6px solid var(--puskesmas-green);
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
}

.patient-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-bottom: 10px;
}

.patient-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.patient-avatar {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(5, 150, 105, 0.12);
    color: var(--puskesmas-green);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
}

.patient-name {
    font-size: 1.1rem;
    font-weight: 700;
    color: var(--gray-700);
    margin: 0;
}

.patient-subtitle {
    color: var(--gray-500);
    font-size: 0.85rem;
}

.patient-badges {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.badge-chip {
    background: #e8f5f1;
    color: #0f766e;
    border-radius: 999px;
    padding: 6px 12px;
    font-size: 0.75rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}

.info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.patient-card .info-grid {
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}

.info-item label {
    font-size: 0.75rem;
    color: var(--gray-500);
    display: block;
    margin-bottom: 2px;
}

.info-item span {
    font-weight: 600;
    color: var(--gray-700);
}

.table-container {
    background: #ffffff;
    border-radius: 12px;
    border: 1px solid var(--gray-200);
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    overflow: hidden;
}

.table-scroll {
    max-height: 520px;
    overflow: auto;
}

.table {
    table-layout: fixed;
    width: 100%;
}

.table thead th {
    background: var(--gray-50);
    color: var(--gray-700);
    font-weight: 600;
    font-size: 0.85rem;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    padding: 14px 16px;
    border-bottom: 1px solid var(--gray-200);
    white-space: nowrap;
    position: sticky;
    top: 0;
    z-index: 2;
}

.table tbody td {
    padding: 14px 16px;
    vertical-align: middle;
    border-bottom: 1px solid #f3f4f6;
    color: var(--gray-700);
}

.table thead th,
.table tbody td {
    text-align: center;
}

.rekam-col-date { width: 140px; }
.rekam-col-poli { width: 120px; }
.rekam-col-keluhan { width: 220px; }
.rekam-col-skrining { width: 160px; }
.rekam-col-diagnosa { width: auto; }

.text-truncate-line {
    display: block;
    max-width: 100%;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.rekam-row {
    cursor: pointer;
}

.rekam-row:hover {
    background: #f9fafb;
}

.badge-status {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 0.75rem;
    font-weight: 600;
    background: #e0f2f1;
    color: #0f766e;
}

.detail-modal .modal-content {
    border-radius: 12px;
    border: none;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.18);
    overflow: hidden;
    max-height: 85vh;
}

.detail-modal .modal-header {
    background: linear-gradient(135deg, #0f766e 0%, #10b981 100%);
    color: #ffffff;
    border-bottom: none;
    padding: 16px 20px;
}

.detail-modal .modal-title {
    font-weight: 700;
}

.detail-modal .btn-close {
    filter: invert(1);
    opacity: 0.8;
}

.detail-modal .btn-close:hover {
    opacity: 1;
}

.detail-modal .modal-body {
    padding: 18px 20px 20px;
    background: #f8fafc;
    overflow-y: auto;
}

.detail-section {
    margin-bottom: 16px;
}

.detail-section h6 {
    font-weight: 700;
    color: var(--gray-700);
    margin-bottom: 8px;
    font-size: 0.95rem;
}

.detail-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.detail-item {
    background: #ffffff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: 0.9rem;
}

.detail-item strong {
    display: block;
    color: var(--gray-700);
    margin-bottom: 4px;
}

.detail-modal .detail-section .detail-item {
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
}

.detail-modal .badge-status {
    background: rgba(15, 118, 110, 0.12);
    color: #0f766e;
}

.modal-backdrop {
    backdrop-filter: blur(10px) !important;
    -webkit-backdrop-filter: blur(10px) !important;
    background: rgba(15, 23, 42, 0.65) !important;
    opacity: 1 !important;
}

@media (max-width: 768px) {
    .info-grid,
    .detail-grid {
        grid-template-columns: 1fr;
    }
    .patient-card .info-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .patient-header {
        flex-direction: column;
        align-items: flex-start;
    }
    .rekam-header {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (prefers-reduced-motion: reduce) {
    .page-transition {
        transition: none;
    }
}
</style>

            <div class="rekam-header">
                <div>
                    <h1>Rekam Medis Pasien</h1>
                    <div class="rekam-subtitle">
                        Riwayat kunjungan pasien untuk Poli Umum
                    </div>
                </div>
                <a class="btn btn-outline-secondary" href="riwayat_pemeriksaan.php">
                    <i class="bi bi-arrow-left"></i> Kembali
                </a>
            </div>

            <div class="info-card patient-card">
                <div class="patient-header">
                    <div class="patient-title">
                        <div class="patient-avatar">
                            <i class="bi bi-person"></i>
                        </div>
                        <div>
                            <div class="patient-name"><?= htmlspecialchars($pasien['nama'] ?? '-') ?></div>
                            <div class="patient-subtitle">Profil pasien Poli Umum</div>
                        </div>
                    </div>
                    <div class="patient-badges">
                        <span class="badge-chip">
                            <i class="bi bi-id-card"></i> RM: <?= htmlspecialchars($pasien['no_rm'] ?? '-') ?>
                        </span>
                        <span class="badge-chip">
                            <i class="bi bi-journal-text"></i> Kunjungan: <?= count($kunjungan_list) ?>
                        </span>
                    </div>
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <label>Umur</label>
                        <span><?= htmlspecialchars(format_umur_poli($pasien['tgl_lahir'] ?? null)) ?></span>
                    </div>
                    <div class="info-item">
                        <label>Jenis Kelamin</label>
                        <span><?= htmlspecialchars($pasien['jk'] ?? '-') ?></span>
                    </div>
                    <div class="info-item">
                        <label>Total Kunjungan</label>
                        <span><?= count($kunjungan_list) ?></span>
                    </div>
                    <div class="info-item">
                        <label>Status Poli</label>
                        <span>Poli Umum</span>
                    </div>
                </div>
            </div>

            <div class="table-container mt-3">
                <div class="table-scroll">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th class="rekam-col-date">Tanggal</th>
                                <th class="rekam-col-poli">Poli</th>
                                <th class="rekam-col-keluhan">Keluhan</th>
                                <th class="rekam-col-skrining">Hasil Skrining</th>
                                <th class="rekam-col-diagnosa">Diagnosa</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($kunjungan_list)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        Belum ada riwayat kunjungan untuk pasien ini.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($kunjungan_list as $kunjungan): ?>
                                    <?php
                                    $kunjungan_waktu = $kunjungan['tgl_kunjungan'] ? date('d/m/Y H:i', strtotime($kunjungan['tgl_kunjungan'])) : '-';
                                    $hasil_skrining = $kunjungan['hasil_skrining'] ?? '';
                                    $hasil_label = '-';
                                    if ($hasil_skrining === 'poli') {
                                        $hasil_label = 'Diteruskan ke Poli';
                                    } elseif ($hasil_skrining === 'observasi') {
                                        $hasil_label = 'Observasi';
                                    } elseif ($hasil_skrining === 'rujukan') {
                                        $hasil_label = 'Rujukan';
                                    } elseif ($hasil_skrining === 'pulang') {
                                        $hasil_label = 'Pulang';
                                    }
                                    $diagnosa_text = trim((string)($kunjungan['diagnosa'] ?? ''));
                                    $diagnosa_short = $diagnosa_text !== ''
                                        ? substr($diagnosa_text, 0, 80) . (strlen($diagnosa_text) > 80 ? '...' : '')
                                        : '-';
                                    $resep_structured = '';
                                    $resep_detail = $resep_map[(int)$kunjungan['kunjungan_id']] ?? null;
                                    if ($resep_detail && !empty($resep_detail['items'])) {
                                        $lines = [];
                                        foreach ($resep_detail['items'] as $item) {
                                            $line = '- ' . $item['nama_obat'];
                                            if ($item['satuan']) {
                                                $line .= ' (' . $item['satuan'] . ')';
                                            }
                                            if ($item['qty'] !== '') {
                                                $line .= ', jumlah ' . $item['qty'];
                                            }
                                            if (!empty($item['aturan_pakai'])) {
                                                $line .= ', ' . $item['aturan_pakai'];
                                            }
                                            if (!empty($item['is_luar'])) {
                                                $line .= ' **(LUAR)**';
                                            }
                                            $lines[] = $line;
                                        }
                                        if (!empty($resep_detail['catatan'])) {
                                            $lines[] = '';
                                            $lines[] = 'Catatan: ' . $resep_detail['catatan'];
                                        }
                                        $resep_structured = implode("\n", $lines);
                                    }
                                    ?>
                                    <tr class="rekam-row" role="button" tabindex="0"
                                        data-tanggal="<?= htmlspecialchars($kunjungan_waktu, ENT_QUOTES) ?>"
                                        data-poli="<?= htmlspecialchars($kunjungan['nama_poli'] ?? '-', ENT_QUOTES) ?>"
                                        data-keluhan="<?= htmlspecialchars($kunjungan['keluhan'] ?? '-', ENT_QUOTES) ?>"
                                        data-hasil-skrining="<?= htmlspecialchars($hasil_label, ENT_QUOTES) ?>"
                                        data-pembayaran="<?= htmlspecialchars($kunjungan['jenis_pembayaran'] ?? '-', ENT_QUOTES) ?>"
                                        data-suhu="<?= htmlspecialchars($kunjungan['suhu'] ?? '', ENT_QUOTES) ?>"
                                        data-td-sistol="<?= htmlspecialchars($kunjungan['tekanan_sistol'] ?? '', ENT_QUOTES) ?>"
                                        data-td-diastol="<?= htmlspecialchars($kunjungan['tekanan_diastol'] ?? '', ENT_QUOTES) ?>"
                                        data-nadi="<?= htmlspecialchars($kunjungan['nadi'] ?? '', ENT_QUOTES) ?>"
                                        data-pernapasan="<?= htmlspecialchars($kunjungan['pernapasan'] ?? '', ENT_QUOTES) ?>"
                                        data-bb="<?= htmlspecialchars($kunjungan['berat_badan'] ?? '', ENT_QUOTES) ?>"
                                        data-tb="<?= htmlspecialchars($kunjungan['tinggi_badan'] ?? '', ENT_QUOTES) ?>"
                                        data-spo2="<?= htmlspecialchars($kunjungan['spo2'] ?? '', ENT_QUOTES) ?>"
                                        data-kehamilan="<?= htmlspecialchars($kunjungan['status_kehamilan'] ?? '', ENT_QUOTES) ?>"
                                        data-hasil="<?= htmlspecialchars($kunjungan['hasil_pemeriksaan'] ?? '', ENT_QUOTES) ?>"
                                        data-diagnosa="<?= htmlspecialchars($kunjungan['diagnosa'] ?? '', ENT_QUOTES) ?>"
                                        data-tindakan="<?= htmlspecialchars($kunjungan['tindakan'] ?? '', ENT_QUOTES) ?>"
                                        data-resep="<?= htmlspecialchars($kunjungan['resep'] ?? '', ENT_QUOTES) ?>"
                                        data-resep-structured="<?= htmlspecialchars($resep_structured, ENT_QUOTES) ?>"
                                        data-rujukan="<?= htmlspecialchars($kunjungan['rujukan'] ?? '', ENT_QUOTES) ?>"
                                        data-rekam-id="<?= (int)($kunjungan['rekam_id'] ?? 0) ?>">
                                        <td>
                                            <div class="fw-semibold"><?= htmlspecialchars($kunjungan['tgl_kunjungan'] ? date('d/m/Y', strtotime($kunjungan['tgl_kunjungan'])) : '-') ?></div>
                                            <div class="text-muted small"><?= htmlspecialchars($kunjungan['tgl_kunjungan'] ? date('H:i', strtotime($kunjungan['tgl_kunjungan'])) : '') ?></div>
                                        </td>
                                        <td><?= htmlspecialchars($kunjungan['nama_poli'] ?? '-') ?></td>
                                        <td>
                                            <span class="text-truncate-line" title="<?= htmlspecialchars($kunjungan['keluhan'] ?? '-') ?>">
                                                <?= htmlspecialchars($kunjungan['keluhan'] ?? '-') ?>
                                            </span>
                                        </td>
                                        <td><span class="badge-status"><?= htmlspecialchars($hasil_label) ?></span></td>
                                        <td>
                                            <?php if ($diagnosa_text !== ''): ?>
                                                <span class="text-truncate-line" title="<?= htmlspecialchars($diagnosa_text) ?>"><?= htmlspecialchars($diagnosa_short) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade detail-modal" id="rekamMedisModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Detail Rekam Medis</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="detail-section">
                    <h6>Ringkasan Kunjungan</h6>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <strong>Tanggal</strong>
                            <span id="rekamDetailTanggal">-</span>
                        </div>
                        <div class="detail-item">
                            <strong>Poli</strong>
                            <span id="rekamDetailPoli">-</span>
                        </div>
                        <div class="detail-item">
                            <strong>Pembayaran</strong>
                            <span id="rekamDetailPembayaran">-</span>
                        </div>
                        <div class="detail-item">
                            <strong>Hasil Skrining</strong>
                            <span id="rekamDetailHasilSkrining">-</span>
                        </div>
                    </div>
                </div>

                <div class="detail-section">
                    <h6>Keluhan</h6>
                    <div class="detail-item">
                        <span id="rekamDetailKeluhan">-</span>
                    </div>
                </div>

                <div class="detail-section">
                    <h6>Vital Sign</h6>
                    <div id="rekamDetailVitalGrid" class="detail-grid"></div>
                    <div id="rekamDetailVitalEmpty" class="text-muted">Tidak ada data vital sign.</div>
                    <div id="rekamDetailKehamilan" class="text-muted mt-2" style="display:none;">
                        <strong>Status Kehamilan:</strong> <span id="rekamDetailKehamilanText">-</span>
                    </div>
                </div>

                <div class="detail-section">
                    <h6>Pemeriksaan Poli</h6>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <strong>Hasil Pemeriksaan</strong>
                            <span id="rekamDetailHasil">-</span>
                        </div>
                        <div class="detail-item">
                            <strong>Diagnosa</strong>
                            <span id="rekamDetailDiagnosa">-</span>
                        </div>
                        <div class="detail-item">
                            <strong>Tindakan</strong>
                            <span id="rekamDetailTindakan">-</span>
                        </div>
                        <div class="detail-item">
                            <strong>Resep</strong>
                            <span id="rekamDetailResep">-</span>
                        </div>
                        <div class="detail-item">
                            <strong>Rujukan</strong>
                            <span id="rekamDetailRujukan">-</span>
                        </div>
                    </div>
                    <div class="mt-3 text-end">
                        <a class="btn btn-sm btn-outline-primary" href="#" id="rekamDetailPdf" target="_blank" rel="noopener">
                            <i class="bi bi-download me-1"></i> Unduh PDF
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var container = document.querySelector('.page-transition');
    if (container) {
        requestAnimationFrame(function() {
            container.classList.add('page-transition-active');
        });
    }

    var modalElement = document.getElementById('rekamMedisModal');
    var modalInstance = modalElement ? new bootstrap.Modal(modalElement) : null;
    var pdfLink = document.getElementById('rekamDetailPdf');
    var vitalGrid = document.getElementById('rekamDetailVitalGrid');
    var vitalEmpty = document.getElementById('rekamDetailVitalEmpty');
    var kehamilanBox = document.getElementById('rekamDetailKehamilan');
    var kehamilanText = document.getElementById('rekamDetailKehamilanText');

    var setText = function(id, value) {
        var el = document.getElementById(id);
        if (el) {
            el.textContent = value || '-';
        }
    };

    var formatNumber = function(value, decimals) {
        if (value === null || value === undefined || value === '') {
            return '';
        }
        var num = parseFloat(value);
        if (Number.isNaN(num)) {
            return String(value);
        }
        return num.toFixed(decimals).replace('.', ',');
    };

    var formatWithUnit = function(value, decimals, unit) {
        var formatted = formatNumber(value, decimals);
        if (!formatted) {
            return '-';
        }
        return formatted + unit;
    };

    var fillVitalGrid = function(data) {
        if (!vitalGrid || !vitalEmpty) {
            return;
        }
        var items = [
            { label: 'Suhu', value: formatWithUnit(data.suhu, 1, ' C') },
            { label: 'Tekanan Darah', value: (data.tdSistol && data.tdDiastol) ? parseInt(data.tdSistol, 10) + '/' + parseInt(data.tdDiastol, 10) + ' mmHg' : '-' },
            { label: 'Nadi', value: data.nadi ? parseInt(data.nadi, 10) + ' x/mnt' : '-' },
            { label: 'Respirasi', value: data.pernapasan ? parseInt(data.pernapasan, 10) + ' x/mnt' : '-' },
            { label: 'Berat Badan', value: formatWithUnit(data.bb, 1, ' kg') },
            { label: 'Tinggi Badan', value: formatWithUnit(data.tb, 1, ' cm') },
            { label: 'SpO2', value: data.spo2 ? parseInt(data.spo2, 10) + '%' : '-' }
        ];

        var hasVital = items.some(function(item) { return item.value !== '-'; });
        vitalGrid.innerHTML = '';

        if (!hasVital) {
            vitalGrid.style.display = 'none';
            vitalEmpty.style.display = 'block';
        } else {
            vitalGrid.style.display = 'grid';
            vitalEmpty.style.display = 'none';
            items.forEach(function(item) {
                var div = document.createElement('div');
                div.className = 'detail-item';
                div.innerHTML = '<strong>' + item.label + '</strong><span>' + item.value + '</span>';
                vitalGrid.appendChild(div);
            });
        }
    };

    var openModal = function(row) {
        setText('rekamDetailTanggal', row.dataset.tanggal || '-');
        setText('rekamDetailPoli', row.dataset.poli || '-');
        setText('rekamDetailPembayaran', row.dataset.pembayaran || '-');
        setText('rekamDetailHasilSkrining', row.dataset.hasilSkrining || '-');
        setText('rekamDetailKeluhan', row.dataset.keluhan || '-');
        setText('rekamDetailHasil', row.dataset.hasil || '-');
        setText('rekamDetailDiagnosa', row.dataset.diagnosa || '-');
        setText('rekamDetailTindakan', row.dataset.tindakan || '-');
        var resepStructured = row.dataset.resepStructured || '';
        if (resepStructured.trim()) {
            setText('rekamDetailResep', resepStructured);
        } else {
            setText('rekamDetailResep', row.dataset.resep || '-');
        }
        setText('rekamDetailRujukan', row.dataset.rujukan || '-');

        fillVitalGrid({
            suhu: row.dataset.suhu,
            tdSistol: row.dataset.tdSistol,
            tdDiastol: row.dataset.tdDiastol,
            nadi: row.dataset.nadi,
            pernapasan: row.dataset.pernapasan,
            bb: row.dataset.bb,
            tb: row.dataset.tb,
            spo2: row.dataset.spo2
        });

        if (kehamilanBox && kehamilanText) {
            if (row.dataset.kehamilan) {
                kehamilanBox.style.display = 'block';
                kehamilanText.textContent = row.dataset.kehamilan;
            } else {
                kehamilanBox.style.display = 'none';
                kehamilanText.textContent = '-';
            }
        }

        if (pdfLink) {
            var rekamId = row.dataset.rekamId || '';
            if (rekamId) {
                pdfLink.classList.remove('disabled');
                pdfLink.setAttribute('href', 'rekam_medis_pdf.php?id=' + encodeURIComponent(rekamId));
            } else {
                pdfLink.classList.add('disabled');
                pdfLink.setAttribute('href', '#');
            }
        }

        if (modalInstance) {
            modalInstance.show();
        }
    };

    var rows = document.querySelectorAll('.rekam-row');
    rows.forEach(function(row) {
        row.addEventListener('click', function() {
            openModal(row);
        });
        row.addEventListener('keydown', function(event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openModal(row);
            }
        });
    });
});
</script>

<?php require_once $ROOT . '/partials/footer_poli.php'; ?>




