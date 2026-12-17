<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['prompt', 'choices', 'correct_index', 'position', 'training_module_id', 'authored_by_id'])]
#[Hidden(['correct_index'])]
class TrainingQuestion extends Model
{
    public function trainingModule(): BelongsTo
    {
        return $this->belongsTo(TrainingModule::class);
    }

    protected function casts(): array
    {
        return ['choices' => 'array', 'correct_index' => 'integer'];
    }
}
