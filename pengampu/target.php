<?php
session_start();

// Cek role dan login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'pengampu') {
    header("Location: ../auth/login.php");
    exit();
}

// Include database untuk data
require_once '../config/database.php';
$database = new Database();
$db = $database->getConnection();

// Ambil data ustadz
$query = $db->prepare("SELECT * FROM ustadz WHERE user_id = ?");
$query->execute([$_SESSION['user_id']]);
$ustadz = $query->fetch();

if (!$ustadz) {
    header("Location: target.php");
    exit();
}

// Handle form actions
$message = '';
$message_type = '';

// Handle form submission untuk tambah target
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_target') {
    $santri_id = $_POST['santri_id'];
    $bulan = $_POST['bulan'];
    $target_surat = $_POST['target_surat'];
    $target_juz = $_POST['target_juz'] ?? null;
    
    // Validasi
    $errors = [];
    if (empty($santri_id)) $errors[] = "Santri harus dipilih";
    if (empty($bulan)) $errors[] = "Bulan harus dipilih";
    if (empty($target_surat)) $errors[] = "Target surat harus diisi";
    
    if (empty($errors)) {
        try {
            // Cek apakah target sudah ada
            $query_check = $db->prepare("
                SELECT id FROM target_hafalan 
                WHERE santri_id = ? AND DATE_FORMAT(tanggal_target, '%Y-%m') = ? AND target_surat = ?
            ");
            $query_check->execute([$santri_id, $bulan, $target_surat]);
            $existing_target = $query_check->fetch();
            
            if ($existing_target) {
                $message = "Target hafalan untuk santri ini pada bulan yang sama sudah ada";
                $message_type = "warning";
            } else {
                $query_insert = $db->prepare("
                    INSERT INTO target_hafalan 
                    (kelas_id, santri_id, target_juz, target_surat, tanggal_target, status)
                    VALUES (NULL, ?, ?, ?, ?, 'belum')
                ");
                
                $success = $query_insert->execute([
                    $santri_id,
                    $target_juz,
                    $target_surat,
                    $bulan . '-01'
                ]);
                
                if ($success) {
                    $message = "Target hafalan berhasil ditambahkan!";
                    $message_type = "success";
                    $_POST = [];
                } else {
                    $message = "Gagal menambahkan target hafalan";
                    $message_type = "danger";
                }
            }
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = "danger";
        }
    } else {
        $message = implode("<br>", $errors);
        $message_type = "danger";
    }
}

// Handle update status target
if (isset($_GET['update_status']) && isset($_GET['id'])) {
    $target_id = $_GET['id'];
    $status = $_GET['update_status'];
    
    $valid_statuses = ['belum', 'selesai'];
    if (in_array($status, $valid_statuses)) {
        $query_update = $db->prepare("UPDATE target_hafalan SET status = ? WHERE id = ?");
        $success = $query_update->execute([$status, $target_id]);
        
        if ($success) {
            $message = "Status target berhasil diperbarui!";
            $message_type = "success";
        } else {
            $message = "Gagal memperbarui status target";
            $message_type = "danger";
        }
    }
}

// Handle delete target
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $target_id = $_GET['delete'];
    
    $query_delete = $db->prepare("DELETE FROM target_hafalan WHERE id = ?");
    $success = $query_delete->execute([$target_id]);
    
    if ($success) {
        $message = "Target hafalan berhasil dihapus!";
        $message_type = "success";
    } else {
        $message = "Gagal menghapus target hafalan";
        $message_type = "danger";
    }
}

// Handle filter
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter_bulan = isset($_GET['bulan']) ? $_GET['bulan'] : date('Y-m');
$filter_status = isset($_GET['status']) ? $_GET['status'] : '';
$filter_santri = isset($_GET['santri']) ? $_GET['santri'] : '';

// Build query dengan filter
$sql = "SELECT th.*, s.nama_lengkap as nama_santri, s.nis, s.kelas,
               COUNT(sh.id) as jumlah_setoran,
               SUM(CASE WHEN sh.surat = th.target_surat THEN 1 ELSE 0 END) as setoran_surat_target
        FROM target_hafalan th
        LEFT JOIN santri s ON th.santri_id = s.id
        LEFT JOIN setoran_hafalan sh ON th.santri_id = sh.santri_id 
            AND DATE_FORMAT(sh.tanggal_setor, '%Y-%m') = DATE_FORMAT(th.tanggal_target, '%Y-%m')
        WHERE th.santri_id IN (
            SELECT s.id FROM santri s 
            LEFT JOIN kelas k ON s.kelas = k.nama_kelas 
            WHERE (k.ustadz_id = ? OR s.status = 'aktif') AND s.status = 'aktif'
        )";
        
