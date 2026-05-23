<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/crypto.php';

requireLogin();

$user   = currentUser();
$db     = getDB();
$result = null;   /* null = belum diverifikasi, array = hasil */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    }

    $docFile = $_FILES['document'] ?? null;
    $sigFile = $_FILES['sigfile']  ?? null;

    if (!$docFile || $docFile['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Upload file dokumen gagal atau tidak dipilih.';
    }
    if (!$sigFile || $sigFile['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Upload file .sig gagal atau tidak dipilih.';
    }

    if (empty($errors)) {
        /* Hitung hash dokumen yang diupload */
        $hash = hashFile256($docFile['tmp_name']);

        /* Baca isi file .sig */
        $sigContent = file_get_contents($sigFile['tmp_name']);
        if ($sigContent === false) {
            $errors[] = 'Gagal membaca file .sig.';
        } else {
            $sigData = json_decode($sigContent, true);

            if (!$sigData || !isset($sigData['doc_hash'])) {
                $errors[] = 'Format file .sig tidak valid atau rusak.';
            } else {
                /* Cek hash dokumen cocok */
                if (!hash_equals($hash, $sigData['doc_hash'])) {
                    $result = [
                        'valid'       => false,
                        'reason'      => 'Hash dokumen tidak cocok — dokumen mungkin telah dimodifikasi.',
                        'hash_upload' => $hash,
                        'hash_sig'    => $sigData['doc_hash'],
                    ];
                } else {
                    /* Normalkan ke format signers array */
                    if (isset($sigData['signers']) && is_array($sigData['signers'])) {
                        /* Format baru: multi-signer */
                        $signersRaw = $sigData['signers'];
                    } else {
                        /* Format lama: single signer — bungkus jadi array */
                        $signersRaw = [[
                            'signer_id' => $sigData['signer_id'],
                            'signature' => $sigData['signature'],
                            'signed_at' => $sigData['signed_at'] ?? '-',
                            'notes'     => $sigData['notes'] ?? '',
                        ]];
                    }

                    /* Verifikasi tiap signer */
                    $verifiedSigners = [];
                    $allValid = true;

                    foreach ($signersRaw as $s) {
                        $stmt = $db->prepare('SELECT id, nama, email, public_key FROM users WHERE id = ?');
                        $stmt->execute([$s['signer_id']]);
                        $signerUser = $stmt->fetch();

                        if (!$signerUser) {
                            $verifiedSigners[] = [
                                'nama'      => 'User #' . $s['signer_id'],
                                'email'     => '(tidak ditemukan)',
                                'signed_at' => $s['signed_at'] ?? '-',
                                'valid'     => false,
                                'reason'    => 'User tidak ditemukan di sistem.',
                            ];
                            $allValid = false;
                        } else {
                            $sigValid = verifySignature($sigData['doc_hash'], $s['signature'], $signerUser['public_key']);
                            $verifiedSigners[] = [
                                'nama'      => $signerUser['nama'],
                                'email'     => $signerUser['email'],
                                'signed_at' => $s['signed_at'] ?? '-',
                                'valid'     => $sigValid,
                                'reason'    => $sigValid ? '' : 'Signature tidak valid.',
                            ];
                            if (!$sigValid) $allValid = false;
                        }
                    }

                    $result = [
                        'valid'    => $allValid,
                        'signers'  => $verifiedSigners,
                        'doc_hash' => $hash,
                        'doc_name' => $sigData['doc_name'] ?? '-',
                        'reason'   => $allValid ? '' : 'Satu atau lebih tanda tangan tidak valid.',
                    ];
                }
            }
        }
    } else {
        $result = ['valid' => false, 'reason' => implode(' ', $errors)];
    }
}

require_once 'includes/layout.php';
pageHead('Verifikasi');
?>

<div class="app">
<?php sidebarNav('verify') ?>
<div class="main">
<?php pageTopbar('Verifikasi Tanda Tangan', 'Periksa keaslian dokumen dan signature') ?>
<div class="content">
<?= renderFlash() ?>

<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      Upload Dokumen & File Signature
    </div>
  </div>
  <div class="card-body">
    <form method="POST" action="verify.php" enctype="multipart/form-data" id="verify-form">
      <?= csrfField() ?>

      <div class="two-col">
        <div class="form-group">
          <label class="form-label">Dokumen Asli</label>
          <label for="v-doc-input" class="upload-zone" style="padding:22px;cursor:pointer;display:block" id="vdoc-zone">
            <svg viewBox="0 0 24 24" style="width:28px;height:28px;stroke:var(--muted);fill:none;stroke-width:1.6;margin:0 auto 10px;display:block">
              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
              <polyline points="14 2 14 8 20 8"/>
            </svg>
            <div style="font-size:13px;color:var(--muted)">Klik atau drag file dokumen</div>
            <input type="file" id="v-doc-input" name="document" style="display:none"
                   accept=".pdf,.docx,.doc,.txt" required
                   onchange="vFileChanged('v-doc-input','v-doc-info','v-doc-name')">
          </label>
          <div class="file-selected" id="v-doc-info" style="display:none">
            <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
            <span class="file-selected-name" id="v-doc-name"></span>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">File Signature (.sig)</label>
          <label for="v-sig-input" class="upload-zone" style="padding:22px;cursor:pointer;display:block" id="vsig-zone">
            <svg viewBox="0 0 24 24" style="width:28px;height:28px;stroke:var(--muted);fill:none;stroke-width:1.6;margin:0 auto 10px;display:block">
              <path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>
            </svg>
            <div style="font-size:13px;color:var(--muted)">Klik atau drag file .sig</div>
            <input type="file" id="v-sig-input" name="sigfile" style="display:none" accept=".sig" required
                   onchange="vFileChanged('v-sig-input','v-sig-info','v-sig-name')">
          </label>
          <div class="file-selected" id="v-sig-info" style="display:none">
            <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
            <span class="file-selected-name" id="v-sig-name"></span>
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary" id="verify-btn" style="width:auto;padding:10px 28px">
        <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        Verifikasi Sekarang
      </button>
    </form>

    <?php if ($result !== null): ?>
      <?php if (isset($result['hash_upload'])): ?>
      <!-- Hash tidak cocok -->
      <div class="verify-result verify-invalid">
        <div class="verify-icon" style="background:var(--danger)">
          <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </div>
        <div>
          <div class="verify-title" style="color:#7b1f1f">✗ Dokumen Dimodifikasi</div>
          <div class="verify-detail"><?= htmlspecialchars($result['reason']) ?></div>
          <div class="verify-detail" style="margin-top:8px">
            Hash file diupload: <code><?= htmlspecialchars($result['hash_upload']) ?></code><br>
            Hash dalam .sig: <code><?= htmlspecialchars($result['hash_sig']) ?></code>
          </div>
        </div>
      </div>

      <?php else: ?>
      <!-- Banner utama valid/invalid -->
      <div class="verify-result <?= $result['valid'] ? 'verify-valid' : 'verify-invalid' ?>">
        <div class="verify-icon" style="background:<?= $result['valid'] ? 'var(--success)' : 'var(--danger)' ?>">
          <?php if ($result['valid']): ?>
            <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
          <?php else: ?>
            <svg viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
          <?php endif ?>
        </div>
        <div>
          <div class="verify-title" style="color:<?= $result['valid'] ? '#1a4030' : '#7b1f1f' ?>">
            <?= $result['valid'] ? '✓ Semua Tanda Tangan VALID' : '✗ Ada Tanda Tangan TIDAK VALID' ?>
          </div>
          <div class="verify-detail">
            Hash SHA-256: <code><?= htmlspecialchars($result['doc_hash']) ?></code>
          </div>
        </div>
      </div>

      <!-- Daftar per signer -->
      <?php if (!empty($result['signers'])): ?>
      <div style="margin-top:16px">
        <div style="font-size:13px;font-weight:600;margin-bottom:10px;color:var(--text)">
          Detail Penandatangan (<?= count($result['signers']) ?>)
        </div>
        <?php foreach ($result['signers'] as $idx => $s): ?>
        <div style="display:flex;align-items:center;gap:14px;padding:12px 14px;border-radius:9px;margin-bottom:8px;border:1px solid var(--border);background:<?= $s['valid'] ? 'var(--success-bg)' : 'var(--danger-bg)' ?>">
          <div style="width:36px;height:36px;border-radius:50%;background:<?= $s['valid'] ? 'var(--success)' : 'var(--danger)' ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0">
            <?php if ($s['valid']): ?>
              <svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:#fff;fill:none;stroke-width:2.5"><polyline points="20 6 9 17 4 12"/></svg>
            <?php else: ?>
              <svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:#fff;fill:none;stroke-width:2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            <?php endif ?>
          </div>
          <div style="flex:1">
            <div style="font-size:14px;font-weight:500"><?= htmlspecialchars($s['nama']) ?></div>
            <div style="font-size:12px;color:var(--muted)"><?= htmlspecialchars($s['email']) ?> · <?= htmlspecialchars($s['signed_at']) ?></div>
            <?php if (!$s['valid'] && $s['reason']): ?>
              <div style="font-size:11px;color:var(--danger);margin-top:2px"><?= htmlspecialchars($s['reason']) ?></div>
            <?php endif ?>
          </div>
          <span class="badge <?= $s['valid'] ? 'badge-success' : 'badge-danger' ?>">
            <?= $s['valid'] ? '✓ Valid' : '✗ Invalid' ?>
          </span>
        </div>
        <?php endforeach ?>
      </div>
      <?php endif ?>
      <?php endif ?>
    <?php endif ?>

  </div>
</div>

</div>
</div>
</div>

<script>
function vFileChanged(inputId, infoId, nameId) {
  const input = document.getElementById(inputId);
  if (!input.files[0]) return;
  document.getElementById(nameId).textContent = input.files[0].name;
  document.getElementById(infoId).style.display = 'flex';
}

/* Drag & drop untuk kedua zone */
['vdoc-zone','vsig-zone'].forEach(zoneId => {
  const zone = document.getElementById(zoneId);
  const inputId = zoneId === 'vdoc-zone' ? 'v-doc-input' : 'v-sig-input';
  const infoId  = zoneId === 'vdoc-zone' ? 'v-doc-info'  : 'v-sig-info';
  const nameId  = zoneId === 'vdoc-zone' ? 'v-doc-name'  : 'v-sig-name';

  zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('drag'); });
  zone.addEventListener('dragleave', e => { if (!zone.contains(e.relatedTarget)) zone.classList.remove('drag'); });
  zone.addEventListener('drop', e => {
    e.preventDefault();
    zone.classList.remove('drag');
    const input = document.getElementById(inputId);
    const dt = new DataTransfer();
    dt.items.add(e.dataTransfer.files[0]);
    input.files = dt.files;
    vFileChanged(inputId, infoId, nameId);
  });
});

