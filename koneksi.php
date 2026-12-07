<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host     = "172.16.53.135"; // Di Ubuntu nanti tetap pakai "localhost"
$port     = "5432";
$dbname   = "db_tiket_konser";
$user     = "postgres";
$password = 'tatia076';

try {
    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname;";
    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("<h3 style='color:red;'>Koneksi Database Gagal:</h3> " . $e->getMessage());
}

// Mengecek apakah custom index (idx_email & idx_unique_kode_tiket) sedang aktif di PostgreSQL
function cekStatusIndex(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT indexname, indexdef
        FROM pg_indexes
        WHERE tablename = 'tiket'
          AND indexname IN ('idx_unique_kode_tiket', 'idx_email')
        ORDER BY indexname
    ");
    $indexes = $stmt->fetchAll();
    return [
        'aktif'   => count($indexes) > 0,
        'jumlah'  => count($indexes),
        'daftar'  => $indexes
    ];
}

// Mengekstrak metode Scan & Execution Time dari output EXPLAIN ANALYZE
function ekstrakMetrikExplain(array $planLines): array {
    $scanType      = 'Unknown';
    $planningTime  = '-';
    $executionTime = '-';

    foreach ($planLines as $line) {
        if ($scanType === 'Unknown') {
            if (stripos($line, 'Bitmap Index Scan') !== false) $scanType = 'Bitmap Index Scan';
            elseif (stripos($line, 'Index Only Scan') !== false) $scanType = 'Index Only Scan';
            elseif (stripos($line, 'Index Scan') !== false) $scanType = 'Index Scan';
            elseif (stripos($line, 'Seq Scan') !== false) $scanType = 'Seq Scan (Full Table)';
            elseif (stripos($line, 'Insert on tiket') !== false) $scanType = 'Insert + Index Write';
            elseif (stripos($line, 'Update on tiket') !== false) $scanType = 'Update + Index Re-index';
            elseif (stripos($line, 'Delete on tiket') !== false) $scanType = 'Delete + Index Update';
        }
        if (preg_match('/Planning Time:\s*([0-9.]+)\s*ms/i', $line, $m)) {
            $planningTime = $m[1] . ' ms';
        }
        if (preg_match('/Execution Time:\s*([0-9.]+)\s*ms/i', $line, $m)) {
            $executionTime = $m[1] . ' ms';
        }
    }

    return [
        'scan_type'      => $scanType,
        'planning_time'  => $planningTime,
        'execution_time' => $executionTime
    ];
}

// Menyimpan detail query terakhir & menambahkan ke riwayat Monitor Log
function simpanLogQuery(bool $isIndexed, string $operasi, string $sqlDisplay, array $planLines): void {
    $metrik = ekstrakMetrikExplain($planLines);
    $statusLabel = $isIndexed ? 'Sesudah Index (ON)' : 'Sebelum Index (OFF)';

    // Sesuaikan label operasi tulis jika index sedang OFF
    if (!$isIndexed && in_array($operasi, ['INSERT', 'UPDATE', 'DELETE'], true)) {
        $metrik['scan_type'] = ucfirst(strtolower($operasi)) . ' Tanpa Custom Index';
    }

    $entry = [
        'waktu'          => date('H:i:s'),
        'status_index'   => $statusLabel,
        'is_indexed'     => $isIndexed,
        'operasi'        => $operasi,
        'scan_type'      => $metrik['scan_type'],
        'planning_time'  => $metrik['planning_time'],
        'execution_time' => $metrik['execution_time'],
        'sql'            => $sqlDisplay,
        'plan_text'      => implode("\n", $planLines)
    ];

    $_SESSION['last_query_detail'] = $entry;

    if (!isset($_SESSION['query_logs'])) {
        $_SESSION['query_logs'] = [];
    }
    array_unshift($_SESSION['query_logs'], $entry);
    $_SESSION['query_logs'] = array_slice($_SESSION['query_logs'], 0, 20);
}