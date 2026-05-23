<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireLogin();

$user  = currentUser();
$db    = getDB();
$docId = (int)($_GET['doc'] ?? 0);

if (!$docId) { header('Location: history.php'); exit; }

/* Ambil dokumen, pastikan milik user yang login */
$stmt = $db->prepare('SELECT * FROM documents WHERE id = ? AND user_id = ?');
$stmt->execute([$docId, $user['id']]);
$doc = $stmt->fetch();

if (!$doc) {
    setFlash('danger', 'Dokumen tidak ditemukan.');
    header('Location: history.php');
    exit;
}

/* Ambil SEMUA signature untuk dokumen ini */
$stmt = $db->prepare('
    SELECT s.signature_b64, s.signed_at, s.notes,
           u.id AS signer_id, u.nama AS signer_name, u.email AS signer_email
    FROM signatures s
    JOIN users u ON u.id = s.user_id
    WHERE s.document_id = ?
    ORDER BY s.signed_at ASC
');
$stmt->execute([$docId]);
$signatures = $stmt->fetchAll();

if (empty($signatures)) {
    setFlash('danger', 'Dokumen belum ditandatangani.');
    header('Location: history.php');
    exit;
}

/* Format signers array */
$signers = array_map(fn($s) => [
    'signer_id'    => $s['signer_id'],
    'signer_name'  => $s['signer_name'],
    'signer_email' => $s['signer_email'],
    'signed_at'    => $s['signed_at'],
    'notes'        => $s['notes'],
    'signature'    => $s['signature_b64'],
], $signatures);

/* Buat file .sig berisi semua signature */
$sigData = json_encode([
    'doc_name'   => $doc['filename'],
    'doc_hash'   => $doc['sha256_hash'],
    'algorithm'  => 'RSA-2048-SHA256',
    'signers'    => $signers,
    /* Untuk kompatibilitas backward dengan verify.php lama */
    'signer_id'  => $signers[0]['signer_id'],
    'signature'  => $signers[0]['signature'],
    'signed_at'  => $signers[0]['signed_at'],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

$downloadName = pathinfo($doc['filename'], PATHINFO_FILENAME) . '.sig';

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . strlen($sigData));
header('Cache-Control: no-cache');
echo $sigData;
exit;
