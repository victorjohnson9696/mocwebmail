<?php
declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;
use App\Models\Mailbox;
use App\Services\Crypto;

final class Mailer
{
    /**
     * @param array $mailbox SMTP settings from mailbox row
     * @param array $data [from_name, to, cc, bcc, subject, html, text, attachments => [path,name,mime], reply_to]
     */
    public static function send(array $mailbox, array $data): array
    {
        if (!class_exists(PHPMailer::class)) {
            Logger::error('PHPMailer not installed');
            return ['ok' => false, 'error' => 'PHPMailer is not installed. Run "composer install" in the project root or ensure vendor/phpmailer is present.'];
        }
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $mailbox['smtp_host'];
            $mail->Port = (int)$mailbox['smtp_port'];
            $mail->SMTPAuth = true;
            $mail->Username = $mailbox['smtp_username'];
            $password = $mailbox['smtp_password'] ?? '';
            if ($password === '' && !empty($mailbox['smtp_password_encrypted'])) {
                $password = Crypto::decrypt((string)$mailbox['smtp_password_encrypted']);
            }
            $mail->Password = $password;
            $enc = strtolower((string)($mailbox['smtp_encryption'] ?? 'tls'));
            if ($enc === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($enc === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            }
            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 20;

            $fromEmail = $mailbox['email_address'];
            $fromName = $data['from_name'] ?? $mailbox['display_name'] ?? $fromEmail;
            $mail->setFrom($fromEmail, $fromName);
            $mail->Sender = $fromEmail;

            foreach (self::normalizeAddresses($data['to'] ?? []) as $addr) {
                $mail->addAddress($addr['email'], $addr['name']);
            }
            foreach (self::normalizeAddresses($data['cc'] ?? []) as $addr) {
                $mail->addCC($addr['email'], $addr['name']);
            }
            foreach (self::normalizeAddresses($data['bcc'] ?? []) as $addr) {
                $mail->addBCC($addr['email'], $addr['name']);
            }
            if (!empty($data['reply_to'])) {
                $mail->addReplyTo($data['reply_to'], $data['reply_to_name'] ?? '');
            } else {
                $mail->addReplyTo($fromEmail, $fromName);
            }

            $mail->Subject = $data['subject'] ?? '(no subject)';
            $html = $data['html'] ?? '';
            $text = $data['text'] ?? strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $html));
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text ?: strip_tags($html);

            foreach (($data['attachments'] ?? []) as $att) {
                $attPath = (string)($att['path'] ?? $att['file_path'] ?? '');
                $attName = (string)($att['name'] ?? $att['original_name'] ?? '');
                if ($attPath !== '' && is_file($attPath)) {
                    $mail->addAttachment($attPath, $attName !== '' ? $attName : basename($attPath));
                }
            }

            $mail->send();
            return ['ok' => true, 'message_id' => $mail->getLastMessageID()];
        } catch (MailException $e) {
            Logger::error('Mail send failed', ['error' => $mail->ErrorInfo, 'mailbox' => $mailbox['email_address'] ?? '']);
            return ['ok' => false, 'error' => $mail->ErrorInfo ?: $e->getMessage()];
        } catch (\Throwable $e) {
            Logger::error('Mail send exception', ['error' => $e->getMessage()]);
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send a transactional system email (e.g. password reset) using, in order:
     *  1. SMTP settings from config/mail.php (SMTP_HOST etc. in .env)
     *  2. The first active mailbox with SMTP configured
     *  3. PHP mail() as a last resort
     */
    public static function sendSystem(string $toEmail, string $toName, string $subject, string $html, string $text = ''): array
    {
        $cfg = Config::get('mail', 'smtp', []);
        $mailbox = null;
        if (!empty($cfg['host'])) {
            $fallbackDomain = (string)(parse_url((string)Config::get('app', 'url', ''), PHP_URL_HOST) ?: 'localhost');
            $fromEmail = !empty($cfg['username']) && filter_var($cfg['username'], FILTER_VALIDATE_EMAIL)
                ? $cfg['username']
                : 'no-reply@' . $fallbackDomain;
            $mailbox = [
                'email_address' => $fromEmail,
                'display_name' => $cfg['from_name'] ?? 'Company Webmail',
                'smtp_host' => $cfg['host'],
                'smtp_port' => (int)($cfg['port'] ?? 587),
                'smtp_encryption' => $cfg['encryption'] ?? 'tls',
                'smtp_username' => $cfg['username'] ?? '',
                'smtp_password' => $cfg['password'] ?? '',
            ];
        } else {
            foreach (Mailbox::all() as $mb) {
                if ((int)($mb['is_active'] ?? 0) === 1 && !empty($mb['smtp_host'])) {
                    $mailbox = Mailbox::withDecryptedPasswords($mb);
                    break;
                }
            }
        }
        if ($mailbox !== null) {
            $data = [
                'from_name' => $mailbox['display_name'] ?? 'Company Webmail',
                'to' => [['email' => $toEmail, 'name' => $toName]],
                'subject' => $subject,
                'html' => $html,
                'text' => $text !== '' ? $text : strip_tags($html),
            ];
            $result = self::send($mailbox, $data);
            if (!empty($result['ok'])) {
                return $result;
            }
            Logger::error('System email via SMTP failed', ['error' => $result['error'] ?? '', 'to' => $toEmail]);
        }

        // Last resort: PHP mail()
        $host = (string)($_SERVER['SERVER_NAME'] ?? 'localhost');
        $from = 'no-reply@' . $host;
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Company Webmail <{$from}>\r\n";
        $ok = @mail($toEmail, $subject, $html, $headers);
        if (!$ok) {
            Logger::error('System email via mail() failed', ['to' => $toEmail]);
            return ['ok' => false, 'error' => 'No SMTP server is configured for system email and PHP mail() failed.'];
        }
        return ['ok' => true];
    }

    public static function normalizeAddresses(mixed $input): array
    {
        $list = [];
        if (is_string($input)) {
            $parts = preg_split('/[,;]+/', $input);
        } elseif (is_array($input)) {
            $parts = $input;
        } else {
            $parts = [];
        }
        foreach ($parts as $part) {
            if (is_array($part)) {
                $email = trim((string)($part['email'] ?? ''));
                $name = trim((string)($part['name'] ?? ''));
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $list[] = ['email' => $email, 'name' => $name];
                }
                continue;
            }
            $part = trim((string)$part);
            if ($part === '') continue;
            $name = '';
            $email = $part;
            if (preg_match('/^(.*)<([^>]+)>$/', $part, $m)) {
                $name = trim($m[1], " \t\n\r\0\x0B\"'");
                $email = trim($m[2]);
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $list[] = ['email' => $email, 'name' => $name];
            }
        }
        return $list;
    }
}
