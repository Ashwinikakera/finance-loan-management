# Finance Loan Management System

Local PHP + MySQL loan management app based on your application blueprint.

## What Is Included

- Admin login with password change
- Dashboard KPIs
- Customer management with KYC status
- Loan types and loan applications
- Flat and reducing balance EMI schedule generation
- Loan workflow: Applied, Verified, Approved, Disbursed, Active, Rejected, Closed
- Payment recording with partial payment support
- Document upload and verification status
- Expenses tracking
- Reports and CSV exports
- One-click backup as ZIP

## Requirements

- XAMPP with Apache, MySQL, and PHP 8.x
- Browser

## Setup From Scratch

1. Copy this folder to:

   `C:\xampp\htdocs\finance-loan-management`

2. Start XAMPP.

   Start both `Apache` and `MySQL`.

3. Create the database.

   Open `http://localhost/phpmyadmin`, create a database named:

   `finance_app`

4. Import the schema.

   In phpMyAdmin, select `finance_app`, open the `Import` tab, and import:

   `database/schema.sql`

5. Check database settings.

   Open `config/config.php`. The default XAMPP settings are already used:

   - Host: `127.0.0.1`
   - Database: `finance_app`
   - User: `root`
   - Password: empty

6. Open the app.

   `http://localhost/finance-loan-management`

7. Login.

   - Username: `admin`
   - Password: `admin123`

8. Immediately change the password.

   Open `Settings`, then use the password change form.

## Suggested Daily Flow

1. Add or verify loan types in `Settings`.
2. Add a customer.
3. Create a loan application for that customer.
4. Move the loan through verification and approval.
5. Disburse the loan to generate the EMI schedule.
6. Record payments from the loan detail page.
7. Upload KYC or loan documents from the customer or loan detail page.
8. Use reports for collections, overdue loans, and business expenses.
9. Create backups weekly and copy them to Google Drive or a pendrive.

## Folder Notes

- Uploaded files are stored in `uploads/customers`.
- Backups are created in `storage/backups`.
- Receipts and PDF generation are left as the next extension point. This starter keeps everything Composer-free for easy XAMPP use.

