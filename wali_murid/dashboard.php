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
if (isset($_SESSION['nis_santri'])) {
    $query_santri = "SELECT * FROM santri WHERE nis = ?";
    $stmt_santri = $db->prepare($query_santri);
    $stmt_santri->execute([$_SESSION['nis_santri']]);
    $santri_data = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
}

// Hitung total data
$total_santri = count($santri_data);
$total_setoran = 0;
$total_juz = 0;

// Ambil data setoran dan progress
$setoran_data = [];
$progress_data = [];

if ($total_santri > 0) {
    $santri_ids = array_column($santri_data, 'id');
    $placeholders = str_repeat('?,', count($santri_ids) - 1) . '?';
    
    // Ambil setoran terbaru
    $query_setoran = "SELECT s.nama_lengkap, sh.surat, sh.ayat_awal, sh.ayat_akhir, sh.juz, sh.nilai, sh.tanggal_setor, sh.created_at
                     FROM setoran_hafalan sh 
                     JOIN santri s ON sh.santri_id = s.id 
                     WHERE sh.santri_id IN ($placeholders) 
                     ORDER BY sh.tanggal_setor DESC, sh.created_at DESC LIMIT 10";
    $stmt_setoran = $db->prepare($query_setoran);
    $stmt_setoran->execute($santri_ids);
    $setoran_data = $stmt_setoran->fetchAll(PDO::FETCH_ASSOC);
    
    $total_setoran = count($setoran_data);
    
    // Hitung progress per santri
    foreach ($santri_data as $santri) {
        // Hitung total setoran
        $query_count = "SELECT COUNT(*) as total_setoran FROM setoran_hafalan WHERE santri_id = ?";
        $stmt_count = $db->prepare($query_count);
        $stmt_count->execute([$santri['id']]);
        $count_result = $stmt_count->fetch(PDO::FETCH_ASSOC);
        
        // Hitung total juz
        $query_juz = "SELECT COUNT(DISTINCT juz) as total_juz FROM setoran_hafalan WHERE santri_id = ? AND juz IS NOT NULL";
        $stmt_juz = $db->prepare($query_juz);
        $stmt_juz->execute([$santri['id']]);
        $juz_result = $stmt_juz->fetch(PDO::FETCH_ASSOC);
        
        // Hitung rata-rata nilai
        $query_nilai = "SELECT AVG(nilai) as rata_nilai FROM setoran_hafalan WHERE santri_id = ?";
        $stmt_nilai = $db->prepare($query_nilai);
        $stmt_nilai->execute([$santri['id']]);
        $nilai_result = $stmt_nilai->fetch(PDO::FETCH_ASSOC);
        
        // Hitung setoran terakhir
        $query_last = "SELECT surat, ayat_awal, ayat_akhir, juz, tanggal_setor 
                      FROM setoran_hafalan 
                      WHERE santri_id = ? 
                      ORDER BY tanggal_setor DESC, created_at DESC 
                      LIMIT 1";
        $stmt_last = $db->prepare($query_last);
        $stmt_last->execute([$santri['id']]);
        $last_result = $stmt_last->fetch(PDO::FETCH_ASSOC);
        
        $progress_data[$santri['id']] = [
            'nama' => $santri['nama_lengkap'],
            'total_setoran' => $count_result['total_setoran'] ?? 0,
            'total_juz' => $juz_result['total_juz'] ?? 0,
            'rata_nilai' => round($nilai_result['rata_nilai'] ?? 0, 1),
            'progress_percent' => min((($juz_result['total_juz'] ?? 0) / 30) * 100, 100),
            'last_setoran' => $last_result['surat'] ?? null,
            'last_ayat' => $last_result ? ($last_result['ayat_awal'] . '-' . $last_result['ayat_akhir']) : null,
            'last_juz' => $last_result['juz'] ?? null,
            'last_date' => $last_result['tanggal_setor'] ?? null
        ];
        
        $total_juz += ($juz_result['total_juz'] ?? 0);
    }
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
    <title>Dashboard - Sistem Hafalan Quran</title>
    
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
        
        /* Santri Card */
        .santri-card {
            background: white;
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: var(--shadow);
            margin-bottom: 16px;
        }
        .santri-card:last-child { margin-bottom: 0; }
        .santri-card-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            padding: 16px;
            color: white;
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        .santri-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            font-weight: 700;
            color: var(--primary);
            flex-shrink: 0;
        }
        .santri-info { flex: 1; }
        .santri-info h5 { font-size: 1rem; margin: 0 0 4px 0; }
        .santri-info p { font-size: 0.75rem; margin: 0; opacity: 0.9; }
        .santri-card-body { padding: 16px; }
        
        /* Progress Bar */
        .progress-custom {
            height: 6px;
            background: var(--light-gray);
            border-radius: 3px;
            overflow: hidden;
        }
        .progress-fill {
            height: 100%;
            background: var(--primary);
            border-radius: 3px;
        }
        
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
        
        /* Table */
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th, td { border: 1px solid #ddd; padding: 10px 12px; text-align: left; vertical-align: middle; }
        th { background: #f8fafc; font-weight: 600; }
        
        /* Row */
        .row { display: flex; flex-wrap: wrap; margin: 0 -10px; }
        .col { padding: 0 10px; flex: 1; min-width: 120px; }
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-warning { background: rgba(245,158,11,0.1); color: var(--warning); border-left: 4px solid var(--warning); }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 40px; color: var(--gray); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; opacity: 0.5; }
        .text-center { text-align: center; }
        .text-muted { color: var(--gray); }
        
        /* Last Setoran Info */
        .last-setoran {
            background: #f8fafc;
            border-radius: 8px;
            padding: 8px 12px;
            margin-top: 12px;
        }
        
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
        }
        
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .santri-card-header { flex-direction: column; text-align: center; }
            .santri-avatar { margin: 0 auto; }
            .row { flex-direction: column; }
            .col { margin-bottom: 16px; }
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
                <div class="nav-item"><a href="dashboard.php" class="nav-link active"><i class="fas fa-tachometer-alt nav-icon"></i> Dashboard</a></div>
                <div class="nav-item"><a href="santri.php" class="nav-link"><i class="fas fa-child nav-icon"></i> Data Anak</a></div>
                <div class="nav-item"><a href="setoran.php" class="nav-link"><i class="fas fa-book-quran nav-icon"></i> Setoran Hafalan</a></div>
                <div class="nav-item"><a href="progress.php" class="nav-link"><i class="fas fa-chart-line nav-icon"></i> Progress</a></div>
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
                    <p>Dashboard Wali Murid • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>

            <?php if ($total_santri === 0): ?>
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i> Data santri tidak ditemukan! NIS: <?php echo $_SESSION['nis_santri'] ?? 'N/A'; ?>
            </div>
            <?php else: ?>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-child"></i></div><div class="stat-number"><?php echo $total_santri; ?></div><div class="stat-label">Total Anak</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-book"></i></div><div class="stat-number"><?php echo $total_setoran; ?></div><div class="stat-label">Total Setoran</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-layer-group"></i></div><div class="stat-number"><?php echo $total_juz; ?></div><div class="stat-label">Juz Terselesaikan</div></div>
                <div class="stat-card"><div class="stat-icon"><i class="fas fa-calendar"></i></div><div class="stat-number"><?php echo date('d/m/Y'); ?></div><div class="stat-label">Hari Ini</div></div>
            </div>

            <!-- Data Anak Saya -->
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-child"></i> Data Anak Saya</h3></div>
                <div class="card-body">
                    <?php foreach ($santri_data as $santri): 
                        $progress = $progress_data[$santri['id']] ?? [];
                        $initials = strtoupper(substr($santri['nama_lengkap'], 0, 2));
                    ?>
                    <div class="santri-card">
                        <div class="santri-card-header">
                            <div class="santri-avatar"><?php echo $initials; ?></div>
                            <div class="santri-info">
                                <h5><?php echo htmlspecialchars($santri['nama_lengkap']); ?></h5>
                                <p>NIS: <?php echo $santri['nis']; ?> • Kelas: <?php echo $santri['kelas'] ?: '-'; ?></p>
                            </div>
                            <div><span class="badge badge-success"><?php echo $santri['status'] == 'aktif' ? 'Aktif' : 'Nonaktif'; ?></span></div>
                        </div>
                        <div class="santri-card-body">
                            <div class="row">
                                <div class="col">
                                    <div class="text-muted small">Total Setoran</div>
                                    <div class="fw-bold"><?php echo $progress['total_setoran'] ?? 0; ?>x</div>
                                </div>
                                <div class="col">
                                    <div class="text-muted small">Juz Selesai</div>
                                    <div class="fw-bold"><?php echo $progress['total_juz'] ?? 0; ?>/30</div>
                                </div>
                                <div class="col">
                                    <div class="text-muted small">Rata-rata Nilai</div>
                                    <div class="fw-bold"><?php echo $progress['rata_nilai'] ?? 0; ?></div>
                                </div>
                            </div>
                            <div class="mt-2">
                                <div class="d-flex justify-content-between small mb-1"><span>Progress Hafalan</span><span><?php echo round($progress['progress_percent'] ?? 0); ?>%</span></div>
                                <div class="progress-custom"><div class="progress-fill" style="width: <?php echo $progress['progress_percent'] ?? 0; ?>%"></div></div>
                            </div>
                            <?php if ($progress['last_setoran']): ?>
                            <div class="last-setoran">
                                <div class="small text-muted">Setoran Terakhir</div>
                                <div class="fw-bold"><?php echo htmlspecialchars($progress['last_setoran']); ?></div>
                                <div class="small">Ayat <?php echo $progress['last_ayat']; ?> <?php if ($progress['last_juz']): ?>• Juz <?php echo $progress['last_juz']; ?><?php endif; ?></div>
                                <div class="small text-muted"><?php echo date('d/m/Y', strtotime($progress['last_date'])); ?></div>
                            </div>
                            <?php endif; ?>
                            <div class="d-flex gap-2 mt-3">
                                <a href="santri_detail.php?id=<?php echo $santri['id']; ?>" class="btn btn-primary flex-grow-1"><i class="fas fa-eye"></i> Detail</a>
                                <a href="setoran.php?santri_id=<?php echo $santri['id']; ?>" class="btn btn-outline flex-grow-1"><i class="fas fa-book"></i> Setoran</a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Setoran Terbaru -->
            <?php if ($total_setoran > 0): ?>
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-history"></i> Setoran Terbaru</h3></div>
                <div class="card-body">
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>No</th><th>Santri</th><th>Surat & Ayat</th><th>Nilai</th><th>Tanggal</th></tr>
                            </thead>
                            <tbody>
                                <?php $no = 1; ?>
                                <?php foreach ($setoran_data as $setoran): 
                                    $nilai = $setoran['nilai'];
                                    if ($nilai >= 90) $nilaiClass = 'badge-success';
                                    elseif ($nilai >= 80) $nilaiClass = 'badge-primary';
                                    elseif ($nilai >= 70) $nilaiClass = 'badge-warning';
                                    else $nilaiClass = 'badge-danger';
                                ?>
                                <tr>
                                    <td><?php echo $no++; ?></td>
                                    <td><strong><?php echo htmlspecialchars($setoran['nama_lengkap']); ?></strong></td>
                                    <td><strong><?php echo htmlspecialchars($setoran['surat']); ?></strong><br><small class="text-muted">Ayat <?php echo $setoran['ayat_awal']; ?>-<?php echo $setoran['ayat_akhir']; ?></small></td>
                                    <td><span class="badge <?php echo $nilaiClass; ?>"><?php echo $nilai; ?></span></td>
                                    <td><?php echo date('d/m/Y', strtotime($setoran['tanggal_setor'])); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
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