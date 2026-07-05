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

function table_exists(string $table): bool
{
    $row = fetch_one(
        'SELECT COUNT(*) AS total
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
        [$table]
    );

    return (int) ($row['total'] ?? 0) > 0;
}

function run_migrations(): void
{
    add_column_if_missing('loans', 'interest_period', "VARCHAR(20) NOT NULL DEFAULT 'Yearly' AFTER interest_rate");
    add_column_if_missing('loans', 'co_applicant_phone', 'VARCHAR(30) NULL AFTER co_applicant_name');
    add_column_if_missing('loans', 'security_type', 'VARCHAR(80) NULL AFTER co_applicant_phone');
    add_column_if_missing('loans', 'guarantor_phone', 'VARCHAR(30) NULL AFTER guarantor_name');
    add_column_if_missing('loans', 'security_details', 'TEXT NULL AFTER guarantor_phone');

    if (!table_exists('email_settings')) {
        db()->exec(
            "CREATE TABLE email_settings (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                smtp_host VARCHAR(160) NOT NULL DEFAULT 'smtp.gmail.com',
                smtp_port INT UNSIGNED NOT NULL DEFAULT 587,
                smtp_encryption VARCHAR(20) NOT NULL DEFAULT 'tls',
                smtp_username VARCHAR(180) NULL,
                smtp_password VARCHAR(255) NULL,
                from_email VARCHAR(180) NULL,
                from_name VARCHAR(160) NOT NULL DEFAULT 'Samruddi Finance',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )"
        );
        execute_query("INSERT INTO email_settings (from_name) VALUES ('Samruddi Finance')");
    }

    if (!table_exists('email_logs')) {
        db()->exec(
            "CREATE TABLE email_logs (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                customer_id INT UNSIGNED NULL,
                loan_id INT UNSIGNED NULL,
                emi_schedule_id INT UNSIGNED NULL,
                to_email VARCHAR(180) NOT NULL,
                subject VARCHAR(180) NOT NULL,
                status ENUM('Sent','Failed') NOT NULL,
                error_message TEXT NULL,
                sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_email_logs_customer (customer_id),
                INDEX idx_email_logs_emi (emi_schedule_id)
            )"
        );
    }
}
