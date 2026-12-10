<?php
require_once 'config.php';
$pageTitle = 'Doubt Discussion Forum';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    verify_csrf();

    $title = trim((string)($_POST['title'] ?? ''));
    $subject = trim((string)($_POST['subject'] ?? ''));
    $semester = (int)($_POST['semester'] ?? 0);
    $collegeId = (int)($_POST['college_id'] ?? 0);
    $body = trim((string)($_POST['body'] ?? ''));

    if ($title === '' || $subject === '' || $body === '') {
        flash('Please enter question title, subject, and details.', 'error');
    } else {
        db()->prepare("
            INSERT INTO forum_questions (user_id, subject, college_id, semester, title, body)
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([
            current_user_id(),
            $subject,
            $collegeId > 0 ? $collegeId : ($_SESSION['user']['college_id'] ?? null),
            max(0, min(8, $semester)),
            $title,
            $body,
        ]);
        $qid = (int)db()->lastInsertId();
        push_notification(null, 'New forum question: ' . $title, 'forum-question.php?id=' . $qid);
        flash('Question posted to the forum!');
        header('Location: forum-question.php?id=' . $qid);
        exit;
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$subject = trim((string)($_GET['subject'] ?? ''));
$colleges = db()->query("SELECT id, name FROM colleges ORDER BY name ASC")->fetchAll();

$sql = "
    SELECT fq.*, u.name AS author_name, c.name AS college_name,
           (SELECT COUNT(*) FROM forum_answers fa WHERE fa.question_id = fq.id) AS answer_count
    FROM forum_questions fq
    JOIN users u ON u.id = fq.user_id
    LEFT JOIN colleges c ON c.id = fq.college_id
    WHERE 1=1
";
$args = [];
if ($q !== '') {
    $sql .= " AND (fq.title LIKE ? OR fq.body LIKE ? OR fq.subject LIKE ?)";
    $args = array_merge($args, ["%$q%", "%$q%", "%$q%"]);
}
if ($subject !== '') {
    $sql .= " AND fq.subject LIKE ?";
    $args[] = "%$subject%";
}
$sql .= " ORDER BY fq.created_at DESC LIMIT 50";
$stmt = db()->prepare($sql);
$stmt->execute($args);
$questions = $stmt->fetchAll();

require 'header.php';
?>
<div class="section-head">
    <div>
        <h1>💬 Doubt Discussion Forum</h1>
        <p class="muted">Ask subject-wise academic questions, help classmates across colleges, and mark helpful answers.</p>
    </div>
</div>

<div class="split">
    <div>
        <form class="panel filter-grid" method="get">
            <div>
                <label>Search questions</label>
                <input name="q" value="<?= e($q) ?>" placeholder="Search topic or keyword...">
            </div>
            <div>
                <label>Subject</label>
                <input name="subject" value="<?= e($subject) ?>" placeholder="e.g. DBMS, CN">
            </div>
            <div class="filter-actions">
                <button type="submit">Filter</button>
                <a class="btn secondary" href="forum.php">Reset</a>
            </div>
        </form>

        <?php if (!$questions): ?>
            <div class="panel">No questions posted yet. Ask the first academic doubt!</div>
        <?php else: ?>
            <?php foreach ($questions as $item): ?>
                <article class="card">
                    <div class="card-top">
                        <div class="badge-group">
                            <span class="tag"><?= e($item['subject']) ?></span>
                            <?php if ((int)$item['semester'] > 0): ?>
                                <span class="tag">Sem <?= (int)$item['semester'] ?></span>
                            <?php endif; ?>
                            <?php if (!empty($item['is_resolved'])): ?>
                                <span class="tag tag-verified">✓ Helpful Answer Marked</span>
                            <?php endif; ?>
                        </div>
                        <span class="muted small">💬 <?= (int)$item['answer_count'] ?> answers</span>
                    </div>
                    <h3><a class="card-title-link" href="forum-question.php?id=<?= (int)$item['id'] ?>"><?= e($item['title']) ?></a></h3>
                    <p class="note-desc"><?= e(strlen($item['body']) > 150 ? substr($item['body'], 0, 147) . '...' : $item['body']) ?></p>
                    <small class="muted">
                        Asked by <b><?= e($item['author_name']) ?></b>
                        <?= !empty($item['college_name']) ? ' · ' . e($item['college_name']) : '' ?>
                        · <?= e(date('d M Y', strtotime($item['created_at']))) ?>
                    </small>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="panel" style="align-self:start">
        <h2>Ask a Doubt</h2>
        <?php if (logged_in()): ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <label>Question Title</label>
                <input name="title" placeholder="e.g. Difference between BCNF and 3NF?" required>

                <label>Subject</label>
                <input name="subject" placeholder="e.g. Database Management Systems" required>

                <div class="split">
                    <div>
                        <label>Semester</label>
                        <select name="semester">
                            <option value="0">Any</option>
                            <?php for ($i = 1; $i <= 8; $i++): ?>
                                <option value="<?= $i ?>"><?= $i ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label>College</label>
                        <select name="college_id">
                            <option value="0">General</option>
                            <?php foreach ($colleges as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <label>Details</label>
                <textarea name="body" placeholder="Describe your doubt clearly..." required></textarea>

                <button type="submit">Post Question</button>
            </form>
        <?php else: ?>
            <p class="muted"><a class="btn" href="login.php?next=forum.php">Login to Ask a Question</a></p>
        <?php endif; ?>
    </div>
</div>

<?php require 'footer.php'; ?>
