<?php
// hafalan/admin/ustadz.php
session_start();

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Generate CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// Include konfigurasi database
require_once '../config/database.php';

// Waktu salam
$hour = date('H');
if ($hour < 11) $greeting = 'Selamat Pagi';
elseif ($hour < 15) $greeting = 'Selamat Siang';
elseif ($hour < 19) $greeting = 'Selamat Sore';
else $greeting = 'Selamat Malam';

// Ambil nama admin dari session
if (!isset($_SESSION['nama_lengkap']) || empty($_SESSION['nama_lengkap'])) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        $query = "SELECT nama_lengkap FROM users WHERE id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $_SESSION['nama_lengkap'] = $result ? $result['nama_lengkap'] : 'Administrator';
    } catch (Exception $e) {
        $_SESSION['nama_lengkap'] = 'Administrator';
    }
}
$nama_admin = htmlspecialchars($_SESSION['nama_lengkap']);

// Format tanggal Indonesia
$hari_indonesia = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$bulan_indonesia = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];
$tanggal_lengkap = $hari_indonesia[date('l')] . ', ' . date('d') . ' ' . $bulan_indonesia[date('F')] . ' ' . date('Y');

// Inisialisasi database
$database = new Database();
$db = $database->getConnection();

// Ambil data ustadz dari database
$ustadz_list = [];
try {
    $query = "SELECT u.*, us.username, us.email 
              FROM ustadz u 
              LEFT JOIN users us ON u.user_id = us.id 
              ORDER BY u.nama_lengkap ASC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $ustadz_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
}

