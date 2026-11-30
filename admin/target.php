<?php
// hafalan/admin/target.php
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

// Ambil data target hafalan dengan join ke santri
$target_list = [];
$total_target = 0;
$target_selesai = 0;
$target_belum = 0;

try {
    $query = "SELECT th.*, 
                     s.nama_lengkap as nama_santri,
                     s.nis,
                     s.kelas as kelas_santri
              FROM target_hafalan th
              LEFT JOIN santri s ON th.santri_id = s.id
              ORDER BY th.tanggal_target DESC, th.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $target_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $total_target = count($target_list);

    foreach ($target_list as $target) {
        if ($target['status'] == 'selesai') $target_selesai++;
        else $target_belum++;
    }
} catch (Exception $e) {
    $error = "Database error: " . $e->getMessage();
}

// Ambil data santri untuk dropdown
$santri_list = [];
try {
    $query_santri = "SELECT id, nis, nama_lengkap, kelas FROM santri WHERE status = 'aktif' ORDER BY nama_lengkap";
    $stmt_santri = $db->prepare($query_santri);
    $stmt_santri->execute();
    $santri_list = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error_santri = "Error: " . $e->getMessage();
}

// Ambil data kelas
$kelas_list = [];
try {
    $query_kelas = "SELECT DISTINCT kelas FROM santri WHERE kelas IS NOT NULL AND kelas != '' AND status = 'aktif' ORDER BY kelas";
    $stmt_kelas = $db->prepare($query_kelas);
    $stmt_kelas->execute();
    $kelas_list = $stmt_kelas->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($kelas_list)) {
        $kelas_list = ['7', '8', '9'];
    }
} catch (Exception $e) {
    $kelas_list = ['7', '8', '9'];
}

