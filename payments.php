<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $emiId = (int) $_POST['emi_id'];
    $amount = (float) $_POST['amount_paid'];
    $emi = fetch_one('SELECT * FROM emi_schedules WHERE id = ?', [$emiId]);
    if (!$emi) {
        flash('error', 'EMI not found.');
        redirect('index.php');
    }

    $receiptNo = 'RCP-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
    execute_query(
        'INSERT INTO payments (emi_schedule_id, amount_paid, payment_date, payment_mode, reference_no, receipt_no) VALUES (?, ?, ?, ?, ?, ?)',
        [$emiId, $amount, $_POST['payment_date'], $_POST['payment_mode'], trim($_POST['reference_no'] ?? '') ?: null, $receiptNo]
    );

    $newPaid = (float) $emi['paid_amount'] + $amount;
    $due = (float) $emi['amount'] + (float) $emi['late_fee'];
    $status = $newPaid >= $due ? 'Paid' : 'Partially Paid';
    execute_query('UPDATE emi_schedules SET paid_amount = ?, status = ? WHERE id = ?', [$newPaid, $status, $emiId]);

    $remaining = fetch_one("SELECT COUNT(*) AS total FROM emi_schedules WHERE loan_id = ? AND status != 'Paid'", [(int) $emi['loan_id']])['total'] ?? 0;
    if ((int) $remaining === 0) {
        execute_query('UPDATE loans SET status = ?, closed_at = ? WHERE id = ?', ['Closed', today(), (int) $emi['loan_id']]);
    } else {
        execute_query("UPDATE loans SET status = 'Active' WHERE id = ? AND status IN ('Disbursed','Approved')", [(int) $emi['loan_id']]);
    }

    flash('success', 'Payment recorded. Receipt: ' . $receiptNo);
    redirect('loans.php?action=view&id=' . (int) $emi['loan_id']);
}

$emiId = (int) ($_GET['emi_id'] ?? 0);
$emi = fetch_one('SELECT e.*, l.id AS loan_id, c.full_name FROM emi_schedules e JOIN loans l ON l.id = e.loan_id JOIN customers c ON c.id = l.customer_id WHERE e.id = ?', [$emiId]);
if (!$emi) {
    flash('error', 'EMI not found.');
    redirect('index.php');
}

$pageTitle = 'Record Payment';
require __DIR__ . '/includes/header.php';
?>
<form class="panel form-grid" method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="emi_id" value="<?= (int) $emi['id'] ?>">
    <div class="full">
        <h2><?= e($emi['full_name']) ?> - Loan #<?= (int) $emi['loan_id'] ?></h2>
        <p>Due <?= e($emi['due_date']) ?> | Remaining <?= money($emi['amount'] + $emi['late_fee'] - $emi['paid_amount']) ?></p>
    </div>
    <label>Amount Paid<input type="number" step="0.01" min="1" name="amount_paid" value="<?= e((string) ($emi['amount'] + $emi['late_fee'] - $emi['paid_amount'])) ?>" required></label>
    <label>Payment Date<input type="date" name="payment_date" value="<?= today() ?>" required></label>
    <label>Mode
        <select name="payment_mode">
            <?php foreach (['Cash','UPI','Bank Transfer','Cheque','Other'] as $mode): ?>
                <option><?= e($mode) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Reference No<input name="reference_no"></label>
    <div class="actions full">
        <button type="submit">Record Payment</button>
        <a class="button secondary" href="loans.php?action=view&id=<?= (int) $emi['loan_id'] ?>">Cancel</a>
    </div>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>

