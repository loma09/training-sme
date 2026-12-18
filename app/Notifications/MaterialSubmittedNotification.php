<?php

namespace App\Notifications;

use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MaterialSubmittedNotification extends Notification
{
    public function __construct(
        public TrainingBatch $batch,
        public TrainingMaterial $material,
        public bool $isRevision = false,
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
        $actionText = $this->isRevision ? 'merevisi' : 'mengajukan';

        return (new MailMessage)
            ->subject("Materi Menunggu Persetujuan: {$this->material->title}")
            ->greeting("Halo {$notifiable->name},")
            ->line("SME {$actionText} materi \"{$this->material->title}\" (versi {$this->material->version}) pada batch \"{$this->batch->title}\".")
            ->line('Silakan tinjau materi tersebut untuk menyetujui atau memberikan catatan revisi.')
            ->action('Tinjau Materi', route('filament.workspace.resources.batch-training.materials', $this->batch));
    }
}
