<?php
// Vercel Serverless PHP Router
$request_uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Clean path
$path = rtrim($request_uri, '/');
if (empty($path)) {
    $path = '/index.php';
}

$base_dir = dirname(__DIR__);
$target_file = $base_dir . $path;

if (is_dir($target_file)) {
    $target_file .= '/index.php';
}

if (!file_exists($target_file) && file_exists($target_file . '.php')) {
    $target_file .= '.php';
}

if (file_exists($target_file) && substr($target_file, -4) === '.php') {
    // Change directory to the target file's directory so relative includes work
    chdir(dirname($target_file));
    require $target_file;
    exit();
}

// Static files fallback
$ext = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));
$mimes = [
    'css'   => 'text/css',
    'js'    => 'application/javascript',
    'png'   => 'image/png',
    'jpg'   => 'image/jpeg',
    'jpeg'  => 'image/jpeg',
    'gif'   => 'image/gif',
    'svg'   => 'image/svg+xml',
    'ico'   => 'image/x-icon',
    'woff'  => 'font/woff',
    'woff2' => 'font/woff2',
    'ttf'   => 'font/ttf',
    'pdf'   => 'application/pdf',
];

if (file_exists($target_file) && isset($mimes[$ext])) {
    header('Content-Type: ' . $mimes[$ext]);
    readfile($target_file);
    exit();
}

http_response_code(404);
echo "404 - Halaman tidak ditemukan";
