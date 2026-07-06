<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

$page_title = "Riwayat Pelayanan Farmasi";
$active_menu = "riwayat";
$filter_date = $_GET['tanggal'] ?? date('Y-m-d');

// Fetch History
$q = "SELECT dr.id as detail_id, dr.tanggal_resep, dr.total_harga_obat, k.nomor_antrian, p.nama, p.no_rm, pol.nama_poli, k.jenis_pembayaran
      FROM detail_resep dr
      JOIN kunjungan k ON dr.kunjungan_id = k.id
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      WHERE DATE(dr.tanggal_resep) = '$filter_date'
      ORDER BY dr.tanggal_resep DESC";
$res = mysqli_query($koneksi, $q);

require_once $ROOT . '/partials/header_apotek.php';
?>


<div class="container-fluid px-5 py-5">
    <!-- PAGE HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4 animate-in">
        <div>
            <h4 class="fw-bold mb-1 text-dark">Log Pelayanan Farmasi</h4>
            <p class="text-muted small mb-0">Rekapitulasi penyerahan obat dan audit transaksi selesai.</p>
        </div>
        <div>
            <form method="GET" class="d-flex align-items-center gap-2 bg-white p-2 rounded-pill shadow-sm border">
                <span class="ps-3 text-muted"><i class="bi bi-calendar-event"></i></span>
                <input type="date" name="tanggal" value="<?= $filter_date ?>" class="form-control form-control-sm border-0 fw-bold shadow-none" style="width: 150px;" onchange="this.form.submit()">
            </form>
        </div>
    </div>

    <!-- MAIN HISTORY CARD -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden animate-in delay-1">
        <div class="table-responsive" style="max-height: 600px; overflow-y: auto;">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light sticky-top">
                    <tr>
                        <th class="ps-4 py-3 text-secondary border-0 small fw-bold" style="width: 100px;">WAKTU</th>
                        <th class="py-3 text-secondary border-0 small fw-bold text-center" style="width: 80px;">ANTRIAN</th>
                        <th class="py-3 text-secondary border-0 small fw-bold">IDENTITAS PASIEN & JAMINAN</th>
                        <th class="py-3 text-secondary border-0 small fw-bold">UNIT ASAL</th>
                        <th class="py-3 text-secondary border-0 small fw-bold text-end">TOTAL BIAYA</th>
                        <th class="py-3 text-secondary border-0 small fw-bold text-center pe-4" style="width: 150px;">AKSI</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($res) > 0): ?>
                        <?php while($row = mysqli_fetch_assoc($res)): ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="badge bg-light text-dark border fw-bold text-muted">
                                        <i class="bi bi-clock me-1"></i> <?= date('H:i', strtotime($row['tanggal_resep'])) ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="badge bg-light text-dark border fs-6 rounded-pill">
                                        #<?= $row['nomor_antrian'] ?>
                                    </div>
                                </td>
                                <td>
                                    <h6 class="fw-bold text-dark mb-0"><?= strtoupper($row['nama']) ?></h6>
                                    <div class="d-flex align-items-center gap-2 mt-1">
                                        <small class="text-muted font-monospace"><?= $row['no_rm'] ?></small>
                                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 rounded-pill" style="font-size: 0.65rem;"><?= strtoupper($row['jenis_pembayaran']) ?></span>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border rounded-pill">
                                         <?= strtoupper($row['nama_poli'] ?? 'POLI UMUM') ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="fw-bold text-dark">
                                        <small class="text-muted me-1">Rp</small><?= number_format($row['total_harga_obat'], 0, ',', '.') ?>
                                    </div>
                                </td>
                                <td class="text-center pe-4">
                                    <div class="d-flex gap-1 justify-content-center">
                                        <a href="cetak_etiket.php?id=<?= $row['detail_id'] ?>" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill" title="Cetak Etiket">
                                            <i class="bi bi-printer-fill"></i>
                                        </a>
                                        <a href="cetak_copy_resep.php?id=<?= $row['detail_id'] ?>" target="_blank" class="btn btn-sm btn-outline-secondary rounded-pill" title="Salinan Resep">
                                            <i class="bi bi-file-earmark-medical"></i>
                                        </a>
                                        <button class="btn btn-sm btn-outline-success rounded-pill" onclick="viewDetail(<?= $row['detail_id'] ?>)" title="Lihat Detail">
                                            <i class="bi bi-eye-fill"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-5">
                                <div class="py-4">
                                    <i class="bi bi-inbox fs-1 text-muted opacity-25 d-block mb-3"></i>
                                    <h6 class="fw-bold text-muted mb-1">BELUM ADA DATA TRANSAKSI</h6>
                                    <p class="text-muted small mb-0">Tidak ditemukan log penyerahan obat pada tanggal yang dipilih.</p>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Detail -->
<div class="modal fade" id="modalDetail" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 px-4 pt-4">
                <h5 class="fw-bold text-dark mb-0">Rincian Penyerahan Obat</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4" id="detailContent">
                <div class="text-center py-5">
                    <div class="spinner-grow text-success" role="status"></div>
                    <p class="text-muted small fw-bold mt-2">Mengambil data item...</p>
                </div>
            </div>
            <div class="modal-footer border-top-0 p-4 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4 fw-bold w-100" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<style>
    .animate-in { animation: fadeIn 0.4s ease-out forwards; opacity: 0; }
    .delay-1 { animation-delay: 0.1s; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
</style>

<script>
function viewDetail(id) {
    const modal = new bootstrap.Modal(document.getElementById('modalDetail'));
    const content = document.getElementById('detailContent');
    content.innerHTML = '<div class="text-center py-5"><div class="spinner-grow text-success" role="status"></div><p class="text-muted small fw-bold mt-2">Mengambil data item...</p></div>';
    modal.show();
    
    fetch(`get_detail_item.php?id=${id}`)
        .then(r => r.text())
        .then(html => content.innerHTML = html);
}
</script>

<?php require_once $ROOT . '/partials/footer_apotek.php'; ?>



