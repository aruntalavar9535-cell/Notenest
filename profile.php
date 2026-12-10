<?php
require_once 'config.php';
require_login();

$uid = current_user_id();
$pageTitle = 'My Profile';
$colleges = db()->query("SELECT id, name FROM colleges ORDER BY name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $department = trim((string)($_POST['department'] ?? ''));
        $semester = (int)($_POST['semester'] ?? 0);
        $collegeId = (int)($_POST['college_id'] ?? 0);
        $lang = ($_POST['preferred_lang'] ?? 'en') === 'kn' ? 'kn' : 'en';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $department === '' || $semester < 1 || $semester > 8) {
            flash('Please enter valid profile details and Gmail/email.', 'error');
        } else {
            $dupEmail = db()->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $dupEmail->execute([$email, $uid]);
            if ($dupEmail->fetch()) {
                flash('That email address is already used by another account.', 'error');
                header('Location: profile.php');
                exit;
            }
            $curStmt = db()->prepare("SELECT profile_photo FROM users WHERE id = ?");
            $curStmt->execute([$uid]);
            $currentPhoto = $curStmt->fetchColumn();
            $currentPhoto = is_string($currentPhoto) ? $currentPhoto : null;

            $photoErr = null;
            $newPhoto = save_profile_photo($_FILES['profile_photo'] ?? [], $uid, $photoErr);
            if ($photoErr !== null) {
                flash($photoErr, 'error');
            } else {
                $finalPhoto = $newPhoto !== null ? $newPhoto : $currentPhoto;
                if ($newPhoto !== null && $currentPhoto) {
                    delete_profile_photo($currentPhoto);
                }
                db()->prepare("UPDATE users SET name = ?, email = ?, college_id = ?, department = ?, semester = ?, preferred_lang = ?, profile_photo = ? WHERE id = ?")
                    ->execute([$name, $email, $collegeId > 0 ? $collegeId : null, $department, $semester, $lang, $finalPhoto, $uid]);
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                $_SESSION['user']['college_id'] = $collegeId > 0 ? $collegeId : null;
                $_SESSION['user']['department'] = $department;
                $_SESSION['user']['semester'] = $semester;
                $_SESSION['user']['preferred_lang'] = $lang;
                $_SESSION['user']['profile_photo'] = $finalPhoto;
                $_SESSION['lang'] = $lang;
                flash('Profile updated successfully.');
            }
            header('Location: profile.php');
            exit;
        }
    } elseif ($action === 'remove_photo') {
        $curStmt = db()->prepare("SELECT profile_photo FROM users WHERE id = ?");
        $curStmt->execute([$uid]);
        $currentPhoto = $curStmt->fetchColumn();
        if (is_string($currentPhoto) && $currentPhoto !== '') {
            delete_profile_photo($currentPhoto);
        }
        db()->prepare("UPDATE users SET profile_photo = NULL WHERE id = ?")->execute([$uid]);
        $_SESSION['user']['profile_photo'] = null;
        flash('Profile photo removed.');
        header('Location: profile.php');
        exit;
    } elseif ($action === 'change_password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $ps = db()->prepare("SELECT password FROM users WHERE id = ?");
        $ps->execute([$uid]);
        $hash = (string)$ps->fetchColumn();

        if (!password_verify($current, $hash)) {
            flash('Current password is incorrect.', 'error');
        } elseif (strlen($new) < 6) {
            flash('New password must be at least 6 characters.', 'error');
        } elseif ($new !== $confirm) {
            flash('New password and confirmation do not match.', 'error');
        } else {
            db()->prepare("UPDATE users SET password = ? WHERE id = ?")
                ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            flash('Password updated successfully.');
            header('Location: profile.php');
            exit;
        }
    } elseif ($action === 'claim_admin') {
        $adminCount = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
        if ($adminCount === 0) {
            db()->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$uid]);
            $_SESSION['user']['role'] = 'admin';
            flash('You are now an administrator.');
        } else {
            flash('An administrator already exists.', 'error');
        }
        header('Location: profile.php');
        exit;
    }
}

