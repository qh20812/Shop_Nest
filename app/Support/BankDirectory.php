<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Static Vietnamese bank directory keyed by BIN.
 */
class BankDirectory
{
    /**
     * @return array<string, array{short_name: string, full_name: string, code: string}>
     */
    public static function all(): array
    {
        return config('banks', []);
    }

    /**
     * @return list<array{value: string, label: string, keywords: string}>
     */
    public static function options(): array
    {
        return collect(self::all())
            ->map(fn (array $bank, string $bin) => [
                'value' => $bin,
                'label' => $bank['short_name'] ?? $bin,
                'keywords' => trim(($bank['code'] ?? '').' '.($bank['full_name'] ?? '')),
            ])
            ->values()
            ->all();
    }

    public static function find(?string $bin): ?array
    {
        if ($bin === null || $bin === '') {
            return null;
        }

        return self::all()[$bin] ?? null;
    }

    public static function name(?string $bin): ?string
    {
        return self::find($bin)['short_name'] ?? null;
    }

    /**
     * Resolve a historical free-text bank name to a BIN.
     */
    public static function binByName(?string $name): ?string
    {
        if ($name === null || trim($name) === '') {
            return null;
        }

        $needle = self::normalize($name);

        // Exact matches first: a two-letter code such as "MB" must not win
        // just because it appears inside another bank name.
        foreach (self::all() as $bin => $bank) {
            foreach ([$bin, $bank['code'] ?? '', $bank['short_name'] ?? '', $bank['full_name'] ?? ''] as $candidate) {
                if ($candidate !== '' && self::normalize($candidate) === $needle) {
                    return (string) $bin;
                }
            }
        }

        foreach (self::all() as $bin => $bank) {
            foreach ([$bank['short_name'] ?? '', $bank['full_name'] ?? ''] as $candidate) {
                $candidate = self::normalize($candidate);

                if (strlen($candidate) >= 4 && (str_contains($candidate, $needle) || str_contains($needle, $candidate))) {
                    return (string) $bin;
                }
            }
        }

        return null;
    }

    private static function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]+/', '', Str::lower(Str::ascii($value))) ?? '';
    }
}
