<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Memastikan hanya Admin yang bisa akses
requireRole(1);

$page_title = "Manajemen Unit Poli";
$active_menu = "poli";

// Breadcrumbs definition
$breadcrumbs = [
    "Manajemen Poli" => null
];
$message = "";
$message_type = "success";

// --- PROSES ACTION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $nama_poli = trim($_POST['nama_poli'] ?? '');
    $kode = strtoupper(trim($_POST['kode_antrian'] ?? ''));
    $status = $_POST['status_layanan'] ?? 'aktif';
    $kuota = (int)($_POST['kuota_harian'] ?? 0);
    $jam_buka = $_POST['jam_buka'] ?? '08:00:00';
    $jam_tutup = $_POST['jam_tutup'] ?? '14:00:00';
    $kode_bpjs = trim($_POST['kode_bpjs'] ?? '');
    $ruangan = trim($_POST['ruangan'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');

    if ($action === 'add') {
        if ($nama_poli && $kode) {
            $stmt = mysqli_prepare($koneksi, "INSERT INTO poli (nama_poli, kode_antrian, status_layanan, kuota_harian, jam_buka, jam_tutup, kode_bpjs, ruangan, deskripsi) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "sssiissss", $nama_poli, $kode, $status, $kuota, $jam_buka, $jam_tutup, $kode_bpjs, $ruangan, $deskripsi);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Unit Poli baru berhasil ditambahkan.";
            } else {
                $message = "Gagal menambah unit: " . mysqli_error($koneksi);
                $message_type = "danger";
            }
        }
    } elseif ($action === 'edit') {
        $id = (int)$_POST['id'];
        if ($id && $nama_poli && $kode) {
            $stmt = mysqli_prepare($koneksi, "UPDATE poli SET nama_poli = ?, kode_antrian = ?, status_layanan = ?, kuota_harian = ?, jam_buka = ?, jam_tutup = ?, kode_bpjs = ?, ruangan = ?, deskripsi = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, "sssiissssi", $nama_poli, $kode, $status, $kuota, $jam_buka, $jam_tutup, $kode_bpjs, $ruangan, $deskripsi, $id);
            if (mysqli_stmt_execute($stmt)) {
                $message = "Data unit poli berhasil diperbarui.";
            } else {
                $message = "Gagal memperbarui data.";
                $message_type = "danger";
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        // Cek apakah ada kunjungan atau user di poli ini
        $check_visits = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE poli_id = $id"))['total'];
        if ($check_visits > 0) {
            $message = "Unit tidak bisa dihapus karena sudah memiliki riwayat kunjungan!";
            $message_type = "danger";
        } else {
            mysqli_query($koneksi, "DELETE FROM poli WHERE id = $id");
            $message = "Unit poli telah dihapus.";
        }
    }
}

// --- AMBIL DATA ---
$polis = mysqli_query($koneksi, "SELECT * FROM poli ORDER BY kode_antrian ASC");

require_once $ROOT . '/partials/header_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-800 mb-0 text-slate-800">Pengaturan Unit Layanan</h5>
        <p class="text-muted small mb-0">Kelola operasional poli dan konfigurasi antrian sistem.</p>
    </div>
    <button class="btn btn-action btn-primary shadow-sm px-4" data-bs-toggle="modal" data-bs-target="#modalAddPoli">
        <i class="bi bi-plus-square-fill me-2"></i> Tambah Unit
    </button>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show border-0 shadow-sm mb-4" role="alert" style="border-radius: 15px;">
        <i class="bi bi-info-circle-fill me-2"></i> <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <?php 
    $delay = 0; 
    while ($p = mysqli_fetch_assoc($polis)): 
        $delay += 0.1; 
        $is_apotek = stripos($p['nama_poli'], 'apotek') !== false;
    ?>
        <div class="col-md-4 col-xl-3" style="animation: slideUpFadeIn 0.6s ease-out <?= $delay ?>s forwards; opacity: 0;">
            <div class="card card-exclusive h-100 border-0 shadow-sm position-relative overflow-hidden" style="border-radius: 28px;">
                <!-- Decorative Background Text -->
                <?php if (!$is_apotek): ?>
                    <div class="position-absolute rotate-12 end-0 top-0 m-2" style="font-size: 5.5rem; font-weight: 900; color: #064e3b; transform: rotate(-15deg); opacity: 0.2; letter-spacing: -2px;"><?= $p['kode_antrian'] ?></div>
                <?php endif; ?>
                
                <div class="card-body p-4 d-flex flex-column" style="position: relative; z-index: 1;">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="badge rounded-pill fw-800" style="background: <?= ($p['status_layanan'] == 'aktif') ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)' ?>; color: <?= ($p['status_layanan'] == 'aktif') ? '#10b981' : '#ef4444' ?>; font-size: 0.55rem; padding: 6px 12px; letter-spacing: 0.8px;">
                             <i class="bi bi-circle-fill me-1" style="font-size: 0.35rem;"></i> <?= strtoupper($p['status_layanan']) ?>
                        </span>
                        <div class="dropdown">
                            <button class="btn btn-emerald-soft p-0 opacity-70" style="width: 28px; height: 28px; border-radius: 8px;" data-bs-toggle="dropdown"><i class="bi bi-three-dots"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-2xl p-2 animate-fadeInDown">
                                <li><a class="dropdown-item py-2 rounded-xl fw-bold small" href="#" onclick="editPoli(<?= htmlspecialchars(json_encode($p)) ?>)"><i class="bi bi-pencil-square me-2 text-primary"></i> Edit Unit</a></li>
                                <li><hr class="dropdown-divider opacity-50"></li>
                                <li><a class="dropdown-item py-2 rounded-xl text-danger fw-bold small" href="#" onclick="confirmDelete(<?= $p['id'] ?>, '<?= htmlspecialchars($p['nama_poli']) ?>')"><i class="bi bi-trash3-fill me-2"></i> Hapus Unit</a></li>
                            </ul>
                        </div>
                    </div>
                    
                    <h5 class="fw-900 text-slate-800 mb-1" style="letter-spacing: -0.5px;"><?= htmlspecialchars($p['nama_poli']) ?></h5>
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <?php 
                        $pid_count = $p['id'];
                        $today_q = date('Y-m-d');
                        $count_q = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE poli_id = $pid_count AND DATE(tgl_kunjungan) = '$today_q'"))['total'] ?? 0;
                        ?>
                        
                        <?php if ($is_apotek): ?>
                            <span class="text-slate-600 fw-bold small" style="font-size: 0.8rem; letter-spacing: 0.5px;">Menunggu: <span class="badge bg-purple text-white px-2 py-1" style="font-size: 0.7rem; background-color: #8b5cf6;"><?= $count_q ?> Resep</span></span>
                        <?php else: ?>
                            <span class="text-slate-600 fw-bold small" style="font-size: 0.8rem; letter-spacing: 0.5px;">Antrian: <span class="badge bg-success text-white px-2 py-1" style="font-size: 0.7rem;"><?= $p['kode_antrian'] ?>-<?= str_pad($count_q, 2, '0', STR_PAD_LEFT) ?></span></span>
                        <?php endif; ?>
                        
                        <span class="text-slate-300">|</span>
                        <span class="text-slate-400 fw-bold small" style="font-size: 0.7rem;"><i class="bi bi-door-open me-1"></i><?= $p['ruangan'] ?: 'TBA' ?></span>
                    </div>

                    <div class="bg-slate-50 rounded-2xl p-3 mb-4">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-slate-500 fw-bold">Kuota Harian</span>
                            <?php if ($p['kuota_harian'] > 0): ?>
                                <span class="small fw-800 text-slate-700"><?= $p['kuota_harian'] ?> Pasien</span>
                            <?php else: ?>
                                <span class="badge rounded-pill bg-emerald-50 text-emerald-600 fw-bold" style="font-size: 0.6rem; letter-spacing: 0.3px;">UNLIMITED</span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small text-slate-500 fw-bold">Operasional</span>
                            <span class="small fw-800 text-slate-700"><?= substr($p['jam_buka'],0,5) ?> - <?= substr($p['jam_tutup'],0,5) ?></span>
                        </div>
                    </div>
                    
                    <div class="mt-auto pt-3 border-top border-slate-50">
                        <div class="d-flex align-items-center justify-content-between text-slate-400 staff-link" 
                             style="cursor: pointer;" 
                             onclick="showStaff(<?= $p['id'] ?>, '<?= htmlspecialchars($p['nama_poli']) ?>')">
                             <div class="d-flex align-items-center gap-2">
                                 <i class="bi bi-person-badge small"></i>
                                 <?php 
                                 $pid = $p['id'];
                                 // Ambil nama dan role sekaligus untuk visualisasi premium
                                 $staff_q = mysqli_query($koneksi, "
                                    SELECT u.nama, r.nama as role_name 
                                    FROM users u 
                                    JOIN roles r ON u.role_id = r.id 
                                    WHERE u.poli_id = $pid AND u.status_aktif = 'Aktif'
                                 ");
                                 $staff_data = [];
                                 while($s = mysqli_fetch_assoc($staff_q)) $staff_data[] = $s;
                                 $count_staff = count($staff_data);
                                 ?>
                                 <span class="fw-bold" style="font-size: 0.65rem;" data-staff='<?= json_encode($staff_data) ?>' id="staff-count-<?= $pid ?>"><?= $count_staff ?> Petugas Aktif</span>
                             </div>
                             <i class="bi bi-chevron-right small opacity-50"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endwhile; ?>
</div>

<style>
    /* Premium Staff List Styles */
    .bg-primary-soft { background-color: rgba(59, 130, 246, 0.1) !important; }
    .bg-emerald-soft { background-color: rgba(16, 185, 129, 0.1) !important; }
    .bg-amber-soft { background-color: rgba(245, 158, 11, 0.1) !important; }
    .text-primary { color: #3b82f6 !important; }
    .text-emerald { color: #10b981 !important; }
    .text-amber { color: #f59e11 !important; }
    
    .hover-translate-y:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 20px -5px rgba(0,0,0,0.1) !important;
    }
    
    .transition-all {
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    
    .rounded-3xl { border-radius: 1.25rem !important; }
    
    .status-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        display: inline-block;
        box-shadow: 0 0 10px rgba(16, 185, 129, 0.5);
        animation: pulse-green 2s infinite;
    }
    
    @keyframes pulse-green {
        0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 5px rgba(16, 185, 129, 0); }
        100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }
</style>

<?php 
// --- MODAL INJECTION AREA ---
// Kita tangkap modal ke dalam buffer agar dirender di luar container utama (di footer_admin.php)
// Ini memperbaiki masalah z-index/stacking context yang membuat modal tidak bisa diklik.
ob_start();
?>

<!-- Modal Add Poli -->
<div class="modal fade" id="modalAddPoli" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="add">
                <div class="modal-header border-0 pb-0">
                    <h5 class="fw-bold">Registrasi Unit Poli Baru</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Nama Poli / Layanan</label>
                            <input type="text" name="nama_poli" class="form-control" placeholder="Contoh: Poli KIA" required>
                        </div>
                        <div class="col-md-6 mb-3" id="row_bpjs_add">
                            <label class="form-label small fw-bold">Kode BPJS (Opsional)</label>
                            <input type="text" name="kode_bpjs" class="form-control" placeholder="Kode PCare BPJS">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label small fw-bold">Kode Antrian</label>
                            <input type="text" name="kode_antrian" class="form-control" placeholder="A / B / C" maxlength="2" required>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label small fw-bold">Status Layanan</label>
                            <select name="status_layanan" class="form-select">
                                <option value="aktif">Aktif</option>
                                <option value="tutup">Tutup</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3" id="row_kuota_add">
                            <label class="form-label small fw-bold">Kuota Harian</label>
                            <input type="number" name="kuota_harian" class="form-control" value="0" min="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label small fw-bold">Jam Buka</label>
                            <input type="time" name="jam_buka" class="form-control" value="08:00">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label small fw-bold">Jam Tutup</label>
                            <input type="time" name="jam_tutup" class="form-control" value="14:00">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Lokasi / Nomor Ruangan</label>
                        <input type="text" name="ruangan" class="form-control" placeholder="Gedung A, Lt 2, Ruang 201">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">Deskripsi Layanan</label>
                        <textarea name="deskripsi" class="form-control" rows="2" placeholder="Informasi detail layanan poli..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Aktifkan Unit</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Edit Poli -->
<div class="modal fade" id="modalEditPoli" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <form method="POST">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-header border-0 pb-0">
                    <h5 class="fw-bold">Ubah Konfigurasi Unit</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Nama Poli / Layanan</label>
                            <input type="text" name="nama_poli" id="edit_nama" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3" id="row_bpjs">
                            <label class="form-label small fw-bold">Kode BPJS (Opsional)</label>
                            <input type="text" name="kode_bpjs" id="edit_kode_bpjs" class="form-control">
                        </div>
                    </div>
                    <div class="row" id="row_kode">
                        <div class="col-6 mb-3">
                            <label class="form-label small fw-bold">Kode Antrian</label>
                            <input type="text" name="kode_antrian" id="edit_kode" class="form-control" maxlength="2" required>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label small fw-bold">Status Layanan</label>
                            <select name="status_layanan" id="edit_status" class="form-select">
                                <option value="aktif">Aktif</option>
                                <option value="tutup">Tutup</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3" id="row_kuota">
                            <label class="form-label small fw-bold">Kuota Harian</label>
                            <input type="number" name="kuota_harian" id="edit_kuota" class="form-control" min="0">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label small fw-bold">Jam Buka</label>
                            <input type="time" name="jam_buka" id="edit_jam_buka" class="form-control">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label small fw-bold">Jam Tutup</label>
                            <input type="time" name="jam_tutup" id="edit_jam_tutup" class="form-control">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Lokasi / Nomor Ruangan</label>
                        <input type="text" name="ruangan" id="edit_ruangan" class="form-control">
                    </div>
                    <div class="mb-0">
                        <label class="form-label small fw-bold">Deskripsi Layanan</label>
                        <textarea name="deskripsi" id="edit_deskripsi" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 p-4 pt-0">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Konfigurasi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal List Staff -->
<div class="modal fade" id="modalShowStaff" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 24px;">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="fw-800 text-slate-800 mb-0" id="staffPoliName">Daftar Petugas</h5>
                    <p class="text-slate-400 small mb-0">Petugas yang sedang bertugas di unit ini.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div id="staffListContainer" class="d-flex flex-column gap-2">
                    <!-- Loaded via JS -->
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
$modal_content = ob_get_clean(); 
?>

<script>
function editPoli(p) {
    document.getElementById('edit_id').value = p.id;
    document.getElementById('edit_nama').value = p.nama_poli;
    document.getElementById('edit_kode').value = p.kode_antrian;
    document.getElementById('edit_status').value = p.status_layanan;
    document.getElementById('edit_kuota').value = p.kuota_harian;
    document.getElementById('edit_jam_buka').value = p.jam_buka;
    document.getElementById('edit_jam_tutup').value = p.jam_tutup;
    document.getElementById('edit_kode_bpjs').value = p.kode_bpjs || '';
    document.getElementById('edit_ruangan').value = p.ruangan || '';
    document.getElementById('edit_deskripsi').value = p.deskripsi || '';
    
    // Logic khusus Apotek: Sembunyikan kode antrian, BPJS, dan Kuota
    const isApotek = p.nama_poli.toLowerCase().includes('apotek');
    
    // Elements
    const kodeRow = document.getElementById('row_kode');
    const kodeInput = document.getElementById('edit_kode');
    const bpjsRow = document.getElementById('row_bpjs');
    const kuotaRow = document.getElementById('row_kuota');
    
    if(isApotek) {
        // Sembunyikan field yang tidak relevan
        kodeRow.style.display = 'none';
        bpjsRow.style.display = 'none';
        kuotaRow.style.visibility = 'hidden'; // Use visibility to keep layout or display none if moving elements around
        kuotaRow.parentElement.style.display = 'none'; // Better: hide the col or restructure row? let's simply hide the ID element which is a col
        document.getElementById('row_kuota').style.display = 'none'; 
        
        kodeInput.required = false;
        kodeInput.value = '-'; 
    } else {
        // Tampilkan kembali
        kodeRow.style.display = 'flex';
        bpjsRow.style.display = 'block';
        document.getElementById('row_kuota').style.display = 'block';
        
        kodeInput.required = true;
    }
    
    new bootstrap.Modal(document.getElementById('modalEditPoli')).show();
}

function showStaff(poliId, poliName) {
    const el = document.getElementById('staff-count-' + poliId);
    const staff = JSON.parse(el.getAttribute('data-staff'));
    const container = document.getElementById('staffListContainer');
    document.getElementById('staffPoliName').innerText = poliName;
    
    if (staff.length === 0) {
        container.innerHTML = `<div class="text-center py-5"><div class="scanner-aura mb-2" style="width:80px; height:80px;"><i class="bi bi-person-x fs-1 text-slate-300"></i></div><p class="text-slate-400 small fw-bold">Tidak ada petugas aktif terdaftar.</p></div>`;
    } else {
        container.innerHTML = staff.map(s => {
            const isDokter = s.role_name.toLowerCase().includes('dokter');
            const roleClass = isDokter ? 'primary' : 'emerald';
            const roleIcon = isDokter ? 'bi-person-badge-fill' : 'bi-person-circle';
            
            return `
            <div class="d-flex align-items-center gap-3 p-3 bg-white rounded-3xl border border-slate-100 shadow-sm hover-translate-y transition-all mb-2" 
                 style="cursor: pointer;" 
                 onclick="window.location.href='user_manage.php?q=${encodeURIComponent(s.nama)}'">
                <div class="avatar-box shadow-sm" style="width: 48px; height: 48px; font-size: 1.1rem; border-radius: 16px; background: linear-gradient(135deg, ${isDokter ? '#3b82f6' : '#10b981'}, ${isDokter ? '#1d4ed8' : '#059669'}); color: white; display: flex; align-items: center; justify-content: center; font-weight: 800; flex-shrink: 0;">
                    ${s.nama.charAt(0).toUpperCase()}
                </div>
                <div class="flex-grow-1 overflow-hidden">
                    <div class="fw-800 text-slate-800 mb-1 text-truncate" style="font-size: 0.95rem; letter-spacing: -0.2px;">${s.nama}</div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge rounded-pill bg-${roleClass}-soft text-${roleClass} fw-bold" style="font-size: 0.6rem; padding: 4px 10px; border: 1px solid rgba(${isDokter ? '59,130,246' : '16,185,129'}, 0.1);">
                            <i class="bi ${roleIcon} me-1 small"></i>${s.role_name.toUpperCase()}
                        </span>
                        <span class="d-flex align-items-center gap-1 text-emerald-500 fw-800" style="font-size: 0.6rem; letter-spacing: 0.5px;">
                            <span class="status-dot"></span> ONLINE
                        </span>
                    </div>
                </div>
                <div class="text-slate-200"><i class="bi bi-chevron-right fs-5"></i></div>
            </div>
        `;}).join('');
    }
    
    new bootstrap.Modal(document.getElementById('modalShowStaff')).show();
}

function confirmDelete(id, nama) {
    if (confirm("Hapus '" + nama + "'? Data ini permanen dan tidak bisa dibatalkan jika sudah tidak ada riwayat.")) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="${id}">`;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



