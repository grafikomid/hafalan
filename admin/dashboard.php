<?php
// hafalan/admin/dashboard.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Set dan pastikan nama_lengkap ada
if (!isset($_SESSION['nama_lengkap']) || empty($_SESSION['nama_lengkap'])) {
    require_once '../config/database.php';
    $database = new Database();
    $db = $database->getConnection();
    
    try {
        $query = "SELECT nama_lengkap FROM users WHERE id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->execute([':user_id' => $_SESSION['user_id']]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result && !empty($result['nama_lengkap'])) {
            $_SESSION['nama_lengkap'] = $result['nama_lengkap'];
        } else {
            $_SESSION['nama_lengkap'] = $_SESSION['username'] ?? 'Administrator';
        }
    } catch (Exception $e) {
        $_SESSION['nama_lengkap'] = $_SESSION['username'] ?? 'Administrator';
    }
}

// Include konfigurasi database
require_once '../config/database.php';

// Set judul halaman
$page_title = "Dashboard";

// Inisialisasi database
$database = new Database();
$db = $database->getConnection();

if (!$db) {
    die("Koneksi database gagal");
}

// Data statistik
$stats = [
    'total_santri' => 0,
    'total_ustadz' => 0,
    'total_setoran' => 0,
    'rata_nilai' => '0.0',
    'hafalan_baru' => 0,
    'total_juz' => 0
];

$setoran_terbaru = [];
$monthly_data = [];
$error = '';

// Distribusi Nilai
$score_distribution = [
    'sangat_baik' => 0,  // 90-100
    'baik' => 0,         // 75-89
    'cukup' => 0,        // 60-74
    'perbaikan' => 0     // <60
];

try {
    // Total Santri aktif
    $query = "SELECT COUNT(*) as total FROM santri WHERE status = 'aktif'";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_santri'] = $result ? $result['total'] : 0;

    // Total Ustadz aktif
    $query = "SELECT COUNT(*) as total FROM ustadz WHERE status = 'aktif'";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_ustadz'] = $result ? $result['total'] : 0;

    // Total Setoran
    $query = "SELECT COUNT(*) as total FROM setoran_hafalan";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_setoran'] = $result ? $result['total'] : 0;

    // Total Juz (akumulasi dari juz di setoran)
    $query = "SELECT SUM(juz) as total_juz FROM setoran_hafalan WHERE juz IS NOT NULL";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_juz'] = $result && $result['total_juz'] ? $result['total_juz'] : 0;

    // Rata-rata Nilai
    $query = "SELECT AVG(nilai) as rata FROM setoran_hafalan WHERE nilai IS NOT NULL";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $avg = $result ? $result['rata'] : 0;
    $stats['rata_nilai'] = $avg ? number_format($avg, 1) : '0.0';

    // Hafalan Baru Hari Ini
    $query = "SELECT COUNT(*) as total FROM setoran_hafalan WHERE DATE(tanggal_setor) = CURDATE()";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['hafalan_baru'] = $result ? $result['total'] : 0;

    // Distribusi Nilai Hafalan (REAL DATA DARI DATABASE)
    $query = "SELECT nilai FROM setoran_hafalan WHERE nilai IS NOT NULL";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $nilai_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($nilai_list as $row) {
        $nilai = floatval($row['nilai']);
        if ($nilai >= 90) {
            $score_distribution['sangat_baik']++;
        } elseif ($nilai >= 75) {
            $score_distribution['baik']++;
        } elseif ($nilai >= 60) {
            $score_distribution['cukup']++;
        } else {
            $score_distribution['perbaikan']++;
        }
    }
    
    // Hitung total nilai yang dinilai
    $total_nilai_tercatat = array_sum($score_distribution);
    if ($total_nilai_tercatat == 0) {
        // Default data jika belum ada nilai
        $score_distribution = [
            'sangat_baik' => 0,
            'baik' => 0,
            'cukup' => 0,
            'perbaikan' => 0
        ];
    }

    // Setoran terbaru
    $query = "SELECT sh.*, s.nama_lengkap as santri_nama, u.nama_lengkap as ustadz_nama 
              FROM setoran_hafalan sh 
              LEFT JOIN santri s ON sh.santri_id = s.id 
              LEFT JOIN ustadz u ON sh.ustadz_id = u.id 
              ORDER BY sh.tanggal_setor DESC, sh.created_at DESC 
              LIMIT 10";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $setoran_terbaru = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Data untuk chart bulanan (tahun ini)
    $current_year = date('Y');
    $query = "SELECT MONTH(tanggal_setor) as bulan, COUNT(*) as total 
              FROM setoran_hafalan 
              WHERE YEAR(tanggal_setor) = :tahun 
              GROUP BY MONTH(tanggal_setor) 
              ORDER BY bulan";
    $stmt = $db->prepare($query);
    $stmt->execute([':tahun' => $current_year]);
    $monthly_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $error = "Error mengambil data: " . $e->getMessage();
    error_log($error);
}

