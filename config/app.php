<?php
declare(strict_types=1);

return [
    'name' => 'Company Webmail',
    'env' => 'production',
    'debug' => false,
    'url' => getenv('APP_URL') ?: 'http://localhost/company-webmail/public',
    'timezone' => 'UTC',
    'session_name' => 'cw_session',
    'upload_max_bytes' => 10 * 1024 * 1024, // 10MB per file
    'upload_allowed_extensions' => ['pdf','doc','docx','xls','xlsx','png','jpg','jpeg','gif','txt','csv','zip'],
    'storage_path' => dirname(__DIR__) . '/storage',
    'upload_path' => dirname(__DIR__) . '/storage/uploads',
    'log_path' => dirname(__DIR__) . '/storage/logs/app.log',
];
