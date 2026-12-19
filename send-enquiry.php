<?php
/**
 * Shiv Shakti Engineering Works — PHP Enquiry Mailer Endpoint
 * Sends incoming form enquiries to the configured Hostinger mailbox and
 * dispatches a Thank You confirmation email to the enquirer (when provided).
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
 * Strip CR/LF/NUL bytes to block email header injection.
 */
function clean_header_value(string $value): string
{
    return trim(str_replace(["\r", "\n", "\0"], ' ', $value));
}

function clean_body_text(string $value): string
{
    return trim(str_replace("\0", '', $value));
}

function esc_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function encode_mime_header(string $value): string
{
    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

/**
 * Build a multipart/alternative RFC-compliant MIME body from plain text + HTML.
 */
function build_mime_message(
    string $fromEmail,
    string $fromName,
    string $toEmail,
    string $toName,
    string $replyToEmail,
    string $replyToName,
    string $subject,
    string $plainBody,
    string $htmlBody
): array {
    $boundary = '=_SS_' . bin2hex(random_bytes(12));

    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: "' . addcslashes($fromName, '"\\') . '" <' . $fromEmail . '>',
        'To: "' . addcslashes($toName, '"\\') . '" <' . $toEmail . '>',
        'Subject: ' . encode_mime_header($subject),
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
    ];

    if ($replyToEmail !== '') {
        $headers[] = 'Reply-To: "' . addcslashes($replyToName, '"\\') . '" <' . $replyToEmail . '>';
    }

    $parts = [
        '--' . $boundary,
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($plainBody))),
        '',
        '--' . $boundary,
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        rtrim(chunk_split(base64_encode($htmlBody))),
        '',
        '--' . $boundary . '--',
    ];

    return [
        'to'      => $toEmail,
        'subject' => $subject,
        'headers' => $headers,
        'body'    => implode("\r\n", $parts),
    ];
}

/**
 * Dispatch one or more messages over a single authenticated SMTP session.
 */
function send_via_smtp_batch(array $config, string $envelopeFrom, array $messages): array
{
    $host = trim((string) ($config['smtp_host'] ?? ''));
    $port = (int) ($config['smtp_port'] ?? 465);
    $enc  = strtolower(trim((string) ($config['smtp_encryption'] ?? 'ssl')));
    $user = (string) ($config['smtp_username'] ?? '');
    $pass = (string) ($config['smtp_password'] ?? '');

    if ($host === '' || $user === '' || $pass === '') {
        return [false, 'SMTP host, username, or password is missing in .env.'];
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $errno  = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, 20);
    if (!$socket) {
        return [false, "SMTP connection failed: $errstr ($errno)"];
    }

    stream_set_timeout($socket, 20);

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
            return [false, "SMTP authentication failed ($code): $resp"];
        }

        $results = [];
        foreach ($messages as $idx => $msg) {
            $toEmail = $msg['to'];
            [$ok, $code, $resp] = $sendCmd($socket, "MAIL FROM:<$envelopeFrom>", [250]);
            if (!$ok) {
                $results[$idx] = [false, "MAIL FROM failed ($code): $resp"];
                $sendCmd($socket, 'RSET', [250]);
                continue;
            }

            [$ok, $code, $resp] = $sendCmd($socket, "RCPT TO:<$toEmail>", [250, 251]);
            if (!$ok) {
                $results[$idx] = [false, "RCPT TO failed ($code): $resp"];
                $sendCmd($socket, 'RSET', [250]);
                continue;
            }

            [$ok, $code, $resp] = $sendCmd($socket, 'DATA', [354]);
            if (!$ok) {
                $results[$idx] = [false, "DATA failed ($code): $resp"];
                $sendCmd($socket, 'RSET', [250]);
                continue;
            }

            $safeBody = preg_replace('/^\./m', '..', $msg['body']);
            $rawMessage = implode("\r\n", $msg['headers']) . "\r\n\r\n" . $safeBody . "\r\n.";
            fwrite($socket, $rawMessage . "\r\n");
            [$dataCode, $dataResp] = $readResponse($socket);

            if ($dataCode !== 250) {
                $results[$idx] = [false, "Message rejected ($dataCode): $dataResp"];
            } else {
                $results[$idx] = [true, ''];
            }
        }

        $sendCmd($socket, 'QUIT', [221]);
        fclose($socket);

        return [!empty($results[0][0]), $results[0][1] ?? '', $results];
    } catch (Throwable $t) {
        @fclose($socket);
        return [false, $t->getMessage(), []];
    }
}

