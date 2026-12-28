<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Models\User;
use App\Services\TrainingFollowUp;
use App\Services\TwoFactorRecoveryCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PragmaRX\Google2FA\Google2FA;
use PragmaRX\Google2FAQRCode\QRCode\Chillerlan;

class TwoFactorController extends Controller
{
    private function account(Request $request): User
    {
        $user = $request->user();
        abort_unless($user->role?->canManageTwoFactor(), 403);

        return $user;
    }

    private function home(User $user): RedirectResponse
    {
        return to_route($user->role === TrainingRole::SuperAdmin ? 'filament.admin.portal.two-factor' : 'filament.workspace.portal.two-factor');
    }

    public function show(Request $request, Google2FA $otp): Response
    {
        $user = $this->account($request);
        $qr = null;
        if (! $user->two_factor_secret) {
            $pending = $request->session()->remember('pending_otp.'.$user->id, fn () => encrypt($otp->generateSecretKey()));
            $secret = decrypt($pending);
            $qr = (new Chillerlan)->getQRCodeInline($otp->getQRCodeUrl('Training SME', $user->email, $secret));
        }
        Inertia::encryptHistory();

        return Inertia::render('TwoFactor', [
            'qr' => $qr,
            'recoveryCodes' => $user->two_factor_secret ? $request->session()->get('recovery_codes') : null,
            'recoveryRemaining' => $user->two_factor_secret ? count($user->two_factor_recovery_codes ?? []) : null,
            'recoveryLowAt' => TwoFactorRecoveryCodes::LOW_THRESHOLD,
        ]);
    }

    public function save(Request $request, Google2FA $otp): RedirectResponse
    {
        $user = $this->account($request);
        $data = $request->validate(['password' => ['required', 'current_password:web'], 'code' => ['required', 'digits:6'], 'enable' => ['required', 'boolean']], ['password.current_password' => 'Kata sandi tidak sesuai.', 'code.digits' => 'Masukkan 6 digit kode.']);
        $codes = [];
        DB::transaction(function () use ($user, $otp, $data, $request, &$codes): void {
            $admin = User::lockForUpdate()->findOrFail($user->id);
            $enable = (bool) $data['enable'];
            $pending = $request->session()->get('pending_otp.'.$user->id);
            $secret = $enable ? ($pending ? decrypt($pending) : null) : $admin->two_factor_secret;
            if (! $secret || $enable === (bool) $admin->two_factor_secret || ! ($counter = $otp->verifyKeyNewer($secret, (string) $data['code'], $admin->two_factor_counter ?? 0, 1))) {
                throw ValidationException::withMessages(['code' => 'Kode salah atau sudah dipakai. Tunggu kode baru dari Google Authenticator.']);
            }
            $admin->two_factor_secret = $enable ? $secret : null;
            $admin->two_factor_counter = $enable ? $counter : null;
            if ($enable) {
                $codes = TwoFactorRecoveryCodes::generate();
                $admin->two_factor_recovery_codes = TwoFactorRecoveryCodes::hashAll($codes);
            } else {
                $admin->two_factor_recovery_codes = null;
            }
            $admin->save();
            TrainingFollowUp::audit('User', $admin->id, $enable ? '2fa_enabled' : '2fa_disabled');
        });
        $request->session()->forget('pending_otp.'.$user->id);
        $request->session()->regenerate(true);
        if ($codes !== []) {
            $request->session()->flash('recovery_codes', $codes);
        }
        Inertia::clearHistory();

        return $this->home($user);
    }

    public function regenerateRecoveryCodes(Request $request, Google2FA $otp): RedirectResponse
    {
        $user = $this->account($request);
        $data = $request->validate(['password' => ['required', 'current_password:web'], 'code' => ['required', 'digits:6']], ['password.current_password' => 'Kata sandi tidak sesuai.', 'code.digits' => 'Masukkan 6 digit kode.']);
        $codes = TwoFactorRecoveryCodes::generate();
        DB::transaction(function () use ($user, $otp, $data, $codes): void {
            $admin = User::lockForUpdate()->findOrFail($user->id);
            $counter = $admin->two_factor_secret
                ? $otp->verifyKeyNewer($admin->two_factor_secret, (string) $data['code'], $admin->two_factor_counter ?? 0, 1)
                : false;
            if (! $counter) {
                throw ValidationException::withMessages(['code' => 'Kode salah atau sudah dipakai. Tunggu kode baru dari Google Authenticator.']);
            }
            $admin->two_factor_counter = $counter;
            $admin->two_factor_recovery_codes = TwoFactorRecoveryCodes::hashAll($codes);
            $admin->save();
            TrainingFollowUp::audit('User', $admin->id, '2fa_recovery_regenerated');
        });
        $request->session()->flash('recovery_codes', $codes);
        Inertia::clearHistory();

        return $this->home($user);
    }

    /**
     * Verifies a 6 digit authenticator code or a single-use recovery code.
     */
    public static function verify(User $user, mixed $code): bool
    {
        if (! $user->two_factor_secret) {
            return true;
        }
        if (! is_string($code)) {
            return false;
        }
        $recovery = TwoFactorRecoveryCodes::normalize($code);
        if ($recovery === null && ! preg_match('/^\d{6}$/D', $code)) {
            return false;
        }

        return DB::transaction(function () use ($user, $code, $recovery): bool {
            $admin = User::lockForUpdate()->findOrFail($user->id);
            if (! $admin->two_factor_secret || $admin->deactivated_at || $admin->password !== $user->password) {
                return false;
            }
            if ($recovery !== null) {
                $remaining = TwoFactorRecoveryCodes::consume($admin->two_factor_recovery_codes ?? [], $recovery);
                if ($remaining === null) {
                    return false;
                }
                $admin->two_factor_recovery_codes = $remaining;
                $admin->save();
                TrainingFollowUp::audit('User', $admin->id, '2fa_recovery_used', ['remaining' => count($remaining)]);

                return true;
            }
            $counter = (new Google2FA)->verifyKeyNewer($admin->two_factor_secret, $code, $admin->two_factor_counter ?? 0, 1);
            if (! $counter) {
                return false;
            }
            $admin->two_factor_counter = $counter;
            $admin->save();

            return true;
        });
    }
}
