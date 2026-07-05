<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

$action = $_GET['action'] ?? 'list';
$id = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postAction = $_POST['action'] ?? '';

    if ($postAction === 'save_customer') {
        $data = [
            trim($_POST['full_name'] ?? ''),
            trim($_POST['phone'] ?? ''),
            trim($_POST['email'] ?? '') ?: null,
            trim($_POST['address'] ?? '') ?: null,
            $_POST['dob'] ?: null,
            trim($_POST['aadhaar_no'] ?? '') ?: null,
            strtoupper(trim($_POST['pan_no'] ?? '')) ?: null,
            $_POST['kyc_status'] ?? 'Pending',
            trim($_POST['notes'] ?? '') ?: null,
        ];

        if (!empty($_POST['id'])) {
            $data[] = (int) $_POST['id'];
            execute_query('UPDATE customers SET full_name=?, phone=?, email=?, address=?, dob=?, aadhaar_no=?, pan_no=?, kyc_status=?, notes=? WHERE id=?', $data);
            flash('success', 'Customer updated.');
            redirect('customers.php?action=view&id=' . (int) $_POST['id']);
        }

        execute_query('INSERT INTO customers (full_name, phone, email, address, dob, aadhaar_no, pan_no, kyc_status, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $data);
        flash('success', 'Customer added.');
        redirect('customers.php');
    }

    if ($postAction === 'delete_customer') {
        $deleteId = (int) $_POST['id'];
        $customerToDelete = fetch_one('SELECT full_name FROM customers WHERE id = ?', [$deleteId]);
        execute_query('DELETE FROM customers WHERE id = ?', [$deleteId]);
        flash('success', ($customerToDelete['full_name'] ?? 'Customer') . ' and all linked loan data were deleted.');
        redirect('customers.php');
    }
}