// Parse JSON fetch payload or standard HTML POST fields.
$rawInput    = file_get_contents('php://input');
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$input       = [];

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
$mobile   = preg_replace('/\D+/', '', $mobileRaw) ?? '';
$email    = clean_header_value((string) ($input['email'] ?? ''));
$product  = clean_header_value((string) ($input['product'] ?? ''));
$message  = clean_body_text((string) ($input['message'] ?? ''));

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
        'message' => 'Recipient email is not configured yet in .env.',
    ]);
    exit;
}

$recipientName = clean_header_value((string) ($config['recipient_name'] ?? 'Shiv Shakti Engineering Works'));
$fromEmail = trim((string) ($config['from_email'] ?? ''));
if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
    $fromEmail = $recipientEmail;
}
$fromName = clean_header_value((string) ($config['from_name'] ?? 'Shiv Shakti Engineering Works'));

$submittedAt = date('d M Y, h:i A T');

// 1. Admin Enquiry Notification Email (to info@shivshaktiengineeringwork.in)
$adminSubject = 'New Machinery Enquiry: ' . $product . ' — ' . $fullName;
$adminPlain = implode("\r\n", [
    'New Website Enquiry — Shiv Shakti Engineering Works',
    '====================================================',
    'Product of Interest: ' . $product,
    'Full Name:           ' . $fullName,
    'Mobile Number:       ' . $mobile,
    'Email Address:       ' . ($email !== '' ? $email : 'Not provided'),
    'Submitted At:        ' . $submittedAt,
    '',
    'Message:',
    '----------------------------------------------------',
    $message,
    '----------------------------------------------------',
]);

$adminHtml = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#172b3a;">'
    . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #d7dfe7;border-top:4px solid #f5b82e;">'
    . '<div style="background:#0b1c2c;padding:20px 24px;color:#ffffff;">'
    . '<p style="margin:0;font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:#f5b82e;">New Website Enquiry</p>'
    . '<h2 style="margin:6px 0 0;font-size:20px;">Shiv Shakti Engineering Works</h2>'
    . '</div>'
    . '<div style="padding:24px;">'
    . '<table style="width:100%;border-collapse:collapse;font-size:14px;">'
    . '<tr><td style="padding:8px 0;color:#526476;width:155px;"><strong>Product:</strong></td><td style="padding:8px 0;color:#0b1c2c;font-weight:bold;">' . esc_html($product) . '</td></tr>'
    . '<tr><td style="padding:8px 0;color:#526476;"><strong>Full Name:</strong></td><td style="padding:8px 0;">' . esc_html($fullName) . '</td></tr>'
    . '<tr><td style="padding:8px 0;color:#526476;"><strong>Mobile Number:</strong></td><td style="padding:8px 0;">' . esc_html($mobile) . '</td></tr>'
    . '<tr><td style="padding:8px 0;color:#526476;"><strong>Email Address:</strong></td><td style="padding:8px 0;">' . esc_html($email !== '' ? $email : 'Not provided') . '</td></tr>'
    . '<tr><td style="padding:8px 0;color:#526476;"><strong>Submitted:</strong></td><td style="padding:8px 0;">' . esc_html($submittedAt) . '</td></tr>'
    . '</table>'
    . '<div style="margin-top:18px;padding:14px 16px;background:#f7f6f2;border-left:3px solid #1769aa;">'
    . '<p style="margin:0 0 6px;font-size:12px;text-transform:uppercase;color:#1769aa;font-weight:bold;">Customer Message</p>'
    . '<p style="margin:0;white-space:pre-wrap;line-height:1.6;">' . nl2br(esc_html($message)) . '</p>'
    . '</div>'
    . '</div>'
    . '</div></body></html>';

$messagesToSend = [
    build_mime_message(
        $fromEmail,
        $fromName,
        $recipientEmail,
        $recipientName,
        $email,
        $fullName,
        $adminSubject,
        $adminPlain,
        $adminHtml
    ),
];

