<?php

namespace NotreveWhatsapp;

class SecurityHelper
{
    /**
     * Mask an API token for display. Shows first 4 and last 4 characters only.
     */
    public static function maskToken(string $token): string
    {
        $len = strlen($token);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($token, 0, 4) . str_repeat('*', $len - 8) . substr($token, -4);
    }

    /**
     * Escape a string for safe HTML output.
     */
    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Sanitize a string for use in plain text contexts.
     */
    public static function sanitize(string $value): string
    {
        return strip_tags(trim($value));
    }

    /**
     * Validate a URL (must be http or https).
     */
    public static function isValidUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true);
    }

    /**
     * Strip the token from any string (for safe logging of response bodies).
     */
    public static function stripToken(string $content, string $token): string
    {
        if (empty($token)) {
            return $content;
        }
        return str_replace($token, '[REDACTED]', $content);
    }

    /**
     * Verify WHMCS admin token / access check.
     * Returns true if the current request is from a valid WHMCS admin session.
     */
    public static function isAdminRequest(): bool
    {
        return defined('ADMINAREA') && ADMINAREA === true;
    }

    /**
     * Cast and sanitize an integer from input.
     */
    public static function intVal($value, int $default = 0): int
    {
        return filter_var($value, FILTER_VALIDATE_INT) !== false
            ? (int) $value
            : $default;
    }
}
