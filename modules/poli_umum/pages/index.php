<?php
session_start();

/*
|--------------------------------------------------------------------------
| ROOT PROJECT
| C:\xampp\htdocs\puskesmas
|--------------------------------------------------------------------------
*/
$ROOT = dirname(__DIR__, 3);


// CORE
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

// AUTH: hanya role poli (3)
requireRole(3);

$nama_user = $_SESSION['nama'] ?? 'Petugas Poli';
$poli_id = (int)($_SESSION['poli_id'] ?? 0);
// RESET ANTRIAN HARIAN
$stmt_reset = mysqli_prepare(
    $koneksi,
    "UPDATE kunjungan
     SET status = 'selesai'
     WHERE status = 'menunggu_poli'
       AND poli_id = ?
       AND DATE(tgl_kunjungan) < CURDATE()"
);
if ($stmt_reset) {
    mysqli_stmt_bind_param($stmt_reset, "i", $poli_id);
    mysqli_stmt_execute($stmt_reset);
    mysqli_stmt_close($stmt_reset);
}

if ($poli_id !== 1) {
    echo "<div class='container text-center mt-5'><h5 class='text-danger'>Akses ditolak: Bukan Poli Umum</h5></div>";
    exit;
}

$page_title = "Layanan Poli Umum";
$active_menu = "layanan_poli";

function column_exists(mysqli $koneksi, string $table, string $column): bool
{
    $sql = "
        SELECT 1
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = ?
          AND COLUMN_NAME = ?
        LIMIT 1
    ";
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 'ss', $table, $column);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    $exists = mysqli_stmt_num_rows($stmt) > 0;
    mysqli_stmt_close($stmt);
    return $exists;
}

