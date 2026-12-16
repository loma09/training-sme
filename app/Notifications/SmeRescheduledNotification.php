<?php

namespace App\Notifications;

use App\Models\SmeTrainingSession;
use App\Models\TrainingBatch;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SmeRescheduledNotification extends Notification
{
    public function __construct(
        public TrainingBatch $batch,
        public SmeTrainingSession $session,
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
        $date = $this->session->scheduled_on->locale('id')->translatedFormat('j F Y');

        return (new MailMessage)
            ->subject("Jadwal Ulang Training SME: {$this->batch->title}")
            ->greeting("Halo {$notifiable->name},")
            ->line("HR telah menetapkan jadwal ulang ke-{$this->session->number} untuk batch training \"{$this->batch->title}\".")
            ->line("Tanggal baru: {$date}")
            ->action('Lihat Kehadiran SME', route('filament.workspace.resources.batch-training.index'));
    }
}
