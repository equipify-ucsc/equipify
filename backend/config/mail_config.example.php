<?php
/**
 * Turns on real email. Without this file every message is written to
 * backend/storage/mail/ instead of being sent.
 *
 * 1. Copy this file to mail_config.php in the same folder (it is git-ignored).
 * 2. Put the address you send from below.
 * 3. Give the mail account to XAMPP in C:/xampp/sendmail/sendmail.ini, for
 *    Gmail with an app password (myaccount.google.com/apppasswords):
 *
 *        smtp_server=smtp.gmail.com
 *        smtp_port=587
 *        smtp_ssl=tls
 *        auth_username=you@gmail.com
 *        auth_password=the app password
 *
 * The password belongs in that file only. Never put it in this project.
 */

declare(strict_types=1);

return [
    'transport'     => 'sendmail',                      // or 'file'
    'from'          => 'you@gmail.com',
    'sendmail_path' => 'C:/xampp/sendmail/sendmail.exe', // Linux/macOS: /usr/sbin/sendmail
];