// ===============================
// UPDATE STATUS POLI
// ===============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_status'])) {
    $status = $_POST['set_status'];
    $allowed = ['aktif', 'belum_hadir', 'tutup'];
    if (in_array($status, $allowed, true)) {
        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE poli SET status_layanan = ? WHERE id = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($stmt, "si", $status, $poli_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    header("Location: index.php");
    exit;
}

// ===============================
// PANGGIL ANTRIAN
// ===============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['panggil'])) {
    $kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
    if ($kunjungan_id) {
        $stmt = mysqli_prepare($koneksi, "
            UPDATE kunjungan
            SET status = 'antri',
                audio_called = 1,
                waktu_panggil = NOW()
            WHERE id = ?
              AND poli_id = ?
              AND status IN ('menunggu_poli','antri')
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($koneksi, "
            SELECT id, nomor_antrian, poli_id
            FROM kunjungan
            WHERE id = ?
              AND poli_id = ?
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ($row) {
            $stmt = mysqli_prepare($koneksi, "
                SELECT id
                FROM audio_queue
                WHERE kunjungan_id = ?
                  AND status IN ('pending','playing')
                LIMIT 1
            ");
            mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
            mysqli_stmt_execute($stmt);
            $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if (!$exists) {
                $stmt = mysqli_prepare($koneksi, "
                    INSERT INTO audio_queue (kunjungan_id, poli_id, nomor_antrian, status)
                    VALUES (?, ?, ?, 'pending')
                ");
                mysqli_stmt_bind_param(
                    $stmt,
                    "iis",
                    $kunjungan_id,
                    $row['poli_id'],
                    $row['nomor_antrian']
                );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }
    header("Location: index.php");
    exit;
}

// ===============================
// SELESAI & Lewati
// ===============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['selesai'])) {
    $kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
    if ($kunjungan_id) {
        // Cek apakah ada estimasi obat yang belum disimpan
        $stmt = mysqli_prepare($koneksi, "
            SELECT biaya_obat_estimasi FROM kunjungan WHERE id = ? LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
        mysqli_stmt_execute($stmt);
        $kunjungan_data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        
        $stmt = mysqli_prepare($koneksi, "
            UPDATE kunjungan
            SET status = CASE
                WHEN jenis_pembayaran = 'bpjs' THEN 'lunas'
                ELSE 'menunggu_bayar'
            END
            WHERE id = ?
              AND poli_id = ?
              AND status IN ('antri','dipanggil','periksa')
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($koneksi, "
            UPDATE audio_queue
            SET status = 'done',
                finished_at = NOW()
            WHERE kunjungan_id = ?
              AND status IN ('pending','playing')
        ");
        mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['Lewati'])) {
    $kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
    if ($kunjungan_id) {
        $stmt = mysqli_prepare($koneksi, "
            UPDATE kunjungan
            SET status = 'terlewat',
                audio_called = 0,
                waktu_panggil = NOW()
            WHERE id = ?
              AND poli_id = ?
              AND status IN ('antri','dipanggil')
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        $stmt = mysqli_prepare($koneksi, "
            UPDATE audio_queue
            SET status = 'done',
                finished_at = NOW()
            WHERE kunjungan_id = ?
              AND status IN ('pending','playing')
        ");
        mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
    header("Location: index.php");
    exit;
}

// ===============================
// CEK TABEL REKAM MEDIS
// ===============================
$rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';
$has_rekam_table = false;
$stmt = mysqli_prepare(
    $koneksi,
    "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "s", $rekam_table);
    mysqli_stmt_execute($stmt);
    $has_rekam_table = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
    mysqli_stmt_close($stmt);
}

// ===============================
// SIMPAN PEMERIKSAAN POLI
// ===============================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_pemeriksaan'])) {
    $kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
    $hasil = trim($_POST['hasil_pemeriksaan'] ?? '');
    $diagnosa = trim($_POST['diagnosa'] ?? '');
    $tindakan = trim($_POST['tindakan'] ?? '');
    $resep = trim($_POST['resep'] ?? '');
    $rujukan = trim($_POST['rujukan'] ?? '');

    $error_message = null;
    if (!$has_rekam_table) {
        $error_message = 'Tabel rekam_medis belum tersedia.';
    } elseif (!$kunjungan_id) {
        $error_message = 'Kunjungan tidak valid.';
    } elseif ($hasil === '' && $diagnosa === '' && $tindakan === '' && $resep === '' && $rujukan === '') {
        $error_message = 'Minimal isi salah satu field pemeriksaan.';
    } else {
        $stmt = mysqli_prepare($koneksi, "
            SELECT id, pasien_id
            FROM kunjungan
            WHERE id = ?
              AND poli_id = ?
              AND DATE(tgl_kunjungan) = CURDATE()
              AND status IN ('antri', 'dipanggil', 'periksa')
            LIMIT 1
        ");
        mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
        mysqli_stmt_execute($stmt);
        $kunjungan_row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$kunjungan_row) {
            $error_message = 'Kunjungan tidak ditemukan untuk poli ini.';
        } else {
            $stmt = mysqli_prepare($koneksi, "
                SELECT id
                FROM $rekam_table
                WHERE kunjungan_id = ?
                  AND poli_id = ?
                LIMIT 1
            ");
            mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
            mysqli_stmt_execute($stmt);
            $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($exists) {
                $stmt = mysqli_prepare($koneksi, "
                    UPDATE $rekam_table
                    SET hasil_pemeriksaan = ?,
                        diagnosa = ?,
                        tindakan = ?,
                        resep = ?,
                        rujukan = ?,
                        updated_at = NOW()
                    WHERE kunjungan_id = ?
                      AND poli_id = ?
                    LIMIT 1
                ");
                mysqli_stmt_bind_param(
                    $stmt,
                    "sssssii",
                    $hasil,
                    $diagnosa,
                    $tindakan,
                    $resep,
                    $rujukan,
                    $kunjungan_id,
                    $poli_id
                );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } else {
                $stmt = mysqli_prepare($koneksi, "
                    INSERT INTO $rekam_table
                        (kunjungan_id, pasien_id, poli_id, hasil_pemeriksaan, diagnosa, tindakan, resep, rujukan, created_at)
                    VALUES
                        (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                mysqli_stmt_bind_param(
                    $stmt,
                    "iiisssss",
                    $kunjungan_id,
                    $kunjungan_row['pasien_id'],
                    $poli_id,
                    $hasil,
                    $diagnosa,
                    $tindakan,
                    $resep,
                    $rujukan
                );
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }

    if ($error_message) {
        $_SESSION['pemeriksaan_error'] = $error_message;
    } else {
        $_SESSION['pemeriksaan_success'] = 'Pemeriksaan tersimpan. Anda dapat membuka kembali pasien ini untuk menyesuaikan data bila diperlukan.';
    }

    header("Location: index.php");
    exit;
}

// ===============================
// DATA POLI
// ===============================
$stmt = mysqli_prepare(
    $koneksi,
    "SELECT nama_poli, status_layanan FROM poli WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmt, "i", $poli_id);
mysqli_stmt_execute($stmt);
$poli = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

$poli_name = $poli['nama_poli'] ?? 'Poli Umum';

$poli_icon_map = [
    1 => BASE_URL . '/public/images/logo.png',
    2 => BASE_URL . '/public/images/tooth.png',
    3 => BASE_URL . '/public/images/kia.png',
    4 => BASE_URL . '/public/images/mtbs.png',
    5 => BASE_URL . '/public/images/imunisasi.png',
    6 => BASE_URL . '/public/images/gizi.png',
    7 => BASE_URL . '/public/images/lansia.png'
];
$poli_icon = $poli_icon_map[$poli_id] ?? BASE_URL . '/public/images/logo.png';
$status_layanan = $poli['status_layanan'] ?? 'belum_hadir';
$page_title = $poli_name;

// ===============================
// ANTRIAN AKTIF & MENUNGGU
// ===============================
$antrian_aktif = null;
$antrian_status = null;

// AUTO SET ANTRIAN AKTIF
$has_active = false;
$stmt = mysqli_prepare(
    $koneksi,
    "SELECT 1 FROM kunjungan
     WHERE poli_id = ?
       AND DATE(tgl_kunjungan) = CURDATE()
       AND status IN ('antri','dipanggil','periksa')
     LIMIT 1"
);
if ($stmt) {
    mysqli_stmt_bind_param($stmt, "i", $poli_id);
    mysqli_stmt_execute($stmt);
    $has_active = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
    mysqli_stmt_close($stmt);
}

if (!$has_active) {
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT id
         FROM kunjungan
         WHERE poli_id = ?
           AND DATE(tgl_kunjungan) = CURDATE()
           AND status = 'menunggu_poli'
         ORDER BY nomor_antrian ASC, tgl_kunjungan ASC, id ASC
         LIMIT 1"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $poli_id);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if ($row) {
            $stmt = mysqli_prepare(
                $koneksi,
                "UPDATE kunjungan
                 SET status = 'antri'
                 WHERE id = ?
                   AND status = 'menunggu_poli'
                 LIMIT 1"
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "i", $row['id']);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
        }
    }
}
$status_priority = ['periksa','dipanggil','antri'];
foreach ($status_priority as $status) {
    $orderSql = $status === 'antri'
        ? "k.nomor_antrian ASC, k.tgl_kunjungan ASC, k.id ASC"
        : "k.tgl_kunjungan ASC, k.id ASC";
    $stmt = mysqli_prepare($koneksi, "
        SELECT 
            k.id,
            k.nomor_antrian,
            k.status,
            p.nama AS nama_pasien
        FROM kunjungan k
        JOIN pasien p ON p.id = k.pasien_id
        WHERE k.poli_id = ?
          AND DATE(k.tgl_kunjungan) = CURDATE()
          AND k.status = ?
        ORDER BY $orderSql
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "is", $poli_id, $status);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($row) {
        $antrian_aktif = $row;
        $antrian_status = $row['status'];
        break;
    }
}

$jumlah_menunggu = 0;
$exclude_id = $antrian_aktif['id'] ?? 0;
$stmt = mysqli_prepare($koneksi, "
    SELECT
        COUNT(*) AS total
    FROM kunjungan
    WHERE poli_id = ?
      AND DATE(tgl_kunjungan) = CURDATE()
      AND status IN ('menunggu_poli', 'antri', 'dipanggil')
      AND id <> ?
");
mysqli_stmt_bind_param($stmt, "ii", $poli_id, $exclude_id);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);
if ($row) {
    $jumlah_menunggu = (int)$row['total'];
}

$antrian_menunggu = [];
$stmt = mysqli_prepare($koneksi, "
    SELECT 
        k.id,
        k.nomor_antrian,
        k.status,
        p.nama AS nama_pasien
    FROM kunjungan k
    JOIN pasien p ON p.id = k.pasien_id
    WHERE k.poli_id = ?
      AND DATE(k.tgl_kunjungan) = CURDATE()
      AND k.status IN ('menunggu_poli', 'antri', 'dipanggil')
      AND k.id <> ?
    ORDER BY k.nomor_antrian ASC, k.tgl_kunjungan ASC, k.id ASC
    LIMIT 5
");
mysqli_stmt_bind_param($stmt, "ii", $poli_id, $exclude_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
while ($row = mysqli_fetch_assoc($result)) {
    $antrian_menunggu[] = $row;
}
mysqli_stmt_close($stmt);

$detail_kunjungan = null;
$kunjungan_id_aktif = $antrian_aktif['id'] ?? null;
if ($kunjungan_id_aktif) {
    $has_screened_at = column_exists($koneksi, 'kunjungan', 'screened_at');
    $has_hasil_skrining = column_exists($koneksi, 'kunjungan', 'hasil_skrining');
    $select_screened_at = $has_screened_at ? 'k.screened_at' : 'NULL';
    $select_hasil = $has_hasil_skrining ? 'k.hasil_skrining' : 'NULL';
    $stmt = mysqli_prepare($koneksi, "
        SELECT
            k.id AS kunjungan_id,
            k.nomor_antrian,
            k.status,
            k.tgl_kunjungan,
            {$select_screened_at} AS screened_at,
            k.keluhan,
            k.jenis_pembayaran,
            {$select_hasil} AS hasil_skrining,
            k.suhu,
            k.tekanan_sistol,
            k.tekanan_diastol,
            k.nadi,
            k.pernapasan,
            k.berat_badan,
            k.tinggi_badan,
            k.spo2,
            k.status_kehamilan,
            p.nama AS nama_pasien,
            p.no_rm,
            p.tgl_lahir,
            p.jk,
            pol.nama_poli
        FROM kunjungan k
        JOIN pasien p ON p.id = k.pasien_id
        JOIN poli pol ON pol.id = k.poli_id
        WHERE k.id = ?
          AND k.poli_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id_aktif, $poli_id);
    mysqli_stmt_execute($stmt);
    $detail_kunjungan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$rekam_medis = null;
if ($has_rekam_table && $kunjungan_id_aktif) {
    $stmt = mysqli_prepare($koneksi, "
        SELECT
            hasil_pemeriksaan,
            diagnosa,
            tindakan,
            resep,
            rujukan,
            created_at,
            updated_at
        FROM $rekam_table
        WHERE kunjungan_id = ?
          AND poli_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id_aktif, $poli_id);
    mysqli_stmt_execute($stmt);
    $rekam_medis = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$rekam_last_saved = null;
if (!empty($rekam_medis)) {
    $rekam_last_saved = $rekam_medis['updated_at'] ?: $rekam_medis['created_at'];
}

$status_labels = [
    'periksa' => ['label' => 'Sedang Pemeriksaan', 'badge' => 'bg-primary'],
    'dipanggil' => ['label' => 'Dipanggil', 'badge' => 'bg-info'],
    'antri' => ['label' => 'Menunggu Pemeriksaan', 'badge' => 'bg-warning text-dark']
];

if ($antrian_aktif) {
    $aktif_nomor = $antrian_aktif['nomor_antrian'] ?? '-';
    $aktif_nama = $antrian_aktif['nama_pasien'] ?? '-';
    $aktif_label = $status_labels[$antrian_status]['label'] ?? 'Menunggu';
    $aktif_badge = $status_labels[$antrian_status]['badge'] ?? 'bg-secondary';
    $aksi_disabled = '';
} else {
    $aktif_nomor = '-';
    $aktif_nama = 'Belum ada antrian';
    $aktif_label = 'Belum ada antrian';
    $aktif_badge = 'bg-secondary';
    $aksi_disabled = 'disabled';
}

$panggil_target_id = $antrian_aktif['id'] ?? ($antrian_menunggu[0]['id'] ?? 0);
$can_panggil = $panggil_target_id > 0;
$panggil_disabled = $can_panggil ? '' : 'disabled';

$status_poli_badge = 'bg-secondary';
if ($status_layanan === 'aktif') {
    $status_poli_badge = 'bg-success';
} elseif ($status_layanan === 'belum_hadir') {
    $status_poli_badge = 'bg-warning text-dark';
} elseif ($status_layanan === 'tutup') {
    $status_poli_badge = 'bg-danger';
}

$disable_status_aktif = $status_layanan === 'aktif' ? 'disabled' : '';
$disable_status_belum = $status_layanan === 'belum_hadir' ? 'disabled' : '';
$disable_status_tutup = $status_layanan === 'tutup' ? 'disabled' : '';

$pemeriksaan_success = $_SESSION['pemeriksaan_success'] ?? null;
$pemeriksaan_error = $_SESSION['pemeriksaan_error'] ?? null;
unset($_SESSION['pemeriksaan_success'], $_SESSION['pemeriksaan_error']);


require_once __DIR__ . '/../../../partials/header_poli.php';
?>

<style>
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 24px;
        margin-top: 5px;
        padding-bottom: 20px;
        border-bottom: 1px solid #e5e7eb;
    }

    .page-header h1 {
        font-size: 1.75rem;
        font-weight: 700;
        margin-bottom: 4px;
        color: var(--green-dark);
    }

    .header-info p {
        margin: 4px 0 0;
        color: #64748b;
        font-size: 0.95rem;
    }

    .poli-header-icon {
        width: 30px;
        height: 30px;
        object-fit: contain;
        margin-right: 8px;
    }

    /* PREMIUM STATUS CARD */
    .status-card-premium {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid var(--gray-200);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        padding: 20px 24px;
        margin-bottom: 24px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 20px;
    }

    .status-info {
        display: flex;
        align-items: center;
        gap: 16px;
    }

    .status-icon-circle {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        background: rgba(5, 150, 105, 0.1);
        color: var(--puskesmas-green);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
    }

    .status-text-wrap h6 {
        margin: 0;
        font-weight: 700;
        color: #1e293b;
    }

    .status-text-wrap p {
        margin: 2px 0 0;
        font-size: 0.8rem;
        color: #64748b;
    }

    .status-btn-group {
        display: flex;
        gap: 8px;
        background: #f1f5f9;
        padding: 4px;
        border-radius: 12px;
    }

    .status-btn {
        padding: 8px 16px;
        border-radius: 10px;
        font-size: 0.8rem;
        font-weight: 600;
        border: none;
        transition: all 0.2s ease;
        background: transparent;
        color: #64748b;
    }

    .status-btn.active.btn-aktif { background: white; color: #059669; box-shadow: 0 2px 8px rgba(5, 150, 105, 0.15); }
    .status-btn.active.btn-belum { background: white; color: #d97706; box-shadow: 0 2px 8px rgba(217, 119, 6, 0.15); }
    .status-btn.active.btn-tutup { background: white; color: #dc2626; box-shadow: 0 2px 8px rgba(220, 38, 38, 0.15); }

    /* ACTIVE QUEUE HERO */
    .hero-queue-card {
        background: #ffffff;
        border-radius: 20px;
        border: 1px solid var(--gray-200);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        overflow: hidden;
        height: 100%;
        display: flex;
        flex-direction: column;
    }

    .hero-header {
        padding: 16px;
        background: #f8fafc;
        border-bottom: 2px dashed #e2e8f0;
        text-align: center;
        font-weight: 700;
        letter-spacing: 0.1em;
        color: #64748b;
        font-size: 0.75rem;
    }

    .hero-body {
        padding: 40px 24px;
        text-align: center;
        flex-grow: 1;
        display: flex;
        flex-direction: column;
        justify-content: center;
        background: radial-gradient(circle at center, #ffffff 0%, #f9fafb 100%);
    }

    .queue-number-display {
        font-size: 5rem;
        font-weight: 900;
        line-height: 1;
        margin-bottom: 12px;
        background: linear-gradient(135deg, #059669, #065f46);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        letter-spacing: -2px;
    }

    .patient-name-display {
        font-size: 1.5rem;
        font-weight: 700;
        color: #1e293b;
        margin-bottom: 20px;
    }

    .queue-status-badge {
        display: inline-flex;
        align-items: center;
        padding: 6px 16px;
        border-radius: 999px;
        font-size: 0.85rem;
        font-weight: 700;
        margin-bottom: 32px;
    }

    .action-button-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 12px;
        padding: 24px;
        background: #f8fafc;
        border-top: 1px solid var(--gray-200);
    }

    .btn-premium-action {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 8px;
        padding: 12px;
        border-radius: 12px;
        font-weight: 700;
        font-size: 0.85rem;
        transition: all 0.2s cubic-bezier(0.16, 1, 0.3, 1);
        border: 1.5px solid transparent;
    }

    .btn-premium-action i { font-size: 1.25rem; }

    .btn-panggil { background: #eff6ff; color: #2563eb; border-color: #dbeafe; }
    .btn-panggil:hover:not(:disabled) { background: #dbeafe; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(37, 99, 235, 0.15); }

    .btn-periksa { background: #f0fdf4; color: #16a34a; border-color: #dcfce7; }
    .btn-periksa:hover:not(:disabled) { background: #dcfce7; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(22, 163, 74, 0.15); }

    .btn-lewati { background: #f1f5f9; color: #475569; border-color: #e2e8f0; }
    .btn-lewati:hover:not(:disabled) { background: #e2e8f0; transform: translateY(-2px); box-shadow: 0 4px 12px rgba(71, 85, 105, 0.15); }

    .btn-selesai { background: var(--puskesmas-green); color: white; }
    .btn-selesai:hover:not(:disabled) { background: var(--puskesmas-dark); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(5, 150, 105, 0.25); }

    .btn-premium-action:disabled {
        opacity: 0.5;
        background: #f1f5f9;
        color: #94a3b8;
        border-color: #e2e8f0;
        transform: none !important;
        box-shadow: none !important;
    }

    /* TICKET LIST STYLE */
    .ticket-list {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid var(--gray-200);
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        padding: 24px;
        height: 100%;
    }

    .ticket-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px;
        margin-bottom: 12px;
        background: #f8fafc;
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        transition: all 0.2s ease;
    }

    .ticket-item:hover {
        transform: scale(1.02);
        background: #ffffff;
        border-color: var(--puskesmas-green);
        box-shadow: 0 4px 12px rgba(5, 150, 105, 0.1);
    }

    .ticket-number { font-weight: 800; color: var(--puskesmas-green); font-size: 1.1rem; }
    .ticket-name { font-weight: 600; color: #334155; font-size: 0.9rem; }
    .ticket-status { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; color: #94a3b8; }

body.page-fade-out .main-container {
    opacity: 0;
    transform: translateY(8px);
    transition: opacity 0.2s ease, transform 0.2s ease;
}

</style>

            <div class="page-header">
                <div class="d-flex align-items-center gap-3">
                    <img src="<?= htmlspecialchars($poli_icon) ?>" alt="Icon Poli" style="width: 38px; height: 38px; object-fit: contain;">
                    <div class="header-info">
                        <h1 class="mb-0">Layanan <?= htmlspecialchars($poli_name) ?></h1>
                        <p class="text-muted mb-0">
                            Kelola antrian dan pemeriksaan pasien &middot; 
                            <strong><?= htmlspecialchars($nama_user) ?></strong>
                        </p>
                    </div>
                </div>
                <div class="d-none d-md-block">
                    <div class="badge bg-white shadow-sm text-dark border px-3 py-2 fs-6 rounded-pill">
                        <i class="bi bi-clock text-success me-2"></i><?= date('H:i') ?>
                    </div>
                </div>
            </div>

            <?php if ($pemeriksaan_success): ?>
                <div class="alert alert-success d-flex align-items-center" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i>
                    <div><?= htmlspecialchars($pemeriksaan_success) ?></div>
                </div>
            <?php endif; ?>

            <?php if ($pemeriksaan_error): ?>
                <div class="alert alert-danger d-flex align-items-center" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <div><?= htmlspecialchars($pemeriksaan_error) ?></div>
                </div>
            <?php endif; ?>

            
            






            <!-- ===============================
                    PANEL STATUS POLI
                ================================ -->
            <div class="status-card-premium">
                <div class="status-info">
                    <div class="status-icon-circle">
                        <i class="bi bi-activity"></i>
                    </div>
                    <div class="status-text-wrap">
                        <h6>Status Operasional Poli</h6>
                        <p>Tentukan ketersediaan layanan untuk loket pendaftaran</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <form method="post" class="status-btn-group">
                        <button type="submit" name="set_status" value="aktif" class="status-btn btn-aktif <?= $status_layanan === 'aktif' ? 'active' : '' ?>" <?= $disable_status_aktif ?>>
                            <i class="bi bi-play-circle me-1"></i>Aktif
                        </button>
                        <button type="submit" name="set_status" value="belum_hadir" class="status-btn btn-belum <?= $status_layanan === 'belum_hadir' ? 'active' : '' ?>" <?= $disable_status_belum ?>>
                            <i class="bi bi-clock me-1"></i>Belum Hadir
                        </button>
                        <button type="submit" name="set_status" value="tutup" class="status-btn btn-tutup <?= $status_layanan === 'tutup' ? 'active' : '' ?>" <?= $disable_status_tutup ?>>
                            <i class="bi bi-stop-circle me-1"></i>Tutup
                        </button>
                    </form>
                    <a href="../../../display_antrian_poli_umum.php" target="_blank" class="btn btn-outline-success d-flex align-items-center gap-2" style="white-space: nowrap; border-radius: 10px; padding: 10px 16px; font-weight: 600; font-size: 0.9rem; border: 1.5px solid #10b981; color: #059669; transition: all 0.2s ease;">
                        <i class="bi bi-tv"></i>
                        Lihat Display
                    </a>
                </div>
            </div>
            <!-- ===============================
                    PANEL ANTRIAN AKTIF
                ================================ -->
                <div class="row g-4 mb-4">
                    <!-- ANTRIAN AKTIF -->
                    <div class="col-lg-8">
                        <div class="hero-queue-card">
                            <div class="hero-header">
                                ANTRIAN YANG SEDANG DILAYANI
                            </div>
                            <div class="hero-body">
                                <div class="queue-number-display">
                                    <?= htmlspecialchars($aktif_nomor) ?>
                                </div>
                                <div class="patient-name-display">
                                    <?= htmlspecialchars($aktif_nama) ?>
                                </div>
                                <div>
                                    <span class="queue-status-badge <?= $aktif_badge ?>">
                                        <i class="bi bi-info-circle me-2"></i><?= htmlspecialchars($aktif_label) ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="action-button-grid">
                                <form method="post" class="m-0">
                                    <input type="hidden" name="kunjungan_id" value="<?= (int)($panggil_target_id ?? 0) ?>">
                                    <button class="btn btn-premium-action btn-panggil w-100" type="submit" name="panggil" <?= $panggil_disabled ?>>
                                        <i class="bi bi-megaphone-fill"></i>
                                        <span>Panggil</span>
                                    </button>
                                </form>

                                <?php if ($aksi_disabled): ?>
                                    <button class="btn btn-premium-action btn-periksa w-100" type="button" disabled>
                                        <i class="bi bi-clipboard2-pulse-fill"></i>
                                        <span>Periksa</span>
                                    </button>
                                <?php else: ?>
                                    <a class="btn btn-premium-action btn-periksa w-100" href="periksa.php?id=<?= (int)$antrian_aktif['id'] ?>" data-periksa-link>
                                        <i class="bi bi-clipboard2-pulse-fill"></i>
                                        <span>Periksa</span>
                                    </a>
                                <?php endif; ?>

                                <form method="post" class="m-0">
                                    <input type="hidden" name="kunjungan_id" value="<?= (int)($antrian_aktif['id'] ?? 0) ?>">
                                    <button class="btn btn-premium-action btn-lewati w-100" type="submit" name="Lewati" <?= $aksi_disabled ?>>
                                        <i class="bi bi-skip-forward-fill"></i>
                                        <span>Lewati</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <!-- ANTRIAN MENUNGGU -->
                    <div class="col-lg-4">
                        <div class="ticket-list">
                            <div class="d-flex justify-content-between align-items-center mb-4">
                                <h6 class="mb-0 fw-bold">
                                    <i class="bi bi-collection-play-fill me-2 text-primary"></i>Antrian Menunggu
                                </h6>
                                <span class="badge bg-primary rounded-pill" id="badge-menunggu"><?= number_format($jumlah_menunggu) ?></span>
                            </div>

                            <div class="ticket-container" id="side-queue-container">
                                <?php if (count($antrian_menunggu) > 0): ?>
                                    <?php foreach ($antrian_menunggu as $antri): ?>
                                        <div class="ticket-item">
                                            <div>
                                                <div class="ticket-number"><?= htmlspecialchars($antri['nomor_antrian']) ?></div>
                                                <div class="ticket-name"><?= htmlspecialchars($antri['nama_pasien']) ?></div>
                                            </div>
                                            <div class="ticket-status"><?= str_replace('_', ' ', $antri['status']) ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="text-center py-5">
                                        <div class="mb-3 text-muted" style="font-size: 2rem;">
                                            <i class="bi bi-cup-hot"></i>
                                        </div>
                                        <p class="text-muted small">Tidak ada antrian menunggu saat ini.</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
</div>

<script>
// Update jam setiap detik
setInterval(updateClock, 1000);
updateClock();

/**
 * REAL-TIME POLLING POLI
 */
async function pollPoli() {
    try {
        const response = await fetch('../../../app/ajax/get_poli_data.php');
        if (!response.ok) return;
        
        const data = await response.json();
        
        // 1. Update Badge Statistik
        const badge = document.getElementById('badge-menunggu');
        if (badge) badge.textContent = data.antrian.length;

        // 2. Update Side Queue Container 
        const sideContainer = document.getElementById('side-queue-container');
        if (sideContainer) {
            if (data.antrian.length === 0) {
                sideContainer.innerHTML = `
                    <div class="text-center py-5">
                        <div class="mb-3 text-muted" style="font-size: 2rem;"><i class="bi bi-cup-hot"></i></div>
                        <p class="text-muted small">Tidak ada antrian menunggu saat ini.</p>
                    </div>`;
            } else {
                let html = '';
                data.antrian.forEach(a => {
                    html += `
                        <div class="ticket-item">
                            <div>
                                <div class="ticket-number">${a.nomor_antrian}</div>
                                <div class="ticket-name">${a.nama}</div>
                            </div>
                            <div class="ticket-status">${a.status.replace('_', ' ')}</div>
                        </div>`;
                });
                sideContainer.innerHTML = html;
            }
        }
        
    } catch (err) {
        console.error('Poli Polling error:', err);
    }
}

// Jalankan polling setiap 7 detik
setInterval(pollPoli, 7000);

document.addEventListener('DOMContentLoaded', function() {
    var periksaLinks = document.querySelectorAll('[data-periksa-link]');
    if (!periksaLinks.length) {
        return;
    }

    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    periksaLinks.forEach(function(link) {
        link.addEventListener('click', function(event) {
            event.preventDefault();
            var target = link.getAttribute('href');
            if (!target) {
                return;
            }
            if (reduceMotion) {
                window.location.href = target;
                return;
            }
            document.body.classList.add('page-fade-out');
            setTimeout(function() {
                window.location.href = target;
            }, 200);
        });
    });
});
</script>

<?php require_once __DIR__ . '/../../../partials/footer_poli.php'; ?>
































