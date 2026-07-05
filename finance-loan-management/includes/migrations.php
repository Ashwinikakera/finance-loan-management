<?php

declare(strict_types=1);

function column_exists(string $table, string $column): bool
{
    $row = fetch_one(
        'SELECT COUNT(*) AS total
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column]
    );

    return (int) ($row['total'] ?? 0) > 0;
}

function add_column_if_missing(string $table, string $column, string $definition): void
{
    if (!column_exists($table, $column)) {
        db()->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

function run_migrations(): void
{
    add_column_if_missing('loans', 'interest_period', "VARCHAR(20) NOT NULL DEFAULT 'Yearly' AFTER interest_rate");
    add_column_if_missing('loans', 'co_applicant_phone', 'VARCHAR(30) NULL AFTER co_applicant_name');
    add_column_if_missing('loans', 'security_type', 'VARCHAR(80) NULL AFTER co_applicant_phone');
    add_column_if_missing('loans', 'guarantor_phone', 'VARCHAR(30) NULL AFTER guarantor_name');
    add_column_if_missing('loans', 'security_details', 'TEXT NULL AFTER guarantor_phone');
}
