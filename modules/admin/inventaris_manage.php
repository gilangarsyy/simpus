<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Memastikan hanya Admin yang bisa akses
requireRole(1);

$page_title = "Audit & Pengawasan Stok";
$active_menu = "obat_inventaris";

// Breadcrumbs definition
$breadcrumbs = [
    "Audit & Pengawasan Stok" => null
];

$message = "";
$message_type = "success";

// --- PROSES ACTION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'delete_batch') {
        $id = (int)$_POST['id'];
        $row = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT obat_id FROM inventaris_farmasi WHERE id = $id"));
        if ($row) {
            $obat_id = $row['obat_id'];
            mysqli_query($koneksi, "DELETE FROM inventaris_farmasi WHERE id = $id");
            mysqli_query($koneksi, "UPDATE obat o SET o.stok = (SELECT IFNULL(SUM(current_stock), 0) FROM inventaris_farmasi WHERE obat_id = o.id_obat) WHERE o.id_obat = $obat_id");
            $message = "Batch stok telah dihapus (Audit Correction).";
        }
    }
}

// --- AMBIL DATA STOK ---
$query = "
    SELECT 
        i.*, 
        o.nama_obat, 
        o.id_obat as kode_obat, 
        o.satuan,
        DATEDIFF(i.expiry_date, CURDATE()) as days_to_expiry
    FROM inventaris_farmasi i
    JOIN obat o ON i.obat_id = o.id_obat
    ORDER BY i.expiry_date ASC, o.nama_obat ASC
";
$stocks = mysqli_query($koneksi, $query);

// Ambil list obat untuk dropdown modal
$obats = mysqli_query($koneksi, "SELECT id_obat, nama_obat FROM obat WHERE status = 'aktif' ORDER BY nama_obat ASC");
$obat_list = [];
while($o = mysqli_fetch_assoc($obats)) $obat_list[] = $o;

require_once $ROOT . '/partials/header_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-800 mb-0 text-slate-800">Audit & Pengawasan Stok</h5>
        <p class="text-muted small mb-0">Laporan monitoring saldo stok terintegrasi (Mode Pengawasan).</p>
    </div>
    <div class="d-flex gap-2">
        <a href="../apotik/stok_batch.php" class="btn btn-emerald shadow-sm px-4 fw-bold">
            <i class="bi bi-box-arrow-in-right me-2"></i> Input Stok Terpadu
        </a>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show border-0 shadow-sm mb-4" role="alert" style="border-radius: 15px;">
        <i class="bi bi-info-circle-fill me-2"></i> <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Summary Cards -->
<div class="row g-4 mb-4">
    <?php
    $total_items = mysqli_num_rows($stocks);
    $low_stock = 0;
    $near_expiry = 0;
    $stock_data = [];
    while($s = mysqli_fetch_assoc($stocks)) {
        if ($s['current_stock'] <= 10) $low_stock++;
        if ($s['days_to_expiry'] <= 90 && $s['days_to_expiry'] > 0) $near_expiry++;
        $stock_data[] = $s;
    }
    ?>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm p-4 h-100" style="border-radius: 24px; background: linear-gradient(135deg, #10b981, #059669); color: white;">
            <div class="small fw-bold opacity-75 mb-1">TOTAL BATCH AKTIF</div>
            <div class="h2 fw-900 mb-0"><?= $total_items ?></div>
            <i class="bi bi-boxes position-absolute top-50 end-0 translate-middle-y me-4 opacity-25" style="font-size: 3rem;"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm p-4 h-100" style="border-radius: 24px; background: white;">
            <div class="small fw-bold text-slate-400 mb-1">MENDEKATI KEDALUWARSA (< 90 HARI)</div>
            <div class="h2 fw-900 text-warning mb-0"><?= $near_expiry ?></div>
            <i class="bi bi-exclamation-triangle-fill position-absolute top-50 end-0 translate-middle-y me-4 text-warning opacity-10" style="font-size: 3rem;"></i>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm p-4 h-100" style="border-radius: 24px; background: white;">
            <div class="small fw-bold text-slate-400 mb-1">STOK KRITIS (≤ 10)</div>
            <div class="h2 fw-900 text-danger mb-0"><?= $low_stock ?></div>
            <i class="bi bi-graph-down-arrow position-absolute top-50 end-0 translate-middle-y me-4 text-danger opacity-10" style="font-size: 3rem;"></i>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm" style="border-radius: 24px; overflow: hidden;">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-slate-50">
                <tr>
                    <th class="ps-4 py-3 text-slate-500 fw-bold small">OBAT</th>
                    <th class="py-3 text-slate-500 fw-bold small">BATCH</th>
                    <th class="py-3 text-slate-500 fw-bold small">KEDALUWARSA</th>
                    <th class="py-3 text-slate-500 fw-bold small">STATUS</th>
                    <th class="py-3 text-slate-500 fw-bold small text-end">STOK SAAT INI</th>
                    <th class="pe-4 py-3 text-slate-500 fw-bold small text-center">AKSI</th>
                </tr>
            </thead>
            <tbody>
                <?php if (count($stock_data) === 0): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <i class="bi bi-box-seam fs-1 text-slate-200 mb-2 d-block"></i>
                            <p class="text-slate-400 mb-0">Belum ada catatan stok inventaris.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($stock_data as $s): ?>
                        <?php 
                        $exp_class = 'bg-success';
                        $exp_label = 'Aman';
                        if ($s['days_to_expiry'] <= 0) {
                            $exp_class = 'bg-danger'; $exp_label = 'EXPIRED';
                        } elseif ($s['days_to_expiry'] <= 30) {
                            $exp_class = 'bg-danger'; $exp_label = $s['days_to_expiry'] . ' Hari Lagi';
                        } elseif ($s['days_to_expiry'] <= 90) {
                            $exp_class = 'bg-warning text-white'; $exp_label = $s['days_to_expiry'] . ' Hari Lagi';
                        }
                        
                        $stock_class = 'bg-slate-100 text-slate-700';
                        if ($s['current_stock'] <= 0) $stock_class = 'bg-danger-soft text-danger';
                        elseif ($s['current_stock'] <= 10) $stock_class = 'bg-warning-soft text-warning';
                        ?>
                        <tr>
                            <td class="ps-4">
                                <div class="fw-bold text-slate-800"><?= htmlspecialchars($s['nama_obat']) ?></div>
                                <div class="text-slate-400 small fw-bold" style="font-size: 0.65rem;">ID: <?= htmlspecialchars($s['kode_obat']) ?></div>
                            </td>
                            <td><span class="text-slate-600 fw-bold small"><?= htmlspecialchars($s['batch_number']) ?></span></td>
                            <td>
                                <div class="fw-bold text-slate-700" style="font-size: 0.85rem;"><?= date('d M Y', strtotime($s['expiry_date'])) ?></div>
                            </td>
                            <td>
                                <span class="badge rounded-pill <?= $exp_class ?> fw-bold" style="font-size: 0.6rem; padding: 4px 10px;">
                                    <?= strtoupper($exp_label) ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <span class="badge rounded p-2 fw-900 <?= $stock_class ?>" style="font-size: 0.9rem; min-width: 60px;">
                                    <?= number_format($s['current_stock'], 0) ?>
                                </span>
                                <span class="text-slate-400 small fw-bold ms-1"><?= htmlspecialchars($s['satuan']) ?></span>
                            </td>
                            <td class="pe-4 text-center text-muted small italic">
                                Read-Only Audit
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
// Features moved to Pharmacy Module
</script>

<?php 
$modal_content = ob_get_clean(); 
require_once $ROOT . '/partials/footer_admin.php'; 
?>



