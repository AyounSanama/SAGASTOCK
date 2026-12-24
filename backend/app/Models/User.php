<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Laravel\Sanctum\HasApiTokens;

/** Une personne qui a un compte. */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    protected $fillable = ['organization_id', 'name', 'first_name', 'last_name', 'username', 'email', 'phone', 'address', 'preferred_locale', 'theme_preference', 'password', 'is_active', 'must_change_password', 'read_only', 'last_login_at', 'password_changed_at', 'failed_login_attempts', 'locked_until'];
    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_last_step'];

    /** S-01 : un compte désactivé ou archivé perd immédiatement ses jetons. */
    protected static function booted(): void
    {
        // Un nouveau compte parle la langue de départ choisie pour toute l'application.
        static::creating(function (User $user): void {
            $user->preferred_locale ??= app(\App\Services\AppSettingsService::class)->all()['default_locale'];
        });
        static::updated(function (User $user): void {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                $user->tokens()->delete();
            }
        });
        static::deleted(fn (User $user) => $user->tokens()->delete());
    }

    /** Dit comment lire chaque champ : une date, un nombre, oui ou non… */
    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'is_active' => 'boolean', 'must_change_password' => 'boolean', 'read_only' => 'boolean', 'last_login_at' => 'datetime', 'password_changed_at' => 'datetime', 'failed_login_attempts' => 'integer', 'locked_until' => 'datetime',
            // La clé secrète est chiffrée dans la base ; les codes de secours sont une liste d'empreintes.
            'two_factor_secret' => 'encrypted', 'two_factor_recovery_codes' => 'array', 'two_factor_confirmed_at' => 'datetime', 'two_factor_last_step' => 'integer'];
    }

    /** L'e-mail est toujours gardé en minuscules : « Jean@X.org » et « jean@x.org » sont la même personne. */
    protected function email(): \Illuminate\Database\Eloquent\Casts\Attribute
    {
        return \Illuminate\Database\Eloquent\Casts\Attribute::set(fn (?string $value) => $value === null ? null : mb_strtolower(trim($value)));
    }

    /** La double authentification est-elle allumée pour cette personne ? */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /** Les identifiants fabriqués tout seuls. */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }
    /** Les rôles. */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class)->withPivot(['scope_type', 'scope_id'])->withTimestamps();
    }
    /** L’organisation. */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
    /** Les droits donnés en plus du rôle. */
    public function directPermissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'permission_user');
    }
    /** Les appareils. */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }
    /** Permission de consultation (seules permissions d'un compte en lecture seule). */
    public static function isReadPermission(string $permission): bool
    {
        return str_ends_with($permission, '.view');
    }

    /** Dit si la personne a ce droit. */
    public function hasPermission(string $permission): bool
    {
        if ($this->read_only && ! self::isReadPermission($permission)) {
            return false;
        }
        $codes = collect([$permission])->merge($this->permissionAliases($permission));

        // Les droits du rôle et du compte, moins ceux que le chef a éteints (sauf travail hors ligne fait avant).
        return app(\App\Services\DelegatedRightsService::class)->allows($this, $codes);
    }

    /** Les autres noms d’un même droit. */
    private function permissionAliases(string $permission): array
    {
        return match ($permission) {
            'configuration.platform.manage', 'configuration.organization.manage', 'configuration.project.manage', 'configuration.site.manage' => [
                'configuration.view',
                'configuration.platform.manage',
                'configuration.organization.manage',
                'configuration.project.manage',
                'configuration.site.manage',
            ],
            'settings.view' => ['settings.view', 'settings.manage'],
            // Qui gère tout le catalogue gère aussi les kits.
            'kits.manage' => ['kits.manage', 'catalog.manage'],
            'standard_lists.view' => ['standard_lists.view', 'catalog.view'],
            'products.view' => ['products.view', 'catalog.view'],
            'sites.view' => ['sites.view', 'structures.view'],
            'sites.manage' => ['sites.manage', 'structures.manage'],
            'structures.view' => ['structures.view', 'health_facilities.view', 'dispensing_sites.view'],
            'structures.manage' => ['structures.manage', 'health_facilities.manage', 'dispensing_sites.manage'],
            default => [$permission],
        };
    }

    /** « Mot de passe oublié » : l'e-mail en français. */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new \App\Notifications\ChoosePasswordNotification($token));
    }
}
