<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

$action = $_GET['action'] ?? 'list';
$id = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postAction = $_POST['action'] ?? '';

    if ($postAction === 'save_loan') {
        execute_query(
            'INSERT INTO loans
            (customer_id, loan_type_id, amount, tenure, interest_rate, interest_period, interest_type, processing_fee, other_charges, co_applicant_name, co_applicant_phone, security_type, guarantor_name, guarantor_phone, security_details)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $_POST['customer_id'],
                (int) $_POST['loan_type_id'],
                (float) $_POST['amount'],
                (int) $_POST['tenure'],
                (float) $_POST['interest_rate'],
                $_POST['interest_period'],
                $_POST['interest_type'],
                (float) ($_POST['processing_fee'] ?? 0),
                0,
                trim($_POST['co_applicant_name'] ?? '') ?: null,
                trim($_POST['co_applicant_phone'] ?? '') ?: null,
                trim($_POST['security_type'] ?? '') ?: null,
                trim($_POST['guarantor_name'] ?? '') ?: null,
                trim($_POST['guarantor_phone'] ?? '') ?: null,
                trim($_POST['security_details'] ?? '') ?: null,
            ]
        );
        flash('success', 'Loan application created.');
        redirect('loans.php');
    }

    if ($postAction === 'change_status') {
        $loanId = (int) $_POST['loan_id'];
        $status = $_POST['status'];
        if ($status === 'Disbursed' || $status === 'Active') {
            $disbursedAt = $_POST['disbursed_at'] ?: today();
            execute_query('UPDATE loans SET status = ?, disbursed_at = ? WHERE id = ?', [$status, $disbursedAt, $loanId]);
            generate_schedule_for_loan($loanId, date('Y-m-d', strtotime($disbursedAt . ' +1 month')));
        } elseif ($status === 'Closed') {
            execute_query('UPDATE loans SET status = ?, closed_at = ? WHERE id = ?', [$status, today(), $loanId]);
        } else {
            execute_query('UPDATE loans SET status = ? WHERE id = ?', [$status, $loanId]);
        }

        flash('success', 'Loan status updated.');
        redirect('loans.php?action=view&id=' . $loanId);
    }
}

