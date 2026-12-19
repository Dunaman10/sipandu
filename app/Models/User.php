<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
        'no_hp',
        'avatar',
        'role',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function isPendatang(): bool
    {
        return $this->role === 'pendatang';
    }

    public function isKetuaRt(): bool
    {
        return $this->role === 'ketua_rt';
    }

    public function isBendahara(): bool
    {
        return $this->role === 'bendahara';
    }

    public function getRoleLabelAttribute(): string
    {
        return match ($this->role) {
            'pendatang' => 'Pendatang (Sensus)',
            'ketua_rt' => 'Ketua RT 03',
            'bendahara' => 'Bendahara RT 03',
            default => ucfirst($this->role),
        };
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar && Storage::disk('public')->exists($this->avatar)) {
            return asset('storage/' . $this->avatar);
        }

        $initial = mb_strtoupper(mb_substr($this->name ?? 'U', 0, 1));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">'
            . '<rect width="64" height="64" rx="32" fill="#465fff"/>'
            . '<text x="50%" y="54%" dominant-baseline="middle" text-anchor="middle" fill="#ffffff" font-family="Arial, sans-serif" font-size="26" font-weight="bold">'
            . htmlspecialchars($initial, ENT_QUOTES, 'UTF-8')
            . '</text></svg>';

        return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
    }

    public function wargasCreated(): HasMany
    {
        return $this->hasMany(Warga::class, 'created_by');
    }

    public function clusteringSessions(): HasMany
    {
        return $this->hasMany(ClusteringSession::class, 'user_id');
    }

    public function rondaSchedules(): HasMany
    {
        return $this->hasMany(RondaSchedule::class, 'created_by');
    }
}
