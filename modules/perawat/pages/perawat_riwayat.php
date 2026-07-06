<?php
session_start();

$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(6);

$page_title = 'Riwayat Skrining';
$active_menu = 'riwayat_perawat';

function column_exists(mysqli $koneksi, string $table, string $column): bool
{
    $sql = "
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ";
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'ss', $table, $column);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    $exists = mysqli_stmt_num_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    return $exists;
}

function hitung_umur(?string $tgl_lahir): string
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

$rows = [];
$screened_by = (int)($_SESSION['user_id'] ?? 0);
$has_screened_by = column_exists($koneksi, 'kunjungan', 'screened_by');
$has_screened_at = column_exists($koneksi, 'kunjungan', 'screened_at');
$has_hasil_skrining = column_exists($koneksi, 'kunjungan', 'hasil_skrining');

if ($has_screened_by && $screened_by > 0) {
    $select_screened_at = $has_screened_at ? 'k.screened_at' : 'k.tgl_kunjungan';
    $select_hasil = $has_hasil_skrining ? 'k.hasil_skrining' : 'NULL';

    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT
            k.id,
            {$select_screened_at} AS waktu_skrining,
            k.tgl_kunjungan,
            p.nama AS nama_pasien,
            p.no_rm,
            p.tgl_lahir,
            k.keluhan,
            k.jenis_pembayaran,
            k.nomor_antrian,
            k.poli_id,
            {$select_hasil} AS hasil_skrining,
            k.status,
            k.suhu,
            k.tekanan_sistol,
            k.tekanan_diastol,
            k.nadi,
            k.pernapasan,
            k.berat_badan,
            k.tinggi_badan,
            k.spo2,
            k.status_kehamilan,
            pol.nama_poli
         FROM kunjungan k
         JOIN pasien p ON p.id = k.pasien_id
         LEFT JOIN poli pol ON pol.id = k.poli_id
         WHERE k.screened_by = ?
         ORDER BY waktu_skrining DESC, k.id DESC
         LIMIT 50"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $screened_by);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $rows[] = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

require_once $ROOT . '/modules/loket/partials/header.php';
?>

<style>
    :root {
        --puskesmas-green: #10b981;
        --puskesmas-dark: #059669;
        --gray-100: #f8fafc;
        --gray-200: #e2e8f0;
        --gray-600: #475569;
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

    .card-panel {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid var(--gray-200);
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
        padding: 22px;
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
        margin-top: 6px;
    }

    body.riwayat-modal-open .modal-backdrop {
        opacity: 1 !important;
        background-color: rgba(6, 15, 20, 0.35) !important;
        backdrop-filter: blur(6px);
        -webkit-backdrop-filter: blur(6px);
    }

    #riwayatDetailModal .modal-content {
        border-radius: 16px;
        border: 1px solid var(--gray-200);
        box-shadow: 0 20px 40px rgba(15, 23, 42, 0.18);
    }

    #riwayatDetailModal .modal-header {
        background: #f8fafc;
        border-bottom: 1px solid var(--gray-200);
    }

    #riwayatDetailModal .modal-title {
        font-weight: 700;
    }

    #riwayatDetailModal .modal-body .text-muted.small {
        font-size: 0.8rem;
        letter-spacing: 0.2px;
    }

    #riwayatDetailModal .modal-body .fw-semibold {
        font-size: 0.95rem;
    }

    #riwayatDetailModal .modal-footer {
        border-top: 1px solid var(--gray-200);
        background: #f9fafb;
    }

    .detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px 24px;
    }

    .detail-block {
        background: #ffffff;
        border: 1px solid var(--gray-200);
        border-radius: 12px;
        padding: 12px 14px;
    }

    .detail-label {
        font-size: 0.75rem;
        color: #6b7280;
        margin-bottom: 4px;
        letter-spacing: 0.2px;
    }

    .detail-value {
        font-weight: 600;
        color: #111827;
        word-break: break-word;
    }

    @media (max-width: 768px) {
        .detail-grid {
            grid-template-columns: 1fr;
        }
    }

    .filter-bar {
        display: grid;
        grid-template-columns: minmax(240px, 1fr) minmax(180px, 0.4fr);
        gap: 12px;
        align-items: center;
        margin: 16px 0 20px;
    }

    .filter-bar .form-control,
    .filter-bar .form-select {
        height: 42px;
        border-radius: 10px;
    }

    .filter-bar .form-control:focus,
    .filter-bar .form-select:focus {
        border-color: rgba(5, 150, 105, 0.5);
        box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
    }

    .table thead th {
        background: var(--gray-100);
        color: var(--gray-600);
        font-weight: 600;
        border-bottom: 1px solid var(--gray-200);
        text-align: left;
        font-size: 0.85rem;
    }

    .table tbody td {
        color: var(--gray-900);
        vertical-align: middle;
    }

    .table tbody tr:hover {
        background: #f0fdf4;
    }

    .cell-name {
        font-weight: 700;
        color: var(--gray-900);
    }

    .btn-detail {
        border-radius: 8px;
        padding: 6px 12px;
        font-size: 0.85rem;
        border: 1px solid var(--gray-200);
        color: var(--gray-900);
        background: #ffffff;
    }

    .btn-detail:hover {
        border-color: var(--puskesmas-green);
        color: var(--puskesmas-dark);
    }

    .empty-state {
        text-align: center;
        padding: 48px 24px;
        min-height: 360px;
        border-radius: 12px;
        background: #f9fafb;
        border: 1px dashed rgba(15, 23, 42, 0.12);
        color: var(--gray-600);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        gap: 10px;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        transition: opacity 0.2s ease;
    }

    .empty-state i {
        font-size: 2rem;
        color: var(--puskesmas-dark);
    }

    .empty-subtext {
        margin-top: 12px;
    }

    .empty-inline {
        text-align: center;
        padding: 24px;
        color: var(--gray-600);
    }

    @media (max-width: 768px) {
        .filter-bar {
            grid-template-columns: 1fr;
        }
    }
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <div class="card-panel">
            <div class="page-header">
                <div>
                    <h1 class="h4 page-title">
                        <i class="bi bi-clock-history me-2"></i>Riwayat Skrining
                    </h1>
                    <div class="page-subtitle">Arsip skrining pasien yang telah Anda lakukan.</div>
                </div>
            </div>

                <?php if (count($rows) === 0): ?>
                    <div class="empty-state">
                        <i class="bi bi-clipboard2-check"></i>
                        <div>Belum ada riwayat skrining.</div>
                        <div class="empty-subtext">Riwayat akan tersimpan otomatis setelah Anda melakukan skrining pasien.</div>
                    </div>
                <?php else: ?>
                    <div class="filter-bar">
                        <input type="text" class="form-control" id="riwayatSearch" placeholder="Cari nama pasien / No. RM">
                        <select class="form-select" id="riwayatRange">
                            <option value="all">Semua Waktu</option>
                            <option value="today">Hari ini</option>
                            <option value="7">7 hari terakhir</option>
                            <option value="30">30 hari terakhir</option>
                        </select>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Waktu Skrining</th>
                                    <th>Nama Pasien</th>
                                    <th>No. RM</th>
                                    <th>Umur</th>
                                    <th>Keluhan</th>
                                    <th>Keterangan</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <?php
                                    $waktu_raw = $row['waktu_skrining'] ?? $row['tgl_kunjungan'] ?? null;
                                    $waktu_ts = $waktu_raw ? strtotime($waktu_raw) : 0;
                                    $hasil = $row['hasil_skrining'] ?? '';
                                    $status = $row['status'] ?? '';
                                    $keterangan = '-';
                                    if ($hasil === 'poli' || $status === 'antri' || $status === 'menunggu_poli') {
                                        $keterangan = 'Diteruskan ke Poli';
                                    } elseif ($hasil === 'observasi') {
                                        $keterangan = 'Observasi';
                                    } elseif ($hasil === 'rujukan') {
                                        $keterangan = 'Rujukan';
                                    } elseif ($status === 'selesai') {
                                        $keterangan = 'Selesai';
                                    }
                                    ?>
                                    <?php
                                    $keluhan_attr = htmlspecialchars($row['keluhan'] ?? '-', ENT_QUOTES);
                                    $keluhan_attr = str_replace(["\r", "\n"], ' ', $keluhan_attr);
                                    ?>
                                    <tr
                                        data-id="<?= (int)$row['id'] ?>"
                                        data-nama="<?= htmlspecialchars($row['nama_pasien'] ?? '-', ENT_QUOTES) ?>"
                                        data-rm="<?= htmlspecialchars($row['no_rm'] ?? '-', ENT_QUOTES) ?>"
                                        data-umur="<?= htmlspecialchars(hitung_umur($row['tgl_lahir'] ?? null), ENT_QUOTES) ?>"
                                        data-waktu="<?= htmlspecialchars(!empty($row['waktu_skrining']) ? date('d/m/Y H:i', strtotime($row['waktu_skrining'])) : '-', ENT_QUOTES) ?>"
                                        data-keluhan="<?= $keluhan_attr ?>"
                                        data-pembayaran="<?= htmlspecialchars(strtoupper($row['jenis_pembayaran'] ?? '-'), ENT_QUOTES) ?>"
                                        data-poli="<?= htmlspecialchars($row['nama_poli'] ?? '-', ENT_QUOTES) ?>"
                                        data-hasil="<?= htmlspecialchars($row['hasil_skrining'] ?? '-', ENT_QUOTES) ?>"
                                        data-status="<?= htmlspecialchars($row['status'] ?? '-', ENT_QUOTES) ?>"
                                        data-suhu="<?= htmlspecialchars($row['suhu'] ?? '', ENT_QUOTES) ?>"
                                        data-tds="<?= htmlspecialchars($row['tekanan_sistol'] ?? '', ENT_QUOTES) ?>"
                                        data-tdd="<?= htmlspecialchars($row['tekanan_diastol'] ?? '', ENT_QUOTES) ?>"
                                        data-nadi="<?= htmlspecialchars($row['nadi'] ?? '', ENT_QUOTES) ?>"
                                        data-rr="<?= htmlspecialchars($row['pernapasan'] ?? '', ENT_QUOTES) ?>"
                                        data-bb="<?= htmlspecialchars($row['berat_badan'] ?? '', ENT_QUOTES) ?>"
                                        data-tb="<?= htmlspecialchars($row['tinggi_badan'] ?? '', ENT_QUOTES) ?>"
                                        data-spo2="<?= htmlspecialchars($row['spo2'] ?? '', ENT_QUOTES) ?>"
                                        data-kehamilan="<?= htmlspecialchars($row['status_kehamilan'] ?? '', ENT_QUOTES) ?>"
                                        data-antrian="<?= htmlspecialchars($row['nomor_antrian'] ?? '', ENT_QUOTES) ?>"
                                    >
                                        <td data-waktu="<?= (int)$waktu_ts ?>"><?= !empty($row['waktu_skrining']) ? date('d/m/Y H:i', strtotime($row['waktu_skrining'])) : '-' ?></td>
                                        <td class="cell-name"><?= htmlspecialchars($row['nama_pasien'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($row['no_rm'] ?? '-') ?></td>
                                        <td><?= hitung_umur($row['tgl_lahir'] ?? null) ?></td>
                                        <td><?= htmlspecialchars($row['keluhan'] ?? '-') ?></td>
                                        <td><?= htmlspecialchars($keterangan) ?></td>
                                        <td>
                                            <button type="button" class="btn btn-detail js-riwayat-detail">
                                                Lihat Detail
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="empty-inline d-none" id="riwayatEmptyInline">
                        Tidak ada data yang sesuai dengan pencarian/filter.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="riwayatDetailModal" tabindex="-1" aria-labelledby="riwayatDetailLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="riwayatDetailLabel">Detail Skrining</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="detail-grid mb-3">
                    <div class="detail-block">
                        <div class="detail-label">Nama Pasien</div>
                        <div class="detail-value" id="detailNama">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">No. RM</div>
                        <div class="detail-value" id="detailRm">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Umur</div>
                        <div class="detail-value" id="detailUmur">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Waktu Skrining</div>
                        <div class="detail-value" id="detailWaktu">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Pembayaran</div>
                        <div class="detail-value" id="detailPembayaran">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Keluhan</div>
                        <div class="detail-value" id="detailKeluhan">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Hasil Skrining</div>
                        <div class="detail-value" id="detailHasil">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Poli Tujuan</div>
                        <div class="detail-value" id="detailPoli">-</div>
                    </div>
                </div>
                <div class="detail-grid d-none" id="detailVitalSection">
                    <div class="detail-block">
                        <div class="detail-label">Suhu</div>
                        <div class="detail-value" id="detailSuhu">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Tekanan Darah</div>
                        <div class="detail-value" id="detailTd">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Nadi</div>
                        <div class="detail-value" id="detailNadi">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Respirasi</div>
                        <div class="detail-value" id="detailRr">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Berat Badan</div>
                        <div class="detail-value" id="detailBb">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Tinggi Badan</div>
                        <div class="detail-value" id="detailTb">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">SpO2</div>
                        <div class="detail-value" id="detailSpo2">-</div>
                    </div>
                    <div class="detail-block">
                        <div class="detail-label">Status Kehamilan</div>
                        <div class="detail-value" id="detailKehamilan">-</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-success" id="detailCetakStruk">
                    <i class="bi bi-printer me-1"></i>Cetak Struk
                </button>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<?php if (count($rows) > 0): ?>
<script>
const riwayatSearch = document.getElementById('riwayatSearch');
const riwayatRange = document.getElementById('riwayatRange');
const riwayatEmptyInline = document.getElementById('riwayatEmptyInline');
const riwayatRows = Array.from(document.querySelectorAll('tbody tr'));
const detailModal = document.getElementById('riwayatDetailModal');
const detailModalInstance = detailModal ? new bootstrap.Modal(detailModal) : null;

function setText(id, value) {
    const el = document.getElementById(id);
    if (el) {
        el.textContent = value && value !== '' ? value : '-';
    }
}

function openRiwayatDetail(row) {
    if (!row) return;
    
    // Simpan ID kunjungan saat ini ke modal agar bisa dipakai tombol Cetak Struk
    if (detailModal) {
        detailModal.dataset.currentKunjunganId = row.dataset.id || '';
    }

    const td = row.dataset.tds && row.dataset.tdd ? `${row.dataset.tds}/${row.dataset.tdd}` : row.dataset.tds || row.dataset.tdd || '';
    setText('detailNama', row.dataset.nama);
    setText('detailRm', row.dataset.rm);
    setText('detailUmur', row.dataset.umur);
    setText('detailWaktu', row.dataset.waktu);
    setText('detailPembayaran', row.dataset.pembayaran);
    setText('detailKeluhan', row.dataset.keluhan);
    setText('detailHasil', row.dataset.hasil);
    setText('detailPoli', row.dataset.poli);
    const vitalValues = [
        row.dataset.suhu,
        row.dataset.tds,
        row.dataset.tdd,
        row.dataset.nadi,
        row.dataset.rr,
        row.dataset.bb,
        row.dataset.tb,
        row.dataset.spo2,
        row.dataset.kehamilan
    ].filter(val => val && val !== '-');
    const showVital = vitalValues.length > 0;
    const vitalSection = document.getElementById('detailVitalSection');
    if (vitalSection) {
        vitalSection.classList.toggle('d-none', !showVital);
    }
    if (showVital) {
        setText('detailSuhu', row.dataset.suhu ? `${row.dataset.suhu} C` : '');
        setText('detailTd', td);
        setText('detailNadi', row.dataset.nadi ? `${row.dataset.nadi} x/menit` : '');
        setText('detailRr', row.dataset.rr ? `${row.dataset.rr} x/menit` : '');
        setText('detailBb', row.dataset.bb ? `${row.dataset.bb} kg` : '');
        setText('detailTb', row.dataset.tb ? `${row.dataset.tb} cm` : '');
        setText('detailSpo2', row.dataset.spo2 ? `${row.dataset.spo2} %` : '');
        setText('detailKehamilan', row.dataset.kehamilan);
    }
    if (detailModalInstance) {
        detailModalInstance.show();
    }
}

function openStrukModal(kunjunganId) {
    if (!kunjunganId) return;
    
    // Sembunyikan modal detail dulu jika sedang terbuka
    if (detailModalInstance) {
        detailModalInstance.hide();
    }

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

function applyRiwayatFilter() {
    const keyword = (riwayatSearch?.value || '').trim().toLowerCase();
    const range = riwayatRange?.value || 'all';
    const now = new Date();
    let visibleCount = 0;

    riwayatRows.forEach(row => {
        const text = row.innerText.toLowerCase();
        const waktuCell = row.querySelector('[data-waktu]');
        const waktuTs = waktuCell ? parseInt(waktuCell.getAttribute('data-waktu') || '0', 10) : 0;
        let passRange = true;

        if (range === 'today') {
            const start = new Date(now.getFullYear(), now.getMonth(), now.getDate()).getTime() / 1000;
            passRange = waktuTs >= start;
        } else if (range === '7') {
            const start = now.getTime() - (7 * 24 * 60 * 60 * 1000);
            passRange = waktuTs * 1000 >= start;
        } else if (range === '30') {
            const start = now.getTime() - (30 * 24 * 60 * 60 * 1000);
            passRange = waktuTs * 1000 >= start;
        }

        const passKeyword = !keyword || text.includes(keyword);
        const isVisible = passRange && passKeyword;
        row.style.display = isVisible ? '' : 'none';
        if (isVisible) {
            visibleCount += 1;
        }
    });

    if (riwayatEmptyInline) {
        riwayatEmptyInline.classList.toggle('d-none', visibleCount !== 0);
    }
}

riwayatSearch?.addEventListener('input', applyRiwayatFilter);
riwayatRange?.addEventListener('change', applyRiwayatFilter);
applyRiwayatFilter();

document.querySelectorAll('.js-riwayat-detail').forEach(button => {
    button.addEventListener('click', function() {
        const row = this.closest('tr');
        openRiwayatDetail(row);
    });
});

if (detailModal) {
    detailModal.addEventListener('show.bs.modal', function() {
        document.body.classList.add('riwayat-modal-open');
    });
    detailModal.addEventListener('hidden.bs.modal', function() {
        document.body.classList.remove('riwayat-modal-open');
    });
    
    // Handler untuk tombol Cetak Struk di dalam modal detail
    const btnCetak = detailModal.querySelector('#detailCetakStruk');
    if (btnCetak) {
        btnCetak.addEventListener('click', function() {
            // Kita bisa ambil ID dari baris yang terakhir di klik atau simpan di global
            // Namun yang paling aman adalah menyimpannya di data-attribute modal saat dibuka
            const currentId = detailModal.dataset.currentKunjunganId;
            openStrukModal(currentId);
        });
    }
}

</script>
<?php endif; ?>

<?php require_once $ROOT . '/modules/loket/partials/modal_struk.php'; ?>

<?php require_once $ROOT . '/modules/loket/partials/footer.php'; ?>



