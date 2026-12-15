<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class MemberLoginController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->attempt($credentials + ['role' => TrainingRole::Member->value, 'deactivated_at' => null])) {
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi member tidak sesuai.']);
        }

        $request->session()->regenerate();

        return to_route('member.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
