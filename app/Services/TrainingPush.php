<?php

namespace App\Services;

use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;

class TrainingPush
{
    public function __construct(private readonly ?ClientInterface $client = null) {}

    public function keys(): array
    {
        $table = DB::table('training_push_keys')->where('id', 1);
        $stored = $table->value('credentials');
        if (! $stored) {
            DB::table('training_push_keys')->insertOrIgnore(['id' => 1, 'credentials' => Crypt::encrypt(VAPID::createVapidKeys())]);
            $stored = $table->value('credentials');
        }

        return Crypt::decrypt($stored);
    }

    public function send(User $user, string $title): void
    {
        $devices = DB::table('training_push_subscriptions')->where('user_id', $user->id)->get();
        if ($devices->isEmpty()) {
            return;
        }
        $push = new WebPush(['VAPID' => $this->keys() + ['subject' => 'mailto:'.config('mail.from.address')]], ['TTL' => 3600], $this->client ?? new Client(['timeout' => 5, 'connect_timeout' => 3, 'allow_redirects' => false]), logger: logger());
        foreach ($devices as $device) {
            try {
                $sub = Subscription::create(Crypt::decrypt($device->subscription) + ['contentEncoding' => 'aes128gcm']);
                $report = $push->sendOneNotification($sub, json_encode(['title' => $title], JSON_THROW_ON_ERROR));
                if ($report->isSubscriptionExpired()) {
                    DB::table('training_push_subscriptions')->where('id', $device->id)->where('user_id', $user->id)->delete();
                } elseif (! $report->isSuccess()) {
                    logger()->warning('Pengiriman push gagal', ['device' => $device->id, 'status' => $report->getResponse()?->getStatusCode()]);
                }
            } catch (\Throwable $error) {
                logger()->warning('Pengiriman push gagal', ['device' => $device->id, 'error' => $error::class]);
            }
        }
    }
}
