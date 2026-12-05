<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use App\Models\PersonalMaintenanceEntry;


class User extends Authenticatable implements FilamentUser
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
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
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'is_banned' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isAdmin() && (bool) $this->is_active && !(bool) $this->is_banned;
    }
    
    // app/Models/User.php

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
        // If 'mechanic' is already loaded in memory, check it without hitting the DB again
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

