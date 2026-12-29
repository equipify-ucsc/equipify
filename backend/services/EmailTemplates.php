<?php
/**
 * The wording around every email, as plain text: names and titles are typed by
 * users, and plain text has nothing to escape.
 *
 * Most emails repeat a notification ("Request accepted", "Payment due",
 * "Request expired"), so they share one template and the module that calls
 * notify() writes the message once.
 */

declare(strict_types=1);

final class EmailTemplates
{
    /** @param string|null $url the page to open, when there is one */
    public static function notification(string $name, string $body, ?string $url): string
    {
        return "Hello {$name},\n"
            . "\n"
            . $body . "\n"
            . ($url === null ? '' : "\nOpen it in Equipify:\n{$url}\n")
            . self::signOff();
    }

    /** The one-time code that signs a rental agreement. */
    public static function signingCode(string $rentalRef, string $code, int $minutes): string
    {
        return "Use this code to sign the rental agreement for {$rentalRef}:\n"
            . "\n"
            . "    {$code}\n"
            . "\n"
            . "It works for {$minutes} minutes. Entering it signs the agreement in your name,\n"
            . "so do not share it with anyone. Equipify will never ask you for it.\n"
            . "\n"
            . "If this was not you, do not use the code, and change your Equipify password.\n"
            . self::signOff();
    }

    private static function signOff(): string
    {
        return "\n-- Equipify\n";
    }
}
