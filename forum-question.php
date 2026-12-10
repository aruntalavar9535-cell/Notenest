<?php
require_once 'config.php';

$qid = (int)($_GET['id'] ?? $_POST['question_id'] ?? 0);
$s = db()->prepare("
    SELECT fq.*, u.name AS author_name, c.name AS college_name
    FROM forum_questions fq
    JOIN users u ON u.id = fq.user_id
    LEFT JOIN colleges c ON c.id = fq.college_id
    WHERE fq.id = ?
");
$s->execute([$qid]);
$q = $s->fetch();

if (!$q) {
    flash('Question not found.', 'error');
    header('Location: forum.php');
    exit;
}

$uid = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'answer') {
        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '') {
            flash('Answer cannot be empty.', 'error');
        } else {
            db()->prepare("INSERT INTO forum_answers (question_id, user_id, body) VALUES (?, ?, ?)")
                ->execute([$qid, $uid, $body]);
            flash('Answer posted.');
        }
    } elseif ($action === 'reply') {
        $aid = (int)($_POST['answer_id'] ?? 0);
        $body = trim((string)($_POST['body'] ?? ''));
        if ($body !== '' && $aid > 0) {
            db()->prepare("INSERT INTO forum_replies (answer_id, user_id, body) VALUES (?, ?, ?)")
                ->execute([$aid, $uid, $body]);
            flash('Reply added.');
        }
    } elseif ($action === 'mark_helpful') {
        $aid = (int)($_POST['answer_id'] ?? 0);
        if ((int)$q['user_id'] === $uid || is_admin()) {
            db()->prepare("UPDATE forum_answers SET is_helpful = IF(is_helpful = 1, 0, 1) WHERE id = ? AND question_id = ?")
                ->execute([$aid, $qid]);
            $hasHelpful = (int)db()->query("SELECT COUNT(*) FROM forum_answers WHERE question_id = {$qid} AND is_helpful = 1")->fetchColumn();
            db()->prepare("UPDATE forum_questions SET is_resolved = ? WHERE id = ?")
                ->execute([$hasHelpful > 0 ? 1 : 0, $qid]);
            flash('Updated helpful answer status.');
        }
    } elseif ($action === 'delete_question') {
        if ((int)$q['user_id'] === $uid || is_admin()) {
            db()->prepare("DELETE FROM forum_questions WHERE id = ?")->execute([$qid]);
            flash('Question deleted.');
            header('Location: forum.php');
            exit;
        }
    } elseif ($action === 'delete_answer') {
        $aid = (int)($_POST['answer_id'] ?? 0);
        $as = db()->prepare("SELECT user_id FROM forum_answers WHERE id = ? AND question_id = ?");
        $as->execute([$aid, $qid]);
        $ansOwner = (int)$as->fetchColumn();
        if ($ansOwner === $uid || is_admin()) {
            db()->prepare("DELETE FROM forum_answers WHERE id = ?")->execute([$aid]);
            flash('Answer deleted.');
        }
    }

    header('Location: forum-question.php?id=' . $qid);
    exit;
}

