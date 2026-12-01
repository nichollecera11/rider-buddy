<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\PersonalMaintenanceEntry;

class User extends Authenticatable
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
        return $this->role === 'seller';
    }

    public function isMechanic(): bool
    {
        return $this->role === 'mechanic';
    }
    public function canUseMechanicMode(): bool
    {
        return $this->is_active
            && !$this->is_banned
            && $this->mechanic !== null
            && $this->mechanic->is_verified;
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
    public function personalMaintenanceEntries()
    {
        return $this->hasMany(PersonalMaintenanceEntry::class);
    }
}
