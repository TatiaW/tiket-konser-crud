<?php
require 'koneksi.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit;
}

$id          = (int)$_GET['id'];
$error       = '';
$statusIndex = cekStatusIndex($pdo);

$stmt = $pdo->prepare("SELECT * FROM tiket WHERE id_tiket = :id");
$stmt->execute([':id' => $id]);
$tiket = $stmt->fetch();

if (!$tiket) {
    header("Location: index.php?msg=" . urlencode("Data tiket tidak ditemukan."));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kode_tiket        = trim($_POST['kode_tiket']);
    $nama              = trim($_POST['nama']);
    $email             = trim($_POST['email']);
    $kategori_tiket    = $_POST['kategori_tiket'];
    $kode_kursi        = trim($_POST['kode_kursi']);
    $harga_tiket       = (float)$_POST['harga_tiket'];
    $status_tiket      = $_POST['status_tiket'];
    $tanggal_pembelian = str_replace('T', ' ', $_POST['tanggal_pembelian']);

    try {
        $sql = "EXPLAIN ANALYZE
                UPDATE tiket SET
                    kode_tiket = :kode_tiket,
                    nama = :nama,
                    kategori_tiket = :kategori_tiket,
                    kode_kursi = :kode_kursi,
                    tanggal_pembelian = :tanggal_pembelian,
                    harga_tiket = :harga_tiket,
                    status_tiket = :status_tiket,
                    email = :email
                WHERE id_tiket = :id";
        $updateStmt = $pdo->prepare($sql);
        $updateStmt->execute([
            ':kode_tiket'        => $kode_tiket,
            ':nama'              => $nama,
            ':kategori_tiket'    => $kategori_tiket,
            ':kode_kursi'        => $kode_kursi,
            ':tanggal_pembelian' => $tanggal_pembelian,
            ':harga_tiket'       => $harga_tiket,
            ':status_tiket'      => $status_tiket,
            ':email'             => $email,
            ':id'                => $id,
        ]);
        $planLines = $updateStmt->fetchAll(PDO::FETCH_COLUMN);

        $readableSql = "EXPLAIN ANALYZE\nUPDATE tiket SET kode_tiket = '" . addslashes($kode_tiket)
            . "', nama = '" . addslashes($nama) . "', email = '" . addslashes($email)
            . "', status_tiket = '" . addslashes($status_tiket) . "'\nWHERE id_tiket = {$id};";

        simpanLogQuery($statusIndex['aktif'], 'UPDATE', $readableSql, $planLines);

        header("Location: index.php?msg=" . urlencode("Tiket $kode_tiket berhasil diperbarui! Cek detail waktu UPDATE pada panel Monitor Log."));
        exit;
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') {
            $error = "Gagal memperbarui! Kode Tiket <strong>" . htmlspecialchars($kode_tiket) . "</strong> sudah dipakai tiket lain.";
        } else {
            $error = "Terjadi kesalahan database: " . htmlspecialchars($e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Tiket - Manajemen Tiket Konser</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-4" style="max-width: 720px;">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-warning d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-bold">Edit Data Tiket (ID: <?= $tiket['id_tiket'] ?>)</h5>
                <small class="text-dark">
                    Mode Database: <strong><?= $statusIndex['aktif'] ? 'Sesudah Index (ON)' : 'Sebelum Index (OFF)' ?></strong>
                </small>
            </div>
            <a href="index.php" class="btn btn-sm btn-dark">Kembali</a>
        </div>
        <div class="card-body">
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Kode Tiket (Unik)</label>
                        <input type="text" name="kode_tiket" class="form-control"
                               value="<?= htmlspecialchars($tiket['kode_tiket']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nama Pembeli</label>
                        <input type="text" name="nama" class="form-control"
                               value="<?= htmlspecialchars($tiket['nama']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email Pembeli</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= htmlspecialchars($tiket['email']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Kode Kursi</label>
                        <input type="text" name="kode_kursi" class="form-control"
                               value="<?= htmlspecialchars($tiket['kode_kursi']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Kategori Tiket</label>
                        <select name="kategori_tiket" class="form-select" required>
                            <option value="VIP" <?= $tiket['kategori_tiket'] === 'VIP' ? 'selected' : '' ?>>VIP</option>
                            <option value="Festival" <?= $tiket['kategori_tiket'] === 'Festival' ? 'selected' : '' ?>>Festival</option>
                            <option value="Regular" <?= $tiket['kategori_tiket'] === 'Regular' ? 'selected' : '' ?>>Regular</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Harga Tiket (Rp)</label>
                        <input type="number" name="harga_tiket" class="form-control"
                               value="<?= (int)$tiket['harga_tiket'] ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Status Tiket</label>
                        <select name="status_tiket" class="form-select" required>
                            <option value="Lunas" <?= $tiket['status_tiket'] === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
                            <option value="Pending" <?= $tiket['status_tiket'] === 'Pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="Dibatalkan" <?= $tiket['status_tiket'] === 'Dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tanggal Pembelian</label>
                        <input type="datetime-local" name="tanggal_pembelian" class="form-control"
                               value="<?= date('Y-m-d\TH:i', strtotime($tiket['tanggal_pembelian'])) ?>" required>
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-warning fw-semibold">Update &amp; Rekam Performa</button>
                    <a href="index.php" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>

</body>
</html>