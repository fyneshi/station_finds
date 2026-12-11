<?php
// Shared by forgot_password.php (6-digit email verification code flow)
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/db_setup.php';
require_once __DIR__ . '/shop.php';
require_once __DIR__ . '/inbox.php';
require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

const PR_CODE_MINUTES  = 15;   // how long a 6-digit code works
const PR_HOURLY_LIMIT  = 5;    // codes per account per hour
const PR_MAX_ATTEMPTS  = 5;    // wrong code tries before the code locks

// Only a hash of each 6-digit code is stored in the database
$conn->query("CREATE TABLE IF NOT EXISTS password_reset_codes (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    code_hash  VARCHAR(255) NOT NULL,
    attempts   INT NOT NULL DEFAULT 0,
    expires_at DATETIME NOT NULL,
    used_at    DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_user_active (user_id, used_at, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

function pr_send_code($conn, string $email): array {
    $configFile = __DIR__ . '/mail_config.php';
    if (!is_file($configFile)) {
        return ['ok' => false, 'message' => 'Mail configuration is missing (includes/mail_config.php).'];
    }
    $config = (array) require $configFile;

    $stmt = $conn->prepare("SELECT id, username, email FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user) {
        return ['ok' => false, 'message' => 'No account found with that email address. Please sign up first.'];
    }

    $id = (int) $user['id'];
    $recent = (int) $conn->query("SELECT COUNT(*) AS n FROM password_reset_codes
        WHERE user_id = $id AND created_at > NOW() - INTERVAL 1 HOUR")->fetch_assoc()['n'];
    if ($recent >= PR_HOURLY_LIMIT) {
        return ['ok' => false, 'message' => 'Too many code requests for this email. Please wait an hour and try again.'];
    }

    // Invalidate older unused codes for this user so only the latest code works
    $conn->query("UPDATE password_reset_codes SET used_at = NOW() WHERE user_id = $id AND used_at IS NULL");

    $code     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $mins     = PR_CODE_MINUTES;

    $stmt = $conn->prepare("INSERT INTO password_reset_codes (user_id, code_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL $mins MINUTE)");
    $stmt->bind_param("is", $id, $codeHash);
    $stmt->execute();
    $codeRowId = (int) $stmt->insert_id;
    $stmt->close();

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $config['smtp_host'];
        $mail->Port       = $config['smtp_port'] ?? 587;
        $mail->SMTPAuth   = true;
        $mail->Username   = trim((string) ($config['smtp_user'] ?? ''));
        $mail->Password   = preg_replace('/\s+/', '', (string) ($config['smtp_pass'] ?? ''));
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet    = 'UTF-8';
        $mail->Timeout    = 15;
        $mail->setFrom($config['smtp_user'], $config['from_name'] ?? 'Station Finds');
        $mail->addAddress($user['email']);
        $mail->Subject = 'Your Station Finds password reset code: ' . $code;
        $mail->Body    = "Hi {$user['username']},\n\n"
                       . "Your 6-digit password reset code is:\n\n"
                       . "    $code\n\n"
                       . "Enter this code on the Forgot Password page to set a new password.\n"
                       . "It expires in $mins minutes. If you didn't ask for this, ignore this email.\n";
        $mail->send();
    } catch (Throwable $ex) {
        // Don't leave an unsent code counting toward the hourly limit
        $conn->query("DELETE FROM password_reset_codes WHERE id = $codeRowId");
        error_log('Password reset code email failed: ' . $ex->getMessage());
        return ['ok' => false, 'message' => 'Could not send email: ' . $mail->ErrorInfo];
    }

    return ['ok' => true, 'message' => "We sent a 6-digit code to {$user['email']}. Check your inbox or spam folder."];
}

function pr_verify_code($conn, string $email, string $code): array {
    if (!preg_match('/^\d{6}$/', $code)) {
        return ['ok' => false, 'message' => 'Enter the 6-digit code sent to your email.'];
    }

    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user) {
        return ['ok' => false, 'message' => 'Invalid or expired code. Please check your email and try again.'];
    }

    $userId = (int) $user['id'];
    $stmt = $conn->prepare("SELECT id, code_hash, attempts FROM password_reset_codes
                            WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW()
                            ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return ['ok' => false, 'message' => 'This code has expired or was not found. Request a new code.'];
    }
    if ((int) $row['attempts'] >= PR_MAX_ATTEMPTS) {
        return ['ok' => false, 'message' => 'Too many wrong attempts. Please request a new 6-digit code.'];
    }

    $codeId = (int) $row['id'];
    if (!password_verify($code, $row['code_hash'])) {
        $conn->query("UPDATE password_reset_codes SET attempts = attempts + 1 WHERE id = $codeId");
        return ['ok' => false, 'message' => 'Invalid or expired code. Please check your email and try again.'];
    }

    $conn->query("UPDATE password_reset_codes SET used_at = NOW() WHERE id = $codeId AND used_at IS NULL");
    if ($conn->affected_rows !== 1) {
        return ['ok' => false, 'message' => 'This code was already used. Request a new code.'];
    }

    return ['ok' => true, 'user_id' => $userId];
}

function pr_update_password($conn, int $userId, string $newPassword): void {
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->bind_param("si", $hash, $userId);
    $stmt->execute();
    $stmt->close();

    $conn->query("UPDATE password_reset_codes SET used_at = NOW() WHERE user_id = $userId AND used_at IS NULL");
    sf_notify($conn, $userId, 'security', 'Password changed',
        'Your password was reset using a verification code. If this wasn\'t you, contact support right away.');
}

function pr_page(string $title, string $body): void { ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="referrer" content="no-referrer">
  <title><?php echo $title; ?> — Station Finds</title>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="css/style.css?v=14">
</head>
<body>
  <div class="app-container">
    <div class="form-panel">
      <div class="form-card">
        <h2 class="card-title"><?php echo $title; ?></h2>
        <?php echo $body; ?>
        <div class="card-footer-text"><a href="index.php?mode=login" class="link-action">Back to log in</a></div>
      </div>
    </div>
  </div>
  <script>
  function toggleResetPassword(id, btn) {
    var input = document.getElementById(id);
    if (!input) return;
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.innerHTML = show
      ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>'
      : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
  }
  </script>
</body>
</html>
<?php }
