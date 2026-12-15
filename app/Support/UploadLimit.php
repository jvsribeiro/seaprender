<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Largest file this server takes. PHP may be configured to accept less than the application does, and the
 * screen has to say the number that really works.
 */
final class UploadLimit
{
    public static function kilobytes(int $accepted): int
    {
        return (int) min($accepted, UploadedFile::getMaxFilesize() / 1024);
    }

    public static function label(int $accepted): string
    {
        return self::size(self::kilobytes($accepted) * 1024);
    }

    /**
     * Size of a file the way people read it, such as "1,5 MB".
     */
    public static function size(int $bytes): string
    {
        return $bytes >= 1024 * 1024
            ? str_replace('.', ',', (string) round($bytes / 1024 / 1024, 1)).' MB'
            : max(1, (int) round($bytes / 1024)).' KB';
    }
}
