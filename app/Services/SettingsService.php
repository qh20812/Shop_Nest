<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Database-backed platform settings.
 *
 * Keys are config paths, so the runtime override is a plain config() call.
 * The settings table is optional at boot time (migrations, fresh databases),
 * so every read is defensive and falls back to the config default.
 */
class SettingsService
{
    private const CACHE_KEY = 'settings:values';

    /**
     * @return array<string, mixed>
     */
    public static function values(): array
    {
        try {
            $values = Cache::rememberForever(self::CACHE_KEY, function (): array {
                return Setting::query()
                    ->get(['key', 'value'])
                    ->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->decodedValue()])
                    ->all();
            });
        } catch (Throwable) {
            return [];
        }

        return is_array($values) ? $values : [];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $values = self::values();

        return array_key_exists($key, $values) ? $values[$key] : $default;
    }

    public static function put(string $key, mixed $value, string $type = 'string', string $group = 'general'): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value' => json_encode($value),
                'type' => $type,
                'group' => $group,
            ],
        );

        self::flush();
    }

    /**
     * @param  array<int, array{key: string, value: mixed, type?: string, group?: string}>  $entries
     */
    public static function putMany(array $entries): void
    {
        foreach ($entries as $entry) {
            Setting::query()->updateOrCreate(
                ['key' => $entry['key']],
                [
                    'value' => json_encode($entry['value']),
                    'type' => $entry['type'] ?? 'string',
                    'group' => $entry['group'] ?? 'general',
                ],
            );
        }

        self::flush();
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Hydrate the config repository with the stored values.
     */
    public static function applyToConfig(): void
    {
        foreach (self::values() as $key => $value) {
            if ($value === null) {
                continue;
            }

            config([$key => $value]);
        }
    }
}
