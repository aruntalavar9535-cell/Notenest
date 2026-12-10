<?php require_once __DIR__ . '/config.php'; ?>
<!doctype html>
<html lang="<?= e(current_lang()) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#172554">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= isset($pageTitle) ? e($pageTitle) . ' | ' : '' ?>NoteNest</title>
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="assets/icon-192.png" type="image/png">
<link rel="stylesheet" href="assets/style.css?v=<?= (int)@filemtime(__DIR__ . '/assets/style.css') ?>">
<script defer src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script defer src="assets/offline.js?v=<?= (int)@filemtime(__DIR__ . '/assets/offline.js') ?>"></script>
</head>
<body>
<header class="topbar">
  <div class="brand-row">
    <a class="brand" href="index.php">📚 NoteNest</a>
    <span id="net-status" class="status-pill">🟢 Online</span>
    <button type="button" id="install-pwa-btn" class="mini-btn hidden">📲 Install App</button>
  </div>
  <nav>
    <a href="index.php"><?= e(t('nav_home')) ?></a>
    <a href="notes.php"><?= e(t('nav_browse')) ?></a>
    <a href="study-hub.php" class="nav-hub-link">🧠 <?= e(t('nav_study_hub')) ?></a>
    <a href="offline-notes.php"><?= e(t('nav_offline')) ?></a>
    <a href="ai-assistant.php"><?= e(t('nav_ai')) ?></a>
    <a href="quiz.php"><?= e(t('nav_quiz')) ?></a>
    <a href="forum.php"><?= e(t('nav_forum')) ?></a>
    <a href="chat.php"><?= e(t('nav_chat')) ?></a>
    <a href="lab-programs.php"><?= e(t('nav_labs')) ?></a>
    <a href="lab.php"><?= e(t('nav_lab_demos')) ?></a>
    <?php if (logged_in()): ?>
      <a href="upload.php"><?= e(t('nav_upload')) ?></a>
      <a href="my-notes.php">My Notes</a>
      <a href="saved-notes.php">Bookmarks</a>
      <a href="dashboard.php"><?= e(t('nav_dashboard')) ?></a>
      <a href="profile.php">Profile</a>
      <?php if (is_admin()): ?>
        <a href="admin.php">Admin</a>
      <?php endif; ?>
      <a href="logout.php">Logout (<?= e($_SESSION['user']['name']) ?>)</a>
    <?php else: ?>
      <a href="login.php">Login</a>
      <a href="register.php">Register</a>
    <?php endif; ?>
  </nav>
  <div class="topbar-tools">
    <a class="tool-pill" href="?lang=<?= current_lang() === 'en' ? 'kn' : 'en' ?>" title="Switch Language">
      <?= current_lang() === 'en' ? 'ಕನ್ನಡ' : 'English' ?>
    </a>
    <button type="button" class="tool-pill" id="font-dec" title="Decrease font size">A-</button>
    <button type="button" class="tool-pill" id="font-inc" title="Increase font size">A+</button>
    <button type="button" class="tool-pill" id="theme-toggle" title="Toggle dark mode">🌙</button>
  </div>
</header>
<main class="container">
<?php show_flash(); ?>
