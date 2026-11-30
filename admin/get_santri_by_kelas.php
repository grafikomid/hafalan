<?php
// hafalan/admin/get_santri_by_kelas.php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

try {
    // Cek session
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        throw new Exception('Akses ditolak');
    }

    if (!isset($_GET['kelas'])) {
        throw new Exception('Parameter kelas tidak ditemukan');
    }

    $kelas = $_GET['kelas'];

    $database = new Database();
    $db = $database->getConnection();
    
    $query = "SELECT id, nis, nama_lengkap, kelas FROM santri 
              WHERE kelas = :kelas AND status = 'aktif'
              ORDER BY nama_lengkap";
    
    $stmt = $db->prepare($query);
    $stmt->bindParam(':kelas', $kelas);
    $stmt->execute();
    
    $santri = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true, 
        'santri' => $santri,
        'total' => count($santri)
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
exit();
?>