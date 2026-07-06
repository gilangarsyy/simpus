<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

$kunjungan_id = (int)($_GET['id'] ?? 0);
if ($kunjungan_id <= 0) {
    header("Location: antrian.php");
    exit;
}

// 1. Fetch Patient Data & Prescription
$q_patient = "SELECT k.*, p.nama, p.no_rm, p.tgl_lahir, p.jk, p.alergi, pol.nama_poli, rm.diagnosa, rp.id as resep_id
             FROM kunjungan k
             JOIN pasien p ON k.pasien_id = p.id
             JOIN poli pol ON k.poli_id = pol.id
             LEFT JOIN rekam_medis rm ON k.id = rm.kunjungan_id
             JOIN resep_poli rp ON k.id = rp.kunjungan_id
             WHERE k.id = $kunjungan_id LIMIT 1";
$res_patient = mysqli_query($koneksi, $q_patient);
$patient = mysqli_fetch_assoc($res_patient);

if (!$patient) {
    die("Data kunjungan atau resep tidak ditemukan.");
}

// 2. Fetch Prescription Items
$q_items = "SELECT rpi.*, o.nama_obat, o.satuan, o.harga as harga_master, o.stok as real_stock
           FROM resep_poli_item rpi
           JOIN obat o ON rpi.obat_id = o.id_obat
           WHERE rpi.resep_poli_id = {$patient['resep_id']}";
$res_items = mysqli_query($koneksi, $q_items);
$items_all = [];
while($it = mysqli_fetch_assoc($res_items)) {
    $items_all[$it['obat_id']] = $it;
}
mysqli_data_seek($res_items, 0);

// 3. Process POST (Selesai Dispensing)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_selesai'])) {
    mysqli_begin_transaction($koneksi);
    try {
        $total_bayar = 0;
        $items_dispensed = $_POST['dispense_qty'] ?? [];
        
        // Buat Detail Resep (Header)
        $q_header = "INSERT INTO detail_resep (kunjungan_id, total_harga_obat, tanggal_resep, created_at) 
                     VALUES ($kunjungan_id, 0, NOW(), NOW())";
        mysqli_query($koneksi, $q_header);
        $detail_id = mysqli_insert_id($koneksi);

        foreach ($items_dispensed as $obat_id => $qty) {
            $qty = (int)$qty;
            if ($qty <= 0) continue;

            $item_meta = $items_all[$obat_id] ?? null;
            $is_luar = (int)($item_meta['is_luar'] ?? 0);

            // Ambil aturan pakai dari input tersembunyi
            $aturan = mysqli_real_escape_string($koneksi, $_POST['aturan_pakai'][$obat_id] ?? '-');

            // Get Master Price
            $res_price = mysqli_query($koneksi, "SELECT harga FROM obat WHERE id_obat = $obat_id");
            $price = mysqli_fetch_row($res_price)[0] ?? 0;
            $subtotal = ($is_luar) ? 0 : ($price * $qty);
            $total_bayar += $subtotal;

            // 1. Log Detail Item
            $q_item = "INSERT INTO detail_resep_item (detail_resep_id, obat_id, qty, aturan_pakai, harga, subtotal, is_luar) 
                       VALUES ($detail_id, $obat_id, $qty, '$aturan', $price, $subtotal, $is_luar)";
            mysqli_query($koneksi, $q_item);

            if (!$is_luar) {
                // VALIDASI STOK: Jangan biarkan lanjut jika stok tidak cukup (Cegah stok minus)
                $res_check = mysqli_query($koneksi, "SELECT stok, nama_obat FROM obat WHERE id_obat = $obat_id");
                $data_check = mysqli_fetch_assoc($res_check);
                $current_master_stock = (int)($data_check['stok'] ?? 0);

                if ($qty > $current_master_stock) {
                    throw new Exception("Stok '{$data_check['nama_obat']}' tidak cukup (Tersedia: $current_master_stock, Diminta: $qty). Silakan alihkan ke 'Luar' jika stok fisik kosong.");
                }

                // 2. Reduce Stock (FEFO) - ONLY FOR INTERNAL
                $remaining = $qty;
                $q_batch = "SELECT id, quantity_in, quantity_out, current_stock FROM inventaris_farmasi 
                           WHERE obat_id = $obat_id AND current_stock > 0 
                                ORDER BY expiry_date ASC";
                $res_batch = mysqli_query($koneksi, $q_batch);
                
                while ($batch = mysqli_fetch_assoc($res_batch)) {
                    if ($remaining <= 0) break;
                    $deduct = min($remaining, $batch['current_stock']);
                    mysqli_query($koneksi, "UPDATE inventaris_farmasi SET quantity_out = quantity_out + $deduct WHERE id = {$batch['id']}");
                    $remaining -= $deduct;
                }

                // 3. Update Master Stock
                mysqli_query($koneksi, "UPDATE obat SET stok = stok - $qty WHERE id_obat = $obat_id");
            }
        }

        // Final Update Header & Kunjungan (SET STATUS TO 'resep_siap')
        mysqli_query($koneksi, "UPDATE detail_resep SET total_harga_obat = $total_bayar WHERE id = $detail_id");
        
        // Tandai resep sudah siap (Packing Selesai), tapi BELUM diambil pasien
        mysqli_query($koneksi, "UPDATE kunjungan SET resep_siap = 1 WHERE id = $kunjungan_id");

        mysqli_commit($koneksi);
        header("Location: antrian.php?status=ready");
        exit;
    } catch (Exception $e) {
        mysqli_rollback($koneksi);
        $error = "Terjadi kesalahan: " . $e->getMessage();
    }
}

