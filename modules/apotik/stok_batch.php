<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Auth Check (Apotek = 5, Admin = 1)
if (!isset($_SESSION['role_id']) || ($_SESSION['role_id'] != 5 && $_SESSION['role_id'] != 1)) {
    header("Location: ../../index.php");
    exit;
}

$page_title = "Smart Inventory Farmasi";
$active_menu = "obat";

// --- SMART ACTION HANDLER (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'terima_stok') {
        $obat_id = (int)$_POST['obat_id'];
        $batch = mysqli_real_escape_string($koneksi, $_POST['batch_number']);
        $qty = (int)$_POST['qty'];
        $exp = $_POST['expiry_date'];
        if ($obat_id > 0 && $qty > 0) {
            $q = "INSERT INTO inventaris_farmasi (obat_id, batch_number, expiry_date, quantity_in, quantity_out, created_at) VALUES ($obat_id, '$batch', '$exp', $qty, 0, NOW())";
            if (mysqli_query($koneksi, $q)) {
                mysqli_query($koneksi, "UPDATE obat o SET o.stok = (SELECT IFNULL(SUM(current_stock), 0) FROM inventaris_farmasi WHERE obat_id = o.id_obat) WHERE o.id_obat = $obat_id");
                $_SESSION['success_msg'] = "Stok Baru Berhasil Dicatat.";
            }
        }
    }
    elseif ($action === 'add_master') {
        $nama = mysqli_real_escape_string($koneksi, trim($_POST['nama_obat']));
        $satuan = mysqli_real_escape_string($koneksi, trim($_POST['satuan']));
        $harga = (float)$_POST['harga'];
        $kategori = mysqli_real_escape_string($koneksi, trim($_POST['kategori']));
        $stok_min = (int)$_POST['stok_minimal'];
        $bpjs = isset($_POST['is_formularium_bpjs']) ? 1 : 0;
        $q = "INSERT INTO obat (nama_obat, satuan, harga, kategori, stok_minimal, is_formularium_bpjs, status) VALUES ('$nama', '$satuan', $harga, '$kategori', $stok_min, $bpjs, 'aktif')";
        if (mysqli_query($koneksi, $q)) $_SESSION['success_msg'] = "Jenis Obat Baru Berhasil Didaftarkan.";
    }
    elseif ($action === 'edit_master') {
        $id = (int)$_POST['id_obat'];
        $nama = mysqli_real_escape_string($koneksi, trim($_POST['nama_obat']));
        $satuan = mysqli_real_escape_string($koneksi, trim($_POST['satuan']));
        $harga = (float)$_POST['harga'];
        $kategori = mysqli_real_escape_string($koneksi, trim($_POST['kategori']));
        $stok_min = (int)$_POST['stok_minimal'];
        $bpjs = isset($_POST['is_formularium_bpjs']) ? 1 : 0;
        $q = "UPDATE obat SET nama_obat='$nama', satuan='$satuan', harga=$harga, kategori='$kategori', stok_minimal=$stok_min, is_formularium_bpjs=$bpjs WHERE id_obat=$id";
        if (mysqli_query($koneksi, $q)) $_SESSION['success_msg'] = "Data Master Obat Berhasil Diperbarui.";
    }
    elseif ($action === 'delete') {
        $id = (int)$_POST['id_obat'];
        $check = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) as total FROM inventaris_farmasi WHERE obat_id=$id"));
        if($check['total'] > 0) {
            mysqli_query($koneksi, "UPDATE obat SET status='non-aktif' WHERE id_obat=$id");
            $_SESSION['success_msg'] = "Obat dinonaktifkan.";
        } else {
            mysqli_query($koneksi, "DELETE FROM obat WHERE id_obat=$id");
            $_SESSION['success_msg'] = "Obat dihapus permanen.";
        }
    }
    elseif ($action === 'delete_batch') {
        $batch_id = (int)$_POST['batch_id'];
        $obat_id = (int)$_POST['obat_id'];
        $batch_info = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT quantity_out FROM inventaris_farmasi WHERE id=$batch_id"));
        if ($batch_info && $batch_info['quantity_out'] > 0) {
            $_SESSION['success_msg'] = "Gagal: Batch sudah digunakan.";
        } else {
            if (mysqli_query($koneksi, "DELETE FROM inventaris_farmasi WHERE id=$batch_id")) {
                mysqli_query($koneksi, "UPDATE obat o SET o.stok = (SELECT IFNULL(SUM(current_stock), 0) FROM inventaris_farmasi WHERE obat_id = o.id_obat) WHERE o.id_obat = $obat_id");
                $_SESSION['success_msg'] = "Batch berhasil dihapus.";
            }
        }
    }
    header("Location: stok_batch.php");
    exit;
}

