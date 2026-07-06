<?php
session_start();

/*
|--------------------------------------------------------------------------
| ROOT PROJECT
| C:\xampp\htdocs\puskesmas
|--------------------------------------------------------------------------
*/
$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(3);

$nama_user = $_SESSION['nama'] ?? 'Petugas Poli';
$poli_id = (int)($_SESSION['poli_id'] ?? 0);

if ($poli_id !== 1) {
    echo "<div class='container text-center mt-5'><h5 class='text-danger'>Akses ditolak: Bukan Poli Umum</h5></div>";
    exit;
}

// --- AJAX ICD-10 SEARCH ---
if (isset($_GET['action']) && $_GET['action'] === 'search_icd10') {
    $q = trim($_GET['q'] ?? '');
    $results = [];
    if (strlen($q) >= 1) {  // Reduced from 2 to 1 for faster suggestions
        $sq = mysqli_real_escape_string($koneksi, $q);
        $res = mysqli_query($koneksi, "SELECT code, name FROM ref_icd10 WHERE code LIKE '%$sq%' OR name LIKE '%$sq%' LIMIT 20");
        while($row = mysqli_fetch_assoc($res)) {
            $results[] = $row;
        }
    } else {
        // Smart Suggestion: Top 7 Frequent Diagnoses
        // Fallback static list for initial usage if transaction data is empty
        $common_diagnoses = [
            ['code' => 'J06.9', 'name' => 'Acute upper respiratory infection, unspecified'],
            ['code' => 'I10', 'name' => 'Essential (primary) hypertension'],
            ['code' => 'K30', 'name' => 'Dyspepsia'],
            ['code' => 'R50.9', 'name' => 'Fever, unspecified'],
            ['code' => 'K29.7', 'name' => 'Gastritis, unspecified'],
            ['code' => 'J00', 'name' => 'Acute nasopharyngitis [common cold]'],
            ['code' => 'M79.1', 'name' => 'Myalgia']
        ];
        
        // Try to fetch from real history first
        if (table_exists($koneksi, 'rekam_medis') && column_exists($koneksi, 'rekam_medis', 'icd10_code')) {
            $query_top = "
                SELECT icd10_code as code, icd10_name as name, COUNT(*) as frek 
                FROM rekam_medis 
                WHERE icd10_code != '' 
                GROUP BY icd10_code 
                ORDER BY frek DESC 
                LIMIT 7
            ";
            $res_top = mysqli_query($koneksi, $query_top);
            if ($res_top && mysqli_num_rows($res_top) > 0) {
                $results = [];
                while($row = mysqli_fetch_assoc($res_top)) {
                    $results[] = ['code' => $row['code'], 'name' => $row['name']];
                }
            } else {
                $results = $common_diagnoses;
            }
        } else {
            $results = $common_diagnoses;
        }
    }
    header('Content-Type: application/json');
    echo json_encode($results);
    exit;
}

// --- AJAX TINDAKAN SEARCH (MASTER TARIF) ---
if (isset($_GET['action']) && $_GET['action'] === 'search_tindakan') {
    $q = trim($_GET['q'] ?? '');
    $results = [];
    $sq = mysqli_real_escape_string($koneksi, $q);
    $query = "SELECT id, nama_tindakan, biaya FROM ref_tarif_tindakan rt 
              WHERE (nama_tindakan LIKE '%$sq%') 
              AND (rt.is_all_poli = 1 OR EXISTS (SELECT 1 FROM ref_tarif_poli_mapping m WHERE m.tarif_id = rt.id AND m.poli_id = $poli_id)) 
              LIMIT 15";
    $res = mysqli_query($koneksi, $query);
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $results[] = ['id' => $row['id'], 'name' => $row['nama_tindakan'], 'price' => (float)$row['biaya']];
        }
    }
    header('Content-Type: application/json');
    echo json_encode($results);
    exit;
}

$kunjungan_id = (int)($_GET['id'] ?? 0);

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

