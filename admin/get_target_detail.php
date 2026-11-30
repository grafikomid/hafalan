<?php
// hafalan/admin/get_target_detail.php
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

    $target_id = intval($_GET['id']);

    $database = new Database();
    $db = $database->getConnection();
    
    $query = "SELECT th.*, 
                     s.nama_lengkap as nama_santri,
                     s.nis,
                     s.kelas as kelas_santri
              FROM target_hafalan th
              LEFT JOIN santri s ON th.santri_id = s.id
              WHERE th.id = :id";
    
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $target_id, PDO::PARAM_INT);
    $stmt->execute();
    
    if ($stmt->rowCount() > 0) {
        $target = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'target' => $target]);
    } else {
        throw new Exception('Data target tidak ditemukan');
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
exit();
?>