<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/crypto.php';

requireLogin();

$user  = currentUser();
$db    = getDB();
$docId = (int)($_GET['doc'] ?? 0);

if (!$docId) { header('Location: history.php'); exit; }

/* Ambil dokumen — bisa milik sendiri atau yang dibagikan */
$stmt = $db->prepare('
    SELECT d.*, u.nama AS owner_nama, u.email AS owner_email
    FROM documents d
    JOIN users u ON u.id = d.user_id
    WHERE d.id = ?
    AND (
        d.user_id = ?
        OR EXISTS (SELECT 1 FROM document_signers ds WHERE ds.document_id = d.id AND ds.user_id = ?)
    )
');
$stmt->execute([$docId, $user['id'], $user['id']]);
$doc = $stmt->fetch();

if (!$doc) {
    setFlash('danger', 'Dokumen tidak ditemukan.');
    header('Location: history.php');
    exit;
}

/* Ambil semua signer + verifikasi */
$stmt = $db->prepare('
    SELECT s.*, u.nama, u.email, u.public_key
    FROM signatures s
    JOIN users u ON u.id = s.user_id
    WHERE s.document_id = ?
    ORDER BY s.signed_at ASC
');
$stmt->execute([$docId]);
$signers = $stmt->fetchAll();

$allValid = !empty($signers);
foreach ($signers as &$s) {
    $s['is_valid'] = verifySignature($doc['sha256_hash'], $s['signature_b64'], $s['public_key']);
    if (!$s['is_valid']) $allValid = false;
}
unset($s);

$generatedAt = date('d M Y H:i:s');
$protocol    = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
$verifyUrl   = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . '/qr_verify.php?doc=' . $docId;

/* Generate HTML lalu print-to-PDF via browser */
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <title>Laporan Verifikasi — <?= htmlspecialchars($doc['filename']) ?></title>
  <style>
    @import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=DM+Mono:wght@400&display=swap');
    *{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'DM Sans',sans-serif;font-size:13px;color:#1a1f1c;background:#fff;padding:40px 48px;line-height:1.6}

    .header{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:32px;padding-bottom:20px;border-bottom:2px solid #1a472a}
    .logo{display:flex;align-items:center;gap:10px}
    .logo-icon{width:36px;height:36px;background:#52b788;border-radius:8px;display:flex;align-items:center;justify-content:center}
    .logo-icon svg{width:20px;height:20px;stroke:#fff;fill:none;stroke-width:2}
    .logo-text{font-size:18px;font-weight:600;color:#1a472a}
    .logo-sub{font-size:10px;color:#6b7c72;font-family:'DM Mono',monospace}
    .header-right{text-align:right;font-size:11px;color:#6b7c72}

    h1{font-size:18px;font-weight:600;margin-bottom:4px}
    h2{font-size:13px;font-weight:600;margin-bottom:12px;color:#1a472a;text-transform:uppercase;letter-spacing:0.5px}

    .result-banner{border-radius:10px;padding:16px 20px;margin-bottom:24px;display:flex;align-items:center;gap:14px}
    .result-valid{background:#e6f4eb;border:1.5px solid #b2dfca}
    .result-invalid{background:#fdeeee;border:1.5px solid #f5b5b5}
    .result-warn{background:#fef3cd;border:1.5px solid #f6d860}
    .result-dot{width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .result-dot svg{width:20px;height:20px;stroke:#fff;fill:none;stroke-width:2.5}
    .result-label{font-size:16px;font-weight:600}
    .result-sub{font-size:12px;margin-top:2px}

    .section{margin-bottom:24px}
    .info-table{width:100%;border-collapse:collapse}
    .info-table td{padding:8px 12px;font-size:12px;border-bottom:1px solid #e2e8e0;vertical-align:top}
    .info-table td:first-child{color:#6b7c72;width:160px;font-weight:500}
    .mono{font-family:'DM Mono',monospace;font-size:11px;word-break:break-all}

    .signer-row{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:8px;margin-bottom:8px;border:1px solid #e2e8e0}
    .signer-valid{background:#f0f9f4}
    .signer-invalid{background:#fff4f4}
    .signer-badge{padding:3px 10px;border-radius:20px;font-size:11px;font-weight:600}
    .badge-ok{background:#e6f4eb;color:#2d6a4f}
    .badge-fail{background:#fdeeee;color:#c0392b}

    .hash-box{background:#f8f9f7;border:1px solid #e2e8e0;border-radius:6px;padding:8px 12px;font-family:'DM Mono',monospace;font-size:10px;word-break:break-all;color:#6b7c72;margin-top:6px}

    .footer{margin-top:40px;padding-top:16px;border-top:1px solid #e2e8e0;font-size:10px;color:#6b7c72;display:flex;justify-content:space-between}

    @media print{
      body{padding:20px 28px}
      .no-print{display:none}
    }
  </style>
</head>
<body>

<!-- Print button (hilang saat print) -->
<div class="no-print" style="margin-bottom:24px;display:flex;gap:10px">
  <button onclick="window.print()"
    style="padding:9px 20px;background:#1a472a;color:#fff;border:none;border-radius:8px;font-size:13px;font-family:inherit;cursor:pointer;display:flex;align-items:center;gap:6px">
    🖨️ Simpan / Print PDF
  </button>
  <button onclick="window.close()"
    style="padding:9px 16px;background:transparent;color:#6b7c72;border:1px solid #e2e8e0;border-radius:8px;font-size:13px;font-family:inherit;cursor:pointer">
    Tutup
  </button>
</div>

<!-- Header -->
<div class="header">
  <div class="logo">
    <div class="logo-icon">
      <svg viewBox="0 0 24 24"><path d="M9 12l2 2 4-4"/><path d="M20 12V8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h6"/><path d="M16 19h6m-3-3v6"/></svg>
    </div>
    <div>
      <div class="logo-text">SignDoc</div>
      <div class="logo-sub">Digital Signature System · RSA-2048 + SHA-256</div>
    </div>
  </div>
  <div class="header-right">
    <div style="font-weight:600;color:#1a1f1c">Laporan Verifikasi Tanda Tangan</div>
    <div>Digenerate: <?= $generatedAt ?></div>
    <div>Oleh: <?= htmlspecialchars($user['nama']) ?></div>
  </div>
</div>

<!-- Hasil verifikasi -->
<?php if (empty($signers)): ?>
  <div class="result-banner result-warn">
    <div class="result-dot" style="background:#b7791f">
      <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    </div>
    <div>
      <div class="result-label" style="color:#7b5800">Belum Ditandatangani</div>
      <div class="result-sub" style="color:#7b5800">Dokumen ini belum memiliki tanda tangan digital</div>
    </div>
  </div>
<?php elseif ($allValid): ?>
  <div class="result-banner result-valid">
    <div class="result-dot" style="background:#2d6a4f">
      <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
    </div>
    <div>
      <div class="result-label" style="color:#1a4030">✓ Semua Tanda Tangan Valid</div>
      <div class="result-sub" style="color:#2d6a4f">Dokumen ini asli dan tidak dimodifikasi sejak ditandatangani</div>
    </div>
  </div>
<?php else: ?>
  <div class="result-banner result-invalid">
    <div class="result-dot" style="background:#c0392b">
      <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
    </div>
    <div>
      <div class="result-label" style="color:#7b1f1f">✗ Tanda Tangan Tidak Valid</div>
      <div class="result-sub" style="color:#c0392b">Satu atau lebih tanda tangan gagal verifikasi</div>
    </div>
  </div>
<?php endif ?>

<!-- Info dokumen -->
<div class="section">
  <h2>Informasi Dokumen</h2>
  <table class="info-table">
    <tr><td>Nama File</td><td><?= htmlspecialchars($doc['filename']) ?></td></tr>
    <tr><td>Pemilik</td><td><?= htmlspecialchars($doc['owner_nama']) ?> &lt;<?= htmlspecialchars($doc['owner_email']) ?>&gt;</td></tr>
    <tr><td>Diupload</td><td><?= date('d M Y H:i:s', strtotime($doc['created_at'])) ?></td></tr>
    <tr><td>Algoritma Hash</td><td>SHA-256</td></tr>
    <tr><td>Algoritma Signing</td><td>RSA-2048 dengan SHA-256</td></tr>
    <tr>
      <td>SHA-256 Hash</td>
      <td><span class="mono"><?= htmlspecialchars($doc['sha256_hash']) ?></span></td>
    </tr>
  </table>
</div>

<!-- Daftar penandatangan -->
<div class="section">
  <h2>Daftar Penandatangan (<?= count($signers) ?>)</h2>
  <?php if (empty($signers)): ?>
    <div style="color:#6b7c72;font-size:13px;padding:12px 0">Belum ada tanda tangan.</div>
  <?php else: ?>
    <?php foreach ($signers as $idx => $s): ?>
    <div class="signer-row <?= $s['is_valid'] ? 'signer-valid' : 'signer-invalid' ?>">
      <div style="font-size:12px;font-weight:600;color:#6b7c72;min-width:24px">#<?= $idx+1 ?></div>
      <div style="flex:1">
        <div style="font-weight:500"><?= htmlspecialchars($s['nama']) ?></div>
        <div style="font-size:11px;color:#6b7c72"><?= htmlspecialchars($s['email']) ?></div>
        <div style="font-size:11px;color:#6b7c72;margin-top:2px">Ditandatangani: <?= date('d M Y H:i:s', strtotime($s['signed_at'])) ?></div>
      </div>
      <div class="signer-badge <?= $s['is_valid'] ? 'badge-ok' : 'badge-fail' ?>">
        <?= $s['is_valid'] ? '✓ Valid' : '✗ Invalid' ?>
      </div>
    </div>
    <?php endforeach ?>
  <?php endif ?>
</div>

<!-- Integritas -->
<div class="section">
  <h2>Detail Integritas</h2>
  <div style="font-size:12px;color:#6b7c72;margin-bottom:10px">
    Hash SHA-256 di bawah ini dihitung dari isi file pada saat diupload.
    Untuk memverifikasi secara independen, hitung hash file asli menggunakan perintah berikut:
  </div>
  <div class="hash-box">certutil -hashfile "<?= htmlspecialchars($doc['filename']) ?>" SHA256  <span style="color:#aaa">(Windows)</span></div>
  <div class="hash-box" style="margin-top:6px">sha256sum "<?= htmlspecialchars($doc['filename']) ?>"  <span style="color:#aaa">(Linux/Mac)</span></div>
  <div style="margin-top:12px;font-size:12px;color:#6b7c72">Hash yang diharapkan:</div>
  <div class="hash-box" style="color:#1a1f1c;font-size:12px;margin-top:4px"><?= htmlspecialchars($doc['sha256_hash']) ?></div>
</div>

<!-- Verifikasi online -->
<div class="section">
  <h2>Verifikasi Online</h2>
  <div style="font-size:12px;color:#6b7c72;margin-bottom:6px">Scan QR atau kunjungi link berikut untuk verifikasi publik:</div>
  <div class="hash-box" style="color:#1a472a"><?= htmlspecialchars($verifyUrl) ?></div>
</div>

<div class="footer">
  <div>SignDoc · Sistem Tanda Tangan Digital · RSA-2048 + SHA-256</div>
  <div>Laporan digenerate otomatis pada <?= $generatedAt ?></div>
</div>

</body>
</html>
