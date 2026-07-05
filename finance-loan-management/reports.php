<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

function output_csv(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

$type = $_GET['type'] ?? '';
if ($type === 'overdue') {
    $rows = fetch_all("SELECT c.full_name, c.phone, l.id AS loan_id, e.due_date, e.amount, e.paid_amount, e.late_fee
        FROM emi_schedules e JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id
        WHERE e.due_date < CURDATE() AND e.status != 'Paid' ORDER BY e.due_date");
    output_csv('overdue-emis.csv', ['Customer','Phone','Loan ID','Due Date','Amount','Paid','Late Fee'], $rows);
}

if ($type === 'due_today') {
    $rows = fetch_all("SELECT c.full_name, c.phone, l.id AS loan_id, e.due_date, e.amount, e.paid_amount
        FROM emi_schedules e JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id
        WHERE e.due_date = CURDATE() AND e.status != 'Paid' ORDER BY c.full_name");
    output_csv('emis-due-today.csv', ['Customer','Phone','Loan ID','Due Date','Amount','Paid'], $rows);
}

if ($type === 'collections') {
    $month = $_GET['month'] ?? date('Y-m');
    $rows = fetch_all("SELECT p.payment_date, p.receipt_no, c.full_name, l.id AS loan_id, p.amount_paid, p.payment_mode, p.reference_no
        FROM payments p JOIN emi_schedules e ON e.id = p.emi_schedule_id JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id
        WHERE DATE_FORMAT(p.payment_date, '%Y-%m') = ? ORDER BY p.payment_date DESC", [$month]);
    output_csv('monthly-collections.csv', ['Date','Receipt','Customer','Loan ID','Amount','Mode','Reference'], $rows);
}

$month = date('Y-m');
$collections = fetch_all("SELECT p.*, c.full_name, l.id AS loan_id FROM payments p JOIN emi_schedules e ON e.id = p.emi_schedule_id JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id WHERE DATE_FORMAT(p.payment_date, '%Y-%m') = ? ORDER BY p.payment_date DESC LIMIT 20", [$month]);
$overdue = fetch_all("SELECT e.*, c.full_name, c.phone, l.id AS loan_id FROM emi_schedules e JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id WHERE e.due_date < CURDATE() AND e.status != 'Paid' ORDER BY e.due_date LIMIT 20");

$pageTitle = 'Reports';
require __DIR__ . '/includes/header.php';
?>
<section class="grid cols-3">
    <a class="button" href="reports.php?type=collections&month=<?= e($month) ?>">Export Monthly Collections</a>
    <a class="button" href="reports.php?type=overdue">Export Overdue Loans</a>
    <a class="button" href="reports.php?type=due_today">Export Due Today</a>
</section>
<section class="grid cols-2" style="margin-top:16px">
    <div class="panel">
        <h2>Recent Collections</h2>
        <table>
            <tr><th>Date</th><th>Customer</th><th>Receipt</th><th>Amount</th></tr>
            <?php foreach ($collections as $payment): ?>
                <tr>
                    <td><?= e($payment['payment_date']) ?></td>
                    <td><?= e($payment['full_name']) ?></td>
                    <td><?= e($payment['receipt_no']) ?></td>
                    <td><?= money($payment['amount_paid']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$collections): ?><tr><td colspan="4">No collections this month.</td></tr><?php endif; ?>
        </table>
    </div>
    <div class="panel">
        <h2>Overdue Loans</h2>
        <table>
            <tr><th>Customer</th><th>Phone</th><th>Due</th><th>Amount</th></tr>
            <?php foreach ($overdue as $emi): ?>
                <tr>
                    <td><?= e($emi['full_name']) ?></td>
                    <td><?= e($emi['phone']) ?></td>
                    <td><?= e($emi['due_date']) ?></td>
                    <td><?= money($emi['amount'] + $emi['late_fee'] - $emi['paid_amount']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$overdue): ?><tr><td colspan="4">No overdue loans.</td></tr><?php endif; ?>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