// 2. Customer Thank-You Confirmation Email (sent whenever user provides an email)
if ($email !== '') {
    $thankSubject = 'Thank You for Your Enquiry — Shiv Shakti Engineering Works';
    $thankPlain = implode("\r\n", [
        'Dear ' . $fullName . ',',
        '',
        'Thank you for contacting Shiv Shakti Engineering Works.',
        'We have received your enquiry for "' . $product . '" and our team will reach out to you shortly.',
        '',
        'Your Enquiry Summary:',
        '- Product of Interest: ' . $product,
        '- Mobile Number: ' . $mobile,
        '- Message: ' . $message,
        '',
        'For urgent enquiries, you can reach us directly:',
        '- R.K. Yadav: 9887410615 / 9079834397',
        '- Nitesh Yadav: 7891341628 / 8949861377',
        '- Email: ' . $fromEmail,
        '- Workshop: S-36, S-37, RIICO Industries Area, Rajgarh, Alwar, Rajasthan, India.',
        '',
        'Regards,',
        'Shiv Shakti Engineering Works',
    ]);

    $thankHtml = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f6f8;font-family:Arial,Helvetica,sans-serif;color:#172b3a;">'
        . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #d7dfe7;border-top:4px solid #f5b82e;">'
        . '<div style="background:#0b1c2c;padding:22px 24px;color:#ffffff;">'
        . '<p style="margin:0;font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:#f5b82e;">Enquiry Received</p>'
        . '<h2 style="margin:6px 0 0;font-size:20px;">Thank You, ' . esc_html($fullName) . '</h2>'
        . '</div>'
        . '<div style="padding:24px;font-size:14px;line-height:1.65;">'
        . '<p style="margin:0 0 14px;">Thank you for contacting <strong>Shiv Shakti Engineering Works</strong>. We have received your machinery enquiry and our engineering team will get back to you shortly.</p>'
        . '<div style="padding:14px 16px;background:#f7f6f2;border-left:3px solid #f5b82e;margin-bottom:18px;">'
        . '<p style="margin:0 0 6px;"><strong>Product of Interest:</strong> ' . esc_html($product) . '</p>'
        . '<p style="margin:0 0 6px;"><strong>Mobile Number:</strong> ' . esc_html($mobile) . '</p>'
        . '<p style="margin:0;"><strong>Your Message:</strong> ' . nl2br(esc_html($message)) . '</p>'
        . '</div>'
        . '<p style="margin:0 0 6px;font-weight:bold;color:#0b1c2c;">Direct Contact Details</p>'
        . '<p style="margin:0 0 4px;">R.K. Yadav: <a href="tel:+919887410615" style="color:#1769aa;text-decoration:none;">9887410615</a> / <a href="tel:+919079834397" style="color:#1769aa;text-decoration:none;">9079834397</a></p>'
        . '<p style="margin:0 0 4px;">Nitesh Yadav: <a href="tel:+917891341628" style="color:#1769aa;text-decoration:none;">7891341628</a> / <a href="tel:+918949861377" style="color:#1769aa;text-decoration:none;">8949861377</a></p>'
        . '<p style="margin:10px 0 0;color:#526476;font-size:12px;">S-36, S-37, RIICO Industries Area, Rajgarh, Alwar, Rajasthan, India.</p>'
        . '</div>'
        . '</div></body></html>';

    $messagesToSend[] = build_mime_message(
        $fromEmail,
        $fromName,
        $email,
        $fullName,
        $fromEmail,
        $fromName,
        $thankSubject,
        $thankPlain,
        $thankHtml
    );
}

$smtpEnabled = !empty($config['smtp_enabled']);
$autoReplySent = false;

if ($smtpEnabled) {
    [$adminSent, $errorDetail, $batchResults] = send_via_smtp_batch($config, $fromEmail, $messagesToSend);
    $autoReplySent = !empty($batchResults[1][0]);
} else {
    $adminSent = false;
    $errorDetail = '';
    foreach ($messagesToSend as $idx => $msg) {
        $extraHeaders = array_filter($msg['headers'], static function (string $h): bool {
            return stripos($h, 'To:') !== 0 && stripos($h, 'Subject:') !== 0;
        });
        $ok = @mail($msg['to'], encode_mime_header($msg['subject']), $msg['body'], implode("\r\n", $extraHeaders));
        if ($idx === 0) {
            $adminSent = $ok;
            if (!$ok) {
                $errorDetail = 'PHP mail() could not hand off the message on this server.';
            }
        } else {
            $autoReplySent = $ok;
        }
    }
}

if (!$adminSent) {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'code'    => 'SEND_FAILED',
        'message' => 'Could not send email from this server (' . $errorDetail . ').',
    ]);
    exit;
}

$successMsg = $autoReplySent
    ? 'Thank you. Your enquiry has been emailed to Shiv Shakti Engineering Works, and a confirmation email has been sent to ' . $email . '.'
    : 'Thank you. Your enquiry has been emailed to Shiv Shakti Engineering Works.';

echo json_encode([
    'ok'              => true,
    'code'            => 'SENT',
    'auto_reply_sent' => $autoReplySent,
    'message'         => $successMsg,
]);
