<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';
require_once $ROOT . '/app/helpers/ui.php';

// Memastikan hanya Admin yang bisa akses
requireRole(1);

$page_title = "Setelan Sistem";
$active_menu = "settings";

// Breadcrumbs definition
$breadcrumbs = [
    "Setelan Sistem" => null
];
$message = "";
$message_type = "success";

// --- PROSES ACTION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_puskesmas'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $kecamatan = trim($_POST['kecamatan'] ?? '');
    $kabupaten = trim($_POST['kabupaten'] ?? '');
    $provinsi = trim($_POST['provinsi'] ?? '');
    $kode_pos = trim($_POST['kode_pos'] ?? '');
    $telepon = trim($_POST['telepon'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $biaya_konsul = (float)($_POST['biaya_konsultasi'] ?? 0);
    $biaya_admin = (float)($_POST['biaya_administrasi'] ?? 0);

    $stmt = mysqli_prepare($koneksi, "UPDATE puskesmas SET 
        nama_puskesmas = ?, alamat = ?, kecamatan = ?, kabupaten = ?, 
        provinsi = ?, kode_pos = ?, telepon = ?, email = ?, 
        biaya_konsultasi = ?, biaya_administrasi = ? 
        WHERE id = 1 LIMIT 1");
    
    mysqli_stmt_bind_param($stmt, "ssssssssdd", 
        $nama, $alamat, $kecamatan, $kabupaten, 
        $provinsi, $kode_pos, $telepon, $email, 
        $biaya_konsul, $biaya_admin
    );

    if (mysqli_stmt_execute($stmt)) {
        $message = "Profil Puskesmas dan pengaturan biaya berhasil disimpan.";
    } else {
        $message = "Gagal menyimpan perubahan: " . mysqli_error($koneksi);
        $message_type = "danger";
    }
}

// --- AMBIL DATA ---
$p = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM puskesmas WHERE id = 1"));

require_once $ROOT . '/partials/header_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h5 class="fw-800 mb-0 text-slate-800">Setelan Konfigurasi Sistem</h5>
        <p class="text-muted small mb-0">Atur identitas instansi dan kebijakan biaya layanan secara global.</p>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $message_type ?> alert-dismissible fade show border-0 shadow-sm mb-4" role="alert" style="border-radius: 15px;">
        <i class="bi bi-check-circle-fill me-2"></i> <?= $message ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <form method="POST">
            <div class="card card-exclusive p-4 mb-4">
                <h5 class="fw-800 mb-4 text-slate-800"><i class="bi bi-info-circle-fill me-2 text-emerald-500"></i> Identitas Puskesmas</h5>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label small fw-bold text-slate-600">Nama Puskesmas</label>
                        <input type="text" name="nama_puskesmas" class="form-control" value="<?= htmlspecialchars($p['nama_puskesmas']) ?>" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold text-slate-600">Alamat Lengkap</label>
                        <textarea name="alamat" class="form-control" rows="2" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;"><?= htmlspecialchars($p['alamat']) ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Kecamatan</label>
                        <input type="text" name="kecamatan" class="form-control" value="<?= htmlspecialchars($p['kecamatan']) ?>" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Kabupaten / Kota</label>
                        <input type="text" name="kabupaten" class="form-control" value="<?= htmlspecialchars($p['kabupaten']) ?>" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Provinsi</label>
                        <input type="text" name="provinsi" class="form-control" value="<?= htmlspecialchars($p['provinsi']) ?>" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Kode POS</label>
                        <input type="text" name="kode_pos" class="form-control" value="<?= htmlspecialchars($p['kode_pos']) ?>" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Telepon / WhatsApp</label>
                        <input type="text" name="telepon" class="form-control" value="<?= htmlspecialchars($p['telepon']) ?>" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Email Instansi</label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($p['email']) ?>" style="background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 12px;">
                    </div>
                </div>
            </div>

            <div class="card card-exclusive p-4 mb-4">
                <h5 class="fw-800 mb-4 text-slate-800"><i class="bi bi-currency-dollar me-2 text-emerald-500"></i> Pengaturan Biaya Layanan</h5>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Biaya Konsultasi Dokter</label>
                        <div class="input-group">
                            <span class="input-group-text border-0" style="background: #f1f5f9; border-radius: 12px 0 0 12px; font-weight: 700;">Rp</span>
                            <input type="number" name="biaya_konsultasi" class="form-control border-0" value="<?= (int)$p['biaya_konsultasi'] ?>" style="background: #f8fafc; border-radius: 0 12px 12px 0; padding: 12px;" required>
                        </div>
                        <small class="text-muted mt-1 d-block" style="font-size: 0.65rem;">Biaya jasa medis per kedatangan.</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold text-slate-600">Biaya Administrasi</label>
                        <div class="input-group">
                            <span class="input-group-text border-0" style="background: #f1f5f9; border-radius: 12px 0 0 12px; font-weight: 700;">Rp</span>
                            <input type="number" name="biaya_administrasi" class="form-control border-0" value="<?= (int)$p['biaya_administrasi'] ?>" style="background: #f8fafc; border-radius: 0 12px 12px 0; padding: 12px;" required>
                        </div>
                        <small class="text-muted mt-1 d-block" style="font-size: 0.65rem;">Biaya pendaftaran pasien baru/lama.</small>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-action btn-primary btn-lg shadow-lg w-100 py-3" style="border-radius: 18px; font-weight: 800; letter-spacing: 1px;">
                <i class="bi bi-cloud-arrow-up-fill me-2"></i> SIMPAN SEMUA PERUBAHAN
            </button>
        </form>
    </div>

    <div class="col-lg-4">
        <div class="card card-exclusive p-4 bg-slate-50 border-0 shadow-sm">
            <h6 class="fw-800 text-slate-800 mb-4">Informasi Sistem</h6>
            <div class="d-flex flex-column gap-3">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-slate-500 small fw-bold">Versi Aplikasi</span>
                    <span class="badge-status bg-slate-800 text-white border-0">v1.2-stable</span>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-slate-500 small fw-bold">Basis Data</span>
                    <span class="text-emerald-500 small fw-800"><i class="bi bi-circle-fill" style="font-size: 0.4rem;"></i> CONNECTED</span>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-slate-500 small fw-bold">Lingkungan</span>
                    <span class="text-blue-500 small fw-800">PRODUCTION</span>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-slate-500 small fw-bold">Sinkronisasi</span>
                    <span class="text-slate-400 small fw-bold">AUTO-BACKUP ON</span>
                </div>
            </div>
            <hr class="my-4 opacity-10">
            <h6 class="fw-800 text-slate-800 mb-3"><i class="bi bi-shield-lock-fill text-emerald-500 me-2"></i> Keamanan Data</h6>
            <div class="p-3 bg-white rounded-2xl border border-slate-100 mb-3">
                <p class="small text-muted mb-3" style="line-height: 1.5;">
                    Lakukan backup basis data secara rutin untuk mencegah kehilangan data akibat kegagalan server.
                </p>
                <a href="backup_db.php" class="btn btn-emerald w-100 rounded-pill fw-bold py-2 shadow-sm">
                    <i class="bi bi-download me-2"></i> DOWNLOAD SQL BACKUP
                </a>
            </div>
            <div class="p-3 bg-white rounded-2xl border border-slate-100">
                <p class="small text-muted mb-0" style="line-height: 1.5;">
                    <i class="bi bi-lightbulb-fill text-warning me-1"></i>
                    Semua perubahan pada biaya layanan akan langsung berdampak pada kalkulasi transaksi kasir saat ini.
                </p>
            </div>
        </div>
    </div>
</div>

<?php require_once $ROOT . '/partials/footer_admin.php'; ?>



