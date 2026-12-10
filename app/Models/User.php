<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Filesystem\FilesystemAdapter;

class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'address',
        'bio',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'gov_id_front_path',
        'gov_id_back_path',
        'gov_id_selfie_path',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_banned' => 'boolean',
            'rider_verified_at' => 'datetime',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && (bool) $this->is_active && !(bool) $this->is_banned;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function hasHistory(): bool
    {
        return $this->motorcycles()->withTrashed()->exists()
            || Consultation::withTrashed()->where('user_id', $this->id)->exists()
            || ($this->mechanic && Consultation::withTrashed()->where('mechanic_id', $this->mechanic->id)->exists());
    }

    public function avatarUrl(): ?string
    {
        if (!$this->avatar_path) {
            return null;
        }

        /** @var FilesystemAdapter $storage */
        $storage = Storage::disk('public');

        return $storage->url($this->avatar_path);
    }

    public function hasCompletedBasicProfile(): bool
    {
        return filled($this->name)
            && filled($this->phone)
            && filled($this->address);
    }

    public function riderVerificationStatus(): string
    {
        $status = $this->rider_verification_status ?: 'none';

        // Approved mechanics already passed full KYC, so don't force double verification
        if ($status === 'none' && $this->canUseMechanicMode()) {
            return 'approved';
        }

        return $status;
    }

    public function isVerifiedRider(): bool
    {
        return (bool) $this->is_active
            && !(bool) $this->is_banned
            && $this->riderVerificationStatus() === 'approved';
    }

    public function canPostMarketplaceListing(): bool
    {
        return $this->isVerifiedRider() && $this->hasCompletedBasicProfile();
    }

    public function isSeller(): bool
    {
        return $this->relationLoaded('seller')
            ? $this->seller !== null
            : $this->seller()->exists();
    }

    public function isMechanic(): bool
    {
        return $this->hasMechanicProfile();
    }

    public function hasMechanicProfile(): bool
    {
        return $this->relationLoaded('mechanic')
            ? $this->mechanic !== null
            : $this->mechanic()->exists();
    }

    public function mechanicVerificationStatus(): string
    {
        if (!$this->mechanic) {
            return 'none';
        }

        return $this->mechanic->verification_status
            ?? ($this->mechanic->is_verified ? 'approved' : 'pending');
    }

    public function canUseMechanicMode(): bool
    {
        return $this->is_active
            && !$this->is_banned
            && $this->mechanic !== null
            && (bool) $this->mechanic->is_verified
            && $this->mechanicVerificationStatus() === 'approved';
    }

    public function riderVerifier()
    {
        return $this->belongsTo(User::class, 'rider_verified_by');
    }

    public function seller()
    {
        return $this->hasOne(Seller::class);
    }

    public function mechanic()
    {
        return $this->hasOne(Mechanic::class);
    }

    public function motorcycles()
    {
        return $this->hasMany(UserMotorcycle::class);
    }

    public function consultations()
    {
        return $this->hasMany(Consultation::class, 'user_id');
    }

    public function personalMaintenanceEntries()
    {
        return $this->hasMany(PersonalMaintenanceEntry::class);
    }
}