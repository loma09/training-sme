<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\TrainingPush;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class SendTrainingNotice implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    public function __construct(
        public int $recipientId,
        public string $channel,
        public string $subject,
        public string $body,
        public string $url,
        public ?string $eventId = null,
    ) {
        $this->onQueue('training');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(TrainingPush $push): void
    {
        $recipient = User::find($this->recipientId);
        if (! $recipient?->hasLoginAccount() || $recipient->deactivated_at) {
            return;
        }

        $key = $this->eventId ? "training:notice:{$this->eventId}:{$this->recipientId}:{$this->channel}" : null;
        if ($key && Cache::has($key)) {
            return;
        }
        if ($this->channel === 'push') {
            $push->send($recipient, $this->subject, $this->url, $this->body);
        } else {
            Mail::raw($this->body, fn ($message) => $message->to($recipient->email)->subject($this->subject));
        }
        if ($key) {
            Cache::put($key, true, now()->addDays(2));
        }
    }
}
