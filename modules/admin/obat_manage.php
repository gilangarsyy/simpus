<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Memastikan hanya Admin yang bisa akses
requireRole(1);

$page_title = "Manajemen Master Obat";
$active_menu = "obat_master";

// Breadcrumbs definition
$breadcrumbs = [
    "Master Obat" => null
];

$message = "";
$message_type = "success";

// --- PROSES ACTION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $nama = trim($_POST['nama_obat'] ?? '');
    $satuan = trim($_POST['satuan'] ?? '');
    $harga = (float)($_POST['harga'] ?? 0);
    $kategori = trim($_POST['kategori'] ?? '');
    $aturan_pakai = trim($_POST['aturan_pakai'] ?? '');

    if ($action === 'add') {
        if ($nama && $satuan) {
            $stmt = mysqli_prepare($koneksi, "INSERT INTO obat (nama_obat, satuan, harga, kategori, aturan_pakai, status) VALUES (?, ?, ?, ?, ?, 'aktif')");
            mysqli_stmt_bind_param($stmt, "ssdss", $nama, $satuan, $harga, $kategori, $aturan_pakai);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Obat baru berhasil ditambahkan.";
            } else {
                $message = "Gagal menambah obat: " . mysqli_error($koneksi);
                $message_type = "danger";
            }
        }
    } elseif ($action === 'edit') {
        $id = (int)$_POST['id'];
        if ($id && $nama && $satuan) {
            $stmt = mysqli_prepare($koneksi, "UPDATE obat SET nama_obat = ?, satuan = ?, harga = ?, kategori = ?, aturan_pakai = ? WHERE id_obat = ?");
            mysqli_stmt_bind_param($stmt, "ssdsis", $nama, $satuan, $harga, $kategori, $aturan_pakai, $id);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Data obat berhasil diperbarui.";
            } else {
                $message = "Gagal memperbarui data: " . mysqli_error($koneksi);
                $message_type = "danger";
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        // Cek apakah ada di inventaris
        $check_inv = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) as total FROM inventaris_farmasi WHERE obat_id = $id"))['total'];
        if ($check_inv > 0) {
            $message = "Obat tidak bisa dihapus karena sudah memiliki riwayat inventaris!";
            $message_type = "danger";
        } else {
            mysqli_query($koneksi, "DELETE FROM obat WHERE id_obat = $id");
            $message = "Data obat telah dihapus.";
        }
    }
}

// --- AMBIL DATA ---
$search = $_GET['q'] ?? '';
$query = "SELECT * FROM obat";
if ($search) {
    $search = mysqli_real_escape_string($koneksi, $search);
    $query .= " WHERE nama_obat LIKE '%$search%' OR kategori LIKE '%$search%'";
}
$query .= " ORDER BY nama_obat ASC";
$obats = mysqli_query($koneksi, $query);

require_once $ROOT . '/partials/header_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-800 mb-0 text-slate-800">Manajemen Master Obat</h5>
        <p class="text-muted small mb-0">Kelola daftar obat yang tersedia di sistem Puskesmas.</p>
    </div>
    <button class="btn btn-action btn-primary shadow-sm px-4" data-bs-toggle="modal" data-bs-target="#modalAddObat">
        <i class="bi bi-plus-square-fill me-2"></i> Tambah Obat
    </button>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show border-0 shadow-sm mb-4" role="alert" style="border-radius: 15px;">
        <i class="bi bi-info-circle-fill me-2"></i> <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Search Bar -->
<div class="card border-0 shadow-sm mb-4" style="border-radius: 20px;">
    <div class="card-body p-3">
        <form method="GET" class="d-flex gap-2">
            <div class="position-relative flex-grow-1">
                <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-slate-400"></i>
                <input type="text" name="q" class="form-control border-0 bg-slate-50 ps-5 py-2" placeholder="Cari nama obat, kode, atau kategori..." value="<?= htmlspecialchars($search) ?>" style="border-radius: 12px;">
            </div>
            <button type="submit" class="btn btn-emerald px-4 fw-bold" style="border-radius: 12px;">Cari</button>
            <?php if ($search): ?>
                <a href="obat_manage.php" class="btn btn-light px-4 fw-bold" style="border-radius: 12px;">Reset</a>
            <?php endif; ?>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm overflow-hidden" style="border-radius: 24px;">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="bg-slate-50">
                <tr>
                    <th class="ps-4 py-3 text-slate-500 fw-bold small">ID</th>
                    <th class="py-3 text-slate-500 fw-bold small">NAMA OBAT</th>
                    <th class="py-3 text-slate-500 fw-bold small">KATEGORI</th>
                    <th class="py-3 text-slate-500 fw-bold small">SATUAN</th>
                    <th class="py-3 text-slate-500 fw-bold small text-end">HARGA</th>
                    <th class="pe-4 py-3 text-slate-500 fw-bold small text-center">AKSI</th>
                </tr>
            </thead>
            <tbody>
                <?php if (mysqli_num_rows($obats) === 0): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5">
                            <i class="bi bi-capsule-pill fs-1 text-slate-200 mb-2 d-block"></i>
                            <p class="text-slate-400 mb-0">Tidak ada data obat ditemukan.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php while ($o = mysqli_fetch_assoc($obats)): ?>
                        <tr>
                            <td class="ps-4">
                                <span class="badge bg-light text-dark border fw-bold" style="font-size: 0.7rem;">#<?= htmlspecialchars($o['id_obat']) ?></span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($o['nama_obat']) ?></div>
                                <div class="text-muted small italic"><?= htmlspecialchars($o['aturan_pakai'] ?? '-') ?></div>
                            </td>
                            <td>
                                <span class="badge rounded-pill bg-success bg-opacity-10 text-success fw-bold" style="font-size: 0.65rem; padding: 4px 10px;">
                                    <?= strtoupper(htmlspecialchars($o['kategori'] ?: 'UMUM')) ?>
                                </span>
                            </td>
                            <td class="text-secondary fw-bold small"><?= htmlspecialchars($o['satuan']) ?></td>
                            <td class="text-end fw-bold text-dark">Rp <?= number_format($o['harga'], 0, ',', '.') ?></td>
                            <td class="pe-4 text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <button class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1" onclick="editObat(<?= htmlspecialchars(json_encode($o)) ?>)">
                                        <i class="bi bi-pencil-square me-1"></i> Edit
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger rounded-pill px-3 py-1" onclick="confirmDelete(<?= $o['id_obat'] ?>, '<?= htmlspecialchars($o['nama_obat']) ?>')">
                                        <i class="bi bi-trash3 me-1"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php 
