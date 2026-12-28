<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        $user->loadMissing(['department:id,name', 'position:id,name', 'team:id,name', 'manager:id,name']);

        Inertia::encryptHistory();

        return Inertia::render('Account', [
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->label(),
                'employee_number' => $user->employee_number,
                'department' => $user->department?->name,
                'position' => $user->position?->name,
                'team' => $user->team?->name,
                'manager' => $user->manager?->name,
                'whatsapp_number' => $user->whatsapp_number,
            ],
            'twoFactorEnabled' => $user->role->canManageTwoFactor() ? filled($user->two_factor_secret) : null,
            'twoFactorRecoveryRemaining' => $user->role->canManageTwoFactor() && filled($user->two_factor_secret)
                ? count($user->two_factor_recovery_codes ?? [])
                : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $contact = $request->validate([
            'whatsapp_number' => ['present', 'nullable', 'string', 'regex:/^\+?[0-9]{8,16}$/D'],
        ], [
            'whatsapp_number.regex' => 'Masukkan 8–16 digit tanpa spasi. Tanda + boleh di awal.',
            'whatsapp_number.string' => 'Masukkan nomor WhatsApp yang valid.',
            'whatsapp_number.present' => 'Isi nomor atau kosongkan untuk menghapusnya.',
        ]);

        $request->user()->update($contact);

        return back(303);
    }
}
