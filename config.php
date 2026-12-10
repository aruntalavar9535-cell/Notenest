<?php
declare(strict_types=1);

session_start();

/* ==============================
   DATABASE CONFIGURATION
============================== */

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'online_notes_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') ?: '');
define('DB_PORT', getenv('DB_PORT') ?: '3307');

/* ==============================
   DATABASE CONNECTION & MIGRATION
============================== */

function init_db(PDO $pdo): void
{
    $sqlFile = __DIR__ . '/database.sql';
    if (!is_file($sqlFile)) {
        return;
    }

    $statements = array_filter(
        array_map('trim', explode(';', (string)file_get_contents($sqlFile)))
    );

    foreach ($statements as $sql) {
        $pdo->exec($sql);
    }
}

function add_column_if_missing(PDO $pdo, string $table, string $column, string $definition): void
{
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
    if (!$stmt->fetch()) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

function ensure_schema(PDO $pdo): void
{
    $hasUsers = $pdo->query("SHOW TABLES LIKE 'users'")->fetch();
    $hasNotes = $pdo->query("SHOW TABLES LIKE 'notes'")->fetch();
    if (!$hasUsers || !$hasNotes) {
        init_db($pdo);
    }

    // Safely run idempotent new tables migration
    foreach (['migrations.sql', 'migrations_study_hub.sql'] as $migName) {
        $migFile = __DIR__ . '/' . $migName;
        if (is_file($migFile)) {
            $lines = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($migFile));
            $stmts = array_filter(array_map('trim', preg_split('/;\s*(?:\R|$)/', (string)$lines) ?: []));
            foreach ($stmts as $sql) {
                if (stripos($sql, 'USE ') === 0) {
                    continue;
                }
                $pdo->exec($sql);
            }
        }
    }

    if ((int)$pdo->query("SELECT COUNT(*) FROM coding_problems")->fetchColumn() === 0) {
        $seedProblems = [
            ['Sum of Two Numbers', 'Python', 'Easy', 'Read two space-separated integers from standard input and print their sum.', "a, b = map(int, input().split())\nprint(a + b)", '[{"input":"3 5","expected":"8"},{"input":"-4 10","expected":"6"},{"input":"100 250","expected":"350"}]'],
            ['Palindrome String Check', 'Python', 'Easy', 'Read a word from standard input and print YES if it is a palindrome, otherwise print NO.', "s = input().strip()\nprint(\"YES\" if s == s[::-1] else \"NO\")", '[{"input":"madam","expected":"YES"},{"input":"notenest","expected":"NO"},{"input":"level","expected":"YES"}]'],
            ['Factorial Calculator', 'Python', 'Medium', 'Read a non-negative integer N from standard input and print N! (factorial of N).', "n = int(input().strip())\nres = 1\nfor i in range(2, n + 1):\n    res *= i\nprint(res)", '[{"input":"5","expected":"120"},{"input":"0","expected":"1"},{"input":"6","expected":"720"}]'],
            ['Largest of Three Numbers', 'C', 'Easy', 'Read three integers from stdin and print the largest integer.', "#include <stdio.h>\nint main() {\n    int a, b, c;\n    scanf(\"%d %d %d\", &a, &b, &c);\n    int m = a > b ? a : b;\n    if (c > m) m = c;\n    printf(\"%d\", m);\n    return 0;\n}", '[{"input":"4 9 2","expected":"9"},{"input":"15 7 15","expected":"15"}]'],
            ['Reverse Array Elements', 'C++', 'Medium', 'Read N followed by N space-separated integers, and print them in reverse order separated by spaces.', "#include <iostream>\n#include <vector>\nusing namespace std;\nint main() {\n    int n;\n    cin >> n;\n    vector<int> a(n);\n    for (int i = 0; i < n; i++) cin >> a[i];\n    for (int i = n - 1; i >= 0; i--) cout << a[i] << (i ? \" \" : \"\");\n    return 0;\n}", '[{"input":"4\n1 2 3 4","expected":"4 3 2 1"}]'],
            ['Even or Odd Checker', 'Java', 'Easy', 'Read an integer from stdin and print EVEN if divisible by 2, else print ODD.', "import java.util.*;\npublic class Main {\n    public static void main(String[] args) {\n        Scanner sc = new Scanner(System.in);\n        int n = sc.nextInt();\n        System.out.println(n % 2 == 0 ? \"EVEN\" : \"ODD\");\n    }\n}", '[{"input":"12","expected":"EVEN"},{"input":"7","expected":"ODD"}]'],
        ];
        $insProb = $pdo->prepare("INSERT INTO coding_problems (title, language, difficulty, description, starter_code, test_cases_json) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($seedProblems as $sp) {
            $insProb->execute($sp);
        }
    }

    // Safely upgrade existing users & notes columns without touching existing data
    add_column_if_missing($pdo, 'users', 'college_id', 'INT DEFAULT NULL AFTER password');
    add_column_if_missing($pdo, 'users', 'preferred_lang', "ENUM('en','kn') NOT NULL DEFAULT 'en' AFTER semester");
    add_column_if_missing($pdo, 'users', 'profile_photo', 'VARCHAR(255) DEFAULT NULL AFTER preferred_lang');

    add_column_if_missing($pdo, 'notes', 'uploader_name', 'VARCHAR(120) DEFAULT NULL AFTER user_id');
    add_column_if_missing($pdo, 'notes', 'college_id', 'INT DEFAULT NULL AFTER uploader_name');
    add_column_if_missing($pdo, 'notes', 'topic', "VARCHAR(150) NOT NULL DEFAULT '' AFTER subject");
    add_column_if_missing($pdo, 'notes', 'resource_type', "ENUM('notes','pyq','important_questions','video') NOT NULL DEFAULT 'notes' AFTER topic");
    add_column_if_missing($pdo, 'notes', 'video_url', 'VARCHAR(500) DEFAULT NULL AFTER resource_type');
    add_column_if_missing($pdo, 'notes', 'exam_year', 'SMALLINT UNSIGNED DEFAULT NULL AFTER semester');
    add_column_if_missing($pdo, 'notes', 'file_hash', 'VARCHAR(64) DEFAULT NULL AFTER file_size');
    add_column_if_missing($pdo, 'notes', 'download_count', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER file_size');
    add_column_if_missing($pdo, 'notes', 'view_count', 'INT UNSIGNED NOT NULL DEFAULT 0 AFTER download_count');
    add_column_if_missing($pdo, 'notes', 'verification_status', "ENUM('pending','verified','rejected') NOT NULL DEFAULT 'verified' AFTER status");
    add_column_if_missing($pdo, 'notes', 'verified_by', 'INT DEFAULT NULL AFTER verification_status');
    add_column_if_missing($pdo, 'notes', 'verified_at', 'TIMESTAMP NULL DEFAULT NULL AFTER verified_by');
    add_column_if_missing($pdo, 'notes', 'rejection_reason', 'VARCHAR(255) DEFAULT NULL AFTER verified_at');

    $statusCol = $pdo->query("SHOW COLUMNS FROM notes LIKE 'status'")->fetch();
    if ($statusCol && stripos((string)($statusCol['Type'] ?? ''), 'rejected') === false) {
        $pdo->exec("ALTER TABLE notes MODIFY COLUMN status ENUM('approved','pending','rejected') NOT NULL DEFAULT 'approved'");
    }

    add_column_if_missing($pdo, 'note_comments', 'author_name', 'VARCHAR(120) DEFAULT NULL AFTER user_id');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS bookmarks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            note_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_bookmark (user_id, note_id),
            CONSTRAINT fk_bookmarks_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_bookmarks_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS note_likes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            note_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_note_like (user_id, note_id),
            CONSTRAINT fk_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_likes_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS note_ratings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            note_id INT NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_note_rating (user_id, note_id),
            CONSTRAINT fk_ratings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_ratings_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS note_comments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            note_id INT NOT NULL,
            user_id INT NOT NULL,
            author_name VARCHAR(120) DEFAULT NULL,
            comment TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_comments_note FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
            CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lab_programs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            uploader_name VARCHAR(120) DEFAULT NULL,
            title VARCHAR(200) NOT NULL,
            subject VARCHAR(150) NOT NULL,
            language VARCHAR(40) NOT NULL,
            semester TINYINT UNSIGNED NOT NULL,
            department VARCHAR(120) NOT NULL,
            aim TEXT,
            code MEDIUMTEXT NOT NULL,
            sample_output TEXT,
            original_name VARCHAR(255) DEFAULT NULL,
            stored_name VARCHAR(255) DEFAULT NULL,
            download_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            CONSTRAINT fk_lab_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_lab_search (subject, language, semester)
        )
    ");
    add_column_if_missing($pdo, 'lab_programs', 'uploader_name', 'VARCHAR(120) DEFAULT NULL AFTER user_id');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lab_program_likes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            program_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_lab_like (user_id, program_id),
            CONSTRAINT fk_lab_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_lab_likes_program FOREIGN KEY (program_id) REFERENCES lab_programs(id) ON DELETE CASCADE
        )
    ");
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsnBase = 'mysql:host=' . DB_HOST .
                   ';port=' . DB_PORT .
                   ';charset=utf8mb4';

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ];

        try {
            $pdo = new PDO(
                $dsnBase . ';dbname=' . DB_NAME,
                DB_USER,
                DB_PASS,
                $options
            );
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1049 && strpos($e->getMessage(), '[1049]') === false) {
                die("Database Connection Failed: " . $e->getMessage());
            }

            try {
                $bootstrap = new PDO($dsnBase, DB_USER, DB_PASS, $options);
                init_db($bootstrap);
                $pdo = new PDO(
                    $dsnBase . ';dbname=' . DB_NAME,
                    DB_USER,
                    DB_PASS,
                    $options
                );
            } catch (PDOException $initEx) {
                die("Database Connection Failed: " . $initEx->getMessage());
            }
        }

        ensure_schema($pdo);
    }

    return $pdo;
}

