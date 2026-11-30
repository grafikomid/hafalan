<?php
// header.php

// Cek session
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

// Include database
require_once '../config/database.php';

// Ambil data pengaturan
$madrasah_nama = 'Madrasah Al-Quran';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db) {
        $query = "SELECT nama_madrasah FROM pengaturan WHERE id = 1 LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($pengaturan && !empty($pengaturan['nama_madrasah'])) {
            $madrasah_nama = $pengaturan['nama_madrasah'];
        }
    }
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
}

// Fungsi untuk mendapatkan jumlah notifikasi
function get_unread_notifications($user_id) {
    try {
        $database = new Database();
        $db = $database->getConnection();
        
        $query = "SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0";
        $stmt = $db->prepare($query);
        $stmt->execute([$user_id]);
        $result = $stmt->fetch();
        
        return $result ? $result['count'] : 0;
    } catch (Exception $e) {
        return 0;
    }
}

$notification_count = get_unread_notifications($_SESSION['user_id']);
$user_initials = strtoupper(substr($_SESSION['nama_lengkap'], 0, 2));
?>

<!-- Header -->
<header class="header">
    <div class="header-container">
        <!-- Mobile Menu Button -->
        <button class="mobile-menu-btn" onclick="toggleSidebar()">
            <i class="fas fa-bars"></i>
        </button>
        
        <!-- Brand/Logo -->
        <div class="header-brand">
            <a href="dashboard.php" class="brand-logo">
                <i class="fas fa-book-quran"></i>
            </a>
            <div class="brand-text">
                <h1><?php echo isset($page_title) ? $page_title : 'Dashboard'; ?></h1>
                <p><?php echo date('d/m/Y'); ?></p>
            </div>
        </div>
        
        <!-- Header Actions -->
        <div class="header-actions">
            <!-- Search Box -->
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" class="search-input" placeholder="Cari...">
            </div>
            
            <!-- Notification -->
            <div class="notification-btn" onclick="toggleNotifications()">
                <i class="fas fa-bell"></i>
                <?php if($notification_count > 0): ?>
                    <span class="notification-badge"><?php echo $notification_count; ?></span>
                <?php endif; ?>
            </div>
            
            <!-- User Menu -->
            <div class="user-menu" onclick="toggleUserDropdown()">
                <div class="user-avatar">
                    <?php echo $user_initials; ?>
                </div>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($_SESSION['nama_lengkap']); ?></div>
                    <div class="user-role"><?php echo ucfirst($_SESSION['role']); ?></div>
                </div>
                <i class="fas fa-chevron-down"></i>
            </div>
        </div>
    </div>
    
    <!-- User Dropdown -->
    <div class="user-dropdown" id="userDropdown">
        <a href="profile.php"><i class="fas fa-user"></i> Profil Saya</a>
        <a href="settings.php"><i class="fas fa-cog"></i> Pengaturan</a>
        <a href="help.php"><i class="fas fa-question-circle"></i> Bantuan</a>
        <hr>
        <a href="../auth/logout.php" class="logout-dropdown" onclick="return confirmLogout(event)"><i class="fas fa-sign-out-alt"></i> Keluar Sistem</a>
    </div>
    
    <!-- Notifications Dropdown -->
    <div class="notifications-dropdown" id="notificationsDropdown">
        <div class="dropdown-header">
            <h4>Notifikasi</h4>
            <span><?php echo $notification_count; ?> baru</span>
        </div>
        <div class="dropdown-body">
            <a href="#" class="notification-item">
                <div class="notif-icon bg-primary"><i class="fas fa-book"></i></div>
                <div class="notif-content">
                    <strong>Setoran Baru</strong>
                    <p>Santri menyetor hafalan baru</p>
                    <small>Baru saja</small>
                </div>
            </a>
            <div class="dropdown-footer">
                <a href="notifications.php">Lihat semua notifikasi</a>
            </div>
        </div>
    </div>
</header>

<style>
/* Header */
.header {
    background: white;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
    position: sticky;
    top: 0;
    z-index: 900;
}

.header-container {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 20px;
    gap: 15px;
    flex-wrap: wrap;
}

/* Mobile Menu Button */
.mobile-menu-btn {
    display: none;
    background: #f1f5f9;
    border: none;
    width: 40px;
    height: 40px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 18px;
    color: #1e293b;
}

/* Brand */
.header-brand {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-logo {
    background: #4361ee;
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    text-decoration: none;
    font-size: 20px;
}

.brand-text h1 {
    font-size: 18px;
    font-weight: 600;
    margin: 0;
    color: #1e293b;
}

.brand-text p {
    font-size: 11px;
    color: #64748b;
    margin: 2px 0 0;
}

/* Header Actions */
.header-actions {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}

/* Search Box */
.search-box {
    display: flex;
    align-items: center;
    background: #f1f5f9;
    border-radius: 8px;
    padding: 8px 12px;
    gap: 8px;
}

.search-box i {
    color: #94a3b8;
    font-size: 14px;
}

.search-input {
    border: none;
    background: none;
    outline: none;
    font-size: 13px;
    width: 180px;
}

.search-input::placeholder {
    color: #94a3b8;
}

/* Notification Button */
.notification-btn {
    position: relative;
    background: #f1f5f9;
    width: 40px;
    height: 40px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.notification-btn i {
    font-size: 18px;
    color: #64748b;
}

.notification-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    background: #e63946;
    color: white;
    font-size: 10px;
    font-weight: 600;
    min-width: 18px;
    height: 18px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 5px;
}

/* User Menu */
.user-menu {
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
    padding: 6px 12px;
    border-radius: 8px;
    background: #f1f5f9;
}

.user-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #4361ee;
    color: white;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 14px;
}

