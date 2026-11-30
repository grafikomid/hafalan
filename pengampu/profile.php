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

// Ambil data ustadz dengan query yang benar
$query = $db->prepare("SELECT u.*, us.email, us.username FROM ustadz u 
                       LEFT JOIN users us ON u.user_id = us.id 
                       WHERE u.user_id = ?");
$query->execute([$_SESSION['user_id']]);
$ustadz = $query->fetch();

if (!$ustadz) {
    // Jika belum ada data ustadz, buat data dummy
    $ustadz = [
        'id' => 0,
        'user_id' => $_SESSION['user_id'],
        'nama_lengkap' => $_SESSION['nama_lengkap'] ?? 'Ustadz',
        'kode_ustadz' => '',
        'telepon' => '',
        'spesialisasi' => '',
        'informasi_tambahan' => '',
        'status' => 'aktif',
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
        'email' => $_SESSION['email'] ?? '',
        'username' => $_SESSION['username'] ?? ''
    ];
}

// Handle form actions
$message = '';
$message_type = '';

// Handle update profile
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'update_profile') {
        $nama_lengkap = $_POST['nama_lengkap'];
        $kode_ustadz = $_POST['kode_ustadz'];
        $telepon = $_POST['telepon'];
        $spesialisasi = $_POST['spesialisasi'];
        $informasi_tambahan = $_POST['informasi_tambahan'] ?? '';
        
        try {
            // Cek apakah data ustadz sudah ada
            $check_query = $db->prepare("SELECT id FROM ustadz WHERE user_id = ?");
            $check_query->execute([$_SESSION['user_id']]);
            $existing = $check_query->fetch();
            
            if ($existing) {
                // Update data ustadz yang sudah ada
                $query_update = $db->prepare("
                    UPDATE ustadz 
                    SET nama_lengkap = ?, kode_ustadz = ?, telepon = ?, 
                        spesialisasi = ?, informasi_tambahan = ?, updated_at = NOW()
                    WHERE user_id = ?
                ");
                
                $success = $query_update->execute([
                    $nama_lengkap,
                    $kode_ustadz,
                    $telepon,
                    $spesialisasi,
                    $informasi_tambahan,
                    $_SESSION['user_id']
                ]);
            } else {
                // Insert data ustadz baru
                $query_insert = $db->prepare("
                    INSERT INTO ustadz 
                    (user_id, nama_lengkap, kode_ustadz, telepon, spesialisasi, 
                     informasi_tambahan, status, created_at, updated_at) 
                    VALUES (?, ?, ?, ?, ?, ?, 'aktif', NOW(), NOW())
                ");
                
                $success = $query_insert->execute([
                    $_SESSION['user_id'],
                    $nama_lengkap,
                    $kode_ustadz,
                    $telepon,
                    $spesialisasi,
                    $informasi_tambahan
                ]);
            }
            
            // Update session nama
            $_SESSION['nama_lengkap'] = $nama_lengkap;
            
            if ($success) {
                $message = "Profil berhasil diperbarui!";
                $message_type = "success";
                
                // Refresh data
                $query->execute([$_SESSION['user_id']]);
                $ustadz = $query->fetch();
                
                if (!$ustadz) {
                    $ustadz = [
                        'nama_lengkap' => $nama_lengkap,
                        'kode_ustadz' => $kode_ustadz,
                        'telepon' => $telepon,
                        'spesialisasi' => $spesialisasi,
                        'informasi_tambahan' => $informasi_tambahan,
                        'email' => $_SESSION['email'] ?? '',
                        'username' => $_SESSION['username'] ?? ''
                    ];
                }
            } else {
                $message = "Gagal memperbarui profil";
                $message_type = "danger";
            }
        } catch (Exception $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = "danger";
        }
    }
    
    // Handle update password
    elseif (isset($_POST['action']) && $_POST['action'] === 'update_password') {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        $errors = [];
        
        $query_user = $db->prepare("SELECT password FROM users WHERE id = ?");
        $query_user->execute([$_SESSION['user_id']]);
        $user = $query_user->fetch();
        
        if (!$user) {
            $errors[] = "User tidak ditemukan";
        } elseif (!password_verify($current_password, $user['password'])) {
            $errors[] = "Password saat ini salah";
        }
        
        if (strlen($new_password) < 6) {
            $errors[] = "Password baru minimal 6 karakter";
        }
        
        if ($new_password !== $confirm_password) {
            $errors[] = "Konfirmasi password tidak cocok";
        }
        
        if (empty($errors)) {
            try {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                $query_update_pass = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $success = $query_update_pass->execute([$hashed_password, $_SESSION['user_id']]);
                
                if ($success) {
                    $message = "Password berhasil diperbarui!";
                    $message_type = "success";
                    $_POST['current_password'] = '';
                    $_POST['new_password'] = '';
                    $_POST['confirm_password'] = '';
                } else {
                    $message = "Gagal memperbarui password";
                    $message_type = "danger";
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
}

// Hitung statistik
$ustadz_id = $ustadz['id'] ?? 0;
$stats = [
    'total_santri' => 0,
    'setoran_bulan_ini' => 0,
    'target_selesai' => 0
];

if ($ustadz_id > 0) {
    try {
        $query_stats = $db->prepare("
            SELECT 
                (SELECT COUNT(*) FROM santri s 
                 WHERE s.ustadz_id = ? AND s.status = 'aktif') as total_santri,
                 
                (SELECT COUNT(*) FROM setoran_hafalan 
                 WHERE ustadz_id = ? AND DATE_FORMAT(tanggal_setor, '%Y-%m') = DATE_FORMAT(NOW(), '%Y-%m')) as setoran_bulan_ini,
                 
                (SELECT COUNT(*) FROM target_hafalan th
                 WHERE th.santri_id IN (SELECT id FROM santri WHERE ustadz_id = ?) 
                 AND th.status = 'selesai') as target_selesai
        ");
        
        $query_stats->execute([$ustadz_id, $ustadz_id, $ustadz_id]);
        $stats_result = $query_stats->fetch();
        
        if ($stats_result) {
            $stats = $stats_result;
        }
    } catch (Exception $e) {
        error_log("Error getting stats: " . $e->getMessage());
    }
}

// Format tanggal Indonesia
$hari_indonesia = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$bulan_indonesia = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];
$tanggal_lengkap = $hari_indonesia[date('l')] . ', ' . date('d') . ' ' . $bulan_indonesia[date('F')] . ' ' . date('Y');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Profile - Sistem Hafalan Quran</title>
    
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
        .btn-outline { background: transparent; border: 1px solid var(--danger); color: var(--danger); }
        .btn-outline:hover { background: rgba(230,57,70,0.1); }
        
        /* Profile Card */
        .profile-card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .profile-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            padding: 30px;
            text-align: center;
            color: white;
        }
        .profile-avatar {
            width: 100px;
            height: 100px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary);
            border: 4px solid rgba(255,255,255,0.3);
        }
        .profile-name { font-size: 1.4rem; font-weight: 700; margin-bottom: 4px; }
        .profile-role { font-size: 0.85rem; opacity: 0.9; margin-bottom: 10px; }
        .profile-badge {
            display: inline-block;
            background: rgba(255,255,255,0.2);
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
        }
        .profile-body { padding: 20px; }
        
        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: #f8fafc;
            border-radius: 8px;
            padding: 12px;
            text-align: center;
            border-left: 3px solid var(--primary);
        }
        .stat-number { font-size: 20px; font-weight: 700; color: var(--primary); }
        .stat-label { font-size: 11px; color: var(--gray); margin-top: 4px; }
        
        /* Tabs */
        .tabs {
            display: flex;
            background: white;
            border-radius: var(--border-radius-sm);
            margin-bottom: 20px;
            gap: 4px;
            flex-wrap: wrap;
            border: 1px solid var(--light-gray);
        }
        .tab-btn {
            flex: 1;
            padding: 10px 16px;
            background: none;
            border: none;
            border-radius: var(--border-radius-sm);
            font-weight: 500;
            font-size: 13px;
            cursor: pointer;
            color: var(--gray);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .tab-btn.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        
        /* Form Section */
        .form-section {
            background: #f8fafc;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .form-section h5 {
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 2px solid var(--light-gray);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .form-section h5 i { color: var(--primary); }
        
        /* Form */
        .form-group { margin-bottom: 14px; }
        .form-label { display: block; font-weight: 600; margin-bottom: 5px; font-size: 12px; }
        .form-label.required::after { content: " *"; color: var(--danger); }
        .form-control, .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
        }
        .form-control:focus, .form-select:focus { outline: none; border-color: var(--primary); }
        .form-control:disabled { background: #f1f5f9; color: var(--gray); }
        textarea.form-control { resize: vertical; }
        
        /* Info Item */
        .info-item {
            display: flex;
            padding: 10px 0;
            border-bottom: 1px solid var(--light-gray);
        }
        .info-item:last-child { border-bottom: none; }
        .info-label {
            width: 140px;
            font-weight: 500;
            color: var(--gray);
            font-size: 12px;
            flex-shrink: 0;
        }
        .info-value {
            flex: 1;
            color: var(--dark);
            font-weight: 500;
            font-size: 13px;
        }
        
        /* Row/Col */
        .row { display: flex; flex-wrap: wrap; margin: 0 -8px; }
        .col { padding: 0 8px; flex: 1; min-width: 150px; }
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: rgba(16,185,129,0.1); color: var(--success); border-left: 4px solid var(--success); }
        .alert-danger { background: rgba(230,57,70,0.1); color: var(--danger); border-left: 4px solid var(--danger); }
        
        /* Badge */
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); border: 1px solid var(--success); }
        .badge-primary { background: rgba(67,97,238,0.1); color: var(--primary); border: 1px solid var(--primary); }
        
        /* Progress Bar */
        .progress { height: 4px; background: var(--light-gray); border-radius: 2px; margin-top: 6px; }
        .progress-bar { height: 100%; border-radius: 2px; }
        
        /* Action Buttons */
        .action-buttons { display: flex; justify-content: flex-end; gap: 12px; margin-top: 20px; flex-wrap: wrap; }
        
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
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
        }
        
        @media (max-width: 768px) {
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .tabs { flex-direction: column; }
            .tab-btn { width: 100%; justify-content: flex-start; padding: 10px; }
            .info-item { flex-direction: column; }
            .info-label { width: 100%; margin-bottom: 4px; }
            .row { flex-direction: column; }
            .col { margin-bottom: 12px; }
            .action-buttons { flex-direction: column; }
            .action-buttons .btn { width: 100%; justify-content: center; }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
            .profile-header { padding: 20px; }
            .profile-avatar { width: 80px; height: 80px; font-size: 2rem; }
            .profile-name { font-size: 1.2rem; }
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
                <div class="nav-item"><a href="target.php" class="nav-link"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="profile.php" class="nav-link active"><i class="fas fa-user-cog nav-icon"></i> Profile</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1>Profile Ustadz</h1>
                    <p>Kelola informasi akun dan profil Anda • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Alert Message -->
            <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?>">
                <i class="fas fa-<?php echo $message_type == 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i> <?php echo $message; ?>
            </div>
            <?php endif; ?>
            
            <!-- Profile Card -->
            <div class="profile-card">
                <div class="profile-header">
                    <div class="profile-avatar">
                        <?php echo strtoupper(substr($ustadz['nama_lengkap'] ?? 'U', 0, 1)); ?>
                    </div>
                    <div class="profile-name"><?php echo htmlspecialchars($ustadz['nama_lengkap'] ?? 'Ustadz'); ?></div>
                    <div class="profile-role">Ustadz Pengampu Hafalan</div>
                    <div class="profile-badge">
                        <i class="fas fa-graduation-cap"></i> <?php echo htmlspecialchars($ustadz['spesialisasi'] ?? 'Belum diatur'); ?>
                    </div>
                </div>
                
                <div class="profile-body">
                    <!-- Tabs -->
                    <div class="tabs">
                        <button class="tab-btn active" onclick="showTab('overview')"><i class="fas fa-id-card"></i> Overview</button>
                        <button class="tab-btn" onclick="showTab('edit')"><i class="fas fa-edit"></i> Edit Profile</button>
                        <button class="tab-btn" onclick="showTab('password')"><i class="fas fa-key"></i> Ubah Password</button>
                    </div>
                    
                    <!-- Tab Overview -->
                    <div id="tab-overview" class="tab-content active">
                        <!-- Stats -->
                        <div class="stats-grid">
                            <div class="stat-card"><div class="stat-number"><?php echo $stats['total_santri'] ?? 0; ?></div><div class="stat-label">Santri Aktif</div></div>
                            <div class="stat-card"><div class="stat-number"><?php echo $stats['setoran_bulan_ini'] ?? 0; ?></div><div class="stat-label">Setoran Bulan Ini</div></div>
                            <div class="stat-card"><div class="stat-number"><?php echo $stats['target_selesai'] ?? 0; ?></div><div class="stat-label">Target Selesai</div></div>
                        </div>
                        
                        <!-- Informasi Pribadi -->
                        <div class="form-section">
                            <h5><i class="fas fa-user"></i> Informasi Pribadi</h5>
                            <div class="info-item"><div class="info-label">Nama Lengkap</div><div class="info-value"><?php echo htmlspecialchars($ustadz['nama_lengkap'] ?? '-'); ?></div></div>
                            <div class="info-item"><div class="info-label">Kode Ustadz</div><div class="info-value"><?php echo htmlspecialchars($ustadz['kode_ustadz'] ?? '-'); ?></div></div>
                            <div class="info-item"><div class="info-label">Telepon</div><div class="info-value"><?php echo htmlspecialchars($ustadz['telepon'] ?? '-'); ?></div></div>
                            <div class="info-item"><div class="info-label">Status</div><div class="info-value"><span class="badge badge-success">Aktif</span></div></div>
                        </div>
                        
                        <!-- Informasi Profesional -->
                        <div class="form-section">
                            <h5><i class="fas fa-graduation-cap"></i> Informasi Profesional</h5>
                            <div class="info-item"><div class="info-label">Spesialisasi</div><div class="info-value"><?php echo htmlspecialchars($ustadz['spesialisasi'] ?? '-'); ?></div></div>
                            <div class="info-item"><div class="info-label">Informasi Tambahan</div><div class="info-value"><?php echo nl2br(htmlspecialchars($ustadz['informasi_tambahan'] ?? '-')); ?></div></div>
                            <div class="info-item"><div class="info-label">Bergabung Sejak</div><div class="info-value"><?php echo isset($ustadz['created_at']) && $ustadz['created_at'] ? date('d F Y', strtotime($ustadz['created_at'])) : '-'; ?></div></div>
                        </div>
                        
                        <!-- Informasi Akun -->
                        <div class="form-section">
                            <h5><i class="fas fa-user-circle"></i> Informasi Akun</h5>
                            <div class="info-item"><div class="info-label">Username</div><div class="info-value"><?php echo htmlspecialchars($ustadz['username'] ?? '-'); ?></div></div>
                            <div class="info-item"><div class="info-label">Email</div><div class="info-value"><?php echo htmlspecialchars($ustadz['email'] ?? '-'); ?></div></div>
                            <div class="info-item"><div class="info-label">Role</div><div class="info-value"><span class="badge badge-primary">Ustadz Pengampu</span></div></div>
                        </div>
                    </div>
                    
                    <!-- Tab Edit Profile -->
                    <div id="tab-edit" class="tab-content">
                        <form method="POST" action="" id="editProfileForm">
                            <input type="hidden" name="action" value="update_profile">
                            
                            <div class="form-section">
                                <h5><i class="fas fa-user"></i> Informasi Pribadi</h5>
                                <div class="row">
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label required">Nama Lengkap</label>
                                            <input type="text" class="form-control" name="nama_lengkap" value="<?php echo htmlspecialchars($ustadz['nama_lengkap'] ?? ''); ?>" required>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label">Kode Ustadz</label>
                                            <input type="text" class="form-control" name="kode_ustadz" value="<?php echo htmlspecialchars($ustadz['kode_ustadz'] ?? ''); ?>" placeholder="Contoh: UST001">
                                        </div>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label">Telepon</label>
                                            <input type="text" class="form-control" name="telepon" value="<?php echo htmlspecialchars($ustadz['telepon'] ?? ''); ?>" placeholder="081234567890">
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label">Spesialisasi</label>
                                            <select class="form-select" name="spesialisasi">
                                                <option value="">Pilih Spesialisasi</option>
                                                <option value="Tahfidz" <?php echo ($ustadz['spesialisasi'] ?? '') == 'Tahfidz' ? 'selected' : ''; ?>>Tahfidz</option>
                                                <option value="Tajwid" <?php echo ($ustadz['spesialisasi'] ?? '') == 'Tajwid' ? 'selected' : ''; ?>>Tajwid</option>
                                                <option value="Qira'ah" <?php echo ($ustadz['spesialisasi'] ?? '') == 'Qira\'ah' ? 'selected' : ''; ?>>Qira'ah</option>
                                                <option value="Tafsir" <?php echo ($ustadz['spesialisasi'] ?? '') == 'Tafsir' ? 'selected' : ''; ?>>Tafsir</option>
                                                <option value="Bahasa Arab" <?php echo ($ustadz['spesialisasi'] ?? '') == 'Bahasa Arab' ? 'selected' : ''; ?>>Bahasa Arab</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Informasi Tambahan</label>
                                    <textarea class="form-control" name="informasi_tambahan" rows="3" placeholder="Riwayat pendidikan, pengalaman mengajar, prestasi, dll."><?php echo htmlspecialchars($ustadz['informasi_tambahan'] ?? ''); ?></textarea>
                                </div>
                            </div>
                            
                            <div class="form-section">
                                <h5><i class="fas fa-user-circle"></i> Informasi Akun (Read Only)</h5>
                                <div class="row">
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label">Username</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($ustadz['username'] ?? ''); ?>" disabled>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <div class="form-group">
                                            <label class="form-label">Email</label>
                                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($ustadz['email'] ?? ''); ?>" disabled>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="action-buttons">
                                <button type="reset" class="btn btn-outline">Reset</button>
                                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                    
                    <!-- Tab Ubah Password -->
                    <div id="tab-password" class="tab-content">
                        <form method="POST" action="" id="passwordForm">
                            <input type="hidden" name="action" value="update_password">
                            
                            <div class="form-section">
                                <h5><i class="fas fa-key"></i> Ubah Password</h5>
                                <div class="form-group">
                                    <label class="form-label required">Password Saat Ini</label>
                                    <input type="password" class="form-control" name="current_password" id="current_password" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label required">Password Baru</label>
                                    <input type="password" class="form-control" name="new_password" id="new_password" required minlength="6">
                                    <div class="progress"><div class="progress-bar" id="password-strength"></div></div>
                                    <small class="text-muted">Minimal 6 karakter</small>
                                </div>
                                <div class="form-group">
                                    <label class="form-label required">Konfirmasi Password Baru</label>
                                    <input type="password" class="form-control" name="confirm_password" id="confirm_password" required>
                                    <div id="password-match" class="mt-1"></div>
                                </div>
                            </div>
                            
                            <div class="alert alert-danger" style="display: none;" id="passwordError">
                                <i class="fas fa-exclamation-circle"></i> <span id="errorMessage"></span>
                            </div>
                            
                            <div class="action-buttons">
                                <button type="reset" class="btn btn-outline">Reset</button>
                                <button type="submit" class="btn btn-primary" id="submitPasswordBtn"><i class="fas fa-key"></i> Ubah Password</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </main>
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
        
        // Tab functionality
        function showTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            
            document.getElementById(`tab-${tabName}`).classList.add('active');
            event.currentTarget.classList.add('active');
        }
        
        // Password strength checker
        document.getElementById('new_password')?.addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            
            if (password.length >= 6) strength += 25;
            if (/[a-z]/.test(password)) strength += 25;
            if (/[A-Z]/.test(password)) strength += 25;
            if (/[0-9]/.test(password)) strength += 25;
            
            const progressBar = document.getElementById('password-strength');
            progressBar.style.width = strength + '%';
            
            if (strength < 25) progressBar.style.backgroundColor = '#e63946';
            else if (strength < 75) progressBar.style.backgroundColor = '#f59e0b';
            else progressBar.style.backgroundColor = '#10b981';
        });
        
        // Password match checker
        document.getElementById('confirm_password')?.addEventListener('input', function() {
            const newPassword = document.getElementById('new_password').value;
            const confirmPassword = this.value;
            const matchDiv = document.getElementById('password-match');
            const submitBtn = document.getElementById('submitPasswordBtn');
            const errorAlert = document.getElementById('passwordError');
            
            if (confirmPassword === '') {
                matchDiv.innerHTML = '';
                errorAlert.style.display = 'none';
                submitBtn.disabled = false;
                return;
            }
            
            if (newPassword === confirmPassword) {
                matchDiv.innerHTML = '<span class="text-success"><i class="fas fa-check-circle"></i> Password cocok</span>';
                errorAlert.style.display = 'none';
                submitBtn.disabled = false;
            } else {
                matchDiv.innerHTML = '<span class="text-danger"><i class="fas fa-times-circle"></i> Password tidak cocok</span>';
                errorAlert.style.display = 'none';
                submitBtn.disabled = true;
            }
        });
        
        // Form validation
        document.getElementById('editProfileForm')?.addEventListener('submit', function(e) {
            const namaLengkap = document.querySelector('input[name="nama_lengkap"]').value;
            if (!namaLengkap.trim()) {
                e.preventDefault();
                alert('Nama lengkap harus diisi');
                return false;
            }
            return true;
        });
        
        document.getElementById('passwordForm')?.addEventListener('submit', function(e) {
            const currentPassword = document.querySelector('input[name="current_password"]').value;
            const newPassword = document.querySelector('input[name="new_password"]').value;
            const confirmPassword = document.querySelector('input[name="confirm_password"]').value;
            const errorAlert = document.getElementById('passwordError');
            const errorSpan = document.getElementById('errorMessage');
            
            if (!currentPassword) {
                e.preventDefault();
                errorSpan.textContent = 'Password saat ini harus diisi';
                errorAlert.style.display = 'block';
                return false;
            }
            
            if (newPassword.length < 6) {
                e.preventDefault();
                errorSpan.textContent = 'Password baru minimal 6 karakter';
                errorAlert.style.display = 'block';
                return false;
            }
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                errorSpan.textContent = 'Konfirmasi password tidak cocok';
                errorAlert.style.display = 'block';
                return false;
            }
            
            errorAlert.style.display = 'none';
            return true;
        });
        
        // Auto-hide alert
        setTimeout(function() {
            const alert = document.querySelector('.alert');
            if (alert) {
                alert.style.display = 'none';
            }
        }, 5000);
    </script>
</body>
</html>