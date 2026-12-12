<?php

namespace App\Utils;

/**
 * Release C6: one way to write a phone number, so the same number typed differently
 * ("010 1234 5678", "+20 10 1234 5678", "00201012345678") is recognised as the same number.
 *
 *  - Egyptian mobile numbers become 11 digits starting with 01: 01012345678.
 *  - Other numbers (a tourist, an expat) become "+" and the digits: +447700900123.
 */
class Phone
{
    /** The written form used for comparing and storing, or null if it is not a usable number. */
    public static function normalize(?string $phone): ?string
    {
        $raw = trim((string) $phone);
        if ($raw === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $raw = '+' . $digits;
        }

        // Egypt: 20 + 10 digits, or 0 + 10 digits, or the 10 digits alone (mobile: 10, 11, 12, 15).
        $national = null;
        if (strlen($digits) === 12 && str_starts_with($digits, '20')) {
            $national = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $national = substr($digits, 1);
        } elseif (strlen($digits) === 10 && !str_starts_with($raw, '+')) {
            $national = $digits;
        }
        if ($national !== null && preg_match('/^1[0125]\d{8}$/', $national)) {
            return '0' . $national;
        }

        // Any other country: it must have been written with + (or 00) and have 8 to 15 digits.
        if (str_starts_with($raw, '+') && strlen($digits) >= 8 && strlen($digits) <= 15 && !str_starts_with($digits, '20')) {
            return '+' . $digits;
        }

        return null;
    }

    /** The digits to look for in a search: "010 1234" finds 01012345678 and +201012345678 alike. */
    public static function searchDigits(string $typed): ?string
    {
        $digits = preg_replace('/\D+/', '', $typed);
        if (str_starts_with(ltrim($typed), '+20')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) < 4) {
            return null;
        }
        if (str_starts_with($digits, '0020')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '20') && strlen($digits) >= 11) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return $digits === '' ? null : $digits;
    }
}
