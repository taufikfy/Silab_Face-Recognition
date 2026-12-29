<?php
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../includes/env.php';

// Konfigurasi database dibaca dari environment / file .env
$db_driver = getenv('DB_DRIVER') ?: 'pgsql';
$db_host   = getenv('DB_HOST') ?: ($db_driver === 'mysql' ? 'db' : '127.0.0.1');
$db_port   = getenv('DB_PORT') ?: ($db_driver === 'mysql' ? '3306' : '5432');
$db_name   = getenv('DB_NAME') ?: 'face_attendance';
$db_user   = getenv('DB_USER') ?: ($db_driver === 'mysql' ? 'root' : 'postgres');
$db_pass   = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

try {
    if ($db_driver === 'pgsql') {
        $dsn = "pgsql:host=$db_host;port=$db_port;dbname=$db_name";
        $pdo = new PDO($dsn, $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec("SET TIME ZONE 'Asia/Jakarta'");
    } else {
        $dsn = "mysql:host=$db_host;port=$db_port;dbname=$db_name;charset=utf8mb4";
        $pdo = new PDO($dsn, $db_user, $db_pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec("SET time_zone = '+07:00'");
    }
} catch (PDOException $e) {
    error_log("Database connection failed in config/database.php: " . $e->getMessage());
    die("Koneksi database gagal. Periksa konfigurasi file .env Anda.");
}
?>
