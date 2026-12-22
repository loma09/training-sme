<?php

namespace App\Http\Controllers;

use App\Enums\TrainingRole;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MemberPasswordSetupController extends Controller
{
    public function show(Request $request): Response|RedirectResponse
    {
        return $request->user()->must_change_password
            ? Inertia::render('PasswordSetup')
            : to_route('member.index');
    }

    public function store(Request $request): RedirectResponse
    {
        $member = $request->user();
        if (! $member->must_change_password) {
            $intended = $request->session()->pull('url.intended');
            if (is_string($intended) && str_starts_with($intended, url('/member/hadir').'/')) {
                return redirect()->to($intended);
            }

            return to_route('member.index');
        }

        $data = $request->validate([
            'password' => ['bail', 'required', 'string', 'min:10', 'max:72', 'regex:/^(?=.*\p{Lu})(?=.*\p{Ll})(?=.*[0-9])(?=.*[\p{P}\p{S}]).*$/usD', 'confirmed'],
        ], [
            'password.min' => 'Gunakan minimal 10 karakter.',
            'password.max' => 'Gunakan maksimal 72 karakter.',
            'password.regex' => 'Gunakan huruf besar, huruf kecil, angka, dan simbol seperti ! atau #.',
            'password.confirmed' => 'Konfirmasi kata sandi belum sama.',
        ]);
        if (strlen($data['password']) > 72) {
            throw ValidationException::withMessages(['password' => 'Kata sandi maksimal 72 byte.']);
        }

        if (str_contains($data['password'], "\0")) {
            throw ValidationException::withMessages(['password' => 'Kata sandi berisi karakter yang tidak didukung.']);
        }

        $updated = DB::transaction(function () use ($member, $data): User {
            $current = User::query()->lockForUpdate()->findOrFail($member->id);
            abort_unless(in_array($current->role, TrainingRole::passwordSetupRoles(), true) && $current->deactivated_at === null
                && $current->must_change_password && hash_equals($current->getAuthPassword(), $member->getAuthPassword()), 403);

            if (Hash::check($data['password'], $current->getAuthPassword())) {
                throw ValidationException::withMessages(['password' => 'Pilih kata sandi yang berbeda dari kata sandi awal.']);
            }

            $current->password = Hash::make($data['password']);
            $current->must_change_password = false;
            $current->save();

            return $current;
        });

        Auth::guard('web')->setUser($updated);
        $request->session()->regenerate(true);

        $intended = $request->session()->pull('url.intended');
        if (is_string($intended) && str_starts_with($intended, url('/member/hadir').'/')) {
            return redirect()->to($intended);
        }

        return to_route('member.index');
    }
}