/* ==============================
   SECURITY / HTML ESCAPING
============================== */

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* ==============================
   USER AUTHENTICATION
============================== */

function logged_in(): bool
{
    return !empty($_SESSION['user']['id']);
}

function require_login(): void
{
    if (!logged_in()) {
        $next = trim((string)($_SERVER['REQUEST_URI'] ?? 'index.php'));
        flash('Please log in to access this feature.', 'error');
        header('Location: login.php?next=' . urlencode($next));
        exit;
    }
}

function current_user_id(): int
{
    return (int)($_SESSION['user']['id'] ?? 0);
}

function student_display_name(): string
{
    return (string)($_SESSION['user']['name'] ?? 'Student');
}

function is_admin(): bool
{
    return logged_in() && (($_SESSION['user']['role'] ?? 'student') === 'admin');
}

function require_admin(): void
{
    require_login();
    $s = db()->prepare("SELECT role FROM users WHERE id = ?");
    $s->execute([current_user_id()]);
    $role = $s->fetchColumn();
    if ($role) {
        $_SESSION['user']['role'] = $role;
    }
    if ($role !== 'admin') {
        flash('Admin access required.', 'error');
        header('Location: index.php');
        exit;
    }
}

/* ==============================
   LANGUAGE SUPPORT (EN / KN)
============================== */

