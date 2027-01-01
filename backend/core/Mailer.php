<?php
/**
 * Sends the site's emails, all plain text. Two transports:
 *
 *   file      (default) writes each message to backend/storage/mail/ as an
 *             .eml text file. Nothing is sent, which is what you want on a
 *             laptop: `ls -t backend/storage/mail | head -1`.
 *   sendmail  hands the message to a sendmail program, on XAMPP
 *             C:/xampp/sendmail/sendmail.exe, which passes it to a real SMTP
 *             server. Set it up in backend/config/mail_config.php (git-ignored;
 *             copy mail_config.example.php).
 *
 * With sendmail switched on, a message that cannot be sent is written to a file
 * instead, and so is one to an address that cannot exist (the demo accounts at
 * equipify.test).
 *
 * The mail folder is not reachable over HTTP (backend/.htaccess), because the
 * files hold live reset links and signing codes.
 */

declare(strict_types=1);

final class Mailer
{
    private const DIR = __DIR__ . '/../storage/mail/';

    private const CONFIG = __DIR__ . '/../config/mail_config.php';

    /** Keeps the folder from filling up over a long dev session. */
    private const KEEP_FILES = 200;

    /** @var array<int,array{to:string,subject:string,body:string,wanted:?callable}> */
    private static array $queue = [];

    /**
     * Sends one message once this request has answered, so nobody waits for the
     * mail server and nobody can tell from the time taken whether an account
     * exists (see PasswordResetController). Problems are only logged: by then
     * there is no one left to tell.
     *
     * @param callable|null $stillWanted fn(): bool, asked just before sending
     */
    public static function send(string $to, string $subject, string $body, ?callable $stillWanted = null): void
    {
        if (self::$queue === []) {
            register_shutdown_function([self::class, 'flush']);
        }
        self::$queue[] = ['to' => $to, 'subject' => $subject, 'body' => $body, 'wanted' => $stillWanted];
    }

    /** Runs by itself at the end of the request. */
    public static function flush(): void
    {
        // Let the browser have its answer and the user's next request go ahead.
        ignore_user_abort(true);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
        set_time_limit(120);

        $queue       = self::$queue;
        self::$queue = [];
        foreach ($queue as $mail) {
            try {
                if ($mail['wanted'] === null || $mail['wanted']()) {
                    self::deliver($mail['to'], $mail['subject'], $mail['body']);
                }
            } catch (Throwable $e) {
                error_log('Mailer: ' . $e);
            }
        }
    }

    private static function deliver(string $to, string $subject, string $body): void
    {
        // A line break here would let a name in a subject add headers of its own.
        $to      = self::oneLine($to);
        $subject = self::oneLine($subject);
        $config  = is_file(self::CONFIG) ? (array) require self::CONFIG : [];

        if (($config['transport'] ?? 'file') === 'sendmail' && !self::isMadeUp($to)) {
            if (self::sendmail($config, $to, $subject, $body)) {
                return;
            }
            error_log('Mailer: could not send "' . $subject . '", writing it to a file instead.');
        }
        self::writeFile($to, $subject, $body);
    }

    /** @param array<string,mixed> $config see mail_config.example.php */
    private static function sendmail(array $config, string $to, string $subject, string $body): bool
    {
        $message = implode("\n", [
            'From: Equipify <' . self::oneLine((string) $config['from']) . '>',
            'To: ' . $to,
            'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8', 'Q', "\n"),
            'Date: ' . date('r'),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: quoted-printable',
            '',
            str_replace("\r\n", "\n", quoted_printable_encode(str_replace("\n", "\r\n", $body))),
        ]);

        // An array runs the program directly, with no shell in between; -t reads
        // the address from the message itself.
        $process = @proc_open(
            [(string) $config['sendmail_path'], '-t'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            error_log('Mailer: cannot start ' . $config['sendmail_path']);
            return false;
        }
        fwrite($pipes[0], str_replace("\n", PHP_EOL, $message));
        fclose($pipes[0]);
        $output = trim(stream_get_contents($pipes[1]) . ' ' . stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            error_log('Mailer: sendmail failed with code ' . $exitCode . '. ' . $output);
        }
        return $exitCode === 0;
    }

    private static function writeFile(string $to, string $subject, string $body): void
    {
        $message = "To: {$to}\n"
            . "Subject: {$subject}\n"
            . 'Date: ' . date('r') . "\n"
            . "X-Equipify-Mailer: file (written to disk, not sent)\n"
            . "\n"
            . $body . "\n";

        $path = self::DIR . date('Y-m-d_His') . '_' . self::slug($to) . '.eml';

        if (!is_dir(self::DIR) && !@mkdir(self::DIR, 0770, true) && !is_dir(self::DIR)) {
            error_log('Mailer: cannot create ' . self::DIR);
            return;
        }
        // Unique suffix if two messages land in the same second.
        if (file_exists($path)) {
            $path = substr($path, 0, -4) . '_' . bin2hex(random_bytes(4)) . '.eml';
        }
        if (@file_put_contents($path, $message, LOCK_EX) === false) {
            error_log('Mailer: cannot write ' . $path);
            return;
        }
        @chmod($path, 0640);

        error_log(sprintf('Mailer (file): "%s" to %s -> %s', $subject, $to, basename($path)));
        self::prune();
    }

    /** The endings reserved for testing never have a mailbox, so sending there only bounces. */
    private static function isMadeUp(string $email): bool
    {
        return preg_match('/\.(test|example|invalid|localhost)\z/i', $email) === 1;
    }

    private static function oneLine(string $value): string
    {
        return trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value));
    }

    /** A filename-safe stub of the address, so the folder is skimmable. */
    private static function slug(string $email): string
    {
        $slug = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $email) ?? '');
        return trim(substr($slug, 0, 40), '-') ?: 'message';
    }

    /** Drops the oldest files once there are more than KEEP_FILES. */
    private static function prune(): void
    {
        $files = glob(self::DIR . '*.eml') ?: [];
        if (count($files) <= self::KEEP_FILES) {
            return;
        }
        sort($files); // names start with the timestamp, so this is oldest first
        foreach (array_slice($files, 0, count($files) - self::KEEP_FILES) as $old) {
            @unlink($old);
        }
    }
}
