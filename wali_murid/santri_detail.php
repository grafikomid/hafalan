<?php
session_start();

// Cek role dan login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'wali_murid') {
    header("Location: ../auth/login.php");
    exit();
}

// Include database untuk data
require_once '../config/database.php';

try {
    $database = new Database();
    $db = $database->getConnection();
} catch (Exception $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}

// Cek parameter ID santri
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$santri_id = $_GET['id'];

// Cek apakah santri ini milik wali murid yang login
if (isset($_SESSION['nis_santri'])) {
    $query_check = "SELECT s.* FROM santri s WHERE s.id = ? AND s.nis = ?";
    $stmt_check = $db->prepare($query_check);
    $stmt_check->execute([$santri_id, $_SESSION['nis_santri']]);
    $santri = $stmt_check->fetch(PDO::FETCH_ASSOC);
} else {
    $query_check = "SELECT s.*, u.username as telepon_wali_user 
                    FROM santri s 
                    JOIN users u ON s.telepon_wali = u.username 
                    WHERE s.id = ? AND u.id = ?";
    $stmt_check = $db->prepare($query_check);
    $stmt_check->execute([$santri_id, $_SESSION['user_id']]);
    $santri = $stmt_check->fetch(PDO::FETCH_ASSOC);
}

if (!$santri) {
    header("Location: dashboard.php");
    exit();
}

// Ambil data setoran santri
$query_setoran = "SELECT sh.*, uz.nama_lengkap as nama_ustadz 
                  FROM setoran_hafalan sh 
                  LEFT JOIN ustadz uz ON sh.ustadz_id = uz.id 
                  WHERE sh.santri_id = ? 
                  ORDER BY sh.tanggal_setor DESC, sh.created_at DESC";
$stmt_setoran = $db->prepare($query_setoran);
$stmt_setoran->execute([$santri_id]);
$setoran_data = $stmt_setoran->fetchAll(PDO::FETCH_ASSOC);

// Hitung statistik
$query_stats = "SELECT 
                COUNT(*) as total_setoran,
                AVG(nilai) as rata_nilai,
                COUNT(DISTINCT juz) as total_juz,
                MIN(tanggal_setor) as tanggal_pertama,
                MAX(tanggal_setor) as tanggal_terakhir
                FROM setoran_hafalan 
                WHERE santri_id = ?";
$stmt_stats = $db->prepare($query_stats);
$stmt_stats->execute([$santri_id]);
$stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);

// Ambil target hafalan
$query_target = "SELECT * FROM target_hafalan WHERE santri_id = ? ORDER BY tanggal_target DESC";
$stmt_target = $db->prepare($query_target);
$stmt_target->execute([$santri_id]);
$target_data = $stmt_target->fetchAll(PDO::FETCH_ASSOC);

// Hitung progress per juz
$query_juz = "SELECT juz, COUNT(*) as jumlah_setoran, AVG(nilai) as rata_nilai 
              FROM setoran_hafalan 
              WHERE santri_id = ? AND juz IS NOT NULL 
              GROUP BY juz 
              ORDER BY juz ASC";
$stmt_juz = $db->prepare($query_juz);
$stmt_juz->execute([$santri_id]);
$juz_data = $stmt_juz->fetchAll(PDO::FETCH_ASSOC);

// Surat favorit (paling sering disetorkan)
$query_fav_surat = "SELECT surat, COUNT(*) as jumlah_setoran 
                    FROM setoran_hafalan 
                    WHERE santri_id = ? 
                    GROUP BY surat 
                    ORDER BY jumlah_setoran DESC 
                    LIMIT 5";
$stmt_fav_surat = $db->prepare($query_fav_surat);
$stmt_fav_surat->execute([$santri_id]);
$fav_surat = $stmt_fav_surat->fetchAll(PDO::FETCH_ASSOC);

// Data perkembangan bulanan
$query_monthly = "SELECT 
                  DATE_FORMAT(tanggal_setor, '%Y-%m') as bulan,
                  COUNT(*) as jumlah_setoran,
                  AVG(nilai) as rata_nilai
                  FROM setoran_hafalan 
                  WHERE santri_id = ? 
                  GROUP BY DATE_FORMAT(tanggal_setor, '%Y-%m')
                  ORDER BY bulan DESC 
                  LIMIT 6";
$stmt_monthly = $db->prepare($query_monthly);
$stmt_monthly->execute([$santri_id]);
$monthly_data = $stmt_monthly->fetchAll(PDO::FETCH_ASSOC);

