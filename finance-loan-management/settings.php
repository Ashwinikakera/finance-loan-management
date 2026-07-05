<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_loan_type') {
        execute_query('INSERT INTO loan_types (name, interest_rate, min_tenure, max_tenure) VALUES (?, ?, ?, ?)', [
            trim($_POST['name']),
            (float) $_POST['interest_rate'],
            (int) $_POST['min_tenure'],
            (int) $_POST['max_tenure'],
        ]);
        flash('success', 'Loan type added.');
        redirect('settings.php');
    }

    if ($action === 'change_password') {
        $admin = fetch_one('SELECT * FROM admins WHERE id = ?', [(int) $_SESSION['admin_id']]);
        if (!$admin || !password_verify($_POST['current_password'] ?? '', $admin['password_hash'])) {
            flash('error', 'Current password is incorrect.');
            redirect('settings.php');
        }

        if (($_POST['new_password'] ?? '') !== ($_POST['confirm_password'] ?? '')) {
            flash('error', 'New password and confirmation do not match.');
            redirect('settings.php');
        }

        execute_query('UPDATE admins SET password_hash = ? WHERE id = ?', [
            password_hash($_POST['new_password'], PASSWORD_DEFAULT),
            (int) $_SESSION['admin_id'],
        ]);
        flash('success', 'Password changed.');
        redirect('settings.php');
    }
}

$loanTypes = fetch_all('SELECT * FROM loan_types ORDER BY name');
$templates = fetch_all('SELECT * FROM email_templates ORDER BY template_key');

$pageTitle = 'Settings';
require __DIR__ . '/includes/header.php';
?>
<section class="grid cols-2">
    <form class="panel form-grid" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add_loan_type">
        <h2 class="full">Add Loan Type</h2>
        <label>Name<input name="name" required></label>
        <label>Interest Rate %<input type="number" step="0.01" min="0" name="interest_rate" required></label>
        <label>Min Tenure<input type="number" min="1" name="min_tenure" required></label>
        <label>Max Tenure<input type="number" min="1" name="max_tenure" required></label>
        <button type="submit">Save Loan Type</button>
    </form>
    <form class="panel form-grid" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <h2 class="full">Change Password</h2>
        <label>Current Password<input type="password" name="current_password" required></label>
        <label>New Password<input type="password" name="new_password" required minlength="8"></label>
        <label>Confirm Password<input type="password" name="confirm_password" required minlength="8"></label>
        <button type="submit">Change Password</button>
    </form>
</section>

<section class="panel" style="margin-top:16px">
    <div class="toolbar">
        <h2>Loan Types</h2>
        <a class="button" href="backup.php">Create Backup</a>
    </div>
    <table>
        <tr><th>Name</th><th>Default Interest</th><th>Tenure Range</th></tr>
        <?php foreach ($loanTypes as $type): ?>
            <tr>
                <td><?= e($type['name']) ?></td>
                <td><?= e($type['interest_rate']) ?>%</td>
                <td><?= (int) $type['min_tenure'] ?> - <?= (int) $type['max_tenure'] ?> months</td>
            </tr>
        <?php endforeach; ?>
    </table>
</section>

<section class="panel" style="margin-top:16px">
    <h2>Email Templates</h2>
    <table>
        <tr><th>Key</th><th>Subject</th><th>Body</th></tr>
        <?php foreach ($templates as $template): ?>
            <tr>
                <td><?= e($template['template_key']) ?></td>
                <td><?= e($template['subject']) ?></td>
                <td><?= e($template['body']) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

