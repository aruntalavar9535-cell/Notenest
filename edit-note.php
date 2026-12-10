<?php
require_once 'config.php';
require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$s = db()->prepare("SELECT * FROM notes WHERE id = ?");
$s->execute([$id]);
$n = $s->fetch();

if (!$n || ((int)$n['user_id'] !== current_user_id() && !is_admin())) {
    flash('Note not found or you do not have permission to edit it.', 'error');
    header('Location: my-notes.php');
    exit;
}

$pageTitle = 'Edit Note';
$maxBytes = max_upload_bytes(100);
$maxLabel = format_bytes($maxBytes);
$colleges = db()->query("SELECT id, name FROM colleges ORDER BY name ASC")->fetchAll();
$resTypes = resource_types();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $title = trim((string)($_POST['title'] ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $topic = trim((string)($_POST['topic'] ?? ''));
    $resourceType = (string)($_POST['resource_type'] ?? 'notes');
    $videoUrl = trim((string)($_POST['video_url'] ?? ''));
    $semester = (int)($_POST['semester'] ?? 0);
    $department = trim((string)($_POST['department'] ?? ''));
    $collegeId = (int)($_POST['college_id'] ?? 0);
    $description = trim((string)($_POST['description'] ?? ''));

    if (!array_key_exists($resourceType, $resTypes)) {
        $resourceType = 'notes';
    }

    if ($videoUrl !== '' && !filter_var($videoUrl, FILTER_VALIDATE_URL)) {
        flash('Please enter a valid video URL.', 'error');
    } elseif ($title === '' || $subject === '' || $semester < 1 || $semester > 8 || $department === '') {
        flash('Complete all required fields.', 'error');
    } else {
        $newOriginal = $n['original_name'];
        $newStored = $n['stored_name'];
        $newType = $n['file_type'];
        $newSize = (int)$n['file_size'];
        $newHash = $n['file_hash'];
        $replaceFile = !empty($_FILES['note']['name']) && ($_FILES['note']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $uploadOk = true;

        if ($replaceFile) {
            $f = $_FILES['note'];
            $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png', 'webp'];
            $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));

            if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
                flash('File exceeds the maximum allowed upload size (' . $maxLabel . ').', 'error');
                $uploadOk = false;
            } elseif ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > $maxBytes || !in_array($ext, $allowed, true)) {
                flash('Allowed formats: PDF, DOC, DOCX, PPT, PPTX, TXT, JPG, PNG, WEBP. Maximum size ' . $maxLabel . '.', 'error');
                $uploadOk = false;
            } else {
                $candidateHash = hash_file('sha256', $f['tmp_name']);
                $dupStmt = db()->prepare("SELECT id, title FROM notes WHERE file_hash = ? AND id != ? LIMIT 1");
                $dupStmt->execute([$candidateHash, $id]);
                $dup = $dupStmt->fetch();
                if ($dup) {
                    flash('Duplicate upload detected: this file already exists as "' . $dup['title'] . '".', 'error');
                    $uploadOk = false;
                } else {
                    $candidateStored = bin2hex(random_bytes(16)) . '.' . $ext;
                    $dest = __DIR__ . '/uploads/' . $candidateStored;
                    if (move_uploaded_file($f['tmp_name'], $dest)) {
                        $oldPath = __DIR__ . '/uploads/' . $n['stored_name'];
                        if (is_file($oldPath)) {
                            @unlink($oldPath);
                        }
                        $newOriginal = basename((string)$f['name']);
                        $newStored = $candidateStored;
                        $newType = strtoupper($ext);
                        $newSize = (int)$f['size'];
                        $newHash = $candidateHash;
                    } else {
                        flash('Unable to save replacement file. Check uploads folder permissions.', 'error');
                        $uploadOk = false;
                    }
                }
            }
        }

        if ($uploadOk) {
            $upd = db()->prepare("
                UPDATE notes
                SET college_id = ?, title = ?, subject = ?, topic = ?, resource_type = ?, video_url = ?,
                    semester = ?, department = ?, description = ?,
                    original_name = ?, stored_name = ?, file_type = ?, file_size = ?, file_hash = ?
                WHERE id = ?
            ");
            $upd->execute([
                $collegeId > 0 ? $collegeId : null,
                $title, $subject, $topic, $resourceType, $videoUrl !== '' ? $videoUrl : null,
                $semester, $department, $description,
                $newOriginal, $newStored, $newType, $newSize, $newHash, $id
            ]);
            log_note_audit($id, current_user_id(), 'edited', 'Updated note details');
            flash('Note updated successfully.');
            header('Location: note.php?id=' . $id);
            exit;
        }
    }

    $n['title'] = $title;
    $n['subject'] = $subject;
    $n['topic'] = $topic;
    $n['resource_type'] = $resourceType;
    $n['video_url'] = $videoUrl;
    $n['semester'] = $semester;
    $n['department'] = $department;
    $n['college_id'] = $collegeId;
    $n['description'] = $description;
}

require 'header.php';
?>
<p><a class="btn secondary" href="note.php?id=<?= $id ?>">← Back to Note</a></p>

<div class="panel form">
    <h1>Edit Note</h1>
    <p class="muted">Current file: <b><?= e($n['original_name']) ?></b> (<?= e($n['file_type']) ?> · <?= format_bytes((int)$n['file_size']) ?>)</p>

    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">

        <label>Note title</label>
        <input name="title" value="<?= e($n['title']) ?>" required>

        <div class="split">
            <div>
                <label>Subject</label>
                <input name="subject" value="<?= e($n['subject']) ?>" required>
            </div>
            <div>
                <label>Topic</label>
                <input name="topic" value="<?= e($n['topic'] ?? '') ?>">
            </div>
        </div>

        <div class="split">
            <div>
                <label>Resource Type</label>
                <select name="resource_type">
                    <?php foreach ($resTypes as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= ($n['resource_type'] ?? 'notes') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>College</label>
                <select name="college_id">
                    <option value="0">General / All Colleges</option>
                    <?php foreach ($colleges as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= (int)($n['college_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="split">
            <div>
                <label>Semester</label>
                <select name="semester" required>
                    <?php for ($i = 1; $i <= 8; $i++): ?>
                        <option value="<?= $i ?>" <?= (int)$n['semester'] === $i ? 'selected' : '' ?>><?= $i ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div>
                <label>Department</label>
                <input name="department" value="<?= e($n['department']) ?>" required>
            </div>
        </div>

        <label>Video Tutorial Link (optional)</label>
        <input type="url" name="video_url" value="<?= e($n['video_url'] ?? '') ?>" placeholder="https://www.youtube.com/watch?v=...">

        <label>Description</label>
        <textarea name="description"><?= e($n['description']) ?></textarea>

        <label>Replace file (optional · max <?= e($maxLabel) ?>)</label>
        <input type="file" name="note" accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.webp" data-max-bytes="<?= $maxBytes ?>">

        <button type="submit">Save Changes</button>
    </form>
</div>

<?php require 'footer.php'; ?>
