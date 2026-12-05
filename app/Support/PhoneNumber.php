<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber as ParsedPhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * E.164 helpers backed by libphonenumber.
 *
 * The database stores users.phone_number as E.164 and users.phone_country as
 * the ISO2 region so a shared calling code (for example +1) keeps its country.
 */
class PhoneNumber
{
    public const DEFAULT_REGION = 'VN';

    public static function parse(?string $value, ?string $region = self::DEFAULT_REGION): ?ParsedPhoneNumber
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            $util = PhoneNumberUtil::getInstance();
            $targetRegion = str_starts_with(trim($value), '+') ? 'ZZ' : ($region ?: self::DEFAULT_REGION);

            return $util->parse(trim($value), $targetRegion);
        } catch (NumberParseException) {
            return null;
        }
    }

    public static function normalize(?string $value, ?string $region = self::DEFAULT_REGION): ?string
    {
        $number = self::parse($value, $region);

        if (! $number) {
            return null;
        }

        $util = PhoneNumberUtil::getInstance();

        return $util->isValidNumber($number) ? $util->format($number, PhoneNumberFormat::E164) : null;
    }

    public static function isValid(?string $value, ?string $region = self::DEFAULT_REGION): bool
    {
        return self::normalize($value, $region) !== null;
    }

    public static function combine(?string $country, ?string $local): ?string
    {
        if ($local === null || trim($local) === '') {
            return null;
        }

        if (str_starts_with(trim($local), '+')) {
            return self::normalize($local);
        }

        return self::normalize($local, $country ?: self::DEFAULT_REGION);
    }

    /**
     * @return array{country: string, local: string}
     */
    public static function split(?string $e164, ?string $fallbackRegion = self::DEFAULT_REGION): array
    {
        $number = self::parse($e164, null);

        if (! $number) {
            return ['country' => $fallbackRegion ?: self::DEFAULT_REGION, 'local' => (string) $e164];
        }

        $util = PhoneNumberUtil::getInstance();
        $region = $util->getRegionCodeForNumber($number);
        $national = $util->format($number, PhoneNumberFormat::NATIONAL);

        return [
            'country' => $region ?: ($fallbackRegion ?: self::DEFAULT_REGION),
            'local' => preg_replace('/[^0-9]/', '', $national) ?? '',
        ];
    }

    public static function formatDisplay(?string $e164): string
    {
        $number = self::parse($e164, null);

        if (! $number) {
            return (string) $e164;
        }

        return PhoneNumberUtil::getInstance()->format($number, PhoneNumberFormat::INTERNATIONAL);
    }
}
