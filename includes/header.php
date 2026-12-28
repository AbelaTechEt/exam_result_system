<?php
require_once __DIR__ . '/bootstrap.php';
$user = current_user();
$pageTitle = $pageTitle ?? 'Exam & Results';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · ExamFlow</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <script defer src="assets/js/app.js?v=<?= (int) filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= $user ? 'dashboard.php' : 'index.php' ?>">
        <span class="brand-mark">EF</span>
        <span>ExamFlow<small>Examination &amp; Results</small></span>
    </a>
    <?php if ($user): ?>
    <nav class="main-nav">
        <a href="dashboard.php">Dashboard</a>
        <?php if (can_manage()): ?>
        <a href="subjects.php">Subjects</a>
        <a href="exams.php">Exams</a>
        <a href="questions.php">Questions</a>
        <?php if (($user['role'] ?? '') === 'admin'): ?><a href="users.php">Users</a><?php endif; ?>
        <a href="grade.php">Grading</a>
        <a href="report.php">Reports</a>
        <?php else: ?>
        <a href="exams.php">Available exams</a>
        <a href="results.php">My results</a>
        <?php endif; ?>
        <a href="profile.php">Profile</a>
    </nav>
    <div class="user-pill">
        <span><?= e($user['full_name']) ?></span>
        <small><?= e(ucfirst($user['role'])) ?></small>
        <form method="post" action="logout.php" class="logout-form">
            <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
            <button class="logout-link" type="submit">Logout</button>
        </form>
    </div>
    <?php else: ?>
    <nav class="main-nav">
        <a href="login.php">Sign in</a>
        <a class="button button-small" href="register.php">Student registration</a>
    </nav>
    <?php endif; ?>
</header>
<main class="container">
<?php foreach (consume_flashes() as $message): ?>
<div class="alert alert-<?= e($message['type']) ?>" role="status"><?= e($message['message']) ?></div>
<?php endforeach; ?>