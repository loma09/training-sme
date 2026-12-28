<?php

namespace App\Models;

use App\Enums\TrainingRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;

#[Fillable(['name', 'email', 'password', 'employee_number', 'department_id', 'team_id', 'manager_id', 'position_id', 'whatsapp_number'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_counter', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasLoginAccount() && $this->deactivated_at === null && match ($panel->getId()) {
            'admin' => $this->role === TrainingRole::SuperAdmin,
            'workspace' => $this->role?->canManageTraining() === true,
            default => false,
        };
    }

    public function hasLoginAccount(): bool
    {
        return filled($this->email) && filled($this->password);
    }

    public function setEmployeePassword(string $password): void
    {
        $this->password = Hash::make($password);
        $this->must_change_password = in_array($this->role, TrainingRole::passwordSetupRoles(), true);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'must_change_password' => 'boolean',
            'role' => TrainingRole::class,
        ];
    }
}