if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'kn'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
    if (logged_in()) {
        $_SESSION['user']['preferred_lang'] = $_GET['lang'];
        db()->prepare("UPDATE users SET preferred_lang = ? WHERE id = ?")->execute([$_GET['lang'], current_user_id()]);
    }
}

function current_lang(): string
{
    $lang = (string)($_SESSION['lang'] ?? $_SESSION['user']['preferred_lang'] ?? 'en');
    return $lang === 'kn' ? 'kn' : 'en';
}

function t(string $key): string
{
    $dict = [
        'nav_home' => ['en' => 'Home', 'kn' => 'ಮುಖಪುಟ'],
        'nav_browse' => ['en' => 'Browse Notes', 'kn' => 'ಟಿಪ್ಪಣಿಗಳು'],
        'nav_upload' => ['en' => 'Upload', 'kn' => 'ಅಪ್‌ಲೋಡ್'],
        'nav_offline' => ['en' => 'My Offline Notes', 'kn' => 'ಆಫ್‌ಲೈನ್ ಟಿಪ್ಪಣಿಗಳು'],
        'nav_ai' => ['en' => 'AI Assistant', 'kn' => 'AI ಸಹಾಯಕ'],
        'nav_quiz' => ['en' => 'Quizzes', 'kn' => 'ರಸಪ್ರಶ್ನೆ'],
        'nav_forum' => ['en' => 'Doubt Forum', 'kn' => 'ಸಂದೇಹ ವೇದಿಕೆ'],
        'nav_chat' => ['en' => 'Student Chat', 'kn' => 'ವಿದ್ಯಾರ್ಥಿ ಚಾಟ್'],
        'nav_study_hub' => ['en' => 'Smart Study Hub', 'kn' => 'ಸ್ಮಾರ್ಟ್ ಸ್ಟಡಿ ಹಬ್'],
        'nav_labs' => ['en' => 'Shared Labs', 'kn' => 'ಲ್ಯಾಬ್ ಪ್ರೋಗ್ರಾಂಗಳು'],
        'nav_lab_demos' => ['en' => 'Lab Demos', 'kn' => 'ಲ್ಯಾಬ್ ಡೆಮೊ'],
        'nav_dashboard' => ['en' => 'Progress', 'kn' => 'ಪ್ರಗತಿ'],
        'hero_title' => ['en' => 'Share Knowledge. Learn Together.', 'kn' => 'ಜ್ಞಾನ ಹಂಚಿಕೊಳ್ಳಿ. ಒಟ್ಟಿಗೆ ಕಲಿಯಿರಿ.'],
        'search_placeholder' => ['en' => 'Search notes, PYQs, subjects, topics, or colleges...', 'kn' => 'ಟಿಪ್ಪಣಿಗಳು, ವಿಷಯಗಳು, ಪ್ರಶ್ನೆ ಪತ್ರಿಕೆಗಳನ್ನು ಹುಡುಕಿ...'],
        'search_btn' => ['en' => 'Search', 'kn' => 'ಹುಡುಕಿ'],
    ];
    $lang = current_lang();
    return $dict[$key][$lang] ?? $dict[$key]['en'] ?? $key;
}

