<?php
/**
 * Compatibility adapter for incoming plain-text email callers.
 *
 * The only global Mailer is services/Mailer.php. Keep this include path so the
 * incoming controller can be integrated without a second transport or class.
 * The service owns validation, MIME encoding, private file output and explicit
 * send/fallback controls. A true result means transport acceptance, not delivery.
 */
declare(strict_types=1);

require_once __DIR__ . '/../services/Mailer.php';

final class PlainTextMailer
{
    public static function send(string $to, string $subject, string $body): bool
    {
        // Escaping must not repair invalid input into an accepted message.
        if (trim($body) === '' || !mb_check_encoding($body, 'UTF-8')) return false;
        $text = htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<!doctype html><html><body><p>' . nl2br($text, false) . '</p></body></html>';
        return Mailer::send($to, $subject, $html);
    }
}
