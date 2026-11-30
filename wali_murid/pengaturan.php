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

// Cari user berdasarkan session username
$user_data = [];
$error_message = '';

if (isset($_SESSION['username'])) {
    $query_user = "SELECT * FROM users WHERE username = ?";
    $stmt_user = $db->prepare($query_user);
    $stmt_user->execute([$_SESSION['username']]);
    $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);
    
    if (!$user_data) {
        if (isset($_SESSION['nis_santri'])) {
            $query_santri = "SELECT * FROM santri WHERE nis = ?";
            $stmt_santri = $db->prepare($query_santri);
            $stmt_santri->execute([$_SESSION['nis_santri']]);
            $santri = $stmt_santri->fetch(PDO::FETCH_ASSOC);
            
            if ($santri) {
                $user_data = [
                    'id' => $_SESSION['user_id'] ?? 0,
                    'username' => $_SESSION['username'] ?? '',
                    'nama_lengkap' => $santri['wali_murid'] ?? 'Wali Murid',
                    'email' => '',
                    'role' => 'wali_murid',
                    'created_at' => $santri['created_at'] ?? date('Y-m-d H:i:s')
                ];
            } else {
                $error_message = "Data santri dengan NIS " . htmlspecialchars($_SESSION['nis_santri'] ?? 'N/A') . " tidak ditemukan!";
            }
        } else {
            $error_message = "Session username tidak ditemukan!";
        }
    }
} else {
    $error_message = "Session username tidak ditemukan!";
}

// Cari santri berdasarkan NIS dari session
$santri_data = [];
if (isset($_SESSION['nis_santri'])) {
    $query_santri = "SELECT * FROM santri WHERE nis = ?";
    $stmt_santri = $db->prepare($query_santri);
    $stmt_santri->execute([$_SESSION['nis_santri']]);
    $santri_data = $stmt_santri->fetchAll(PDO::FETCH_ASSOC);
}

