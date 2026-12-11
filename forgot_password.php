<?php
session_start();
require_once __DIR__ . '/includes/password_reset.php';

$error   = '';
$notice  = '';
$done    = false;

// Opening Forgot Password fresh always starts at Step 1 (Enter Email)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    unset($_SESSION['pr_email'], $_SESSION['pr_verified_user_id'], $_SESSION['pr_verified_at']);
}

// Expire verified session after 15 minutes
if (!empty($_SESSION['pr_verified_at']) && time() - (int) $_SESSION['pr_verified_at'] > PR_CODE_MINUTES * 60) {
    unset($_SESSION['pr_verified_user_id'], $_SESSION['pr_verified_at']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'send_code';

    if (!sf_check_csrf()) {
        $error = 'Your session expired. Please try again.';

    } elseif ($action === 'change_email') {
        unset($_SESSION['pr_email'], $_SESSION['pr_verified_user_id'], $_SESSION['pr_verified_at']);

    } elseif ($action === 'send_code' || $action === 'resend_code') {
        $email = $action === 'resend_code'
            ? (string) ($_SESSION['pr_email'] ?? '')
            : trim((string) ($_POST['email'] ?? ''));

        if ($emailError = sf_webmail_email_error($email)) {
            $error = $emailError;
        } elseif (time() - ($_SESSION['pr_last'] ?? 0) < 30) {
            $wait  = 30 - (time() - (int) $_SESSION['pr_last']);
            $error = "Please wait {$wait}s before requesting another code.";
        } else {
            $res = pr_send_code($conn, $email);
            if ($res['ok']) {
                $_SESSION['pr_last']  = time();
                $_SESSION['pr_email'] = $email;
                unset($_SESSION['pr_verified_user_id'], $_SESSION['pr_verified_at']);
                $notice = $action === 'resend_code'
                    ? 'A new 6-digit code was sent to ' . $email . '.'
                    : $res['message'];
            } else {
                $error = $res['message'];
            }
        }

    } elseif ($action === 'verify_code') {
        $email = (string) ($_SESSION['pr_email'] ?? '');
        $code  = preg_replace('/\s+/', '', (string) ($_POST['code'] ?? ''));

        if ($email === '') {
            $error = 'Please enter your email first.';
        } else {
            $res = pr_verify_code($conn, $email, $code);
            if ($res['ok']) {
                $_SESSION['pr_verified_user_id'] = $res['user_id'];
                $_SESSION['pr_verified_at']      = time();
                $notice = 'Code verified! You can now choose a new password.';
            } else {
                $error = $res['message'];
            }
        }

    } elseif ($action === 'set_password') {
        $userId  = (int) ($_SESSION['pr_verified_user_id'] ?? 0);
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if ($userId <= 0) {
            $error = 'Please verify your 6-digit code first.';
        } elseif (strlen($new) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ($new !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            pr_update_password($conn, $userId, $new);
            unset($_SESSION['pr_email'], $_SESSION['pr_verified_user_id'], $_SESSION['pr_verified_at'], $_SESSION['pr_last']);
            $done = true;
        }
    }
}

$step = 'email';
if ($done) {
    $step = 'done';
} elseif (!empty($_SESSION['pr_verified_user_id'])) {
    $step = 'password';
} elseif (!empty($_SESSION['pr_email'])) {
    $step = 'code';
}

ob_start();
if ($step === 'done'): ?>
  <div class="toast toast-success" role="status">Your password was changed!</div>
  <p class="card-subtitle">You can now log in with your new password.</p>
  <a href="index.php?mode=login" class="btn-primary">Log in now</a>

<?php elseif ($step === 'password'): ?>
  <p class="card-subtitle">Create a new password for <strong><?php echo htmlspecialchars($_SESSION['pr_email'] ?? ''); ?></strong>.</p>
  <?php if ($notice): ?><div class="toast toast-success" role="status"><?php echo htmlspecialchars($notice); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="toast toast-error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sf_csrf_token()); ?>">
    <input type="hidden" name="action" value="set_password">
    <div class="form-group">
      <label class="form-label" for="new_password">New password</label>
      <div class="input-wrapper">
        <input type="password" id="new_password" name="new_password" class="form-input" placeholder="At least 8 characters" minlength="8" autocomplete="new-password" required>
        <button type="button" class="toggle-password-btn" onclick="toggleResetPassword('new_password', this)" aria-label="Show password">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
        </button>
      </div>
    </div>
    <div class="form-group">
      <label class="form-label" for="confirm_password">Confirm new password</label>
      <div class="input-wrapper">
        <input type="password" id="confirm_password" name="confirm_password" class="form-input" placeholder="Re-enter new password" minlength="8" autocomplete="new-password" required>
        <button type="button" class="toggle-password-btn" onclick="toggleResetPassword('confirm_password', this)" aria-label="Show password">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
        </button>
      </div>
    </div>
    <button type="submit" class="btn-primary">Change password</button>
  </form>

<?php elseif ($step === 'code'): ?>
  <p class="card-subtitle">Enter the 6-digit code sent to <strong><?php echo htmlspecialchars($_SESSION['pr_email']); ?></strong>. It expires in <?php echo PR_CODE_MINUTES; ?> minutes.</p>
  <?php if ($notice): ?><div class="toast toast-success" role="status"><?php echo htmlspecialchars($notice); ?></div><?php endif; ?>
  <?php if ($error): ?><div class="toast toast-error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sf_csrf_token()); ?>">
    <input type="hidden" name="action" value="verify_code">
    <div class="form-group">
      <label class="form-label" for="code">6-digit code</label>
      <input type="text" id="code" name="code" class="form-input code-input" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" autocomplete="one-time-code" required autofocus>
    </div>
    <button type="submit" class="btn-primary">Verify code</button>
  </form>
  <div class="reset-alt-actions">
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sf_csrf_token()); ?>">
      <input type="hidden" name="action" value="resend_code">
      <button type="submit" class="link-action">Resend code</button>
    </form>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sf_csrf_token()); ?>">
      <input type="hidden" name="action" value="change_email">
      <button type="submit" class="link-forgot">Use a different email</button>
    </form>
  </div>

<?php else: ?>
  <p class="card-subtitle">Enter your account's email and we'll send you a 6-digit verification code.</p>
  <?php if ($error): ?><div class="toast toast-error" role="alert"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(sf_csrf_token()); ?>">
    <input type="hidden" name="action" value="send_code">
    <div class="form-group">
      <label class="form-label" for="email">Email</label>
      <input type="email" id="email" name="email" class="form-input" placeholder="name@gmail.com" autocomplete="email" required autofocus>
      <p class="form-hint">Use your webmail or temp-mail address (e.g. @gmail.com, @yahoo.com, @yopmail.com, @mailinator.com).</p>
    </div>
    <button type="submit" class="btn-primary">Send 6-digit code</button>
  </form>
<?php endif;
pr_page('Forgot password', ob_get_clean());
