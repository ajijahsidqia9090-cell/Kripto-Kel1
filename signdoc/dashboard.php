<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireLogin();

$user = currentUser();
$db   = getDB();

/* stat counts */
$totalDocs = $db->prepare('SELECT COUNT(*) FROM documents WHERE user_id = ?');
$totalDocs->execute([$user['id']]);
$totalDocs = (int)$totalDocs->fetchColumn();

/* Dokumen milik sendiri yang sudah ditandatangani oleh dirinya sendiri */
$signed = $db->prepare('
    SELECT COUNT(*) FROM signatures s
    JOIN documents d ON d.id = s.document_id
    WHERE d.user_id = ? AND s.user_id = ?
');
$signed->execute([$user['id'], $user['id']]);
$signed = (int)$signed->fetchColumn();

/* Pending = milik sendiri yang BELUM ditandatangani oleh dirinya sendiri */
$pending = $db->prepare('
    SELECT COUNT(*) FROM documents d
    WHERE d.user_id = ?
    AND NOT EXISTS (
        SELECT 1 FROM signatures s
        WHERE s.document_id = d.id AND s.user_id = ?
    )
');
$pending->execute([$user['id'], $user['id']]);
$pending = (int)$pending->fetchColumn();

/* Diverifikasi = dokumen milik sendiri yang juga ditandatangani orang lain */
$verified = $db->prepare('
    SELECT COUNT(DISTINCT s.document_id) FROM signatures s
    JOIN documents d ON d.id = s.document_id
    WHERE d.user_id = ? AND s.user_id != ?
');
$verified->execute([$user['id'], $user['id']]);
$verified = (int)$verified->fetchColumn();

/* recent docs */
$recent = $db->prepare('
    SELECT d.*, s.signed_at, s.signature_b64,
           u.nama AS signer_name
    FROM documents d
    LEFT JOIN signatures s ON s.document_id = d.id AND s.user_id = d.user_id
    LEFT JOIN users u ON u.id = s.user_id
    WHERE d.user_id = ?
    ORDER BY d.created_at DESC
    LIMIT 5
');
$recent->execute([$user['id']]);
$recentDocs = $recent->fetchAll();

require_once 'includes/layout.php';
pageHead('Dashboard');
?>

<div class="app">
<?php sidebarNav('dashboard') ?>

<div class="main">
<?php pageTopbar('Dashboard', 'Selamat datang, ' . $user['nama']) ?>

<div class="content">
<?= renderFlash() ?>

<!-- Stats -->
<div class="stats-row">
  <div class="stat-card">
    <div class="stat-label">
      <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
      Total Dokumen
    </div>
    <div class="stat-val"><?= $totalDocs ?></div>
    <div class="stat-note">Semua dokumen kamu</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">
      <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
      Ditandatangani
    </div>
    <div class="stat-val"><?= $signed ?></div>
    <div class="stat-note"><?= $totalDocs ? round($signed/$totalDocs*100) : 0 ?>% dari total</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      Menunggu
    </div>
    <div class="stat-val"><?= $pending ?></div>
    <div class="stat-note">Belum ditandatangani</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">
      <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      Diverifikasi
    </div>
    <div class="stat-val"><?= $verified ?></div>
    <div class="stat-note">Oleh pihak lain</div>
  </div>
</div>

<!-- Recent docs -->
<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/></svg>
      Dokumen Terbaru
    </div>
    <a href="history.php" class="btn-sm btn-sm-ghost">Lihat semua →</a>
  </div>

  <div class="card-body-flush">
    <?php if (empty($recentDocs)): ?>
      <div class="empty">
        <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        <div class="empty-title">Belum ada dokumen</div>
        <div class="empty-sub">Upload dan tandatangani dokumen pertamamu</div>
      </div>
    <?php else: ?>
    <ul class="doc-list">
      <?php foreach ($recentDocs as $doc): ?>
      <li class="doc-item">
        <div class="doc-icon">
          <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        </div>
        <div class="doc-info">
          <div class="doc-name"><?= htmlspecialchars($doc['filename']) ?></div>
          <div class="doc-meta">
            <?php if ($doc['signed_at']): ?>
              Ditandatangani <?= date('d M Y, H:i', strtotime($doc['signed_at'])) ?> ·
              <span class="doc-hash">SHA-256: <?= substr($doc['sha256_hash'],0,12) ?>...</span>
            <?php else: ?>
              Diupload <?= date('d M Y', strtotime($doc['created_at'])) ?> · Belum ditandatangani
            <?php endif ?>
          </div>
        </div>
        <div class="doc-actions">
          <?php if ($doc['signed_at']): ?>
            <span class="badge badge-success">
              <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg> Valid
            </span>
            <a href="download_sig.php?doc=<?= $doc['id'] ?>" class="btn-sm btn-sm-ghost">Unduh .sig</a>
          <?php else: ?>
            <span class="badge badge-warn">Menunggu</span>
            <a href="sign.php?doc=<?= $doc['id'] ?>" class="btn-sm btn-sm-primary">Tandatangani</a>
          <?php endif ?>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
    <?php endif ?>
  </div>
</div>

</div><!-- /content -->
</div><!-- /main -->
</div><!-- /app -->

<?php pageFooter() ?>
