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

// Filter
$filter_tahun = $_GET['tahun'] ?? date('Y');
$filter_santri = $_GET['santri_id'] ?? '';

// Cari santri berdasarkan NIS dari session
$santri_data = [];
if (isset($_SESSION['nis_santri'])) {
    $query_santri = "SELECT * FROM santri WHERE nis = ?";
    $stmt_santri = $db->prepare($query_santri);
    $stmt_santri->execute([$_SESSION['nis_santri']]);
    $santri_data = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
}

// Ambil data untuk laporan
$laporan_data = [];
$summary = [];

if (!empty($santri_data)) {
    $santri_ids = array_column($santri_data, 'id');
    
    foreach ($santri_ids as $santri_id) {
        // Data per bulan
        $query_monthly = "SELECT 
            DATE_FORMAT(tanggal_setor, '%Y-%m') as bulan,
            COUNT(*) as total_setoran,
            AVG(nilai) as rata_nilai,
            MIN(nilai) as nilai_min,
            MAX(nilai) as nilai_max
            FROM setoran_hafalan 
            WHERE santri_id = ? 
            AND YEAR(tanggal_setor) = ?
            GROUP BY DATE_FORMAT(tanggal_setor, '%Y-%m')
            ORDER BY bulan";
        
        $stmt_monthly = $db->prepare($query_monthly);
        $stmt_monthly->execute([$santri_id, $filter_tahun]);
        $monthly_data = $stmt_monthly->fetchAll(PDO::FETCH_ASSOC);
        
        // Total tahunan
        $query_yearly = "SELECT 
            COUNT(*) as total_setoran,
            COUNT(DISTINCT juz) as total_juz,
            AVG(nilai) as rata_nilai,
            MIN(tanggal_setor) as pertama,
            MAX(tanggal_setor) as terakhir
            FROM setoran_hafalan 
            WHERE santri_id = ? 
            AND YEAR(tanggal_setor) = ?";
        
        $stmt_yearly = $db->prepare($query_yearly);
        $stmt_yearly->execute([$santri_id, $filter_tahun]);
        $yearly_data = $stmt_yearly->fetch(PDO::FETCH_ASSOC);
        
        // Data santri
        $query_santri_info = "SELECT nama_lengkap, nis, kelas FROM santri WHERE id = ?";
        $stmt_santri_info = $db->prepare($query_santri_info);
        $stmt_santri_info->execute([$santri_id]);
        $santri_info = $stmt_santri_info->fetch(PDO::FETCH_ASSOC);
        
        $laporan_data[$santri_id] = [
            'info' => $santri_info,
            'monthly' => $monthly_data,
            'yearly' => $yearly_data
        ];
        
        // Summary untuk semua santri
        if (!isset($summary['total_setoran'])) $summary['total_setoran'] = 0;
        if (!isset($summary['total_juz'])) $summary['total_juz'] = 0;
        
        $summary['total_setoran'] += $yearly_data['total_setoran'] ?? 0;
        $summary['total_juz'] += $yearly_data['total_juz'] ?? 0;
    }
    
    // Hitung rata-rata nilai
    if ($summary['total_setoran'] > 0) {
        $total_nilai = 0;
        $count = 0;
        foreach ($laporan_data as $data) {
            if ($data['yearly']['total_setoran'] > 0) {
                $total_nilai += $data['yearly']['rata_nilai'] * $data['yearly']['total_setoran'];
                $count += $data['yearly']['total_setoran'];
            }
        }
        $summary['rata_nilai'] = $count > 0 ? round($total_nilai / $count, 1) : 0;
    }
}

