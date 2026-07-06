<?php
header('Content-Type: application/json');
require_once dirname(__DIR__, 2) . '/app/config/database.php';

$q = isset($_GET['q']) ? mysqli_real_escape_string($koneksi, $_GET['q']) : '';

if (strlen($q) < 2) {
    echo json_encode([]);
    exit;
}

$results = [];

// 1. Search Petugas & Users (Admin Core Function)
$sql_users = "
    SELECT u.id, u.nama, u.username, r.nama as nama_role, p.nama_poli
    FROM users u
    JOIN roles r ON u.role_id = r.id
    LEFT JOIN poli p ON u.poli_id = p.id
    WHERE u.nama LIKE '%$q%' OR u.username LIKE '%$q%'
    LIMIT 5
";
$res_users = mysqli_query($koneksi, $sql_users);
while($row = mysqli_fetch_assoc($res_users)) {
    $results[] = [
        'category' => 'Manajemen Petugas',
        'title' => $row['nama'],
        'subtitle' => $row['nama_role'] . ($row['nama_poli'] ? ' - ' . $row['nama_poli'] : '') . ' (@' . $row['username'] . ')',
        'url' => BASE_URL . '/modules/admin/user_manage.php#user-' . $row['id'],
        'icon' => 'bi-person-badge-fill'
    ];
}

// 2. Search Unit Poli (Admin Core Function)
$sql_poli = "SELECT id, nama_poli, kode_antrian, status_layanan FROM poli WHERE nama_poli LIKE '%$q%' OR kode_antrian LIKE '%$q%' LIMIT 5";
$res_poli = mysqli_query($koneksi, $sql_poli);
while($row = mysqli_fetch_assoc($res_poli)) {
    $results[] = [
        'category' => 'Unit Layanan',
        'title' => $row['nama_poli'],
        'subtitle' => 'Kode: ' . $row['kode_antrian'] . ' | Status: ' . ucfirst($row['status_layanan']),
        'url' => BASE_URL . '/modules/admin/poli_manage.php#poli-' . $row['id'],
        'icon' => 'bi-hospital-fill'
    ];
}

// 3. Search Obat (Admin Core Function)
$sql_obat = "SELECT id_obat, nama_obat, stok, satuan FROM obat WHERE nama_obat LIKE '%$q%' LIMIT 5";
$res_obat = mysqli_query($koneksi, $sql_obat);
while($row = mysqli_fetch_assoc($res_obat)) {
    $results[] = [
        'category' => 'Master Obat',
        'title' => $row['nama_obat'],
        'subtitle' => 'Stok: ' . $row['stok'] . ' ' . $row['satuan'],
        'url' => BASE_URL . '/modules/admin/obat_manage.php#obat-' . $row['id_obat'],
        'icon' => 'bi-capsule'
    ];
}

// 4. Search Menu Navigation (Quick Access)
$menus = [
    ['title' => 'Dashboard', 'url' => BASE_URL . '/modules/admin/index.php', 'keywords' => 'dashboard home beranda'],
    ['title' => 'Manajemen Petugas', 'url' => BASE_URL . '/modules/admin/user_manage.php', 'keywords' => 'petugas user akun pengguna'],
    ['title' => 'Unit Layanan', 'url' => BASE_URL . '/modules/admin/poli_manage.php', 'keywords' => 'poli unit layanan'],
    ['title' => 'Master Obat', 'url' => BASE_URL . '/modules/admin/obat_manage.php', 'keywords' => 'obat farmasi stok'],
    ['title' => 'Setelan Sistem', 'url' => BASE_URL . '/modules/admin/settings.php', 'keywords' => 'settings setelan konfigurasi config'],
];

foreach ($menus as $menu) {
    if (stripos($menu['title'], $q) !== false || stripos($menu['keywords'], $q) !== false) {
        $results[] = [
            'category' => 'Navigasi Cepat',
            'title' => $menu['title'],
            'subtitle' => 'Akses langsung ke halaman ' . strtolower($menu['title']),
            'url' => $menu['url'],
            'icon' => 'bi-arrow-right-circle-fill'
        ];
    }
}

echo json_encode($results);

