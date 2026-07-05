<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

function reminder_body(array $row): string
{
    $balance = money((float) $row['amount'] + (float) $row['late_fee'] - (float) $row['paid_amount']);

    return "Dear {$row['full_name']},\n\n"
        . "This is a reminder from " . APP_NAME . ".\n"
        . "Your EMI for Loan #{$row['loan_id']} is due on {$row['due_date']}.\n"
        . "Amount due: {$balance}\n\n"
        . "If already paid, please ignore this message.\n\n"
        . "Thank you,\n" . APP_NAME;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $emiId = (int) $_POST['emi_id'];
    $row = fetch_one(
        "SELECT e.*, l.id AS loan_id, c.id AS customer_id, c.full_name, c.email
        FROM emi_schedules e
        JOIN loans l ON l.id = e.loan_id
        JOIN customers c ON c.id = l.customer_id
        WHERE e.id = ?",
        [$emiId]
    );

    if (!$row || !$row['email']) {
        flash('error', 'Customer email is missing.');
        redirect('notifications.php');
    }

    $subject = APP_NAME . ' EMI Reminder - Loan #' . $row['loan_id'];
    $body = reminder_body($row);
    $status = 'Sent';
    $error = null;

    try {
        send_smtp_email($row['email'], $row['full_name'], $subject, $body);
        flash('success', 'Reminder sent to ' . $row['full_name'] . '.');
    } catch (Throwable $exception) {
        $status = 'Failed';
        $error = $exception->getMessage();
        flash('error', 'Email failed: ' . $error);
    }

    execute_query(
        'INSERT INTO email_logs (customer_id, loan_id, emi_schedule_id, to_email, subject, status, error_message) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [(int) $row['customer_id'], (int) $row['loan_id'], $emiId, $row['email'], $subject, $status, $error]
    );

    redirect('notifications.php?days=' . (int) ($_POST['days'] ?? 7) . '&show=' . e($_POST['show'] ?? 'due'));
}

$days = max(1, (int) ($_GET['days'] ?? 7));
$show = $_GET['show'] ?? 'due';
$where = "e.status != 'Paid'";
$params = [];

if ($show === 'overdue') {
    $where .= ' AND e.due_date < CURDATE()';
} else {
    $where .= ' AND e.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)';
    $params[] = $days;
}

$reminders = fetch_all(
    "SELECT e.*, l.id AS loan_id, c.full_name, c.phone, c.email
    FROM emi_schedules e
    JOIN loans l ON l.id = e.loan_id
    JOIN customers c ON c.id = l.customer_id
    WHERE $where
    ORDER BY e.due_date, c.full_name",
    $params
);

$logs = fetch_all(
    "SELECT el.*, c.full_name
    FROM email_logs el
    LEFT JOIN customers c ON c.id = el.customer_id
    ORDER BY el.id DESC
    LIMIT 20"
);

$pageTitle = 'Notifications';
require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <div class="toolbar">
        <h2>Email Reminders</h2>
        <a class="button secondary" href="settings.php">Email Settings</a>
    </div>
    <form class="actions" method="get">
        <select name="show">
            <option value="due" <?= selected($show, 'due') ?>>Due soon</option>
            <option value="overdue" <?= selected($show, 'overdue') ?>>Overdue</option>
        </select>
        <input type="number" min="1" name="days" value="<?= $days ?>" style="max-width:110px">
        <button type="submit">Filter</button>
    </form>
    <table style="margin-top:14px">
        <tr><th>Customer</th><th>Email</th><th>Loan</th><th>Due Date</th><th>Amount Due</th><th>Status</th><th>Action</th></tr>
        <?php foreach ($reminders as $emi): ?>
            <tr>
                <td><?= e($emi['full_name']) ?><br><?= e($emi['phone']) ?></td>
                <td><?= e($emi['email'] ?: 'No email') ?></td>
                <td>#<?= (int) $emi['loan_id'] ?></td>
                <td><?= e($emi['due_date']) ?></td>
                <td><?= money($emi['amount'] + $emi['late_fee'] - $emi['paid_amount']) ?></td>
                <td><span class="status <?= e(strtok($emi['status'], ' ')) ?>"><?= e($emi['status']) ?></span></td>
                <td>
                    <form method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="emi_id" value="<?= (int) $emi['id'] ?>">
                        <input type="hidden" name="days" value="<?= $days ?>">
                        <input type="hidden" name="show" value="<?= e($show) ?>">
                        <button type="submit" <?= !$emi['email'] ? 'disabled' : '' ?>>Send Email</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$reminders): ?><tr><td colspan="7">No EMIs found for this filter.</td></tr><?php endif; ?>
    </table>
</section>

<section class="panel" style="margin-top:16px">
    <h2>Recent Email Log</h2>
    <table>
        <tr><th>Time</th><th>Customer</th><th>Email</th><th>Subject</th><th>Status</th><th>Error</th></tr>
        <?php foreach ($logs as $log): ?>
            <tr>
                <td><?= e($log['sent_at']) ?></td>
                <td><?= e($log['full_name'] ?: '-') ?></td>
                <td><?= e($log['to_email']) ?></td>
                <td><?= e($log['subject']) ?></td>
                <td><span class="status <?= e($log['status']) ?>"><?= e($log['status']) ?></span></td>
                <td><?= e($log['error_message'] ?: '-') ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$logs): ?><tr><td colspan="6">No email attempts yet.</td></tr><?php endif; ?>
    </table>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
