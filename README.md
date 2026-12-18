# EssayIQ

## Administrator two-factor authentication

Run `migrations\003_admin_two_factor.sql` once against the EssayIQ database, after migration `001_admin_ai_foundation.sql`.

Before enabling 2FA, configure a persistent 32-byte encryption key as the `ESSAYIQ_2FA_ENCRYPTION_KEY` environment variable. In PowerShell, this generates the key without printing it and stores it for the current Windows user:

```powershell
if ([string]::IsNullOrWhiteSpace([Environment]::GetEnvironmentVariable('ESSAYIQ_2FA_ENCRYPTION_KEY', 'User'))) {
    $key = & 'C:\xampp-new\php\php.exe' -r 'echo bin2hex(random_bytes(32));'
    [Environment]::SetEnvironmentVariable('ESSAYIQ_2FA_ENCRYPTION_KEY', $key, 'User')
    Remove-Variable key
} else {
    Write-Output 'The 2FA key is already configured; leaving it unchanged.'
}
```

Restart the XAMPP Control Panel and Apache so Apache inherits the environment variable. Keep a secure backup of this key; existing authenticator secrets and recovery-code hashes cannot be verified if it is lost. Do not replace or rotate the key after enabling 2FA without first re-encrypting stored secrets and recovery hashes. Never commit the key to the repository.

Administrators can then configure an authenticator app from **Admin Profile → Security Settings** using the displayed manual TOTP key. Setup is enabled only after entering a valid code. Recovery codes are displayed once; store them securely.

## Local setup

1. Install XAMPP (Apache, PHP, and MySQL/MariaDB), then clone or pull this repository into `C:\xampp\htdocs\EssayIQ`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin` and import, **in this order**: `db.sql`, `migrations/001_admin_ai_foundation.sql`, `migrations/002_admin_grading_review.sql`, `migrations/003_admin_two_factor.sql`, `migrations/004_seed_demo_accounts.sql`.
4. Set the Gemini key (needed for real AI grading): environment variable `ESSAYIQ_GEMINI_API_KEY` (optional `ESSAYIQ_GEMINI_MODEL`), then restart Apache.
5. Open `http://localhost/EssayIQ/auth/login.php`.

### Demo accounts (from `004_seed_demo_accounts.sql`; sign in with the email)

| Role | Email | Password |
|---|---|---|
| Admin | admin@essayiq.com | Admin@EssayIQ2026 |
| Instructor | instructor@essayiq.com | Instructor@EssayIQ2026 |
| Student | student@essayiq.com | Student@EssayIQ2026 |

Change or delete these before sharing the site with anyone.

The SQL file creates the empty `essayiq` database and all tables used by the app. Accounts and starter content come only from migration 004. PHP database connections currently expect a local MySQL server at `localhost` with user `root` and a blank password, as in a default XAMPP setup; update the connection settings in the PHP files if your local MySQL credentials differ.
