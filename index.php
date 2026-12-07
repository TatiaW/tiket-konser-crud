<?php
require 'koneksi.php';

// Pengaturan Pagination (15 data per halaman)
$limit  = 15;
$page   = isset($_GET['page']) && (int)$_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Tangkap parameter pencarian
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Susun kondisi WHERE (menggunakan '=' pada email & kode_tiket agar memicu Index Scan)
$whereSql = '';
$params   = [];
if ($search !== '') {
    $whereSql = "WHERE email = :search OR kode_tiket = :search";
    $params[':search'] = $search;
}

// Hitung waktu eksekusi query (pembuktian performa indexing)
$startTime = microtime(true);

// 1. Hitung total baris untuk pagination
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM tiket $whereSql");
$countStmt->execute($params);
$totalRows  = (int)$countStmt->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $limit));

// 2. Ambil data tiket (urutkan dari id_tiket terbaru)
$sql  = "SELECT * FROM tiket $whereSql ORDER BY id_tiket DESC LIMIT :limit OFFSET :offset";
$stmt = $pdo->prepare($sql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, PDO::PARAM_STR);
}
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$tickets = $stmt->fetchAll();

$execTimeMs = round((microtime(true) - $startTime) * 1000, 2);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Tiket Konser - Client Server</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0 fw-bold">Sistem Manajemen Tiket Konser</h3>
            <small class="text-muted">Database Server: PostgreSQL Ubuntu (<code>db_tiket_konser</code>)</small>
        </div>
        <a href="tambah.php" class="btn btn-primary mt-2 mt-md-0">+ Tambah Tiket</a>
    </div>

    <!-- Notifikasi setelah proses CRUD -->
    <?php if (isset($_GET['msg'])): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Form Pencarian Berbasis Index -->
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="index.php" class="row g-2 align-items-center">
                <div class="col-md-8">
                    <input type="text" name="search" class="form-control"
                           placeholder="Cari persis berdasarkan Email (misal: pembeli2@gmail.com) atau Kode Tiket (misal: TKT-000001)..."
                           value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-dark w-100">Cari Data</button>
                    <?php if ($search !== ''): ?>
                        <a href="index.php" class="btn btn-outline-secondary">Reset</a>
                    <?php endif; ?>
                </div>
            </form>
            <div class="mt-2 d-flex justify-content-between small text-muted">
                <span>Total ditemukan: <strong><?= number_format($totalRows, 0, ',', '.') ?></strong> tiket</span>
                <span>Waktu eksekusi query: <span class="badge bg-info text-dark"><?= $execTimeMs ?> ms</span></span>
            </div>
        </div>
    </div>

    <!-- Tabel Data Tiket -->
    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle mb-0">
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
                                    <a href="edit.php?id=<?= $row['id_tiket'] ?>" class="btn btn-sm btn-warning">Edit</a>
                                    <a href="hapus.php?id=<?= $row['id_tiket'] ?>"
                                       class="btn btn-sm btn-danger"
                                       onclick="return confirm('Yakin ingin menghapus tiket <?= htmlspecialchars($row['kode_tiket']) ?>?')">Hapus</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Navigasi Halaman (Pagination) -->
        <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center">
            <small class="text-muted">Halaman <?= $page ?> dari <?= number_format($totalPages, 0, ',', '.') ?></small>
            <nav>
                <ul class="pagination pagination-sm mb-0">
                    <?php $querySearch = $search !== '' ? '&search=' . urlencode($search) : ''; ?>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=1<?= $querySearch ?>">Awal</a>
                    </li>
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= max(1, $page - 1) ?><?= $querySearch ?>">Sebelumnya</a>
                    </li>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= min($totalPages, $page + 1) ?><?= $querySearch ?>">Berikutnya</a>
                    </li>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?page=<?= $totalPages ?><?= $querySearch ?>">Akhir</a>
                    </li>
                </ul>
            </nav>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>