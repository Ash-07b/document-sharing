<?php
// nav.php — included by every authenticated page
// Requires: $current_page variable set before including
if (session_status() === PHP_SESSION_NONE) session_start();
$nav_name  = $_SESSION['user_name']  ?? 'User';
$nav_email = $_SESSION['user_email'] ?? '';
$cp = $current_page ?? '';
?>
<aside class="sidebar">
    <div class="sidebar-logo">Doc<span>Share</span></div>
    <ul class="sidebar-nav">
        <li><a href="dashboard.php"   class="<?= $cp==='dashboard'   ? 'active':'' ?>"><span class="icon">🏠</span> Dashboard</a></li>
        <li><a href="upload.php"      class="<?= $cp==='upload'      ? 'active':'' ?>"><span class="icon">⬆️</span> Upload File</a></li>
        <li><a href="share.php"       class="<?= $cp==='share'       ? 'active':'' ?>"><span class="icon">🔗</span> Share Files</a></li>
        <li><a href="permissions.php" class="<?= $cp==='permissions' ? 'active':'' ?>"><span class="icon">🔐</span> Permissions</a></li>
        <li><a href="download.php"    class="<?= $cp==='download'    ? 'active':'' ?>"><span class="icon">⬇️</span> Downloads</a></li>
        <?php if (($_SESSION['user_role'] ?? '') === 'admin'): ?>
        <li><a href="admin.php" class="<?= $cp==='admin' ? 'active':'' ?>"><span class="icon">👑</span> Admin</a></li>
        <?php endif; ?>
        <li><a href="profile.php"     class="<?= $cp==='profile'     ? 'active':'' ?>"><span class="icon">👤</span> Profile</a></li>
    </ul>
    <div class="sidebar-user">
        <strong><?= htmlspecialchars($nav_name) ?></strong>
        <?= htmlspecialchars($nav_email) ?>
        <br><a href="logout.php" style="color:var(--accent);font-size:.8rem;margin-top:.4rem;display:inline-block;">↩ Logout</a>
    </div>
</aside>
