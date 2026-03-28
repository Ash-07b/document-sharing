<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id = $_SESSION['user_id'];
$error   = '';
$success = '';

// Handle permission update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $share_id  = (int)($_POST['share_id']  ?? 0);
    $new_perm  = $_POST['permission'] ?? '';

    if ($share_id && in_array($new_perm, ['view','download'])) {
        // Make sure the share belongs to a file owned by this user
        $stmt = $conn->prepare("
            UPDATE shares s
            JOIN files f ON f.id = s.file_id
            SET s.permission = ?
            WHERE s.id = ? AND f.user_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param('sii', $new_perm, $share_id, $user_id);
            if ($stmt->execute() && $stmt->affected_rows > 0) {
                $success = 'Permission updated.';
            } else {
                $error = 'Could not update permission.';
            }
            $stmt->close();
        } else {
            $error = 'Could not update permission.';
        }
    } else {
        $error = 'Invalid data.';
    }
}

// Load all shares for files I own, grouped by file
$stmt = $conn->prepare("
    SELECT s.id         AS share_id,
           s.permission,
           s.shared_at,
           f.id         AS file_id,
           f.file_name,
           u.id         AS recipient_id,
           u.name       AS recipient_name,
           u.email      AS recipient_email
    FROM shares s
    JOIN files f ON f.id = s.file_id
    JOIN users u ON u.id = s.shared_with
    WHERE f.user_id = ?
    ORDER BY f.file_name, u.name
");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $shares = $stmt->get_result();
    $stmt->close();
} else {
    $shares = false;
}

// Group by file
$grouped = [];
if ($shares) {
    while ($row = $shares->fetch_assoc()) {
        $grouped[$row['file_id']]['file_name'] = $row['file_name'];
        $grouped[$row['file_id']]['shares'][]  = $row;
    }
}

$current_page = 'permissions';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Permissions — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'nav.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <div><h1>Permissions</h1><p>Manage who can view or download your files</p></div>
        </div>

        <?php if ($error):   ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>

        <?php if (empty($grouped)): ?>
            <div class="card">
                <div class="empty-state">
                    <span class="empty-icon">🔐</span>
                    <p>You haven't shared any files yet. <a href="share.php">Share a file</a> to manage permissions.</p>
                </div>
            </div>
        <?php else: ?>

        <?php foreach ($grouped as $file_id => $data): ?>
        <div class="card" style="margin-bottom:1.5rem;">
            <div class="card-title">
                <span class="file-icon" style="vertical-align:middle;margin-right:.5rem;">📄</span>
                <?= htmlspecialchars($data['file_name']) ?>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Recipient</th>
                            <th>Current Permission</th>
                            <th>Shared On</th>
                            <th>Change Permission</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($data['shares'] as $s): ?>
                        <tr>
                            <td>
                                <div><?= htmlspecialchars($s['recipient_name']) ?></div>
                                <div class="text-muted text-sm"><?= htmlspecialchars($s['recipient_email']) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $s['permission']==='download' ? 'badge-green' : 'badge-amber' ?>">
                                    <?= $s['permission'] === 'download' ? '⬇️ Download' : '👁️ View only' ?>
                                </span>
                            </td>
                            <td class="text-muted text-sm"><?= date('M j, Y', strtotime($s['shared_at'])) ?></td>
                            <td>
                                <form method="POST" action="" class="flex gap-1">
                                    <input type="hidden" name="share_id" value="<?= $s['share_id'] ?>">
                                    <select name="permission" style="width:auto;padding:.35rem .6rem;font-size:.82rem;">
                                        <option value="view"     <?= $s['permission']==='view'     ? 'selected':'' ?>>👁️ View only</option>
                                        <option value="download" <?= $s['permission']==='download' ? 'selected':'' ?>>⬇️ Download</option>
                                    </select>
                                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                                    <a href="permissions.php?revoke=<?= $s['share_id'] ?>"
                                       class="btn btn-danger btn-sm"
                                       onclick="return confirm('Revoke access for <?= htmlspecialchars($s['recipient_name']) ?>?')">✕ Revoke</a>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
    </main>
</div>
<?php
if (isset($_GET['revoke'])) {
    $rid = (int)$_GET['revoke'];
    $stmt = $conn->prepare("
        DELETE s FROM shares s
        JOIN files f ON f.id = s.file_id
        WHERE s.id = ? AND f.user_id = ?
    ");
    if ($stmt) {
        $stmt->bind_param('ii', $rid, $user_id);
        $stmt->execute(); $stmt->close();
    }
    header('Location: permissions.php?revoked=1'); exit;
}
?>
</body>
</html>
