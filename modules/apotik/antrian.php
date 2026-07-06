<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

$page_title = "Antrian Resep Efisien";
$active_menu = "antrian";
$today = date('Y-m-d');

// --- HANDLE SERAHKAN OBAT (FINAL) ---
$dispensing_success = false;
$dispensed_patient_name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['serahkan_id'])) {
    $k_id = (int)$_POST['serahkan_id'];
    
    // Get patient name before updating
    $stmt = mysqli_prepare($koneksi, "SELECT p.nama FROM kunjungan k JOIN pasien p ON k.pasien_id = p.id WHERE k.id = ?");
    mysqli_stmt_bind_param($stmt, "i", $k_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $patient_data = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    // Update Dispensed
    mysqli_query($koneksi, "UPDATE kunjungan SET sudah_ambil_obat = 1, status = 'selesai' WHERE id = $k_id");
    
    // Clear audio queue
    mysqli_query($koneksi, "UPDATE audio_queue SET status = 'done', finished_at = NOW() WHERE kunjungan_id = $k_id AND STATUS IN ('pending', 'playing')");
    
    // Set success flags
    $dispensing_success = true;
    $dispensed_patient_name = $patient_data['nama'] ?? 'Pasien';
}

// --- HANDLE PANGGIL ANTRIAN ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['panggil_id'])) {
    $k_id = (int)$_POST['panggil_id'];
    $stmt = mysqli_prepare($koneksi, "
        SELECT k.nomor_antrian, p.nama 
        FROM kunjungan k 
        JOIN pasien p ON k.pasien_id = p.id 
        WHERE k.id = ?");
    mysqli_stmt_bind_param($stmt, "i", $k_id);
    mysqli_stmt_execute($stmt);
    $kdata = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    
    if ($kdata) {
        // Log ke database (untuk display TV dll jika ada)
        $ph_poli_id = 8; 
        mysqli_query($koneksi, "INSERT INTO audio_queue (kunjungan_id, poli_id, nomor_antrian, status) 
                               VALUES ($k_id, $ph_poli_id, '{$kdata['nomor_antrian']}', 'pending')");
    }
    header("Location: antrian.php?call=success&name=" . urlencode($kdata['nama'] ?? ''));
    exit;
}

// Query 1: Belum Siap (Need Processing)
$q_process = "SELECT k.id, k.nomor_antrian, p.nama, p.no_rm, pol.nama_poli, k.jenis_pembayaran,
      (SELECT COUNT(*) FROM resep_poli_item WHERE resep_poli_id = rp.id AND is_luar = 0) as item_count,
      (SELECT COUNT(*) FROM resep_poli_item WHERE resep_poli_id = rp.id AND is_luar = 1) as external_count
      FROM kunjungan k
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      JOIN resep_poli rp ON k.id = rp.kunjungan_id
      WHERE DATE(k.tgl_kunjungan) = '$today'
      AND k.sudah_ambil_obat = 0 AND k.resep_siap = 0
      AND (k.status = 'lunas' OR k.jenis_pembayaran = 'bpjs')
      HAVING item_count > 0
      ORDER BY k.nomor_antrian ASC";
$res_process = mysqli_query($koneksi, $q_process);

// Query 2: Siap Serah (Ready for Pickup)
$q_ready = "SELECT k.id, k.nomor_antrian, p.nama, p.no_rm, pol.nama_poli, k.jenis_pembayaran
      FROM kunjungan k
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      WHERE DATE(k.tgl_kunjungan) = '$today'
      AND k.sudah_ambil_obat = 0 AND k.resep_siap = 1
      ORDER BY k.resep_siap DESC, k.nomor_antrian ASC";
$res_ready = mysqli_query($koneksi, $q_ready);

require_once $ROOT . '/partials/header_apotek.php';
?>

<div class="container-fluid px-5 pt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-dark mb-0">ANTRIAN RESEP APOTEK</h4>
            <p class="text-secondary small mb-0">Kelola penyerahan obat dan pemanggilan pasien hari ini.</p>
        </div>
        <a href="../../display_antrian_apotik.php" target="_blank" class="btn btn-outline-primary rounded-pill px-4 fw-bold">
            <i class="bi bi-display me-2"></i>LIHAT MONITOR TV
        </a>
    </div>

    <!-- 1. SECTION: SIAP DISERAHKAN (PRIORITAS) -->
    <div id="readyQueueContainer" style="<?= mysqli_num_rows($res_ready) > 0 ? '' : 'display:none;' ?>">
    <?php if (mysqli_num_rows($res_ready) > 0 || true): ?>
    <div class="card border-0 shadow-sm rounded-4 mb-4 animate-in">
        <div class="card-header bg-success text-white py-3 px-4 border-0 d-flex align-items-center gap-3">
            <div class="p-2 bg-white bg-opacity-25 rounded-3"><i class="bi bi-box-seam-fill fs-5"></i></div>
            <div>
                <h6 class="fw-bold mb-0">SIAP DISERAHKAN / DIPANGGIL</h6>
                <small class="text-white text-opacity-75">Obat selesai diracik. Silakan panggil pasien.</small>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4 text-secondary small fw-bold border-0">NO. URUT</th>
                            <th class="text-secondary small fw-bold border-0">NAMA PASIEN</th>
                            <th class="text-secondary small fw-bold border-0">POLI ASAL</th>
                            <th class="text-center text-secondary small fw-bold border-0">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = mysqli_fetch_assoc($res_ready)): ?>
                        <tr>
                            <td class="ps-4">
                                <div class="badge bg-success fs-5 p-2 rounded-3 shadow-sm" style="min-width: 50px;">
                                    <?= $row['nomor_antrian'] ?>
                                </div>
                            </td>
                            <td>
                                <h6 class="fw-bold text-dark mb-0"><?= strtoupper($row['nama']) ?></h6>
                                <span class="badge bg-light text-secondary border"><?= $row['no_rm'] ?></span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= strtoupper($row['nama_poli']) ?></span>
                            </td>
                            <td class="text-center">
                                <div class="d-flex justify-content-center gap-2">
                                    <form method="POST" class="m-0">
                                        <input type="hidden" name="panggil_id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold rounded-pill shadow-sm">
                                            <i class="bi bi-megaphone-fill me-1"></i> PANGGIL
                                        </button>
                                    </form>
                                    <form method="POST" class="m-0" onsubmit="return confirm('Serahkan obat kepada pasien?');">
                                        <input type="hidden" name="serahkan_id" value="<?= $row['id'] ?>">
                                        <button type="submit" class="btn btn-success btn-sm px-3 fw-bold rounded-pill shadow-sm">
                                            <i class="bi bi-check-lg me-1"></i> SERAHKAN
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
    </div>

    <!-- 2. SECTION: ANTRIAN RESEP MASUK -->
    <div class="card border-0 shadow-sm rounded-4 mb-5 animate-in delay-1">
        <div class="card-header bg-white py-3 px-4 border-bottom">
            <h6 class="fw-bold text-dark mb-0">ANTRIAN RESEP MASUK (PERLU DIPROSES)</h6>
        </div>
        <div class="card-body p-0">
            <div class="scroll-container-vertical" id="processQueueContainer" style="max-height: 520px; overflow-y: auto;">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light sticky-top">
                        <tr>
                            <th class="ps-4 py-3 text-secondary border-0 small fw-bold" style="width: 100px;">NO. URUT</th>
                            <th class="py-3 text-secondary border-0 small fw-bold">IDENTITAS PASIEN</th>
                            <th class="py-3 text-secondary border-0 small fw-bold text-center">STATUS BAYAR</th>
                            <th class="py-3 text-secondary border-0 small fw-bold text-end pe-4">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($res_process) > 0): ?>
                            <?php while($row = mysqli_fetch_assoc($res_process)): ?>
                                <tr>
                                    <td class="text-center ps-4">
                                        <div class="badge bg-light text-dark border fs-6 p-2 rounded-3" style="min-width: 45px;">
                                            <?= $row['nomor_antrian'] ?>
                                        </div>
                                    </td>
                                    <td>
                                        <h6 class="fw-bold text-dark mb-0 text-truncate"><?= strtoupper($row['nama']) ?></h6>
                                        <small class="text-muted">
                                            <i class="bi bi-hospital me-1"></i><?= strtoupper($row['nama_poli']) ?>
                                        </small>
                                        <div class="mt-1 d-flex gap-1">
                                            <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 rounded-pill">
                                                <?= $row['item_count'] ?> Item Stok
                                            </span>
                                            <?php if ($row['external_count'] > 0): ?>
                                                <span class="badge bg-purple-100 text-purple-800 border border-purple-200 rounded-pill" style="background:#f3e8ff; color:#6b21a8; border-color:#e9d5ff">
                                                    + <?= $row['external_count'] ?> REBARY (LUAR)
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?php if (strtolower($row['jenis_pembayaran']) == 'bpjs'): ?>
                                            <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-1 rounded-pill">JAMINAN BPJS</span>
                                        <?php else: ?>
                                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-1 rounded-pill">LUNAS UMUM</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-4">
                                        <a href="proses.php?id=<?= $row['id'] ?>" class="btn btn-warning text-dark px-3 py-2 rounded-pill fw-bold shadow-sm hover-shadow">
                                            <i class="bi bi-mortarboard-fill me-2"></i>RACIK OBAT
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="text-center py-5">
                                    <div class="mb-2"><i class="bi bi-inbox fs-1 text-secondary opacity-25"></i></div>
                                    <h6 class="fw-bold text-muted mb-0">TIDAK ADA RESEP BARU</h6>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<style>
    .hover-shadow:hover { transform: translateY(-2px); box-shadow: 0 5px 15px rgba(0,0,0,0.1) !important; transition: all 0.2s; }
    .animate-in { animation: fadeIn 0.5s ease-out forwards; opacity: 0; }
    .delay-1 { animation-delay: 0.1s; }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
