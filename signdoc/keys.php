<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/crypto.php';

requireLogin();

$user   = currentUser();
$db     = getDB();
$errors = [];

/* Ambil data user lengkap (public key) */
$stmt = $db->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$user['id']]);
$fullUser = $stmt->fetch();

/* ── POST: generate key pair baru ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid.';
    } else {
        $password = $_POST['password']  ?? '';
        $confirm  = $_POST['confirm']   ?? '';
        $current  = $_POST['current_password'] ?? '';

        /* Verifikasi password lama dulu */
        if (!password_verify($current, $fullUser['password_hash'])) {
            $errors[] = 'Password saat ini salah.';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password baru minimal 8 karakter.';
        } elseif ($password !== $confirm) {
            $errors[] = 'Konfirmasi password baru tidak cocok.';
        }

        if (empty($errors)) {
            try {
                $keys = generateKeyPair($password);

                $db->prepare('
                    UPDATE users SET public_key = ?, private_key_enc = ?, password_hash = ?
                    WHERE id = ?
                ')->execute([
                    $keys['public_key'],
                    $keys['private_key_enc'],
                    password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
                    $user['id'],
                ]);

                setFlash('success', 'Key pair RSA-2048 baru berhasil digenerate.');
                header('Location: keys.php');
                exit;

            } catch (RuntimeException $e) {
                $errors[] = 'Gagal generate key pair: ' . $e->getMessage();
            }
        }
    }
}

require_once 'includes/layout.php';
pageHead('Kunci Saya');
?>

<div class="app">
<?php sidebarNav('keys') ?>
<div class="main">
<?php pageTopbar('Kunci Saya', 'Manajemen RSA-2048 key pair') ?>
<div class="content">
<?= renderFlash() ?>

<?php if ($errors): ?>
  <div class="flash flash-danger">
    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
  </div>
<?php endif ?>

<div class="two-col">

  <!-- Info key aktif -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
        Key Pair Aktif
      </div>
    </div>
    <div class="card-body">
      <!-- Public key -->
      <div class="key-card" style="background:#e8f5ee;border-color:#b2dfca">
        <div class="key-icon" style="background:var(--success)">
          <svg viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
        </div>
        <div style="flex:1;min-width:0">
          <div class="key-label">Kunci Publik (RSA-2048)</div>
          <div class="key-sub">Tersimpan di server · Boleh dibagikan</div>
        </div>
        <textarea id="pubkey-text" style="display:none"><?= htmlspecialchars($fullUser['public_key']) ?></textarea>
        <button class="copy-btn" id="copy-pubkey-btn" onclick="
          var t = document.getElementById('pubkey-text').value;
          navigator.clipboard.writeText(t).then(function(){
            var b = document.getElementById('copy-pubkey-btn');
            b.textContent = 'tersalin!';
            b.style.background = 'var(--accent)';
            b.style.color = '#fff';
            setTimeout(function(){ b.textContent = 'salin'; b.style.background=''; b.style.color=''; }, 1800);
          }).catch(function(){
            document.getElementById('pubkey-text').style.display='block';
            document.getElementById('pubkey-text').select();
            document.execCommand('copy');
            document.getElementById('pubkey-text').style.display='none';
          });
        ">salin</button>
      </div>

      <!-- Fingerprint -->
      <div style="background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:12px 14px;margin-bottom:14px">
        <div style="font-size:11px;font-weight:600;color:var(--muted);margin-bottom:8px;text-transform:uppercase;letter-spacing:0.5px">Detail</div>
        <div style="font-size:12px;line-height:2;color:var(--text)">
          <div><span style="color:var(--muted)">Algoritma:</span> RSA-2048 + SHA-256</div>
          <div><span style="color:var(--muted)">Hash password:</span> bcrypt (cost 12)</div>
          <div><span style="color:var(--muted)">Enkripsi privat:</span> AES-256-CBC</div>
          <div><span style="color:var(--muted)">Dibuat:</span> <?= date('d M Y', strtotime($fullUser['created_at'])) ?></div>
        </div>
      </div>

      <!-- Private key info -->
      <div class="key-card">
        <div class="key-icon" style="background:var(--brand)">
          <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
        </div>
        <div>
          <div class="key-label">Kunci Privat</div>
          <div class="key-sub">Terenkripsi AES-256-CBC · Hanya kamu yang punya</div>
        </div>
      </div>

      <div class="info-box" style="margin-top:14px;margin-bottom:0">
        <strong>Catatan keamanan:</strong> Kunci privat tidak pernah dikirim ke server dalam bentuk plaintext. Server hanya menyimpan versi terenkripsi AES-256.
      </div>
    </div>
  </div>

  <!-- Generate key baru -->
  <div class="card">
    <div class="card-header">
      <div class="card-title">
        <svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
        Generate Key Pair Baru
      </div>
    </div>
    <div class="card-body">
      <div class="warn-box">
        ⚠️ <strong>Perhatian:</strong> Membuat key pair baru akan menggantikan kunci lama. Signature dokumen lama tetap valid (dibuat dengan kunci yang sah), tapi tidak bisa dibuat ulang dengan kunci yang sama.
      </div>

      <form method="POST" action="keys.php">
        <?= csrfField() ?>

        <div class="form-group">
          <label class="form-label" for="current_password">Password Saat Ini</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
            <input type="password" id="current_password" name="current_password"
                   class="form-input has-icon" placeholder="Verifikasi identitas kamu" required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="new_password">Password Baru</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
            <input type="password" id="new_password" name="password"
                   class="form-input has-icon" placeholder="Min. 8 karakter"
                   oninput="updateStrength('new_password','strength-fill')" required>
            <button type="button" class="toggle-pass" id="tp1" onclick="togglePass('new_password','tp1')">
              <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
          <div class="strength-bar"><div class="strength-fill" id="strength-fill"></div></div>
        </div>

        <div class="form-group">
          <label class="form-label" for="confirm">Konfirmasi Password Baru</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
            <input type="password" id="confirm" name="confirm"
                   class="form-input has-icon" placeholder="Ulangi password baru" required>
            <button type="button" class="toggle-pass" id="tp2" onclick="togglePass('confirm','tp2')">
              <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary"
                onclick="return confirm('Yakin generate key pair baru? Kunci lama akan diganti.')">
          <svg viewBox="0 0 24 24"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/></svg>
          Generate RSA-2048 Key Pair Baru
        </button>
      </form>
    </div>
  </div>

</div>
</div>
</div>
</div>

<?php pageFooter() ?>