<?php
require_once __DIR__ . '/app/config/database.php';

// Memeriksa sesi jika sudah login, arahkan ke login.php untuk routing otomatis ke dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$page_title = "Tim Pengembang - SIMPUS SEKBAN";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?></title>
    
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Bootstrap & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css"/>

    <style>
    :root {
        --primary-green: #0f766e;
        --secondary-green: #14b8a6;
        --accent-emerald: #10b981;
        --slate-800: #1e293b;
        --slate-600: #475569;
        --slate-500: #64748b;
        --white-glass: rgba(255, 255, 255, 0.85);
        --emerald-soft: rgba(16, 185, 129, 0.1);
    }

    * {
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
    }

    body {
        background-color: #f8fafc;
        background-image: 
            radial-gradient(at 0% 0%, hsla(170, 75%, 41%, 0.15) 0, transparent 50%), 
            radial-gradient(at 50% 0%, hsla(152, 77%, 45%, 0.1) 0, transparent 50%), 
            radial-gradient(at 100% 0%, hsla(188, 86%, 53%, 0.15) 0, transparent 50%);
        min-height: 100vh;
        overflow-x: hidden;
    }

    /* Navbar Style */
    .navbar-glass {
        background: rgba(255, 255, 255, 0.7);
        backdrop-filter: blur(15px);
        -webkit-backdrop-filter: blur(15px);
        border-bottom: 1px solid rgba(255, 255, 255, 0.4);
        padding: 1rem 0;
        position: sticky;
        top: 0;
        z-index: 9999; /* Sangat tinggi agar tidak terhalang */
        box-shadow: 0 4px 30px rgba(0, 0, 0, 0.03);
    }

    .brand-logo {
        height: 48px;
        width: auto;
    }

    .brand-title {
        font-weight: 800;
        font-size: 1.25rem;
        color: var(--primary-green);
        letter-spacing: -0.5px;
    }

    .header-badge {
        color: #065f46;
        font-size: 0.9rem;
        font-weight: 700;
    }

    /* Hero Section */
    .hero-section {
        padding: 80px 0 60px;
        text-align: center;
        position: relative;
        z-index: 10;
    }

    .badge-welcome {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 20px;
        background: var(--emerald-soft);
        color: var(--primary-green);
        border-radius: 50px;
        font-weight: 700;
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-bottom: 24px;
        border: 1px solid rgba(16, 185, 129, 0.2);
    }

    .hero-title {
        font-size: clamp(2.5rem, 5vw, 4rem);
        font-weight: 900;
        color: var(--slate-800);
        letter-spacing: -2px;
        line-height: 1.1;
        margin-bottom: 24px;
    }

    .hero-title span {
        background: linear-gradient(135deg, #0f766e, #10b981);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .hero-desc {
        font-size: 1.15rem;
        color: var(--slate-500);
        max-width: 700px;
        margin: 0 auto 40px;
        line-height: 1.6;
    }

    .btn-login-main {
        padding: 16px 40px;
        font-size: 1.1rem;
        font-weight: 700;
        border-radius: 50px;
        background: linear-gradient(135deg, #0f766e, #14b8a6);
        color: white;
        border: none;
        box-shadow: 0 20px 40px rgba(15, 118, 110, 0.3);
        transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 12px;
        position: relative;
        z-index: 20;
        cursor: pointer;
        pointer-events: auto;
    }

    .btn-login-main:hover {
        transform: translateY(-5px);
        box-shadow: 0 25px 50px rgba(15, 118, 110, 0.4);
        color: white;
    }

    /* Developer Cards */
    .dev-container {
        padding: 40px 0 100px;
    }

    .carousel-card {
        background: var(--white-glass);
        /* OPTIMIZATION: Reduce blur heavily for performance */
        backdrop-filter: blur(10px);
        -webkit-backdrop-filter: blur(10px);
        border: 1px solid rgba(255, 255, 255, 0.4);
        border-radius: 32px;
        padding: 40px 30px;
        text-align: center;
        width: 100%;             /* Allow full width up to max */
        max-width: 380px;        /* Constraint width */
        margin: 0 auto;          /* Center it */
        min-height: 450px;       /* Slightly reduced height to match */
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        transition: all 0.6s cubic-bezier(0.25, 0.46, 0.45, 0.94); /* Easing function lebih smooth */
        position: relative;
        /* overflow: hidden; REMOVED to prevent clipping of ring or content */
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.07);
        will-change: transform, opacity; /* GPU acceleration */
        -webkit-tap-highlight-color: transparent; /* Hapus highlight biru di mobile */
    }

    .carousel-card.no-transition {
        transition: none !important;
    }

    .carousel-card:hover {
        transform: translateY(-15px);
        box-shadow: 0 30px 60px rgba(15, 118, 110, 0.15);
        border-color: rgba(16, 185, 129, 0.3);
    }

    .dev-img-wrapper {
        position: relative;
        width: 120px;
        height: 120px;
        margin-bottom: 25px;
        z-index: 2;
    }

    .dev-img-ring {
        position: absolute;
        inset: -10px;
        border-radius: 50%;
        border: 3px dashed var(--accent-emerald);
        animation: rotate 15s linear infinite;
        opacity: 0.6;
    }

    .dev-img {
        width: 120px;
        height: 120px;
        object-fit: cover;
        border-radius: 50%;
        border: 5px solid white;
        box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        image-rendering: -webkit-optimize-contrast;
    }

    @keyframes rotate {
        from { transform: rotate(0deg); }
        to { transform: rotate(360deg); }
    }

    .dev-name {
        font-size: 1.4rem;
        font-weight: 800;
        margin-bottom: 5px;
        color: var(--slate-800);
        letter-spacing: -0.5px;
    }

    .dev-nim {
        display: block;
        font-size: 0.85rem;
        color: var(--slate-500);
        margin-bottom: 12px;
        font-weight: 600;
        letter-spacing: 1px;
    }

    .dev-role {
        display: inline-block;
        padding: 6px 18px;
        border-radius: 50px;
        font-size: 0.7rem;
        font-weight: 800;
        background: rgba(16, 185, 129, 0.1);
        color: var(--accent-emerald);
        margin-bottom: 20px;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .dev-tugas {
        font-size: 0.9rem;
        color: var(--slate-600);
        line-height: 1.6;
        margin-bottom: 25px;
        min-height: 80px;
        font-style: italic;
        padding: 0 10px;
    }

    .dev-info {
        width: 100%;
        padding: 15px;
        display: flex;
        flex-direction: column;
        gap: 10px;
        background: #f8fafc;
        border-radius: 20px;
        border: 1px solid #f1f5f9;
        text-align: left;
        margin-top: auto;
    }

    .info-item {
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 0.8rem;
        color: var(--slate-600);
        font-weight: 500;
    }
    
    .info-item i {
        color: var(--primary-green);
        font-size: 1.1rem;
    }

    .info-text { font-weight: 600; }

    /* Floating Icons */
    .floating-medical {
        position: absolute;
        z-index: -1;
        opacity: 0.05;
        animation: float 6s ease-in-out infinite;
    }

    @keyframes float {
        0%, 100% { transform: translateY(0); }
        50% { transform: translateY(-20px); }
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .floating-medical { display: none; } /* Hide clutter on mobile */
        
        .hero-section { padding: 40px 0; }
        .hero-title { font-size: clamp(1.8rem, 8vw, 2.5rem); letter-spacing: -1px; }
        .hero-desc { font-size: 1rem; padding: 0 20px; margin-bottom: 30px; }
        
        .navbar-brand { margin: 0; }
        .brand-logo { height: 40px; }
        .brand-title { font-size: 1.1rem; }
        .header-badge { font-size: 0.75rem; }
        .badge-text { max-width: 120px; line-height: 1.1; display: inline-block; }
        .btn-login-main { width: 90%; justify-content: center; padding: 14px 30px; }
        
        .carousel-card { 
            min-height: auto; 
            padding: 30px 20px;
        }
        .dev-img-wrapper, .dev-img { width: 100px; height: 100px; }
        .dev-name { font-size: 1.25rem; }
    }

    @media (max-width: 480px) {
        .brand-logo { height: 32px; }
        .brand-title { font-size: 0.95rem; }
        .header-badge { font-size: 0.65rem; gap: 4px !important; }
        .badge-text { max-width: 80px; }
        .hero-title { font-size: 1.75rem; }
        .carousel-card { padding: 25px 15px; border-radius: 24px; }
        .dev-tugas { font-size: 0.85rem; min-height: auto; margin-bottom: 15px; }
        .dev-info { padding: 12px; border-radius: 16px; }
    }

    /* Carousel Navigation Controls */
    .carousel-control-prev, .carousel-control-next {
        width: 5%;
        opacity: 0.8;
    }
    .carousel-control-prev:hover, .carousel-control-next:hover {
        opacity: 1;
    }

    </style>
</head>
<body>

    <!-- Dynamic Medical Background Icons -->
    <i class="bi bi-heart-pulse floating-medical" style="top: 20%; left: 10%; font-size: 80px;"></i>
    <i class="bi bi-plus-lg floating-medical" style="top: 15%; right: 15%; font-size: 60px;"></i>
    <i class="bi bi-capsule-pill floating-medical" style="bottom: 20%; left: 15%; font-size: 70px;"></i>
    <i class="bi bi-hospital floating-medical" style="bottom: 25%; right: 10%; font-size: 90px;"></i>

    <!-- Navbar -->
    <nav class="navbar navbar-glass animate__animated animate__fadeInDown">
        <div class="container d-flex justify-content-between align-items-center">
            <a class="navbar-brand d-flex align-items-center gap-2" href="#">
                <img src="<?= BASE_URL ?>/public/images/logo.png" alt="Logo" class="brand-logo">
                <span class="brand-title">SIMPUS SEKBAN</span>
            </a>
            <div class="d-flex align-items-center gap-2 header-badge">
                <i class="bi bi-shield-fill-check" style="font-size: 1.3rem; color: #10b981;"></i>
                <span class="badge-text">Pelayanan Kesehatan Digital Terpadu</span>
            </div>
        </div>
    </nav>

    <!-- Hero -->
    <section class="hero-section container">
        <div class="animate__animated animate__fadeInUp">
            <div class="badge-welcome">
                <i class="bi bi-lightning-charge-fill"></i> Smart Puskesmas System
            </div>
            <h1 class="hero-title">
                Sistem Informasi <span>Puskesmas</span> Sekban Digital
            </h1>
            <p class="hero-desc">
                Solusi manajemen kesehatan modern yang dirancang untuk efisiensi, transparansi, 
                dan pelayanan pasien yang lebih baik. Dipersembahkan oleh Tim Pengembang Kelompok 1.
            </p>
                <a href="<?= BASE_URL ?>/login.php" class="btn btn-login-main">
                    Eksplorasi Sistem Sekarang <i class="bi bi-rocket-takeoff-fill"></i>
                </a>
            </div>

            <!-- Removed Powering by Modern Technology section -->
        </div>
    </section>

    <!-- Developer 3D Carousel (PRIORITY FOR DEMO) -->
    <!-- Carousel Section with Modern Standard Carousel -->
    <section class="dev-container">
        <div class="container">
            <h2 class="text-center mb-5 fw-900 text-slate-800" style="letter-spacing: -1px;">Tim Pengembang</h2>
            
            <div class="row justify-content-center g-4">
                
                <!-- Card 1: Gilang -->
                <div class="col-lg-4 col-md-6 d-flex align-items-stretch">
                    <div class="carousel-card w-100">
                        <div class="dev-img-wrapper">
                            <div class="dev-img-ring"></div>
                            <img src="<?= BASE_URL ?>/public/images/developers/gilang.jpeg?v=<?= time() ?>" alt="Gilang" class="dev-img">
                        </div>
                        <h3 class="dev-name">Gilang Arsy Zulkarnain</h3>
                        <div class="dev-role">Project Leader & Fullstack</div>
                        <span class="dev-nim">NIM: 23412028</span>
                        <p class="dev-tugas">"Bertanggung jawab atas arsitektur sistem, backend, keamanan database, dan integrasi modul."</p>
                        <div class="dev-info">
                            <div class="info-item"><i class="bi bi-geo-alt-fill"></i> <span class="info-text">Fakfak, Papua Barat</span></div>
                            <div class="info-item"><i class="bi bi-whatsapp"></i> <span class="info-text">+62 822-4886-0618</span></div>
                        </div>
                    </div>
                </div>

                <!-- Card 2: April -->
                <div class="col-lg-4 col-md-6 d-flex align-items-stretch">
                    <div class="carousel-card w-100">
                        <div class="dev-img-wrapper">
                            <div class="dev-img-ring"></div>
                            <img src="<?= BASE_URL ?>/public/images/developers/april.jpeg?v=<?= time() ?>" alt="April" class="dev-img">
                        </div>
                        <h3 class="dev-name">Aprilia Jasmin</h3>
                        <div class="dev-role">System Analyst</div>
                        <span class="dev-nim">NIM: 23412027</span>
                        <p class="dev-tugas">"Menganalisis kebutuhan sistem, merancang alur pendaftar dan rekam medis pasien."</p>
                        <div class="dev-info">
                            <div class="info-item"><i class="bi bi-geo-alt-fill"></i> <span class="info-text">Fakfak, Papua Barat</span></div>
                            <div class="info-item"><i class="bi bi-whatsapp"></i> <span class="info-text">+62 822-4809-5431</span></div>
                        </div>
                    </div>
                </div>

                <!-- Card 3: Anisa -->
                <div class="col-lg-4 col-md-6 d-flex align-items-stretch">
                    <div class="carousel-card w-100">
                        <div class="dev-img-wrapper">
                            <div class="dev-img-ring"></div>
                            <img src="<?= BASE_URL ?>/public/images/developers/anisa.jpeg?v=<?= time() ?>" alt="Anisa" class="dev-img">
                        </div>
                        <h3 class="dev-name">Anisa Patiran</h3>
                        <div class="dev-role">Information Researcher</div>
                        <span class="dev-nim">NIM: 23412030</span>
                        <p class="dev-tugas">"Mengumpulkan data kesehatan, merancang laporan dan output informasi sistem."</p>
                        <div class="dev-info">
                            <div class="info-item"><i class="bi bi-geo-alt-fill"></i> <span class="info-text">Fakfak, Papua Barat</span></div>
                            <div class="info-item"><i class="bi bi-whatsapp"></i> <span class="info-text">+62 822-3837-7023</span></div>
                        </div>
                    </div>
                </div>

            </div>
            
        </div>
    </section>

    <!-- Divider Removed -->

    <!-- System Modules Section -->
    <!-- System Modules Section Removed -->

    <!-- Footer -->
    <footer class="py-5 text-center border-top bg-white mt-5">
        <div class="container">
            <p class="text-slate-400 small fw-600 mb-0">
                &copy; 2026 TIM PENGEMBANG KELOMPOK 1. POLITEKNIK NEGERI FAKFAK - D3 MANAJEMEN INFORMATIKA.
            </p>
        </div>
    </footer>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize Bootstrap Carousel if needed additionally, 
        // though data-bs-ride="carousel" handles most of it automatically.
    });
    </script>
</body>
</html>
