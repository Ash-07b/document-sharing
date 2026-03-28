<?php
session_start();
require_once 'db.php';
requireLogin();

if (($_SESSION['user_role'] ?? '') === 'admin') {
    header('Location: admin.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// Stats
$stmt = $conn->prepare("SELECT COUNT(*) FROM files WHERE user_id = ?");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $total_files = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
} else {
    $total_files = 0;
}
$stmt = $conn->prepare("SELECT COUNT(DISTINCT file_id) FROM shares WHERE shared_by = ?");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $total_shared_by_me = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
} else {
    $total_shared_by_me = 0;
}
$stmt = $conn->prepare("SELECT COUNT(*) FROM shares WHERE shared_with = ?");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $total_shared_with_me = $stmt->get_result()->fetch_row()[0];
    $stmt->close();
} else {
    $total_shared_with_me = 0;
}

// Recent uploads
$stmt = $conn->prepare("SELECT * FROM files WHERE user_id = ? ORDER BY uploaded_at DESC LIMIT 5");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $recent = $stmt->get_result();
    $stmt->close();
} else {
    $recent = false;
}

// Recent shares with me
$stmt = $conn->prepare("
    SELECT s.*, f.file_name, u.name AS shared_by_name
    FROM shares s
    JOIN files f ON f.id = s.file_id
    JOIN users u ON u.id = s.shared_by
    WHERE s.shared_with = ?
    ORDER BY s.shared_at DESC
    LIMIT 5
");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $recent_shared = $stmt->get_result();
    $stmt->close();
} else {
    $recent_shared = false;
}

$current_page = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'nav.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <div>
                <h1>Dashboard</h1>
<p>Welcome back, <?= htmlspecialchars($_SESSION['user_name'] ?? 'User') ?>!</p>
            </div>
            <a href="upload.php" class="btn btn-primary">⬆️ Upload File</a>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-num"><?= $total_files ?></div>
                <div class="stat-label">My Files</div>
            </div>
            <div class="stat-card">
                <div class="stat-num"><?= $total_shared_by_me ?></div>
                <div class="stat-label">Shared by Me</div>
            </div>
            <div class="stat-card">
                <div class="stat-num"><?= $total_shared_with_me ?></div>
                <div class="stat-label">Shared with Me</div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;flex-wrap:wrap;">

            <!-- Recent Uploads -->
            <div class="card">
                <div class="card-title">📁 Recent Uploads</div>
                <?php if ($recent && $recent->num_rows > 0): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>File</th><th>Date</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php while ($f = $recent->fetch_assoc()): ?>
                            <tr>
                                <td>
                                    <div class="flex gap-1">
                                        <span class="file-icon">📄</span>
                                        <span><?= htmlspecialchars($f['file_name']) ?></span>
                                    </div>
                                </td>
                                <td class="text-muted text-sm"><?= date('M j, Y', strtotime($f['uploaded_at'])) ?></td>
                                <td>
                                    <a href="share.php?file_id=<?= $f['id'] ?>" class="btn btn-outline btn-sm">Share</a>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span class="empty-icon">📭</span>
                        <p>No files yet. <a href="upload.php">Upload one</a>.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Shared with Me -->
            <div class="card">
                <div class="card-title">🔗 Shared with Me</div>
                <?php if ($recent_shared && $recent_shared->num_rows > 0): ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr><th>File</th><th>From</th><th>Access</th></tr>
                        </thead>
                        <tbody>
                        <?php while ($s = $recent_shared->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($s['file_name']) ?></td>
                                <td class="text-sm"><?= htmlspecialchars($s['shared_by_name']) ?></td>
                                <td>
                                    <span class="badge <?= $s['permission']==='download' ? 'badge-green' : 'badge-amber' ?>">
                                        <?= $s['permission'] ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <div class="empty-state">
                        <span class="empty-icon">📬</span>
                        <p>Nothing shared with you yet.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </main>
</div>
</body>
</html>
