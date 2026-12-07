<?php
require 'koneksi.php';
date_default_timezone_set('Asia/Jakarta');

// Aksi Tombol Sakelar Index (Simulasi Sebelum vs Sesudah Indexing) & Reset Log
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_index'])) {
    $aksi = $_POST['aksi_index'];

    if ($aksi === 'drop_index') {
        $t0 = microtime(true);
        $pdo->exec("DROP INDEX IF EXISTS idx_unique_kode_tiket;");
        $pdo->exec("DROP INDEX IF EXISTS idx_email;");
        $durasi = round((microtime(true) - $t0) * 1000, 2);

        $_SESSION['last_query_detail'] = [
            'waktu'          => date('H:i:s'),
            'status_index'   => 'Sebelum Index (OFF)',
            'is_indexed'     => false,
            'operasi'        => 'DROP INDEX',
            'scan_type'      => 'DDL Remove Index',
            'planning_time'  => '-',
            'execution_time' => $durasi . ' ms',
            'sql'            => "DROP INDEX IF EXISTS idx_unique_kode_tiket;\nDROP INDEX IF EXISTS idx_email;",
            'plan_text'      => "Custom index dihapus. Pencarian sekarang akan memaksa PostgreSQL melakukan Seq Scan (membaca 100.000+ baris satu per satu), sedangkan INSERT/UPDATE tidak terbebani pembaruan index."
        ];
        header("Location: index.php?msg=" . urlencode("Mode SEBELUM INDEX aktif: idx_email & idx_unique_kode_tiket telah dihapus."));
        exit;
    }

    if ($aksi === 'create_index') {
        try {
            $t0 = microtime(true);
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_unique_kode_tiket ON tiket (kode_tiket);");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email ON tiket (email);");
            $durasi = round((microtime(true) - $t0) * 1000, 2);

            $_SESSION['last_query_detail'] = [
                'waktu'          => date('H:i:s'),
                'status_index'   => 'Sesudah Index (ON)',
                'is_indexed'     => true,
                'operasi'        => 'CREATE INDEX',
                'scan_type'      => 'DDL Build B-Tree Index',
                'planning_time'  => '-',
                'execution_time' => $durasi . ' ms',
                'sql'            => "CREATE UNIQUE INDEX idx_unique_kode_tiket ON tiket (kode_tiket);\nCREATE INDEX idx_email ON tiket (email);",
                'plan_text'      => "Custom B-Tree index berhasil dibangun kembali dalam {$durasi} ms. Pencarian email & kode_tiket sekarang menggunakan Index Scan."
            ];
            header("Location: index.php?msg=" . urlencode("Mode SESUDAH INDEX aktif: idx_email & idx_unique_kode_tiket terpasang ({$durasi} ms)."));
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                $_SESSION['index_error'] = "Gagal mengaktifkan UNIQUE INDEX karena terdapat data kode_tiket duplikat (misalnya TKT-000001) yang masuk saat Mode Sebelum Index aktif.";
                header("Location: index.php");
                exit;
            }
            throw $e;
        }
    }

    if ($aksi === 'clean_and_create_index') {
        $t0 = microtime(true);
        $deleted = $pdo->exec("DELETE FROM tiket a USING tiket b WHERE a.id_tiket > b.id_tiket AND a.kode_tiket = b.kode_tiket;");
        $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS idx_unique_kode_tiket ON tiket (kode_tiket);");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_email ON tiket (email);");
        $durasi = round((microtime(true) - $t0) * 1000, 2);

        $_SESSION['last_query_detail'] = [
            'waktu'          => date('H:i:s'),
            'status_index'   => 'Sesudah Index (ON)',
            'is_indexed'     => true,
            'operasi'        => 'DEDUPLICATE & CREATE INDEX',
            'scan_type'      => 'Clean Duplicates + Build B-Tree',
            'planning_time'  => '-',
            'execution_time' => $durasi . ' ms',
            'sql'            => "DELETE FROM tiket a USING tiket b WHERE a.id_tiket > b.id_tiket AND a.kode_tiket = b.kode_tiket;\nCREATE UNIQUE INDEX idx_unique_kode_tiket ON tiket (kode_tiket);\nCREATE INDEX idx_email ON tiket (email);",
            'plan_text'      => "Berhasil menghapus {$deleted} baris kode_tiket duplikat dan membangun kembali B-Tree index dalam {$durasi} ms."
        ];
        header("Location: index.php?msg=" . urlencode("{$deleted} data duplikat dibersihkan & Mode SESUDAH INDEX berhasil diaktifkan ({$durasi} ms)."));
        exit;
    }

    if ($aksi === 'clear_logs') {
        unset($_SESSION['query_logs'], $_SESSION['last_query_detail']);
        header("Location: index.php?msg=" . urlencode("Riwayat Monitor Log berhasil dibersihkan."));
        exit;
    }
}

