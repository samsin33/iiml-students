<?php

namespace App\Support;

/**
 * Normalises untrusted text that originates from uploaded spreadsheet cells.
 *
 * Removes control and invisible formatting characters (including bidirectional overrides),
 * collapses whitespace and trims. Output escaping still happens at render time.
 */
final class UntrustedText
{
    private const INVISIBLE_CHARACTERS = '/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200F}\x{2028}-\x{202E}\x{2060}-\x{2064}\x{FEFF}]/u';

    public static function clean(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $cleaned = preg_replace(self::INVISIBLE_CHARACTERS, '', $value) ?? '';
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? '';

        return trim($cleaned);
    }

    /**
     * Like clean(), but keeps line breaks (for paragraphs of AI-generated text) and caps the length.
     */
    public static function cleanMultiline(?string $value, int $maximumLength = 3000): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $cleaned = str_replace(["\r\n", "\r"], "\n", $value);
        $cleaned = preg_replace(self::INVISIBLE_CHARACTERS, '', $cleaned) ?? '';
        $cleaned = preg_replace('/[^\S\n]+/u', ' ', $cleaned) ?? '';
        $cleaned = preg_replace('/\n{3,}/', "\n\n", $cleaned) ?? '';

        return mb_substr(trim($cleaned), 0, $maximumLength);
    }

    /**
     * Case-insensitive identity key used for matching names and identifiers.
     */
    public static function key(?string $value): string
    {
        return mb_strtolower(self::clean($value));
    }

    /**
     * Cleaned and length-capped text that is safe to embed in an AI prompt's data block.
     */
    public static function forPrompt(?string $value, int $maximumLength = 120): string
    {
        return mb_substr(self::clean($value), 0, $maximumLength);
    }
}