$message = $_SESSION['success_msg'] ?? "";
unset($_SESSION['success_msg']);

// --- AJAX FRAGMENT HANDLER ---
$is_ajax = isset($_GET['ajax']);
$search = mysqli_real_escape_string($koneksi, $_GET['q'] ?? '');
$page = (int)($_GET['p'] ?? 1);
$limit = 10;
$offset = ($page - 1) * $limit;

$where_clause = "WHERE status='aktif'";
if ($search) { $where_clause .= " AND (nama_obat LIKE '%$search%' OR kategori LIKE '%$search%')"; }

$total_rows_res = mysqli_query($koneksi, "SELECT COUNT(*) as total FROM obat $where_clause");
$total_rows = ($total_rows_res) ? mysqli_fetch_assoc($total_rows_res)['total'] : 0;
$total_pages = ceil($total_rows / $limit);
if ($page > $total_pages && $total_pages > 0) $page = $total_pages;

$q_master = mysqli_query($koneksi, "SELECT * FROM obat $where_clause ORDER BY nama_obat ASC LIMIT $limit OFFSET $offset");

if ($is_ajax) {
    echo '<!-- TABLE_START -->';
    if ($total_rows > 0) {
        while($o = mysqli_fetch_assoc($q_master)) {
            $oid = $o['id_obat']; $is_low = $o['stok'] <= $o['stok_minimal'];
            $q_lots = mysqli_query($koneksi, "SELECT * FROM inventaris_farmasi WHERE obat_id=$oid AND current_stock > 0 ORDER BY expiry_date ASC");
            $has_lots = mysqli_num_rows($q_lots) > 0;
            echo '<tr class="rak-row">
                    <td class="ps-5 py-3"><div class="d-flex align-items-center gap-3"><div class="p-2 bg-emerald-light rounded-3 text-emerald"><i class="bi bi-capsule fs-5"></i></div>
                    <div><div class="fw-bold text-dark fs-6 mb-0">'.$o['nama_obat'].'</div><small class="text-muted text-uppercase fw-bold" style="font-size: 0.6rem;">'.$o['satuan'].' | BPJS: '.($o['is_formularium_bpjs']?'YA':'TIDAK').'</small></div></div></td>
                    <td class="text-center"><span class="badge-status bg-emerald-light text-emerald text-uppercase">'.($o['kategori']?:'UMUM').'</span></td>
                    <td class="text-center fw-bold text-dark small">Rp '.number_format($o['harga'], 0, ',', '.').'</td>
                    <td class="text-center"><div class="px-3 py-1 rounded-3 fw-bold fs-5 '.($is_low?'bg-danger bg-opacity-10 text-danger':'bg-emerald bg-opacity-10 text-emerald').'">'.number_format($o['stok'], 0).'<div style="font-size: 0.55rem;" class="text-muted fw-bold text-uppercase">Min: '.$o['stok_minimal'].'</div></div></td>
                    <td class="pe-5 text-center"><div class="dropdown"><button class="btn btn-light btn-sm border rounded-pill px-3 fw-bold text-uppercase small shadow-sm dropdown-toggle" data-bs-toggle="dropdown" style="font-size: 0.7rem;">KELOLA</button>
                    <ul class="dropdown-menu dropdown-menu-end rounded-4 border-0 shadow-lg p-2">
                        <li><button class="dropdown-item py-2 fw-bold text-success rounded-3" onclick=\'openIntakeModal('.json_encode($o).')\'><i class="bi bi-box-arrow-in-down me-2"></i> Terima Barang</button></li>
                        <li><button class="dropdown-item py-2 fw-bold text-primary rounded-3" onclick=\'openEditMaster('.json_encode($o).')\'><i class="bi bi-pencil-square me-2"></i> Edit Master</button></li>
                        <li><button class="dropdown-item py-2 fw-bold text-dark rounded-3" onclick="toggleLots(\''.$oid.'\')"><i class="bi bi-layers me-2"></i> Lihat Batch</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><button class="dropdown-item py-2 fw-bold text-danger rounded-3" onclick="confirmDelete('.$oid.', \''.addslashes($o['nama_obat']).'\')"><i class="bi bi-trash3 me-2"></i> Hapus Jenis</button></li>
                    </ul></div></td></tr>';
            if($has_lots) {
                echo '<tr id="lots-'.$oid.'" class="d-none" style="background: rgba(16, 185, 129, 0.02);"><td colspan="5" class="p-0 border-0"><div class="px-5 py-4 border-start border-4 border-emerald ms-5 my-2"><div class="row g-2">';
                while($l = mysqli_fetch_assoc($q_lots)) {
                    $days = (strtotime($l['expiry_date']) - time()) / (60 * 60 * 24);
                    $status_color = ($days < 0) ? 'text-danger border-danger' : (($days < 90) ? 'text-warning border-warning' : 'text-emerald border-emerald');
                    echo '<div class="col-md-2"><div class="p-2 bg-white border rounded-3 shadow-sm h-100 '.$status_color.' bg-opacity-10" style="font-size: 0.75rem;"><div class="d-flex justify-content-between align-items-start mb-2"><div class="fw-bold mb-1">#'.$l['batch_number'].'</div>
                    <button class="btn btn-link link-danger p-0 m-0" onclick="confirmDeleteBatch('.$l['id'].', '.$oid.', \''.$l['batch_number'].'\', '.$l['quantity_out'].')" title="Hapus"><i class="bi bi-trash-fill small"></i></button></div>
                    <div class="text-muted fw-bold">Stok: '.number_format($l['current_stock'], 0).'</div><div class="fw-bold '.($days < 90 ? 'text-danger' : 'text-dark').'">Exp: '.date('d/m/y', strtotime($l['expiry_date'])).'</div></div></div>';
                }
                echo '</div></div></td></tr>';
            }
        }
    } else { echo '<tr><td colspan="5" class="text-center py-5 text-muted small fw-bold">Tidak ada data obat yang ditemukan.</td></tr>'; }
    echo '<!-- TABLE_END -->';

    echo '<!-- PAGI_START -->';
    echo '<nav class="d-flex justify-content-between align-items-center w-100">';
    if ($total_rows > 0) {
        echo '<small class="text-muted fw-bold">Menampilkan '.($offset + 1).' - '.min($offset + $limit, $total_rows).' dari '.$total_rows.' Produk</small>';
    } else {
        echo '<small class="text-muted fw-bold">Tidak ada data untuk ditampilkan</small>';
    }
    echo '<ul class="pagination pagination-sm mb-0">';
    echo '<li class="page-item '.($page <= 1 ? 'disabled' : '').'"><a class="page-link shadow-sm" href="javascript:void(0)" onclick="goToPage('.($page - 1).')"><i class="bi bi-chevron-left"></i></a></li>';
    if ($total_pages > 0) {
        $start_p = max(1, $page-1); $end_p = min($total_pages, $page+1);
        for ($i=$start_p; $i<=$end_p; $i++) {
            echo '<li class="page-item '.($page == $i ? 'active' : '').'"><a class="page-link shadow-sm" href="javascript:void(0)" onclick="goToPage('.$i.')">'.$i.'</a></li>';
        }
    } else { echo '<li class="page-item active"><a class="page-link shadow-sm">1</a></li>'; }
    echo '<li class="page-item '.($page >= $total_pages || $total_pages == 0 ? 'disabled' : '').'"><a class="page-link shadow-sm" href="javascript:void(0)" onclick="goToPage('.($page + 1).')"><i class="bi bi-chevron-right"></i></a></li></ul>';
    echo '</nav>';
    echo '<!-- PAGI_END -->';
    exit;
}

