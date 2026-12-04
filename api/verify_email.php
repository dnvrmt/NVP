<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

function verification_page(int $status, string $title, string $message): never
{
    http_response_code($status);
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . $safeTitle . '</title><body style="margin:0;background:#0b1932;color:#fff;font-family:Arial,sans-serif">';
    echo '<main style="max-width:560px;margin:12vh auto;padding:32px;background:#0a1a2a;border-radius:16px">';
    echo '<h1>' . $safeTitle . '</h1><p>' . $safeMessage . '</p>';
    try {
        $loginHref = nvp_mail_config()['app_url'] . '/index.html#login';
    } catch (RuntimeException $exception) {
        $loginHref = '../index.html#login';
    }
    $loginUrl = htmlspecialchars($loginHref, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    echo '<p><a style="color:#f3c665" href="' . $loginUrl . '">Go to login now</a></p>';
    echo '</main></body></html>';
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    verification_page(405, 'Unsupported request', 'Open the registration confirmation link from your email.');
}

$token = (string)($_GET['token'] ?? '');
if (!preg_match('/\A[a-f0-9]{64}\z/i', $token)) {
    verification_page(400, 'Invalid confirmation link', 'Check the link in your email or request a new verification email.');
}

$db = null;
$transactionActive = false;
try {
    $db = clinic_db();
    $tokenHash = hash('sha256', $token);
    $db->begin_transaction();
    $transactionActive = true;
    $statement = $db->prepare(
        "SELECT id, full_name, email, account_type
         FROM access_requests
         WHERE email_verification_token_hash = ?
           AND email_verification_expires_at > CURRENT_TIMESTAMP
           AND email_verified_at IS NULL
           AND status = 'pending'
         LIMIT 1 FOR UPDATE"
    );
    $statement->bind_param('s', $tokenHash);
    $statement->execute();
    $application = $statement->get_result()->fetch_assoc();

    if (!$application) {
        $db->rollback();
        $transactionActive = false;
        verification_page(400, 'Link expired or already used', 'Request another verification email from the login page.');
    }

    $requestId = (int)$application['id'];
    $statement = $db->prepare(
        'UPDATE access_requests
         SET email_verified_at = CURRENT_TIMESTAMP,
             email_verification_token_hash = NULL,
             email_verification_expires_at = NULL
         WHERE id = ? AND email_verified_at IS NULL'
    );
    $statement->bind_param('i', $requestId);
    $statement->execute();
    $db->commit();
    $transactionActive = false;

    try {
        nvp_send_registration_complete_email(
            $application['email'],
            $application['full_name'],
            $application['account_type']
        );
    } catch (RuntimeException $exception) {
        error_log('NVP registration confirmation email delivery failed: ' . $exception->getMessage());
    }

    $loginUrl = nvp_mail_config()['app_url'] . '/index.html#login';
    header('Location: ' . $loginUrl, true, 303);
    exit;
} catch (mysqli_sql_exception $exception) {
    if ($transactionActive && $db instanceof mysqli) {
        $db->rollback();
    }
    error_log('NVP email verification database error: ' . $exception->getMessage());
    verification_page(500, 'Verification unavailable', 'The registration could not be verified right now. Try again later.');
}
