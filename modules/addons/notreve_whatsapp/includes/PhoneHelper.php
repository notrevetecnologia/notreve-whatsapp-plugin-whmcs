<?php

namespace NotreveWhatsapp;

class PhoneHelper
{
    // Minimum digits expected after stripping formatting (with country code)
    private const MIN_LENGTH = 10;
    private const MAX_LENGTH = 15;

    /**
     * Normalize a phone number to international format (e.g. 5527999999999).
     * Returns null if the number is invalid.
     */
    public static function normalize(string $phone, string $defaultCountryCode = '55'): ?string
    {
        // Remove everything except digits
        $digits = preg_replace('/\D/', '', $phone);

        if (empty($digits)) {
            return null;
        }

        // If it does not start with the country code, prepend it
        $defaultCode = preg_replace('/\D/', '', $defaultCountryCode);

        if (substr($digits, 0, strlen($defaultCode)) !== $defaultCode) {
            $digits = $defaultCode . $digits;
        }

        if (!self::isValidLength($digits)) {
            return null;
        }

        return $digits;
    }

    public static function isValid(string $phone, string $defaultCountryCode = '55'): bool
    {
        return self::normalize($phone, $defaultCountryCode) !== null;
    }

    private static function isValidLength(string $digits): bool
    {
        $len = strlen($digits);
        return $len >= self::MIN_LENGTH && $len <= self::MAX_LENGTH;
    }



    /**
     * Generate candidate numbers for WhatsApp validation.
     * For Brazilian numbers, tries the original, without the 9 after DDD, and with the 9 after DDD.
     *
     * @return string[]
     */
    public static function candidates(string $phone, string $defaultCountryCode = '55', bool $brazilNinthDigitFallback = true): array
    {
        $normalized = self::normalize($phone, $defaultCountryCode);
        if (!$normalized) {
            return [];
        }

        $candidates = [$normalized];

        if ($brazilNinthDigitFallback && substr($normalized, 0, 2) === '55') {
            // 55 + DDD + 9 + 8 digits = 13 digits. Remove the 9 after DDD.
            if (strlen($normalized) === 13 && substr($normalized, 4, 1) === '9') {
                $candidates[] = substr($normalized, 0, 4) . substr($normalized, 5);
            }

            // 55 + DDD + 8 digits = 12 digits. Add the 9 after DDD.
            if (strlen($normalized) === 12) {
                $candidates[] = substr($normalized, 0, 4) . '9' . substr($normalized, 4);
            }
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    public static function brazilNinthDigitRule(string $original, string $resolved): string
    {
        if ($original === $resolved) {
            return 'original';
        }
        if (substr($original, 0, 2) === '55' && substr($resolved, 0, 2) === '55') {
            if (strlen($original) === 13 && strlen($resolved) === 12) {
                return 'br_without_ninth_digit';
            }
            if (strlen($original) === 12 && strlen($resolved) === 13) {
                return 'br_with_ninth_digit';
            }
        }
        return 'alternate_candidate';
    }

    /**
     * Format a phone number for admin/debug display.
     *
     * Important: this module is used operationally to diagnose delivery problems.
     * For that reason we intentionally show the full normalized number instead of
     * masking with ****. Admin access is already protected by WHMCS permissions.
     */
    public static function mask(string $phone): string
    {
        return preg_replace('/\D/', '', $phone);
    }
}
