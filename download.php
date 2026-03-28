<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id = $_SESSION['user_id'];

// ── Serve a file for download ──────────────────────────────────
if (isset($_GET['get']) && isset($_GET['file_id'])) {
    $file_id = (int)$_GET['file_id'];
    $is_owner = (bool)($_GET['own'] ?? false);

    // Check if owner
    $owner_stmt = $conn->prepare("SELECT * FROM files WHERE id = ? AND user_id = ?");
    if ($owner_stmt) {
        $owner_stmt->bind_param('ii', $file_id, $user_id);
        $owner_stmt->execute();
        $file = $owner_stmt->get_result()->fetch_assoc();
        $owner_stmt->close();
    } else {
        $file = false;
    }

    if (!$file) {
        // Not owner — check share permission
        $share_stmt = $conn->prepare("
            SELECT s.permission, f.file_name, f.file_path, f.file_type
            FROM shares s
            JOIN files f ON f.id = s.file_id
            WHERE s.file_id = ? AND s.shared_with = ?
        ");
        if ($share_stmt) {
            $share_stmt->bind_param('ii', $file_id, $user_id);
            $share_stmt->execute();
            $share = $share_stmt->get_result()->fetch_assoc();
            $share_stmt->close();

            if ($share) {
                if ($share['permission'] !== 'download') {
                    http_response_code(403);
                    die('Access denied: You only have view permission for this file.');
                }
                $file = $share; // use the merged data
            } else {
                http_response_code(403);
                die('Access denied: This file has not been shared with you.');
            }
        } else {
            http_response_code(500);
            die('Database error.');
        }
    }

    $path = __DIR__ . '/' . $file['file_path'];
    if (!file_exists($path)) {
        http_response_code(404);
        die('File not found on disk.');
    }

    $mime = $file['file_type'] ?: mime_content_type($path) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . addslashes($file['file_name']) . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-cache');
    readfile($path);
    exit;
}

// ── Serve a file for in-browser VIEW (no download) ─────────────
if (isset($_GET['view']) && isset($_GET['file_id'])) {
    $file_id = (int)$_GET['file_id'];

    $owner_stmt = $conn->prepare("SELECT * FROM files WHERE id = ? AND user_id = ?");
    if ($owner_stmt) {
        $owner_stmt->bind_param('ii', $file_id, $user_id);
        $owner_stmt->execute();
        $file = $owner_stmt->get_result()->fetch_assoc();
        $owner_stmt->close();
    } else {
        $file = false;
    }

    if (!$file) {
        $share_stmt = $conn->prepare("
            SELECT s.permission, f.file_name, f.file_path, f.file_type
            FROM shares s
            JOIN files f ON f.id = s.file_id
            WHERE s.file_id = ? AND s.shared_with = ?
        ");
        if ($share_stmt) {
            $share_stmt->bind_param('ii', $file_id, $user_id);
            $share_stmt->execute();
            $share = $share_stmt->get_result()->fetch_assoc();
            $share_stmt->close();

            if ($share) {
                $file = $share;
            } else {
                http_response_code(403);
                die('Access denied.');
            }
        } else {
            http_response_code(500);
            die('Database error.');
        }
    }

    $path = __DIR__ . '/' . $file['file_path'];
    if (!file_exists($path)) { 
        http_response_code(404); 
        die('File not found.'); 
    }

    $mime = $file['file_type'] ?: mime_content_type($path) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . addslashes($file['file_name']) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

// ── Page: list accessible files ────────────────────────────────
// Own files
$stmt = $conn->prepare("
    SELECT id, file_name, file_size, file_type, uploaded_at, 'owner' AS role, 'download' AS permission
    FROM files WHERE user_id = ? ORDER BY uploaded_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $own_files = $stmt->get_result();
    $stmt->close();
} else {
    $own_files = false;
}

// Shared with me
$stmt = $conn->prepare("
    SELECT f.id, f.file_name, f.file_size, f.file_type, f.uploaded_at,
           s.permission, u.name AS shared_by_name
    FROM shares s
    JOIN files f ON f.id = s.file_id
    JOIN users u ON u.id = s.shared_by
    WHERE s.shared_with = ?
    ORDER BY s.shared_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $shared_files = $stmt->get_result();
    $stmt->close();
} else {
    $shared_files = false;
}

$current_page = 'download';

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
    <title>Downloads — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'nav.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <div><h1>Downloads</h1><p>View and download accessible files</p></div>
        </div>

        <!-- My Files -->
        <div class="card" style="margin-bottom:1.5rem;">
            <div class="card-title">📁 My Files</div>
            <?php if ($own_files && $own_files->num_rows > 0): ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>File</th><th>Size</th><th>Uploaded</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php while ($f = $own_files->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <div class="flex gap-1">
                                    <span class="file-icon">📄</span>
                                    <div>
                                        <div><?= htmlspecialchars($f['file_name']) ?></div>
                                        <div class="text-muted text-sm"><?= htmlspecialchars($f['file_type']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-sm"><?= fmtSize((int)$f['file_size']) ?></td>
                            <td class="text-muted text-sm"><?= date('M j, Y', strtotime($f['uploaded_at'])) ?></td>
                            <td>
                                <div class="flex gap-1">
                                    <a href="download.php?view=1&file_id=<?= $f['id'] ?>" target="_blank" class="btn btn-outline btn-sm">👁️ View</a>
                                    <a href="download.php?get=1&file_id=<?= $f['id'] ?>&own=1" class="btn btn-primary btn-sm">⬇️ Download</a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="empty-state"><span class="empty-icon">📭</span><p>No files uploaded yet.</p></div>
            <?php endif; ?>
        </div>

        <!-- Shared with Me -->
        <div class="card">
            <div class="card-title">🔗 Shared with Me</div>
            <?php if ($shared_files && $shared_files->num_rows > 0): ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>File</th><th>Shared By</th><th>Permission</th><th>Size</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php while ($f = $shared_files->fetch_assoc()): ?>
                        <tr>
                            <div class="flex gap-1">
                                <span class="file-icon">📄</span>
                                <div><?= htmlspecialchars($f['file_name']) ?></div>
                            </div>
                            <td class="text-sm"><?= htmlspecialchars($f['shared_by_name']) ?></td>
                            <td>
                                <span class="badge <?= $f['permission']==='download' ? 'badge-green' : 'badge-amber' ?>">
                                    <?= $f['permission'] === 'download' ? '⬇️ Download' : '👁️ View only' ?>
                                </span>
                            </td>
                            <td class="text-sm"><?= fmtSize((int)$f['file_size']) ?></td>
                            <td>
                                <div class="flex gap-1">
                                    <?php if (in_array($f['file_type'], ['application/pdf','image/jpeg','image/png','image/gif','image/webp','text/plain'])): ?>
                                        <a href="download.php?view=1&file_id=<?= $f['id'] ?>" target="_blank" class="btn btn-outline btn-sm">👁️ View</a>
                                    <?php endif; ?>
                                    <?php if ($f['permission'] === 'download'): ?>
                                        <a href="download.php?get=1&file_id=<?= $f['id'] ?>" class="btn btn-primary btn-sm">⬇️ Download</a>
                                    <?php else: ?>
                                        <button class="btn btn-outline btn-sm" disabled title="You only have view permission">🔒 No Download</button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="empty-state"><span class="empty-icon">📬</span><p>No files have been shared with you yet.</p></div>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>

