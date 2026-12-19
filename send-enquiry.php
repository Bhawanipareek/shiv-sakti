<?php
/**
 * Shiv Shakti Engineering Works — PHP Enquiry Mailer Endpoint
 * Handles POST requests from js/main.js (JSON) or standard HTML form POSTs.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok'      => false,
        'code'    => 'METHOD_NOT_ALLOWED',
        'message' => 'Only POST requests are supported.',
    ]);
    exit;
}

$configPath = __DIR__ . '/mail-config.php';
$config = file_exists($configPath) ? require $configPath : [];

/**
 * Remove CR/LF control characters to prevent SMTP/mail header injection.
 */
function clean_header_value(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

function clean_body_text(string $value): string
{
    return trim(str_replace("\0", '', $value));
}

// Accept both JSON fetch payloads and standard form POST fields.
$rawInput = file_get_contents('php://input');
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$input = [];

if (stripos($contentType, 'application/json') !== false && $rawInput !== false && $rawInput !== '') {
    $decoded = json_decode($rawInput, true);
    if (is_array($decoded)) {
        $input = $decoded;
    }
}

if (empty($input)) {
    $input = $_POST;
}

$fullName = clean_header_value((string) ($input['fullName'] ?? ''));
$mobileRaw = clean_header_value((string) ($input['mobile'] ?? ''));
$mobile = preg_replace('/\D+/', '', $mobileRaw) ?? '';
$email = clean_header_value((string) ($input['email'] ?? ''));
$product = clean_header_value((string) ($input['product'] ?? ''));
$message = clean_body_text((string) ($input['message'] ?? ''));

$errors = [];

if (mb_strlen($fullName) < 2) {
    $errors['fullName'] = 'Please enter your full name (at least 2 characters).';
}

if (strlen($mobile) < 10 || strlen($mobile) > 13) {
    $errors['mobile'] = 'Please enter a valid 10-digit mobile number.';
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Please enter a valid email address or leave it empty.';
}

if ($product === '') {
    $errors['product'] = 'Please select a product of interest.';
}

if (mb_strlen($message) < 10) {
    $errors['message'] = 'Please enter your enquiry message (at least 10 characters).';
}

if (!empty($errors)) {
    http_response_code(422);
    echo json_encode([
        'ok'      => false,
        'code'    => 'VALIDATION_ERROR',
        'message' => 'Please check the highlighted form fields.',
        'errors'  => $errors,
    ]);
    exit;
}

$recipientEmail = trim((string) ($config['recipient_email'] ?? ''));
if ($recipientEmail === '' || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
    http_response_code(503);
    echo json_encode([
        'ok'      => false,
        'code'    => 'MAIL_NOT_CONFIGURED',
        'message' => 'Recipient email is not configured yet in mail-config.php.',
    ]);
    exit;
}

$recipientName = clean_header_value((string) ($config['recipient_name'] ?? 'Shiv Shakti Engineering Works'));
$fromEmail = trim((string) ($config['from_email'] ?? ''));
if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
    $fromEmail = $recipientEmail;
}
$fromName = clean_header_value((string) ($config['from_name'] ?? 'Shiv Shakti Website Enquiry'));

$subject = 'New Machinery Enquiry: ' . $product . ' — ' . $fullName;
$submittedAt = date('Y-m-d H:i:s T');

$bodyLines = [
    'New website enquiry received for Shiv Shakti Engineering Works:',
    '',
    'Product of Interest: ' . $product,
    'Full Name:           ' . $fullName,
    'Mobile Number:       ' . $mobile,
    'Email Address:       ' . ($email !== '' ? $email : 'Not provided'),
    'Submitted At:        ' . $submittedAt,
    '',
    'Message:',
    '----------------------------------------',
    $message,
    '----------------------------------------',
];
$bodyText = implode("\r\n", $bodyLines);

/**
 * Send email via direct SMTP socket (SSL or STARTTLS) without external dependencies.
 */