if ($action === 'create') {
    $customers = fetch_all('SELECT id, full_name, phone FROM customers ORDER BY full_name');
    $loanTypes = fetch_all('SELECT * FROM loan_types ORDER BY name');
    $selectedCustomer = (int) ($_GET['customer_id'] ?? 0);
    $pageTitle = 'New Loan Application';
    require __DIR__ . '/includes/header.php';
    ?>
    <form class="panel form-grid" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_loan">
        <label>Customer
            <select name="customer_id" required>
                <option value="">Select customer</option>
                <?php foreach ($customers as $customer): ?>
                    <option value="<?= (int) $customer['id'] ?>" <?= (int) $customer['id'] === $selectedCustomer ? 'selected' : '' ?>>
                        <?= e($customer['full_name']) ?> - <?= e($customer['phone']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Loan Type
            <select name="loan_type_id" required>
                <?php foreach ($loanTypes as $type): ?>
                    <option value="<?= (int) $type['id'] ?>"><?= e($type['name']) ?> (<?= e($type['interest_rate']) ?>%)</option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Loan Amount<input type="number" step="0.01" min="1" name="amount" required></label>
        <label>Tenure Months<input type="number" min="1" name="tenure" required></label>
        <label>Interest Rate %<input type="number" step="0.01" min="0" name="interest_rate" required></label>
        <label>Interest Rate Basis
            <select name="interest_period">
                <option>Monthly</option>
                <option>Yearly</option>
            </select>
        </label>
        <label>Interest Type
            <select name="interest_type">
                <option>Reducing Balance</option>
                <option>Flat</option>
            </select>
        </label>
        <label>Processing Fee<input type="number" step="0.01" min="0" name="processing_fee" value="0"></label>
        <label>Co-applicant Name<input name="co_applicant_name"></label>
        <label>Co-applicant Phone<input name="co_applicant_phone"></label>
        <label>Security / Guarantee Type
            <select name="security_type">
                <option value="">None</option>
                <option>Guarantor</option>
                <option>Bike RC and Key</option>
                <option>Asset Documents / Letters</option>
                <option>Other Security</option>
            </select>
        </label>
        <label>Guarantor / Asset Holder Name<input name="guarantor_name"></label>
        <label>Guarantor / Contact Phone<input name="guarantor_phone"></label>
        <label class="full">Security Details
            <textarea name="security_details" placeholder="Example: Bike RC number, key collected, asset letter details, guarantor address, or any custom condition"></textarea>
        </label>
        <div class="actions full">
            <button type="submit">Create Application</button>
            <a class="button secondary" href="loans.php">Cancel</a>
        </div>
    </form>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

if ($action === 'view' && $id > 0) {
    $loan = fetch_one('SELECT l.*, c.full_name, c.phone, lt.name AS loan_type FROM loans l JOIN customers c ON c.id = l.customer_id JOIN loan_types lt ON lt.id = l.loan_type_id WHERE l.id = ?', [$id]);
    if (!$loan) {
        flash('error', 'Loan not found.');
        redirect('loans.php');
    }
    $emis = fetch_all('SELECT * FROM emi_schedules WHERE loan_id = ? ORDER BY installment_no', [$id]);
    $documents = fetch_all('SELECT * FROM documents WHERE loan_id = ? ORDER BY id DESC', [$id]);
    $paid = fetch_one('SELECT COALESCE(SUM(p.amount_paid), 0) AS total FROM payments p JOIN emi_schedules e ON e.id = p.emi_schedule_id WHERE e.loan_id = ?', [$id])['total'] ?? 0;
    $outstanding = fetch_one("SELECT COALESCE(SUM(amount + late_fee - paid_amount), 0) AS total FROM emi_schedules WHERE loan_id = ? AND status != 'Paid'", [$id])['total'] ?? 0;
    $pageTitle = 'Loan Detail';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="toolbar">
        <div>
            <h2>Loan #<?= (int) $loan['id'] ?> - <?= e($loan['full_name']) ?></h2>
            <p><?= e($loan['loan_type']) ?> | <?= money($loan['amount']) ?> | <?= e($loan['interest_rate']) ?>% <?= e($loan['interest_period'] ?? 'Yearly') ?> | <?= e($loan['interest_type']) ?></p>
        </div>
        <span class="status <?= e($loan['status']) ?>"><?= e($loan['status']) ?></span>
    </div>
    <section class="grid cols-3">
        <div class="card metric">Paid<strong><?= money($paid) ?></strong></div>
        <div class="card metric">Outstanding<strong><?= money($outstanding) ?></strong></div>
        <div class="card metric">Tenure<strong><?= (int) $loan['tenure'] ?> months</strong></div>
    </section>
    <section class="panel" style="margin-top:16px">
        <h2>Applicant And Security</h2>
        <table>
            <tr><th>Co-applicant</th><td><?= e($loan['co_applicant_name'] ?: '-') ?></td><th>Phone</th><td><?= e($loan['co_applicant_phone'] ?: '-') ?></td></tr>
            <tr><th>Security Type</th><td><?= e($loan['security_type'] ?: '-') ?></td><th>Guarantor / Contact</th><td><?= e($loan['guarantor_name'] ?: '-') ?> <?= $loan['guarantor_phone'] ? '(' . e($loan['guarantor_phone']) . ')' : '' ?></td></tr>
            <tr><th>Security Details</th><td colspan="3"><?= nl2br(e($loan['security_details'] ?: '-')) ?></td></tr>
        </table>
    </section>
    <section class="grid cols-2" style="margin-top:16px">
        <div class="panel">
            <h2>Status Action</h2>
            <form class="form-grid" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_status">
                <input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>">
                <label>Status
                    <select name="status">
                        <?php foreach (['Applied','Verified','Approved','Disbursed','Active','Rejected','Closed'] as $status): ?>
                            <option <?= selected($loan['status'], $status) ?>><?= e($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Disbursed Date<input type="date" name="disbursed_at" value="<?= e($loan['disbursed_at'] ?: today()) ?>"></label>
                <button type="submit">Update Status</button>
            </form>
        </div>
        <div class="panel">
            <h2>Upload Loan Document</h2>
            <form method="post" action="documents.php" enctype="multipart/form-data" class="form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload_document">
                <input type="hidden" name="customer_id" value="<?= (int) $loan['customer_id'] ?>">
                <input type="hidden" name="loan_id" value="<?= (int) $loan['id'] ?>">
                <label>Document Type<input name="doc_type" required placeholder="Bank statement, agreement"></label>
                <label>File<input type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png"></label>
                <button type="submit">Upload</button>
            </form>
        </div>
    </section>
    <section class="panel" style="margin-top:16px">
        <h2>EMI Schedule</h2>
        <table>
            <tr><th>#</th><th>Due Date</th><th>EMI</th><th>Principal</th><th>Interest</th><th>Paid</th><th>Balance</th><th>Status</th><th>Action</th></tr>
            <?php foreach ($emis as $emi): ?>
                <tr>
                    <td><?= (int) $emi['installment_no'] ?></td>
                    <td><?= e($emi['due_date']) ?></td>
                    <td><?= money($emi['amount']) ?></td>
                    <td><?= money($emi['principal_part']) ?></td>
                    <td><?= money($emi['interest_part']) ?></td>
                    <td><?= money($emi['paid_amount']) ?></td>
                    <td><?= money($emi['balance_after']) ?></td>
                    <td><span class="status <?= e(strtok($emi['status'], ' ')) ?>"><?= e($emi['status']) ?></span></td>
                    <td><?= $emi['status'] !== 'Paid' ? '<a href="payments.php?emi_id=' . (int) $emi['id'] . '">Pay</a>' : '-' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$emis): ?><tr><td colspan="9">EMI schedule appears after disbursement.</td></tr><?php endif; ?>
        </table>
    </section>
    <section class="panel" style="margin-top:16px">
        <h2>Documents</h2>
        <table>
            <tr><th>Type</th><th>File</th><th>Status</th></tr>
            <?php foreach ($documents as $doc): ?>
                <tr>
                    <td><?= e($doc['doc_type']) ?></td>
                    <td><a target="_blank" href="<?= e(upload_url($doc['file_path'])) ?>"><?= e($doc['original_name']) ?></a></td>
                    <td><span class="status <?= e($doc['verified']) ?>"><?= e($doc['verified']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$documents): ?><tr><td colspan="3">No loan documents uploaded.</td></tr><?php endif; ?>
        </table>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$status = $_GET['status'] ?? '';
$where = $status ? 'WHERE l.status = ?' : '';
$params = $status ? [$status] : [];
$loans = fetch_all("SELECT l.*, c.full_name, lt.name AS loan_type FROM loans l JOIN customers c ON c.id = l.customer_id JOIN loan_types lt ON lt.id = l.loan_type_id $where ORDER BY l.id DESC", $params);

$pageTitle = 'Loans';
require __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
    <form class="actions" method="get">
        <select name="status">
            <option value="">All Statuses</option>
            <?php foreach (['Applied','Verified','Approved','Disbursed','Active','Rejected','Closed'] as $item): ?>
                <option value="<?= e($item) ?>" <?= selected($status, $item) ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Filter</button>
    </form>
    <a class="button" href="loans.php?action=create">New Loan</a>
</div>
<table>
    <tr><th>ID</th><th>Customer</th><th>Type</th><th>Amount</th><th>Rate</th><th>Status</th><th>Action</th></tr>
    <?php foreach ($loans as $loan): ?>
        <tr>
            <td>#<?= (int) $loan['id'] ?></td>
            <td><?= e($loan['full_name']) ?></td>
            <td><?= e($loan['loan_type']) ?></td>
            <td><?= money($loan['amount']) ?></td>
            <td><?= e($loan['interest_rate']) ?>%</td>
            <td><span class="status <?= e($loan['status']) ?>"><?= e($loan['status']) ?></span></td>
            <td><a href="loans.php?action=view&id=<?= (int) $loan['id'] ?>">Open</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$loans): ?><tr><td colspan="7">No loans found.</td></tr><?php endif; ?>
</table>
<?php require __DIR__ . '/includes/footer.php'; ?>
