<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MemberPasswordResetLink extends Notification
{
    public function __construct(public string $token) {}

    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $path = route('member.recovery.reset', ['token' => $this->token, 'email' => $notifiable->email], absolute: false);

        return (new MailMessage)
            ->subject('Reset kata sandi Training SME')
            ->line('Gunakan tautan ini untuk membuat kata sandi baru. Tautan berlaku 60 menit.')
            ->action('Buat kata sandi baru', rtrim(config('app.url'), '/').$path)
            ->line('Abaikan email ini jika kamu tidak meminta reset kata sandi.');
    }
}
