<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';
require_once $ROOT . '/app/helpers/log.php'; // Inject Log Helper

// Memastikan hanya Admin yang bisa akses
requireRole(1);

$page_title = "Manajemen Petugas";
$active_menu = "petugas";

// Breadcrumbs definition
$breadcrumbs = [
    "Manajemen Petugas" => null
];
$message = "";
$message_type = "success";

// --- PROSES ACTION (SAVE/EDIT/DELETE) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $nama = trim($_POST['nama'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $role_id = (int)($_POST['role_id'] ?? 0);
    $poli_id = !empty($_POST['poli_id']) ? (int)$_POST['poli_id'] : null;
    $password = $_POST['password'] ?? '';
    
    // Data Kepegawaian Baru
    $nip = trim($_POST['nip'] ?? '');
    $nik = trim($_POST['nik'] ?? '');
    $status_kepegawaian = $_POST['status_kepegawaian'] ?? 'PTT';
    $jabatan = trim($_POST['jabatan'] ?? '');
    $sip = trim($_POST['sip'] ?? '');
    $tgl_sip_berlaku = $_POST['tgl_sip_berlaku'] ?? null;
    $str = trim($_POST['str'] ?? '');
    $kode_bpjs = trim($_POST['kode_bpjs'] ?? '');
    $status_aktif = $_POST['status_aktif'] ?? 'Aktif';

    // Fix: Hanya role Poli (3) dan Apotek (5) yang bisa memiliki kaitan unit
    if ($role_id != 3 && $role_id != 5) {
        $poli_id = null;
    }

    if ($action === 'add') {
        if ($nama && $username && $role_id && $password) {
            $hashed_pass = password_hash($password, PASSWORD_DEFAULT);
            $sql = "INSERT INTO users (nama, username, password, role_id, poli_id, nip, nik, status_kepegawaian, jabatan, sip, tgl_sip_berlaku, str, kode_bpjs, status_aktif, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $stmt = mysqli_prepare($koneksi, $sql);
            mysqli_stmt_bind_param($stmt, "sssiisssssssss", $nama, $username, $hashed_pass, $role_id, $poli_id, $nip, $nik, $status_kepegawaian, $jabatan, $sip, $tgl_sip_berlaku, $str, $kode_bpjs, $status_aktif);
            
            if (mysqli_stmt_execute($stmt)) {
                logActivity('CREATE_USER', "Added new user: $nama (NIP: $nip)");
                $message = "Petugas baru berhasil ditambahkan dengan data kepegawaian.";
            } else {
                $message = "Gagal menambah petugas: " . mysqli_error($koneksi);
                $message_type = "danger";
            }
        }
    } elseif ($action === 'edit') {
        $id = (int)$_POST['id'];
        if ($id && $nama && $username && $role_id) {
            $sql = "UPDATE users SET nama = ?, username = ?, role_id = ?, poli_id = ?, nip = ?, nik = ?, status_kepegawaian = ?, jabatan = ?, sip = ?, tgl_sip_berlaku = ?, str = ?, kode_bpjs = ?, status_aktif = ?, updated_at = NOW()";
            if ($password) {
                $hashed_pass = password_hash($password, PASSWORD_DEFAULT);
                $sql .= ", password = '" . mysqli_real_escape_string($koneksi, $hashed_pass) . "'";
            }
            $sql .= " WHERE id = ?";
            
            $stmt = mysqli_prepare($koneksi, $sql);
            mysqli_stmt_bind_param($stmt, "ssiisssssssssi", $nama, $username, $role_id, $poli_id, $nip, $nik, $status_kepegawaian, $jabatan, $sip, $tgl_sip_berlaku, $str, $kode_bpjs, $status_aktif, $id);
            
            if (mysqli_stmt_execute($stmt)) {
                logActivity('UPDATE_USER', "Updated user ID: $id ($nama, NIP: $nip)");
                $message = "Data petugas dan kepegawaian berhasil diperbarui.";
            } else {
                $message = "Gagal memperbarui data.";
                $message_type = "danger";
            }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        if ($id != $_SESSION['user_id']) { // Tidak bisa hapus diri sendiri
            mysqli_query($koneksi, "DELETE FROM users WHERE id = $id");
            logActivity('DELETE_USER', "Deleted user ID: $id");
            $message = "Petugas telah dihapus dari sistem.";
        } else {
            $message = "Anda tidak dapat menghapus akun Anda sendiri!";
            $message_type = "danger";
        }
    }
}

