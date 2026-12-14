<?php

namespace App\Models;

use App\Domains\Creator\Models\CreatorProfile;
use App\Domains\Identity\Models\AccountDeletionRequest;
use App\Domains\Identity\Models\StaffPermission;
use App\Domains\Identity\Models\UserConsent;
use App\Domains\Identity\Models\UserDevice;
use App\Domains\Identity\Models\UserRestriction;
use App\Support\Concerns\HasPublicUlid;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, HasPublicUlid, Notifiable;

    protected $fillable = [
        'public_id',
        'display_name',
        'username',
        'username_normalized',
        'email',
        'email_normalized',
        'email_verified_at',
        'pending_email',
        'pending_email_token_hash',
        'pending_email_expires_at',
        'password',
        'primary_role',
        'account_state',
        'creator_review_state',
        'theme_preference',
        'locale',
        'presence_visible',
        'notification_preferences',
        'mfa_enabled',
        'mfa_secret_encrypted',
        'mfa_recovery_codes_encrypted',
        'mfa_confirmed_at',
        'step_up_verified_until',
        'suspended_at',
        'suspension_reason',
        'support_notes',
        'deletion_requested_at',
        'deleted_at',
    ];

    protected $hidden = [
        'id',
        'password',
        'remember_token',
        'mfa_secret_encrypted',
        'mfa_recovery_codes_encrypted',
        'pending_email_token_hash',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            if ($user->username !== null) {
                $user->username_normalized = strtolower(trim($user->username));
            }
            if ($user->email !== null) {
                $user->email_normalized = strtolower(trim($user->email));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'pending_email_expires_at' => 'datetime',
            'password' => 'hashed',
            'is_staff_admin' => 'boolean',
            'is_owner_admin' => 'boolean',
            'presence_visible' => 'boolean',
            'notification_preferences' => 'array',
            'mfa_enabled' => 'boolean',
            'mfa_secret_encrypted' => 'encrypted',
            'mfa_recovery_codes_encrypted' => 'encrypted:array',
            'mfa_confirmed_at' => 'datetime',
            'step_up_verified_until' => 'datetime',
            'suspended_at' => 'datetime',
            'deletion_requested_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    public function staffPermissions(): HasMany
    {
        return $this->hasMany(StaffPermission::class);
    }

    public function creatorProfile(): HasOne
    {
        return $this->hasOne(CreatorProfile::class);
    }

    public function restrictions(): HasMany
    {
        return $this->hasMany(UserRestriction::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    public function deletionRequests(): HasMany
    {
        return $this->hasMany(AccountDeletionRequest::class);
    }

    public function isOperational(): bool
    {
        return ! in_array($this->account_state, ['suspended', 'deletion_requested', 'deleted'], true);
    }

    public function isApprovedCreator(): bool
    {
        return $this->primary_role === 'creator'
            && $this->creator_review_state === 'approved'
            && $this->isOperational();
    }

    /**
     * PRD ROLE-03: Deny-by-default staff capability enforcement.
     */
    public function hasStaffCapability(string $capability): bool
    {
        if (! $this->is_staff_admin || ! $this->isOperational()) {
            return false;
        }

        if ($this->is_owner_admin) {
            return true;
        }

        if ($this->relationLoaded('staffPermissions')) {
            return $this->staffPermissions->contains('capability', $capability);
        }

        return $this->staffPermissions()->where('capability', $capability)->exists();
    }

    /**
     * @return list<string>
     */
    public function activeRestrictionScopes(): array
    {
        $now = now()->utc();

        return $this->restrictions()
            ->whereNull('revoked_at')
            ->where(function ($query) use ($now) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->pluck('scope')
            ->unique()
            ->values()
            ->all();
    }

    public function isRestrictedFor(string $scope): bool
    {
        if (! $this->isOperational()) {
            return true;
        }

        return in_array($scope, $this->activeRestrictionScopes(), true);
    }

    public function hasValidStepUp(): bool
    {
        return $this->step_up_verified_until !== null && $this->step_up_verified_until->isFuture();
    }

    /**
     * @return list<string>
     */
    public function staffCapabilitiesList(): array
    {
        if (! $this->is_staff_admin || ! $this->isOperational()) {
            return [];
        }

        if ($this->is_owner_admin) {
            return ['users', 'moderation', 'finance', 'settings', 'integrations', 'audit_read'];
        }

        return $this->staffPermissions()->pluck('capability')->values()->all();
    }

    /**
     * Safe representation for the authenticated user's own session/API payload.
     *
     * @return array<string, mixed>
     */
    public function toSessionPayload(): array
    {
        $cp = $this->creatorProfile;
        $mediaPipeline = app(\App\Domains\Content\Services\MediaPipelineService::class);
        $avatarUrl = $mediaPipeline->signedProfileAssetUrl($cp?->avatarMedia, $this, $this->public_id);
        $coverUrl = $mediaPipeline->signedProfileAssetUrl($cp?->coverMedia, $this, $this->public_id);

        return [
            'public_id' => $this->public_id,
            'display_name' => $this->display_name,
            'username' => $this->username,
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'primary_role' => $this->primary_role,
            'is_staff_admin' => (bool) $this->is_staff_admin,
            'is_owner_admin' => (bool) $this->is_owner_admin,
            'staff_capabilities' => $this->staffCapabilitiesList(),
            'account_state' => $this->account_state,
            'creator_review_state' => $this->creator_review_state,
            'restrictions' => $this->activeRestrictionScopes(),
            'mfa_enabled' => (bool) $this->mfa_enabled,
            'step_up_active' => $this->hasValidStepUp(),
            'theme_preference' => $this->theme_preference,
            'locale' => $this->locale,
            'presence_visible' => (bool) $this->presence_visible,
            'avatar_url' => $avatarUrl,
            'cover_url' => $coverUrl,
        ];
    }
}
