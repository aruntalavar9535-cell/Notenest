<?php
require_once 'config.php';
require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$isEdit = $id > 0;
$program = [
    'uploader_name' => (string)($_SESSION['user']['name'] ?? 'Student'),
    'title' => '',
    'subject' => '',
    'language' => 'PHP',
    'semester' => (int)($_SESSION['user']['semester'] ?? 5),
    'department' => (string)($_SESSION['user']['department'] ?? ''),
    'aim' => '',
    'code' => '',
    'sample_output' => '',
    'original_name' => null,
    'stored_name' => null,
];

if ($isEdit) {
    $s = db()->prepare("SELECT * FROM lab_programs WHERE id = ?");
    $s->execute([$id]);
    $existing = $s->fetch();
    if (!$existing || ((int)$existing['user_id'] !== current_user_id() && !is_admin())) {
        flash('Lab program not found or permission denied.', 'error');
        header('Location: lab-programs.php');
        exit;
    }
    $program = $existing;
}

$pageTitle = $isEdit ? 'Edit Lab Program' : 'Share Lab Program';
$languages = array_keys(lab_languages());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $uploaderName = trim((string)($_POST['uploader_name'] ?? ''));
    if ($uploaderName === '') {
        $uploaderName = (string)($_SESSION['user']['name'] ?? 'Student');
    }

    $title = trim((string)($_POST['title'] ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $language = trim((string)($_POST['language'] ?? ''));
    $semester = (int)($_POST['semester'] ?? 0);
    $department = trim((string)($_POST['department'] ?? ''));
    $aim = trim((string)($_POST['aim'] ?? ''));
    $code = (string)($_POST['code'] ?? '');
    $sampleOutput = trim((string)($_POST['sample_output'] ?? ''));

    $newOriginal = $program['original_name'];
    $newStored = $program['stored_name'];
    $uploadOk = true;
    $hasUpload = !empty($_FILES['code_file']['name']) && ($_FILES['code_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($hasUpload) {
        $f = $_FILES['code_file'];
        $allowedExt = ['c', 'cpp', 'h', 'java', 'py', 'html', 'css', 'js', 'php', 'sql', 'json', 'txt', 'zip'];
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024 || !in_array($ext, $allowedExt, true)) {
            flash('Allowed code files: C, CPP, H, JAVA, PY, HTML, CSS, JS, PHP, SQL, JSON, TXT, ZIP (max 5 MB).', 'error');
            $uploadOk = false;
        } else {
            if (trim($code) === '' && $ext !== 'zip') {
                $code = (string)file_get_contents($f['tmp_name']);
            }
            $stored = 'lab_' . bin2hex(random_bytes(16)) . '.' . $ext;
            $dest = __DIR__ . '/uploads/' . $stored;
            if (move_uploaded_file($f['tmp_name'], $dest)) {
                if (!empty($program['stored_name'])) {
                    $oldPath = __DIR__ . '/uploads/' . $program['stored_name'];
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }
                $newOriginal = basename((string)$f['name']);
                $newStored = $stored;
            } else {
                flash('Unable to save attached file. Check uploads folder permissions.', 'error');
                $uploadOk = false;
            }
        }
    }

    if ($uploadOk) {
        if ($title === '' || $subject === '' || !in_array($language, $languages, true) || $semester < 1 || $semester > 8 || $department === '' || trim($code) === '') {
            flash('Please fill all required fields and provide source code (or attach a code file).', 'error');
        } elseif ($isEdit) {
            $upd = db()->prepare("
                UPDATE lab_programs
                SET uploader_name = ?, title = ?, subject = ?, language = ?, semester = ?, department = ?,
                    aim = ?, code = ?, sample_output = ?, original_name = ?, stored_name = ?
                WHERE id = ?
            ");
            $upd->execute([
                $uploaderName, $title, $subject, $language, $semester, $department,
                $aim, $code, $sampleOutput, $newOriginal, $newStored, $id
            ]);
            flash('Lab program updated.');
            header('Location: lab-program.php?id=' . $id);
            exit;
        } else {
            $ins = db()->prepare("
                INSERT INTO lab_programs
                (user_id, uploader_name, title, subject, language, semester, department, aim, code, sample_output, original_name, stored_name)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                current_user_id(), $uploaderName, $title, $subject, $language, $semester, $department,
                $aim, $code, $sampleOutput, $newOriginal, $newStored
            ]);
            $newId = (int)db()->lastInsertId();
            flash('Lab program shared successfully!');
            header('Location: lab-program.php?id=' . $newId);
            exit;
        }
    }

    $program = array_merge($program, [
        'uploader_name' => $uploaderName,
        'title' => $title,
        'subject' => $subject,
        'language' => $language,
        'semester' => $semester,
        'department' => $department,
        'aim' => $aim,
        'code' => $code,
        'sample_output' => $sampleOutput,
    ]);
}

require 'header.php';
?>
<p><a class="btn secondary" href="lab-programs.php">← Back to Shared Lab Programs</a></p>

<div class="panel form" style="max-width:780px">
    <h1><?= $isEdit ? 'Edit Lab Program' : 'Share a Lab Program' ?></h1>
    <p class="muted">Paste your source code (and optionally attach a source or ZIP file) so classmates can study, copy, and download it.</p>

    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?= $id ?>">
        <?php endif; ?>

        <label>Your Name</label>
        <input name="uploader_name" value="<?= e($program['uploader_name'] ?: ($_SESSION['user']['name'] ?? 'Student')) ?>" placeholder="Student Name" required>

        <label>Program Title</label>
        <input name="title" value="<?= e($program['title']) ?>" placeholder="e.g. Binary Search Tree Traversal" required>

        <div class="split">
            <div>
                <label>Subject / Lab Course</label>
                <input name="subject" value="<?= e($program['subject']) ?>" placeholder="e.g. BCSL504 Web Technology Lab" required>
            </div>
            <div>
                <label>Programming Language</label>
                <select name="language" required>
                    <?php foreach ($languages as $langOption): ?>
                        <option value="<?= e($langOption) ?>" <?= $program['language'] === $langOption ? 'selected' : '' ?>><?= e($langOption) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="split">
            <div>
                <label>Semester</label>
                <select name="semester" required>
                    <?php for ($i = 1; $i <= 8; $i++): ?>
                        <option value="<?= $i ?>" <?= (int)$program['semester'] === $i ? 'selected' : '' ?>><?= $i ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div>
                <label>Department</label>
                <input name="department" value="<?= e($program['department']) ?>" placeholder="CSE" required>
            </div>
        </div>

        <label>Aim / Problem Statement (optional)</label>
        <textarea name="aim" placeholder="Write the lab experiment aim or algorithm summary..."><?= e($program['aim']) ?></textarea>

        <label>Source Code</label>
        <textarea name="code" class="code-input" placeholder="Paste your lab program code here (or leave empty if uploading a source file below)..."><?= e($program['code']) ?></textarea>

        <label>Sample Input / Output (optional)</label>
        <textarea name="sample_output" class="code-input" style="min-height:90px" placeholder="Paste sample terminal input/output..."><?= e($program['sample_output']) ?></textarea>

        <label>Attach Source File or ZIP (optional · max 5 MB)</label>
        <?php if (!empty($program['original_name'])): ?>
            <p class="muted small" style="margin:4px 0">Current attachment: <b><?= e($program['original_name']) ?></b></p>
        <?php endif; ?>
        <input type="file" name="code_file" accept=".c,.cpp,.h,.java,.py,.html,.css,.js,.php,.sql,.json,.txt,.zip">

        <button type="submit"><?= $isEdit ? 'Save Changes' : 'Share Lab Program' ?></button>
    </form>
</div>

<?php require 'footer.php'; ?>