/* ==============================
   FLASH MESSAGE
============================== */

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function show_flash(): void
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="alert ' . e($f['type']) . '">' . e($f['message']) . '</div>';
    }
}

/* ==============================
   CSRF & UPLOAD HELPERS
============================== */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($contentLength > 0 && empty($_POST) && empty($_FILES)) {
            flash(
                'Upload too large (' . format_bytes($contentLength) . '). Server POST limit is ' . ini_get('post_max_size') . '.',
                'error'
            );
            $target = trim((string)($_SERVER['REQUEST_URI'] ?? 'index.php'));
            if ($target === '' || preg_match('/[\r\n]/', $target)) {
                $target = 'index.php';
            }
            header('Location: ' . $target);
            exit;
        }

        $sessionToken = $_SESSION['csrf'] ?? '';
        $formToken = $_POST['csrf'] ?? '';
        if (!is_string($formToken) || !hash_equals($sessionToken, $formToken)) {
            http_response_code(419);
            exit('Invalid form token. Refresh and try again.');
        }
    }
}

function ini_to_bytes(string $val): int
{
    $val = trim($val);
    if ($val === '' || $val === '0' || $val === '-1') {
        return PHP_INT_MAX;
    }
    $num = (int)$val;
    $unit = strtolower(substr($val, -1));
    if ($unit === 'g') {
        return $num * 1024 * 1024 * 1024;
    }
    if ($unit === 'm') {
        return $num * 1024 * 1024;
    }
    if ($unit === 'k') {
        return $num * 1024;
    }
    return $num;
}

function max_upload_bytes(int $appLimitMb = 100): int
{
    $appLimit = $appLimitMb * 1024 * 1024;
    $iniUpload = ini_to_bytes((string)ini_get('upload_max_filesize'));
    $iniPost = ini_to_bytes((string)ini_get('post_max_size'));
    return max(1024 * 1024, min($appLimit, $iniUpload, $iniPost));
}

function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

/* ==============================
   NOTES, AUDIT & NOTIFICATIONS
============================== */

function resource_types(): array
{
    return [
        'notes' => 'Study Notes',
        'pyq' => 'Previous Year Paper (PYQ)',
        'important_questions' => 'Important Exam Questions',
        'video' => 'Video Tutorial Link',
    ];
}

function resource_type_label(string $type): string
{
    $map = resource_types();
    return $map[$type] ?? 'Study Notes';
}

function log_note_audit(int $noteId, ?int $actorId, string $action, string $details = ''): void
{
    db()->prepare("INSERT INTO note_audit_logs (note_id, actor_id, action, details) VALUES (?, ?, ?, ?)")
        ->execute([$noteId, $actorId, $action, $details]);
}

function push_notification(?int $userId, string $title, string $link = ''): void
{
    db()->prepare("INSERT INTO notifications (user_id, title, link) VALUES (?, ?, ?)")
        ->execute([$userId, $title, $link]);
}

