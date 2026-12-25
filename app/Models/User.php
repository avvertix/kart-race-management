<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\NotificationType;
use App\Enums\Role;
use App\Features\LicencesAndEnrollments;
use App\HasRole;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Pennant\Feature;
use Spatie\OneTimePasswords\Models\Concerns\HasOneTimePasswords;

/**
 * @property ?string $locale
 * @property ?string $password
 * @property ?CarbonImmutable $awaiting_code_since
 * @property ?array<string, bool> $notification_preferences
 */
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail, PasskeyUser
{
    use HasFactory;
    use HasOneTimePasswords;
    use HasRole;
    use Notifiable;
    use PasskeyAuthenticatable;
    use TwoFactorAuthenticatable;

    /**
     * The attributes that are mass assignable.
     *
     * @var string[]
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'locale',
        'notification_preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
    ];

    /**
     * The organizers to notify: every organizer with early access, and the admins who turned the email on.
     *
     * @return Collection<int, self>
     */
    public static function organizersToNotify(NotificationType $type): Collection
    {
        $candidates = self::query()->whereIn('role', [Role::Organizer->value, Role::Admin->value])->get();

        Feature::for($candidates->all())->load([LicencesAndEnrollments::class]);

        return $candidates
            ->filter(fn (self $user): bool => ($user->hasRole(Role::Organizer) || $user->wantsEmail($type))
                && Feature::for($user)->active(LicencesAndEnrollments::class))
            ->values();
    }

    /**
     * The User who can sign in with a one-time code sent to the address: only drivers, the other roles use their password.
     */
    public static function whoSignsInWithCode(string $email): ?self
    {
        return self::query()->where('email', $email)->where('role', Role::Driver->value)->first();
    }

    /**
     * Whether the User has a password. Accounts created with a one-time code have none until one is set.
     */
    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * The password hash, empty without a password: with null, Laravel would ignore the "remember me" cookie of a User
     * who signs in with one-time codes. An empty hash never matches a password.
     */
    public function getAuthPassword(): string
    {
        return $this->password ?? '';
    }

    /**
     * Get the user's initials.
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * Whether the User can receive the notifications sent to the organizers: organizers, and admins who opt in.
     */
    public function canReceiveOrganizerNotifications(): bool
    {
        return $this->hasRole(Role::Organizer) || $this->isAdmin();
    }

    /**
     * Whether the notification is also sent by email: yes unless turned off. Admins receive the organizers' ones only when turned on.
     */
    public function wantsEmail(NotificationType $type): bool
    {
        return $this->notification_preferences[$type->value] ?? ! ($type->isForOrganizers() && $this->isAdmin());
    }

    public function preferredLocale(): string
    {
        return $this->locale ?? config('app.locale');
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'awaiting_code_since' => 'datetime',
            'password' => 'hashed',
            'notification_preferences' => 'array',
        ];
    }
}
