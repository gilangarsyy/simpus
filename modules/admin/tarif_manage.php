<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';
require_once $ROOT . '/app/helpers/log.php';

// Memastikan hanya Admin yang bisa akses
requireRole(1);

$page_title = "Manajemen Master Tarif";
$active_menu = "tarif";

// Breadcrumbs
$breadcrumbs = [
    "Dashboard" => BASE_URL . "/modules/admin/index.php",
    "Master Tarif" => null
];

$success_message = '';
$error_message = '';

// --- PROSES SIMPAN / EDIT / HAPUS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $nama_tindakan = mysqli_real_escape_string($koneksi, trim($_POST['nama_tindakan']));
        $biaya = (float)($_POST['biaya'] ?? 0);
        $is_all_poli = isset($_POST['is_all_poli']) ? 1 : 0;
        $is_bpjs = isset($_POST['is_bpjs']) ? 1 : 0;
        $poli_ids = $_POST['poli_ids'] ?? [];

        if ($id > 0) {
            $query = "UPDATE ref_tarif_tindakan SET nama_tindakan='$nama_tindakan', biaya=$biaya, is_all_poli=$is_all_poli, is_bpjs=$is_bpjs WHERE id=$id";
            $msg = "Berhasil memperbarui tarif tindakan: $nama_tindakan";
        } else {
            $query = "INSERT INTO ref_tarif_tindakan (nama_tindakan, biaya, is_all_poli, is_bpjs) VALUES ('$nama_tindakan', $biaya, $is_all_poli, $is_bpjs)";
            $msg = "Berhasil menambah tarif tindakan baru: $nama_tindakan";
        }

        if (mysqli_query($koneksi, $query)) {
            $tarif_id = ($id > 0) ? $id : mysqli_insert_id($koneksi);
            
            // Sync mapping poliklinik
            mysqli_query($koneksi, "DELETE FROM ref_tarif_poli_mapping WHERE tarif_id=$tarif_id");
            if ($is_all_poli == 0 && !empty($poli_ids)) {
                foreach ($poli_ids as $pid) {
                    $pid = (int)$pid;
                    mysqli_query($koneksi, "INSERT INTO ref_tarif_poli_mapping (tarif_id, poli_id) VALUES ($tarif_id, $pid)");
                }
            }
            
            $success_message = $msg;
            logActivity('MANAGE_TARIF', $msg);
        } else {
            $error_message = "Gagal menyimpan data: " . mysqli_error($koneksi);
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $check = mysqli_query($koneksi, "SELECT id FROM ref_tarif_tindakan WHERE id=$id");
            if (mysqli_num_rows($check) > 0) {
                if (mysqli_query($koneksi, "DELETE FROM ref_tarif_tindakan WHERE id=$id")) {
                    $success_message = "Data tarif berhasil dihapus.";
                    logActivity('DELETE_TARIF', "Menghapus tarif ID #$id");
                } else {
                    $error_message = "Gagal menghapus data: " . mysqli_error($koneksi);
                }
            }
        }
    }
}

// Ambil data poli untuk filter/pilihan
$polis = [];
$res_poli = mysqli_query($koneksi, "SELECT id, nama_poli FROM poli WHERE status_layanan='aktif' ORDER BY nama_poli");
while ($row = mysqli_fetch_assoc($res_poli)) {
    $polis[] = $row;
}

// Query List Tarif
$search = mysqli_real_escape_string($koneksi, $_GET['q'] ?? '');
$filter_poli = !empty($_GET['poli']) ? (int)$_GET['poli'] : 0;

$where = "WHERE 1=1";
if ($search) $where .= " AND rt.nama_tindakan LIKE '%$search%'";
if ($filter_poli) {
    $where .= " AND (rt.is_all_poli = 1 OR EXISTS (SELECT 1 FROM ref_tarif_poli_mapping m WHERE m.tarif_id = rt.id AND m.poli_id = $filter_poli))";
}

