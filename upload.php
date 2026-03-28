<?php
session_start();
require_once 'db.php';
requireLogin();

$user_id = $_SESSION['user_id'];
$error   = '';
$success = '';

// Allowed types & max size (5 MB)
$allowed_types = ['application/pdf','image/jpeg','image/png','image/gif',
                  'image/webp','text/plain','application/msword',
                  'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                  'application/vnd.ms-excel',
                  'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                  'application/zip'];
$max_size = 5 * 1024 * 1024; // 5 MB

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file'])) {
    $file = $_FILES['file'];

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = 'Upload error. Please try again.';
    } elseif ($file['size'] > $max_size) {
        $error = 'File exceeds 5 MB limit.';
    } elseif (!in_array($file['type'], $allowed_types)) {
        $error = 'File type not allowed. Allowed: PDF, images, Word, Excel, ZIP, TXT.';
    } else {
        // Sanitize file name
        $orig_name = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($file['name']));
        $ext       = strtolower(pathinfo($orig_name, PATHINFO_EXTENSION));
        $new_name  = uniqid('file_', true) . '.' . $ext;
        $upload_dir = __DIR__ . '/uploads/';

        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

        $dest = $upload_dir . $new_name;

        if (move_uploaded_file($file['tmp_name'], $dest)) {
            $rel_path = 'uploads/' . $new_name;
            $stmt = $conn->prepare(
                "INSERT INTO files (user_id, file_name, file_path, file_size, file_type)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('issis', $user_id, $orig_name, $rel_path, $file['size'], $file['type']);
            if ($stmt->execute()) {
                $success = "File <strong>" . htmlspecialchars($orig_name) . "</strong> uploaded successfully!";
            } else {
                $error = 'Database error. Please try again.';
            }
            $stmt->close();
        } else {
            $error = 'Could not save file. Check uploads/ directory permissions.';
        }
    }
}

// User's files
$search = trim($_GET['q'] ?? '');
if ($search) {
    $like = "%$search%";
    $stmt = $conn->prepare("SELECT * FROM files WHERE user_id = ? AND file_name LIKE ? ORDER BY uploaded_at DESC");
    $stmt->bind_param('is', $user_id, $like);
} else {
    $stmt = $conn->prepare("SELECT * FROM files WHERE user_id = ? ORDER BY uploaded_at DESC");
    $stmt->bind_param('i', $user_id);
}
$stmt->execute();
$files = $stmt->get_result();
$stmt->close();

$current_page = 'upload';

