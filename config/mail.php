<?php
declare(strict_types=1);

// Default/fallback mail settings. Real mailbox SMTP/IMAP settings are stored per-mailbox in DB.
// This file is used as a template and for system-level defaults.
return [
    'smtp' => [
        'host' => getenv('SMTP_HOST') ?: '',
        'port' => (int)(getenv('SMTP_PORT') ?: 587),
        'encryption' => getenv('SMTP_ENCRYPTION') ?: 'tls', // tls|ssl|none
        'username' => getenv('SMTP_USERNAME') ?: '',
        'password' => getenv('SMTP_PASSWORD') ?: '',
        'from_name' => getenv('SMTP_FROM_NAME') ?: 'Company Webmail',
        'timeout' => 20,
    ],
    'imap' => [
        'host' => getenv('IMAP_HOST') ?: '',
        'port' => (int)(getenv('IMAP_PORT') ?: 993),
        'encryption' => getenv('IMAP_ENCRYPTION') ?: 'ssl', // ssl|tls|none
        'username' => getenv('IMAP_USERNAME') ?: '',
        'password' => getenv('IMAP_PASSWORD') ?: '',
        'mailbox' => getenv('IMAP_MAILBOX') ?: 'INBOX',
    ],
    'rate_limit' => [
        'max_per_minute' => 20,
        'max_per_hour' => 200,
    ],
];
