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

function emi_statement_rows(int $customerId = 0, int $loanId = 0, string $fromDate = '', string $toDate = ''): array
{
    $where = [];
    $params = [];

    if ($customerId > 0) {
        $where[] = 'c.id = ?';
        $params[] = $customerId;
    }

    if ($loanId > 0) {
        $where[] = 'l.id = ?';
        $params[] = $loanId;
    }

    if ($fromDate !== '') {
        $where[] = 'e.due_date >= ?';
        $params[] = $fromDate;
    }

    if ($toDate !== '') {
        $where[] = 'e.due_date <= ?';
        $params[] = $toDate;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    return fetch_all(
        "SELECT
            c.full_name,
            c.phone,
            l.id AS loan_id,
            lt.name AS loan_type,
            l.amount AS loan_amount,
            l.disbursed_at,
            e.installment_no,
            e.due_date,
            e.amount AS emi_amount,
            e.principal_part,
            e.interest_part,
            e.paid_amount,
            (e.amount + e.late_fee - e.paid_amount) AS balance_due,
            e.late_fee,
            e.status,
            ps.payment_dates,
            ps.payment_modes,
            ps.receipts
        FROM emi_schedules e
        JOIN loans l ON l.id = e.loan_id
        JOIN loan_types lt ON lt.id = l.loan_type_id
        JOIN customers c ON c.id = l.customer_id
        LEFT JOIN (
            SELECT
                emi_schedule_id,
                GROUP_CONCAT(payment_date ORDER BY payment_date SEPARATOR ', ') AS payment_dates,
                GROUP_CONCAT(payment_mode ORDER BY payment_date SEPARATOR ', ') AS payment_modes,
                GROUP_CONCAT(receipt_no ORDER BY payment_date SEPARATOR ', ') AS receipts
            FROM payments
            GROUP BY emi_schedule_id
        ) ps ON ps.emi_schedule_id = e.id
        $whereSql
        ORDER BY c.full_name, l.id, e.installment_no",
        $params
    );
}

function customer_loan_rows(int $customerId = 0, int $loanId = 0, string $status = ''): array
{
    $where = [];
    $params = [];

    if ($customerId > 0) {
        $where[] = 'c.id = ?';
        $params[] = $customerId;
    }

    if ($status !== '') {
        $where[] = 'l.status = ?';
        $params[] = $status;
    }

    if ($loanId > 0) {
        $where[] = 'l.id = ?';
        $params[] = $loanId;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    return fetch_all(
        "SELECT
            c.id AS customer_id,
            c.full_name,
            c.phone,
            c.kyc_status,
            l.id AS loan_id,
            lt.name AS loan_type,
            l.amount AS loan_amount,
            l.tenure,
            l.interest_rate,
            l.interest_period,
            l.interest_type,
            l.processing_fee,
            l.status,
            l.disbursed_at,
            COALESCE(paid.total_paid, 0) AS total_paid,
            COALESCE(due.total_due, 0) AS total_due,
            COALESCE(due.total_due, 0) - COALESCE(paid.total_paid, 0) AS balance_due,
            l.co_applicant_name,
            l.co_applicant_phone,
            l.guarantor_name,
            l.guarantor_phone,
            l.security_details
        FROM customers c
        LEFT JOIN loans l ON l.customer_id = c.id
        LEFT JOIN loan_types lt ON lt.id = l.loan_type_id
        LEFT JOIN (
            SELECT e.loan_id, SUM(p.amount_paid) AS total_paid
            FROM emi_schedules e
            JOIN payments p ON p.emi_schedule_id = e.id
            GROUP BY e.loan_id
        ) paid ON paid.loan_id = l.id
        LEFT JOIN (
            SELECT loan_id, SUM(amount + late_fee) AS total_due
            FROM emi_schedules
            GROUP BY loan_id
        ) due ON due.loan_id = l.id
        $whereSql
        ORDER BY c.full_name, l.id DESC",
        $params
    );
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

if ($type === 'emi_statement_csv') {
    $rows = emi_statement_rows(
        (int) ($_GET['customer_id'] ?? 0),
        (int) ($_GET['loan_id'] ?? 0),
        $_GET['from_date'] ?? '',
        $_GET['to_date'] ?? ''
    );
    output_csv(
        'emi-statement.csv',
        ['Customer','Phone','Loan ID','Loan Type','Loan Amount','Disbursed','EMI No','Due Date','EMI Amount','Principal','Interest','Paid','Balance Due','Late Fee','Status','Payment Dates','Payment Modes','Receipts'],
        $rows
    );
}

if ($type === 'customer_loans_csv') {
    $rows = customer_loan_rows((int) ($_GET['customer_id'] ?? 0), (int) ($_GET['loan_id'] ?? 0), $_GET['loan_status'] ?? '');
    output_csv(
        'customer-loan-details.csv',
        ['Customer ID','Customer','Phone','KYC','Loan ID','Loan Type','Loan Amount','Tenure','Interest Rate','Interest Basis','Interest Type','Processing Fee','Status','Disbursed','Total Paid','Total Due','Balance Due','Co-applicant','Co-applicant Phone','Guarantor / Asset Holder','Guarantor Phone','Security Details'],
        $rows
    );
}

$customers = fetch_all('SELECT id, full_name, phone FROM customers ORDER BY full_name');
$selectedCustomerId = (int) ($_GET['customer_id'] ?? 0);
$selectedLoanId = (int) ($_GET['loan_id'] ?? 0);
$selectedLoanStatus = $_GET['loan_status'] ?? '';
$fromDate = $_GET['from_date'] ?? '';
$toDate = $_GET['to_date'] ?? '';
$customerLoans = $selectedCustomerId > 0
    ? fetch_all('SELECT l.id, lt.name AS loan_type, l.amount FROM loans l JOIN loan_types lt ON lt.id = l.loan_type_id WHERE l.customer_id = ? ORDER BY l.id DESC', [$selectedCustomerId])
    : fetch_all('SELECT l.id, lt.name AS loan_type, l.amount, c.full_name FROM loans l JOIN loan_types lt ON lt.id = l.loan_type_id JOIN customers c ON c.id = l.customer_id ORDER BY c.full_name, l.id DESC');
$emiStatement = $type === 'emi_statement'
    ? emi_statement_rows($selectedCustomerId, $selectedLoanId, $fromDate, $toDate)
    : [];
$customerLoanDetails = $type === 'customer_loans'
    ? customer_loan_rows($selectedCustomerId, $selectedLoanId, $selectedLoanStatus)
    : [];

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
<section class="panel" style="margin-top:16px">
    <h2>Customer List With Loan Details</h2>
    <form class="form-grid" method="get">
        <input type="hidden" name="type" value="customer_loans">
        <label>Customer
            <select name="customer_id">
                <option value="0">All customers</option>
                <?php foreach ($customers as $customer): ?>
                    <option value="<?= (int) $customer['id'] ?>" <?= (int) $customer['id'] === $selectedCustomerId ? 'selected' : '' ?>>
                        <?= e($customer['full_name']) ?> - <?= e($customer['phone']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Loan Status
            <select name="loan_status">
                <option value="">All statuses</option>
                <?php foreach (['Applied','Verified','Approved','Disbursed','Active','Rejected','Closed'] as $status): ?>
                    <option value="<?= e($status) ?>" <?= selected($selectedLoanStatus, $status) ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="actions full">
            <button type="submit">View Customer Loan Report</button>
            <a class="button secondary" href="reports.php?type=customer_loans_csv&customer_id=<?= $selectedCustomerId ?>&loan_id=<?= $selectedLoanId ?>&loan_status=<?= urlencode($selectedLoanStatus) ?>">Export Customer Loan Report</a>
        </div>
    </form>
</section>

<?php if ($type === 'customer_loans'): ?>
    <section class="panel" style="margin-top:16px">
        <h2>Customer Loan Details</h2>
        <table>
            <tr>
                <th>Customer</th><th>Loan</th><th>Amount</th><th>Interest</th><th>Status</th><th>Paid</th><th>Balance</th><th>Security</th><th>Report</th>
            </tr>
            <?php foreach ($customerLoanDetails as $row): ?>
                <tr>
                    <td><?= e($row['full_name']) ?><br><?= e($row['phone']) ?><br>KYC: <?= e($row['kyc_status']) ?></td>
                    <td><?= $row['loan_id'] ? '#' . (int) $row['loan_id'] . '<br>' . e($row['loan_type']) : '-' ?></td>
                    <td><?= $row['loan_amount'] ? money($row['loan_amount']) : '-' ?></td>
                    <td><?= $row['loan_id'] ? e($row['interest_rate']) . '% ' . e($row['interest_period']) . '<br>' . e($row['interest_type']) : '-' ?></td>
                    <td><?= $row['status'] ? '<span class="status ' . e($row['status']) . '">' . e($row['status']) . '</span>' : '-' ?></td>
                    <td><?= money($row['total_paid']) ?></td>
                    <td><?= money($row['balance_due']) ?></td>
                    <td><?= nl2br(e($row['security_details'] ?: '-')) ?></td>
                    <td>
                        <?= $row['loan_id'] ? '<a href="reports.php?type=emi_statement&customer_id=' . (int) $row['customer_id'] . '&loan_id=' . (int) $row['loan_id'] . '">EMI Statement</a>' : '-' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$customerLoanDetails): ?><tr><td colspan="9">No customer loan records found.</td></tr><?php endif; ?>
        </table>
    </section>
<?php endif; ?>

<section class="panel" style="margin-top:16px">
    <h2>Customer EMI Statement</h2>
    <form class="form-grid" method="get">
        <input type="hidden" name="type" value="emi_statement">
        <label>Customer
            <select name="customer_id">
                <option value="0">All customers</option>
                <?php foreach ($customers as $customer): ?>
                    <option value="<?= (int) $customer['id'] ?>" <?= (int) $customer['id'] === $selectedCustomerId ? 'selected' : '' ?>>
                        <?= e($customer['full_name']) ?> - <?= e($customer['phone']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Loan
            <select name="loan_id">
                <option value="0">All loans</option>
                <?php foreach ($customerLoans as $loan): ?>
                    <option value="<?= (int) $loan['id'] ?>" <?= (int) $loan['id'] === $selectedLoanId ? 'selected' : '' ?>>
                        #<?= (int) $loan['id'] ?> - <?= e($loan['loan_type']) ?> - <?= money($loan['amount']) ?><?= isset($loan['full_name']) ? ' - ' . e($loan['full_name']) : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>From Due Date<input type="date" name="from_date" value="<?= e($fromDate) ?>"></label>
        <label>To Due Date<input type="date" name="to_date" value="<?= e($toDate) ?>"></label>
        <div class="actions full">
            <button type="submit">View EMI Statement</button>
            <a class="button secondary" href="reports.php?type=emi_statement_csv&customer_id=<?= $selectedCustomerId ?>&loan_id=<?= $selectedLoanId ?>&from_date=<?= e($fromDate) ?>&to_date=<?= e($toDate) ?>">Export Statement</a>
        </div>
    </form>
</section>

<?php if ($type === 'emi_statement'): ?>
    <section class="panel" style="margin-top:16px">
        <h2>EMI Payment Details</h2>
        <table>
            <tr>
                <th>Customer</th><th>Loan</th><th>EMI No</th><th>Due Date</th><th>EMI</th><th>Paid</th><th>Balance</th><th>Status</th><th>Payment Details</th>
            </tr>
            <?php foreach ($emiStatement as $row): ?>
                <tr>
                    <td><?= e($row['full_name']) ?><br><?= e($row['phone']) ?></td>
                    <td>#<?= (int) $row['loan_id'] ?><br><?= e($row['loan_type']) ?></td>
                    <td><?= (int) $row['installment_no'] ?></td>
                    <td><?= e($row['due_date']) ?></td>
                    <td><?= money($row['emi_amount']) ?></td>
                    <td><?= money($row['paid_amount']) ?></td>
                    <td><?= money($row['balance_due']) ?></td>
                    <td><span class="status <?= e(strtok($row['status'], ' ')) ?>"><?= e($row['status']) ?></span></td>
                    <td>
                        <?= $row['payment_dates'] ? e($row['payment_dates']) : '-' ?><br>
                        <?= $row['receipts'] ? e($row['receipts']) : '' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$emiStatement): ?><tr><td colspan="9">No EMI records found for this selection.</td></tr><?php endif; ?>
        </table>
    </section>
<?php endif; ?>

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
