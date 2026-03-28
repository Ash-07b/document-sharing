<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id = $_SESSION['user_id'];
$error   = '';
$success = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_name = trim($_POST['name']     ?? '');
    $new_email = trim($_POST['email']   ?? '');
    $cur_pass  = trim($_POST['cur_pass'] ?? '');
    $new_pass  = trim($_POST['new_pass'] ?? '');
    $confirm   = trim($_POST['confirm']  ?? '');

    if (!$new_name || !$new_email) {
        $error = 'Name and email are required.';
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } else {
        // Check email uniqueness (excluding self)
        $dup = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        if ($dup) {
            $dup->bind_param('si', $new_email, $user_id);
            $dup->execute();
            $dup->store_result();

            if ($dup->num_rows > 0) {
                $error = 'That email is already in use.';
            } else {
                if ($cur_pass || $new_pass) {
                    // Also updating password
                    if (!$cur_pass || !$new_pass || !$confirm) {
                        $error = 'Please fill in all password fields.';
                    } elseif ($new_pass !== $confirm) {
                        $error = 'New passwords do not match.';
                    } elseif (strlen($new_pass) < 6) {
                        $error = 'New password must be at least 6 characters.';
                    } else {
                        $cur = $conn->prepare("SELECT password FROM users WHERE id = ?");
                        if ($cur) {
                            $cur->bind_param('i', $user_id);
                            $cur->execute();
                            $hash = $cur->get_result()->fetch_assoc()['password'];
                            $cur->close();

                            if (!password_verify($cur_pass, $hash)) {
                                $error = 'Current password is incorrect.';
                            } else {
                                $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
                                $upd = $conn->prepare("UPDATE users SET name=?, email=?, password=? WHERE id=?");
                                if ($upd) {
                                    $upd->bind_param('sssi', $new_name, $new_email, $new_hash, $user_id);
                                    $upd->execute(); $upd->close();
                                    $_SESSION['user_name']  = $new_name;
                                    $_SESSION['user_email'] = $new_email;
                                    $success = 'Profile and password updated.';
                                }
                            }
                        }
                    }
                } else {
                    $upd = $conn->prepare("UPDATE users SET name=?, email=? WHERE id=?");
                    if ($upd) {
                        $upd->bind_param('ssi', $new_name, $new_email, $user_id);
                        $upd->execute(); $upd->close();
                        $_SESSION['user_name']  = $new_name;
                        $_SESSION['user_email'] = $new_email;
                        $success = 'Profile updated successfully.';
                    }
                }
            }
            $dup->close();
        }
    }
}

// Reload user data
$user_stmt = $conn->prepare("SELECT id, name, email, created_at FROM users WHERE id = ?");
if ($user_stmt) {
    $user_stmt->bind_param('i', $user_id);
    $user_stmt->execute();
    $user = $user_stmt->get_result()->fetch_assoc();
    $user_stmt->close();
} else {
    $user = ['name' => $_SESSION['user_name'] ?? 'User', 'email' => $_SESSION['user_email'] ?? '', 'created_at' => date('Y-m-d')];
}

// Stats
$stmt = $conn->prepare("SELECT COUNT(*) FROM files WHERE user_id = ?");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $file_count = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
} else {
    $file_count = 0;
}
$stmt = $conn->prepare("SELECT COALESCE(SUM(file_size),0) FROM files WHERE user_id = ?");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $total_size = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
} else {
    $total_size = 0;
}
$stmt = $conn->prepare("SELECT COUNT(DISTINCT file_id) FROM shares WHERE shared_by = ?");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $shared_out = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
} else {
    $shared_out = 0;
}
$stmt = $conn->prepare("SELECT COUNT(*) FROM shares WHERE shared_with = ?");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $shared_in = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
} else {
    $shared_in = 0;
}

// My uploaded files
$stmt = $conn->prepare("
    SELECT f.*, 
           (SELECT COUNT(*) FROM shares s WHERE s.file_id = f.id) AS share_count
    FROM files f WHERE f.user_id = ? ORDER BY f.uploaded_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $my_files = $stmt->get_result();
    $stmt->close();
} else {
    $my_files = false;
}

// Files shared with me
$stmt = $conn->prepare("
    SELECT f.file_name, f.file_size, s.permission, u.name AS owner, s.shared_at
    FROM shares s
    JOIN files f ON f.id = s.file_id
    JOIN users u ON u.id = s.shared_by
    WHERE s.shared_with = ?
    ORDER BY s.shared_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $shared_with_me = $stmt->get_result();
    $stmt->close();
} else {
    $shared_with_me = false;
}

$current_page = 'profile';

