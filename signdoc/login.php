<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/crypto.php';

requireGuest();

$errors  = [];
$success = '';
$mode    = $_GET['mode'] ?? 'login';   /* 'login' atau 'register' */

/* ── POST handler ── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['mode'] ?? 'login';

    if (!verifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token tidak valid. Muat ulang halaman.';
    } else {
        $db = getDB();
        initDB();

        /* ── REGISTER ── */
        if ($mode === 'register') {
            $nama     = trim($_POST['nama']     ?? '');
            $email    = trim($_POST['email']    ?? '');
            $password = $_POST['password']      ?? '';
            $confirm  = $_POST['confirm']       ?? '';

            if (empty($nama))                       $errors[] = 'Nama wajib diisi.';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
            if (strlen($password) < 8)              $errors[] = 'Password minimal 8 karakter.';
            if ($password !== $confirm)             $errors[] = 'Konfirmasi password tidak cocok.';

            if (empty($errors)) {
                /* cek email sudah terdaftar */
                $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $errors[] = 'Email sudah terdaftar. Silakan login.';
                } else {
                    /* generate RSA key pair */
                    try {
                        $keys = generateKeyPair($password);

                        $db->prepare('
                            INSERT INTO users (nama, email, password_hash, public_key, private_key_enc)
                            VALUES (?, ?, ?, ?, ?)
                        ')->execute([
                            $nama,
                            $email,
                            password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
                            $keys['public_key'],
                            $keys['private_key_enc'],
                        ]);

                        setFlash('success', 'Akun berhasil dibuat! RSA-2048 key pair telah digenerate. Silakan login.');
                        header('Location: login.php');
                        exit;

                    } catch (RuntimeException $e) {
                        $errors[] = 'Gagal membuat key pair: ' . $e->getMessage();
                    }
                }
            }

        /* ── LOGIN ── */
        } else {
            $email    = trim($_POST['email']    ?? '');
            $password = $_POST['password']      ?? '';

            if (empty($email) || empty($password)) {
                $errors[] = 'Email dan password wajib diisi.';
            } else {
                $stmt = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, $user['password_hash'])) {
                    $errors[] = 'Email atau password salah.';
                } else {
                    loginUser($user);
                    header('Location: dashboard.php');
                    exit;
                }
            }
        }
    }
}

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk — SignDoc</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div class="auth-wrapper">

  <!-- Kiri: branding -->
  <div class="auth-left">
    <div class="auth-logo">
      <div class="auth-logo-icon">
        <svg viewBox="0 0 24 24"><path d="M9 12l2 2 4-4"/><path d="M20 12V8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h6"/><path d="M16 19h6m-3-3v6"/></svg>
      </div>
      <div>
        <div class="auth-logo-text">SignDoc</div>
        <div class="auth-logo-sub">v1.0 · RSA-2048 + SHA-256</div>
      </div>
    </div>

    <div class="auth-hero">
      <div class="auth-hero-title">Tanda tangan digital yang bisa dipercaya</div>
      <div class="auth-hero-desc">
        Tandatangani dan verifikasi dokumen dengan bukti matematis berbasis kriptografi asimetris.
        Bukan sekadar gambar — ini adalah jaminan integritas nyata.
      </div>
      <ul class="auth-features">
        <li>
          <div class="feat-icon"><svg viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg></div>
          <div class="feat-text"><strong>RSA-2048 Key Pair</strong>Digenerate otomatis saat daftar, kunci privat terenkripsi AES-256</div>
        </li>
        <li>
          <div class="feat-icon"><svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></div>
          <div class="feat-text"><strong>SHA-256 Integrity</strong>Hash dokumen dihitung dari isi file, bukan nama — tidak bisa dimanipulasi</div>
        </li>
        <li>
          <div class="feat-icon"><svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
          <div class="feat-text"><strong>Verifikasi Instan</strong>Siapapun bisa memverifikasi keaslian tanpa perlu kunci privat</div>
        </li>
      </ul>
    </div>

    <div class="auth-footer">© 2025 SignDoc · Kriptografi Modern</div>
  </div>

  <!-- Kanan: form -->
  <div class="auth-right">
    <div class="auth-box">

      <!-- tab switch -->
      <div class="auth-tabs">
        <a href="login.php?mode=login" class="auth-tab <?= $mode !== 'register' ? 'active' : '' ?>">Masuk</a>
        <a href="login.php?mode=register" class="auth-tab <?= $mode === 'register' ? 'active' : '' ?>">Daftar</a>
      </div>

      <!-- flash -->
      <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
          <svg viewBox="0 0 24 24"><?= $flash['type'] === 'success' ? '<polyline points="20 6 9 17 4 12"/>' : '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>' ?></svg>
          <?= htmlspecialchars($flash['message']) ?>
        </div>
      <?php endif ?>

      <!-- error -->
      <?php if ($errors): ?>
        <div class="alert alert-danger">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
          <div><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
        </div>
      <?php endif ?>

      <?php if ($mode === 'register'): ?>
      <!-- ── REGISTER FORM ── -->
      <div class="auth-heading">Buat akun baru</div>
      <div class="auth-sub">RSA-2048 key pair akan digenerate otomatis</div>

      <form method="POST" action="login.php">
        <?= csrfField() ?>
        <input type="hidden" name="mode" value="register">

        <div class="form-group">
          <label class="form-label" for="nama">Nama lengkap</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
            <input type="text" id="nama" name="nama" class="form-input has-icon"
              placeholder="Ahmad Rifai" value="<?= htmlspecialchars($_POST['nama'] ?? '') ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="email">Email</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></span>
            <input type="email" id="email" name="email" class="form-input has-icon"
              placeholder="nama@email.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password kunci privat</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
            <input type="password" id="password" name="password" class="form-input has-icon"
              placeholder="Min. 8 karakter" oninput="updateStrength('password','strength-fill')" required>
            <button type="button" class="toggle-pass" id="toggle-pass1" onclick="togglePass('password','toggle-pass1')">
              <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
          <div class="strength-bar"><div class="strength-fill" id="strength-fill"></div></div>
          <div class="form-hint">Password ini mengenkripsi kunci privat RSA kamu — <strong>jangan sampai lupa</strong></div>
        </div>

        <div class="form-group">
          <label class="form-label" for="confirm">Konfirmasi password</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
            <input type="password" id="confirm" name="confirm" class="form-input has-icon"
              placeholder="Ulangi password" required>
            <button type="button" class="toggle-pass" id="toggle-pass2" onclick="togglePass('confirm','toggle-pass2')">
              <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <div style="display:flex;align-items:center;gap:8px;margin-bottom:20px">
          <span class="crypto-badge">
            <svg viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
            RSA-2048
          </span>
          <span class="crypto-badge">
            <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            SHA-256
          </span>
          <span class="crypto-badge">
            <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            AES-256
          </span>
        </div>

        <button type="submit" class="btn btn-primary">
          <svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
          Buat Akun & Generate Key Pair
        </button>
      </form>

      <?php else: ?>
      <!-- ── LOGIN FORM ── -->
      <div class="auth-heading">Selamat datang kembali</div>
      <div class="auth-sub">Masuk untuk mengakses dokumen kamu</div>

      <form method="POST" action="login.php">
        <?= csrfField() ?>
        <input type="hidden" name="mode" value="login">

        <div class="form-group">
          <label class="form-label" for="email">Email</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></span>
            <input type="email" id="email" name="email" class="form-input has-icon"
              placeholder="nama@email.com" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
              autofocus required>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label" for="password">Password</label>
          <div class="input-wrap">
            <span class="input-icon"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></span>
            <input type="password" id="password" name="password" class="form-input has-icon"
              placeholder="Password kamu" required>
            <button type="button" class="toggle-pass" id="toggle-pass1" onclick="togglePass('password','toggle-pass1')">
              <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary" style="margin-top:8px">
          <svg viewBox="0 0 24 24"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>
          Masuk
        </button>
      </form>

      <div class="divider-text">atau</div>
      <a href="login.php?mode=register" class="btn btn-ghost">Belum punya akun? Daftar sekarang</a>

      <?php endif ?>
    </div>
  </div>

</div>

<script src="assets/js/app.js"></script>
</body>
</html>