// Format data untuk chart
$chart_labels = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$chart_data = array_fill(0, 12, 0);

if (!empty($monthly_data)) {
    foreach ($monthly_data as $data) {
        $month_index = intval($data['bulan']) - 1;
        if ($month_index >= 0 && $month_index < 12) {
            $chart_data[$month_index] = intval($data['total']);
        }
    }
}

// Waktu salam
$hour = date('H');
if ($hour < 11) $greeting = 'Selamat Pagi';
elseif ($hour < 15) $greeting = 'Selamat Siang';
elseif ($hour < 19) $greeting = 'Selamat Sore';
else $greeting = 'Selamat Malam';

// Format tanggal Indonesia
$hari_indonesia = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$bulan_indonesia = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];

$hari = $hari_indonesia[date('l')] ?? date('l');
$bulan = $bulan_indonesia[date('F')] ?? date('F');
$tanggal_lengkap = $hari . ', ' . date('d') . ' ' . $bulan . ' ' . date('Y');

$nama_admin = isset($_SESSION['nama_lengkap']) ? htmlspecialchars($_SESSION['nama_lengkap']) : 'Administrator';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Dashboard - <?php echo htmlspecialchars($nama_admin); ?></title>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        :root {
            --primary: #4361ee;
            --primary-dark: #3a56d4;
            --secondary: #7209b7;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #e63946;
            --info: #06b6d4;
            --dark: #1e293b;
            --gray: #64748b;
            --light-gray: #e2e8f0;
            --border-radius: 12px;
            --border-radius-sm: 8px;
            --shadow: 0 1px 3px rgba(0,0,0,0.08);
            --shadow-md: 0 2px 6px rgba(0,0,0,0.1);
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f1f5f9;
            color: var(--dark);
            font-size: 14px;
            line-height: 1.5;
        }
        
        /* Layout */
        .dashboard-wrapper {
            display: flex;
            min-height: 100vh;
        }
        
        /* Sidebar */
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: white;
            position: fixed;
            height: 100vh;
            z-index: 1000;
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 24px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-header .logo {
            font-size: 40px;
            margin-bottom: 10px;
        }
        
        .sidebar-header h5 {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 4px;
        }
        
        .sidebar-header small {
            font-size: 12px;
            opacity: 0.7;
        }
        
        .sidebar-nav {
            padding: 16px 12px;
        }
        
        .nav-item {
            margin-bottom: 4px;
        }
        
        .nav-link {
            display: flex;
            align-items: center;
            padding: 10px 12px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            border-radius: 8px;
            gap: 10px;
            font-size: 14px;
        }
        
        .nav-link:hover {
            background: rgba(255,255,255,0.1);
            color: white;
        }
        
        .nav-link.active {
            background: var(--primary);
            color: white;
        }
        
        .nav-icon {
            width: 20px;
            text-align: center;
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 20px;
            min-height: 100vh;
        }
        
        /* Header */
        .dashboard-header {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        
        .header-title h1 {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        
        .header-title p {
            font-size: 13px;
            color: var(--gray);
        }
        
        .header-actions {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .date-badge {
            background: #f1f5f9;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 14px;
        }
        
        .logout-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: rgba(230,57,70,0.1);
            color: var(--danger);
            border: 1px solid rgba(230,57,70,0.2);
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            font-size: 13px;
        }
        
        .logout-btn:hover {
            background: rgba(230,57,70,0.2);
        }
        
        /* Alert */
        .alert {
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 20px;
            background: rgba(230,57,70,0.1);
            border-left: 3px solid var(--danger);
            color: var(--danger);
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        
        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-md);
        }
        
        .stat-content {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        
        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(67,97,238,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: var(--primary);
        }
        
        .stat-icon.success { background: rgba(16,185,129,0.1); color: var(--success); }
        .stat-icon.warning { background: rgba(245,158,11,0.1); color: var(--warning); }
        .stat-icon.info { background: rgba(6,182,212,0.1); color: var(--info); }
        .stat-icon.danger { background: rgba(230,57,70,0.1); color: var(--danger); }
        
        .stat-numbers h3 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 4px;
        }
        
        .stat-numbers p {
            font-size: 13px;
            color: var(--gray);
        }
        
        /* Charts */
        .charts-section {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .chart-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: var(--shadow);
        }
        
        .chart-title {
            font-size: 16px;
            font-weight: 600;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .chart-container {
            height: 280px;
            position: relative;
        }
        
        /* Table */
        .table-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow-x: auto;
        }
        
        .table-header {
            padding: 16px 20px;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .table-header h5 {
            font-size: 16px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
        }
        
        th {
            text-align: left;
            padding: 14px 16px;
            background: #f8fafc;
            font-weight: 600;
            color: var(--dark);
            border-bottom: 1px solid var(--light-gray);
        }
        
        td {
            padding: 12px 16px;
            border-bottom: 1px solid var(--light-gray);
            vertical-align: middle;
        }
        
        tr:last-child td {
            border-bottom: none;
        }
        
        tr:hover {
            background: #f8fafc;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); }
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); }
        
        .avatar-sm {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 12px;
            font-weight: 600;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: var(--gray);
        }
        
        .empty-state i {
            font-size: 48px;
            margin-bottom: 12px;
            opacity: 0.5;
        }
        
        /* Mobile Menu Toggle */
        .mobile-menu-toggle {
            position: fixed;
            top: 16px;
            left: 16px;
            z-index: 1100;
            width: 40px;
            height: 40px;
            border-radius: 8px;
            background: var(--primary);
            color: white;
            border: none;
            cursor: pointer;
            display: none;
            font-size: 18px;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .mobile-menu-toggle {
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
            .sidebar {
                transform: translateX(-100%);
                transition: transform 0.3s ease;
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                padding: 70px 16px 16px;
            }
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 12px;
            }
            
            .charts-section {
                grid-template-columns: 1fr;
            }
            
            .dashboard-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .header-actions {
                width: 100%;
                justify-content: space-between;
            }
            
            .stat-numbers h3 {
                font-size: 22px;
            }
            
            .stat-icon {
                width: 40px;
                height: 40px;
                font-size: 18px;
            }
            
            th, td {
                padding: 10px 12px;
            }
        }
        
        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .main-content {
                padding: 70px 12px 12px;
            }
            
            .header-actions {
                flex-direction: column;
                align-items: stretch;
            }
            
            .user-info {
                justify-content: space-between;
            }
        }
        
        /* Scrollbar */
        .sidebar::-webkit-scrollbar {
            width: 4px;
        }
        
        .sidebar::-webkit-scrollbar-track {
            background: rgba(255,255,255,0.1);
        }
        
        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255,255,255,0.3);
            border-radius: 4px;
        }
        
        .table-card::-webkit-scrollbar {
            height: 6px;
        }
        
        .table-card::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        
        .table-card::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 3px;
        }
    </style>
