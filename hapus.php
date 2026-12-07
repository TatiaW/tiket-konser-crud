<?php
require 'koneksi.php';

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id = (int)$_GET['id'];

    $stmt = $pdo->prepare("DELETE FROM tiket WHERE id_tiket = :id");
    $stmt->execute([':id' => $id]);

    header("Location: index.php?msg=" . urlencode("Data tiket berhasil dihapus!"));
    exit;
}

header("Location: index.php");
exit;