function note_stats_columns(): string
{
    return "(SELECT COUNT(*) FROM note_likes nl WHERE nl.note_id = n.id) AS like_count,
            (SELECT COUNT(*) FROM note_ratings nr WHERE nr.note_id = n.id) AS rating_count,
            (SELECT COALESCE(ROUND(AVG(nr.rating), 1), 0) FROM note_ratings nr WHERE nr.note_id = n.id) AS avg_rating,
            (SELECT COUNT(*) FROM note_comments nc WHERE nc.note_id = n.id) AS comment_count";
}

function user_bookmark_ids(): array
{
    if (!logged_in()) {
        return [];
    }
    $s = db()->prepare("SELECT note_id FROM bookmarks WHERE user_id = ?");
    $s->execute([current_user_id()]);
    $ids = [];
    foreach ($s->fetchAll() as $row) {
        $ids[(int)$row['note_id']] = true;
    }
    return $ids;
}

function render_note_card(array $n, array $savedIds = []): void
{
    $id = (int)$n['id'];
    $isSaved = isset($savedIds[$id]);
    $avgRating = (float)($n['avg_rating'] ?? 0);
    $ratingCount = (int)($n['rating_count'] ?? 0);
    $likeCount = (int)($n['like_count'] ?? 0);
    $downloads = (int)($n['download_count'] ?? 0);
    $views = (int)($n['view_count'] ?? 0);
    $verStatus = (string)($n['verification_status'] ?? 'verified');
    $resType = (string)($n['resource_type'] ?? 'notes');
    $desc = trim((string)($n['description'] ?? ''));
    if (strlen($desc) > 105) {
        $desc = substr($desc, 0, 102) . '...';
    }
    ?>
    <article class="card note-card">
        <div class="card-top">
            <div class="badge-group">
                <span class="tag"><?= e($n['file_type']) ?></span>
                <?php if ($verStatus === 'verified'): ?>
                    <span class="tag tag-verified" title="Verified by Admin">✓ Verified</span>
                <?php elseif ($verStatus === 'pending'): ?>
                    <span class="tag tag-warn">Pending Review</span>
                <?php endif; ?>
                <?php if ($resType !== 'notes'): ?>
                    <span class="tag tag-purple"><?= e(resource_type_label($resType)) ?></span>
                <?php endif; ?>
                <span class="tag tag-offline hidden" data-offline-badge="<?= $id ?>">Saved Offline</span>
            </div>
            <?php if (logged_in()): ?>
                <form method="post" action="note-action.php" class="inline-form">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="bookmark">
                    <input type="hidden" name="note_id" value="<?= $id ?>">
                    <input type="hidden" name="redirect" value="<?= e($_SERVER['REQUEST_URI'] ?? 'notes.php') ?>">
                    <button type="submit" class="icon-btn <?= $isSaved ? 'active' : '' ?>" title="<?= $isSaved ? 'Remove bookmark' : 'Save note' ?>">
                        <?= $isSaved ? '★ Saved' : '☆ Save' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
        <h3><a class="card-title-link" href="note.php?id=<?= $id ?>"><?= e($n['title']) ?></a></h3>
        <p class="subject-line"><b><?= e($n['subject']) ?></b><?= !empty($n['topic']) ? ' · ' . e($n['topic']) : '' ?></p>
        <p class="muted small">
            <?= e($n['department']) ?> · Sem <?= (int)$n['semester'] ?>
            <?= !empty($n['college_name']) ? ' · ' . e($n['college_name']) : '' ?>
        </p>
        <?php if ($desc !== ''): ?>
            <p class="note-desc"><?= e($desc) ?></p>
        <?php endif; ?>
        <div class="meta-stats">
            <span>⭐ <?= $ratingCount > 0 ? number_format($avgRating, 1) . " ({$ratingCount})" : 'New' ?></span>
            <span>👍 <?= $likeCount ?></span>
            <span>👁 <?= $views ?></span>
            <span>⬇ <?= $downloads ?></span>
        </div>
        <small class="muted">By <?= e($n['uploader']) ?> · <?= e(date('d M Y', strtotime($n['created_at']))) ?></small>
        <div class="card-actions">
            <a class="btn" href="note.php?id=<?= $id ?>">View</a>
            <a class="btn secondary" href="download.php?id=<?= $id ?>">Download</a>
        </div>
    </article>
    <?php
}

