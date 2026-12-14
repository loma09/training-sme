<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['title', 'pdf_path', 'source_path', 'position'])]
class TrainingMaterial extends Model {}
