<?php

namespace EasyTransac\Commerce\Support;

/**
 * Conversions to the formats expected by the API: ISO 3166 alpha-3 countries, 3-letter payer languages.
 */
final class Locale
{
    private const LANGUAGES = [
        'fr' => 'FRE', 'en' => 'ENG', 'de' => 'DEU', 'it' => 'ITA',
        'es' => 'SPA', 'nl' => 'NLD', 'pt' => 'POR', 'pl' => 'POL',
    ];

    private const COUNTRIES = [
        'AD' => 'AND', 'AE' => 'ARE', 'AR' => 'ARG', 'AT' => 'AUT', 'AU' => 'AUS', 'BE' => 'BEL', 'BG' => 'BGR',
        'BR' => 'BRA', 'CA' => 'CAN', 'CH' => 'CHE', 'CI' => 'CIV', 'CM' => 'CMR', 'CN' => 'CHN', 'CY' => 'CYP',
        'CZ' => 'CZE', 'DE' => 'DEU', 'DK' => 'DNK', 'DZ' => 'DZA', 'EE' => 'EST', 'EG' => 'EGY', 'ES' => 'ESP',
        'FI' => 'FIN', 'FR' => 'FRA', 'GB' => 'GBR', 'GF' => 'GUF', 'GP' => 'GLP', 'GR' => 'GRC', 'HK' => 'HKG',
        'HR' => 'HRV', 'HU' => 'HUN', 'IE' => 'IRL', 'IL' => 'ISR', 'IN' => 'IND', 'IS' => 'ISL', 'IT' => 'ITA',
        'JP' => 'JPN', 'KR' => 'KOR', 'LI' => 'LIE', 'LT' => 'LTU', 'LU' => 'LUX', 'LV' => 'LVA', 'MA' => 'MAR',
        'MC' => 'MCO', 'MG' => 'MDG', 'MQ' => 'MTQ', 'MT' => 'MLT', 'MU' => 'MUS', 'MX' => 'MEX', 'NC' => 'NCL',
        'NL' => 'NLD', 'NO' => 'NOR', 'NZ' => 'NZL', 'PF' => 'PYF', 'PL' => 'POL', 'PM' => 'SPM', 'PT' => 'PRT',
        'RE' => 'REU', 'RO' => 'ROU', 'RS' => 'SRB', 'SA' => 'SAU', 'SE' => 'SWE', 'SG' => 'SGP', 'SI' => 'SVN',
        'SK' => 'SVK', 'SN' => 'SEN', 'TN' => 'TUN', 'TR' => 'TUR', 'UA' => 'UKR', 'US' => 'USA', 'WF' => 'WLF',
        'YT' => 'MYT', 'ZA' => 'ZAF',
    ];

    private const CALLING_CODES = [
        'AD' => '376', 'AE' => '971', 'AR' => '54', 'AT' => '43', 'AU' => '61', 'BE' => '32', 'BG' => '359',
        'BR' => '55', 'CA' => '1', 'CH' => '41', 'CI' => '225', 'CM' => '237', 'CN' => '86', 'CY' => '357',
        'CZ' => '420', 'DE' => '49', 'DK' => '45', 'DZ' => '213', 'EE' => '372', 'EG' => '20', 'ES' => '34',
        'FI' => '358', 'FR' => '33', 'GB' => '44', 'GF' => '594', 'GP' => '590', 'GR' => '30', 'HK' => '852',
        'HR' => '385', 'HU' => '36', 'IE' => '353', 'IL' => '972', 'IN' => '91', 'IS' => '354', 'IT' => '39',
        'JP' => '81', 'KR' => '82', 'LI' => '423', 'LT' => '370', 'LU' => '352', 'LV' => '371', 'MA' => '212',
        'MC' => '377', 'MG' => '261', 'MQ' => '596', 'MT' => '356', 'MU' => '230', 'MX' => '52', 'NC' => '687',
        'NL' => '31', 'NO' => '47', 'NZ' => '64', 'PF' => '689', 'PL' => '48', 'PM' => '508', 'PT' => '351',
        'RE' => '262', 'RO' => '40', 'RS' => '381', 'SA' => '966', 'SE' => '46', 'SG' => '65', 'SI' => '386',
        'SK' => '421', 'SN' => '221', 'TN' => '216', 'TR' => '90', 'UA' => '380', 'US' => '1', 'WF' => '681',
        'YT' => '262', 'ZA' => '27',
    ];

    /**
     * @param string $locale "fr_FR", "fr-FR", "fr" or an ISO 639-1 code
     */
    public static function language(?string $locale, string $default = 'FRE'): string
    {
        $code = strtolower(substr((string) $locale, 0, 2));

        return self::LANGUAGES[$code] ?? $default;
    }

    /**
     * @return string|null ISO 3166 alpha-3, null when unknown (the field is then not sent)
     */
    public static function country(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));
        if (strlen($code) === 3 && in_array($code, self::COUNTRIES, true)) {
            return $code;
        }

        return self::COUNTRIES[$code] ?? null;
    }

    /**
     * Splits a phone number into the "Phone" and "CallingCode" fields: a national number gets the calling code of
     * the country, an international one of the same country loses its prefix, any other is sent as is.
     *
     * @return array{0: string|null, 1: string|null} [Phone, CallingCode]
     */
    public static function phone(?string $phone, ?string $country): array
    {
        $raw = trim((string) $phone);
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '') {
            return [null, null];
        }
        $iso3 = self::country($country);
        $code = $iso3 !== null ? (self::CALLING_CODES[(string) array_search($iso3, self::COUNTRIES, true)] ?? null) : null;
        $international = $raw[0] === '+' || strpos($digits, '00') === 0;
        if (!$international) {
            return [$digits, $code];
        }
        $digits = $raw[0] === '+' ? $digits : substr($digits, 2);
        if ($code !== null && strpos($digits, $code) === 0 && strlen($digits) > strlen($code) + 5) {
            return [substr($digits, strlen($code)), $code];
        }

        return [$digits, null];
    }
}
