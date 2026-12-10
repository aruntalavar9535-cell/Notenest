<?php
require_once 'config.php';
require_once 'viewer-helpers.php';

$id = (int)($_GET['id'] ?? 0);
$statsCols = note_stats_columns();
$s = db()->prepare("
    SELECT n.*, COALESCE(NULLIF(n.uploader_name, ''), u.name) AS uploader,
           c.name AS college_name, c.university AS college_university, {$statsCols}
    FROM notes n
    JOIN users u ON u.id = n.user_id
    LEFT JOIN colleges c ON c.id = n.college_id
    WHERE n.id = ?
");
$s->execute([$id]);
$n = $s->fetch();

$uid = current_user_id();
$canView = $n && ($n['status'] === 'approved' || (logged_in() && ((int)$n['user_id'] === $uid || is_admin())));

if (!$canView) {
    flash('Note not found or unavailable.', 'error');
    header('Location: notes.php');
    exit;
}

// Track views
db()->prepare("UPDATE notes SET view_count = view_count + 1 WHERE id = ?")->execute([$id]);
$n['view_count'] = (int)$n['view_count'] + 1;
if (logged_in()) {
    db()->prepare("
        INSERT INTO note_views (user_id, note_id)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE viewed_at = CURRENT_TIMESTAMP
    ")->execute([$uid, $id]);
}

$pageTitle = $n['title'];
$isSaved = false;
$isLiked = false;
$userRating = 0;

if (logged_in()) {
    $bs = db()->prepare("SELECT 1 FROM bookmarks WHERE user_id = ? AND note_id = ?");
    $bs->execute([$uid, $id]);
    $isSaved = (bool)$bs->fetchColumn();

    $ls = db()->prepare("SELECT 1 FROM note_likes WHERE user_id = ? AND note_id = ?");
    $ls->execute([$uid, $id]);
    $isLiked = (bool)$ls->fetchColumn();

    $rs = db()->prepare("SELECT rating FROM note_ratings WHERE user_id = ? AND note_id = ?");
    $rs->execute([$uid, $id]);
    $userRating = (int)($rs->fetchColumn() ?: 0);
}

$cs = db()->prepare("
    SELECT c.*, COALESCE(NULLIF(c.author_name, ''), u.name) AS author_name, u.role AS author_role
    FROM note_comments c
    JOIN users u ON u.id = c.user_id
    WHERE c.note_id = ?
    ORDER BY c.created_at DESC
");
$cs->execute([$id]);
$comments = $cs->fetchAll();

$ext = strtoupper((string)$n['file_type']);
$filePath = __DIR__ . '/uploads/' . $n['stored_name'];
$canEdit = logged_in() && ((int)$n['user_id'] === $uid || is_admin());
$selfUrl = 'note.php?id=' . $id;
$verStatus = (string)($n['verification_status'] ?? 'verified');
$ttsText = extract_note_text($n, $filePath, 6000);
$offlineMeta = [
    'id' => $id,
    'title' => $n['title'],
    'subject' => $n['subject'],
    'topic' => $n['topic'] ?? '',
    'semester' => (int)$n['semester'],
    'department' => $n['department'],
    'college' => $n['college_name'] ?? '',
    'file_type' => $ext,
    'file_size' => (int)$n['file_size'],
    'original_name' => $n['original_name'],
    'uploader' => $n['uploader'],
    'file_url' => 'download.php?id=' . $id . '&inline=1',
    'download_url' => 'download.php?id=' . $id,
];

require 'header.php';
?>
<p><a class="btn secondary" href="notes.php">← Back to Browse Notes</a></p>

<div class="panel">
    <div class="card-top">
        <div class="badge-group">
            <span class="tag"><?= e($ext) ?></span>
            <?php if ($verStatus === 'verified'): ?>
                <span class="tag tag-verified">✓ Verified Note</span>
            <?php elseif ($verStatus === 'pending'): ?>
                <span class="tag tag-warn">Pending Verification</span>
            <?php else: ?>
                <span class="tag tag-danger">Rejected</span>
            <?php endif; ?>
            <?php if (($n['resource_type'] ?? 'notes') !== 'notes'): ?>
                <span class="tag tag-purple"><?= e(resource_type_label((string)$n['resource_type'])) ?></span>
            <?php endif; ?>
            <span class="tag tag-offline hidden" data-offline-badge="<?= $id ?>">Saved for Offline</span>
        </div>
        <span class="muted small"><?= format_bytes((int)$n['file_size']) ?> · Uploaded <?= e(date('d M Y', strtotime($n['created_at']))) ?></span>
    </div>

    <h1><?= e($n['title']) ?></h1>
    <p>
        <b><?= e($n['subject']) ?></b>
        <?= !empty($n['topic']) ? ' · Topic: ' . e($n['topic']) : '' ?>
        · <?= e($n['department']) ?> · Semester <?= (int)$n['semester'] ?>
        <?= !empty($n['college_name']) ? ' · ' . e($n['college_name']) : '' ?>
    </p>
    <p class="muted">Shared by <b><?= e($n['uploader']) ?></b> (<?= e($n['original_name']) ?>)</p>

    <?php if (trim((string)$n['description']) !== ''): ?>
        <p><?= nl2br(e($n['description'])) ?></p>
    <?php endif; ?>

    <?php if (!empty($n['video_url'])): ?>
        <p>🎥 <b>Video Tutorial:</b> <a href="<?= e($n['video_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($n['video_url']) ?></a></p>
    <?php endif; ?>

    <div class="meta-stats detail-stats">
        <span>⭐ <?= (int)$n['rating_count'] > 0 ? number_format((float)$n['avg_rating'], 1) . ' / 5 (' . (int)$n['rating_count'] . ' ratings)' : 'No ratings yet' ?></span>
        <span>👍 <?= (int)$n['like_count'] ?> likes</span>
        <span>👁 <?= (int)$n['view_count'] ?> views</span>
        <span>⬇ <?= (int)$n['download_count'] ?> downloads</span>
        <span>💬 <?= (int)$n['comment_count'] ?> comments</span>
    </div>

    <div class="action-bar">
        <a class="btn" href="download.php?id=<?= $id ?>">⬇ Download Note</a>

        <button type="button"
                class="btn secondary"
                id="save-offline-btn"
                data-offline-meta="<?= e(json_encode($offlineMeta, JSON_UNESCAPED_UNICODE)) ?>">
            📥 Save for Offline
        </button>

        <a class="btn secondary" href="ai-assistant.php?note_id=<?= $id ?>&amp;mode=points">🤖 Scan / Point-Wise AI</a>
        <a class="btn secondary" href="quiz.php?note_id=<?= $id ?>">📝 Take Quiz</a>

        <?php if (logged_in()): ?>
            <form method="post" action="note-action.php" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="bookmark">
                <input type="hidden" name="note_id" value="<?= $id ?>">
                <input type="hidden" name="redirect" value="<?= e($selfUrl) ?>">
                <button type="submit" class="btn secondary <?= $isSaved ? 'is-saved' : '' ?>">
                    <?= $isSaved ? '★ Saved' : '☆ Bookmark' ?>
                </button>
            </form>

            <form method="post" action="note-action.php" class="inline-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="like">
                <input type="hidden" name="note_id" value="<?= $id ?>">
                <input type="hidden" name="redirect" value="<?= e($selfUrl) ?>">
                <button type="submit" class="btn secondary <?= $isLiked ? 'is-liked' : '' ?>">
                    <?= $isLiked ? '👍 Liked' : '👍 Like' ?> (<?= (int)$n['like_count'] ?>)
                </button>
            </form>
        <?php endif; ?>

        <?php if ($canEdit): ?>
            <a class="btn secondary" href="edit-note.php?id=<?= $id ?>">✏ Edit</a>
        <?php endif; ?>
    </div>

    <div class="tts-bar">
        <span class="small muted">🔊 <b>Text-to-Speech:</b></span>
        <button type="button" class="mini-btn secondary" id="tts-play">▶ Read Aloud</button>
        <button type="button" class="mini-btn secondary" id="tts-pause">⏸ Pause</button>
        <button type="button" class="mini-btn secondary" id="tts-stop">⏹ Stop</button>
        <span id="tts-status" class="small muted"></span>
    </div>

    <?php if (logged_in()): ?>
        <div class="rating-bar">
            <span>Your rating:</span>
            <form method="post" action="note-action.php" class="inline-form star-form">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="rate">
                <input type="hidden" name="note_id" value="<?= $id ?>">
                <input type="hidden" name="redirect" value="<?= e($selfUrl) ?>">
                <?php for ($star = 1; $star <= 5; $star++): ?>
                    <button type="submit" name="rating" value="<?= $star ?>" class="star-btn <?= $star <= $userRating ? 'filled' : '' ?>" title="Rate <?= $star ?> out of 5">
                        <?= $star <= $userRating ? '★' : '☆' ?>
                    </button>
                <?php endfor; ?>
            </form>
            <?php if ($userRating > 0): ?>
                <small class="muted">(You rated <?= $userRating ?>/5)</small>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <p class="muted small"><a href="login.php?next=<?= e(urlencode($selfUrl)) ?>">Login</a> to bookmark, like, rate, comment, or report this note.</p>
    <?php endif; ?>
</div>

<div class="panel viewer-shell" id="online-viewer">
    <div class="viewer-toolbar">
        <div class="viewer-title">
            <span class="tag"><?= e($ext) ?></span>
            <b><?= e($n['original_name']) ?></b>
            <span class="muted small">(<?= format_bytes((int)$n['file_size']) ?>)</span>
        </div>
        <div class="viewer-controls">
            <button type="button" class="mini-btn secondary" id="copy-note-link">🔗 Copy Link</button>
            <button type="button" class="mini-btn secondary" id="toggle-fullscreen">⛶ Fullscreen Reader</button>
            <a class="mini-btn" href="download.php?id=<?= $id ?>">⬇ Download</a>
        </div>
    </div>

    <?php if (!is_file($filePath)): ?>
        <div class="notice">The uploaded file could not be found in storage.</div>
    <?php elseif ($ext === 'PDF'): ?>
        <iframe class="preview-frame" src="download.php?id=<?= $id ?>&amp;inline=1" title="PDF Online Viewer"></iframe>
    <?php elseif (in_array($ext, ['JPG', 'JPEG', 'PNG', 'WEBP'], true)): ?>
        <div class="gdoc-canvas" style="text-align:center">
            <img class="preview-image" src="download.php?id=<?= $id ?>&amp;inline=1" alt="<?= e($n['title']) ?>">
        </div>
    <?php elseif ($ext === 'DOCX'): ?>
        <?php $docHtml = render_docx_html($filePath); ?>
        <?php if ($docHtml !== ''): ?>
            <div class="gdoc-canvas">
                <article class="gdoc-paper"><?= $docHtml ?></article>
            </div>
        <?php else: ?>
            <div class="notice">Could not extract text from this DOCX file. <a href="download.php?id=<?= $id ?>">Download Note</a> to open it locally.</div>
        <?php endif; ?>
    <?php elseif ($ext === 'PPTX'): ?>
        <?php $slides = render_pptx_slides($filePath); ?>
        <?php if ($slides): ?>
            <div class="gslides-bar">
                <div class="gslides-nav">
                    <button type="button" class="mini-btn secondary" id="slide-prev">◀ Prev</button>
                    <span id="slide-counter" class="small"><b>Slide 1</b> of <?= count($slides) ?></span>
                    <button type="button" class="mini-btn secondary" id="slide-next">Next ▶</button>
                </div>
                <button type="button" class="mini-btn secondary" id="slide-view-all">Show All Slides</button>
            </div>
            <div class="gslides-deck" id="gslides-deck">
                <?php foreach ($slides as $idx => $sl): ?>
                    <section class="gslide-card <?= $idx === 0 ? 'active' : '' ?>" data-slide-index="<?= $idx ?>">
                        <div class="gslide-num">Slide <?= (int)$sl['number'] ?></div>
                        <h3><?= e($sl['title']) ?></h3>
                        <?php if ($sl['lines']): ?>
                            <ul>
                                <?php foreach ($sl['lines'] as $line): ?>
                                    <li><?= e($line) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p class="muted small">(No body text on this slide)</p>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="notice">Could not extract slide text from this PPTX file. <a href="download.php?id=<?= $id ?>">Download Note</a> to view it.</div>
        <?php endif; ?>
    <?php elseif ($ext === 'TXT'): ?>
        <?php $txtContent = (string)file_get_contents($filePath, false, null, 0, 204800); ?>
        <div class="gdoc-canvas">
            <div class="gdoc-paper">
                <div class="section-head" style="margin-top:0">
                    <span class="muted small"><?= number_format(str_word_count($txtContent)) ?> words</span>
                    <button type="button" class="mini-btn secondary" id="copy-txt-btn">📋 Copy Text</button>
                </div>
                <pre id="txt-reader" class="preview-text"><?= e($txtContent) ?></pre>
                <?php if (filesize($filePath) > 204800): ?>
                    <p class="muted small">Showing first 200 KB. Download the file to read the full document.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="notice">
            Online browser reading supports <b>PDF</b>, <b>DOCX</b>, <b>PPTX</b>, <b>TXT</b>, and <b>Images</b>. Legacy <b><?= e($ext) ?></b> files can be opened by clicking <a href="download.php?id=<?= $id ?>">Download Note</a>.
        </div>
    <?php endif; ?>
</div>

<?php if (logged_in()): ?>
    <details class="panel">
        <summary style="cursor:pointer;font-weight:600">🚩 Report incorrect or inappropriate note</summary>
        <form method="post" action="note-action.php" style="margin-top:12px">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="report">
            <input type="hidden" name="note_id" value="<?= $id ?>">
            <input type="hidden" name="redirect" value="<?= e($selfUrl) ?>">
            <label>Reason</label>
            <select name="reason" required>
                <option value="">Select reason</option>
                <option value="Incorrect / Outdated syllabus">Incorrect / Outdated syllabus</option>
                <option value="Wrong subject or semester">Wrong subject or semester</option>
                <option value="Corrupted or unreadable file">Corrupted or unreadable file</option>
                <option value="Spam or inappropriate content">Spam or inappropriate content</option>
            </select>
            <label>Details (optional)</label>
            <textarea name="details" style="min-height:70px" placeholder="Explain what is wrong..."></textarea>
            <button type="submit" class="btn danger">Submit Report</button>
        </form>
    </details>
<?php endif; ?>

<div class="panel" id="comments">
    <h2>Discussion &amp; Comments (<?= count($comments) ?>)</h2>

    <?php if (logged_in()): ?>
        <form method="post" action="note-action.php">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="comment">
            <input type="hidden" name="note_id" value="<?= $id ?>">
            <input type="hidden" name="redirect" value="<?= e($selfUrl . '#comments') ?>">
            <label for="comment-box">Add a comment or question</label>
            <textarea id="comment-box" name="comment" maxlength="1000" placeholder="Share feedback, ask a question, or thank the uploader..." required></textarea>
            <button type="submit">Post Comment</button>
        </form>
    <?php endif; ?>

    <?php if (!$comments): ?>
        <p class="muted">No comments yet. Be the first to comment!</p>
    <?php else: ?>
        <div class="comment-list">
            <?php foreach ($comments as $c): ?>
                <div class="comment-item">
                    <div class="comment-head">
                        <div>
                            <b><?= e($c['author_name']) ?></b>
                            <?php if ($c['author_role'] === 'admin'): ?>
                                <span class="tag">Admin</span>
                            <?php endif; ?>
                            <span class="muted small">· <?= e(date('d M Y, h:i A', strtotime($c['created_at']))) ?></span>
                        </div>
                        <?php if (logged_in() && ((int)$c['user_id'] === $uid || is_admin())): ?>
                            <form method="post" action="note-action.php" class="inline-form">
                                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete_comment">
                                <input type="hidden" name="note_id" value="<?= $id ?>">
                                <input type="hidden" name="comment_id" value="<?= (int)$c['id'] ?>">
                                <input type="hidden" name="redirect" value="<?= e($selfUrl . '#comments') ?>">
                                <button type="submit" class="link-danger" data-confirm="Delete this comment?">Delete</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <p class="comment-body"><?= nl2br(e($c['comment'])) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script id="tts-payload" type="application/json"><?= json_encode($ttsText, JSON_UNESCAPED_UNICODE) ?></script>
<script>
(() => {
    const viewer = document.getElementById('online-viewer');
    const fsBtn = document.getElementById('toggle-fullscreen');
    const copyLinkBtn = document.getElementById('copy-note-link');
    const copyTxtBtn = document.getElementById('copy-txt-btn');

    if (fsBtn && viewer) {
        fsBtn.addEventListener('click', () => {
            const on = viewer.classList.toggle('viewer-fullscreen');
            document.body.classList.toggle('no-scroll', on);
            fsBtn.textContent = on ? '✕ Exit Fullscreen' : '⛶ Fullscreen Reader';
        });
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && viewer.classList.contains('viewer-fullscreen')) {
                viewer.classList.remove('viewer-fullscreen');
                document.body.classList.remove('no-scroll');
                fsBtn.textContent = '⛶ Fullscreen Reader';
            }
        });
    }

    if (copyLinkBtn) {
        copyLinkBtn.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(window.location.href);
                copyLinkBtn.textContent = '✓ Link Copied';
                setTimeout(() => { copyLinkBtn.textContent = '🔗 Copy Link'; }, 2000);
            } catch (err) {}
        });
    }

    if (copyTxtBtn) {
        copyTxtBtn.addEventListener('click', async () => {
            const txt = document.getElementById('txt-reader')?.textContent || '';
            try {
                await navigator.clipboard.writeText(txt);
                copyTxtBtn.textContent = '✓ Copied';
                setTimeout(() => { copyTxtBtn.textContent = '📋 Copy Text'; }, 2000);
            } catch (err) {}
        });
    }

    const deck = document.getElementById('gslides-deck');
    if (deck) {
        const slides = Array.from(deck.querySelectorAll('.gslide-card'));
        const counter = document.getElementById('slide-counter');
        const prev = document.getElementById('slide-prev');
        const next = document.getElementById('slide-next');
        const allBtn = document.getElementById('slide-view-all');
        let idx = 0;
        let showAll = false;

        const updateDeck = () => {
            slides.forEach((s, i) => s.classList.toggle('active', showAll || i === idx));
            if (counter) {
                counter.innerHTML = showAll
                    ? `<b>All ${slides.length} slides</b>`
                    : `<b>Slide ${idx + 1}</b> of ${slides.length}`;
            }
            if (prev) prev.disabled = showAll || idx === 0;
            if (next) next.disabled = showAll || idx >= slides.length - 1;
        };

        if (prev) prev.addEventListener('click', () => { if (idx > 0) { idx--; updateDeck(); } });
        if (next) next.addEventListener('click', () => { if (idx < slides.length - 1) { idx++; updateDeck(); } });
        if (allBtn) {
            allBtn.addEventListener('click', () => {
                showAll = !showAll;
                deck.classList.toggle('show-all', showAll);
                allBtn.textContent = showAll ? 'Single Slide View' : 'Show All Slides';
                updateDeck();
            });
        }
        updateDeck();
    }

    // Text-to-Speech
    const ttsPlay = document.getElementById('tts-play');
    const ttsPause = document.getElementById('tts-pause');
    const ttsStop = document.getElementById('tts-stop');
    const ttsStatus = document.getElementById('tts-status');
    const ttsPayload = document.getElementById('tts-payload');

    if (ttsPlay && 'speechSynthesis' in window && ttsPayload) {
        const text = JSON.parse(ttsPayload.textContent || '""');
        ttsPlay.addEventListener('click', () => {
            if (window.speechSynthesis.paused) {
                window.speechSynthesis.resume();
                ttsStatus.textContent = 'Reading...';
                return;
            }
            window.speechSynthesis.cancel();
            const utter = new SpeechSynthesisUtterance(text);
            utter.rate = 1;
            utter.onstart = () => { ttsStatus.textContent = 'Reading aloud...'; };
            utter.onend = () => { ttsStatus.textContent = 'Finished'; };
            window.speechSynthesis.speak(utter);
        });
        ttsPause?.addEventListener('click', () => {
            window.speechSynthesis.pause();
            ttsStatus.textContent = 'Paused';
        });
        ttsStop?.addEventListener('click', () => {
            window.speechSynthesis.cancel();
            ttsStatus.textContent = '';
        });
    } else if (ttsStatus) {
        ttsStatus.textContent = 'Speech synthesis unavailable in this browser.';
    }
})();
</script>

<?php require 'footer.php'; ?>