// --- AMBIL DATA ---
$search_q = trim($_GET['q'] ?? '');
$where_clause = "";
if ($search_q !== '') {
    $sq = mysqli_real_escape_string($koneksi, $search_q);
    $where_clause = " WHERE u.nama LIKE '%$sq%' OR u.username LIKE '%$sq%' OR u.nip LIKE '%$sq%' ";
}

$users = mysqli_query($koneksi, "
    SELECT u.*, r.nama as nama_role, p.nama_poli 
    FROM users u
    JOIN roles r ON u.role_id = r.id
    LEFT JOIN poli p ON u.poli_id = p.id
    $where_clause
    ORDER BY u.role_id ASC, u.nama ASC
");

$roles = mysqli_query($koneksi, "SELECT * FROM roles");
$poli_list = mysqli_query($koneksi, "SELECT * FROM poli");

require_once $ROOT . '/partials/header_admin.php';
?>

<style>
/* GLOBAL OVERRIDE: Matikan semua scrollbar non-modal saat modal aktif */
body.modal-open, 
html.modal-open {
    overflow: hidden !important;
    padding-right: 0px !important; 
    height: 100vh !important;
}
body.modal-open .scroll-content-area,
body.modal-open .main-wrapper-modular {
    overflow: hidden !important;
}
/* Pastikan modal di atas backdrop & elemen UI lain */
.modal-backdrop {
    z-index: 2990 !important;
}
.modal {
    z-index: 3000 !important;
}

/* Sembunyikan scrollbar di parent modal (Nuclear Level) */
.modal::-webkit-scrollbar {
    width: 0px !important;
    background: transparent !important;
    display: none !important;
}
.modal {
    scrollbar-width: none !important; /* Firefox */
    -ms-overflow-style: none !important; /* IE */
    overflow-y: hidden !important; /* Mencegah scroll vertikal di container */
    padding-right: 0 !important;
}

/* FORCE SCROLLABLE BODY ONLY */
.modal-dialog-scrollable .modal-content {
    max-height: 90vh; 
    overflow: hidden !important;
}
.modal-dialog-scrollable .modal-body {
    overflow-y: auto !important;
    max-height: calc(90vh - 120px) !important;
    scrollbar-width: thin;
}
/* Styling Scrollbar Dalam (Form) - Tetap ada tapi rapi */
.modal-body::-webkit-scrollbar {
    width: 6px;
}
.modal-body::-webkit-scrollbar-track {
    background: #f1f1f1; 
}
.modal-body::-webkit-scrollbar-thumb {
    background: #ccc; 
    border-radius: 3px;
}
.modal-body::-webkit-scrollbar-thumb:hover {
    background: #aaa; 
}

/* TABLE MODERN REFINEMENT */
.table-custom {
    border-collapse: separate;
    border-spacing: 0 8px; /* Memberi jarak antar baris */
}

.table-custom thead th {
    position: -webkit-sticky !important;
    position: sticky !important;
    top: 0 !important;
    z-index: 10000 !important; /* Prioritas di atas segala elemen */
    background-color: #ffffff !important;
    color: #475569 !important;
    font-size: 0.75rem !important;
    text-transform: uppercase !important;
    letter-spacing: 1px !important;
    font-weight: 700 !important;
    padding: 16px 20px !important; /* Perbesar sedikit padding */
    border-bottom: 2px solid #f1f5f9 !important;
    opacity: 1 !important;
}

/* Fix untuk celah transparan akibat border-collapse: separate */
.table-custom thead th::before {
    content: '';
    position: absolute;
    top: -20px; /* Tutup celah ke atas */
    left: 0;
    right: 0;
    bottom: 0;
    background-color: #ffffff !important;
    z-index: -1;
}

.table-custom tbody tr {
    position: relative;
    z-index: 1; /* Pastikan row berada di bawah header */
    background: white;
    box-shadow: 0 2px 4px rgba(0,0,0,0.02);
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

.table-custom tbody tr:hover {
    z-index: 2; /* Sedikit naik saat hover tapi tetap di bawah header */
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
    background: #f8fbff;
}

.table-custom tbody td {
    padding: 16px 20px !important;
    vertical-align: middle !important;
    border: none !important;
}

.table-custom tbody tr td:first-child {
    border-top-left-radius: 12px;
    border-bottom-left-radius: 12px;
}

.table-custom tbody tr td:last-child {
    border-top-right-radius: 12px;
    border-bottom-right-radius: 12px;
}

/* SCROLLABLE TABLE STYLING */
.table-responsive {
    max-height: calc(100vh - 380px);
    overflow-y: auto;
    padding: 0 5px 10px 5px; /* Pastikan padding atas 0 agar sticky tepat di atas container */
}

.table-responsive::-webkit-scrollbar {
    width: 5px;
}
.table-responsive::-webkit-scrollbar-thumb {
    background: #e2e8f0;
    border-radius: 10px;
}

/* Sticker Header Container Fix */
.table-custom thead {
    /* thead butuh background-color juga di sini karena border-collapse: separate */
    background-color: #ffffff;
}

/* Action Buttons Refinement */
.btn-white {
    background: white !important;
    transition: all 0.2s ease;
    border: 1px solid #edf2f7 !important;
}
.btn-white:hover {
    background: #f8fafc !important;
    border-color: #cbd5e0 !important;
    transform: scale(1.05);
}
</style>




<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-800 mb-0 text-slate-800">Daftar Petugas Sistem</h5>
        <p class="text-muted small mb-0">Kelola hak akses dan penempatan unit kerja petugas.</p>
    </div>
    <button class="btn btn-action btn-primary shadow-sm px-4" data-bs-toggle="modal" data-bs-target="#modalAddUser">
        <i class="bi bi-person-plus-fill me-2"></i> Tambah Petugas
    </button>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show border-0 shadow-sm mb-4" role="alert" style="border-radius: 15px;">
        <i class="bi bi-info-circle-fill me-2"></i> <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="card card-exclusive p-4">
    <div class="table-responsive">
        <table class="table table-custom">
            <thead>
                <tr>
                    <th>NAMA PETUGAS</th>
                    <th>NIP / NIK</th>
                    <th>STATUS KEPEGAWAIAN</th>
                    <th>ROLE AKSES</th>
                    <th>PENEMPATAN</th>
                    <th class="text-center">AKSI</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($u = mysqli_fetch_assoc($users)): ?>
                    <tr class="row-animate">
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <div class="avatar-box shadow-sm" style="width: 32px; height: 32px; font-size: 0.8rem; border-radius: 10px; background: linear-gradient(135deg, #3b82f6, #2563eb); color: white; display: flex; align-items: center; justify-content: center; font-weight: 700;">
                                    <?= strtoupper(substr($u['nama'], 0, 1)) ?>
                                </div>
                                <div>
                                    <div class="fw-bold text-slate-800" style="font-size: 0.85rem; margin-bottom: 0px;"><?= htmlspecialchars($u['nama']) ?></div>
                                    <div class="text-slate-500" style="font-size: 0.7rem; font-weight: 500;">@<?= htmlspecialchars($u['username']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div class="fw-semibold text-slate-700" style="font-size: 0.8rem;">
                                <?php if($u['nip']): ?>
                                    <i class="bi bi-credit-card-2-front text-primary me-1"></i><?= htmlspecialchars($u['nip']) ?>
                                <?php elseif($u['nik']): ?>
                                    <i class="bi bi-person-badge text-secondary me-1"></i><?= htmlspecialchars($u['nik']) ?>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php 
                            $status_colors = [
                                'PNS' => 'success',
                                'PPPK' => 'primary', 
                                'Kontrak' => 'warning',
                                'Honor' => 'info',
                                'PTT' => 'secondary'
                            ];
                            $status = $u['status_kepegawaian'] ?? 'PTT';
                            $badge_color = $status_colors[$status] ?? 'secondary';
                            ?>
                            <span class="badge bg-<?= $badge_color ?> bg-opacity-10 text-<?= $badge_color ?> rounded-pill px-2 py-1 fw-800" style="font-size: 0.65rem;">
                                <?= $status ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge rounded-pill fw-bold" style="background: rgba(16, 185, 129, 0.1); color: #10b981; font-size: 0.65rem; padding: 6px 14px; letter-spacing: 0.5px; border: 1px solid rgba(16, 185, 129, 0.2);">
                                <?= strtoupper($u['nama_role']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($u['role_id'] == 3): ?>
                                <span class="badge rounded-pill fw-bold" style="background: rgba(59, 130, 246, 0.1); color: #3b82f6; font-size: 0.65rem; padding: 6px 14px; letter-spacing: 0.5px; border: 1px solid rgba(59, 130, 246, 0.2);">
                                    <i class="bi bi-hospital-fill me-1"></i> <?= strtoupper($u['nama_poli'] ?? 'Unit Baru') ?>
                                </span>
                            <?php else: ?>
                                <span class="text-slate-500 small fw-bold" style="font-size: 0.65rem; letter-spacing: 0.5px;">
                                    <i class="bi bi-shield-lock-fill me-1 text-primary"></i> FULL ACCESS
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <div class="d-flex justify-content-center gap-2">
                                <button class="btn btn-sm btn-white border shadow-sm rounded-lg py-2 px-3" 
                                    onclick="editUser(<?= htmlspecialchars(json_encode($u)) ?>)" title="Ubah Data">
                                    <i class="bi bi-pencil-square text-primary"></i>
                                </button>
                                <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                    <button class="btn btn-sm btn-white border shadow-sm rounded-lg py-2 px-3" 
                                        onclick="confirmDelete(<?= $u['id'] ?>, '<?= htmlspecialchars($u['nama']) ?>')" title="Hapus Akun">
                                        <i class="bi bi-trash3-fill text-danger"></i>
                                    </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<?php 
// --- MODAL INJECTION AREA ---
// Kita tangkap modal ke dalam buffer agar dirender di luar container utama (di footer_admin.php)
// Ini adalah solusi pasti untuk masalah z-index/stacking context.
ob_start();
?>
    <!-- Modal Add User -->
    <div class="modal fade" id="modalAddUser" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="fw-bold">Tambah Petugas Baru</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                    <h6 class="fw-bold text-primary mb-3 pb-2 border-bottom"><i class="bi bi-person-circle me-2"></i>Data Akun Login</h6>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="nama" class="form-control" placeholder="Contoh: dr. Ahmad Fauzi, Sp.PD" required autocomplete="off">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" placeholder="Untuk login" required autocomplete="off">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Password Default <span class="text-danger">*</span></label>
                            <input type="password" name="password" class="form-control" required autocomplete="new-password">
                        </div>
                    </div>
                    
                    <h6 class="fw-bold text-success mb-3 pb-2 border-bottom mt-4"><i class="bi bi-file-person me-2"></i>Data Kepegawaian</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">NIP/NRPTT</label>
                            <input type="text" name="nip" class="form-control" placeholder="Nomor Induk Pegawai">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">NIK KTP</label>
                            <input type="text" name="nik" class="form-control" placeholder="Nomor Induk Kependudukan">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Status Kepegawaian</label>
                            <select name="status_kepegawaian" class="form-select">
                                <option value="PNS">PNS</option>
                                <option value="PPPK">PPPK</option>
                                <option value="Kontrak">Kontrak BLUD</option>
                                <option value="Honor">Tenaga Honor</option>
                                <option value="PTT" selected>PTT (Pegawai Tidak Tetap)</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Jabatan</label>
                            <input type="text" name="jabatan" class="form-control" placeholder="Contoh: Dokter Umum, Perawat">
                        </div>
                    </div>
                        
                    <h6 class="fw-bold text-warning mb-3 pb-2 border-bottom mt-4"><i class="bi bi-shield-check me-2"></i>Data Medis & Legalitas (Opsional)</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Nomor SIP <small class="text-muted">(Surat Izin Praktik)</small></label>
                            <input type="text" name="sip" class="form-control" placeholder="SIP...">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Tanggal Berlaku SIP</label>
                            <input type="date" name="tgl_sip_berlaku" class="form-control">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Nomor STR <small class="text-muted">(Surat Tanda Registrasi)</small></label>
                            <input type="text" name="str" class="form-control" placeholder="STR...">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Kode BPJS <small class="text-muted">(P-Care Bridging)</small></label>
                            <input type="text" name="kode_bpjs" class="form-control" placeholder="Kode Dokter BPJS">
                        </div>
                    </div>

                    <h6 class="fw-bold text-info mb-3 pb-2 border-bottom mt-4"><i class="bi bi-gear me-2"></i>Penempatan & Status</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Role Akses <span class="text-danger">*</span></label>
                            <select name="role_id" class="form-select" onchange="togglePoli(this.value)" required>
                                <option value="">Pilih Role...</option>
                                <?php mysqli_data_seek($roles, 0); ?>
                                <?php while($r = mysqli_fetch_assoc($roles)): ?>
                                    <option value="<?= $r['id'] ?>"><?= $r['nama'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3" id="divPoli" style="display:none;">
                            <label class="form-label small fw-bold">Pilih Poli</label>
                            <select name="poli_id" class="form-select">
                                <option value="0">--- Pilih Poli ---</option>
                                <?php mysqli_data_seek($poli_list, 0); ?>
                                <?php while($p = mysqli_fetch_assoc($poli_list)): ?>
                                    <option value="<?= $p['id'] ?>"><?= $p['nama_poli'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Status Aktif</label>
                        <select name="status_aktif" class="form-select">
                            <option value="Aktif" selected>Aktif</option>
                            <option value="Nonaktif">Nonaktif</option>
                            <option value="Cuti">Cuti</option>
                        </select>
                    </div>
                </div>
                    <div class="modal-footer border-0 p-4 pt-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Edit User -->
    <div class="modal fade" id="modalEditUser" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="id" id="edit_id">
                    <div class="modal-header border-0 pb-0">
                        <h5 class="fw-bold">Ubah Data Petugas</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body p-4">
                    <h6 class="fw-bold text-primary mb-3 pb-2 border-bottom"><i class="bi bi-person-circle me-2"></i>Data Akun Login</h6>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" name="nama" id="edit_nama" class="form-control" required autocomplete="off">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" id="edit_username" class="form-control" required autocomplete="off">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Password Baru (Kosongkan jika tidak diubah)</label>
                            <input type="password" name="password" class="form-control" autocomplete="new-password">
                        </div>
                    </div>
                    
                    <h6 class="fw-bold text-success mb-3 pb-2 border-bottom mt-4"><i class="bi bi-file-person me-2"></i>Data Kepegawaian</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">NIP/NRPTT</label>
                            <input type="text" name="nip" id="edit_nip" class="form-control" placeholder="Nomor Induk Pegawai">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">NIK KTP</label>
                            <input type="text" name="nik" id="edit_nik" class="form-control" placeholder="Nomor Induk Kependudukan">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Status Kepegawaian</label>
                            <select name="status_kepegawaian" id="edit_status_kepegawaian" class="form-select">
                                <option value="PNS">PNS</option>
                                <option value="PPPK">PPPK</option>
                                <option value="Kontrak">Kontrak BLUD</option>
                                <option value="Honor">Tenaga Honor</option>
                                <option value="PTT">PTT (Pegawai Tidak Tetap)</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Jabatan</label>
                            <input type="text" name="jabatan" id="edit_jabatan" class="form-control" placeholder="Contoh: Dokter Umum, Perawat">
                        </div>
                    </div>
                        
                    <h6 class="fw-bold text-warning mb-3 pb-2 border-bottom mt-4"><i class="bi bi-shield-check me-2"></i>Data Medis & Legalitas (Opsional)</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Nomor SIP <small class="text-muted">(Surat Izin Praktik)</small></label>
                            <input type="text" name="sip" id="edit_sip" class="form-control" placeholder="SIP...">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Tanggal Berlaku SIP</label>
                            <input type="date" name="tgl_sip_berlaku" id="edit_tgl_sip_berlaku" class="form-control">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Nomor STR <small class="text-muted">(Surat Tanda Registrasi)</small></label>
                            <input type="text" name="str" id="edit_str" class="form-control" placeholder="STR...">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Kode BPJS <small class="text-muted">(P-Care Bridging)</small></label>
                            <input type="text" name="kode_bpjs" id="edit_kode_bpjs" class="form-control" placeholder="Kode Dokter BPJS">
                        </div>
                    </div>

                    <h6 class="fw-bold text-info mb-3 pb-2 border-bottom mt-4"><i class="bi bi-gear me-2"></i>Penempatan & Status</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label small fw-bold">Role Akses <span class="text-danger">*</span></label>
                            <select name="role_id" id="edit_role" class="form-select" onchange="togglePoliEdit(this.value)" required>
                                <?php mysqli_data_seek($roles, 0); ?>
                                <?php while($r = mysqli_fetch_assoc($roles)): ?>
                                    <option value="<?= $r['id'] ?>"><?= $r['nama'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3" id="divPoliEdit">
                            <label class="form-label small fw-bold">Pilih Poli</label>
                            <select name="poli_id" id="edit_poli" class="form-select">
                                <option value="0">--- Pilih Poli ---</option>
                                <?php mysqli_data_seek($poli_list, 0); ?>
                                <?php while($p = mysqli_fetch_assoc($poli_list)): ?>
                                    <option value="<?= $p['id'] ?>"><?= $p['nama_poli'] ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Status Aktif</label>
                        <select name="status_aktif" id="edit_status_aktif" class="form-select">
                            <option value="Aktif">Aktif</option>
                            <option value="Nonaktif">Nonaktif</option>
                            <option value="Cuti">Cuti</option>
                        </select>
                    </div>
                </div>
                    <div class="modal-footer border-0 p-4 pt-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php 
$modal_content = ob_get_clean(); 
?>

<script>
// JavaScript tetap diperlukan untuk operasional UI lainnya
document.addEventListener('DOMContentLoaded', function() {
    // Initialization code if any
});

function togglePoli(roleId) {
    document.getElementById('divPoli').style.display = (roleId == 3 || roleId == 5) ? 'block' : 'none';
}
function togglePoliEdit(roleId) {
    document.getElementById('divPoliEdit').style.display = (roleId == 3 || roleId == 5) ? 'block' : 'none';
}

function editUser(u) {
    document.getElementById('edit_id').value = u.id;
    document.getElementById('edit_nama').value = u.nama;
    document.getElementById('edit_username').value = u.username;
    document.getElementById('edit_role').value = u.role_id;
    document.getElementById('edit_poli').value = u.poli_id || 0;
    
    // Populate data kepegawaian
    document.getElementById('edit_nip').value = u.nip || '';
    document.getElementById('edit_nik').value = u.nik || '';
    document.getElementById('edit_status_kepegawaian').value = u.status_kepegawaian || 'PTT';
    document.getElementById('edit_jabatan').value = u.jabatan || '';
    document.getElementById('edit_sip').value = u.sip || '';
    document.getElementById('edit_tgl_sip_berlaku').value = u.tgl_sip_berlaku || '';
    document.getElementById('edit_str').value = u.str || '';
    document.getElementById('edit_kode_bpjs').value = u.kode_bpjs || '';
    document.getElementById('edit_status_aktif').value = u.status_aktif || 'Aktif';
    
    togglePoliEdit(u.role_id);
    new bootstrap.Modal(document.getElementById('modalEditUser')).show();
}

function confirmDelete(id, nama) {
    if (confirm("Apakah Anda yakin ingin menghapus petugas '" + nama + "'? Akses login akan segera ditiadakan.")) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="${id}">`;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