if ($action === 'view' && $id > 0) {
    $customer = fetch_one('SELECT * FROM customers WHERE id = ?', [$id]);
    if (!$customer) {
        flash('error', 'Customer not found.');
        redirect('customers.php');
    }

    $loans = fetch_all('SELECT l.*, lt.name AS loan_type FROM loans l JOIN loan_types lt ON lt.id = l.loan_type_id WHERE l.customer_id = ? ORDER BY l.id DESC', [$id]);
    $documents = fetch_all('SELECT * FROM documents WHERE customer_id = ? ORDER BY id DESC', [$id]);
    $pageTitle = 'Customer Detail';
    require __DIR__ . '/includes/header.php';
    ?>
    <div class="toolbar">
        <div>
            <h2><?= e($customer['full_name']) ?></h2>
            <p><?= e($customer['phone']) ?> <?= $customer['email'] ? ' | ' . e($customer['email']) : '' ?></p>
        </div>
        <div class="actions">
            <a class="button secondary" href="customers.php?action=edit&id=<?= $id ?>">Edit</a>
            <a class="button secondary" href="reports.php?type=customer_loans&customer_id=<?= $id ?>">Loan Report</a>
            <a class="button secondary" href="reports.php?type=emi_statement&customer_id=<?= $id ?>">EMI Statement</a>
            <a class="button" href="loans.php?action=create&customer_id=<?= $id ?>">New Loan</a>
            <form method="post" onsubmit="return confirm('Delete this customer and all linked loans, EMIs, payments, and document records? This cannot be undone.');">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete_customer">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button class="danger" type="submit">Delete Customer</button>
            </form>
        </div>
    </div>
    <section class="grid cols-2">
        <div class="panel">
            <h2>Profile</h2>
            <p><strong>KYC:</strong> <span class="status <?= e($customer['kyc_status']) ?>"><?= e($customer['kyc_status']) ?></span></p>
            <p><strong>Aadhaar:</strong> <?= e($customer['aadhaar_no']) ?: '-' ?></p>
            <p><strong>PAN:</strong> <?= e($customer['pan_no']) ?: '-' ?></p>
            <p><strong>DOB:</strong> <?= e($customer['dob']) ?: '-' ?></p>
            <p><strong>Address:</strong><br><?= nl2br(e($customer['address'])) ?: '-' ?></p>
            <p><strong>Notes:</strong><br><?= nl2br(e($customer['notes'])) ?: '-' ?></p>
        </div>
        <div class="panel">
            <h2>Upload Document</h2>
            <form method="post" action="documents.php" enctype="multipart/form-data" class="form-grid">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload_document">
                <input type="hidden" name="customer_id" value="<?= $id ?>">
                <label>Document Type<input name="doc_type" required placeholder="Aadhaar, PAN, Photo"></label>
                <label>File<input type="file" name="document" required accept=".pdf,.jpg,.jpeg,.png"></label>
                <button type="submit">Upload</button>
            </form>
        </div>
    </section>
    <section class="panel" style="margin-top:16px">
        <h2>Loan History</h2>
        <table>
            <tr><th>ID</th><th>Type</th><th>Amount</th><th>Status</th><th>Action</th></tr>
            <?php foreach ($loans as $loan): ?>
                <tr>
                    <td>#<?= (int) $loan['id'] ?></td>
                    <td><?= e($loan['loan_type']) ?></td>
                    <td><?= money($loan['amount']) ?></td>
                    <td><span class="status <?= e($loan['status']) ?>"><?= e($loan['status']) ?></span></td>
                    <td class="actions">
                        <a href="loans.php?action=view&id=<?= (int) $loan['id'] ?>">Open</a>
                        <a href="reports.php?type=emi_statement&customer_id=<?= $id ?>&loan_id=<?= (int) $loan['id'] ?>">Statement</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$loans): ?><tr><td colspan="5">No loans yet.</td></tr><?php endif; ?>
        </table>
    </section>
    <section class="panel" style="margin-top:16px">
        <h2>Documents</h2>
        <table>
            <tr><th>Type</th><th>File</th><th>Status</th><th>Uploaded</th></tr>
            <?php foreach ($documents as $doc): ?>
                <tr>
                    <td><?= e($doc['doc_type']) ?></td>
                    <td><a target="_blank" href="<?= e(upload_url($doc['file_path'])) ?>"><?= e($doc['original_name']) ?></a></td>
                    <td><span class="status <?= e($doc['verified']) ?>"><?= e($doc['verified']) ?></span></td>
                    <td><?= e($doc['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$documents): ?><tr><td colspan="4">No documents uploaded.</td></tr><?php endif; ?>
        </table>
    </section>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$customer = null;
if ($action === 'edit' && $id > 0) {
    $customer = fetch_one('SELECT * FROM customers WHERE id = ?', [$id]);
}

if ($action === 'add' || $action === 'edit') {
    $pageTitle = $customer ? 'Edit Customer' : 'Add Customer';
    require __DIR__ . '/includes/header.php';
    ?>
    <form class="panel form-grid" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_customer">
        <input type="hidden" name="id" value="<?= (int) ($customer['id'] ?? 0) ?>">
        <label>Full Name<input name="full_name" value="<?= e($customer['full_name'] ?? '') ?>" required></label>
        <label>Phone<input name="phone" value="<?= e($customer['phone'] ?? '') ?>" required></label>
        <label>Email<input type="email" name="email" value="<?= e($customer['email'] ?? '') ?>"></label>
        <label>DOB<input type="date" name="dob" value="<?= e($customer['dob'] ?? '') ?>"></label>
        <label>Aadhaar<input name="aadhaar_no" value="<?= e($customer['aadhaar_no'] ?? '') ?>"></label>
        <label>PAN<input name="pan_no" value="<?= e($customer['pan_no'] ?? '') ?>"></label>
        <label>KYC Status
            <select name="kyc_status">
                <?php foreach (['Pending','Verified','Rejected'] as $status): ?>
                    <option <?= selected($customer['kyc_status'] ?? 'Pending', $status) ?>><?= e($status) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="full">Address<textarea name="address"><?= e($customer['address'] ?? '') ?></textarea></label>
        <label class="full">Notes<textarea name="notes"><?= e($customer['notes'] ?? '') ?></textarea></label>
        <div class="actions full">
            <button type="submit">Save Customer</button>
            <a class="button secondary" href="customers.php">Cancel</a>
        </div>
    </form>
    <?php
    require __DIR__ . '/includes/footer.php';
    exit;
}

$q = trim($_GET['q'] ?? '');
$kyc = $_GET['kyc'] ?? '';
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(full_name LIKE ? OR phone LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($kyc !== '') {
    $where[] = 'kyc_status = ?';
    $params[] = $kyc;
}
$sql = 'SELECT * FROM customers' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC';
$customers = fetch_all($sql, $params);

$pageTitle = 'Customers';
require __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
    <form class="actions" method="get">
        <input name="q" value="<?= e($q) ?>" placeholder="Search name or phone">
        <select name="kyc">
            <option value="">All KYC</option>
            <?php foreach (['Pending','Verified','Rejected'] as $status): ?>
                <option value="<?= e($status) ?>" <?= selected($kyc, $status) ?>><?= e($status) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Filter</button>
    </form>
    <a class="button" href="customers.php?action=add">Add Customer</a>
</div>
<table>
    <tr><th>Name</th><th>Phone</th><th>KYC</th><th>Created</th><th>Action</th></tr>
    <?php foreach ($customers as $row): ?>
        <tr>
            <td><?= e($row['full_name']) ?></td>
            <td><?= e($row['phone']) ?></td>
            <td><span class="status <?= e($row['kyc_status']) ?>"><?= e($row['kyc_status']) ?></span></td>
            <td><?= e($row['created_at']) ?></td>
            <td class="actions">
                <a href="customers.php?action=view&id=<?= (int) $row['id'] ?>">Open</a>
                <a href="customers.php?action=edit&id=<?= (int) $row['id'] ?>">Edit</a>
                <form method="post" onsubmit="return confirm('Delete this customer and all linked loans, EMIs, payments, and document records? This cannot be undone.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_customer">
                    <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                    <button class="link-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$customers): ?><tr><td colspan="5">No customers found.</td></tr><?php endif; ?>
</table>
<?php require __DIR__ . '/includes/footer.php'; ?>