/* ==============================
   LAB PROGRAMS HELPERS
============================== */

function lab_languages(): array
{
    return [
        'C' => 'c',
        'C++' => 'cpp',
        'Java' => 'java',
        'Python' => 'py',
        'HTML/CSS' => 'html',
        'JavaScript' => 'js',
        'PHP' => 'php',
        'SQL' => 'sql',
        'Other' => 'txt',
    ];
}

function lab_extension_for(string $language): string
{
    $map = lab_languages();
    return $map[$language] ?? 'txt';
}

function render_lab_card(array $p): void
{
    $id = (int)$p['id'];
    $aim = trim((string)($p['aim'] ?? ''));
    if (strlen($aim) > 105) {
        $aim = substr($aim, 0, 102) . '...';
    }
    ?>
    <article class="card note-card">
        <div class="card-top">
            <span class="tag lang-tag"><?= e($p['language']) ?></span>
            <?php if (!empty($p['original_name'])): ?>
                <span class="muted small">📎 File attached</span>
            <?php endif; ?>
        </div>
        <h3><a class="card-title-link" href="lab-program.php?id=<?= $id ?>"><?= e($p['title']) ?></a></h3>
        <p class="subject-line"><b><?= e($p['subject']) ?></b></p>
        <p class="muted small"><?= e($p['department']) ?> · Semester <?= (int)$p['semester'] ?></p>
        <?php if ($aim !== ''): ?>
            <p class="note-desc"><?= e($aim) ?></p>
        <?php endif; ?>
        <div class="meta-stats">
            <span>👍 <?= (int)($p['like_count'] ?? 0) ?></span>
            <span>⬇ <?= (int)($p['download_count'] ?? 0) ?></span>
        </div>
        <small class="muted">By <?= e($p['uploader']) ?> · <?= e(date('d M Y', strtotime($p['created_at']))) ?></small>
        <div class="card-actions">
            <a class="btn" href="lab-program.php?id=<?= $id ?>">View Code</a>
            <a class="btn secondary" href="download-lab.php?id=<?= $id ?>">Download</a>
        </div>
    </article>
    <?php
}

function delete_profile_photo(?string $filename): void
{
    if (!$filename) {
        return;
    }
    $path = __DIR__ . '/uploads/avatars/' . basename($filename);
    if (is_file($path)) {
        @unlink($path);
    }
}

function save_profile_photo(array $file, int $userId, ?string &$error = null): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || empty($file['name'])) {
        return null;
    }
    $allowed = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    $mime = is_file($file['tmp_name']) ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';

    if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 3 * 1024 * 1024 || !isset($allowed[$ext]) || $mime !== $allowed[$ext]) {
        $error = 'Profile photo must be a JPG, PNG, or WEBP image (max 3 MB).';
        return null;
    }

    $dir = __DIR__ . '/uploads/avatars';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $stored = 'avatar_' . $userId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        $error = 'Unable to save profile photo. Check uploads folder permissions.';
        return null;
    }

    return $stored;
}

function render_avatar(?string $photo, string $name, string $sizeClass = 'avatar-sm'): string
{
    $clean = $photo ? basename($photo) : '';
    if ($clean !== '' && is_file(__DIR__ . '/uploads/avatars/' . $clean)) {
        return '<img class="avatar ' . e($sizeClass) . '" src="uploads/avatars/' . e($clean) . '" alt="' . e($name) . '">';
    }
    $initial = strtoupper(substr(trim($name) !== '' ? trim($name) : 'S', 0, 1));
    return '<span class="avatar avatar-initials ' . e($sizeClass) . '" aria-hidden="true">' . e($initial) . '</span>';
}

function chat_rooms(): array
{
    return [
        'general' => 'General Study Chat',
        'exam-prep' => 'Exam Prep & PYQs',
        'lab-help' => 'Lab Programs Help',
        'sem-1-4' => 'Semesters 1–4',
        'sem-5-8' => 'Semesters 5–8',
    ];
}

function record_study_activity(int $userId, string $type, string $subject = '', int $minutes = 0): void
{
    if ($userId <= 0) {
        return;
    }
    db()->prepare("
        INSERT INTO study_activity_logs (user_id, activity_type, subject, activity_date, minutes_spent)
        VALUES (?, ?, ?, CURDATE(), ?)
    ")->execute([$userId, $type, $subject, max(0, $minutes)]);
}
