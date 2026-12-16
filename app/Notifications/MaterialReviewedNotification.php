<?php

namespace App\Notifications;

use App\Models\TrainingBatch;
use App\Models\TrainingMaterial;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MaterialReviewedNotification extends Notification
{
    public function __construct(
        public TrainingBatch $batch,
        public TrainingMaterial $material,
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
        $approved = $this->material->status === TrainingMaterial::APPROVED;

        $mail = (new MailMessage)
            ->subject($approved
                ? "Materi Disetujui: {$this->material->title}"
                : "Materi Perlu Revisi: {$this->material->title}")
            ->greeting("Halo {$notifiable->name},")
            ->line($approved
                ? "Materi \"{$this->material->title}\" (versi {$this->material->version}) pada batch \"{$this->batch->title}\" telah disetujui HR."
                : "Materi \"{$this->material->title}\" (versi {$this->material->version}) pada batch \"{$this->batch->title}\" dikembalikan oleh HR untuk direvisi.");

        if ($this->material->review_note) {
            $mail->line("Catatan HR: {$this->material->review_note}");
        }

        return $mail->action('Buka Daftar Materi', route('filament.workspace.resources.batch-training.index'));
    }
}
