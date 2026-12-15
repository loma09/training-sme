<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['attendance', 'score', 'imported_by_id'])]
class TrainingTransitionRecord extends Model
{
    protected function casts(): array
    {
        return ['score' => 'decimal:2'];
    }
}
