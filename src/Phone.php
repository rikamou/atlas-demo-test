<?php

declare(strict_types=1);

namespace AtlasDemo;

/**
 * Phone numbers in E.164 form (+ and 8 to 15 digits).
 */
final class Phone
{
    /**
     * Normalise a number to E.164, or return null when it is not valid.
     * Spaces, dashes, dots and brackets are removed; a leading 00 becomes +.
     */
    public static function normalize(string $number): ?string
    {
        $n = preg_replace('/[\s\-\.\(\)]/', '', trim($number)) ?? '';
        if (str_starts_with($n, '00')) {
            $n = '+' . substr($n, 2);
        }
        return self::isValid($n) ? $n : null;
    }

    public static function isValid(string $number): bool
    {
        return preg_match('/^\+[1-9]\d{7,14}$/', $number) === 1;
    }
}
