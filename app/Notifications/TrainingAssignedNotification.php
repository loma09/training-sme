<?php

namespace App\Notifications;

use App\Enums\TrainingRole;
use App\Models\TrainingBatch;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TrainingAssignedNotification extends Notification
{
    public function __construct(
        public TrainingBatch $batch,
        public TrainingRole $assignedAs,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $date = $this->batch->scheduled_on->locale('id')->translatedFormat('j F Y');
        $isSme = $this->assignedAs === TrainingRole::Sme;

        $mail = (new MailMessage)
            ->subject("Penugasan Training: {$this->batch->title}")
            ->greeting("Halo {$notifiable->name},")
            ->line($isSme
                ? "Anda ditugaskan sebagai SME pendamping pada batch training \"{$this->batch->title}\"."
                : "Anda terdaftar sebagai peserta pada batch training \"{$this->batch->title}\".")
            ->line("Tanggal pelaksanaan: {$date}");

        if ($this->batch->location) {
            $mail->line("Lokasi: {$this->batch->location}");
        }

        if ($this->batch->trainer) {
            $mail->line("Trainer: {$this->batch->trainer}");
        }

        return $mail->action(
            $isSme ? 'Kelola Training' : 'Buka Portal Member',
            $isSme ? route('filament.workspace.resources.batch-training.attendance', $this->batch) : route('member.materials', $this->batch),
        );
    }
}