// Handle AJAX request untuk get detail ustadz
if (isset($_GET['ajax']) && $_GET['ajax'] == 'detail' && isset($_GET['id'])) {
    header('Content-Type: application/json');
    $id = intval($_GET['id']);
    
    try {
        $stmt = $db->prepare("SELECT u.*, us.username, us.email 
                              FROM ustadz u 
                              LEFT JOIN users us ON u.user_id = us.id 
                              WHERE u.id = ?");
        $stmt->execute([$id]);
        $ustadz = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$ustadz) {
            echo json_encode(['success' => false, 'message' => 'Ustadz tidak ditemukan']);
            exit();
        }
        
        // Statistik setoran
        $stmt2 = $db->prepare("SELECT COUNT(*) as total, AVG(nilai) as rata_nilai 
                               FROM setoran_hafalan WHERE ustadz_id = ?");
        $stmt2->execute([$id]);
        $stats = $stmt2->fetch(PDO::FETCH_ASSOC);
        
        $ustadz['statistik_setoran'] = [
            'total' => intval($stats['total'] ?? 0),
            'rata_nilai' => number_format($stats['rata_nilai'] ?? 0, 2)
        ];
        
        // Setoran terbaru
        $stmt3 = $db->prepare("SELECT sh.*, s.nama_lengkap as santri_nama, s.nis as santri_nis 
                               FROM setoran_hafalan sh 
                               LEFT JOIN santri s ON sh.santri_id = s.id 
                               WHERE sh.ustadz_id = ? 
                               ORDER BY sh.tanggal_setor DESC 
                               LIMIT 10");
        $stmt3->execute([$id]);
        $ustadz['setoran_terbaru'] = $stmt3->fetchAll(PDO::FETCH_ASSOC);
        
        // Top santri
        $stmt4 = $db->prepare("SELECT s.nama_lengkap, s.nis, COUNT(sh.id) as total
                               FROM setoran_hafalan sh
                               JOIN santri s ON sh.santri_id = s.id
                               WHERE sh.ustadz_id = ?
                               GROUP BY sh.santri_id
                               ORDER BY total DESC
                               LIMIT 5");
        $stmt4->execute([$id]);
        $ustadz['top_santri'] = $stmt4->fetchAll(PDO::FETCH_ASSOC);
        
        // Distribusi nilai
        $stmt5 = $db->prepare("SELECT 
                               SUM(CASE WHEN nilai >= 90 THEN 1 ELSE 0 END) as sangat_baik,
                               SUM(CASE WHEN nilai BETWEEN 80 AND 89 THEN 1 ELSE 0 END) as baik,
                               SUM(CASE WHEN nilai BETWEEN 70 AND 79 THEN 1 ELSE 0 END) as cukup,
                               SUM(CASE WHEN nilai < 70 AND nilai IS NOT NULL THEN 1 ELSE 0 END) as kurang,
                               SUM(CASE WHEN nilai IS NULL THEN 1 ELSE 0 END) as belum_dinilai
                               FROM setoran_hafalan WHERE ustadz_id = ?");
        $stmt5->execute([$id]);
        $ustadz['distribusi_nilai'] = $stmt5->fetch(PDO::FETCH_ASSOC);
        
        // Setoran bulanan
        $stmt6 = $db->prepare("SELECT DATE_FORMAT(tanggal_setor, '%Y-%m') as bulan, COUNT(*) as total
                               FROM setoran_hafalan 
                               WHERE ustadz_id = ? 
                               AND tanggal_setor >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                               GROUP BY DATE_FORMAT(tanggal_setor, '%Y-%m')
                               ORDER BY bulan DESC");
        $stmt6->execute([$id]);
        $ustadz['setoran_bulanan'] = $stmt6->fetchAll(PDO::FETCH_ASSOC);
        
        // Total santri yang diajar
        $stmt7 = $db->prepare("SELECT COUNT(DISTINCT santri_id) as total_santri 
                               FROM setoran_hafalan WHERE ustadz_id = ?");
        $stmt7->execute([$id]);
        $ustadz['statistik_setoran']['total_santri'] = intval($stmt7->fetch(PDO::FETCH_ASSOC)['total_santri'] ?? 0);
        
        echo json_encode(['success' => true, 'ustadz' => $ustadz]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Data Ustadz - <?php echo $nama_admin; ?></title>
    
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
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
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: #f1f5f9;
            color: var(--dark);
            font-size: 14px;
            line-height: 1.5;
        }
        
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: white;
            position: fixed;
            height: 100vh;
            z-index: 1000;
            overflow-y: auto;
        }
        
        .sidebar-header { padding: 24px 20px; text-align: center; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header .logo { font-size: 40px; margin-bottom: 10px; }
        .sidebar-header h5 { font-size: 16px; font-weight: 600; margin-bottom: 4px; }
        .sidebar-header small { font-size: 12px; opacity: 0.7; }
        
        .sidebar-nav { padding: 16px 12px; }
        .nav-item { margin-bottom: 4px; }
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
        .nav-link:hover { background: rgba(255,255,255,0.1); color: white; }
        .nav-link.active { background: var(--primary); color: white; }
        .nav-icon { width: 20px; text-align: center; }
        
        .main-content { flex: 1; margin-left: 260px; padding: 20px; min-height: 100vh; }
        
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
        .header-title h1 { font-size: 22px; font-weight: 700; margin-bottom: 4px; }
        .header-title p { font-size: 13px; color: var(--gray); }
        .header-actions { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 13px;
            cursor: pointer;
            border: none;
            text-decoration: none;
        }
        .btn-primary { background: var(--primary); color: white; }
        .btn-primary:hover { background: var(--primary-dark); }
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        
        .filter-bar {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px 20px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }
        .search-box { position: relative; }
        .search-box i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--gray); }
        .search-input { padding: 10px 12px 10px 35px; border: 1px solid var(--light-gray); border-radius: 8px; font-size: 13px; width: 250px; }
        .filter-group { display: flex; gap: 10px; flex-wrap: wrap; }
        .filter-select { padding: 8px 12px; border: 1px solid var(--light-gray); border-radius: 8px; font-size: 13px; }
        
        .card { background: white; border-radius: var(--border-radius); box-shadow: var(--shadow); overflow: hidden; }
        .card-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
        .badge-count { background: rgba(255,255,255,0.2); padding: 2px 8px; border-radius: 20px; font-size: 12px; }
        
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { text-align: left; padding: 14px 16px; background: #f8fafc; font-weight: 600; border-bottom: 1px solid var(--light-gray); }
        td { padding: 12px 16px; border-bottom: 1px solid var(--light-gray); }
        tr:hover { background: #f8fafc; }
        
        .avatar-sm { width: 36px; height: 36px; border-radius: 50%; background: var(--primary); display: flex; align-items: center; justify-content: center; color: white; font-weight: 600; font-size: 14px; }
        .avatar-md { width: 48px; height: 48px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), var(--secondary)); display: flex; align-items: center; justify-content: center; color: white; font-weight: 600; font-size: 18px; }
        
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); }
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); }
        .badge-gray { background: rgba(100,116,139,0.1); color: var(--gray); }
        
        .action-btns { display: flex; gap: 6px; flex-wrap: wrap; }
        .action-btn {
            width: 32px; height: 32px; border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            border: 1px solid var(--light-gray); background: white;
            cursor: pointer; color: var(--gray);
        }
        .action-btn:hover { border-color: var(--primary); color: var(--primary); }
        
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
        }
        .modal-overlay.active { display: block; }
        .modal {
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 750px;
            max-height: 90vh;
            overflow-y: auto;
            z-index: 2001;
        }
        .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-title { font-size: 18px; font-weight: 600; }
        .modal-close { background: none; border: none; color: white; font-size: 20px; cursor: pointer; }
        .modal-body { padding: 20px; max-height: calc(90vh - 140px); overflow-y: auto; }
        .modal-footer { padding: 16px 20px; border-top: 1px solid var(--light-gray); display: flex; justify-content: flex-end; gap: 10px; }
        
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; }
        .form-label.required::after { content: " *"; color: var(--danger); }
        .form-control, .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
        }
        .form-control:focus, .form-select:focus { outline: none; border-color: var(--primary); }
        
        .detail-section {
            background: #f8fafc;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 16px;
        }
        .detail-section h4 { font-size: 14px; margin-bottom: 12px; color: var(--dark); display: flex; align-items: center; gap: 8px; }
        .detail-label { font-size: 12px; color: var(--gray); margin-bottom: 2px; }
        .detail-value { font-size: 14px; font-weight: 500; margin-bottom: 10px; }
        
        .stat-mini-card {
            background: white;
            border-radius: 8px;
            padding: 12px;
            text-align: center;
            border: 1px solid var(--light-gray);
        }
        .stat-mini-number { font-size: 20px; font-weight: 700; color: var(--primary); }
        .stat-mini-label { font-size: 11px; color: var(--gray); margin-top: 4px; }
        
        .stat-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin-bottom: 16px; }
        
        .progress-bar-bg { height: 8px; background: #e2e8f0; border-radius: 4px; overflow: hidden; }
        .progress-bar-fill { height: 100%; border-radius: 4px; }
        
        .loading-spinner {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 0.6s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }
        
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        
        .table-mini { width: 100%; font-size: 12px; border-collapse: collapse; }
        .table-mini th, .table-mini td { padding: 8px; text-align: left; border-bottom: 1px solid var(--light-gray); }
        .table-mini th { background: #f8fafc; font-weight: 600; }
        
        .mobile-menu-toggle {
            position: fixed; top: 16px; left: 16px; z-index: 1100;
            width: 40px; height: 40px; border-radius: 8px;
            background: var(--primary); color: white; border: none;
            cursor: pointer; display: none; font-size: 18px;
        }
        
        @media (max-width: 992px) {
            .mobile-menu-toggle { display: flex; align-items: center; justify-content: center; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
            .modal { width: 95%; }
        }
        
        @media (max-width: 768px) {
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .filter-bar { flex-direction: column; align-items: flex-start; }
            .search-input { width: 100%; }
            .filter-group { width: 100%; flex-direction: column; }
            .filter-select { width: 100%; }
            .card-header { flex-direction: column; align-items: flex-start; }
            .action-btns { flex-direction: row; justify-content: flex-start; }
            .stat-grid { grid-template-columns: 1fr; }
            th:nth-child(2), td:nth-child(2),
            th:nth-child(5), td:nth-child(5) { display: none; }
        }
        
        @media (max-width: 576px) {
            .header-actions .btn { width: 100%; justify-content: center; }
            .filter-group .btn { width: 100%; justify-content: center; }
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
                <div class="logo"><i class="fas fa-book-quran"></i></div>
                <h5>Sistem Hafalan Quran</h5>
                <small>Administrator</small>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-item"><a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-users nav-icon"></i> Data Santri</a></div>
                <div class="nav-item"><a href="ustadz.php" class="nav-link active"><i class="fas fa-user-tie nav-icon"></i> Data Ustadz</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="pengaturan.php" class="nav-link"><i class="fas fa-cog nav-icon"></i> Pengaturan</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo $nama_admin; ?></h1>
                    <p>Manajemen Data Ustadz • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <button class="btn btn-primary" onclick="openTambahModal()">
                        <i class="fas fa-plus"></i> Tambah Ustadz
                    </button>
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <div class="filter-bar">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" class="search-input" placeholder="Cari nama/kode...">
                </div>
                <div class="filter-group">
                    <select id="filterStatus" class="filter-select">
                        <option value="">Semua Status</option>
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                    <button id="resetFilter" class="btn" style="background: #f1f5f9;"><i class="fas fa-redo"></i> Reset</button>
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-user-tie"></i> Daftar Ustadz <span class="badge-count" id="totalCount"><?php echo count($ustadz_list); ?> Ustadz</span></h2>
                </div>
                <div class="table-wrapper">
                    <table id="ustadzTable">
                        <thead>
                            <tr><th>No</th><th>Foto</th><th>Nama Ustadz</th><th>Kode</th><th>Spesialisasi</th><th>Status</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($ustadz_list)): ?>
                                <tr><td colspan="7" class="empty-state"><i class="fas fa-user-tie"></i><p>Belum ada data ustadz</p><button class="btn btn-primary" onclick="openTambahModal()" style="margin-top:10px;"><i class="fas fa-plus"></i> Tambah Ustadz</button></td></tr>
                            <?php else: ?>
                                <?php foreach ($ustadz_list as $index => $ustadz): ?>
                                    <tr data-id="<?php echo $ustadz['id']; ?>"
                                        data-nama="<?php echo strtolower(htmlspecialchars($ustadz['nama_lengkap'])); ?>"
                                        data-kode="<?php echo strtolower(htmlspecialchars($ustadz['kode_ustadz'] ?? '')); ?>"
                                        data-status="<?php echo $ustadz['status']; ?>">
                                        <td><?php echo $index + 1; ?></td>
                                        <td><div class="avatar-sm"><?php echo strtoupper(substr($ustadz['nama_lengkap'], 0, 1)); ?></div></td>
                                        <td><strong><?php echo htmlspecialchars($ustadz['nama_lengkap']); ?></strong><br><small class="text-muted">@<?php echo htmlspecialchars($ustadz['username'] ?? ''); ?></small></td>
                                        <td><span class="badge badge-info"><?php echo htmlspecialchars($ustadz['kode_ustadz'] ?? '-'); ?></span></td>
                                        <td><?php if (!empty($ustadz['spesialisasi'])): ?><span class="badge badge-primary"><?php echo htmlspecialchars($ustadz['spesialisasi']); ?></span><?php else: ?>-<?php endif; ?></td>
                                        <td><?php if ($ustadz['status'] == 'aktif'): ?><span class="badge badge-success">Aktif</span><?php else: ?><span class="badge badge-danger">Nonaktif</span><?php endif; ?></td>
                                        <td><div class="action-btns">
                                            <button class="action-btn" onclick="viewDetail(<?php echo $ustadz['id']; ?>)" title="Detail"><i class="fas fa-eye"></i></button>
                                            <button class="action-btn" onclick="editUstadz(<?php echo $ustadz['id']; ?>)" title="Edit"><i class="fas fa-edit"></i></button>
                                            <button class="action-btn" onclick="deleteUstadz(<?php echo $ustadz['id']; ?>, '<?php echo addslashes($ustadz['nama_lengkap']); ?>')" title="Hapus"><i class="fas fa-trash"></i></button>
                                        </div></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah/Edit -->
    <div id="modalForm" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle"><i class="fas fa-user-plus"></i> Tambah Ustadz</h3>
                <button class="modal-close" onclick="closeModal('modalForm')">&times;</button>
            </div>
            <form id="ustadzForm">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" id="formAction" value="tambah">
                    <input type="hidden" name="id" id="editId">
                    <input type="hidden" name="user_id" id="editUserId">
                    
                    <div class="form-group">
                        <label class="form-label required">Kode Ustadz</label>
                        <input type="text" name="kode_ustadz" id="kodeUstadz" class="form-control" required>
                        <small class="text-muted">Contoh: UST001, TAH001</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" id="namaLengkap" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Spesialisasi</label>
                        <select name="spesialisasi" id="spesialisasi" class="form-select" required>
                            <option value="">Pilih Spesialisasi</option>
                            <option value="Tahfidz">Tahfidz</option>
                            <option value="Tajwid">Tajwid</option>
                            <option value="Qiraat">Qiraat</option>
                            <option value="Fiqh">Fiqh</option>
                            <option value="Bahasa Arab">Bahasa Arab</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Status</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Username</label>
                        <input type="text" name="username" id="username" class="form-control" required>
                        <small class="text-muted">Username untuk login</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label" id="passwordLabel">Password</label>
                        <input type="password" name="password" id="password" class="form-control">
                        <small id="passwordHint">Minimal 6 karakter</small>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="email" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Telepon</label>
                        <input type="text" name="telepon" id="telepon" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Informasi Tambahan</label>
                        <textarea name="informasi_tambahan" id="informasiTambahan" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalForm')">Batal</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn"><i class="fas fa-save"></i> Simpan</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Detail -->
    <div id="modalDetail" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-user-tie"></i> Detail Ustadz</h3>
                <button class="modal-close" onclick="closeModal('modalDetail')">&times;</button>
            </div>
            <div class="modal-body" id="detailContent">
                <div class="text-center" style="padding: 20px;">
                    <div class="loading-spinner"></div>
                    <p style="margin-top: 12px;">Memuat data...</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-primary" onclick="closeModal('modalDetail')">Tutup</button>
            </div>
        </div>
    </div>
    
    <!-- Modal Delete -->
    <div id="modalDelete" class="modal-overlay">
        <div class="modal" style="max-width: 400px;">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-trash"></i> Konfirmasi Hapus</h3>
                <button class="modal-close" onclick="closeModal('modalDelete')">&times;</button>
            </div>
            <div class="modal-body">
                <div class="text-center">
                    <i class="fas fa-exclamation-triangle" style="font-size: 48px; color: var(--warning);"></i>
                    <h4 style="margin: 15px 0 10px;">Hapus Data Ustadz?</h4>
                    <p id="deleteMessage">Apakah Anda yakin ingin menghapus data ini?</p>
                    <p class="text-muted">Data yang dihapus tidak dapat dikembalikan.</p>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" onclick="closeModal('modalDelete')">Batal</button>
                <button class="btn btn-primary" id="confirmDeleteBtn" style="background: var(--danger);"><i class="fas fa-trash"></i> Hapus</button>
            </div>
        </div>
    </div>
    
    <script>
        const csrfToken = '<?php echo $csrf_token; ?>';
        let deleteId = null;
        let deleteName = null;
        
        function toggleSidebar() {
            document.getElementById('mainSidebar').classList.toggle('active');
        }
        
        document.addEventListener('click', function(e) {
            const sidebar = document.getElementById('mainSidebar');
            const toggle = document.querySelector('.mobile-menu-toggle');
            if (window.innerWidth < 992 && sidebar && sidebar.classList.contains('active')) {
                if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
                    sidebar.classList.remove('active');
                }
            }
        });
        
        function openModal(modalId) {
            document.getElementById(modalId).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) closeModal(this.id);
            });
        });
        
        function openTambahModal() {
            document.getElementById('formAction').value = 'tambah';
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-user-plus"></i> Tambah Ustadz';
            document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Simpan';
            document.getElementById('passwordLabel').innerHTML = 'Password';
            document.getElementById('passwordLabel').classList.add('required');
            document.getElementById('password').required = true;
            document.getElementById('passwordHint').textContent = 'Minimal 6 karakter';
            document.getElementById('ustadzForm').reset();
            document.getElementById('editId').value = '';
            document.getElementById('editUserId').value = '';
            openModal('modalForm');
        }
        
        async function editUstadz(id) {
            try {
                const response = await fetch(`ustadz.php?ajax=detail&id=${id}`);
                const data = await response.json();
                if (data.success && data.ustadz) {
                    const u = data.ustadz;
                    document.getElementById('formAction').value = 'edit';
                    document.getElementById('editId').value = u.id;
                    document.getElementById('editUserId').value = u.user_id || '';
                    document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit"></i> Edit Ustadz';
                    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Update';
                    document.getElementById('kodeUstadz').value = u.kode_ustadz || '';
                    document.getElementById('namaLengkap').value = u.nama_lengkap || '';
                    document.getElementById('spesialisasi').value = u.spesialisasi || '';
                    document.getElementById('status').value = u.status || 'aktif';
                    document.getElementById('username').value = u.username || '';
                    document.getElementById('email').value = u.email || '';
                    document.getElementById('telepon').value = u.telepon || '';
                    document.getElementById('informasiTambahan').value = u.informasi_tambahan || '';
                    document.getElementById('passwordLabel').innerHTML = 'Password (Opsional)';
                    document.getElementById('passwordLabel').classList.remove('required');
                    document.getElementById('password').required = false;
                    document.getElementById('passwordHint').textContent = 'Kosongkan jika tidak ingin mengubah password';
                    openModal('modalForm');
                } else {
                    alert('Gagal memuat data ustadz: ' + (data.message || ''));
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Terjadi kesalahan: ' + error.message);
            }
        }
        
        async function viewDetail(id) {
            try {
                openModal('modalDetail');
                const content = document.getElementById('detailContent');
                content.innerHTML = '<div class="text-center" style="padding: 20px;"><div class="loading-spinner"></div><p style="margin-top: 12px;">Memuat data...</p></div>';
                
                const response = await fetch(`ustadz.php?ajax=detail&id=${id}`);
                const data = await response.json();
                
                if (data.success && data.ustadz) {
                    const u = data.ustadz;
                    const formatDate = (d) => d ? new Date(d).toLocaleDateString('id-ID') : '-';
                    
                    const getNilaiBadge = (nilai) => {
                        if (!nilai) return '<span class="badge badge-gray">Belum dinilai</span>';
                        if (nilai >= 90) return `<span class="badge badge-success">${nilai}</span>`;
                        if (nilai >= 75) return `<span class="badge badge-warning">${nilai}</span>`;
                        return `<span class="badge badge-danger">${nilai}</span>`;
                    };
                    
                    const stats = u.statistik_setoran || { total: 0, rata_nilai: '0.00', total_santri: 0 };
                    const distribusi = u.distribusi_nilai || { sangat_baik: 0, baik: 0, cukup: 0, kurang: 0, belum_dinilai: 0 };
                    const totalNilai = (distribusi.sangat_baik || 0) + (distribusi.baik || 0) + (distribusi.cukup || 0) + (distribusi.kurang || 0);
                    const persen = (val) => totalNilai > 0 ? Math.round((val / totalNilai) * 100) : 0;
                    
                    let setoranHtml = '';
                    if (u.setoran_terbaru && u.setoran_terbaru.length > 0) {
                        setoranHtml = '<div class="table-wrapper"><table class="table-mini"><thead><tr><th>Tanggal</th><th>Santri</th><th>Surat</th><th>Juz</th><th>Nilai</th></tr></thead><tbody>';
                        u.setoran_terbaru.forEach(s => {
                            setoranHtml += `<tr>
                                <td>${formatDate(s.tanggal_setor)}</td>
                                <td><strong>${s.santri_nama || '-'}</strong><br><small>${s.santri_nis || ''}</small></td>
                                <td>${s.surat || '-'}</td>
                                <td>Juz ${s.juz || '-'}</td>
                                <td>${getNilaiBadge(s.nilai)}</td>
                            </tr>`;
                        });
                        setoranHtml += '</tbody></table></div>';
                    } else {
                        setoranHtml = '<p class="text-muted">Belum ada data setoran</p>';
                    }
                    
                    let topSantriHtml = '';
                    if (u.top_santri && u.top_santri.length > 0) {
                        topSantriHtml = '<div class="table-wrapper"><table class="table-mini"><thead><tr><th>#</th><th>Santri</th><th>Kelas</th><th>Jumlah</th></tr></thead><tbody>';
                        u.top_santri.forEach((s, idx) => {
                            topSantriHtml += `<tr><td>${idx + 1}</td><td><strong>${s.nama_lengkap || '-'}</strong><br><small>${s.nis || ''}</small></td><td>${s.kelas || '-'}</td><td><span class="badge badge-primary">${s.total} kali</span></td></tr>`;
                        });
                        topSantriHtml += '</tbody></table></div>';
                    } else {
                        topSantriHtml = '<p class="text-muted">Belum ada data santri yang diajar</p>';
                    }
                    
                    let bulananHtml = '';
                    if (u.setoran_bulanan && u.setoran_bulanan.length > 0) {
                        bulananHtml = '<div class="table-wrapper"><table class="table-mini"><thead><tr><th>Bulan</th><th>Jumlah Setoran</th></tr></thead><tbody>';
                        u.setoran_bulanan.forEach(b => {
                            const [tahun, bulan] = b.bulan.split('-');
                            const namaBulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][parseInt(bulan)-1];
                            bulananHtml += `<tr><td>${namaBulan} ${tahun}</td><td><span class="badge badge-primary">${b.total} setoran</span></td></tr>`;
                        });
                        bulananHtml += '</tbody></table></div>';
                    } else {
                        bulananHtml = '<p class="text-muted">Belum ada data setoran bulanan</p>';
                    }
                    
                    content.innerHTML = `
                        <div style="display: flex; gap: 16px; margin-bottom: 20px; flex-wrap: wrap;">
                            <div class="avatar-md">${u.nama_lengkap ? u.nama_lengkap.substring(0, 2).toUpperCase() : 'NA'}</div>
                            <div>
                                <h4 style="margin-bottom: 4px;">${u.nama_lengkap || '-'}</h4>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <span class="badge ${u.status == 'aktif' ? 'badge-success' : 'badge-danger'}">${u.status == 'aktif' ? 'Aktif' : 'Nonaktif'}</span>
                                    <span class="badge badge-primary">${u.spesialisasi || '-'}</span>
                                    <span class="badge badge-info">${u.kode_ustadz || '-'}</span>
                                </div>
                                <div style="margin-top: 8px;">
                                    <small class="text-muted"><i class="fas fa-envelope"></i> ${u.email || '-'}</small><br>
                                    <small class="text-muted"><i class="fas fa-phone"></i> ${u.telepon || '-'}</small>
                                </div>
                            </div>
                        </div>
                        
                        <div class="detail-section">
                            <h4><i class="fas fa-chart-line"></i> Statistik Mengajar</h4>
                            <div class="stat-grid">
                                <div class="stat-mini-card"><div class="stat-mini-number">${stats.total}</div><div class="stat-mini-label">Total Setoran</div></div>
                                <div class="stat-mini-card"><div class="stat-mini-number">${stats.rata_nilai}</div><div class="stat-mini-label">Rata-rata Nilai</div></div>
                                <div class="stat-mini-card"><div class="stat-mini-number">${stats.total_santri}</div><div class="stat-mini-label">Santri Diajar</div></div>
                            </div>
                        </div>
                        
                        <div class="detail-section">
                            <h4><i class="fas fa-chart-pie"></i> Distribusi Nilai</h4>
                            <div style="margin-bottom: 8px;"><div style="display: flex; justify-content: space-between; margin-bottom: 4px;"><span>Sangat Baik (90-100)</span><span>${distribusi.sangat_baik || 0} (${persen(distribusi.sangat_baik)}%)</span></div><div class="progress-bar-bg"><div class="progress-bar-fill" style="width: ${persen(distribusi.sangat_baik)}%; background: #10b981;"></div></div></div>
                            <div style="margin-bottom: 8px;"><div style="display: flex; justify-content: space-between; margin-bottom: 4px;"><span>Baik (80-89)</span><span>${distribusi.baik || 0} (${persen(distribusi.baik)}%)</span></div><div class="progress-bar-bg"><div class="progress-bar-fill" style="width: ${persen(distribusi.baik)}%; background: #4361ee;"></div></div></div>
                            <div style="margin-bottom: 8px;"><div style="display: flex; justify-content: space-between; margin-bottom: 4px;"><span>Cukup (70-79)</span><span>${distribusi.cukup || 0} (${persen(distribusi.cukup)}%)</span></div><div class="progress-bar-bg"><div class="progress-bar-fill" style="width: ${persen(distribusi.cukup)}%; background: #f59e0b;"></div></div></div>
                            <div style="margin-bottom: 8px;"><div style="display: flex; justify-content: space-between; margin-bottom: 4px;"><span>Kurang (<70)</span><span>${distribusi.kurang || 0} (${persen(distribusi.kurang)}%)</span></div><div class="progress-bar-bg"><div class="progress-bar-fill" style="width: ${persen(distribusi.kurang)}%; background: #e63946;"></div></div></div>
                            ${distribusi.belum_dinilai > 0 ? '<div style="margin-top: 8px; text-align: center;"><small class="text-muted"><i class="fas fa-clock"></i> ' + distribusi.belum_dinilai + ' setoran belum dinilai</small></div>' : ''}
                        </div>
                        
                        <div class="detail-section"><h4><i class="fas fa-calendar-alt"></i> Setoran 6 Bulan Terakhir</h4>${bulananHtml}</div>
                        <div class="detail-section"><h4><i class="fas fa-trophy"></i> Santri Teraktif</h4>${topSantriHtml}</div>
                        <div class="detail-section"><h4><i class="fas fa-clock"></i> Setoran Terbaru</h4>${setoranHtml}</div>
                        ${u.informasi_tambahan ? '<div class="detail-section"><h4><i class="fas fa-clipboard-list"></i> Informasi Tambahan</h4><p style="color: var(--gray); line-height: 1.6; white-space: pre-wrap;">' + u.informasi_tambahan + '</p></div>' : ''}
                        <div class="detail-section"><h4><i class="fas fa-calendar"></i> Informasi Sistem</h4><div class="detail-label">Tanggal Bergabung</div><div class="detail-value">${formatDate(u.created_at)}</div></div>
                    `;
                } else {
                    content.innerHTML = `<div class="text-center"><i class="fas fa-exclamation-circle"></i> ${data.message || 'Gagal memuat data'}</div>`;
                }
            } catch (error) {
                console.error('Error:', error);
                document.getElementById('detailContent').innerHTML = `<div class="text-center">Terjadi kesalahan: ${error.message}</div>`;
            }
        }
        
        function deleteUstadz(id, nama) {
            deleteId = id;
            deleteName = nama;
            document.getElementById('deleteMessage').innerHTML = `Apakah Anda yakin ingin menghapus data ustadz "<strong>${nama}</strong>"?`;
            openModal('modalDelete');
        }
        
        document.getElementById('confirmDeleteBtn').addEventListener('click', async function() {
            if (!deleteId) return;
            closeModal('modalDelete');
            
            const btn = this;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<div class="loading-spinner"></div> Menghapus...';
            btn.disabled = true;
            
            try {
                const formData = new FormData();
                formData.append('action', 'hapus');
                formData.append('id', deleteId);
                formData.append('csrf_token', csrfToken);
                const response = await fetch('proses_ustadz.php', { method: 'POST', body: formData });
                const data = await response.json();
                if (data.success) {
                    alert(data.message || 'Ustadz berhasil dihapus!');
                    window.location.href = 'ustadz.php';
                } else {
                    alert('Error: ' + (data.message || 'Gagal menghapus data'));
                    window.location.href = 'ustadz.php';
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Terjadi kesalahan saat menghapus data');
                window.location.href = 'ustadz.php';
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
                deleteId = null;
                deleteName = null;
            }
        });
        
        document.getElementById('ustadzForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const action = document.getElementById('formAction').value;
            const password = document.getElementById('password').value;
            
            if (action === 'tambah' && (!password || password.length < 6)) {
                alert('Password minimal 6 karakter');
                return;
            }
            
            const submitBtn = document.getElementById('submitBtn');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<div class="loading-spinner"></div> Menyimpan...';
            submitBtn.disabled = true;
            
            const formData = new FormData(this);
            
            try {
                const response = await fetch('proses_ustadz.php', { method: 'POST', body: formData });
                const data = await response.json();
                if (data.success) {
                    alert(data.message || 'Data berhasil disimpan!');
                    window.location.href = 'ustadz.php';
                } else {
                    let errorMsg = data.message || 'Gagal menyimpan data';
                    if (data.errors && data.errors.length > 0) {
                        errorMsg += '\n' + data.errors.map(e => '- ' + e.message).join('\n');
                    }
                    alert('Error: ' + errorMsg);
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Terjadi kesalahan saat menyimpan data');
            } finally {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
        });
        
        function filterTable() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const statusFilter = document.getElementById('filterStatus').value;
            const rows = document.querySelectorAll('#ustadzTable tbody tr');
            let visible = 0;
            
            rows.forEach(row => {
                if (row.cells.length < 7) return;
                const nama = row.getAttribute('data-nama') || '';
                const kode = row.getAttribute('data-kode') || '';
                const status = row.getAttribute('data-status') || '';
                const matchSearch = searchTerm === '' || nama.includes(searchTerm) || kode.includes(searchTerm);
                const matchStatus = statusFilter === '' || status === statusFilter;
                const show = matchSearch && matchStatus;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            
            const totalCount = document.getElementById('totalCount');
            if (totalCount) totalCount.textContent = visible + ' Ustadz';
        }
        
        document.getElementById('searchInput').addEventListener('input', filterTable);
        document.getElementById('filterStatus').addEventListener('change', filterTable);
        document.getElementById('resetFilter').addEventListener('click', function() {
            document.getElementById('searchInput').value = '';
            document.getElementById('filterStatus').value = '';
            filterTable();
        });
        
        filterTable();
    </script>
</body>
</html>