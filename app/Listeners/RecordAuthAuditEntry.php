<?php

namespace App\Listeners;

use App\Models\TrainingAuditEntry;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Str;

class RecordAuthAuditEntry
{
    public function handleLogin(Login $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;

        TrainingAuditEntry::create([
            'actor_id' => $user?->id,
            'ip_address' => request()?->ip(),
            'subject_type' => 'Auth',
            'subject_id' => $user?->id,
            'operation' => 'login_succeeded',
            'after' => [
                'guard' => $event->guard,
                'email' => $user?->email,
            ],
        ]);
    }

    public function handleFailed(Failed $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        $email = is_string($event->credentials['email'] ?? null)
            ? strtolower(trim($event->credentials['email']))
            : $user?->email;

        TrainingAuditEntry::create([
            'actor_id' => $user?->id,
            'ip_address' => request()?->ip(),
            'subject_type' => 'Auth',
            'subject_id' => $user?->id,
            'operation' => 'login_failed',
            'after' => [
                'guard' => $event->guard,
                'email' => $email === null ? null : Str::limit($email, 255, ''),
            ],
        ]);
    }
}
