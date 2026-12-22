# Isolated MariaDB/MySQL validation (XAMPP). Does not touch production.
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)

$env:DB_CONNECTION = 'mysql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_USERNAME = 'root'
$env:DB_PASSWORD = ''
$env:DB_URL = ''

& 'C:\xampp\mysql\bin\mysql.exe' -u root -e @"
DROP DATABASE IF EXISTS skillnexus_hotfix_migration_test;
CREATE DATABASE skillnexus_hotfix_migration_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
"@

$env:DB_DATABASE = 'skillnexus_hotfix_migration_test'
php artisan test tests/Feature/ExpenseMultiDirectorApprovalsMigrationTest.php
php tests/Mysql/payroll_migration_recovery.php