.user-info {
    line-height: 1.3;
}

.user-name {
    font-size: 13px;
    font-weight: 600;
    color: #1e293b;
}

.user-role {
    font-size: 10px;
    color: #64748b;
}

.user-menu i {
    font-size: 12px;
    color: #94a3b8;
}

/* Dropdowns */
.user-dropdown,
.notifications-dropdown {
    position: absolute;
    top: 70px;
    right: 20px;
    background: white;
    border-radius: 10px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.15);
    min-width: 240px;
    z-index: 1000;
    display: none;
}

.user-dropdown.show,
.notifications-dropdown.show {
    display: block;
}

.user-dropdown a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 16px;
    color: #1e293b;
    text-decoration: none;
    font-size: 13px;
    border-bottom: 1px solid #e2e8f0;
}

.user-dropdown a:last-child {
    border-bottom: none;
}

.user-dropdown a:hover {
    background: #f8fafc;
}

.user-dropdown hr {
    margin: 0;
    border-color: #e2e8f0;
}

.logout-dropdown {
    color: #e63946 !important;
}

/* Notifications Dropdown */
.notifications-dropdown {
    width: 320px;
}

.dropdown-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 16px;
    border-bottom: 1px solid #e2e8f0;
}

.dropdown-header h4 {
    font-size: 14px;
    font-weight: 600;
    margin: 0;
}

.dropdown-header span {
    font-size: 11px;
    color: #e63946;
}

.dropdown-body {
    max-height: 300px;
    overflow-y: auto;
}

.notification-item {
    display: flex;
    gap: 12px;
    padding: 12px 16px;
    text-decoration: none;
    border-bottom: 1px solid #f1f5f9;
}

.notification-item:hover {
    background: #f8fafc;
}

.notif-icon {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 14px;
    flex-shrink: 0;
}

.bg-primary { background: #4361ee; }

.notif-content {
    flex: 1;
}

.notif-content strong {
    font-size: 13px;
    color: #1e293b;
}

.notif-content p {
    font-size: 12px;
    color: #64748b;
    margin: 2px 0;
}

.notif-content small {
    font-size: 10px;
    color: #94a3b8;
}

.dropdown-footer {
    padding: 10px 16px;
    text-align: center;
    border-top: 1px solid #e2e8f0;
}

.dropdown-footer a {
    text-decoration: none;
    font-size: 12px;
    color: #4361ee;
}

/* Mobile */
@media (max-width: 768px) {
    .mobile-menu-btn {
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    .brand-text h1 {
        font-size: 16px;
    }
    
    .search-box {
        order: 3;
        width: 100%;
        margin-top: 8px;
    }
    
    .search-input {
        width: 100%;
    }
    
    .user-info {
        display: none;
    }
    
    .user-menu {
        padding: 6px;
    }
    
    .user-menu i {
        display: none;
    }
    
    .notifications-dropdown {
        right: 10px;
        width: calc(100% - 20px);
        left: 10px;
    }
    
    .user-dropdown {
        right: 10px;
        left: 10px;
        width: auto;
    }
}

@media (max-width: 480px) {
    .header-container {
        padding: 10px 12px;
    }
    
    .brand-logo {
        width: 36px;
        height: 36px;
        font-size: 16px;
    }
    
    .brand-text h1 {
        font-size: 14px;
    }
    
    .notification-btn {
        width: 36px;
        height: 36px;
    }
}
</style>

<script>
// Toggle sidebar (dari sidebar.php)
function toggleSidebar() {
    const sidebar = document.getElementById('mainSidebar');
    const overlay = document.getElementById('sidebarOverlay');
    if (sidebar) {
        sidebar.classList.toggle('active');
        if (overlay) overlay.classList.toggle('active');
    }
}

// Toggle user dropdown
function toggleUserDropdown() {
    const dropdown = document.getElementById('userDropdown');
    const notifDropdown = document.getElementById('notificationsDropdown');
    
    if (notifDropdown) notifDropdown.classList.remove('show');
    if (dropdown) dropdown.classList.toggle('show');
}

// Toggle notifications dropdown
function toggleNotifications() {
    const dropdown = document.getElementById('notificationsDropdown');
    const userDropdown = document.getElementById('userDropdown');
    
    if (userDropdown) userDropdown.classList.remove('show');
    if (dropdown) dropdown.classList.toggle('show');
}

// Close dropdowns when clicking outside
document.addEventListener('click', function(event) {
    const userMenu = document.querySelector('.user-menu');
    const userDropdown = document.getElementById('userDropdown');
    const notifBtn = document.querySelector('.notification-btn');
    const notifDropdown = document.getElementById('notificationsDropdown');
    
    if (userDropdown && userMenu && !userMenu.contains(event.target) && !userDropdown.contains(event.target)) {
        userDropdown.classList.remove('show');
    }
    
    if (notifDropdown && notifBtn && !notifBtn.contains(event.target) && !notifDropdown.contains(event.target)) {
        notifDropdown.classList.remove('show');
    }
});

// Confirm logout
function confirmLogout(event) {
    if (!confirm('Apakah Anda yakin ingin keluar dari sistem?')) {
        event.preventDefault();
        return false;
    }
    return true;
}

// Search functionality
document.querySelector('.search-input')?.addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        const term = this.value.trim();
        if (term) {
            alert('Pencarian: ' + term);
        }
    }
});
</script>