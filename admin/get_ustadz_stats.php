<?php
// hafalan/admin/get_ustadz_stats.php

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
    
    $stats = [
        'total_santri' => 0,
        'total_setoran' => 0,
        'santri_list' => [],
        'total_kelas' => 0
    ];
    
    // Hitung total setoran
    $query_setoran = "SELECT COUNT(*) as total FROM setoran_hafalan WHERE ustadz_id = :ustadz_id";
    $stmt_setoran = $db->prepare($query_setoran);
    $stmt_setoran->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
    $stmt_setoran->execute();
    $result_setoran = $stmt_setoran->fetch(PDO::FETCH_ASSOC);
    $stats['total_setoran'] = $result_setoran['total'] ?? 0;
    
    // Hitung jumlah santri unik yang pernah disetorkan
    $query_santri_unik = "SELECT COUNT(DISTINCT santri_id) as total 
                          FROM setoran_hafalan 
                          WHERE ustadz_id = :ustadz_id";
    $stmt_santri_unik = $db->prepare($query_santri_unik);
    $stmt_santri_unik->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
    $stmt_santri_unik->execute();
    $result_santri_unik = $stmt_santri_unik->fetch(PDO::FETCH_ASSOC);
    $stats['total_santri'] = $result_santri_unik['total'] ?? 0;
    
    // Ambil daftar santri
    $query_santri_list = "SELECT DISTINCT s.id, s.nis, s.nama_lengkap, s.status 
                          FROM santri s 
                          INNER JOIN setoran_hafalan sh ON s.id = sh.santri_id 
                          WHERE sh.ustadz_id = :ustadz_id 
                          ORDER BY s.nama_lengkap ASC 
                          LIMIT 10";
    $stmt_santri_list = $db->prepare($query_santri_list);
    $stmt_santri_list->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
    $stmt_santri_list->execute();
    
    while ($santri = $stmt_santri_list->fetch(PDO::FETCH_ASSOC)) {
        $stats['santri_list'][] = [
            'id' => $santri['id'],
            'nis' => $santri['nis'],
            'nama' => $santri['nama_lengkap'],
            'status' => $santri['status']
        ];
    }
    
    // Hitung kelas yang diasuh
    $query_kelas = "SELECT COUNT(*) as total_kelas FROM kelas WHERE ustadz_id = :ustadz_id";
    $stmt_kelas = $db->prepare($query_kelas);
    $stmt_kelas->bindParam(':ustadz_id', $ustadz_id, PDO::PARAM_INT);
    $stmt_kelas->execute();
    $result_kelas = $stmt_kelas->fetch(PDO::FETCH_ASSOC);
    $stats['total_kelas'] = $result_kelas['total_kelas'] ?? 0;
    
    ob_end_clean();
    echo json_encode([
        'success' => true, 
        'stats' => $stats,
        'debug' => [
            'ustadz_id' => $ustadz_id
        ]
    ]);
    
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode([
        'success' => false, 
        'message' => $e->getMessage()
    ]);
}
exit();
?>