<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireLogin();

$user  = currentUser();
$db    = getDB();
$docId = (int)($_GET['doc'] ?? 0);

if (!$docId) { header('Location: history.php'); exit; }

/* Pastikan dokumen milik user yang login */
$stmt = $db->prepare('SELECT * FROM documents WHERE id = ? AND user_id = ?');
$stmt->execute([$docId, $user['id']]);
$doc = $stmt->fetch();
if (!$doc) {
    setFlash('danger', 'Dokumen tidak ditemukan.');
    header('Location: history.php');
    exit;
}

/* Ambil signers yang sudah diundang */
$stmt = $db->prepare('
    SELECT ds.*, u.nama, u.email,
           s.signed_at,
           CASE WHEN s.id IS NOT NULL THEN 1 ELSE 0 END AS has_signed
    FROM document_signers ds
    JOIN users u ON u.id = ds.user_id
    LEFT JOIN signatures s ON s.document_id = ds.document_id AND s.user_id = ds.user_id
    WHERE ds.document_id = ?
    ORDER BY ds.invited_at ASC
');
$stmt->execute([$docId]);
$signers = $stmt->fetchAll();

/* Ambil signature owner sendiri */
$stmt = $db->prepare('SELECT * FROM signatures WHERE document_id = ? AND user_id = ?');
$stmt->execute([$docId, $user['id']]);
$ownerSig = $stmt->fetch();

$errors = [];

/* ── POST: undang user ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $email = trim($_POST['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        } elseif ($email === $user['email']) {
            $errors[] = 'Tidak bisa mengundang diri sendiri.';
        } else {
            /* Cari user by email */
            $stmt = $db->prepare('SELECT id, nama, email FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $invitee = $stmt->fetch();

            if (!$invitee) {
                $errors[] = "User dengan email «{$email}» belum terdaftar di SignDoc.";
            } else {
                /* Cek sudah diundang belum */
                $stmt = $db->prepare('SELECT id FROM document_signers WHERE document_id = ? AND user_id = ?');
                $stmt->execute([$docId, $invitee['id']]);
                if ($stmt->fetch()) {
                    $errors[] = "{$invitee['nama']} sudah diundang sebelumnya.";
                } else {
                    $db->prepare('INSERT INTO document_signers (document_id, user_id, invited_by) VALUES (?,?,?)')
                       ->execute([$docId, $invitee['id'], $user['id']]);

                    /* Kirim notifikasi ke invitee */
                    $db->prepare('
                        INSERT INTO notifications (user_id, type, message, link)
                        VALUES (?, ?, ?, ?)
                    ')->execute([
                        $invitee['id'],
                        'invite',
                        "{$user['nama']} mengundang kamu untuk menandatangani dokumen «{$doc['filename']}».",
                        "shared.php",
                    ]);

                    setFlash('success', "{$invitee['nama']} berhasil diundang.");
                    header("Location: share.php?doc={$docId}");
                    exit;
                }
            }
        }
    }
}

/* ── DELETE: hapus undangan ── */
if (isset($_GET['remove']) && isset($_GET['csrf'])) {
    if (verifyCsrf($_GET['csrf'])) {
        $removeId = (int)$_GET['remove'];
        $db->prepare('DELETE FROM document_signers WHERE id = ? AND document_id = ?')
           ->execute([$removeId, $docId]);
        setFlash('success', 'Undangan dibatalkan.');
    }
    header("Location: share.php?doc={$docId}");
    exit;
}

require_once 'includes/layout.php';
pageHead('Bagikan Dokumen');
?>

<div class="app">
<?php sidebarNav('share') ?>
<div class="main">
<?php pageTopbar('Bagikan Dokumen', htmlspecialchars($doc['filename'])) ?>
<div class="content">
<?= renderFlash() ?>

<?php if ($errors): ?>
<div class="flash flash-danger">
  <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
  <div><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
</div>
<?php endif ?>