function table_exists(mysqli $koneksi, string $table): bool
{
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, 's', $table);
    mysqli_stmt_execute($stmt);
    $exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ? true : false;
    mysqli_stmt_close($stmt);
    return $exists;
}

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_pemeriksaan'])) {
    $kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
    $hasil = trim($_POST['hasil_pemeriksaan'] ?? '');
    $diagnosa = trim($_POST['diagnosa'] ?? '');
    $tindakan = trim($_POST['tindakan'] ?? '');
    $resep_catatan = '';
    $rujukan = trim($_POST['rujukan'] ?? '');
    $icd10_code = trim($_POST['icd10_code'] ?? '');
    $icd10_name = trim($_POST['icd10_name'] ?? '');
    $biaya_tindakan = (float)($_POST['biaya_tindakan'] ?? 0);
    $obat_ids = $_POST['obat_id'] ?? [];
    $qty_list = $_POST['qty'] ?? [];
    $aturan_list = $_POST['aturan_pakai'] ?? [];
    $resep_items = [];

    foreach ($obat_ids as $index => $obat_id) {
        $obat_id = (int)$obat_id;
        $qty = (int)($qty_list[$index] ?? 0);
        $aturan = trim($aturan_list[$index] ?? '');
        if ($obat_id > 0 && $qty > 0) {
            $resep_items[] = [
                'obat_id' => $obat_id,
                'qty' => $qty,
                'aturan_pakai' => $aturan !== '' ? $aturan : '-'
            ];
        }
    }

    $resep = '';
    if ($resep_items) {
        $resep = 'Resep poli: ' . count($resep_items) . ' item.';
    }

    $error_message = null;
    if (!$has_rekam_table) {
        $error_message = 'Tabel rekam_medis belum tersedia.';
    } elseif (!$kunjungan_id) {
        $error_message = 'Kunjungan tidak valid.';
    } elseif (
        $hasil === ''
        && $diagnosa === ''
        && $tindakan === ''
        && empty($resep_items)
        && $rujukan === ''
    ) {
        $error_message = 'Minimal isi salah satu field pemeriksaan.';
    } else {
        $stmt = mysqli_prepare($koneksi, "
            SELECT id, pasien_id, jenis_pembayaran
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

            $has_icd10 = column_exists($koneksi, $rekam_table, 'icd10_code');

            if ($exists) {
                if ($has_icd10) {
                    $stmt = mysqli_prepare($koneksi, "
                        UPDATE $rekam_table
                        SET hasil_pemeriksaan = ?,
                            diagnosa = ?,
                            icd10_code = ?,
                            icd10_name = ?,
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
                        "sssssssii",
                        $hasil,
                        $diagnosa,
                        $icd10_code,
                        $icd10_name,
                        $tindakan,
                        $resep,
                        $rujukan,
                        $kunjungan_id,
                        $poli_id
                    );
                } else {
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
                }
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            } else {
                if ($has_icd10) {
                    $stmt = mysqli_prepare($koneksi, "
                        INSERT INTO $rekam_table
                            (kunjungan_id, pasien_id, poli_id, hasil_pemeriksaan, diagnosa, icd10_code, icd10_name, tindakan, resep, rujukan, created_at)
                        VALUES
                            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    mysqli_stmt_bind_param(
                        $stmt,
                        "iiisssssss",
                        $kunjungan_id,
                        $kunjungan_row['pasien_id'],
                        $poli_id,
                        $hasil,
                        $diagnosa,
                        $icd10_code,
                        $icd10_name,
                        $tindakan,
                        $resep,
                        $rujukan
                    );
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
                }
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                // Update Biaya Tindakan
                $stmt = mysqli_prepare($koneksi, "UPDATE rekam_medis SET biaya_tindakan = ? WHERE kunjungan_id = ? AND poli_id = ?");
                mysqli_stmt_bind_param($stmt, "dii", $biaya_tindakan, $kunjungan_id, $poli_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }

            $tebus_luar = isset($_POST['tebus_luar']) && $_POST['tebus_luar'] == '1';

            if (table_exists($koneksi, 'resep_poli') && table_exists($koneksi, 'resep_poli_item')) {
                // Hapus resep lama dulu (reset)
                $stmt = mysqli_prepare($koneksi, "DELETE FROM resep_poli WHERE kunjungan_id = ?");
                mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);

                // Re-process resep items with source tracking
                $is_luar_array = $_POST['is_luar'] ?? [];
                $resep_items_processed = [];
                $has_internal = false;
                $has_external = false;

                foreach ($_POST['obat_id'] as $idx => $obat_id) {
                    if (!$obat_id) continue;
                    
                    $item_is_luar = isset($is_luar_array[$idx]) ? 1 : 0;
                    if ($item_is_luar) $has_external = true; else $has_internal = true;

                    $resep_items_processed[] = [
                        'obat_id' => (int)$obat_id,
                        'qty' => (int)($_POST['qty'][$idx] ?? 0),
                        'aturan_pakai' => $_POST['aturan_pakai'][$idx] ?? '',
                        'is_luar' => $item_is_luar
                    ];
                }

                if ($resep_items_processed) {
                    // Logic Normal: Simpan Resep
                    $stmt = mysqli_prepare($koneksi, "
                        INSERT INTO resep_poli (kunjungan_id, pasien_id, poli_id, catatan, created_at)
                        VALUES (?, ?, ?, ?, NOW())
                    ");
                    mysqli_stmt_bind_param($stmt, "iiis", $kunjungan_id, $kunjungan_row['pasien_id'], $poli_id, $resep_catatan);
                    mysqli_stmt_execute($stmt);
                    $resep_poli_id = (int)mysqli_insert_id($koneksi);
                    mysqli_stmt_close($stmt);

                    if ($resep_poli_id) {
                        $stmt = mysqli_prepare($koneksi, "INSERT INTO resep_poli_item (resep_poli_id, obat_id, qty, aturan_pakai, is_luar, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                        foreach ($resep_items_processed as $item) {
                            mysqli_stmt_bind_param($stmt, "iiisi", $resep_poli_id, $item['obat_id'], $item['qty'], $item['aturan_pakai'], $item['is_luar']);
                            mysqli_stmt_execute($stmt);
                        }
                        mysqli_stmt_close($stmt);
                    }
                }
            }

            // Determine status and billing
            $jenis_pembayaran = strtolower((string)($kunjungan_row['jenis_pembayaran'] ?? ''));
            
            // 1. Fetch Fees from settings & kunjungan (snapshot)
            $res_puskesmas = mysqli_query($koneksi, "SELECT biaya_administrasi, biaya_konsultasi FROM puskesmas LIMIT 1");
            $fees = mysqli_fetch_assoc($res_puskesmas);
            $biaya_admin_global = (float)($fees['biaya_administrasi'] ?? 5000);
            
            // Priority: POST > Database Kunjungan > Global Setting
            $biaya_konsul_input = (float)($_POST['biaya_konsultasi'] ?? 0);
            if ($biaya_konsul_input <= 0) {
                $biaya_konsul_input = (float)($kunjungan_row['biaya_konsultasi'] ?? $fees['biaya_konsultasi'] ?? 10000);
            }

            // 2. Calculate Medication Fees (REAL PRICE) - INTERNAL ONLY
            $total_biaya_obat = 0;
            $total_biaya_obat_non_formularium = 0;
            if (!empty($resep_items_processed)) {
                $unique_obat_ids = array_unique(array_column($resep_items_processed, 'obat_id'));
                if (!empty($unique_obat_ids)) {
                    $obat_ids_str = implode(',', $unique_obat_ids);
                    $res_obat = mysqli_query($koneksi, "SELECT id_obat, harga, is_formularium_bpjs FROM obat WHERE id_obat IN ($obat_ids_str)");
                    $obat_meta = [];
                    while ($ob = mysqli_fetch_assoc($res_obat)) {
                        $obat_meta[$ob['id_obat']] = $ob;
                    }
                    
                    foreach ($resep_items_processed as $item) {
                        if ($item['is_luar']) continue; // Skip billing for external meds

                        $price = (float)($obat_meta[$item['obat_id']]['harga'] ?? 0);
                        $subtotal = $price * (int)$item['qty'];
                        $total_biaya_obat += $subtotal;
                        if (($obat_meta[$item['obat_id']]['is_formularium_bpjs'] ?? 0) == 0) {
                            $total_biaya_obat_non_formularium += $subtotal;
                        }
                    }
                }
            }

            // 3. Final Calculation logic
            $total_tagihan = 0;
            if ($jenis_pembayaran === 'bpjs') {
                // BPJS: Hanya Obat Non-Formularium yang bayar
                $total_tagihan = $total_biaya_obat_non_formularium;
            } else {
                // UMUM: Admin + Konsul (Custom) + Tindakan + SEMUA Obat
                $total_tagihan = $biaya_admin_global + $biaya_konsul_input + $biaya_tindakan + $total_biaya_obat;
            }

            $status_baru = 'menunggu_bayar'; 
            
            // Smart Routing logic
            if (!$has_internal && $has_external) {
                // Semua obat external -> Skip apotek, status sesuai tagihan (jika ada admin/tindakan)
                $status_baru = ($total_tagihan > 0) ? 'menunggu_bayar' : 'selesai';
            } else if ($total_tagihan <= 0) {
                // Tidak ada biaya (BPJS/Gratis) -> Langsung lunas / apotek
                $status_baru = 'lunas';
            }
            
            $stmt = mysqli_prepare($koneksi, "
                UPDATE kunjungan
                SET status = ?, total_tagihan = ?, biaya_konsultasi = ?
                WHERE id = ?
                  AND poli_id = ?
                LIMIT 1
            ");
            mysqli_stmt_bind_param($stmt, "sdiii", $status_baru, $total_tagihan, $biaya_konsul_input, $kunjungan_id, $poli_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            // AUTO-GENERATE SICK LEAVE CERTIFICATE
            if (table_exists($koneksi, 'surat_keterangan_sakit')) {
                // Generate UUID
                $uuid = sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                    mt_rand(0, 0xffff), mt_rand(0, 0xffff),
                    mt_rand(0, 0xffff),
                    mt_rand(0, 0x0fff) | 0x4000,
                    mt_rand(0, 0x3fff) | 0x8000,
                    mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
                );
                
                $p_id = (int)$kunjungan_row['pasien_id'];
                $d_id = (int)($_SESSION['user_id'] ?? 0);
                $tgl_p = date('Y-m-d');
                $tgl_m = date('Y-m-d'); // Start today
                $tgl_s = date('Y-m-d', strtotime('+1 day')); // End tomorrow (1 day rest)
                $kep = 'Istirahat Sakit';
                
                // Check if certificate already exists for this visit
                $stmt_check = mysqli_prepare($koneksi, "SELECT id FROM surat_keterangan_sakit WHERE kunjungan_id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmt_check, 'i', $kunjungan_id);
                mysqli_stmt_execute($stmt_check);
                $cert_exists = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_check));
                mysqli_stmt_close($stmt_check);
                
                if (!$cert_exists) {
                    $stmt_sk = mysqli_prepare($koneksi, "
                        INSERT INTO surat_keterangan_sakit (uuid, kunjungan_id, pasien_id, dokter_id, tgl_periksa, tgl_mulai, tgl_selesai, keperluan)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    if ($stmt_sk) {
                        mysqli_stmt_bind_param($stmt_sk, 'siiissss', $uuid, $kunjungan_id, $p_id, $d_id, $tgl_p, $tgl_m, $tgl_s, $kep);
                        mysqli_stmt_execute($stmt_sk);
                        mysqli_stmt_close($stmt_sk);
                    }
                }
            }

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
    }

    if ($error_message) {
        $_SESSION['pemeriksaan_error'] = $error_message;
        header("Location: periksa.php?id=" . $kunjungan_id);
        exit;
    }

    $_SESSION['pemeriksaan_success'] = 'Pemeriksaan tersimpan dan status kunjungan diperbarui.';
    header("Location: index.php");
    exit;
}

$detail_kunjungan = null;
if ($kunjungan_id) {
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
            pol.nama_poli,
            k.biaya_konsultasi
        FROM kunjungan k
        JOIN pasien p ON p.id = k.pasien_id
        JOIN poli pol ON pol.id = k.poli_id
        WHERE k.id = ?
          AND k.poli_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
    mysqli_stmt_execute($stmt);
    $detail_kunjungan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$rekam_medis = null;
if ($has_rekam_table && $kunjungan_id) {
    $has_icd10 = column_exists($koneksi, $rekam_table, 'icd10_code');
    $select_icd10 = $has_icd10 ? 'icd10_code, icd10_name,' : "'' as icd10_code, '' as icd10_name,";

    $stmt = mysqli_prepare($koneksi, "
        SELECT
            hasil_pemeriksaan,
            diagnosa,
            $select_icd10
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
    mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id);
    mysqli_stmt_execute($stmt);
    $rekam_medis = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
}

$puskesmas_info = null;
if (table_exists($koneksi, 'puskesmas')) {
    $res = mysqli_query($koneksi, "SELECT * FROM puskesmas LIMIT 1");
    $puskesmas_info = mysqli_fetch_assoc($res);
}

$obat_list = [];
if (table_exists($koneksi, 'obat')) {
    $result = mysqli_query(
        $koneksi,
        "SELECT id_obat, nama_obat, satuan, stok, tgl_kadaluarsa, kategori FROM obat WHERE status = 'aktif' ORDER BY nama_obat ASC"
    );
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $obat_list[] = $row;
        }
    }
}

$obat_option_map = [];
$obat_search_payload = [];
foreach ($obat_list as $obat) {
    $label = trim($obat['nama_obat'] . ' (' . $obat['satuan'] . ')');
    $obat_option_map[(int)$obat['id_obat']] = $label;
    $obat_search_payload[] = [
        'id' => (int)$obat['id_obat'],
        'label' => $label,
        'stok' => (int)$obat['stok'],
        'exp' => $obat['tgl_kadaluarsa'],
        'kat' => $obat['kategori']
    ];
}

$resep_poli_items = [];
$resep_catatan_value = '';
if (table_exists($koneksi, 'resep_poli') && table_exists($koneksi, 'resep_poli_item') && $kunjungan_id) {
    $stmt = mysqli_prepare($koneksi, "
        SELECT id, catatan
        FROM resep_poli
        WHERE kunjungan_id = ?
        LIMIT 1
    ");
    mysqli_stmt_bind_param($stmt, "i", $kunjungan_id);
    mysqli_stmt_execute($stmt);
    $rp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    if ($rp) {
        $stmt = mysqli_prepare($koneksi, "
            SELECT obat_id, qty, aturan_pakai
            FROM resep_poli_item
            WHERE resep_poli_id = ?
            ORDER BY id ASC
        ");
        mysqli_stmt_bind_param($stmt, "i", $rp['id']);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($result)) {
            $resep_poli_items[] = $row;
        }
        mysqli_stmt_close($stmt);
    }
}

$detail_waktu = '-';
if (!empty($detail_kunjungan['tgl_kunjungan'])) {
    $detail_waktu = date('d/m/Y H:i', strtotime($detail_kunjungan['tgl_kunjungan']));
}

$hasil_skrining_label = '-';
$hasil_skrining = $detail_kunjungan['hasil_skrining'] ?? null;
if ($hasil_skrining === 'poli') {
    $hasil_skrining_label = 'Diteruskan ke Poli';
} elseif ($hasil_skrining === 'observasi') {
    $hasil_skrining_label = 'Observasi';
} elseif ($hasil_skrining === 'rujukan') {
    $hasil_skrining_label = 'Rujukan';
} elseif ($hasil_skrining === 'pulang') {
    $hasil_skrining_label = 'Pulang';
}

$waktu_skrining_label = '-';
if (!empty($detail_kunjungan['screened_at'])) {
    $waktu_skrining_label = date('d/m/Y H:i', strtotime($detail_kunjungan['screened_at']));
}

$pemeriksaan_success = $_SESSION['pemeriksaan_success'] ?? null;
$pemeriksaan_error = $_SESSION['pemeriksaan_error'] ?? null;
unset($_SESSION['pemeriksaan_success'], $_SESSION['pemeriksaan_error']);

if (!function_exists('format_umur_poli')) {
    function format_umur_poli(?string $tgl_lahir): string
    {
        if (!$tgl_lahir || $tgl_lahir === '0000-00-00') {
            return '-';
        }
        try {
            $birth = new DateTime($tgl_lahir);
            $today = new DateTime();
            $diff = $birth->diff($today);
            return $diff->y . ' th';
        } catch (Exception $e) {
            return '-';
        }
    }
}

$has_screening = ($detail_kunjungan['suhu'] ?? null) !== null
    || ($detail_kunjungan['tekanan_sistol'] ?? null) !== null
    || ($detail_kunjungan['tekanan_diastol'] ?? null) !== null
    || ($detail_kunjungan['nadi'] ?? null) !== null
    || ($detail_kunjungan['pernapasan'] ?? null) !== null
    || ($detail_kunjungan['berat_badan'] ?? null) !== null
    || ($detail_kunjungan['tinggi_badan'] ?? null) !== null
    || ($detail_kunjungan['spo2'] ?? null) !== null
    || !empty($detail_kunjungan['status_kehamilan']);

$page_title = "Pemeriksaan Poli Umum";
$active_menu = "layanan_poli";

require_once __DIR__ . '/../../../partials/header_poli.php';
?>

            <!-- MODERN STYLING -->
            <style>
                :root {
                    --primary: #0f172a;
                    --secondary: #475569;
                    --accent: #10b981;
                    --accent-dark: #059669;
                    --bg-light: #f8fafc;
                    --card-bg: #ffffff;
                    --border: #e2e8f0;
                    --danger: #ef4444;
                }

                body {
                    background-color: #f1f5f9;
                    color: var(--primary);
                }

                .page-container {
                    max-width: 1400px;
                    margin: 0 auto;
                    padding-bottom: 40px;
                }

                /* HERO HEADER */
                .patient-header {
                    background: white;
                    border-radius: 16px;
                    padding: 24px;
                    margin-bottom: 24px;
                    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
                    border: 1px solid var(--border);
                    display: grid;
                    grid-template-columns: auto 1fr auto;
                    gap: 24px;
                    align-items: center;
                }

                .patient-avatar-large {
                    width: 72px;
                    height: 72px;
                    background: linear-gradient(135deg, var(--accent), var(--accent-dark));
                    color: white;
                    border-radius: 16px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 28px;
                    font-weight: 700;
                    box-shadow: 0 10px 15px -3px rgba(16, 185, 129, 0.2);
                }

                .patient-info h2 {
                    margin: 0 0 8px 0;
                    font-size: 1.5rem;
                    font-weight: 700;
                    letter-spacing: -0.025em;
                }

                .patient-badges {
                    display: flex;
                    gap: 12px;
                    flex-wrap: wrap;
                }

                .meta-badge {
                    display: flex;
                    align-items: center;
                    gap: 6px;
                    background: var(--bg-light);
                    padding: 6px 12px;
                    border-radius: 8px;
                    font-size: 0.875rem;
                    color: var(--secondary);
                    font-weight: 500;
                    border: 1px solid var(--border);
                }

                .meta-badge i { color: #94a3b8; }

                .status-badge {
                    background: #dbeafe;
                    color: #1e40af;
                    padding: 6px 14px;
                    border-radius: 9999px;
                    font-weight: 600;
                    font-size: 0.825rem;
                }

                /* GRID LAYOUT */
                .main-grid {
                    display: grid;
                    grid-template-columns: 350px 1fr;
                    gap: 24px;
                    align-items: start;
                }

                .info-card {
                    background: white;
                    border-radius: 16px;
                    box-shadow: 0 2px 4px rgba(0,0,0,0.02);
                    border: 1px solid var(--border);
                    overflow: hidden;
                    margin-bottom: 24px;
                }

                .card-header-styled {
                    padding: 16px 20px;
                    background: #fcfcfc;
                    border-bottom: 1px solid var(--border);
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    font-weight: 600;
                    color: var(--primary);
                }

                .card-header-styled i {
                    color: var(--accent);
                }

                .card-body-styled {
                    padding: 20px;
                }

                /* INFO LIST */
                .info-list {
                    display: flex;
                    flex-direction: column;
                    gap: 16px;
                }

                .info-row {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                }

                .info-label {
                    color: #64748b;
                    font-size: 0.875rem;
                }

                .info-value {
                    font-weight: 600;
                    color: var(--primary);
                    text-align: right;
                }

                /* VITAL SIGNS GRID */
                .vital-signs-grid {
                    display: grid;
                    grid-template-columns: repeat(2, 1fr);
                    gap: 12px;
                }

                .vital-box {
                    background: var(--bg-light);
                    padding: 12px;
                    border-radius: 10px;
                    text-align: center;
                    border: 1px solid var(--border);
                }

                .vital-title {
                    font-size: 0.75rem;
                    text-transform: uppercase;
                    color: #64748b;
                    margin-bottom: 4px;
                    font-weight: 600;
                }

                .vital-number {
                    font-size: 1.125rem;
                    font-weight: 700;
                    color: var(--primary);
                }

                /* FORM STYLING */
                .form-section {
                    background: white;
                    border-radius: 16px;
                    padding: 30px;
                    border: 1px solid var(--border);
                    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);
                }

                .section-title {
                    font-size: 1.1rem;
                    font-weight: 700;
                    margin-bottom: 20px;
                    display: flex;
                    align-items: center;
                    gap: 10px;
                    padding-bottom: 12px;
                    border-bottom: 1px solid var(--border);
                    color: var(--primary);
                }

                .form-label {
                    font-weight: 600;
                    color: var(--secondary);
                    font-size: 0.9rem;
                    margin-bottom: 8px;
                }

                .form-control {
                    border-radius: 10px;
                    border: 1px solid #cbd5e1;
                    padding: 10px 14px;
                    font-size: 0.95rem;
                    transition: all 0.2s;
                }

                .form-control:focus {
                    border-color: var(--accent);
                    box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.1);
                }

                .keluhan-box {
                    background: #f0fdf4;
                    border-left: 4px solid var(--accent);
                    padding: 16px;
                    border-radius: 8px;
                }

                /* RESEP TABLE LIKE */
                .resep-container {
                    background: var(--bg-light);
                    border: 1px solid var(--border);
                    border-radius: 12px;
                    padding: 20px;
                }

                .btn-submit {
                    background: linear-gradient(135deg, var(--accent), var(--accent-dark));
                    color: white;
                    border: none;
                    padding: 12px 30px;
                    border-radius: 10px;
                    font-weight: 600;
                    font-size: 1rem;
                    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.2);
                    transition: transform 0.2s;
                }
                
                .btn-submit:hover {
                    transform: translateY(-2px);
                    color: white;
                }

                .obat-suggestions {
                    position: absolute;
                    top: 100%;
                    left: 0;
                    right: 0;
                    background: white;
                    border: 1px solid var(--border);
                    border-radius: 0 0 8px 8px;
                    z-index: 50;
                    max-height: 200px;
                    overflow-y: auto;
                    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
                }
                
                .obat-suggestion {
                    padding: 10px 14px;
                    cursor: pointer;
                    border-bottom: 1px solid var(--bg-light);
                }
                
                .obat-suggestion:hover {
                    background-color: var(--bg-light);
                    color: var(--accent-dark);
                }

                @keyframes glow-red {
                    0% { box-shadow: 0 0 5px rgba(239, 68, 68, 0.4); background-color: rgba(239, 68, 68, 0.05); }
                    50% { box-shadow: 0 0 15px rgba(239, 68, 68, 0.6); background-color: rgba(239, 68, 68, 0.15); }
                    100% { box-shadow: 0 0 5px rgba(239, 68, 68, 0.4); background-color: rgba(239, 68, 68, 0.05); }
                }

                .stock-alert-critical {
                    animation: glow-red 1.5s infinite;
                    border: 1px solid #ef4444 !important;
                    color: #b91c1c !important;
                    font-weight: 800 !important;
                    padding: 4px 8px;
                    border-radius: 6px;
                }

                /* RESPONSIVE */
                @media (max-width: 992px) {
                    .main-grid {
                        grid-template-columns: 1fr;
                    }
                    .patient-header {
                        grid-template-columns: auto 1fr;
                        gap: 16px;
                    }
                    .patient-header > div:last-child {
                        grid-column: 1 / -1;
                        justify-self: start;
                    }
                }
            </style>

            <div class="page-container">
                
                <!-- HEADER NAV -->
                <div class="d-flex justify-content-between align-items-center mb-4 pt-3">
                    <div>
                        <h4 class="fw-bold mb-1">Pemeriksaan Pasien</h4>
                        <div class="text-muted small">Poli Umum • <?= date('d F Y') ?></div>
                    </div>
                    <a href="index.php" class="btn btn-white border px-4 rounded-3 shadow-sm text-secondary fw-semibold">
                        <i class="bi bi-arrow-left me-2"></i>Kembali ke Antrian
                    </a>
                </div>

                <?php if ($pemeriksaan_success): ?>
                    <div class="alert alert-success d-flex align-items-center shadow-sm border-0 rounded-3 mb-4" role="alert">
                        <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                        <div><?= htmlspecialchars($pemeriksaan_success) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($pemeriksaan_error): ?>
                    <div class="alert alert-danger d-flex align-items-center shadow-sm border-0 rounded-3 mb-4" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                        <div><?= htmlspecialchars($pemeriksaan_error) ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!$detail_kunjungan): ?>
                     <div class="alert alert-warning border-0 shadow-sm rounded-3">
                        <i class="bi bi-exclamation-circle me-2"></i> Data kunjungan tidak valid.
                    </div>
                <?php else: 
                    // Initials
                    $initials = 'P';
                    $parts = explode(' ', $detail_kunjungan['nama_pasien']);
                    if (count($parts) >= 2) {
                        $initials = strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
                    } else {
                        $initials = strtoupper(substr($detail_kunjungan['nama_pasien'], 0, 2));
                    }
                ?>

                <!-- PATIENT HEADER CARD -->
                <div class="patient-header">
                    <div class="patient-avatar-large">
                        <?= $initials ?>
                    </div>
                    <div class="patient-info">
                        <h2><?= htmlspecialchars($detail_kunjungan['nama_pasien']) ?></h2>
                        <div class="patient-badges">
                            <span class="meta-badge"><i class="bi bi-upc-scan"></i> <?= htmlspecialchars($detail_kunjungan['no_rm']) ?></span>
                            <span class="meta-badge"><i class="bi bi-person"></i> <?= htmlspecialchars($detail_kunjungan['jk'] == 'L' ? 'Laki-laki' : 'Perempuan') ?></span>
                            <span class="meta-badge"><i class="bi bi-cake"></i> <?= format_umur_poli($detail_kunjungan['tgl_lahir']) ?></span>
                            <span class="status-badge bg-blue-100 text-blue-700">
                                <?= strtoupper($detail_kunjungan['jenis_pembayaran']) ?>
                            </span>
                        </div>
                    </div>
                    <div class="text-end text-muted small">
                        <div>ID Kunjungan</div>
                        <div class="fs-5 fw-bold text-dark">#<?= str_pad($kunjungan_id, 3, '0', STR_PAD_LEFT) ?></div>
                    </div>
                </div>

                <div class="main-grid">
                    
                    <!-- LEFT COLUMN: SIDEBAR INFO -->
                    <div class="sidebar-wrapper">
                        
                        <!-- CARD RINGKASAN SKRINING -->
                        <div class="info-card">
                            <div class="card-header-styled">
                                <i class="bi bi-clipboard-pulse"></i> Ringkasan Skrining Perawat
                            </div>
                            <div class="card-body-styled">
                                <div class="keluhan-box mb-4">
                                    <div class="small fw-bold text-success mb-1">KELUHAN UTAMA</div>
                                    <div class="mb-0">"<?= htmlspecialchars($detail_kunjungan['keluhan'] ?? 'Tidak ada keluhan spesifik.') ?>"</div>
                                </div>
                                <div class="vital-signs-grid">
                                    <div class="vital-box">
                                        <div class="vital-title">Suhu</div>
                                        <div class="vital-number"><?= $detail_kunjungan['suhu'] ? $detail_kunjungan['suhu'].'°C' : '-' ?></div>
                                    </div>
                                    <div class="vital-box">
                                        <div class="vital-title">Tekanan</div>
                                        <div class="vital-number">
                                            <?= ($detail_kunjungan['tekanan_sistol'] && $detail_kunjungan['tekanan_diastol']) 
                                                ? $detail_kunjungan['tekanan_sistol'].'/'.$detail_kunjungan['tekanan_diastol'] 
                                                : '-' ?>
                                        </div>
                                    </div>
                                    <div class="vital-box">
                                        <div class="vital-title">Nadi</div>
                                        <div class="vital-number"><?= $detail_kunjungan['nadi'] ? $detail_kunjungan['nadi'] : '-' ?></div>
                                    </div>
                                    <div class="vital-box">
                                        <div class="vital-title">Nafas</div>
                                        <div class="vital-number"><?= $detail_kunjungan['pernapasan'] ? $detail_kunjungan['pernapasan'] : '-' ?></div>
                                    </div>
                                    <div class="vital-box">
                                        <div class="vital-title">BB</div>
                                        <div class="vital-number"><?= $detail_kunjungan['berat_badan'] ? $detail_kunjungan['berat_badan'].'kg' : '-' ?></div>
                                    </div>
                                    <div class="vital-box">
                                        <div class="vital-title">TB</div>
                                        <div class="vital-number"><?= $detail_kunjungan['tinggi_badan'] ? $detail_kunjungan['tinggi_badan'].'cm' : '-' ?></div>
                                    </div>
                                </div>
                                <div class="text-center mt-3 small text-muted">
                                    <i class="bi bi-clock me-1"></i> Skrining: <?= $waktu_skrining_label ?>
                                </div>
                            </div>
                        </div>

                        <!-- CARD INFO PENDAFTARAN -->
                        <div class="info-card">
                            <div class="card-header-styled">
                                <i class="bi bi-info-circle"></i> Info Pendaftaran
                            </div>
                            <div class="card-body-styled">
                                <div class="info-list">
                                    <div class="info-row">
                                        <span class="info-label">No. Antrian</span>
                                        <span class="info-value fs-5 text-primary"><?= htmlspecialchars($detail_kunjungan['nomor_antrian']) ?></span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-label">Waktu Daftar</span>
                                        <span class="info-value"><?= htmlspecialchars($detail_waktu) ?></span>
                                    </div>
                                    <div class="info-row">
                                        <span class="info-label">Status</span>
                                        <span class="badge bg-light text-dark border"><?= strtoupper($detail_kunjungan['status']) ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- RIGHT COLUMN: DOCTOR FORM -->
                    <div class="content-wrapper">
                        <form method="post" id="periksaForm" class="form-section">
                            <input type="hidden" name="simpan_pemeriksaan" value="1">
                            <input type="hidden" name="kunjungan_id" value="<?= (int)$detail_kunjungan['kunjungan_id'] ?>">

                            <h5 class="section-title"><i class="bi bi-file-medical"></i> Catatan Medis (SOAP)</h5>
                            
                            <!-- ANAMNESA & DIAGNOSA -->
                            <div class="row g-4 mb-4">
                                <div class="col-12">
                                    <label class="form-label">Hasil Pemeriksaan / Anamnesa (Subjektif & Objektif)</label>
                                    <textarea name="hasil_pemeriksaan" class="form-control" rows="4" placeholder="Keluhan pasien, riwayat penyakit, hasil pemeriksaan fisik..."><?= htmlspecialchars($rekam_medis['hasil_pemeriksaan'] ?? '') ?></textarea>
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">Diagnosa Deskriptif (Assessment)</label>
                                    <textarea name="diagnosa" class="form-control" rows="3" placeholder="Diagnosa kerja dokter..."><?= htmlspecialchars($rekam_medis['diagnosa'] ?? '') ?></textarea>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label text-primary"><i class="bi bi-search me-1"></i> Diagnosa ICD-10 (Standar WHO)</label>
                                    <div class="position-relative">
                                        <input type="text" id="icd10_search" class="form-control border-primary border-opacity-25" placeholder="Ketik kode atau nama penyakit..." autocomplete="off" value="<?= htmlspecialchars(($rekam_medis['icd10_code'] ?? '') . ' - ' . ($rekam_medis['icd10_name'] ?? '')) ?>">
                                        <input type="hidden" name="icd10_code" id="icd10_id" value="<?= htmlspecialchars($rekam_medis['icd10_code'] ?? '') ?>">
                                        <input type="hidden" name="icd10_name" id="icd10_text" value="<?= htmlspecialchars($rekam_medis['icd10_name'] ?? '') ?>">
                                        <div id="icd10_suggestions" class="autocomplete-suggestions" style="max-height: 250px; overflow-y: auto;"></div>
                                    </div>
                                    <small class="text-muted d-block mt-1">Klik untuk pilih diagnosa umum atau ketik untuk mencari.</small>
                                </div>

                                <div class="col-md-9">
                                    <label class="form-label text-success"><i class="bi bi-gear-fill me-1"></i> Tindakan / Prosedur Medis (Bermaster Tarif)</label>
                                    <div class="position-relative">
                                        <input type="text" id="tindakan_search" class="form-control border-success border-opacity-25" placeholder="Cari tindakan medis (contoh: Cabut Gigi)..." autocomplete="off" value="<?= htmlspecialchars($rekam_medis['tindakan'] ?? '') ?>">
                                        <input type="hidden" name="tindakan" id="tindakan_value" value="<?= htmlspecialchars($rekam_medis['tindakan'] ?? '') ?>">
                                        <div id="tindakan_suggestions" class="autocomplete-suggestions"></div>
                                    </div>
                                    <small class="text-muted d-block mt-1">Gunakan autocomplete untuk tarif resmi.</small>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Biaya Tindakan (Rp)</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-end-0">Rp</span>
                                        <input type="text" id="biaya_tindakan_display" class="form-control bg-light fw-bold" readonly value="<?= number_format((float)($rekam_medis['biaya_tindakan'] ?? 0), 0, ',', '.') ?>">
                                        <input type="hidden" name="biaya_tindakan" id="biaya_tindakan_value" value="<?= (float)($rekam_medis['biaya_tindakan'] ?? 0) ?>">
                                    </div>
                                </div>
                                
                            </div>

                            <!-- RESEP OBAT -->
                            <div class="resep-container mb-4">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h6 class="fw-bold mb-0 text-dark"><i class="bi bi-capsule me-2"></i>Resep Obat (Integrasi Apotek)</h6>
                                </div>

                                <div id="resepRows" class="d-flex flex-column gap-3">
                                    <?php if ($resep_poli_items): ?>
                                        <?php foreach ($resep_poli_items as $index => $item): ?>
                                            <div class="row g-2 align-items-start resep-row bg-white p-3 rounded border">
                                                <div class="col-md-5">
                                                    <label class="small text-muted mb-1">Nama Obat</label>
                                                    <div class="position-relative">
                                                        <?php $selected_obat_id = (int)$item['obat_id']; ?>
                                                        <input type="text" class="form-control obat-search" placeholder="Cari obat..." autocomplete="off" value="<?= $selected_obat_id > 0 && isset($obat_option_map[$selected_obat_id]) ? htmlspecialchars($obat_option_map[$selected_obat_id]) : '' ?>">
                                                        <input type="hidden" name="obat_id[]" class="obat-id" value="<?= $selected_obat_id ?>">
                                                        <div class="obat-suggestions"></div>
                                                        <div class="obat-feedback text-danger small pt-1" style="display:none"></div>
                                                    </div>
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="small text-muted mb-1">Qty</label>
                                                    <input type="number" name="qty[]" class="form-control" min="1" value="<?= (int)$item['qty'] ?>">
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="small text-muted mb-1">Aturan Pakai</label>
                                                    <input type="text" name="aturan_pakai[]" class="form-control" placeholder="3x1 sesudah makan" value="<?= htmlspecialchars($item['aturan_pakai'] ?? '') ?>">
                                                </div>
                                                <div class="col-md-2">
                                                    <label class="small text-muted mb-1">Status</label>
                                                    <div class="form-check form-switch pt-1">
                                                        <input class="form-check-input resep-luar" type="checkbox" name="is_luar[]" value="1" role="switch" <?= ($item['is_luar'] ?? 0) ? 'checked' : '' ?>>
                                                        <label class="form-check-label small">Resep Luar</label>
                                                    </div>
                                                </div>
                                                <div class="col-md-1">
                                                    <label class="d-block mb-1">&nbsp;</label>
                                                    <button type="button" class="btn btn-outline-danger w-100 btn-hapus-resep border-0"><i class="bi bi-trash3"></i></button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="row g-2 align-items-start resep-row bg-white p-3 rounded border">
                                            <div class="col-md-5">
                                                <label class="small text-muted mb-1">Nama Obat</label>
                                                <div class="position-relative">
                                                    <input type="text" class="form-control obat-search" placeholder="Cari obat..." autocomplete="off">
                                                    <input type="hidden" name="obat_id[]" class="obat-id" value="">
                                                    <div class="obat-suggestions"></div>
                                                    <div class="obat-feedback text-danger small pt-1" style="display:none"></div>
                                                </div>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="small text-muted mb-1">Qty</label>
                                                <input type="number" name="qty[]" class="form-control" min="1" value="">
                                            </div>
                                            <div class="col-md-3">
                                                <label class="small text-muted mb-1">Aturan Pakai</label>
                                                <input type="text" name="aturan_pakai[]" class="form-control" placeholder="3x1 sesudah makan">
                                            </div>
                                            <div class="col-md-2">
                                                <label class="small text-muted mb-1">Status</label>
                                                <div class="form-check form-switch pt-1">
                                                    <input class="form-check-input resep-luar" type="checkbox" name="is_luar[]" value="1" role="switch">
                                                    <label class="form-check-label small">Resep Luar</label>
                                                </div>
                                            </div>
                                            <div class="col-md-1">
                                                <label class="d-block mb-1">&nbsp;</label>
                                                <button type="button" class="btn btn-outline-danger w-100 btn-hapus-resep border-0"><i class="bi bi-trash3"></i></button>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <button type="button" class="btn btn-light border text-primary w-100 mt-3 fw-semibold" id="tambahResep">
                                    <i class="bi bi-plus-circle me-2"></i>Tambah Obat Lain
                                </button>
                            </div>

                            <!-- RUJUKAN KHUSUS -->
                            <div class="rujukan-container mb-4 bg-light p-4 rounded-3 border">
                                <h6 class="fw-bold mb-3 text-dark"><i class="bi bi-send-plus-fill me-2 text-primary"></i>Rujukan Khusus</h6>
                                <textarea name="rujukan" class="form-control" rows="2" placeholder="Tulis rujukan rumah sakit atau spesialis jika diperlukan..."><?= htmlspecialchars($rekam_medis['rujukan'] ?? '') ?></textarea>
                            </div>

                            <!-- ACTIONS -->
                            <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                                <button type="button" class="btn btn-light border" id="periksaPrint" 
                                    data-nama="<?= htmlspecialchars($detail_kunjungan['nama_pasien'] ?? '-') ?>"
                                    data-rm="<?= htmlspecialchars($detail_kunjungan['no_rm'] ?? '-') ?>"
                                    data-jk="<?= htmlspecialchars(($detail_kunjungan['jk'] ?? '') == 'L' ? 'Laki-laki' : 'Perempuan') ?>"
                                    data-umur="<?= htmlspecialchars(format_umur_poli($detail_kunjungan['tgl_lahir'] ?? null)) ?>"
                                    data-poli="<?= htmlspecialchars($detail_kunjungan['nama_poli'] ?? '-') ?>"
                                    data-tanggal="<?= htmlspecialchars($detail_waktu) ?>"
                                    data-puskesmas="<?= htmlspecialchars($puskesmas_info['nama_puskesmas'] ?? 'Puskesmas') ?>"
                                    data-alamat="<?= htmlspecialchars($puskesmas_info['alamat'] ?? '') ?>"
                                    data-telepon="<?= htmlspecialchars($puskesmas_info['telepon'] ?? '') ?>">
                                    <i class="bi bi-printer me-2"></i>Cetak Resep
                                </button>
                                <button type="submit" class="btn btn-submit" name="simpan_pemeriksaan">
                                    <i class="bi bi-check-lg me-2"></i>Simpan Pemeriksaan
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
            </div>

            <script>
