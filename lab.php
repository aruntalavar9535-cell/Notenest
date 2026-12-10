<?php
require_once 'config.php';
$pageTitle = 'Lab Programs';

$recentLabs = db()->query("
    SELECT lp.*, COALESCE(NULLIF(lp.uploader_name, ''), u.name) AS uploader,
           (SELECT COUNT(*) FROM lab_program_likes lpl WHERE lpl.program_id = lp.id) AS like_count
    FROM lab_programs lp
    JOIN users u ON u.id = lp.user_id
    ORDER BY lp.created_at DESC
    LIMIT 3
")->fetchAll();

require 'header.php';
?>
<div class="panel">
    <div class="section-head">
        <div>
            <h1 style="margin-top:0">Community Lab Program Share</h1>
            <p class="muted" style="margin-bottom:0">Share your own C, C++, Java, Python, PHP, SQL, or Web lab programs and browse code shared by classmates.</p>
        </div>
        <div class="action-bar" style="margin:0">
            <a class="btn btn-lab-share" href="share-lab.php">+ Share Lab Program</a>
            <a class="btn btn-lab-browse" href="lab-programs.php">Browse Shared Labs</a>
        </div>
    </div>

    <?php if ($recentLabs): ?>
        <div class="grid" style="margin-top:16px">
            <?php foreach ($recentLabs as $p): ?>
                <?php render_lab_card($p); ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<h2>Web Technology Lab – 10 Built-in Experiments</h2>
<p class="muted">Interactive learning tools bringing the BCSL504 lab manual topics into NoteNest.</p>
<div class="grid">
    <a class="card" href="lab-html.php"><h3>01 · HTML Basics</h3><p>Headings, paragraphs, marquee-style text, blockquote, pre and text formatting.</p></a>
    <a class="card" href="lab-timetable.php"><h3>02 · HTML Tables</h3><p>Timetable with rowspan, colspan, header, footer and coloured cells.</p></a>
    <a class="card" href="lab-css.php"><h3>03 · External CSS</h3><p>Selectors, pseudo-classes, attributes and semantic elements.</p></a>
    <a class="card" href="upload.php"><h3>04 · HTML Forms</h3><p>Add Notes form with styled controls, selects, file upload and validation.</p></a>
    <a class="card" href="lab-newspaper.php"><h3>05 · Semantic HTML</h3><p>Header, nav, section, article, aside, figure and footer.</p></a>
    <a class="card" href="lab-calculator.php"><h3>06 · JavaScript Calculator</h3><p>Arithmetic, remainder, power, square root and square.</p></a>
    <a class="card" href="lab-json.php"><h3>07 · JavaScript &amp; JSON</h3><p>JSON parsing, dates, CSV conversion and SHA-256 hash.</p></a>
    <a class="card" href="lab-php.php"><h3>08 · PHP &amp; Database</h3><p>Live visitor count and student record selection sort.</p></a>
    <a class="card" href="lab-jquery.php"><h3>09 · jQuery DOM</h3><p>Append content, animate a div and change its colour.</p></a>
    <a class="card" href="lab-ajax.php"><h3>10 · AJAX Operations</h3><p>Fetch text, jQuery AJAX, getJSON and JSON parsing.</p></a>
</div>

<?php require 'footer.php'; ?>
