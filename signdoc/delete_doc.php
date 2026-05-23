<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireLogin();

$user  = currentUser();
$db    = getDB();
$docId = (int)($_GET['doc']  ?? 0);
$csrf  = $_GET['csrf'] ?? '';

if (!$docId || !verifyCsrf($csrf)) {
    setFlash('danger', 'Permintaan tidak valid.');
    header('Location: history.php');
    exit;
}

/* Pastikan dokumen milik user yang login */
$stmt = $db->prepare('SELECT filepath FROM documents WHERE id = ? AND user_id = ?');
$stmt->execute([$docId, $user['id']]);
$doc = $stmt->fetch();

if (!$doc) {
    setFlash('danger', 'Dokumen tidak ditemukan.');
    header('Location: history.php');
    exit;
}

/* Hapus file fisik */
$filePath = UPLOAD_DIR . $doc['filepath'];
if (file_exists($filePath)) unlink($filePath);

/* Hapus dari DB (signatures ikut terhapus karena ON DELETE CASCADE) */
$db->prepare('DELETE FROM documents WHERE id = ? AND user_id = ?')
   ->execute([$docId, $user['id']]);

setFlash('success', 'Dokumen dan signature berhasil dihapus.');
header('Location: history.php');
exit;