function fmtSize(int $bytes): string {
    if ($bytes < 1024)    return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes/1024, 1) . ' KB';
    return round($bytes/1048576, 1) . ' MB';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'nav.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <div><h1>Profile</h1><p>Your account information and activity</p></div>
        </div>

        <?php if ($error):   ?><div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success">✅ <?= $success ?></div><?php endif; ?>

        <div style="display:grid;grid-template-columns:340px 1fr;gap:1.5rem;align-items:start;">

            <!-- Left: Edit form -->
            <div>
                <!-- Avatar + stats -->
                <div class="card" style="text-align:center;margin-bottom:1.5rem;">
                    <div style="width:72px;height:72px;background:var(--text);border-radius:50%;margin:0 auto 1rem;display:flex;align-items:center;justify-content:center;font-family:var(--font-head);font-size:1.8rem;color:var(--accent);">
                        <?= strtoupper(mb_substr($user['name'], 0, 1)) ?>
                    </div>
                    <div style="font-family:var(--font-head);font-size:1.3rem;"><?= htmlspecialchars($user['name']) ?></div>
                    <div class="text-muted text-sm"><?= htmlspecialchars($user['email']) ?></div>
                    <div class="text-muted text-sm mt-1">Member since <?= date('F Y', strtotime($user['created_at'])) ?></div>

                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.8rem;margin-top:1.2rem;text-align:center;">
                        <div>
                            <div style="font-family:var(--font-head);font-size:1.6rem;"><?= $file_count ?></div>
                            <div class="text-muted text-sm">Files</div>
                        </div>
                        <div>
                            <div style="font-family:var(--font-head);font-size:1.6rem;"><?= fmtSize($total_size) ?></div>
                            <div class="text-muted text-sm">Used</div>
                        </div>
                        <div>
                            <div style="font-family:var(--font-head);font-size:1.6rem;"><?= $shared_out ?></div>
                            <div class="text-muted text-sm">Shared out</div>
                        </div>
                        <div>
                            <div style="font-family:var(--font-head);font-size:1.6rem;"><?= $shared_in ?></div>
                            <div class="text-muted text-sm">Shared in</div>
                        </div>
                    </div>
                </div>

                <!-- Edit form -->
                <div class="card">
                    <div class="card-title">✏️ Edit Profile</div>
                    <form method="POST" action="">
                        <div class="form-group">
                            <label>Full Name</label>
                            <input type="text" name="name" value="<?= htmlspecialchars($user['name']) ?>" required>
                        </div>
                        <div class="form-group">
                            <label>Email</label>
                            <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required>
                        </div>
                        <hr class="divider">
                        <p class="text-muted text-sm" style="margin-bottom:.8rem;">Leave password fields blank to keep current password.</p>
                        <div class="form-group">
                            <label>Current Password</label>
                            <input type="password" name="cur_pass" placeholder="••••••••">
                        </div>
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="new_pass" placeholder="••••••••">
                        </div>
                        <div class="form-group">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm" placeholder="••••••••">
                        </div>
                        <button type="submit" class="btn btn-primary btn-block">Save Changes</button>
                    </form>
                </div>
            </div>

            <!-- Right: File activity -->
            <div>
                <div class="card" style="margin-bottom:1.5rem;">
                    <div class="card-title">📁 My Uploaded Files</div>
                    <?php if ($my_files && $my_files->num_rows > 0): ?>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>File</th><th>Size</th><th>Shares</th><th>Date</th></tr></thead>
                            <tbody>
                            <?php while ($f = $my_files->fetch_assoc()): ?>
                                <tr>
                                    <td>
                                        <div class="flex gap-1">
                                            <span class="file-icon">📄</span>
                                            <?= htmlspecialchars($f['file_name']) ?>
                                        </div>
                                    </td>
                                    <td class="text-sm"><?= fmtSize((int)$f['file_size']) ?></td>
                                    <td>
                                        <span class="badge badge-gray"><?= $f['share_count'] ?> share<?= $f['share_count'] != 1 ? 's':'' ?></span>
                                    </td>
                                    <td class="text-muted text-sm"><?= date('M j, Y', strtotime($f['uploaded_at'])) ?></td>
                                </tr>
                            <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                        <div class="empty-state"><span class="empty-icon">📭</span><p>No files uploaded yet.</p></div>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <div class="card-title">🔗 Files Shared with Me</div>
                    <?php if ($shared_with_me && $shared_with_me->num_rows > 0): ?>
                    <div class="table-wrap">
                        <table>
                            <thead><tr><th>File</th><th>From</th><th>Access</th><th>Size</th></tr></thead>
                            <tbody>
                            <?php while ($f = $shared_with_me->fetch_assoc()): ?>
                                <tr>
                                    <td><?= htmlspecialchars($f['file_name']) ?></td>
                                    <td class="text-sm"><?= htmlspecialchars($f['owner']) ?></td>
                                    <td>
                                        <span class="badge <?= $f['permission']==='download' ? 'badge-green' : 'badge-amber' ?>">
                                            <?= $f['permission'] ?>
                                        </span>
                                    </td>
                                    <td class="text-sm"><?= fmtSize((int)$f['file_size']) ?></td>
                                </tr>
                            <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                        <div class="empty-state"><span class="empty-icon">📬</span><p>Nothing shared with you yet.</p></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>

