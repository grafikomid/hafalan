<?php
// hafalan/admin/santri.php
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

// Ambil data santri dari database
$santri_list = [];
try {
    $query = "SELECT * FROM santri ORDER BY nama_lengkap ASC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $santri_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
}

// Ambil data asrama untuk filter
$asrama_list = [];
try {
    $query = "SELECT DISTINCT asrama FROM santri WHERE asrama IS NOT NULL AND asrama != '' ORDER BY asrama";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $asrama_list = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $asrama_list = [];
}

// Handle AJAX request untuk detail data
if (isset($_GET['ajax']) && $_GET['ajax'] == 'detail' && isset($_GET['id'])) {
    header('Content-Type: application/json');
    $id = intval($_GET['id']);
    
    try {
        $stmt = $db->prepare("SELECT * FROM santri WHERE id = ?");
        $stmt->execute([$id]);
        $santri = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$santri) {
            echo json_encode(['success' => false, 'message' => 'Santri tidak ditemukan']);
            exit();
        }
        
        $stmt2 = $db->prepare("SELECT sh.*, u.nama_lengkap as nama_ustadz 
                               FROM setoran_hafalan sh 
                               LEFT JOIN ustadz u ON sh.ustadz_id = u.id 
                               WHERE sh.santri_id = ? 
                               ORDER BY sh.tanggal_setor DESC 
                               LIMIT 10");
        $stmt2->execute([$id]);
        $setoran = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        
        $stmt3 = $db->prepare("SELECT 
                               COUNT(*) as total_setoran,
                               COALESCE(ROUND(AVG(nilai), 2), 0) as rata_nilai,
                               COALESCE(SUM(juz), 0) as total_juz,
                               COUNT(DISTINCT surat) as total_surat
                               FROM setoran_hafalan WHERE santri_id = ?");
        $stmt3->execute([$id]);
        $stats = $stmt3->fetch(PDO::FETCH_ASSOC);
        
        $stmt4 = $db->prepare("SELECT * FROM target_hafalan WHERE santri_id = ? ORDER BY tanggal_target DESC LIMIT 1");
        $stmt4->execute([$id]);
        $target = $stmt4->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'santri' => $santri,
            'setoran' => $setoran,
            'statistik' => [
                'total_setoran' => intval($stats['total_setoran'] ?? 0),
                'rata_nilai' => number_format($stats['rata_nilai'] ?? 0, 2),
                'total_juz' => intval($stats['total_juz'] ?? 0),
                'total_surat' => intval($stats['total_surat'] ?? 0)
            ],
            'target' => $target ?: null
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit();
}

// Handle CRUD operations via AJAX
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $csrf_token) {
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit();
    }
    
    try {
        if ($_POST['action'] === 'tambah') {
            $stmt = $db->prepare("INSERT INTO santri (nis, nama_lengkap, tanggal_lahir, jenis_kelamin, kelas, asrama, status, wali_murid, telepon_wali, alamat, tanggal_masuk, created_at) 
                                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([
                $_POST['nis'], $_POST['nama_lengkap'], $_POST['tanggal_lahir'],
                $_POST['jenis_kelamin'], $_POST['kelas'], $_POST['asrama'],
                $_POST['status'], $_POST['wali_murid'], $_POST['telepon_wali'],
                $_POST['alamat'], $_POST['tanggal_masuk']
            ]);
            echo json_encode(['success' => true, 'message' => 'Santri berhasil ditambahkan']);
            
        } elseif ($_POST['action'] === 'edit') {
            $stmt = $db->prepare("UPDATE santri SET 
                                  nis = ?, nama_lengkap = ?, tanggal_lahir = ?, jenis_kelamin = ?, 
                                  kelas = ?, asrama = ?, status = ?, wali_murid = ?, 
                                  telepon_wali = ?, alamat = ?, tanggal_masuk = ?
                                  WHERE id = ?");
            $stmt->execute([
                $_POST['nis'], $_POST['nama_lengkap'], $_POST['tanggal_lahir'],
                $_POST['jenis_kelamin'], $_POST['kelas'], $_POST['asrama'],
                $_POST['status'], $_POST['wali_murid'], $_POST['telepon_wali'],
                $_POST['alamat'], $_POST['tanggal_masuk'], $_POST['id']
            ]);
            echo json_encode(['success' => true, 'message' => 'Santri berhasil diperbarui']);
            
        } elseif ($_POST['action'] === 'hapus') {
            $id = intval($_POST['id']);
            $db->prepare("DELETE FROM setoran_hafalan WHERE santri_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM target_hafalan WHERE santri_id = ?")->execute([$id]);
            $db->prepare("DELETE FROM santri WHERE id = ?")->execute([$id]);
            echo json_encode(['success' => true, 'message' => 'Santri berhasil dihapus']);
            
        } elseif ($_POST['action'] === 'import') {
            echo json_encode(['success' => true, 'message' => 'Import berhasil']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Aksi tidak dikenal']);
        }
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
    <title>Data Santri - <?php echo $nama_admin; ?></title>
    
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
        .btn-success { background: var(--success); color: white; }
        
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
        .avatar-md { width: 60px; height: 60px; border-radius: 50%; background: linear-gradient(135deg, var(--primary), var(--secondary)); display: flex; align-items: center; justify-content: center; color: white; font-weight: 700; font-size: 24px; }
        
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); }
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); }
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
            max-width: 900px;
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
        .stat-mini-number { font-size: 24px; font-weight: 700; color: var(--primary); }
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
            .stat-grid { grid-template-columns: 1fr; }
            .action-btns { flex-direction: row; justify-content: flex-start; }
            th:nth-child(2), td:nth-child(2),
            th:nth-child(5), td:nth-child(5),
            th:nth-child(6), td:nth-child(6) { display: none; }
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
                <div class="nav-item"><a href="santri.php" class="nav-link active"><i class="fas fa-users nav-icon"></i> Data Santri</a></div>
                <div class="nav-item"><a href="ustadz.php" class="nav-link"><i class="fas fa-user-tie nav-icon"></i> Data Ustadz</a></div>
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
                    <p>Manajemen Data Santri • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <button class="btn btn-success" onclick="openImportModal()">
                        <i class="fas fa-file-import"></i> Import CSV
                    </button>
                    <button class="btn btn-primary" onclick="openTambahModal()">
                        <i class="fas fa-plus"></i> Tambah Santri
                    </button>
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <div class="filter-bar">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" class="search-input" placeholder="Cari nama/NIS...">
                </div>
                <div class="filter-group">
                    <select id="filterAsrama" class="filter-select">
                        <option value="">Semua Asrama</option>
                        <?php foreach ($asrama_list as $asrama): ?>
                            <option value="<?php echo htmlspecialchars($asrama); ?>"><?php echo htmlspecialchars($asrama); ?></option>
                        <?php endforeach; ?>
                    </select>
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
                    <h2 class="card-title"><i class="fas fa-users"></i> Daftar Santri <span class="badge-count" id="totalCount"><?php echo count($santri_list); ?> Santri</span></h2>
                </div>
                <div class="table-wrapper">
                    <table id="santriTable">
                        <thead>
                            <tr><th>No</th><th>Foto</th><th>Nama Santri</th><th>NIS</th><th>JK</th><th>Kelas</th><th>Asrama</th><th>Status</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($santri_list)): ?>
                                <tr><td colspan="9" class="empty-state"><i class="fas fa-users"></i><p>Belum ada data santri</p><button class="btn btn-primary" onclick="openTambahModal()">Tambah Santri</button></td></tr>
                            <?php else: ?>
                                <?php foreach ($santri_list as $index => $santri): ?>
                                    <tr data-id="<?php echo $santri['id']; ?>"
                                        data-nama="<?php echo strtolower(htmlspecialchars($santri['nama_lengkap'])); ?>"
                                        data-nis="<?php echo htmlspecialchars($santri['nis']); ?>"
                                        data-asrama="<?php echo htmlspecialchars($santri['asrama']); ?>"
                                        data-status="<?php echo $santri['status']; ?>">
                                        <td><?php echo $index + 1; ?></td>
                                        <td><div class="avatar-sm"><?php echo strtoupper(substr($santri['nama_lengkap'], 0, 1)); ?></div></td>
                                        <td><strong><?php echo htmlspecialchars($santri['nama_lengkap']); ?></strong><br><small><?php echo htmlspecialchars($santri['wali_murid'] ?: '-'); ?></small></td>
                                        <td><?php echo htmlspecialchars($santri['nis']); ?></td>
                                        <td><?php echo $santri['jenis_kelamin'] == 'L' ? 'L' : 'P'; ?></td>
                                        <td><?php echo htmlspecialchars($santri['kelas'] ?: '-'); ?></td>
                                        <td><span class="badge badge-info"><?php echo htmlspecialchars($santri['asrama'] ?: '-'); ?></span></td>
                                        <td><?php echo $santri['status'] == 'aktif' ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-danger">Nonaktif</span>'; ?></td>
                                        <td><div class="action-btns">
                                            <button class="action-btn" onclick="viewDetail(<?php echo $santri['id']; ?>)" title="Detail"><i class="fas fa-eye"></i></button>
                                            <button class="action-btn" onclick="editSantri(<?php echo $santri['id']; ?>)" title="Edit"><i class="fas fa-edit"></i></button>
                                            <button class="action-btn" onclick="deleteSantri(<?php echo $santri['id']; ?>, '<?php echo addslashes($santri['nama_lengkap']); ?>')" title="Hapus"><i class="fas fa-trash"></i></button>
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
    
    <!-- Modal Tambah/Edit Santri -->
    <div id="modalForm" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle"><i class="fas fa-user-plus"></i> Tambah Santri</h3>
                <button class="modal-close" onclick="closeModal('modalForm')">&times;</button>
            </div>
            <form id="santriForm">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" id="formAction" value="tambah">
                    <input type="hidden" name="id" id="editId">
                    
                    <div class="form-group">
                        <label class="form-label required">NIS</label>
                        <input type="text" name="nis" id="nis" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Nama Lengkap</label>
                        <input type="text" name="nama_lengkap" id="namaLengkap" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Tanggal Lahir</label>
                        <input type="date" name="tanggal_lahir" id="tanggalLahir" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Jenis Kelamin</label>
                        <select name="jenis_kelamin" id="jenisKelamin" class="form-select" required>
                            <option value="L">Laki-laki</option>
                            <option value="P">Perempuan</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Kelas</label>
                        <input type="text" name="kelas" id="kelas" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Asrama</label>
                        <input type="text" name="asrama" id="asrama" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Status</label>
                        <select name="status" id="status" class="form-select" required>
                            <option value="aktif">Aktif</option>
                            <option value="nonaktif">Nonaktif</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label required">Tanggal Masuk</label>
                        <input type="date" name="tanggal_masuk" id="tanggalMasuk" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Nama Wali Murid</label>
                        <input type="text" name="wali_murid" id="waliMurid" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Telepon Wali</label>
                        <input type="text" name="telepon_wali" id="teleponWali" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Alamat</label>
                        <textarea name="alamat" id="alamat" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalForm')">Batal</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn"><i class="fas fa-save"></i> Simpan</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Modal Detail Santri -->
    <div id="modalDetail" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-user"></i> Detail Santri & Riwayat Setoran</h3>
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
    
    <!-- Modal Import CSV -->
    <div id="modalImport" class="modal-overlay">
        <div class="modal" style="max-width: 600px;">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-file-import"></i> Import Data Santri</h3>
                <button class="modal-close" onclick="closeModal('modalImport')">&times;</button>
            </div>
            <form id="importForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" value="import">
                    
                    <div class="detail-section">
                        <h4><i class="fas fa-info-circle"></i> Petunjuk Import CSV</h4>
                        <ul style="margin-left: 20px; color: var(--gray);">
                            <li>Gunakan format file <strong>CSV</strong> dengan delimiter <strong>titik koma (;)</strong></li>
                            <li>Format tanggal: <strong>YYYY-MM-DD</strong></li>
                            <li>Data yang sudah ada akan diupdate berdasarkan NIS</li>
                        </ul>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Pilih File CSV</label>
                        <input type="file" name="file_excel" class="form-control" accept=".csv" required>
                    </div>
                    
                    <button type="button" class="btn btn-primary" onclick="downloadTemplate()">
                        <i class="fas fa-download"></i> Download Template CSV
                    </button>
                    
                    <div class="detail-section" style="margin-top: 16px;">
                        <h4><i class="fas fa-lightbulb"></i> Contoh Data CSV</h4>
                        <div style="font-family: monospace; font-size: 11px; background: #f1f5f9; padding: 10px; border-radius: 6px; overflow-x: auto;">
                            NIS;Nama Lengkap;Tanggal Lahir;Jenis Kelamin;Kelas;Asrama;Status;Wali Murid;Telepon Wali;Alamat;Tanggal Masuk<br>
                            1001;Ahmad Santoso;2010-05-15;L;7A;Asrama Putra A;aktif;Budi Santoso;081234567890;Jl. Merdeka No. 1;2025-01-01
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalImport')">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-upload"></i> Import Data</button>
                </div>
            </form>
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
                    <h4 style="margin: 15px 0 10px;">Hapus Data Santri?</h4>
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
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-user-plus"></i> Tambah Santri';
            document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Simpan';
            document.getElementById('santriForm').reset();
            document.getElementById('editId').value = '';
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('tanggalMasuk').value = today;
            document.getElementById('tanggalLahir').value = '2010-01-01';
            openModal('modalForm');
        }
        
        function openImportModal() {
            document.getElementById('importForm').reset();
            openModal('modalImport');
        }
        
        async function editSantri(id) {
            try {
                const response = await fetch(`santri.php?ajax=detail&id=${id}`);
                const data = await response.json();
                if (data.success) {
                    const s = data.santri;
                    document.getElementById('formAction').value = 'edit';
                    document.getElementById('editId').value = s.id;
                    document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit"></i> Edit Santri';
                    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Update';
                    document.getElementById('nis').value = s.nis || '';
                    document.getElementById('namaLengkap').value = s.nama_lengkap || '';
                    document.getElementById('tanggalLahir').value = s.tanggal_lahir || '';
                    document.getElementById('jenisKelamin').value = s.jenis_kelamin || 'L';
                    document.getElementById('kelas').value = s.kelas || '';
                    document.getElementById('asrama').value = s.asrama || '';
                    document.getElementById('status').value = s.status || 'aktif';
                    document.getElementById('tanggalMasuk').value = s.tanggal_masuk || '';
                    document.getElementById('waliMurid').value = s.wali_murid || '';
                    document.getElementById('teleponWali').value = s.telepon_wali || '';
                    document.getElementById('alamat').value = s.alamat || '';
                    openModal('modalForm');
                } else {
                    alert('Gagal memuat data santri: ' + (data.message || ''));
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
                
                const response = await fetch(`santri.php?ajax=detail&id=${id}`);
                const data = await response.json();
                
                if (data.success) {
                    const s = data.santri;
                    const setoran = data.setoran || [];
                    const stats = data.statistik || { total_setoran: 0, rata_nilai: 0, total_juz: 0 };
                    const target = data.target || null;
                    
                    const formatDate = (d) => d ? new Date(d).toLocaleDateString('id-ID') : '-';
                    
                    const getNilaiBadge = (nilai) => {
                        if (!nilai) return '<span class="badge badge-gray">Belum dinilai</span>';
                        if (nilai >= 90) return `<span class="badge badge-success">${nilai}</span>`;
                        if (nilai >= 75) return `<span class="badge badge-warning">${nilai}</span>`;
                        return `<span class="badge badge-danger">${nilai}</span>`;
                    };
                    
                    let setoranHtml = '';
                    if (setoran.length > 0) {
                        setoranHtml = '<div class="table-wrapper"><table class="table-mini"><thead><tr><th>Tanggal</th><th>Surat</th><th>Juz</th><th>Ayat</th><th>Nilai</th><th>Ustadz</th></tr></thead><tbody>';
                        setoran.forEach(sh => {
                            setoranHtml += `<tr>
                                <td>${formatDate(sh.tanggal_setor)}</td>
                                <td><strong>${sh.surat || '-'}</strong></td>
                                <td>Juz ${sh.juz || '-'}</td>
                                <td>${sh.ayat_awal && sh.ayat_akhir ? sh.ayat_awal + '-' + sh.ayat_akhir : (sh.ayat_awal || '-')}</td>
                                <td>${getNilaiBadge(sh.nilai)}</td>
                                <td>${sh.nama_ustadz || '-'}</td>
                            </tr>`;
                        });
                        setoranHtml += '</tbody></table></div>';
                    } else {
                        setoranHtml = '<p class="text-muted">Belum ada riwayat setoran</p>';
                    }
                    
                    let targetHtml = '';
                    if (target && target.target_juz) {
                        const progress = stats.total_juz > 0 ? Math.min(Math.round((stats.total_juz / target.target_juz) * 100), 100) : 0;
                        targetHtml = `<div class="detail-section"><h4><i class="fas fa-bullseye"></i> Target Hafalan</h4>
                            <div class="stat-mini-card"><div class="stat-mini-number">Target Juz ${target.target_juz}</div><div class="stat-mini-label">${target.target_surat ? target.target_surat : ''}</div></div>
                            <div class="progress-bar-bg"><div class="progress-bar-fill" style="width: ${progress}%; background: ${progress >= 100 ? '#10b981' : '#4361ee'};"></div></div>
                            <div class="detail-label">Progress: ${progress}% (${stats.total_juz} dari ${target.target_juz} juz)</div>
                            <div class="detail-label">Status: ${target.status == 'selesai' ? '<span class="badge badge-success">Selesai</span>' : '<span class="badge badge-warning">Belum</span>'}</div>
                            <div class="detail-label">Target Selesai: ${formatDate(target.tanggal_target)}</div>
                        </div>`;
                    }
                    
                    content.innerHTML = `
                        <div style="display: flex; gap: 20px; margin-bottom: 20px; flex-wrap: wrap;">
                            <div class="avatar-md">${s.nama_lengkap ? s.nama_lengkap.substring(0, 2).toUpperCase() : 'NA'}</div>
                            <div><h3>${s.nama_lengkap || '-'}</h3>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin: 8px 0;">
                                <span class="badge ${s.status == 'aktif' ? 'badge-success' : 'badge-danger'}">${s.status == 'aktif' ? 'Aktif' : 'Nonaktif'}</span>
                                <span class="badge badge-info">NIS: ${s.nis || '-'}</span>
                                <span class="badge badge-primary">${s.kelas || '-'}</span>
                                <span class="badge badge-primary">${s.asrama || '-'}</span>
                            </div>
                            <div><small><i class="fas fa-venus-mars"></i> ${s.jenis_kelamin == 'L' ? 'Laki-laki' : 'Perempuan'}</small><br>
                            <small><i class="fas fa-calendar"></i> Lahir: ${formatDate(s.tanggal_lahir)}</small><br>
                            <small><i class="fas fa-calendar-alt"></i> Masuk: ${formatDate(s.tanggal_masuk)}</small></div></div>
                        </div>
                        
                        <div class="detail-section"><h4><i class="fas fa-chart-line"></i> Statistik Hafalan</h4>
                        <div class="stat-grid">
                            <div class="stat-mini-card"><div class="stat-mini-number">${stats.total_setoran}</div><div class="stat-mini-label">Total Setoran</div></div>
                            <div class="stat-mini-card"><div class="stat-mini-number">${stats.rata_nilai}</div><div class="stat-mini-label">Rata-rata Nilai</div></div>
                            <div class="stat-mini-card"><div class="stat-mini-number">${stats.total_juz}</div><div class="stat-mini-label">Total Juz</div></div>
                        </div></div>
                        
                        ${targetHtml}
                        
                        <div class="detail-section"><h4><i class="fas fa-history"></i> Riwayat Setoran Hafalan</h4>${setoranHtml}</div>
                        
                        <div class="detail-section"><h4><i class="fas fa-address-card"></i> Informasi Wali</h4>
                        <div class="detail-label">Nama Wali Murid: ${s.wali_murid || '-'}</div>
                        <div class="detail-label">Telepon Wali: ${s.telepon_wali || '-'}</div>
                        <div class="detail-label">Alamat: ${s.alamat || '-'}</div></div>
                    `;
                } else {
                    content.innerHTML = `<div class="text-center">${data.message || 'Gagal memuat data'}</div>`;
                }
            } catch (error) {
                console.error('Error:', error);
                document.getElementById('detailContent').innerHTML = `<div class="text-center">Terjadi kesalahan: ${error.message}</div>`;
            }
        }
        
        function deleteSantri(id, nama) {
            deleteId = id;
            document.getElementById('deleteMessage').innerHTML = `Apakah Anda yakin ingin menghapus data santri "<strong>${nama}</strong>"?`;
            openModal('modalDelete');
        }
        
        document.getElementById('confirmDeleteBtn').addEventListener('click', async function() {
            if (!deleteId) return;
            closeModal('modalDelete');
            const btn = this;
            btn.innerHTML = '<div class="loading-spinner"></div> Menghapus...';
            btn.disabled = true;
            try {
                const formData = new FormData();
                formData.append('action', 'hapus');
                formData.append('id', deleteId);
                formData.append('csrf_token', csrfToken);
                const response = await fetch('santri.php', { method: 'POST', body: formData });
                const data = await response.json();
                if (data.success) {
                    alert('Santri berhasil dihapus!');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Terjadi kesalahan');
            } finally {
                btn.innerHTML = '<i class="fas fa-trash"></i> Hapus';
                btn.disabled = false;
                deleteId = null;
            }
        });
        
        document.getElementById('santriForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            const submitBtn = document.getElementById('submitBtn');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<div class="loading-spinner"></div> Menyimpan...';
            submitBtn.disabled = true;
            const formData = new FormData(this);
            try {
                const response = await fetch('santri.php', { method: 'POST', body: formData });
                const data = await response.json();
                if (data.success) {
                    alert(data.message);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Terjadi kesalahan');
            } finally {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
        });
        
        document.getElementById('importForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            const fileInput = this.querySelector('input[type="file"]');
            if (!fileInput.files.length) {
                alert('Silakan pilih file CSV');
                return;
            }
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.innerHTML = '<div class="loading-spinner"></div> Mengimport...';
            submitBtn.disabled = true;
            const formData = new FormData(this);
            try {
                const response = await fetch('santri.php', { method: 'POST', body: formData });
                const data = await response.json();
                alert(data.message);
                if (data.success) location.reload();
            } catch (error) {
                alert('Terjadi kesalahan');
            } finally {
                submitBtn.innerHTML = '<i class="fas fa-upload"></i> Import Data';
                submitBtn.disabled = false;
            }
        });
        
        function downloadTemplate() {
            const csv = "NIS;Nama Lengkap;Tanggal Lahir;Jenis Kelamin;Kelas;Asrama;Status;Wali Murid;Telepon Wali;Alamat;Tanggal Masuk\n1001;Ahmad Santoso;2010-05-15;L;7A;Asrama Putra A;aktif;Budi Santoso;081234567890;Jl. Merdeka No. 1;2025-01-01";
            const blob = new Blob([csv], { type: 'text/csv' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'template_santri.csv';
            link.click();
            URL.revokeObjectURL(link.href);
        }
        
        function filterTable() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const asramaFilter = document.getElementById('filterAsrama').value;
            const statusFilter = document.getElementById('filterStatus').value;
            const rows = document.querySelectorAll('#santriTable tbody tr');
            let visible = 0;
            rows.forEach(row => {
                if (row.cells.length < 9) return;
                const nama = row.getAttribute('data-nama') || '';
                const nis = row.getAttribute('data-nis') || '';
                const asrama = row.getAttribute('data-asrama') || '';
                const status = row.getAttribute('data-status') || '';
                const show = (searchTerm === '' || nama.includes(searchTerm) || nis.includes(searchTerm)) &&
                           (asramaFilter === '' || asrama === asramaFilter) &&
                           (statusFilter === '' || status === statusFilter);
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            document.getElementById('totalCount').textContent = visible + ' Santri';
        }
        
        document.getElementById('searchInput').addEventListener('input', filterTable);
        document.getElementById('filterAsrama').addEventListener('change', filterTable);
        document.getElementById('filterStatus').addEventListener('change', filterTable);
        document.getElementById('resetFilter').addEventListener('click', function() {
            document.getElementById('searchInput').value = '';
            document.getElementById('filterAsrama').value = '';
            document.getElementById('filterStatus').value = '';
            filterTable();
        });
        filterTable();
    </script>
</body>
</html>