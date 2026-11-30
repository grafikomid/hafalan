<?php
// hafalan/includes/sidebar.php

// Cek session (jika belum ada di halaman yang memanggil)
if (!isset($_SESSION)) {
    session_start();
}

// Cek session dan role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit();
}

// Ambil data pengaturan dari database
require_once '../config/database.php';

$madrasah_nama = 'Madrasah Al-Quran';
$madrasah_logo = '';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db) {
        $query = "SELECT nama_madrasah, logo FROM pengaturan WHERE id = 1 LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($pengaturan) {
            $madrasah_nama = !empty($pengaturan['nama_madrasah']) ? $pengaturan['nama_madrasah'] : $madrasah_nama;
            $madrasah_logo = !empty($pengaturan['logo']) ? $pengaturan['logo'] : '';
        }
    }
} catch (Exception $e) {
    error_log("Error loading madrasah data: " . $e->getMessage());
}

// Cek logo path
$logo_path = '';
if (!empty($madrasah_logo)) {
    if (file_exists($madrasah_logo)) {
        $logo_path = $madrasah_logo;
    } elseif (file_exists('../' . $madrasah_logo)) {
        $logo_path = '../' . $madrasah_logo;
    } elseif (file_exists('../admin/' . $madrasah_logo)) {
        $logo_path = '../admin/' . $madrasah_logo;
    }
}

// Tentukan halaman aktif
$current_page = basename($_SERVER['PHP_SELF']);
$current_tab = isset($_GET['tab']) ? $_GET['tab'] : '';

// Waktu salam
date_default_timezone_set('Asia/Jakarta');
$hour = date('H');
if ($hour < 11) $greeting = 'Selamat Pagi';
elseif ($hour < 15) $greeting = 'Selamat Siang';
elseif ($hour < 19) $greeting = 'Selamat Sore';
else $greeting = 'Selamat Malam';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title><?php echo htmlspecialchars($madrasah_nama); ?> - Admin</title>
</head>
<body>

