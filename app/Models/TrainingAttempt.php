<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['number', 'score', 'answers', 'pass_score', 'training_module_id', 'question_snapshot'])]
#[Hidden(['question_snapshot'])]
class TrainingAttempt extends Model
{
    public const PASS_SCORE = 70;

    public const ATTEMPT_LIMIT = 3;

    public static function statusForScore(?int $score, int $threshold = self::PASS_SCORE): string
    {
        return match (true) {
            $score === null => 'untaken',
            $score >= $threshold => 'passed',
            default => 'failed',
        };
    }

    protected function casts(): array
    {
        return ['answers' => 'array', 'question_snapshot' => 'array', 'score' => 'integer'];
    }
}
