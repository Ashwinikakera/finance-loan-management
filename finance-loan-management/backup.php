<?php

require __DIR__ . '/includes/bootstrap.php';
require_login();

if (!class_exists(ZipArchive::class)) {
    flash('error', 'PHP Zip extension is not enabled in XAMPP.');
    redirect('settings.php');
}

$filename = 'finance-backup-' . date('Ymd-His') . '.zip';
$zipPath = BACKUP_DIR . '/' . $filename;
$zip = new ZipArchive();

if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
    flash('error', 'Could not create backup file.');
    redirect('settings.php');
}

$tables = ['admins','customers','loan_types','loans','emi_schedules','payments','documents','expenses','email_templates'];
$dump = "-- Finance LMS backup\n-- Created " . date('Y-m-d H:i:s') . "\n\n";
$dump .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

foreach ($tables as $table) {
    $rows = fetch_all("SELECT * FROM `$table`");
    $dump .= "TRUNCATE TABLE `$table`;\n";
    foreach ($rows as $row) {
        $columns = array_map(fn ($col) => "`$col`", array_keys($row));
        $values = array_map(fn ($value) => $value === null ? 'NULL' : db()->quote((string) $value), array_values($row));
        $dump .= 'INSERT INTO `' . $table . '` (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $values) . ");\n";
    }
    $dump .= "\n";
}

$dump .= "SET FOREIGN_KEY_CHECKS=1;\n";
$zip->addFromString('database-backup.sql', $dump);

$uploadRoot = __DIR__ . '/uploads';
if (is_dir($uploadRoot)) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($uploadRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $file) {
        if ($file->isFile()) {
            $localName = 'uploads/' . str_replace('\\', '/', substr($file->getPathname(), strlen($uploadRoot) + 1));
            $zip->addFile($file->getPathname(), $localName);
        }
    }
}

$zip->close();

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($zipPath));
readfile($zipPath);
exit;

