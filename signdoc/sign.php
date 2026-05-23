<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/crypto.php';

requireLogin();

$user   = currentUser();
$db     = getDB();
$errors = [];

/* Ambil private_key_enc dari DB (tidak disimpan di session) */
function getPrivKeyEnc(PDO $db, int $userId): string {
    $stmt = $db->prepare('SELECT private_key_enc FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetchColumn() ?: '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $password = $_POST['password'] ?? '';
        $notes    = trim($_POST['notes'] ?? '');

        /* ── Validasi file upload ── */
        if (empty($_FILES['document']['tmp_name'])) {
            $errors[] = 'Pilih file dokumen terlebih dahulu.';
        } elseif ($_FILES['document']['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Upload gagal (kode: ' . $_FILES['document']['error'] . ').';
        } elseif ($_FILES['document']['size'] > 10 * 1024 * 1024) {
            $errors[] = 'Ukuran file maksimal 10 MB.';
        } elseif (!isAllowedFile($_FILES['document']['name'])) {
            $errors[] = 'Tipe file tidak diizinkan. Gunakan PDF, DOCX, atau TXT.';
        } elseif (empty($password)) {
            $errors[] = 'Masukkan password untuk membuka kunci privat.';
        }

        if (empty($errors)) {
            /* Pastikan folder uploads ada */
            if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);

            $origName  = basename($_FILES['document']['name']);
            $saveName  = uniqueFilename($origName);
            $savePath  = UPLOAD_DIR . $saveName;

            if (!move_uploaded_file($_FILES['document']['tmp_name'], $savePath)) {
                $errors[] = 'Gagal menyimpan file.';
            } else {
                try {
                    /* Hitung SHA-256 */
                    $hash = hashFile256($savePath);

                    /* Ambil encrypted private key dari DB */
                    $encPrivKey = getPrivKeyEnc($db, $user['id']);
                    if (!$encPrivKey) throw new RuntimeException('Kunci privat tidak ditemukan.');

                    /* Sign */
                    $signatureB64 = signDocument($hash, $encPrivKey, $password);

                    /* Simpan ke DB */
                    $db->beginTransaction();

                    $db->prepare('
                        INSERT INTO documents (user_id, filename, filepath, sha256_hash)
                        VALUES (?, ?, ?, ?)
                    ')->execute([$user['id'], $origName, $saveName, $hash]);

                    $docId = (int)$db->lastInsertId();

                    $db->prepare('
                        INSERT INTO signatures (document_id, user_id, signature_b64, notes)
                        VALUES (?, ?, ?, ?)
                    ')->execute([$docId, $user['id'], $signatureB64, $notes ?: null]);

                    $db->commit();

                    setFlash('success', "Dokumen «{$origName}» berhasil ditandatangani.");
                    header('Location: history.php');
                    exit;

                } catch (RuntimeException $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    /* Hapus file jika proses gagal */
                    if (file_exists($savePath)) unlink($savePath);
                    $errors[] = $e->getMessage();
                }
            }
        }
    }
}

require_once 'includes/layout.php';
pageHead('Tanda Tangani');
?>

<div class="app">
<?php sidebarNav('sign') ?>
<div class="main">
<?php pageTopbar('Tanda Tangani Dokumen', 'Upload dokumen dan buat tanda tangan digital RSA-2048') ?>
<div class="content">
<?= renderFlash() ?>

<?php if ($errors): ?>
  <div class="flash flash-danger">
    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
  </div>
<?php endif ?>

<!-- Step indicator -->
<div class="step-flow">
  <div class="step">
    <div class="step-num">1</div>
    <div class="step-label">Pilih dokumen</div>
  </div>
  <div class="step-line"></div>
  <div class="step">
    <div class="step-num">2</div>
    <div class="step-label">Hitung SHA-256</div>
  </div>
  <div class="step-line"></div>
  <div class="step">
    <div class="step-num">3</div>
    <div class="step-label">Masukkan password</div>
  </div>
  <div class="step-line"></div>
  <div class="step">
    <div class="step-num done">4</div>
    <div class="step-label">Signature dibuat</div>
  </div>
</div>

<form method="POST" action="sign.php" enctype="multipart/form-data" id="sign-form">
  <?= csrfField() ?>

  <div class="two-col">
    <!-- Kiri: upload -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">
          <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
          Upload Dokumen
        </div>
      </div>
      <div class="card-body">
        <!-- Label yang wrap input = klik di mana saja di zona ini langsung buka file dialog -->
        <label for="file-input" class="upload-zone" id="drop-zone" style="cursor:pointer;display:block">
          <div class="upload-icon">
            <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
          </div>
          <div class="upload-title">Drag & drop atau <span>pilih file</span></div>
          <div class="upload-sub">PDF, DOCX, TXT — maks 10 MB</div>
          <input type="file" id="file-input" name="document"
                 style="display:none" accept=".pdf,.docx,.doc,.txt" required
                 onchange="fileChanged(this)">
        </label>

        <div class="file-selected" id="file-info" style="display:none">
          <svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>
          <span class="file-selected-name" id="file-name"></span>
        </div>

        <div class="divider"></div>

        <div class="form-group">
          <div class="form-label">SHA-256 Hash Dokumen</div>
          <div class="hash-box">
            <span id="hash-display" class="hash-placeholder">Upload dokumen untuk melihat hash...</span>
            <button type="button" class="copy-btn" id="copy-hash-btn"
                    onclick="copyText(document.getElementById('hash-display').textContent, this)">salin</button>
          </div>
          <div class="form-hint">Hash dihitung server dari isi file saat form dikirim</div>
        </div>
      </div>
    </div>

    <!-- Kanan: sign -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">
          <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
          Buat Tanda Tangan
        </div>
      </div>
      <div class="card-body">
        <div class="form-group">
          <label class="form-label" for="password">Password Kunci Privat</label>
          <div class="input-wrap">
            <span class="input-icon">
              <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </span>
            <input type="password" id="password" name="password"
                   class="form-input has-icon" placeholder="Password saat daftar" required>
            <button type="button" class="toggle-pass" id="tp1" onclick="togglePass('password','tp1')">
              <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
          <div class="form-hint">Digunakan untuk mendekripsi kunci privat RSA-2048 kamu</div>
        </div>

        <div class="form-group">
          <label class="form-label" for="notes">Catatan <span style="color:var(--muted);font-weight:400">(opsional)</span></label>
          <input type="text" id="notes" name="notes" class="form-input"
                 placeholder="Misal: Tanda tangan pihak pertama" maxlength="200">
        </div>

        <div class="info-box">
          <strong>Yang akan terjadi:</strong><br>
          1. Kunci privat RSA-2048 didekripsi dengan password kamu<br>
          2. Hash SHA-256 dokumen dihitung dari isi file<br>
          3. Hash ditandatangani → menghasilkan file <code style="background:rgba(0,0,0,0.06);padding:1px 4px;border-radius:3px">.sig</code>
        </div>

        <button type="submit" class="btn btn-primary" id="submit-btn">
          <svg viewBox="0 0 24 24"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
          Tanda Tangani Dokumen
        </button>
      </div>
    </div>
  </div>
</form>

</div>
</div>
</div>

<script>
function fileChanged(input) {
  if (!input.files[0]) return;
  document.getElementById('file-name').textContent = input.files[0].name;
  document.getElementById('file-info').style.display = 'flex';
  document.getElementById('hash-display').textContent = '(akan dihitung saat dikirim)';
  document.getElementById('hash-display').classList.remove('hash-placeholder');
}

/* Drag & drop ke zone */
const zone = document.getElementById('drop-zone');
zone.addEventListener('dragover', e => { e.preventDefault(); zone.classList.add('drag'); });
zone.addEventListener('dragleave', e => { if (!zone.contains(e.relatedTarget)) zone.classList.remove('drag'); });
zone.addEventListener('drop', e => {
  e.preventDefault();
  zone.classList.remove('drag');
  const input = document.getElementById('file-input');
  const dt = new DataTransfer();
  dt.items.add(e.dataTransfer.files[0]);
  input.files = dt.files;
  fileChanged(input);
});

/* ── Nonaktifkan semua atribut required native agar JS yang handle ── */
document.querySelectorAll('#sign-form [required]').forEach(el => el.removeAttribute('required'));

document.getElementById('sign-form').addEventListener('submit', function(e) {
  const input    = document.getElementById('file-input');
  const password = document.getElementById('password').value.trim();
  const msgs     = [];

  if (!input.files || input.files.length === 0) msgs.push('Pilih file dokumen terlebih dahulu.');
  if (!password) msgs.push('Masukkan password kunci privat.');

  if (msgs.length > 0) {
    e.preventDefault();

    /* Render error */
    let errBox = document.getElementById('client-error');
    if (!errBox) {
      errBox = document.createElement('div');
      errBox.id        = 'client-error';
      errBox.className = 'flash flash-danger';
      /* Sisipkan sebelum step-flow */
      document.querySelector('.step-flow').insertAdjacentElement('beforebegin', errBox);
    }
    const icon = '<svg viewBox="0 0 24 24" style="width:15px;height:15px;stroke:currentColor;fill:none;stroke-width:2;flex-shrink:0"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
    errBox.innerHTML = icon + ' ' + msgs.join('<br>');

    /* Highlight upload zone jika file belum dipilih */
    if (!input.files || input.files.length === 0) {
      zone.style.borderColor = 'var(--danger)';
      zone.style.background  = 'var(--danger-bg)';
      setTimeout(() => { zone.style.borderColor = ''; zone.style.background = ''; }, 2000);
    }

    errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    return;
  }

  /* Semua valid — lanjut submit */
  const btn = document.getElementById('submit-btn');
  btn.disabled  = true;
  btn.innerHTML = 'Memproses...';

  const errBox = document.getElementById('client-error');
  if (errBox) errBox.remove();
});
</script>
<?php pageFooter() ?>