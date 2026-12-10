<?php
require_once 'config.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$uid = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_login();
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    $chk = db()->prepare("SELECT id, user_id, stored_name FROM lab_programs WHERE id = ?");
    $chk->execute([$id]);
    $row = $chk->fetch();

    if (!$row) {
        flash('Lab program not found.', 'error');
        header('Location: lab-programs.php');
        exit;
    }

    if ($action === 'like') {
        $exists = db()->prepare("SELECT id FROM lab_program_likes WHERE user_id = ? AND program_id = ?");
        $exists->execute([$uid, $id]);
        if ($exists->fetch()) {
            db()->prepare("DELETE FROM lab_program_likes WHERE user_id = ? AND program_id = ?")->execute([$uid, $id]);
        } else {
            db()->prepare("INSERT INTO lab_program_likes (user_id, program_id) VALUES (?, ?)")->execute([$uid, $id]);
        }
        header('Location: lab-program.php?id=' . $id);
        exit;
    } elseif ($action === 'delete') {
        if ((int)$row['user_id'] === $uid || is_admin()) {
            db()->prepare("DELETE FROM lab_programs WHERE id = ?")->execute([$id]);
            if (!empty($row['stored_name'])) {
                $path = __DIR__ . '/uploads/' . $row['stored_name'];
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            flash('Lab program deleted.');
            header('Location: lab-programs.php');
            exit;
        }
        flash('Permission denied.', 'error');
        header('Location: lab-program.php?id=' . $id);
        exit;
    }
}

$s = db()->prepare("
    SELECT lp.*, COALESCE(NULLIF(lp.uploader_name, ''), u.name) AS uploader,
           (SELECT COUNT(*) FROM lab_program_likes lpl WHERE lpl.program_id = lp.id) AS like_count
    FROM lab_programs lp
    JOIN users u ON u.id = lp.user_id
    WHERE lp.id = ?
");
$s->execute([$id]);
$p = $s->fetch();

if (!$p) {
    flash('Lab program not found.', 'error');
    header('Location: lab-programs.php');
    exit;
}

$isLiked = false;
if (logged_in()) {
    $ls = db()->prepare("SELECT 1 FROM lab_program_likes WHERE user_id = ? AND program_id = ?");
    $ls->execute([$uid, $id]);
    $isLiked = (bool)$ls->fetchColumn();
}

$canEdit = logged_in() && ((int)$p['user_id'] === $uid || is_admin());
$pageTitle = $p['title'];

require 'header.php';
?>
<p><a class="btn secondary" href="lab-programs.php">← Back to Shared Lab Programs</a></p>

<div class="panel">
    <div class="card-top">
        <span class="tag lang-tag"><?= e($p['language']) ?></span>
        <span class="muted small">Shared <?= e(date('d M Y', strtotime($p['created_at']))) ?></span>
    </div>

    <h1><?= e($p['title']) ?></h1>
    <p><b><?= e($p['subject']) ?></b> · <?= e($p['department']) ?> · Semester <?= (int)$p['semester'] ?></p>
    <p class="muted">Shared by <b><?= e($p['uploader']) ?></b>
        <?php if (!empty($p['original_name'])): ?>
            · Attachment: <b><?= e($p['original_name']) ?></b>
        <?php endif; ?>
    </p>

    <?php if (trim((string)$p['aim']) !== ''): ?>
        <div class="notice" style="margin:12px 0">
            <b>Aim:</b> <?= nl2br(e($p['aim'])) ?>
        </div>
    <?php endif; ?>

    <div class="meta-stats detail-stats">
        <span>👍 <?= (int)$p['like_count'] ?> likes</span>
        <span>⬇ <?= (int)$p['download_count'] ?> downloads</span>
    </div>

    <div class="action-bar">
        <a class="btn" href="download-lab.php?id=<?= $id ?>">⬇ Download <?= !empty($p['original_name']) ? 'File' : 'Code' ?></a>
        <button type="button" class="btn secondary" id="copy-code-btn">📋 Copy Code</button>

        <?php if (logged_in()): ?>
            <form method="post" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" name="action" value="like" class="btn secondary <?= $isLiked ? 'is-liked' : '' ?>">
                    <?= $isLiked ? '👍 Liked' : '👍 Like' ?> (<?= (int)$p['like_count'] ?>)
                </button>
            </form>
        <?php endif; ?>

        <?php if ($canEdit): ?>
            <a class="btn secondary" href="share-lab.php?id=<?= $id ?>">✏ Edit</a>
            <form method="post" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" name="action" value="delete" class="btn danger" data-confirm="Delete this lab program permanently?">Delete</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="panel">
    <div class="section-head">
        <h2>Source Code (<?= e($p['language']) ?>)</h2>
    </div>
    <pre id="program-code" class="code-block"><code><?= e($p['code']) ?></code></pre>
</div>

<?php if (trim((string)$p['sample_output']) !== ''): ?>
    <div class="panel">
        <h2>Sample Input / Output</h2>
        <pre class="tool-result"><?= e($p['sample_output']) ?></pre>
    </div>
<?php endif; ?>

<script>
document.getElementById('copy-code-btn').addEventListener('click', async function () {
    const text = document.getElementById('program-code').textContent;
    try {
        await navigator.clipboard.writeText(text);
        this.textContent = '✓ Copied!';
        setTimeout(() => { this.textContent = '📋 Copy Code'; }, 2000);
    } catch (e) {
        alert('Could not copy automatically. Please select the code and press Ctrl+C.');
    }
});
</script>

<?php require 'footer.php'; ?>
