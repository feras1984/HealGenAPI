<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'reference_id',
        'reference_type',
        'email',
        'avatar',
        'is_active',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
    ];

    public function getName() {
        if ($this->userable()->first() instanceof Customer) {
            return $this->userable()->first()->name;
        }

        if ($this->userable()->first() instanceof Admin) {
            return $this->userable()->first()->first_name . ' ' . $this->userable()->first()->last_name;
        }
    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new CustomizedResetPassword($token, $this->getName(), $this->email));
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function avatar(): MorphOne
    {
        return $this->morphOne(File::class, 'reference')->where('is_image', true);
    }

    public function customerView(): HasOne
    {
        return $this->hasOne(CustomerView::class, 'user_id', 'id');
    }

    public function adminView(): HasOne
    {
        return $this->hasOne(AdminView::class, 'user_id', 'id');
    }

    public function locationAssignments(): HasMany
    {
        return $this->hasMany(LocationInspector::class, 'user_id');
    }

    public function activeLocationAssignment(): HasOne
    {
        return $this->hasOne(LocationInspector::class, 'user_id')->where('is_active', true);
    }

    public function assignedLocation(): HasOneThrough
    {
        return $this->hasOneThrough(
            Location::class,
            LocationInspector::class,
            'user_id',     // Foreign key on LocationInspector table
            'id',          // Foreign key on Location table
            'id',          // Local key on User table
            'location_id'  // Local key on LocationInspector table
        )->where('location_inspectors.is_active', true);
    }

    public function getAssignedLocationId(): ?int
    {
        if ($this->relationLoaded('activeLocationAssignment')) {
            return $this->activeLocationAssignment?->location_id;
        }

        return $this->activeLocationAssignment()->value('location_id');
    }

    /**
     * Resolve the normalized lowercase Admin role for this user, if any.
     */
    public function getAdminRole(): ?string
    {
        $ref = $this->relationLoaded('reference')
            ? $this->reference
            : $this->reference()->first();

        if (!$ref instanceof Admin || !isset($ref->role)) {
            return null;
        }

        $role = strtolower(trim((string) $ref->role));

        return $role !== '' ? $role : null;
    }

    /**
     * Check whether this user has one of the specified Admin roles (case-insensitive).
     *
     * @param string|array<int, string> $roles
     */
    public function hasAdminRole(string|array $roles): bool
    {
        $currentRole = $this->getAdminRole();
        if ($currentRole === null) {
            return false;
        }

        $allowed = array_map(
            fn (string $role) => strtolower(trim($role)),
            is_array($roles) ? $roles : [$roles]
        );

        return in_array($currentRole, $allowed, true);
    }

    /**
     * Override native DatabaseNotification relation to use HealGen's AppNotification model.
     *
     * @return MorphMany<AppNotification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(AppNotification::class, 'notifiable')->latest();
    }
}
