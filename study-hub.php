<?php
require_once 'config.php';
require_login();
require_once __DIR__ . '/study/helpers.php';

$uid = current_user_id();

// Persist Department / Semester / Subject context inside Smart Study Hub
if (isset($_GET['ctx_dept']) || isset($_GET['ctx_sem']) || isset($_GET['ctx_subject'])) {
    $_SESSION['study_ctx'] = [
        'dept' => trim((string)($_GET['ctx_dept'] ?? ($_SESSION['study_ctx']['dept'] ?? $_SESSION['user']['department'] ?? 'CSE'))),
        'sem' => (int)($_GET['ctx_sem'] ?? ($_SESSION['study_ctx']['sem'] ?? $_SESSION['user']['semester'] ?? 5)),
        'subject' => trim((string)($_GET['ctx_subject'] ?? ($_SESSION['study_ctx']['subject'] ?? ''))),
    ];
}
$studyCtx = $_SESSION['study_ctx'] ?? [
    'dept' => (string)($_SESSION['user']['department'] ?? 'CSE'),
    'sem' => (int)($_SESSION['user']['semester'] ?? 5),
    'subject' => '',
];
$ctxDept = (string)$studyCtx['dept'];
$ctxSem = (int)$studyCtx['sem'];
$ctxSubject = (string)$studyCtx['subject'];

$hubTabs = [
    'overview' => ['label' => 'Study Overview', 'icon' => '🏠', 'cat' => 'Overview', 'file' => 'overview.php', 'desc' => 'All 20 smart study tools organized in one workspace'],
    // A. Smart Exam Preparation (1-5)
    'planner' => ['label' => 'Study Planner', 'icon' => '📅', 'cat' => 'A. Exam Preparation', 'file' => 'planner.php', 'desc' => 'Exam date timetable, daily targets & revision schedule'],
    'syllabus' => ['label' => 'Syllabus Tracker', 'icon' => '✅', 'cat' => 'A. Exam Preparation', 'file' => 'syllabus.php', 'desc' => 'Semester units, completed % & uncovered topics'],
    'important-questions' => ['label' => 'Important Questions', 'icon' => '⭐', 'cat' => 'A. Exam Preparation', 'file' => 'important-questions.php', 'desc' => 'Repeated PYQ topic finder by subject, unit & marks'],
    'mock-exam' => ['label' => 'Mock Exams', 'icon' => '📝', 'cat' => 'A. Exam Preparation', 'file' => 'mock-exam.php', 'desc' => 'Timed MCQ + descriptive exams with auto grading'],
    'marks-analyzer' => ['label' => 'Expected Marks', 'icon' => '📈', 'cat' => 'A. Exam Preparation', 'file' => 'marks-analyzer.php', 'desc' => 'Estimated performance range & revision advice'],
    // B. Intelligent Learning (6-10)
    'ask-pdf' => ['label' => 'Ask Your PDF', 'icon' => '📄', 'cat' => 'B. Intelligent Learning', 'file' => 'ask-pdf.php', 'desc' => 'Ask questions about uploaded PDFs in English or Kannada'],
    'mindmap' => ['label' => 'Mind Maps', 'icon' => '🕸️', 'cat' => 'B. Intelligent Learning', 'file' => 'mindmap.php', 'desc' => 'Convert chapters into visual flowcharts & mind maps'],
    'ocr' => ['label' => 'Handwritten OCR', 'icon' => '✍️', 'cat' => 'B. Intelligent Learning', 'file' => 'ocr.php', 'desc' => 'Extract & edit digital text from handwritten images'],
    'flashcards' => ['label' => 'Flashcards', 'icon' => '🃏', 'cat' => 'B. Intelligent Learning', 'file' => 'flashcards.php', 'desc' => 'Spaced-repetition flashcards from notes'],
    'visualizer' => ['label' => 'Concept Visualizer', 'icon' => '🔬', 'cat' => 'B. Intelligent Learning', 'file' => 'visualizer.php', 'desc' => 'Step-by-step concepts, diagrams & examples'],
    // C. Student Improvement (11-15)
    'weak-subjects' => ['label' => 'Weak Subjects', 'icon' => '🎯', 'cat' => 'C. Improvement', 'file' => 'weak-subjects.php', 'desc' => 'Detect weak subjects & get targeted practice'],
    'recommendations' => ['label' => 'Recommended Notes', 'icon' => '💡', 'cat' => 'C. Improvement', 'file' => 'recommendations.php', 'desc' => 'Personalized verified notes for your semester'],
    'streak' => ['label' => 'Study Streak', 'icon' => '🔥', 'cat' => 'C. Improvement', 'file' => 'streak.php', 'desc' => 'Daily active study streak & achievement badges'],
    'timer' => ['label' => 'Focus Timer', 'icon' => '⏱️', 'cat' => 'C. Improvement', 'file' => 'timer.php', 'desc' => 'Configurable Pomodoro timer & focus history'],
    'comparison' => ['label' => 'Performance', 'icon' => '📊', 'cat' => 'C. Improvement', 'file' => 'comparison.php', 'desc' => 'Compare previous vs recent subject scores'],
    // D. Academic & Offline (16-20)
    'pyq-library' => ['label' => 'Previous Year Papers', 'icon' => '📚', 'cat' => 'D. Academic & Offline', 'file' => 'pyq-library.php', 'desc' => 'University, dept, semester & year-wise PYQ archive'],
    'answer-eval' => ['label' => 'Answer Evaluation', 'icon' => '⚖️', 'cat' => 'D. Academic & Offline', 'file' => 'answer-eval.php', 'desc' => 'Check 2, 5 & 10-mark answers against model answers'],
    'toolkit' => ['label' => 'Study Toolkit', 'icon' => '🧮', 'cat' => 'D. Academic & Offline', 'file' => 'toolkit.php', 'desc' => 'Calculator, formulas, unit converter & code refs'],
    'coding-lab' => ['label' => 'Coding Practice', 'icon' => '💻', 'cat' => 'D. Academic & Offline', 'file' => 'coding-lab.php', 'desc' => 'C, C++, Java & isolated browser Python runner'],
    'offline-study' => ['label' => 'Offline Study', 'icon' => '📥', 'cat' => 'D. Academic & Offline', 'file' => 'offline-study.php', 'desc' => 'Save notes, flashcards & quizzes for offline use'],
];