(function() {
    var escapeHtml = function(v) { return String(v || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;'); };
    var buildThermalHtml = function(d) {
        return `<!DOCTYPE html><html><head><meta charset="utf-8"><title>Resep</title><style>
            body{font-family:'Courier New', Courier, monospace;padding:10px;color:#000;line-height:1.2;font-size:12px;background:#fff;}
            .receipt{width:74mm;margin:0 auto;}
            .header{text-align:center;margin-bottom:12px;border-bottom:2px solid #000;padding-bottom:8px;}
            .header h1{margin:0;font-size:18px;text-transform:uppercase;font-weight:900;}
            .header p{margin:2px 0;font-size:10px;font-family:sans-serif;}
            .doc-type{text-align:center;font-weight:bold;font-size:14px;margin:10px 0;border:1px solid #000;padding:2px;letter-spacing:2px;}
            .patient-table{width:100%;font-size:11px;margin-bottom:12px;}
            .patient-table td{padding:1px 0;vertical-align:top;}
            .section-bar{border:1px solid #000;color:#000;padding:3px 8px;font-weight:bold;font-size:11px;margin:12px 0 6px 0;text-align:center;text-transform:uppercase;letter-spacing:1px;background:transparent;}
            .med-table{width:100%;border-collapse:collapse;margin-top:5px;}
            .med-table th{text-align:left;border-bottom:1px solid #000;font-size:10px;padding-bottom:3px;}
            .med-row td{padding:8px 0;border-bottom:1px dashed #ccc;vertical-align:top;}
            .med-name{font-weight:bold;font-size:12px;display:block;margin-bottom:2px;}
            .med-signa{font-size:11px;font-family:sans-serif;color:#444;background:#f9f9f9;display:inline-block;padding:2px 4px;border-left:3px solid #000;margin-top:2px;}
            .med-qty{font-weight:bold;text-align:right;}
            .footer-grid{display:grid;grid-template-columns:1fr 1fr;margin-top:25px;font-size:11px;}
            .sign-box{text-align:center;}
            .sign-space{height:50px;}
            .sign-name{font-weight:bold;border-top:1px solid #000;display:inline-block;padding-top:4px;min-width:120px;}
            .timestamp{font-size:9px;text-align:center;margin-top:20px;color:#777;font-family:sans-serif;border-top:1px solid #eee;padding-top:5px;}
            @media print{@page{size:76mm auto;margin:0;}body{padding:5px;}}
        </style></head><body>
        <div class="receipt">
            <div class="header">
                <h1>${escapeHtml(d.puskesmas)}</h1>
                <p>${escapeHtml(d.alamat)}</p>
                <p>Telp/WA: ${escapeHtml(d.telepon)}</p>
            </div>
            <div class="doc-type">SALINAN RESEP</div>
            <table class="patient-table">
                <tr><td style="width:30%">A.n Pasien</td><td>: <b>${escapeHtml(d.nama)}</b></td></tr>
                <tr><td>No. RM</td><td>: ${escapeHtml(d.rm)}</td></tr>
                <tr><td>L/P, Umur</td><td>: ${escapeHtml(d.jk)}, ${escapeHtml(d.umur)}</td></tr>
                <tr><td>Poli Asal</td><td>: ${escapeHtml(d.poli)}</td></tr>
            </table>

            ${d.resepPuskesmas ? `
                <div class="section-bar">Apotek Puskesmas</div>
                <table class="med-table">
                    <thead><tr><th>Rincian Obat</th><th style="width:60px;text-align:right">Jumlah</th></tr></thead>
                    <tbody>${d.resepPuskesmas}</tbody>
                </table>` : ''}

            ${d.resepLuar ? `
                <div class="section-bar">Resep Luar (Apotek Lain)</div>
                <table class="med-table">
                    <thead><tr><th>Rincian Obat</th><th style="width:60px;text-align:right">Jumlah</th></tr></thead>
                    <tbody>${d.resepLuar}</tbody>
                </table>` : ''}

            <div class="footer-grid">
                <div></div>
                <div class="sign-box">
                    <div>Sekban, ${d.tanggal.split(' ')[0]}</div>
                    <div>Dokter/Petugas,</div>
                    <div class="sign-space"></div>
                    <div class="sign-name">( dr. ${escapeHtml('User')} )</div>
                </div>
            </div>
            <div class="timestamp">
                Dicetak pada: ${escapeHtml(new Date().toLocaleString('id-ID'))}<br>
                <i>Semoga Lekas Sembuh</i>
            </div>
        </div></body></html>`;
    };
    var openPrint = function(d) { var w = window.open('', '_blank', 'width=450,height=600'); if(!w) return alert('Popup diblokir!'); w.document.write(buildThermalHtml(d)); w.document.close(); setTimeout(()=> { w.focus(); w.print(); }, 500); };

    var perForm = document.getElementById('periksaForm');
    if (perForm && !perForm.dataset.lx) {
        perForm.dataset.lx = '1';
        perForm.addEventListener('submit', function(e) {
            if (this.dataset.submitting === '1') return;
            e.preventDefault(); this.dataset.submitting = '1';
            var c = document.querySelector('.page-transition'); if (c) c.classList.remove('page-transition-active');
            setTimeout(() => this.submit(), 200);
        });
    }

    var prnBtn = document.getElementById('periksaPrint');
    if (prnBtn && !prnBtn.dataset.lx) {
        prnBtn.dataset.lx = '1';
        prnBtn.addEventListener('click', function() {
            var pi = [], li = [];
            document.querySelectorAll('.resep-row').forEach(r => {
                var o = r.querySelector('.obat-search')?.value.trim(), q = r.querySelector('input[name="qty[]"]')?.value, a = r.querySelector('input[name="aturan_pakai[]"]')?.value.trim(), lu = r.querySelector('.resep-luar')?.checked;
                if (o && q) {
                    if (lu) {
                        h = `<tr class="med-row" style="background:#fffcf0"><td><span class="med-name">${escapeHtml(o)} <small class="text-amber-800 fw-bold">(Luar)</small></span>${a?`<span class="med-signa">💊 ${escapeHtml(a)}</span>`:''}</td><td class="med-qty">No. ${q}</td></tr>`;
                        li.push(h);
                    } else {
                        var h = `<tr class="med-row"><td><span class="med-name">${escapeHtml(o)}</span>${a?`<span class="med-signa">💊 ${escapeHtml(a)}</span>`:''}</td><td class="med-qty">No. ${q}</td></tr>`;
                        pi.push(h);
                    }
                }
            });
            openPrint({ 
                nama: this.dataset.nama, 
                rm: this.dataset.rm, 
                jk: this.dataset.jk,
                umur: this.dataset.umur,
                poli: this.dataset.poli, 
                tanggal: this.dataset.tanggal, 
                puskesmas: this.dataset.puskesmas,
                alamat: this.dataset.alamat,
                telepon: this.dataset.telepon,
                resepPuskesmas: pi.join(''), 
                resepLuar: li.join('') 
            });
        });
    }

    var oD = <?= json_encode($obat_search_payload) ?>;
    function upD() {
        var u = {};
        document.querySelectorAll('.resep-row').forEach(r => { var id = r.querySelector('.obat-id').value; var q = parseInt(r.querySelector('input[name="qty[]"]').value) || 0; if (id) u[id] = (u[id] || 0) + q; });
        document.querySelectorAll('.resep-row').forEach(r => {
            var id = r.querySelector('.obat-id').value, fb = r.querySelector('.obat-feedback'), lu = r.querySelector('.resep-luar'); 
            if (!id) {
                if (fb) fb.style.display = 'none';
                return;
            }
            var it = oD.find(i => i.id == id); if (!it) return;
            var net = (it.stok || 0) - (u[id] || 0);
            if (net < 0) { 
                if (fb) {
                    fb.textContent = '❌ STOK HABIS - AUTO LUAR';
                    fb.className = 'obat-feedback stock-alert-critical small pt-1';
                    fb.style.display = 'block';
                }
                if (lu) lu.checked = true; 
            } else { 
                if (fb) {
                    fb.textContent = '✓ Stok ok: ' + it.stok;
                    fb.style.color = '#059669'; // Emerald color
                    fb.style.display = 'block';
                }
            }
        });
    }
    function initR(r) {
        if (!r || r.dataset.i === '1') return; r.dataset.i = '1';
        var inp = r.querySelector('.obat-search'), hid = r.querySelector('.obat-id'), sug = r.querySelector('.obat-suggestions'), qty = r.querySelector('input[name="qty[]"]');
        if (!inp || !hid || !sug) return;
        qty.addEventListener('input', upD);
        inp.addEventListener('focus', function() { if (!this.value) this.dispatchEvent(new Event('input')); });
        inp.addEventListener('input', function() {
            var v = this.value.trim().toLowerCase(); if (v.length < 1) { 
                var m_top = oD.slice(0, 8);
                sug.innerHTML = m_top.map(it => `<div class="obat-suggestion" data-id="${it.id}" data-label="${it.label}"><strong>${it.label}</strong> (Stok: ${it.stok})</div>`).join('');
                sug.style.display = 'block';
                return; 
            }
            var m = oD.filter(it => it.label.toLowerCase().includes(v));
            sug.innerHTML = m.slice(0, 8).map(it => `<div class="obat-suggestion" data-id="${it.id}" data-label="${it.label}"><strong>${it.label}</strong> (Stok: ${it.stok})</div>`).join('');
            sug.style.display = m.length ? 'block' : 'none';
        });
        sug.addEventListener('click', function(e) { var it = e.target.closest('.obat-suggestion'); if (it) { inp.value = it.dataset.label; hid.value = it.dataset.id; sug.style.display = 'none'; upD(); } });
        document.addEventListener('click', e => { if (!r.contains(e.target)) sug.style.display = 'none'; });
    }
    var rc = document.getElementById('resepRows');
    if (rc) {
        rc.querySelectorAll('.resep-row').forEach(initR);
        if (!rc.dataset.lx) { rc.dataset.lx = '1'; rc.addEventListener('click', e => { if (e.target.closest('.btn-hapus-resep')) { var rs = rc.querySelectorAll('.resep-row'); if (rs.length > 1) { e.target.closest('.resep-row').remove(); upD(); } } }); }
    }
    var addBtn = document.getElementById('tambahResep');
    if (addBtn && !addBtn.dataset.lx) {
        addBtn.dataset.lx = '1';
        addBtn.addEventListener('click', e => {
            e.preventDefault(); var f = rc.querySelector('.resep-row');
            if (f) { 
                var cl = f.cloneNode(true); 
                cl.querySelectorAll('input').forEach(i => i.value = ''); 
                cl.querySelector('.resep-luar') && (cl.querySelector('.resep-luar').checked = false); 
                var fb = cl.querySelector('.obat-feedback');
                if (fb) { fb.style.display = 'none'; fb.textContent = ''; }
                delete cl.dataset.i; 
                rc.appendChild(cl); 
                initR(cl); 
            }
        });
    }

    var iS = document.getElementById('icd10_search'), iG = document.getElementById('icd10_suggestions'), iI = document.getElementById('icd10_id'), iT = document.getElementById('icd10_text');
    if (iS && !iS.dataset.lx) {
        iS.dataset.lx = '1';
        window.selIcd = (c, n) => { iS.value = c+' - '+n; iI.value=c; iT.value=n; iG.style.display='none'; };
        iS.addEventListener('focus', function() { if (!this.value) this.dispatchEvent(new Event('input')); });
        
        let debounceTimer;
        iS.addEventListener('input', function() {
            clearTimeout(debounceTimer);
            const query = this.value.trim();
            
            debounceTimer = setTimeout(() => {
                fetch(`periksa.php?id=<?= $kunjungan_id ?>&action=search_icd10&q=${encodeURIComponent(query)}`).then(r => r.json()).then(d => {
                    iG.innerHTML = d.map(it => `<div class="suggestion-item" onclick="window.selIcd('${it.code}', '${it.name.replace(/'/g, "\\'")}')""><b>${it.code}</b> ${it.name}</div>`).join('');
                    iG.style.display = d.length ? 'block' : 'none';
                }).catch(err => console.error('ICD-10 search error:', err));
            }, 300); // 300ms debounce
        });
        document.addEventListener('click', e => { if (!iS.contains(e.target) && !iG.contains(e.target)) iG.style.display = 'none'; });
    }

    // --- TINDAKAN SEARCH (MASTER TARIF) ---
    var tS = document.getElementById('tindakan_search'), tG = document.getElementById('tindakan_suggestions'), tV = document.getElementById('tindakan_value'), bD = document.getElementById('biaya_tindakan_display'), bV = document.getElementById('biaya_tindakan_value');
    if (tS && !tS.dataset.lx) {
        tS.dataset.lx = '1';
        var fmtR = (v) => new Intl.NumberFormat('id-ID').format(v);
        window.selTindakan = (n, p) => { tS.value = n; tV.value = n; bD.value = fmtR(p); bV.value = p; tG.style.display = 'none'; };
        tS.addEventListener('focus', function() { if (!this.value) this.dispatchEvent(new Event('input')); });
        let tDebounce;
        tS.addEventListener('input', function() {
            clearTimeout(tDebounce);
            const query = this.value.trim();
            tV.value = query;
            tDebounce = setTimeout(() => {
                fetch(`periksa.php?id=<?= $kunjungan_id ?>&action=search_tindakan&q=${encodeURIComponent(query)}`).then(r => r.json()).then(d => {
                    tG.innerHTML = d.map(it => `<div class="suggestion-item" onclick="window.selTindakan('${it.name.replace(/'/g, "\\'")}', ${it.price})"><b>${it.name}</b> <span class="float-end text-success">Rp ${fmtR(it.price)}</span></div>`).join('');
                    tG.style.display = d.length ? 'block' : 'none';
                }).catch(err => console.error('Tindakan search error:', err));
            }, 300);
        });
        document.addEventListener('click', e => { if (!tS.contains(e.target) && !tG.contains(e.target)) tG.style.display = 'none'; });
    }

    setTimeout(() => { var c = document.querySelector('.page-transition'); if (c) c.classList.add('page-transition-active'); }, 50);
})();
</script>


<?php require_once __DIR__ . '/../../../partials/footer_poli.php'; ?>






