<?php
require_once 'config.php';

if (logged_in()) {
    header('Location: index.php');
    exit;
}

$pageTitle = 'Login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $loginId = trim((string)($_POST['login_id'] ?? $_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($loginId === '' || $password === '') {
        flash('Please enter a student name/email and password.', 'error');
    } elseif (strtolower($loginId) === 'root') {
        flash('Please enter your student name or Gmail (not "root").', 'error');
    } else {
        $s = db()->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(name) = LOWER(?)");
        $s->execute([$loginId, $loginId]);
        $candidates = $s->fetchAll();

        $u = null;
        foreach ($candidates as $row) {
            if (password_verify($password, $row['password'])) {
                $u = $row;
                break;
            }
        }

        if ($u) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int)$u['id'],
                'name' => $u['name'],
                'email' => $u['email'],
                'department' => $u['department'],
                'semester' => (int)$u['semester'],
                'college_id' => $u['college_id'] ? (int)$u['college_id'] : null,
                'role' => $u['role'],
                'preferred_lang' => $u['preferred_lang'] ?? 'en',
                'profile_photo' => $u['profile_photo'] ?? null,
            ];
            $_SESSION['lang'] = $_SESSION['user']['preferred_lang'];
            flash('Welcome back, ' . $u['name'] . '!');
        } elseif (!$candidates) {
            // New student name or email: create a student account automatically
            $isEmail = (bool)filter_var($loginId, FILTER_VALIDATE_EMAIL);
            $gmailInput = strtolower(trim((string)($_POST['gmail'] ?? '')));
            $name = $isEmail ? ucfirst(strtok($loginId, '@')) : $loginId;
            $slug = strtolower((string)preg_replace('/[^a-z0-9]+/i', '', $name));
            if ($slug === '') {
                $slug = 'student';
            }

            if ($isEmail) {
                $email = strtolower($loginId);
            } elseif ($gmailInput !== '' && filter_var($gmailInput, FILTER_VALIDATE_EMAIL)) {
                $email = $gmailInput;
            } else {
                $candidateEmail = $slug . '@gmail.com';
                $n = 1;
                $chk = db()->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
                while (true) {
                    $chk->execute([$candidateEmail]);
                    if (!$chk->fetch()) {
                        break;
                    }
                    $n++;
                    $candidateEmail = $slug . $n . '@gmail.com';
                }
                $email = $candidateEmail;
            }

            $ins = db()->prepare("
                INSERT INTO users (name, email, password, department, semester, role)
                VALUES (?, ?, ?, 'General', 1, 'student')
            ");
            $ins->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $newId = (int)db()->lastInsertId();

            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => $newId,
                'name' => $name,
                'email' => $email,
                'department' => 'General',
                'semester' => 1,
                'college_id' => null,
                'role' => 'student',
                'preferred_lang' => 'en',
            ];
            $_SESSION['lang'] = 'en';
            flash('Welcome, ' . $name . '! Your student account has been created.');
        } else {
            flash('Incorrect password for existing account "' . $candidates[0]['name'] . '". Enter the right password or use a different student name.', 'error');
            $u = null;
        }

        if (logged_in()) {
            $next = trim((string)($_GET['next'] ?? 'index.php'));
            if ($next === '' || strpos($next, '://') !== false || strpos($next, '//') === 0 || preg_match('/[\r\n]/', $next)) {
                $next = 'index.php';
            }
            header('Location: ' . $next);
            exit;
        }
    }
}

require 'header.php';
?>
<div class="panel form">
    <h1>Student Login</h1>
    <p class="muted">Enter your <b>Student Name or Gmail</b> and <b>Password</b>. Existing accounts log right in; new student names are created automatically.</p>
    <form method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <label for="login_id">Student Name or Gmail</label>
        <input id="login_id" type="text" name="login_id" value="" placeholder="Enter student name or Gmail" autocomplete="off" readonly onfocus="this.removeAttribute('readonly');" required>
        <label for="login_gmail">Gmail (optional if logging in by name)</label>
        <input id="login_gmail" type="email" name="gmail" value="" placeholder="e.g. yourname@gmail.com" autocomplete="off" readonly onfocus="this.removeAttribute('readonly');">
        <label for="login_password">Password</label>
        <input id="login_password" type="password" name="password" value="" placeholder="Enter password" autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly');" required>
        <button type="submit">Login</button>
    </form>
    <p>Want to choose department, college &amp; semester first? <a href="register.php">Create full student profile</a></p>
</div>
<?php require 'footer.php'; ?>
