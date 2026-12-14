<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['sme_id', 'member_id'])]
class TrainingAssignment extends Model
{
    use SoftDeletes;

    public function latestAttempt(): HasOne
    {
        return $this->hasOne(TrainingAttempt::class)->ofMany('number', 'max');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TrainingAttempt::class);
    }
}
