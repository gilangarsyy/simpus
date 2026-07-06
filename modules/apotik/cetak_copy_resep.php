<?php
session_start();
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';

$id = (int)($_GET['id'] ?? 0); // detail_resep_id OR kunjungan_id. Let's support kunjungan_id from antrian.
// Check if ID is likely detail_resep or kunjungan. 
// antrian.php passes kunjungan ID to proses.php. But usually Copy Resep is needed BEFORE dispensing sometimes? 
// Or after. Let's support kunjungan ID for flexibility.

$kunjungan_id = $id; 

$q = "SELECT k.id as kunjungan_id, p.nama, p.no_rm, p.tgl_lahir, p.alamat, 
      pol.nama_poli, k.tgl_kunjungan, rp.catatan
      FROM kunjungan k
      JOIN pasien p ON k.pasien_id = p.id
      JOIN poli pol ON k.poli_id = pol.id
      JOIN resep_poli rp ON k.id = rp.kunjungan_id
      WHERE k.id = $kunjungan_id LIMIT 1";
$res_header = mysqli_query($koneksi, $q);
$header = mysqli_fetch_assoc($res_header);

if (!$header) {
    die("Data Resep Tidak Ditemukan. Pastikan Dokter sudah menginput pemeriksaan dan resep untuk kunjungan ini.");
}

// Set default doctor name since we don't have doctor info in database
$header['nama_dokter'] = 'Dokter Jaga';

// Fetch Items
$q_items = "SELECT rpi.*, o.nama_obat, o.satuan 
            FROM resep_poli_item rpi
            JOIN resep_poli rp ON rpi.resep_poli_id = rp.id
            JOIN obat o ON rpi.obat_id = o.id_obat
            WHERE rp.kunjungan_id = $kunjungan_id";
$res_items = mysqli_query($koneksi, $q_items);

// iterasi
$icon_copy = "SALINAN RESEP";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Salinan Resep - <?= $header['nama'] ?></title>
    <style>
        body { font-family: 'Times New Roman', serif; padding: 20px; max-width: 210mm; margin: 0 auto; color: #000; }
        .kop-surat { text-align: center; margin-bottom: 20px; border-bottom: 3px double #000; padding-bottom: 10px; }
        .kop-surat h2 { margin: 0; font-size: 18pt; text-transform: uppercase; }
        .kop-surat p { margin: 0; font-size: 10pt; }
        .title { text-align: center; font-weight: bold; text-decoration: underline; margin: 20px 0; font-size: 14pt; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .meta-table td { padding: 4px; vertical-align: top; }
        .resep-box { border: 1px solid #000; padding: 20px; min-height: 300px; position: relative; }
        .resep-row { margin-bottom: 15px; border-bottom: 1px dashed #ccc; padding-bottom: 5px; }
        .r-symbol { font-family: 'Cursive', serif; font-size: 24pt; font-weight: bold; float: left; margin-right: 10px; line-height: 1; }
        .iter-badge { position: absolute; top: 10px; right: 10px; border: 2px solid #000; padding: 5px 10px; font-weight: bold; transform: rotate(-5deg); }
        .footer { margin-top: 30px; display: flex; justify-content: space-between; }
        .ttd-box { text-align: center; width: 200px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body onload="window.print()">
    <div class="no-print" style="margin-bottom: 20px;">
        <button onclick="window.history.back()">Kembali</button>
        <button onclick="window.print()">Cetak Salinan</button>
    </div>

    <div class="kop-surat">
        <h2>Puskesmas Digital Sehat</h2>
        <p>Jl. Kesehatan No. 123, Kota Sehat Sejahtera</p>
        <p>Telp: (021) 555-5555 | Email: farmasi@puskesmas.id</p>
    </div>

    <div class="iter-badge">COPY RESEP</div>

    <div class="title">SALINAN RESEP</div>

    <table class="meta-table">
        <tr>
            <td width="15%">Dokter</td><td width="2%">:</td><td width="33%"><?= $header['nama_dokter'] ?? 'Dokter Jaga' ?></td>
            <td width="15%">Tanggal</td><td width="2%">:</td><td><?= $header['tgl_kunjungan'] ? date('d/m/Y', strtotime($header['tgl_kunjungan'])) : '-' ?></td>
        </tr>
        <tr>
            <td>Pasien</td><td>:</td><td><?= htmlspecialchars(strtoupper($header['nama'] ?? 'PASIEN')) ?> (<?= $header['tgl_lahir'] ? format_umur($header['tgl_lahir']) : '?? Th' ?>)</td>
            <td>No. RM</td><td>:</td><td><?= htmlspecialchars($header['no_rm'] ?? '-') ?></td>
        </tr>
    </table>

    <div class="resep-box">
        <?php while($item = mysqli_fetch_assoc($res_items)): ?>
            <div class="resep-row">
                <div class="r-symbol">R/</div>
                <div style="margin-left: 40px;">
                    <div style="font-weight: bold; font-size: 11pt;">
                        <?= $item['nama_obat'] ?> No. <?= roman_numerals($item['qty']) ?>
                    </div>
                    <div style="font-style: italic; margin-top: 4px;">
                        S <?= $item['aturan_pakai'] ?>
                    </div>
                    <!-- det / ne det logic usually goes here -->
                    <div style="text-align: right; font-size: 9pt;">det / ne det</div> 
                </div>
            </div>
        <?php endwhile; ?>
    </div>

    <div class="footer">
        <div class="ttd-box">
            <br>
            <br>
            <br>
        </div>
        <div class="ttd-box">
            <p>PCC, <?= date('d F Y') ?></p>
            <p>Apoteker Penanggung Jawab</p>
            <br><br><br>
            <p>( ...................................... )</p>
            <p>SIP: ..................................</p>
        </div>
    </div>
</body>
</html>

<?php
function roman_numerals($number) {
    if ($number <= 0) return $number;
    $map = array('M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1);
    $returnValue = '';
    while ($number > 0) {
        foreach ($map as $roman => $int) {
            if ($number >= $int) {
                $number -= $int;
                $returnValue .= $roman;
                break;
            }
        }
    }
    return $returnValue;
}

function format_umur($dob) {
    if (!$dob) return "??";
    try {
        $date = date_create($dob);
        if (!$date) return "??";
        $diff = date_diff($date, date_create('today'));
        return $diff->y . ' Th';
    } catch (Exception $e) {
        return "??";
    }
}
?>



