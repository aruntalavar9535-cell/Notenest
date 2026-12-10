<?php
require_once 'config.php';
require_admin();

$pageTitle = 'Admin Dashboard';
$uid = current_user_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'verify_note') {
        $noteId = (int)($_POST['note_id'] ?? 0);
        db()->prepare("
            UPDATE notes
            SET status = 'approved', verification_status = 'verified', verified_by = ?, verified_at = NOW(), rejection_reason = NULL
            WHERE id = ?
        ")->execute([$uid, $noteId]);
        log_note_audit($noteId, $uid, 'verified', 'Approved and marked Verified');
        $title = (string)db()->query("SELECT title FROM notes WHERE id = {$noteId}")->fetchColumn();
        if ($title !== '') {
            push_notification(null, 'Verified Note: ' . $title, 'note.php?id=' . $noteId);
        }
        flash('Note approved and marked Verified.');
    } elseif ($action === 'reject_note') {
        $noteId = (int)($_POST['note_id'] ?? 0);
        $reason = trim((string)($_POST['rejection_reason'] ?? 'Rejected by moderator'));
        if ($reason === '') {
            $reason = 'Rejected by moderator';
        }
        db()->prepare("
            UPDATE notes
            SET status = 'rejected', verification_status = 'rejected', rejection_reason = ?
            WHERE id = ?
        ")->execute([$reason, $noteId]);
        log_note_audit($noteId, $uid, 'rejected', $reason);
        flash('Note rejected.');
    } elseif ($action === 'pending_note') {
        $noteId = (int)($_POST['note_id'] ?? 0);
        db()->prepare("UPDATE notes SET status = 'pending', verification_status = 'pending' WHERE id = ?")->execute([$noteId]);
        log_note_audit($noteId, $uid, 'pending', 'Moved to pending review');
        flash('Note moved to pending review.');
    } elseif ($action === 'delete_note') {
        $noteId = (int)($_POST['note_id'] ?? 0);
        $ns = db()->prepare("SELECT stored_name FROM notes WHERE id = ?");
        $ns->execute([$noteId]);
        $stored = $ns->fetchColumn();
        if ($stored !== false) {
            db()->prepare("DELETE FROM notes WHERE id = ?")->execute([$noteId]);
            $path = __DIR__ . '/uploads/' . $stored;
            if (is_file($path)) {
                @unlink($path);
            }
            flash('Note deleted.');
        }
    } elseif ($action === 'resolve_report' || $action === 'dismiss_report') {
        $repId = (int)($_POST['report_id'] ?? 0);
        $st = $action === 'resolve_report' ? 'resolved' : 'dismissed';
        db()->prepare("UPDATE note_reports SET status = ? WHERE id = ?")->execute([$st, $repId]);
        flash('Report marked ' . $st . '.');
    } elseif ($action === 'add_college') {
        $cname = trim((string)($_POST['name'] ?? ''));
        $univ = trim((string)($_POST['university'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        if ($cname !== '') {
            try {
                db()->prepare("INSERT INTO colleges (name, university, city) VALUES (?, ?, ?)")
                    ->execute([$cname, $univ, $city]);
                flash('College added.');
            } catch (PDOException $e) {
                flash('College already exists.', 'error');
            }
        }
    } elseif ($action === 'delete_college') {
        $cid = (int)($_POST['college_id'] ?? 0);
        db()->prepare("UPDATE users SET college_id = NULL WHERE college_id = ?")->execute([$cid]);
        db()->prepare("UPDATE notes SET college_id = NULL WHERE college_id = ?")->execute([$cid]);
        db()->prepare("DELETE FROM colleges WHERE id = ?")->execute([$cid]);
        flash('College removed.');
    } elseif ($action === 'add_subject') {
        $sname = trim((string)($_POST['name'] ?? ''));
        $dept = trim((string)($_POST['department'] ?? ''));
        $sem = (int)($_POST['semester'] ?? 0);
        if ($sname !== '' && $dept !== '' && $sem >= 1 && $sem <= 8) {
            try {
                db()->prepare("INSERT INTO subjects (name, department, semester) VALUES (?, ?, ?)")
                    ->execute([$sname, $dept, $sem]);
                flash('Subject added.');
            } catch (PDOException $e) {
                flash('Subject already exists.', 'error');
            }
        }
    } elseif ($action === 'delete_subject') {
        $sid = (int)($_POST['subject_id'] ?? 0);
        db()->prepare("DELETE FROM subjects WHERE id = ?")->execute([$sid]);
        flash('Subject removed.');
    } elseif ($action === 'toggle_role') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === $uid) {
            flash('You cannot change your own role here.', 'error');
        } else {
            $rs = db()->prepare("SELECT role FROM users WHERE id = ?");
            $rs->execute([$targetId]);
            $curRole = $rs->fetchColumn();
            if ($curRole !== false) {
                $nextRole = $curRole === 'admin' ? 'student' : 'admin';
                db()->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$nextRole, $targetId]);
                flash('User role updated to ' . $nextRole . '.');
            }
        }
    } elseif ($action === 'delete_user') {
        $targetId = (int)($_POST['user_id'] ?? 0);
        if ($targetId === $uid) {
            flash('You cannot delete your own account while signed in.', 'error');
        } else {
            $files = db()->prepare("SELECT stored_name FROM notes WHERE user_id = ?");
            $files->execute([$targetId]);
            foreach ($files->fetchAll() as $f) {
                $path = __DIR__ . '/uploads/' . $f['stored_name'];
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            $labFiles = db()->prepare("SELECT stored_name FROM lab_programs WHERE user_id = ? AND stored_name IS NOT NULL");
            $labFiles->execute([$targetId]);
            foreach ($labFiles->fetchAll() as $lf) {
                $path = __DIR__ . '/uploads/' . $lf['stored_name'];
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            $uPhotoStmt = db()->prepare("SELECT profile_photo FROM users WHERE id = ?");
            $uPhotoStmt->execute([$targetId]);
            $uPhoto = $uPhotoStmt->fetchColumn();
            if (is_string($uPhoto) && $uPhoto !== '') {
                delete_profile_photo($uPhoto);
            }
            db()->prepare("DELETE FROM users WHERE id = ?")->execute([$targetId]);
            flash('User and their shared materials deleted.');
        }
    } elseif ($action === 'delete_forum_question') {
        $fqid = (int)($_POST['question_id'] ?? 0);
        db()->prepare("DELETE FROM forum_questions WHERE id = ?")->execute([$fqid]);
        flash('Forum thread deleted.');
    } elseif ($action === 'add_syllabus_unit') {
        $sub = trim((string)($_POST['subject'] ?? ''));
        $dept = trim((string)($_POST['department'] ?? 'CSE'));
        $sem = max(1, min(8, (int)($_POST['semester'] ?? 5)));
        $unum = max(1, min(12, (int)($_POST['unit_number'] ?? 1)));
        $utitle = trim((string)($_POST['unit_title'] ?? ''));
        $topics = trim((string)($_POST['topics'] ?? ''));
        if ($sub !== '' && $utitle !== '') {
            try {
                db()->prepare("INSERT INTO syllabus_units (subject, department, semester, unit_number, unit_title, topics) VALUES (?, ?, ?, ?, ?, ?)")
                    ->execute([$sub, $dept, $sem, $unum, $utitle, $topics]);
                flash('Syllabus unit added.');
            } catch (PDOException $e) {
                flash('Duplicate unit number for this subject.', 'error');
            }
        }
    } elseif ($action === 'delete_syllabus_unit') {
        db()->prepare("DELETE FROM syllabus_units WHERE id = ?")->execute([(int)($_POST['unit_id'] ?? 0)]);
        flash('Syllabus unit removed.');
    } elseif ($action === 'add_mock_question') {
        $sub = trim((string)($_POST['subject'] ?? ''));
        $qtype = ($_POST['q_type'] ?? 'mcq') === 'descriptive' ? 'descriptive' : 'mcq';
        $marks = max(1, min(15, (int)($_POST['marks'] ?? 2)));
        $question = trim((string)($_POST['question'] ?? ''));
        $opts = array_values(array_filter(array_map('trim', [
            $_POST['opt_0'] ?? '',
            $_POST['opt_1'] ?? '',
            $_POST['opt_2'] ?? '',
            $_POST['opt_3'] ?? '',
        ]), fn($x) => $x !== ''));
        $correctIdx = max(0, min(3, (int)($_POST['correct_index'] ?? 0)));
        $kw = trim((string)($_POST['keywords'] ?? ''));
        $exp = trim((string)($_POST['explanation'] ?? ''));
        if ($sub !== '' && $question !== '') {
            db()->prepare("INSERT INTO mock_questions (subject, q_type, marks, question, options_json, correct_index, keywords, explanation) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$sub, $qtype, $marks, $question, $qtype === 'mcq' ? json_encode($opts) : null, $correctIdx, $kw, $exp]);
            flash('Mock exam question added.');
        }
    } elseif ($action === 'delete_mock_question') {
        db()->prepare("DELETE FROM mock_questions WHERE id = ?")->execute([(int)($_POST['mq_id'] ?? 0)]);
        flash('Mock question deleted.');
    } elseif ($action === 'add_model_answer') {
        $sub = trim((string)($_POST['subject'] ?? ''));
        $marks = in_array((int)($_POST['marks'] ?? 5), [2, 5, 10], true) ? (int)$_POST['marks'] : 5;
        $q = trim((string)($_POST['question'] ?? ''));
        $ans = trim((string)($_POST['model_answer'] ?? ''));
        $kc = trim((string)($_POST['key_concepts'] ?? ''));
        if ($sub !== '' && $q !== '' && $ans !== '') {
            db()->prepare("INSERT INTO model_answers (subject, marks, question, model_answer, key_concepts, created_by) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$sub, $marks, $q, $ans, $kc, $uid]);
            flash('Verified model answer added.');
        }
    } elseif ($action === 'delete_model_answer') {
        db()->prepare("DELETE FROM model_answers WHERE id = ?")->execute([(int)($_POST['ma_id'] ?? 0)]);
        flash('Model answer deleted.');
    }

    header('Location: admin.php');
    exit;
}

$verFilter = (string)($_GET['ver'] ?? 'all');
if (!in_array($verFilter, ['all', 'pending', 'verified', 'rejected'], true)) {
    $verFilter = 'all';
}

$stats = db()->query("
    SELECT
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM colleges) AS total_colleges,
        (SELECT COUNT(*) FROM notes WHERE verification_status = 'verified') AS verified_notes,
        (SELECT COUNT(*) FROM notes WHERE verification_status = 'pending') AS pending_notes,
        (SELECT COUNT(*) FROM notes WHERE verification_status = 'rejected') AS rejected_notes,
        (SELECT COALESCE(SUM(download_count), 0) FROM notes) AS total_downloads,
        (SELECT COALESCE(SUM(view_count), 0) FROM notes) AS total_views,
        (SELECT COUNT(*) FROM note_reports WHERE status = 'open') AS open_reports,
        (SELECT COUNT(*) FROM quiz_attempts) AS total_quizzes,
        (SELECT COUNT(*) FROM forum_questions) AS total_questions,
        (SELECT COUNT(*) FROM study_plans) AS total_plans,
        (SELECT COUNT(*) FROM mock_exam_attempts) AS total_mocks,
        (SELECT COALESCE(SUM(study_minutes), 0) FROM focus_sessions) AS total_focus_mins,
        (SELECT COUNT(*) FROM coding_submissions) AS total_code_subs
")->fetch();

$syllabusUnits = db()->query("SELECT * FROM syllabus_units ORDER BY subject ASC, unit_number ASC LIMIT 30")->fetchAll();
$mockQuestions = db()->query("SELECT id, subject, q_type, marks, question FROM mock_questions ORDER BY id DESC LIMIT 25")->fetchAll();
$modelAnswers = db()->query("SELECT id, subject, marks, question FROM model_answers ORDER BY id DESC LIMIT 25")->fetchAll();

$noteSql = "
    SELECT n.*, u.name AS uploader, c.name AS college_name
    FROM notes n
    JOIN users u ON u.id = n.user_id
    LEFT JOIN colleges c ON c.id = n.college_id
";
$noteArgs = [];
if ($verFilter !== 'all') {
    $noteSql .= " WHERE n.verification_status = ?";
    $noteArgs[] = $verFilter;
}
$noteSql .= " ORDER BY (n.verification_status = 'pending') DESC, n.created_at DESC";
$ns = db()->prepare($noteSql);
$ns->execute($noteArgs);
$notes = $ns->fetchAll();

$reports = db()->query("
    SELECT r.*, n.title AS note_title, u.name AS reporter_name
    FROM note_reports r
    JOIN notes n ON n.id = r.note_id
    JOIN users u ON u.id = r.user_id
    ORDER BY (r.status = 'open') DESC, r.created_at DESC
    LIMIT 30
")->fetchAll();

$audits = db()->query("
    SELECT a.*, n.title AS note_title, u.name AS actor_name
    FROM note_audit_logs a
    JOIN notes n ON n.id = a.note_id
    LEFT JOIN users u ON u.id = a.actor_id
    ORDER BY a.created_at DESC
    LIMIT 15
")->fetchAll();

$colleges = db()->query("SELECT * FROM colleges ORDER BY name ASC")->fetchAll();
$subjects = db()->query("SELECT * FROM subjects ORDER BY semester ASC, name ASC")->fetchAll();

$users = db()->query("
    SELECT u.id, u.name, u.email, u.department, u.semester, u.profile_photo, u.role, u.created_at,
           c.name AS college_name,
           (SELECT COUNT(*) FROM notes n WHERE n.user_id = u.id) AS notes_count,
           (SELECT COUNT(*) FROM quiz_attempts qa WHERE qa.user_id = u.id) AS quiz_count,
           (SELECT COUNT(*) FROM note_views nv WHERE nv.user_id = u.id) AS read_count
    FROM users u
    LEFT JOIN colleges c ON c.id = u.college_id
    ORDER BY (u.role = 'admin') DESC, u.created_at DESC
")->fetchAll();

$forumThreads = db()->query("
    SELECT fq.id, fq.title, fq.subject, fq.created_at, u.name AS author_name,
           (SELECT COUNT(*) FROM forum_answers fa WHERE fa.question_id = fq.id) AS answer_count
    FROM forum_questions fq
    JOIN users u ON u.id = fq.user_id
    ORDER BY fq.created_at DESC
    LIMIT 20
")->fetchAll();

$topSubjects = db()->query("
    SELECT subject, COUNT(*) AS cnt, COALESCE(SUM(download_count), 0) AS dl
    FROM notes
    GROUP BY subject
    ORDER BY dl DESC, cnt DESC
    LIMIT 5
")->fetchAll();

require 'header.php';
?>
<h1>Admin Panel &amp; Platform Analytics</h1>

<div class="grid">
    <div class="card"><h3>👥 <?= number_format((int)$stats['total_users']) ?></h3><p class="muted">Users · <?= (int)$stats['total_colleges'] ?> Colleges</p></div>
    <div class="card"><h3>✓ <?= number_format((int)$stats['verified_notes']) ?></h3><p class="muted">Verified · <?= (int)$stats['pending_notes'] ?> Pending</p></div>
    <div class="card"><h3>👁 <?= number_format((int)$stats['total_views']) ?></h3><p class="muted">Views · ⬇ <?= number_format((int)$stats['total_downloads']) ?> Downloads</p></div>
    <div class="card"><h3>🚩 <?= number_format((int)$stats['open_reports']) ?></h3><p class="muted">Open Reports · <?= (int)$stats['total_quizzes'] ?> Quizzes</p></div>
</div>

<?php if ($topSubjects): ?>
    <div class="panel">
        <h2>Top Subjects by Downloads</h2>
        <?php $maxDl = max(1, (int)$topSubjects[0]['dl']); ?>
        <?php foreach ($topSubjects as $ts): ?>
            <div class="progress-row">
                <div class="progress-label">
                    <b><?= e($ts['subject']) ?></b>
                    <span class="small muted"><?= (int)$ts['cnt'] ?> note(s) · <?= (int)$ts['dl'] ?> download(s)</span>
                </div>
                <div class="progress-bar-wrap">
                    <div class="progress-bar-fill" style="width:<?= round(((int)$ts['dl'] / $maxDl) * 100) ?>%"></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="section-head">
        <h2>Review, Verify &amp; Moderate Notes</h2>
        <div class="action-bar" style="margin:0">
            <a class="btn <?= $verFilter === 'all' ? '' : 'secondary' ?>" href="admin.php?ver=all">All</a>
            <a class="btn <?= $verFilter === 'pending' ? '' : 'secondary' ?>" href="admin.php?ver=pending">Pending (<?= (int)$stats['pending_notes'] ?>)</a>
            <a class="btn <?= $verFilter === 'verified' ? '' : 'secondary' ?>" href="admin.php?ver=verified">Verified</a>
            <a class="btn <?= $verFilter === 'rejected' ? '' : 'secondary' ?>" href="admin.php?ver=rejected">Rejected</a>
        </div>
    </div>

    <div class="table-wrap">
        <table>
            <thead>
                <tr><th>Title</th><th>Uploader · College</th><th>Subject · Sem</th><th>Status</th><th>Stats</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php foreach ($notes as $n): ?>
                    <?php $vs = (string)($n['verification_status'] ?? 'verified'); ?>
                    <tr>
                        <td><a href="note.php?id=<?= (int)$n['id'] ?>"><b><?= e($n['title']) ?></b></a></td>
                        <td class="small"><?= e($n['uploader']) ?><?= !empty($n['college_name']) ? '<br><span class="muted">' . e($n['college_name']) . '</span>' : '' ?></td>
                        <td class="small"><?= e($n['subject']) ?> · Sem <?= (int)$n['semester'] ?></td>
                        <td>
                            <span class="tag <?= $vs === 'verified' ? 'tag-verified' : ($vs === 'pending' ? 'tag-warn' : 'tag-danger') ?>">
                                <?= e(ucfirst($vs)) ?>
                            </span>
                        </td>
                        <td class="small muted">👁 <?= (int)$n['view_count'] ?> · ⬇ <?= (int)$n['download_count'] ?></td>
                        <td class="admin-actions">
                            <form method="post" class="inline-form">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>">
                                <?php if ($vs !== 'verified'): ?>
                                    <button type="submit" name="action" value="verify_note" class="mini-btn">✓ Verify</button>
                                <?php endif; ?>
                                <?php if ($vs !== 'pending'): ?>
                                    <button type="submit" name="action" value="pending_note" class="mini-btn secondary">Pending</button>
                                <?php endif; ?>
                                <button type="submit" name="action" value="reject_note" class="mini-btn danger">Reject</button>
                                <button type="submit" name="action" value="delete_note" class="mini-btn danger" data-confirm="Delete this note permanently?">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$notes): ?>
                    <tr><td colspan="6">No notes found for this filter.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <h2>Reported Content (<?= count($reports) ?>)</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Note</th><th>Reporter</th><th>Reason &amp; Details</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($reports as $r): ?>
                    <tr>
                        <td><a href="note.php?id=<?= (int)$r['note_id'] ?>"><b><?= e($r['note_title']) ?></b></a></td>
                        <td><?= e($r['reporter_name']) ?></td>
                        <td class="small"><b><?= e($r['reason']) ?></b><br><span class="muted"><?= e($r['details']) ?></span></td>
                        <td><span class="tag <?= $r['status'] === 'open' ? 'tag-warn' : '' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
                        <td class="admin-actions">
                            <form method="post" class="inline-form">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="report_id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" name="action" value="resolve_report" class="mini-btn">Resolve</button>
                                <button type="submit" name="action" value="dismiss_report" class="mini-btn secondary">Dismiss</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$reports): ?>
                    <tr><td colspan="5">No reports submitted.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="split">
    <div class="panel">
        <h2>Manage Colleges</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_college">
            <input name="name" placeholder="College Name" required>
            <div class="split">
                <input name="university" placeholder="University (e.g. VTU)">
                <input name="city" placeholder="City">
            </div>
            <button type="submit" class="mini-btn">+ Add College</button>
        </form>
        <div class="table-wrap" style="margin-top:12px">
            <table>
                <thead><tr><th>College</th><th>University</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($colleges as $c): ?>
                        <tr>
                            <td><?= e($c['name']) ?></td>
                            <td class="small muted"><?= e($c['university']) ?> <?= $c['city'] ? '· ' . e($c['city']) : '' ?></td>
                            <td>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="college_id" value="<?= (int)$c['id'] ?>">
                                    <button type="submit" name="action" value="delete_college" class="mini-btn danger" data-confirm="Remove this college?">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <h2>Manage Semesters &amp; Subjects</h2>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_subject">
            <input name="name" placeholder="Subject Name" required>
            <div class="split">
                <input name="department" placeholder="Department (e.g. CSE)" required>
                <select name="semester" required>
                    <?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>">Sem <?= $i ?></option><?php endfor; ?>
                </select>
            </div>
            <button type="submit" class="mini-btn">+ Add Subject</button>
        </form>
        <div class="table-wrap" style="margin-top:12px">
            <table>
                <thead><tr><th>Subject</th><th>Dept · Sem</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($subjects as $sub): ?>
                        <tr>
                            <td><?= e($sub['name']) ?></td>
                            <td class="small muted"><?= e($sub['department']) ?> · Sem <?= (int)$sub['semester'] ?></td>
                            <td>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="subject_id" value="<?= (int)$sub['id'] ?>">
                                    <button type="submit" name="action" value="delete_subject" class="mini-btn danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="panel">
    <h2>Manage Students &amp; Activity</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Name</th><th>Email</th><th>College · Dept · Sem</th><th>Role</th><th>Activity</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><b><?= e($u['name']) ?></b></td>
                        <td class="small"><?= e($u['email']) ?></td>
                        <td class="small"><?= e($u['college_name'] ?: 'General') ?> · <?= e($u['department']) ?> · Sem <?= (int)$u['semester'] ?></td>
                        <td><span class="tag <?= $u['role'] === 'admin' ? 'tag-admin' : '' ?>"><?= e(ucfirst($u['role'])) ?></span></td>
                        <td class="small muted">📤 <?= (int)$u['notes_count'] ?> · 👁 <?= (int)$u['read_count'] ?> · 📝 <?= (int)$u['quiz_count'] ?></td>
                        <td class="admin-actions">
                            <?php if ((int)$u['id'] !== $uid): ?>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                    <button type="submit" name="action" value="toggle_role" class="mini-btn secondary">
                                        <?= $u['role'] === 'admin' ? 'Make Student' : 'Make Admin' ?>
                                    </button>
                                    <button type="submit" name="action" value="delete_user" class="mini-btn danger" data-confirm="Delete this user and all their shared files?">Delete</button>
                                </form>
                            <?php else: ?>
                                <span class="muted small">Current account</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="split">
    <div class="panel">
        <h2>Moderate Forum Threads</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Question</th><th>Subject</th><th>Answers</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($forumThreads as $ft): ?>
                        <tr>
                            <td><a href="forum-question.php?id=<?= (int)$ft['id'] ?>"><?= e($ft['title']) ?></a></td>
                            <td class="small"><?= e($ft['subject']) ?></td>
                            <td><?= (int)$ft['answer_count'] ?></td>
                            <td>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="question_id" value="<?= (int)$ft['id'] ?>">
                                    <button type="submit" name="action" value="delete_forum_question" class="mini-btn danger" data-confirm="Delete this forum thread?">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$forumThreads): ?><tr><td colspan="4">No forum threads yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <h2>Upload &amp; Approval History</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Note</th><th>Action</th><th>Actor</th><th>Time</th></tr></thead>
                <tbody>
                    <?php foreach ($audits as $au): ?>
                        <tr>
                            <td class="small"><?= e($au['note_title']) ?></td>
                            <td><span class="tag"><?= e($au['action']) ?></span></td>
                            <td class="small"><?= e($au['actor_name'] ?: 'System') ?></td>
                            <td class="small muted"><?= e(date('d M, H:i', strtotime($au['created_at']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$audits): ?><tr><td colspan="4">No audit events recorded yet.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="panel">
    <h2>🧠 Smart Study Hub Analytics &amp; Management</h2>
    <div class="grid" style="margin-bottom:16px">
        <div class="card"><h3>📅 <?= (int)$stats['total_plans'] ?></h3><p class="muted">Study Plans Created</p></div>
        <div class="card"><h3>📝 <?= (int)$stats['total_mocks'] ?></h3><p class="muted">Mock Exams Completed</p></div>
        <div class="card"><h3>⏱️ <?= (int)$stats['total_focus_mins'] ?></h3><p class="muted">Total Focus Minutes</p></div>
        <div class="card"><h3>💻 <?= (int)$stats['total_code_subs'] ?></h3><p class="muted">Coding Submissions</p></div>
    </div>

    <div class="split">
        <div>
            <h3>Manage Syllabus Units</h3>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_syllabus_unit">
                <input name="subject" placeholder="Subject" required>
                <div class="split">
                    <input name="department" placeholder="Dept (CSE)" required>
                    <input name="semester" type="number" min="1" max="8" value="5" required>
                    <input name="unit_number" type="number" min="1" max="12" value="1" required>
                </div>
                <input name="unit_title" placeholder="Unit Title" required>
                <input name="topics" placeholder="Topics covered" required>
                <button type="submit" class="mini-btn">+ Add Syllabus Unit</button>
            </form>
            <div class="table-wrap" style="margin-top:10px;max-height:240px;overflow:auto">
                <table>
                    <thead><tr><th>Subject · Unit</th><th>Title</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($syllabusUnits as $su): ?>
                            <tr>
                                <td class="small"><?= e($su['subject']) ?> (U<?= (int)$su['unit_number'] ?>)</td>
                                <td class="small"><?= e($su['unit_title']) ?></td>
                                <td>
                                    <form method="post" class="inline-form">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="unit_id" value="<?= (int)$su['id'] ?>">
                                        <button type="submit" name="action" value="delete_syllabus_unit" class="mini-btn danger">Del</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <h3>Manage Verified Model Answers</h3>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="add_model_answer">
                <div class="split">
                    <input name="subject" placeholder="Subject" required>
                    <select name="marks"><option value="2">2 Marks</option><option value="5" selected>5 Marks</option><option value="10">10 Marks</option></select>
                </div>
                <input name="question" placeholder="Question" required>
                <textarea name="model_answer" style="min-height:60px" placeholder="Verified model answer..." required></textarea>
                <input name="key_concepts" placeholder="Comma-separated key concepts (e.g. acid,atomicity,durability)" required>
                <button type="submit" class="mini-btn">+ Add Model Answer</button>
            </form>
            <div class="table-wrap" style="margin-top:10px;max-height:240px;overflow:auto">
                <table>
                    <thead><tr><th>Subject</th><th>Question</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($modelAnswers as $ma): ?>
                            <tr>
                                <td class="small"><?= e($ma['subject']) ?> (<?= (int)$ma['marks'] ?>M)</td>
                                <td class="small"><?= e(substr($ma['question'], 0, 50)) ?></td>
                                <td>
                                    <form method="post" class="inline-form">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="ma_id" value="<?= (int)$ma['id'] ?>">
                                        <button type="submit" name="action" value="delete_model_answer" class="mini-btn danger">Del</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div style="margin-top:18px">
        <h3>Manage Mock Exam Questions</h3>
        <form method="post">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="add_mock_question">
            <div class="split">
                <input name="subject" placeholder="Subject" required>
                <select name="q_type"><option value="mcq">MCQ</option><option value="descriptive">Descriptive</option></select>
                <input name="marks" type="number" min="1" max="15" value="2" placeholder="Marks">
            </div>
            <input name="question" placeholder="Question text..." required>
            <div class="split">
                <input name="opt_0" placeholder="Option A (for MCQ)">
                <input name="opt_1" placeholder="Option B (for MCQ)">
                <input name="opt_2" placeholder="Option C (for MCQ)">
                <input name="opt_3" placeholder="Option D (for MCQ)">
            </div>
            <div class="split">
                <select name="correct_index"><option value="0">Correct: A</option><option value="1">Correct: B</option><option value="2">Correct: C</option><option value="3">Correct: D</option></select>
                <input name="keywords" placeholder="Keywords (for descriptive rubric)">
                <input name="explanation" placeholder="Explanation">
            </div>
            <button type="submit" class="mini-btn">+ Add Mock Question</button>
        </form>
        <div class="table-wrap" style="margin-top:10px;max-height:220px;overflow:auto">
            <table>
                <thead><tr><th>Subject</th><th>Type · Marks</th><th>Question</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($mockQuestions as $mq): ?>
                        <tr>
                            <td class="small"><?= e($mq['subject']) ?></td>
                            <td class="small"><?= strtoupper(e($mq['q_type'])) ?> · <?= (int)$mq['marks'] ?>M</td>
                            <td class="small"><?= e(substr($mq['question'], 0, 75)) ?></td>
                            <td>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="mq_id" value="<?= (int)$mq['id'] ?>">
                                    <button type="submit" name="action" value="delete_mock_question" class="mini-btn danger">Del</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require 'footer.php'; ?>
