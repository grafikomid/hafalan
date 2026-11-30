<?php
// Script untuk reset password dengan hash yang benar
$host = "localhost";
$dbname = "hafalan_quran";
$username = "root";
$password = "";

try {
    $conn = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h3>Reset Password Sistem Hafalan Quran</h3>";
    echo "Connected to database successfully!<br><br>";
    
    // Hash untuk password 'admin123'
    $new_password = 'admin123';
    $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
    echo "Password: " . $new_password . "<br>";
    echo "Hash: " . $new_password_hash . "<br><br>";
    
    // Test verification
    echo "Verification test: " . (password_verify($new_password, $new_password_hash) ? 'SUCCESS' : 'FAILED') . "<br><br>";
    
    // Hapus user lama
    $conn->exec("DELETE FROM users");
    echo "✅ Old users deleted<br>";
    
    // Buat user baru
    $users = [
        ['admin', $new_password_hash, 'admin', 'Administrator', 'admin@madrasah.sch.id'],
        ['ustadz', $new_password_hash, 'pengampu', 'Ustadz Ahmad', 'ustadz@madrasah.sch.id'],
        ['wali', $new_password_hash, 'wali_murid', 'Wali Murid', 'wali@madrasah.sch.id']
    ];
    
    $stmt = $conn->prepare("INSERT INTO users (username, password, role, nama_lengkap, email) VALUES (?, ?, ?, ?, ?)");
    
    foreach ($users as $user) {
        $stmt->execute($user);
        echo "✅ User created: " . $user[0] . "<br>";
    }
    
    echo "<br><strong>🎉 SUCCESS! All users created!</strong><br>";
    echo "<strong>You can now login with:</strong><br>";
    echo "- 🔑 Username: <strong>admin</strong>, Password: <strong>admin123</strong> (Role: Admin)<br>";
    echo "- 🔑 Username: <strong>ustadz</strong>, Password: <strong>admin123</strong> (Role: Pengampu)<br>";
    echo "- 🔑 Username: <strong>wali</strong>, Password: <strong>admin123</strong> (Role: Wali Murid)<br>";
    
    echo "<br><a href='auth/login.php' class='btn btn-success'>Go to Login Page</a>";
    
} catch(PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>