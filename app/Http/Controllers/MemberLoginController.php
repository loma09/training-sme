<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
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
        $roles = [...TrainingRole::learnerRoles(), TrainingRole::SuperAdmin];
        if (! $guard->attempt($credentials + ['role' => array_column($roles, 'value'), 'deactivated_at' => null])) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        $request->session()->regenerate();
        $user = $guard->user();

        if ($user->role === TrainingRole::SuperAdmin) {
            return Inertia::location(route('filament.admin.pages.dashboard'));
        }

        return to_route($user->must_change_password ? 'member.password.setup' : 'member.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
