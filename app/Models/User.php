<?php

namespace App\Models;

use App\Support\SocialProviders;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_APPROVER = 'approver';

    public const ROLE_MEMBER = 'member';

    public const ROLES = [self::ROLE_ADMIN, self::ROLE_APPROVER, self::ROLE_MEMBER];

    /** Standardwerte (entsprechen den DB-Defaults). */
    protected $attributes = [
        'role' => self::ROLE_MEMBER,
        'is_active' => true,
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_demo' => 'boolean',
        ];
    }

    /** Demo accounts have made-up addresses, so they never receive e-mails. */
    public function routeNotificationForMail(): ?string
    {
        return $this->is_demo ? null : $this->email;
    }

    /** Konten aus Einladungen mit Passkey oder Apple/Google haben kein Passwort. */
    public function hasPassword(): bool
    {
        return filled($this->getAuthPassword());
    }

    /**
     * Anzahl der Anmeldewege: Passwort, Passkeys und verknüpfte Apple/Google-Konten.
     * Verknüpfungen zu Anbietern, die auf dem Server nicht eingerichtet sind, zählen nicht.
     */
    public function loginMethodCount(): int
    {
        $providers = array_column(SocialProviders::enabled(), 'id');

        return ($this->hasPassword() ? 1 : 0)
            + $this->passkeys()->count()
            + $this->socialAccounts()->whereIn('provider', $providers)->count();
    }

    /** Hat das Konto irgendeinen Anmeldeweg (Passwort, Passkey, Apple/Google)? */
    public function hasLoginMethod(): bool
    {
        return $this->loginMethodCount() > 0;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /** Genehmiger mit Vereinszugehörigkeit. */
    public function isApprover(): bool
    {
        return $this->role === self::ROLE_APPROVER && $this->club_id !== null;
    }

    /** Darf grundsätzlich Freigaben erteilen (Admin oder Genehmiger). */
    public function canApprove(): bool
    {
        return $this->isAdmin() || $this->isApprover();
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'created_by');
    }

    public static function admins()
    {
        return static::query()->where('role', self::ROLE_ADMIN)->where('is_active', true)->get();
    }
}
