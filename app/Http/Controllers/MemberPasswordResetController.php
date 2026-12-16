<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Models\User;
use App\Notifications\MemberPasswordResetLink;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MemberPasswordResetController extends Controller
{
    public function requestForm(Request $request): Response
    {
        return Inertia::render('PasswordRecovery', ['mode' => $request->session()->has('reset_requested') ? 'sent' : 'request']);
    }

    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = Str::lower(trim($data['email']));

        if (in_array(config('mail.mailers.'.config('mail.default').'.transport'), ['smtp', 'sendmail', 'array'], true)) {
            try {
                Password::broker('users')->sendResetLink($this->credentials($email), function (User $member, string $token): void {
                    $member->notify(new MemberPasswordResetLink($token));
                });
            } catch (TransportExceptionInterface $exception) {
                report($exception);
            }
        }

        return to_route('member.recovery.request')->with('reset_requested', true);
    }

    public function resetForm(Request $request, string $token): Response
    {
        return Inertia::render('PasswordRecovery', [
            'mode' => 'reset',
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['bail', 'required', 'string', 'min:10', 'max:72', 'regex:/^(?=.*\p{Lu})(?=.*\p{Ll})(?=.*[0-9])(?=.*[\p{P}\p{S}]).*$/usD', 'confirmed'],
        ], [
            'password.min' => 'Gunakan minimal 10 karakter.',
            'password.max' => 'Gunakan maksimal 72 karakter.',
            'password.regex' => 'Gunakan huruf besar, huruf kecil, angka, dan simbol seperti ! atau #.',
            'password.confirmed' => 'Konfirmasi kata sandi belum sama.',
        ]);

        if (strlen($data['password']) > 72 || str_contains($data['password'], "\0")) {
            throw ValidationException::withMessages(['password' => 'Kata sandi tidak valid atau melebihi 72 byte.']);
        }

        $email = Str::lower(trim($data['email']));
        $status = Cache::lock('member-password-reset:'.hash('sha256', $email), 30)
            ->get(fn () => Password::broker('users')->reset(
                $this->credentials($email) + ['token' => $data['token'], 'password' => $data['password']],
                function (User $member, string $password): void {
                    $member->forceFill([
                        'password' => Hash::make($password),
                        'remember_token' => Str::random(60),
                        'must_change_password' => false,
                    ])->save();

                    event(new PasswordReset($member));
                },
            ));

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan baru.']);
        }

        return to_route('login');
    }

    private function credentials(string $email): array
    {
        return ['email' => $email, 'role' => array_column(TrainingRole::learnerRoles(), 'value'), 'deactivated_at' => null];
    }
}
