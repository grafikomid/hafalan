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

// Ambil data santri
$query_santri = $db->prepare("SELECT * FROM santri WHERE id = ?");
$query_santri->execute([$santri_id]);
$santri = $query_santri->fetch();

if (!$santri) {
    header("Location: santri.php");
    exit();
}

// Handle filter
$filter_bulan = isset($_GET['bulan']) ? $_GET['bulan'] : '';
$filter_surat = isset($_GET['surat']) ? $_GET['surat'] : '';

// Ambil riwayat setoran
$sql = "SELECT sh.*, u.nama_lengkap as nama_ustadz 
        FROM setoran_hafalan sh
        LEFT JOIN ustadz u ON sh.ustadz_id = u.id
        WHERE sh.santri_id = ?";
        
$params = [$santri_id];

if (!empty($filter_bulan)) {
    $sql .= " AND DATE_FORMAT(sh.tanggal_setor, '%Y-%m') = ?";
    $params[] = $filter_bulan;
}

if (!empty($filter_surat)) {
    $sql .= " AND sh.surat LIKE ?";
    $params[] = "%$filter_surat%";
}

$sql .= " ORDER BY sh.tanggal_setor DESC, sh.created_at DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$riwayat = $stmt->fetchAll();

// Hitung statistik
$total_setoran = count($riwayat);
$rata_nilai = 0;
$total_juz = 0;
$surat_berbeda = [];

foreach ($riwayat as $setoran) {
    $rata_nilai += $setoran['nilai'];
    if ($setoran['juz']) $total_juz++;
    if (!in_array($setoran['surat'], $surat_berbeda)) {
        $surat_berbeda[] = $setoran['surat'];
    }
}
$rata_nilai = $total_setoran > 0 ? $rata_nilai / $total_setoran : 0;

