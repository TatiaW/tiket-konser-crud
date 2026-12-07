<?php
require 'koneksi.php';

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id          = (int)$_GET['id'];
    $statusIndex = cekStatusIndex($pdo);

    $stmt = $pdo->prepare("EXPLAIN ANALYZE DELETE FROM tiket WHERE id_tiket = :id");
    $stmt->execute([':id' => $id]);
    $planLines = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $readableSql = "EXPLAIN ANALYZE\nDELETE FROM tiket WHERE id_tiket = {$id};";
    simpanLogQuery($statusIndex['aktif'], 'DELETE', $readableSql, $planLines);

    header("Location: index.php?msg=" . urlencode("Data tiket berhasil dihapus! Cek detail waktu DELETE pada panel Monitor Log."));
    exit;
}

header("Location: index.php");
exit;