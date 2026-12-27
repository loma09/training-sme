<?php

namespace App\Services;

use App\Models\User;
use Base64Url\Base64Url;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use RuntimeException;
use Throwable;

class TrainingPush
{
    public function __construct(private readonly ?ClientInterface $client = null) {}

    /** @return array{publicKey: string, privateKey: string} */
    public static function createVapidKeys(): array
    {
        try {
            return VAPID::createVapidKeys();
        } catch (Throwable $exception) {
            if (PHP_OS_FAMILY !== 'Windows') {
                throw $exception;
            }

            $bundled = dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf';
            if (! is_file($bundled)) {
                throw $exception;
            }

            $key = openssl_pkey_new([
                'curve_name' => 'prime256v1',
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'config' => $bundled,
            ]);
            if ($key === false) {
                throw $exception;
            }

            $details = openssl_pkey_get_details($key);
            if ($details === false || ! isset($details['ec']['x'], $details['ec']['y'], $details['ec']['d'])) {
                throw new RuntimeException('Unable to extract VAPID key details.', previous: $exception);
            }

            $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
            $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
            $d = str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT);

            return [
                'publicKey' => Base64Url::encode("\x04".$x.$y),
                'privateKey' => Base64Url::encode($d),
            ];
        }
    }

    public function keys(): array
    {
        $table = DB::table('training_push_keys')->where('id', 1);
        $stored = $table->value('credentials');
        if (! $stored) {
            DB::table('training_push_keys')->insertOrIgnore(['id' => 1, 'credentials' => Crypt::encrypt(self::createVapidKeys())]);
            $stored = $table->value('credentials');
        }

        return Crypt::decrypt($stored);
    }

    public function send(User $user, string $title, string $url = '/member/kepatuhan', string $body = 'Buka portal untuk melihat detail.'): void
    {
        $devices = DB::table('training_push_subscriptions')->where('user_id', $user->id)->get();
        if ($devices->isEmpty()) {
            return;
        }
        $safeUrl = str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : '/member/kepatuhan';
        $summary = trim((string) preg_replace('~https?://\S+~', '', $body));
        $payload = json_encode([
            'title' => $title,
            'body' => $summary !== '' ? Str::limit($summary, 160) : 'Buka portal untuk melihat detail.',
            'url' => $safeUrl,
        ], JSON_THROW_ON_ERROR);
        $push = new WebPush(['VAPID' => $this->keys() + ['subject' => 'mailto:'.config('mail.from.address')]], ['TTL' => 3600], $this->client ?? new Client(['timeout' => 5, 'connect_timeout' => 3, 'allow_redirects' => false]), logger: logger());
        foreach ($devices as $device) {
            try {
                $sub = Subscription::create(Crypt::decrypt($device->subscription) + ['contentEncoding' => 'aes128gcm']);
                $report = $push->sendOneNotification($sub, $payload);
                if ($report->isSubscriptionExpired()) {
                    DB::table('training_push_subscriptions')->where('id', $device->id)->where('user_id', $user->id)->delete();
                } elseif (! $report->isSuccess()) {
                    logger()->warning('Pengiriman push gagal', ['device' => $device->id, 'status' => $report->getResponse()?->getStatusCode()]);
                }
            } catch (Throwable $error) {
                logger()->warning('Pengiriman push gagal', ['device' => $device->id, 'error' => $error::class]);
            }
        }
    }
}
