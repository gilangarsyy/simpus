<?php
session_start();

$ROOT = dirname(__DIR__, 2);
require_once $ROOT . '/app/config/database.php';
require_once $ROOT . '/app/helpers/auth.php';

requireRole(4);

$active_menu = 'riwayat';
$page_title = 'Riwayat Transaksi Kasir';

function fetch_all($koneksi, $sql, $types = '', ...$params)
{
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) {
        return [];
    }
    if ($types !== '' && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = [];
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }
    }
    mysqli_stmt_close($stmt);
    return $rows;
}

function fetch_scalar($koneksi, $sql, $types = '', ...$params)
{
    $rows = fetch_all($koneksi, $sql, $types, ...$params);
    if (!$rows) {
        return null;
    }
    return array_values($rows[0])[0];
}


function format_datetime($value)
{
    if (!$value) {
        return '-';
    }
    return date('d/m/Y H:i', strtotime($value));
}

function table_exists($koneksi, $table)
{
    $count = fetch_scalar(
        $koneksi,
        "SELECT COUNT(*) AS total
         FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?",
        's',
        $table
    );
    return (int)($count ?? 0) > 0;
}

function column_exists($koneksi, $table, $column)
{
    $count = fetch_scalar(
        $koneksi,
        "SELECT COUNT(*) AS total
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = ?
           AND column_name = ?",
        'ss',
        $table,
        $column
    );
    return (int)($count ?? 0) > 0;
}

function pick_first_column($koneksi, $table, array $candidates)
{
    foreach ($candidates as $column) {
        if (column_exists($koneksi, $table, $column)) {
            return $column;
        }
    }
    return null;
}

$today = date('Y-m-d');
$start_date = $_GET['start'] ?? $today;
$end_date = $_GET['end'] ?? $today;

$has_pembayaran = table_exists($koneksi, 'pembayaran');
$rows = [];
$warning = '';

if ($has_pembayaran) {
    $date_col = pick_first_column($koneksi, 'pembayaran', ['tanggal_bayar', 'tgl_bayar', 'created_at', 'tanggal']);
    $total_col = pick_first_column($koneksi, 'pembayaran', ['total_bayar', 'total_pembayaran', 'total', 'grand_total']);

    if ($date_col && $total_col) {
        $has_breakdown = column_exists($koneksi, 'pembayaran', 'biaya_admin');
        $select_breakdown = $has_breakdown 
            ? "pb.biaya_admin, pb.biaya_konsultasi, pb.biaya_obat" 
            : "0 AS biaya_admin, 0 AS biaya_konsultasi, 0 AS biaya_obat";

        // Pagination logic
        $limit = 10;
        $current_page = max(1, (int)($_GET['page'] ?? 1));
        $offset = ($current_page - 1) * $limit;

        // Count total rows for pagination
        $total_rows = (int)fetch_scalar(
            $koneksi,
            "SELECT COUNT(*) 
             FROM pembayaran pb
             LEFT JOIN kunjungan k ON k.id = pb.kunjungan_id
             WHERE DATE(pb.{$date_col}) BETWEEN ? AND ?",
            'ss',
            $start_date,
            $end_date
        );
        $total_pages = ceil($total_rows / $limit);

        $rows = fetch_all(
            $koneksi,
            "SELECT pb.id, pb.{$total_col} AS total_bayar, pb.{$date_col} AS tanggal_bayar,
                    k.nomor_antrian, p.no_rm, p.nama, k.jenis_pembayaran,
                    {$select_breakdown}
             FROM pembayaran pb
             LEFT JOIN kunjungan k ON k.id = pb.kunjungan_id
             LEFT JOIN pasien p ON p.id = k.pasien_id
             WHERE DATE(pb.{$date_col}) BETWEEN ? AND ?
             ORDER BY pb.{$date_col} DESC
             LIMIT ? OFFSET ?",
            'ssii',
            $start_date,
            $end_date,
            $limit,
            $offset
        );
    } else {
        $warning = 'Kolom tanggal atau total pembayaran belum ditemukan.';
    }
} else {
    $warning = 'Tabel pembayaran belum tersedia.';
}
?>
<?php require_once $ROOT . '/partials/header_kasir.php'; ?>

