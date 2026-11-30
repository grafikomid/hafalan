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
    header("Location: ../auth/login.php");
    exit();
}

// Statistik Santri
$query_santri = $db->prepare("
    SELECT COUNT(*) as jumlah 
    FROM santri s 
    LEFT JOIN kelas k ON s.kelas = k.nama_kelas 
    WHERE (k.ustadz_id = ? OR s.status = 'aktif') AND s.status = 'aktif'
");
$query_santri->execute([$ustadz['id']]);
$santri_stats = $query_santri->fetch();

// Statistik Setoran
$query_setoran = $db->prepare("
    SELECT COUNT(*) as jumlah, AVG(nilai) as rata_rata 
    FROM setoran_hafalan 
    WHERE ustadz_id = ?
");
$query_setoran->execute([$ustadz['id']]);
$setoran_stats = $query_setoran->fetch();

// Setoran hari ini
$query_setoran_hari = $db->prepare("
    SELECT COUNT(*) as jumlah 
    FROM setoran_hafalan 
    WHERE ustadz_id = ? AND DATE(tanggal_setor) = CURDATE()
");
$query_setoran_hari->execute([$ustadz['id']]);
$setoran_hari = $query_setoran_hari->fetch();

// Setoran terbaru
$query_setoran_baru = $db->prepare("
    SELECT sh.*, s.nama_lengkap as nama_santri, 
           s.nis, s.kelas
    FROM setoran_hafalan sh
    LEFT JOIN santri s ON sh.santri_id = s.id
    WHERE sh.ustadz_id = ?
    ORDER BY sh.created_at DESC
    LIMIT 5
");
$query_setoran_baru->execute([$ustadz['id']]);
$setoran_baru = $query_setoran_baru->fetchAll();

// Santri dengan setoran terbanyak
$query_top_santri = $db->prepare("
    SELECT s.nama_lengkap, s.nis, s.kelas,
           COUNT(sh.id) as total_setoran,
           AVG(sh.nilai) as rata_nilai
    FROM santri s
    LEFT JOIN setoran_hafalan sh ON s.id = sh.santri_id
    WHERE s.status = 'aktif'
    GROUP BY s.id
    ORDER BY total_setoran DESC
    LIMIT 5
");
$query_top_santri->execute();
$top_santri = $query_top_santri->fetchAll();

// Target aktif
$query_target = $db->prepare("
    SELECT COUNT(*) as jumlah 
    FROM target_hafalan 
    WHERE status = 'belum' AND santri_id IN (
        SELECT s.id FROM santri s 
        LEFT JOIN kelas k ON s.kelas = k.nama_kelas 
        WHERE k.ustadz_id = ?
    )
");
$query_target->execute([$ustadz['id']]);
$target_stats = $query_target->fetch();

// Data untuk chart (distribusi nilai)
$query_distribusi = $db->prepare("
    SELECT 
        CASE 
            WHEN nilai >= 90 THEN 'A (90-100)'
            WHEN nilai >= 80 THEN 'B (80-89)'
            WHEN nilai >= 70 THEN 'C (70-79)'
            WHEN nilai >= 60 THEN 'D (60-69)'
            ELSE 'E (< 60)'
        END as kategori,
        COUNT(*) as jumlah
    FROM setoran_hafalan 
    WHERE ustadz_id = ?
    GROUP BY kategori
    ORDER BY kategori
");
$query_distribusi->execute([$ustadz['id']]);
$distribusi_nilai = $query_distribusi->fetchAll();

// Format tanggal Indonesia
$hari_indonesia = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$bulan_indonesia = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];
$tanggal_lengkap = $hari_indonesia[date('l')] . ', ' . date('d') . ' ' . $bulan_indonesia[date('F')] . ' ' . date('Y');

// Helper functions
function getGreeting() {
    $hour = date('H');
    if ($hour < 11) return 'Pagi';
    if ($hour < 15) return 'Siang';
    if ($hour < 19) return 'Sore';
    return 'Malam';
}

function getRankColor($rank) {
    switch ($rank) {
        case 1: return '#f59e0b';
        case 2: return '#64748b';
        case 3: return '#92400e';
        default: return '#4361ee';
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Dashboard - Sistem Hafalan Quran</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            box-shadow: var(--shadow);
        }
        .stat-content { display: flex; justify-content: space-between; align-items: center; }
        .stat-numbers .stat-number { font-size: 28px; font-weight: 700; color: var(--primary); }
        .stat-numbers .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        .stat-icon { font-size: 32px; color: var(--primary); opacity: 0.7; }
        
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
        
        /* Chart */
        .chart-container { height: 280px; position: relative; }
        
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
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); border: 1px solid var(--danger); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); border: 1px solid var(--info); }
        
        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-top: 10px;
        }
        .action-btn {
            background: #f8fafc;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            padding: 12px;
            text-align: center;
            color: var(--dark);
            text-decoration: none;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }
        .action-btn:hover { background: var(--primary); color: white; border-color: var(--primary); }
        .action-btn i { font-size: 20px; }
        .action-btn span { font-weight: 500; font-size: 12px; }
        
        /* List Group */
        .list-group-item {
            border-bottom: 1px solid var(--light-gray);
            padding: 12px 0;
        }
        .list-group-item:last-child { border-bottom: none; }
        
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
        
        /* Rank Badge */
        .rank-badge {
            width: 32px; height: 32px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            color: white; font-weight: bold; font-size: 14px;
        }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray); }
        
        /* Row */
        .row { display: flex; flex-wrap: wrap; margin: 0 -10px; }
        .col { padding: 0 10px; flex: 1; min-width: 200px; }
        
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
            .quick-actions { grid-template-columns: 1fr; }
            .row { flex-direction: column; }
            .col { margin-bottom: 16px; }
            th:nth-child(3), td:nth-child(3),
            th:nth-child(4), td:nth-child(4) { display: none; }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
            .chart-container { height: 220px; }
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
                <div class="nav-item"><a href="dashboard.php" class="nav-link active"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-users nav-icon"></i> Data Santri</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="target.php" class="nav-link"><i class="fas fa-bullseye nav-icon"></i> Target Hafalan</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-chart-bar nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="profile.php" class="nav-link"><i class="fas fa-user-cog nav-icon"></i> Profile</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1>Selamat <?php echo getGreeting(); ?>, <?php echo htmlspecialchars($_SESSION['nama_lengkap']); ?>!</h1>
                    <p>Dashboard Ustadz - Sistem Hafalan Al-Quran • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-numbers">
                            <div class="stat-number"><?php echo $santri_stats['jumlah'] ?: '0'; ?></div>
                            <div class="stat-label">Santri Aktif</div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-users"></i></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-numbers">
                            <div class="stat-number"><?php echo $setoran_stats['jumlah'] ?: '0'; ?></div>
                            <div class="stat-label">Total Setoran</div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-book"></i></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-numbers">
                            <div class="stat-number"><?php echo $setoran_hari['jumlah'] ?: '0'; ?></div>
                            <div class="stat-label">Setoran Hari Ini</div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-content">
                        <div class="stat-numbers">
                            <div class="stat-number"><?php echo $target_stats['jumlah'] ?: '0'; ?></div>
                            <div class="stat-label">Target Aktif</div>
                        </div>
                        <div class="stat-icon"><i class="fas fa-bullseye"></i></div>
                    </div>
                </div>
            </div>
            
            <!-- Content Grid (Row) -->
            <div class="row">
                <!-- Left Column -->
                <div class="col">
                    <!-- Setoran Terbaru -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-history"></i> Setoran Hafalan Terbaru</h3>
                        </div>
                        <div class="card-body">
                            <?php if (count($setoran_baru) > 0): ?>
                            <div class="table-wrapper">
                                <table>
                                    <thead>
                                        <tr><th>Santri</th><th>Surat & Ayat</th><th>Nilai</th><th>Tanggal</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($setoran_baru as $item): ?>
                                        <?php
                                        $nilai = $item['nilai'];
                                        if ($nilai >= 90) $nilaiClass = 'badge-success';
                                        elseif ($nilai >= 80) $nilaiClass = 'badge-primary';
                                        elseif ($nilai >= 70) $nilaiClass = 'badge-warning';
                                        else $nilaiClass = 'badge-danger';
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="santri-info">
                                                    <div class="santri-avatar"><?php echo strtoupper(substr($item['nama_santri'], 0, 1)); ?></div>
                                                    <div class="santri-details">
                                                        <div class="name"><?php echo htmlspecialchars($item['nama_santri']); ?></div>
                                                        <div class="info"><?php echo $item['kelas'] ?: '-'; ?> | NIS: <?php echo $item['nis']; ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($item['surat']); ?></strong><br>
                                                <small class="text-muted">Ayat <?php echo $item['ayat_awal']; ?>-<?php echo $item['ayat_akhir']; ?></small>
                                                <?php if ($item['juz']): ?><br><small class="text-muted">Juz <?php echo $item['juz']; ?></small><?php endif; ?>
                                            </td>
                                            <td><span class="badge <?php echo $nilaiClass; ?>"><?php echo $nilai; ?></span></td>
                                            <td><?php echo date('d/m/Y', strtotime($item['tanggal_setor'])); ?><br><small><?php echo date('H:i', strtotime($item['created_at'])); ?></small></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <?php else: ?>
                            <div class="empty-state"><i class="fas fa-inbox"></i><p>Belum ada setoran hafalan</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Distribusi Nilai -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-chart-pie"></i> Distribusi Nilai Hafalan</h3>
                        </div>
                        <div class="card-body">
                            <?php if (count($distribusi_nilai) > 0): ?>
                            <div class="chart-container">
                                <canvas id="nilaiChart"></canvas>
                            </div>
                            <?php else: ?>
                            <div class="empty-state"><i class="fas fa-chart-pie"></i><p>Belum ada data nilai</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Right Column -->
                <div class="col">
                    <!-- Top Santri -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-trophy"></i> Top 5 Santri Teraktif</h3>
                        </div>
                        <div class="card-body">
                            <?php if (count($top_santri) > 0): ?>
                                <?php foreach ($top_santri as $index => $santri): ?>
                                <div class="list-group-item">
                                    <div style="display: flex; align-items: center; gap: 12px;">
                                        <div class="rank-badge" style="background: <?php echo getRankColor($index + 1); ?>;"><?php echo $index + 1; ?></div>
                                        <div style="flex: 1;">
                                            <div class="fw-bold"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></div>
                                            <div class="text-muted small"><?php echo $santri['nis']; ?> • <?php echo $santri['kelas'] ?: '-'; ?></div>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge badge-primary"><?php echo $santri['total_setoran']; ?> setoran</span>
                                            <div class="small text-success">⭐ <?php echo number_format($santri['rata_nilai'], 1); ?></div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                            <div class="empty-state"><i class="fas fa-trophy"></i><p>Belum ada data santri</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title"><i class="fas fa-bolt"></i> Quick Actions</h3>
                        </div>
                        <div class="card-body">
                            <div class="quick-actions">
                                <a href="santri.php" class="action-btn"><i class="fas fa-users"></i><span>Data Santri</span></a>
                                <a href="setoran.php" class="action-btn"><i class="fas fa-plus-circle"></i><span>Tambah Setoran</span></a>
                                <a href="target.php" class="action-btn"><i class="fas fa-bullseye"></i><span>Target Hafalan</span></a>
                                <a href="laporan.php" class="action-btn"><i class="fas fa-file-pdf"></i><span>Laporan</span></a>
                            </div>
                        </div>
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
        
        // Chart Distribusi Nilai
        <?php if (count($distribusi_nilai) > 0): ?>
        const ctx = document.getElementById('nilaiChart').getContext('2d');
        const labels = [];
        const data = [];
        const backgroundColors = ['#10b981', '#4361ee', '#f59e0b', '#e63946', '#06b6d4'];
        
        <?php foreach ($distribusi_nilai as $item): ?>
            labels.push('<?php echo $item['kategori']; ?>');
            data.push(<?php echo $item['jumlah']; ?>);
        <?php endforeach; ?>
        
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: backgroundColors.slice(0, labels.length),
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { 
                        position: 'bottom', 
                        labels: { font: { size: 10 }, boxWidth: 10, usePointStyle: true } 
                    },
                    tooltip: { 
                        callbacks: { 
                            label: function(context) { 
                                const total = data.reduce((a, b) => a + b, 0);
                                const percentage = total > 0 ? ((context.parsed / total) * 100).toFixed(1) : 0;
                                return context.label + ': ' + context.parsed + ' setoran (' + percentage + '%)';
                            } 
                        } 
                    }
                }
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>