$ansStmt = db()->prepare("
    SELECT fa.*, u.name AS author_name, u.role AS author_role
    FROM forum_answers fa
    JOIN users u ON u.id = fa.user_id
    WHERE fa.question_id = ?
    ORDER BY fa.is_helpful DESC, fa.created_at ASC
");
$ansStmt->execute([$qid]);
$answers = $ansStmt->fetchAll();

$repliesByAnswer = [];
if ($answers) {
    $repStmt = db()->prepare("
        SELECT fr.*, u.name AS author_name
        FROM forum_replies fr
        JOIN users u ON u.id = fr.user_id
        JOIN forum_answers fa ON fa.id = fr.answer_id
        WHERE fa.question_id = ?
        ORDER BY fr.created_at ASC
    ");
    $repStmt->execute([$qid]);
    foreach ($repStmt->fetchAll() as $rep) {
        $repliesByAnswer[(int)$rep['answer_id']][] = $rep;
    }
}

$pageTitle = $q['title'];
require 'header.php';
?>
<p><a class="btn secondary" href="forum.php">← Back to Doubt Forum</a></p>

<div class="panel">
    <div class="card-top">
        <div class="badge-group">
            <span class="tag"><?= e($q['subject']) ?></span>
            <?php if ((int)$q['semester'] > 0): ?>
                <span class="tag">Sem <?= (int)$q['semester'] ?></span>
            <?php endif; ?>
            <?php if (!empty($q['is_resolved'])): ?>
                <span class="tag tag-verified">✓ Resolved</span>
            <?php endif; ?>
        </div>
        <?php if (logged_in() && ((int)$q['user_id'] === $uid || is_admin())): ?>
            <form method="post" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete_question">
                <button type="submit" class="mini-btn danger" data-confirm="Delete this question?">Delete Question</button>
            </form>
        <?php endif; ?>
    </div>

    <h1><?= e($q['title']) ?></h1>
    <p><?= nl2br(e($q['body'])) ?></p>
    <p class="muted small">
        Asked by <b><?= e($q['author_name']) ?></b>
        <?= !empty($q['college_name']) ? ' · ' . e($q['college_name']) : '' ?>
        · <?= e(date('d M Y, h:i A', strtotime($q['created_at']))) ?>
    </p>
</div>

<div class="panel">
    <h2>Answers (<?= count($answers) ?>)</h2>

    <?php if (!$answers): ?>
        <p class="muted">No answers yet. Share your explanation below!</p>
    <?php else: ?>
        <div class="comment-list">
            <?php foreach ($answers as $a): ?>
                <div class="comment-item <?= !empty($a['is_helpful']) ? 'answer-helpful' : '' ?>">
                    <div class="comment-head">
                        <div>
                            <b><?= e($a['author_name']) ?></b>
                            <?php if ($a['author_role'] === 'admin'): ?>
                                <span class="tag">Admin</span>
                            <?php endif; ?>
                            <?php if (!empty($a['is_helpful'])): ?>
                                <span class="tag tag-verified">✓ Helpful Answer</span>
                            <?php endif; ?>
                            <span class="muted small">· <?= e(date('d M Y, h:i A', strtotime($a['created_at']))) ?></span>
                        </div>
                        <div class="admin-actions">
                            <?php if (logged_in() && ((int)$q['user_id'] === $uid || is_admin())): ?>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="mark_helpful">
                                    <input type="hidden" name="answer_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="mini-btn <?= !empty($a['is_helpful']) ? 'secondary' : '' ?>">
                                        <?= !empty($a['is_helpful']) ? 'Unmark Helpful' : '✓ Mark Helpful' ?>
                                    </button>
                                </form>
                            <?php endif; ?>
                            <?php if (logged_in() && ((int)$a['user_id'] === $uid || is_admin())): ?>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="delete_answer">
                                    <input type="hidden" name="answer_id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="mini-btn danger" data-confirm="Delete this answer?">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="comment-body"><?= nl2br(e($a['body'])) ?></p>

                    <?php $reps = $repliesByAnswer[(int)$a['id']] ?? []; ?>
                    <?php if ($reps): ?>
                        <div class="reply-list">
                            <?php foreach ($reps as $r): ?>
                                <div class="reply-item small">
                                    <b><?= e($r['author_name']) ?>:</b> <?= e($r['body']) ?>
                                    <span class="muted">· <?= e(date('d M, h:i A', strtotime($r['created_at']))) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (logged_in()): ?>
                        <form method="post" class="reply-form">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="reply">
                            <input type="hidden" name="answer_id" value="<?= (int)$a['id'] ?>">
                            <input name="body" placeholder="Add a reply..." required>
                            <button type="submit" class="mini-btn secondary">Reply</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <hr>
    <?php if (logged_in()): ?>
        <h3>Post Your Answer</h3>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="answer">
            <textarea name="body" placeholder="Write a helpful explanation..." required></textarea>
            <button type="submit">Post Answer</button>
        </form>
    <?php else: ?>
        <p class="muted"><a class="btn" href="login.php?next=<?= e(urlencode('forum-question.php?id=' . $qid)) ?>">Login to Answer</a></p>
    <?php endif; ?>
</div>

<?php require 'footer.php'; ?>
