<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/crypto.php';

requireLogin();

$user = currentUser();
$db   = getDB();

$search = trim($_GET['q'] ?? '');

$sql = '
    SELECT d.*,
           s.signed_at, s.signature_b64, s.notes,
           (SELECT COUNT(*) FROM signatures s2 WHERE s2.document_id = d.id) AS total_sigs,
           (SELECT COUNT(*) FROM document_signers ds WHERE ds.document_id = d.id) AS total_invited
    FROM documents d
    LEFT JOIN signatures s ON s.document_id = d.id AND s.user_id = d.user_id
    WHERE d.user_id = ?
';
$params = [$user['id']];

if ($search) {
    $sql    .= ' AND d.filename LIKE ?';
    $params[] = '%' . $search . '%';
}
$sql .= ' ORDER BY d.created_at DESC';

$stmt = $db->prepare($sql);
$stmt->execute($params);
$docs = $stmt->fetchAll();

/* Cek integritas: verifikasi signature owner untuk tiap dokumen yang sudah ditandatangani */
$stmt2 = $db->prepare('SELECT public_key FROM users WHERE id = ?');
$stmt2->execute([$user['id']]);
$myPubKey = $stmt2->fetchColumn();

require_once 'includes/layout.php';
pageHead('Riwayat');
?>

<div class="app">
<?php sidebarNav('history') ?>
<div class="main">
<?php pageTopbar('Riwayat Dokumen', 'Semua dokumen yang pernah diupload') ?>
<div class="content">
<?= renderFlash() ?>

<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
      Dokumen Kamu
    </div>
    <form method="GET" action="history.php" style="display:flex;gap:8px;align-items:center">
      <div class="search-wrap">
        <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
        <input type="text" name="q" class="search-input" placeholder="Cari nama file..."
               value="<?= htmlspecialchars($search) ?>">
      </div>
      <button type="submit" class="btn-sm btn-sm-primary">Cari</button>
      <?php if ($search): ?>
        <a href="history.php" class="btn-sm btn-sm-ghost">Reset</a>
      <?php endif ?>
    </form>
  </div>

  <?php if (empty($docs)): ?>
    <div class="empty">
      <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/></svg>
      <div class="empty-title"><?= $search ? 'Tidak ada hasil' : 'Belum ada dokumen' ?></div>
      <div class="empty-sub"><?= $search ? 'Coba kata kunci lain' : 'Upload dan tandatangani dokumen pertamamu' ?></div>
    </div>
  <?php else: ?>
  <div style="overflow-x:auto">
    <table class="tbl">
      <thead>
        <tr>
          <th>Nama File</th>
          <th>SHA-256</th>
          <th>Diupload</th>
          <th>Status</th>
          <th>Penandatangan</th>
          <th>Integritas</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($docs as $doc):
          /* Cek integritas signature owner */
          $integrityOk   = null;
          $integrityNote = '';
          if ($doc['signed_at'] && $doc['signature_b64'] && $myPubKey) {
              $integrityOk = verifySignature($doc['sha256_hash'], $doc['signature_b64'], $myPubKey);
              $integrityNote = $integrityOk ? 'Signature valid' : '⚠ Signature tidak valid!';
          }

          /* total signer = owner + yang diundang */
          $totalSigners = $doc['total_invited'] + 1;
        ?>
        <tr>
          <td>
            <div style="font-weight:500;max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"
                 title="<?= htmlspecialchars($doc['filename']) ?>">
              <?= htmlspecialchars($doc['filename']) ?>
            </div>
            <?php if ($doc['notes']): ?>
              <div style="font-size:11px;color:var(--muted)"><?= htmlspecialchars($doc['notes']) ?></div>
            <?php endif ?>
          </td>
          <td>
            <span style="font-family:'DM Mono',monospace;font-size:11px;color:var(--muted)"
                  title="<?= htmlspecialchars($doc['sha256_hash']) ?>">
              <?= substr($doc['sha256_hash'],0,12) ?>...
            </span>
          </td>
          <td style="white-space:nowrap;font-size:12px;color:var(--muted)">
            <?= date('d M Y', strtotime($doc['created_at'])) ?>
          </td>
          <td>
            <?php if ($doc['signed_at']): ?>
              <span class="badge badge-success">
                <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg> Signed
              </span>
            <?php else: ?>
              <span class="badge badge-warn">Menunggu</span>
            <?php endif ?>
          </td>
          <td style="font-size:12px;text-align:center">
            <?= $doc['total_sigs'] ?>/<?= $totalSigners ?>
            <?php if ($doc['total_invited'] > 0): ?>
              <div style="font-size:10px;color:var(--muted)"><?= $doc['total_invited'] ?> diundang</div>
            <?php endif ?>
          </td>
          <td>
            <?php if ($integrityOk === null): ?>
              <span style="font-size:11px;color:var(--muted)">—</span>
            <?php elseif ($integrityOk): ?>
              <span class="badge badge-success" style="font-size:10px">✓ Utuh</span>
            <?php else: ?>
              <span class="badge badge-danger" style="font-size:10px">⚠ Dimodifikasi</span>
            <?php endif ?>
          </td>
          <td>
            <div style="display:flex;gap:5px;flex-wrap:wrap">
              <?php if ($doc['signed_at']): ?>
                <a href="download_sig.php?doc=<?= $doc['id'] ?>" class="btn-sm btn-sm-ghost" title="Download .sig">
                  <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                  .sig
                </a>
                <a href="share.php?doc=<?= $doc['id'] ?>" class="btn-sm btn-sm-ghost" title="Bagikan ke signer lain">
                  <svg viewBox="0 0 24 24"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                  Share
                </a>
                <a href="export_pdf.php?doc=<?= $doc['id'] ?>" target="_blank" class="btn-sm btn-sm-ghost" title="Export laporan PDF">
                  <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
                  PDF
                </a>
              <?php else: ?>
                <a href="sign.php" class="btn-sm btn-sm-primary">Tandatangani</a>
              <?php endif ?>
              <a href="delete_doc.php?doc=<?= $doc['id'] ?>&csrf=<?= csrfToken() ?>"
                 class="btn-sm btn-sm-danger"
                 onclick="return confirm('Hapus dokumen ini? Tindakan tidak bisa dibatalkan.')">
                <svg viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg>
              </a>
            </div>
          </td>
        </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php endif ?>
</div>

</div>
</div>
</div>

<?php pageFooter() ?>
