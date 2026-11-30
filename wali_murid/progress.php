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

// Cari santri berdasarkan NIS dari session
$santri_data = [];
$progress_data = [];
$chart_data = [];

if (isset($_SESSION['nis_santri'])) {
    $query_santri = "SELECT * FROM santri WHERE nis = ?";
    $stmt_santri = $db->prepare($query_santri);
    $stmt_santri->execute([$_SESSION['nis_santri']]);
    $santri_data = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($santri_data as $santri) {
        $query_monthly = "SELECT 
            DATE_FORMAT(tanggal_setor, '%Y-%m') as bulan,
            COUNT(*) as total_setoran,
            AVG(nilai) as rata_nilai
            FROM setoran_hafalan 
            WHERE santri_id = ? 
            AND tanggal_setor >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
            GROUP BY DATE_FORMAT(tanggal_setor, '%Y-%m')
            ORDER BY bulan";
        $stmt_monthly = $db->prepare($query_monthly);
        $stmt_monthly->execute([$santri['id']]);
        $monthly_data = $stmt_monthly->fetchAll(PDO::FETCH_ASSOC);
        
        $query_juz = "SELECT 
            juz,
            COUNT(*) as total_setoran,
            AVG(nilai) as rata_nilai
            FROM setoran_hafalan 
            WHERE santri_id = ? 
            AND juz IS NOT NULL
            GROUP BY juz
            ORDER BY juz";
        $stmt_juz = $db->prepare($query_juz);
        $stmt_juz->execute([$santri['id']]);
        $juz_data = $stmt_juz->fetchAll(PDO::FETCH_ASSOC);
        
        $query_stats = "SELECT 
            COUNT(*) as total_setoran,
            COUNT(DISTINCT juz) as total_juz,
            AVG(nilai) as rata_nilai,
            MIN(tanggal_setor) as pertama,
            MAX(tanggal_setor) as terakhir
            FROM setoran_hafalan 
            WHERE santri_id = ?";
        $stmt_stats = $db->prepare($query_stats);
        $stmt_stats->execute([$santri['id']]);
        $stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);
        
        $progress_data[$santri['id']] = [
            'nama' => $santri['nama_lengkap'],
            'stats' => $stats,
            'monthly' => $monthly_data,
            'juz' => $juz_data,
            'progress_percent' => min(($stats['total_juz'] ?? 0) * 3.33, 100)
        ];
        
        foreach ($monthly_data as $month) {
            $chart_data[$santri['id']]['labels'][] = date('M Y', strtotime($month['bulan'] . '-01'));
            $chart_data[$santri['id']]['setoran'][] = $month['total_setoran'];
            $chart_data[$santri['id']]['nilai'][] = round($month['rata_nilai'], 1);
        }
    }
}

$hour = date('H');
if ($hour < 11) $greeting = 'Selamat Pagi';
elseif ($hour < 15) $greeting = 'Selamat Siang';
elseif ($hour < 19) $greeting = 'Selamat Sore';
else $greeting = 'Selamat Malam';

