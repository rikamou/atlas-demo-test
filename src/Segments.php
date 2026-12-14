<?php

declare(strict_types=1);

namespace AtlasDemo;

/**
 * SMS segmentation: GSM-7 text fits 160 characters in one SMS (153 per part
 * when split); anything else is sent as UCS-2 (70, or 67 per part).
 * GSM-7 extended characters count as two and are never split across parts.
 */
final class Segments
{
    private const GSM7 = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    private const GSM7_EXTENDED = "^{}\\[~]|€";

    /** Matches any character that is neither GSM-7 basic nor extended. */
    private const NOT_GSM7 = "/[^@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,\\-.\\/0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà\\^{}\\\\\\[~\\]|€]/u";
    /** Matches a GSM-7 extended character (counts as two). */
    private const EXTENDED = "/[\\^{}\\\\\\[~\\]|€]/u";
    private const EXTENDED_SET = ['^' => true, '{' => true, '}' => true, '\\' => true, '[' => true, '~' => true, ']' => true, '|' => true, '€' => true];

    public static function encoding(string $text): string
    {
        foreach (mb_str_split($text) as $ch) {
            if (!str_contains(self::GSM7, $ch) && !str_contains(self::GSM7_EXTENDED, $ch)) {
                return 'UCS-2';
            }
        }
        return 'GSM-7';
    }

    /** Number of SMS parts the text needs. */
    public static function count(string $text): int
    {
        if ($text === '') {
            return 1;
        }
        $chars = mb_strlen($text);
        if (preg_match(self::NOT_GSM7, $text) !== 0) {
            return $chars <= 70 ? 1 : (int) ceil($chars / 67);
        }
        $extended = (int) preg_match_all(self::EXTENDED, $text);
        $len = $chars + $extended;
        if ($len <= 160) {
            return 1;
        }
        if ($extended === 0) {
            return (int) ceil($len / 153);
        }
        // Pack GSM-7 units into 153-unit parts (an extended character never
        // straddles two parts).
        $parts = 1;
        $cur = 0;
        foreach (mb_str_split($text) as $ch) {
            $u = isset(self::EXTENDED_SET[$ch]) ? 2 : 1;
            if ($cur + $u > 153) {
                $parts++;
                $cur = 0;
            }
            $cur += $u;
        }
        return $parts;
    }

    /**
     * The text of each SMS part. Joining the parts gives back the original text.
     *
     * @return list<string>
     */
    public static function split(string $text): array
    {
        if ($text === '') {
            return [''];
        }
        // Any character outside the GSM-7 alphabet makes the message UCS-2.
        if (preg_match(self::NOT_GSM7, $text) !== 0) {
            return mb_strlen($text) <= 70 ? [$text] : mb_str_split($text, 67);
        }
        $len = mb_strlen($text) + (int) preg_match_all(self::EXTENDED, $text);
        if ($len <= 160) {
            return [$text];
        }
        $parts = [];
        $current = '';
        $cur = 0;
        foreach (mb_str_split($text) as $ch) {
            $u = isset(self::EXTENDED_SET[$ch]) ? 2 : 1;
            if ($cur + $u > 153) {
                // An extended character that does not fit moves whole to the next part.
                $parts[] = $current;
                $current = '';
                $cur = 0;
            }
            $current .= $ch;
            $cur += $u;
        }
        $parts[] = $current;
        return $parts;
    }
}