<div class="two-col">

  <!-- Undang signer baru -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
        Undang Penandatangan
      </div>
    </div>
    <div class="card-body">
      <div class="info-box">
        Masukkan email pengguna SignDoc yang ingin kamu minta tanda tangannya.
        Mereka akan mendapat notifikasi dan bisa menandatangani dari akun masing-masing.
      </div>
      <form method="POST" action="share.php?doc=<?= $docId ?>">
        <?= csrfField() ?>
        <div class="form-group">
          <label class="form-label">Email Penandatangan</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></span>
            <input type="email" name="email" class="form-input has-icon"
                   placeholder="email@pengguna.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
          </div>
          <div class="form-hint">User harus sudah terdaftar di SignDoc</div>
        </div>
        <button type="submit" class="btn btn-primary" style="width:auto;padding:9px 20px">
          <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          Undang
        </button>
      </form>
    </div>
  </div>

  <!-- Status signer -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        Status Penandatangan
      </div>
    </div>
    <div class="card-body" style="padding:0 18px">
      <ul class="doc-list">
        <!-- Owner sendiri -->
        <li class="doc-item">
          <div class="doc-icon" style="background:#e8f0fe">
            <svg viewBox="0 0 24 24" style="stroke:#1a56db"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          </div>
          <div class="doc-info">
            <div class="doc-name"><?= htmlspecialchars($user['nama']) ?> <span style="font-size:11px;color:var(--muted)">(kamu)</span></div>
            <div class="doc-meta"><?= htmlspecialchars($user['email']) ?></div>
          </div>
          <?php if ($ownerSig): ?>
            <span class="badge badge-success"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg> Signed</span>
          <?php else: ?>
            <span class="badge badge-warn">Belum</span>
          <?php endif ?>
        </li>

        <?php foreach ($signers as $s): ?>
        <li class="doc-item">
          <div class="doc-icon">
            <svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
          </div>
          <div class="doc-info">
            <div class="doc-name"><?= htmlspecialchars($s['nama']) ?></div>
            <div class="doc-meta"><?= htmlspecialchars($s['email']) ?></div>
          </div>
          <div style="display:flex;gap:8px;align-items:center">
            <?php if ($s['has_signed']): ?>
              <span class="badge badge-success"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg> Signed</span>
            <?php else: ?>
              <span class="badge badge-warn">Menunggu</span>
              <a href="share.php?doc=<?= $docId ?>&remove=<?= $s['id'] ?>&csrf=<?= csrfToken() ?>"
                 class="btn-sm btn-sm-danger"
                 onclick="return confirm('Batalkan undangan untuk <?= htmlspecialchars($s['nama']) ?>?')">
                Batalkan
              </a>
            <?php endif ?>
          </div>
        </li>
        <?php endforeach ?>

        <?php if (empty($signers)): ?>
        <li style="padding:20px 0;text-align:center;color:var(--muted);font-size:13px">
          Belum ada penandatangan lain diundang
        </li>
        <?php endif ?>
      </ul>
    </div>
  </div>

</div>

<!-- QR Code verifikasi -->
<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg viewBox="0 0 24 24"><rect x="3" y="3" width="5" height="5"/><rect x="16" y="3" width="5" height="5"/><rect x="3" y="16" width="5" height="5"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/></svg>
      QR Code Verifikasi Cepat
    </div>
    <a href="qr_verify.php?doc=<?= $docId ?>" target="_blank" class="btn-sm btn-sm-ghost">Buka halaman verifikasi</a>
  </div>
  <div class="card-body" style="display:flex;align-items:center;gap:24px">
    <div id="qr-container" style="width:160px;height:160px;background:#fff;border:1px solid var(--border);border-radius:10px;display:flex;align-items:center;justify-content:center;padding:8px;flex-shrink:0">
      <!-- QR digenerate client-side oleh qrcode.js -->
    </div>
    <div>
      <div style="font-size:14px;font-weight:500;margin-bottom:6px">Scan untuk verifikasi tanpa login</div>
      <div style="font-size:13px;color:var(--muted);line-height:1.7;margin-bottom:12px">
        QR code ini berisi link langsung ke halaman verifikasi publik dokumen ini.<br>
        Siapapun bisa scan dan cek keasliannya — tanpa perlu akun SignDoc.
      </div>
      <div class="hash-box" style="font-size:11px;width:fit-content;max-width:400px">
        <span id="verify-url"><?= htmlspecialchars((isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/signdoc/qr_verify.php?doc=' . $docId) ?></span>
        <button class="copy-btn" onclick="copyText(document.getElementById('verify-url').textContent, this)">salin</button>
      </div>
    </div>
  </div>
</div>

</div>
</div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
const verifyUrl = document.getElementById('verify-url').textContent.trim();
new QRCode(document.getElementById('qr-container'), {
  text: verifyUrl,
  width: 144,
  height: 144,
  colorDark: '#1a472a',
  colorLight: '#ffffff',
  correctLevel: QRCode.CorrectLevel.M
});
</script>

<?php pageFooter() ?>
