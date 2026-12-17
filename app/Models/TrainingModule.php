<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'position', 'authored_by_id'])]
class TrainingModule extends Model
{
    public function questions(): HasMany
    {
        return $this->hasMany(TrainingQuestion::class)->orderBy('position');
    }

    public function materials(): HasMany
    {
        return $this->hasMany(TrainingMaterial::class);
    }
}
