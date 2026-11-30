<?php
class Database {
    private $host;
    private $db_name;
    private $username;
    private $password;
    private $port;
    public $conn;

    public function __construct() {
        $this->host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? 'localhost');
        $this->db_name = getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? 'hafalan_quran');
        $this->username = getenv('DB_USER') ?: ($_ENV['DB_USER'] ?? 'root');
        $this->password = getenv('DB_PASS') !== false ? getenv('DB_PASS') : ($_ENV['DB_PASS'] ?? '');
        $this->port = getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? '3306');
    }

    public function getConnection() {
        $this->conn = null;
        try {
            $dsn = "mysql:host=" . $this->host . ";port=" . $this->port . ";dbname=" . $this->db_name;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ];
            // Aktifkan SSL untuk koneksi cloud (seperti TiDB)
            if ($this->host !== 'localhost' && $this->host !== '127.0.0.1') {
                $ca_paths = [
                    '/etc/ssl/certs/ca-certificates.crt', // Standard Linux / Vercel
                    '/etc/pki/tls/certs/ca-bundle.crt',
                    'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
                ];
                $ca_found = null;
                foreach ($ca_paths as $p) {
                    if (file_exists($p)) {
                        $ca_found = $p;
                        break;
                    }
                }
                if ($ca_found) {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $ca_found;
                }
                if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }
            }
            $this->conn = new PDO($dsn, $this->username, $this->password, $options);
            $this->conn->exec("set names utf8");
            return $this->conn;
        } catch(PDOException $exception) {
            return false;
        }
    }
}
?>