$juz_list = range(1, 30);
$persentase_selesai = $total_target > 0 ? round(($target_selesai / $total_target) * 100) : 0;
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Target Hafalan - <?php echo $nama_admin; ?></title>
    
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
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow);
        }
        .stat-number { font-size: 28px; font-weight: 700; color: var(--dark); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        .stat-icon { font-size: 32px; color: var(--primary); opacity: 0.7; }
        .progress-bar { height: 4px; background: var(--light-gray); border-radius: 2px; margin-top: 10px; overflow: hidden; }
        .progress-fill { height: 100%; background: var(--success); border-radius: 2px; }
        
        /* Filter Bar */
        .filter-bar {
            background: white;
            border-radius: var(--border-radius);
            padding: 16px 20px;
            margin-bottom: 20px;
        }
        .search-box { position: relative; margin-bottom: 16px; }
        .search-box i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--gray); }
        .search-input { padding: 10px 12px 10px 35px; border: 1px solid var(--light-gray); border-radius: 8px; font-size: 13px; width: 100%; }
        .filter-group { display: flex; gap: 12px; flex-wrap: wrap; }
        .filter-select { padding: 8px 12px; border: 1px solid var(--light-gray); border-radius: 8px; font-size: 13px; flex: 1; min-width: 150px; }
        
        /* Card */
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
        
        /* Table */
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th { text-align: left; padding: 14px 16px; background: #f8fafc; font-weight: 600; border-bottom: 1px solid var(--light-gray); }
        td { padding: 12px 16px; border-bottom: 1px solid var(--light-gray); }
        tr:hover { background: #f8fafc; }
        
        /* Badges */
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); }
        
        /* Action Buttons */
        .action-btns { display: flex; gap: 6px; }
        .action-btn {
            width: 32px; height: 32px; border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            border: 1px solid var(--light-gray); background: white;
            cursor: pointer; color: var(--gray);
        }
        .action-btn:hover { border-color: var(--primary); color: var(--primary); }
        
        /* Modal */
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
            max-width: 600px;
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
        .modal-body { padding: 20px; }
        .modal-footer { padding: 16px 20px; border-top: 1px solid var(--light-gray); display: flex; justify-content: flex-end; gap: 10px; }
        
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
        
        /* Detail Section */
        .detail-section {
            background: #f8fafc;
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 16px;
        }
        .detail-section h4 { font-size: 14px; margin-bottom: 12px; color: var(--dark); }
        .detail-label { font-size: 12px; color: var(--gray); margin-bottom: 2px; }
        .detail-value { font-size: 14px; font-weight: 500; margin-bottom: 10px; }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        
        /* Mobile */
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
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: 1fr; }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .card-header { flex-direction: column; align-items: flex-start; }
            .filter-group { flex-direction: column; }
            .filter-select { width: 100%; }
            .modal { width: 95%; }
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
                <div class="nav-item"><a href="ustadz.php" class="nav-link"><i class="fas fa-user-tie nav-icon"></i> Data Ustadz</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link active"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="pengaturan.php" class="nav-link"><i class="fas fa-cog nav-icon"></i> Pengaturan</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo $nama_admin; ?></h1>
                    <p>Manajemen Target Hafalan • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <button class="btn btn-primary" onclick="openTambahModal()">
                        <i class="fas fa-plus"></i> Tambah Target
                    </button>
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div><div class="stat-number"><?php echo $total_target; ?></div><div class="stat-label">Total Target</div></div>
                    <div class="stat-icon"><i class="fas fa-bullseye"></i></div>
                </div>
                <div class="stat-card">
                    <div><div class="stat-number"><?php echo $target_selesai; ?></div><div class="stat-label">Target Selesai</div></div>
                    <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                </div>
                <div class="stat-card">
                    <div><div class="stat-number"><?php echo $target_belum; ?></div><div class="stat-label">Target Belum</div></div>
                    <div class="stat-icon"><i class="fas fa-clock"></i></div>
                </div>
                <div class="stat-card">
                    <div>
                        <div class="stat-number"><?php echo $persentase_selesai; ?>%</div>
                        <div class="stat-label">Progress</div>
                        <div class="progress-bar"><div class="progress-fill" style="width: <?php echo $persentase_selesai; ?>%"></div></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
                </div>
            </div>
            
            <!-- Filter Bar -->
            <div class="filter-bar">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" class="search-input" placeholder="Cari nama santri...">
                </div>
                <div class="filter-group">
                    <select id="filterSantri" class="filter-select">
                        <option value="">Semua Santri</option>
                        <?php foreach ($santri_list as $santri): ?>
                            <option value="<?php echo $santri['id']; ?>"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterKelas" class="filter-select">
                        <option value="">Semua Kelas</option>
                        <?php foreach ($kelas_list as $kelas): ?>
                            <option value="<?php echo htmlspecialchars($kelas); ?>"><?php echo htmlspecialchars($kelas); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterStatus" class="filter-select">
                        <option value="">Semua Status</option>
                        <option value="selesai">Selesai</option>
                        <option value="belum">Belum</option>
                    </select>
                    <button id="resetFilter" class="btn" style="background: #f1f5f9;"><i class="fas fa-redo"></i> Reset</button>
                </div>
            </div>
            
            <!-- Data Table -->
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title"><i class="fas fa-list"></i> Daftar Target Hafalan <span class="badge-count" id="totalCount"><?php echo $total_target; ?> Target</span></h2>
                </div>
                <div class="table-wrapper">
                    <table id="targetTable">
                        <thead>
                            <tr><th>No</th><th>Santri</th><th>Kelas</th><th>Target</th><th>Tanggal Target</th><th>Status</th><th>Aksi</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($target_list)): ?>
                                <tr><td colspan="7" class="empty-state"><i class="fas fa-bullseye"></i><p>Belum ada data target hafalan</p><button class="btn btn-primary" onclick="openTambahModal()" style="margin-top: 10px;"><i class="fas fa-plus"></i> Tambah Target</button></td></tr>
                            <?php else: ?>
                                <?php foreach ($target_list as $index => $target): ?>
                                    <tr data-santri-id="<?php echo $target['santri_id']; ?>"
                                        data-kelas="<?php echo htmlspecialchars($target['kelas_santri']); ?>"
                                        data-status="<?php echo $target['status']; ?>">
                                        <td><?php echo $index + 1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($target['nama_santri']); ?></strong><br><small><?php echo htmlspecialchars($target['nis']); ?></small></td>
                                        <td><span class="badge badge-primary"><?php echo htmlspecialchars($target['kelas_santri']); ?></span></td>
                                        <td><span class="badge badge-info"><?php echo $target['target_juz'] ? 'Juz ' . $target['target_juz'] : ''; ?> <?php echo $target['target_surat'] ? ' • ' . htmlspecialchars($target['target_surat']) : ''; ?></span></td>
                                        <td><?php echo date('d/m/Y', strtotime($target['tanggal_target'])); ?></td>
                                        <td><?php echo $target['status'] == 'selesai' ? '<span class="badge badge-success"><i class="fas fa-check-circle"></i> Selesai</span>' : '<span class="badge badge-warning"><i class="fas fa-clock"></i> Belum</span>'; ?></td>
                                        <td><div class="action-btns"><button class="action-btn" onclick="editTarget(<?php echo $target['id']; ?>)"><i class="fas fa-edit"></i></button><button class="action-btn" onclick="deleteTarget(<?php echo $target['id']; ?>, '<?php echo addslashes($target['nama_santri']); ?>')"><i class="fas fa-trash"></i></button></div></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
    
    <!-- ==================== MODAL TAMBAH/EDIT ==================== -->
    <div id="modalForm" class="modal-overlay">
        <div class="modal">
            <div class="modal-header">
                <h3 class="modal-title" id="modalTitle"><i class="fas fa-plus"></i> Tambah Target</h3>
                <button class="modal-close" onclick="closeModal('modalForm')">&times;</button>
            </div>
            <form id="targetForm">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                    <input type="hidden" name="action" id="formAction" value="tambah">
                    <input type="hidden" name="id" id="editId">
                    
                    <div class="form-group">
                        <label class="form-label required">Pilih Santri</label>
                        <select name="santri_id" id="santriId" class="form-select" required>
                            <option value="">Pilih Santri</option>
                            <?php foreach ($santri_list as $santri): ?>
                                <option value="<?php echo $santri['id']; ?>"><?php echo htmlspecialchars($santri['nama_lengkap'] . ' (' . $santri['nis'] . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Target Juz</label>
                        <select name="target_juz" id="targetJuz" class="form-select" required>
                            <option value="">Pilih Juz</option>
                            <?php for ($i = 1; $i <= 30; $i++): ?>
                                <option value="<?php echo $i; ?>">Juz <?php echo $i; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Target Surat (Opsional)</label>
                        <input type="text" name="target_surat" id="targetSurat" class="form-control" placeholder="Contoh: Al-Baqarah">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Tanggal Target</label>
                        <input type="date" name="tanggal_target" id="tanggalTarget" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label required">Status</label>
                        <select name="status" id="statusTarget" class="form-select" required>
                            <option value="belum">Belum</option>
                            <option value="selesai">Selesai</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalForm')">Batal</button>
                    <button type="submit" class="btn btn-primary" id="submitBtn"><i class="fas fa-save"></i> Simpan</button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        const csrfToken = '<?php echo $csrf_token; ?>';
        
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
        
        function openModal(id) {
            document.getElementById(id).classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
            document.body.style.overflow = 'auto';
        }
        
        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) closeModal(this.id);
            });
        });
        
        function openTambahModal() {
            document.getElementById('formAction').value = 'tambah';
            document.getElementById('modalTitle').innerHTML = '<i class="fas fa-plus"></i> Tambah Target';
            document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Simpan';
            document.getElementById('targetForm').reset();
            document.getElementById('editId').value = '';
            
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 7);
            document.getElementById('tanggalTarget').value = tomorrow.toISOString().split('T')[0];
            
            openModal('modalForm');
        }
        
        async function editTarget(id) {
            try {
                const response = await fetch(`get_target_detail.php?id=${id}`);
                const data = await response.json();
                if (data.success && data.target) {
                    const t = data.target;
                    document.getElementById('formAction').value = 'edit';
                    document.getElementById('editId').value = t.id;
                    document.getElementById('modalTitle').innerHTML = '<i class="fas fa-edit"></i> Edit Target';
                    document.getElementById('submitBtn').innerHTML = '<i class="fas fa-save"></i> Update';
                    document.getElementById('santriId').value = t.santri_id;
                    document.getElementById('targetJuz').value = t.target_juz;
                    document.getElementById('targetSurat').value = t.target_surat || '';
                    document.getElementById('tanggalTarget').value = t.tanggal_target;
                    document.getElementById('statusTarget').value = t.status;
                    openModal('modalForm');
                } else {
                    alert('Gagal memuat data target');
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Terjadi kesalahan');
            }
        }
        
        function deleteTarget(id, nama) {
            if (confirm(`Hapus target untuk santri ${nama}?`)) {
                fetch(`proses_target.php?action=hapus&id=${id}&csrf_token=${csrfToken}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            alert('Target berhasil dihapus!');
                            location.reload();
                        } else {
                            alert('Error: ' + data.message);
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        alert('Terjadi kesalahan');
                    });
            }
        }
        
        document.getElementById('targetForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const submitBtn = document.getElementById('submitBtn');
            const originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-pulse"></i> Menyimpan...';
            submitBtn.disabled = true;
            
            const formData = new FormData(this);
            
            try {
                const response = await fetch('proses_target.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                
                if (data.success) {
                    alert(data.message || 'Data berhasil disimpan!');
                    location.reload();
                } else {
                    alert('Error: ' + (data.message || 'Gagal menyimpan data'));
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
            const santriFilter = document.getElementById('filterSantri').value;
            const kelasFilter = document.getElementById('filterKelas').value;
            const statusFilter = document.getElementById('filterStatus').value;
            const rows = document.querySelectorAll('#targetTable tbody tr[data-santri-id]');
            let visible = 0;
            
            rows.forEach(row => {
                const santriId = row.getAttribute('data-santri-id');
                const kelas = row.getAttribute('data-kelas');
                const status = row.getAttribute('data-status');
                const text = row.textContent.toLowerCase();
                const matchSearch = searchTerm === '' || text.includes(searchTerm);
                const matchSantri = santriFilter === '' || santriId === santriFilter;
                const matchKelas = kelasFilter === '' || kelas === kelasFilter;
                const matchStatus = statusFilter === '' || status === statusFilter;
                const show = matchSearch && matchSantri && matchKelas && matchStatus;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            document.getElementById('totalCount').textContent = visible + ' Target';
        }
        
        document.getElementById('searchInput').addEventListener('input', filterTable);
        document.getElementById('filterSantri').addEventListener('change', filterTable);
        document.getElementById('filterKelas').addEventListener('change', filterTable);
        document.getElementById('filterStatus').addEventListener('change', filterTable);
        document.getElementById('resetFilter').addEventListener('click', function() {
            document.getElementById('searchInput').value = '';
            document.getElementById('filterSantri').value = '';
            document.getElementById('filterKelas').value = '';
            document.getElementById('filterStatus').value = '';
            filterTable();
        });
        
        filterTable();
    </script>
</body>
</html>