<!-- Sidebar -->
<aside class="sidebar" id="mainSidebar">
    <div class="sidebar-header">
        <div class="logo">
            <?php if(!empty($logo_path) && file_exists($logo_path)): ?>
                <img src="<?php echo htmlspecialchars($logo_path); ?>" alt="Logo" class="logo-img">
            <?php else: ?>
                <i class="fas fa-book-quran"></i>
            <?php endif; ?>
        </div>
        <h5><?php echo htmlspecialchars($madrasah_nama); ?></h5>
        <small>Administrator</small>
    </div>
    
    <nav class="sidebar-nav">
        <div class="nav-items-wrapper">
            <div class="nav-item">
                <a href="dashboard.php" class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>">
                    <i class="fas fa-tachometer-alt nav-icon"></i>
                    <span>Dashboard</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="santri.php" class="nav-link <?php echo $current_page == 'santri.php' ? 'active' : ''; ?>">
                    <i class="fas fa-users nav-icon"></i>
                    <span>Data Santri</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="ustadz.php" class="nav-link <?php echo $current_page == 'ustadz.php' ? 'active' : ''; ?>">
                    <i class="fas fa-user-tie nav-icon"></i>
                    <span>Data Ustadz</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="setoran.php" class="nav-link <?php echo $current_page == 'setoran.php' ? 'active' : ''; ?>">
                    <i class="fas fa-book-quran nav-icon"></i>
                    <span>Setoran Hafalan</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="target.php" class="nav-link <?php echo $current_page == 'target.php' ? 'active' : ''; ?>">
                    <i class="fas fa-bullseye nav-icon"></i>
                    <span>Target Hafalan</span>
                </a>
            </div>
            
            <div class="nav-item">
                <a href="laporan.php" class="nav-link <?php echo $current_page == 'laporan.php' ? 'active' : ''; ?>">
                    <i class="fas fa-chart-bar nav-icon"></i>
                    <span>Laporan</span>
                </a>
            </div>
            
            <!-- Menu Pengaturan dengan Submenu -->
            <div class="nav-item has-submenu">
                <a href="javascript:void(0)" class="nav-link submenu-toggle" data-target="submenu-pengaturan">
                    <i class="fas fa-cog nav-icon"></i>
                    <span>Pengaturan</span>
                    <i class="fas fa-chevron-down submenu-arrow"></i>
                </a>
                <div class="submenu" id="submenu-pengaturan">
                    <a href="pengaturan.php?tab=profil" class="submenu-item <?php echo ($current_page == 'pengaturan.php' && ($current_tab == 'profil' || $current_tab == '')) ? 'active' : ''; ?>">
                        <i class="fas fa-school"></i> Profil Madrasah
                    </a>
                    <a href="pengaturan.php?tab=api-wa" class="submenu-item <?php echo ($current_page == 'pengaturan.php' && $current_tab == 'api-wa') ? 'active' : ''; ?>">
                        <i class="fab fa-whatsapp"></i> API WhatsApp
                    </a>
                    <a href="pengaturan.php?tab=password" class="submenu-item <?php echo ($current_page == 'pengaturan.php' && $current_tab == 'password') ? 'active' : ''; ?>">
                        <i class="fas fa-key"></i> Ubah Password
                    </a>
                    <a href="pengaturan.php?tab=reset" class="submenu-item <?php echo ($current_page == 'pengaturan.php' && $current_tab == 'reset') ? 'active' : ''; ?>">
                        <i class="fas fa-redo"></i> Reset Data
                    </a>
                    <a href="pengaturan.php?tab=system" class="submenu-item <?php echo ($current_page == 'pengaturan.php' && $current_tab == 'system') ? 'active' : ''; ?>">
                        <i class="fas fa-info-circle"></i> Informasi Sistem
                    </a>
                </div>
            </div>
        </div>
        
        <div class="sidebar-footer-nav">
            <div class="nav-item logout-item">
                <a href="../auth/logout.php" class="nav-link logout-link" onclick="return confirmLogout(event)">
                    <i class="fas fa-sign-out-alt nav-icon"></i>
                    <span>Keluar Sistem</span>
                </a>
            </div>
            <div class="sidebar-info">
                <small>v2.1.0 • <?php echo date('Y'); ?></small>
            </div>
        </div>
    </nav>
</aside>

<!-- Mobile Menu Toggle -->
<button class="mobile-menu-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<!-- Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>

<style>
/* Reset */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

:root {
    --primary: #4361ee;
    --primary-dark: #3a56d4;
    --primary-light: #4cc9f0;
    --secondary: #7209b7;
    --danger: #e63946;
    --dark: #1e293b;
}

/* Sidebar */
.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    height: 100%;
    width: 260px;
    background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: white;
    z-index: 1000;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
}

.sidebar-header {
    padding: 20px 16px;
    text-align: center;
    border-bottom: 1px solid rgba(255, 255, 255, 0.15);
}

.sidebar-header .logo {
    font-size: 40px;
    margin-bottom: 8px;
}

.sidebar-header .logo-img {
    width: 50px;
    height: 50px;
    object-fit: contain;
    border-radius: 50%;
}

.sidebar-header h5 {
    font-size: 16px;
    font-weight: 600;
    margin: 8px 0 4px;
}

.sidebar-header small {
    font-size: 12px;
    opacity: 0.8;
}

/* Sidebar Navigation */
.sidebar-nav {
    flex: 1;
    display: flex;
    flex-direction: column;
    padding: 16px 0;
}

.nav-items-wrapper {
    flex: 1;
    padding: 0 12px;
}

.nav-item {
    margin-bottom: 4px;
}

.nav-link {
    display: flex;
    align-items: center;
    padding: 10px 12px;
    color: rgba(255, 255, 255, 0.85);
    text-decoration: none;
    border-radius: 8px;
    gap: 10px;
}

.nav-link:hover {
    background: rgba(255, 255, 255, 0.12);
    color: white;
}

.nav-link.active {
    background: rgba(255, 255, 255, 0.18);
    color: white;
    font-weight: 500;
}

.nav-icon {
    width: 20px;
    text-align: center;
    font-size: 14px;
}

