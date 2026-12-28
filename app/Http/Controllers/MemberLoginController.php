<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Models\User;
use App\Services\TwoFactorRecoveryCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class MemberLoginController extends Controller
{
    public function store(Request $request): Response
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('web');
        $roles = [...TrainingRole::passwordSetupRoles(), TrainingRole::SuperAdmin];
        $needsCode = false;
        $usedRecovery = false;
        if (! $guard->attemptWhen($credentials + ['role' => array_column($roles, 'value'), 'deactivated_at' => null], function (User $user) use ($request, &$needsCode, &$usedRecovery): bool {
            $needsCode = ! TwoFactorController::verify($user, $request->input('code'));
            $usedRecovery = ! $needsCode && $user->two_factor_secret && TwoFactorRecoveryCodes::normalize($request->input('code')) !== null;

            return ! $needsCode;
        })) {
            if ($needsCode) {
                throw ValidationException::withMessages(['code' => $request->filled('code') ? 'Kode salah atau sudah dipakai. Periksa kembali kode Anda.' : 'Masukkan 6 digit dari Google Authenticator atau gunakan kode pemulihan.']);
            }
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        $request->session()->regenerate();
        $user = $guard->user();
        if ($usedRecovery) {
            $user->refresh();
            $remaining = count($user->two_factor_recovery_codes ?? []);
            $request->session()->flash('training_notice', $remaining === 0
                ? 'Kode pemulihan terakhir sudah dipakai. Buat kode baru di Keamanan akun sekarang.'
                : "Kode pemulihan dipakai. Sisa {$remaining} kode; buat kode baru di Keamanan akun.");
        }

        if ($user->role === TrainingRole::SuperAdmin) {
            return Inertia::location(route('filament.admin.pages.dashboard'));
        }

        if ($user->must_change_password) {
            return to_route('member.password.setup');
        }

        $intended = $request->session()->pull('url.intended');
        if (is_string($intended) && str_starts_with($intended, url('/member/hadir').'/')) {
            return redirect()->to($intended);
        }

        return to_route($user->role === TrainingRole::Manager ? 'member.team' : 'member.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
