<?php

require __DIR__ . '/includes/bootstrap.php';

if (!empty($_SESSION['admin_id'])) {
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if (login_admin(trim($_POST['username'] ?? ''), $_POST['password'] ?? '')) {
        redirect('index.php');
    }

    flash('error', 'Invalid username or password.');
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="login-page">
    <form class="login-box" method="post">
        <?= csrf_field() ?>
        <h1>Samruddi Finance</h1>
        <p>Login to manage customers, loans, EMIs, and payments.</p>
        <?php foreach (consume_flash() as $message): ?>
            <div class="flash <?= e($message['type']) ?>"><?= e($message['message']) ?></div>
        <?php endforeach; ?>
        <label>Username
            <input name="username" required autofocus>
        </label>
        <br>
        <label>Password
            <input type="password" name="password" required>
        </label>
        <br>
        <button type="submit">Login</button>
    </form>
</body>
</html>
