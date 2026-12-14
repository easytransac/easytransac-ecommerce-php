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
}
