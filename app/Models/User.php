<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Jobs\SendPasswordResetEmailJob;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'client_id',
        'avatar_path',
        'portal_permissions',
        'active',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_hashes',
        'operator_session_version',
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
            'active' => 'boolean',
            'portal_permissions' => 'array',
            'portal_team_manager' => 'boolean',
            'portal_notices_enabled' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_hashes' => 'array',
            'two_factor_last_step' => 'integer',
            'two_factor_version' => 'integer',
            'must_change_password' => 'boolean',
            'operator_session_version' => 'integer',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function operatorWarehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'warehouse_operator', 'user_id', 'warehouse_id');
    }

    public function isWarehouseOperator(): bool
    {
        return $this->username !== null && $this->hasRole(Role::ALMACEN);
    }

    public function rotateOperatorSessions(): void
    {
        $this->forceFill([
            'operator_session_version' => $this->operator_session_version + 1,
            'remember_token' => Str::random(60),
        ]);
    }

    public function createdGoodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class, 'created_by');
    }

    public function confirmedGoodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class, 'confirmed_by');
    }

    public function accessRequests(): HasMany
    {
        return $this->hasMany(AccessRequest::class);
    }

    public function approvedAccessRequests(): HasMany
    {
        return $this->hasMany(AccessRequest::class, 'approved_by');
    }

    public function rejectedAccessRequests(): HasMany
    {
        return $this->hasMany(AccessRequest::class, 'rejected_by');
    }

    public function requestedMerchandiseRequests(): HasMany
    {
        return $this->hasMany(MerchandiseRequest::class, 'requested_by');
    }

    public function createdGoodsDispatches(): HasMany
    {
        return $this->hasMany(GoodsDispatch::class, 'created_by');
    }

    public function requestedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'requested_by');
    }

    public function assignedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'assigned_to');
    }

    public function approvedBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'approved_by');
    }

    public function cancelledBookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'cancelled_by');
    }

    public function stockImports(): HasMany
    {
        return $this->hasMany(StockImport::class, 'uploaded_by');
    }

    public function startedStockInventories(): HasMany
    {
        return $this->hasMany(StockInventorySession::class, 'started_by');
    }

    public function checkedStockInventoryLocations(): HasMany
    {
        return $this->hasMany(StockInventoryLocation::class, 'checked_by');
    }

    public function hasRole(string $slug): bool
    {
        return $this->role?->slug === $slug;
    }

    public function hasRoleLevel(string $slug): bool
    {
        return $this->canAccessRole($slug);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SUPERADMIN);
    }

    public function canManageWarehouseStructures(): bool
    {
        return $this->active && $this->isSuperAdmin() && $this->client_id === null;
    }

    public function canAccessRole(string $minimumRole): bool
    {
        if ($this->role === null || ! Role::slugExists($minimumRole)) {
            return false;
        }

        $minimumLevel = Role::query()
            ->where('slug', $minimumRole)
            ->value('level') ?? Role::defaultLevelFor($minimumRole);

        return $minimumLevel !== null && $this->role->level >= $minimumLevel;
    }

    public function sendPasswordResetNotification($token): void
    {
        if ($this->username !== null || $this->email === null) {
            return;
        }

        $resetUrl = route('password.reset', [
            'token' => (string) $token,
            'email' => $this->getEmailForPasswordReset(),
        ]);

        SendPasswordResetEmailJob::dispatch(
            (int) $this->id,
            (string) $this->email,
            $resetUrl,
            hash('sha256', (string) $token),
        );
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->avatar_path !== null
            ? Storage::disk('public')->url($this->avatar_path)
            : null);
    }
}
