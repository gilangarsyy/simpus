<?php
$q = mysqli_query($koneksi, "SELECT * FROM puskesmas LIMIT 1");
$p = mysqli_fetch_assoc($q);
?>

<style>
@media print {
    /* Hide all main UI elements that take up space */
    header, footer, .navbar, .main-container, .modal-backdrop, .btn, .btn-close, .modal-header, .modal-footer {
        display: none !important;
    }

    /* Reset body and html for clean print */
    html, body {
        margin: 0 !important;
        padding: 0 !important;
        background: white !important;
        height: auto !important;
        width: 100% !important;
    }

    /* Modal containers - make them behave like normal divs at the top */
    #strukModal {
        display: block !important;
        position: static !important;
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        visibility: visible !important;
    }
    
    #strukModal .modal-dialog {
        display: block !important;
        width: 80mm !important;
        max-width: 80mm !important;
        margin: 0 auto !important;
        padding: 0 !important;
    }
    
    #strukModal .modal-content {
        border: none !important;
        box-shadow: none !important;
        background: white !important;
        page-break-inside: avoid !important;
    }

    /* Print area styling */
    .struk-print-area {
        display: block !important;
        padding: 7mm 4mm !important;
        color: #000 !important;
        background: white !important;
        font-family: 'Times New Roman', Times, serif !important;
        page-break-inside: avoid !important;
        overflow: hidden !important;
        visibility: visible !important;
    }

    /* Page settings */
    @page {
        size: 80mm auto;
        margin: 0;
    }
}

/* BLUR EFFECT SAAT MODAL TAMPIL */
body.modal-open .main-container,
body.modal-open .navbar,
body.modal-open header,
body.modal-open .card-panel {
    filter: blur(10px) !important;
    transition: filter 0.3s ease;
}

.modal-backdrop.show {
    backdrop-filter: blur(5px) !important;
    -webkit-backdrop-filter: blur(5px) !important;
    background-color: rgba(0, 0, 0, 0.65) !important;
}
</style>

<div class="modal fade" id="strukModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 340px; margin: auto;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 12px;">

            <div class="modal-body text-center struk-print-area"
                    style="
                        font-family: 'Times New Roman', Times, serif;
                        font-size: 12px;
                        padding: 20px;
                        line-height: 1.5;
                        color: #000;
                    ">


                <?php
                $nama_puskesmas = $p['nama_puskesmas'] ?? 'PUSKESMAS';
                $alamat         = $p['alamat'] ?? '-';
                $kabupaten      = $p['kabupaten'] ?? '';
                ?>

                <div style="font-weight:bold; font-size:11px; margin-bottom: 3px; text-transform:uppercase;">
                    PEMERINTAH <?= strtoupper($p['kabupaten'] ?? '') ?>
                </div>
                <div style="font-weight:bold; font-size:11px; margin-bottom: 3px; text-transform:uppercase;">
                    DINAS KESEHATAN
                </div>
                <div style="font-weight:bold; font-size:14px; letter-spacing:0.5px; margin-bottom: 5px; text-transform:uppercase;">
                    <?= strtoupper($nama_puskesmas) ?>
                </div>

                <div style="font-size:10px; margin-bottom: 2px;">
                    <?= $alamat ?>
                </div>

                <?php if ($kabupaten !== ''): ?>
                <div style="font-size:10px; margin-bottom: 8px;">
                    <?= $kabupaten ?>
                </div>
                <?php endif; ?>

                <div style="border-top:1px dashed #000; margin:12px 0;"></div>

                <div style="font-weight:bold; font-size:13px; letter-spacing:1px; margin: 12px 0; text-transform:uppercase;">
                    NOMOR ANTRIAN
                </div>

                <div id="strukNomorAntrian"
                    style="
                        font-size: 42px;
                        font-weight: 800;
                        margin: 12px 0;
                        letter-spacing: 2px;
                        line-height: 1;
                    ">
                    -
                </div>

                <div style="border-top:1px dashed #000; margin:12px 0;"></div>


                <div style="text-align:left; font-size:11px; margin: 12px 0;">
                    <table style="width:100%; border-collapse:collapse;">
                        <tr>
                            <td style="width:60px; vertical-align:top; padding: 3px 0;">Nama</td>
                            <td style="width:10px; vertical-align:top; padding: 3px 0;">:</td>
                            <td style="vertical-align:top; padding: 3px 0;">
                                <b id="strukNamaPasien">-</b>
                            </td>
                        </tr>
                        <tr>
                            <td style="padding: 3px 0;">No. RM</td>
                            <td style="padding: 3px 0;">:</td>
                            <td style="padding: 3px 0;"><b id="strukNoRM">-</b></td>
                        </tr>
                        <tr>
                            <td style="padding: 3px 0;">Poli</td>
                            <td style="padding: 3px 0;">:</td>
                            <td style="padding: 3px 0;"><b id="strukPoli">-</b></td>
                        </tr>
                    </table>

                </div>

                <div style="border-top:1px dashed #000; margin:12px 0;"></div>
                
                <div style="font-size:10px; text-align:center; margin: 8px 0;">
                    <span id="strukTanggal"></span> • <span id="strukWaktu"></span>
                </div>

                <div style="font-size:10px; line-height:1.6; text-align:center; margin-top: 10px;">
                    Harap menunggu panggilan<br>
                    <span style="font-weight:bold;">Terima kasih atas kunjungan Anda</span>
                </div>

                <hr style="margin-top:15px; margin-bottom: 20px; border-top: 1px solid #ddd;">

                <button class="btn btn-success w-100 fw-bold mb-2" onclick="printStruk()">
                    <i class="bi bi-printer me-2"></i>CETAK
                </button>

                <button class="btn btn-link text-muted btn-sm w-100 text-decoration-none" data-bs-dismiss="modal">Tutup</button>
            </div>

        </div>
    </div>
</div>
<script>
function printStruk() {
    // Show Success Alert (if hidden)
    const alertBox = document.getElementById('alertSuccessBox');
    if (alertBox) {
        alertBox.style.display = 'flex';
    }

    // Print
    setTimeout(() => {
        window.print();
    }, 200);
}
</script>



