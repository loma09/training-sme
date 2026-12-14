<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['prompt', 'choices', 'correct_index', 'position'])]
#[Hidden(['correct_index'])]
class TrainingQuestion extends Model
{
    protected function casts(): array
    {
        return ['choices' => 'array', 'correct_index' => 'integer'];
    }
}