$page_title = "Proses Pelayanan Obat";
$active_menu = "antrian";
require_once $ROOT . '/partials/header_apotek.php';
?>


<div class="container-fluid px-5 py-5">
    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm mb-4 border-0" role="alert" style="background: #fffafa; border-left: 5px solid #ef4444 !important;">
            <div class="d-flex align-items-center gap-3">
                <div class="flex-shrink-0 bg-danger text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                </div>
                <div>
                    <h6 class="fw-bold mb-0 text-danger">Terjadi Kesalahan</h6>
                    <p class="mb-0 small text-muted"><?= $error ?></p>
                </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row g-4 justify-content-center">
        <!-- Patient Sidebar -->
        <div class="col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4 text-center">
                    <div class="avatar-circle mx-auto mb-3 bg-success text-white shadow-sm d-flex align-items-center justify-content-center" style="width: 64px; height: 64px; font-size: 1.5rem; border-radius: 50%;">
                        <?= substr($patient['nama'], 0, 1) ?>
                    </div>
                    <h5 class="fw-bold text-dark mb-1"><?= $patient['nama'] ?></h5>
                    <p class="text-muted small fw-bold mb-4"><?= $patient['no_rm'] ?></p>
                    
                    <div class="text-start d-grid gap-3">
                        <div class="p-3 rounded-3 <?= !empty($patient['alergi']) ? 'bg-danger bg-opacity-10 border border-danger' : 'bg-light border' ?>">
                            <label class="small fw-bold text-uppercase d-block mb-1 opacity-75">Riwayat Alergi</label>
                            <div class="fw-bold <?= !empty($patient['alergi']) ? 'text-danger' : 'text-success' ?>">
                                <?php if (!empty($patient['alergi'])): ?>
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i> <?= strtoupper($patient['alergi']) ?>
                                <?php else: ?>
                                    <i class="bi bi-shield-check me-1"></i> TIDAK ADA
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div class="p-3 rounded-3 bg-light border">
                            <label class="small fw-bold text-muted text-uppercase d-block mb-1">Poli Pengirim</label>
                            <div class="fw-bold text-dark"><?= $patient['nama_poli'] ?></div>
                        </div>

                        <div class="p-3 rounded-4 bg-primary bg-opacity-10 border border-primary border-opacity-10">
                            <label class="small fw-bold text-primary text-uppercase d-block mb-1">Diagnosa Dokter</label>
                            <div class="small fw-bold text-dark fst-italic"><?= $patient['diagnosa'] ?: '-' ?></div>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-top">
                        <a href="antrian.php" class="btn btn-outline-secondary btn-sm rounded-pill px-3 fw-bold w-100">
                            <i class="bi bi-arrow-left me-1"></i> Kembali ke Antrian
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Dispensing Interface -->
        <div class="col-lg-9">
            <form method="POST">
                <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
                    <div class="card-header bg-white py-3 px-4 border-bottom d-flex justify-content-between align-items-center">
                        <div>
                            <h5 class="fw-bold text-dark mb-0">Dispensing Obat</h5>
                            <small class="text-muted">Pastikan stok mencukupi sebelum konfirmasi.</small>
                        </div>
                        <div class="d-flex gap-2">
                             <a href="cetak_copy_resep.php?id=<?= $kunjungan_id ?>" target="_blank" class="btn btn-light border btn-sm fw-bold rounded-pill px-3">
                                <i class="bi bi-printer me-1"></i> Copy Resep
                            </a>
                            <span class="badge bg-dark text-white px-3 py-2 rounded-pill fw-bold">
                                #<?= $patient['nomor_antrian'] ?>
                            </span>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4 py-3 text-secondary border-0">Nama Obat & Aturan Pakai</th>
                                    <th class="text-center text-secondary border-0" width="120">Permintaan</th>
                                    <th class="text-center text-secondary border-0" width="120">Stok Apotek</th>
                                    <th class="text-center text-secondary border-0" width="120">Jml. Serah</th>
                                    <th class="text-end pe-4 text-secondary border-0">Biaya</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while($item = mysqli_fetch_assoc($res_items)): ?>
                                    <?php 
                                    $is_luar = (int)($item['is_luar'] ?? 0);
                                    $is_stock_low = !$is_luar && ($item['real_stock'] < $item['qty']);
                                    $row_class = $is_luar ? 'bg-warning bg-opacity-10' : ($is_stock_low ? 'table-danger' : '');
                                    ?>
                                        <tr class="<?= $row_class ?>">
                                            <td class="ps-4">
                                                <div class="fw-bold text-dark d-flex align-items-center gap-2">
                                                    <?= $item['nama_obat'] ?>
                                                    <?php if ($is_luar): ?>
                                                        <span class="badge bg-warning text-dark border border-warning border-opacity-50 px-2 py-1 rounded-pill small" style="font-size: 10px;">TEBUS LUAR</span>
                                                    <?php endif; ?>
                                                </div>
                                                <small class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 mt-1">
                                                    <i class="bi bi-clock me-1"></i><?= $item['aturan_pakai'] ?>
                                                </small>
                                                <?php if($is_stock_low): ?>
                                                    <div class="text-danger stock-alert small fw-bold mt-1 animate-pulse">
                                                        <i class="bi bi-exclamation-circle-fill me-1"></i> Stok Tidak Cukup!
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <h5 class="mb-0 fw-bold text-dark"><?= $item['qty'] ?></h5>
                                                <small class="text-muted text-uppercase"><?= $item['satuan'] ?></small>
                                            </td>
                                            <td class="text-center">
                                                <?php if ($is_luar): ?>
                                                    <span class="text-muted fst-italic">LUAR</span>
                                                <?php else: ?>
                                                    <h5 class="mb-0 fw-bold <?= $is_stock_low ? 'text-danger' : 'text-success' ?>">
                                                        <?= $item['real_stock'] ?>
                                                    </h5>
                                                    <small class="text-muted text-uppercase">Tersedia</small>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <input type="hidden" name="aturan_pakai[<?= $item['obat_id'] ?>]" value="<?= $item['aturan_pakai'] ?>">
                                                <input type="number" name="dispense_qty[<?= $item['obat_id'] ?>]" 
                                                       class="form-control dispense-qty-input text-center fw-bold border-2 <?= $is_luar ? 'border-warning' : ($is_stock_low ? 'border-danger text-danger' : 'border-success text-success') ?>" 
                                                       style="width: 80px; margin: 0 auto;" 
                                                       value="<?= $item['qty'] ?>" min="0" max="<?= $is_luar ? 999 : $item['real_stock'] ?>"
                                                       data-stock="<?= $item['real_stock'] ?>"
                                                       data-price="<?= $item['harga_master'] ?>"
                                                       <?= (!$is_luar && $is_stock_low) ? 'readonly' : '' ?>>
                                            </td>
                                            <td class="text-end pe-4 fw-bold">
                                                <div class="text-dark cost-display">
                                                    <?php if($is_luar): ?>
                                                        <span class="text-muted small">FREE (LUAR)</span>
                                                    <?php else: ?>
                                                        <?= format_rupiah($item['harga_master'] * $item['qty']) ?>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="card-footer bg-white p-4 border-top">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="fw-bold text-dark mb-0">Konfirmasi Pelayanan</h6>
                                <small class="text-muted">Stok akan otomatis dikurangi (FEFO) setelah konfirmasi.</small>
                            </div>
                            <button type="submit" name="proses_selesai" class="btn btn-success rounded-pill px-5 py-3 fw-bold shadow">
                                <i class="bi bi-check-circle-fill me-2"></i> SELESAIKAN ORDER
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // Update cost when qty changes manually
    const qtyInputs = document.querySelectorAll('.dispense-qty-input');
    qtyInputs.forEach(input => {
        input.addEventListener('input', function() {
            const row = this.closest('tr');
            const sw = row.querySelector('.resep-luar-toggle');
            if (sw && sw.checked) return; // Cost stays FREE for Luar

            const costDisplay = row.querySelector('.cost-display');
            const unitPrice = parseFloat(this.dataset.price) || 0;
            const totalCost = (unitPrice * parseInt(this.value || 0)).toLocaleString('id-ID');
            costDisplay.innerHTML = `Rp ${totalCost}`;
        });
    });
});
</script>

<?php require_once $ROOT . '/partials/footer_apotek.php'; ?>