$us = db()->prepare("SELECT id, name, email, college_id, department, semester, preferred_lang, profile_photo, role, created_at FROM users WHERE id = ?");
$us->execute([$uid]);
$user = $us->fetch();
if (!$user) {
    header('Location: logout.php');
    exit;
}
$_SESSION['user']['role'] = $user['role'];
$_SESSION['user']['profile_photo'] = $user['profile_photo'] ?? null;

$adminCount = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();

require 'header.php';
?>
<div class="section-head">
    <h1>My Profile</h1>
    <a class="btn btn-progress" href="dashboard.php">📊 View Full Progress Tracker</a>
</div>

<div class="split">
    <div class="panel">
        <h2>Account Details</h2>
        <div class="profile-header-row">
            <?= render_avatar($user['profile_photo'] ?? null, $user['name'], 'avatar-lg') ?>
            <div>
                <div><b><?= e($user['name']) ?></b> <span class="tag"><?= e(ucfirst($user['role'])) ?></span></div>
                <div class="muted small"><?= e($user['email']) ?></div>
                <?php if (!empty($user['profile_photo'])): ?>
                    <form method="post" class="inline-form" style="margin-top:6px">
                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="remove_photo">
                        <button type="submit" class="mini-btn danger" data-confirm="Remove your profile photo?">Remove Photo</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="update_profile">

            <label>Profile Photo (optional · JPG, PNG, WEBP · max 3 MB)</label>
            <input type="file" name="profile_photo" accept=".jpg,.jpeg,.png,.webp" data-max-bytes="3145728">

            <label>Full Name</label>
            <input name="name" value="<?= e($user['name']) ?>" required>

            <label>Gmail / Email</label>
            <input type="email" name="email" value="<?= e($user['email']) ?>" required>

            <label>College</label>
            <select name="college_id">
                <option value="0">General / All Colleges</option>
                <?php foreach ($colleges as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= (int)($user['college_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                <?php endforeach; ?>
            </select>

            <label>Department</label>
            <input name="department" value="<?= e($user['department']) ?>" required>

            <div class="split">
                <div>
                    <label>Semester</label>
                    <select name="semester" required>
                        <?php for ($i = 1; $i <= 8; $i++): ?>
                            <option value="<?= $i ?>" <?= (int)$user['semester'] === $i ? 'selected' : '' ?>><?= $i ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div>
                    <label>Preferred Language</label>
                    <select name="preferred_lang">
                        <option value="en" <?= ($user['preferred_lang'] ?? 'en') === 'en' ? 'selected' : '' ?>>English</option>
                        <option value="kn" <?= ($user['preferred_lang'] ?? 'en') === 'kn' ? 'selected' : '' ?>>ಕನ್ನಡ (Kannada)</option>
                    </select>
                </div>
            </div>

            <button type="submit">Update Profile</button>
        </form>
    </div>

    <div class="panel">
        <h2>Change Password</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="change_password">

            <label>Current Password</label>
            <input type="password" name="current_password" required>

            <label>New Password (minimum 6 characters)</label>
            <input type="password" name="new_password" minlength="6" required>

            <label>Confirm New Password</label>
            <input type="password" name="confirm_password" minlength="6" required>

            <button type="submit">Update Password</button>
        </form>

        <?php if ($adminCount === 0): ?>
            <hr>
            <div class="notice">
                No administrator account exists yet. Claim the initial admin role to access the Admin Dashboard.
                <form method="post" style="margin-top:10px">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="claim_admin">
                    <button type="submit" class="btn secondary">Claim Admin Role</button>
                </form>
            </div>
        <?php elseif (is_admin()): ?>
            <hr>
            <p><a class="btn" href="admin.php">Open Admin Dashboard</a></p>
        <?php endif; ?>
    </div>
</div>

<?php require 'footer.php'; ?>
