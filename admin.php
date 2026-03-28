<?php
session_start();
require_once 'db.php';
requireAdmin();

$current_page = 'admin';

// Safe stats using fetch_row()
$total_users_result = $conn->query("SELECT COUNT(*) FROM users");
$total_users = $total_users_result ? $total_users_result->fetch_row()[0] : 0;

$total_files_result = $conn->query("SELECT COUNT(*) FROM files");
$total_files = $total_files_result ? $total_files_result->fetch_row()[0] : 0;

$total_admins_result = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
$total_admins = $total_admins_result ? $total_admins_result->fetch_row()[0] : 0;

// Users query
$users_result = $conn->query("SELECT id, name, email, role, created_at FROM users ORDER BY id DESC");

// Files query
$files_result = $conn->query("SELECT f.id, f.file_name, f.file_size, f.uploaded_at, COALESCE(u.name, 'Deleted') as owner_name FROM files f LEFT JOIN users u ON u.id = f.user_id ORDER BY f.uploaded_at DESC LIMIT 50");

// Role update
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'], $_POST['new_role'])) {
    $uid = (int)$_POST['user_id'];
    $new_role = $_POST['new_role'] === 'admin' ? 'admin' : 'user';
    
    $stmt = $conn->prepare("UPDATE users SET role = ? WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param('si', $new_role, $uid);
        if ($stmt->execute()) {
            $message = 'Role updated for user #' . $uid . '.';
        }
        $stmt->close();
    }
    
    // Refresh stats
    $total_users_result = $conn->query("SELECT COUNT(*) FROM users");
    $total_users = $total_users_result ? $total_users_result->fetch_row()[0] : 0;
    $total_admins_result = $conn->query("SELECT COUNT(*) FROM users WHERE role = 'admin'");
    $total_admins = $total_admins_result ? $total_admins_result->fetch_row()[0] : 0;
    $users_result = $conn->query("SELECT id, name, email, role, created_at FROM users ORDER BY id DESC");
}

// Success/Error
$is_success = !empty($message);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'nav.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>Admin Dashboard</h1>
                <p>Users: <?= $total_users ?> | Admins: <?= $total_admins ?> | Files: <?= $total_files ?></p>
            </div>
        </div>

        <?php if ($is_success): ?>
            <div class="alert alert-success">✅ <?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card"><div class="stat-num"><?= $total_users ?></div><div class="stat-label">Users</div></div>
            <div class="stat-card"><div class="stat-num"><?= $total_admins ?></div><div class="stat-label">Admins</div></div>
            <div class="stat-card"><div class="stat-num"><?= $total_files ?></div><div class="stat-label">Files</div></div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;margin-top:1.5rem;">

            <!-- Users -->
            <div class="card">
                <div class="card-title">👥 Manage Users</div>
                <?php if ($users_result && $users_result->num_rows > 0): ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Joined</th><th>Action</th></tr>
                            </thead>
                            <tbody>
                                <?php $users_result->data_seek(0); while ($u = $users_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $u['id'] ?></td>
                                    <td><?= htmlspecialchars($u['name']) ?></td>
                                    <td class="text-sm"><?= htmlspecialchars($u['email']) ?></td>
                                    <td><span class="badge badge-<?= $u['role'] === 'admin' ? 'purple' : 'gray' ?>"><?= ucfirst($u['role']) ?></span></td>
                                    <td class="text-sm"><?= date('M j', strtotime($u['created_at'])) ?></td>
                                    <td>
                                        <form method="POST" style="display:flex;gap:.25rem;">
                                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                            <select name="new_role" style="padding:.2rem;border:1px solid #ddd;border-radius:3px;font-size:.85em;">
                                                <option value="user" <?= $u['role'] === 'user' ? 'selected' : '' ?>>User</option>
                                                <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                            </select>
                                            <button type="submit" class="btn btn-primary" style="padding:.25rem .5rem;font-size:.85em;">Save</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state" style="padding:2rem;text-align:center;">
                        <span style="font-size:3rem;">👥</span>
                        <p>No users (but count shows <?= $total_users ?>). <a href="register.php">Register test user</a>.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Files -->
            <div class="card">
                <div class="card-title">📁 All Files</div>
                <?php if ($files_result && $files_result->num_rows > 0): ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr><th>File</th><th>Owner</th><th>Size</th><th>Date</th></tr>
                            </thead>
                            <tbody>
                                <?php $files_result->data_seek(0); while ($f = $files_result->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($f['file_name']) ?></td>
                                    <td><?= htmlspecialchars($f['owner_name']) ?></td>
                                    <td class="text-sm"><?= $f['file_size'] ? number_format($f['file_size']) . ' B' : 'N/A' ?></td>
                                    <td class="text-sm"><?= date('M j', strtotime($f['uploaded_at'])) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <p>No files uploaded.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </main>
</div>
</body>
</html>
