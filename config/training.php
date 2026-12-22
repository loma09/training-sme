<?php

return [
    'libreoffice_binary' => env('TRAINING_LIBREOFFICE_BINARY', 'soffice'),
    'sme_reschedule_limit' => env('TRAINING_SME_RESCHEDULE_LIMIT', 2),
    'pass_score' => max(1, min(100, (int) env('TRAINING_PASS_SCORE', 70))),
];