$activeTab = (string)($_GET['tab'] ?? 'overview');
if (!isset($hubTabs[$activeTab])) {
    $activeTab = 'overview';
}

$subjectsList = db()->query("
    SELECT DISTINCT name FROM subjects
    UNION
    SELECT DISTINCT subject AS name FROM notes
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_COLUMN);

$pageTitle = 'Smart Study Hub · ' . $hubTabs[$activeTab]['label'];
require 'header.php';
?>
<div class="hub-banner panel">
    <div class="section-head" style="margin:0">
        <div>
            <h1 style="margin:0 0 4px">🧠 Smart Study Hub</h1>
            <p class="muted" style="margin:0">20 integrated exam preparation, AI learning, performance analytics, coding &amp; offline tools.</p>
        </div>
        <form method="get" class="hub-context-form">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
            <input name="ctx_dept" value="<?= e($ctxDept) ?>" placeholder="Dept (e.g. CSE)" style="width:110px;margin:0">
            <select name="ctx_sem" style="width:105px;margin:0">
                <option value="0">All Sem</option>
                <?php for ($i = 1; $i <= 8; $i++): ?>
                    <option value="<?= $i ?>" <?= $ctxSem === $i ? 'selected' : '' ?>>Sem <?= $i ?></option>
                <?php endfor; ?>
            </select>
            <select name="ctx_subject" style="width:190px;margin:0">
                <option value="">All Subjects</option>
                <?php foreach ($subjectsList as $subName): ?>
                    <option value="<?= e($subName) ?>" <?= $ctxSubject === $subName ? 'selected' : '' ?>><?= e($subName) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="mini-btn">Apply Context</button>
        </form>
    </div>

    <div class="hub-nav-groups">
        <?php
        $grouped = [];
        foreach ($hubTabs as $slug => $meta) {
            $grouped[$meta['cat']][$slug] = $meta;
        }
        foreach ($grouped as $catName => $items):
        ?>
            <div class="hub-nav-group">
                <span class="hub-cat-label"><?= e($catName) ?>:</span>
                <div class="hub-pills">
                    <?php foreach ($items as $slug => $meta): ?>
                        <a class="hub-pill <?= $slug === $activeTab ? 'active' : '' ?>"
                           href="study-hub.php?tab=<?= e($slug) ?>">
                            <?= $meta['icon'] ?> <?= e($meta['label']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php
$partialPath = __DIR__ . '/study/' . $hubTabs[$activeTab]['file'];
if (is_file($partialPath)) {
    require $partialPath;
}
require 'footer.php';