// Ambil daftar surat unik
$query_surat = $db->prepare("
    SELECT DISTINCT surat FROM setoran_hafalan 
    WHERE santri_id = ? 
    ORDER BY surat
");
$query_surat->execute([$santri_id]);
$daftar_surat = $query_surat->fetchAll();

// Generate bulan options
$bulan_options = [];
for ($i = -6; $i <= 0; $i++) {
    $date = strtotime($i . " months");
    $bulan_options[date('Y-m', $date)] = date('F Y', $date);
}
$bulan_options = array_reverse($bulan_options, true);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=yes, viewport-fit=cover">
    <title>Riwayat Hafalan - Sistem Hafalan Quran</title>
    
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
        
        /* Santri Info Card */
        .santri-info-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 20px;
            border-left: 4px solid var(--primary);
        }
        .santri-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            font-weight: 700;
            color: white;
            flex-shrink: 0;
        }
        .santri-details h3 { font-size: 1.2rem; font-weight: 600; margin-bottom: 4px; }
        .santri-details p { font-size: 12px; color: var(--gray); margin: 0; }
        
        /* Filter Card */
        .filter-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 20px;
            box-shadow: var(--shadow);
            margin-bottom: 20px;
        }
        .filter-card h5 { font-weight: 600; font-size: 14px; margin-bottom: 15px; display: flex; align-items: center; gap: 8px; }
        .filter-card h5 i { color: var(--primary); }
        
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
        .stat-icon { font-size: 24px; margin-bottom: 8px; }
        .stat-card.total .stat-icon { color: var(--primary); }
        .stat-card.nilai .stat-icon { color: var(--success); }
        .stat-card.juz .stat-icon { color: var(--warning); }
        .stat-card.surat .stat-icon { color: var(--info); }
        .stat-number { font-size: 28px; font-weight: 700; color: var(--dark); }
        .stat-label { font-size: 12px; color: var(--gray); margin-top: 4px; }
        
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
        .badge-count { background: rgba(255,255,255,0.2); padding: 4px 10px; border-radius: 20px; font-size: 12px; }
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
        .badge-danger { background: rgba(230,57,70,0.1); color: var(--danger); border: 1px solid var(--danger); }
        .badge-info { background: rgba(6,182,212,0.1); color: var(--info); border: 1px solid var(--info); }
        
        /* Form Controls */
        .form-control, .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
        }
        .form-control:focus, .form-select:focus { outline: none; border-color: var(--primary); }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray); }
        
        /* Row/Col */
        .row { display: flex; flex-wrap: wrap; margin: 0 -8px; }
        .col { padding: 0 8px; flex: 1; min-width: 150px; }
        .filter-group { display: flex; gap: 10px; margin-top: 0; }
        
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
            .santri-info-card { flex-direction: column; text-align: center; }
            .row { flex-direction: column; }
            .col { margin-bottom: 10px; }
            .filter-group { margin-top: 10px; }
            .card-header { flex-direction: column; align-items: flex-start; }
            th:nth-child(4), td:nth-child(4),
            th:nth-child(5), td:nth-child(5),
            th:nth-child(7), td:nth-child(7) { display: none; }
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
            <a href="santri_detail.php?id=<?php echo $santri_id; ?>" class="back-btn">
                <i class="fas fa-arrow-left"></i> Kembali ke Detail Santri
            </a>
            
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1>Riwayat Hafalan</h1>
                    <p>Catatan setoran hafalan santri</p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
            
            <!-- Santri Info -->
            <div class="santri-info-card">
                <div class="santri-avatar">
                    <?php echo strtoupper(substr($santri['nama_lengkap'], 0, 1)); ?>
                </div>
                <div class="santri-details">
                    <h3><?php echo htmlspecialchars($santri['nama_lengkap']); ?></h3>
                    <p>NIS: <?php echo $santri['nis']; ?> • Kelas: <?php echo $santri['kelas'] ?: '-'; ?></p>
                </div>
            </div>
            
            <!-- Filter -->
            <div class="filter-card">
                <h5><i class="fas fa-filter"></i> Filter Riwayat</h5>
                <form method="GET" action="">
                    <input type="hidden" name="id" value="<?php echo $santri_id; ?>">
                    <div class="row">
                        <div class="col">
                            <select class="form-select" name="bulan">
                                <option value="">Semua Bulan</option>
                                <?php foreach ($bulan_options as $value => $label): ?>
                                    <option value="<?php echo $value; ?>" <?php echo $filter_bulan == $value ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <select class="form-select" name="surat">
                                <option value="">Semua Surat</option>
                                <?php foreach ($daftar_surat as $surat): ?>
                                    <option value="<?php echo $surat['surat']; ?>" <?php echo $filter_surat == $surat['surat'] ? 'selected' : ''; ?>><?php echo $surat['surat']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col">
                            <div class="filter-group">
                                <button type="submit" class="btn btn-primary"><i class="fas fa-search"></i> Filter</button>
                                <a href="santri_history.php?id=<?php echo $santri_id; ?>" class="btn btn-outline"><i class="fas fa-redo"></i> Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card total"><div class="stat-icon"><i class="fas fa-book"></i></div><div class="stat-number"><?php echo $total_setoran; ?></div><div class="stat-label">Total Setoran</div></div>
                <div class="stat-card nilai"><div class="stat-icon"><i class="fas fa-star"></i></div><div class="stat-number"><?php echo number_format($rata_nilai, 1); ?></div><div class="stat-label">Rata-rata Nilai</div></div>
                <div class="stat-card juz"><div class="stat-icon"><i class="fas fa-layer-group"></i></div><div class="stat-number"><?php echo $total_juz; ?></div><div class="stat-label">Total Juz</div></div>
                <div class="stat-card surat"><div class="stat-icon"><i class="fas fa-book-open"></i></div><div class="stat-number"><?php echo count($surat_berbeda); ?></div><div class="stat-label">Surat Berbeda</div></div>
            </div>
            
            <!-- Riwayat Table -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-history"></i> Riwayat Setoran Hafalan</h3>
                    <span class="badge-count"><?php echo $total_setoran; ?> Setoran</span>
                </div>
                <div class="card-body">
                    <?php if ($total_setoran > 0): ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>No</th><th>Tanggal</th><th>Surat</th><th>Ayat</th><th>Juz</th><th>Nilai</th><th>Ustadz</th><th>Catatan</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($riwayat as $index => $setoran): 
                                    $nilai = $setoran['nilai'];
                                    if ($nilai >= 90) $nilaiClass = 'badge-success';
                                    elseif ($nilai >= 80) $nilaiClass = 'badge-primary';
                                    elseif ($nilai >= 70) $nilaiClass = 'badge-warning';
                                    else $nilaiClass = 'badge-danger';
                                ?>
                                <tr>
                                    <td><?php echo $index + 1; ?></td>
                                    <td><?php echo date('d/m/Y', strtotime($setoran['tanggal_setor'])); ?><br><small class="text-muted"><?php echo date('H:i', strtotime($setoran['created_at'])); ?></small></td>
                                    <td><strong><?php echo htmlspecialchars($setoran['surat']); ?></strong></td>
                                    <td><?php echo $setoran['ayat_awal']; ?>-<?php echo $setoran['ayat_akhir']; ?></td>
                                    <td><?php echo $setoran['juz'] ? '<span class="badge badge-info">Juz ' . $setoran['juz'] . '</span>' : '-'; ?></td>
                                    <td><span class="badge <?php echo $nilaiClass; ?>"><?php echo $nilai; ?></span></td>
                                    <td><?php echo htmlspecialchars($setoran['nama_ustadz'] ?: '-'); ?></td>
                                    <td><?php echo !empty($setoran['catatan']) ? substr(htmlspecialchars($setoran['catatan']), 0, 30) . (strlen($setoran['catatan']) > 30 ? '...' : '') : '-'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <p>Belum ada data setoran hafalan</p>
                        <a href="setoran_add.php?santri_id=<?php echo $santri_id; ?>" class="btn btn-primary"><i class="fas fa-plus-circle"></i> Tambah Setoran</a>
                    </div>
                    <?php endif; ?>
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
    </script>
</body>
</html>