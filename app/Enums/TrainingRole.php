<?php

namespace App\Enums;

enum TrainingRole: string
{
    case SuperAdmin = 'super_admin';
    case HrAdmin = 'hr_admin';
    case Sme = 'sme';
    case Member = 'member';
    case Manager = 'manager';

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