function fmtSize(int $bytes): string {
    if ($bytes < 1024)       return $bytes . ' B';
    if ($bytes < 1048576)    return round($bytes/1024, 1) . ' KB';
    return round($bytes/1048576, 1) . ' MB';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Files — DocShare</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-layout">
    <?php include 'nav.php'; ?>
    <main class="main-content">
        <div class="page-header">
            <div><h1>Upload Files</h1><p>Add new documents to your library</p></div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-error">⚠️ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success">✅ <?= $success ?></div>
        <?php endif; ?>

        <!-- Upload Form -->
        <div class="card" style="margin-bottom:2rem;">
            <div class="card-title">Select a file to upload</div>
            <form method="POST" action="" enctype="multipart/form-data" id="upload-form">
                <div class="drop-zone" id="drop-zone">
                    <input type="file" name="file" id="file-input" required>
                    <span class="drop-zone-icon">📂</span>
                    <p><strong>Click to browse</strong> or drag & drop here</p>
                    <p class="text-sm text-muted mt-1">PDF, images, Word, Excel, ZIP, TXT — max 5 MB</p>
                    <p id="file-chosen" class="text-sm mt-1" style="color:var(--accent);font-weight:500;"></p>
                </div>

                <div id="progress-wrap" style="display:none;margin-top:.8rem;">
                    <div class="progress-bar-wrap">
                        <div class="progress-bar-fill" id="progress-fill" style="width:0%"></div>
                    </div>
                    <p class="text-sm text-muted mt-1" id="progress-label">Uploading…</p>
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top:1.2rem;" id="upload-btn">
                    ⬆️ Upload File
                </button>
            </form>
        </div>

        <!-- File Library -->
        <div class="card">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;flex-wrap:wrap;gap:1rem;">
                <div class="card-title" style="margin:0;">My Files</div>
                <form method="GET" action="" class="search-bar" style="margin:0;">
                    <input type="text" name="q" placeholder="Search files…" value="<?= htmlspecialchars($search) ?>" style="width:220px;">
                    <button type="submit" class="btn btn-outline btn-sm">🔍</button>
                    <?php if ($search): ?><a href="upload.php" class="btn btn-outline btn-sm">✕ Clear</a><?php endif; ?>
                </form>
            </div>

            <?php if ($files->num_rows > 0): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>File</th><th>Size</th><th>Uploaded</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php while ($f = $files->fetch_assoc()): ?>
                        <tr>
                            <td>
                                <div class="flex gap-1">
                                    <span class="file-icon">📄</span>
                                    <div>
                                        <div><?= htmlspecialchars($f['file_name']) ?></div>
                                        <div class="text-muted text-sm"><?= htmlspecialchars($f['file_type'] ?? '') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-sm"><?= fmtSize((int)$f['file_size']) ?></td>
                            <td class="text-muted text-sm"><?= date('M j, Y g:ia', strtotime($f['uploaded_at'])) ?></td>
                            <td>
                                <div class="flex gap-1" style="flex-wrap:wrap;">
                                    <a href="share.php?file_id=<?= $f['id'] ?>" class="btn btn-outline btn-sm">🔗 Share</a>
                                    <a href="download.php?file_id=<?= $f['id'] ?>&own=1" class="btn btn-outline btn-sm">⬇️</a>
                                    <a href="upload.php?delete=<?= $f['id'] ?>"
                                       class="btn btn-danger btn-sm"
                                       onclick="return confirm('Delete this file?')">🗑️</a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <div class="empty-state">
                    <span class="empty-icon">📭</span>
                    <p><?= $search ? 'No files match your search.' : 'No files uploaded yet.' ?></p>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php
// Handle delete
if (isset($_GET['delete'])) {
    $del_id = (int)$_GET['delete'];
    $stmt = $conn->prepare("SELECT file_path FROM files WHERE id = ? AND user_id = ?");
    $stmt->bind_param('ii', $del_id, $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        @unlink(__DIR__ . '/' . $row['file_path']);
        $d = $conn->prepare("DELETE FROM files WHERE id = ? AND user_id = ?");
        $d->bind_param('ii', $del_id, $user_id);
        $d->execute();
        $d->close();
    }
    header('Location: upload.php?deleted=1'); exit;
}
?>

<script>
const input    = document.getElementById('file-input');
const label    = document.getElementById('file-chosen');
const dropZone = document.getElementById('drop-zone');
const form     = document.getElementById('upload-form');
const pWrap    = document.getElementById('progress-wrap');
const pFill    = document.getElementById('progress-fill');
const pLabel   = document.getElementById('progress-label');

input.addEventListener('change', () => {
    if (input.files[0]) label.textContent = '📎 ' + input.files[0].name;
});

['dragover','dragenter'].forEach(e => dropZone.addEventListener(e, ev => { ev.preventDefault(); dropZone.classList.add('dragover'); }));
['dragleave','drop'].forEach(e => dropZone.addEventListener(e, ev => { ev.preventDefault(); dropZone.classList.remove('dragover'); }));
dropZone.addEventListener('drop', ev => {
    const f = ev.dataTransfer.files[0];
    if (f) { const dt = new DataTransfer(); dt.items.add(f); input.files = dt.files; label.textContent = '📎 ' + f.name; }
});

form.addEventListener('submit', function(e) {
    if (!input.files[0]) return;
    e.preventDefault();
    pWrap.style.display = 'block';
    const xhr = new XMLHttpRequest();
    xhr.upload.addEventListener('progress', ev => {
        if (ev.lengthComputable) {
            const pct = Math.round(ev.loaded / ev.total * 100);
            pFill.style.width = pct + '%';
            pLabel.textContent = 'Uploading… ' + pct + '%';
        }
    });
    xhr.addEventListener('load', () => { pLabel.textContent = 'Done! Refreshing…'; setTimeout(() => location.reload(), 600); });
    xhr.open('POST', '');
    xhr.send(new FormData(form));
});
</script>
</body>
</html>
