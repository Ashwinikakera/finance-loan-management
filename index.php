<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

$pageTitle = 'Dashboard';

$activeLoans = fetch_one("SELECT COUNT(*) AS total FROM loans WHERE status IN ('Disbursed','Active')")['total'] ?? 0;
$closedLoans = fetch_one("SELECT COUNT(*) AS total FROM loans WHERE status = 'Closed'")['total'] ?? 0;
$portfolio = fetch_one("SELECT COALESCE(SUM(amount), 0) AS total FROM loans WHERE status IN ('Disbursed','Active')")['total'] ?? 0;
$todayCollection = fetch_one('SELECT COALESCE(SUM(amount_paid), 0) AS total FROM payments WHERE payment_date = ?', [today()])['total'] ?? 0;
$monthCollection = fetch_one("SELECT COALESCE(SUM(amount_paid), 0) AS total FROM payments WHERE DATE_FORMAT(payment_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')")['total'] ?? 0;
$overdueAmount = fetch_one("SELECT COALESCE(SUM(amount + late_fee - paid_amount), 0) AS total FROM emi_schedules WHERE due_date < CURDATE() AND status IN ('Pending','Partially Paid','Overdue')")['total'] ?? 0;
$dueToday = fetch_all("SELECT e.*, c.full_name, l.id AS loan_id FROM emi_schedules e JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id WHERE e.due_date = CURDATE() AND e.status != 'Paid' ORDER BY c.full_name");
$overdue = fetch_all("SELECT e.*, c.full_name, l.id AS loan_id FROM emi_schedules e JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id WHERE e.due_date < CURDATE() AND e.status != 'Paid' ORDER BY e.due_date LIMIT 10");

$totalDue = fetch_one("SELECT COALESCE(SUM(amount), 0) AS total FROM emi_schedules WHERE due_date <= CURDATE()")['total'] ?? 0;
$totalCollectedForDue = fetch_one("SELECT COALESCE(SUM(p.amount_paid), 0) AS total FROM payments p JOIN emi_schedules e ON e.id = p.emi_schedule_id WHERE e.due_date <= CURDATE()")['total'] ?? 0;
$collectionEfficiency = (float) $totalDue > 0 ? ((float) $totalCollectedForDue / (float) $totalDue) * 100 : 0;

require __DIR__ . '/includes/header.php';
?>

<section class="grid cols-4">
    <div class="card metric">Active Loans<strong><?= (int) $activeLoans ?></strong></div>
    <div class="card metric">Portfolio Value<strong><?= money($portfolio) ?></strong></div>
    <div class="card metric">Today Collection<strong><?= money($todayCollection) ?></strong></div>
    <div class="card metric">Overdue Amount<strong><?= money($overdueAmount) ?></strong></div>
    <div class="card metric">Closed Loans<strong><?= (int) $closedLoans ?></strong></div>
    <div class="card metric">Monthly Collection<strong><?= money($monthCollection) ?></strong></div>
    <div class="card metric">Collection Efficiency<strong><?= number_format($collectionEfficiency, 1) ?>%</strong></div>
    <div class="card metric">Default Rate<strong><?= (int) $activeLoans > 0 ? number_format(count($overdue) / max(1, (int) $activeLoans) * 100, 1) : '0.0' ?>%</strong></div>
</section>

<section class="grid cols-2" style="margin-top:16px">
    <div class="panel">
        <div class="toolbar">
            <h2>EMIs Due Today</h2>
            <a class="button secondary" href="reports.php?type=due_today">Export</a>
        </div>
        <table>
            <tr><th>Customer</th><th>Loan</th><th>Amount</th><th>Action</th></tr>
            <?php foreach ($dueToday as $emi): ?>
                <tr>
                    <td><?= e($emi['full_name']) ?></td>
                    <td>#<?= (int) $emi['loan_id'] ?></td>
                    <td><?= money($emi['amount'] - $emi['paid_amount']) ?></td>
                    <td><a href="payments.php?emi_id=<?= (int) $emi['id'] ?>">Record</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$dueToday): ?><tr><td colspan="4">No EMIs due today.</td></tr><?php endif; ?>
        </table>
    </div>
    <div class="panel">
        <div class="toolbar">
            <h2>Overdue EMIs</h2>
            <a class="button secondary" href="reports.php?type=overdue">Export</a>
        </div>
        <table>
            <tr><th>Customer</th><th>Due Date</th><th>Amount</th><th>Action</th></tr>
            <?php foreach ($overdue as $emi): ?>
                <tr>
                    <td><?= e($emi['full_name']) ?></td>
                    <td><?= e($emi['due_date']) ?></td>
                    <td><?= money($emi['amount'] + $emi['late_fee'] - $emi['paid_amount']) ?></td>
                    <td><a href="payments.php?emi_id=<?= (int) $emi['id'] ?>">Record</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$overdue): ?><tr><td colspan="4">No overdue EMIs.</td></tr><?php endif; ?>
        </table>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>