// Generate tahun untuk filter
$tahun_options = [];
$current_year = date('Y');
for ($i = $current_year; $i >= 2020; $i--) {
    $tahun_options[] = $i;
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
$tanggal_lengkap = $hari_indonesia[date('l')] . ', ' . date('d') . ' ' . $bulan_indonesia[date('F')] . ' ' . date('Y');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Laporan Hafalan - Sistem Hafalan Quran</title>
    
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
        
        /* Card */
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
        
        /* Filter Card */
        .filter-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        .filter-card h5 { font-weight: 600; font-size: 14px; margin-bottom: 15px; display: flex; align-items: center; gap: 8px; color: var(--dark); }
        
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
        .stat-number { font-size: 28px; font-weight: 700; color: var(--primary); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        .stat-icon { font-size: 24px; color: var(--primary); margin-bottom: 8px; }
        
        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin-bottom: 20px;
        }
        .info-card {
            background: #f8fafc;
            border-radius: 8px;
            padding: 16px;
            border-left: 3px solid var(--primary);
        }
        .info-label { font-size: 11px; color: var(--gray); margin-bottom: 4px; display: flex; align-items: center; gap: 6px; }
        .info-value { font-size: 14px; font-weight: 600; color: var(--dark); }
        
        /* Table */
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ddd; padding: 10px 12px; text-align: left; vertical-align: middle; }
        th { background: #f8fafc; font-weight: 600; }
        
        /* Badges */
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
        
        /* Row/Col */
        .row { display: flex; flex-wrap: wrap; margin: 0 -10px; }
        .col { padding: 0 10px; flex: 1; min-width: 150px; }
        
        /* Form */
        .form-control, .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
        }
        .form-control:focus, .form-select:focus { outline: none; border-color: var(--primary); }
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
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
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 70px 16px 16px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .info-grid { grid-template-columns: 1fr; }
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .row { flex-direction: column; }
            .col { margin-bottom: 12px; }
            th:nth-child(3), td:nth-child(3),
            th:nth-child(4), td:nth-child(4) { display: none; }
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
                <small>Wali Murid</small>
            </div>
            <nav class="sidebar-nav">
                <div class="nav-item"><a href="dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-child nav-icon"></i> Data Anak</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="progress.php" class="nav-link"><i class="fas fa-chart-line nav-icon"></i> Progress</a></div>
                <div class="nav-item"><a href="laporan.php" class="nav-link active"><i class="fas fa-file-alt nav-icon"></i> Laporan</a></div>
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
                    <p>Laporan Hafalan • <?php echo $tanggal_lengkap; ?></p>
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
            
            <!-- Filter -->
            <div class="filter-card">
                <h5><i class="fas fa-filter"></i> Filter Laporan</h5>
                <form method="GET" action="">
                    <div class="row">
                        <div class="col">
                            <select name="santri_id" class="form-select">
                                <option value="">Semua Anak</option>
                                <?php foreach ($santri_data as $santri): ?>
                                <option value="<?php echo $santri['id']; ?>" <?php echo $filter_santri == $santri['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($santri['nama_lengkap']); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <select name="tahun" class="form-select">
                                <?php foreach ($tahun_options as $tahun): ?>
                                <option value="<?php echo $tahun; ?>" <?php echo $filter_tahun == $tahun ? 'selected' : ''; ?>><?php echo $tahun; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <div class="filter-group" style="display: flex; gap: 10px;">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
                                <a href="laporan.php" class="btn btn-outline"><i class="fas fa-redo"></i> Reset</a>
                                <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fas fa-print"></i> Cetak</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-book"></i></div><div class="stat-number"><?php echo $summary['total_setoran'] ?? 0; ?></div><div class="stat-label">Total Setoran</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-layer-group"></i></div><div class="stat-number"><?php echo $summary['total_juz'] ?? 0; ?></div><div class="stat-label">Juz Diselesaikan</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number"><?php echo $summary['rata_nilai'] ?? 0; ?></div><div class="stat-label">Rata-rata Nilai</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-calendar"></i></div><div class="stat-number"><?php echo $filter_tahun; ?></div><div class="stat-label">Tahun Laporan</div></div>
            </div>
            
            <!-- Laporan per Santri -->
            <?php foreach ($santri_data as $santri): 
                if ($filter_santri && $santri['id'] != $filter_santri) continue;
                $laporan = $laporan_data[$santri['id']] ?? [];
                $yearly = $laporan['yearly'] ?? [];
                $monthly = $laporan['monthly'] ?? [];
            ?>
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-user-graduate"></i> Laporan Hafalan <?php echo htmlspecialchars($santri['nama_lengkap']); ?> - Tahun <?php echo $filter_tahun; ?></h3></div>
                <div class="card-body">
                    <!-- Info Santri -->
                    <div class="info-grid">
                        <div class="info-card"><div class="info-label"><i class="fas fa-id-card"></i> NIS</div><div class="info-value"><?php echo htmlspecialchars($santri['nis'] ?? '-'); ?></div></div>
                        <div class="info-card"><div class="info-label"><i class="fas fa-chalkboard"></i> Kelas</div><div class="info-value"><?php echo htmlspecialchars($santri['kelas'] ?? '-'); ?></div></div>
                    </div>
                    
                    <!-- Ringkasan -->
                    <div class="info-grid mt-2">
                        <div class="info-card"><div class="info-label"><i class="fas fa-book"></i> Total Setoran</div><div class="info-value"><?php echo $yearly['total_setoran'] ?? 0; ?> setoran</div></div>
                        <div class="info-card"><div class="info-label"><i class="fas fa-layer-group"></i> Juz Selesai</div><div class="info-value"><?php echo $yearly['total_juz'] ?? 0; ?> juz</div></div>
                        <div class="info-card"><div class="info-label"><i class="fas fa-star"></i> Rata-rata Nilai</div><div class="info-value"><?php echo round($yearly['rata_nilai'] ?? 0, 1); ?></div></div>
                        <div class="info-card"><div class="info-label"><i class="fas fa-calendar"></i> Periode Aktif</div><div class="info-value"><?php echo ($yearly['pertama'] && $yearly['terakhir']) ? date('d M Y', strtotime($yearly['pertama'])) . ' - ' . date('d M Y', strtotime($yearly['terakhir'])) : '-'; ?></div></div>
                    </div>
                    
                    <!-- Data per Bulan -->
                    <?php if (!empty($monthly)): ?>
                    <h5 class="mt-3 mb-2">Data per Bulan</h5>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>Bulan</th><th>Setoran</th><th>Rata-rata Nilai</th><th>Min/Max</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($monthly as $bulan): ?>
                                <tr>
                                    <td><strong><?php echo date('F Y', strtotime($bulan['bulan'] . '-01')); ?></strong></td>
                                    <td><?php echo $bulan['total_setoran']; ?></td>
                                    <td><span class="badge <?php echo ($bulan['rata_nilai'] ?? 0) >= 80 ? 'badge-success' : (($bulan['rata_nilai'] ?? 0) >= 70 ? 'badge-warning' : 'badge-danger'); ?>"><?php echo round($bulan['rata_nilai'], 1); ?></span></td>
                                    <td><?php echo $bulan['nilai_min']; ?> - <?php echo $bulan['nilai_max']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="empty-state"><i class="fas fa-calendar-times"></i><p>Belum ada data setoran untuk tahun <?php echo $filter_tahun; ?></p></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            
            <?php if ($filter_santri && count($santri_data) > 0 && !$laporan_data): ?>
            <div class="empty-state"><i class="fas fa-user-slash"></i><p>Tidak ada data laporan untuk santri yang dipilih</p><a href="laporan.php" class="btn btn-primary mt-2"><i class="fas fa-redo"></i> Tampilkan Semua</a></div>
            <?php endif; ?>
            <?php endif; ?>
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