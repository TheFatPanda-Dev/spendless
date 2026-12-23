<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Notifications\ResetPasswordNotification;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'preferred_name',
        'email',
        'pending_email',
        'pending_email_requested_at',
        'google_id',
        'google_avatar',
        'github_id',
        'github_avatar',
        'avatar_path',
        'password',
        'preferred_base_currency',
        'preferred_number_locale',
        'preferred_date_format',
        'password_set_at',
    ];

    /**
     * The accessors to append to the model's array form.
     *
     * @var list<string>
     */
    protected $appends = [
        'avatar',
        'display_name',
        'has_password_set',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_set_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
        ];
    }

    /**
     * Only admins reach the Filament admin panel (/admin).
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_admin === true;
    }

    public function getFilamentName(): string
    {
        return (string) ($this->display_name ?: $this->email);
    }

    public function bankConnections(): HasMany
    {
        return $this->hasMany(\App\Models\BankConnection::class);
    }

    public function wallets(): HasMany
    {
        return $this->hasMany(\App\Models\Wallet::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(\App\Models\Category::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(\App\Models\Tag::class);
    }

    public function bankActivityLogs(): HasMany
    {
        return $this->hasMany(\App\Models\BankActivityLog::class);
    }

    public function getAvatarAttribute(): ?string
    {
        if ($this->avatar_path) {
            if (Storage::disk('public')->exists($this->avatar_path)) {
                return $this->normalizeAvatarUrl(Storage::url($this->avatar_path));
            }
        }

        if ($this->google_avatar) {
            return $this->normalizeAvatarUrl($this->google_avatar);
        }

        if ($this->github_avatar) {
            return $this->normalizeAvatarUrl($this->github_avatar);
        }

        return null;
    }

    private function normalizeAvatarUrl(?string $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $trimmedUrl = trim($url);

        if ($trimmedUrl === '') {
            return null;
        }

        if (str_starts_with($trimmedUrl, '//')) {
            return 'https:'.$trimmedUrl;
        }

        return $trimmedUrl;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->preferred_name ?: $this->name;
    }

    public function getHasPasswordSetAttribute(): bool
    {
        return $this->password_set_at !== null;
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification((string) $token));
    }
}
