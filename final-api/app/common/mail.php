<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/config.php';

function send_app_mail(string $recipient, string $subject, string $body): bool
{
    $sender = app_config('MAIL_FROM');
    if (!filter_var($sender, FILTER_VALIDATE_EMAIL) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
        error_log('Địa chỉ gửi hoặc nhận email không hợp lệ.');
        return false;
    }

    $host = app_config('MAIL_SMTP_HOST');
    $username = app_config('MAIL_SMTP_USERNAME');
    $password = app_config('MAIL_SMTP_PASSWORD');
    $encryption = app_config('MAIL_SMTP_ENCRYPTION', $username === '' ? '' : 'tls');
    $port = filter_var(app_config('MAIL_SMTP_PORT') ?: match ($encryption) {
        'ssl' => 465,
        'tls' => 587,
        default => 25,
    }, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if ($host === '' || $port === false || !in_array($encryption, ['', 'tls', 'ssl'], true)
        || ($username !== '' && ($password === '' || $encryption === ''))) {
        error_log('Cấu hình SMTP không hợp lệ hoặc chưa đầy đủ.');
        return false;
    }

    require_once __DIR__ . '/../../vendor/autoload.php';
    $mailer = new PHPMailer();
    $mailer->isSMTP();
    $mailer->Host = $host;
    $mailer->Port = $port;
    $mailer->Timeout = 15;
    $mailer->SMTPAuth = $username !== '';
    $mailer->Username = $username;
    $mailer->Password = $password;
    $mailer->SMTPSecure = $encryption;
    $mailer->CharSet = PHPMailer::CHARSET_UTF8;
    $mailer->Encoding = PHPMailer::ENCODING_BASE64;
    $mailer->setFrom($sender);
    $mailer->addAddress($recipient);
    $mailer->Subject = $subject;
    $mailer->Body = $body;

    if (!$mailer->send()) {
        error_log('SMTP: ' . $mailer->ErrorInfo);
        return false;
    }
    return true;
}
