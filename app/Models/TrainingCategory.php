<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name'])]
class TrainingCategory extends Model
{
    public function batches(): HasMany
    {
        return $this->hasMany(TrainingBatch::class);
    }
}