</head>
<body>
    <button class="mobile-menu-toggle" onclick="toggleSidebar()">
        <i class="fas fa-bars"></i>
    </button>

    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <aside class="sidebar" id="mainSidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-book-quran"></i>
                </div>
                <h5>Sistem Hafalan Quran</h5>
                <small>Administrator</small>
            </div>
            
            <nav class="sidebar-nav">
                <div class="nav-item">
                    <a href="dashboard.php" class="nav-link active">
                        <i class="fas fa-tachometer-alt nav-icon"></i>
                        Dashboard
                    </a>
                </div>
                <div class="nav-item">
                    <a href="santri.php" class="nav-link">
                        <i class="fas fa-users nav-icon"></i>
                        Data Santri
                    </a>
                </div>
                <div class="nav-item">
                    <a href="ustadz.php" class="nav-link">
                        <i class="fas fa-user-tie nav-icon"></i>
                        Data Ustadz
                    </a>
                </div>
                <div class="nav-item">
                    <a href="setoran.php" class="nav-link">
                        <i class="fas fa-book-quran nav-icon"></i>
                        Setoran Hafalan
                    </a>
                </div>
                <div class="nav-item">
                    <a href="target.php" class="nav-link">
                        <i class="fas fa-bullseye nav-icon"></i>
                        Target Hafalan
                    </a>
                </div>
                <div class="nav-item">
                    <a href="laporan.php" class="nav-link">
                        <i class="fas fa-chart-bar nav-icon"></i>
                        Laporan
                    </a>
                </div>
                <div class="nav-item">
                    <a href="pengaturan.php" class="nav-link">
                        <i class="fas fa-cog nav-icon"></i>
                        Pengaturan
                    </a>
                </div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo $nama_admin; ?></h1>
                    <p>Dashboard Administrator • Selamat bekerja</p>
                </div>
                <div class="header-actions">
                    <div class="date-badge">
                        <i class="fas fa-calendar-alt"></i>
                        <span><?php echo $tanggal_lengkap; ?></span>
                    </div>
                    <div class="user-info">
                        <div class="user-avatar">
                            <?php echo strtoupper(substr($nama_admin, 0, 2)); ?>
                        </div>
                        <a href="../auth/logout.php" class="logout-btn" onclick="return confirm('Yakin ingin keluar?')">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </div>
                </div>
            </div>

            <?php if ($error): ?>
                <div class="alert">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon"><i class="fas fa-users"></i></div>
                        <div class="stat-numbers">
                            <h3><?php echo number_format($stats['total_santri']); ?></h3>
                            <p>Santri Aktif</p>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon success"><i class="fas fa-user-tie"></i></div>
                        <div class="stat-numbers">
                            <h3><?php echo number_format($stats['total_ustadz']); ?></h3>
                            <p>Ustadz Aktif</p>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon warning"><i class="fas fa-book"></i></div>
                        <div class="stat-numbers">
                            <h3><?php echo number_format($stats['total_setoran']); ?></h3>
                            <p>Total Setoran</p>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon info"><i class="fas fa-star"></i></div>
                        <div class="stat-numbers">
                            <h3><?php echo $stats['rata_nilai']; ?></h3>
                            <p>Rata-rata Nilai</p>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon success"><i class="fas fa-chart-line"></i></div>
                        <div class="stat-numbers">
                            <h3><?php echo number_format($stats['hafalan_baru']); ?></h3>
                            <p>Setoran Hari Ini</p>
                        </div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-icon info"><i class="fas fa-layer-group"></i></div>
                        <div class="stat-numbers">
                            <h3><?php echo number_format($stats['total_juz']); ?></h3>
                            <p>Total Juz Hafalan</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Charts -->
            <div class="charts-section">
                <div class="chart-card">
                    <div class="chart-title">
                        <i class="fas fa-chart-line" style="color: var(--primary);"></i>
                        Statistik Setoran per Bulan
                    </div>
                    <div class="chart-container">
                        <canvas id="monthlyChart"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <div class="chart-title">
                        <i class="fas fa-chart-pie" style="color: var(--success);"></i>
                        Distribusi Nilai Hafalan
                        <span style="font-size: 11px; color: var(--gray); font-weight: normal;">
                            (Total: <?php echo array_sum($score_distribution); ?> nilai)
                        </span>
                    </div>
                    <div class="chart-container">
                        <canvas id="scoreChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Recent Setoran -->
            <div class="table-card">
                <div class="table-header">
                    <h5>
                        <i class="fas fa-history"></i>
                        Setoran Hafalan Terbaru
                    </h5>
                </div>
                <div style="overflow-x: auto;">
                    <table>
                        <thead>
                            <tr>
                                <th>Santri</th>
                                <th>Surat</th>
                                <th>Ayat</th>
                                <th>Nilai</th>
                                <th>Ustadz</th>
                                <th>Tanggal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(!empty($setoran_terbaru)): ?>
                                <?php foreach($setoran_terbaru as $setoran): ?>
                                    <tr>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                <div class="avatar-sm">
                                                    <?php 
                                                    $nama = $setoran['santri_nama'] ?? '?';
                                                    echo strtoupper(substr($nama, 0, 1)); 
                                                    ?>
                                                </div>
                                                <span><?php echo htmlspecialchars($nama); ?></span>
                                            </div>
                                        </td>
                                        <td><strong><?php echo htmlspecialchars($setoran['surat'] ?? '-'); ?></strong></td>
                                        <td><?php echo ($setoran['ayat_awal'] ?? '-') . ' - ' . ($setoran['ayat_akhir'] ?? '-'); ?></td>
                                        <td>
                                            <?php if(isset($setoran['nilai']) && $setoran['nilai'] > 0): 
                                                $nilai = floatval($setoran['nilai']);
                                                $badge = ($nilai >= 90) ? 'badge-success' : (($nilai >= 75) ? 'badge-warning' : 'badge-danger');
                                            ?>
                                                <span class="badge <?php echo $badge; ?>">
                                                    <?php echo number_format($nilai, 1); ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge badge-info">Belum dinilai</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($setoran['ustadz_nama'] ?? '-'); ?></td>
                                        <td>
                                            <?php 
                                            if (isset($setoran['tanggal_setor'])) {
                                                echo date('d/m/Y', strtotime($setoran['tanggal_setor']));
                                            } else {
                                                echo '-';
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="empty-state">
                                        <i class="fas fa-inbox"></i>
                                        <p>Belum ada data setoran hafalan</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>

    <script>
        // Toggle sidebar
        function toggleSidebar() {
            const sidebar = document.getElementById('mainSidebar');
            sidebar.classList.toggle('active');
        }
        
        // Close sidebar when clicking outside
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('mainSidebar');
            const toggle = document.querySelector('.mobile-menu-toggle');
            
            if (window.innerWidth < 992 && sidebar && sidebar.classList.contains('active')) {
                if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
        
        // Monthly Chart (Line Chart)
        const monthlyCtx = document.getElementById('monthlyChart');
        if (monthlyCtx) {
            new Chart(monthlyCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode($chart_labels); ?>,
                    datasets: [{
                        label: 'Jumlah Setoran',
                        data: <?php echo json_encode($chart_data); ?>,
                        borderColor: '#4361ee',
                        backgroundColor: 'rgba(67, 97, 238, 0.05)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.3,
                        pointBackgroundColor: '#4361ee',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return 'Setoran: ' + context.raw + ' kali';
                                }
                            }
                        }
                    },
                    scales: {
                        y: { 
                            beginAtZero: true, 
                            grid: { color: '#e2e8f0' },
                            title: { display: true, text: 'Jumlah Setoran', font: { size: 11 } }
                        },
                        x: { 
                            grid: { display: false },
                            title: { display: true, text: 'Bulan', font: { size: 11 } }
                        }
                    }
                }
            });
        }
        
        // Score Distribution Chart (Doughnut Chart)
        const scoreCtx = document.getElementById('scoreChart');
        if (scoreCtx) {
            const scoreData = <?php echo json_encode(array_values($score_distribution)); ?>;
            const hasData = scoreData.some(v => v > 0);
            
            if (hasData) {
                new Chart(scoreCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['Sangat Baik (90-100)', 'Baik (75-89)', 'Cukup (60-74)', 'Perbaikan (<60)'],
                        datasets: [{
                            data: scoreData,
                            backgroundColor: ['#10b981', '#4361ee', '#f59e0b', '#e63946'],
                            borderWidth: 0,
                            hoverOffset: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '60%',
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { 
                                    font: { size: 10 }, 
                                    boxWidth: 10, 
                                    boxHeight: 10,
                                    usePointStyle: true
                                }
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        const label = context.label || '';
                                        const value = context.raw || 0;
                                        const total = context.dataset.data.reduce((a, b) => a + b, 0);
                                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                                        return `${label}: ${value} (${percentage}%)`;
                                    }
                                }
                            }
                        }
                    }
                });
            } else {
                // Tampilkan pesan jika belum ada data
                scoreCtx.getContext('2d').fillStyle = '#e2e8f0';
                scoreCtx.getContext('2d').fillRect(0, 0, scoreCtx.width, scoreCtx.height);
                scoreCtx.getContext('2d').fillStyle = '#64748b';
                scoreCtx.getContext('2d').font = '12px Inter';
                scoreCtx.getContext('2d').textAlign = 'center';
                scoreCtx.getContext('2d').fillText('Belum ada data nilai', scoreCtx.width / 2, scoreCtx.height / 2);
            }
        }
    </script>
</body>
</html>