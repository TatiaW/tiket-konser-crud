<?php
$host     = "172.16.53.135"; // Sesuaikan jika IP Ubuntu VirtualBox berubah
$port     = "5432";
$dbname   = "db_tiket_konser";
$user     = "postgres";
$password = "tatia076";

try {
    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname;";
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    // Pesan ini hanya muncul jika file koneksi.php dibuka langsung untuk pengetesan
    if (basename($_SERVER['PHP_SELF']) === 'koneksi.php') {
        echo "<h3 style='color:green;'>Koneksi ke PostgreSQL Ubuntu (db_tiket_konser) BERHASIL!</h3>";
    }
} catch (PDOException $e) {
    die("<h3 style='color:red;'>Koneksi Database Gagal:</h3> " . $e->getMessage());
}