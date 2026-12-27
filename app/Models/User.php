<?php

namespace App\Models;

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Tymon\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'last_name',
        'name',
        'email',
        'country_id',
        'state_id',
        'location_id',
        'role_id',
        'address',
        'address_number',
        'cel_number',
        'email_verified_at',
        'password',
        'deleted'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'deleted',
        'email_verified_at',
        'remember_token',
        'created_at',
        'updated_at',
        'role',
    ];

    /**
     * Accessors appended to serialized user payloads.
     *
     * @var list<string>
     */
    protected $appends = [
        'role_name',
        'permissions',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role_id' => 'integer',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function getRoleNameAttribute(): string
    {
        if ($this->relationLoaded('role') && $this->getRelation('role')) {
            return $this->getRelation('role')->name;
        }

        return match ((int) $this->role_id) {
            Role::ADMIN_ID => 'Admin',
            Role::COLLABORATOR_ID => 'Colaborador',
            default => 'Usuario',
        };
    }

    /**
     * @return list<string>
     */
    public function getPermissionsAttribute(): array
    {
        $role = $this->relationLoaded('role')
            ? $this->getRelation('role')
            : ($this->role_id ? $this->role()->with('permissions')->first() : null);

        if ($role) {
            $perms = $role->relationLoaded('permissions')
                ? $role->getRelation('permissions')
                : $role->permissions()->get();

            return $perms->pluck('slug')->values()->all();
        }

        return [];
    }

    public function hasPermission(string $slug): bool
    {
        if ($this->isAdmin() && in_array($slug, RolesAndPermissionsSeeder::CORE_ADMIN_PERMISSIONS, true)) {
            return true;
        }

        $permissions = $this->permissions;
        if (!empty($permissions)) {
            return in_array($slug, $permissions, true);
        }

        return match ($slug) {
            'catalog.products.view',
            'catalog.products.create',
            'catalog.products.edit_own',
            'catalog.taxonomy.manage' => $this->canManageProducts(),
            'catalog.products.edit_any',
            'catalog.products.review',
            'stores.edit_any',
            'users.view',
            'users.manage_roles',
            'roles.manage' => $this->isAdmin(),
            'stores.manage' => true,
            default => false,
        };
    }

    public function isAdmin(): bool
    {
        return (int) $this->role_id === Role::ADMIN_ID;
    }

    public function isCollaborator(): bool
    {
        return (int) $this->role_id === Role::COLLABORATOR_ID;
    }

    public function isStandardUser(): bool
    {
        return (int) $this->role_id === Role::USER_ID;
    }

    public function canManageProducts(): bool
    {
        return in_array((int) $this->role_id, [Role::COLLABORATOR_ID, Role::ADMIN_ID], true);
    }

    public function canEditProduct(Products $product): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ($this->isCollaborator()) {
            return $product->user_creator_id !== null && (int) $product->user_creator_id === (int) $this->id;
        }
        return false;
    }

    public function canEditStore(Stores $store): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ($this->isCollaborator() || $this->isStandardUser()) {
            return $store->user_creator_id !== null && (int) $store->user_creator_id === (int) $this->id;
        }
        return false;
    }

    public function canEditTaxonomy(?int $creatorId): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ($this->isCollaborator()) {
            return $creatorId !== null && (int) $creatorId === (int) $this->id;
        }
        return false;
    }

    public function country()
    {
        return $this->belongsTo(Countries::class);
    }

    public function state()
    {
        return $this->belongsTo(States::class);
    }

    public function Location()
    {
        return $this->belongsTo(Locations::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'user_id');
    }

    public function latestSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class, 'user_id')->latestOfMany();
    }

    public function userFeatures(): HasMany
    {
        return $this->hasMany(UserFeature::class, 'user_id');
    }
}