$query_tarif = "SELECT rt.*, 
                GROUP_CONCAT(p.nama_poli SEPARATOR ', ') as list_poli,
                GROUP_CONCAT(p.id SEPARATOR ',') as list_poli_ids
                FROM ref_tarif_tindakan rt 
                LEFT JOIN ref_tarif_poli_mapping m ON rt.id = m.tarif_id
                LEFT JOIN poli p ON m.poli_id = p.id 
                $where 
                GROUP BY rt.id
                ORDER BY rt.is_bpjs DESC, rt.nama_tindakan ASC";
$tarifs = mysqli_query($koneksi, $query_tarif);

require_once $ROOT . '/partials/header_admin.php';
?>

<div class="row g-4 mb-4" style="animation: slideUpFadeIn 0.5s ease-out forwards;">
    <div class="col-12">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <div>
                <h1 class="fw-900 text-slate-800 mb-1" style="font-size: 1.5rem; letter-spacing: -0.5px;">Master Tarif Tindakan</h1>
                <p class="text-slate-500 fw-500 small">Kelola standar biaya tindakan medis di seluruh poliklinik.</p>
            </div>
            <button class="btn btn-emerald-soft rounded-pill px-4 py-2 fw-900" data-bs-toggle="modal" data-bs-target="#modalTarif">
                <i class="bi bi-plus-circle-fill me-2"></i> TAMBAH TARIF
            </button>
        </div>
    </div>
</div>

<?php if ($success_message): ?>
<div class="alert alert-emerald alert-dismissible fade show border-0 shadow-sm rounded-4 mb-4 px-4 py-3" role="alert">
    <div class="d-flex align-items-center gap-3">
        <i class="bi bi-check-circle-fill fs-4"></i>
        <div>
            <h6 class="fw-900 mb-0">Berhasil!</h6>
            <p class="mb-0 small"><?= $success_message ?></p>
        </div>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<?php if ($error_message): ?>
<div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-4 mb-4 px-4 py-3" role="alert">
    <div class="d-flex align-items-center gap-3">
        <i class="bi bi-exclamation-triangle-fill fs-4"></i>
        <div>
            <h6 class="fw-900 mb-0">Kesalahan!</h6>
            <p class="mb-0 small"><?= $error_message ?></p>
        </div>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<!-- Filter & Search Card -->