document.getElementById('verify-form').addEventListener('submit', function(e) {
  const docInput = document.getElementById('v-doc-input');
  const sigInput = document.getElementById('v-sig-input');

  const noDoc = !docInput.files || docInput.files.length === 0;
  const noSig = !sigInput.files || sigInput.files.length === 0;

  if (noDoc || noSig) {
    e.preventDefault();

    /* Hapus error lama */
    const old = document.getElementById('verify-client-error');
    if (old) old.remove();

    /* Buat pesan error */
    let msg = '';
    if (noDoc && noSig) msg = 'Upload file dokumen dan file .sig terlebih dahulu.';
    else if (noDoc)     msg = 'Upload file dokumen terlebih dahulu.';
    else                msg = 'Upload file .sig terlebih dahulu.';

    const err = document.createElement('div');
    err.id = 'verify-client-error';
    err.className = 'flash flash-danger';
    err.innerHTML = '<svg viewBox="0 0 24 24" style="width:15px;height:15px;stroke:currentColor;fill:none;stroke-width:2;flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> ' + msg;

    /* Sisipkan sebelum tombol verifikasi */
    const btn = document.getElementById('verify-btn');
    btn.insertAdjacentElement('beforebegin', err);

    /* Highlight zone yang belum diisi */
    if (noDoc) highlightZone('vdoc-zone');
    if (noSig) highlightZone('vsig-zone');

    err.scrollIntoView({ behavior: 'smooth', block: 'center' });
    return;
  }

  /* Semua ada — lanjut submit */
  const btn = document.getElementById('verify-btn');
  btn.disabled = true;
  btn.textContent = 'Memverifikasi...';

  const err = document.getElementById('verify-client-error');
  if (err) err.remove();
});

function highlightZone(zoneId) {
  const zone = document.getElementById(zoneId);
  if (!zone) return;
  zone.style.borderColor = 'var(--danger)';
  zone.style.background  = 'var(--danger-bg)';
  setTimeout(() => {
    zone.style.borderColor = '';
    zone.style.background  = '';
  }, 2000);
}
</script>

<?php pageFooter() ?>