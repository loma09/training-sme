<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'position'])]
class TrainingModule extends Model
{
    public function materials(): HasMany
    {
        return $this->hasMany(TrainingMaterial::class);
    }
}
