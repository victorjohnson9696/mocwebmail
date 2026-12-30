<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Simple symmetric encryption for SMTP/IMAP passwords at rest.
 * Uses APP_KEY from environment; falls back to a key file in storage.
 */
final class Crypto
{
    private static function key(): string
    {
        $key = getenv('APP_KEY') ?: '';
        if ($key === '') {
            $keyFile = Config::get('app', 'storage_path') . '/.appkey';
            if (is_file($keyFile)) {
                $key = trim((string)file_get_contents($keyFile));
            } else {
                $key = bin2hex(random_bytes(32));
                @file_put_contents($keyFile, $key);
                @chmod($keyFile, 0600);
            }
        }
        // normalize to 32 bytes
        return hash('sha256', $key, true);
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') return '';
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) return '';
        $mac = hash_hmac('sha256', $iv . $cipher, self::key(), true);
        return base64_encode($iv . $mac . $cipher);
    }

    public static function decrypt(string $encoded): string
    {
        if ($encoded === '') return '';
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 48) {
            // maybe stored as plain text from earlier/manual config
            return $encoded;
        }
        $iv = substr($raw, 0, 16);
        $mac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);
        $calc = hash_hmac('sha256', $iv . $cipher, self::key(), true);
        if (!hash_equals($mac, $calc)) {
            // not encrypted with our key; treat as plain (migration friendliness)
            return $encoded;
        }
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', self::key(), OPENSSL_RAW_DATA, $iv);
        return $plain === false ? '' : $plain;
    }
}