.nav-link span {
    flex: 1;
    font-size: 14px;
}

.submenu-arrow {
    font-size: 11px;
    margin-left: auto;
}

/* Submenu */
.submenu {
    display: none;
    margin-left: 32px;
    margin-top: 4px;
    margin-bottom: 4px;
}

.submenu.open {
    display: block;
}

.submenu-item {
    display: flex;
    align-items: center;
    padding: 8px 12px;
    color: rgba(255, 255, 255, 0.75);
    text-decoration: none;
    border-radius: 6px;
    font-size: 13px;
    gap: 10px;
}

.submenu-item:hover {
    background: rgba(255, 255, 255, 0.1);
    color: white;
}

.submenu-item.active {
    background: rgba(255, 255, 255, 0.15);
    color: white;
}

.submenu-item i {
    width: 18px;
    font-size: 12px;
}

/* Footer Nav */
.sidebar-footer-nav {
    padding: 12px;
    border-top: 1px solid rgba(255, 255, 255, 0.12);
    margin-top: auto;
}

.logout-link {
    background: rgba(230, 57, 70, 0.2);
    color: #ff8a8a !important;
}

.logout-link:hover {
    background: rgba(230, 57, 70, 0.3);
    color: #ff6b6b !important;
}

.sidebar-info {
    text-align: center;
    padding-top: 10px;
    font-size: 11px;
    opacity: 0.6;
}

/* Mobile Menu Toggle */
.mobile-menu-toggle {
    position: fixed;
    top: 12px;
    left: 12px;
    z-index: 1100;
    width: 42px;
    height: 42px;
    border-radius: 8px;
    background: var(--primary);
    color: white;
    border: none;
    cursor: pointer;
    font-size: 18px;
    display: none;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

/* Overlay */
.sidebar-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 999;
    display: none;
}

/* Desktop */
@media (min-width: 992px) {
    .mobile-menu-toggle,
    .sidebar-overlay {
        display: none !important;
    }
    
    .sidebar {
        transform: none !important;
    }
}

/* Mobile */
@media (max-width: 991px) {
    .mobile-menu-toggle {
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .sidebar {
        transform: translateX(-100%);
        width: 280px;
    }
    
    .sidebar.active {
        transform: translateX(0);
    }
    
    .sidebar-overlay.active {
        display: block;
    }
}

/* Scrollbar */
.sidebar::-webkit-scrollbar {
    width: 4px;
}

.sidebar::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.1);
}

.sidebar::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.3);
    border-radius: 4px;
}
</style>

<script>
// Toggle sidebar on mobile
function toggleSidebar() {
    const sidebar = document.getElementById('mainSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

// Toggle submenu
document.querySelectorAll('.submenu-toggle').forEach(function(toggle) {
    toggle.addEventListener('click', function(e) {
        e.preventDefault();
        const targetId = this.getAttribute('data-target');
        const submenu = document.getElementById(targetId);
        
        if (submenu) {
            submenu.classList.toggle('open');
            const arrow = this.querySelector('.submenu-arrow');
            if (arrow) {
                arrow.style.transform = submenu.classList.contains('open') ? 'rotate(180deg)' : '';
            }
        }
    });
});

// Auto open pengaturan submenu if on pengaturan page
if (window.location.pathname.includes('pengaturan.php')) {
    const submenu = document.getElementById('submenu-pengaturan');
    if (submenu) {
        submenu.classList.add('open');
        const toggle = document.querySelector('.submenu-toggle');
        if (toggle) {
            const arrow = toggle.querySelector('.submenu-arrow');
            if (arrow) arrow.style.transform = 'rotate(180deg)';
        }
    }
}

// Confirm logout
function confirmLogout(event) {
    if (!confirm('Apakah Anda yakin ingin keluar dari sistem?')) {
        event.preventDefault();
        return false;
    }
    return true;
}

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('mainSidebar');
    const toggle = document.querySelector('.mobile-menu-toggle');
    
    if (window.innerWidth < 992 && sidebar && sidebar.classList.contains('active')) {
        if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
            toggleSidebar();
        }
    }
});
</script>
</body>
</html>