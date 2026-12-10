<?php
require_once 'config.php';
require_login();

$pageTitle = 'Upload Notes';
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
    $examYear = (int)($_POST['exam_year'] ?? 0);
    $department = trim((string)($_POST['department'] ?? ''));
    $collegeId = (int)($_POST['college_id'] ?? 0);
    $description = trim((string)($_POST['description'] ?? ''));

    if (!array_key_exists($resourceType, $resTypes)) {
        $resourceType = 'notes';
    }
    if ($videoUrl !== '' && !filter_var($videoUrl, FILTER_VALIDATE_URL)) {
        flash('Please enter a valid video URL (starting with http:// or https://).', 'error');
    } elseif ($title === '' || $subject === '' || $semester < 1 || $semester > 8 || $department === '' || empty($_FILES['note']['name'])) {
        flash('Complete all required fields and select a file.', 'error');
    } else {
        $f = $_FILES['note'];
        $allowed = [
            'pdf' => ['application/pdf'],
            'doc' => ['application/msword', 'application/octet-stream', 'application/CDFV2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'ppt' => ['application/vnd.ms-powerpoint', 'application/octet-stream', 'application/CDFV2'],
            'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'],
            'txt' => ['text/plain', 'text/x-c', 'text/html', 'application/octet-stream'],
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
        ];
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        $mime = is_file($f['tmp_name']) ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) : '';

        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            flash('File exceeds the maximum allowed upload size (' . $maxLabel . ').', 'error');
        } elseif ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > $maxBytes || !isset($allowed[$ext]) || !in_array($mime, $allowed[$ext], true)) {
            flash('Allowed formats: PDF, DOC, DOCX, PPT, PPTX, TXT, JPG, PNG, WEBP. Maximum size ' . $maxLabel . '.', 'error');
        } else {
            $hash = hash_file('sha256', $f['tmp_name']);
            $dupStmt = db()->prepare("SELECT id, title FROM notes WHERE file_hash = ? LIMIT 1");
            $dupStmt->execute([$hash]);
            $dup = $dupStmt->fetch();

            if ($dup) {
                flash('Duplicate upload detected: this exact file already exists as "' . $dup['title'] . '".', 'error');
            } else {
                $stored = bin2hex(random_bytes(16)) . '.' . $ext;
                $dest = __DIR__ . '/uploads/' . $stored;
                if (move_uploaded_file($f['tmp_name'], $dest)) {
                    $verStatus = is_admin() ? 'verified' : 'pending';
                    $s = db()->prepare("
                        INSERT INTO notes
                        (user_id, uploader_name, college_id, title, subject, topic, resource_type, video_url, semester, exam_year, department, description, original_name, stored_name, file_type, file_size, file_hash, status, verification_status, verified_by, verified_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', ?, ?, ?)
                    ");
                    $uid = current_user_id();
                    $s->execute([
                        $uid,
                        $_SESSION['user']['name'] ?? 'Student',
                        $collegeId > 0 ? $collegeId : ($_SESSION['user']['college_id'] ?? null),
                        $title,
                        $subject,
                        $topic,
                        $resourceType,
                        $videoUrl !== '' ? $videoUrl : null,
                        $semester,
                        ($examYear >= 1990 && $examYear <= 2099) ? $examYear : null,
                        $department,
                        $description,
                        basename((string)$f['name']),
                        $stored,
                        strtoupper($ext),
                        (int)$f['size'],
                        $hash,
                        $verStatus,
                        is_admin() ? $uid : null,
                        is_admin() ? date('Y-m-d H:i:s') : null,
                    ]);
                    $newId = (int)db()->lastInsertId();
                    log_note_audit($newId, $uid, 'uploaded', 'Uploaded ' . strtoupper($ext) . ' (' . $resTypes[$resourceType] . ')');
                    push_notification(null, 'New ' . $resTypes[$resourceType] . ': ' . $title, 'note.php?id=' . $newId);
                    flash('Note uploaded successfully!' . ($verStatus === 'pending' ? ' Queued for admin verification.' : ''));
                    header('Location: note.php?id=' . $newId);
                    exit;
                }
                flash('Unable to save uploaded file. Check uploads folder permissions.', 'error');
            }
        }
    }
}

require 'header.php';
?>
<div class="panel form">
    <h1>Upload Study Material</h1>
    <p class="muted">PDF, DOC, DOCX, PPT, PPTX, TXT, JPG, PNG, WEBP · Maximum <?= e($maxLabel) ?></p>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label>Title</label>
        <input name="title" placeholder="e.g. DBMS Normalization Complete Notes" required>

        <div class="split">
            <div>
                <label>Subject</label>
                <input name="subject" placeholder="e.g. Database Management Systems" required>
            </div>
            <div>
                <label>Topic (optional)</label>
                <input name="topic" placeholder="e.g. 1NF, 2NF, 3NF, BCNF">
            </div>
        </div>

        <div class="split">
            <div>
                <label>Resource Type</label>
                <select name="resource_type">
                    <?php foreach ($resTypes as $k => $label): ?>
                        <option value="<?= e($k) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>College</label>
                <select name="college_id">
                    <option value="0">General / All Colleges</option>
                    <?php $userCol = (int)($_SESSION['user']['college_id'] ?? 0); ?>
                    <?php foreach ($colleges as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $userCol === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="split">
            <div>
                <label>Semester</label>
                <select name="semester" required>
                    <option value="">Choose</option>
                    <?php $userSem = (int)($_SESSION['user']['semester'] ?? 0); ?>
                    <?php for ($i = 1; $i <= 8; $i++): ?>
                        <option value="<?= $i ?>" <?= $userSem === $i ? 'selected' : '' ?>><?= $i ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div>
                <label>Department</label>
                <input name="department" required value="<?= e($_SESSION['user']['department'] ?? '') ?>" placeholder="CSE">
            </div>
        </div>

        <div class="split">
            <div>
                <label>Exam Year (for PYQs, optional)</label>
                <input type="number" name="exam_year" min="1990" max="2099" placeholder="e.g. 2024">
            </div>
            <div>
                <label>Video Tutorial Link (optional)</label>
                <input type="url" name="video_url" placeholder="https://www.youtube.com/watch?v=...">
            </div>
        </div>

        <label>Description</label>
        <textarea name="description" placeholder="Key topics, syllabus coverage, or exam tips..."></textarea>

        <label>Select File</label>
        <input type="file" name="note" accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.webp" data-max-bytes="<?= $maxBytes ?>" required>

        <button type="submit">Upload Note</button>
    </form>
</div>
<?php require 'footer.php'; ?>