<div class="card card-modular border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
    <div class="card-body p-4 bg-white">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label fw-800 text-slate-600 small text-uppercase" style="letter-spacing: 0.5px;">Cari Tindakan</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0 text-slate-400"><i class="bi bi-search"></i></span>
                    <input type="text" name="q" class="form-control border-start-0 bg-light" placeholder="Ketik nama tindakan..." value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-800 text-slate-600 small text-uppercase" style="letter-spacing: 0.5px;">Filter Unit / Poli</label>
                <select name="poli" class="form-select bg-light">
                    <option value="">Semua Poliklinik</option>
                    <?php foreach ($polis as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= $filter_poli == $p['id'] ? 'selected' : '' ?>><?= htmlspecialchars($p['nama_poli']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <div class="d-grid gap-2 d-md-flex">
                    <button type="submit" class="btn btn-slate-dark rounded-pill px-4 fw-900 flex-grow-1"><i class="bi bi-funnel-fill me-2"></i>FILTER</button>
                    <a href="tarif_manage.php" class="btn btn-light rounded-pill px-3 fw-800"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Data Table -->
<div class="card card-modular border-0 shadow-sm rounded-4 overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-slate-50 border-bottom">
                <tr class="text-slate-500 fw-800" style="font-size: 0.75rem; letter-spacing: 0.5px; text-transform: uppercase;">
                    <th class="ps-4 py-3">No</th>
                    <th class="py-3">Poliklinik</th>
                    <th class="py-3">Nama Tindakan</th>
                    <th class="py-3 text-end">Biaya (Rp)</th>
                    <th class="pe-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="border-0">
                <?php if (mysqli_num_rows($tarifs) > 0): ?>
                    <?php $no = 1; while ($row = mysqli_fetch_assoc($tarifs)): ?>
                        <tr class="border-bottom transition-all">
                            <td class="ps-4 fw-800 text-slate-400 smaller"><?= $no++ ?></td>
                            <td>
                                <span class="badge rounded-pill fw-900 px-3 py-2 <?= $row['is_all_poli'] ? 'bg-slate-200' : 'bg-emerald-200' ?>" style="font-size: 0.65rem; border: 1px solid rgba(0,0,0,0.1); color: #0f172a !important;">
                                    <?php 
                                    if ($row['is_all_poli']) {
                                        echo 'UMUM / SEMUA POLI';
                                    } else {
                                        echo htmlspecialchars($row['list_poli'] ?? 'BELUM DISET');
                                    }
                                    ?>
                                </span>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="fw-800 text-slate-700" style="font-size: 0.9rem; letter-spacing: -0.2px;"><?= htmlspecialchars($row['nama_tindakan']) ?></div>
                                    <?php if ($row['is_bpjs']): ?>
                                        <span class="badge bg-success-soft text-success fw-900 px-2 py-1" style="font-size: 0.55rem;">BPJS</span>
                                    <?php else: ?>
                                        <span class="fw-900" style="font-size: 0.65rem; color: #dc2626;">(Non-BPJS)</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-end fw-900 text-emerald-700 pe-4" style="font-size: 0.95rem;">
                                Rp <?= number_format($row['biaya'], 0, ',', '.') ?>
                            </td>
                            <td class="pe-4 py-3 text-center">
                                <div class="d-flex justify-content-center gap-2">
                                    <button class="btn btn-sm btn-icon-soft hover-emerald" 
                                            onclick="editTarif(<?= htmlspecialchars(json_encode($row)) ?>)"
                                            title="Edit Tarif">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <button class="btn btn-sm btn-icon-soft hover-danger" 
                                            onclick="confirmDelete(<?= $row['id'] ?>, '<?= htmlspecialchars($row['nama_tindakan']) ?>')"
                                            title="Hapus Tarif">
                                        <i class="bi bi-trash3-fill"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="5" class="py-5 text-center">
                            <div class="py-4">
                                <div class="avatar-box mx-auto mb-3" style="width: 64px; height: 64px; background: #f8fafc; border-radius: 24px; color: #cbd5e1;">
                                    <i class="bi bi-cash-stack fs-2"></i>
                                </div>
                                <p class="text-slate-400 fw-800 smaller">Data tarif tidak ditemukan atau belum ada data.</p>
                                <button class="btn btn-emerald-soft rounded-pill px-4 mt-2 fw-900" data-bs-toggle="modal" data-bs-target="#modalTarif">TAMBAH DATA PERTAMA</button>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php ob_start(); ?>

<!-- Modal Tarif -->
<div class="modal fade" id="modalTarif" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-0 p-4 pb-0">
                <h5 class="modal-title fw-900 text-slate-800" id="modalTitle">Tambah Tarif Baru</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="id" id="form_id">
                    
                    <div class="mb-4">
                        <label class="form-label fw-800 text-slate-600 small text-uppercase d-block mb-2">Berlaku di Poliklinik</label>
                        <div class="p-3 rounded-3 border bg-light">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="is_all_poli" id="form_all_poli" value="1" onchange="togglePoliCheckboxes(this.checked)">
                                <label class="form-check-label fw-800 text-slate-800" for="form_all_poli">
                                    Berlaku untuk SEMUA Poliklinik
                                </label>
                            </div>
                            <hr class="my-2 text-slate-300">
                            <div id="poli_checkboxes_container" class="row row-cols-2 g-2">
                                <?php foreach($polis as $p): ?>
                                    <div class="col">
                                        <div class="form-check">
                                            <input class="form-check-input poli-checkbox" type="checkbox" name="poli_ids[]" value="<?= $p['id'] ?>" id="poli_<?= $p['id'] ?>">
                                            <label class="form-check-label smaller fw-600" for="poli_<?= $p['id'] ?>">
                                                <?= htmlspecialchars($p['nama_poli']) ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <small class="text-muted small mt-2 d-block">Centang "Semua Poliklinik" untuk tarif umum, atau pilih unit spesifik.</small>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-800 text-slate-600 small text-uppercase">Nama Tindakan Medis</label>
                        <input type="text" name="nama_tindakan" id="form_nama" class="form-control bg-light rounded-3 py-2" required placeholder="Contoh: Cabut Gigi, Pasang Infus, dll">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-800 text-slate-600 small text-uppercase">Besaran Biaya (Rp)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0 fw-bold">Rp</span>
                            <input type="number" name="biaya" id="form_biaya" class="form-control bg-light border-start-0 py-2 fw-bold" required min="0" step="500">
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="form-check p-3 rounded-3 border bg-light">
                            <input class="form-check-input" type="checkbox" name="is_bpjs" id="form_is_bpjs" value="1" checked>
                            <label class="form-check-label fw-800 text-slate-800" for="form_is_bpjs">
                                <i class="bi bi-shield-check text-success me-1"></i> Ditanggung BPJS Kesehatan
                            </label>
                            <small class="text-muted d-block mt-1">Centang jika tindakan ini termasuk dalam cakupan Jaminan Kesehatan Nasional.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4 fw-800" data-bs-toggle="modal" data-bs-target="#modalTarif">BATAL</button>
                    <button type="submit" class="btn btn-emerald-soft rounded-pill px-5 fw-900 border-0">SIMPAN DATA</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Delete -->
<form id="deleteForm" method="POST">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" id="deleteId">
</form>

<?php 
$modal_content = ob_get_clean(); 
?>

<script>
function togglePoliCheckboxes(isAll) {
    const checkboxes = document.querySelectorAll('.poli-checkbox');
    checkboxes.forEach(cb => {
        cb.disabled = isAll;
        if (isAll) cb.checked = false;
    });
}

function editTarif(data) {
    document.getElementById('modalTitle').textContent = 'Edit Data Tarif';
    document.getElementById('form_id').value = data.id;
    document.getElementById('form_nama').value = data.nama_tindakan;
    document.getElementById('form_biaya').value = data.biaya;
    
    const isAll = parseInt(data.is_all_poli) === 1;
    document.getElementById('form_all_poli').checked = isAll;
    togglePoliCheckboxes(isAll);
    
    // Set BPJS status
    document.getElementById('form_is_bpjs').checked = parseInt(data.is_bpjs) === 1;
    
    // Clear checkboxes first
    document.querySelectorAll('.poli-checkbox').forEach(cb => cb.checked = false);
    
    if (!isAll && data.list_poli_ids) {
        const ids = data.list_poli_ids.split(',');
        ids.forEach(id => {
            const cb = document.getElementById('poli_' + id);
            if (cb) cb.checked = true;
        });
    }
    
    var myModal = new bootstrap.Modal(document.getElementById('modalTarif'));
    myModal.show();
}

// Reset modal on close
document.getElementById('modalTarif').addEventListener('hidden.bs.modal', function () {
    document.getElementById('modalTitle').textContent = 'Tambah Tarif Baru';
    document.getElementById('form_id').value = '';
    document.getElementById('form_nama').value = '';
    document.getElementById('form_biaya').value = '';
    document.getElementById('form_all_poli').checked = false;
    document.getElementById('form_is_bpjs').checked = true; // Default BPJS = true
    document.querySelectorAll('.poli-checkbox').forEach(cb => {
        cb.checked = false;
        cb.disabled = false;
    });
});

function confirmDelete(id, name) {
    Swal.fire({
        title: '<div class="text-slate-800 fw-900" style="font-size: 1.3rem; letter-spacing: -0.5px;">Hapus Tarif Tindakan?</div>',
        html: `<p class="text-slate-500 fw-600 mb-0">Apakah Anda yakin ingin menghapus tarif untuk <b>${name}</b>?</p><p class="small text-danger mt-2 fw-bold">Tindakan ini tidak dapat dibatalkan.</p>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#f1f5f9',
        confirmButtonText: '<span style="font-weight: 800; letter-spacing: 0.5px; text-transform: uppercase; font-size: 0.8rem;">Ya, Hapus!</span>',
        cancelButtonText: '<span style="font-weight: 800; letter-spacing: 0.5px; text-transform: uppercase; font-size: 0.8rem; color: #64748b;">Batal</span>',
        customClass: {
            popup: 'rounded-4 border-0 shadow-lg',
            confirmButton: 'rounded-pill px-4 py-2',
            cancelButton: 'rounded-pill px-4 py-2'
        }
    }).then((result) => {
        if (result.isConfirmed) {
            document.getElementById('deleteId').value = id;
            document.getElementById('deleteForm').submit();
        }
    });
}
</script>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>