</style>


<script>
/**
 * REAL-TIME POLLING APOTEK (Standardized with Flicker Prevention)
 */
let lastReadyHash = '';
let lastProcessHash = '';

async function pollApotek() {
    try {
        const response = await fetch('../../app/ajax/get_apotek_data.php');
        if (!response.ok) return;
        
        const data = await response.json();
        
        // 1. Update Ready Container
        const readyContainer = document.getElementById('readyQueueContainer');
        if (data.ready.length === 0) {
            readyContainer.style.display = 'none';
        } else {
            readyContainer.style.display = 'block';
            let readyHtml = `
            <div class="card border-0 shadow-sm rounded-4 mb-4 animate-in">
                <div class="card-header bg-success text-white py-3 px-4 border-0 d-flex align-items-center gap-3">
                    <div class="p-2 bg-white bg-opacity-25 rounded-3"><i class="bi bi-box-seam-fill fs-5"></i></div>
                    <div>
                        <h6 class="fw-bold mb-0">SIAP DISERAHKAN / DIPANGGIL</h6>
                        <small class="text-white text-opacity-75">Obat selesai diracik. Silakan panggil pasien.</small>
                    </div>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4 text-secondary small fw-bold border-0">NO. URUT</th>
                                    <th class="text-secondary small fw-bold border-0">NAMA PASIEN</th>
                                    <th class="text-secondary small fw-bold border-0">POLI ASAL</th>
                                    <th class="text-center text-secondary small fw-bold border-0">AKSI</th>
                                </tr>
                            </thead>
                            <tbody>`;
            
            data.ready.forEach(row => {
                readyHtml += `
                <tr>
                    <td class="ps-4">
                        <div class="badge bg-success fs-5 p-2 rounded-3 shadow-sm" style="min-width: 50px;">
                            ${row.nomor_antrian}
                        </div>
                    </td>
                    <td>
                        <h6 class="fw-bold text-dark mb-0">${row.nama.toUpperCase()}</h6>
                        <span class="badge bg-light text-secondary border">${row.no_rm}</span>
                    </td>
                    <td>
                        <span class="badge bg-light text-dark border">${row.nama_poli.toUpperCase()}</span>
                    </td>
                    <td class="text-center">
                        <div class="d-flex justify-content-center gap-2">
                            <form method="POST" class="m-0">
                                <input type="hidden" name="panggil_id" value="${row.id}">
                                <button type="submit" class="btn btn-primary btn-sm px-3 fw-bold rounded-pill shadow-sm">
                                    <i class="bi bi-megaphone-fill me-1"></i> PANGGIL
                                </button>
                            </form>
                            <form method="POST" class="m-0" onsubmit="return confirm('Serahkan obat kepada pasien?');">
                                <input type="hidden" name="serahkan_id" value="${row.id}">
                                <button type="submit" class="btn btn-success btn-sm px-3 fw-bold rounded-pill shadow-sm">
                                    <i class="bi bi-check-lg me-1"></i> SERAHKAN
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>`;
            });
            
            readyHtml += `</tbody></table></div></div></div>`;
            // FLICKER PREVENTION: Only update if data changed
            const currentReadyHash = JSON.stringify(data.ready);
            if (currentReadyHash !== lastReadyHash) {
                readyContainer.innerHTML = readyHtml;
                lastReadyHash = currentReadyHash;
            }
        }

        // 2. Update Process Container
        const processContainer = document.getElementById('processQueueContainer');
        if (data.process.length === 0) {
            processContainer.innerHTML = `
                <table class="table table-hover align-middle mb-0">
                    <tbody>
                        <tr>
                            <td colspan="4" class="text-center py-5">
                                <div class="mb-2"><i class="bi bi-inbox fs-1 text-secondary opacity-25"></i></div>
                                <h6 class="fw-bold text-muted mb-0">TIDAK ADA RESEP BARU</h6>
                            </td>
                        </tr>
                    </tbody>
                </table>`;
        } else {
            let processHtml = `
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light sticky-top">
                        <tr>
                            <th class="ps-4 py-3 text-secondary border-0 small fw-bold" style="width: 100px;">NO. URUT</th>
                            <th class="py-3 text-secondary border-0 small fw-bold">IDENTITAS PASIEN</th>
                            <th class="py-3 text-secondary border-0 small fw-bold text-center">STATUS BAYAR</th>
                            <th class="py-3 text-secondary border-0 small fw-bold text-end pe-4">AKSI</th>
                        </tr>
                    </thead>
                    <tbody>`;
            
            data.process.forEach(row => {
                const badge = row.jenis_pembayaran.toLowerCase() === 'bpjs' 
                    ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-1 rounded-pill">JAMINAN BPJS</span>'
                    : '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-1 rounded-pill">LUNAS UMUM</span>';
                
                processHtml += `
                <tr>
                    <td class="text-center ps-4">
                        <div class="badge bg-light text-dark border fs-6 p-2 rounded-3" style="min-width: 45px;">
                            ${row.nomor_antrian}
                        </div>
                    </td>
                    <td>
                        <h6 class="fw-bold text-dark mb-0 text-truncate">${row.nama.toUpperCase()}</h6>
                        <small class="text-muted">
                            <i class="bi bi-hospital me-1"></i>${row.nama_poli.toUpperCase()}
                        </small>
                        <div class="mt-1 d-flex gap-1">
                            <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 rounded-pill">
                                ${row.item_count || 0} Item Stok
                            </span>
                            ${row.external_count > 0 ? `
                                <span class="badge bg-purple-100 text-purple-800 border border-purple-200 rounded-pill" style="background:#f3e8ff; color:#6b21a8; border-color:#e9d5ff">
                                    + ${row.external_count} REBARY (LUAR)
                                </span>
                            ` : ''}
                        </div>
                    </td>
                    <td class="text-center">${badge}</td>
                    <td class="text-end pe-4">
                        <a href="proses.php?id=${row.id}" class="btn btn-warning text-dark px-3 py-2 rounded-pill fw-bold shadow-sm hover-shadow">
                            <i class="bi bi-mortarboard-fill me-2"></i>RACIK OBAT
                        </a>
                    </td>
                </tr>`;
            });
            
            processHtml += `</tbody></table>`;
            // FLICKER PREVENTION: Only update if data changed
            const currentProcessHash = JSON.stringify(data.process);
            if (currentProcessHash !== lastProcessHash) {
                processContainer.innerHTML = processHtml;
                lastProcessHash = currentProcessHash;
            }
        }
        
    } catch (err) {
        console.error('Apotek Polling error:', err);
    }
}

