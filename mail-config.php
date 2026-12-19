<?php
/**
 * Email configuration for Shiv Shakti Engineering Works enquiry form.
 *
 * Set RECIPIENT_EMAIL to the email address where enquiries should arrive.
 * Leave SMTP_ENABLED = false on standard Linux/cPanel PHP hosting where PHP
 * mail() works out of the box, OR set SMTP_ENABLED = true with your SMTP
 * credentials (for example Gmail App Password, Hostinger, or Zoho SMTP).
 */

return [
    // Target email address to receive website enquiries (e.g. "info@yourdomain.com")
    'recipient_email' => '',
    'recipient_name'  => 'Shiv Shakti Engineering Works',

    // "From" address shown on outgoing emails (use an address on your own domain on shared hosting)
    'from_email'      => '',
    'from_name'       => 'Shiv Shakti Website Enquiry',

    // Mail transport: false = PHP mail(), true = direct authenticated SMTP
    'smtp_enabled'    => false,
    'smtp_host'       => '',       // e.g. "smtp.gmail.com" or "smtp.hostinger.com"
    'smtp_port'       => 465,      // 465 for SSL ("ssl"), 587 for STARTTLS ("tls")
    'smtp_encryption' => 'ssl',    // "ssl" or "tls"
    'smtp_username'   => '',
    'smtp_password'   => '',
];