// Start Buffering for Modals to pass to footer
ob_start(); 
?>

<!-- Modal Add Obat -->
<div class="modal fade" id="modalAddObat" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 28px;">
            <form action="obat_manage.php" method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="fw-bold text-dark">Tambah Obat Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-secondary">Nama Obat</label>
                            <input type="text" name="nama_obat" class="form-control" placeholder="Contoh: Paracetamol 500mg" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Kategori</label>
                            <input type="text" name="kategori" class="form-control" placeholder="MIS: Tablet">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Satuan</label>
                            <select name="satuan" class="form-select" required>
                                <option value="Tablet">Tablet</option>
                                <option value="Kapsul">Kapsul</option>
                                <option value="Sirup">Sirup</option>
                                <option value="Salep">Salep</option>
                                <option value="Botol">Botol</option>
                                <option value="Box">Box</option>
                                <option value="Strip">Strip</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Harga Satuan</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0">Rp</span>
                                <input type="number" name="harga" class="form-control border-start-0" value="0" min="0">
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-secondary">Aturan Pakai Dasar (Opsional)</label>
                            <input type="text" name="aturan_pakai" class="form-control" placeholder="MIS: 3 x 1 Sesudah Makan">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold">Tambah Obat</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Obat -->
<div class="modal fade" id="modalEditObat" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 28px;">
            <form action="obat_manage.php" method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header border-0 pb-0 pt-4 px-4">
                    <h5 class="fw-bold text-dark">Edit Data Obat</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-bold text-secondary">Nama Obat</label>
                            <input type="text" name="nama_obat" id="edit_nama" class="form-control" required style="background: #fff !important;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Kategori</label>
                            <input type="text" name="kategori" id="edit_kategori" class="form-control" style="background: #fff !important;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Satuan</label>
                            <select name="satuan" id="edit_satuan" class="form-select" required style="background: #fff !important;">
                                <option value="Tablet">Tablet</option>
                                <option value="Kapsul">Kapsul</option>
                                <option value="Sirup">Sirup</option>
                                <option value="Salep">Salep</option>
                                <option value="Botol">Botol</option>
                                <option value="Box">Box</option>
                                <option value="Strip">Strip</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-secondary">Harga Satuan</label>
                            <div class="input-group">
                                <span class="input-group-text bg-light border-end-0">Rp</span>
                                <input type="number" name="harga" id="edit_harga" class="form-control border-start-0" min="0" style="background: #fff !important;">
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold text-secondary">Aturan Pakai Dasar (Opsional)</label>
                            <input type="text" name="aturan_pakai" id="edit_aturan" class="form-control" style="background: #fff !important;">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 shadow-sm fw-bold">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editObat(o) {
    document.getElementById('edit_id').value = o.id_obat;
    document.getElementById('edit_nama').value = o.nama_obat;
    document.getElementById('edit_satuan').value = o.satuan;
    document.getElementById('edit_harga').value = o.harga;
    document.getElementById('edit_kategori').value = o.kategori || '';
    document.getElementById('edit_aturan').value = o.aturan_pakai || '';
    
    // Explicitly hide any existing backdrop first to prevent stacking
    const backdrop = document.querySelector('.modal-backdrop');
    if (backdrop) backdrop.remove();

    new bootstrap.Modal(document.getElementById('modalEditObat')).show();
}

function confirmDelete(id, name) {
    Swal.fire({
        title: 'Hapus Obat?',
        text: `Apakah Anda yakin ingin menghapus data obat "${name}"?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#f1f5f9',
        confirmButtonText: 'Ya, Hapus Sekarang',
        cancelButtonText: '<span class="text-secondary">Batal</span>',
        reverseButtons: true,
        borderRadius: '20px'
    }).then((result) => {
        if (result.isConfirmed) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'obat_manage.php';
            
            const field1 = document.createElement('input');
            field1.type = 'hidden';
            field1.name = 'action';
            field1.value = 'delete';
            
            const field2 = document.createElement('input');
            field2.type = 'hidden';
            field2.name = 'id';
            field2.value = id;
            
            form.appendChild(field1);
            form.appendChild(field2);
            document.body.appendChild(form);
            form.submit();
        }
    });
}
</script>

<?php 
// End buffering and save to variable for footer injection
$modal_content = ob_get_clean(); 
require_once $ROOT . '/partials/footer_admin.php'; 
?>



