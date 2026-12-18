<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property positive-int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $demo_role
 * @property string|null $company_name
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    public function isSystemAdministrator(): bool
    {
        return DB::table('system_administrators')->where('user_id', $this->getKey())->exists();
    }

    public function requiresAdministratorTwoFactor(): bool
    {
        return $this->isSystemAdministrator() || DB::table('model_has_roles as assignment')
            ->join('roles', 'roles.id', '=', 'assignment.role_id')
            ->join('organization_memberships as membership', function ($join): void {
                $join->on('membership.organization_id', '=', 'assignment.organization_id')
                    ->on('membership.user_id', '=', 'assignment.model_id');
            })
            ->where('assignment.model_type', $this->getMorphClass())
            ->where('assignment.model_id', $this->id)
            ->where('roles.name', 'Organization Administrator')->exists();
    }

    public function isPublicDemoParticipant(Organization $organization): bool
    {
        return $organization->isPublicDemo() && in_array($this->demo_role, Organization::PUBLIC_ROLES, true);
    }

    public function sendEmailVerificationNotification(): void
    {
        if (! Cache::add('email-verification:'.$this->id, true, now()->addDay())) {
            throw ValidationException::withMessages(['email' => 'A verification email can be sent once every 24 hours. Use the link already sent to your inbox.']);
        }

        $this->notify(new VerifyEmail);
    }

    public function hasSystemAccess(): bool
    {
        return $this->hasVerifiedEmail() && $this->isSystemAdministrator()
            && (! config('fortify.two_factor_enabled') || $this->hasEnabledTwoFactorAuthentication());
    }

    public function requiresSensitiveActionCode(): bool
    {
        return (bool) config('fortify.two_factor_enabled') && $this->hasEnabledTwoFactorAuthentication();
    }

    public function canManageOwnAccess(?Organization $organization): bool
    {
        if ($this->hasSystemAccess()) {
            return true;
        }
        if ($organization !== null && $this->organizations()->whereKey($organization->id)->wherePivot('portal_only', true)->exists()) {
            return false;
        }

        return ! $this->organizations()->exists() || $this->organizations()->wherePivot('portal_only', false)->exists();
    }

    public function canDraftHelp(?Organization $organization): bool
    {
        return $this->hasSystemAccess() || ($organization !== null && getPermissionsTeamId() === $organization->id
            && $this->hasRole('Organization Administrator')
            && $this->organizations()->whereKey($organization->id)->wherePivot('portal_only', false)->exists());
    }

    /** @return Builder<Organization> */
    public function selectableOrganizations(): Builder
    {
        $query = Organization::query();
        if (! $this->hasSystemAccess()) {
            $query->whereIn('id', $this->organizations()->select('organizations.id'));
        }

        return $query;
    }

    /** @return BelongsToMany<Organization, $this> */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'organization_memberships')->withTimestamps();
    }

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
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
