<?php
/**
 * Files arrive inside JSON bodies as {"name": "...", "data": "<base64>"} (the API
 * only accepts application/json). The real type is sniffed from the bytes with
 * finfo; the client-supplied name and type are never trusted or stored.
 * Saved files go to storage/uploads (or another folder in FOLDERS, e.g.
 * storage/profile-photos) under a random name, which is not served directly
 * (storage/.htaccess denies access).
 */

declare(strict_types=1);

final class Upload
{
    public const IMAGES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    public const DOCUMENTS = ['application/pdf' => 'pdf'] + self::IMAGES;

    /** The storage/ sub-folders files may be written to, read from or removed from. */
    public const FOLDERS = ['uploads', 'profile-photos'];

    /** Server-only review override; never accept a storage root from a request. */
    public static function root(): string
    {
        $override = getenv('EQUIPIFY_REVIEW_STORAGE');
        if ($override === false || $override === '') return __DIR__ . '/../storage';
        $tmp = realpath(__DIR__ . '/../../tmp');
        $resolved = realpath($override);
        $database = (string)getenv('EQUIPIFY_DB_NAME');
        if (getenv('EQUIPIFY_DB_PORT') !== '13307'
            || !preg_match('/\Aequipify_(?:review|week4)_test_[a-z0-9_]+\z/D', $database)
            || $tmp === false || $resolved === false || !is_dir($resolved)
            || !str_starts_with(strtolower($resolved), strtolower($tmp . DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('Invalid isolated review storage configuration.');
        }
        return $resolved;
    }

    /** True when $path is "<allowed folder>/<name>" with no way to climb out of storage/. */
    public static function isStoredPath(string $path): bool
    {
        return preg_match('#\A(?:uploads|profile-photos)/[a-f0-9]{32}\.(?:pdf|jpg|png|webp)\z#D',$path) === 1;
    }

    /**
     * Decodes and checks an uploaded file.
     *
     * @param mixed                 $file    the raw JSON value
     * @param array<string,string>  $allowed MIME type => extension
     * @return array{bytes:string,ext:string}|string the file, or an error message
     */
    public static function prepare($file, array $allowed, int $maxBytes, string $label)
    {
        $encoded = is_array($file) && is_string($file['data'] ?? null) ? $file['data'] : '';
        // Reject oversized input before decoding (base64 is ~4/3 the raw size).
        if (strlen($encoded) > (int) ceil($maxBytes * 4 / 3) + 4) {
            return $label . ' must be at most ' . intdiv($maxBytes, 1048576) . ' MB.';
        }
        $bytes = $encoded === '' ? false : base64_decode($encoded, true);
        if ($bytes === false || $bytes === '') {
            return 'Upload a valid ' . strtolower($label) . '.';
        }
        if (strlen($bytes) > $maxBytes) {
            return $label . ' must be at most ' . intdiv($maxBytes, 1048576) . ' MB.';
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!is_string($mime) || !isset($allowed[$mime])) {
            return $label . ' must be a ' . strtoupper(implode(', ', array_values($allowed))) . ' file.';
        }
        if (isset(self::IMAGES[$mime])) {
            $image = @getimagesizefromstring($bytes);
            if ($image === false || $image[0] < 1 || $image[1] < 1
                || ($image['mime'] ?? null) !== $mime
                || ($mime === 'image/png' && !str_ends_with($bytes, "\x00\x00\x00\x00IEND\xae\x42\x60\x82"))
                || ($mime === 'image/jpeg' && !str_ends_with($bytes, "\xff\xd9"))
                || ($mime === 'image/webp' && (strlen($bytes) < 12 || unpack('V',substr($bytes,4,4))[1] + 8 !== strlen($bytes)))) {
                return 'Upload a valid ' . strtolower($label) . '.';
            }
        }
        return ['bytes' => $bytes, 'ext' => $allowed[$mime]];
    }

    /**
     * Writes a prepared file into storage/<folder> and returns its path relative
     * to storage/ (e.g. uploads/ab12â€¦.pdf, profile-photos/cd34â€¦.jpg).
     */
    public static function store(array $prepared, string $folder = 'uploads'): string
    {
        if (!in_array($folder, self::FOLDERS, true)) {
            throw new InvalidArgumentException('Unknown storage folder.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $prepared['ext'];
        $dir  = self::root() . '/' . $folder;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Could not create the storage folder.');
        }
        if (file_put_contents($dir . '/' . $name, $prepared['bytes'], LOCK_EX) !== strlen($prepared['bytes'])) {
            self::discard($folder . '/' . $name);
            throw new RuntimeException('Could not save the uploaded file.');
        }
        return $folder . '/' . $name;
    }

    /** Removes a stored file (used to clean up when the database write fails, or on replacement). */
    public static function discard(string $path): void
    {
        $full = self::root() . '/' . $path;
        if (self::isStoredPath($path) && is_file($full)) {
            @unlink($full);
        }
    }
}