$initials = strtoupper(substr($santri['nama_lengkap'], 0, 2));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Santri - Sistem Hafalan Quran</title>
    
    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        /* CSS Variables */
        :root {
            --primary: #7209b7;
            --primary-dark: #560bad;
            --primary-light: #9d4edd;
            --secondary: #4361ee;
            --secondary-light: #4cc9f0;
            --success: #10b981;
            --success-light: #34d399;
            --warning: #f59e0b;
            --warning-light: #fbbf24;
            --danger: #e63946;
            --danger-light: #ef4444;
            --info: #06b6d4;
            --info-light: #22d3ee;
            --dark: #1e293b;
            --light: #f8fafc;
            --gray: #64748b;
            --light-gray: #e2e8f0;
            --border-radius: 10px;
            --border-radius-sm: 6px;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.08);
            --shadow: 0 2px 6px rgba(0,0,0,0.1);
            --shadow-lg: 0 4px 12px rgba(0,0,0,0.12);
            --transition: all 0.2s ease;
        }
        
        /* Reset */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f5f7fb;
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
            background: linear-gradient(180deg, #2c3e50 0%, #1a2530 100%);
            color: white;
            position: fixed;
            height: 100vh;
            z-index: 1000;
            box-shadow: 2px 0 20px rgba(0, 0, 0, 0.1);
        }
        
        .sidebar-header {
            padding: 1.75rem 1.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
            background: rgba(0, 0, 0, 0.2);
        }
        
        .logo {
            font-size: 2.25rem;
            margin-bottom: 0.75rem;
            color: var(--primary-light);
        }
        
        .sidebar-header h5 {
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: white;
            font-size: 1.1rem;
        }
        
        .sidebar-header small {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.85rem;
        }
        
        .sidebar-nav {
            padding: 1.5rem;
        }
        
        .nav-item {
            margin-bottom: 0.5rem;
        }
        
        .nav-link {
            display: flex;
            align-items: center;
            padding: 1rem;
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            border-radius: var(--border-radius-sm);
            transition: var(--transition);
            font-weight: 500;
            font-size: 0.95rem;
        }
        
        .nav-link:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            transform: translateX(5px);
        }
        
        .nav-link.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(114, 9, 183, 0.3);
        }
        
        .nav-icon {
            width: 24px;
            margin-right: 12px;
            font-size: 1.1rem;
            text-align: center;
        }
        
        /* Main Content */
        .main-content {
            flex: 1;
            margin-left: 260px;
            padding: 1.5rem;
            min-height: 100vh;
        }
        
        /* Header */
        .header-compact {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.25rem;
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header-title-compact h1 {
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
            color: var(--dark);
        }
        
        .header-title-compact p {
            font-size: 0.875rem;
            color: var(--gray);
            margin-bottom: 0;
        }
        
        .header-actions {
            display: flex;
            gap: 0.75rem;
            align-items: center;
        }
        
        /* Custom Buttons */
        .btn-custom {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            padding: 0.5rem 1.25rem;
            border-radius: var(--border-radius-sm);
            font-weight: 600;
            font-size: 0.875rem;
            text-decoration: none;
            border: none;
            cursor: pointer;
            transition: var(--transition);
            outline: none;
            user-select: none;
            -webkit-tap-highlight-color: transparent;
        }
        
        .btn-custom-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
        }
        
        .btn-custom-primary:hover {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(114, 9, 183, 0.3);
        }
        
        .btn-custom-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }
        
        .btn-custom-outline:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
        }
        
        .btn-custom-back {
            background: #f8fafc;
            border: 2px solid var(--light-gray);
            color: var(--gray);
        }
        
        .btn-custom-back:hover {
            background: var(--light-gray);
            color: var(--dark);
            transform: translateY(-2px);
        }
        
        /* Card */
        .card-custom {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            border: none;
            margin-bottom: 1.5rem;
        }
        
        .card-header-custom {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 1rem 1.5rem;
            border-radius: var(--border-radius) var(--border-radius) 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-title-custom {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .card-body {
            padding: 1.5rem;
        }
        
        /* Profile Header */
        .profile-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: var(--border-radius);
            padding: 2rem;
            color: white;
            margin-bottom: 1.5rem;
            position: relative;
            overflow: hidden;
        }
        
        .profile-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            transform: translate(100px, -100px);
        }
        
        .profile-header::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 150px;
            height: 150px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
            transform: translate(-50px, 50px);
        }
        
        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 1.5rem;
            border: 5px solid rgba(255, 255, 255, 0.3);
            z-index: 1;
            position: relative;
        }
        
        .profile-info h2 {
            font-size: 1.75rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }
        
        .profile-info p {
            opacity: 0.9;
            margin-bottom: 0.5rem;
        }
        
        .badge-status {
            display: inline-block;
            padding: 0.375rem 1rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 600;
        }
        
        .badge-status-aktif {
            background: rgba(16, 185, 129, 0.2);
            color: #10b981;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        
        .badge-status-nonaktif {
            background: rgba(239, 68, 68, 0.2);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            box-shadow: var(--shadow-sm);
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: var(--transition);
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow);
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }
        
        .stat-icon-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
        }
        
        .stat-icon-success {
            background: linear-gradient(135deg, var(--success) 0%, #0da271 100%);
        }
        
        .stat-icon-warning {
            background: linear-gradient(135deg, var(--warning) 0%, #d97706 100%);
        }
        
        .stat-icon-info {
            background: linear-gradient(135deg, var(--info) 0%, #0891b2 100%);
        }
        
        .stat-content {
            flex: 1;
        }
        
        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark);
            line-height: 1;
        }
        
        .stat-label {
            font-size: 0.875rem;
            color: var(--gray);
            margin-top: 0.25rem;
        }
        
        /* Table */
        .table-container-custom {
            overflow-x: auto;
        }
        
        .table-custom {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.875rem;
        }
        
        .table-custom thead th {
            background: var(--light);
            color: var(--dark);
            padding: 0.875rem 1rem;
            font-weight: 600;
            text-align: left;
            border-bottom: 1px solid var(--light-gray);
            white-space: nowrap;
        }
        
        .table-custom tbody td {
            padding: 0.875rem 1rem;
            border-bottom: 1px solid var(--light-gray);
            vertical-align: middle;
        }
        
        .table-custom tbody tr:hover {
            background-color: rgba(114, 9, 183, 0.03);
        }
        
        /* Badges */
        .badge-custom {
            padding: 0.375rem 0.75rem;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
            display: inline-block;
        }
        
        .badge-primary-custom {
            background: rgba(114, 9, 183, 0.1);
            color: var(--primary);
        }
        
        .badge-success-custom {
            background: rgba(16, 185, 129, 0.1);
            color: var(--success);
        }
        
        .badge-warning-custom {
            background: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        .badge-danger-custom {
            background: rgba(230, 57, 70, 0.1);
            color: var(--danger);
        }
        
        /* Progress Bar */
        .progress-custom {
            height: 10px;
            border-radius: 5px;
            background: var(--light-gray);
            overflow: hidden;
        }
        
        .progress-bar-custom {
            height: 100%;
            background: linear-gradient(90deg, var(--primary) 0%, var(--primary-light) 100%);
            border-radius: 5px;
            transition: width 0.6s ease;
        }
        
        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }
        
        .info-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 1.5rem;
            box-shadow: var(--shadow-sm);
        }
        
        .info-card h5 {
            font-size: 1rem;
            color: var(--primary);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .info-item {
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 1px solid var(--light-gray);
        }
        
        .info-item:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }
        
        .info-label {
            font-size: 0.75rem;
            color: var(--gray);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 0.25rem;
        }
        
        .info-value {
            font-weight: 600;
            color: var(--dark);
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: var(--gray);
        }
        
        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }
        
        /* Utilities */
        .mb-3 { margin-bottom: 1rem; }
        .mt-3 { margin-top: 1rem; }
        .mb-2 { margin-bottom: 0.5rem; }
        .text-muted { color: var(--gray); }
        .text-success { color: var(--success); }
        .text-warning { color: var(--warning); }
        .text-danger { color: var(--danger); }
        .text-primary { color: var(--primary); }
        .d-flex { display: flex; }
        .flex-column { flex-direction: column; }
        .justify-content-between { justify-content: space-between; }
        .align-items-center { align-items: center; }
        .gap-2 { gap: 0.5rem; }
        .w-100 { width: 100%; }
        
        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .sidebar.active {
                transform: translateX(0);
            }
            .main-content {
                margin-left: 0;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 1rem;
            }
            .header-compact {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            .header-actions {
                width: 100%;
                justify-content: flex-start;
            }
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 576px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-wrapper">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="logo">
                    <i class="fas fa-book-quran"></i>
                </div>
                <h5>Madrasah Al-Quran</h5>
                <small>Wali Murid</small>
            </div>
            
            <nav class="sidebar-nav">
                <div class="nav-item">
                    <a href="dashboard.php" class="nav-link">
                        <i class="fas fa-tachometer-alt nav-icon"></i>
                        Dashboard
                    </a>
                </div>
                
                <div class="nav-item">
                    <a href="santri.php" class="nav-link">
                        <i class="fas fa-child nav-icon"></i>
                        Data Anak
                    </a>
                </div>
                
                <div class="nav-item">
                    <a href="setoran.php" class="nav-link">
                        <i class="fas fa-book-quran nav-icon"></i>
                        Setoran Hafalan
                    </a>
                </div>
                
                <div class="nav-item">
                    <a href="progress.php" class="nav-link">
                        <i class="fas fa-chart-line nav-icon"></i>
                        Progress
                    </a>
                </div>
                
                <div class="nav-item">
                    <a href="laporan.php" class="nav-link">
                        <i class="fas fa-file-alt nav-icon"></i>
                        Laporan
                    </a>
                </div>
                
                <div class="nav-item">
                    <a href="pengaturan.php" class="nav-link">
                        <i class="fas fa-cog nav-icon"></i>
                        Pengaturan
                    </a>
                </div>
                
                <div class="nav-item mt-4">
                    <a href="../auth/logout.php" class="nav-link" style="color: #ef4444;">
                        <i class="fas fa-sign-out-alt nav-icon"></i>
                        Logout
                    </a>
                </div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="header-compact">
                <div class="header-title-compact">
                    <h1>Detail Santri</h1>
                    <p>Informasi lengkap dan progress hafalan</p>
                </div>
                <div class="header-actions">
                    <a href="dashboard.php" class="btn-custom btn-custom-back">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                </div>
            </div>

            <!-- Profile Header -->
            <div class="profile-header">
                <div class="d-flex align-items-center">
                    <div class="profile-avatar">
                        <?php echo $initials; ?>
                    </div>
                    <div class="profile-info">
                        <h2><?php echo htmlspecialchars($santri['nama_lengkap']); ?></h2>
                        <p><i class="fas fa-id-card"></i> NIS: <?php echo htmlspecialchars($santri['nis']); ?></p>
                        <p><i class="fas fa-user-graduate"></i> Kelas: <?php echo htmlspecialchars($santri['kelas']); ?></p>
                        <span class="badge-status <?php echo $santri['status'] == 'aktif' ? 'badge-status-aktif' : 'badge-status-nonaktif'; ?>">
                            <i class="fas fa-circle"></i> <?php echo $santri['status'] == 'aktif' ? 'Aktif' : 'Nonaktif'; ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon stat-icon-primary">
                        <i class="fas fa-book-quran"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $stats['total_setoran'] ?? 0; ?></div>
                        <div class="stat-label">Total Setoran</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon stat-icon-success">
                        <i class="fas fa-star"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo round($stats['rata_nilai'] ?? 0, 1); ?></div>
                        <div class="stat-label">Rata-rata Nilai</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon stat-icon-warning">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value"><?php echo $stats['total_juz'] ?? 0; ?></div>
                        <div class="stat-label">Juz Diselesaikan</div>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon stat-icon-info">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="stat-content">
                        <div class="stat-value">
                            <?php if ($stats['tanggal_pertama']): ?>
                                <?php echo date('d/m/Y', strtotime($stats['tanggal_pertama'])); ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </div>
                        <div class="stat-label">Setoran Pertama</div>
                    </div>
                </div>
            </div>

            <!-- Informasi Data -->
            <div class="info-grid">
                <!-- Data Pribadi -->
                <div class="info-card">
                    <h5><i class="fas fa-user-circle"></i> Data Pribadi</h5>
                    <div class="info-item">
                        <div class="info-label">Nama Lengkap</div>
                        <div class="info-value"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">NIS</div>
                        <div class="info-value"><?php echo htmlspecialchars($santri['nis'] ?? '-'); ?></div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Tanggal Lahir</div>
                        <div class="info-value">
                            <?php if ($santri['tanggal_lahir']): ?>
                                <?php echo date('d/m/Y', strtotime($santri['tanggal_lahir'])); ?>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Jenis Kelamin</div>
                        <div class="info-value">
                            <?php 
                                echo $santri['jenis_kelamin'] == 'L' ? 'Laki-laki' : 
                                     ($santri['jenis_kelamin'] == 'P' ? 'Perempuan' : '-');
                            ?>
                        </div>
                    </div>
                </div>

                <!-- Data Sekolah -->
                <div class="info-card">
                    <h5><i class="fas fa-school"></i> Data Sekolah</h5>
                    <div class="info-item">
                        <div class="info-label">Kelas</div>
                        <div class="info-value"><?php echo htmlspecialchars($santri['kelas'] ?? '-'); ?></div>
                    </div>
                    <div class="info