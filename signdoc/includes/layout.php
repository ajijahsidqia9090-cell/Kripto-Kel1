<?php
/* includes/layout.php — shared header & sidebar */

function pageHead(string $title = 'SignDoc'): void { ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($title) ?> — SignDoc</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php }

function sidebarNav(string $active = ''): void {
    $user = currentUser();
    $initials = '';
    if ($user) {
        $parts    = explode(' ', trim($user['nama']));
        $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
    }

    /* hitung notif belum dibaca */
    $unread = 0;
    try {
        $db   = getDB();
        $stmt = $db->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$user['id']]);
        $unread = (int)$stmt->fetchColumn();
    } catch (Exception $e) {}

    /* hitung dokumen dibagikan yang belum ditandatangani */
    $pendingShared = 0;
    try {
        $db   = getDB();
        $stmt = $db->prepare('
            SELECT COUNT(*) FROM document_signers ds
            WHERE ds.user_id = ?
            AND NOT EXISTS (
                SELECT 1 FROM signatures s
                WHERE s.document_id = ds.document_id AND s.user_id = ds.user_id
            )
        ');
        $stmt->execute([$user['id']]);
        $pendingShared = (int)$stmt->fetchColumn();
    } catch (Exception $e) {}

    $nav = [
        'dashboard' => ['href'=>'dashboard.php','label'=>'Dashboard',        'icon'=>'<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>'],
        'sign'      => ['href'=>'sign.php',     'label'=>'Tanda Tangani',    'icon'=>'<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>'],
        'shared'    => ['href'=>'shared.php',   'label'=>'Dibagikan ke Saya','icon'=>'<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>','badge'=>$pendingShared],
        'verify'    => ['href'=>'verify.php',   'label'=>'Verifikasi',       'icon'=>'<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>'],
        'history'   => ['href'=>'history.php',  'label'=>'Riwayat',          'icon'=>'<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>'],
        'share'     => ['href'=>'history.php',  'label'=>'',                 'icon'=>'', 'hidden'=>true], /* alias aktif untuk share.php */
        'keys'      => ['href'=>'keys.php',     'label'=>'Kunci Saya',       'icon'=>'<path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/>'],
    ];
?>
<aside class="sidebar">
  <div class="sidebar-logo">
    <div class="logo-mark">
      <div class="logo-icon">
        <svg viewBox="0 0 24 24"><path d="M9 12l2 2 4-4"/><path d="M20 12V8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h6"/><path d="M16 19h6m-3-3v6"/></svg>
      </div>
      <div>
        <div class="logo-text">SignDoc</div>
        <div class="logo-sub">Digital Signature</div>
      </div>
    </div>
  </div>

  <nav class="nav">
    <div class="nav-label">Menu</div>
    <?php foreach ($nav as $key => $item): ?>
    <?php if (!empty($item['hidden'])) continue; ?>
    <a href="<?= $item['href'] ?>" class="nav-item <?= $active === $key ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24"><?= $item['icon'] ?></svg>
      <?= $item['label'] ?>
      <?php if (!empty($item['badge']) && $item['badge'] > 0): ?>
        <span class="nav-badge"><?= $item['badge'] ?></span>
      <?php endif ?>
    </a>
    <?php endforeach ?>

    <div class="nav-label" style="margin-top:10px">Notifikasi</div>
    <a href="notifications.php" class="nav-item <?= $active === 'notifications' ? 'active' : '' ?>">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Notifikasi
      <?php if ($unread > 0): ?>
        <span class="nav-badge"><?= $unread ?></span>
      <?php endif ?>
    </a>
  </nav>

  <div class="sidebar-user">
    <div class="user-card">
      <div class="user-avatar"><?= htmlspecialchars($initials) ?></div>
      <div style="min-width:0">
        <div class="user-name"><?= htmlspecialchars($user['nama'] ?? '') ?></div>
        <div class="user-email"><?= htmlspecialchars($user['email'] ?? '') ?></div>
      </div>
    </div>
    <a href="logout.php" class="logout-btn">
      <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
      Keluar
    </a>
  </div>
</aside>
<?php }

function pageTopbar(string $title, string $sub = ''): void { ?>
<div class="topbar">
  <div>
    <div class="page-title"><?= htmlspecialchars($title) ?></div>
    <?php if ($sub): ?><div class="page-sub"><?= htmlspecialchars($sub) ?></div><?php endif ?>
  </div>
  <div class="topbar-actions">
    <a href="verify.php" class="topbar-btn topbar-btn-ghost">
      <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      Verifikasi
    </a>
    <a href="sign.php" class="topbar-btn topbar-btn-primary">
      <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
      Tanda Tangani
    </a>
  </div>
</div>
<?php }

function pageFooter(): void { ?>
<script src="assets/js/app.js"></script>
</body>
</html>
<?php }
