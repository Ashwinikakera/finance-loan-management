<?php

declare(strict_types=1);

function smtp_read($socket): string
{
    $data = '';
    while ($line = fgets($socket, 515)) {
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }

    return $data;
}

function smtp_command($socket, string $command, array $expectedCodes): string
{
    fwrite($socket, $command . "\r\n");
    $response = smtp_read($socket);
    $code = (int) substr($response, 0, 3);

    if (!in_array($code, $expectedCodes, true)) {
        throw new RuntimeException('SMTP error: ' . trim($response));
    }

    return $response;
}

function send_smtp_email(string $toEmail, string $toName, string $subject, string $body): void
{
    $settings = fetch_one('SELECT * FROM email_settings ORDER BY id LIMIT 1');
    if (!$settings || !$settings['smtp_host'] || !$settings['smtp_username'] || !$settings['smtp_password']) {
        throw new RuntimeException('Email settings are not configured.');
    }

    $host = $settings['smtp_host'];
    $port = (int) $settings['smtp_port'];
    $encryption = strtolower((string) $settings['smtp_encryption']);
    $fromEmail = $settings['from_email'] ?: $settings['smtp_username'];
    $fromName = $settings['from_name'] ?: APP_NAME;
    $remote = $encryption === 'ssl' ? 'ssl://' . $host : $host;

    $socket = @fsockopen($remote, $port, $errno, $errstr, 20);
    if (!$socket) {
        throw new RuntimeException('Could not connect to SMTP server: ' . $errstr);
    }

    stream_set_timeout($socket, 20);
    smtp_read($socket);
    smtp_command($socket, 'EHLO localhost', [250]);

    if ($encryption === 'tls') {
        smtp_command($socket, 'STARTTLS', [220]);
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            throw new RuntimeException('Could not start TLS encryption.');
        }
        smtp_command($socket, 'EHLO localhost', [250]);
    }

    smtp_command($socket, 'AUTH LOGIN', [334]);
    smtp_command($socket, base64_encode((string) $settings['smtp_username']), [334]);
    smtp_command($socket, base64_encode((string) $settings['smtp_password']), [235]);
    smtp_command($socket, 'MAIL FROM:<' . $fromEmail . '>', [250]);
    smtp_command($socket, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
    smtp_command($socket, 'DATA', [354]);

    $headers = [
        'From: ' . $fromName . ' <' . $fromEmail . '>',
        'To: ' . ($toName ? $toName . ' <' . $toEmail . '>' : $toEmail),
        'Subject: ' . $subject,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ];
    $message = implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n.", "\n..", $body);
    smtp_command($socket, $message . "\r\n.", [250]);
    smtp_command($socket, 'QUIT', [221]);
    fclose($socket);
}