function send_via_smtp(
    array $config,
    string $fromEmail,
    string $fromName,
    string $toEmail,
    string $toName,
    string $replyToEmail,
    string $replyToName,
    string $subject,
    string $bodyText
): array {
    $host = trim((string) ($config['smtp_host'] ?? ''));
    $port = (int) ($config['smtp_port'] ?? 465);
    $enc = strtolower(trim((string) ($config['smtp_encryption'] ?? 'ssl')));
    $user = (string) ($config['smtp_username'] ?? '');
    $pass = (string) ($config['smtp_password'] ?? '');

    if ($host === '' || $user === '' || $pass === '') {
        return [false, 'SMTP host, username, or password is missing in mail-config.php.'];
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$socket) {
        return [false, "SMTP connection failed: $errstr ($errno)"];
    }

    stream_set_timeout($socket, 15);

    $readResponse = static function ($sock): array {
        $data = '';
        $code = 0;
        while (($line = fgets($sock, 512)) !== false) {
            $data .= $line;
            if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
                $code = (int) $m[1];
                if ($m[2] === ' ') {
                    break;
                }
            } else {
                break;
            }
        }
        return [$code, trim($data)];
    };

    $sendCmd = static function ($sock, string $cmd, array $expectedCodes) use ($readResponse): array {
        fwrite($sock, $cmd . "\r\n");
        [$code, $resp] = $readResponse($sock);
        return [in_array($code, $expectedCodes, true), $code, $resp];
    };

    try {
        [$greetCode, $greetResp] = $readResponse($socket);
        if ($greetCode !== 220) {
            fclose($socket);
            return [false, "Unexpected SMTP greeting ($greetCode): $greetResp"];
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';
        [$ok, $code, $resp] = $sendCmd($socket, "EHLO $ehloHost", [250]);
        if (!$ok) {
            fclose($socket);
            return [false, "EHLO failed ($code): $resp"];
        }

        if ($enc === 'tls') {
            [$ok, $code, $resp] = $sendCmd($socket, 'STARTTLS', [220]);
            if (!$ok) {
                fclose($socket);
                return [false, "STARTTLS failed ($code): $resp"];
            }
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                return [false, 'Failed to enable TLS encryption on SMTP socket.'];
            }
            [$ok, $code, $resp] = $sendCmd($socket, "EHLO $ehloHost", [250]);
            if (!$ok) {
                fclose($socket);
                return [false, "Post-TLS EHLO failed ($code): $resp"];
            }
        }

        [$ok, $code, $resp] = $sendCmd($socket, 'AUTH LOGIN', [334]);
        if (!$ok) {
            fclose($socket);
            return [false, "SMTP AUTH LOGIN failed ($code): $resp"];
        }

        [$ok, $code, $resp] = $sendCmd($socket, base64_encode($user), [334]);
        if (!$ok) {
            fclose($socket);
            return [false, "SMTP username rejected ($code): $resp"];
        }

        [$ok, $code, $resp] = $sendCmd($socket, base64_encode($pass), [235]);
        if (!$ok) {
            fclose($socket);
            return [false, "SMTP password rejected ($code): $resp"];
        }

        [$ok, $code, $resp] = $sendCmd($socket, "MAIL FROM:<$fromEmail>", [250]);
        if (!$ok) {
            fclose($socket);
            return [false, "MAIL FROM failed ($code): $resp"];
        }

        [$ok, $code, $resp] = $sendCmd($socket, "RCPT TO:<$toEmail>", [250, 251]);
        if (!$ok) {
            fclose($socket);
            return [false, "RCPT TO failed ($code): $resp"];
        }

        [$ok, $code, $resp] = $sendCmd($socket, 'DATA', [354]);
        if (!$ok) {
            fclose($socket);
            return [false, "DATA command failed ($code): $resp"];
        }

        $headers = [
            'Date: ' . date(DATE_RFC2822),
            'From: "' . addcslashes($fromName, '"\\') . '" <' . $fromEmail . '>',
            'To: "' . addcslashes($toName, '"\\') . '" <' . $toEmail . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        if ($replyToEmail !== '') {
            $headers[] = 'Reply-To: "' . addcslashes($replyToName, '"\\') . '" <' . $replyToEmail . '>';
        }

        // Dot-stuff lines beginning with "." per RFC 5321
        $safeBody = preg_replace('/^\./m', '..', $bodyText);
        $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . $safeBody . "\r\n.";

        fwrite($socket, $rawMessage . "\r\n");
        [$dataCode, $dataResp] = $readResponse($socket);
        $sendCmd($socket, 'QUIT', [221]);
        fclose($socket);

        if ($dataCode !== 250) {
            return [false, "Message rejected ($dataCode): $dataResp"];
        }

        return [true, ''];
    } catch (Throwable $t) {
        @fclose($socket);
        return [false, $t->getMessage()];
    }
}

$smtpEnabled = !empty($config['smtp_enabled']);

if ($smtpEnabled) {
    [$sent, $errorDetail] = send_via_smtp(
        $config,
        $fromEmail,
        $fromName,
        $recipientEmail,
        $recipientName,
        $email,
        $fullName,
        $subject,
        $bodyText
    );
} else {
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: "' . addcslashes($fromName, '"\\') . '" <' . $fromEmail . '>',
        'X-Mailer: PHP/' . phpversion(),
    ];
    if ($email !== '') {
        $headers[] = 'Reply-To: "' . addcslashes($fullName, '"\\') . '" <' . $email . '>';
    }

    $sent = @mail($recipientEmail, '=?UTF-8?B?' . base64_encode($subject) . '?=', $bodyText, implode("\r\n", $headers));
    $errorDetail = $sent ? '' : 'PHP mail() could not hand off the message on this server.';
}

if (!$sent) {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'code'    => 'SEND_FAILED',
        'message' => 'Could not send email from this server (' . $errorDetail . ').',
    ]);
    exit;
}

echo json_encode([
    'ok'      => true,
    'code'    => 'SENT',
    'message' => 'Thank you. Your enquiry has been emailed to Shiv Shakti Engineering Works.',
]);
