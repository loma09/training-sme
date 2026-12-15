<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['number', 'score', 'answers'])]
class TrainingAttempt extends Model
{
    public const PASS_SCORE = 70;

    public const ATTEMPT_LIMIT = 3;

    public static function statusForScore(?int $score): string
    {
        return match (true) {
            $score === null => 'untaken',
            $score >= self::PASS_SCORE => 'passed',
            default => 'failed',
        };
    }

    protected function casts(): array
    {
        return ['answers' => 'array', 'score' => 'integer'];
    }
}
