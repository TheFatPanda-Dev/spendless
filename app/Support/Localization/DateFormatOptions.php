<?php

namespace App\Support\Localization;

use App\Models\User;
use Carbon\CarbonInterface;

/**
 * How dates are written across the app, emails and admin panel. Independent of the
 * number format. Users without a saved choice get the default.
 */
final class DateFormatOptions
{
    public const DEFAULT = 'MM/DD/YYYY';

    /**
     * Saved value => PHP date format. resources/js/lib/dates.ts reads the same values.
     *
     * @var array<string, string>
     */
    private const FORMATS = [
        'MM/DD/YYYY' => 'm/d/Y',
        'DD/MM/YYYY' => 'd/m/Y',
        'DD.MM.YYYY' => 'd.m.Y',
        'YYYY-MM-DD' => 'Y-m-d',
    ];

    /**
     * @return array<int, string>
     */
    public static function all(): array
    {
        return array_keys(self::FORMATS);
    }

    public static function normalize(?string $format): string
    {
        return isset(self::FORMATS[$format ?? '']) ? $format : self::DEFAULT;
    }

    public static function forUser(?User $user): string
    {
        return self::normalize($user?->preferred_date_format);
    }

    /**
     * The user's format as PHP writes it, e.g. "m/d/Y".
     */
    public static function phpFormat(?User $user): string
    {
        return self::FORMATS[self::forUser($user)];
    }

    public static function format(CarbonInterface $date, ?User $user): string
    {
        return $date->format(self::phpFormat($user));
    }

    /**
     * Shown when a typed date can't be read, e.g. "Enter a full date, like 12/23/2026."
     */
    public static function validationMessage(?User $user): string
    {
        return sprintf('Enter a full date, like %s.', self::format(now(), $user));
    }
}
