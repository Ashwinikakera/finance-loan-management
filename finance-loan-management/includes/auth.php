<?php

declare(strict_types=1);

function login_admin(string $username, string $password): bool
{
    $admin = fetch_one('SELECT * FROM admins WHERE username = ?', [$username]);
    if (!$admin) {
        return false;
    }

    $validPassword = password_verify($password, $admin['password_hash']);

    if (!$validPassword && hash_equals($admin['password_hash'], $password)) {
        $validPassword = true;
        execute_query('UPDATE admins SET password_hash = ? WHERE id = ?', [
            password_hash($password, PASSWORD_DEFAULT),
            (int) $admin['id'],
        ]);
    }

    if (!$validPassword) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
    $_SESSION['last_activity'] = time();

    return true;
}

function require_login(): void
{
    if (empty($_SESSION['admin_id'])) {
        redirect('login.php');
    }

    if (!empty($_SESSION['last_activity']) && time() - (int) $_SESSION['last_activity'] > SESSION_TIMEOUT_SECONDS) {
        session_destroy();
        session_start();
        flash('warning', 'Session expired. Please login again.');
        redirect('login.php');
    }

    $_SESSION['last_activity'] = time();
}

function logout_admin(): never
{
    session_destroy();
    redirect('login.php');
}
