<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    execute_query('INSERT INTO expenses (expense_date, category, amount, notes) VALUES (?, ?, ?, ?)', [
        $_POST['expense_date'],
        trim($_POST['category']),
        (float) $_POST['amount'],
        trim($_POST['notes'] ?? '') ?: null,
    ]);
    flash('success', 'Expense added.');
    redirect('expenses.php');
}

$month = $_GET['month'] ?? date('Y-m');
$expenses = fetch_all("SELECT * FROM expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ? ORDER BY expense_date DESC", [$month]);
$total = fetch_one("SELECT COALESCE(SUM(amount), 0) AS total FROM expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?", [$month])['total'] ?? 0;
$collections = fetch_one("SELECT COALESCE(SUM(amount_paid), 0) AS total FROM payments WHERE DATE_FORMAT(payment_date, '%Y-%m') = ?", [$month])['total'] ?? 0;

$pageTitle = 'Expenses';
require __DIR__ . '/includes/header.php';
?>
<section class="grid cols-3">
    <div class="card metric">Total Collections<strong><?= money($collections) ?></strong></div>
    <div class="card metric">Total Expenses<strong><?= money($total) ?></strong></div>
    <div class="card metric">Net Profit<strong><?= money((float) $collections - (float) $total) ?></strong></div>
</section>
<section class="grid cols-2" style="margin-top:16px">
    <form class="panel form-grid" method="post">
        <?= csrf_field() ?>
        <h2 class="full">Add Expense</h2>
        <label>Date<input type="date" name="expense_date" value="<?= today() ?>" required></label>
        <label>Category<input name="category" required placeholder="Office rent, travel"></label>
        <label>Amount<input type="number" step="0.01" min="1" name="amount" required></label>
        <label class="full">Notes<textarea name="notes"></textarea></label>
        <button type="submit">Save Expense</button>
    </form>
    <div class="panel">
        <form class="actions" method="get">
            <input type="month" name="month" value="<?= e($month) ?>">
            <button type="submit">Filter</button>
        </form>
        <table style="margin-top:14px">
            <tr><th>Date</th><th>Category</th><th>Amount</th></tr>
            <?php foreach ($expenses as $expense): ?>
                <tr>
                    <td><?= e($expense['expense_date']) ?></td>
                    <td><?= e($expense['category']) ?></td>
                    <td><?= money($expense['amount']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$expenses): ?><tr><td colspan="3">No expenses found.</td></tr><?php endif; ?>
        </table>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

