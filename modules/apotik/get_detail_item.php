<?php
require_once '../../app/config/database.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) die("Invalid ID");

$q = "SELECT dri.*, o.nama_obat, o.satuan 
      FROM detail_resep_item dri 
      JOIN obat o ON dri.obat_id = o.id_obat 
      WHERE dri.detail_resep_id = $id";
$res = mysqli_query($koneksi, $q);

echo "<div class='table-responsive'>";
echo "<table class='table table-sm table-borderless align-middle mb-0'>";
echo "<thead class='border-bottom small text-muted text-uppercase'><tr><th>Item Obat</th><th class='text-center'>Qty</th><th class='text-end'>Subtotal</th></tr></thead>";
echo "<tbody>";
while ($row = mysqli_fetch_assoc($res)) {
    echo "<tr class='border-bottom'>";
    echo "<td class='py-3'><div class='fw-bold text-dark'>{$row['nama_obat']}</div><div class='extra-small text-muted'>{$row['satuan']}</div></td>";
    echo "<td class='text-center fw-bold'>{$row['qty']}</td>";
    echo "<td class='text-end fw-bold text-dark'>Rp " . number_format($row['subtotal'], 0, ',', '.') . "</td>";
    echo "</tr>";
}
echo "</tbody></table></div>";



