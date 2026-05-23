<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';

requireLogin();

$user = currentUser();
$db   = getDB();

/* Tandai semua notif sebagai dibaca saat halaman dibuka */
$db->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ?')
   ->execute([$user['id']]);

/* Ambil semua notif */
$stmt = $db->prepare('
    SELECT * FROM notifications
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 50
');
$stmt->execute([$user['id']]);
$notifs = $stmt->fetchAll();

/* Hapus notif */
if (isset($_GET['delete_all']) && verifyCsrf($_GET['csrf'] ?? '')) {
    $db->prepare('DELETE FROM notifications WHERE user_id = ?')->execute([$user['id']]);
    setFlash('success', 'Semua notifikasi dihapus.');
    header('Location: notifications.php');
    exit;
}

$icons = [
    'invite' => '<svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:#1a56db;fill:none;stroke-width:2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>',
    'signed' => '<svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:var(--success);fill:none;stroke-width:2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>',
    'modified' => '<svg viewBox="0 0 24 24" style="width:18px;height:18px;stroke:var(--danger);fill:none;stroke-width:2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
];
$bgColors = [
    'invite'   => '#e8f0fe',
    'signed'   => 'var(--success-bg)',
    'modified' => 'var(--danger-bg)',
];

require_once 'includes/layout.php';
pageHead('Notifikasi');
?>

<div class="app">
<?php sidebarNav('notifications') ?>
<div class="main">
<?php pageTopbar('Notifikasi', 'Aktivitas terkini dokumen kamu') ?>
<div class="content">
<?= renderFlash() ?>

<div class="card">
  <div class="card-header">
    <div class="card-title">
      <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
      Semua Notifikasi
    </div>
    <?php if (!empty($notifs)): ?>
    <a href="notifications.php?delete_all=1&csrf=<?= csrfToken() ?>"
       class="btn-sm btn-sm-danger"
       onclick="return confirm('Hapus semua notifikasi?')">Hapus Semua</a>
    <?php endif ?>
  </div>

  <?php if (empty($notifs)): ?>
  <div class="empty">
    <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
    <div class="empty-title">Belum ada notifikasi</div>
    <div class="empty-sub">Aktivitas dokumen akan muncul di sini</div>
  </div>
  <?php else: ?>
  <div class="card-body-flush">
    <ul class="doc-list">
      <?php foreach ($notifs as $n): ?>
      <li class="doc-item">
        <div class="doc-icon" style="background:<?= $bgColors[$n['type']] ?? 'var(--surface)' ?>">
          <?= $icons[$n['type']] ?? '' ?>
        </div>
        <div class="doc-info">
          <div class="doc-name" style="font-weight:400"><?= htmlspecialchars($n['message']) ?></div>
          <div class="doc-meta"><?= date('d M Y H:i', strtotime($n['created_at'])) ?></div>
        </div>
        <?php if ($n['link']): ?>
        <a href="<?= htmlspecialchars($n['link']) ?>" class="btn-sm btn-sm-ghost">Lihat →</a>
        <?php endif ?>
      </li>
      <?php endforeach ?>
    </ul>
  </div>
  <?php endif ?>
</div>

</div>
</div>
</div>

<?php pageFooter() ?>
