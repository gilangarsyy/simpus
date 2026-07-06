<?php
session_start();

$ROOT = dirname(__DIR__, 3);

require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(6);

function parse_float($value): ?string
{
    if ($value === null) {
        return null;
    }
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }
    $value = str_replace(',', '.', $value);
    return is_numeric($value) ? (string)((float)$value) : null;
}

function parse_int($value): ?string
{
    if ($value === null) {
        return null;
    }
    $value = trim((string)$value);
    if ($value === '') {
        return null;
    }
    return is_numeric($value) ? (string)((int)$value) : null;
}

$kunjungan_id = (int)($_POST['kunjungan_id'] ?? 0);
$hasil = trim($_POST['hasil_skrining'] ?? '');
$allowed = ['poli', 'observasi', 'rujukan', 'pulang'];

if ($kunjungan_id <= 0 || !in_array($hasil, $allowed, true)) {
    header('Location: perawat_skrining.php?error=Data%20skrining%20tidak%20valid');
    exit;
}

$screened_by = (int)($_SESSION['user_id'] ?? 0);
if ($screened_by <= 0) {
    header('Location: perawat_skrining.php?error=User%20tidak%20valid');
    exit;
}

$stmt = mysqli_prepare($koneksi, "SELECT id, pasien_id, poli_id, status
                          FROM kunjungan
                          WHERE id = ?
                          LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $kunjungan_id);
mysqli_stmt_execute($stmt);
$kunjungan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$kunjungan || $kunjungan['status'] !== 'menunggu_skrining') {
    header('Location: perawat_skrining.php?error=Kunjungan%20sudah%20diproses');
    exit;
}

$suhu = parse_float($_POST['suhu'] ?? null);
$td_sistol = parse_int($_POST['tekanan_sistol'] ?? null);
$td_diastol = parse_int($_POST['tekanan_diastol'] ?? null);
$tekanan_darah_raw = trim($_POST['tekanan_darah'] ?? '');
$nadi = parse_int($_POST['nadi'] ?? null);
$pernapasan = parse_int($_POST['pernapasan'] ?? ($_POST['respirasi'] ?? null));
$berat_badan = parse_float($_POST['berat_badan'] ?? null);
$tinggi_badan = parse_float($_POST['tinggi_badan'] ?? null);
$spo2 = parse_int($_POST['spo2'] ?? null);
$status_kehamilan = trim($_POST['status_kehamilan'] ?? ($_POST['status_kehamilan_kb'] ?? ''));
$status_kehamilan = $status_kehamilan !== '' ? $status_kehamilan : null;
$keluhan = trim($_POST['keluhan_utama'] ?? ($_POST['keluhan'] ?? ''));
$keluhan = $keluhan !== '' ? $keluhan : null;
$poli_tujuan_akhir = (int)($_POST['poli_tujuan_akhir'] ?? 0);
$alergi_obat = trim($_POST['alergi_obat'] ?? '');
$alergi_obat = $alergi_obat !== '' ? $alergi_obat : null;
$lokasi_gigi = trim($_POST['lokasi_gigi'] ?? '');
$lokasi_gigi = $lokasi_gigi !== '' ? $lokasi_gigi : null;
$status_kehamilan_kb = trim($_POST['status_kehamilan_kb'] ?? '');
$status_kehamilan_kb = $status_kehamilan_kb !== '' ? $status_kehamilan_kb : null;
$usia_kehamilan = trim($_POST['usia_kehamilan'] ?? '');
$usia_kehamilan = $usia_kehamilan !== '' ? $usia_kehamilan : null;
$umur_anak = trim($_POST['umur_anak'] ?? '');
$umur_anak = $umur_anak !== '' ? $umur_anak : null;
$tanda_bahaya = $_POST['tanda_bahaya'] ?? [];
$tanda_bahaya = is_array($tanda_bahaya) ? array_filter(array_map('trim', $tanda_bahaya)) : [];
$tanda_bahaya_text = $tanda_bahaya ? implode(', ', $tanda_bahaya) : null;
$status_gizi = trim($_POST['status_gizi'] ?? '');
$status_gizi = $status_gizi !== '' ? $status_gizi : null;
$jenis_imunisasi = trim($_POST['jenis_imunisasi'] ?? '');
$jenis_imunisasi = $jenis_imunisasi !== '' ? $jenis_imunisasi : null;
$riwayat_imunisasi = trim($_POST['riwayat_imunisasi'] ?? '');
$riwayat_imunisasi = $riwayat_imunisasi !== '' ? $riwayat_imunisasi : null;
$kipi = trim($_POST['kipi'] ?? '');
$kipi = $kipi !== '' ? $kipi : null;
$rencana_diet = trim($_POST['rencana_diet'] ?? '');
$rencana_diet = $rencana_diet !== '' ? $rencana_diet : null;
$penyakit_penyerta = trim($_POST['penyakit_penyerta'] ?? '');
$penyakit_penyerta = $penyakit_penyerta !== '' ? $penyakit_penyerta : null;
$risiko_jatuh = trim($_POST['risiko_jatuh'] ?? '');
$risiko_jatuh = $risiko_jatuh !== '' ? $risiko_jatuh : null;
$imt = null;
$bb_val = is_numeric($berat_badan) ? (float)$berat_badan : null;
$tb_val = is_numeric($tinggi_badan) ? (float)$tinggi_badan : null;
if ($bb_val !== null && $tb_val !== null && $tb_val > 0) {
    $tb_m = $tb_val / 100;
    $imt = $tb_m > 0 ? number_format($bb_val / ($tb_m * $tb_m), 2, '.', '') : null;
}

