# SkillNexus release validation evidence (2026-12-22)

Isolated local runs only. Production was not modified.

## MySQL (XAMPP MariaDB 10.4.32 @ 127.0.0.1)

- Database: `skillnexus_hotfix_validation`, `skillnexus_hotfix_migration_test`
- `php tests/Mysql/payroll_migration_recovery.php` — **All checks passed**
- `ExpenseMultiDirectorApprovalsMigrationTest` with `DB_CONNECTION=mysql` — **3/3 passed** (includes formerly skipped MySQL case)

```powershell
cd Backend
$env:DB_CONNECTION='mysql'
$env:DB_HOST='127.0.0.1'
$env:DB_DATABASE='skillnexus_hotfix_migration_test'
$env:DB_USERNAME='root'
$env:DB_PASSWORD=''
php artisan test tests/Feature/ExpenseMultiDirectorApprovalsMigrationTest.php
php tests/Mysql/payroll_migration_recovery.php
```

## Web (local Filament @ http://127.0.0.1:8765)

- SQLite `database/database.sqlite` after `migrate:fresh --seed`
- Screenshots under `evidence/`

## Mobile

- Samsung SM S928B: **not detected** (`adb devices` empty; Flutter lists no Android handset)
- ADB: `C:\Users\Krishna Rajbinde\AppData\Local\Android\Sdk\platform-tools\adb.exe`

## Firebase

- `php Backend/scripts/check-fcm-configured.php` → **FCM_CONFIGURED=yes** (`skillnexus-e0408`, credentials on disk).
- PHPUnit uses `Http::fake` for send paths; **no live push** was sent (no registered test handset token).

## Regression (after validation)

- Laravel: **394 passed**, 1 skipped (default phpunit sqlite; MySQL case run separately above).
- Flutter unit/widget: **65/65 passed**, analyze clean.