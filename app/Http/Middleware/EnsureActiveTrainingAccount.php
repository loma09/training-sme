<?php

namespace App\Http\Middleware;

use App\Enums\TrainingRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveTrainingAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->deactivated_at !== null) {
            auth('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        if ($user->must_change_password && in_array($user->role, TrainingRole::passwordSetupRoles(), true)
            && ! $request->routeIs('member.password.*', 'member.logout')) {
            return redirect()->route('member.password.setup', status: 303);
        }

        return $next($request);
    }
}
