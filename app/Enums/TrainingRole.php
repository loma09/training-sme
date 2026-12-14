<?php

namespace App\Enums;

enum TrainingRole: string
{
    case SuperAdmin = 'super_admin';
    case HrAdmin = 'hr_admin';
    case Sme = 'sme';
    case Member = 'member';
    case Manager = 'manager';
}
