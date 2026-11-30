<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Small key/value store for settings the admin can change at runtime.
 */
class AppSetting extends Model
{
    public const REGISTRATION_OPEN = 'registration_open';

    public const EMAIL_SUBSCRIPTION_REMINDERS = 'email_subscription_reminders';

    public const EMAIL_BANK_ACCESS_REMINDERS = 'email_bank_access_reminders';

    /**
     * Automatic emails the admin can switch off, by setting key.
     *
     * @var array<string, array{label: string, description: string}>
     */
    public const EMAIL_NOTIFICATIONS = [
        self::EMAIL_SUBSCRIPTION_REMINDERS => [
            'label' => 'Subscription end reminders',
            'description' => 'A week and 3 days before a subscription\'s end date.',
        ],
        self::EMAIL_BANK_ACCESS_REMINDERS => [
            'label' => 'Bank access reminders',
            'description' => 'When a bank connection needs reconnecting within a week.',
        ],
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public static function getValue(string $key, ?string $default = null): ?string
    {
        $value = Cache::rememberForever(
            'app-setting:'.$key,
            fn (): string => (string) (static::query()->find($key)?->value ?? "\0default"),
        );

        return $value === "\0default" ? $default : $value;
    }

    public static function putValue(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('app-setting:'.$key);
    }

    public static function registrationOpen(): bool
    {
        return static::getValue(self::REGISTRATION_OPEN, '1') === '1';
    }

    /**
     * Whether an automatic email (one of EMAIL_NOTIFICATIONS) may be sent. On unless switched off.
     */
    public static function emailEnabled(string $key): bool
    {
        return static::getValue($key, '1') === '1';
    }
}
