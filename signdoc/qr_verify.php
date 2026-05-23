<?php
/* Halaman ini PUBLIK — tidak butuh login, tidak perlu auth.php */
require_once 'includes/db.php';
require_once 'includes/crypto.php';

$db = getDB();
initDB();

$docId = (int)($_GET['doc'] ?? 0);

$doc      = null;
$signers  = [];
$valid    = false;

if ($docId) {
    $stmt = $db->prepare('
        SELECT d.*, u.nama AS owner_nama, u.email AS owner_email
        FROM documents d
        JOIN users u ON u.id = d.user_id
        WHERE d.id = ?
    ');
    $stmt->execute([$docId]);
    $doc = $stmt->fetch();

    if ($doc) {
        /* Ambil semua signer + verifikasi masing-masing */
        $stmt = $db->prepare('
            SELECT s.*, u.nama, u.email, u.public_key
            FROM signatures s
            JOIN users u ON u.id = s.user_id
            WHERE s.document_id = ?
            ORDER BY s.signed_at ASC
        ');
        $stmt->execute([$docId]);
        $rows = $stmt->fetchAll();

        foreach ($rows as $row) {
            $isValid = verifySignature($doc['sha256_hash'], $row['signature_b64'], $row['public_key']);
            $signers[] = [
                'nama'      => $row['nama'],
                'email'     => $row['email'],
                'signed_at' => $row['signed_at'],
                'valid'     => $isValid,
            ];
        }

        $valid = !empty($signers) && !in_array(false, array_column($signers, 'valid'));
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verifikasi Dokumen — SignDoc</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    body{display:flex;flex-direction:column;align-items:center;justify-content:flex-start;min-height:100vh;padding:40px 20px;background:var(--surface)}
    .qr-box{width:100%;max-width:560px}
    .qr-header{display:flex;align-items:center;gap:12px;margin-bottom:28px}
    .qr-logo-icon{width:40px;height:40px;background:var(--accent);border-radius:10px;display:flex;align-items:center;justify-content:center}
    .qr-logo-icon svg{width:22px;height:22px;stroke:#fff;fill:none;stroke-width:2}
    .qr-logo-text{font-size:20px;font-weight:600;color:var(--text)}
    .qr-logo-sub{font-size:11px;color:var(--muted);font-family:'DM Mono',monospace}
    .result-big{border-radius:14px;padding:24px;text-align:center;margin-bottom:20px}
    .result-icon{width:56px;height:56px;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 14px}
    .result-icon svg{width:28px;height:28px;stroke:#fff;fill:none;stroke-width:2.5}
    .result-title{font-size:22px;font-weight:600;margin-bottom:6px}
    .result-sub{font-size:14px;opacity:.75}
  </style>
</head>
<body>

<div class="qr-box">
  <div class="qr-header">
    <div class="qr-logo-icon">
      <svg viewBox="0 0 24 24"><path d="M9 12l2 2 4-4"/><path d="M20 12V8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h6"/><path d="M16 19h6m-3-3v6"/></svg>
    </div>
    <div>
      <div class="qr-logo-text">SignDoc</div>
      <div class="qr-logo-sub">Halaman Verifikasi Publik</div>
    </div>
  </div>

  <?php if (!$doc): ?>
    <div class="card">
      <div class="card-body" style="text-align:center;padding:40px">
        <svg viewBox="0 0 24 24" style="width:40px;height:40px;stroke:var(--border);fill:none;stroke-width:1.5;margin:0 auto 14px;display:block"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
        <div style="font-size:16px;font-weight:500;margin-bottom:6px">Dokumen Tidak Ditemukan</div>
        <div style="font-size:13px;color:var(--muted)">Link QR ini tidak valid atau dokumen sudah dihapus.</div>
      </div>
    </div>

  <?php elseif (empty($signers)): ?>
    <div class="result-big" style="background:var(--warning-bg);border:1px solid #f6d860">
      <div class="result-icon" style="background:var(--warning)">
        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
      </div>
      <div class="result-title" style="color:var(--warning)">Belum Ditandatangani</div>
      <div class="result-sub" style="color:var(--warning)">Dokumen ini belum memiliki tanda tangan digital.</div>
    </div>

  <?php elseif ($valid): ?>
    <div class="result-big" style="background:var(--success-bg);border:1px solid #b2dfca">
      <div class="result-icon" style="background:var(--success)">
        <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
      </div>
      <div class="result-title" style="color:var(--success)">✓ Semua Tanda Tangan Valid</div>
      <div class="result-sub" style="color:var(--success)">Dokumen ini asli dan tidak dimodifikasi sejak ditandatangani.</div>
    </div>

  <?php else: ?>
    <div class="result-big" style="background:var(--danger-bg);border:1px solid #f5b5b5">
      <div class="result-icon" style="background:var(--danger)">
        <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
      </div>
      <div class="result-title" style="color:var(--danger)">✗ Tanda Tangan Tidak Valid</div>
      <div class="result-sub" style="color:var(--danger)">Dokumen mungkin telah dimodifikasi setelah ditandatangani.</div>
    </div>
  <?php endif ?>

  <?php if ($doc): ?>
  <div class="card" style="margin-bottom:16px">
    <div class="card-header">
      <div class="card-title">
        <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
        Info Dokumen
      </div>
    </div>
    <div class="card-body">
      <div style="font-size:13px;line-height:2.2">
        <div><span style="color:var(--muted)">Nama file:</span> <strong><?= htmlspecialchars($doc['filename']) ?></strong></div>
        <div><span style="color:var(--muted)">Pemilik:</span> <?= htmlspecialchars($doc['owner_nama']) ?> (<?= htmlspecialchars($doc['owner_email']) ?>)</div>
        <div><span style="color:var(--muted)">Diupload:</span> <?= date('d M Y H:i', strtotime($doc['created_at'])) ?></div>
      </div>
      <div style="margin-top:12px">
        <div style="font-size:12px;color:var(--muted);margin-bottom:6px">SHA-256 Hash</div>
        <div class="hash-box">
          <span style="font-size:11px"><?= htmlspecialchars($doc['sha256_hash']) ?></span>
        </div>
        <div class="form-hint">Hitung hash file asli kamu dan bandingkan — jika berbeda, file sudah dimodifikasi.</div>
      </div>
    </div>
  </div>

  <?php if (!empty($signers)): ?>
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
        Daftar Penandatangan
      </div>
    </div>
    <div class="card-body-flush">
      <ul class="doc-list">
        <?php foreach ($signers as $s): ?>
        <li class="doc-item">
          <div class="doc-icon" style="background:<?= $s['valid'] ? 'var(--success-bg)' : 'var(--danger-bg)' ?>">
            <?php if ($s['valid']): ?>
              <svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:var(--success);fill:none;stroke-width:2"><polyline points="20 6 9 17 4 12"/></svg>
            <?php else: ?>
              <svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:var(--danger);fill:none;stroke-width:2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            <?php endif ?>
          </div>
          <div class="doc-info">
            <div class="doc-name"><?= htmlspecialchars($s['nama']) ?></div>
            <div class="doc-meta"><?= htmlspecialchars($s['email']) ?> · <?= date('d M Y H:i', strtotime($s['signed_at'])) ?></div>
          </div>
          <span class="badge <?= $s['valid'] ? 'badge-success' : 'badge-danger' ?>">
            <?= $s['valid'] ? '✓ Valid' : '✗ Invalid' ?>
          </span>
        </li>
        <?php endforeach ?>
      </ul>
    </div>
  </div>
  <?php endif ?>
  <?php endif ?>

  <div style="text-align:center;margin-top:20px;font-size:12px;color:var(--muted)">
    <a href="login.php" style="color:var(--accent)">Masuk ke SignDoc</a> untuk verifikasi dengan upload file
  </div>
</div>

<script src="assets/js/app.js"></script>
</body>
</html>
