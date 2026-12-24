<?php
/**
 * Where this copy of Equipify is served from, for the few links that leave the
 * site (emails, and later the PayHere return pages).
 *
 * Never build such a link from the request: HTTP_HOST is whatever the caller
 * typed, so a forged one would put an attacker's address in a real email.
 *
 * The value below is right for XAMPP with the project in htdocs/equipify. If
 * yours is served from somewhere else, set EQUIPIFY_APP_URL in the environment
 * of the web server instead of editing this file, e.g.
 *
 *     EQUIPIFY_APP_URL=http://localhost:8000 php -S localhost:8000 -t . dev-router.php
 */

declare(strict_types=1);

const APP_URL = 'http://localhost/equipify';

/** The address of the folder that holds frontend/ and backend/, without a trailing slash. */
function appUrl(): string
{
    return rtrim(getenv('EQUIPIFY_APP_URL') ?: APP_URL, '/');
}
