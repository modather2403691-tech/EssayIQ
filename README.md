# EssayIQ

## Administrator two-factor authentication

Run `migrations\003_admin_two_factor.sql` once against the EssayIQ database, after migration `001_admin_ai_foundation.sql`.

Administrator two-factor authentication is optional. It is available only when PHP OpenSSL is enabled and the host provides a persistent 32-byte encryption key as the `ESSAYIQ_2FA_ENCRYPTION_KEY` environment variable. If a host cannot store this key, 2FA setup is hidden and administrator password login continues without the extra challenge.

For hosts that support persistent environment variables, this PowerShell command generates a key without printing it and stores it for the current Windows user:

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

## Google login and signup

Google OAuth is optional and appears on the login and registration pages after credentials are configured. Create a Google OAuth **Web application** client and add the exact callback URL to its authorized redirect URIs, for example `http://localhost/EssayIQ/auth/google-callback.php` for local XAMPP. Use HTTPS for a deployed site.

Configure these values either as environment variables or as constants in the ignored `includes/config.local.php` file:

```php
define('ESSAYIQ_GOOGLE_CLIENT_ID', 'your-client-id');
define('ESSAYIQ_GOOGLE_CLIENT_SECRET', 'your-client-secret');
define('ESSAYIQ_GOOGLE_REDIRECT_URI', 'http://localhost/EssayIQ/auth/google-callback.php');
```

On the registration page, choose Student or Instructor before selecting **Sign up with Google**. Existing verified Google emails are linked to their matching EssayIQ account without changing its role. Apply migration `005_google_oauth.sql` before enabling the buttons.

## Local setup

1. Install XAMPP (Apache, PHP, and MySQL/MariaDB), then clone or pull this repository into `C:\xampp\htdocs\EssayIQ`.
2. Start Apache and MySQL from the XAMPP Control Panel.
3. Open phpMyAdmin at `http://localhost/phpmyadmin` and import, **in this order**: `db.sql`, `migrations/001_admin_ai_foundation.sql`, `migrations/002_admin_grading_review.sql`, `migrations/003_admin_two_factor.sql`, `migrations/004_seed_demo_accounts.sql`, `migrations/005_google_oauth.sql`.
4. Set the Gemini key (needed for real AI grading): environment variable `ESSAYIQ_GEMINI_API_KEY` (optional `ESSAYIQ_GEMINI_MODEL`), then restart Apache.
5. Open `http://localhost/EssayIQ/auth/login.php`.

### Internal essay similarity checks

The administrator Similarity Report compares each scanned essay with other submissions already stored in the EssayIQ database. It records reports and matched passages in `similarity_reports` and `similarity_matches`, created by `db.sql` or migration `001_admin_ai_foundation.sql`; no additional migration or external service is required. Matching detects normalized exact phrases of at least eight consecutive words only. It does not search the internet or external databases, and similarity scores are signals for human review, not proof of plagiarism.

### Demo accounts (from `004_seed_demo_accounts.sql`; sign in with the email)

| Role | Email | Password |
|---|---|---|
| Admin | admin@essayiq.com | Admin@EssayIQ2026 |
| Instructor | instructor@essayiq.com | Instructor@EssayIQ2026 |
| Student | student@essayiq.com | Student@EssayIQ2026 |

Change or delete these before sharing the site with anyone.

The SQL file creates the empty `essayiq` database and all tables used by the app. Accounts and starter content come only from migration 004. PHP database connections currently expect a local MySQL server at `localhost` with user `root` and a blank password, as in a default XAMPP setup; update the connection settings in the PHP files if your local MySQL credentials differ.
