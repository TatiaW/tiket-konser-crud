<?php
require 'koneksi.php';
date_default_timezone_set('Asia/Jakarta');

$error = '';
$statusIndex = cekStatusIndex($pdo);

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
                INSERT INTO tiket (kode_tiket, nama, kategori_tiket, kode_kursi, tanggal_pembelian, harga_tiket, status_tiket, email)
                VALUES (:kode_tiket, :nama, :kategori_tiket, :kode_kursi, :tanggal_pembelian, :harga_tiket, :status_tiket, :email)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':kode_tiket'        => $kode_tiket,
            ':nama'              => $nama,
            ':kategori_tiket'    => $kategori_tiket,
            ':kode_kursi'        => $kode_kursi,
            ':tanggal_pembelian' => $tanggal_pembelian,
            ':harga_tiket'       => $harga_tiket,
            ':status_tiket'      => $status_tiket,
            ':email'             => $email,
        ]);
        $planLines = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $readableSql = "EXPLAIN ANALYZE\nINSERT INTO tiket (kode_tiket, nama, kategori_tiket, kode_kursi, tanggal_pembelian, harga_tiket, status_tiket, email)\nVALUES ('"
            . addslashes($kode_tiket) . "', '" . addslashes($nama) . "', '" . addslashes($kategori_tiket) . "', '"
            . addslashes($kode_kursi) . "', '" . addslashes($tanggal_pembelian) . "', {$harga_tiket}, '"
            . addslashes($status_tiket) . "', '" . addslashes($email) . "');";

        simpanLogQuery($statusIndex['aktif'], 'INSERT', $readableSql, $planLines);

        header("Location: index.php?msg=" . urlencode("Tiket $kode_tiket berhasil ditambahkan! Cek detail waktu INSERT pada panel Monitor Log."));
        exit;
    } catch (PDOException $e) {
        if ($e->getCode() === '23505') {
            $error = "Gagal menyimpan! Kode Tiket <strong>" . htmlspecialchars($kode_tiket) . "</strong> sudah digunakan (ditolak oleh <code>idx_unique_kode_tiket</code>).";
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
    <title>Tambah Tiket - Manajemen Tiket Konser</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">

<div class="container py-4" style="max-width: 720px;">
    <div class="card shadow-sm border-0">
        <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0">Tambah Data Tiket Baru</h5>
                <small class="text-light">
                    Mode Database: <strong><?= $statusIndex['aktif'] ? 'Sesudah Index (ON)' : 'Sebelum Index (OFF)' ?></strong>
                </small>
            </div>
            <a href="index.php" class="btn btn-sm btn-outline-light">Kembali</a>
        </div>
        <div class="card-body">
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Kode Tiket (Unik)</label>
                        <input type="text" name="kode_tiket" class="form-control" placeholder="Contoh: TKT-100010"
                               value="<?= isset($_POST['kode_tiket']) ? htmlspecialchars($_POST['kode_tiket']) : '' ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nama Pembeli</label>
                        <input type="text" name="nama" class="form-control" placeholder="Nama lengkap pembeli"
                               value="<?= isset($_POST['nama']) ? htmlspecialchars($_POST['nama']) : '' ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email Pembeli</label>
                        <input type="email" name="email" class="form-control" placeholder="contoh@gmail.com"
                               value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Kode Kursi</label>
                        <input type="text" name="kode_kursi" class="form-control" placeholder="Contoh: A-101"
                               value="<?= isset($_POST['kode_kursi']) ? htmlspecialchars($_POST['kode_kursi']) : '' ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Kategori Tiket</label>
                        <select name="kategori_tiket" id="kategori_tiket" class="form-select" onchange="setHargaOtomatis()" required>
                            <option value="VIP">VIP</option>
                            <option value="Festival">Festival</option>
                            <option value="Regular">Regular</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Harga Tiket (Rp)</label>
                        <input type="number" name="harga_tiket" id="harga_tiket" class="form-control" value="1500000" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Status Tiket</label>
                        <select name="status_tiket" class="form-select" required>
                            <option value="Lunas">Lunas</option>
                            <option value="Pending">Pending</option>
                            <option value="Dibatalkan">Dibatalkan</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tanggal Pembelian</label>
                        <input type="datetime-local" name="tanggal_pembelian" class="form-control"
                               value="<?= date('Y-m-d\TH:i') ?>" required>
                    </div>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary">Simpan &amp; Rekam Performa</button>
                    <a href="index.php" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function setHargaOtomatis() {
    const kategori = document.getElementById('kategori_tiket').value;
    const hargaInput = document.getElementById('harga_tiket');
    if (kategori === 'VIP') hargaInput.value = 1500000;
    else if (kategori === 'Festival') hargaInput.value = 750000;
    else hargaInput.value = 350000;
}
</script>
</body>
</html>