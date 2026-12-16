<?php
/* Shared PDF delivery for property submissions. */
require_once __DIR__ . '/vendor/phpmailer/src/Exception.php';
require_once __DIR__ . '/vendor/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/vendor/phpmailer/src/SMTP.php';

function property_mail_setting($key, $default = '') {
    $value = getenv($key);
    return $value !== false ? $value : ($_ENV[$key] ?? $default);
}

function send_property_pdf($kind, $data, $pdf) {
    global $config;
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $host = trim(property_mail_setting('SMTP_HOST'));
    $user = trim(property_mail_setting('SMTP_USER'));
    $pass = property_mail_setting('SMTP_PASS');
    $portValue = trim(property_mail_setting('SMTP_PORT'));
    $secureValue = strtolower(trim(property_mail_setting('SMTP_SECURE', 'true')));
    $smtpConfigured = $host !== '' || $user !== '' || $pass !== '';
    try {
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 15;
        if ($smtpConfigured) {
            if ($host === '' || $user === '' || $pass === '' ||
                ($portValue !== '' && (!preg_match('/^[0-9]+$/D', $portValue) || (int)$portValue < 1 || (int)$portValue > 65535))) {
                error_log('Property PDF delivery: incomplete SMTP configuration.');
                return false;
            }
            $port = $portValue === '' ? 465 : (int)$portValue;
            $implicitTls = $port === 465 || ($port !== 587 && !in_array($secureValue, ['false', '0', 'no'], true));
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = $port;
            $mail->SMTPAuth = true;
            $mail->Username = $user;
            $mail->Password = $pass;
            $mail->SMTPSecure = $implicitTls
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            error_log('Property PDF delivery: SMTP is not configured.');
            return false;
        }
        $from = filter_var($config['MAIL_FROM'] ?? '', FILTER_VALIDATE_EMAIL)
            ?: (filter_var($user, FILTER_VALIDATE_EMAIL) ?: 'info@earthsar.in');
        $mail->setFrom($from, 'earthsar');
        $mail->addAddress('info@earthsar.in');
        $mail->addReplyTo($data['email']);
        $label = $kind === 'sale' ? 'Sale' : 'Rental';
        $mail->Subject = $label . ' property submission - ' . $data['name'] . ' - ' . $data['reference'];
        $lines = [
            "A property was submitted for " . ($kind === 'sale' ? 'sale' : 'rent') . " through earthsar.in.",
            "", "Owner: " . $data['name'], "Phone: " . $data['phone'], "Email: " . $data['email'],
            "Property: " . $data['propertyType']
        ];
        if ($data['bhk'] !== '') $lines[] = "BHK: " . $data['bhk'];
        if ($data['houseNumber'] !== '') $lines[] = "Unit: " . $data['houseNumber'];
        $lines[] = "Address: " . $data['address'] . ", " . $data['city'] . ", " . $data['state'];
        $lines[] = "Floor: " . $data['floor'];
        $lines[] = "Area: " . $data['area'] . " sq ft";
        if ($kind === 'sale') {
            $lines[] = "Sale amount: INR " . $data['saleAmount'];
            $lines[] = "Bank loan: " . $data['bankLoan'];
            if ($data['bankName'] !== '') $lines[] = "Bank name: " . $data['bankName'];
            if ($data['remarks'] !== '') $lines[] = "Remarks: " . $data['remarks'];
        } else {
            $lines[] = "Monthly rent: INR " . $data['rent'];
            if ($data['description'] !== '') $lines[] = "Description: " . $data['description'];
        }
        $lines[] = "Reference: " . $data['reference'];
        $lines[] = "";
        $lines[] = "The completed property details are attached as a PDF.";
        $mail->Body = implode("\n", $lines);
        $mail->addStringAttachment($pdf, 'earthsar-' . ($kind === 'sale' ? 'sale' : 'rental') .
            '-property-' . $data['reference'] . '.pdf', 'base64', 'application/pdf');
        $accepted = $mail->send();
        if ($accepted) {
            error_log('Property PDF accepted by SMTP (' . $kind . ', ' . $data['reference'] . ').');
        }
        return $accepted;
    } catch (\Throwable $err) {
        // Log only numeric SMTP codes and the generated reference.
        $smtpError = $mail->getSMTPInstance()->getError();
        $code = (int)($smtpError['smtp_code'] ?? 0);
        error_log('Property PDF SMTP failed (' . $kind . ', ' . $data['reference'] . ', code ' . $code . ').');
        return false;
    }
}
