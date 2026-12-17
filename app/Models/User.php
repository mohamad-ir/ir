<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Services\Comments\CommentService;
use App\Services\Consultations\ConsultationRetention;
use App\Services\Users\AvatarService;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasAvatar, HasLocalePreference, MustVerifyEmail
{
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, LogsActivity, Notifiable;

    /**
     * The five built-in team roles. They always have dashboard access and free access to paid and
     * members-only content. Custom roles get these through the "dashboard.access" and
     * "content.free_access" permissions instead.
     */
    public const STAFF_ROLES = ['super_admin', 'administrator', 'editor', 'author', 'contributor'];

    protected $fillable = [
        'name', 'email', 'password', 'title', 'career_stage', 'specialty', 'institution',
        'country', 'bio', 'avatar_path', 'is_active', 'last_login_at', 'stripe_customer_id', 'notify_replies', 'color_mode', 'admin_locale',
    ];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'notify_replies' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    /** Career stage name (managed in Audience › Career stages); null when none is set. */
    public function careerStageLabel(): ?string
    {
        return CareerStage::labelFor($this->career_stage);
    }

    /** Emails and notifications to people are always English, whatever language the dashboard is shown in. */
    public function preferredLocale(): string
    {
        return 'en';
    }

    protected static function booted(): void
    {
        // Comments with replies are anonymised rather than removed, so threads stay readable.
        static::deleting(fn (User $user) => app(CommentService::class)->eraseUser($user));
        // Medical cases: deleted, or kept for their legal retention period (see ConsultationRetention).
        static::deleting(function (User $user) {
            if (Schema::hasTable('consultations')) {
                app(ConsultationRetention::class)->accountDeleted($user);
            }
        });
        // The account's photo files go with it.
        static::deleted(fn (User $user) => app(AvatarService::class)->deleteFiles($user->avatar_path));
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->canUseDashboard();
    }

    /**
     * May sign in to the administration dashboard (two-step verification applies). The built-in team
     * roles always hold "dashboard.access"; they are also checked by name so a site keeps working
     * between uploading new files and applying the database update that adds the permission.
     */
    public function canUseDashboard(): bool
    {
        return $this->isStaff() || $this->checkPermissionTo('dashboard.access');
    }

    /** Holds one of the five built-in team roles (staff privileges on the public site). */
    public function isStaff(): bool
    {
        return $this->hasAnyRole(self::STAFF_ROLES);
    }

    /**
     * Sees paid and members-only content without buying: the built-in team roles, exactly as before,
     * and custom roles that a super administrator gave "content.free_access" (off by default).
     */
    public function hasFreeContentAccess(): bool
    {
        return $this->isStaff() || $this->checkPermissionTo('content.free_access');
    }

    /** Users who can sign in to the dashboard (built-in team roles or a role with dashboard.access). */
    public function scopeDashboardUsers(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHas('roles', fn (Builder $r) => $r->whereIn('name', self::STAFF_ROLES))
            ->orWhereHas('roles.permissions', fn (Builder $p) => $p->where('name', 'dashboard.access'))
            ->orWhereHas('permissions', fn (Builder $p) => $p->where('name', 'dashboard.access')));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('super_admin');
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatarUrl('sm');
    }

    /** Profile photo URL in one of AvatarService::SIZES (sm 96px, md 256px, lg 512px), or null to show initials. */
    public function avatarUrl(string $size = 'md'): ?string
    {
        return AvatarService::url($this->avatar_path, $size);
    }

    public function initials(): string
    {
        return collect(explode(' ', trim(preg_replace('/^(dr|prof|mr|mrs|ms|miss)\.?\s+/i', '', $this->name))))
            ->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    }

    public function displayName(): string
    {
        return trim(($this->title ? $this->title.' ' : '').$this->name);
    }

    public function bookmarks(): HasMany
    {
        return $this->hasMany(Bookmark::class);
    }

    public function questionAttempts(): HasMany
    {
        return $this->hasMany(QuestionAttempt::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function webinarRegistrations(): HasMany
    {
        return $this->hasMany(WebinarRegistration::class);
    }

    /** The subscription currently granting member access, if any. */
    public function activeSubscription(): ?Subscription
    {
        if (! array_key_exists('activeSubscription', $this->relations)) {
            $this->setRelation('activeSubscription', $this->subscriptions()->grantingAccess()->with('plan')->latest('id')->first());
        }

        return $this->getRelation('activeSubscription');
    }

    public function isMember(): bool
    {
        return $this->activeSubscription() !== null;
    }

    public function forgetMembership(): void
    {
        $this->unsetRelation('activeSubscription');
    }

    public function hasBookmarked($model): bool
    {
        return $this->bookmarks()->where('bookmarkable_type', $model->getMorphClass())->where('bookmarkable_id', $model->getKey())->exists();
    }
}
