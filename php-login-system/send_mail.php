<?php
require_once "mail_config.php";

// Helper function to read a full SMTP server response
function smtp_read($socket) {
    $response = "";
    while ($line = fgets($socket, 515)) {
        $response .= $line;
        // The last line of an SMTP response has a space as the 4th character
        if (isset($line[3]) && $line[3] === " ") {
            break;
        }
    }
    return $response;
}

// Helper function to send an SMTP command and check the expected status code
function smtp_command($socket, $command, $expected_code) {
    fwrite($socket, $command . "\r\n");
    $response = smtp_read($socket);
    return (substr($response, 0, 3) === (string)$expected_code);
}

// Send a 6-digit OTP email using Gmail SMTP (port 587 with STARTTLS)
function send_otp_email($to_email, $to_name, $otp_code) {
    // Check if the user still needs to add their Google App Password
    if (MAIL_SMTP_PASSWORD === 'YOUR_16_CHAR_APP_PASSWORD' || empty(trim(MAIL_SMTP_PASSWORD))) {
        return [
            "success" => false,
            "error" => "Email is not configured yet. Please paste your 16-character Google App Password in mail_config.php."
        ];
    }

    // Remove spaces from the 16-character Google App Password if any were pasted
    $app_password = str_replace(" ", "", trim(MAIL_SMTP_PASSWORD));

    // Open connection to Gmail SMTP server
    $socket = @stream_socket_client(
        "tcp://" . MAIL_SMTP_HOST . ":" . MAIL_SMTP_PORT,
        $errno,
        $errstr,
        15
    );

    if (!$socket) {
        return ["success" => false, "error" => "Could not connect to Gmail SMTP: " . $errstr];
    }

    stream_set_timeout($socket, 15);
    $greeting = smtp_read($socket);
    if (substr($greeting, 0, 3) !== "220") {
        fclose($socket);
        return ["success" => false, "error" => "Gmail SMTP server did not respond properly."];
    }

    // Say hello and upgrade the connection to TLS encryption
    if (!smtp_command($socket, "EHLO localhost", 250) || !smtp_command($socket, "STARTTLS", 220)) {
        fclose($socket);
        return ["success" => false, "error" => "Could not start secure TLS connection with Gmail."];
    }

    if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        fclose($socket);
        return ["success" => false, "error" => "TLS encryption failed. Make sure OpenSSL is enabled in PHP."];
    }

    // Re-send EHLO after TLS and log in with Gmail username + App Password
    if (
        !smtp_command($socket, "EHLO localhost", 250) ||
        !smtp_command($socket, "AUTH LOGIN", 334) ||
        !smtp_command($socket, base64_encode(MAIL_SMTP_USERNAME), 334) ||
        !smtp_command($socket, base64_encode($app_password), 235)
    ) {
        fclose($socket);
        return ["success" => false, "error" => "Gmail login failed. Double-check your Gmail and 16-character App Password in mail_config.php."];
    }

    // Set sender, recipient, and start email body
    if (
        !smtp_command($socket, "MAIL FROM:<" . MAIL_FROM_EMAIL . ">", 250) ||
        !smtp_command($socket, "RCPT TO:<" . $to_email . ">", 250) ||
        !smtp_command($socket, "DATA", 354)
    ) {
        fclose($socket);
        return ["success" => false, "error" => "Gmail rejected the sender or recipient email address."];
    }

    $subject = "Your INFINITY Password Reset OTP Code";
    $safe_name = htmlspecialchars($to_name, ENT_QUOTES, 'UTF-8');

    $body = "<!DOCTYPE html><html><body style='font-family: Arial, sans-serif; background: #f4f6f8; padding: 24px;'>"
        . "<div style='max-width: 480px; margin: 0 auto; background: #ffffff; padding: 28px; border-radius: 12px; border: 1px solid #e2e8f0;'>"
        . "<h2 style='color: #0d6efd; margin-top: 0;'>INFINITY Password Reset</h2>"
        . "<p>Hi <strong>{$safe_name}</strong>,</p>"
        . "<p>Use the 6-digit OTP code below to reset your password. This code expires in <strong>10 minutes</strong>.</p>"
        . "<div style='text-align: center; margin: 24px 0;'>"
        . "<span style='display: inline-block; padding: 14px 28px; font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #0d6efd; background: #e7f1ff; border-radius: 10px;'>{$otp_code}</span>"
        . "</div>"
        . "<p style='color: #666666; font-size: 13px;'>If you did not request a password reset, you can safely ignore this email.</p>"
        . "</div></body></html>";

    $headers = "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM_EMAIL . ">\r\n"
        . "To: <" . $to_email . ">\r\n"
        . "Subject: " . $subject . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "\r\n";

    // Send the email message and end with a single dot on a new line
    fwrite($socket, $headers . $body . "\r\n.\r\n");
    $send_response = smtp_read($socket);

    smtp_command($socket, "QUIT", 221);
    fclose($socket);

    if (substr($send_response, 0, 3) !== "250") {
        return ["success" => false, "error" => "Failed to send the OTP email."];
    }

    return ["success" => true, "error" => ""];
}
?>