// 1. Fetch Alert Data (Top Priority)
$limit_alert = 90; // Days
$q_expired_list = mysqli_query($koneksi, "SELECT DISTINCT o.nama_obat, i.expiry_date, i.batch_number 
    FROM obat o JOIN inventaris_farmasi i ON o.id_obat = i.obat_id 
    WHERE i.expiry_date <= DATE_ADD(CURDATE(), INTERVAL $limit_alert DAY) AND i.current_stock > 0 
    ORDER BY i.expiry_date ASC LIMIT 3");

$q_stock_list = mysqli_query($koneksi, "SELECT nama_obat, stok, stok_minimal FROM obat WHERE stok <= stok_minimal AND status='aktif' ORDER BY stok ASC LIMIT 3");

require_once $ROOT . '/partials/header_apotek.php';
?>

<style>
    :root { --emerald: #10b981; --emerald-dark: #059669; --emerald-light: #d1fae5; }
    .fw-800 { font-weight: 700; } .fw-900 { font-weight: 800; }
    .card-hub { border-radius: 16px; border: none; box-shadow: 0 5px 20px rgba(0,0,0,0.03); }
    .btn-emerald { background: var(--emerald); color: white; border: none; transition: 0.3s; font-weight: 600; }
    .btn-emerald:hover { background: var(--emerald-dark); color: white; transform: translateY(-1px); }
    .badge-status { font-size: 0.65rem; padding: 4px 10px; border-radius: 50px; font-weight: 700; }
    .table-rak thead { background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
    .table-rak tr { transition: 0.2s; } .table-rak tr:hover { background: #f8fafc; }
    .modal-content-smart { border-radius: 20px; border: none; overflow: hidden; }
    .letter-spacing-1 { letter-spacing: 0.5px; }
    .pagination .page-item.active .page-link { background: var(--emerald); color: white; border-color: var(--emerald); }
    .table-scroll-container { height: 500px; overflow-y: auto; overflow-x: auto; background: #fff; position: relative; }
    .table-rak thead th { position: sticky; top: 0; background: #f8fafc; z-index: 10; border-bottom: 2px solid #e2e8f0; }
    #searchLoader { display: none; }
</style>

<div class="container-fluid px-5 py-5 animate-up">
    
    <!-- SMART ALERT HUB -->
    <?php if (mysqli_num_rows($q_expired_list) > 0 || mysqli_num_rows($q_stock_list) > 0): ?>
    <div class="row g-3 mb-5">
        <div class="col-12">
            <div class="card card-hub bg-white border-start border-5 border-danger p-0 overflow-hidden shadow">
                <div class="row g-0">
                    <div class="col-md-auto bg-danger d-flex align-items-center px-4 py-3">
                        <i class="bi bi-exclamation-triangle-fill fs-2 text-white"></i>
                    </div>
                    <div class="col-md p-4">
                        <div class="row g-4">
                            <?php if (mysqli_num_rows($q_expired_list) > 0): ?>
                            <div class="col-md-6 border-end">
                                <h6 class="fw-bold text-danger text-uppercase small letter-spacing-1 mb-3"><i class="bi bi-calendar-x me-2"></i> PERINGATAN KADALUARSA (90 HARI)</h6>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php while($ex = mysqli_fetch_assoc($q_expired_list)): 
                                        $d = (strtotime($ex['expiry_date']) - time()) / 86400;
                                        ?>
                                        <div class="bg-light p-2 rounded-3 border d-flex align-items-center gap-2" style="font-size: 0.75rem;">
                                            <div class="fw-bold text-dark"><?= $ex['nama_obat'] ?></div>
                                            <span class="badge rounded-pill <?= $d < 0 ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= $d < 0 ? 'EXPIRED' : floor($d).' hari' ?></span>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if (mysqli_num_rows($q_stock_list) > 0): ?>
                            <div class="col-md-6">
                                <h6 class="fw-bold text-danger text-uppercase small letter-spacing-1 mb-3"><i class="bi bi-graph-down-arrow me-2"></i> PERINGATAN STOK KRITIS</h6>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php while($st = mysqli_fetch_assoc($q_stock_list)): ?>
                                        <div class="bg-light p-2 rounded-3 border d-flex align-items-center gap-2" style="font-size: 0.75rem;">
                                            <div class="fw-bold text-dark"><?= $st['nama_obat'] ?></div>
                                            <span class="badge bg-danger rounded-pill">Sisa: <?= $st['stok'] ?></span>
                                        </div>
                                    <?php endwhile; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-1 text-uppercase letter-spacing-1">Inventory Rak</h4>
            <p class="text-muted small mb-0">Kelola stok dan data master obat secara instan.</p>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <div id="searchLoader" class="spinner-border spinner-border-sm text-emerald me-2" role="status"></div>
            <div class="input-group shadow-sm" style="max-width: 280px; border-radius: 10px; overflow: hidden;">
                <span class="input-group-text bg-white border-0"><i class="bi bi-search text-emerald"></i></span>
                <input type="text" id="smartLiveSearch" class="form-control border-0 py-1 small" placeholder="Ketik nama obat..." oninput="liveSearch(this.value)" autocomplete="off">
            </div>
            <button class="btn btn-emerald rounded-pill px-4 btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#modalMaster" onclick="resetMasterModal()">
                <i class="bi bi-plus-lg me-1"></i> DAFTAR JENIS BARU
            </button>
        </div>
    </div>

    <!-- MAIN RAK TABLE -->
    <div class="card card-hub overflow-hidden border mb-4">
        <div class="table-scroll-container">
            <table class="table table-rak align-middle mb-0" id="rakTable">
                <thead>
                    <tr class="text-secondary small fw-bold text-uppercase letter-spacing-1">
                        <th class="ps-5 py-3 border-0" style="width: 40%;">Nama Produk / Sediaan</th>
                        <th class="py-3 text-center border-0">Kategori</th>
                        <th class="py-3 text-center border-0">Harga Jual</th>
                        <th class="py-3 text-center border-0">Saldo Rak</th>
                        <th class="pe-5 py-3 text-center border-0">Aksi Pintar</th>
                    </tr>
                </thead>
                <tbody id="inventoryBody">
                    <?php 
                    if (mysqli_num_rows($q_master) > 0) {
                        while($o = mysqli_fetch_assoc($q_master)) {
                            $oid = $o['id_obat']; $is_low = $o['stok'] <= $o['stok_minimal'];
                            $q_lots = mysqli_query($koneksi, "SELECT * FROM inventaris_farmasi WHERE obat_id=$oid AND current_stock > 0 ORDER BY expiry_date ASC");
                            $has_lots = mysqli_num_rows($q_lots) > 0;
                            ?>
                            <tr class="rak-row">
                                <td class="ps-5 py-3"><div class="d-flex align-items-center gap-3"><div class="p-2 bg-emerald-light rounded-3 text-emerald"><i class="bi bi-capsule fs-5"></i></div>
                                <div><div class="fw-bold text-dark fs-6 mb-0"><?= $o['nama_obat'] ?></div><small class="text-muted text-uppercase fw-bold" style="font-size: 0.6rem;"><?= $o['satuan'] ?> | BPJS: <?= $o['is_formularium_bpjs'] ? 'YA' : 'TIDAK' ?></small></div></div></td>
                                <td class="text-center"><span class="badge-status bg-emerald-light text-emerald text-uppercase"><?= $o['kategori'] ?: 'UMUM' ?></span></td>
                                <td class="text-center fw-bold text-dark small">Rp <?= number_format($o['harga'], 0, ',', '.') ?></td>
                                <td class="text-center"><div class="px-3 py-1 rounded-3 fw-bold fs-5 <?= $is_low ? 'bg-danger bg-opacity-10 text-danger' : 'bg-emerald bg-opacity-10 text-emerald' ?>"><?= number_format($o['stok'], 0) ?><div style="font-size: 0.55rem;" class="text-muted fw-bold text-uppercase">Min: <?= $o['stok_minimal'] ?></div></div></td>
                                <td class="pe-5 text-center"><div class="dropdown"><button class="btn btn-light btn-sm border rounded-pill px-3 fw-bold text-uppercase small shadow-sm dropdown-toggle" data-bs-toggle="dropdown" style="font-size: 0.7rem;">KELOLA</button>
                                <ul class="dropdown-menu dropdown-menu-end rounded-4 border-0 shadow-lg p-2">
                                    <li><button class="dropdown-item py-2 fw-bold text-success rounded-3" onclick='openIntakeModal(<?= json_encode($o) ?>)'><i class="bi bi-box-arrow-in-down me-2"></i> Terima Barang</button></li>
                                    <li><button class="dropdown-item py-2 fw-bold text-primary rounded-3" onclick='openEditMaster(<?= json_encode($o) ?>)'><i class="bi bi-pencil-square me-2"></i> Edit Master</button></li>
                                    <li><button class="dropdown-item py-2 fw-bold text-dark rounded-3" onclick="toggleLots('<?= $oid ?>')"><i class="bi bi-layers me-2"></i> Lihat Batch</button></li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li><button class="dropdown-item py-2 fw-bold text-danger rounded-3" onclick="confirmDelete(<?= $oid ?>, '<?= addslashes($o['nama_obat']) ?>')"><i class="bi bi-trash3 me-2"></i> Hapus Jenis</button></li>
                                </ul></div></td>
                            </tr>
                            <?php if($has_lots): ?>
                                <tr id="lots-<?= $oid ?>" class="d-none" style="background: rgba(16, 185, 129, 0.02);"><td colspan="5" class="p-0 border-0"><div class="px-5 py-4 border-start border-4 border-emerald ms-5 my-2"><div class="row g-2">
                                    <?php while($l = mysqli_fetch_assoc($q_lots)): 
                                        $days = (strtotime($l['expiry_date']) - time()) / (60 * 60 * 24);
                                        $status_color = ($days < 0) ? 'text-danger border-danger' : (($days < 90) ? 'text-warning border-warning' : 'text-emerald border-emerald'); ?>
                                        <div class="col-md-2"><div class="p-2 bg-white border rounded-3 shadow-sm h-100 <?= $status_color ?> bg-opacity-10" style="font-size: 0.75rem;"><div class="d-flex justify-content-between align-items-start mb-2"><div class="fw-bold mb-1">#<?= $l['batch_number'] ?></div>
                                        <button class="btn btn-link link-danger p-0 m-0" onclick="confirmDeleteBatch(<?= $l['id'] ?>, <?= $oid ?>, '<?= $l['batch_number'] ?>', <?= $l['quantity_out'] ?>)" title="Hapus"><i class="bi bi-trash-fill small"></i></button></div>
                                        <div class="text-muted fw-bold">Stok: <?= number_format($l['current_stock'], 0) ?></div><div class="fw-bold <?= $days < 90 ? 'text-danger' : 'text-dark' ?>">Exp: <?= date('d/m/y', strtotime($l['expiry_date'])) ?></div></div></div>
                                    <?php endwhile; ?>
                                </div></div></td></tr>
                            <?php endif; ?>
                            <?php 
                        }
                    } else { ?> <tr><td colspan="5" class="text-center py-5 text-muted small fw-bold">Tidak ada data obat yang ditemukan.</td></tr> <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- PAGINATION UI -->
    <div id="paginationContainer" style="min-height: 40px;">
        <nav class="d-flex justify-content-between align-items-center w-100">
            <?php if ($total_rows > 0): ?>
                <small class="text-muted fw-bold">Menampilkan <?= ($offset + 1) ?> - <?= min($offset + $limit, $total_rows) ?> dari <?= $total_rows ?> Produk</small>
            <?php else: ?>
                <small class="text-muted fw-bold">Tidak ada data untuk ditampilkan</small>
            <?php endif; ?>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link shadow-sm" href="javascript:void(0)" onclick="goToPage(<?= $page - 1 ?>)"><i class="bi bi-chevron-left"></i></a>
                </li>
                <?php if ($total_pages > 0): ?>
                    <?php $sp = max(1, $page-1); $ep = min($total_pages, $page+1); for ($i=$sp;$i<=$ep;$i++): ?>
                        <li class="page-item <?= ($page == $i) ? 'active' : '' ?>"><a class="page-link shadow-sm" href="javascript:void(0)" onclick="goToPage(<?= $i ?>)"><?= $i ?></a></li>
                    <?php endfor; ?>
                <?php else: ?>
                    <li class="page-item active"><a class="page-link shadow-sm">1</a></li>
                <?php endif; ?>
                <li class="page-item <?= ($page >= $total_pages || $total_pages == 0) ? 'disabled' : '' ?>">
                    <a class="page-link shadow-sm" href="javascript:void(0)" onclick="goToPage(<?= $page + 1 ?>)"><i class="bi bi-chevron-right"></i></a>
                </li>
            </ul>
        </nav>
    </div>
</div>

<!-- MODALS -->
<div class="modal fade" id="modalIntake" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content modal-content-smart shadow-lg"><div class="modal-header bg-emerald text-white p-4 border-0"><h5 class="fw-bold mb-0 text-uppercase small">Terima Barang</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
    <form method="POST"><input type="hidden" name="action" value="terima_stok"><input type="hidden" name="obat_id" id="intakeId"><div class="modal-body p-4 bg-light bg-opacity-50"><div class="p-3 bg-white rounded-3 shadow-sm border mb-4 text-center"><small class="text-muted fw-bold text-uppercase" style="font-size: 0.6rem;">Obat:</small><div class="h5 fw-bold text-emerald mb-0" id="intakeName">---</div><div class="badge bg-emerald-light text-emerald rounded-pill px-3 mt-1" id="intakeSatuan">---</div></div>
    <div class="row g-3 mb-4"><div class="col-6"><label class="small fw-bold">Batch</label><input type="text" name="batch_number" class="form-control text-center fw-bold" required></div><div class="col-6"><label class="small fw-bold">Exp</label><input type="date" name="expiry_date" class="form-control" min="<?= date('Y-m-d') ?>" required></div></div>
    <div class="mb-2"><label class="small fw-bold">Qty</label><div class="input-group"><input type="number" name="qty" class="form-control fs-5 text-center fw-bold" required><span class="input-group-text bg-white" id="intakeLabelSatuan">---</span></div></div></div>
    <div class="modal-footer p-4 border-0"><button type="submit" class="btn btn-emerald w-100 py-3 rounded-pill fw-bold">SIMPAN PENERIMAAN</button></div></form></div></div>
</div>

<div class="modal fade" id="modalMaster" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content modal-content-smart shadow-lg"><div class="modal-header bg-dark text-white p-4 border-0"><h5 class="fw-bold mb-0 text-uppercase small" id="masterTitle">Master Obat</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
    <form method="POST"><input type="hidden" name="action" id="masterAction" value="add_master"><input type="hidden" name="id_obat" id="masterId"><div class="modal-body p-4"><div class="mb-3"><label class="small fw-bold">Nama Obat</label><input type="text" name="nama_obat" id="masterNama" class="form-control" required></div>
    <div class="row g-3 mb-3"><div class="col-6"><label class="small fw-bold">Satuan</label><input type="text" name="satuan" id="masterSatuan" class="form-control" required></div><div class="col-6"><label class="small fw-bold">Kategori</label><input type="text" name="kategori" id="masterKategori" class="form-control"></div></div>
    <div class="row g-3 mb-4"><div class="col-6"><label class="small fw-bold">Harga</label><input type="number" name="harga" id="masterHarga" class="form-control"></div><div class="col-6"><label class="small fw-bold">Min Stok</label><input type="number" name="stok_minimal" id="masterStokMin" class="form-control"></div></div>
    <div class="form-check form-switch p-3 bg-light rounded-4"><input class="form-check-input ms-0 me-3" type="checkbox" name="is_formularium_bpjs" id="masterBpjs"><label class="small fw-bold" for="masterBpjs">Formularium BPJS</label></div></div>
    <div class="modal-footer p-4 border-0"><button type="submit" class="btn btn-dark w-100 py-3 rounded-pill fw-bold" id="masterSubmit">SIMPAN</button></div></form></div></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
let searchTimer;
let currentSearch = "";
let currentPage = 1;

function liveSearch(query) {
    currentSearch = query;
    currentPage = 1;
    clearTimeout(searchTimer);
    document.getElementById('searchLoader').style.display = 'inline-block';
    searchTimer = setTimeout(() => { performAjaxSearch(); }, 300);
}

function goToPage(p) {
    if (p < 1) return;
    currentPage = p;
    performAjaxSearch();
}

function performAjaxSearch() {
    const url = `stok_batch.php?ajax=1&q=${encodeURIComponent(currentSearch)}&p=${currentPage}`;
    fetch(url)
    .then(r => r.text())
    .then(html => {
        const tableContent = html.split('<!-- TABLE_START -->')[1].split('<!-- TABLE_END -->')[0];
        const pagiContent = html.split('<!-- PAGI_START -->')[1].split('<!-- PAGI_END -->')[0];
        document.getElementById('inventoryBody').innerHTML = tableContent;
        document.getElementById('paginationContainer').innerHTML = pagiContent;
        document.getElementById('searchLoader').style.display = 'none';
        const newUrl = currentSearch ? `?q=${encodeURIComponent(currentSearch)}&p=${currentPage}` : `?p=${currentPage}`;
        window.history.replaceState({path:newUrl}, '', newUrl);
    })
    .catch(() => { document.getElementById('searchLoader').style.display = 'none'; });
}

function toggleLots(id) { let r = document.getElementById('lots-'+id); if(r) r.classList.toggle('d-none'); }
function openIntakeModal(d) { document.getElementById('intakeId').value = d.id_obat; document.getElementById('intakeName').innerText = d.nama_obat; document.getElementById('intakeSatuan').innerText = d.satuan; document.getElementById('intakeLabelSatuan').innerText = d.satuan; new bootstrap.Modal(document.getElementById('modalIntake')).show(); }
function openEditMaster(d) { document.getElementById('masterTitle').innerText = "Edit Master Obat"; document.getElementById('masterAction').value = "edit_master"; document.getElementById('masterId').value = d.id_obat; document.getElementById('masterNama').value = d.nama_obat; document.getElementById('masterSatuan').value = d.satuan; document.getElementById('masterKategori').value = d.kategori || ''; document.getElementById('masterHarga').value = d.harga; document.getElementById('masterStokMin').value = d.stok_minimal; document.getElementById('masterBpjs').checked = (d.is_formularium_bpjs == 1); document.getElementById('masterSubmit').innerText = "Update"; new bootstrap.Modal(document.getElementById('modalMaster')).show(); }
function resetMasterModal() { document.getElementById('masterTitle').innerText = "Tambah Obat Baru"; document.getElementById('masterAction').value = "add_master"; document.getElementById('masterId').value = ""; document.getElementById('masterNama').value = ""; document.getElementById('masterSatuan').value = ""; document.getElementById('masterKategori').value = ""; document.getElementById('masterHarga').value = "0"; document.getElementById('masterStokMin').value = "10"; document.getElementById('masterBpjs').checked = true; document.getElementById('masterSubmit').innerText = "Simpan"; }
function confirmDelete(id, name) { Swal.fire({ title: 'Hapus Obat?', text: `Hapus "${name}"?`, icon: 'warning', showCancelButton: true, confirmButtonColor: '#ef4444', confirmButtonText: 'Ya, Hapus', borderRadius: '25px' }).then((r) => { if (r.isConfirmed) { const f = document.createElement('form'); f.method = 'POST'; f.innerHTML = `<input type="hidden" name="action" value="delete"><input type="hidden" name="id_obat" value="${id}">`; document.body.appendChild(f); f.submit(); } }); }
function confirmDeleteBatch(bid, oid, bnm, qo) { if (qo > 0) { Swal.fire({ title: 'Tidak Bisa!', text: 'Batch sudah digunakan.', icon: 'error', borderRadius: '25px' }); return; } Swal.fire({ title: 'Hapus Batch?', text: `Hapus #${bnm}?`, icon: 'warning', showCancelButton: true, confirmButtonColor: '#ef4444', confirmButtonText: 'Ya, Hapus', borderRadius: '25px' }).then((r) => { if (r.isConfirmed) { const f = document.createElement('form'); f.method = 'POST'; f.innerHTML = `<input type="hidden" name="action" value="delete_batch"><input type="hidden" name="batch_id" value="${bid}"><input type="hidden" name="obat_id" value="${oid}">`; document.body.appendChild(f); f.submit(); } }); }
</script>

<?php require_once $ROOT . '/partials/footer_apotek.php'; ?>



