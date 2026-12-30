<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public const DEFAULTS = [
        'house_name' => 'Unser Vereinsheim',
        'contact_email' => '',
        'notification_email' => '',
        'address' => '',
        'imprint' => '',
        'privacy' => '',
        'whole_house_price_per_hour' => '',
        'whole_house_price_per_day' => '',
        'whole_house_color' => '#7c3aed',
        'holiday_source' => 'openholidays',
        'holiday_region' => 'DE-BY',
        'holiday_school' => '1',
        'request_retention_days' => '180',
        'max_booking_days_ahead' => '730',
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = static::allSettings();

        return $all[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    /**
     * @return array<string, string|null>
     */
    public static function allSettings(): array
    {
        return Cache::rememberForever('settings', function () {
            return array_merge(self::DEFAULTS, static::query()->pluck('value', 'key')->all());
        });
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget('settings');
    }
}
