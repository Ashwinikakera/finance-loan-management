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

    if ($action === 'save_email_settings') {
        $settings = fetch_one('SELECT id FROM email_settings ORDER BY id LIMIT 1');
        $params = [
            trim($_POST['smtp_host'] ?? ''),
            (int) $_POST['smtp_port'],
            $_POST['smtp_encryption'],
            trim($_POST['smtp_username'] ?? '') ?: null,
            trim($_POST['smtp_password'] ?? '') ?: null,
            trim($_POST['from_email'] ?? '') ?: null,
            trim($_POST['from_name'] ?? APP_NAME) ?: APP_NAME,
        ];

        if ($settings) {
            $params[] = (int) $settings['id'];
            execute_query(
                'UPDATE email_settings SET smtp_host=?, smtp_port=?, smtp_encryption=?, smtp_username=?, smtp_password=?, from_email=?, from_name=? WHERE id=?',
                $params
            );
        } else {
            execute_query(
                'INSERT INTO email_settings (smtp_host, smtp_port, smtp_encryption, smtp_username, smtp_password, from_email, from_name) VALUES (?, ?, ?, ?, ?, ?, ?)',
                $params
            );
        }

        flash('success', 'Email settings saved.');
        redirect('settings.php');
    }
}

$loanTypes = fetch_all('SELECT * FROM loan_types ORDER BY name');
$templates = fetch_all('SELECT * FROM email_templates ORDER BY template_key');
$emailSettings = fetch_one('SELECT * FROM email_settings ORDER BY id LIMIT 1') ?: [
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => 587,
    'smtp_encryption' => 'tls',
    'smtp_username' => '',
    'smtp_password' => '',
    'from_email' => '',
    'from_name' => APP_NAME,
];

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
    <h2>Email Settings</h2>
    <form class="form-grid" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_email_settings">
        <label>SMTP Host<input name="smtp_host" value="<?= e($emailSettings['smtp_host']) ?>" required></label>
        <label>SMTP Port<input type="number" name="smtp_port" value="<?= e((string) $emailSettings['smtp_port']) ?>" required></label>
        <label>Encryption
            <select name="smtp_encryption">
                <?php foreach (['tls','ssl','none'] as $option): ?>
                    <option value="<?= e($option) ?>" <?= selected($emailSettings['smtp_encryption'], $option) ?>><?= strtoupper(e($option)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>SMTP Email / Username<input type="email" name="smtp_username" value="<?= e($emailSettings['smtp_username']) ?>"></label>
        <label>SMTP Password<input type="password" name="smtp_password" value="<?= e($emailSettings['smtp_password']) ?>"></label>
        <label>From Email<input type="email" name="from_email" value="<?= e($emailSettings['from_email']) ?>" placeholder="Leave blank to use SMTP email"></label>
        <label>From Name<input name="from_name" value="<?= e($emailSettings['from_name']) ?>"></label>
        <button type="submit">Save Email Settings</button>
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
