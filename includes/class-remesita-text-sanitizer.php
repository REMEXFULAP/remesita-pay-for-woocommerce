<?php

defined('ABSPATH') || exit;

/**
 * Normalizes order concepts into safe alphanumeric/space labels expected by Remesita Payment Links.
 */
class Remesita_Text_Sanitizer
{
    public static function cleanConcept(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $ascii = function_exists('remove_accents') ? remove_accents($text) : $text;
        $ascii = preg_replace('/[^A-Za-z0-9 ]+/', ' ', (string) $ascii);
        $ascii = preg_replace('/\s+/', ' ', trim((string) $ascii));

        return (string) $ascii;
    }

    /**
     * Filters out deprecated or unsupported payment methods from stored settings using an allowlist.
     *
     * @param mixed $methods
     * @return array<int, string>
     */
    public static function filterSupportedMethods($methods): array
    {
        if (!is_array($methods)) {
            return array();
        }

        $allowed = array(
            'REMWALLET',
            'ZELLE',
            'SPEI',
            'BIZUM',
            'IBAN',
            'SEIS',
            'USDT',
            'BITCOIN',
            'PAYPAL',
        );

        $filtered = array();
        foreach ($methods as $method) {
            $normalized = strtoupper(trim((string) $method));
            if ($normalized === '' || !in_array($normalized, $allowed, true)) {
                continue;
            }
            if (!in_array($normalized, $filtered, true)) {
                $filtered[] = $normalized;
            }
        }

        return $filtered;
    }
}
