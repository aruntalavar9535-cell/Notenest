<?php
$selectedSubject = trim((string)($_GET['imp_subject'] ?? $ctxSubject));

$pyqSql = "SELECT id, title, subject, topic, description, file_type, stored_name, exam_year FROM notes WHERE status = 'approved' AND (resource_type = 'pyq' OR resource_type = 'important_questions' OR resource_type = 'notes')";
$args = [];
if ($selectedSubject !== '') {
    $pyqSql .= " AND subject LIKE ?";
    $args[] = "%$selectedSubject%";
}
$pyqSql .= " ORDER BY (resource_type = 'pyq') DESC, (resource_type = 'important_questions') DESC, created_at DESC LIMIT 20";
$ps = db()->prepare($pyqSql);
$ps->execute($args);
$papers = $ps->fetchAll();

// Analyze repeated terms & questions from uploaded PYQs and notes
$freqTopics = [];
$extractedQuestions = [];
foreach ($papers as $p) {
    $txt = extract_note_text($p, __DIR__ . '/../uploads/' . $p['stored_name'], 8000);
    $lines = preg_split('/\R+|(?<=[.?])\s+/', $txt) ?: [];
    foreach ($lines as $ln) {
        $ln = trim((string)$ln);
        if (strlen($ln) > 20 && (strpos($ln, '?') !== false || preg_match('/^(explain|define|compare|write|draw|derive|what|how|state|list)\b/i', $ln))) {
            $key = strtolower(substr($ln, 0, 50));
            if (!isset($extractedQuestions[$key])) {
                $marks = strlen($ln) > 95 ? 10 : (strlen($ln) > 55 ? 5 : 2);
                $extractedQuestions[$key] = [
                    'question' => $ln,
                    'subject' => $p['subject'],
                    'unit' => $p['topic'] ?: 'General Unit',
                    'marks' => $marks,
                    'count' => 1,
                ];
            } else {
                $extractedQuestions[$key]['count']++;
            }
        }
    }
    if (!empty($p['topic'])) {
        foreach (array_map('trim', explode(',', (string)$p['topic'])) as $tp) {
            if ($tp !== '') {
                $freqTopics[$tp] = ($freqTopics[$tp] ?? 0) + 1;
            }
        }
    }
}

usort($extractedQuestions, fn($a, $b) => $b['count'] <=> $a['count']);
arsort($freqTopics);

// Include curated syllabus/model-answer high-yield items if PYQ text was scanned/empty
$curatedStmt = db()->prepare("SELECT subject, marks, question FROM model_answers " . ($selectedSubject !== '' ? "WHERE subject LIKE ?" : "") . " ORDER BY marks DESC LIMIT 10");
$curatedStmt->execute($selectedSubject !== '' ? ["%$selectedSubject%"] : []);
$curated = $curatedStmt->fetchAll();
?>
<div class="panel">
    <h2>⭐ Important Question Finder</h2>
    <div class="notice" style="margin-bottom:14px">
        <b>Disclaimer:</b> Highlighted topics and repeated questions are estimated from uploaded previous-year papers and reference material. They are <b>not guaranteed examination questions</b>.
    </div>

    <form method="get" class="filter-grid">
        <input type="hidden" name="tab" value="important-questions">
        <div>
            <label>Filter by Subject</label>
            <input name="imp_subject" value="<?= e($selectedSubject) ?>" placeholder="e.g. DBMS, TOC, Web Technology">
        </div>
        <div class="filter-actions">
            <button type="submit">Analyze Papers</button>
            <a class="btn secondary" href="study-hub.php?tab=important-questions">Show All</a>
        </div>
    </form>
</div>

<div class="split">
    <div class="panel">
        <h3>Frequently Repeated &amp; Exam-Style Questions</h3>
        <?php if ($extractedQuestions): ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Question</th><th>Subject · Unit</th><th>Marks</th><th>Freq</th></tr></thead>
                    <tbody>
                        <?php foreach (array_slice($extractedQuestions, 0, 15) as $eq): ?>
                            <tr>
                                <td class="small"><?= e($eq['question']) ?></td>
                                <td class="small"><?= e($eq['subject']) ?> · <?= e($eq['unit']) ?></td>
                                <td><span class="tag"><?= (int)$eq['marks'] ?>M</span></td>
                                <td><b><?= (int)$eq['count'] ?>x</b></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="muted small">No extractable text questions found inside uploaded PYQs yet (upload text-based PYQ PDFs/DOCX or check the reference questions below).</p>
        <?php endif; ?>

        <?php if ($curated): ?>
            <h4 style="margin-top:16px">Reference Exam Questions (Categorized by Marks)</h4>
            <?php foreach ($curated as $cq): ?>
                <div class="comment-item" style="margin-bottom:8px">
                    <span class="tag"><?= (int)$cq['marks'] ?> Marks</span>
                    <span class="tag"><?= e($cq['subject']) ?></span>
                    <p style="margin:6px 0 0"><?= e($cq['question']) ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="panel" style="align-self:start">
        <h3>Recommended Revision Topics</h3>
        <?php if ($freqTopics): ?>
            <?php foreach ($freqTopics as $tp => $cnt): ?>
                <div style="display:flex;justify-content:space-between;padding:6px 0;border-bottom:1px solid #e2e8f0">
                    <b><?= e($tp) ?></b>
                    <span class="tag"><?= $cnt ?> paper(s)</span>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="muted small">Upload PYQs with topic tags (e.g. <code>Normalization, ACID, DFA</code>) in <a href="upload.php">Upload Notes</a> to rank high-frequency revision topics.</p>
        <?php endif; ?>
        <p style="margin-top:14px"><a class="btn secondary" href="study-hub.php?tab=pyq-library">Open PYQ Library</a></p>
    </div>
</div>