// Jalankan polling setiap 10 detik
setInterval(pollApotek, 10000);
</script>

<!-- MODAL SUKSES PENYERAHAN OBAT -->
<div class="modal fade" id="modalDispenseSuccess" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius: 24px; overflow: hidden; border: none;">
            <div class="modal-body text-center p-5" style="background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
                <!-- Success Icon -->
                <div class="mb-4">
                    <div class="success-checkmark" style="width: 100px; height: 100px; margin: 0 auto; position: relative;">
                        <div style="width: 100px; height: 100px; border-radius: 50%; background: #059669; display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 30px rgba(5, 150, 105, 0.3); animation: scaleIn 0.3s ease-out;">
                            <i class="bi bi-check-lg" style="font-size: 4rem; color: white; font-weight: bold;"></i>
                        </div>
                    </div>
                </div>

                <!-- Success Message -->
                <h3 class="fw-bold mb-2" style="color: #065f46;">Obat Berhasil Diserahkan!</h3>
                <p class="text-muted mb-4">Penyerahan obat kepada pasien telah dicatat dalam sistem</p>

                <!-- Patient Info -->
                <div class="bg-white rounded-4 p-4 mb-4 shadow-sm">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted">Nama Pasien:</span>
                        <span class="fw-bold fs-5 text-success" id="successPatientName">-</span>
                    </div>
                </div>

                <!-- Action Button -->
                <div class="d-grid">
                    <button type="button" class="btn btn-success btn-lg" data-bs-dismiss="modal" style="border-radius: 14px; padding: 16px; font-weight: 600; box-shadow: 0 8px 20px rgba(5, 150, 105, 0.3);">
                        <i class="bi bi-check-circle-fill me-2"></i>
                        Selesai
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@keyframes scaleIn {
    0% {
        transform: scale(0);
        opacity: 0;
    }
    50% {
        transform: scale(1.1);
    }
    100% {
        transform: scale(1);
        opacity: 1;
    }
}
</style>

<script>
<?php if ($dispensing_success): ?>
// Auto-trigger success modal
window.addEventListener('load', function() {
    console.log('Dispensing Success: Triggering Modal');
    
    if (typeof bootstrap === 'undefined') {
        console.error('Bootstrap JS not loaded!');
        alert('Obat BERHASIL diserahkan!\nPasien: <?= htmlspecialchars($dispensed_patient_name) ?>');
        return;
    }

    const modalEl = document.getElementById('modalDispenseSuccess');
    if (modalEl) {
        const successPatientName = document.getElementById('successPatientName');
        if (successPatientName) successPatientName.textContent = '<?= htmlspecialchars($dispensed_patient_name) ?>';

        try {
            const modalSuccess = new bootstrap.Modal(modalEl, {
                backdrop: 'static',
                keyboard: false
            });
            modalSuccess.show();
            console.log('Modal shown');
        } catch (e) {
            console.error('Failed to show modal:', e);
        }
    } else {
        console.error('Modal element #modalDispenseSuccess not found!');
    }
});
<?php endif; ?>
</script>

<?php require_once $ROOT . '/partials/footer_apotek.php'; ?>



