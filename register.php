<?php
require_once 'config.php';

if (logged_in()) {
    header('Location: index.php');
    exit;
}

$pageTitle = 'Register';
$colleges = db()->query("SELECT id, name FROM colleges ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name = trim((string)($_POST['name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');
    $department = trim((string)($_POST['department'] ?? ''));
    $semester = (int)($_POST['semester'] ?? 0);
    $collegeId = (int)($_POST['college_id'] ?? 0);

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6 || $department === '' || $semester < 1 || $semester > 8) {
        flash('Enter valid details. Password must contain at least 6 characters.', 'error');
    } else {
        try {
            $s = db()->prepare("
                INSERT INTO users (name, email, password, department, semester, college_id, role)
                VALUES (?, ?, ?, ?, ?, ?, 'student')
            ");
            $s->execute([
                $name,
                $email,
                password_hash($password, PASSWORD_DEFAULT),
                $department,
                $semester,
                $collegeId > 0 ? $collegeId : null,
            ]);
            $newUid = (int)db()->lastInsertId();
            $photoErr = null;
            $photoName = save_profile_photo($_FILES['profile_photo'] ?? [], $newUid, $photoErr);
            if ($photoName !== null) {
                db()->prepare("UPDATE users SET profile_photo = ? WHERE id = ?")->execute([$photoName, $newUid]);
            }
            flash($photoErr ? ('Registration successful, but photo skipped: ' . $photoErr) : 'Registration successful. Please log in.');
            header('Location: login.php');
            exit;
        } catch (PDOException $e) {
            flash('That email address is already registered.', 'error');
        }
    }
}

require 'header.php';
?>
<div class="panel form">
    <h1>Create Student Account</h1>
    <form method="post" enctype="multipart/form-data" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

        <label>Full Name</label>
        <input name="name" autocomplete="off" required>

        <label>Email</label>
        <input type="email" name="email" autocomplete="off" required>

        <label>Password (minimum 6 characters)</label>
        <input type="password" name="password" minlength="6" autocomplete="new-password" required>

        <label>College</label>
        <select name="college_id">
            <option value="0">Select your college (optional)</option>
            <?php foreach ($colleges as $c): ?>
                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label>Department</label>
        <input name="department" placeholder="Computer Science and Engineering" required>

        <label>Semester</label>
        <select name="semester" required>
            <option value="">Select semester</option>
            <?php for ($i = 1; $i <= 8; $i++): ?>
                <option value="<?= $i ?>"><?= $i ?></option>
            <?php endfor; ?>
        </select>

        <label>Profile Photo (optional · JPG, PNG, WEBP · max 3 MB)</label>
        <input type="file" name="profile_photo" accept=".jpg,.jpeg,.png,.webp" data-max-bytes="3145728">

        <button type="submit">Create Account</button>
    </form>
    <p>Already registered? <a href="login.php">Login</a></p>
</div>
<?php require 'footer.php'; ?>
