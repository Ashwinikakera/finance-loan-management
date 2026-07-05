<?php $pageTitle = $pageTitle ?? APP_NAME; ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<aside class="sidebar">
    <div class="brand">
        <span>Samruddi</span>
        <small>Finance</small>
    </div>
    <nav>
        <a href="index.php" class="<?= current_path() === 'index.php' ? 'active' : '' ?>">Dashboard</a>
        <a href="customers.php" class="<?= current_path() === 'customers.php' ? 'active' : '' ?>">Customers</a>
        <a href="loans.php" class="<?= current_path() === 'loans.php' ? 'active' : '' ?>">Loans</a>
        <a href="documents.php" class="<?= current_path() === 'documents.php' ? 'active' : '' ?>">Documents</a>
        <a href="notifications.php" class="<?= current_path() === 'notifications.php' ? 'active' : '' ?>">Notifications</a>
        <a href="reports.php" class="<?= current_path() === 'reports.php' ? 'active' : '' ?>">Reports</a>
        <a href="expenses.php" class="<?= current_path() === 'expenses.php' ? 'active' : '' ?>">Expenses</a>
        <a href="settings.php" class="<?= current_path() === 'settings.php' ? 'active' : '' ?>">Settings</a>
    </nav>
    <a class="logout" href="logout.php">Logout</a>
</aside>
<main class="main">
    <header class="topbar">
        <div>
            <h1><?= e($pageTitle) ?></h1>
            <p><?= date('l, d M Y') ?></p>
        </div>
        <span class="pill"><?= e($_SESSION['admin_username'] ?? 'Admin') ?></span>
    </header>

    <?php foreach (consume_flash() as $message): ?>
        <div class="flash <?= e($message['type']) ?>"><?= e($message['message']) ?></div>
    <?php endforeach; ?>
