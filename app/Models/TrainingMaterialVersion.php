<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'version', 'title', 'pdf_path', 'source_path', 'status', 'submitted_by_id',
    'submitted_at', 'reviewed_by_id', 'reviewed_at', 'review_note',
])]
class TrainingMaterialVersion extends Model
{
    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }
}
