<?php
$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';

$uuid = $_GET['uuid'] ?? '';

if (empty($uuid)) {
    die("UUID diperlukan.");
}

// Fetch data
$sql = "SELECT sk.*, p.nama as nama_pasien, pk.nama_puskesmas, pk.alamat, pk.kecamatan, pk.kabupaten, pk.provinsi, pk.telepon, pk.email, pk.kode_pos
        FROM surat_keterangan_sakit sk
        JOIN pasien p ON p.id = sk.pasien_id
        CROSS JOIN (SELECT * FROM puskesmas LIMIT 1) pk
        WHERE sk.uuid = ?
        LIMIT 1";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, 's', $uuid);
mysqli_stmt_execute($stmt);
$data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$data) {
    die("Data surat tidak ditemukan.");
}

// Load Dompdf
require_once $ROOT . '/vendor/autoload.php';
use Dompdf\Dompdf;
use Dompdf\Options;

$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf($options);

// Helper functions
$format_date = function($d) {
    $months = [1=>'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $ts = strtotime($d);
    return date('j', $ts) . ' ' . $months[(int)date('n', $ts)] . ' ' . date('Y', $ts);
};

$terbilang = function($n) {
    $angka = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh'];
    if ($n <= 10) return $angka[$n];
    return $n;
};

// Load images
$logo_kab_path = $ROOT . '/public/images/fakfak.png';
$logo_kab_base64 = '';
if (file_exists($logo_kab_path)) {
    $logo_kab_base64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logo_kab_path));
}

$logo_pk_path = $ROOT . '/public/images/logo.png';
$logo_pk_base64 = '';
if (file_exists($logo_pk_path)) {
    $logo_pk_base64 = 'data:image/png;base64,' . base64_encode(file_get_contents($logo_pk_path));
}

$stamp_path = $ROOT . '/storage/assets/stamp_sekban.png';
$stamp_base64 = '';
if (file_exists($stamp_path)) {
    $stamp_base64 = 'data:image/png;base64,' . base64_encode(file_get_contents($stamp_path));
}

// Calculate duration
$d_start = new DateTime($data['tgl_mulai']);
$d_end = new DateTime($data['tgl_selesai']);
$diff = $d_start->diff($d_end);
$duration = $diff->days + 1;

$html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        @page { 
            margin: 2.5cm 3.5cm;
        }
        
        body { 
            font-family: "Times New Roman", serif; 
            font-size: 12pt; 
            line-height: 1.6; 
            color: #000; 
        }
        
        /* Header */
        .kop-surat { 
            text-align: center; 
            border-bottom: 3px solid #000;
            padding-bottom: 10px;
            margin-bottom: 25px;
            position: relative;
        }
        
        .logo-kiri { 
            position: absolute; 
            left: 0; 
            top: 0; 
            width: 70px;
        }
        
        .logo-kanan { 
            position: absolute; 
            right: 0; 
            top: 0; 
            width: 70px;
        }
        
        .kop-surat h2 { 
            font-size: 16pt; 
            font-weight: bold; 
            margin: 3px 0;
        }
        
        .kop-surat h3 { 
            font-size: 14pt; 
            font-weight: bold; 
            margin: 2px 0;
        }
        
        .kop-surat p { 
            font-size: 10pt; 
            margin: 2px 0;
        }
        
        /* Title */
        .judul { 
            text-align: center; 
            margin: 30px 0 25px 0;
        }
        
        .judul h1 { 
            font-size: 14pt; 
            font-weight: bold;
            text-decoration: underline;
            margin-bottom: 8px;
        }
        
        .judul .nomor { 
            font-size: 11pt;
        }
        
        /* Content */
        .isi { 
            text-align: justify;
            margin: 25px 0;
        }
        
        .isi p { 
            margin: 12px 0;
        }
        
        .data-pasien { 
            margin: 18px 0 18px 40px;
        }
        
        .data-pasien table {
            border-collapse: collapse;
        }
        
        .data-pasien td { 
            padding: 4px 0;
        }
        
        .data-pasien td:first-child { 
            width: 140px;
        }
        
        /* Signature */
        .ttd { 
            margin-top: 50px;
        }
        
        .ttd-kanan { 
            float: right;
            width: 280px;
            text-align: center;
        }
        
        .ttd-kanan p { 
            margin: 4px 0;
        }
        
        .ruang-ttd { 
            height: 80px;
            margin: 15px 0;
            position: relative;
        }
        
        .stempel {
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            width: 120px;
            height: auto;
            opacity: 0.9;
        }
        
        .nama-ttd { 
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <!-- KOP SURAT -->
    <div class="kop-surat">
        <img src="'.$logo_kab_base64.'" class="logo-kiri">
        <img src="'.$logo_pk_base64.'" class="logo-kanan">
        <h2>PEMERINTAH KABUPATEN FAKFAK</h2>
        <h3>DINAS KESEHATAN</h3>
        <h3>PUSKESMAS SEKBAN</h3>
        <p>'.$data['alamat'].', Kec. '.$data['kecamatan'].', Kab. '.$data['kabupaten'].', Papua Barat</p>
        <p>Telp: '.$data['telepon'].' | Email: '.$data['email'].'</p>
    </div>

    <!-- JUDUL -->
    <div class="judul">
        <h1>SURAT KETERANGAN ISTIRAHAT SAKIT</h1>
        <p class="nomor">Nomor: SK/'.str_pad($data['id'], 4, '0', STR_PAD_LEFT).'/PKM-SKB/'.date('m/Y', strtotime($data['created_at'])).'</p>
    </div>

    <!-- ISI SURAT -->
    <div class="isi">
        <p>Yang bertanda tangan di bawah ini, Petugas Puskesmas Sekban menerangkan bahwa:</p>
        
        <div class="data-pasien">
            <table>
                <tr>
                    <td>Nama</td>
                    <td>: <strong>'.strtoupper($data['nama_pasien']).'</strong></td>
                </tr>
            </table>
        </div>
        
        <p>
            Berdasarkan hasil pemeriksaan kesehatan yang dilakukan pada tanggal 
            <strong>'.$format_date($data['tgl_periksa']).'</strong>, 
            yang bersangkutan benar-benar dalam keadaan sakit dan memerlukan istirahat 
            selama <strong>'.$duration.' ('.$terbilang($duration).') hari</strong>, 
            terhitung mulai tanggal <strong>'.$format_date($data['tgl_mulai']).'</strong> 
            sampai dengan tanggal <strong>'.$format_date($data['tgl_selesai']).'</strong>.
        </p>
        
        <p>
            Demikian surat keterangan ini dibuat dengan sebenarnya untuk dapat dipergunakan sebagaimana mestinya.
        </p>
    </div>

    <!-- TANDA TANGAN -->
    <div class="ttd">
        <div class="ttd-kanan">
            <p>Fakfak, '.$format_date($data['created_at']).'</p>
            <p><strong>Petugas Puskesmas Sekban</strong></p>
            <div class="ruang-ttd">
                '.($stamp_base64 ? '<img src="'.$stamp_base64.'" class="stempel">' : '').'
            </div>
            <p class="nama-ttd">Admin Puskesmas Sekban</p>
        </div>
    </div>
</body>
</html>
';

$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream("Surat_Sakit_".$data['nama_pasien'].".pdf", ["Attachment" => true]);

