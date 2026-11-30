<?php
// hafalan/index.php
session_start();

// Load database configuration
require_once 'config/database.php';

// Initialize database
$database = new Database();
$db = $database->getConnection();

// Ambil data pengaturan dari database
$pengaturan = [];
if ($db) {
    try {
        $query = "SELECT * FROM pengaturan LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $pengaturan = [];
    }
}

if (empty($pengaturan)) {
    // Jika error atau database belum connect, gunakan default
    $pengaturan = [
        'nama_madrasah' => 'Madrasah Al-Quran',
        'alamat' => 'Jl. Pendidikan No. 123, Kota Madani',
        'telepon' => '(021) 1234-5678',
        'email' => 'info@madrasahquran.id',
        'website' => 'www.madrasahquran.id',
        'logo' => '',
        'deskripsi' => 'Madrasah Tahfidz Al-Quran terbaik dengan sistem pembelajaran modern dan berbasis teknologi.',
        'tahun_ajaran' => date('Y') . '/' . (date('Y') + 1)
    ];
}

// Tentukan logo path
$logo_path = '';
if (!empty($pengaturan['logo'])) {
    // Cek beberapa kemungkinan path
    $possible_paths = [
        $pengaturan['logo'],
        '../' . $pengaturan['logo'],
        'uploads/logo/' . basename($pengaturan['logo']),
        '../admin/' . $pengaturan['logo'],
        'admin/' . $pengaturan['logo'],
        '../uploads/logo/' . basename($pengaturan['logo'])
    ];
    
    foreach ($possible_paths as $path) {
        if (file_exists($path)) {
            $logo_path = $path;
            break;
        }
    }
}

// Ambil data statistik dari database
$stats = [
    'total_santri' => 0,
    'total_ustadz' => 0,
    'total_setoran' => 0,
    'total_juz' => 0
];

