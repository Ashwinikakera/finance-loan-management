<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postAction = $_POST['action'] ?? '';

    if ($postAction === 'upload_document') {
        $customerId = (int) $_POST['customer_id'];
        $loanId = !empty($_POST['loan_id']) ? (int) $_POST['loan_id'] : null;

        if (empty($_FILES['document']['tmp_name']) || $_FILES['document']['error'] !== UPLOAD_ERR_OK) {
            flash('error', 'File upload failed.');
            redirect($_SERVER['HTTP_REFERER'] ?? 'documents.php');
        }

        $allowed = ['pdf', 'jpg', 'jpeg', 'png'];
        $original = $_FILES['document']['name'];
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            flash('error', 'Only PDF, JPG, JPEG, and PNG files are allowed.');
            redirect($_SERVER['HTTP_REFERER'] ?? 'documents.php');
        }

        $customerDir = UPLOAD_DIR . '/' . $customerId;
        if (!is_dir($customerDir)) {
            mkdir($customerDir, 0775, true);
        }

        $fileName = date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        $absolutePath = $customerDir . '/' . $fileName;
        if (!move_uploaded_file($_FILES['document']['tmp_name'], $absolutePath)) {
            flash('error', 'Could not save uploaded file.');
            redirect($_SERVER['HTTP_REFERER'] ?? 'documents.php');
        }

        $relativePath = 'uploads/customers/' . $customerId . '/' . $fileName;
        execute_query(
            'INSERT INTO documents (customer_id, loan_id, doc_type, file_path, original_name) VALUES (?, ?, ?, ?, ?)',
            [$customerId, $loanId, trim($_POST['doc_type']), $relativePath, $original]
        );
        flash('success', 'Document uploaded.');
        redirect($_SERVER['HTTP_REFERER'] ?? 'documents.php');
    }

    if ($postAction === 'verify_document') {
        execute_query('UPDATE documents SET verified = ? WHERE id = ?', [$_POST['verified'], (int) $_POST['id']]);
        flash('success', 'Document status updated.');
        redirect('documents.php');
    }
}

$status = $_GET['status'] ?? '';
$where = $status ? 'WHERE d.verified = ?' : '';
$params = $status ? [$status] : [];
$documents = fetch_all("SELECT d.*, c.full_name, l.id AS loan_number FROM documents d JOIN customers c ON c.id = d.customer_id LEFT JOIN loans l ON l.id = d.loan_id $where ORDER BY d.id DESC", $params);

$pageTitle = 'Documents Vault';
require __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
    <form class="actions" method="get">
        <select name="status">
            <option value="">All Statuses</option>
            <?php foreach (['Pending','Verified','Rejected'] as $item): ?>
                <option value="<?= e($item) ?>" <?= selected($status, $item) ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit">Filter</button>
    </form>
</div>
<table>
    <tr><th>Customer</th><th>Loan</th><th>Type</th><th>File</th><th>Status</th><th>Action</th></tr>
    <?php foreach ($documents as $doc): ?>
        <tr>
            <td><a href="customers.php?action=view&id=<?= (int) $doc['customer_id'] ?>"><?= e($doc['full_name']) ?></a></td>
            <td><?= $doc['loan_number'] ? '#' . (int) $doc['loan_number'] : '-' ?></td>
            <td><?= e($doc['doc_type']) ?></td>
            <td><a target="_blank" href="<?= e(upload_url($doc['file_path'])) ?>"><?= e($doc['original_name']) ?></a></td>
            <td><span class="status <?= e($doc['verified']) ?>"><?= e($doc['verified']) ?></span></td>
            <td>
                <form method="post" class="actions">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="verify_document">
                    <input type="hidden" name="id" value="<?= (int) $doc['id'] ?>">
                    <select name="verified">
                        <?php foreach (['Pending','Verified','Rejected'] as $item): ?>
                            <option <?= selected($doc['verified'], $item) ?>><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit">Save</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$documents): ?><tr><td colspan="6">No documents found.</td></tr><?php endif; ?>
</table>
<?php require __DIR__ . '/includes/footer.php'; ?>