if (($td_sistol === null || $td_diastol === null) && $tekanan_darah_raw !== '') {
    $parts = preg_split('/\s*\/\s*/', $tekanan_darah_raw);
    if (count($parts) >= 2) {
        $td_sistol = $td_sistol ?? parse_int($parts[0]);
        $td_diastol = $td_diastol ?? parse_int($parts[1]);
    } elseif ($td_sistol === null) {
        $td_sistol = parse_int($tekanan_darah_raw);
    }
}

$nomor_antrian = null;
$status_kunjungan = null;

mysqli_begin_transaction($koneksi);
$ok = true;
$error_message = '';

try {
    if ($hasil === 'poli') {
        $poli_id_update = $poli_tujuan_akhir > 0 ? $poli_tujuan_akhir : 0;
        if ($poli_id_update <= 0) {
            throw new Exception('Poli tujuan akhir wajib dipilih.');
        }
        $stmt = mysqli_prepare($koneksi, "SELECT kode_antrian, status_layanan, kuota_harian FROM poli WHERE id = ? LIMIT 1 FOR UPDATE");
        mysqli_stmt_bind_param($stmt, 'i', $poli_id_update);
        mysqli_stmt_execute($stmt);
        $poli = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if (!$poli || empty($poli['kode_antrian'])) {
            throw new Exception('Kode antrian poli tidak ditemukan.');
        }

        $kode = $poli['kode_antrian'];
        $status_layanan = $poli['status_layanan'] ?? 'aktif';
        $kuota_maksimal = (int)($poli['kuota_harian'] ?? 0);
        $today = date('Y-m-d');

        // --- VALIDASI KUOTA HARIAN ---
        if ($kuota_maksimal > 0) {
            $stmt_quota = mysqli_prepare($koneksi, "SELECT COUNT(*) as total FROM kunjungan WHERE poli_id = ? AND DATE(tgl_kunjungan) = ? AND status NOT IN ('dibatalkan')");
            mysqli_stmt_bind_param($stmt_quota, 'is', $poli_id_update, $today);
            mysqli_stmt_execute($stmt_quota);
            $count_res = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_quota));
            mysqli_stmt_close($stmt_quota);
            
            if ($count_res['total'] >= $kuota_maksimal) {
                throw new Exception("Kuota antrian untuk " . $poli['nama_poli'] . " hari ini sudah penuh ($kuota_maksimal).");
            }
        }

        $stmt = mysqli_prepare($koneksi, "SELECT MAX(CAST(SUBSTRING(nomor_antrian, LENGTH(?) + 2) AS UNSIGNED)) AS max_no
                                      FROM kunjungan
                                      WHERE poli_id = ?
                                        AND DATE(tgl_kunjungan) = ?
                                        AND nomor_antrian IS NOT NULL
                                        AND nomor_antrian LIKE CONCAT(?, '-%')
                                      FOR UPDATE");
        mysqli_stmt_bind_param($stmt, 'siss', $kode, $poli_id_update, $today, $kode);
        mysqli_stmt_execute($stmt);
        $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        $next = ((int)($row['max_no'] ?? 0)) + 1;
        $nomor_antrian = $kode . '-' . str_pad((string)$next, 3, '0', STR_PAD_LEFT);
        $status_kunjungan = ($status_layanan === 'aktif') ? 'antri' : 'menunggu_poli';
    } else {
        $nomor_antrian = null;
        $poli_id_update = null;
        if ($hasil === 'observasi') {
            $status_kunjungan = 'observasi';
        } elseif ($hasil === 'rujukan') {
            $status_kunjungan = 'rujukan';
        } else {
            $status_kunjungan = 'selesai';
        }
    }

    $screened_at = date('Y-m-d H:i:s');

    // Simpan skrining dan hasil alur ke tabel kunjungan.
    $stmt = mysqli_prepare($koneksi, "UPDATE kunjungan
        SET suhu = ?,
            tekanan_sistol = ?,
            tekanan_diastol = ?,
            nadi = ?,
            pernapasan = ?,
            berat_badan = ?,
            tinggi_badan = ?,
            spo2 = ?,
            status_kehamilan = ?,
            keluhan = ?,
            poli_id = ?,
            nomor_antrian = ?,
            status = ?,
            screened_by = ?,
            screened_at = ?,
            hasil_skrining = ?
        WHERE id = ?
          AND status = 'menunggu_skrining'
        LIMIT 1");

    if (!$stmt) {
        throw new Exception('Gagal mempersiapkan pembaruan kunjungan.');
    }

    mysqli_stmt_bind_param(
        $stmt,
        'ssssssssssississi',
        $suhu,
        $td_sistol,
        $td_diastol,
        $nadi,
        $pernapasan,
        $berat_badan,
        $tinggi_badan,
        $spo2,
        $status_kehamilan,
        $keluhan,
        $poli_id_update,
        $nomor_antrian,
        $status_kunjungan,
        $screened_by,
        $screened_at,
        $hasil,
        $kunjungan_id
    );

    mysqli_stmt_execute($stmt);
    $affected = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($affected <= 0) {
        throw new Exception('Kunjungan tidak dapat diperbarui.');
    }

    if ($hasil === 'poli' && $poli_id_update > 0) {
        $rekam_table = defined('TABLE_REKAM_MEDIS') ? TABLE_REKAM_MEDIS : 'rekam_medis';
        $has_rekam = false;
        $stmt_check = mysqli_prepare(
            $koneksi,
            "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
        );
        if ($stmt_check) {
            mysqli_stmt_bind_param($stmt_check, "s", $rekam_table);
            mysqli_stmt_execute($stmt_check);
            $has_rekam = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_check)) ? true : false;
            mysqli_stmt_close($stmt_check);
        }

        if ($has_rekam) {
            $stmt = mysqli_prepare($koneksi, "
                SELECT id
                FROM $rekam_table
                WHERE kunjungan_id = ?
                  AND poli_id = ?
                LIMIT 1
            ");
            mysqli_stmt_bind_param($stmt, "ii", $kunjungan_id, $poli_id_update);
            mysqli_stmt_execute($stmt);
            $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);

            if ($existing) {
                $stmt = mysqli_prepare($koneksi, "
                    UPDATE $rekam_table
                    SET alergi_obat = ?,
                        lokasi_gigi = ?,
                        status_kehamilan_kb = ?,
                        usia_kehamilan = ?,
                        umur_anak = ?,
                        tanda_bahaya = ?,
                        status_gizi = ?,
                        jenis_imunisasi = ?,
                        riwayat_imunisasi = ?,
                        kipi = ?,
                        imt = ?,
                        rencana_diet = ?,
                        penyakit_penyerta = ?,
                        risiko_jatuh = ?,
                        updated_at = NOW()
                    WHERE kunjungan_id = ?
                      AND poli_id = ?
                    LIMIT 1
                ");
                if (!$stmt) {
                    throw new Exception('Gagal mempersiapkan pembaruan rekam medis.');
                }
                mysqli_stmt_bind_param(
                    $stmt,
                    "ssssssssssssssii",
                    $alergi_obat,
                    $lokasi_gigi,
                    $status_kehamilan_kb,
                    $usia_kehamilan,
                    $umur_anak,
                    $tanda_bahaya_text,
                    $status_gizi,
                    $jenis_imunisasi,
                    $riwayat_imunisasi,
                    $kipi,
                    $imt,
                    $rencana_diet,
                    $penyakit_penyerta,
                    $risiko_jatuh,
                    $kunjungan_id,
                    $poli_id_update
                );
                if (!mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    throw new Exception('Gagal memperbarui rekam medis.');
                }
                mysqli_stmt_close($stmt);
            } else {
                $stmt = mysqli_prepare($koneksi, "
                    INSERT INTO $rekam_table
                        (kunjungan_id, pasien_id, poli_id, alergi_obat, lokasi_gigi,
                         status_kehamilan_kb, usia_kehamilan, umur_anak, tanda_bahaya, status_gizi,
                         jenis_imunisasi, riwayat_imunisasi, kipi, imt, rencana_diet, penyakit_penyerta, risiko_jatuh, created_at)
                    VALUES
                        (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                if (!$stmt) {
                    throw new Exception('Gagal mempersiapkan penyimpanan rekam medis.');
                }
                $pasien_id = (int)($kunjungan['pasien_id'] ?? 0);
                mysqli_stmt_bind_param(
                    $stmt,
                    "iiissssssssssssss",
                    $kunjungan_id,
                    $pasien_id,
                    $poli_id_update,
                    $alergi_obat,
                    $lokasi_gigi,
                    $status_kehamilan_kb,
                    $usia_kehamilan,
                    $umur_anak,
                    $tanda_bahaya_text,
                    $status_gizi,
                    $jenis_imunisasi,
                    $riwayat_imunisasi,
                    $kipi,
                    $imt,
                    $rencana_diet,
                    $penyakit_penyerta,
                    $risiko_jatuh
                );
                if (!mysqli_stmt_execute($stmt)) {
                    mysqli_stmt_close($stmt);
                    throw new Exception('Gagal menyimpan rekam medis.');
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    mysqli_commit($koneksi);
} catch (Exception $e) {
    $ok = false;
    $error_message = $e->getMessage();
    mysqli_rollback($koneksi);
}

if (!$ok) {
    $error_message = urlencode($error_message);
    header("Location: perawat_skrining.php?kunjungan_id={$kunjungan_id}&error={$error_message}");
    exit;
}

if ($hasil === 'poli' && $nomor_antrian !== null) {
    $_SESSION['open_struk_kunjungan_id'] = $kunjungan_id;
}

header('Location: perawat_skrining.php?success=1');
exit;



