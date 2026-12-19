<?php
/**
 * Email configuration loader for Shiv Shakti Engineering Works.
 * Reads credentials safely from the .env file in the project root.
 */

if (!function_exists('load_dotenv_file')) {
    function load_dotenv_file(string $path): array
    {
        if (!is_readable($path)) {
            return [];
        }

        $vars = [];
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines)) {
            return [];
        }

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
                continue;
            }

            [$key, $val] = explode('=', $line, 2);
            $key = trim($key);
            if ($key === '') {
                continue;
            }

            $val = trim($val);
            $len = strlen($val);

            // Preserve characters like '$' and ';' inside quoted values verbatim.
            if ($len >= 2 && (($val[0] === "'" && $val[$len - 1] === "'") || ($val[0] === '"' && $val[$len - 1] === '"'))) {
                $val = substr($val, 1, -1);
            }

            $vars[$key] = $val;
        }

        return $vars;
    }
}

$env = load_dotenv_file(__DIR__ . '/.env');

$envVal = static function (string $key, string $default = '') use ($env): string {
    if (array_key_exists($key, $env)) {
        return $env[$key];
    }
    $serverVal = getenv($key);
    return $serverVal !== false ? (string) $serverVal : $default;
};

$mailDriver = strtolower($envVal('MAIL_DRIVER', 'smtp'));

return [
    'recipient_email' => $envVal('RECIPIENT_EMAIL', ''),
    'recipient_name'  => $envVal('RECIPIENT_NAME', 'Shiv Shakti Engineering Works'),
    'from_email'      => $envVal('FROM_EMAIL', ''),
    'from_name'       => $envVal('FROM_NAME', 'Shiv Shakti Engineering Works'),
    'smtp_enabled'    => ($mailDriver === 'smtp'),
    'smtp_host'       => $envVal('SMTP_HOST', 'smtp.hostinger.com'),
    'smtp_port'       => (int) $envVal('SMTP_PORT', '465'),
    'smtp_encryption' => strtolower($envVal('SMTP_ENCRYPTION', 'ssl')),
    'smtp_username'   => $envVal('SMTP_USER', ''),
    'smtp_password'   => $envVal('SMTP_PASS', ''),
];
