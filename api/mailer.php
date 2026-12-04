<?php
declare(strict_types=1);

function nvp_mail_config(): array
{
    $from = trim((string)(getenv('NVP_MAIL_FROM') ?: ''));
    if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('NVP_MAIL_FROM must be set to an email address allowed by the mail server.');
    }

    $appUrl = trim((string)(getenv('NVP_APP_URL') ?: ''));
    $configuredParts = $appUrl !== '' ? parse_url($appUrl) : false;
    $configuredHost = strtolower((string)(is_array($configuredParts) ? ($configuredParts['host'] ?? '') : ''));
    $requestHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    $isLocalRequest = preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::\d{1,5})?\z/i', $requestHost) === 1;
    $isLocalConfiguredHost = in_array($configuredHost, ['localhost', '127.0.0.1', '::1'], true);

    if ($appUrl === '' || $isLocalConfiguredHost) {
        if (!$isLocalRequest) {
            throw new RuntimeException('Set NVP_APP_URL to the public HTTPS address of this site.');
        }

        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $appPath = dirname(dirname($scriptName));
        $appPath = $appPath === '.' || $appPath === '/'
            ? ''
            : '/' . trim($appPath, '/');
        $appUrl = 'http://' . $requestHost . $appPath;
    }
    $appUrl = rtrim($appUrl, '/');
    $parts = parse_url($appUrl);
    if (
        !is_array($parts) ||
        !isset($parts['scheme'], $parts['host']) ||
        !in_array(strtolower($parts['scheme']), ['http', 'https'], true) ||
        isset($parts['user']) ||
        isset($parts['pass']) ||
        isset($parts['query']) ||
        isset($parts['fragment']) ||
        (strtolower($parts['scheme']) !== 'https' &&
            !in_array(strtolower($parts['host']), ['localhost', '127.0.0.1', '::1'], true))
    ) {
        throw new RuntimeException('NVP_APP_URL must be localhost HTTP or a public HTTPS URL.');
    }

    return ['from' => $from, 'app_url' => $appUrl];
}

function nvp_send_html_email(string $recipient, string $subject, string $html): void
{
    if (!function_exists('mail')) {
        throw new RuntimeException('PHP mail() is unavailable. Configure the hosting provider mail service.');
    }

    $config = nvp_mail_config();
    $headers = [
        'From: NVP Animal Clinic <' . $config['from'] . '>',
        'Reply-To: ' . $config['from'],
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'X-Mailer: PHP/' . PHP_VERSION,
    ];

    if (!mail($recipient, $subject, $html, implode("\r\n", $headers))) {
        throw new RuntimeException('The mail server could not accept the email.');
    }
}

function nvp_send_verification_email(
    string $recipient,
    string $fullName,
    string $accountType,
    string $token
): void {
    $config = nvp_mail_config();
    $name = htmlspecialchars($fullName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $role = htmlspecialchars(ucfirst($accountType), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $verifyUrl = $config['app_url'] . '/api/verify_email.php?token=' . rawurlencode($token);
    $link = htmlspecialchars($verifyUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = <<<HTML
<!doctype html>
<html lang="en">
  <body style="margin:0;background:#f2f5f8;font-family:Arial,sans-serif;color:#142235">
    <div style="max-width:560px;margin:32px auto;padding:28px;background:#fff;border-radius:12px">
      <h1 style="font-size:22px">Confirm your NVP Animal Clinic registration</h1>
      <p>Hello {$name},</p>
      <p>Confirm this email address to continue your <strong>{$role}</strong> registration.</p>
      <p style="margin:28px 0">
        <a href="{$link}" style="display:inline-block;padding:13px 22px;background:#c51f36;color:#fff;text-decoration:none;border-radius:7px;font-weight:bold">Register now</a>
      </p>
      <p style="font-size:13px;color:#5d6875">If the button does not open, copy this link into your browser:<br><a href="{$link}" style="word-break:break-all;color:#9b1c2e">{$link}</a></p>
      <p>This link expires in 24 hours. If you did not request this account, you can ignore this message.</p>
      <p style="font-size:12px;color:#5d6875">NVP Animal Clinic</p>
    </div>
  </body>
</html>
HTML;

    nvp_send_html_email($recipient, 'Confirm your NVP Animal Clinic registration', $html);
}

function nvp_send_registration_complete_email(
    string $recipient,
    string $fullName,
    string $accountType
): void {
    $documents = [
        'client' => 'a pet ownership or vaccination record',
        'staff' => 'a valid ID or proof of employment',
        'veterinarian' => 'a copy of your professional license',
        'admin' => 'an ID and proof that you are authorized to administer the clinic system',
    ];
    $document = htmlspecialchars(
        $documents[$accountType] ?? 'the identity and role document requested by the clinic',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
    $name = htmlspecialchars($fullName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html = <<<HTML
<!doctype html>
<html lang="en">
  <body style="margin:0;background:#f2f5f8;font-family:Arial,sans-serif;color:#142235">
    <div style="max-width:560px;margin:32px auto;padding:28px;background:#fff;border-radius:12px">
      <h1 style="font-size:22px">You are now registered</h1>
      <p>Hello {$name},</p>
      <p>Your email address is confirmed and your registration is now with the clinic for review.</p>
      <p>Please submit {$document} to the NVP Animal Clinic Admin to access all features. Your account will remain restricted until the Admin reviews your submission and approves your account.</p>
      <p>After approval, sign in with your registered email. Your account will only have the features for its assigned role.</p>
      <p style="font-size:12px;color:#5d6875">NVP Animal Clinic</p>
    </div>
  </body>
</html>
HTML;

    nvp_send_html_email($recipient, 'You are now registered with NVP Animal Clinic', $html);
}

function nvp_send_access_decision_email(
    string $recipient,
    string $fullName,
    string $accountType,
    string $status,
    string $reviewNote
): void {
    if (!in_array($status, ['approved', 'rejected'], true)) {
        throw new InvalidArgumentException('Unsupported access request decision.');
    }

    $config = nvp_mail_config();
    $name = htmlspecialchars($fullName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $role = htmlspecialchars(ucfirst($accountType), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $loginUrl = htmlspecialchars($config['app_url'] . '/index.html#login', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    if ($status === 'approved') {
        $subject = 'Your NVP Animal Clinic account has been approved';
        $heading = 'Your account has been approved';
        $message = 'Your account is approved. You can now sign in using your registered email address and password.';
        $decisionDetails = '';
    } else {
        $subject = 'Update on your NVP Animal Clinic application';
        $heading = 'Your application was not approved';
        $message = 'Your request for a ' . $role . ' account was not approved by the clinic Admin.';
        $reason = htmlspecialchars($reviewNote, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $decisionDetails = $reason !== ''
            ? '<p><strong>Admin note:</strong> ' . $reason . '</p>'
            : '';
    }

    $html = <<<HTML
<!doctype html>
<html lang="en">
  <body style="margin:0;background:#f2f5f8;font-family:Arial,sans-serif;color:#142235">
    <div style="max-width:560px;margin:32px auto;padding:28px;background:#fff;border-radius:12px">
      <h1 style="font-size:22px">{$heading}</h1>
      <p>Hello {$name},</p>
      <p>{$message}</p>
      {$decisionDetails}
      <p><strong>Account type:</strong> {$role}</p>
      <p><a href="{$loginUrl}" style="color:#9b1c2e">Open the NVP Animal Clinic login page</a></p>
      <p style="font-size:12px;color:#5d6875">NVP Animal Clinic</p>
    </div>
  </body>
</html>
HTML;

    nvp_send_html_email($recipient, $subject, $html);
}