<style>
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 32px;
        margin-top: 20px;
        padding-bottom: 20px;
        border-bottom: 1px solid #e5e7eb;
    }
    .page-header h1 {
        font-size: 1.3rem;
        font-weight: 700;
        margin-bottom: 4px;
        line-height: 1.1;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #0f172a;
    }
    .page-header p {
        margin: 0;
        color: #6b7280;
        font-size: 0.95rem;
    }

    .table-card {
        background: #ffffff;
        border-radius: 16px;
        box-shadow: 0 6px 20px rgba(11, 59, 46, 0.08);
        border: 1px solid #e5e7eb;
        overflow: hidden;
    }
    .table-card .card-header {
        background: linear-gradient(135deg, #059669 0%, #065f46 100%);
        color: #ffffff;
        padding: 16px 20px;
    }
    .table-card .card-header h6 {
        margin: 0;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .table-card .card-body {
        padding: 0;
    }
    .badge-soft {
        background: rgba(255, 255, 255, 0.2);
        color: #ffffff;
        font-weight: 600;
        border: 1px solid rgba(255, 255, 255, 0.3);
        padding: 4px 12px;
        border-radius: 8px;
    }
    .table thead th {
        font-size: 0.75rem;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #64748b;
        border-bottom: 1px solid #e2e8f0;
    }
    .table tbody td {
        vertical-align: middle;
    }
    .table tbody tr:last-child td {
        border-bottom: 0;
    }
    .empty-state {
        color: #94a3b8;
        font-size: 0.9rem;
    }
    
    /* Stats Cards */
    .stat-card {
        background: #ffffff;
        border-radius: 16px;
        padding: 20px;
        border: 1px solid #e5e7eb;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }
    .stat-icon {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        margin-bottom: 12px;
    }
    .icon-revenue { background: #ecfdf5; color: #059669; }
    .icon-count { background: #eff6ff; color: #2563eb; }
    .icon-avg { background: #fef2f2; color: #dc2626; }
    
    .stat-label {
        font-size: 0.85rem;
        color: #64748b;
        font-weight: 600;
        margin-bottom: 4px;
    }
    .stat-value {
        font-size: 1.25rem;
        font-weight: 700;
        color: #0f172a;
    }

    /* Table Scrollable Container */
    .table-scroll {
        overflow-x: auto;
        max-height: 500px;
        overflow-y: auto;
    }
    .table-scroll thead {
        position: sticky;
        top: 0;
        z-index: 10;
        background: #f8fafc;
    }

    /* Filter Bar Premium */
    .filter-card {
        background: #ffffff;
        border-radius: 16px;
        padding: 20px;
        border: 1px solid #e5e7eb;
        margin-bottom: 24px;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
    }
    .filter-group {
        display: flex;
        gap: 16px;
        align-items: flex-end;
    }
    @media (max-width: 768px) {
        .filter-group { flex-direction: column; align-items: stretch; }
    }

    /* Table Badges */
    .badge-bpjs { background: #ecfdf5; color: #065f46; border: 1px solid #d1fae5; }
    .badge-umum { background: #f8fafc; color: #475569; border: 1px solid #e2e8f0; }
    
    .search-wrapper {
        position: relative;
        flex-grow: 1;
    }
    .search-wrapper i {
        position: absolute;
        left: 12px;
        bottom: 10px; /* Adjusted position */
        color: #94a3b8;
        font-size: 1rem;
    }
    .search-wrapper .form-control {
        padding-left: 38px;
        height: 42px;
    }

    /* Pagination Styling */
    .pagination {
        margin-top: 20px;
        margin-bottom: 20px;
        justify-content: center;
    }
    .page-link {
        color: #059669;
        border-radius: 8px !important;
        margin: 0 3px;
        border: 1px solid #e5e7eb;
    }
    .page-item.active .page-link {
        background-color: #059669;
        border-color: #059669;
    }
</style>

<div class="main-container">
    <div class="content-wrapper">
        <div class="container-fluid">
            <div class="page-header">
                <div>
                    <h1><i class="bi bi-clock-history me-2"></i>Riwayat Transaksi</h1>
                    <p>Daftar pembayaran pasien sesuai rentang tanggal.</p>
                </div>
                    <span class="badge badge-date px-3 py-2">
                        <i class="bi bi-calendar-event me-2"></i>Tanggal: <?= htmlspecialchars(date('d M Y')) ?>
                    </span>
            </div>

            <?php if ($warning): ?>
                <div class="alert alert-warning small"><?= htmlspecialchars($warning) ?></div>
            <?php endif; ?>

            <!-- FILTER CARD -->
            <div class="filter-card">
                <form method="get" class="filter-group">
                    <div class="search-wrapper">
                        <label class="form-label small text-muted">Cari Pasien</label>
                        <i class="bi bi-search"></i>
                        <input type="text" id="searchInput" class="form-control" placeholder="Nama atau No RM...">
                    </div>
                    <div style="min-width: 150px;">
                        <label class="form-label small text-muted">Dari Tanggal</label>
                        <input type="date" name="start" class="form-control" value="<?= htmlspecialchars($start_date) ?>">
                    </div>
                    <div style="min-width: 150px;">
                        <label class="form-label small text-muted">Sampai Tanggal</label>
                        <input type="date" name="end" class="form-control" value="<?= htmlspecialchars($end_date) ?>">
                    </div>
                    <div>
                        <button type="submit" class="btn btn-success d-flex align-items-center gap-2">
                            <i class="bi bi-filter"></i> Filter
                        </button>
                    </div>
                </form>
            </div>

            <div class="table-card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h6><i class="bi bi-journal-text"></i> Riwayat Pembayaran</h6>
                    <span class="badge badge-soft"><?= number_format($total_rows ?? 0) ?> Transaksi</span>
                </div>
                <div class="card-body">
                    <?php if ($rows): ?>
                        <div class="table-scroll">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th width="5%">No</th>
                                        <th>Pasien</th>
                                        <th>No RM</th>
                                        <th>Jenis</th>
                                        <th>Nomor Antrian</th>
                                        <th>Total Bayar</th>
                                        <th>Waktu</th>
                                        <th width="10%" class="text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="riwayatTableBody">
                                    <?php foreach ($rows as $index => $row): ?>
                                        <tr data-nama="<?= htmlspecialchars(strtolower($row['nama'] ?? '')) ?>" data-rm="<?= htmlspecialchars(strtolower($row['no_rm'] ?? '')) ?>">
                                            <td><?= $index + 1 ?></td>
                                            <td class="fw-bold"><?= htmlspecialchars($row['nama'] ?? '-') ?></td>
                                            <td><code class="text-primary"><?= htmlspecialchars($row['no_rm'] ?? '-') ?></code></td>
                                            <td>
                                                <?php if (strtolower($row['jenis_pembayaran'] ?? '') === 'bpjs'): ?>
                                                    <span class="badge badge-bpjs rounded-pill px-3">BPJS</span>
                                                <?php else: ?>
                                                    <span class="badge badge-umum rounded-pill px-3">UMUM</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="fw-bold"><?= htmlspecialchars($row['nomor_antrian'] ?? '-') ?></span></td>
                                            <td class="fw-bold text-success"><?= htmlspecialchars(format_rupiah($row['total_bayar'] ?? 0)) ?></td>
                                            <td class="small text-muted"><?= htmlspecialchars(format_datetime($row['tanggal_bayar'] ?? null)) ?></td>
                                            <td class="text-center">
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-primary btn-detail" 
                                                            data-id="<?= $row['id'] ?>"
                                                            data-nama="<?= htmlspecialchars($row['nama'] ?? '-') ?>"
                                                            data-rm="<?= htmlspecialchars($row['no_rm'] ?? '-') ?>"
                                                            data-jenis="<?= htmlspecialchars(strtoupper($row['jenis_pembayaran'] ?? '-')) ?>"
                                                            data-admin="<?= (float)($row['biaya_admin'] ?? 0) ?>"
                                                            data-konsul="<?= (float)($row['biaya_konsultasi'] ?? 0) ?>"
                                                            data-obat="<?= (float)($row['biaya_obat'] ?? 0) ?>"
                                                            data-total="<?= (float)($row['total_bayar'] ?? 0) ?>"
                                                            data-waktu="<?= htmlspecialchars(format_datetime($row['tanggal_bayar'] ?? null)) ?>">
                                                        <i class="bi bi-eye"></i>
                                                    </button>
                                                    <a href="cetak_kwitansi.php?id=<?= $row['id'] ?>" target="_blank" class="btn btn-outline-secondary">
                                                        <i class="bi bi-printer"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- PAGINATION -->
                        <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation">
                                <ul class="pagination">
                                    <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?page=<?= $current_page - 1 ?>&start=<?= $start_date ?>&end=<?= $end_date ?>">
                                            <i class="bi bi-chevron-left"></i>
                                        </a>
                                    </li>
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?= ($i == $current_page) ? 'active' : '' ?>">
                                            <a class="page-link" href="?page=<?= $i ?>&start=<?= $start_date ?>&end=<?= $end_date ?>"><?= $i ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                                        <a class="page-link" href="?page=<?= $current_page + 1 ?>&start=<?= $start_date ?>&end=<?= $end_date ?>">
                                            <i class="bi bi-chevron-right"></i>
                                        </a>
                                    </li>
                                </ul>
                            </nav>
                        <?php endif; ?>

                    <?php else: ?>
                        <div class="empty-state p-3">Belum ada transaksi pada periode ini.</div>
                    <?php endif; ?>
                </div>
            </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Detail Transaksi -->
<div class="modal fade" id="modalDetail" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="detailNamaPasien">Detail Transaksi</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between mb-4">
                    <div>
                        <div class="text-muted small">No RM</div>
                        <div class="fw-bold" id="detailNoRM">-</div>
                    </div>
                    <div class="text-end">
                        <div class="text-muted small">Waktu Bayar</div>
                        <div class="fw-bold" id="detailWaktu">-</div>
                    </div>
                </div>

                <div class="p-3 bg-light rounded-3 mb-4">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Jenis Pembayaran</span>
                        <span class="badge bg-white text-dark shadow-sm border" id="detailJenis">-</span>
                    </div>
                </div>

                <div class="mb-4">
                    <h6 class="fw-bold mb-3">Rincian Biaya</h6>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Admin</span>
                        <span id="detailBiayaAdmin">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Konsultasi</span>
                        <span id="detailBiayaKonsul">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Obat</span>
                        <span id="detailBiayaObat">Rp 0</span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between">
                        <span class="fw-bold">Total Pembayaran</span>
                        <span class="fw-bold text-success fs-5" id="detailTotal">Rp 0</span>
                    </div>
                </div>

                <div class="d-grid">
                    <button type="button" class="btn btn-secondary py-2" style="border-radius: 12px;" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('searchInput');
        const tableBody = document.getElementById('riwayatTableBody');
        const rows = tableBody.querySelectorAll('tr');

        // Search logic
        searchInput.addEventListener('input', function() {
            const keyword = this.value.toLowerCase().trim();
            rows.forEach(row => {
                const nama = row.getAttribute('data-nama') || '';
                const rm = row.getAttribute('data-rm') || '';
                if (nama.includes(keyword) || rm.includes(keyword)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });

        // Detail Modal logic
        const modalDetail = new bootstrap.Modal(document.getElementById('modalDetail'));
        const detailNama = document.getElementById('detailNamaPasien');
        const detailNoRM = document.getElementById('detailNoRM');
        const detailWaktu = document.getElementById('detailWaktu');
        const detailJenis = document.getElementById('detailJenis');
        const detailAdmin = document.getElementById('detailBiayaAdmin');
        const detailKonsul = document.getElementById('detailBiayaKonsul');
        const detailObat = document.getElementById('detailBiayaObat');
        const detailTotal = document.getElementById('detailTotal');

        const formatRupiah = (val) => {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(val);
        };

        document.querySelectorAll('.btn-detail').forEach(btn => {
            btn.addEventListener('click', function() {
                detailNama.textContent = this.dataset.nama;
                detailNoRM.textContent = this.dataset.rm;
                detailWaktu.textContent = this.dataset.waktu;
                detailJenis.textContent = this.dataset.jenis;
                detailAdmin.textContent = formatRupiah(this.dataset.admin);
                detailKonsul.textContent = formatRupiah(this.dataset.konsul);
                detailObat.textContent = formatRupiah(this.dataset.obat);
                detailTotal.textContent = formatRupiah(this.dataset.total);
                modalDetail.show();
            });
        });
    });
</script>

<?php require_once $ROOT . '/partials/footer_kasir.php'; ?>



