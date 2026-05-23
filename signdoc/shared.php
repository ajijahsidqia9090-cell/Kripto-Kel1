<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/crypto.php';

requireLogin();

$user   = currentUser();
$db     = getDB();
$errors = [];

/* ── POST: ikut tandatangani ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $docId    = (int)($_POST['doc_id'] ?? 0);
        $password = $_POST['password'] ?? '';

        /* Pastikan memang diundang */
        $stmt = $db->prepare('SELECT ds.id FROM document_signers ds WHERE ds.document_id = ? AND ds.user_id = ?');
        $stmt->execute([$docId, $user['id']]);
        if (!$stmt->fetch()) {
            $errors[] = 'Kamu tidak diundang untuk dokumen ini.';
        } else {
            /* Cek belum pernah tandatangan */
            $stmt = $db->prepare('SELECT id FROM signatures WHERE document_id = ? AND user_id = ?');
            $stmt->execute([$docId, $user['id']]);
            if ($stmt->fetch()) {
                $errors[] = 'Kamu sudah menandatangani dokumen ini.';
            } else {
                /* Ambil dokumen */
                $stmt = $db->prepare('SELECT * FROM documents WHERE id = ?');
                $stmt->execute([$docId]);
                $doc = $stmt->fetch();

                if (!$doc) {
                    $errors[] = 'Dokumen tidak ditemukan.';
                } else {
                    try {
                        /* Ambil private key user yang login */
                        $stmt = $db->prepare('SELECT private_key_enc FROM users WHERE id = ?');
                        $stmt->execute([$user['id']]);
                        $encPrivKey = $stmt->fetchColumn();

                        /* Sign hash dokumen */
                        $signatureB64 = signDocument($doc['sha256_hash'], $encPrivKey, $password);

                        $db->prepare('INSERT INTO signatures (document_id, user_id, signature_b64) VALUES (?,?,?)')
                           ->execute([$docId, $user['id'], $signatureB64]);

                        /* Notifikasi ke pemilik dokumen */
                        $db->prepare('
                            INSERT INTO notifications (user_id, type, message, link)
                            VALUES (?, ?, ?, ?)
                        ')->execute([
                            $doc['user_id'],
                            'signed',
                            "{$user['nama']} telah menandatangani dokumen «{$doc['filename']}».",
                            "share.php?doc={$docId}",
                        ]);

                        setFlash('success', "Dokumen «{$doc['filename']}» berhasil kamu tandatangani.");
                        header('Location: shared.php');
                        exit;

                    } catch (RuntimeException $e) {
                        $errors[] = $e->getMessage();
                    }
                }
            }
        }
    }
}

/* Ambil dokumen yang dibagikan ke user ini */
$stmt = $db->prepare('
    SELECT d.*, u.nama AS owner_nama, u.email AS owner_email,
           s.signed_at AS my_signed_at,
           s.signature_b64,
           ds.invited_at,
           (SELECT COUNT(*) FROM signatures s2 WHERE s2.document_id = d.id) AS total_signed,
           (SELECT COUNT(*) FROM document_signers ds2 WHERE ds2.document_id = d.id) + 1 AS total_signers
    FROM document_signers ds
    JOIN documents d ON d.id = ds.document_id
    JOIN users u ON u.id = d.user_id
    LEFT JOIN signatures s ON s.document_id = d.id AND s.user_id = ?
    WHERE ds.user_id = ?
    ORDER BY ds.invited_at DESC
');
$stmt->execute([$user['id'], $user['id']]);
$sharedDocs = $stmt->fetchAll();

require_once 'includes/layout.php';
pageHead('Dibagikan ke Saya');
?>

<div class="app">
<?php sidebarNav('shared') ?>
<div class="main">
<?php pageTopbar('Dibagikan ke Saya', 'Dokumen yang perlu tanda tangan kamu') ?>
<div class="content">
<?= renderFlash() ?>

<?php if ($errors): ?>
<div class="flash flash-danger">
  <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
  <div><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
</div>
<?php endif ?>

<?php if (empty($sharedDocs)): ?>
<div class="card">
  <div class="empty">
    <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
    <div class="empty-title">Belum ada dokumen dibagikan</div>
    <div class="empty-sub">Kalau ada yang mengundangmu untuk tanda tangan, akan muncul di sini</div>
  </div>
</div>
<?php else: ?>

<?php foreach ($sharedDocs as $doc): ?>
<div class="card" style="margin-bottom:16px">
  <div class="card-header">
    <div class="card-title">
      <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      <?= htmlspecialchars($doc['filename']) ?>
    </div>
    <?php if ($doc['my_signed_at']): ?>
      <span class="badge badge-success"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg> Sudah Ditandatangani</span>
    <?php else: ?>
      <span class="badge badge-warn">Menunggu Tanda Tangan Kamu</span>
    <?php endif ?>
  </div>

  <div class="card-body">
    <div class="two-col" style="margin-bottom:16px">
      <div style="font-size:13px;line-height:2;color:var(--text)">
        <div><span style="color:var(--muted)">Dari:</span> <strong><?= htmlspecialchars($doc['owner_nama']) ?></strong> (<?= htmlspecialchars($doc['owner_email']) ?>)</div>
        <div><span style="color:var(--muted)">Diundang:</span> <?= date('d M Y H:i', strtotime($doc['invited_at'])) ?></div>
        <div><span style="color:var(--muted)">Progress:</span> <?= $doc['total_signed'] ?>/<?= $doc['total_signers'] ?> penandatangan</div>
      </div>
      <div>
        <div style="font-size:12px;color:var(--muted);margin-bottom:6px">SHA-256 Hash</div>
        <div class="hash-box">
          <span style="font-size:11px"><?= htmlspecialchars($doc['sha256_hash']) ?></span>
          <button class="copy-btn" onclick="copyText('<?= htmlspecialchars($doc['sha256_hash']) ?>', this)">salin</button>
        </div>
      </div>
    </div>

    <?php if (!$doc['my_signed_at']): ?>
    <!-- Form tanda tangan -->
    <form method="POST" action="shared.php" style="background:var(--surface);border:1px solid var(--border);border-radius:10px;padding:16px">
      <?= csrfField() ?>
      <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
      <div style="font-size:13px;font-weight:600;margin-bottom:12px;display:flex;align-items:center;gap:8px">
        <svg viewBox="0 0 24 24" style="width:15px;height:15px;stroke:var(--accent);fill:none;stroke-width:2"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
        Tandatangani Dokumen Ini
      </div>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Password Kunci Privat Kamu</label>
        <div class="input-wrap">
          <span class="input-icon"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
          <input type="password" name="password" class="form-input has-icon"
                 placeholder="Masukkan password untuk membuka kunci privat" required>
        </div>
        <div class="form-hint">Password yang sama digunakan saat mendaftar</div>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:11px">
        <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
        Tanda Tangani Dokumen Ini
      </button>
    </form>
    <?php else: ?>
    <div style="background:var(--success-bg);border:1px solid #b2dfca;border-radius:10px;padding:14px 16px;display:flex;align-items:center;gap:12px">
      <svg viewBox="0 0 24 24" style="width:20px;height:20px;stroke:var(--success);fill:none;stroke-width:2;flex-shrink:0"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      <div style="font-size:13px;color:var(--success)">
        Kamu menandatangani dokumen ini pada <strong><?= date('d M Y H:i', strtotime($doc['my_signed_at'])) ?></strong>
      </div>
    </div>
    <?php endif ?>
  </div>
</div>
<?php endforeach ?>

<?php endif ?>
</div>
</div>
</div>

<?php pageFooter() ?>