if ($db) {
    try {
        // Total Santri Aktif
        $query = "SELECT COUNT(*) as total FROM santri WHERE status = 'aktif'";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $stats['total_santri'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        
        // Total Ustadz Aktif
        $query = "SELECT COUNT(*) as total FROM ustadz WHERE status = 'aktif'";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $stats['total_ustadz'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        
        // Total Setoran
        $query = "SELECT COUNT(*) as total FROM setoran_hafalan";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $stats['total_setoran'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
        
        // Total Juz
        $query = "SELECT SUM(juz) as total_juz FROM setoran_hafalan WHERE juz IS NOT NULL";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $stats['total_juz'] = $stmt->fetch(PDO::FETCH_ASSOC)['total_juz'] ?? 0;
        
    } catch (Exception $e) {
        // Gunakan default jika error
        $stats = [
            'total_santri' => 0,
            'total_ustadz' => 0,
            'total_setoran' => 0,
            'total_juz' => 0
        ];
    }
}

// Jika sudah login, redirect ke halaman sesuai role
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            header('Location: admin/dashboard.php');
            break;
        case 'pengampu':
            header('Location: pengampu/dashboard.php');
            break;
        case 'wali_murid':
            header('Location: wali_murid/dashboard.php');
            break;
        default:
            header('Location: auth/login.php');
    }
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <meta name="description" content="Sistem Informasi Hafalan Al-Quran Digital - Platform terintegrasi untuk memantau, menilai, dan melacak perkembangan hafalan Al-Quran santri">
    <meta name="keywords" content="hafalan quran, sistem hafalan, tahfidz, madrasah digital, quran">
    <meta name="author" content="Viralytics_Shop">
    <meta name="theme-color" content="#0f172a">
    
    <title><?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Sistem Hafalan Quran'); ?> - Sistem Hafalan Quran Digital</title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📖</text></svg>">
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        :root {
            --primary: #10b981;
            --primary-dark: #059669;
            --primary-light: #34d399;
            --secondary: #6366f1;
            --secondary-light: #818cf8;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #e63946;
            --dark: #0f172a;
            --dark-light: #1e293b;
            --gray: #64748b;
            --gray-light: #94a3b8;
            --light: #f8fafc;
            --white: #ffffff;
            --border-radius: 16px;
            --border-radius-sm: 10px;
            --shadow-sm: 0 1px 2px rgba(0,0,0,0.05);
            --shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0,0,0,0.1);
            --transition: all 0.3s ease;
        }
        
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: var(--light);
            color: var(--dark);
            overflow-x: hidden;
            scroll-behavior: smooth;
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: var(--light); }
        ::-webkit-scrollbar-thumb { background: var(--primary); border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: var(--primary-dark); }
        
        /* Navigation */
        .navbar {
            background: rgba(255,255,255,0.98);
            backdrop-filter: blur(10px);
            box-shadow: var(--shadow-sm);
            padding: 1rem 5%;
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1000;
            transition: var(--transition);
        }
        
        .navbar.scrolled {
            padding: 0.75rem 5%;
            box-shadow: var(--shadow);
        }
        
        .navbar .container {
            max-width: 1280px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }
        
        .logo-icon {
            width: 45px;
            height: 45px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .logo-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 10px;
        }
        
        .logo-icon i {
            font-size: 2rem;
            color: var(--primary);
        }
        
        .logo-text {
            font-size: 1.3rem;
            font-weight: 800;
            color: var(--dark);
        }
        
        .logo-tagline {
            font-size: 0.7rem;
            color: var(--gray);
            margin-top: -4px;
        }
        
        /* Desktop Menu */
        .nav-menu {
            display: flex;
            align-items: center;
            gap: 2rem;
        }
        
        .nav-link {
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            transition: var(--transition);
            position: relative;
        }
        
        .nav-link:hover { color: var(--primary); }
        .nav-link::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 0;
            width: 0;
            height: 2px;
            background: var(--primary);
            transition: var(--transition);
        }
        .nav-link:hover::after { width: 100%; }
        
        .btn-login {
            background: var(--primary);
            color: white;
            padding: 0.6rem 1.5rem;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
            box-shadow: var(--shadow-sm);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-login:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: var(--shadow);
            color: white;
        }
        
        /* Mobile Menu */
        .mobile-menu-btn {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: var(--dark);
            cursor: pointer;
        }
        
        .mobile-menu {
            position: fixed;
            top: 0;
            right: -100%;
            width: 80%;
            max-width: 320px;
            height: 100vh;
            background: white;
            box-shadow: var(--shadow-xl);
            z-index: 1001;
            padding: 2rem;
            transition: 0.3s ease;
            display: flex;
            flex-direction: column;
            gap: 1.5rem;
        }
        
        .mobile-menu.active { right: 0; }
        
        .mobile-menu-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .mobile-menu-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
        }
        
        .mobile-nav-link {
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            padding: 0.75rem 0;
            display: block;
            border-bottom: 1px solid #e2e8f0;
        }
        
        .mobile-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            display: none;
        }
        
        .mobile-overlay.active { display: block; }
        
        /* Hero Section */
        .hero {
            min-height: 100vh;
            display: flex;
            align-items: center;
            padding: 120px 5% 80px;
            background: linear-gradient(135deg, #f0fdf4 0%, #ecfdf5 100%);
            position: relative;
            overflow: hidden;
        }
        
        .hero .container {
            max-width: 1280px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            align-items: center;
            position: relative;
            z-index: 1;
        }
        
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(16,185,129,0.1);
            color: var(--primary);
            padding: 0.5rem 1rem;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            border: 1px solid rgba(16,185,129,0.2);
        }
        
        .hero-badge i { font-size: 0.8rem; }
        
        .hero h1 {
            font-size: 3rem;
            font-weight: 800;
            line-height: 1.2;
            margin-bottom: 1.5rem;
            color: var(--dark);
        }
        
        .hero h1 span {
            color: var(--primary);
        }
        
        .hero p {
            font-size: 1.1rem;
            color: var(--gray);
            margin-bottom: 2rem;
            line-height: 1.6;
        }
        
        .hero-buttons {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
            padding: 0.9rem 2rem;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: var(--shadow);
            border: none;
        }
        
        .btn-primary:hover { background: var(--primary-dark); transform: translateY(-3px); box-shadow: var(--shadow-lg); color: white; }
        
        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
            padding: 0.9rem 2rem;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-outline:hover { background: var(--primary); color: white; transform: translateY(-3px); }
        
        .hero-stats {
            display: flex;
            gap: 2rem;
            margin-top: 2.5rem;
            padding-top: 2rem;
            border-top: 1px solid rgba(0,0,0,0.05);
        }
        
        .hero-stat h4 { font-size: 1.5rem; font-weight: 700; color: var(--primary); }
        .hero-stat p { font-size: 0.8rem; color: var(--gray); margin: 0; }
        
        .hero-image {
            position: relative;
            text-align: center;
            background: white;
            border-radius: 30px;
            padding: 2rem;
            box-shadow: var(--shadow-xl);
        }
        
        .hero-img-logo {
            width: 150px;
            height: 150px;
            margin: 0 auto 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f0fdf4;
            border-radius: 50%;
        }
        
        .hero-img-logo img {
            max-width: 100px;
            max-height: 100px;
            object-fit: contain;
        }
        
        .hero-img-logo i {
            font-size: 60px;
            color: var(--primary);
        }
        
        .hero-image h3 {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
            color: var(--dark);
        }
        
        .hero-image p {
            font-size: 0.85rem;
            color: var(--gray);
            margin-bottom: 0.3rem;
        }
        
        /* Stats Section */
        .stats-section {
            padding: 5rem 5%;
            background: white;
        }
        
        .stats-grid {
            max-width: 1280px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 2rem;
        }
        
        .stat-item {
            text-align: center;
            padding: 2rem;
            background: var(--light);
            border-radius: 20px;
            transition: var(--transition);
        }
        
        .stat-item:hover { transform: translateY(-5px); box-shadow: var(--shadow); }
        
        .stat-icon {
            width: 70px;
            height: 70px;
            background: rgba(16,185,129,0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 1.8rem;
            color: var(--primary);
        }
        
        .stat-number { font-size: 2.2rem; font-weight: 800; color: var(--dark); }
        .stat-label { color: var(--gray); font-size: 0.9rem; margin-top: 0.5rem; }
        
        /* About Section */
        .about-section {
            padding: 5rem 5%;
            background: linear-gradient(135deg, #f8fafc, #f1f5f9);
        }
        
        .about-grid {
            max-width: 1280px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            align-items: center;
        }
        
        .about-content h2 {
            font-size: 2.2rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }
        
        .about-content h2 span { color: var(--primary); }
        
        .about-meta {
            display: flex;
            flex-direction: column;
            gap: 0.8rem;
            margin: 1.5rem 0;
        }
        
        .meta-item {
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--gray);
        }
        
        .meta-item i { width: 24px; color: var(--primary); font-size: 1.1rem; }
        
        .about-logo {
            background: white;
            padding: 2rem;
            border-radius: 30px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .about-logo img { max-width: 180px; margin-bottom: 1rem; }
        .about-logo i { font-size: 80px; color: var(--primary); margin-bottom: 1rem; }
        
        /* Features Section */
        .features-section {
            padding: 5rem 5%;
            background: white;
        }
        
        .section-header {
            text-align: center;
            max-width: 700px;
            margin: 0 auto 3rem;
        }
        
        .section-header h2 {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }
        
        .section-header p { color: var(--gray); }
        
        .features-grid {
            max-width: 1280px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
        }
        
        .feature-card {
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow);
            transition: var(--transition);
            border: 1px solid rgba(0,0,0,0.05);
        }
        
        .feature-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-lg); }
        
        .feature-icon {
            width: 60px;
            height: 60px;
            background: rgba(16,185,129,0.1);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: var(--primary);
            margin-bottom: 1.5rem;
        }
        
        .feature-card h3 { font-size: 1.2rem; margin-bottom: 0.8rem; }
        .feature-card p { color: var(--gray); line-height: 1.6; margin-bottom: 1rem; }
        
        .feature-list { list-style: none; }
        .feature-list li {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85rem;
            color: var(--gray);
            margin-bottom: 0.5rem;
        }
        .feature-list i { color: var(--success); font-size: 0.8rem; }
        
        /* Login Section */
        .login-section {
            padding: 5rem 5%;
            background: linear-gradient(135deg, var(--dark) 0%, var(--dark-light) 100%);
            color: white;
        }
        
        .login-cards {
            max-width: 1280px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2rem;
        }
        
        .login-card {
            background: rgba(255,255,255,0.05);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 2rem;
            text-align: center;
            transition: var(--transition);
            border: 1px solid rgba(255,255,255,0.1);
        }
        
        .login-card:hover { transform: translateY(-5px); background: rgba(255,255,255,0.1); }
        
        .login-icon {
            width: 80px;
            height: 80px;
            margin: 0 auto 1.5rem;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
        }
        
        .login-card.admin .login-icon { background: rgba(16,185,129,0.2); color: #10b981; }
        .login-card.ustadz .login-icon { background: rgba(99,102,241,0.2); color: #818cf8; }
        .login-card.wali .login-icon { background: rgba(245,158,11,0.2); color: #fbbf24; }
        
        .login-card h3 { font-size: 1.3rem; margin-bottom: 0.5rem; }
        .login-card p { color: rgba(255,255,255,0.7); font-size: 0.85rem; margin-bottom: 1.5rem; }
        
        .btn-login-card {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            background: white;
            color: var(--dark);
            padding: 0.7rem 1.5rem;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 600;
            transition: var(--transition);
            width: 100%;
        }
        
        .btn-login-card:hover { transform: translateY(-2px); box-shadow: var(--shadow); }
        
        /* Footer */
        .footer {
            background: var(--dark);
            color: white;
            padding: 4rem 5% 2rem;
        }
        
        .footer-grid {
            max-width: 1280px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 2rem;
        }
        
        .footer-col h4 { font-size: 1.1rem; margin-bottom: 1rem; position: relative; display: inline-block; }
        .footer-col h4::after {
            content: '';
            position: absolute;
            bottom: -5px;
            left: 0;
            width: 40px;
            height: 2px;
            background: var(--primary);
        }
        
        .footer-col p { color: rgba(255,255,255,0.7); font-size: 0.85rem; line-height: 1.6; }
        .footer-links { list-style: none; }
        .footer-links li { margin-bottom: 0.7rem; }
        .footer-links a {
            color: rgba(255,255,255,0.7);
            text-decoration: none;
            font-size: 0.85rem;
            transition: var(--transition);
        }
        .footer-links a:hover { color: white; padding-left: 5px; }
        
        .social-links { display: flex; gap: 1rem; margin-top: 1rem; }
        .social-links a {
            width: 36px;
            height: 36px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: var(--transition);
            color: white;
            text-decoration: none;
        }
        .social-links a:hover { background: var(--primary); transform: translateY(-3px); }
        
        .footer-bottom {
            text-align: center;
            padding-top: 2rem;
            margin-top: 2rem;
            border-top: 1px solid rgba(255,255,255,0.1);
            font-size: 0.8rem;
            color: rgba(255,255,255,0.5);
        }
        
        .footer-bottom a { color: var(--primary); text-decoration: none; }
        .footer-bottom a:hover { text-decoration: underline; }
        
        /* Responsive */
        @media (max-width: 1024px) {
            .hero h1 { font-size: 2.5rem; }
            .stats-grid, .features-grid, .login-cards { grid-template-columns: repeat(2, 1fr); }
            .footer-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 768px) {
            .nav-menu { display: none; }
            .mobile-menu-btn { display: block; }
            .hero .container { grid-template-columns: 1fr; text-align: center; gap: 2rem; }
            .hero-buttons { justify-content: center; }
            .hero-stats { justify-content: center; }
            .about-grid { grid-template-columns: 1fr; text-align: center; }
            .about-meta .meta-item { justify-content: center; }
            .stats-grid, .features-grid, .login-cards { grid-template-columns: 1fr; }
            .footer-grid { grid-template-columns: 1fr; text-align: center; }
            .footer-col h4::after { left: 50%; transform: translateX(-50%); }
            .social-links { justify-content: center; }
            .hero h1 { font-size: 1.8rem; }
            .hero-image { margin-top: 2rem; }
        }
        
        @media (max-width: 480px) {
            .hero-buttons { flex-direction: column; width: 100%; }
            .btn-primary, .btn-outline { justify-content: center; }
            .stat-number { font-size: 1.8rem; }
            .hero-img-logo { width: 100px; height: 100px; }
            .hero-img-logo img { max-width: 70px; }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar" id="navbar">
        <div class="container">
            <a href="index.php" class="logo">
                <div class="logo-icon">
                    <?php if (!empty($logo_path) && file_exists($logo_path)): ?>
                        <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo">
                    <?php else: ?>
                        <i class="fas fa-book-quran"></i>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="logo-text"><?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Madrasah Quran'); ?></div>
                    <div class="logo-tagline">Hafalan Digital</div>
                </div>
            </a>
            
            <div class="nav-menu">
                <a href="#home" class="nav-link">Beranda</a>
                <a href="#about" class="nav-link">Tentang</a>
                <a href="#features" class="nav-link">Fitur</a>
                <a href="#stats" class="nav-link">Statistik</a>
                <a href="#login" class="nav-link">Login</a>
                <a href="auth/login.php" class="btn-login">
                    <i class="fas fa-sign-in-alt"></i> Masuk
                </a>
            </div>
            
            <button class="mobile-menu-btn" id="mobileMenuBtn">
                <i class="fas fa-bars"></i>
            </button>
        </div>
    </nav>
    
    <!-- Mobile Menu -->
    <div class="mobile-menu" id="mobileMenu">
        <div class="mobile-menu-header">
            <div class="logo-text">Menu</div>
            <button class="mobile-menu-close" id="mobileMenuClose">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <a href="#home" class="mobile-nav-link">Beranda</a>
        <a href="#about" class="mobile-nav-link">Tentang</a>
        <a href="#features" class="mobile-nav-link">Fitur</a>
        <a href="#stats" class="mobile-nav-link">Statistik</a>
        <a href="#login" class="mobile-nav-link">Login</a>
        <a href="auth/login.php" class="btn-login" style="justify-content: center; margin-top: 1rem;">
            <i class="fas fa-sign-in-alt"></i> Masuk
        </a>
    </div>
    <div class="mobile-overlay" id="mobileOverlay"></div>
    
    <!-- Hero Section -->
    <section id="home" class="hero">
        <div class="container">
            <div class="hero-content">
                <div class="hero-badge">
                    <i class="fas fa-star"></i> Sistem Hafalan Digital
                </div>
                <h1>Solusi Digital untuk <span>Hafalan Al-Quran</span></h1>
                <p>Platform terintegrasi untuk memantau, menilai, dan melacak perkembangan hafalan Al-Quran santri dengan sistem yang modern dan efisien.</p>
                <div class="hero-buttons">
                    <a href="#login" class="btn-primary"><i class="fas fa-play-circle"></i> Mulai Sekarang</a>
                    <a href="#features" class="btn-outline"><i class="fas fa-info-circle"></i> Pelajari Lebih</a>
                </div>
                <div class="hero-stats">
                    <div class="hero-stat"><h4><?php echo number_format($stats['total_santri']); ?></h4><p>Santri Aktif</p></div>
                    <div class="hero-stat"><h4><?php echo number_format($stats['total_ustadz']); ?></h4><p>Ustadz</p></div>
                    <div class="hero-stat"><h4><?php echo number_format($stats['total_setoran']); ?></h4><p>Setoran Hafalan</p></div>
                    <div class="hero-stat"><h4><?php echo number_format($stats['total_juz']); ?></h4><p>Juz Hafalan</p></div>
                </div>
            </div>
            <div class="hero-image">
                <div class="hero-img-logo">
                    <?php if (!empty($logo_path) && file_exists($logo_path)): ?>
                        <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo Madrasah">
                    <?php else: ?>
                        <i class="fas fa-book-quran"></i>
                    <?php endif; ?>
                </div>
                <h3><?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Madrasah Al-Quran'); ?></h3>
                <p>Sistem Hafalan Digital</p>
                <p style="font-size: 0.75rem; color: #cbd5e1;">Setoran & Target Hafalan</p>
            </div>
        </div>
    </section>
    
    <!-- Stats Section Real Data -->
    <section id="stats" class="stats-section">
        <div class="stats-grid">
            <div class="stat-item">
                <div class="stat-icon"><i class="fas fa-users"></i></div>
                <div class="stat-number"><?php echo number_format($stats['total_santri']); ?></div>
                <div class="stat-label">Santri Aktif</div>
            </div>
            <div class="stat-item">
                <div class="stat-icon"><i class="fas fa-user-tie"></i></div>
                <div class="stat-number"><?php echo number_format($stats['total_ustadz']); ?></div>
                <div class="stat-label">Ustadz & Pengajar</div>
            </div>
            <div class="stat-item">
                <div class="stat-icon"><i class="fas fa-book-quran"></i></div>
                <div class="stat-number"><?php echo number_format($stats['total_setoran']); ?></div>
                <div class="stat-label">Total Setoran</div>
            </div>
            <div class="stat-item">
                <div class="stat-icon"><i class="fas fa-layer-group"></i></div>
                <div class="stat-number"><?php echo number_format($stats['total_juz']); ?></div>
                <div class="stat-label">Juz Terhafal</div>
            </div>
        </div>
    </section>
    
    <!-- About Section -->
    <section id="about" class="about-section">
        <div class="about-grid">
            <div class="about-content">
                <h2>Tentang <span><?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Madrasah Al-Quran'); ?></span></h2>
                <p><?php echo htmlspecialchars($pengaturan['deskripsi'] ?? 'Madrasah Tahfidz Al-Quran dengan sistem pembelajaran modern berbasis teknologi.'); ?></p>
                <div class="about-meta">
                    <?php if (!empty($pengaturan['alamat'])): ?>
                    <div class="meta-item"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($pengaturan['alamat']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($pengaturan['telepon'])): ?>
                    <div class="meta-item"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($pengaturan['telepon']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($pengaturan['email'])): ?>
                    <div class="meta-item"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($pengaturan['email']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($pengaturan['website'])): ?>
                    <div class="meta-item"><i class="fas fa-globe"></i> <?php echo htmlspecialchars($pengaturan['website']); ?></div>
                    <?php endif; ?>
                </div>
                <div class="hero-stats" style="border-top: none; padding-top: 0;">
                    <div class="hero-stat"><h4><?php echo date('Y'); ?>/<?php echo date('Y')+1; ?></h4><p>Tahun Ajaran</p></div>
                    <div class="hero-stat"><h4>100%</h4><p>Berbasis Digital</p></div>
                </div>
            </div>
            <div class="about-logo">
                <?php if (!empty($logo_path) && file_exists($logo_path)): ?>
                    <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo Madrasah">
                <?php else: ?>
                    <i class="fas fa-book-quran"></i>
                <?php endif; ?>
                <h3 style="margin-top: 1rem;"><?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Madrasah Al-Quran'); ?></h3>
                <p style="color: var(--gray);">Terakreditasi A</p>
            </div>
        </div>
    </section>
    
    <!-- Features Section -->
    <section id="features" class="features-section">
        <div class="section-header">
            <h2>Fitur Unggulan Sistem</h2>
            <p>Didesain khusus untuk mendukung pembelajaran hafalan Al-Quran yang efektif</p>
        </div>
        <div class="features-grid">
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-book-quran"></i></div>
                <h3>Setoran Digital</h3>
                <p>Sistem pencatatan setoran hafalan yang terstruktur dengan penilaian detail dan akurat.</p>
                <ul class="feature-list">
                    <li><i class="fas fa-check-circle"></i> Pencatatan real-time</li>
                    <li><i class="fas fa-check-circle"></i> Sistem penilaian otomatis</li>
                    <li><i class="fas fa-check-circle"></i> Histori lengkap</li>
                </ul>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-bullseye"></i></div>
                <h3>Target Hafalan</h3>
                <p>Pengaturan target hafalan dengan monitoring progres secara real-time.</p>
                <ul class="feature-list">
                    <li><i class="fas fa-check-circle"></i> Target per santri/kelas</li>
                    <li><i class="fas fa-check-circle"></i> Monitoring real-time</li>
                    <li><i class="fas fa-check-circle"></i> Notifikasi target</li>
                </ul>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-chart-bar"></i></div>
                <h3>Analisis & Laporan</h3>
                <p>Laporan statistik dan analisis perkembangan dengan visualisasi data yang menarik.</p>
                <ul class="feature-list">
                    <li><i class="fas fa-check-circle"></i> Dashboard interaktif</li>
                    <li><i class="fas fa-check-circle"></i> Export laporan</li>
                    <li><i class="fas fa-check-circle"></i> Analisis tren</li>
                </ul>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-mobile-alt"></i></div>
                <h3>Akses Mobile</h3>
                <p>Akses sistem dari berbagai perangkat mobile dengan tampilan responsif.</p>
                <ul class="feature-list">
                    <li><i class="fas fa-check-circle"></i> Responsive design</li>
                    <li><i class="fas fa-check-circle"></i> Mudah diakses</li>
                    <li><i class="fas fa-check-circle"></i> Tampilan optimal</li>
                </ul>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-shield-alt"></i></div>
                <h3>Keamanan Data</h3>
                <p>Sistem keamanan berlapis untuk melindungi data santri dan akademik.</p>
                <ul class="feature-list">
                    <li><i class="fas fa-check-circle"></i> Enkripsi data</li>
                    <li><i class="fas fa-check-circle"></i> Backup otomatis</li>
                    <li><i class="fas fa-check-circle"></i> Audit log</li>
                </ul>
            </div>
            <div class="feature-card">
                <div class="feature-icon"><i class="fas fa-comments"></i></div>
                <h3>Komunikasi</h3>
                <p>Sistem komunikasi terintegrasi antara wali, santri, dan pengajar.</p>
                <ul class="feature-list">
                    <li><i class="fas fa-check-circle"></i> Notifikasi WA</li>
                    <li><i class="fas fa-check-circle"></i> Informasi real-time</li>
                    <li><i class="fas fa-check-circle"></i> Laporan orang tua</li>
                </ul>
            </div>
        </div>
    </section>
    
    <!-- Login Section -->
    <section id="login" class="login-section">
        <div class="section-header" style="color: white;">
            <h2>Akses Sistem</h2>
            <p style="color: rgba(255,255,255,0.7);">Pilih jenis akun sesuai peran dan akses yang dimiliki</p>
        </div>
        <div class="login-cards">
            <div class="login-card admin">
                <div class="login-icon"><i class="fas fa-user-shield"></i></div>
                <h3>Administrator</h3>
                <p>Akses penuh untuk mengelola sistem, data santri, pengajar, dan semua fitur administrasi.</p>
                <a href="auth/login.php?role=admin" class="btn-login-card"><i class="fas fa-sign-in-alt"></i> Masuk sebagai Admin</a>
            </div>
            <div class="login-card ustadz">
                <div class="login-icon"><i class="fas fa-user-tie"></i></div>
                <h3>Ustadz/Pengampu</h3>
                <p>Menerima setoran hafalan, memberikan penilaian, dan memantau perkembangan santri.</p>
                <a href="auth/login.php?role=pengampu" class="btn-login-card"><i class="fas fa-sign-in-alt"></i> Masuk sebagai Ustadz</a>
            </div>
            <div class="login-card wali">
                <div class="login-icon"><i class="fas fa-user-friends"></i></div>
                <h3>Wali Murid</h3>
                <p>Memantau perkembangan hafalan dan prestasi anak secara real-time dengan laporan detail.</p>
                <a href="auth/login.php?role=wali_murid" class="btn-login-card"><i class="fas fa-sign-in-alt"></i> Masuk sebagai Wali</a>
            </div>
        </div>
    </section>
    
    <!-- Footer -->
    <footer class="footer">
        <div class="footer-grid">
            <div class="footer-col">
                <div class="logo" style="margin-bottom: 1rem; justify-content: flex-start;">
                    <?php if (!empty($logo_path) && file_exists($logo_path)): ?>
                        <div class="logo-icon"><img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo" style="width: 40px; height: 40px;"></div>
                    <?php else: ?>
                        <div class="logo-icon"><i class="fas fa-book-quran"></i></div>
                    <?php endif; ?>
                    <div>
                        <div class="logo-text" style="color: white;"><?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Madrasah Quran'); ?></div>
                        <div style="font-size: 0.7rem; color: rgba(255,255,255,0.6);">Hafalan Digital</div>
                    </div>
                </div>
                <p>Sistem Hafalan Quran Digital - Platform terintegrasi untuk memantau dan melacak perkembangan hafalan Al-Quran.</p>
                <div class="social-links">
                    <a href="#"><i class="fab fa-facebook-f"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                    <a href="#"><i class="fab fa-youtube"></i></a>
                    <a href="#"><i class="fab fa-whatsapp"></i></a>
                </div>
            </div>
            <div class="footer-col">
                <h4>Tautan Cepat</h4>
                <ul class="footer-links">
                    <li><a href="#home">Beranda</a></li>
                    <li><a href="#about">Tentang Kami</a></li>
                    <li><a href="#features">Fitur</a></li>
                    <li><a href="#login">Login</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>Layanan</h4>
                <ul class="footer-links">
                    <li><a href="#">Setoran Hafalan</a></li>
                    <li><a href="#">Target Hafalan</a></li>
                    <li><a href="#">Laporan Hafalan</a></li>
                    <li><a href="#">Bantuan</a></li>
                </ul>
            </div>
            <div class="footer-col">
                <h4>Kontak</h4>
                <ul class="footer-links">
                    <?php if (!empty($pengaturan['alamat'])): ?>
                    <li><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($pengaturan['alamat']); ?></li>
                    <?php endif; ?>
                    <?php if (!empty($pengaturan['telepon'])): ?>
                    <li><i class="fas fa-phone"></i> <?php echo htmlspecialchars($pengaturan['telepon']); ?></li>
                    <?php endif; ?>
                    <?php if (!empty($pengaturan['email'])): ?>
                    <li><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($pengaturan['email']); ?></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($pengaturan['nama_madrasah'] ?? 'Madrasah Al-Quran'); ?>. All rights reserved.</p>
            <p style="margin-top: 0.5rem;">Developed by <a href="https://shopee.co.id/viralytics_shop" target="_blank">Viralytics_Shop</a></p>
        </div>
    </footer>
    
    <script>
        // Navbar Scroll Effect
        window.addEventListener('scroll', () => {
            const navbar = document.getElementById('navbar');
            if (window.scrollY > 50) navbar.classList.add('scrolled');
            else navbar.classList.remove('scrolled');
        });
        
        // Mobile Menu
        const mobileBtn = document.getElementById('mobileMenuBtn');
        const mobileMenu = document.getElementById('mobileMenu');
        const mobileClose = document.getElementById('mobileMenuClose');
        const mobileOverlay = document.getElementById('mobileOverlay');
        
        function openMobileMenu() {
            mobileMenu.classList.add('active');
            mobileOverlay.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeMobileMenu() {
            mobileMenu.classList.remove('active');
            mobileOverlay.classList.remove('active');
            document.body.style.overflow = '';
        }
        
        if (mobileBtn) mobileBtn.addEventListener('click', openMobileMenu);
        if (mobileClose) mobileClose.addEventListener('click', closeMobileMenu);
        if (mobileOverlay) mobileOverlay.addEventListener('click', closeMobileMenu);
        
        window.addEventListener('resize', () => {
            if (window.innerWidth > 768) closeMobileMenu();
        });
        
        // Smooth scroll for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function(e) {
                const targetId = this.getAttribute('href');
                if (targetId === '#') return;
                const target = document.querySelector(targetId);
                if (target) {
                    e.preventDefault();
                    closeMobileMenu();
                    target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            });
        });
    </script>
</body>
</html>