// Handle update nomor WA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_wa') {
    $nomor_wa = $_POST['nomor_wa'] ?? '';
    $santri_id = $_POST['santri_id'] ?? 0;
    
    $regexWA = '/^62\d{9,13}$/';
    if (preg_match($regexWA, $nomor_wa)) {
        $query_update = $db->prepare("UPDATE santri SET telepon_wali = ? WHERE id = ?");
        $success = $query_update->execute([$nomor_wa, $santri_id]);
        
        if ($success) {
            $success_message = "Nomor WhatsApp berhasil diperbarui!";
        } else {
            $error_message = "Gagal memperbarui nomor WhatsApp";
        }
    } else {
        $error_message = "Format nomor WhatsApp tidak valid! Gunakan format 62xxxxxxxxxxx";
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
    <title>Pengaturan - Sistem Hafalan Quran</title>
    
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
        
        /* Profile Header */
        .profile-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            padding: 30px;
            text-align: center;
            color: white;
            border-radius: var(--border-radius);
            margin-bottom: 20px;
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
        .profile-name { font-size: 1.3rem; font-weight: 700; margin-bottom: 4px; }
        .profile-role { font-size: 0.85rem; opacity: 0.9; margin-bottom: 10px; }
        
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
        
        /* Form */
        .form-group { margin-bottom: 16px; }
        .form-label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; }
        .form-control {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--light-gray);
            border-radius: 8px;
            font-size: 13px;
        }
        .form-control:focus { outline: none; border-color: var(--primary); }
        .form-text { font-size: 11px; color: var(--gray); margin-top: 4px; }
        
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
        
        /* Alert */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: rgba(16,185,129,0.1); color: var(--success); border-left: 4px solid var(--success); }
        .alert-danger { background: rgba(230,57,70,0.1); color: var(--danger); border-left: 4px solid var(--danger); }
        .alert-warning { background: rgba(245,158,11,0.1); color: var(--warning); border-left: 4px solid var(--warning); }
        .alert-info { background: rgba(6,182,212,0.1); color: var(--info); border-left: 4px solid var(--info); }
        
        /* Row/Col */
        .row { display: flex; flex-wrap: wrap; margin: 0 -10px; }
        .col { padding: 0 10px; flex: 1; min-width: 200px; }
        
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
            .info-grid { grid-template-columns: 1fr; }
        }
        
        @media (max-width: 768px) {
            .dashboard-header { flex-direction: column; align-items: flex-start; }
            .header-actions { width: 100%; justify-content: flex-start; }
            .row { flex-direction: column; }
            .col { margin-bottom: 12px; }
            .action-buttons { flex-direction: column; }
            .action-buttons .btn { width: 100%; justify-content: center; }
            .profile-header { padding: 20px; }
            .profile-avatar { width: 80px; height: 80px; font-size: 2rem; }
            .profile-name { font-size: 1.1rem; }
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
                <div class="nav-item"><a href="laporan.php" class="nav-link"><i class="fas fa-file-alt nav-icon"></i> Laporan</a></div>
                <div class="nav-item"><a href="pengaturan.php" class="nav-link active"><i class="fas fa-cog nav-icon"></i> Pengaturan</a></div>
                <div class="nav-item"><a href="../auth/logout.php" class="nav-link" style="color: #ef4444;"><i class="fas fa-sign-out-alt nav-icon"></i> Logout</a></div>
            </nav>
        </aside>
        
        <!-- Main Content -->
        <main class="main-content">
            <!-- Header -->
            <div class="dashboard-header">
                <div class="header-title">
                    <h1><?php echo $greeting; ?>, <?php echo htmlspecialchars($_SESSION['nama_lengkap'] ?? ($user_data['nama_lengkap'] ?? 'Pengguna')); ?>!</h1>
                    <p>Pengaturan Akun • <?php echo $tanggal_lengkap; ?></p>
                </div>
                <div class="header-actions">
                    <a href="../auth/logout.php" class="btn btn-outline" onclick="return confirm('Yakin ingin keluar?')">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>

            <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger"><i class="fas fa-exclamation-triangle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($success_message)): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($user_data)): ?>
            
            <!-- Profile Header -->
            <div class="profile-header">
                <div class="profile-avatar">
                    <?php 
                    $nama_tampilan = $user_data['nama_lengkap'] ?? ($_SESSION['nama_lengkap'] ?? 'WM');
                    echo strtoupper(substr($nama_tampilan, 0, 2));
                    ?>
                </div>
                <div class="profile-name"><?php echo htmlspecialchars($nama_tampilan); ?></div>
                <div class="profile-role">Wali Murid</div>
                <span class="badge badge-success"><i class="fas fa-circle"></i> Akun Aktif</span>
            </div>
            
            <!-- Informasi Akun -->
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-user-circle"></i> Informasi Akun</h3></div>
                <div class="card-body">
                    <div class="info-grid">
                        <div class="info-card"><div class="info-label"><i class="fas fa-user"></i> Username</div><div class="info-value"><?php echo htmlspecialchars($user_data['username'] ?? $_SESSION['username'] ?? '-'); ?></div></div>
                        <div class="info-card"><div class="info-label"><i class="fas fa-user-friends"></i> Nama Lengkap</div><div class="info-value"><?php echo htmlspecialchars($user_data['nama_lengkap'] ?? $_SESSION['nama_lengkap'] ?? '-'); ?></div></div>
                        <div class="info-card"><div class="info-label"><i class="fas fa-shield-alt"></i> Role</div><div class="info-value"><span class="badge badge-primary">Wali Murid</span></div></div>
                        <div class="info-card"><div class="info-label"><i class="fas fa-calendar"></i> Bergabung Sejak</div><div class="info-value"><?php echo date('d F Y', strtotime($user_data['created_at'] ?? date('Y-m-d'))); ?></div></div>
                    </div>
                </div>
            </div>
            
            <!-- Update Nomor WhatsApp -->
            <?php if (!empty($santri_data)): ?>
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-phone"></i> Update Nomor WhatsApp</h3></div>
                <div class="card-body">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="update_wa">
                        <input type="hidden" name="santri_id" value="<?php echo $santri_data[0]['id']; ?>">
                        
                        <div class="row">
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label">Nomor WhatsApp</label>
                                    <input type="text" class="form-control" name="nomor_wa" value="<?php echo htmlspecialchars($santri_data[0]['telepon_wali'] ?? ''); ?>" placeholder="6281234567890" required>
                                    <div class="form-text">Format: 6281234567890 (tanpa + dan spasi)</div>
                                </div>
                            </div>
                            <div class="col">
                                <div class="form-group">
                                    <label class="form-label">Konfirmasi Nomor WhatsApp</label>
                                    <input type="text" class="form-control" name="konfirmasi_nomor_wa" placeholder="Ketikan ulang nomor" required>
                                    <div class="form-text">Pastikan nomor WhatsApp benar</div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="action-buttons">
                            <button type="reset" class="btn btn-outline"><i class="fas fa-redo"></i> Reset</button>
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Nomor WhatsApp</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Informasi Anak Terkait -->
            <?php if (!empty($santri_data)): ?>
            <div class="card">
                <div class="card-header"><h3 class="card-title"><i class="fas fa-child"></i> Anak Terkait</h3></div>
                <div class="card-body">
                    <?php foreach ($santri_data as $santri): ?>
                    <div class="info-card mb-2">
                        <div class="info-label"><i class="fas fa-user-graduate"></i> Nama Santri</div>
                        <div class="info-value"><?php echo htmlspecialchars($santri['nama_lengkap']); ?></div>
                        <div class="info-label mt-2"><i class="fas fa-id-card"></i> NIS</div>
                        <div class="info-value"><?php echo $santri['nis']; ?></div>
                        <div class="info-label mt-2"><i class="fas fa-chalkboard"></i> Kelas</div>
                        <div class="info-value"><?php echo $santri['kelas'] ?: '-'; ?></div>
                    </div>
                    <?php endforeach; ?>
                    
                    <div class="alert alert-info mt-3">
                        <i class="fas fa-info-circle"></i> Akun wali murid ini terkait dengan data santri di atas berdasarkan NIS yang digunakan saat login.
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
        
        // Validasi nomor WA
        document.querySelector('form')?.addEventListener('submit', function(e) {
            const nomorWA = document.querySelector('input[name="nomor_wa"]').value.trim();
            const konfirmasi = document.querySelector('input[name="konfirmasi_nomor_wa"]').value.trim();
            const regexWA = /^62\d{9,13}$/;
            
            if (!regexWA.test(nomorWA)) {
                e.preventDefault();
                alert('Format nomor WhatsApp tidak valid! Gunakan format 62xxxxxxxxxxx');
                return false;
            }
            
            if (nomorWA !== konfirmasi) {
                e.preventDefault();
                alert('Nomor WhatsApp dan konfirmasi tidak cocok!');
                return false;
            }
            
            return true;
        });
    </script>
</body>
</html>