$params = [$ustadz['id']];

if (!empty($search)) {
    $sql .= " AND (th.target_surat LIKE ? OR s.nama_lengkap LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($filter_bulan)) {
    $sql .= " AND DATE_FORMAT(th.tanggal_target, '%Y-%m') = ?";
    $params[] = $filter_bulan;
}

if (!empty($filter_status) && $filter_status !== 'all') {
    $sql .= " AND th.status = ?";
    $params[] = $filter_status;
}

if (!empty($filter_santri) && $filter_santri !== 'all') {
    $sql .= " AND th.santri_id = ?";
    $params[] = $filter_santri;
}

$sql .= " GROUP BY th.id
          ORDER BY th.tanggal_target DESC, th.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$target_list = $stmt->fetchAll();

// Ambil daftar santri untuk filter
$query_santri_filter = $db->prepare("
    SELECT DISTINCT s.id, s.nama_lengkap 
    FROM target_hafalan th
    LEFT JOIN santri s ON th.santri_id = s.id
    WHERE th.santri_id IN (
        SELECT s.id FROM santri s 
        LEFT JOIN kelas k ON s.kelas = k.nama_kelas 
        WHERE (k.ustadz_id = ? OR s.status = 'aktif') AND s.status = 'aktif'
    )
    ORDER BY s.nama_lengkap ASC
");
$query_santri_filter->execute([$ustadz['id']]);
$santri_filter = $query_santri_filter->fetchAll();

// Ambil daftar santri untuk form tambah
$query_santri_list = $db->prepare("
    SELECT s.* FROM santri s 
    LEFT JOIN kelas k ON s.kelas = k.nama_kelas 
    WHERE (k.ustadz_id = ? OR s.status = 'aktif') AND s.status = 'aktif'
    ORDER BY s.nama_lengkap ASC
");
$query_santri_list->execute([$ustadz['id']]);
$santri_list = $query_santri_list->fetchAll();

// Hitung statistik
$total_target = count($target_list);
$selesai_count = 0;
$belum_count = 0;

foreach ($target_list as $target) {
    if ($target['status'] == 'selesai') {
        $selesai_count++;
    } else {
        $belum_count++;
    }
}

// Generate bulan options (6 bulan ke depan)
$bulan_options = [];
for ($i = 0; $i <= 6; $i++) {
    $date = strtotime("+$i months");
    $bulan_options[date('Y-m', $date)] = date('F Y', $date);
}

// Daftar surat Al-Quran
$surat_list = [
    "Al-Fatihah", "Al-Baqarah", "Ali 'Imran", "An-Nisa'", "Al-Ma'idah",
    "Al-An'am", "Al-A'raf", "Al-Anfal", "At-Taubah", "Yunus",
    "Hud", "Yusuf", "Ar-Ra'd", "Ibrahim", "Al-Hijr",
    "An-Nahl", "Al-Isra'", "Al-Kahf", "Maryam", "Taha",
    "Al-Anbiya'", "Al-Hajj", "Al-Mu'minun", "An-Nur", "Al-Furqan",
    "Asy-Syu'ara'", "An-Naml", "Al-Qasas", "Al-'Ankabut", "Ar-Rum",
    "Luqman", "As-Sajdah", "Al-Ahzab", "Saba'", "Fatir",
    "Yasin", "As-Saffat", "Sad", "Az-Zumar", "Ghafir",
    "Fussilat", "Asy-Syura", "Az-Zukhruf", "Ad-Dukhan", "Al-Jasiyah",
    "Al-Ahqaf", "Muhammad", "Al-Fath", "Al-Hujurat", "Qaf",
    "Az-Zariyat", "At-Tur", "An-Najm", "Al-Qamar", "Ar-Rahman",
    "Al-Waqi'ah", "Al-Hadid", "Al-Mujadilah", "Al-Hasyr", "Al-Mumtahanah",
    "As-Saff", "Al-Jumu'ah", "Al-Munafiqun", "At-Taghabun", "At-Talaq",
    "At-Tahrim", "Al-Mulk", "Al-Qalam", "Al-Haqqah", "Al-Ma'arij",
    "Nuh", "Al-Jinn", "Al-Muzzammil", "Al-Muddaththir", "Al-Qiyamah",
    "Al-Insan", "Al-Mursalat", "An-Naba'", "An-Nazi'at", "'Abasa",
    "At-Takwir", "Al-Infitar", "Al-Mutaffifin", "Al-Insyiqaq", "Al-Buruj",
    "At-Tariq", "Al-A'la", "Al-Ghasyiyah", "Al-Fajr", "Al-Balad",
    "Asy-Syams", "Al-Lail", "Ad-Duha", "Asy-Syarh", "At-Tin",
    "Al-'Alaq", "Al-Qadr", "Al-Bayyinah", "Az-Zalzalah", "Al-'Adiyat",
    "Al-Qari'ah", "At-Takathur", "Al-'Asr", "Al-Humazah", "Al-Fil",
    "Quraisy", "Al-Ma'un", "Al-Kausar", "Al-Kafirun", "An-Nasr",
    "Al-Lahab", "Al-Ikhlas", "Al-Falaq", "An-Nas"
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Target Hafalan - Sistem Hafalan Quran</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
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
        
        /* Layout */
        .dashboard-wrapper { display: flex; min-height: 100vh; }
        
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
        
        /* Main Content */
        .main-content { flex: 1; margin-left: 260px; padding: 20px; min-height: 100vh; }
        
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
        .header-title h1 { font-size: 22px; font-weight: 700; margin-bottom: 4px; }
        .header-title p { font-size: 13px; color: var(--gray); }
        .header-actions { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        
        /* Buttons */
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
        .btn-success { background: var(--success); color: white; }
        .btn-success:hover { background: #059669; }
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        .stat-number { font-size: 28px; font-weight: 700; color: var(--primary); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        .stat-icon { font-size: 24px; color: var(--primary); margin-bottom: 8px; }
        
        /* Card */
        .card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
        }
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; margin: 0; }
        .card-body { padding: 20px; }
        
        /* Table dengan Garis Pemisah */
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ddd; padding: 10px 12px; text-align: left; vertical-align: middle; }
        th { background: #f8fafc; font-weight: 600; }
        tr:hover { background: #f8fafc; }
        
        /* Badges */
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); border: 1px solid var(--success); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); border: 1px solid var(--primary); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); border: 1px solid var(--info); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); border: 1px solid var(--warning); }
        .status-selesai { background: rgba(16,185,129,0.1); color: var(--success); border: 1px solid var(--success); }
        .status-belum { background: rgba(245,158,11,0.1); color: var(--warning); border: 1px solid var(--warning); }
        
        /* Progress Bar */
        .progress-custom {
            height: 6px;
            background: var(--light-gray);
            border-radius: 3px;
            overflow: hidden;
        }
        .progress-fill { height: 100%; border-radius: 3px; }
        .progress-fill.success { background: var(--success); }
        .progress-fill.warning { background: var(--warning); }
        
        /* Santri Info */
        .santri-info { display: flex; align-items: center; gap: 10px; }
        .santri-avatar {
            width: 36px; height: 36px; border-radius: 50%;
            background: var(--primary); color: white;
            display: flex; align-items: center; justify-content: center;
            font-weight: 600; font-size: 14px;
            flex-shrink: 0;
        }
        .santri-details .name { font-weight: 600; margin-bottom: 2px; }
        .santri-details .info { font-size: 11px; color: var(--gray); }
        
        /* Action Buttons */
        .action-btns { display: flex; gap: 6px; flex-wrap: wrap; }
        .action-btn {
            width: 32px; height: 32px; border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            border: 1px solid var(--light-gray);
            background: white;
            cursor: pointer;
            color: var(--gray);
            text-decoration: none;
        }
        .action-btn:hover { border-color: var(--primary); color: var(--primary); }
        
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }
        .modal.show {
            display: flex;
        }
        .modal-container {
            background: white;
            border-radius: var(--border-radius);
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
        }
        .modal-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .modal-title { font-size: 18px; font-weight: 600; margin: 0; }
        .modal-close { background: none; border: none; color: white; font-size: 20px; cursor: pointer; }
        .modal-body { padding: 20px; }
        .modal-footer {
            padding: 16px 20px;
            border-top: 1px solid var(--light-gray);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        /* Form */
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
        
        .row { display: flex; flex-wrap: wrap; margin: 0 -8px; }
        .col { padding: 0 8px; flex: 1; min-width: 150px; }
        
        /* Filter Group */
        .filter-group { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
        .filter-select {
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
            flex: 1;
            min-width: 120px;
        }
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: rgba(16,185,129,0.1); color: var(--success); border-left: 4px solid var(--success); }
        .alert-danger { background: rgba(230,57,70,0.1); color: var(--danger); border-left: 4px solid var(--danger); }
        .alert-warning { background: rgba(245,158,11,0.1); color: var(--warning); border-left: 4px solid var(--warning); }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray); }
        
        /* Mobile Menu Toggle */
        .mobile-menu-toggle {
            position: fixed; top: 16px; left: 16px; z-index: 1100;
            width: 40px; height: 40px; border-radius: 8px;
            background: var(--primary); color: white; border: none;
            cursor: pointer; display: none; font-size: 18px;
        }
        
        /* Responsive */
        @media (max-width: 992px) {
            .mobile-menu-toggle { display: flex; align-items: center; justify-content: center; }
            .sidebar { transform: translateX(-100%); transition: transform 0.3s ease; }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .filter-group { flex-direction: column; }
            .filter-select { width: 100%; }
            .row { flex-direction: column; }
            .col { margin-bottom: 12px; }
            .action-btns { flex-direction: row; }
            .card-header { flex-direction: column; align-items: flex-start; }
            th:nth-child(4), td:nth-child(4),
            th:nth-child(5), td:nth-child(5) { display: none; }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
            .modal-container { width: 95%; }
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
                <small>Ustadz / Pengampu</small>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-item"><a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-users nav-icon"></i> Data Santri</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link active"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="profile.php" class="nav-link"><i class="fas fa-user-cog nav-icon"></i> Profile</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1>Target Hafalan</h1>
                    <p>Kelola target hafalan santri yang Anda bimbing</p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Message Alert -->
            <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type == 'success' ? 'check-circle' : ($message_type == 'warning' ? 'exclamation-triangle' : 'exclamation-circle'); ?>"></i> <?php echo $message; ?>
            </div>
            <?php endif; ?>
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-bullseye"></i></div><div class="stat-number"><?php echo $total_target; ?></div><div class="stat-label">Total Target</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-check-circle"></i></div><div class="stat-number"><?php echo $selesai_count; ?></div><div class="stat-label">Target Selesai</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-clock"></i></div><div class="stat-number"><?php echo $belum_count; ?></div><div class="stat-label">Belum Selesai</div></div>
            </div>
            
            <!-- Filter -->
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-filter"></i> Filter Target</h3></div>
                <div class="card-body">
                    <form method="GET" action="">
                        <div class="row">
                            <div class="col">
                                <input type="text" class="form-control" name="search" placeholder="Cari nama santri atau surat..." value="<?php echo htmlspecialchars($search); ?>">
                            </div>
                            <div class="col">
                                <select class="form-select" name="bulan">
                                    <?php foreach ($bulan_options as $value => $label): ?>
                                        <option value="<?php echo $value; ?>" <?php echo $filter_bulan == $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col">
                                <select class="form-select" name="status">
                                    <option value="all" <?php echo $filter_status == 'all' || $filter_status == '' ? 'selected' : ''; ?>>Semua Status</option>
                                    <option value="selesai" <?php echo $filter_status == 'selesai' ? 'selected' : ''; ?>>Selesai</option>
                                    <option value="belum" <?php echo $filter_status == 'belum' ? 'selected' : ''; ?>>Belum</option>
                                </select>
                            </div>
                            <div class="col">
                                <select class="form-select" name="santri">
                                    <option value="all" <?php echo $filter_santri == 'all' || $filter_santri == '' ? 'selected' : ''; ?>>Semua Santri</option>
                                    <?php foreach ($santri_filter as $santri): ?>
                                        <option value="<?php echo $santri['id']; ?>" <?php echo $filter_santri == $santri['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($santri['nama_lengkap']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col">
                                <div class="filter-group" style="margin-top: 0;">
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
                                    <a href="target.php" class="btn btn-outline"><i class="fas fa-redo"></i> Reset</a>
                                    <button type="button" class="btn btn-success" onclick="openModal()"><i class="fas fa-plus"></i> Tambah Target</button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Data Table -->
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-list"></i> Daftar Target Hafalan <span class="badge badge-primary" style="margin-left: 10px;"><?php echo $total_target; ?> Target</span></h3></div>
                <div class="card-body">
                    <?php if ($total_target > 0): ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>No</th><th>Santri</th><th>Bulan</th><th>Target Surat</th><th>Juz</th><th>Progress</th><th>Status</th><th>Aksi</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($target_list as $index => $target): 
                                    $progress = ($target['status'] == 'selesai') ? 100 : (($target['setoran_surat_target'] > 0) ? 100 : 0);
                                    $progressClass = ($target['status'] == 'selesai') ? 'success' : 'warning';
                                ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td>
                                        <div class="santri-info">
                                            <div class="santri-avatar"><?php echo strtoupper(substr($target['nama_santri'], 0, 1)); ?></div>
                                            <div class="santri-details">
                                                <div class="name"><?php echo htmlspecialchars($target['nama_santri']); ?></div>
                                                <div class="info">NIS: <?php echo $target['nis']; ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td><strong><?php echo date('F Y', strtotime($target['tanggal_target'])); ?></strong></td>
                                    <td><span class="badge badge-primary"><?php echo htmlspecialchars($target['target_surat']); ?></span></td>
                                    <td><?php echo $target['target_juz'] ? '<span class="badge badge-info">Juz ' . $target['target_juz'] . '</span>' : '-'; ?></td>
                                    <td>
                                        <div style="min-width: 100px;">
                                            <div class="progress-custom">
                                                <div class="progress-fill <?php echo $progressClass; ?>" style="width: <?php echo $progress; ?>%"></div>
                                            </div>
                                            <small class="text-muted"><?php echo $progress; ?>%</small>
                                        </div>
                                    </td>
                                    <td>
                                        <a href="?update_status=<?php echo $target['status'] == 'selesai' ? 'belum' : 'selesai'; ?>&id=<?php echo $target['id']; ?>" class="status-<?php echo $target['status']; ?> badge" style="text-decoration: none;">
                                            <i class="fas fa-<?php echo $target['status'] == 'selesai' ? 'check-circle' : 'clock'; ?>"></i>
                                            <?php echo $target['status'] == 'selesai' ? 'Selesai' : 'Belum'; ?>
                                        </a>
                                     </div>
                                    <td>
                                        <div class="action-btns">
                                            <a href="?delete=<?php echo $target['id']; ?>" class="action-btn" title="Hapus" onclick="return confirm('Yakin ingin menghapus target ini?')"><i class="fas fa-trash"></i></a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-bullseye"></i>
                        <p>Belum ada data target hafalan</p>
                        <button class="btn btn-primary" onclick="openModal()">Tambah Target</button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
    
    <!-- Modal Tambah -->
    <div id="modalTambah" class="modal">
        <div class="modal-container">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-plus-circle"></i> Tambah Target Hafalan</h3>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            <form method="POST" action="" id="formTambah">
                <input type="hidden" name="action" value="add_target">
                <div class="modal-body">
                    <div class="form-group">
                        <label class="form-label required">Santri</label>
                        <select name="santri_id" class="form-select" required>
                            <option value="">Pilih Santri</option>
                            <?php foreach ($santri_list as $santri): ?>
                                <option value="<?php echo $santri['id']; ?>"><?php echo htmlspecialchars($santri['nama_lengkap'] . ' (' . $santri['nis'] . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Bulan Target</label>
                        <select name="bulan" class="form-select" required>
                            <option value="">Pilih Bulan</option>
                            <?php foreach ($bulan_options as $value => $label): ?>
                                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Target Surat</label>
                        <select name="target_surat" class="form-select" required>
                            <option value="">Pilih Surat</option>
                            <?php foreach ($surat_list as $surat): ?>
                                <option value="<?php echo htmlspecialchars($surat); ?>"><?php echo htmlspecialchars($surat); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Target Juz</label>
                        <select name="target_juz" class="form-select">
                            <option value="">Tidak Ditentukan</option>
                            <?php for ($i = 1; $i <= 30; $i++): ?>
                                <option value="<?php echo $i; ?>">Juz <?php echo $i; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal()">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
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
        
        function openModal() {
            document.getElementById('modalTambah').classList.add('show');
            document.getElementById('formTambah').reset();
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal() {
            document.getElementById('modalTambah').classList.remove('show');
            document.body.style.overflow = 'auto';
        }
        
        // Close modal when clicking outside
        document.getElementById('modalTambah').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        document.getElementById('formTambah')?.addEventListener('submit', function(e) {
            const santri = document.querySelector('select[name="santri_id"]').value;
            const bulan = document.querySelector('select[name="bulan"]').value;
            const surat = document.querySelector('select[name="target_surat"]').value;
            
            if (!santri) {
                e.preventDefault();
                alert('Santri harus dipilih');
                return false;
            }
            if (!bulan) {
                e.preventDefault();
                alert('Bulan target harus dipilih');
                return false;
            }
            if (!surat) {
                e.preventDefault();
                alert('Target surat harus dipilih');
                return false;
            }
            return true;
        });
    </script>
</body>
</html>