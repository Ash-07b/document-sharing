<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id = $_SESSION['user_id'];
$error   = '';
$success = '';

// Pre-select file if passed via query string
$preselect_file = (int)($_GET['file_id'] ?? 0);

// Handle share form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $file_id    = (int)($_POST['file_id']    ?? 0);
    $share_with = trim($_POST['share_with']  ?? '');  // email or user id
    $permission = $_POST['permission']       ?? 'view';

    if (!$file_id || !$share_with) {
        $error = 'Please select a file and enter a recipient.';
    } elseif (!in_array($permission, ['view','download'])) {
        $error = 'Invalid permission.';
    } else {
        // Verify the file belongs to the sharer
        $chk = $conn->prepare("SELECT id FROM files WHERE id = ? AND user_id = ?");
        if ($chk) {
            $chk->bind_param('ii', $file_id, $user_id);
            $chk->execute();
            if (!$chk->get_result()->fetch_assoc()) {
                $error = 'File not found or you do not own it.';
            } else {
                // Find recipient by email or numeric id
                if (filter_var($share_with, FILTER_VALIDATE_EMAIL)) {
                    $rs = $conn->prepare("SELECT id, name FROM users WHERE email = ?");
                    if ($rs) {
                        $rs->bind_param('s', $share_with);
                        $rs->execute();
                        $recipient = $rs->get_result()->fetch_assoc();
                        $rs->close();
                    }
                } else {
                    $tid = (int)$share_with;
                    $rs  = $conn->prepare("SELECT id, name FROM users WHERE id = ?");
                    if ($rs) {
                        $rs->bind_param('i', $tid);
                        $rs->execute();
                        $recipient = $rs->get_result()->fetch_assoc();
                        $rs->close();
                    }
                }

                if (!$recipient) {
                    $error = 'User not found.';
                } elseif ($recipient['id'] == $user_id) {
                    $error = 'You cannot share a file with yourself.';
                } else {
                    // Check for existing share
                    $ex = $conn->prepare("SELECT id FROM shares WHERE file_id = ? AND shared_with = ?");
                    if ($ex) {
                        $ex->bind_param('ii', $file_id, $recipient['id']);
                        $ex->execute();
                        $existing = $ex->get_result()->fetch_assoc();
                        $ex->close();

                        if ($existing) {
                            // Update permission
                            $up = $conn->prepare("UPDATE shares SET permission = ? WHERE file_id = ? AND shared_with = ?");
                            if ($up) {
                                $up->bind_param('sii', $permission, $file_id, $recipient['id']);
                                $up->execute(); $up->close();
                                $success = 'Share updated for <strong>' . htmlspecialchars($recipient['name']) . '</strong>.';
                            }
                        } else {
                            $ins = $conn->prepare("INSERT INTO shares (file_id, shared_by, shared_with, permission) VALUES (?,?,?,?)");
                            if ($ins) {
                                $ins->bind_param('iiis', $file_id, $user_id, $recipient['id'], $permission);
                                $ins->execute(); $ins->close();
                                $success = 'File shared with <strong>' . htmlspecialchars($recipient['name']) . '</strong> (' . $permission . ').';
                            }
                        }
                    }
                }
            }
            $chk->close();
        }
    }
}

// My files
$stmt = $conn->prepare("SELECT id, file_name FROM files WHERE user_id = ? ORDER BY uploaded_at DESC");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $my_files = $stmt->get_result();
    $stmt->close();
} else {
    $my_files = false;
}

// My shares
$stmt = $conn->prepare("
    SELECT s.id, s.permission, s.shared_at,
           f.file_name, u.name AS shared_with_name, u.email AS shared_with_email
    FROM shares s
    JOIN files f ON f.id = s.file_id
    JOIN users u ON u.id = s.shared_with
    WHERE s.shared_by = ?
    ORDER BY s.shared_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $my_shares = $stmt->get_result();
    $stmt->close();
} else {
    $my_shares = false;
}

$current_page = 'share';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Share Files — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'nav.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <div><h1>Share Files</h1><p>Share your documents with other users</p></div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success">✅ <?= $success ?></div>
        <?php endif; ?>

        <div style="display:grid;grid-template-columns:360px 1fr;gap:1.5rem;align-items:start;flex-wrap:wrap;">

            <!-- Share Form -->
            <div class="card">
                <div class="card-title">🔗 Share a File</div>
                <form method="POST" action="">
                    <div class="form-group">
                        <label>Select File</label>
                        <select name="file_id" required>
                            <option value="">— choose a file —</option>
                            <?php
                            if ($my_files && $my_files->num_rows > 0):
                                $my_files->data_seek(0);
                                while ($f = $my_files->fetch_assoc()):
                            ?>
                                <option value="<?= $f['id'] ?>"
                                    <?= $preselect_file == $f['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($f['file_name']) ?>
                                </option>
                            <?php 
                                endwhile; 
                            endif;
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Recipient <span class="text-muted">(email or user ID)</span></label>
                        <input type="text" name="share_with" placeholder="user@example.com or ID" required>
                    </div>
                    <div class="form-group">
                        <label>Permission</label>
                        <select name="permission">
                            <option value="view">👁️ View only</option>
                            <option value="download">⬇️ Download</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">Share →</button>
                </form>

                <?php if (!$my_files || $my_files->num_rows === 0): ?>
                    <p class="text-muted text-sm mt-2">You don't have any files yet. <a href="upload.php">Upload one first.</a></p>
                <?php endif; ?>
            </div>

            <!-- Active Shares -->
            <div class="card">
                <div class="card-title">📋 My Active Shares</div>
                <?php if ($my_shares && $my_shares->num_rows > 0): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>File</th><th>Shared With</th><th>Permission</th><th>Date</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php 
                        if ($my_shares) {
                            while ($s = $my_shares->fetch_assoc()): 
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($s['file_name']) ?></td>
                                <td>
                                    <div><?= htmlspecialchars($s['shared_with_name']) ?></div>
                                    <div class="text-muted text-sm"><?= htmlspecialchars($s['shared_with_email']) ?></div>
                                </td>
                                <td>
                                    <span class="badge <?= $s['permission']==='download' ? 'badge-green' : 'badge-amber' ?>">
                                        <?= $s['permission'] ?>
                                    </span>
                                </td>
                                <td class="text-muted text-sm"><?= date('M j, Y', strtotime($s['shared_at'])) ?></td>
                                <td>
                                    <a href="share.php?revoke=<?= $s['id'] ?>"
                                       class="btn btn-danger btn-sm"
                                       onclick="return confirm('Revoke this share?')">✕</a>
                                </td>
                            </tr>
                        <?php 
                            endwhile;
                        }
                        ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span class="empty-icon">🔇</span>
                        <p>You haven't shared any files yet.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </main>
</div>
<?php
// Handle revoke
if (isset($_GET['revoke'])) {
    $rid = (int)$_GET['revoke'];
    $d = $conn->prepare("DELETE FROM shares WHERE id = ? AND shared_by = ?");
    if ($d) {
        $d->bind_param('ii', $rid, $user_id);
        $d->execute(); $d->close();
    }
    header('Location: share.php?revoked=1'); exit;
}
?>
</body>
</html>
