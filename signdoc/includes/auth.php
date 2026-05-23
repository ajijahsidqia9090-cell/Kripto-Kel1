<?php
/* includes/auth.php — session, login, guard */

session_start();

define('UPLOAD_DIR', __DIR__ . '/../uploads/');

/* ─── SESSION HELPERS ─── */

function isLoggedIn(): bool {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function currentUser(): ?array {
    return $_SESSION['user'] ?? null;
}

function loginUser(array $user): void {
    /* Simpan data minimal di session, jangan simpan private key */
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user']    = [
        'id'         => $user['id'],
        'nama'       => $user['nama'],
        'email'      => $user['email'],
        'public_key' => $user['public_key'],
        /* private_key_enc sengaja TIDAK disimpan di session */
    ];
    session_regenerate_id(true);   /* cegah session fixation */
}

function logoutUser(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/* ─── GUARDS ─── */

/** Redirect ke login kalau belum login */
function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

/** Redirect ke dashboard kalau sudah login */
function requireGuest(): void {
    if (isLoggedIn()) {
        header('Location: dashboard.php');
        exit;
    }
}

/* ─── FLASH MESSAGES ─── */

function setFlash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array {
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function renderFlash(): string {
    $flash = getFlash();
    if (!$flash) return '';

    $icon = $flash['type'] === 'success'
        ? '<svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg>'
        : '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';

    $class = 'flash flash-' . htmlspecialchars($flash['type']);
    $msg   = htmlspecialchars($flash['message']);

    return "<div class=\"{$class}\">{$icon} {$msg}</div>";
}

/* ─── CSRF ─── */

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(string $token): bool {
    return isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '">';
}