$hari_indonesia = ['Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu'];
$bulan_indonesia = ['January' => 'Januari', 'February' => 'Februari', 'March' => 'Maret', 'April' => 'April', 'May' => 'Mei', 'June' => 'Juni', 'July' => 'Juli', 'August' => 'Agustus', 'September' => 'September', 'October' => 'Oktober', 'November' => 'November', 'December' => 'Desember'];
$tanggal_lengkap = $hari_indonesia[date('l')] . ', ' . date('d') . ' ' . $bulan_indonesia[date('F')] . ' ' . date('Y');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Progress Hafalan - Sistem Hafalan Quran</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        :root {
            --primary: #7209b7;
            --primary-dark: #560bad;
            --primary-light: #9d4edd;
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
        
        .card {
            background: white;
            border-radius: var(--border-radius);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 16px 20px;
        }
        .card-title { font-size: 16px; font-weight: 600; display: flex; align-items: center; gap: 8px; margin: 0; }
        .card-body { padding: 20px; }
        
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
        .stat-number { font-size: 28px; font-weight: 700; color: var(--primary); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        .stat-icon { font-size: 24px; color: var(--primary); margin-bottom: 8px; }
        
        .chart-container { height: 280px; position: relative; }
        
        .juz-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 10px;
            margin-top: 15px;
        }
        .juz-card {
            background: #f8fafc;
            border-radius: 8px;
            padding: 10px;
            text-align: center;
            border: 1px solid var(--light-gray);
        }
        .juz-card.completed {
            background: rgba(16,185,129,0.1);
            border-color: var(--success);
        }
        .juz-number { font-size: 18px; font-weight: 700; color: var(--primary); }
        .juz-status { font-size: 10px; margin-top: 4px; }
        .juz-status.completed { color: var(--success); }
        .juz-status.not { color: var(--gray); }
        
        .timeline {
            position: relative;
            padding-left: 25px;
        }
        .timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--primary-light);
        }
        .timeline-item {
            position: relative;
            margin-bottom: 16px;
        }
        .timeline-dot {
            position: absolute;
            left: -20px;
            top: 8px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--primary);
            border: 2px solid white;
            box-shadow: 0 0 0 2px var(--primary-light);
        }
        .timeline-content {
            background: #f8fafc;
            border-radius: 8px;
            padding: 12px;
        }
        
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .badge-success { background: rgba(16,185,129,0.1); color: var(--success); border: 1px solid var(--success); }
        .badge-primary { background: rgba(114,9,183,0.1); color: var(--primary); border: 1px solid var(--primary); }
        .badge-warning { background: rgba(245,158,11,0.1); color: var(--warning); border: 1px solid var(--warning); }
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); border: 1px solid var(--danger); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); border: 1px solid var(--info); }
        
        .progress-custom {
            height: 8px;
            background: var(--light-gray);
            border-radius: 4px;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--primary-light));
            border-radius: 4px;
        }
        
        .info-card {
            background: #f8fafc;
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .info-label { font-size: 11px; color: var(--gray); margin-bottom: 4px; display: flex; align-items: center; gap: 6px; }
        
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-warning { background: rgba(245,158,11,0.1); color: var(--warning); border-left: 4px solid var(--warning); }
        
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray); }
        
        .row { display: flex; flex-wrap: wrap; margin: 0 -10px; }
        .col { padding: 0 10px; flex: 1; min-width: 200px; }
        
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
            .juz-grid { grid-template-columns: repeat(3, 1fr); }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .juz-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        @media (max-width: 576px) {
            .stats-grid { grid-template-columns: 1fr; }
            .juz-grid { grid-template-columns: repeat(2, 1fr); }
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
                <small>Wali Murid</small>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-item"><a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-child nav-icon"></i> Data Anak</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="progress.php" class="nav-link active"><i class="fas fa-chart-line nav-icon"></i> Progress</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-file-alt nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="pengaturan.php" class="nav-link"><i class="fas fa-cog nav-icon"></i> Pengaturan</a></div>
                <div class="nav-item"><a href="../auth/logout.php" class="nav-link" style="color: #ef4444;"><i class="fas fa-sign-out-alt nav-icon"></i> Logout</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo htmlspecialchars($_SESSION['nama_lengkap']); ?>!</h1>
                    <p>Progress Hafalan • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>

            <?php if (empty($santri_data)): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i> Data santri tidak ditemukan! NIS: <?php echo $_SESSION['nis_santri'] ?? 'N/A'; ?>
            </div>
            <?php else: ?>
            
            <?php foreach ($santri_data as $santri): 
                $progress = $progress_data[$santri['id']] ?? [];
                $stats = $progress['stats'] ?? [];
                $juz_list = $progress['juz'] ?? [];
                $completed_juz = array_column($juz_list, 'juz');
            ?>
            
            <!-- Card untuk setiap santri -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-user-graduate"></i> <?php echo htmlspecialchars($santri['nama_lengkap']); ?></h3>
                </div>
                <div class="card-body">
                    <!-- Statistik -->
                    <div class="stats-grid">
                        <div class="stat-card"><div class="stat-icon"><i class="fas fa-book"></i></div><div class="stat-number"><?php echo $stats['total_setoran'] ?? 0; ?></div><div class="stat-label">Total Setoran</div></div>
                        <div class="stat-card"><div class="stat-icon"><i class="fas fa-layer-group"></i></div><div class="stat-number"><?php echo $stats['total_juz'] ?? 0; ?></div><div class="stat-label">Juz Selesai</div></div>
                        <div class="stat-card"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number"><?php echo round($stats['rata_nilai'] ?? 0, 1); ?></div><div class="stat-label">Rata-rata Nilai</div></div>
                        <div class="stat-card"><div class="stat-icon"><i class="fas fa-percent"></i></div><div class="stat-number"><?php echo round($progress['progress_percent'] ?? 0); ?>%</div><div class="stat-label">Progress</div></div>
                    </div>
                    
                    <!-- Progress Bar -->
                    <div class="info-card">
                        <div class="d-flex justify-content-between mb-1"><span>Total Progress 30 Juz</span><span><?php echo round($progress['progress_percent'] ?? 0); ?>%</span></div>
                        <div class="progress-custom"><div class="progress-fill" style="width: <?php echo $progress['progress_percent'] ?? 0; ?>%"></div></div>
                    </div>
                    
                    <!-- Grafik -->
                    <?php if (!empty($chart_data[$santri['id']]['labels'])): ?>
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-chart-bar"></i> Grafik Setoran 6 Bulan Terakhir</h3></div>
                        <div class="card-body">
                            <div class="chart-container">
                                <canvas id="progressChart-<?php echo $santri['id']; ?>"></canvas>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    
                    <!-- Progress per Juz -->
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-layer-group"></i> Progress per Juz (1-30)</h3></div>
                        <div class="card-body">
                            <div class="juz-grid">
                                <?php for ($j = 1; $j <= 30; $j++): ?>
                                    <?php $is_completed = in_array($j, $completed_juz); ?>
                                    <div class="juz-card <?php echo $is_completed ? 'completed' : ''; ?>">
                                        <div class="juz-number"><?php echo $j; ?></div>
                                        <div class="juz-status <?php echo $is_completed ? 'completed' : 'not'; ?>">
                                            <?php echo $is_completed ? '✓ Selesai' : 'Belum'; ?>
                                        </div>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Timeline Setoran Terbaru -->
                    <div class="card">
                        <div class="card-header"><h3 class="card-title"><i class="fas fa-history"></i> Timeline Setoran Terbaru</h3></div>
                        <div class="card-body">
                            <?php 
                            $query_recent = "SELECT sh.*, u.nama_lengkap as ustadz_nama 
                                           FROM setoran_hafalan sh 
                                           LEFT JOIN ustadz u ON sh.ustadz_id = u.id 
                                           WHERE sh.santri_id = ? 
                                           ORDER BY sh.tanggal_setor DESC, sh.created_at DESC
                                           LIMIT 5";
                            $stmt_recent = $db->prepare($query_recent);
                            $stmt_recent->execute([$santri['id']]);
                            $recent_setoran = $stmt_recent->fetchAll(PDO::FETCH_ASSOC);
                            
                            if (!empty($recent_setoran)): 
                            ?>
                            <div class="timeline">
                                <?php foreach ($recent_setoran as $setoran): 
                                    $nilai = $setoran['nilai'];
                                    if ($nilai >= 90) $nilaiClass = 'badge-success';
                                    elseif ($nilai >= 80) $nilaiClass = 'badge-primary';
                                    elseif ($nilai >= 70) $nilaiClass = 'badge-warning';
                                    else $nilaiClass = 'badge-danger';
                                ?>
                                <div class="timeline-item">
                                    <div class="timeline-dot"></div>
                                    <div class="timeline-content">
                                        <div class="d-flex justify-content-between align-items-center flex-wrap">
                                            <div>
                                                <strong><?php echo htmlspecialchars($setoran['surat']); ?></strong>
                                                <div class="small text-muted">Ayat <?php echo $setoran['ayat_awal']; ?>-<?php echo $setoran['ayat_akhir']; ?></div>
                                            </div>
                                            <div class="text-end">
                                                <span class="badge <?php echo $nilaiClass; ?>"><?php echo $nilai; ?></span>
                                                <div class="small text-muted"><?php echo date('d/m/Y', strtotime($setoran['tanggal_setor'])); ?></div>
                                            </div>
                                        </div>
                                        <?php if ($setoran['catatan']): ?>
                                        <div class="small text-muted mt-2"><i class="fas fa-sticky-note"></i> <?php echo htmlspecialchars(substr($setoran['catatan'], 0, 100)); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php else: ?>
                            <div class="empty-state"><i class="fas fa-inbox"></i><p>Belum ada setoran hafalan</p></div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
            <?php endif; ?>
        </main>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        <?php foreach ($santri_data as $santri): ?>
            <?php if (!empty($chart_data[$santri['id']]['labels'])): ?>
            const ctx<?php echo $santri['id']; ?> = document.getElementById('progressChart-<?php echo $santri['id']; ?>').getContext('2d');
            new Chart(ctx<?php echo $santri['id']; ?>, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode($chart_data[$santri['id']]['labels']); ?>,
                    datasets: [{
                        label: 'Jumlah Setoran',
                        data: <?php echo json_encode($chart_data[$santri['id']]['setoran']); ?>,
                        borderColor: '#7209b7',
                        backgroundColor: 'rgba(114, 9, 183, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.3,
                        pointBackgroundColor: '#7209b7',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 3
                    }, {
                        label: 'Rata-rata Nilai',
                        data: <?php echo json_encode($chart_data[$santri['id']]['nilai']); ?>,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.3,
                        pointBackgroundColor: '#10b981',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 3,
                        yAxisID: 'y1'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Jumlah Setoran', font: { size: 10 } } },
                        y1: { beginAtZero: true, position: 'right', title: { display: true, text: 'Rata-rata Nilai', font: { size: 10 } }, max: 100, grid: { drawOnChartArea: false } }
                    },
                    plugins: { legend: { position: 'top', labels: { font: { size: 10 } } } }
                }
            });
            <?php endif; ?>
        <?php endforeach; ?>
    </script>
</body>
</html>