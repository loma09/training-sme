<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Services\TrainingPush;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PushController extends Controller
{
    public function show(Request $request, TrainingPush $push): Response
    {
        try {
            $key = $push->keys()['publicKey'];
        } catch (\Throwable $error) {
            report($error);
            $key = null;
        }

        return Inertia::render('PushSettings', ['publicKey' => $key,
            'endpoints' => DB::table('training_push_subscriptions')->where('user_id', $request->user()->id)->pluck('endpoint_hash')]);
    }

    public function save(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048', 'regex:~\Ahttps://(?:fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|web\.push\.apple\.com|(?:[a-z0-9-]+\.)*notify\.windows\.com)/[a-zA-Z0-9_./?&%=:+-]+\z~'],
            'enabled' => ['required', 'boolean'],
            'keys' => [Rule::requiredIf($request->boolean('enabled')), 'array:p256dh,auth'],
            'keys.p256dh' => [Rule::requiredIf($request->boolean('enabled')), 'regex:/^[A-Za-z0-9_-]{87}$/D'],
            'keys.auth' => [Rule::requiredIf($request->boolean('enabled')), 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ]);
        $hash = hash('sha256', $data['endpoint']);
        $table = DB::table('training_push_subscriptions');
        if ($data['enabled']) {
            $table->upsert([['endpoint_hash' => $hash, 'user_id' => auth()->id(), 'subscription' => Crypt::encrypt(['endpoint' => $data['endpoint'], 'keys' => $data['keys']])]], ['endpoint_hash'], ['user_id', 'subscription']);
        } else {
            $table->where('endpoint_hash', $hash)->where('user_id', auth()->id())->delete();
        }

        return match ($request->user()->role) {
            TrainingRole::SuperAdmin => to_route('filament.admin.portal.push'),
            TrainingRole::HrAdmin, TrainingRole::Sme => to_route('filament.workspace.portal.push'),
            default => to_route('member.push'),
        };
    }
}
