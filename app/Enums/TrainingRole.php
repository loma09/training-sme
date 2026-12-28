<?php

namespace App\Enums;

enum TrainingRole: string
{
    case SuperAdmin = 'super_admin';
    case HrAdmin = 'hr_admin';
    case Sme = 'sme';
    case Member = 'member';
    case Manager = 'manager';

    public static function learnerRoles(): array
    {
        return [self::Member, self::HrAdmin, self::Sme];
    }

    public static function passwordSetupRoles(): array
    {
        return [...self::learnerRoles(), self::Manager];
    }

    public function canManageTwoFactor(): bool
    {
        return in_array($this, [self::SuperAdmin, self::HrAdmin, self::Sme], true);
    }

    public function canManageTraining(): bool
    {
        return in_array($this, [self::HrAdmin, self::Sme], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::HrAdmin => 'HR Admin',
            self::Sme => 'SME',
            self::Member => 'Member',
            self::Manager => 'Atasan',
        };
    }
}
