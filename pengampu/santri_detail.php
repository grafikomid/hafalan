<?php
session_start();

// Cek role dan login
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'pengampu') {
    header("Location: ../auth/login.php");
    exit();
}

// Cek parameter ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: santri.php");
    exit();
}

$santri_id = $_GET['id'];

// Include database untuk data
require_once '../config/database.php';
$database = new Database();
$db = $database->getConnection();

// Ambil data ustadz
$query = $db->prepare("SELECT * FROM ustadz WHERE user_id = ?");
$query->execute([$_SESSION['user_id']]);
$ustadz = $query->fetch();

// Ambil detail santri
$query_santri = $db->prepare("
    SELECT s.*, 
           COUNT(sh.id) as total_setoran,
           AVG(sh.nilai) as rata_nilai,
           MAX(sh.created_at) as terakhir_setor
    FROM santri s
    LEFT JOIN setoran_hafalan sh ON s.id = sh.santri_id
    WHERE s.id = ?
    GROUP BY s.id
");
$query_santri->execute([$santri_id]);
$santri = $query_santri->fetch();

if (!$santri) {
    header("Location: santri.php");
    exit();
}

// Ambil data setoran terakhir
$query_setoran_terakhir = $db->prepare("
    SELECT * FROM setoran_hafalan 
    WHERE santri_id = ? 
    ORDER BY created_at DESC 
    LIMIT 5
");
$query_setoran_terakhir->execute([$santri_id]);
$setoran_terakhir = $query_setoran_terakhir->fetchAll();

// Hitung progress hafalan
$query_progress = $db->prepare("
    SELECT 
        COUNT(DISTINCT CONCAT(surat, '_', juz)) as total_materi,
        COUNT(DISTINCT CASE WHEN nilai >= 70 THEN CONCAT(surat, '_', juz) END) as materi_lulus
    FROM setoran_hafalan 
    WHERE santri_id = ?
");
$query_progress->execute([$santri_id]);
$progress = $query_progress->fetch();
$progress_persentase = $progress['total_materi'] > 0 ? ($progress['materi_lulus'] / $progress['total_materi']) * 100 : 0;

// Format tanggal
function formatDate($date) {
    if (!$date) return '-';
    return date('d F Y', strtotime($date));
}

function formatDateTime($datetime) {
    if (!$datetime) return '-';
    return date('d/m/Y H:i', strtotime($datetime));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Detail Santri - Sistem Hafalan Quran</title>
    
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
        .btn-sm { padding: 4px 10px; font-size: 12px; }
        
        /* Back Button */
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: var(--gray);
            color: white;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 13px;
            margin-bottom: 20px;
        }
        .back-btn:hover { background: #475569; color: white; }
        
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
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 15px;
            border: 4px solid rgba(255,255,255,0.2);
        }
        .profile-name { font-size: 1.5rem; font-weight: 700; margin-bottom: 4px; }
        .profile-nis { font-size: 0.85rem; opacity: 0.9; margin-bottom: 10px; }
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.75rem;
            background: rgba(255,255,255,0.2);
            color: white;
        }
        .profile-body { padding: 25px; }
        
        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
        }
        .info-section h5 {
            font-weight: 600;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 2px solid var(--light-gray);
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .info-section h5 i { color: var(--primary); }
        .info-item { margin-bottom: 12px; }
        .info-label { font-size: 11px; color: var(--gray); margin-bottom: 2px; }
        .info-value { font-size: 13px; font-weight: 500; }
        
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
            padding: 16px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        .stat-icon { font-size: 24px; color: var(--primary); margin-bottom: 8px; }
        .stat-number { font-size: 28px; font-weight: 700; color: var(--primary); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        
        /* Progress Bar */
        .progress-container { margin-top: 8px; }
        .progress-bar-custom {
            height: 6px;
            background: var(--light-gray);
            border-radius: 3px;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--warning), #fbbf24);
            border-radius: 3px;
        }
        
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
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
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
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); border: 1px solid var(--warning); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); border: 1px solid var(--info); }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 20px;
        }
        .action-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            text-decoration: none;
            font-size: 13px;
        }
        .action-btn.primary { background: var(--primary); color: white; }
        .action-btn.primary:hover { background: var(--primary-dark); }
        .action-btn.success { background: var(--success); color: white; }
        .action-btn.success:hover { background: #059669; }
        .action-btn.warning { background: var(--warning); color: white; }
        .action-btn.warning:hover { background: #d97706; }
        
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
            .info-grid { grid-template-columns: 1fr; gap: 15px; }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .profile-header { text-align: center; }
            .profile-avatar { margin: 0 auto 15px; }
            .action-buttons { flex-direction: column; }
            .action-btn { justify-content: center; }
            .card-header { flex-direction: column; align-items: flex-start; }
            th:nth-child(4), td:nth-child(4),
            th:nth-child(6), td:nth-child(6) { display: none; }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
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
                <div class="nav-item"><a href="profile.php" class="nav-link"><i class="fas fa-user-cog nav-icon"></i> Profile</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Back Button -->
            <a href="santri.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Kembali ke Daftar Santri
            </a>
            
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1>Detail Santri</h1>
                    <p>Informasi lengkap data santri</p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Profile Card -->
            <div class="profile-card">
                <div class="profile-header">
                    <div class="profile-avatar">
                        <?php echo strtoupper(substr($santri['nama_lengkap'], 0, 1)); ?>
                    </div>
                    <div>
                        <div class="profile-name"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></div>
                        <div class="profile-nis">NIS: <?php echo $santri['nis']; ?></div>
                        <span class="status-badge">
                            <i class="fas fa-<?php echo $santri['status'] == 'aktif' ? 'check-circle' : 'times-circle'; ?>"></i> 
                            <?php echo $santri['status'] == 'aktif' ? 'Aktif' : 'Nonaktif'; ?>
                        </span>
                    </div>
                </div>
                
                <div class="profile-body">
                    <div class="info-grid">
                        <!-- Data Pribadi -->
                        <div class="info-section">
                            <h5><i class="fas fa-user"></i> Data Pribadi</h5>
                            <div class="info-item"><div class="info-label">Nama Lengkap</div><div class="info-value"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></div></div>
                            <div class="info-item"><div class="info-label">NIS</div><div class="info-value"><?php echo $santri['nis']; ?></div></div>
                            <div class="info-item"><div class="info-label">Jenis Kelamin</div><div class="info-value"><?php echo $santri['jenis_kelamin'] == 'L' ? 'Laki-laki' : 'Perempuan'; ?></div></div>
                            <div class="info-item"><div class="info-label">Tanggal Lahir</div><div class="info-value"><?php echo formatDate($santri['tanggal_lahir']); ?></div></div>
                            <div class="info-item"><div class="info-label">Alamat</div><div class="info-value"><?php echo htmlspecialchars($santri['alamat'] ?: '-'); ?></div></div>
                        </div>
                        
                        <!-- Data Akademik -->
                        <div class="info-section">
                            <h5><i class="fas fa-graduation-cap"></i> Data Akademik</h5>
                            <div class="info-item"><div class="info-label">Kelas</div><div class="info-value"><?php echo $santri['kelas'] ?: '-'; ?></div></div>
                            <div class="info-item"><div class="info-label">Asrama</div><div class="info-value"><?php echo $santri['asrama'] ?: '-'; ?></div></div>
                            <div class="info-item"><div class="info-label">Tanggal Masuk</div><div class="info-value"><?php echo formatDate($santri['tanggal_masuk']); ?></div></div>
                        </div>
                        
                        <!-- Data Wali -->
                        <div class="info-section">
                            <h5><i class="fas fa-users"></i> Data Wali Murid</h5>
                            <div class="info-item"><div class="info-label">Nama Wali</div><div class="info-value"><?php echo htmlspecialchars($santri['wali_murid'] ?: '-'); ?></div></div>
                            <div class="info-item"><div class="info-label">Telepon Wali</div><div class="info-value"><?php echo $santri['telepon_wali'] ?: '-'; ?></div></div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Stat Cards -->
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-book"></i></div><div class="stat-number"><?php echo $santri['total_setoran'] ?: '0'; ?></div><div class="stat-label">Total Setoran</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number"><?php echo $santri['rata_nilai'] ? number_format($santri['rata_nilai'], 1) : '0.0'; ?></div><div class="stat-label">Rata-rata Nilai</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-chart-line"></i></div><div class="stat-number"><?php echo number_format($progress_persentase, 0); ?>%</div><div class="stat-label">Progress Hafalan</div><div class="progress-container"><div class="progress-bar-custom"><div class="progress-fill" style="width: <?php echo $progress_persentase; ?>%"></div></div></div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-calendar"></i></div><div class="stat-number"><?php echo $santri['terakhir_setor'] ? date('d/m', strtotime($santri['terakhir_setor'])) : '-'; ?></div><div class="stat-label">Terakhir Setor</div></div>
            </div>
            
            <!-- Setoran Terakhir -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-history"></i> Setoran Terakhir</h3>
                    <a href="santri_history.php?id=<?php echo $santri_id; ?>" class="btn btn-primary btn-sm"><i class="fas fa-list"></i> Lihat Semua</a>
                </div>
                <div class="card-body">
                    <?php if (count($setoran_terakhir) > 0): ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>No</th><th>Surat</th><th>Ayat</th><th>Juz</th><th>Nilai</th><th>Tanggal</th><th>Catatan</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($setoran_terakhir as $index => $setoran): 
                                    $nilai = $setoran['nilai'];
                                    if ($nilai >= 90) $nilaiClass = 'badge-success';
                                    elseif ($nilai >= 80) $nilaiClass = 'badge-primary';
                                    elseif ($nilai >= 70) $nilaiClass = 'badge-warning';
                                    else $nilaiClass = 'badge-info';
                                ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><strong><?php echo htmlspecialchars($setoran['surat']); ?></strong></td>
                                    <td><?php echo $setoran['ayat_awal']; ?>-<?php echo $setoran['ayat_akhir']; ?></td>
                                    <td><span class="badge badge-info">Juz <?php echo $setoran['juz']; ?></span></td>
                                    <td><span class="badge <?php echo $nilaiClass; ?>"><?php echo $nilai; ?></span></td>
                                    <td><?php echo date('d/m/Y', strtotime($setoran['tanggal_setor'])); ?></td>
                                    <td><?php echo !empty($setoran['catatan']) ? substr(htmlspecialchars($setoran['catatan']), 0, 30) . (strlen($setoran['catatan']) > 30 ? '...' : '') : '-'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="empty-state"><i class="fas fa-inbox"></i><p>Belum ada data setoran hafalan</p></div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="action-buttons">
                <a href="setoran_add.php?santri_id=<?php echo $santri_id; ?>" class="action-btn primary"><i class="fas fa-plus-circle"></i> Tambah Setoran</a>
                <a href="santri_history.php?id=<?php echo $santri_id; ?>" class="action-btn success"><i class="fas fa-history"></i> Lihat Riwayat</a>
                <a href="target.php?santri_id=<?php echo $santri_id; ?>" class="action-btn warning"><i class="fas fa-bullseye"></i> Atur Target</a>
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
    </script>
</body>
</html>