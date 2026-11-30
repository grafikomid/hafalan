<?php
// hafalan/admin/get_ustadz_detail.php

// Aktifkan error reporting
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

ob_start();
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Cek session
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        throw new Exception('Akses ditolak');
    }

    if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
        throw new Exception('ID tidak valid');
    }

    $ustadz_id = intval($_GET['id']);

    $database = new Database();
    $db = $database->getConnection();
    
    // Query untuk mengambil detail ustadz
    $query = "SELECT u.*, us.username, us.email, us.created_at as user_created_at 
              FROM ustadz u 
              LEFT JOIN users us ON u.user_id = us.id 
              WHERE u.id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $ustadz_id, PDO::PARAM_INT);
    $stmt->execute();
    
    if ($stmt->rowCount() > 0) {
        $ustadz = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // ==================== TAMBAHKAN AKTIVITAS SETORAN ====================
        
        // 1. Statistik setoran ustadz
        $query_stats = "SELECT 
                        COUNT(*) as total_setoran,
                        AVG(nilai) as rata_nilai,
                        COUNT(DISTINCT santri_id) as total_santri
                        FROM setoran_hafalan 
                        WHERE ustadz_id = :ustadz_id";
        $stmt_stats = $db->prepare($query_stats);
        $stmt_stats->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
        $stmt_stats->execute();
        $stats = $stmt_stats->fetch(PDO::FETCH_ASSOC);
        
        // 2. Setoran terbaru (5 terakhir)
        $query_terbaru = "SELECT sh.*, 
                          s.nama_lengkap as santri_nama,
                          s.nis as santri_nis,
                          s.kelas as santri_kelas
                          FROM setoran_hafalan sh
                          LEFT JOIN santri s ON sh.santri_id = s.id
                          WHERE sh.ustadz_id = :ustadz_id
                          ORDER BY sh.tanggal_setor DESC, sh.created_at DESC
                          LIMIT 10";
        $stmt_terbaru = $db->prepare($query_terbaru);
        $stmt_terbaru->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
        $stmt_terbaru->execute();
        $setoran_terbaru = $stmt_terbaru->fetchAll(PDO::FETCH_ASSOC);
        
        // 3. Distribusi nilai (untuk chart)
        $query_distribusi = "SELECT 
                              SUM(CASE WHEN nilai >= 90 THEN 1 ELSE 0 END) as sangat_baik,
                              SUM(CASE WHEN nilai >= 80 AND nilai < 90 THEN 1 ELSE 0 END) as baik,
                              SUM(CASE WHEN nilai >= 70 AND nilai < 80 THEN 1 ELSE 0 END) as cukup,
                              SUM(CASE WHEN nilai < 70 THEN 1 ELSE 0 END) as kurang,
                              SUM(CASE WHEN nilai IS NULL THEN 1 ELSE 0 END) as belum_dinilai
                              FROM setoran_hafalan 
                              WHERE ustadz_id = :ustadz_id";
        $stmt_distribusi = $db->prepare($query_distribusi);
        $stmt_distribusi->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
        $stmt_distribusi->execute();
        $distribusi = $stmt_distribusi->fetch(PDO::FETCH_ASSOC);
        
        // 4. Setoran per bulan (untuk chart)
        $query_bulanan = "SELECT 
                          DATE_FORMAT(tanggal_setor, '%Y-%m') as bulan,
                          COUNT(*) as total
                          FROM setoran_hafalan 
                          WHERE ustadz_id = :ustadz_id
                          GROUP BY DATE_FORMAT(tanggal_setor, '%Y-%m')
                          ORDER BY bulan DESC
                          LIMIT 6";
        $stmt_bulanan = $db->prepare($query_bulanan);
        $stmt_bulanan->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
        $stmt_bulanan->execute();
        $setoran_bulanan = $stmt_bulanan->fetchAll(PDO::FETCH_ASSOC);
        
        // 5. Santri yang sering diajar (top 5)
        $query_top_santri = "SELECT 
                              s.id,
                              s.nama_lengkap,
                              s.nis,
                              s.kelas,
                              COUNT(*) as total_setoran
                              FROM setoran_hafalan sh
                              LEFT JOIN santri s ON sh.santri_id = s.id
                              WHERE sh.ustadz_id = :ustadz_id
                              GROUP BY s.id
                              ORDER BY total_setoran DESC
                              LIMIT 5";
        $stmt_top_santri = $db->prepare($query_top_santri);
        $stmt_top_santri->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
        $stmt_top_santri->execute();
        $top_santri = $stmt_top_santri->fetchAll(PDO::FETCH_ASSOC);
        
        // Tambahkan data aktivitas ke response
        $ustadz['statistik_setoran'] = [
            'total' => intval($stats['total_setoran'] ?? 0),
            'rata_nilai' => $stats['rata_nilai'] ? number_format($stats['rata_nilai'], 2) : '0.00',
            'total_santri' => intval($stats['total_santri'] ?? 0)
        ];
        $ustadz['setoran_terbaru'] = $setoran_terbaru;
        $ustadz['distribusi_nilai'] = $distribusi;
        $ustadz['setoran_bulanan'] = $setoran_bulanan;
        $ustadz['top_santri'] = $top_santri;
        
        ob_end_clean();
        echo json_encode([
            'success' => true, 
            'ustadz' => $ustadz
        ]);
    } else {
        throw new Exception('Data ustadz tidak ditemukan');
    }
    
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
}
exit();
?>