<?php
// Po\u0161iljanje e-po\u0161te (potrditev prijave, alert obvestila) preko PHPMailer + skupnega Gmail SMTP
// strojnega ra\u010duna, po istem vzorcu kot /var/www/html/sendmail.php.

use PHPMailer\PHPMailer\PHPMailer;

function airsensor_mail_config(): ?array {
    $path = __DIR__ . '/mail_config.php';
    if (!file_exists($path)) {
        return null;
    }
    return require $path;
}

function airsensor_send_mail(string $to, string $subject, string $body): bool {
    $cfg = airsensor_mail_config();
    if ($cfg === null) {
        error_log('airsensor mailer: lib/mail_config.php manjka, po\u0161ta ni poslana');
        return false;
    }

    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!file_exists($autoload)) {
        error_log('airsensor mailer: vendor/autoload.php ni najden');
        return false;
    }
    require_once $autoload;

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = 'UTF-8';
        $mail->isSMTP();
        $mail->Host       = $cfg['smtp_host'];
        $mail->Port       = $cfg['smtp_port'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['smtp_user'];
        $mail->Password   = $cfg['smtp_password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($to);
        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();
        return true;
    } catch (\Throwable $e) {
        error_log('airsensor mailer: napaka pri po\u0161iljanju - ' . $e->getMessage());
        return false;
    }
}
