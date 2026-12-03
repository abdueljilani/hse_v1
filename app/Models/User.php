<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public const ROLES = ['employee', 'hse_officer', 'hse_manager', 'admin'];

    public const STAFF_ROLES = ['hse_officer', 'hse_manager', 'admin'];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_approved',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_approved' => 'boolean',
        ];
    }

    public function reports()
    {
        return $this->hasMany(HseReport::class);
    }

    public function isEmployee(): bool
    {
        return $this->role === 'employee';
    }

    public function isHseOfficer(): bool
    {
        return $this->role === 'hse_officer';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** HSE manager: every HSE permission (incl. approving closures), but none of the admin pages. */
    public function isHseManager(): bool
    {
        return $this->role === 'hse_manager';
    }

    /** The HSE team: officers, managers and admins. */
    public function isStaff(): bool
    {
        return in_array($this->role, self::STAFF_ROLES, true);
    }

    /** Who may approve closing a report. */
    public function canApproveReports(): bool
    {
        return $this->isHseManager() || $this->isAdmin();
    }
}
