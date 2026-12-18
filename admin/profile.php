<?php
require_once __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/two-factor.php';
header('Cache-Control: no-store, private');
$twoFactorAvailable = essayiq_two_factor_is_available();

if (empty($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}
if ((int) ($_SESSION['admin_2fa_setup_expires'] ?? 0) < time()) {
    unset($_SESSION['admin_2fa_setup_secret'], $_SESSION['admin_2fa_setup_expires']);
}

$profileId = (int) $_SESSION['user_id'];
$profileQuery = $conn->prepare(
    'SELECT id, name, email, department, profile_image, created_at, last_login_at, two_factor_enabled_at
     FROM users WHERE id = ? LIMIT 1'
);
$profileQuery->bind_param('i', $profileId);
$profileQuery->execute();
$adminProfile = $profileQuery->get_result()->fetch_assoc();
$profileQuery->close();

if (!$adminProfile) {
    http_response_code(404);
    exit('Administrator profile was not found.');
}

$recentActivity = $conn->prepare(
    'SELECT action, summary, created_at FROM admin_activity_logs
     WHERE admin_id = ? ORDER BY created_at DESC, id DESC LIMIT 5'
);
$recentActivity->bind_param('i', $profileId);
$recentActivity->execute();
$recentActivityRows = $recentActivity->get_result()->fetch_all(MYSQLI_ASSOC);
$recentActivity->close();
?>



<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Admin Profile - EssayIQ    </title>

            <link
            rel="stylesheet"
            href="/EssayIQ/assets/css/admin.css?v=6"
        >
    </head>

<body class="ieg-app">
<header class="ieg-navbar ieg-admin-navbar">
  <div class="ieg-navbar-container">
    <a class="ieg-navbar-brand" href="/EssayIQ/admin/dashboard.php">
      <svg class="ieg-admin-logo" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <rect x="2" y="2" width="28" height="28" rx="9" fill="url(#iegAdminLogoGradient)"/>
        <path d="M10 11h12M10 16h8M10 21h5" stroke="#fff" stroke-width="2" stroke-linecap="round"/>
        <circle cx="23" cy="21" r="3" fill="#fff"/>
        <defs><linearGradient id="iegAdminLogoGradient" x1="0" y1="0" x2="32" y2="32"><stop stop-color="#22d3ee"/><stop offset="1" stop-color="#8b5cf6"/></linearGradient></defs>
      </svg>
      <span class="ieg-brand-text"><strong>Essay<span>IQ</span></strong><small>Admin Control Center</small></span>
    </a>
    <div class="ieg-admin-nav-actions">
      <span class="ieg-admin-role-label">Administrator</span>
      <a class="ieg-admin-profile ieg-admin-profile-link" href="/EssayIQ/admin/profile.php" aria-label="Open Admin Profile">
        <span class="ieg-admin-avatar ieg-avatar-photo ieg-photo-clip" id="navAdminAvatar"><span id="navAdminInitials">A</span><img id="navAdminPhoto" alt="" hidden></span>
        <span class="ieg-admin-profile-info"><strong id="navAdminName"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?></strong><small>Admin Account</small></span>
      </a>
      <button type="button" class="ieg-admin-logout" id="adminLogoutBtn"><span aria-hidden="true">↪</span> Logout</button>
    </div>
  </div>
</header>
<script
  src="/EssayIQ/assets/js/admin/common.js?v=2"
  data-logout-url="/EssayIQ/auth/logout.php" data-admin-name="<?= htmlspecialchars($_SESSION['user_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?>" data-admin-photo="<?= htmlspecialchars($adminPhotoUrl ?? '', ENT_QUOTES, 'UTF-8') ?>"
></script>

<div class="ieg-dashboard-layout">



<aside class="ieg-sidebar" aria-label="Module navigation">


        <div class="ieg-sidebar-section">

            <h2 class="ieg-sidebar-heading">
                Admin            </h2>



                <a
                    href="/EssayIQ/admin/dashboard.php"
                    class="ieg-sidebar-link"
                                    >
                    Dashboard                </a>



                <a
                    href="/EssayIQ/admin/users.php"
                    class="ieg-sidebar-link"
                                    >
                    Users                </a>



                <a
                    href="/EssayIQ/admin/submissions.php"
                    class="ieg-sidebar-link"
                                    >
                    Submissions                </a>



                <a
                    href="/EssayIQ/admin/analytics.php"
                    class="ieg-sidebar-link"
                                    >
                    Analytics                </a>



                <a
                    href="/EssayIQ/admin/profile.php"
                    class="ieg-sidebar-link ieg-sidebar-active"
                    aria-current="page"                >
                    Profile                </a>



                <a
                    href="/EssayIQ/admin/activity-logs.php"
                    class="ieg-sidebar-link"
                                    >
                    Activity Logs                </a>



                <a
                    href="/EssayIQ/admin/risk-monitor.php"
                    class="ieg-sidebar-link"
                                    >
                    Risk Monitor                </a>


        </div>


        <div class="ieg-sidebar-section">

            <h2 class="ieg-sidebar-heading">
                AI Grading            </h2>



                <a
                    href="/EssayIQ/ai/grading.php"
                    class="ieg-sidebar-link"
                                    >
                    Grading                </a>



                <a
                    href="/EssayIQ/ai/feedback.php"
                    class="ieg-sidebar-link"
                                    >
                    Feedback                </a>



                <a
                    href="/EssayIQ/ai/explainable-grading.php"
                    class="ieg-sidebar-link"
                                    >
                    Explainable Grading                </a>



                <a
                    href="/EssayIQ/ai/essay-comparison.php"
                    class="ieg-sidebar-link"
                                    >
                    Essay Comparison                </a>


        </div>


        <div class="ieg-sidebar-section">

            <h2 class="ieg-sidebar-heading">
                Plagiarism            </h2>



                <a
                    href="/EssayIQ/plagiarism/report.php"
                    class="ieg-sidebar-link"
                                    >
                    Similarity Report                </a>


        </div>


</aside>

    <main class="ieg-dashboard-content" id="main">

        <div class="ieg-dashboard-heading">
            <div>
                <h1 class="ieg-page-title">Admin Profile</h1>
                <p class="ieg-page-description">
                    Manage your administrator account and security preferences.
                </p>
            </div>
        </div>

        <!-- PROFILE OVERVIEW -->
        <section class="ieg-card ieg-dashboard-section">

            <div class="ieg-profile-header">
                <div class="ieg-profile-avatar ieg-avatar-photo ieg-photo-clip" id="profileAvatar" data-action-url="profile-actions.php" data-csrf-token="<?= htmlspecialchars($_SESSION['admin_csrf_token'], ENT_QUOTES, 'UTF-8') ?>" data-photo-url="<?= htmlspecialchars(essayiq_admin_profile_photo_url($adminProfile['profile_image'] ?? null), ENT_QUOTES, 'UTF-8') ?>"><span id="profileAvatarInitials"></span><img id="profileAvatarImage" alt="Administrator profile picture" hidden></div>
                <div class="ieg-profile-photo-actions">
                    <button type="button" id="changePhotoBtn" class="ieg-btn ieg-btn-outline">Change Photo</button>
                    <button type="button" id="removePhotoBtn" class="ieg-btn ieg-btn-outline" hidden>Remove Photo</button>
                </div>
                <input type="file" id="profilePhotoInput" accept="image/png,image/jpeg,image/webp" hidden>

                <div>
                    <h2 id="profileDisplayName">
                        <?= htmlspecialchars($adminProfile['name'], ENT_QUOTES, 'UTF-8') ?>
                    </h2>

                    <p class="ieg-profile-subtitle">
                        Administrator                        · EssayIQ
                    </p>

                    <span class="ieg-badge ieg-badge-success">
                        Active                    </span>
                </div>
            </div>

        </section>

        <!-- PROFILE INFORMATION -->
        <section class="ieg-card ieg-dashboard-section">

            <div class="ieg-profile-section-heading">
                <h2 class="ieg-card-title">Profile Information</h2>

                <button
                    type="button"
                    id="editProfileBtn"
                    class="ieg-btn ieg-btn-outline"
                >
                    Edit Profile
                </button>
            </div>

            <div class="ieg-profile-grid">

                <div>
                    <span class="ieg-profile-label">Admin ID</span>
                    <strong>
                        ADM-<?= str_pad((string) $profileId, 3, '0', STR_PAD_LEFT) ?>
                    </strong>
                </div>

                <div>
                    <span class="ieg-profile-label">Full Name</span>
                    <strong id="profileName">
                        <?= htmlspecialchars($adminProfile['name'], ENT_QUOTES, 'UTF-8') ?>
                    </strong>
                </div>

                <div>
                    <span class="ieg-profile-label">Email Address</span>
                    <strong id="profileEmail">
                        <?= htmlspecialchars($adminProfile['email'], ENT_QUOTES, 'UTF-8') ?>
                    </strong>
                </div>

                <div>
                    <span class="ieg-profile-label">Role</span>
                    <strong>
                        Administrator                    </strong>
                </div>

                <div>
                    <span class="ieg-profile-label">Department</span>
                    <strong id="profileDepartment">
                        <?= htmlspecialchars($adminProfile['department'] ?: 'Academic Administration', ENT_QUOTES, 'UTF-8') ?>
                    </strong>
                </div>

                <div>
                    <span class="ieg-profile-label">Member Since</span>
                    <strong>
                        <?= htmlspecialchars(date('Y-m-d', strtotime($adminProfile['created_at'])), ENT_QUOTES, 'UTF-8') ?>
                    </strong>
                </div>

            </div>

        </section>

        <!-- SECURITY SETTINGS -->
        <section class="ieg-card ieg-dashboard-section">

            <h2 class="ieg-card-title">Security Settings</h2>

            <div class="ieg-profile-security-row">
                <div>
                    <strong>Password</strong>
                    <p class="ieg-muted-note">
                        Manage your account password.
                    </p>
                </div>

                <button
                    type="button"
                    id="changePasswordBtn"
                    class="ieg-btn ieg-btn-outline"
                >
                    Change Password
                </button>
            </div>

            <div class="ieg-profile-security-row" id="twoFactorSettings"
                 data-action-url="two-factor-actions.php"
                 data-csrf-token="<?= htmlspecialchars($_SESSION['admin_csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                 data-enabled="<?= $twoFactorAvailable && $adminProfile['two_factor_enabled_at'] !== null ? 'true' : 'false' ?>">
                <div>
                    <strong>Two-Factor Authentication</strong>
                    <p class="ieg-muted-note">
                        <?= $twoFactorAvailable
                            ? 'Protect administrator sign-in with an authenticator app and one-time recovery codes.'
                            : 'Unavailable on this host. A persistent ESSAYIQ_2FA_ENCRYPTION_KEY and OpenSSL are required; administrator sign-in uses your password.' ?>
                    </p>
                </div>
                <div class="ieg-2fa-status-actions">
                    <span id="twoFactorStatus" class="ieg-badge <?= $adminProfile['two_factor_enabled_at'] !== null ? 'ieg-badge-success' : 'ieg-badge-warning' ?>">
                        <?= !$twoFactorAvailable ? 'Unavailable' : ($adminProfile['two_factor_enabled_at'] !== null ? 'Enabled' : 'Not Configured') ?>
                    </span>
                    <button type="button" class="ieg-btn ieg-btn-outline" id="startTwoFactorBtn" <?= !$twoFactorAvailable || $adminProfile['two_factor_enabled_at'] !== null ? 'hidden' : '' ?>>
                        Set Up
                    </button>
                    <button type="button" class="ieg-btn ieg-btn-outline" id="disableTwoFactorBtn" <?= !$twoFactorAvailable || $adminProfile['two_factor_enabled_at'] === null ? 'hidden' : '' ?>>
                        Disable
                    </button>
                </div>
            </div>

            <section id="twoFactorSetupPanel" class="ieg-2fa-panel" hidden aria-labelledby="twoFactorSetupTitle">
                <h3 id="twoFactorSetupTitle">Set up an authenticator app</h3>
                <p class="ieg-muted-note">Enter your current password to generate a setup key. The key is shown only during setup.</p>
                <form id="twoFactorStartForm" class="ieg-admin-form">
                    <label for="twoFactorSetupPassword">Current Password</label>
                    <input class="ieg-input" type="password" id="twoFactorSetupPassword" autocomplete="current-password" required>
                    <div class="ieg-2fa-actions">
                        <button type="submit" class="ieg-btn ieg-btn-primary">Continue</button>
                        <button type="button" class="ieg-btn ieg-btn-outline" id="cancelTwoFactorSetup">Cancel</button>
                    </div>
                </form>

                <div id="twoFactorCodeSetup" hidden>
                    <p class="ieg-muted-note">In your authenticator app, add an account using this manual key and select time-based (TOTP) codes:</p>
                    <code id="twoFactorManualKey" class="ieg-2fa-secret"></code>
                    <form id="twoFactorConfirmForm" class="ieg-admin-form">
                        <label for="twoFactorSetupCode">Six-digit authenticator code</label>
                        <input class="ieg-input" type="text" id="twoFactorSetupCode" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                        <div class="ieg-2fa-actions">
                            <button type="submit" class="ieg-btn ieg-btn-primary">Confirm and Enable</button>
                            <button type="button" class="ieg-btn ieg-btn-outline" id="cancelTwoFactorCodeSetup">Cancel</button>
                        </div>
                    </form>
                </div>
                <p id="twoFactorSetupError" class="ieg-2fa-message" role="alert" hidden></p>
            </section>

            <section id="twoFactorDisablePanel" class="ieg-2fa-panel" hidden aria-labelledby="twoFactorDisableTitle">
                <h3 id="twoFactorDisableTitle">Disable two-factor authentication</h3>
                <p class="ieg-muted-note">Verify your current password and an authenticator code to disable protection.</p>
                <form id="twoFactorDisableForm" class="ieg-admin-form">
                    <label for="twoFactorDisablePassword">Current Password</label>
                    <input class="ieg-input" type="password" id="twoFactorDisablePassword" autocomplete="current-password" required>
                    <label for="twoFactorDisableCode">Six-digit authenticator code</label>
                    <input class="ieg-input" type="text" id="twoFactorDisableCode" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
                    <p id="twoFactorDisableError" class="ieg-2fa-message" role="alert" hidden></p>
                    <div class="ieg-2fa-actions">
                        <button type="submit" class="ieg-btn ieg-btn-primary">Verify and Disable</button>
                        <button type="button" class="ieg-btn ieg-btn-outline" id="cancelTwoFactorDisable">Cancel</button>
                    </div>
                </form>
            </section>

            <section id="twoFactorRecoveryPanel" class="ieg-2fa-panel" hidden aria-labelledby="twoFactorRecoveryTitle">
                <h3 id="twoFactorRecoveryTitle">Save your recovery codes</h3>
                <p class="ieg-2fa-message" role="alert">These codes are shown once. Store them somewhere safe; each code can be used one time.</p>
                <ul id="twoFactorRecoveryCodes" class="ieg-2fa-recovery-codes"></ul>
                <button type="button" class="ieg-btn ieg-btn-primary" id="acknowledgeRecoveryCodes">I have saved these codes</button>
            </section>

            <div class="ieg-profile-security-row">
                <div>
                    <strong>Last Login</strong>
                    <p class="ieg-muted-note">
                        <?= $adminProfile['last_login_at'] ? htmlspecialchars(date('Y-m-d h:i A', strtotime($adminProfile['last_login_at'])), ENT_QUOTES, 'UTF-8') : 'Not recorded yet' ?>
                    </p>
                </div>
            </div>

        </section>

        <!-- RECENT ACCOUNT ACTIVITY -->
<section class="ieg-card ieg-dashboard-section">
    <h2 class="ieg-card-title">Recent Account Activity</h2>
    <?php foreach ($recentActivityRows as $activity): ?>
        <div class="ieg-activity-item">
            <div>
                <strong><?= htmlspecialchars(ucwords(str_replace('_', ' ', $activity['action'])), ENT_QUOTES, 'UTF-8') ?></strong>
                <p><?= htmlspecialchars($activity['summary'], ENT_QUOTES, 'UTF-8') ?></p>
            </div>
            <span><?= htmlspecialchars(date('Y-m-d h:i A', strtotime($activity['created_at'])), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
    <?php endforeach; ?>
    <?php if (!$recentActivityRows): ?><p class="ieg-muted-note">No account activity recorded yet.</p><?php endif; ?>
</section>

    </main>
</div>

<!-- EDIT PROFILE MODAL -->
<div class="ieg-modal" id="editProfileModal" hidden>

    <div
        class="ieg-modal-content"
        role="dialog"
        aria-modal="true"
        aria-labelledby="editProfileTitle"
    >

        <div class="ieg-modal-header">
            <h2 id="editProfileTitle">Edit Profile</h2>

            <button
                type="button"
                class="ieg-modal-close"
                id="closeEditProfile"
                aria-label="Close edit profile"
            >
                &times;
            </button>
        </div>

        <form id="editProfileForm">

            <div class="ieg-profile-form-group">
                <label for="editName">Full Name</label>
                <input
                    type="text"
                    id="editName"
                    class="ieg-input"
                    required
                >
            </div>

            <div class="ieg-profile-form-group">
                <label for="editEmail">Email Address</label>
                <input
                    type="email"
                    id="editEmail"
                    class="ieg-input"
                    required
                >
            </div>

            <div class="ieg-profile-form-group">
                <label for="editDepartment">Department</label>
                <input
                    type="text"
                    id="editDepartment"
                    class="ieg-input"
                    required
                >
            </div>

            <button
                type="submit"
                class="ieg-btn ieg-btn-primary"
            >
                Save Changes
            </button>

        </form>

    </div>
</div>

<div class="ieg-modal" id="changePasswordModal" hidden>
    <div class="ieg-modal-content" role="dialog" aria-modal="true" aria-labelledby="changePasswordTitle" tabindex="-1">
        <div class="ieg-modal-header">
            <h2 id="changePasswordTitle">Change Password</h2>
            <button type="button" class="ieg-modal-close" id="closePasswordModal" aria-label="Close password form">&times;</button>
        </div>
        <form id="changePasswordForm" class="ieg-admin-form">
            <label for="currentPassword">Current Password</label>
            <input class="ieg-input" type="password" id="currentPassword" autocomplete="current-password" required>
            <label for="newPassword">New Password</label>
            <input class="ieg-input" type="password" id="newPassword" minlength="8" autocomplete="new-password" required>
            <label for="confirmPassword">Confirm New Password</label>
            <input class="ieg-input" type="password" id="confirmPassword" minlength="8" autocomplete="new-password" required>
            <p id="passwordError" class="ieg-muted-note" role="alert" hidden></p>
            <button type="submit" class="ieg-btn ieg-btn-primary">Save Password</button>
        </form>
    </div>
</div>

<script src="../assets/js/admin/profile.js?v=2"></script>

</body>
</html>