// Cek status index terkini di database
$statusIndex = cekStatusIndex($pdo);

// Ambil Statistik Dashboard dari tabel tiket
$stats = $pdo->query("
    SELECT
        COUNT(*) AS total_tiket,
        COUNT(*) FILTER (WHERE status_tiket = 'Lunas') AS total_lunas,
        COUNT(*) FILTER (WHERE status_tiket = 'Pending') AS total_pending,
        COUNT(*) FILTER (WHERE status_tiket = 'Dibatalkan') AS total_batal,
        COALESCE(SUM(harga_tiket) FILTER (WHERE status_tiket = 'Lunas'), 0) AS total_pendapatan
    FROM tiket
")->fetch();

// Pengaturan Pagination
$limit  = 15;
$page   = isset($_GET['page']) && (int)$_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Tangkap Parameter Pencarian (1, 2, atau 3 Parameter seperti di PPT)
$search   = isset($_GET['search']) ? trim($_GET['search']) : '';
$status   = isset($_GET['status_tiket']) ? trim($_GET['status_tiket']) : '';
$kategori = isset($_GET['kategori_tiket']) ? trim($_GET['kategori_tiket']) : '';

$conditions      = [];
$params          = [];
$sqlDisplayParts = [];

if ($search !== '') {
    if (stripos($search, 'TKT-') === 0) {
        $conditions[]      = "kode_tiket = :search";
        $sqlDisplayParts[] = "kode_tiket = '" . addslashes($search) . "'";
    } else {
        $conditions[]      = "email = :search";
        $sqlDisplayParts[] = "email = '" . addslashes($search) . "'";
    }
    $params[':search'] = $search;
}
if ($status !== '') {
    $conditions[]            = "status_tiket = :status_tiket";
    $params[':status_tiket'] = $status;
    $sqlDisplayParts[]       = "status_tiket = '" . addslashes($status) . "'";
}
if ($kategori !== '') {
    $conditions[]              = "kategori_tiket = :kategori_tiket";
    $params[':kategori_tiket'] = $kategori;
    $sqlDisplayParts[]         = "kategori_tiket = '" . addslashes($kategori) . "'";
}

$whereSql    = count($conditions) > 0 ? 'WHERE ' . implode(' AND ', $conditions) : '';
$isFiltering = count($conditions) > 0;

// Jalankan EXPLAIN ANALYZE untuk dicatat ke Monitor Log saat filter diterapkan
if ($isFiltering && $page === 1) {
    $explainSql  = "EXPLAIN ANALYZE SELECT * FROM tiket $whereSql";
    $explainStmt = $pdo->prepare($explainSql);
    $explainStmt->execute($params);
    $planLines   = $explainStmt->fetchAll(PDO::FETCH_COLUMN);

    $readableSql = "EXPLAIN ANALYZE\nSELECT * FROM tiket\nWHERE " . implode("\n  AND ", $sqlDisplayParts) . ";";
    simpanLogQuery($statusIndex['aktif'], 'SELECT (' . count($conditions) . ' Param)', $readableSql, $planLines);
}

// Hitung total baris untuk pagination
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM tiket $whereSql");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $limit));

// Ambil data tiket untuk tabel utama
$sql  = "SELECT * FROM tiket $whereSql ORDER BY id_tiket DESC LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$tickets = $stmt->fetchAll();

$lastDetail = $_SESSION['last_query_detail'] ?? null;
$queryLogs  = $_SESSION['query_logs'] ?? [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard & Benchmark Indexing - Tiket Konser</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .terminal-box {
            background-color: #1e1e1e;
            color: #d4d4d4;
            font-family: 'Consolas', 'Courier New', monospace;
            font-size: 0.85rem;
            border-radius: 6px;
            padding: 14px;
            white-space: pre-wrap;
            overflow-x: auto;
        }
        .terminal-sql { color: #9cdcfe; }
        .terminal-plan { color: #ce9178; }
    </style>
</head>
<body class="bg-light">

<div class="container py-4">
    <!-- Header & Kontrol Mode Indexing -->
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h4 class="mb-1 fw-bold">Dashboard & Benchmark Indexing Tiket Konser</h4>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="text-muted small">Status Database Saat Ini:</span>
                    <?php if ($statusIndex['aktif']): ?>
                        <span class="badge bg-success">SESUDAH INDEXING (Index Aktif: idx_email & idx_unique_kode_tiket)</span>
                    <?php else: ?>
                        <span class="badge bg-danger">SEBELUM INDEXING (Tanpa Custom Index — Full Seq Scan)</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <form method="POST" class="d-inline">
                    <input type="hidden" name="aksi_index" value="drop_index">
                    <button type="submit" class="btn btn-outline-danger btn-sm fw-semibold" <?= !$statusIndex['aktif'] ? 'disabled' : '' ?>>
                        Matikan Index (Mode Sebelum Index)
                    </button>
                </form>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="aksi_index" value="create_index">
                    <button type="submit" class="btn btn-success btn-sm fw-semibold" <?= $statusIndex['aktif'] ? 'disabled' : '' ?>>
                        Aktifkan Index (Mode Sesudah Index)
                    </button>
                </form>
                <a href="tambah.php" class="btn btn-primary btn-sm fw-semibold">+ Tambah Tiket</a>
            </div>
        </div>
    </div>

    <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-info alert-dismissible fade show py-2" role="alert">
            <?= htmlspecialchars($_GET['msg']) ?>
            <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['index_error'])): ?>
        <div class="alert alert-danger d-flex flex-wrap justify-content-between align-items-center gap-2 py-2" role="alert">
            <span><?= htmlspecialchars($_SESSION['index_error']) ?></span>
            <form method="POST" class="mb-0">
                <input type="hidden" name="aksi_index" value="clean_and_create_index">
                <button type="submit" class="btn btn-sm btn-danger fw-semibold">Hapus Duplikat &amp; Aktifkan Index</button>
            </form>
        </div>
        <?php unset($_SESSION['index_error']); ?>
    <?php endif; ?>

    <!-- Dashboard Statistik Tabel Tiket -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Data Tiket</div>
                    <h4 class="fw-bold mb-0"><?= number_format((int)$stats['total_tiket'], 0, ',', '.') ?></h4>
                    <small class="text-secondary">Baris di tabel <code>tiket</code></small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100 border-start border-success border-4">
                <div class="card-body">
                    <div class="text-muted small">Tiket Lunas</div>
                    <h4 class="fw-bold text-success mb-0"><?= number_format((int)$stats['total_lunas'], 0, ',', '.') ?></h4>
                    <small class="text-muted">Rp <?= number_format((float)$stats['total_pendapatan'], 0, ',', '.') ?></small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100 border-start border-warning border-4">
                <div class="card-body">
                    <div class="text-muted small">Tiket Pending</div>
                    <h4 class="fw-bold text-warning mb-0"><?= number_format((int)$stats['total_pending'], 0, ',', '.') ?></h4>
                    <small class="text-muted">Menunggu pembayaran</small>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card shadow-sm border-0 h-100 border-start border-danger border-4">
                <div class="card-body">
                    <div class="text-muted small">Tiket Dibatalkan</div>
                    <h4 class="fw-bold text-danger mb-0"><?= number_format((int)$stats['total_batal'], 0, ',', '.') ?></h4>
                    <small class="text-muted">Transaksi batal</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Panel Live Query & EXPLAIN ANALYZE (Detail Performa ala DataGrip) -->
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <span class="fw-semibold">Live Query &amp; Detail Performa (EXPLAIN ANALYZE)</span>
            <?php if ($lastDetail): ?>
                <span class="badge <?= $lastDetail['is_indexed'] ? 'bg-success' : 'bg-danger' ?>">
                    <?= htmlspecialchars($lastDetail['status_index']) ?> | Execution: <?= htmlspecialchars($lastDetail['execution_time']) ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (!$lastDetail): ?>
                <p class="text-muted mb-0 small">
                    Belum ada query pengujian yang dijalankan. Coba lakukan <strong>Pencarian (1–3 parameter)</strong> di bawah, atau lakukan <strong>Tambah / Edit / Hapus Tiket</strong> untuk melihat Query SQL beserta output <code>EXPLAIN ANALYZE</code> dari PostgreSQL di sini.
                </p>
            <?php else: ?>
                <div class="row g-3">
                    <div class="col-md-5">
                        <div class="small fw-semibold text-muted mb-1">Query SQL yang Dijalankan:</div>
                        <div class="terminal-box terminal-sql"><?= htmlspecialchars($lastDetail['sql']) ?></div>
                    </div>
                    <div class="col-md-7">
                        <div class="small fw-semibold text-muted mb-1">
                            Output Query Plan PostgreSQL (Metode: <strong><?= htmlspecialchars($lastDetail['scan_type']) ?></strong> | Planning: <strong><?= htmlspecialchars($lastDetail['planning_time']) ?></strong> | Execution: <strong><?= htmlspecialchars($lastDetail['execution_time']) ?></strong>):
                        </div>
                        <div class="terminal-box terminal-plan"><?= htmlspecialchars($lastDetail['plan_text']) ?></div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Monitor Log Performa Query (Perbandingan Sebelum vs Sesudah Index) -->
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <span class="fw-bold">Monitor Log Performa Query</span>
                <small class="text-muted d-block d-sm-inline ms-sm-2">(Bandingkan kecepatan SELECT vs overhead INSERT/UPDATE saat Index OFF dan ON)</small>
            </div>
            <?php if (count($queryLogs) > 0): ?>
                <form method="POST" class="mb-0">
                    <input type="hidden" name="aksi_index" value="clear_logs">
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Reset Log</button>
                </form>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0 small">
                <thead class="table-light">
                    <tr>
                        <th>Waktu</th>
                        <th>Kondisi Index</th>
                        <th>Operasi</th>
                        <th>Metode Eksekusi (Scan/Write)</th>
                        <th>Planning Time</th>
                        <th>Execution Time</th>
                        <th>Ringkasan Query</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($queryLogs) === 0): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-3">Log masih kosong. Jalankan pencarian atau tambah/edit data untuk merekam perbandingan performa.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($queryLogs as $log): ?>
                            <tr>
                                <td><?= htmlspecialchars($log['waktu']) ?></td>
                                <td>
                                    <span class="badge <?= $log['is_indexed'] ? 'bg-success' : 'bg-danger' ?>">
                                        <?= htmlspecialchars($log['status_index']) ?>
                                    </span>
                                </td>
                                <td class="fw-semibold"><?= htmlspecialchars($log['operasi']) ?></td>
                                <td><code><?= htmlspecialchars($log['scan_type']) ?></code></td>
                                <td><?= htmlspecialchars($log['planning_time']) ?></td>
                                <td class="fw-bold text-primary"><?= htmlspecialchars($log['execution_time']) ?></td>
                                <td class="text-truncate" style="max-width: 280px;" title="<?= htmlspecialchars($log['sql']) ?>">
                                    <code><?= htmlspecialchars(str_replace("\n", " ", $log['sql'])) ?></code>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Form Pencarian Uji Performa (1, 2, atau 3 Parameter seperti di PPT) -->
    <div class="card shadow-sm border-0 mb-3">
        <div class="card-body">
            <form method="GET" action="index.php" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold mb-1">Parameter 1: Email atau Kode Tiket (Kolom Terindeks)</label>
                    <input type="text" name="search" class="form-control form-control-sm"
                           placeholder="Contoh: pembeli2@gmail.com atau TKT-000001"
                           value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Parameter 2: Status</label>
                    <select name="status_tiket" class="form-select form-select-sm">
                        <option value="">-- Semua Status --</option>
                        <option value="Lunas" <?= $status === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
                        <option value="Pending" <?= $status === 'Pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="Dibatalkan" <?= $status === 'Dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Parameter 3: Kategori</label>
                    <select name="kategori_tiket" class="form-select form-select-sm">
                        <option value="">-- Semua Kategori --</option>
                        <option value="VIP" <?= $kategori === 'VIP' ? 'selected' : '' ?>>VIP</option>
                        <option value="Festival" <?= $kategori === 'Festival' ? 'selected' : '' ?>>Festival</option>
                        <option value="Regular" <?= $kategori === 'Regular' ? 'selected' : '' ?>>Regular</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-dark btn-sm w-100">Jalankan Query</button>
                    <?php if ($isFiltering): ?>
                        <a href="index.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
            <div class="mt-2 small text-muted">
                Menampilkan <strong><?= number_format($totalRows, 0, ',', '.') ?></strong> baris hasil filter.
            </div>
        </div>
    </div>

    <!-- Tabel Data Tiket -->
    <div class="card shadow-sm border-0">
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0 small">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Kode Tiket</th>
                        <th>Nama Pembeli</th>
                        <th>Email</th>
                        <th>Kategori</th>
                        <th>Kursi</th>
                        <th>Harga</th>
                        <th>Status</th>
                        <th>Tanggal Beli</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($tickets) === 0): ?>
                        <tr>
                            <td colspan="10" class="text-center py-4 text-muted">Data tiket tidak ditemukan.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tickets as $row): ?>
                            <?php
                            $badgeClass = 'bg-secondary';
                            if ($row['status_tiket'] === 'Lunas') $badgeClass = 'bg-success';
                            elseif ($row['status_tiket'] === 'Pending') $badgeClass = 'bg-warning text-dark';
                            elseif ($row['status_tiket'] === 'Dibatalkan') $badgeClass = 'bg-danger';
                            ?>
                            <tr>
                                <td><?= $row['id_tiket'] ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($row['kode_tiket']) ?></td>
                                <td><?= htmlspecialchars($row['nama']) ?></td>
                                <td><?= htmlspecialchars($row['email']) ?></td>
                                <td><?= htmlspecialchars($row['kategori_tiket']) ?></td>
                                <td><?= htmlspecialchars($row['kode_kursi']) ?></td>
                                <td>Rp <?= number_format((float)$row['harga_tiket'], 0, ',', '.') ?></td>
                                <td><span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($row['status_tiket']) ?></span></td>
                                <td><?= date('d M Y H:i', strtotime($row['tanggal_pembelian'])) ?></td>
                                <td class="text-center text-nowrap">
                                    <a href="edit.php?id=<?= $row['id_tiket'] ?>" class="btn btn-sm btn-warning py-0 px-2">Edit</a>
                                    <a href="hapus.php?id=<?= $row['id_tiket'] ?>"
                                       class="btn btn-sm btn-danger py-0 px-2"
                                       onclick="return confirm('Yakin ingin menghapus tiket <?= htmlspecialchars($row['kode_tiket']) ?>?')">Hapus</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center">
            <small class="text-muted">Halaman <?= $page ?> dari <?= number_format($totalPages, 0, ',', '.') ?></small>
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    $extraQuery = '';
                    if ($search !== '') $extraQuery .= '&search=' . urlencode($search);
                    if ($status !== '') $extraQuery .= '&status_tiket=' . urlencode($status);
                    if ($kategori !== '') $extraQuery .= '&kategori_tiket=' . urlencode($kategori);
                    ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=1<?= $extraQuery ?>">Awal</a>
                    </li>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= max(1, $page - 1) ?><?= $extraQuery ?>">Sebelumnya</a>
                    </li>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= min($totalPages, $page + 1) ?><?= $extraQuery ?>">Berikutnya</a>
                    </li>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $totalPages ?><?= $extraQuery ?>">Akhir</a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>