<?php
// footer.php

// Cek session
if (!isset($_SESSION)) {
    session_start();
}

$current_year = date('Y');

// Ambil data pengaturan
require_once '../config/database.php';

$madrasah_nama = 'Madrasah Al-Quran';
$madrasah_alamat = 'Jl. Pendidikan No. 123, Kota Madani';
$madrasah_telp = '(021) 1234-5678';
$madrasah_email = 'info@madrasahquran.id';

try {
    $database = new Database();
    $db = $database->getConnection();
    
    if ($db) {
        $query = "SELECT nama_madrasah, alamat, telepon, email FROM pengaturan WHERE id = 1 LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $pengaturan = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($pengaturan) {
            $madrasah_nama = !empty($pengaturan['nama_madrasah']) ? $pengaturan['nama_madrasah'] : $madrasah_nama;
            $madrasah_alamat = !empty($pengaturan['alamat']) ? $pengaturan['alamat'] : $madrasah_alamat;
            $madrasah_telp = !empty($pengaturan['telepon']) ? $pengaturan['telepon'] : $madrasah_telp;
            $madrasah_email = !empty($pengaturan['email']) ? $pengaturan['email'] : $madrasah_email;
        }
    }
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
}
?>

<!-- Footer -->
<footer class="footer">
    <div class="footer-container">
        <div class="footer-grid">
            <!-- Company Info -->
            <div class="footer-col">
                <h4><?php echo htmlspecialchars($madrasah_nama); ?></h4>
                <p><?php echo htmlspecialchars($madrasah_alamat); ?></p>
                <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($madrasah_telp); ?></p>
                <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($madrasah_email); ?></p>
            </div>
            
            <!-- Quick Links -->
            <div class="footer-col">
                <h4>Tautan Cepat</h4>
                <ul>
                    <li><a href="../index.php"><i class="fas fa-home"></i> Beranda</a></li>
                    <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
                    <li><a href="../auth/logout.php" class="logout-link" onclick="return confirmLogout(event)"><i class="fas fa-sign-out-alt"></i> Keluar</a></li>
                </ul>
            </div>
            
            <!-- System Menu -->
            <div class="footer-col">
                <h4>Sistem</h4>
                <ul>
                    <?php if(isset($_SESSION['role'])): ?>
                        <?php if($_SESSION['role'] == 'admin'): ?>
                            <li><a href="santri.php"><i class="fas fa-users"></i> Data Santri</a></li>
                            <li><a href="setoran.php"><i class="fas fa-book-quran"></i> Setoran</a></li>
                            <li><a href="laporan.php"><i class="fas fa-chart-bar"></i> Laporan</a></li>
                            <li><a href="pengaturan.php"><i class="fas fa-cog"></i> Pengaturan</a></li>
                        <?php elseif($_SESSION['role'] == 'pengampu'): ?>
                            <li><a href="../pengampu/santri_bimbingan.php"><i class="fas fa-users"></i> Santri Bimbingan</a></li>
                            <li><a href="../pengampu/setoran.php"><i class="fas fa-book-quran"></i> Setoran</a></li>
                            <li><a href="../pengampu/laporan.php"><i class="fas fa-chart-bar"></i> Laporan</a></li>
                        <?php elseif($_SESSION['role'] == 'wali_murid'): ?>
                            <li><a href="../wali_murid/monitoring.php"><i class="fas fa-chart-line"></i> Monitoring</a></li>
                            <li><a href="../wali_murid/prestasi.php"><i class="fas fa-trophy"></i> Prestasi</a></li>
                        <?php endif; ?>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
        
        <div class="footer-bottom">
            <div class="copyright">
                &copy; <?php echo $current_year; ?> <?php echo htmlspecialchars($madrasah_nama); ?>. 
                <span>Versi 2.1.0</span>
            </div>
        </div>
    </div>
</footer>

<style>
.footer {
    background: #1e293b;
    color: #e2e8f0;
    padding: 30px 20px 20px;
    margin-top: 40px;
}

.footer-container {
    max-width: 1200px;
    margin: 0 auto;
}

.footer-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 30px;
    margin-bottom: 30px;
}

.footer-col {
    flex: 1;
    min-width: 200px;
}

.footer-col h4 {
    color: white;
    font-size: 16px;
    margin-bottom: 15px;
    font-weight: 600;
}

.footer-col p {
    font-size: 13px;
    margin-bottom: 8px;
    line-height: 1.5;
    color: #cbd5e1;
}

.footer-col p i {
    width: 20px;
    color: #4cc9f0;
}

.footer-col ul {
    list-style: none;
    padding: 0;
}

.footer-col ul li {
    margin-bottom: 10px;
}

.footer-col ul li a {
    color: #cbd5e1;
    text-decoration: none;
    font-size: 13px;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.footer-col ul li a:hover {
    color: white;
}

.footer-col ul li a i {
    width: 18px;
    font-size: 12px;
}

.logout-link {
    color: #ff8a8a !important;
}

.logout-link:hover {
    color: #ff6b6b !important;
}

.footer-bottom {
    text-align: center;
    padding-top: 20px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    font-size: 12px;
    color: #94a3b8;
}

.footer-bottom span {
    margin-left: 8px;
}

/* Mobile */
@media (max-width: 768px) {
    .footer {
        padding: 25px 16px 16px;
    }
    
    .footer-grid {
        flex-direction: column;
        gap: 25px;
    }
    
    .footer-col {
        text-align: center;
    }
    
    .footer-col ul li a {
        justify-content: center;
    }
    
    .footer-col p i {
        width: 24px;
    }
}

@media print {
    .footer {
        display: none;
    }
}
</style>

<script>
function confirmLogout(event) {
    if (!confirm('Apakah Anda yakin ingin keluar dari sistem?')) {
        event.preventDefault();
        return false;
    }
    return true;
}
</script>
</body>
</html>